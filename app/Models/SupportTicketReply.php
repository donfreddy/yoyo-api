<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class SupportTicketReply extends Model
{
    protected $fillable = ['support_ticket_id', 'sender_type', 'sender_id', 'message', 'attachments'];

    /** A reply bumps the ticket's updated_at, so lists sort by latest activity. */
    protected $touches = ['ticket'];

    /** attachments (a JSON list) read as an array. */
    protected function casts(): array
    {
        return ['attachments' => 'array'];
    }

    /** The ticket this reply belongs to; saving a reply bumps the ticket's updated_at. */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(SupportTicket::class, 'support_ticket_id');
    }

    /** User (rider/driver) or Admin. */
    public function sender(): MorphTo
    {
        return $this->morphTo();
    }
}
