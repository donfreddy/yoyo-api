<?php

namespace App\Notifications\Channels;

use App\Jobs\SendPushNotification;
use App\Models\User;
use App\Notifications\AppNotification;
use Illuminate\Notifications\Notification;

/** Notification channel that queues an FCM push (the HTTP call never slows the request down). */
class FcmChannel
{
    /** Queues the FCM push (SendPushNotification) once the database transaction commits; users without a device token are skipped. */
    public function send(object $notifiable, Notification $notification): void
    {
        if ($notifiable instanceof User && $notifiable->fcm_token && $notification instanceof AppNotification) {
            SendPushNotification::dispatch($notifiable, $notification->toPush($notifiable))->afterCommit();
        }
    }
}
