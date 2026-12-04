<?php

namespace App\Filament\Livewire;

use Filament\Actions\Action;
use Filament\Livewire\DatabaseNotifications as BaseDatabaseNotifications;
use Filament\Notifications\Notification;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Notifications\DatabaseNotification;

/**
 * Notification bell in the top bar (Filament database notifications, per-user `read_at`).
 * Adds an explicit "Tandai dibaca" to each unread notification, besides the existing "Lihat" link
 * (where present) and "Tandai semua dibaca". Reading a notification never reviews a sidebar menu.
 *
 * Its polling must stay passive for the idle timeout: this class is listed in
 * App\Support\Session\ActivityClassifier::PASSIVE_COMPONENTS (TD-04).
 */
class DatabaseNotifications extends BaseDatabaseNotifications
{
    #[Unexposed]
    public function getNotification(DatabaseNotification $notification): Notification
    {
        $tampil = parent::getNotification($notification);

        if (! $notification->unread()) {
            return $tampil;
        }

        return $tampil->actions([
            ...$tampil->getActions(),
            Action::make('tandaiDibaca')->label('Tandai dibaca')->link()->color('gray')->markAsRead(),
        ]);
    }
}
