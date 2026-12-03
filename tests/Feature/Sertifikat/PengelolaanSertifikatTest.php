<?php

/*
 * Pengelolaan Sertifikat (owner decision 1 Dec 2026, PHASE_LOG): attendance recap from Superadmin to
 * Admin Sertifikat, processing status, SPS links and history, per certificate unit
 * (FR-CRT-01..05, BR-CRT-06 revised, AC-CRT-01 revised). Units: one Pelatihan Awal per school and
 * one per finished Program Sekolah Mantap; each has one recap file and one SPS link (2 Dec 2026:
 * the SPS of Pelatihan Awal holds both the Beasiswa and the Pelatihan certificates).
 */

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Laporan\Actions\AdminChangeStatus;
use App\Domain\Laporan\Actions\PerbaruiStatusAwalOtomatis;
use App\Domain\Laporan\Actions\ReportKegiatan;
use App\Domain\Master\Models\Cabang;
use App\Domain\Master\Models\JenisKegiatan;
use App\Domain\Master\Models\KategoriPelatihan;
use App\Domain\Master\Models\MetodeKegiatan;
use App\Domain\Program\Actions\BuatProgramMantap;
use App\Domain\Program\Actions\LaporkanKoordinasi;
use App\Domain\Program\Actions\TetapkanJadwalProgram;
use App\Domain\Program\Enums\StatusProgram;
use App\Domain\Program\Models\ProgramMantap;
use App\Domain\Sekolah\Models\Sekolah;
use App\Domain\Sertifikat\Actions\SimpanLinkSertifikat;
use App\Domain\Sertifikat\Actions\UnggahRekapPresensi;
use App\Domain\Sertifikat\Enums\AksiRiwayatSertifikat;
use App\Domain\Sertifikat\Enums\StatusProsesSertifikat;
use App\Domain\Sertifikat\Models\Sertifikat;
use App\Domain\Sertifikat\Models\SertifikatRekap;
use App\Domain\Sertifikat\Models\SertifikatRiwayat;
use App\Domain\Shared\Enums\StatusKegiatan;
use App\Domain\Shared\Enums\StatusSertifikat;
use App\Domain\Shared\Enums\Tahap;
use App\Filament\Admin\Resources\Sertifikats\Pages\ListSertifikats;
use App\Filament\Admin\Resources\Sertifikats\Pages\ViewSertifikat;
use App\Filament\Admin\Resources\Sertifikats\SertifikatResource;
use App\Models\User;
use App\Support\Progress\ProgressRecalculator;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\Fixtures;

beforeEach(function () {
    Storage::fake('local');

    $this->cabang = Cabang::factory()->create();
    $this->sa = User::factory()->superadmin()->create();
    $this->ap = User::factory()->adminPusat()->create();
    $this->as = User::factory()->adminSertifikat()->create();
    $this->ac = User::factory()->adminCabang($this->cabang)->create();
    $this->mentor = User::factory()->mentor()->create();

    $this->sekolah = Fixtures::sekolah($this->cabang, null, ['nama' => 'SMA Negeri Sertifikat']);
    $this->awal = Fixtures::kegiatan($this->sekolah, $this->mentor, [
        'tahap' => Tahap::Awal, 'urutan' => 1, 'nama_sesi' => 'Pelatihan Awal',
        'status' => StatusKegiatan::Selesai, 'tanggal' => today()->subDays(3)->toDateString(),
    ]);
    DB::transaction(fn () => ProgressRecalculator::forSekolah($this->sekolah));
    $this->sertifikat = Sertifikat::query()->where('sekolah_id', $this->sekolah->id)->where('tahap', Tahap::Awal->value)->sole();

    $this->unggah = function (User $actor, string $nama = 'rekap presensi.xlsx', ?Sertifikat $sertifikat = null): SertifikatRekap {
        $path = SertifikatRekap::DIREKTORI.'/'.Str::random(10).'.'.pathinfo($nama, PATHINFO_EXTENSION);
        Storage::disk('local')->put($path, 'nama,hadir');

        return app(UnggahRekapPresensi::class)->handle($actor, ($sertifikat ?? $this->sertifikat)->fresh(), $path, $nama, 10);
    };
    // Downloads go through the real endpoint: the status change lives there (owner decision 2 Dec 2026).
    $this->unduh = fn (User $actor, ?SertifikatRekap $rekap = null) => $this->actingAs($actor)
        ->get(route('rekap-presensi.download', $rekap ?? $this->sertifikat->fresh()->rekapTerkini));
    $this->link = fn (string $link, ?User $actor = null, ?Sertifikat $sertifikat = null) => app(SimpanLinkSertifikat::class)
        ->handle($actor ?? $this->as, ($sertifikat ?? $this->sertifikat)->fresh(), $link);
    $this->panel = function (User $user, ?string $panel = null) {
        $this->actingAs($user);
        Filament::setCurrentPanel($panel ?? $user->role->panelId());
    };

    // A finished Program Sekolah Mantap with two sessions (owner decision 28 Nov 2026 flow).
    $this->programSelesai = function (string $kelas = 'Literasi Digital'): ProgramMantap {
        $kategori = KategoriPelatihan::firstOrCreate(['nama' => $kelas]);
        $jenis = JenisKegiatan::firstOrCreate(['nama' => 'Pelatihan']);
        $metode = MetodeKegiatan::firstOrCreate(['nama' => 'Online'], ['butuh_tautan' => true]);

        $program = app(BuatProgramMantap::class)->handle($this->ap, $this->sekolah, ['kategori_id' => $kategori->id, 'mentor_id' => $this->mentor->id]);
        app(LaporkanKoordinasi::class)->handle($this->mentor, $program, [
            'bersedia' => true, 'jadwal_diinginkan' => 'Sabtu', 'waktu_diinginkan' => '09.00',
            'jumlah_sesi_diusulkan' => 2, 'catatan' => 'Siap.',
        ]);
        $sesi = fn (int $hari) => ['tanggal' => today()->subDays($hari)->toDateString(), 'waktu_mulai' => '09:00', 'waktu_selesai' => '11:00', 'metode_id' => $metode->id];
        $program = app(TetapkanJadwalProgram::class)->handle($this->ap, $program->refresh(),
            ['jumlah_sesi' => 2, 'jenis_kegiatan_id' => $jenis->id, 'sesi' => [$sesi(2), $sesi(1)]]);

        foreach ($program->kegiatan()->get() as $kegiatan) {
            app(ReportKegiatan::class)->handle($this->mentor, $kegiatan, StatusKegiatan::Selesai, 'Selesai.');
        }

        return $program->refresh();
    };
});

describe('certificate units (owner decision 1 Dec 2026)', function () {
    test('FR-CRT-01 a finished initial training has one record waiting for the recap, linked to the schedule', function () {
        expect($this->sertifikat->status_proses)->toBe(StatusProsesSertifikat::MenungguRekap)
            ->and($this->sertifikat->kegiatan_acuan_id)->toBe($this->awal->id)
            ->and($this->sertifikat->program_id)->toBeNull()
            ->and($this->sertifikat->jenisDiterbitkan())->toContain('Sertifikat Beasiswa dan Sertifikat Pelatihan')
            ->and($this->sertifikat->kelasLabel())->toBe('Pelatihan Awal (semua kelas)')
            ->and($this->sertifikat->mentorLabel())->toBe($this->mentor->name);
    });

    test('BR-CRT-06 a programme gets one record when its last session is done, never one per session', function () {
        $program = ($this->programSelesai)();

        $sertifikat = Sertifikat::query()->where('program_id', $program->id)->sole();
        $terakhir = $program->kegiatan()->reorder()->orderByDesc('tanggal')->first();

        expect($program->status)->toBe(StatusProgram::Selesai)
            ->and($sertifikat->tahap)->toBe(Tahap::TindakLanjut)
            ->and($sertifikat->kegiatan_acuan_id)->toBe($terakhir->id)
            ->and($sertifikat->jenisDiterbitkan())->toBe('Sertifikat Pelatihan')
            ->and($sertifikat->kelasLabel())->toBe('Literasi Digital')
            ->and($sertifikat->mentorLabel())->toBe($this->mentor->name)
            ->and(Sertifikat::query()->where('sekolah_id', $this->sekolah->id)->count())->toBe(2);
    });

    test('BR-CRT-06 an unfinished programme has no record', function () {
        $kategori = KategoriPelatihan::firstOrCreate(['nama' => 'Numerasi']);
        app(BuatProgramMantap::class)->handle($this->ap, $this->sekolah, ['kategori_id' => $kategori->id, 'mentor_id' => $this->mentor->id]);

        expect(Sertifikat::query()->whereNotNull('program_id')->count())->toBe(0);
    });

    test('two programmes of different classes give two records for one school', function () {
        ($this->programSelesai)('Literasi Digital');
        ($this->programSelesai)('Numerasi');

        expect(Sertifikat::query()->whereNotNull('program_id')->where('sekolah_id', $this->sekolah->id)->count())->toBe(2);
    });

    test('the database refuses a second initial-training record and a second record per programme', function () {
        expect(fn () => DB::transaction(fn () => Sertifikat::create([
            'sekolah_id' => $this->sekolah->id, 'tahap' => Tahap::Awal->value, 'kegiatan_acuan_id' => $this->awal->id,
        ])))->toThrow(QueryException::class);

        $program = ($this->programSelesai)();

        expect(fn () => DB::transaction(fn () => Sertifikat::create([
            'sekolah_id' => $this->sekolah->id, 'tahap' => Tahap::TindakLanjut->value, 'program_id' => $program->id,
            'kegiatan_acuan_id' => $program->kegiatan()->first()->id,
        ])))->toThrow(QueryException::class);
    });
});

test('owner clarification 2 Dec 2026: one SPS link column per record, no separate beasiswa link', function () {
    expect(Schema::hasColumn('sertifikat', 'link'))->toBeTrue()
        ->and(Schema::hasColumn('sertifikat', 'link_beasiswa'))->toBeFalse()
        ->and(Schema::hasColumn('sertifikat_riwayat', 'jenis'))->toBeFalse();
});

describe('Pelatihan Awal follows its schedule (owner decision 2 Dec 2026)', function () {
    beforeEach(function () {
        $this->baru = Fixtures::sekolah($this->cabang, null, ['nama' => 'SMP Jadwal Otomatis']);
        $this->jadwal = Fixtures::kegiatan($this->baru, $this->mentor, [
            'tahap' => Tahap::Awal, 'urutan' => 1, 'nama_sesi' => 'Pelatihan Awal',
            'status' => StatusKegiatan::BelumDimulai, 'tanggal' => today()->toDateString(),
            'waktu_mulai' => '09:00', 'waktu_selesai' => '11:00',
        ]);
        $this->barisBaru = fn () => SertifikatResource::getEloquentQuery()->where('sertifikat.sekolah_id', $this->baru->id);
        $this->actingAs($this->as);
    });

    test('the record appears by itself once the scheduler marks the training finished', function () {
        $this->travelTo(today()->setTime(10, 0));
        app(PerbaruiStatusAwalOtomatis::class)->handle();

        expect($this->jadwal->fresh()->status)->toBe(StatusKegiatan::SedangBerlangsung)
            ->and(($this->barisBaru)()->exists())->toBeFalse();

        $this->travelTo(today()->setTime(11, 0));
        app(PerbaruiStatusAwalOtomatis::class)->handle();
        $sertifikat = ($this->barisBaru)()->sole();

        expect($this->jadwal->fresh()->status)->toBe(StatusKegiatan::Selesai)
            ->and($sertifikat->kegiatan_acuan_id)->toBe($this->jadwal->id)
            ->and($sertifikat->status_proses)->toBe(StatusProsesSertifikat::MenungguRekap);
    });

    test('a training reverted from finished leaves the list without losing its recap, and returns when finished again', function () {
        $this->travelTo(today()->setTime(12, 0));
        app(PerbaruiStatusAwalOtomatis::class)->handle();
        $sertifikat = ($this->barisBaru)()->sole();
        ($this->unggah)($this->sa, 'rekap.pdf', $sertifikat);

        app(AdminChangeStatus::class)->handle($this->sa, $this->jadwal->fresh(), StatusKegiatan::Dibatalkan, 'Salah input.');

        expect(($this->barisBaru)()->exists())->toBeFalse()
            ->and(Sertifikat::query()->whereKey($sertifikat->id)->exists())->toBeTrue();
        $this->get("/sertifikat/pengelolaan-sertifikat/{$sertifikat->id}")->assertNotFound();

        $pengganti = Fixtures::kegiatan($this->baru, $this->mentor, [
            'tahap' => Tahap::Awal, 'urutan' => 2, 'nama_sesi' => 'Pelatihan Awal',
            'status' => StatusKegiatan::Selesai, 'tanggal' => today()->toDateString(),
        ]);
        DB::transaction(fn () => ProgressRecalculator::forSekolah($this->baru));
        $kembali = ($this->barisBaru)()->sole();

        expect($kembali->id)->toBe($sertifikat->id)
            ->and($kembali->kegiatan_acuan_id)->toBe($pengganti->id)
            ->and($kembali->rekapTerkini->nama_asli)->toBe('rekap.pdf');
    });
});

describe('rekap presensi', function () {
    test('superadmin uploads; the first upload makes the recap available and notifies admin sertifikat', function () {
        $rekap = ($this->unggah)($this->sa);
        $sertifikat = $this->sertifikat->fresh();

        expect($rekap->versi)->toBe(1)
            ->and($rekap->diunggah_oleh)->toBe($this->sa->id)
            ->and($sertifikat->status_proses)->toBe(StatusProsesSertifikat::RekapTersedia)
            ->and($sertifikat->riwayat()->pluck('aksi')->all())->toBe([AksiRiwayatSertifikat::RekapUnggah, AksiRiwayatSertifikat::Status])
            ->and(AuditLog::where('aksi', 'sertifikat.rekap_unggah')->exists())->toBeTrue()
            ->and($this->as->notifications()->where('data->title', 'Rekap presensi tersedia')->count())->toBe(1)
            ->and($this->ap->notifications()->count())->toBe(0)
            ->and($this->sa->notifications()->count())->toBe(0);
    });

    test('replacing after processing started keeps the stage and the work history, and is flagged for review', function () {
        $lama = ($this->unggah)($this->sa, 'rekap-salah.pdf');
        ($this->unduh)($this->as)->assertOk();
        $jumlahRiwayat = $this->sertifikat->riwayat()->count();
        $baru = ($this->unggah)($this->sa, 'rekap-benar.csv');
        $sertifikat = $this->sertifikat->fresh();
        $ganti = $sertifikat->riwayat()->where('aksi', AksiRiwayatSertifikat::RekapGanti->value)->sole();

        expect($baru->versi)->toBe(2)
            ->and($sertifikat->rekapTerkini->id)->toBe($baru->id)
            ->and($sertifikat->status_proses)->toBe(StatusProsesSertifikat::Diproses)
            ->and($sertifikat->riwayat()->count())->toBe($jumlahRiwayat + 1)
            ->and(Storage::disk('local')->exists($lama->path))->toBeTrue()
            ->and($ganti->sebelum)->toBe('rekap-salah.pdf')
            ->and($ganti->catatan)->toContain('perlu ditinjau')
            ->and($sertifikat->rekapPerluDitinjau())->toBeTrue()
            ->and($this->as->notifications()->where('data->title', 'File rekap presensi diganti')->count())->toBe(1);

        // Admin Sertifikat downloads the new version: reviewed, the stage still does not change.
        ($this->unduh)($this->as)->assertOk();

        expect($this->sertifikat->fresh()->rekapPerluDitinjau())->toBeFalse()
            ->and($this->sertifikat->fresh()->status_proses)->toBe(StatusProsesSertifikat::Diproses);
    });

    test('only PDF, XLS, XLSX and CSV are accepted', function (string $nama) {
        expect(fn () => ($this->unggah)($this->sa, $nama))->toThrow(ValidationException::class, 'PDF, XLS, XLSX, atau CSV');
        expect(SertifikatRekap::count())->toBe(0);
    })->with(['rekap.docx', 'rekap.exe', 'rekap.php', 'rekap']);

    test('accepted formats', function (string $nama) {
        expect(($this->unggah)($this->sa, $nama)->nama_asli)->toBe($nama);
    })->with(['rekap.pdf', 'rekap.xls', 'rekap.xlsx', 'rekap.CSV']);

    test('a path outside the private recap folder is refused', function () {
        Storage::disk('local')->put('mou/lain.pdf', 'x');

        expect(fn () => app(UnggahRekapPresensi::class)->handle($this->sa, $this->sertifikat, 'mou/lain.pdf', 'lain.pdf'))
            ->toThrow(ValidationException::class, 'tidak sah');
    });

    test('admin sertifikat, admin pusat, admin cabang and mentor cannot upload or replace', function () {
        foreach ([$this->as, $this->ap, $this->ac, $this->mentor] as $user) {
            expect(fn () => ($this->unggah)($user))->toThrow(AuthorizationException::class);
        }

        expect(SertifikatRekap::count())->toBe(0);
    });

    test('download: current file for superadmin, admin pusat, admin sertifikat; refused for others and guests', function () {
        $rekap = ($this->unggah)($this->sa);
        $url = route('rekap-presensi.download', $rekap);

        foreach ([$this->sa, $this->ap, $this->as] as $user) {
            $this->actingAs($user)->get($url)->assertOk()->assertDownload('rekap presensi.xlsx');
        }

        foreach ([$this->ac, $this->mentor, User::factory()->adminSertifikat()->nonaktif()->create()] as $user) {
            $this->actingAs($user)->get($url)->assertForbidden();
        }

        auth()->logout();
        $this->get($url)->assertRedirect();
    });

    test('download: an earlier version is audit material for superadmin and admin sertifikat only', function () {
        $lama = ($this->unggah)($this->sa, 'lama.pdf');
        ($this->unggah)($this->sa, 'baru.pdf');
        $url = route('rekap-presensi.download', $lama);

        $this->actingAs($this->sa)->get($url)->assertOk();
        $this->actingAs($this->as)->get($url)->assertOk();
        $this->actingAs($this->ap)->get($url)->assertForbidden();
    });

    test('recap files are not reachable through a public URL', function () {
        $rekap = ($this->unggah)($this->sa);

        auth()->logout();
        $this->get('/storage/'.$rekap->path)->assertClientError();
    });
});

describe('status follows the downloads and the link (owner decision 2 Dec 2026)', function () {
    test('the first download by admin sertifikat starts processing, records who and when, and notifies superadmin and admin pusat', function () {
        ($this->unggah)($this->sa);
        $this->travelTo(now()->setTime(10, 15));
        ($this->unduh)($this->as)->assertOk()->assertDownload();
        $sertifikat = $this->sertifikat->fresh();
        $pertama = $sertifikat->unduhanPertamaAdminSertifikat();

        expect($sertifikat->status_proses)->toBe(StatusProsesSertifikat::Diproses)
            ->and($pertama->oleh)->toBe($this->as->id)
            ->and($pertama->created_at->format('H:i'))->toBe('10:15')
            ->and($sertifikat->riwayat()->where('aksi', 'status')->reorder('id', 'desc')->first()->sesudah)->toBe(StatusProsesSertifikat::Diproses->value)
            ->and($this->sa->notifications()->where('data->title', 'Sertifikat sedang diproses')->count())->toBe(1)
            ->and($this->ap->notifications()->where('data->title', 'Sertifikat sedang diproses')->count())->toBe(1)
            ->and($this->as->notifications()->where('data->title', 'Sertifikat sedang diproses')->count())->toBe(0)
            ->and(AuditLog::where('aksi', 'sertifikat.rekap_unduh')->exists())->toBeTrue();
    });

    test('a repeated download is recorded but changes nothing else', function () {
        ($this->unggah)($this->sa);
        ($this->unduh)($this->as)->assertOk();
        ($this->unduh)($this->as)->assertOk();
        $sertifikat = $this->sertifikat->fresh();

        expect($sertifikat->riwayat()->where('aksi', 'rekap_unduh')->count())->toBe(2)
            ->and($sertifikat->riwayat()->where('aksi', 'status')->where('sesudah', 'diproses')->count())->toBe(1)
            ->and($sertifikat->status_proses)->toBe(StatusProsesSertifikat::Diproses)
            ->and($this->ap->notifications()->where('data->title', 'Sertifikat sedang diproses')->count())->toBe(1);
    });

    test('downloads by superadmin or admin pusat are recorded but never start processing', function () {
        ($this->unggah)($this->sa);
        ($this->unduh)($this->sa)->assertOk();
        ($this->unduh)($this->ap)->assertOk();
        $sertifikat = $this->sertifikat->fresh();

        expect($sertifikat->status_proses)->toBe(StatusProsesSertifikat::RekapTersedia)
            ->and($sertifikat->riwayat()->where('aksi', 'rekap_unduh')->pluck('oleh')->all())->toBe([$this->sa->id, $this->ap->id])
            ->and($sertifikat->unduhanPertamaAdminSertifikat())->toBeNull();
    });

    test('a refused or failed download changes nothing', function () {
        $rekap = ($this->unggah)($this->sa);

        $this->actingAs($this->mentor)->get(route('rekap-presensi.download', $rekap))->assertForbidden();
        Storage::disk('local')->delete($rekap->path);
        ($this->unduh)($this->as)->assertNotFound();

        expect($this->sertifikat->fresh()->status_proses)->toBe(StatusProsesSertifikat::RekapTersedia)
            ->and(SertifikatRiwayat::query()->where('aksi', 'rekap_unduh')->count())->toBe(0);
    });

    test('downloading an older version never starts processing', function () {
        $lama = ($this->unggah)($this->sa, 'lama.pdf');
        ($this->unggah)($this->sa, 'baru.pdf');
        ($this->unduh)($this->as, $lama)->assertOk();

        expect($this->sertifikat->fresh()->status_proses)->toBe(StatusProsesSertifikat::RekapTersedia);
    });

    test('saving the SPS link makes the certificate available and sets the issue date once', function () {
        ($this->unggah)($this->sa);
        ($this->unduh)($this->as);
        ($this->link)('https://sps.example.test/pelatihan-awal');
        $sertifikat = $this->sertifikat->fresh();

        expect($sertifikat->status_proses)->toBe(StatusProsesSertifikat::Tersedia)
            ->and($sertifikat->tanggal_terbit->isToday())->toBeTrue()
            ->and($sertifikat->link)->toBe('https://sps.example.test/pelatihan-awal')
            ->and($sertifikat->diinput_oleh)->toBe($this->as->id)
            ->and($this->sa->notifications()->where('data->title', 'Link sertifikat SPS tersedia')->count())->toBe(1)
            ->and($this->ap->notifications()->where('data->title', 'Link sertifikat SPS tersedia')->count())->toBe(1)
            ->and($this->ap->notifications()->where('data->title', 'Link sertifikat SPS diperbarui')->count())->toBe(0)
            // PRD 15.4 status of the school follows the new stage.
            ->and($this->sekolah->fresh()->load('sertifikat')->statusSertifikat(Tahap::Awal))->toBe(StatusSertifikat::Tersedia);

        $this->travel(3)->days();
        ($this->link)('https://sps.example.test/pelatihan-awal-v2');

        expect($this->sertifikat->fresh()->tanggal_terbit->toDateString())->toBe($sertifikat->tanggal_terbit->toDateString())
            ->and($this->ap->notifications()->where('data->title', 'Link sertifikat SPS diperbarui')->count())->toBe(1);
    });

    test('a programme follows the same flow', function () {
        $program = ($this->programSelesai)();
        $sertifikat = Sertifikat::query()->where('program_id', $program->id)->sole();

        $rekap = ($this->unggah)($this->sa, 'final.xlsx', $sertifikat);
        ($this->unduh)($this->as, $rekap)->assertOk();
        ($this->link)('https://sps.example.test/kelas', sertifikat: $sertifikat);

        expect($sertifikat->fresh()->isTersedia())->toBeTrue();
    });

    test('the history lists the activities in chronological order', function () {
        ($this->unggah)($this->sa);
        ($this->unduh)($this->as);
        ($this->unduh)($this->as);
        ($this->link)('https://sps.example.test/a');
        ($this->link)('https://sps.example.test/b');

        expect($this->sertifikat->fresh()->riwayat()->pluck('aksi')->map->value->all())->toBe([
            'rekap_unggah', 'status', 'rekap_unduh', 'status', 'rekap_unduh', 'link_input', 'status', 'link_ganti',
        ]);
    });

    test('BR-AWL-04 a finished initial training is locked once the certificate is available', function () {
        ($this->unggah)($this->sa);
        ($this->unduh)($this->as);
        ($this->link)('https://sps.example.test/p');

        expect(fn () => app(AdminChangeStatus::class)->handle($this->sa, $this->awal->fresh(), StatusKegiatan::Dibatalkan, 'Salah input.'))
            ->toThrow(ValidationException::class, 'sertifikat sudah tersedia');
    });
});

describe('link SPS', function () {
    beforeEach(function () {
        ($this->unggah)($this->sa);
    });

    test('the link is entered only after admin sertifikat downloaded the recap', function () {
        expect(fn () => ($this->link)('https://sps.example.test/p'))
            ->toThrow(ValidationException::class, 'mengunduh rekap presensi');
    });

    test('input, replace and history with user and time', function () {
        ($this->unduh)($this->as);
        ($this->link)('https://sps.example.test/lama');
        $this->travel(5)->minutes();
        ($this->link)('https://sps.example.test/baru');

        $sertifikat = $this->sertifikat->fresh();
        $riwayat = SertifikatRiwayat::query()->where('sertifikat_id', $sertifikat->id)->whereIn('aksi', ['link_input', 'link_ganti'])->orderBy('id')->get();

        expect($sertifikat->link)->toBe('https://sps.example.test/baru')
            ->and($sertifikat->diinput_oleh)->toBe($this->as->id)
            ->and($sertifikat->diinput_at)->not->toBeNull()
            ->and($riwayat->pluck('aksi')->all())->toBe([AksiRiwayatSertifikat::LinkInput, AksiRiwayatSertifikat::LinkGanti])
            ->and($riwayat->last()->sebelum)->toBe('https://sps.example.test/lama')
            ->and($riwayat->last()->oleh)->toBe($this->as->id)
            ->and(AuditLog::where('aksi', 'sertifikat.link_ganti')->exists())->toBeTrue();
    });

    test('FR-CRT-03 the link must be a valid http(s) URL; an invalid one changes nothing', function (string $link) {
        ($this->unduh)($this->as);

        expect(fn () => ($this->link)($link))->toThrow(ValidationException::class);
        expect($this->sertifikat->fresh()->status_proses)->toBe(StatusProsesSertifikat::Diproses);
    })->with(['bukan tautan', 'ftp://sps.example.test/x', 'javascript:alert(1)', '']);

    test('AC-CRT-01 (revised) only admin sertifikat manages the link; admin pusat monitors only', function () {
        ($this->unduh)($this->as);

        foreach ([$this->sa, $this->ap, $this->ac, $this->mentor] as $user) {
            expect(fn () => ($this->link)('https://sps.example.test/p', $user))->toThrow(AuthorizationException::class);
        }

        expect($this->sertifikat->fresh()->link)->toBeNull();
    });
});

describe('history is append-only', function () {
    test('recap versions and activity history cannot be changed or deleted', function () {
        ($this->unggah)($this->sa);

        expect(fn () => DB::transaction(fn () => SertifikatRekap::query()->update(['nama_asli' => 'x.pdf'])))->toThrow(QueryException::class)
            ->and(fn () => DB::transaction(fn () => SertifikatRiwayat::query()->delete()))->toThrow(QueryException::class);
    });
});

describe('access per role', function () {
    test('policies follow the owner decision of 1 Dec 2026', function () {
        $users = ['sa' => $this->sa, 'ap' => $this->ap, 'as' => $this->as, 'ac' => $this->ac, 'mentor' => $this->mentor,
            'nonaktif' => User::factory()->adminSertifikat()->nonaktif()->create()];
        $expected = [
            'view' => ['sa', 'ap', 'as'],
            'uploadRekap' => ['sa'],
            'downloadRekap' => ['sa', 'ap', 'as'],
            'updateStatus' => ['as'],
            'manageLink' => ['as'],
            'viewRiwayat' => ['sa', 'as'],
            'update' => [],
            'delete' => [],
        ];

        foreach ($expected as $ability => $allowed) {
            foreach ($users as $name => $user) {
                expect(Gate::forUser($user)->allows($ability, $this->sertifikat))->toBe(in_array($name, $allowed, true), "{$ability} for {$name}");
            }
        }
    });

    test('the list opens for superadmin, admin pusat and admin sertifikat in their panels; refused elsewhere', function () {
        $this->actingAs($this->sa)->get('/superadmin/pengelolaan-sertifikat')->assertOk()->assertSee('SMA Negeri Sertifikat');
        $this->actingAs($this->ap)->get('/pusat/pengelolaan-sertifikat')->assertOk()->assertSee('SMA Negeri Sertifikat');
        $this->actingAs($this->as)->get('/sertifikat/pengelolaan-sertifikat')->assertOk()->assertSee('SMA Negeri Sertifikat');
        $this->actingAs($this->as)->get("/sertifikat/pengelolaan-sertifikat/{$this->sertifikat->id}")->assertOk()->assertSee('Rekap Presensi');

        // Not registered in the branch and mentor panels; other panels are refused to the role.
        $this->actingAs($this->sa)->get('/cabang/pengelolaan-sertifikat')->assertNotFound();
        $this->actingAs($this->ac)->get('/pusat/pengelolaan-sertifikat')->assertForbidden();
        $this->actingAs($this->mentor)->get('/sertifikat/pengelolaan-sertifikat')->assertForbidden();
        $this->actingAs($this->as)->get('/pusat/pengelolaan-sertifikat')->assertForbidden();
    });

    test('the admin sertifikat panel opens on the certificate list and holds nothing else', function () {
        $this->actingAs($this->as)->get('/sertifikat')->assertRedirect('/sertifikat/pengelolaan-sertifikat');
        $this->actingAs($this->as)->get('/sertifikat/sekolah')->assertNotFound();

        expect(Filament::getPanel('sertifikat')->getResources())->toBe([SertifikatResource::class]);
    });

    test('admin sertifikat reads no school or schedule data', function () {
        foreach (['view' => $this->sekolah, 'viewAny' => Sekolah::class] as $ability => $target) {
            expect(Gate::forUser($this->as)->allows($ability, $target))->toBeFalse($ability);
        }

        expect(Gate::forUser($this->as)->allows('view', $this->awal))->toBeFalse();
    });

    test('the detail page shows each role only its own buttons; there is no manual status button', function () {
        ($this->unggah)($this->sa);

        ($this->panel)($this->sa);
        Livewire::test(ViewSertifikat::class, ['record' => $this->sertifikat->id])
            ->assertActionVisible('unggahRekap')->assertActionVisible('unduhRekap')
            ->assertActionDoesNotExist('ubahStatus')->assertActionHidden('simpanLink')
            ->assertSee('Riwayat Aktivitas');

        ($this->panel)($this->ap);
        Livewire::test(ViewSertifikat::class, ['record' => $this->sertifikat->id])
            ->assertActionHidden('unggahRekap')->assertActionVisible('unduhRekap')->assertActionHidden('simpanLink')
            ->assertDontSee('Riwayat Aktivitas');

        ($this->panel)($this->as);
        Livewire::test(ViewSertifikat::class, ['record' => $this->sertifikat->id])
            ->assertActionHidden('unggahRekap')->assertActionVisible('unduhRekap')
            // The link button appears once the recap was downloaded.
            ->assertActionHidden('simpanLink')
            ->assertSee('Riwayat Aktivitas');
    });

    test('admin sertifikat saves the link through the page action', function () {
        ($this->unggah)($this->sa);
        ($this->unduh)($this->as);
        ($this->panel)($this->as);

        Livewire::test(ViewSertifikat::class, ['record' => $this->sertifikat->id])
            ->assertActionVisible('simpanLink')
            ->callAction('simpanLink', ['link' => 'https://sps.example.test/halaman'])
            ->assertHasNoActionErrors();

        expect($this->sertifikat->fresh()->status_proses)->toBe(StatusProsesSertifikat::Tersedia);
    });

    test('list: search by school, filters by class, recap status and certificate status', function () {
        ($this->programSelesai)();
        $lain = Fixtures::sekolah($this->cabang, null, ['nama' => 'SMK Pembanding']);
        Fixtures::kegiatan($lain, $this->mentor, ['tahap' => Tahap::Awal, 'urutan' => 1, 'status' => StatusKegiatan::Selesai, 'tanggal' => today()->subDay()->toDateString()]);
        DB::transaction(fn () => ProgressRecalculator::forSekolah($lain));
        ($this->unggah)($this->sa);

        ($this->panel)($this->ap);
        $semua = Sertifikat::query()->get();
        $awalSekolah = $this->sertifikat;
        $program = $semua->firstWhere('program_id', '!=', null);
        $pembanding = $semua->firstWhere('sekolah_id', $lain->id);

        Livewire::test(ListSertifikats::class)
            ->assertCanSeeTableRecords($semua)
            ->searchTable('Pembanding')->assertCanSeeTableRecords([$pembanding])->assertCanNotSeeTableRecords([$awalSekolah, $program])
            ->searchTable(null)
            ->filterTable('kelas', 'k'.$program->program->kategori_id)->assertCanSeeTableRecords([$program])->assertCanNotSeeTableRecords([$awalSekolah, $pembanding])
            ->resetTableFilters()
            ->filterTable('status_rekap', 'tersedia')->assertCanSeeTableRecords([$awalSekolah])->assertCanNotSeeTableRecords([$program, $pembanding])
            ->resetTableFilters()
            ->filterTable('status_proses', StatusProsesSertifikat::MenungguRekap->value)->assertCanSeeTableRecords([$program, $pembanding])->assertCanNotSeeTableRecords([$awalSekolah])
            ->resetTableFilters()
            ->sortTable('kegiatanAcuan.tanggal')->assertCanSeeTableRecords($semua);
    });
});
