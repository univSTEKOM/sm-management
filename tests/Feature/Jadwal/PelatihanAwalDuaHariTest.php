<?php

/*
 * Owner decision 2 Dec 2026: Pelatihan Awal lasts 2 days (may become 1 day), chosen per schedule;
 * day 2 has its own date and hours. It stays one activity per school.
 */

use App\Domain\Jadwal\Actions\CreateJadwalAwal;
use App\Domain\Jadwal\Actions\RescheduleKegiatan;
use App\Domain\Jadwal\Support\KalenderEvent;
use App\Domain\Laporan\Actions\PerbaruiStatusAwalOtomatis;
use App\Domain\Master\Models\AppSetting;
use App\Domain\Master\Models\Cabang;
use App\Domain\Master\Models\JenisKegiatan;
use App\Domain\Master\Models\MetodeKegiatan;
use App\Domain\Shared\Enums\StatusKegiatan;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Tests\Support\Fixtures;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 12, 2)->setTime(7, 0));
    $this->ap = User::factory()->adminPusat()->create();
    $this->sekolah = Fixtures::sekolah(Cabang::factory()->create());
    JenisKegiatan::firstOrCreate(['nama' => 'Pelatihan']);
    MetodeKegiatan::create(['nama' => 'Offline', 'butuh_lokasi' => true]);
    AppSetting::create(['key' => AppSetting::LOKASI_KAMPUS_PUSAT, 'value' => 'Kampus Pusat']);

    $this->buat = fn (array $o = []) => app(CreateJadwalAwal::class)->handle($this->ap, $this->sekolah, $o + [
        'tanggal' => '2026-12-10', 'waktu_mulai' => '08:00', 'waktu_selesai' => '15:00',
        'lama_hari' => 2, 'tanggal_hari2' => '2026-12-11', 'waktu_mulai_hari2' => '08:00', 'waktu_selesai_hari2' => '12:00',
    ]);
    $this->jalankan = function ($awal, string $waktu): StatusKegiatan {
        $this->travelTo(now()->parse($waktu));
        app(PerbaruiStatusAwalOtomatis::class)->handle();

        return $awal->fresh()->status;
    };
});

test('a 2-day initial training is one activity with its own day-2 hours', function () {
    $awal = ($this->buat)();

    expect($awal->jumlahHari())->toBe(2)
        ->and($awal->tanggal_hari2->toDateString())->toBe('2026-12-11')
        ->and(substr($awal->waktu_selesai_hari2, 0, 5))->toBe('12:00')
        ->and($this->sekolah->kegiatan()->count())->toBe(1)
        ->and($awal->ringkasanJadwal())->toContain('08.00–15.00 WIB & ')->toContain('08.00–12.00 WIB');
});

test('one day stays possible and is the default without lama_hari', function () {
    $awal = ($this->buat)(['lama_hari' => 1]);

    expect($awal->jumlahHari())->toBe(1)->and($awal->tanggal_hari2)->toBeNull();
});

test('day 2 must come after day 1 and end after it starts', function (array $salah) {
    expect(fn () => ($this->buat)($salah))->toThrow(ValidationException::class);
})->with([
    'same day' => [['tanggal_hari2' => '2026-12-10']],
    'before day 1' => [['tanggal_hari2' => '2026-12-09']],
    'end before start' => [['waktu_mulai_hari2' => '13:00', 'waktu_selesai_hari2' => '12:00']],
    'missing hours' => [['waktu_mulai_hari2' => null]],
]);

test('BR-ACT-04 the status runs from the start of day 1 to the end of day 2', function () {
    $awal = ($this->buat)();

    expect(($this->jalankan)($awal, '2026-12-10 07:59'))->toBe(StatusKegiatan::BelumDimulai)
        ->and(($this->jalankan)($awal, '2026-12-10 08:00'))->toBe(StatusKegiatan::SedangBerlangsung)
        // Evening between the days: still running, not finished.
        ->and(($this->jalankan)($awal, '2026-12-10 20:00'))->toBe(StatusKegiatan::SedangBerlangsung)
        ->and(($this->jalankan)($awal, '2026-12-11 11:59'))->toBe(StatusKegiatan::SedangBerlangsung)
        ->and(($this->jalankan)($awal, '2026-12-11 12:00'))->toBe(StatusKegiatan::Selesai);
});

test('rescheduling switches between 1 and 2 days and keeps the history', function () {
    $awal = ($this->buat)();

    $satu = app(RescheduleKegiatan::class)->handle($this->ap, $awal, ['lama_hari' => 1], 'Dipadatkan jadi satu hari');
    expect($satu->jumlahHari())->toBe(1);

    $dua = app(RescheduleKegiatan::class)->handle($this->ap, $satu->fresh(), [
        'lama_hari' => 2, 'tanggal_hari2' => '2026-12-14', 'waktu_mulai_hari2' => '09:00', 'waktu_selesai_hari2' => '11:00',
    ], 'Kembali dua hari');

    expect($dua->tanggal_hari2->toDateString())->toBe('2026-12-14')
        ->and($dua->riwayatJadwal()->count())->toBe(2);
});

test('moving day 1 past a kept day 2 is refused', function () {
    $awal = ($this->buat)();

    expect(fn () => app(RescheduleKegiatan::class)->handle($this->ap, $awal, ['tanggal' => '2026-12-12'], 'Geser'))
        ->toThrow(ValidationException::class, 'hari ke-2');
});

test('the calendar shows both days', function () {
    $awal = ($this->buat)()->load('sekolah', 'mentorPelaksana');

    $events = KalenderEvent::semua($awal);

    expect($events)->toHaveCount(2)
        ->and($events[1]['id'])->toBe($awal->id.'-hari2')
        ->and($events[1]['start'])->toBe('2026-12-11T08:00:00')
        ->and($events[1]['end'])->toBe('2026-12-11T12:00:00');
});
