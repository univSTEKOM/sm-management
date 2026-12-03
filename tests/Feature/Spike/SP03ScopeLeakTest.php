<?php

/*
 * SP-03 / Implementation Plan 4.11: no cross-branch leaks through resources,
 * dropdowns, filters, relation managers or Livewire requests, and no mentor
 * action without an assignment. Sentinel strings mark data that must never
 * appear for the wrong user.
 */

use App\Domain\Jadwal\Actions\RescheduleKegiatan;
use App\Domain\Jadwal\Models\Kegiatan;
use App\Domain\Laporan\Actions\ReportKegiatan;
use App\Domain\Master\Models\Cabang;
use App\Domain\Master\Models\KabupatenKota;
use App\Domain\Sekolah\Actions\RegisterSekolah;
use App\Domain\Sekolah\Actions\UpdateSekolah;
use App\Domain\Sekolah\Models\Sekolah;
use App\Domain\Shared\Enums\Jenjang;
use App\Domain\Shared\Enums\StatusKegiatan;
use App\Domain\Shared\Enums\Tahap;
use App\Filament\Admin\Resources\Sekolahs\Pages\EditSekolah;
use App\Filament\Admin\Resources\Sekolahs\Pages\ListSekolahs;
use App\Filament\Admin\Resources\Sekolahs\Pages\ViewSekolah;
use App\Filament\Admin\Resources\Sekolahs\RelationManagers\KegiatanRelationManager;
use App\Filament\Mentor\Pages\KegiatanSaya;
use App\Filament\Mentor\Pages\PelatihanAwal;
use App\Filament\Support\ScopedOptions;
use App\Http\Middleware\SinkronkanStatusPelatihanAwal;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Tests\Support\Fixtures;
use Tests\Support\LivewireHttp;

beforeEach(function () {
    $this->cabangA = Cabang::factory()->create(['nama' => 'Cabang Alpha']);
    $this->cabangB = Cabang::factory()->create(['nama' => 'SENTINEL-CABANG-B']);
    $this->mentor1 = User::factory()->mentor()->create();
    $this->mentor2 = User::factory()->mentor()->create();
    $this->adminCabangA = User::factory()->adminCabang($this->cabangA)->create();

    $this->sekolahA = Fixtures::sekolah($this->cabangA, $this->mentor1, ['nama' => 'SMAN 1 Alpha']);
    $this->sekolahB = Fixtures::sekolah($this->cabangB, $this->mentor2, ['nama' => 'SENTINEL-SEKOLAH-B']);
    $this->sekolahB->narahubungUtama()->update(['nama' => 'SENTINEL-NARAHUBUNG-B']);

    $this->kegiatanA = Fixtures::kegiatan($this->sekolahA, $this->mentor1);
    $this->kegiatanB = Fixtures::kegiatan($this->sekolahB, $this->mentor2, [
        'tautan_pertemuan' => 'https://meet.example.test/SENTINEL-TAUTAN-M2',
    ]);
});

function sentinels(): array
{
    return ['SENTINEL-CABANG-B', 'SENTINEL-SEKOLAH-B', 'SENTINEL-NARAHUBUNG-B', 'SENTINEL-TAUTAN-M2'];
}

test('LS-09 admin cabang pages never render data from another branch', function (string $path) {
    $url = str_replace('{A}', (string) $this->sekolahA->id, $path);
    $response = $this->actingAs($this->adminCabangA)->get($url)->assertOk();

    foreach (sentinels() as $sentinel) {
        $response->assertDontSee($sentinel, false);
    }
})->with([
    'list' => '/cabang/sekolah',
    'create (cabang dropdown)' => '/cabang/sekolah/create',
    'view own school + relation manager' => '/cabang/sekolah/{A}',
    'edit own school' => '/cabang/sekolah/{A}/edit',
    'dashboard' => '/cabang',
]);

test('admin cabang cannot open another branch school by URL', function (string $suffix) {
    $this->actingAs($this->adminCabangA)
        ->get('/cabang/sekolah/'.$this->sekolahB->id.$suffix)
        ->assertNotFound();
})->with(['view' => '', 'edit' => '/edit']);

test('list table, search and filters stay inside the branch', function () {
    $this->actingAs($this->adminCabangA);
    Filament::setCurrentPanel('cabang');

    Livewire::test(ListSekolahs::class)
        ->assertCanSeeTableRecords([$this->sekolahA])
        ->assertCanNotSeeTableRecords([$this->sekolahB])
        ->searchTable('SENTINEL')
        ->assertCanNotSeeTableRecords([$this->sekolahB])
        ->filterTable('cabang_id', $this->cabangB->id)
        ->assertCanNotSeeTableRecords([$this->sekolahB]);
});

test('LS-08 branch filter and dropdown options only offer the own branch', function () {
    $options = ScopedOptions::cabang($this->adminCabangA);

    expect($options)->toBe([$this->cabangA->id => 'Cabang Alpha']);
    expect(ScopedOptions::cabang(User::factory()->adminPusat()->create()))
        ->toHaveKeys([$this->cabangA->id, $this->cabangB->id]);
});

test('LS-01 admin cabang cannot reschedule another branch activity through the relation manager', function () {
    $this->actingAs($this->adminCabangA);
    Filament::setCurrentPanel('cabang');
    $original = $this->kegiatanB->tanggal->toDateString();

    try {
        Livewire::test(KegiatanRelationManager::class, ['ownerRecord' => $this->sekolahA, 'pageClass' => ViewSekolah::class])
            ->callTableAction('reschedule', $this->kegiatanB, ['tanggal' => now()->addMonth()->toDateString(), 'alasan' => 'x']);
    } catch (Throwable) {
        // Filament refuses to resolve a record outside the table query.
    }

    expect($this->kegiatanB->fresh()->tanggal->toDateString())->toBe($original)
        ->and($this->kegiatanB->riwayatJadwal()->count())->toBe(0);
});

test('LS-01 domain action refuses another branch activity for admin cabang', function () {
    expect(fn () => app(RescheduleKegiatan::class)->handle($this->adminCabangA, $this->kegiatanB, ['tanggal' => now()->addMonth()->toDateString()], 'alasan'))
        ->toThrow(AuthorizationException::class);
});

test('LS-02 mentor cannot act on another mentor activity by changing the id (component)', function (string $action) {
    $this->actingAs($this->mentor1);
    Filament::setCurrentPanel('mentor');

    Livewire::test(KegiatanSaya::class)
        ->mountAction($action, ['kegiatan' => $this->kegiatanB->id])
        ->assertStatus(404);

    // Submitting requires a mounted action, which the 404 above prevents.
    expect($this->kegiatanB->fresh()->riwayatJadwal()->count())->toBe(0);

    expect($this->kegiatanB->fresh()->status)->toBe(StatusKegiatan::BelumDimulai);
})->with(['report']);

test('LS-02 mentor id manipulation is refused at the Livewire HTTP endpoint', function () {
    $page = $this->actingAs($this->mentor1)->get('/mentor/kegiatan-saya')->assertOk();
    $snapshot = LivewireHttp::snapshot($page->getContent(), KegiatanSaya::class);
    LivewireHttp::freshRequestState();

    $response = $this->withCookie(config('session.cookie'), LivewireHttp::sessionCookie($page))
        ->withHeaders(['X-Livewire' => '1'])
        ->postJson(LivewireHttp::updateUri(), ['components' => [LivewireHttp::component($snapshot, [], [
            LivewireHttp::call('mountAction', ['report', ['kegiatan' => $this->kegiatanB->id]]),
        ])]]);

    expect($response->status())->toBe(404);
    $response->assertDontSee('SENTINEL-TAUTAN-M2', false);
    expect($this->kegiatanB->fresh()->riwayatJadwal()->count())->toBe(0);
});

test('LS-02 domain actions refuse a mentor without assignment', function () {
    expect(fn () => app(ReportKegiatan::class)->handle($this->mentor1, $this->kegiatanB, StatusKegiatan::SedangBerlangsung, 'catatan'))
        ->toThrow(AuthorizationException::class);
    expect(fn () => app(RescheduleKegiatan::class)->handle($this->mentor1, $this->kegiatanB, ['tanggal' => now()->addMonth()->toDateString()], 'alasan'))
        ->toThrow(AuthorizationException::class);
});

test('owner decision 30 Nov 2026: a mentor reads every school and activity but writes only where assigned', function () {
    expect(Sekolah::query()->visibleTo($this->mentor1)->pluck('id')->all())->toContain($this->sekolahA->id, $this->sekolahB->id)
        ->and(Kegiatan::query()->visibleTo($this->mentor1)->pluck('id')->all())->toContain($this->kegiatanB->id)
        ->and(Gate::forUser($this->mentor1)->allows('view', $this->sekolahB))->toBeTrue()
        ->and(Gate::forUser($this->mentor1)->allows('view', $this->kegiatanB))->toBeTrue()
        // Write and detail abilities stay bound to the assignment.
        ->and(Gate::forUser($this->mentor1)->allows('report', $this->kegiatanB))->toBeFalse()
        ->and(Gate::forUser($this->mentor1)->allows('viewDetail', $this->kegiatanB))->toBeFalse()
        ->and(Gate::forUser($this->mentor1)->allows('proposeNarahubung', $this->sekolahB))->toBeFalse()
        ->and(Gate::forUser($this->mentor1)->allows('update', $this->sekolahB))->toBeFalse();

    // Readable, but another mentor's meeting link is never rendered.
    $this->actingAs($this->mentor1)->get("/mentor/sekolah/{$this->sekolahB->id}")->assertOk()
        ->assertSee('SENTINEL-SEKOLAH-B')->assertDontSee('SENTINEL-TAUTAN-M2', false);
    expect(fn () => app(ReportKegiatan::class)->handle($this->mentor1, $this->kegiatanB, StatusKegiatan::Selesai, 'bukan milik saya'))
        ->toThrow(AuthorizationException::class);
    expect($this->kegiatanB->fresh()->status)->not->toBe(StatusKegiatan::Selesai);
});

test('R-01 every mentor sees the initial training of every school with its location on its own read-only page', function (int $hari) {
    // The state before the automatic status sync runs (it would mark a past training finished):
    // hold the once-a-minute panel sync so the open, past-dated case stays open.
    Cache::put(SinkronkanStatusPelatihanAwal::CACHE_KEY, now()->getTimestamp(), 60);
    $awal = Fixtures::kegiatan($this->sekolahB, $this->mentor2, [
        'tahap' => Tahap::Awal,
        'mentor_pelaksana_id' => null,
        'nama_sesi' => 'Pelatihan Awal',
        'tanggal' => now()->addDays($hari)->toDateString(),
        'tautan_pertemuan' => 'https://meet.example/AWAL-BERSAMA',
    ]);

    $this->actingAs($this->mentor1)->get('/mentor/pelatihan-awal')->assertOk()
        ->assertSee('SENTINEL-SEKOLAH-B')
        ->assertSee('https://meet.example/AWAL-BERSAMA', false)
        ->assertDontSee('Perbarui Status')
        // Only initial training: the other mentor's Sekolah Mantap session and link stay private.
        ->assertDontSee('SENTINEL-TAUTAN-M2', false);

    // Every active mentor teaches at initial training (owner decision 1 Dec 2026): upcoming ones are
    // duties on the work page, read-only; one waiting for a status after its date is not the mentor's to update.
    $kerja = $this->actingAs($this->mentor1)->get('/mentor/kegiatan-saya')->assertOk()
        ->assertDontSee('SENTINEL-TAUTAN-M2', false);
    $hari > 0
        ? $kerja->assertSee('SENTINEL-SEKOLAH-B')->assertSee('status diatur Admin Pusat')
        : $kerja->assertDontSee('SENTINEL-SEKOLAH-B');

    expect(Gate::forUser($this->mentor1)->allows('report', $awal))->toBeFalse()
        ->and(Gate::forUser($this->mentor1)->allows('viewDetail', $awal))->toBeFalse()
        ->and(Gate::forUser($this->mentor1)->allows('viewLokasi', $awal))->toBeTrue()
        ->and(Gate::forUser($this->mentor1)->allows('viewLokasi', $this->kegiatanB))->toBeFalse();
})->with(['mendatang' => [7], 'lewat tetapi belum dimulai' => [-2]]);

test('R-01 initial training page splits open and finished sessions and marks the mentor own session', function () {
    Fixtures::kegiatan($this->sekolahA, $this->mentor1, [
        'tahap' => Tahap::Awal, 'nama_sesi' => 'Pelatihan Awal', 'tanggal' => now()->addDays(3)->toDateString(),
    ]);
    Fixtures::kegiatan($this->sekolahB, $this->mentor2, [
        'tahap' => Tahap::Awal, 'nama_sesi' => 'Pelatihan Awal', 'tanggal' => now()->subDays(40)->toDateString(),
        'status' => StatusKegiatan::Selesai,
    ]);

    $this->actingAs($this->mentor1);
    Filament::setCurrentPanel('mentor');

    Livewire::test(PelatihanAwal::class)
        ->assertSee('SMAN 1 Alpha')->assertSee('Anda pelaksana')->assertDontSee('SENTINEL-SEKOLAH-B')
        ->call('setTab', 'selesai')
        ->assertSee('SENTINEL-SEKOLAH-B')->assertDontSee('Anda pelaksana');
});

test('R-01 a mentor executing one session at a school reads only the notes of own sessions there', function () {
    app(ReportKegiatan::class)->handle($this->mentor2, $this->kegiatanB, StatusKegiatan::SedangBerlangsung, 'SENTINEL-CATATAN-M2');
    $milikSaya = Fixtures::kegiatan($this->sekolahB, $this->mentor1);
    app(ReportKegiatan::class)->handle($this->mentor1, $milikSaya, StatusKegiatan::SedangBerlangsung, 'CATATAN-MENTOR-SATU');

    $this->actingAs($this->mentor1)->get("/mentor/sekolah/{$this->sekolahB->id}")->assertOk()
        ->assertSee('CATATAN-MENTOR-SATU')
        ->assertDontSee('SENTINEL-CATATAN-M2');

    // The school's admins still read every note.
    $this->actingAs(User::factory()->adminPusat()->create())
        ->get("/pusat/sekolah/{$this->sekolahB->id}")
        ->assertOk()->assertSee('SENTINEL-CATATAN-M2')->assertSee('CATATAN-MENTOR-SATU');
});

test('LS-09 mentor work page shows only assigned activities and no foreign meeting links', function () {
    $response = $this->actingAs($this->mentor1)->get('/mentor/kegiatan-saya')->assertOk();

    $response->assertSee('SMAN 1 Alpha');
    foreach (sentinels() as $sentinel) {
        $response->assertDontSee($sentinel, false);
    }
});

test('LS-06 admin cabang cannot move a school by injecting cabang_id', function () {
    app(UpdateSekolah::class)->handle($this->adminCabangA, $this->sekolahA, ['cabang_id' => $this->cabangB->id, 'alamat' => 'Jl. Baru']);
    expect($this->sekolahA->fresh()->cabang_id)->toBe($this->cabangA->id);

    $this->actingAs($this->adminCabangA);
    Filament::setCurrentPanel('cabang');
    Livewire::test(EditSekolah::class, ['record' => $this->sekolahA->getRouteKey()])
        ->set('data.cabang_id', $this->cabangB->id)
        ->call('save');

    expect($this->sekolahA->fresh()->cabang_id)->toBe($this->cabangA->id);
});

test('LS-06 admin cabang registers schools only into the own branch', function () {
    $sekolah = app(RegisterSekolah::class)->handle($this->adminCabangA, [
        'nama' => 'SMK Injeksi',
        'jenjang' => Jenjang::SMK->value,
        'kabupaten_kota_id' => KabupatenKota::factory()->create()->id,
        'cabang_id' => $this->cabangB->id,
        'narahubung_utama' => ['nama' => 'Bu Ani', 'nomor_wa' => '0812 3456 789'],
    ]);

    expect($sekolah->cabang_id)->toBe($this->cabangA->id);
});
