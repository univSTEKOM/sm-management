<?php

namespace App\Listeners;

use App\Domain\Sertifikat\Enums\StatusProsesSertifikat;
use App\Domain\Sertifikat\Events\LinkSertifikatDisimpan;
use App\Domain\Sertifikat\Events\RekapPresensiDiunggah;
use App\Domain\Sertifikat\Events\StatusSertifikatDiubah;
use App\Domain\Sertifikat\Models\Sertifikat;
use App\Domain\Shared\Enums\Role;
use App\Filament\Admin\Resources\Sertifikats\SertifikatResource;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Collection;
use Throwable;

/**
 * In-app notifications of Pengelolaan Sertifikat (owner decision 1 Dec 2026):
 *  - recap uploaded or replaced → every active Admin Sertifikat;
 *  - processing started → Superadmin and Admin Pusat;
 *  - SPS link available (status Sertifikat Tersedia, or a link replaced afterwards) → Superadmin
 *    and Admin Pusat.
 * The actor never notifies themselves (BR-NTF-02). Each notification links to the record in the
 * recipient's own panel.
 */
class SendSertifikatNotifications
{
    public function rekapDiunggah(RekapPresensiDiunggah $event): void
    {
        $sertifikat = $this->muat($event->sertifikatId);

        if ($sertifikat === null) {
            return;
        }

        $this->send($this->role([Role::AdminSertifikat]), $event->actorId, $sertifikat, fn () => Notification::make()
            ->title($event->pengganti ? 'File rekap presensi diganti' : 'Rekap presensi tersedia')
            ->body($event->pengganti && in_array($sertifikat->status_proses, [StatusProsesSertifikat::Diproses, StatusProsesSertifikat::Tersedia], true)
                ? "{$this->judul($sertifikat)}: file rekap diganti setelah proses dimulai. Unduh dan tinjau versi terbaru."
                : "{$this->judul($sertifikat)}: rekap presensi siap diunduh untuk proses sertifikat.")
            ->info());
    }

    public function statusDiubah(StatusSertifikatDiubah $event): void
    {
        $sertifikat = $this->muat($event->sertifikatId);

        if ($sertifikat === null) {
            return;
        }

        $notification = match ($event->status) {
            StatusProsesSertifikat::Diproses => fn () => Notification::make()
                ->title('Sertifikat sedang diproses')
                ->body("{$this->judul($sertifikat)}: Admin Sertifikat sudah mengunduh rekap presensi dan mulai memproses sertifikat.")
                ->warning(),
            StatusProsesSertifikat::Tersedia => fn () => Notification::make()
                ->title('Link sertifikat SPS tersedia')
                ->body("{$this->judul($sertifikat)}: sertifikat sudah terbit dan link SPS dapat dibuka.")
                ->success(),
            default => null,
        };

        if ($notification !== null) {
            $this->send($this->role([Role::Superadmin, Role::AdminPusat]), $event->actorId, $sertifikat, $notification);
        }
    }

    /** The link replaced after publication; the first link is announced with "Sertifikat Tersedia". */
    public function linkDisimpan(LinkSertifikatDisimpan $event): void
    {
        $sertifikat = $this->muat($event->sertifikatId);

        if ($sertifikat === null || ! $event->pengganti || ! $sertifikat->isTersedia()) {
            return;
        }

        $this->send($this->role([Role::Superadmin, Role::AdminPusat]), $event->actorId, $sertifikat, fn () => Notification::make()
            ->title('Link sertifikat SPS diperbarui')
            ->body("{$this->judul($sertifikat)}: link SPS diganti.")
            ->info());
    }

    /** @return array<class-string, string> */
    public function subscribe(Dispatcher $events): array
    {
        return [
            RekapPresensiDiunggah::class => 'rekapDiunggah',
            StatusSertifikatDiubah::class => 'statusDiubah',
            LinkSertifikatDisimpan::class => 'linkDisimpan',
        ];
    }

    private function muat(int $id): ?Sertifikat
    {
        return Sertifikat::query()->with(['sekolah', 'program.kategori'])->find($id);
    }

    private function judul(Sertifikat $sertifikat): string
    {
        return "{$sertifikat->kelasLabel()} {$sertifikat->sekolah->nama}";
    }

    /**
     * @param  list<Role>  $roles
     * @return Collection<int, User>
     */
    private function role(array $roles): Collection
    {
        return User::query()
            ->where('aktif', true)
            ->whereIn('role', array_map(fn (Role $role) => $role->value, $roles))
            ->get()
            ->toBase();
    }

    /**
     * @param  Collection<int, User>  $recipients
     * @param  callable(): Notification  $notification
     */
    private function send(Collection $recipients, int $actorId, Sertifikat $sertifikat, callable $notification): void
    {
        // One notification per person, never to the actor (BR-NTF-02); grouped by panel for the link.
        $recipients->unique('id')
            ->filter(fn (User $user) => $user->id !== $actorId && $user->aktif)
            ->groupBy(fn (User $user) => (string) $user->homePanelId())
            ->each(function (Collection $users, string $panel) use ($notification, $sertifikat): void {
                $notification()
                    ->actions($this->tautan($panel, $sertifikat))
                    ->sendToDatabase($users->values());
            });
    }

    /** @return array<int, Action> */
    private function tautan(string $panel, Sertifikat $sertifikat): array
    {
        try {
            $url = SertifikatResource::getUrl('view', ['record' => $sertifikat->id], panel: $panel);
        } catch (Throwable) {
            return [];
        }

        return [Action::make('lihat')->label('Lihat')->url($url)->markAsRead()];
    }
}
