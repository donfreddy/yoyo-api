<?php

namespace App\Services\Chat;

use App\Enums\ChatMessageType;
use App\Events\ChatMessageSent;
use App\Exceptions\ApiException;
use App\Models\ChatMessage;
use App\Models\Ride;
use App\Models\User;
use Illuminate\Support\Collection;

/** In-ride chat between the rider and the driver; open while the driver is on the way or driving. */
class ChatService
{
    /** @return Collection<int, ChatMessage> oldest first; with $afterId only newer messages (polling) */
    public function messages(Ride $ride, User $user, ?int $afterId = null): Collection
    {
        $this->otherParticipant($ride, $user);

        return $ride->chatMessages()
            ->when($afterId, fn ($query) => $query->where('id', '>', $afterId))
            ->latest('id')
            ->limit((int) setting('chat.history_limit'))
            ->get()
            ->reverse()
            ->values();
    }

    /** Saves the message for the other participant and fires ChatMessageSent; refuses non-participants, chat switched off or a ride not in progress. */
    public function send(Ride $ride, User $sender, string $text, ChatMessageType $type = ChatMessageType::Text): ChatMessage
    {
        $receiver = $this->otherParticipant($ride, $sender);

        if (! setting('features.in_app_chat')) {
            throw new ApiException(__('Chat is not available.'), 403, 'chat_disabled');
        }
        if (! $ride->status->isOngoing()) {
            throw new ApiException(__('Chat is only available during the trip.'), 409, 'chat_closed');
        }

        $message = ChatMessage::create([
            'ride_id' => $ride->id,
            'sender_id' => $sender->id,
            'receiver_id' => $receiver->id,
            'type' => $type,
            'message' => $text,
        ]);

        ChatMessageSent::dispatch($message);

        return $message;
    }

    /** Marks every unread message sent to $user on this ride as read; 403 when they are not one of its two participants. */
    public function markRead(Ride $ride, User $user): void
    {
        $this->otherParticipant($ride, $user);

        $ride->chatMessages()->where('receiver_id', $user->id)->whereNull('read_at')->update(['read_at' => now()]);
    }

    /** The rider when $user is the driver and vice versa; only the two of them may use the chat. */
    private function otherParticipant(Ride $ride, User $user): User
    {
        $ride->loadMissing(['rider', 'driver.user']);
        $driverUser = $ride->driver?->user;

        return match (true) {
            $ride->rider_id === $user->id && $driverUser !== null => $driverUser,
            $driverUser?->id === $user->id && $ride->rider !== null => $ride->rider,
            default => throw new ApiException(__('This conversation is not available.'), 403, 'not_participant'),
        };
    }
}
