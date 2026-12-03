<?php

/*
 * SP-02 / TD-12 (revisi 30 Nov 2026): one Filament panel per role, all backed by one users
 * table and one guard. A user opens only the panel of their own role.
 */

use App\Domain\Master\Models\Cabang;
use App\Filament\Auth\Login;
use App\Filament\Widgets\ProgramMantapStats;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Database\UniqueConstraintViolationException;
use Livewire\Livewire;
use Tests\Support\Fixtures;

function sp02User(string $role, bool $aktif = true): User
{
    $factory = match ($role) {
        'superadmin' => User::factory()->superadmin(),
        'admin_pusat' => User::factory()->adminPusat(),
        'admin_cabang' => User::factory()->adminCabang(Cabang::factory()->create()),
        'mentor' => User::factory()->mentor(),
        'admin_sertifikat' => User::factory()->adminSertifikat(),
    };

    return ($aktif ? $factory : $factory->nonaktif())->create();
}

const SP02_HOME = ['superadmin' => 'superadmin', 'admin_pusat' => 'pusat', 'admin_cabang' => 'cabang', 'mentor' => 'mentor', 'admin_sertifikat' => 'sertifikat'];

test('TD-12 each role opens only its own panel; superadmin opens every panel (5 x 5 matrix)', function (string $role, string $panel) {
    $allowed = $role === 'superadmin' || SP02_HOME[$role] === $panel;
    $response = $this->actingAs(sp02User($role))->get("/{$panel}");

    // The certificate panel has no dashboard: its root redirects to the certificate list.
    $panel === 'sertifikat' && $allowed
        ? $response->assertRedirect('/sertifikat/pengelolaan-sertifikat')
        : $response->assertStatus($allowed ? 200 : 403);
})->with(array_keys(SP02_HOME))->with(array_values(SP02_HOME));

test('TD-12 cross-panel pages are refused, not only hidden from the menu', function (string $role, string $url) {
    $this->actingAs(sp02User($role))->get($url)->assertForbidden();
})->with([
    'admin cabang → pusat sekolah' => ['admin_cabang', '/pusat/sekolah'],
    'admin cabang → superadmin pengguna' => ['admin_cabang', '/superadmin/pengguna'],
    'admin pusat → superadmin master' => ['admin_pusat', '/superadmin/master/cabang'],
    'admin pusat → cabang jadwal' => ['admin_pusat', '/cabang/jadwal'],
    'mentor → cabang sekolah' => ['mentor', '/cabang/sekolah'],
    'admin pusat → mentor kegiatan' => ['admin_pusat', '/mentor/kegiatan-saya'],
]);

test('TD-12 inactive accounts are refused on every panel', function (string $role) {
    $this->actingAs(sp02User($role, aktif: false))->get('/'.SP02_HOME[$role])->assertForbidden();
})->with(array_keys(SP02_HOME));

test('guests are redirected to the panel login', function (string $panel) {
    $this->get("/{$panel}")->assertRedirect("/{$panel}/login");
})->with(array_values(SP02_HOME));

test('TD-12 the root URL sends a signed-in user to their panel and a guest to the login', function (string $role) {
    $this->actingAs(sp02User($role))->get('/')->assertRedirect('/'.SP02_HOME[$role]);
    auth()->logout();
    $this->get('/')->assertRedirect('/pusat/login');
    $this->get('/login')->assertRedirect('/pusat/login');
})->with(array_keys(SP02_HOME));

test('TD-12 old /admin links move to the same page in the user own panel', function () {
    $this->actingAs(sp02User('admin_cabang'))->get('/admin/sekolah?tab=a')->assertRedirect('/cabang/sekolah?tab=a');
    $this->actingAs(sp02User('superadmin'))->get('/admin/master/cabang')->assertRedirect('/superadmin/master/cabang');
    $this->actingAs(sp02User('admin_pusat'))->get('/admin')->assertRedirect('/pusat');
});

test('TD-12 signing in on another panel login page lands in the own panel', function (string $role, string $loginPanel) {
    $user = sp02User($role);
    Filament::setCurrentPanel($loginPanel);

    Livewire::test(Login::class)
        ->fillForm(['email' => $user->email, 'password' => 'password'])
        ->call('authenticate')
        ->assertHasNoFormErrors()
        ->assertRedirect('/'.SP02_HOME[$role]);

    expect(auth()->id())->toBe($user->id);
})->with([
    ['mentor', 'pusat'],
    ['admin_cabang', 'superadmin'],
    ['admin_pusat', 'pusat'],
]);

test('TD-12 superadmin signing in on another panel login page stays in that panel', function () {
    $user = sp02User('superadmin');
    Filament::setCurrentPanel('cabang');

    Livewire::test(Login::class)
        ->fillForm(['email' => $user->email, 'password' => 'password'])
        ->call('authenticate')
        ->assertHasNoFormErrors()
        ->assertRedirect('/cabang');
});

test('TD-12 the user menu offers a panel switch to superadmin only', function () {
    $this->actingAs(sp02User('superadmin'))->get('/superadmin')->assertOk()
        ->assertSee('Panel Admin Pusat')->assertSee('Panel Admin Cabang')->assertSee('Panel Mentor')
        ->assertSee('/pusat', false)->assertSee('/cabang', false);

    $this->actingAs(sp02User('superadmin'))->get('/pusat')->assertOk()->assertSee('Panel Superadmin');

    $this->actingAs(sp02User('superadmin'))->get('/superadmin')->assertSee('Panel Admin Sertifikat');

    foreach (['admin_pusat', 'admin_cabang', 'mentor'] as $role) {
        $this->actingAs(sp02User($role))->get('/'.SP02_HOME[$role])->assertOk()
            ->assertDontSee('Panel Superadmin')->assertDontSee('Panel Admin Pusat')
            ->assertDontSee('Panel Admin Cabang')->assertDontSee('Panel Mentor');
    }
});

test('TD-12 superadmin in the mentor panel reads mentor pages; the mentor work page stays mentor-only', function () {
    $sa = sp02User('superadmin');

    $this->actingAs($sa)->get('/mentor/sekolah')->assertOk();
    $this->actingAs($sa)->get('/mentor/kalender-jadwal')->assertOk();
    $this->actingAs($sa)->get('/mentor/program-saya')->assertOk();
    $this->actingAs($sa)->get('/mentor/pelatihan-awal')->assertOk();
    $this->actingAs($sa)->get('/mentor/kegiatan-saya')->assertForbidden();
});

test('TD-12 superadmin in the cabang panel is not limited to one branch', function () {
    $a = Fixtures::sekolah(Cabang::factory()->create(), null, ['nama' => 'SMA Cabang Satu']);
    $b = Fixtures::sekolah(Cabang::factory()->create(), null, ['nama' => 'SMA Cabang Dua']);

    // Dashboards of panels without the programme list render without the programme widget.
    // Visibility is checked per panel directly: several requests in one test share the panel
    // navigation built by the first request, so page HTML cannot tell the panels apart here.
    $sa = sp02User('superadmin');
    $this->actingAs($sa)->get('/cabang')->assertOk();
    $this->actingAs($sa)->get('/mentor')->assertOk();
    $this->actingAs($sa)->get('/pusat')->assertOk();
    foreach (['cabang' => false, 'mentor' => false, 'pusat' => true, 'superadmin' => true] as $panel => $terlihat) {
        Filament::setCurrentPanel($panel);
        expect(ProgramMantapStats::canView())->toBe($terlihat, "panel {$panel}");
    }

    $this->actingAs(sp02User('superadmin'))->get('/cabang/sekolah')->assertOk()
        ->assertSee('SMA Cabang Satu')->assertSee('SMA Cabang Dua');
    $this->actingAs(sp02User('admin_cabang'))->get("/cabang/sekolah/{$a->id}")->assertNotFound();
});

test('TD-12 an inactive account cannot sign in on any panel login page', function () {
    $user = sp02User('admin_pusat', aktif: false);
    Filament::setCurrentPanel('pusat');

    Livewire::test(Login::class)
        ->fillForm(['email' => $user->email, 'password' => 'password'])
        ->call('authenticate')
        ->assertHasFormErrors(['email']);

    expect(auth()->check())->toBeFalse();
});

test('TD-12 panel menus only list what belongs to the role', function () {
    $superadmin = Filament::getPanel('superadmin')->getResources();
    $pusat = Filament::getPanel('pusat')->getResources();
    $cabang = Filament::getPanel('cabang')->getResources();

    $short = fn (array $resources) => collect($resources)->map(fn ($r) => class_basename($r))->sort()->values()->all();

    expect($short($pusat))->toBe(['JadwalResource', 'ProgramMantapResource', 'SekolahResource', 'SertifikatResource', 'UserResource', 'UsulanNarahubungResource'])
        ->and($short(Filament::getPanel('sertifikat')->getResources()))->toBe(['SertifikatResource'])
        ->and($short($superadmin))->toContain('SertifikatResource')
        ->and($short($cabang))->not->toContain('SertifikatResource')
        ->and($short($cabang))->toBe(['JadwalResource', 'SekolahResource', 'UsulanNarahubungResource'])
        ->and($short($superadmin))->toContain('UserResource', 'CabangResource', 'SekolahResource', 'UsulanNarahubungResource', 'AuditLogResource')
        ->and($short($pusat))->not->toContain('AuditLogResource')
        ->and($short($cabang))->not->toContain('AuditLogResource', 'UserResource');
});

test('one users table backs every panel', function () {
    $admin = User::factory()->adminPusat()->create(['email' => 'admin@example.test']);
    $mentor = User::factory()->mentor()->create(['email' => 'mentor@example.test']);

    expect(User::query()->whereIn('id', [$admin->id, $mentor->id])->count())->toBe(2);
    $this->actingAs($admin)->get('/pusat')->assertOk();
    $this->actingAs($mentor)->get('/mentor')->assertOk();
});

test('email uniqueness is case-insensitive', function () {
    User::factory()->create(['email' => 'Sama@Example.test']);

    expect(fn () => User::factory()->create(['email' => 'sama@example.test']))
        ->toThrow(UniqueConstraintViolationException::class);
});
