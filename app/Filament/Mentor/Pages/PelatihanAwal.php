<?php

namespace App\Filament\Mentor\Pages;

use App\Domain\Jadwal\Models\Kegiatan;
use App\Domain\Shared\Enums\Role;
use App\Domain\Shared\Enums\StatusKegiatan;
use App\Domain\Shared\Enums\Tahap;
use App\Models\User;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

/**
 * Initial training of every school, read-only (owner decisions 30 Nov and 1 Dec 2026). Initial
 * training is one shared training for every class, so every mentor should know when and where it
 * takes place. Admin Pusat sets its status; this page has no actions. Location and links follow
 * KegiatanPolicy::viewLokasi.
 */
class PelatihanAwal extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $navigationLabel = 'Pelatihan Awal';

    protected static ?string $title = 'Pelatihan Awal';

    protected static ?string $slug = 'pelatihan-awal';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.mentor.pages.pelatihan-awal';

    /** "mendatang" (open sessions, oldest first) or "selesai" (finished or cancelled, newest first). */
    #[Url]
    public string $tab = 'mendatang';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        // Superadmin (full access) may open the mentor panel's read pages.
        return $user !== null && $user->aktif && in_array($user->role, [Role::Mentor, Role::Superadmin], true);
    }

    public function getSubheading(): ?string
    {
        return 'Pelatihan Awal untuk semua kelas. Status diatur Admin Pusat.';
    }

    public function setTab(string $tab): void
    {
        $this->tab = $tab === 'selesai' ? 'selesai' : 'mendatang';
        unset($this->kelompok);
    }

    /** Sessions of the active tab grouped by date (Y-m-d). */
    #[Computed]
    public function kelompok(): Collection
    {
        $selesai = $this->tab === 'selesai';

        return self::query(auth()->user())
            ->whereIn('status', $selesai ? self::statusSelesai() : self::statusTerbuka())
            ->orderBy('tanggal', $selesai ? 'desc' : 'asc')
            ->orderBy('waktu_mulai')
            ->limit(100)
            ->get()
            ->groupBy(fn (Kegiatan $k) => $k->tanggal->toDateString());
    }

    #[Computed]
    public function jumlahMendatang(): int
    {
        return self::query(auth()->user())->whereIn('status', self::statusTerbuka())->count();
    }

    /**
     * Initial training visible to the user, schools not archived.
     *
     * @return Builder<Kegiatan>
     */
    public static function query(User $user): Builder
    {
        return Kegiatan::query()
            ->visibleTo($user, 'kegiatan.view')
            ->where('tahap', Tahap::Awal->value)
            ->whereHas('sekolah', fn (Builder $q) => $q->whereNull('diarsipkan_at'))
            ->with(['sekolah.cabang', 'metode', 'mentorPelaksana']);
    }

    /** @return list<string> */
    public static function statusTerbuka(): array
    {
        return [StatusKegiatan::BelumDimulai->value, StatusKegiatan::SedangBerlangsung->value];
    }

    /** @return list<string> */
    private static function statusSelesai(): array
    {
        return [StatusKegiatan::Selesai->value, StatusKegiatan::Dibatalkan->value];
    }
}
