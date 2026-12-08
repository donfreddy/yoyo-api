<?php

namespace App\Models;

use App\Enums\TicketCategory;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class SupportTicket extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'ticket_number', 'user_id', 'ride_id', 'category', 'priority', 'status', 'subject',
        'description', 'disputed_amount', 'assigned_to', 'resolved_at',
    ];

    /** category, priority and status read as enums, disputed_amount with 2 decimals, resolved_at as a date. */
    protected function casts(): array
    {
        return [
            'category' => TicketCategory::class,
            'priority' => TicketPriority::class,
            'status' => TicketStatus::class,
            'disputed_amount' => 'decimal:2',
            'resolved_at' => 'datetime',
        ];
    }

    /** Gives a new ticket a number such as TK261004K3F9Q ("TK", the date, 5 random characters) unless one is set. */
    protected static function booted(): void
    {
        static::creating(function (SupportTicket $ticket) {
            $ticket->ticket_number ??= 'TK'.now()->format('ymd').strtoupper(Str::random(5));
        });
    }

    /** The rider or driver who opened the ticket. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The ride the ticket is about, if any. */
    public function ride(): BelongsTo
    {
        return $this->belongsTo(Ride::class);
    }

    /** The admin the ticket is assigned to, if any. */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'assigned_to');
    }

    /** The conversation on the ticket (user and admin replies), oldest first. */
    public function replies(): HasMany
    {
        return $this->hasMany(SupportTicketReply::class)->orderBy('id');
    }

    /** Waiting on the support team (queue, menu badge, dashboard). */
    public function scopeNeedsSupport(Builder $query): Builder
    {
        return $query->whereIn('status', TicketStatus::needsSupport());
    }

    /** Urgent first, then high, medium, low (CASE instead of MySQL-only FIELD()). */
    public function scopeMostUrgentFirst(Builder $query): Builder
    {
        $order = array_reverse(TicketPriority::values());

        return $query->orderByRaw('CASE priority '.implode(' ', array_map(fn (int $rank) => "WHEN ? THEN {$rank}", array_keys($order))).' END', $order);
    }
}
