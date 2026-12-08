<?php

namespace App\Listeners;

use App\Events\ChatMessageSent;
use App\Notifications\ChatMessageReceived;

class NotifyChatRecipient
{
    /** Pushes the new message to the other participant unless they switched chat pushes off; no inbox entry is kept. */
    public function handle(ChatMessageSent $event): void
    {
        $message = $event->message->loadMissing(['receiver', 'sender', 'ride']);

        $message->receiver?->notify(new ChatMessageReceived($message));
    }
}
