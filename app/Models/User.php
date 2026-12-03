<?php

namespace App\Models;

use App\Domain\Master\Models\Cabang;
use App\Domain\Master\Models\KategoriPelatihan;
use App\Domain\Shared\Enums\Role;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Role $role
 * @property int|null $cabang_id
 * @property bool $aktif
 * @property bool $wajib_ganti_password
 * @property int $gagal_login
 * @property Carbon|null $dikunci_sampai
 */
#[Fillable(['name', 'email', 'password', 'telepon', 'role', 'cabang_id', 'kategori_id', 'aktif', 'wajib_ganti_password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const PANEL_SUPERADMIN = 'superadmin';

    public const PANEL_PUSAT = 'pusat';

    public const PANEL_CABANG = 'cabang';

    public const PANEL_MENTOR = 'mentor';

    public const PANEL_SERTIFIKAT = 'sertifikat';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'aktif' => 'boolean',
            'wajib_ganti_password' => 'boolean',
            'dikunci_sampai' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Cabang, $this> */
    public function cabang(): BelongsTo
    {
        return $this->belongsTo(Cabang::class);
    }

    /**
     * TD-12 (revisi 30 Nov 2026): one panel per role; an inactive account opens none.
     * Superadmin (full access) may open every panel and switch from the user menu; every other
     * role opens only its own panel.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        if ($this->homePanelId() === null) {
            return false;
        }

        return $this->role === Role::Superadmin || $panel->getId() === $this->homePanelId();
    }

    /** The panel this account works in, or null when the account is inactive. */
    public function homePanelId(): ?string
    {
        return $this->aktif ? $this->role->panelId() : null;
    }

    public function hasRole(Role $role): bool
    {
        return $this->role === $role;
    }

    /**
     * The one training class this mentor teaches (owner decision 2 Dec 2026).
     *
     * @return BelongsTo<KategoriPelatihan, $this>
     */
    public function kelasPelatihan(): BelongsTo
    {
        return $this->belongsTo(KategoriPelatihan::class, 'kategori_id');
    }
}
