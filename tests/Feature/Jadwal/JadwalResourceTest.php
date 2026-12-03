<?php

/*
 * Fase 4 UI: the cross-school schedule list is read-only and scoped (AC-JDA-06, AC-AUTH-04 style
 * scoping), school-page actions per role, and the mentor panel action for follow-up sessions.
 */

use App\Domain\Laporan\Models\LaporanRevisi;
use App\Domain\Master\Models\AppSetting;
use App\Domain\Master\Models\Cabang;
use App\Domain\Master\Models\JenisKegiatan;
use App\Domain\Master\Models\KategoriPelatihan;
use App\Domain\Master\Models\MetodeKegiatan;
use App\Domain\Program\Enums\StatusProgram;
use App\Domain\Program\Models\ProgramMantap;
use App\Domain\Shared\Enums\PosisiTahap;
use App\Domain\Shared\Enums\StatusKegiatan;
use App\Domain\Shared\Enums\Tahap;
use App\Filament\Admin\Resources\Jadwals\Pages\ListJadwals;
use App\Filament\Admin\Resources\Sekolahs\Pages\ViewSekolah;
use App\Filament\Admin\Resources\Sekolahs\RelationManagers\KegiatanAwalRelationManager;
use App\Filament\Admin\Resources\Sekolahs\RelationManagers\KegiatanTlRelationManager;
use App\Filament\Mentor\Resources\Sekolahs\Pages\ViewSekolah as MentorViewSekolah;
use App\Filament\Support\JadwalActions;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Fixtures;

beforeEach(function () {
    $this->cabangA = Cabang::factory()->create();
    $this->cabangB = Cabang::factory()->create();
    $this->sa = User::factory()->superadmin()->create();
    $this->ap = User::factory()->adminPusat()->create();
    $this->acA = User::factory()->adminCabang($this->cabangA)->create();
    $this->acB = User::factory()->adminCabang($this->cabangB)->create();
    $this->mentor = User::factory()->mentor()->create();
    $this->mentorLain = User::factory()->mentor()->create();
    $this->sekolahA = Fixtures::sekolah($this->cabangA, $this->mentor, ['posisi_tahap' => PosisiTahap::MitraBelumTl]);
    $this->sekolahB = Fixtures::sekolah($this->cabangB, $this->mentorLain);

    $this->jenis = JenisKegiatan::firstOrCreate(['nama' => 'Pelatihan']);
    $this->online = MetodeKegiatan::firstOrCreate(['nama' => 'Online'], ['butuh_tautan' => true]);
    $this->offline = MetodeKegiatan::create(['nama' => 'Offline', 'butuh_lokasi' => true]);
    AppSetting::create(['key' => AppSetting::LOKASI_KAMPUS_PUSAT, 'value' => 'Kampus Pusat, Semarang']);

    $this->awalA = Fixtures::kegiatan($this->sekolahA, $this->mentor, ['tahap' => Tahap::Awal, 'urutan' => 1, 'nama_sesi' => 'Pelatihan Awal', 'status' => StatusKegiatan::Selesai, 'tanggal' => now()->subWeek()->toDateString()]);
    $this->tlA = Fixtures::kegiatan($this->sekolahA, $this->mentor, ['tahap' => Tahap::TindakLanjut, 'urutan' => 1, 'nama_sesi' => 'Sesi 1']);
    $this->awalB = Fixtures::kegiatan($this->sekolahB, $this->mentorLain, ['tahap' => Tahap::Awal, 'urutan' => 1, 'nama_sesi' => 'Pelatihan Awal']);
    $this->tlB = Fixtures::kegiatan($this->sekolahB, $this->mentorLain, ['tahap' => Tahap::TindakLanjut, 'urutan' => 1, 'nama_sesi' => 'Sesi 1']);

    $this->panel = function (User $user, ?string $panel = null) {
        test()->actingAs($user);
        Filament::setCurrentPanel($panel ?? $user->role->panelId());
    };
    $this->rmArgs = fn () => ['ownerRecord' => $this->sekolahA, 'pageClass' => ViewSekolah::class];
});

describe('cross-school schedule list', function () {
    test('Admin Pusat and Superadmin see every school, split into the two stage tabs', function () {
        foreach ([$this->ap, $this->sa] as $user) {
            ($this->panel)($user);

            Livewire::test(ListJadwals::class)->set('activeTab', 'awal')
                ->assertCanSeeTableRecords([$this->awalA, $this->awalB])
                ->assertCanNotSeeTableRecords([$this->tlA, $this->tlB]);
            Livewire::test(ListJadwals::class)->set('activeTab', 'tindak_lanjut')
                ->assertCanSeeTableRecords([$this->tlA, $this->tlB])
                ->assertCanNotSeeTableRecords([$this->awalA, $this->awalB]);
        }
    });

    test('AC-JDA-06 Admin Cabang sees only the schedule of its own branch', function () {
        ($this->panel)($this->acA);

        Livewire::test(ListJadwals::class)->set('activeTab', 'tindak_lanjut')
            ->assertCanSeeTableRecords([$this->tlA])->assertCanNotSeeTableRecords([$this->tlB]);
        Livewire::test(ListJadwals::class)->set('activeTab', 'awal')
            ->assertCanSeeTableRecords([$this->awalA])->assertCanNotSeeTableRecords([$this->awalB]);
    });

    test('the list has no create, reschedule or delete for any role', function () {
        foreach ([$this->sa, $this->ap, $this->acA] as $user) {
            ($this->panel)($user);

            $this->actingAs($user)->get("/{$user->role->panelId()}/jadwal")->assertOk();
            $this->actingAs($user)->get("/{$user->role->panelId()}/jadwal/create")->assertNotFound();
            Livewire::test(ListJadwals::class)->assertTableActionDoesNotExist('reschedule')->assertTableBulkActionDoesNotExist('delete');
        }
    });

    test('BR-ACT-04 Admin Pusat and Superadmin correct an initial training from the list, Admin Cabang does not', function () {
        $this->awalB->update(['tanggal' => now()->subDay()->toDateString()]);
        ($this->panel)($this->ap);

        Livewire::test(ListJadwals::class)->set('activeTab', 'awal')
            ->callTableAction('ubahStatus', $this->awalB, data: ['status' => 'dibatalkan', 'catatan' => 'Sekolah mundur', 'version' => $this->awalB->version])
            ->assertHasNoTableActionErrors();

        expect($this->awalB->fresh()->status)->toBe(StatusKegiatan::Dibatalkan);

        ($this->panel)($this->sa);
        Livewire::test(ListJadwals::class)->set('activeTab', 'awal')->assertTableActionVisible('ubahStatus', $this->awalA);

        ($this->panel)($this->acA);
        Livewire::test(ListJadwals::class)->set('activeTab', 'awal')->assertTableActionHidden('ubahStatus', $this->awalA);
    });

    test('owner decision 30 Nov 2026: superadmin reports a follow-up session from the list; other admins cannot', function () {
        $sesi = Fixtures::kegiatan($this->sekolahA, $this->mentor, ['tahap' => Tahap::TindakLanjut, 'tanggal' => now()->subDay()->toDateString()]);

        foreach ([$this->ap, $this->acA] as $user) {
            ($this->panel)($user);
            Livewire::test(ListJadwals::class)->set('activeTab', 'tindak_lanjut')->assertTableActionHidden('laporSesi', $sesi);
        }

        ($this->panel)($this->sa);
        Livewire::test(ListJadwals::class)->set('activeTab', 'tindak_lanjut')
            ->assertTableActionVisible('laporSesi', $sesi)
            ->callTableAction('laporSesi', $sesi, data: ['status' => StatusKegiatan::Selesai->value, 'catatan' => 'Dilaporkan Superadmin', 'version' => $sesi->version])
            ->assertHasNoTableActionErrors();

        expect($sesi->fresh()->status)->toBe(StatusKegiatan::Selesai)
            ->and(LaporanRevisi::where('kegiatan_id', $sesi->id)->sole()->ditulis_oleh)->toBe($this->sa->id);
    });

    test('filters narrow by status, mentor and date range', function () {
        $selesai = Fixtures::kegiatan($this->sekolahA, $this->mentor, ['status' => StatusKegiatan::Selesai, 'tanggal' => '2026-01-10']);
        $nanti = Fixtures::kegiatan($this->sekolahB, $this->mentorLain, ['tanggal' => '2026-09-10']);
        ($this->panel)($this->ap);

        Livewire::test(ListJadwals::class)->set('activeTab', 'tindak_lanjut')
            ->filterTable('status', StatusKegiatan::Selesai->value)
            ->assertCanSeeTableRecords([$selesai])->assertCanNotSeeTableRecords([$this->tlA, $nanti]);

        Livewire::test(ListJadwals::class)->set('activeTab', 'tindak_lanjut')
            ->filterTable('mentor_pelaksana_id', $this->mentorLain->id)
            ->assertCanSeeTableRecords([$nanti, $this->tlB])->assertCanNotSeeTableRecords([$selesai, $this->tlA]);

        Livewire::test(ListJadwals::class)->set('activeTab', 'tindak_lanjut')
            ->filterTable('rentang', ['dari' => '2026-01-01', 'sampai' => '2026-03-01'])
            ->assertCanSeeTableRecords([$selesai])->assertCanNotSeeTableRecords([$nanti]);
    });

    test('a mentor cannot open the admin schedule page', function () {
        foreach (['superadmin', 'pusat', 'cabang'] as $panel) {
            $this->actingAs($this->mentor)->get("/{$panel}/jadwal")->assertForbidden();
        }
    });

    test('the list does not issue a query per row', function () {
        foreach (range(1, 15) as $i) {
            Fixtures::kegiatan($this->sekolahA, $this->mentor, ['tahap' => Tahap::TindakLanjut]);
        }
        ($this->panel)($this->ap);

        $queries = fn () => (function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            Livewire::test(ListJadwals::class)->set('activeTab', 'tindak_lanjut');

            return count(DB::getQueryLog());
        })();

        $with17 = $queries();
        foreach (range(1, 15) as $i) {
            Fixtures::kegiatan($this->sekolahB, $this->mentorLain, ['tahap' => Tahap::TindakLanjut]);
        }

        expect($queries())->toBeLessThanOrEqual($with17 + 2);
    });
});

describe('school page actions', function () {
    test('Admin Pusat schedules the initial training: fixed method and location, hidden once one exists', function () {
        $sekolah = Fixtures::sekolah($this->cabangA, $this->mentor);
        ($this->panel)($this->ap);
        $args = ['ownerRecord' => $sekolah, 'pageClass' => ViewSekolah::class];

        Livewire::test(KegiatanAwalRelationManager::class, $args)
            ->callTableAction('tambahAwal', data: [
                'lama_hari' => '1', 'tanggal' => now()->addWeek()->toDateString(), 'waktu_mulai' => '09:00', 'waktu_selesai' => '12:00',
                'jenis_kegiatan_id' => $this->jenis->id, 'detail_lokasi' => 'Aula',
            ])
            ->assertHasNoTableActionErrors()
            ->assertNotified('Jadwal pelatihan awal dibuat');

        $awal = $sekolah->kegiatan()->sole();
        expect($awal->metode_id)->toBe($this->offline->id)->and($awal->lokasi)->toBe('Kampus Pusat, Semarang — Aula');

        Livewire::test(KegiatanAwalRelationManager::class, $args)->assertTableActionHidden('tambahAwal');
    });

    test('AC-JDA-02 the initial training action is not offered once one exists (the domain refuses a forced call too)', function () {
        ($this->panel)($this->ap);

        Livewire::test(KegiatanAwalRelationManager::class, ['ownerRecord' => $this->sekolahA, 'pageClass' => ViewSekolah::class])
            ->assertTableActionHidden('tambahAwal');
    });

    test('the initial training action is not offered to Admin Cabang of another branch', function () {
        ($this->panel)($this->acB);

        // The branch B admin cannot even reach school A (404 from the scoped query).
        $this->actingAs($this->acB)->get("/cabang/sekolah/{$this->sekolahA->id}")->assertNotFound();
    });

    test('AC-JTL-02 the Sekolah Mantap tab creates programme data only; no session is scheduled yet', function () {
        ($this->panel)($this->ap);
        $kelas = KategoriPelatihan::create(['nama' => 'Literasi Digital']);

        Repeater::fake();
        Livewire::test(KegiatanTlRelationManager::class, ($this->rmArgs)())
            ->callTableAction('buatProgram', data: ['kelas' => [['kategori_id' => $kelas->id, 'mentor_id' => $this->mentor->id]]])
            ->assertHasNoTableActionErrors();

        $program = ProgramMantap::sole();
        expect($program->sekolah_id)->toBe($this->sekolahA->id)
            ->and($program->status)->toBe(StatusProgram::MenungguKoordinasi)
            ->and($program->kegiatan()->count())->toBe(0);
    });

    test('schedule actions follow the matrix: Admin Pusat has them all, Admin Cabang only reads', function () {
        ($this->panel)($this->ap);
        Livewire::test(KegiatanTlRelationManager::class, ($this->rmArgs)())
            ->assertTableActionVisible('tunjukPelaksana', $this->tlA)->assertTableActionVisible('ubahDetail', $this->tlA)
            ->assertTableActionVisible('reschedule', $this->tlA)->assertTableActionVisible('riwayatJadwal', $this->tlA);

        ($this->panel)($this->acA);
        Livewire::test(KegiatanTlRelationManager::class, ($this->rmArgs)())
            ->assertTableActionHidden('buatProgram')
            ->assertTableActionHidden('tunjukPelaksana', $this->tlA)->assertTableActionHidden('ubahDetail', $this->tlA)
            ->assertTableActionHidden('reschedule', $this->tlA)->assertTableActionVisible('riwayatJadwal', $this->tlA);
    });

    test('AC-JTL-05 renaming a session from the table keeps its number', function () {
        ($this->panel)($this->ap);

        Livewire::test(KegiatanTlRelationManager::class, ($this->rmArgs)())
            ->callTableAction('ubahDetail', $this->tlA, data: ['nama_sesi' => 'Workshop Offline', 'jenis_kegiatan_id' => $this->jenis->id, 'keterangan' => 'x', 'version' => $this->tlA->version])
            ->assertNotified('Detail diperbarui');

        expect($this->tlA->fresh()->nama_sesi)->toBe('Workshop Offline')->and($this->tlA->fresh()->urutan)->toBe(1);
    });

    test('Admin Pusat designates an executor from the table and the schedule history lists versions', function () {
        ($this->panel)($this->ap);
        $table = Livewire::test(KegiatanTlRelationManager::class, ($this->rmArgs)());

        $table->callTableAction('tunjukPelaksana', $this->tlA, data: ['mentor_id' => $this->mentorLain->id, 'version' => $this->tlA->version])
            ->assertNotified('Pelaksana ditunjuk');
        expect($this->tlA->fresh()->mentor_pelaksana_id)->toBe($this->mentorLain->id);

        $table->callTableAction('reschedule', $this->tlA->fresh(), data: ['tanggal' => now()->addMonth()->toDateString(), 'waktu_mulai' => '10:00', 'waktu_selesai' => '11:00', 'tautan_pertemuan' => 'https://meet.example.test/baru', 'alasan' => 'Libur sekolah', 'version' => $this->tlA->fresh()->version])
            ->assertNotified('Jadwal diperbarui');
        $table->assertTableActionVisible('riwayatJadwal', $this->tlA);
        $html = JadwalActions::riwayatHtml($this->tlA->fresh());
        expect($html)->toContain('Versi 1')->toContain('Libur sekolah')->toContain($this->ap->name)
            ->and(JadwalActions::riwayatHtml($this->tlB))->toContain('belum pernah diubah');
    });
});

describe('mentor panel', function () {
    test('the mentor gets no schedule action on the school page', function () {
        ($this->panel)($this->mentor, 'mentor');
        Livewire::test(MentorViewSekolah::class, ['record' => $this->sekolahA->getRouteKey()])
            ->assertActionDoesNotExist('tambahAwal')
            ->assertActionDoesNotExist('buatProgram');
    });
});
