<?php

/*
 * Kegiatan Saya redesign (owner decision 2 Dec 2026): Perlu Tindakan, an agenda with one entry per
 * programme (sessions grouped by kegiatan.program_id) and initial training on its own, then a
 * compact history. FR-MNT-04, FR-RPT-01/02/06.
 */

use App\Domain\Laporan\Actions\ReportKegiatan;
use App\Domain\Master\Models\Cabang;
use App\Domain\Master\Models\JenisKegiatan;
use App\Domain\Master\Models\KategoriPelatihan;
use App\Domain\Master\Models\MetodeKegiatan;
use App\Domain\Program\Actions\BuatProgramMantap;
use App\Domain\Program\Actions\LaporkanKoordinasi;
use App\Domain\Program\Actions\TetapkanJadwalProgram;
use App\Domain\Program\Models\ProgramMantap;
use App\Domain\Sekolah\Models\Sekolah;
use App\Domain\Shared\Enums\PosisiTahap;
use App\Domain\Shared\Enums\StatusKegiatan;
use App\Domain\Shared\Enums\Tahap;
use App\Filament\Mentor\Pages\KegiatanSaya;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\Support\Fixtures;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 12, 2)->setTime(8, 0));
    $this->cabang = Cabang::factory()->create();
    $this->ap = User::factory()->adminPusat()->create();
    $this->mentor = User::factory()->mentor()->create();
    $this->mentorLain = User::factory()->mentor()->create();
    $this->sekolah = Fixtures::sekolah($this->cabang, null, ['nama' => 'SMAN 1 Semarang', 'posisi_tahap' => PosisiTahap::MitraBelumTl]);
    $this->kelas = KategoriPelatihan::create(['nama' => 'Pengacara Bisnis']);
    JenisKegiatan::firstOrCreate(['nama' => 'Pelatihan']);
    $this->online = MetodeKegiatan::firstOrCreate(['nama' => 'Online'], ['butuh_tautan' => true]);

    // BR-TL-05: a programme needs a finished initial training at its school.
    $this->awalSelesai = fn (Sekolah $sekolah) => Fixtures::kegiatan($sekolah, $this->mentorLain, [
        'tahap' => Tahap::Awal, 'urutan' => 1, 'nama_sesi' => 'Pelatihan Awal',
        'tanggal' => today()->subDays(60)->toDateString(), 'status' => StatusKegiatan::Selesai,
    ]);
    ($this->awalSelesai)($this->sekolah);

    /** A programme of the mentor with sessions on the given day offsets. */
    $this->program = function (array $hari, ?User $mentor = null, ?string $sekolah = null) {
        $tempat = $this->sekolah;
        if ($sekolah !== null) {
            $tempat = Fixtures::sekolah($this->cabang, null, ['nama' => $sekolah, 'posisi_tahap' => PosisiTahap::MitraBelumTl]);
            ($this->awalSelesai)($tempat);
        }
        $mentor ??= $this->mentor;
        $program = app(BuatProgramMantap::class)->handle($this->ap, $tempat, ['kategori_id' => $this->kelas->id, 'mentor_id' => $mentor->id]);
        app(LaporkanKoordinasi::class)->handle($mentor, $program, [
            'hasil_koordinasi' => 'bersedia', 'jadwal_diinginkan' => 'Senin', 'waktu_diinginkan' => '15.00',
            'jumlah_sesi_diusulkan' => count($hari), 'catatan' => 'Siap.',
        ]);

        return app(TetapkanJadwalProgram::class)->handle($this->ap, $program->refresh(), [
            'jumlah_sesi' => count($hari),
            'sesi' => array_map(fn (int $h) => [
                'tanggal' => today()->addDays($h)->toDateString(), 'waktu_mulai' => '15:00', 'waktu_selesai' => '17:00', 'metode_id' => $this->online->id,
            ], $hari),
        ])->refresh();
    };
    $this->halaman = fn () => $this->actingAs($this->mentor)->get('/mentor/kegiatan-saya')->assertOk();
    $this->hitung = fn ($response, string $testid) => substr_count($response->getContent(), 'data-testid="'.$testid.'"');
});

test('five sessions of one programme are one agenda entry with progress, dates and the next session', function () {
    ($this->program)([5, 6, 7, 8, 9]);

    $html = ($this->halaman)();

    expect(($this->hitung)($html, 'agenda-program'))->toBe(1);
    $html->assertSee('SMAN 1 Semarang')
        ->assertSee('Program Sekolah Mantap · Pengacara Bisnis')
        ->assertSee('0 dari 5')
        ->assertSee('7–11 Desember 2026')
        ->assertSee('Sesi 1 · Senin, 7 Desember · 15.00–17.00 WIB')
        ->assertSee('Lihat Seluruh Sesi (5)')
        ->assertSee('Tidak ada kegiatan yang membutuhkan tindakan saat ini.');
});

test('finished sessions count from each session status and the next session moves on', function () {
    $program = ($this->program)([-1, 1, 2]);
    $pertama = $program->kegiatan()->orderBy('tanggal')->first();

    // Date passed, still open: it is a required action.
    $html = ($this->halaman)();
    expect(($this->hitung)($html, 'tindakan-sesi'))->toBe(1);

    app(ReportKegiatan::class)->handle($this->mentor, $pertama, StatusKegiatan::Selesai, 'Selesai.');

    $html = ($this->halaman)();
    expect(($this->hitung)($html, 'tindakan-sesi'))->toBe(0);
    $html->assertSee('1 dari 3')->assertSee('Sesi 2 · Besok · 15.00–17.00 WIB');
});

test('a finished programme leaves the agenda and appears once in the history', function () {
    $program = ($this->program)([-3, -2]);

    foreach ($program->kegiatan()->get() as $sesi) {
        app(ReportKegiatan::class)->handle($this->mentor, $sesi, StatusKegiatan::Selesai, 'Selesai.');
    }

    $html = ($this->halaman)();

    // The finished initial training of the school is the other history entry.
    expect(($this->hitung)($html, 'agenda-program'))->toBe(0)
        ->and(($this->hitung)($html, 'riwayat-item'))->toBe(2)
        ->and(substr_count($html->getContent(), 'wire:key="riwayat-awal-'))->toBe(1);
    $html->assertSee('2 sesi');
});

test('initial training is its own read-only entry, never merged with programme sessions', function () {
    ($this->program)([5, 6]);
    // One initial training per school: the open one belongs to another school.
    $lain = Fixtures::sekolah($this->cabang, null, ['nama' => 'SMA Pelatihan Awal Terbuka']);
    Fixtures::kegiatan($lain, $this->mentorLain, [
        'tahap' => Tahap::Awal, 'urutan' => 1, 'nama_sesi' => 'Pelatihan Awal', 'tanggal' => today()->addDays(3)->toDateString(),
        'mentor_pelaksana_id' => null,
    ]);

    $html = ($this->halaman)();

    expect(($this->hitung)($html, 'agenda-program'))->toBe(1)
        ->and(($this->hitung)($html, 'agenda-awal'))->toBe(1);
    $html->assertSee('Pelatihan Awal · semua kelas')->assertSee('status diatur Admin Pusat');
});

test('another mentor programme is not listed', function () {
    ($this->program)([5, 6], $this->mentorLain, 'SMK Milik Mentor Lain');

    // The school name may still appear under the shared initial-training history (every mentor
    // sees every initial training), so check that no programme entry or action is listed.
    $html = ($this->halaman)();
    expect(($this->hitung)($html, 'agenda-program'))->toBe(0)
        ->and(($this->hitung)($html, 'tindakan-koordinasi'))->toBe(0)
        ->and(($this->hitung)($html, 'tindakan-sesi'))->toBe(0);
    $html->assertDontSee('Program Sekolah Mantap · Pengacara Bisnis');
});

test('a programme waiting for the coordination result is a required action', function () {
    app(BuatProgramMantap::class)->handle($this->ap, $this->sekolah, ['kategori_id' => $this->kelas->id, 'mentor_id' => $this->mentor->id]);

    $html = ($this->halaman)();

    expect(($this->hitung)($html, 'tindakan-koordinasi'))->toBe(1);
    $html->assertSee('Koordinasikan dengan sekolah lalu laporkan hasilnya.');
});

test('the mentor updates a session status from the expanded session list', function () {
    $program = ($this->program)([0, 1]);
    $sesi = $program->kegiatan()->orderBy('tanggal')->first();
    $this->actingAs($this->mentor);
    Filament::setCurrentPanel('mentor');

    Livewire::test(KegiatanSaya::class)
        ->callAction('report', data: ['status' => StatusKegiatan::SedangBerlangsung->value, 'catatan' => 'Mulai.', 'version' => $sesi->version], arguments: ['kegiatan' => $sesi->id])
        ->assertHasNoActionErrors()
        ->assertNotified('Status kegiatan diperbarui');

    expect($sesi->fresh()->status)->toBe(StatusKegiatan::SedangBerlangsung)
        ->and(ProgramMantap::find($program->id)->kegiatan()->count())->toBe(2);
});
