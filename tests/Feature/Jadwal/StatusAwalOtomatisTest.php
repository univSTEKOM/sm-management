<?php

/*
 * Initial training status follows its schedule (owner decision 30 Nov 2026, BR-ACT-04 changed).
 */

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Jadwal\Actions\RescheduleKegiatan;
use App\Domain\Laporan\Actions\AdminChangeStatus;
use App\Domain\Laporan\Actions\PerbaruiStatusAwalOtomatis;
use App\Domain\Master\Models\Cabang;
use App\Domain\Shared\Enums\PosisiTahap;
use App\Domain\Shared\Enums\StatusKegiatan;
use App\Domain\Shared\Enums\Tahap;
use App\Http\Middleware\SinkronkanStatusPelatihanAwal;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Tests\Support\Fixtures;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 11, 20)->setTime(7, 0));
    $this->ap = User::factory()->adminPusat()->create();
    $this->mentor = User::factory()->mentor()->create();
    $this->sekolah = Fixtures::sekolah(Cabang::factory()->create(), $this->mentor);
    $this->awal = Fixtures::kegiatan($this->sekolah, $this->mentor, [
        'tahap' => Tahap::Awal, 'tanggal' => '2026-11-21', 'waktu_mulai' => '09:00', 'waktu_selesai' => '12:00',
    ]);
    $this->jalankan = function (string $waktu): StatusKegiatan {
        $this->travelTo(now()->parse($waktu));
        app(PerbaruiStatusAwalOtomatis::class)->handle();

        return $this->awal->fresh()->status;
    };
});

test('BR-ACT-04 the status follows the scheduled date and time', function () {
    expect(($this->jalankan)('2026-11-21 08:59'))->toBe(StatusKegiatan::BelumDimulai)
        ->and(($this->jalankan)('2026-11-21 09:00'))->toBe(StatusKegiatan::SedangBerlangsung)
        ->and($this->sekolah->fresh()->posisi_tahap)->toBe(PosisiTahap::CalonMitra)
        ->and(($this->jalankan)('2026-11-21 12:00'))->toBe(StatusKegiatan::Selesai)
        ->and($this->sekolah->fresh()->posisi_tahap)->toBe(PosisiTahap::MitraBelumTl)
        ->and(AuditLog::where('aksi', 'kegiatan.status_otomatis')->count())->toBe(2);
});

test('BR-ACT-04 Sekolah Mantap sessions stay with their mentor', function () {
    $sesi = Fixtures::kegiatan($this->sekolah, $this->mentor, ['tanggal' => '2026-11-21']);

    ($this->jalankan)('2026-11-25 09:00');

    expect($sesi->fresh()->status)->toBe(StatusKegiatan::BelumDimulai);
});

test('a cancelled training and an archived school are left alone', function () {
    app(AdminChangeStatus::class)->handle($this->ap, $this->awal, StatusKegiatan::Dibatalkan, 'Sekolah mundur');
    expect(($this->jalankan)('2026-11-25 09:00'))->toBe(StatusKegiatan::Dibatalkan);

    $lain = Fixtures::sekolah(Cabang::factory()->create(), $this->mentor, ['diarsipkan_at' => now(), 'alasan_arsip' => 'Mundur']);
    $arsip = Fixtures::kegiatan($lain, $this->mentor, ['tahap' => Tahap::Awal, 'tanggal' => '2026-11-21']);
    ($this->jalankan)('2026-11-26 09:00');
    expect($arsip->fresh()->status)->toBe(StatusKegiatan::BelumDimulai);
});

test('a status set by Admin Pusat holds until the training is rescheduled', function () {
    ($this->jalankan)('2026-11-22 09:00');
    app(AdminChangeStatus::class)->handle($this->ap, $this->awal->fresh(), StatusKegiatan::BelumDimulai, 'Diundur');

    expect(($this->jalankan)('2026-11-22 10:00'))->toBe(StatusKegiatan::BelumDimulai);

    $this->travelTo(now()->parse('2026-11-22 11:00'));
    app(RescheduleKegiatan::class)->handle($this->ap, $this->awal->fresh(), ['tanggal' => '2026-11-28', 'lokasi' => 'Kampus Pusat'], 'Jadwal baru');

    expect(($this->jalankan)('2026-11-28 13:00'))->toBe(StatusKegiatan::Selesai);
});

test('BR-ACT-04 without the scheduler, opening a panel brings the status up to date (at most once a minute)', function () {
    Cache::forget(SinkronkanStatusPelatihanAwal::CACHE_KEY);
    // The test jumps hours ahead; keep the idle timeout (TD-04) from ending the session.
    config(['access.idle_timeout_minutes' => 24 * 60]);
    $this->travelTo(now()->parse('2026-11-21 09:30'));

    $this->actingAs($this->ap)->get('/pusat/jadwal')->assertOk();
    expect($this->awal->fresh()->status)->toBe(StatusKegiatan::SedangBerlangsung);

    // Within the same minute nothing runs again.
    $this->travelTo(now()->parse('2026-11-21 12:00'));
    $this->get('/pusat/jadwal')->assertOk();
    expect($this->awal->fresh()->status)->toBe(StatusKegiatan::SedangBerlangsung);

    $this->travelTo(now()->parse('2026-11-21 12:01:30'));
    $this->get('/pusat/jadwal')->assertOk();
    expect($this->awal->fresh()->status)->toBe(StatusKegiatan::Selesai);
});
