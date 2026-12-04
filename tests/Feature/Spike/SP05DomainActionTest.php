<?php

/*
 * SP-05: domain actions are testable without booting Filament or Livewire.
 * These tests call the actions directly with a user, never through a panel.
 */

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Jadwal\Actions\RescheduleKegiatan;
use App\Domain\Jadwal\Events\JadwalDiubah;
use App\Domain\Laporan\Actions\AdminChangeStatus;
use App\Domain\Laporan\Actions\ReportKegiatan;
use App\Domain\Laporan\Events\StatusKegiatanDiperbarui;
use App\Domain\Laporan\Models\LaporanRevisi;
use App\Domain\Master\Models\Cabang;
use App\Domain\Sertifikat\Models\Sertifikat;
use App\Domain\Shared\Enums\PosisiTahap;
use App\Domain\Shared\Enums\StatusKegiatan;
use App\Domain\Shared\Enums\Tahap;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Tests\Support\Fixtures;

beforeEach(function () {
    $this->cabang = Cabang::factory()->create();
    $this->mentor = User::factory()->mentor()->create();
    $this->ap = User::factory()->adminPusat()->create();
    $this->sekolah = Fixtures::sekolah($this->cabang, $this->mentor);
    $this->kegiatan = Fixtures::kegiatan($this->sekolah, $this->mentor);
});

test('panels are not booted by these tests', function () {
    expect(Filament\Facades\Filament::getCurrentPanel()?->getId())->not->toBe('mentor');
});

test('reschedule writes the schedule, a history version, an audit entry and an event', function () {
    Event::fake([JadwalDiubah::class]);
    $tanggalBaru = now()->addDays(14)->toDateString();

    app(RescheduleKegiatan::class)->handle($this->ap, $this->kegiatan, ['tanggal' => $tanggalBaru, 'waktu_mulai' => '13:00', 'waktu_selesai' => '15:00'], 'Sekolah ujian', 1);

    $kegiatan = $this->kegiatan->fresh();
    $riwayat = $kegiatan->riwayatJadwal()->sole();
    $audit = AuditLog::where('aksi', 'kegiatan.reschedule')->sole();

    expect($kegiatan->tanggal->toDateString())->toBe($tanggalBaru)
        ->and($kegiatan->version)->toBe(2)
        ->and($riwayat->versi)->toBe(1)
        ->and($riwayat->alasan)->toBe('Sekolah ujian')
        ->and($riwayat->sesudah['waktu_mulai'])->toBe('13:00')
        ->and($riwayat->sebelum['tanggal'])->toBe($this->kegiatan->tanggal->toDateString())
        ->and($audit->user_id)->toBe($this->ap->id)
        ->and($audit->role_saat_aksi)->toBe('admin_pusat');

    Event::assertDispatched(JadwalDiubah::class, fn (JadwalDiubah $e) => $e->kegiatan->is($kegiatan));
});

test('reschedule requires a reason', function () {
    expect(fn () => app(RescheduleKegiatan::class)->handle($this->ap, $this->kegiatan, ['tanggal' => now()->addDays(3)->toDateString()], '  '))
        ->toThrow(ValidationException::class);
    expect($this->kegiatan->riwayatJadwal()->count())->toBe(0);
});

test('reschedule ignores fields that are not part of the schedule; mentors are refused', function () {
    $tanggal = now()->addDays(5)->toDateString();

    expect(fn () => app(RescheduleKegiatan::class)->handle($this->mentor, $this->kegiatan, ['tanggal' => $tanggal], 'alasan'))
        ->toThrow(AuthorizationException::class);

    app(RescheduleKegiatan::class)->handle($this->ap, $this->kegiatan, ['tanggal' => $tanggal, 'status' => 'selesai', 'sekolah_id' => 999], 'alasan');

    $kegiatan = $this->kegiatan->fresh();
    expect($kegiatan->status)->toBe(StatusKegiatan::BelumDimulai)
        ->and($kegiatan->sekolah_id)->toBe($this->sekolah->id);
});

test('finished or cancelled activities cannot be rescheduled (BR-ACT-11)', function () {
    $this->kegiatan->update(['status' => StatusKegiatan::Selesai]);

    expect(fn () => app(RescheduleKegiatan::class)->handle($this->ap, $this->kegiatan->fresh(), ['tanggal' => now()->addDay()->toDateString()], 'alasan'))
        ->toThrow(AuthorizationException::class);
});

test('a stale version is rejected (E9)', function () {
    expect(fn () => app(RescheduleKegiatan::class)->handle($this->ap, $this->kegiatan, ['tanggal' => now()->addDays(2)->toDateString()], 'alasan', 99))
        ->toThrow(ValidationException::class);
});

test('an online initial training keeps needing a meeting link when rescheduled (BR-ACT-10)', function () {
    $this->kegiatan->update(['tahap' => Tahap::Awal]);

    expect(fn () => app(RescheduleKegiatan::class)->handle($this->ap, $this->kegiatan->fresh(), ['tautan_pertemuan' => null], 'alasan'))
        ->toThrow(ValidationException::class);
});

test('AC-JTL-09 the meeting link of a follow-up session may be cleared', function () {
    app(RescheduleKegiatan::class)->handle($this->ap, $this->kegiatan, ['tautan_pertemuan' => null], 'Tautan belum tersedia');

    expect($this->kegiatan->fresh()->tautan_pertemuan)->toBeNull();
});

test('admin cabang cannot write mentor reports; superadmin can (matrix, owner decision 30 Nov 2026)', function () {
    $sa = User::factory()->superadmin()->create();
    $ac = User::factory()->adminCabang($this->cabang)->create();

    expect(fn () => app(ReportKegiatan::class)->handle($ac, $this->kegiatan, StatusKegiatan::SedangBerlangsung, 'catatan'))->toThrow(AuthorizationException::class);

    app(ReportKegiatan::class)->handle($sa, $this->kegiatan, StatusKegiatan::SedangBerlangsung, 'catatan');
    expect($this->kegiatan->fresh()->status)->toBe(StatusKegiatan::SedangBerlangsung);
});

test('report needs a note and stores an append-only revision', function () {
    expect(fn () => app(ReportKegiatan::class)->handle($this->mentor, $this->kegiatan, StatusKegiatan::SedangBerlangsung, ' '))
        ->toThrow(ValidationException::class);

    app(ReportKegiatan::class)->handle($this->mentor, $this->kegiatan, StatusKegiatan::SedangBerlangsung, 'Mulai');
    app(ReportKegiatan::class)->handle($this->mentor, $this->kegiatan->fresh(), StatusKegiatan::Dibatalkan, 'Sekolah libur');

    expect(LaporanRevisi::where('kegiatan_id', $this->kegiatan->id)->orderBy('versi')->pluck('versi')->all())->toBe([1, 2])
        ->and($this->kegiatan->fresh()->status)->toBe(StatusKegiatan::Dibatalkan);
    expect(fn () => LaporanRevisi::first()->update(['catatan' => 'ubah']))->toThrow(LogicException::class);
});

test('a future activity cannot be marked done (BR-RPT-07)', function () {
    expect(fn () => app(ReportKegiatan::class)->handle($this->mentor, $this->kegiatan, StatusKegiatan::Selesai, 'Selesai'))
        ->toThrow(ValidationException::class);
});

test('finishing the initial training makes the school a partner and opens its certificate record', function () {
    Event::fake([StatusKegiatanDiperbarui::class]);
    $awal = Fixtures::kegiatan($this->sekolah, $this->mentor, ['tahap' => Tahap::Awal, 'tanggal' => today()->subDay()]);

    app(AdminChangeStatus::class)->handle($this->ap, $awal, StatusKegiatan::Selesai, 'Pelatihan selesai');

    $sekolah = $this->sekolah->fresh();
    expect($sekolah->posisi_tahap)->toBe(PosisiTahap::MitraTl)
        // BR-SCH-02: the initial training date (yesterday) is earlier than the session scheduled today.
        ->and($sekolah->tanggal_mitra->toDateString())->toBe(today()->subDay()->toDateString())
        ->and(Sertifikat::where('sekolah_id', $sekolah->id)->where('tahap', 'awal')->whereNull('link')->exists())->toBeTrue();

    Event::assertDispatched(StatusKegiatanDiperbarui::class, fn ($e) => $e->progress->menjadiMitra);
});

test('E8 / BR-TL-05 revised: a finished initial training can be reverted even when follow-up sessions exist, but not once its certificate is available', function () {
    // $this->kegiatan is a follow-up session: it no longer depends on the initial training.
    $awal = Fixtures::kegiatan($this->sekolah, $this->mentor, ['tahap' => Tahap::Awal, 'tanggal' => today()->subDay()]);
    app(AdminChangeStatus::class)->handle($this->ap, $awal, StatusKegiatan::Selesai);

    app(AdminChangeStatus::class)->handle($this->ap, $awal->fresh(), StatusKegiatan::Dibatalkan, 'Salah input');
    $sekolah = $this->sekolah->fresh();

    expect($awal->fresh()->status)->toBe(StatusKegiatan::Dibatalkan)
        // Still a partner through its Sekolah Mantap schedule, now dated by that schedule.
        ->and($sekolah->tanggal_mitra?->toDateString())->toBe($this->kegiatan->created_at->toDateString())
        ->and($sekolah->posisi_tahap)->toBe(PosisiTahap::MitraTl)
        ->and($this->kegiatan->fresh()->status)->toBe($this->kegiatan->status);

    // BR-AWL-04: an available certificate still locks the finished status.
    $awalLain = Fixtures::kegiatan($this->sekolah, $this->mentor, ['tahap' => Tahap::Awal, 'urutan' => 999, 'tanggal' => today()->subDay()]);
    app(AdminChangeStatus::class)->handle($this->ap, $awalLain, StatusKegiatan::Selesai);
    Sertifikat::where('sekolah_id', $this->sekolah->id)->where('tahap', Tahap::Awal->value)
        ->update(['link' => 'https://drive.example.test/awal.pdf', 'status_proses' => 'tersedia']);

    expect(fn () => app(AdminChangeStatus::class)->handle($this->ap, $awalLain->fresh(), StatusKegiatan::Dibatalkan, 'Salah input'))
        ->toThrow(ValidationException::class, 'sertifikat sudah tersedia');
});

test('BR-ACT-04 initial training status is set by Admin Pusat (and Superadmin), never by a mentor', function () {
    $awal = Fixtures::kegiatan($this->sekolah, $this->mentor, ['tahap' => Tahap::Awal, 'tanggal' => today()->subDay()]);
    $sa = User::factory()->superadmin()->create();

    expect(fn () => app(ReportKegiatan::class)->handle($this->mentor, $awal, StatusKegiatan::Selesai, 'x'))->toThrow(AuthorizationException::class);
    expect(fn () => app(AdminChangeStatus::class)->handle($this->ap, $awal, StatusKegiatan::Dibatalkan, ' '))->toThrow(ValidationException::class);
    expect(fn () => app(AdminChangeStatus::class)->handle($this->ap, $this->kegiatan, StatusKegiatan::Dibatalkan, 'x'))->toThrow(ValidationException::class);

    app(AdminChangeStatus::class)->handle($this->ap, $awal, StatusKegiatan::Selesai);

    $revisi = LaporanRevisi::where('kegiatan_id', $awal->id)->sole();
    expect($revisi->peran_penulis)->toBe('admin_pusat')
        ->and($revisi->catatan)->toBe(AdminChangeStatus::CATATAN_SELESAI)
        ->and($awal->fresh()->status)->toBe(StatusKegiatan::Selesai);

    // Owner decision 30 Nov 2026: Superadmin has full access; the revision keeps the admin path
    // (peran_penulis = admin_pusat) and the real author in ditulis_oleh.
    // Another school: here a follow-up session exists, so reverting is refused (E8).
    $awalLain = Fixtures::kegiatan(Fixtures::sekolah($this->cabang, $this->mentor), $this->mentor, ['tahap' => Tahap::Awal, 'tanggal' => today()->subDay()]);
    app(AdminChangeStatus::class)->handle($sa, $awalLain, StatusKegiatan::Dibatalkan, 'Sekolah mundur');
    $revisiSa = LaporanRevisi::where('kegiatan_id', $awalLain->id)->sole();
    expect($revisiSa->ditulis_oleh)->toBe($sa->id)
        ->and($revisiSa->peran_penulis)->toBe('admin_pusat')
        ->and($awalLain->fresh()->status)->toBe(StatusKegiatan::Dibatalkan);
});
