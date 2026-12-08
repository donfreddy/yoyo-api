<?php

namespace App\Notifications\Channels;

use App\Jobs\SendNotificationMail;
use App\Models\User;
use App\Notifications\AppNotification;
use Illuminate\Notifications\Notification;

/** Queues the email of an app notification: a slow or failing mail server never delays the request. */
class MailChannel
{
    /** Queues the email (SendNotificationMail, retried a few times) once the database transaction commits. */
    public function send(object $notifiable, Notification $notification): void
    {
        if ($notifiable instanceof User && $notification instanceof AppNotification) {
            SendNotificationMail::dispatch($notifiable, $notification)->afterCommit();
        }
    }
}
