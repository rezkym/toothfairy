<?php

namespace App\Actions\Notifications;

use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;

class MarkNotificationAsRead
{
    public function handle(User $user, string $notificationId): DatabaseNotification
    {
        // D-159: relasi user menjadi otorisasi kepemilikan; UUID asing/hilang tetap 404.
        $notification = $user->notifications()->findOrFail($notificationId);
        $notification->markAsRead();

        return $notification;
    }
}
