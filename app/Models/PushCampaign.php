<?php

namespace App\Models;

use App\Enums\PushAudience;
use App\Enums\PushCampaignStatus;
use App\Jobs\SendPushCampaign;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Admin-composed push + inbox message, sent now or at `scheduled_at` (see ridex:send-push-campaigns). */
class PushCampaign extends Model
{
    protected $fillable = ['title', 'body', 'image', 'audience', 'zone_id', 'status', 'data', 'scheduled_at', 'sent_at', 'recipients_count', 'created_by'];

    protected $attributes = ['status' => 'scheduled'];

    /** audience and status read as enums, data (the deep-link payload) as an array, scheduled_at and sent_at as dates. */
    protected function casts(): array
    {
        return [
            'audience' => PushAudience::class,
            'status' => PushCampaignStatus::class,
            'data' => 'array',
            'scheduled_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    /** Optional zone that narrows the audience (see recipients()); null sends to every zone. */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    /** The admin who composed the campaign. */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }

    /** Still-scheduled campaigns whose send time has passed (the scheduler checks for them every minute). */
    public function scopeDue(Builder $query): Builder
    {
        return $query->where('status', PushCampaignStatus::Scheduled)->where('scheduled_at', '<=', now());
    }

    /** Active users in the audience; a zone narrows it to drivers based there and riders who rode there. */
    public function recipients(): Builder
    {
        return User::query()->active()
            ->when($this->audience === PushAudience::Riders, fn (Builder $query) => $query->riders())
            ->when($this->audience === PushAudience::Drivers, fn (Builder $query) => $query->drivers())
            ->when($this->zone_id, fn (Builder $query) => $query->where(fn (Builder $inZone) => $inZone
                ->whereHas('driver', fn (Builder $driver) => $driver->where('zone_id', $this->zone_id))
                ->orWhereHas('rides', fn (Builder $ride) => $ride->where('zone_id', $this->zone_id))));
    }

    /** Queues delivery exactly once: only the caller that moves it out of "scheduled" dispatches the job. */
    public function startSending(): bool
    {
        $claimed = static::whereKey($this->id)->where('status', PushCampaignStatus::Scheduled)->update(['status' => PushCampaignStatus::Sending]) === 1;
        if ($claimed) {
            $this->status = PushCampaignStatus::Sending;
            $this->syncOriginalAttribute('status');
            SendPushCampaign::dispatch($this);
        }

        return $claimed;
    }

    /** Public URL of the campaign image shown in the push and the inbox, or null without one. */
    public function getImageUrlAttribute(): ?string
    {
        return storage_url($this->image);
    }
}
