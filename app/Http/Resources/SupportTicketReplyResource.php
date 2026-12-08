<?php

namespace App\Http\Resources;

use App\Models\SupportTicketReply;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SupportTicketReply */
class SupportTicketReplyResource extends JsonResource
{
    /** A ticket reply: message, time and is_mine (whether the viewer wrote it) instead of the sender's identity. */
    public function toArray(Request $request): array
    {
        $user = $request->user();

        return [
            'id' => $this->id,
            'message' => $this->message,
            'is_mine' => $user !== null && $this->sender_type === $user->getMorphClass() && $this->sender_id === $user->id,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
