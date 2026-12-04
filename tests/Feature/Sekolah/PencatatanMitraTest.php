<?php

/*
 * Partner registration (owner decision 4 Dec 2026, BR-SCH-02 revised; BR-TL-05 revised):
 *  1. initial training Selesai: partner on the initial training's date;
 *  2. Pelatihan Sekolah Mantap only: partner when the first session is scheduled (date it was set);
 *  both: the earlier date. Cancelled sessions never count. Dashboard and klasemen follow tanggal_mitra.
 */

use App\Domain\Jadwal\Actions\CreateSesiTindakLanjut;
use App\Domain\Laporan\Actions\AdminChangeStatus;
use App\Domain\Laporan\Actions\ReportKegiatan;
use App\Domain\Master\Models\Cabang;
use App\Domain\Master\Models\JenisKegiatan;
use App\Domain\Master\Models\KategoriPelatihan;
use App\Domain\Master\Models\MetodeKegiatan;
use App\Domain\Program\Actions\BuatProgramMantap;
use App\Domain\Program\Actions\LaporkanKoordinasi;
use App\Domain\Program\Actions\TetapkanJadwalProgram;
use App\Domain\Sekolah\Models\Sekolah;
use App\Domain\Sekolah\Support\KlasemenKategori;
use App\Domain\Shared\Enums\PosisiTahap;
use App\Domain\Shared\Enums\StatusKegiatan;
use App\Domain\Shared\Enums\Tahap;
use App\Filament\Widgets\SekolahMitraStats;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Fixtures;

beforeEach(function () {
    $this->cabang = Cabang::factory()->create();
    $this->ap = User::factory()->adminPusat()->create();
    $this->mentor = User::factory()->mentor()->create();
    $this->sekolah = Fixtures::sekolah($this->cabang, $this->mentor);
    $this->jenis = JenisKegiatan::firstOrCreate(['nama' => 'Pelatihan']);
    $this->online = MetodeKegiatan::firstOrCreate(['nama' => 'Online'], ['butuh_tautan' => true]);
    $this->kelas = KategoriPelatihan::create(['nama' => 'Literasi Digital']);

    // A session scheduled on $hari (created_at), held two weeks later.
    $this->sesiPada = function (string $hari, ?Sekolah $sekolah = null) {
        $this->travelTo(now()->parse($hari.' 10:00'));
        $sesi = app(CreateSesiTindakLanjut::class)->handle($this->ap, $sekolah ?? $this->sekolah, [
            'tanggal' => now()->addWeeks(2)->toDateString(), 'waktu_mulai' => '13:00', 'waktu_selesai' => '15:00',
            'jenis_kegiatan_id' => $this->jenis->id, 'metode_id' => $this->online->id,
        ]);
        $this->travelBack();

        return $sesi;
    };
    $this->batal = fn ($sesi) => app(ReportKegiatan::class)->handle($this->mentor, $sesi->fresh(), StatusKegiatan::Dibatalkan, 'Sekolah libur');
    $this->awalSelesai = function (string $tanggal, ?Sekolah $sekolah = null) {
        $awal = Fixtures::kegiatan($sekolah ?? $this->sekolah, $this->mentor, ['tahap' => Tahap::Awal, 'urutan' => 1, 'nama_sesi' => 'Pelatihan Awal', 'tanggal' => $tanggal]);

        return app(AdminChangeStatus::class)->handle($this->ap, $awal, StatusKegiatan::Selesai);
    };
    $this->tanggalMitra = fn (?Sekolah $sekolah = null) => ($sekolah ?? $this->sekolah)->fresh()->tanggal_mitra?->toDateString();
    $this->stats = function () {
        $this->actingAs($this->ap);
        Filament::setCurrentPanel('pusat');

        return collect((fn () => $this->getStats())->call(Livewire::test(SekolahMitraStats::class)->instance()))
            ->mapWithKeys(fn ($s) => [(string) $s->getLabel() => $s->getValue()]);
    };
});

describe('jalur 1: Pelatihan Awal Selesai', function () {
    test('BR-SCH-02 the school is a partner on the initial training date, without any Sekolah Mantap session', function () {
        ($this->awalSelesai)('2026-11-10');

        expect(($this->tanggalMitra)())->toBe('2026-11-10')
            ->and($this->sekolah->fresh()->posisi_tahap)->toBe(PosisiTahap::MitraBelumTl);
    });

    test('BR-SCH-02 a later first session keeps the initial training date; cancelling it keeps the partner', function () {
        ($this->awalSelesai)('2026-11-10');
        $sesi = ($this->sesiPada)('2026-11-20');

        expect(($this->tanggalMitra)())->toBe('2026-11-10');

        ($this->batal)($sesi);
        expect(($this->tanggalMitra)())->toBe('2026-11-10')
            ->and($this->sekolah->fresh()->posisi_tahap)->toBe(PosisiTahap::MitraBelumTl);
    });
});

describe('jalur 2: hanya Pelatihan Sekolah Mantap', function () {
    test('BR-SCH-02 the school is a partner on the day its first session is scheduled, not the day it is held', function () {
        ($this->sesiPada)('2026-11-15');

        expect(($this->tanggalMitra)())->toBe('2026-11-15')
            ->and($this->sekolah->fresh()->posisi_tahap)->toBe(PosisiTahap::MitraTl);
    });

    test('BR-SCH-02 a second session does not move the date', function () {
        ($this->sesiPada)('2026-11-15');
        ($this->sesiPada)('2026-11-25');

        expect(($this->tanggalMitra)())->toBe('2026-11-15');
    });

    test('BR-SCH-02 cancelling the first session moves the date to the first session still standing; cancelling all removes the partner', function () {
        $pertama = ($this->sesiPada)('2026-11-15');
        $kedua = ($this->sesiPada)('2026-11-25');

        ($this->batal)($pertama);
        expect(($this->tanggalMitra)())->toBe('2026-11-25')
            ->and($this->sekolah->fresh()->posisi_tahap)->toBe(PosisiTahap::MitraTl);

        ($this->batal)($kedua);
        expect(($this->tanggalMitra)())->toBeNull()
            ->and($this->sekolah->fresh()->posisi_tahap)->toBe(PosisiTahap::CalonMitra);

        // A new session records the partner again on its own scheduling day.
        ($this->sesiPada)('2026-12-01');
        expect(($this->tanggalMitra)())->toBe('2026-12-01');
    });

    test('BR-SCH-02 a programme without a schedule does not make a partner; setting its schedule does', function () {
        $program = app(BuatProgramMantap::class)->handle($this->ap, $this->sekolah, ['kategori_id' => $this->kelas->id, 'mentor_id' => $this->mentor->id]);
        expect(($this->tanggalMitra)())->toBeNull();

        app(LaporkanKoordinasi::class)->handle($this->mentor, $program, [
            'bersedia' => true, 'jadwal_diinginkan' => 'Sabtu', 'waktu_diinginkan' => '09.00', 'jumlah_sesi_diusulkan' => 1, 'catatan' => 'OK',
        ]);
        app(TetapkanJadwalProgram::class)->handle($this->ap, $program->refresh(), [
            'jumlah_sesi' => 1, 'jenis_kegiatan_id' => $this->jenis->id,
            'sesi' => [['tanggal' => now()->addWeek()->toDateString(), 'waktu_mulai' => '09:00', 'waktu_selesai' => '11:00', 'metode_id' => $this->online->id]],
        ]);

        expect(($this->tanggalMitra)())->toBe(today()->toDateString());
    });
});

describe('kedua jalur', function () {
    test('BR-SCH-02 a session scheduled before the initial training is done keeps the earlier date; cancelling it falls back to the initial training', function () {
        $sesi = ($this->sesiPada)('2026-11-05');
        ($this->awalSelesai)('2026-11-12');

        expect(($this->tanggalMitra)())->toBe('2026-11-05');

        ($this->batal)($sesi);
        expect(($this->tanggalMitra)())->toBe('2026-11-12');
    });
});

describe('dashboard dan klasemen', function () {
    test('stats: both paths count as Mitra resmi, the rest as Calon mitra', function () {
        $jalur1 = Fixtures::sekolah($this->cabang, $this->mentor);
        ($this->awalSelesai)('2026-11-10', $jalur1);
        ($this->sesiPada)('2026-11-15'); // $this->sekolah: jalur 2
        $calon = Fixtures::sekolah($this->cabang, $this->mentor);
        ($this->sesiPada)('2026-11-16', $calon);
        ($this->batal)($calon->kegiatan()->sole());

        $stats = ($this->stats)();

        expect($stats['Sekolah aktif'])->toBe(3)
            ->and($stats['Mitra resmi'])->toBe(2)
            ->and($stats['Calon mitra'])->toBe(1);
    });

    test('BR-RNK-04 the klasemen counts a scheduled class at a school that went straight to Sekolah Mantap', function () {
        $program = app(BuatProgramMantap::class)->handle($this->ap, $this->sekolah, ['kategori_id' => $this->kelas->id, 'mentor_id' => $this->mentor->id]);
        expect(KlasemenKategori::handle($this->ap)->keyBy('nama')['Literasi Digital']['jumlah'])->toBe(0);

        app(LaporkanKoordinasi::class)->handle($this->mentor, $program, [
            'bersedia' => true, 'jadwal_diinginkan' => 'Sabtu', 'waktu_diinginkan' => '09.00', 'jumlah_sesi_diusulkan' => 1, 'catatan' => 'OK',
        ]);
        app(TetapkanJadwalProgram::class)->handle($this->ap, $program->refresh(), [
            'jumlah_sesi' => 1, 'jenis_kegiatan_id' => $this->jenis->id,
            'sesi' => [['tanggal' => now()->addWeek()->toDateString(), 'waktu_mulai' => '09:00', 'waktu_selesai' => '11:00', 'metode_id' => $this->online->id]],
        ]);

        expect(KlasemenKategori::handle($this->ap)->keyBy('nama')['Literasi Digital']['jumlah'])->toBe(1);
    });
});

describe('migration 2026_12_04_000001_recompute_tanggal_mitra', function () {
    test('recomputes only the derived column from both paths, is idempotent, and down restores the old meaning', function () {
        $migration = require database_path('migrations/2026_12_04_000001_recompute_tanggal_mitra.php');
        $mentor = $this->mentor;

        // Jalur 1 only, stale value.
        $awalSaja = Fixtures::sekolah($this->cabang, null, ['tanggal_mitra' => '2020-01-01']);
        Fixtures::kegiatan($awalSaja, $mentor, ['tahap' => Tahap::Awal, 'tanggal' => '2026-10-01', 'status' => StatusKegiatan::Selesai]);
        // Jalur 2 only, never recorded.
        $tlSaja = Fixtures::sekolah($this->cabang);
        $tl = Fixtures::kegiatan($tlSaja, $mentor);
        DB::table('kegiatan')->where('id', $tl->id)->update(['created_at' => '2026-11-03 08:00:00']);
        // Both: the earlier date counts; a cancelled earlier session is ignored.
        $keduanya = Fixtures::sekolah($this->cabang);
        Fixtures::kegiatan($keduanya, $mentor, ['tahap' => Tahap::Awal, 'tanggal' => '2026-10-20', 'status' => StatusKegiatan::Selesai]);
        $batal = Fixtures::kegiatan($keduanya, $mentor, ['status' => StatusKegiatan::Dibatalkan]);
        DB::table('kegiatan')->where('id', $batal->id)->update(['created_at' => '2026-09-01 08:00:00']);
        $tlKemudian = Fixtures::kegiatan($keduanya, $mentor);
        DB::table('kegiatan')->where('id', $tlKemudian->id)->update(['created_at' => '2026-11-01 08:00:00']);
        // Neither: a wrong value is cleared; an unfinished initial training does not count.
        $calon = Fixtures::sekolah($this->cabang, null, ['tanggal_mitra' => '2026-01-01']);
        Fixtures::kegiatan($calon, $mentor, ['tahap' => Tahap::Awal, 'tanggal' => '2026-10-01']);

        $kegiatanSebelum = DB::table('kegiatan')->orderBy('id')->get()->toJson();

        $migration->up();
        $hasil = fn () => [($this->tanggalMitra)($awalSaja), ($this->tanggalMitra)($tlSaja), ($this->tanggalMitra)($keduanya), ($this->tanggalMitra)($calon)];

        expect($hasil())->toBe(['2026-10-01', '2026-11-03', '2026-10-20', null])
            ->and(DB::table('kegiatan')->orderBy('id')->get()->toJson())->toBe($kegiatanSebelum);

        $migration->up();
        expect($hasil())->toBe(['2026-10-01', '2026-11-03', '2026-10-20', null]);

        $migration->down();
        expect($hasil())->toBe(['2026-10-01', null, '2026-10-20', null]);
    });
});
