<?php

/*
 * Pelatihan Sekolah Mantap as a staged programme (owner decision 28 Nov 2026): initial data by
 * Admin Pusat, coordination by the assigned mentor, official schedule by Admin Pusat, progress log.
 * Related: BR-TL-05 (revised 4 Dec 2026: initial training optional), AC-JTL-09 (technical fields optional), BR-SCH-11.
 */

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Jadwal\Actions\RescheduleKegiatan;
use App\Domain\Jadwal\Models\Kegiatan;
use App\Domain\Laporan\Actions\ReportKegiatan;
use App\Domain\Master\Models\Cabang;
use App\Domain\Master\Models\JenisKegiatan;
use App\Domain\Master\Models\KategoriPelatihan;
use App\Domain\Master\Models\MetodeKegiatan;
use App\Domain\Program\Actions\BuatProgramMantap;
use App\Domain\Program\Actions\CatatAktivitasProgram;
use App\Domain\Program\Actions\LaporkanKoordinasi;
use App\Domain\Program\Actions\PerbaruiNarahubungProgram;
use App\Domain\Program\Actions\TetapkanJadwalProgram;
use App\Domain\Program\Actions\UbahProgramMantap;
use App\Domain\Program\Enums\AktivitasProgram;
use App\Domain\Program\Enums\HasilKoordinasi;
use App\Domain\Program\Enums\StatusProgram;
use App\Domain\Program\Models\ProgramMantap;
use App\Domain\Program\Models\ProgramMantapLog;
use App\Domain\Sekolah\Models\Sekolah;
use App\Domain\Sertifikat\Models\Sertifikat;
use App\Domain\Shared\Enums\PosisiTahap;
use App\Domain\Shared\Enums\StatusKegiatan;
use App\Domain\Shared\Enums\Tahap;
use App\Filament\Admin\Resources\ProgramMantaps\Pages\ListProgramMantaps;
use App\Filament\Admin\Resources\ProgramMantaps\Pages\ViewProgramMantap;
use App\Filament\Mentor\Resources\ProgramMantaps\Pages\ListProgramMantaps as MentorListProgramMantaps;
use App\Filament\Mentor\Resources\ProgramMantaps\Pages\ViewProgramMantap as MentorViewProgramMantap;
use App\Filament\Mentor\Support\KelompokSesi;
use App\Filament\Widgets\ProgramMantapStats;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\Fixtures;

beforeEach(function () {
    $this->cabang = Cabang::factory()->create();
    $this->ap = User::factory()->adminPusat()->create();
    $this->ac = User::factory()->adminCabang($this->cabang)->create();
    $this->mentor = User::factory()->mentor()->create();
    $this->mentorLain = User::factory()->mentor()->create();

    // No responsible mentor: a programme only needs its own mentor.
    $this->sekolah = Fixtures::sekolah($this->cabang, null, ['posisi_tahap' => PosisiTahap::MitraBelumTl]);
    Fixtures::kegiatan($this->sekolah, $this->mentorLain, ['tahap' => Tahap::Awal, 'urutan' => 1, 'nama_sesi' => 'Pelatihan Awal', 'status' => StatusKegiatan::Selesai]);

    $this->kelas = KategoriPelatihan::create(['nama' => 'Literasi Digital']);
    $this->jenis = JenisKegiatan::firstOrCreate(['nama' => 'Pelatihan']);
    $this->online = MetodeKegiatan::firstOrCreate(['nama' => 'Online'], ['butuh_tautan' => true]);

    $this->buat = fn (array $o = []) => app(BuatProgramMantap::class)->handle($this->ap, $this->sekolah,
        $o + ['kategori_id' => $this->kelas->id, 'mentor_id' => $this->mentor->id]);
    $this->laporan = fn (array $o = []) => $o + [
        'bersedia' => true,
        'jadwal_diinginkan' => 'Sabtu, minggu kedua',
        'waktu_diinginkan' => '09.00-11.00',
        'jumlah_sesi_diusulkan' => 2,
        'catatan' => 'Sudah bicara dengan wakil kepala sekolah.',
    ];
    $this->sesi = fn (array $o = []) => $o + [
        'tanggal' => now()->subDays(2)->toDateString(),
        'waktu_mulai' => '09:00',
        'waktu_selesai' => '11:00',
        'metode_id' => $this->online->id,
    ];
    $this->jadwal = fn (ProgramMantap $p, int $jumlah, array $sesi) => app(TetapkanJadwalProgram::class)->handle($this->ap, $p,
        ['jumlah_sesi' => $jumlah, 'jenis_kegiatan_id' => $this->jenis->id, 'sesi' => $sesi]);
    $this->terjadwal = function (int $jumlah = 2, int $dibuat = 2) {
        $program = ($this->buat)();
        app(LaporkanKoordinasi::class)->handle($this->mentor, $program, ($this->laporan)());

        return ($this->jadwal)($program->refresh(), $jumlah, array_map(fn () => ($this->sesi)(), range(1, $dibuat)));
    };
    $this->panel = function (User $user, ?string $panel = null) {
        $this->actingAs($user);
        Filament::setCurrentPanel($panel ?? $user->role->panelId());
    };
});

describe('initial data', function () {
    test('only school, class and mentor are required; nothing is scheduled', function () {
        $program = ($this->buat)(['narahubung_nama' => '', 'narahubung_wa' => '']);

        expect($program->status)->toBe(StatusProgram::MenungguKoordinasi)
            ->and($program->narahubung_nama)->toBeNull()
            ->and($program->narahubung_wa)->toBeNull()
            ->and($program->jumlah_sesi)->toBeNull()
            ->and($program->kegiatan()->count())->toBe(0)
            ->and($program->log()->sole()->aktivitas)->toBe(AktivitasProgram::ProgramDibuat)
            ->and($this->mentor->notifications()->count())->toBe(1)
            ->and(AuditLog::where('aksi', 'program_mantap.create')->exists())->toBeTrue()
            // The school's primary contact is shown until the programme gets its own.
            ->and($program->kontakNama())->toBe('Narahubung '.$this->sekolah->id);
    });

    test('BR-TL-05 revised: a school without initial training goes straight through programme, coordination, schedule and report (Alur B)', function () {
        $langsung = Fixtures::sekolah($this->cabang);

        $program = app(BuatProgramMantap::class)->handle($this->ap, $langsung, ['kategori_id' => $this->kelas->id, 'mentor_id' => $this->mentor->id]);
        expect($program->status)->toBe(StatusProgram::MenungguKoordinasi)
            ->and($langsung->fresh()->posisi_tahap)->toBe(PosisiTahap::CalonMitra)
            // A programme without a schedule does not make an official partner yet (owner decision 4 Dec 2026).
            ->and($langsung->fresh()->tanggal_mitra)->toBeNull();

        app(LaporkanKoordinasi::class)->handle($this->mentor, $program, ($this->laporan)());
        ($this->jadwal)($program->refresh(), 1, [($this->sesi)()]);

        $sesi = $program->kegiatan()->sole();
        expect($sesi->tahap)->toBe(Tahap::TindakLanjut)
            ->and($langsung->fresh()->posisi_tahap)->toBe(PosisiTahap::MitraTl)
            ->and($langsung->fresh()->tanggal_mitra)->not->toBeNull();

        app(ReportKegiatan::class)->handle($this->mentor, $sesi, StatusKegiatan::Selesai, 'Lancar');

        expect($sesi->fresh()->status)->toBe(StatusKegiatan::Selesai)
            ->and($langsung->fresh()->tanggal_mitra)->not->toBeNull()
            ->and($langsung->kegiatan()->where('tahap', Tahap::Awal->value)->exists())->toBeFalse()
            // No duplicate school row was made for the second kind of training.
            ->and(Sekolah::where('nama_normal', $langsung->nama_normal)->count())->toBe(1);
    });

    test('BR-TL-05 revised: the create form offers schools with and without initial training', function () {
        $langsung = Fixtures::sekolah($this->cabang);
        ($this->panel)($this->ap);

        Livewire::test(ListProgramMantaps::class)
            ->callAction('buatProgram', data: ['sekolah_id' => $langsung->id, 'kelas' => [['kategori_id' => $this->kelas->id, 'mentor_id' => $this->mentor->id]]])
            ->assertHasNoActionErrors();

        expect(ProgramMantap::where('sekolah_id', $langsung->id)->count())->toBe(1);
    });

    test('one unfinished programme per school and class', function () {
        ($this->buat)();

        expect(fn () => ($this->buat)())->toThrow(ValidationException::class, 'belum selesai');
    });

    test('only Admin Pusat and Superadmin create programmes', function () {
        foreach ([$this->mentor, $this->ac] as $user) {
            expect(fn () => app(BuatProgramMantap::class)->handle($user, $this->sekolah, ['kategori_id' => $this->kelas->id, 'mentor_id' => $this->mentor->id]))
                ->toThrow(AuthorizationException::class);
        }

        expect(ProgramMantap::count())->toBe(0);
    });
});

describe('coordination', function () {
    test('owner decision 2 Dec 2026: activities never change the status; a confirmed report moves to Menunggu Penjadwalan', function () {
        $program = ($this->buat)();

        app(CatatAktivitasProgram::class)->handle($this->mentor, $program, [
            'aktivitas' => 'menghubungi_narahubung', 'tanggal_aktivitas' => today()->toDateString(), 'catatan' => 'Tersambung.',
        ]);
        expect($program->refresh()->status)->toBe(StatusProgram::MenungguKoordinasi);

        app(LaporkanKoordinasi::class)->handle($this->mentor, $program, ($this->laporan)());
        $program->refresh();

        expect($program->status)->toBe(StatusProgram::MenungguPenjadwalan)
            ->and($program->jumlah_sesi_diusulkan)->toBe(2)
            ->and($program->kegiatan()->count())->toBe(0)
            ->and($this->ap->notifications()->count())->toBe(1);
    });

    test('an unconfirmed school stays in Koordinasi and cannot be scheduled', function () {
        $program = ($this->buat)();

        app(LaporkanKoordinasi::class)->handle($this->mentor, $program, ['bersedia' => false, 'catatan' => 'Masih dibahas.']);

        expect($program->refresh()->status)->toBe(StatusProgram::Koordinasi);
        expect(fn () => ($this->jadwal)($program, 1, [($this->sesi)()]))->toThrow(AuthorizationException::class);
    });

    test('a confirmed report needs date, time and number of sessions', function () {
        $program = ($this->buat)();

        expect(fn () => app(LaporkanKoordinasi::class)->handle($this->mentor, $program, ['bersedia' => true, 'catatan' => 'x']))
            ->toThrow(ValidationException::class);
        expect($program->refresh()->status)->toBe(StatusProgram::MenungguKoordinasi);
    });

    test('BR-SCH-11 the mentor updates the programme contact without changing school contacts', function () {
        $program = ($this->buat)();

        app(PerbaruiNarahubungProgram::class)->handle($this->mentor, $program, ['narahubung_nama' => 'Bu Sari', 'narahubung_wa' => '0812 3456 7890']);

        expect($program->refresh()->kontakNama())->toBe('Bu Sari')
            ->and($this->sekolah->narahubungUtama()->first()->nama)->toBe('Narahubung '.$this->sekolah->id)
            ->and($program->log()->first()->aktivitas)->toBe(AktivitasProgram::NarahubungDiperbarui);
    });

    test('another mentor cannot read or write the programme', function () {
        $program = ($this->buat)();

        expect(ProgramMantap::query()->visibleTo($this->mentorLain)->count())->toBe(0);
        expect(fn () => app(LaporkanKoordinasi::class)->handle($this->mentorLain, $program, ($this->laporan)()))->toThrow(AuthorizationException::class);
        expect(fn () => app(PerbaruiNarahubungProgram::class)->handle($this->mentorLain, $program, ['narahubung_nama' => 'X']))->toThrow(AuthorizationException::class);
        expect(fn () => app(CatatAktivitasProgram::class)->handle($this->mentorLain, $program, [
            'aktivitas' => 'catatan', 'tanggal_aktivitas' => today()->toDateString(), 'catatan' => 'x',
        ]))->toThrow(AuthorizationException::class);
    });
});

describe('official schedule', function () {
    test('AC-JTL-09 sessions need no links; status becomes Terjadwal and the programme mentor executes them', function () {
        $program = ($this->terjadwal)(3, 1);

        $sesi = $program->kegiatan()->sole();
        expect($program->status)->toBe(StatusProgram::Terjadwal)
            ->and($program->jumlah_sesi)->toBe(3)
            ->and($sesi->mentor_pelaksana_id)->toBe($this->mentor->id)
            ->and([$sesi->lokasi, $sesi->tautan_pertemuan, $sesi->tautan_pendaftaran, $sesi->tautan_presensi, $sesi->tautan_zoom])->each->toBeNull();
    });

    test('optional links are stored when given', function () {
        $program = ($this->buat)();
        app(LaporkanKoordinasi::class)->handle($this->mentor, $program, ($this->laporan)());

        ($this->jadwal)($program->refresh(), 1, [($this->sesi)(['tautan_zoom' => 'https://zoom.example.test/1'])]);

        expect($program->kegiatan()->sole()->tautan_zoom)->toBe('https://zoom.example.test/1');
    });

    test('sessions can be added later but never beyond the planned number', function () {
        $program = ($this->terjadwal)(2, 1);

        expect(fn () => ($this->jadwal)($program, 2, [($this->sesi)(), ($this->sesi)()]))->toThrow(ValidationException::class, 'lebih kecil');
        expect($program->kegiatan()->count())->toBe(1);

        ($this->jadwal)($program->refresh(), 3, [($this->sesi)(), ($this->sesi)()]);
        expect($program->kegiatan()->count())->toBe(3)->and($program->refresh()->jumlah_sesi)->toBe(3);
    });

    test('one invalid session rolls the whole schedule back', function () {
        $program = ($this->buat)();
        app(LaporkanKoordinasi::class)->handle($this->mentor, $program, ($this->laporan)());

        expect(fn () => ($this->jadwal)($program->refresh(), 2, [($this->sesi)(), ($this->sesi)(['waktu_selesai' => '08:00'])]))
            ->toThrow(ValidationException::class);
        expect($program->kegiatan()->count())->toBe(0)
            ->and($program->refresh()->status)->toBe(StatusProgram::MenungguPenjadwalan);
    });

    test('the mentor cannot set the schedule, and the report is locked once it is set', function () {
        $program = ($this->terjadwal)();

        expect(fn () => app(TetapkanJadwalProgram::class)->handle($this->mentor, $program, ['jumlah_sesi' => 3, 'sesi' => []]))
            ->toThrow(AuthorizationException::class);
        expect(fn () => app(LaporkanKoordinasi::class)->handle($this->mentor, $program, ($this->laporan)()))
            ->toThrow(AuthorizationException::class);
    });
});

describe('progress', function () {
    test('session reports move Terjadwal to Berlangsung to Selesai and every entry is kept', function () {
        $program = ($this->terjadwal)();
        [$satu, $dua] = $program->kegiatan()->get()->all();
        $catat = fn (int $id, string $catatan) => app(CatatAktivitasProgram::class)->handle($this->mentor, $program->refresh(), [
            'aktivitas' => 'sesi_selesai', 'kegiatan_id' => $id, 'tanggal_aktivitas' => today()->subDay()->toDateString(), 'catatan' => $catatan,
        ]);

        $catat($satu->id, 'Sesi pertama lancar.');
        expect($program->refresh()->status)->toBe(StatusProgram::Berlangsung)
            ->and($program->progres())->toBe('1/2 sesi selesai');

        $catat($dua->id, 'Sesi kedua lancar.');
        expect($program->refresh()->status)->toBe(StatusProgram::Selesai);

        $log = $program->log()->get()->reverse()->values();
        expect($log->pluck('aktivitas')->map->value->all())->toBe([
            'program_dibuat', 'koordinasi_selesai', 'jadwal_ditetapkan', 'sesi_selesai', 'sesi_selesai', 'seluruh_sesi_selesai',
        ])->and($log[3]->catatan)->toBe('Sesi pertama lancar.')
            ->and($log[3]->tanggal_aktivitas->toDateString())->toBe(today()->subDay()->toDateString());
    });

    test('the programme is not finished while planned sessions are still unscheduled', function () {
        $program = ($this->terjadwal)(2, 1);

        app(ReportKegiatan::class)->handle($this->mentor, $program->kegiatan()->sole(), StatusKegiatan::Selesai, 'Selesai.');

        expect($program->refresh()->status)->toBe(StatusProgram::Berlangsung);
    });

    test('cancelling every session returns the programme to Menunggu Penjadwalan', function () {
        $program = ($this->terjadwal)(1, 1);

        app(ReportKegiatan::class)->handle($this->mentor, $program->kegiatan()->sole(), StatusKegiatan::Dibatalkan, 'Sekolah libur.');

        expect($program->refresh()->status)->toBe(StatusProgram::MenungguPenjadwalan);
    });

    test('a session of another programme cannot be reported through this one', function () {
        $program = ($this->terjadwal)();
        $asing = Fixtures::kegiatan($this->sekolah, $this->mentor, ['urutan' => 50]);

        expect(fn () => app(CatatAktivitasProgram::class)->handle($this->mentor, $program, [
            'aktivitas' => 'sesi_selesai', 'kegiatan_id' => $asing->id, 'tanggal_aktivitas' => today()->toDateString(), 'catatan' => 'x',
        ]))->toThrow(ValidationException::class, 'Pilih sesi');
    });

    test('the responsible mentor of the school cannot report a session of someone else\'s programme', function () {
        $program = ($this->terjadwal)();
        Fixtures::assign($this->sekolah, $this->mentorLain);

        expect(fn () => app(ReportKegiatan::class)->handle($this->mentorLain, $program->kegiatan()->first(), StatusKegiatan::Selesai, 'x'))
            ->toThrow(AuthorizationException::class);
    });

    test('changing the mentor moves open sessions and access to the new mentor', function () {
        $program = ($this->terjadwal)();

        app(UbahProgramMantap::class)->handle($this->ap, $program, ['kategori_id' => $this->kelas->id, 'mentor_id' => $this->mentorLain->id]);

        expect($program->kegiatan()->pluck('mentor_pelaksana_id')->unique()->all())->toBe([$this->mentorLain->id])
            ->and(ProgramMantap::query()->visibleTo($this->mentor)->count())->toBe(0)
            ->and(ProgramMantap::query()->visibleTo($this->mentorLain)->count())->toBe(1);
    });

    test('the progress log is append-only in the database', function () {
        ($this->buat)();

        expect(fn () => DB::transaction(fn () => ProgramMantapLog::query()->update(['catatan' => 'ubah'])))->toThrow(QueryException::class);
        expect(fn () => DB::transaction(fn () => ProgramMantapLog::query()->delete()))->toThrow(QueryException::class);
    });
});

describe('panels', function () {
    test('Admin Pusat creates a programme from the list without any technical field', function () {
        ($this->panel)($this->ap);

        Repeater::fake();
        Livewire::test(ListProgramMantaps::class)
            ->callAction('buatProgram', data: ['sekolah_id' => $this->sekolah->id, 'kelas' => [['kategori_id' => $this->kelas->id, 'mentor_id' => $this->mentor->id]]])
            ->assertHasNoActionErrors();

        expect(ProgramMantap::sole()->status)->toBe(StatusProgram::MenungguKoordinasi);
    });

    test('one form creates several classes at once, one programme each with its own mentor', function () {
        $b = KategoriPelatihan::create(['nama' => 'Akuntan Bisnis']);
        $c = KategoriPelatihan::create(['nama' => 'Konten Kreator']);
        ($this->panel)($this->ap);

        Repeater::fake();
        Livewire::test(ListProgramMantaps::class)
            ->callAction('buatProgram', data: ['sekolah_id' => $this->sekolah->id, 'kelas' => [
                ['kategori_id' => $this->kelas->id, 'mentor_id' => $this->mentor->id],
                ['kategori_id' => $b->id, 'mentor_id' => $this->mentorLain->id],
                ['kategori_id' => $c->id, 'mentor_id' => $this->mentor->id],
            ]])
            ->assertHasNoActionErrors();

        $program = ProgramMantap::where('sekolah_id', $this->sekolah->id)->get()->keyBy('kategori_id');
        expect($program)->toHaveCount(3)
            ->and($program[$b->id]->mentor_id)->toBe($this->mentorLain->id)
            ->and($program->every(fn ($p) => $p->status === StatusProgram::MenungguKoordinasi && $p->narahubung_nama === null))->toBeTrue();
    });

    test('several classes are all or nothing: a duplicate or a class still running saves none', function () {
        $b = KategoriPelatihan::create(['nama' => 'Akuntan Bisnis']);
        $banyak = fn (array $kelas) => app(BuatProgramMantap::class)->handleBanyak($this->ap, $this->sekolah, $kelas);

        expect(fn () => $banyak([
            ['kategori_id' => $b->id, 'mentor_id' => $this->mentor->id],
            ['kategori_id' => $b->id, 'mentor_id' => $this->mentorLain->id],
        ]))->toThrow(ValidationException::class, 'lebih dari sekali');

        ($this->buat)();
        expect(fn () => $banyak([
            ['kategori_id' => $b->id, 'mentor_id' => $this->mentor->id],
            ['kategori_id' => $this->kelas->id, 'mentor_id' => $this->mentor->id],
        ]))->toThrow(ValidationException::class, 'program kelas tersebut');

        expect(ProgramMantap::where('kategori_id', $b->id)->exists())->toBeFalse();
    });

    test('the schedule action appears only after the coordination report', function () {
        $program = ($this->buat)();
        ($this->panel)($this->ap);
        Livewire::test(ViewProgramMantap::class, ['record' => $program->id])->assertActionHidden('tetapkanJadwal');

        app(LaporkanKoordinasi::class)->handle($this->mentor, $program, ($this->laporan)());
        Livewire::test(ViewProgramMantap::class, ['record' => $program->id])
            ->assertActionVisible('tetapkanJadwal')
            ->assertSee('Koordinasi dengan pihak sekolah selesai');
    });

    test('owner decision 30 Nov 2026: superadmin may run the mentor coordination steps from the admin page; admin pusat may not', function () {
        $program = ($this->buat)();
        $sa = User::factory()->superadmin()->create();

        ($this->panel)($this->ap);
        Livewire::test(ViewProgramMantap::class, ['record' => $program->id])
            ->assertActionHidden('laporKoordinasi')
            ->assertActionHidden('catatAktivitas');

        ($this->panel)($sa);
        Livewire::test(ViewProgramMantap::class, ['record' => $program->id])
            ->assertActionVisible('laporKoordinasi')
            ->callAction('laporKoordinasi', data: ($this->laporan)(['hasil_koordinasi' => 'bersedia', 'tanggal_aktivitas' => today()->toDateString()]))
            ->assertHasNoActionErrors();

        expect($program->fresh()->status)->not->toBe(StatusProgram::MenungguKoordinasi);
    });

    test('the mentor reports coordination from the programme page', function () {
        $program = ($this->buat)();
        ($this->panel)($this->mentor, 'mentor');

        Livewire::test(MentorViewProgramMantap::class, ['record' => $program->id])
            ->callAction('laporKoordinasi', data: ($this->laporan)(['hasil_koordinasi' => 'bersedia', 'tanggal_aktivitas' => today()->toDateString()]))
            ->assertHasNoActionErrors()
            ->assertNotified('Laporan koordinasi dikirim');

        expect($program->refresh()->status)->toBe(StatusProgram::MenungguPenjadwalan);
    });

    test('mentors list only their programmes and get 404 for others; Admin Cabang has no access', function () {
        $program = ($this->buat)();

        ($this->panel)($this->mentorLain, 'mentor');
        Livewire::test(MentorListProgramMantaps::class)->assertCanNotSeeTableRecords([$program]);
        $this->actingAs($this->mentorLain)->get("/mentor/program-saya/{$program->id}")->assertNotFound();
        $this->actingAs($this->mentor)->get("/mentor/program-saya/{$program->id}")->assertOk();
        $this->actingAs($this->ac)->get('/cabang/program-sekolah-mantap')->assertNotFound();
        $this->actingAs($this->ac)->get('/pusat/program-sekolah-mantap')->assertForbidden();
        $this->actingAs($this->ap)->get("/pusat/program-sekolah-mantap/{$program->id}")->assertOk();
    });

    test('the dashboard counts programmes per stage for Admin Pusat only', function () {
        ($this->buat)();
        ($this->panel)($this->ap);

        expect(ProgramMantapStats::canView())->toBeTrue();
        $stats = collect((fn () => $this->getStats())->call(Livewire::test(ProgramMantapStats::class)->instance()))
            ->mapWithKeys(fn ($stat) => [$stat->getLabel() => $stat->getValue()]);

        expect($stats->all())->toBe([
            'Total program' => 1, 'Menunggu Koordinasi' => 1, 'Koordinasi' => 0, 'Menunggu Penjadwalan' => 0,
            'Terjadwal' => 0, 'Berlangsung' => 0, 'Selesai' => 0,
        ]);

        foreach ([$this->mentor, $this->ac] as $user) {
            $this->actingAs($user);
            expect(ProgramMantapStats::canView())->toBeFalse();
        }
    });
});

describe('laporan dan aktivitas (owner decision 2 Dec 2026)', function () {
    test('each coordination outcome is stored; only "bersedia" allows scheduling', function (string $hasil, StatusProgram $status) {
        $program = ($this->buat)();

        app(LaporkanKoordinasi::class)->handle($this->mentor, $program, [
            'hasil_koordinasi' => $hasil, 'catatan' => 'Hasil rapat dengan sekolah.',
        ] + ($hasil === 'bersedia' ? ['jadwal_diinginkan' => 'Sabtu', 'waktu_diinginkan' => '09.00', 'jumlah_sesi_diusulkan' => 2] : []));
        $program->refresh();

        expect($program->hasil_koordinasi)->toBe(HasilKoordinasi::from($hasil))
            ->and($program->bersedia)->toBe($hasil === 'bersedia')
            ->and($program->status)->toBe($status)
            ->and($program->laporanKoordinasiTerakhir()->oleh)->toBe($this->mentor->id);
    })->with([
        ['bersedia', StatusProgram::MenungguPenjadwalan],
        ['minta_perubahan_jadwal', StatusProgram::Koordinasi],
        ['belum_pasti', StatusProgram::Koordinasi],
        ['tidak_dapat_melanjutkan', StatusProgram::Koordinasi],
    ]);

    test('an unknown outcome is refused', function () {
        $program = ($this->buat)();

        expect(fn () => app(LaporkanKoordinasi::class)->handle($this->mentor, $program, ['hasil_koordinasi' => 'entah', 'catatan' => 'x']))
            ->toThrow(ValidationException::class);
    });

    test('activities and the coordination result are separate data: three contacts, then one result', function () {
        $program = ($this->buat)();

        foreach (['tidak_berhasil_menghubungi', 'kirim_informasi_wa', 'menghubungi_narahubung'] as $i => $jenis) {
            app(CatatAktivitasProgram::class)->handle($this->mentor, $program->refresh(), [
                'aktivitas' => $jenis, 'tanggal_aktivitas' => today()->subDays(3 - $i)->toDateString(), 'catatan' => "Kontak {$i}",
            ]);
        }

        expect($program->refresh()->status)->toBe(StatusProgram::MenungguKoordinasi)
            ->and($program->hasil_koordinasi)->toBeNull();

        app(LaporkanKoordinasi::class)->handle($this->mentor, $program, ($this->laporan)());
        $program->refresh();

        expect($program->hasil_koordinasi)->toBe(HasilKoordinasi::Bersedia)
            ->and($program->aktivitasMentor()->pluck('aktivitas')->map->value->all())
            ->toBe(['tidak_berhasil_menghubungi', 'kirim_informasi_wa', 'menghubungi_narahubung'])
            ->and($program->laporanKoordinasiTerakhir()->aktivitas)->toBe(AktivitasProgram::KoordinasiSelesai);
    });

    test('every activity kind of the form is accepted and needs kind, date and note', function (AktivitasProgram $jenis) {
        $program = ($this->buat)();

        app(CatatAktivitasProgram::class)->handle($this->mentor, $program, [
            'aktivitas' => $jenis->value, 'tanggal_aktivitas' => today()->toDateString(), 'catatan' => 'Tercatat.',
        ]);

        expect($program->aktivitasMentor()->sole()->aktivitas)->toBe($jenis);
        expect(fn () => app(CatatAktivitasProgram::class)->handle($this->mentor, $program, ['aktivitas' => $jenis->value, 'tanggal_aktivitas' => today()->toDateString()]))
            ->toThrow(ValidationException::class);
    })->with(AktivitasProgram::aktivitasMentor());

    test('the mentor page has no header buttons; contact, result and activities sit in their sections', function () {
        $program = ($this->buat)();
        ($this->panel)($this->mentor, 'mentor');

        Livewire::test(MentorViewProgramMantap::class, ['record' => $program->id])
            ->assertSee([$this->sekolah->nama, 'Informasi Program', 'Narahubung Sekolah', 'Laporan dan Aktivitas', 'Hasil Koordinasi', 'Riwayat Aktivitas'])
            ->assertSee('Belum ada hasil koordinasi yang dilaporkan.')
            ->assertActionVisible('laporKoordinasi')
            ->assertActionVisible('catatAktivitas')
            ->assertActionVisible('perbaruiNarahubung')
            ->callAction('catatAktivitas', data: ['aktivitas' => 'kunjungan_sekolah', 'tanggal_aktivitas' => today()->toDateString(), 'catatan' => 'Bertemu kepala sekolah.'])
            ->assertHasNoActionErrors()
            ->assertSee('Melakukan kunjungan ke sekolah')
            ->assertSee('Bertemu kepala sekolah.');

        expect($program->refresh()->status)->toBe(StatusProgram::MenungguKoordinasi);
    });

    test('admin pusat reads the result and the whole activity history but cannot write them', function () {
        $program = ($this->buat)();
        app(CatatAktivitasProgram::class)->handle($this->mentor, $program, [
            'aktivitas' => 'panggilan_telepon', 'tanggal_aktivitas' => today()->toDateString(), 'catatan' => 'Telepon wakasek.',
        ]);
        app(LaporkanKoordinasi::class)->handle($this->mentor, $program->refresh(), ['hasil_koordinasi' => 'minta_perubahan_jadwal', 'catatan' => 'Minta bulan depan.']);
        ($this->panel)($this->ap);

        Livewire::test(ViewProgramMantap::class, ['record' => $program->id])
            ->assertSee(['Sekolah meminta perubahan jadwal', 'Melakukan panggilan telepon', 'Telepon wakasek.', $this->mentor->name])
            ->assertActionHidden('laporKoordinasi')
            ->assertActionHidden('catatAktivitas');
    });
});

/*
 * Owner clarification 2 Dec 2026: one school can take several classes at once; each class is its
 * own programme with its own sessions, schedule, status, progress, reports and certificate.
 */
describe('several classes at one school', function () {
    beforeEach(function () {
        $this->kelasB = KategoriPelatihan::create(['nama' => 'Akuntan Bisnis']);
        $this->kelasC = KategoriPelatihan::create(['nama' => 'Konten Kreator']);
        $this->tigaKelas = function () {
            return collect([$this->kelas, $this->kelasB, $this->kelasC])->map(function (KategoriPelatihan $k) {
                $program = ($this->buat)(['kategori_id' => $k->id]);
                app(LaporkanKoordinasi::class)->handle($this->mentor, $program, ($this->laporan)());

                return ($this->jadwal)($program->refresh(), 2, [($this->sesi)(), ($this->sesi)()]);
            });
        };
    });

    test('three classes are three programmes with their own sessions, numbered per class', function () {
        $program = ($this->tigaKelas)();

        expect(ProgramMantap::where('sekolah_id', $this->sekolah->id)->count())->toBe(3);
        foreach ($program as $p) {
            expect($p->kegiatan()->pluck('nama_sesi')->all())->toBe(['Sesi 1', 'Sesi 2'])
                ->and($p->kegiatan()->pluck('program_id')->unique()->all())->toBe([$p->id]);
        }
        expect($program[1]->kegiatan()->first()->labelSesi())->toBe('Akuntan Bisnis · Sesi 1');
    });

    test('the same class cannot run twice, another class can', function () {
        ($this->buat)();

        expect(fn () => ($this->buat)())->toThrow(ValidationException::class, 'program kelas tersebut')
            ->and(($this->buat)(['kategori_id' => $this->kelasB->id])->kategori_id)->toBe($this->kelasB->id);
    });

    test('finishing one class does not finish the others or the school', function () {
        [$a, $b] = ($this->tigaKelas)();

        foreach ($a->kegiatan as $sesi) {
            app(ReportKegiatan::class)->handle($this->mentor, $sesi->fresh(), StatusKegiatan::Selesai, 'Selesai.');
        }

        expect($a->fresh()->status)->toBe(StatusProgram::Selesai)
            ->and($b->fresh()->status)->toBe(StatusProgram::Terjadwal)
            ->and($this->sekolah->fresh()->posisi_tahap)->toBe(PosisiTahap::MitraTl)
            ->and($this->sekolah->fresh()->tl_selesai_at)->toBeNull()
            // Only the finished class gets its certificate record.
            ->and(Sertifikat::where('program_id', $a->id)->exists())->toBeTrue()
            ->and(Sertifikat::where('program_id', $b->id)->exists())->toBeFalse();
    });

    test('rescheduling a session of one class leaves the other classes untouched', function () {
        [$a, $b] = ($this->tigaKelas)();
        $sebelum = $b->kegiatan()->get(['id', 'tanggal', 'version'])->toArray();

        app(RescheduleKegiatan::class)->handle($this->ap, $a->kegiatan()->first(), ['tanggal' => now()->addWeek()->toDateString()], 'Sekolah ujian');

        expect($b->kegiatan()->get(['id', 'tanggal', 'version'])->toArray())->toBe($sebelum);
    });

    test('coordination and activities stay in their class', function () {
        $a = ($this->buat)();
        $b = ($this->buat)(['kategori_id' => $this->kelasB->id]);

        app(LaporkanKoordinasi::class)->handle($this->mentor, $a, ($this->laporan)());
        app(CatatAktivitasProgram::class)->handle($this->mentor, $a->refresh(), ['aktivitas' => AktivitasProgram::PanggilanTelepon->value, 'tanggal_aktivitas' => today()->toDateString(), 'catatan' => 'Telepon wakasek.']);

        expect($a->fresh()->hasil_koordinasi)->toBe(HasilKoordinasi::Bersedia)
            ->and($b->fresh()->hasil_koordinasi)->toBeNull()
            ->and($b->fresh()->status)->toBe(StatusProgram::MenungguKoordinasi)
            ->and($b->aktivitasMentor()->count())->toBe(0);
    });

    test('a closed former series does not block a new class or its sessions', function () {
        $this->sekolah->forceFill(['posisi_tahap' => PosisiTahap::SelesaiProgram])->save();

        $program = ($this->buat)(['kategori_id' => $this->kelasB->id]);
        app(LaporkanKoordinasi::class)->handle($this->mentor, $program, ($this->laporan)());
        $program = ($this->jadwal)($program->refresh(), 1, [($this->sesi)(['tanggal' => now()->addWeek()->toDateString()])]);

        expect($program->kegiatan()->count())->toBe(1)
            ->and($this->sekolah->fresh()->posisi_tahap)->toBe(PosisiTahap::MitraTl);
    });

    test('the mentor agenda shows one group per class', function () {
        ($this->tigaKelas)();

        $sesi = Kegiatan::query()->where('sekolah_id', $this->sekolah->id)->where('tahap', Tahap::TindakLanjut->value)->with('program.kategori', 'sekolah')->get();
        $kelompok = KelompokSesi::dari($sesi);

        expect($kelompok)->toHaveCount(3)
            ->and($kelompok->map->judul()->sort()->values()->all())->toBe([
                'Program Sekolah Mantap · Akuntan Bisnis',
                'Program Sekolah Mantap · Konten Kreator',
                'Program Sekolah Mantap · Literasi Digital',
            ]);
    });
});
