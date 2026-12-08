<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\Notification\PushMessage;
use App\Services\Notification\PushService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Sends one push off the request cycle; failures are logged by PushService, never retried in a loop. */
class SendPushNotification implements ShouldQueue
{
    use Queueable;

    /** Ride updates (offers, trip status, chat) go on the notifications queue, ahead of bulk pushes; the rest use the default queue. */
    public function __construct(public readonly User $user, public readonly PushMessage $message)
    {
        if ($message->isRideUpdate()) {
            $this->onQueue(config('ridex.notifications.queue'));
        }
    }

    /** Sends the push to the user's current device token, reloaded in case it changed after queueing. */
    public function handle(PushService $push): void
    {
        $push->send($this->user->fresh() ?? $this->user, $this->message);
    }
}
