<?php

namespace App\Listeners;

use App\Events\ChatMessageSent;
use App\Listeners\Concerns\OnNotificationsQueue;
use App\Services\Realtime\RealtimePublisher;
use Illuminate\Contracts\Queue\ShouldQueue;

class PublishChatActivity implements ShouldQueue
{
    use OnNotificationsQueue;

    /** Writes the ride's Firebase node that both apps listen to. */
    public function __construct(private readonly RealtimePublisher $publisher) {}

    /** Bumps the ride's updated_at in Firebase, so open chat screens fetch the new message. */
    public function handle(ChatMessageSent $event): void
    {
        $this->publisher->touchRide($event->message->ride);
    }
}
