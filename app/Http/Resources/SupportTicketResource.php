<?php

namespace App\Http\Resources;

use App\Models\Ride;
use App\Models\SupportTicket;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SupportTicket */
class SupportTicketResource extends JsonResource
{
    /** The user's ticket: number, category, status, subject, description, disputed amount, ride, replies and whether it takes replies. */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'ticket_number' => $this->ticket_number,
            'category' => $this->category->value,
            'status' => $this->status->value,
            'subject' => $this->subject,
            'description' => $this->description,
            'disputed_amount' => $this->disputed_amount !== null ? (float) $this->disputed_amount : null,
            'ride' => $this->whenLoaded('ride', fn (Ride $ride) => ['uuid' => $ride->uuid, 'booking_number' => $ride->booking_number]),
            'replies' => SupportTicketReplyResource::collection($this->whenLoaded('replies')),
            'can_reply' => ! $this->status->isClosed(),
            'resolved_at' => $this->resolved_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
