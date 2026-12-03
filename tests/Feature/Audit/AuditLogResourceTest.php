<?php

/*
 * Audit Log page (BR-AUD-03, `audit.view`, owner decision 30 Nov 2026): Superadmin only,
 * read-only, shows who, when, what and the before/after data.
 */

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Master\Models\Cabang;
use App\Domain\Pengguna\Actions\UpdateUser;
use App\Filament\Admin\Resources\AuditLogs\AuditLogResource;
use App\Filament\Admin\Resources\AuditLogs\Pages\ListAuditLogs;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    $this->sa = User::factory()->superadmin()->create(['name' => 'Super Satu']);
    $this->target = User::factory()->adminPusat()->create(['name' => 'Nama Lama']);
    app(UpdateUser::class)->handle($this->sa, $this->target, ['name' => 'Nama Baru']);
    $this->log = AuditLog::where('aksi', 'user.update')->sole();
});

test('BR-AUD-03 superadmin opens the audit log and sees user, time and activity', function () {
    $this->actingAs($this->sa)->get('/superadmin/audit-log')->assertOk()
        ->assertSee('Super Satu')
        ->assertSee('user.update')
        ->assertSee($this->log->occurred_at->translatedFormat('d M Y H:i:s'));
});

test('BR-AUD-03 every other role is refused, on its own panel and on the superadmin panel', function (string $role) {
    $user = match ($role) {
        'admin_pusat' => User::factory()->adminPusat()->create(),
        'admin_cabang' => User::factory()->adminCabang(Cabang::factory()->create())->create(),
        'mentor' => User::factory()->mentor()->create(),
    };

    $this->actingAs($user)->get('/superadmin/audit-log')->assertForbidden();
    $this->actingAs($user)->get("/{$user->role->panelId()}/audit-log")->assertNotFound();

    // The page itself refuses as well, not only the panel.
    Filament::setCurrentPanel('superadmin');
    Livewire::test(ListAuditLogs::class)->assertForbidden();
})->with(['admin_pusat', 'admin_cabang', 'mentor']);

test('an inactive superadmin is refused', function () {
    $this->actingAs(User::factory()->superadmin()->nonaktif()->create())->get('/superadmin/audit-log')->assertForbidden();
});

test('the detail shows the changed fields before and after', function () {
    expect(AuditLogResource::perubahan($this->log))->toContain(['field' => 'name', 'sebelum' => 'Nama Lama', 'sesudah' => 'Nama Baru']);

    $this->actingAs($this->sa);
    Filament::setCurrentPanel('superadmin');

    Livewire::test(ListAuditLogs::class)
        ->assertCanSeeTableRecords([$this->log])
        ->mountTableAction('view', $this->log)
        // Modal content is rendered on demand, not in the page HTML.
        ->assertMountedActionModalSee(['Nama Lama', 'Nama Baru']);
});

test('filters narrow by activity and user', function () {
    $lain = AuditLog::create(['occurred_at' => now(), 'aksi' => 'login', 'user_id' => $this->target->id, 'role_saat_aksi' => 'admin_pusat']);
    $this->actingAs($this->sa);
    Filament::setCurrentPanel('superadmin');

    Livewire::test(ListAuditLogs::class)
        ->filterTable('aksi', 'user.update')
        ->assertCanSeeTableRecords([$this->log])
        ->assertCanNotSeeTableRecords([$lain])
        ->resetTableFilters()
        ->filterTable('user_id', $this->target->id)
        ->assertCanSeeTableRecords([$lain])
        ->assertCanNotSeeTableRecords([$this->log]);
});

test('the audit log stays read-only: no create, edit or delete', function () {
    $this->actingAs($this->sa);
    Filament::setCurrentPanel('superadmin');

    expect(AuditLogResource::canCreate())->toBeFalse()
        ->and(auth()->user()->can('update', $this->log))->toBeFalse()
        ->and(auth()->user()->can('delete', $this->log))->toBeFalse();

    Livewire::test(ListAuditLogs::class)
        ->assertTableActionDoesNotExist('edit')
        ->assertTableActionDoesNotExist('delete');
});
