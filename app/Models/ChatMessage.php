<?php

namespace App\Models;

use App\Enums\ChatMessageType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChatMessage extends Model
{
    protected $fillable = ['ride_id', 'sender_id', 'receiver_id', 'type', 'message', 'meta', 'read_at'];

    /** type reads as a ChatMessageType (text, quick reply, image, location), meta as an array, read_at as a date (null while unread). */
    protected function casts(): array
    {
        return [
            'type' => ChatMessageType::class,
            'meta' => 'array',
            'read_at' => 'datetime',
        ];
    }

    /** The ride whose chat this message belongs to. */
    public function ride(): BelongsTo
    {
        return $this->belongsTo(Ride::class);
    }

    /** The user who wrote the message: the ride's rider or its driver's user account. */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    /** The other side of the chat: the user the message is for, who marks it read. */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'receiver_id');
    }
}
