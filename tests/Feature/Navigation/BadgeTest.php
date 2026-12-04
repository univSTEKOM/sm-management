<?php

/*
 * Two independent unread indicators:
 *  - the notification bell in the top bar (Filament database notifications, notifications.read_at);
 *  - per-user "not yet reviewed" badges on sidebar menus (menu_tinjauan), reviewed by opening the menu.
 * FR-NTF (in-app notifications); scope follows ScopeResolver like the menus themselves.
 */

use App\Domain\Jadwal\Actions\CreateSesiTindakLanjut;
use App\Domain\Master\Models\Cabang;
use App\Domain\Master\Models\JenisKegiatan;
use App\Domain\Master\Models\KategoriPelatihan;
use App\Domain\Master\Models\MetodeKegiatan;
use App\Domain\Mentor\Actions\AssignMentor;
use App\Domain\Program\Actions\BuatProgramMantap;
use App\Domain\Sekolah\Models\Sekolah;
use App\Filament\Admin\Resources\Jadwals\JadwalResource;
use App\Filament\Admin\Resources\Jadwals\Pages\ListJadwals;
use App\Filament\Livewire\DatabaseNotifications;
use App\Filament\Mentor\Pages\KegiatanSaya;
use App\Filament\Mentor\Resources\ProgramMantaps\Pages\ListProgramMantaps as MentorListProgramMantaps;
use App\Filament\Mentor\Resources\ProgramMantaps\ProgramMantapResource as MentorProgramMantapResource;
use App\Filament\Mentor\Resources\Sekolahs\Pages\ListSekolahs as MentorListSekolahs;
use App\Filament\Mentor\Resources\Sekolahs\SekolahResource as MentorSekolahResource;
use App\Models\User;
use App\Support\Navigation\AktivitasMenu;
use App\Support\Navigation\MenuAktivitas;
use App\Support\Navigation\MenuTinjauan;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\Support\Fixtures;

beforeEach(function () {
    $this->cabangA = Cabang::factory()->create();
    $this->cabangB = Cabang::factory()->create();
    $this->ap = User::factory()->adminPusat()->create();
    $this->acA = User::factory()->adminCabang($this->cabangA)->create();
    $this->acA2 = User::factory()->adminCabang($this->cabangA)->create();
    $this->acB = User::factory()->adminCabang($this->cabangB)->create();
    $this->mentor = User::factory()->mentor()->create();
    $this->mentorLain = User::factory()->mentor()->create();
    $this->sekolah = Fixtures::sekolah($this->cabangA, $this->mentor);
    $this->jenis = JenisKegiatan::firstOrCreate(['nama' => 'Pelatihan']);
    $this->online = MetodeKegiatan::firstOrCreate(['nama' => 'Online'], ['butuh_tautan' => true]);

    // Accounts and data above exist "before"; activities happen a minute later (second precision).
    $this->travel(1)->minutes();

    $this->jadwalBaru = fn (?Sekolah $sekolah = null) => app(CreateSesiTindakLanjut::class)->handle($this->ap, $sekolah ?? $this->sekolah, [
        'tanggal' => now()->addWeek()->toDateString(), 'waktu_mulai' => '13:00', 'waktu_selesai' => '15:00',
        'jenis_kegiatan_id' => $this->jenis->id, 'metode_id' => $this->online->id,
    ]);
    $this->sebagai = function (User $user) {
        $this->actingAs($user);
        Filament::setCurrentPanel($user->role->panelId());
    };
    $this->lonceng = fn (User $user) => $user->fresh()->unreadNotifications()->count();
    $this->badgeJadwal = function (User $user) {
        ($this->sebagai)($user);

        return JadwalResource::badgeAktivitas();
    };
    // The list page is opened a minute later than the activity, then time moves on again.
    $this->bukaJadwal = function (User $user) {
        ($this->sebagai)($user);
        Livewire::test(ListJadwals::class)->assertOk();
        $this->travel(1)->minutes();
    };
});

describe('notification bell (top bar)', function () {
    test('a new notification raises the unread count, reading one lowers it', function () {
        expect(($this->lonceng)($this->acA))->toBe(0);

        ($this->jadwalBaru)();
        ($this->jadwalBaru)();
        expect(($this->lonceng)($this->acA))->toBe(2);

        ($this->sebagai)($this->acA);
        $komponen = Livewire::test(DatabaseNotifications::class);
        expect($komponen->instance()->getUnreadNotificationsCount())->toBe(2);

        $id = $this->acA->notifications()->latest()->first()->id;
        $komponen->call('markNotificationAsRead', $id);

        expect(($this->lonceng)($this->acA))->toBe(1)
            ->and($komponen->instance()->getUnreadNotificationsCount())->toBe(1);

        $komponen->call('markAllNotificationsAsRead');
        expect(($this->lonceng)($this->acA))->toBe(0);
    });

    test('each unread notification offers an explicit "Tandai dibaca"; a read one does not', function () {
        ($this->jadwalBaru)();
        ($this->sebagai)($this->acA);
        $komponen = Livewire::test(DatabaseNotifications::class)->instance();
        $notifikasi = $this->acA->notifications()->sole();

        $aksi = collect($komponen->getNotification($notifikasi)->getActions())->keyBy(fn ($a) => $a->getName());
        expect($aksi)->toHaveKey('tandaiDibaca')
            ->and($aksi['tandaiDibaca']->shouldMarkAsRead())->toBeTrue();

        $notifikasi->markAsRead();
        expect(collect($komponen->getNotification($notifikasi->fresh())->getActions())->map->getName()->all())->not->toContain('tandaiDibaca');
    });

    test('a user cannot mark someone else\'s notification as read', function () {
        ($this->jadwalBaru)();
        $milikA2 = $this->acA2->notifications()->sole();

        ($this->sebagai)($this->acA);
        Livewire::test(DatabaseNotifications::class)->call('markNotificationAsRead', $milikA2->id);

        expect($milikA2->fresh()->read_at)->toBeNull();
    });

    test('the panel uses the bell component with the read action', function () {
        expect(Filament::getPanel('cabang')->getDatabaseNotificationsLivewireComponent())->toBe(DatabaseNotifications::class);
    });
});

describe('sidebar activity badge', function () {
    test('a new schedule raises the Jadwal badge; opening the list clears it; a later one counts again', function () {
        expect(($this->badgeJadwal)($this->acA))->toBeNull();

        ($this->jadwalBaru)();
        ($this->jadwalBaru)();
        expect(($this->badgeJadwal)($this->acA))->toBe('2')
            ->and(JadwalResource::getNavigationBadgeTooltip())->toBe('Jadwal baru belum ditinjau');

        $this->travel(1)->minutes();
        ($this->bukaJadwal)($this->acA);
        expect(($this->badgeJadwal)($this->acA))->toBeNull();

        ($this->jadwalBaru)();
        expect(($this->badgeJadwal)($this->acA))->toBe('1');
    });

    test('the badge is rendered in the sidebar and hidden once reviewed (HTTP)', function () {
        ($this->jadwalBaru)();

        $this->actingAs($this->acA)->get('/cabang/sekolah')->assertOk()->assertSee('Jadwal baru belum ditinjau');

        $this->travel(1)->minutes();
        $this->actingAs($this->acA)->get('/cabang/jadwal')->assertOk()->assertDontSee('Jadwal baru belum ditinjau');
        $this->actingAs($this->acA)->get('/cabang/sekolah')->assertOk()->assertDontSee('Jadwal baru belum ditinjau');
    });

    test('the actor\'s own schedules are not new to them', function () {
        ($this->jadwalBaru)();

        expect(($this->badgeJadwal)($this->ap))->toBeNull()
            ->and(($this->badgeJadwal)($this->acA))->toBe('1');
    });

    test('review state is per user', function () {
        ($this->jadwalBaru)();
        $this->travel(1)->minutes();
        ($this->bukaJadwal)($this->acA);

        expect(($this->badgeJadwal)($this->acA))->toBeNull()
            ->and(($this->badgeJadwal)($this->acA2))->toBe('1')
            ->and(MenuTinjauan::where('user_id', $this->acA->id)->where('menu', 'jadwal')->count())->toBe(1)
            ->and(MenuTinjauan::where('user_id', $this->acA2->id)->exists())->toBeFalse();
    });

    test('only schedules the user may see are counted: another branch gets no badge', function () {
        ($this->jadwalBaru)();
        $sekolahB = Fixtures::sekolah($this->cabangB, $this->mentor);
        ($this->jadwalBaru)($sekolahB);

        expect(($this->badgeJadwal)($this->acA))->toBe('1')
            ->and(($this->badgeJadwal)($this->acB))->toBe('1')
            ->and(($this->badgeJadwal)($this->ap))->toBeNull();
    });

    test('a user who never opened the menu starts from account creation', function () {
        ($this->jadwalBaru)();
        $baru = User::factory()->adminCabang($this->cabangA)->create();

        expect(AktivitasMenu::batas($baru, MenuAktivitas::Jadwal)->toDateTimeString())->toBe($baru->created_at->toDateTimeString())
            ->and(($this->badgeJadwal)($baru))->toBeNull();
    });
});

describe('independence of the two indicators', function () {
    test('reading notifications does not clear the menu badge', function () {
        ($this->jadwalBaru)();
        ($this->jadwalBaru)();
        ($this->jadwalBaru)();

        ($this->sebagai)($this->acA);
        Livewire::test(DatabaseNotifications::class)->call('markAllNotificationsAsRead');

        expect(($this->lonceng)($this->acA))->toBe(0)
            ->and(($this->badgeJadwal)($this->acA))->toBe('3');
    });

    test('opening the menu does not mark notifications as read', function () {
        ($this->jadwalBaru)();
        ($this->jadwalBaru)();
        $this->travel(1)->minutes();

        ($this->bukaJadwal)($this->acA);
        $this->actingAs($this->acA)->get('/cabang/jadwal')->assertOk();

        expect(($this->badgeJadwal)($this->acA))->toBeNull()
            ->and(($this->lonceng)($this->acA))->toBe(2);
    });
});

describe('mentor menus', function () {
    test('Kegiatan Saya counts only the sessions the mentor executes; opening the page reviews them', function () {
        ($this->jadwalBaru)();

        ($this->sebagai)($this->mentorLain);
        expect(KegiatanSaya::badgeAktivitas())->toBeNull();

        ($this->sebagai)($this->mentor);
        expect(KegiatanSaya::badgeAktivitas())->toBe('1');

        $this->travel(1)->minutes();
        Livewire::test(KegiatanSaya::class)->assertOk();
        expect(KegiatanSaya::badgeAktivitas())->toBeNull()
            // The notification about the same schedule stays unread.
            ->and(($this->lonceng)($this->mentor))->toBe(1);
    });

    test('Program Saya counts programmes assigned to the mentor', function () {
        $kelas = KategoriPelatihan::create(['nama' => 'Literasi Digital']);
        app(BuatProgramMantap::class)->handle($this->ap, $this->sekolah, ['kategori_id' => $kelas->id, 'mentor_id' => $this->mentor->id]);

        ($this->sebagai)($this->mentorLain);
        expect(MentorProgramMantapResource::badgeAktivitas())->toBeNull();

        ($this->sebagai)($this->mentor);
        expect(MentorProgramMantapResource::badgeAktivitas())->toBe('1');

        $this->travel(1)->minutes();
        Livewire::test(MentorListProgramMantaps::class)->assertOk();
        expect(MentorProgramMantapResource::badgeAktivitas())->toBeNull();
    });

    test('Sekolah counts new responsibilities of the mentor', function () {
        $sekolahBaru = Fixtures::sekolah($this->cabangA);
        app(AssignMentor::class)->handle($this->ap, $sekolahBaru, $this->mentorLain->id);

        ($this->sebagai)($this->mentor);
        expect(MentorSekolahResource::badgeAktivitas())->toBeNull();

        ($this->sebagai)($this->mentorLain);
        expect(MentorSekolahResource::badgeAktivitas())->toBe('1');

        $this->travel(1)->minutes();
        Livewire::test(MentorListSekolahs::class)->assertOk();
        expect(MentorSekolahResource::badgeAktivitas())->toBeNull();
    });
});
