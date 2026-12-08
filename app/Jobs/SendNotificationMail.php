<?php

namespace App\Jobs;

use App\Models\User;
use App\Notifications\AppNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/** Sends a notification's email with Laravel's mail channel, in the user's language. */
class SendNotificationMail implements ShouldQueue
{
    use Queueable;

    /** Mail servers fail transiently; a few spaced retries are safe. */
    public int $tries = 3;

    public int $backoff = 60;

    /** The recipient and the app notification whose toMail() becomes the email. */
    public function __construct(public readonly User $user, public readonly AppNotification $notification) {}

    /** Sends only the mail channel, right now; a failure throws, so the queue tries again ($tries attempts, $backoff seconds apart). */
    public function handle(): void
    {
        Notification::sendNow($this->user, $this->notification, ['mail']);
    }
}
