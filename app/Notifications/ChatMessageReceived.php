<?php

namespace App\Notifications;

use App\Models\ChatMessage;
use App\Services\Notification\PushMessage;
use Illuminate\Support\Str;

/** Push only: the conversation itself lives in the chat screen. */
class ChatMessageReceived extends AppNotification
{
    private const PREVIEW_LENGTH = 100;

    /** A chat message just sent during a ride; the listener notifies its receiver. */
    public function __construct(private readonly ChatMessage $message) {}

    /** "chat.message"; an open screen for the same ride shows the message itself instead of a second notice. */
    protected function type(): string
    {
        return 'chat.message';
    }

    /** The sender's name, or "New message" when the sender is unknown. */
    protected function title(object $notifiable): string
    {
        return $this->message->sender?->name ?? __('New message');
    }

    /** The message text, shortened to PREVIEW_LENGTH characters. */
    protected function body(object $notifiable): string
    {
        return Str::limit($this->message->message, self::PREVIEW_LENGTH);
    }

    /** The uuid of the ride the chat belongs to; tapping the push in the rider app opens that ride. */
    protected function payload(): array
    {
        return ['ride_uuid' => $this->message->ride?->uuid];
    }

    /** Users can switch chat pushes off with the "chat" preference. */
    protected function preference(): ?string
    {
        return 'chat';
    }

    /** Never stored in the inbox; the conversation itself lives in the chat screen. */
    protected function storeInInbox(): bool
    {
        return false;
    }

    /** The ride updates channel, so the message pops up on screen and is queued ahead of bulk pushes. */
    protected function pushChannel(): string
    {
        return PushMessage::CHANNEL_RIDE_UPDATES;
    }

    /** The other party is usually waiting on the reply (at the pickup, or on the way to it). */
    protected function urgent(): bool
    {
        return true;
    }
}
