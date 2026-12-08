<?php

namespace App\Models;

use App\Enums\CancelledBy;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\RideStatus;
use App\Enums\RideType;
use App\Events\RideStatusChanged;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * Status changes MUST go through RideStatus::canTransitionTo() and are recorded
 * in ride_status_logs for a full audit timeline.
 */
class Ride extends Model
{
    use HasUuid, SoftDeletes;

    /** farePlan() memo, keyed by plan id (resources read the plan more than once). */
    private array $farePlans = [];

    protected $fillable = [
        'booking_number', 'rider_id', 'idempotency_key', 'booked_by_admin_id', 'driver_id', 'vehicle_id', 'vehicle_type_id', 'zone_id', 'city_id',
        'ride_type', 'status', 'is_round_trip', 'is_airport_ride', 'scheduled_at', 'rental_hours', 'rental_package',
        'is_for_other', 'passenger_name', 'passenger_phone',
        'pickup_address', 'pickup_lat', 'pickup_lng', 'pickup_note', 'passenger_count', 'luggage_count',
        'drop_address', 'drop_lat', 'drop_lng', 'route_polyline', 'otp', 'share_token',
        'estimated_distance_km', 'estimated_duration_min', 'actual_distance_km', 'actual_duration_min', 'waiting_minutes',
        'currency', 'estimated_fare', 'surge_multiplier', 'promo_code_id', 'discount_amount', 'toll_amount',
        'tip_amount', 'tax_amount', 'total_fare', 'commission_amount', 'driver_earning', 'fare_breakdown',
        'payment_method', 'payment_status', 'cancelled_by', 'cancel_reason', 'cancellation_fee',
        'dispatch_round', 'dispatch_started_at', 'manual_dispatch',
        'accepted_at', 'arrived_at', 'started_at', 'completed_at', 'cancelled_at',
    ];

    /** The OTP is only revealed to the rider through a dedicated resource. */
    protected $hidden = ['otp'];

    /** ride_type, status, payment_* and cancelled_by read as enums, money with 2 decimals, coordinates and km as floats, JSON as arrays. */
    protected function casts(): array
    {
        return [
            'ride_type' => RideType::class,
            'status' => RideStatus::class,
            'payment_method' => PaymentMethod::class,
            'payment_status' => PaymentStatus::class,
            'cancelled_by' => CancelledBy::class,
            'is_round_trip' => 'boolean',
            'is_airport_ride' => 'boolean',
            'is_for_other' => 'boolean',
            'manual_dispatch' => 'boolean',
            'passenger_count' => 'integer',
            'luggage_count' => 'integer',
            'rental_package' => 'array',
            'fare_breakdown' => 'array',
            'pickup_lat' => 'float',
            'pickup_lng' => 'float',
            'drop_lat' => 'float',
            'drop_lng' => 'float',
            'estimated_distance_km' => 'float',
            'actual_distance_km' => 'float',
            'estimated_fare' => 'decimal:2',
            'surge_multiplier' => 'float',
            'discount_amount' => 'decimal:2',
            'toll_amount' => 'decimal:2',
            'tip_amount' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'total_fare' => 'decimal:2',
            'commission_amount' => 'decimal:2',
            'driver_earning' => 'decimal:2',
            'cancellation_fee' => 'decimal:2',
            'scheduled_at' => 'datetime',
            'dispatch_started_at' => 'datetime',
            'accepted_at' => 'datetime',
            'arrived_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** On create, fills in a missing booking number and currency, and a random start-of-trip OTP of the set length when OTPs are on. */
    protected static function booted(): void
    {
        static::creating(function (Ride $ride) {
            $ride->booking_number ??= static::generateBookingNumber();
            $ride->currency ??= (string) setting('currency.code');
            if ($ride->otp === null && setting('ride.otp_enabled')) {
                $length = (int) setting('ride.otp_length');
                $ride->otp = str_pad((string) random_int(0, 10 ** $length - 1), $length, '0', STR_PAD_LEFT);
            }
        });
    }

    /** The booking prefix setting plus 8 random capitals and digits, retried until no ride (deleted ones included) has it. */
    public static function generateBookingNumber(): string
    {
        $prefix = (string) setting('ride.booking_prefix');
        do {
            $number = $prefix.strtoupper(Str::random(8));
        } while (static::withTrashed()->where('booking_number', $number)->exists());

        return $number;
    }

    /** The rider account that booked the ride (the passenger may be someone else when is_for_other is set). */
    public function rider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rider_id');
    }

    /** The assigned driver's profile (a Driver, not a User); null until a driver accepts, and again if they drop out. */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    /** The vehicle the driver was using when they accepted the ride. */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /** The vehicle type the rider booked; only drivers in a vehicle of this type are offered the ride. */
    public function vehicleType(): BelongsTo
    {
        return $this->belongsTo(VehicleType::class);
    }

    /** The zone the pickup lies in (null for a pickup outside every zone, where that is allowed). */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    /** The city of the pickup zone. */
    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    /** The promo code applied at booking, if any; discount_amount holds what it took off the fare. */
    public function promoCode(): BelongsTo
    {
        return $this->belongsTo(PromoCode::class);
    }

    /** Intermediate stops in visiting order; the pickup and the final drop are on the ride itself. */
    public function stops(): HasMany
    {
        return $this->hasMany(RideStop::class)->orderBy('sort_order');
    }

    /** The GPS trail recorded after the trip started, oldest first; with enough points, the final fare uses its distance. */
    public function locations(): HasMany
    {
        return $this->hasMany(RideLocation::class)->orderBy('recorded_at');
    }

    /** The fare plan the ride was priced with (its id is frozen in the fare breakdown); loaded once per ride model. */
    public function farePlan(): ?FarePlan
    {
        $id = $this->fare_breakdown['fare_plan_id'] ?? null;

        return $id === null ? null : ($this->farePlans[$id] ??= FarePlan::find($id));
    }

    /**
     * What cancelling costs the rider once a driver is on the way: the fare plan's fee, free for a grace period after
     * the accept, always charged once the driver has arrived. Null before that (free) or without a fare plan.
     *
     * @return array{fee: float, free_seconds_left: int}|null
     */
    public function riderCancellationTerms(): ?array
    {
        $plan = in_array($this->status, [RideStatus::Accepted, RideStatus::Arrived], true) ? $this->farePlan() : null;
        if (! $plan) {
            return null;
        }

        $elapsed = $this->accepted_at ? (int) $this->accepted_at->diffInSeconds(now()) : 0;
        $graceLeft = $this->status === RideStatus::Arrived ? 0 : max(0, (int) $plan->free_cancellation_minutes * 60 - $elapsed);

        return ['fee' => (float) $plan->cancellation_fee, 'free_seconds_left' => $graceLeft];
    }

    /** No-shows reported on this ride (at most one of each kind). */
    public function noShowReports(): HasMany
    {
        return $this->hasMany(NoShowReport::class);
    }

    /** The admin who booked the ride for the rider (phone bookings); null for rides booked in the app. */
    public function bookedByAdmin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'booked_by_admin_id');
    }

    /** Dispatch offers sent to drivers for this ride, across all rounds. */
    public function requests(): HasMany
    {
        return $this->hasMany(RideRequest::class);
    }

    /** The status history, oldest first, with who made each change. */
    public function statusLogs(): HasMany
    {
        return $this->hasMany(RideStatusLog::class)->orderBy('id');
    }

    /** Payments for this ride: the fare (cash, wallet or card) and any tips. */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** Both ratings of the ride: the rider's of the driver and the driver's of the rider. */
    public function ratings(): HasMany
    {
        return $this->hasMany(Rating::class);
    }

    /** In-ride chat messages between the rider and the driver. */
    public function chatMessages(): HasMany
    {
        return $this->hasMany(ChatMessage::class);
    }

    /** Lost item reports filed for this ride. */
    public function lostItems(): HasMany
    {
        return $this->hasMany(LostItem::class);
    }

    /** SOS alerts raised during this ride. */
    public function sosAlerts(): HasMany
    {
        return $this->hasMany(SosAlert::class);
    }

    /** Support tickets about this ride, such as fare disputes and safety reports. */
    public function supportTickets(): HasMany
    {
        return $this->hasMany(SupportTicket::class);
    }

    /** The rating the rider gave the driver for this ride, if any. */
    public function riderRating(): HasOne
    {
        return $this->hasOne(Rating::class)->where('rater_type', Rating::RATER_RIDER);
    }

    /** The rating the driver gave the rider for this ride, if any. */
    public function driverRating(): HasOne
    {
        return $this->hasOne(Rating::class)->where('rater_type', Rating::RATER_DRIVER);
    }

    /** Rides looking for a driver or under way (searching, accepted, arrived, started). */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('status', RideStatus::activeValues());
    }

    /** Rides in the given status. */
    public function scopeStatus(Builder $query, RideStatus $status): Builder
    {
        return $query->where('status', $status);
    }

    /** Scheduled rides whose dispatch window has opened. */
    public function scopeDueForDispatch(Builder $query): Builder
    {
        return $query->where('status', RideStatus::Scheduled)
            ->where('scheduled_at', '<=', now()->addMinutes((int) setting('dispatch.scheduled_lead_minutes')))
            ->where('scheduled_at', '>=', now()->subMinutes((int) setting('dispatch.scheduled_expire_minutes')));
    }

    /** Scheduled rides still waiting long after their pickup time (dispatch.scheduled_expire_minutes): too late to send. */
    public function scopeOverdueSchedule(Builder $query): Builder
    {
        return $query->where('status', RideStatus::Scheduled)
            ->where('scheduled_at', '<', now()->subMinutes((int) setting('dispatch.scheduled_expire_minutes')));
    }

    /** Whether the ride is looking for a driver or under way: the same states as scopeActive(). */
    public function isActive(): bool
    {
        return $this->status->isOngoing() || $this->status === RideStatus::Searching;
    }

    /** Whether the user is this ride's rider or its driver. */
    public function involves(User $user): bool
    {
        return $user->isDriver()
            ? $this->driver_id !== null && $this->driver_id === $user->driver?->id
            : $this->rider_id === $user->id;
    }

    /** withCount() / loadCount() spec for the RideResource `unread_messages` badge. */
    public static function unreadMessagesCount(User $user): array
    {
        return ['chatMessages as unread_messages_count' => fn (Builder $query) => $query->where('receiver_id', $user->id)->whereNull('read_at')];
    }

    /**
     * Throws if the transition is illegal. Callers wrap this in a transaction with
     * lockForUpdate() to stay race-safe when two drivers accept simultaneously.
     */
    public function transitionTo(RideStatus $next, ?Model $actor = null, ?string $note = null, ?float $lat = null, ?float $lng = null): void
    {
        if (! $this->status->canTransitionTo($next)) {
            throw new \DomainException("Ride {$this->booking_number} cannot move from {$this->status->value} to {$next->value}.");
        }

        $from = $this->status;
        $this->status = $next;

        $timestampColumn = match ($next) {
            RideStatus::Accepted => 'accepted_at',
            RideStatus::Arrived => 'arrived_at',
            RideStatus::Started => 'started_at',
            RideStatus::Completed => 'completed_at',
            RideStatus::Cancelled => 'cancelled_at',
            default => null,
        };
        if ($timestampColumn) {
            $this->{$timestampColumn} = now();
        }
        $this->save();

        RideStatusChanged::dispatch($this, $from);

        $this->statusLogs()->create([
            'from_status' => $from->value,
            'to_status' => $next->value,
            'actor_type' => $actor?->getMorphClass(),
            'actor_id' => $actor?->getKey(),
            'lat' => $lat,
            'lng' => $lng,
            'note' => $note,
        ]);
    }

    /** Public live-trip-sharing token (created lazily on first share). */
    public function ensureShareToken(): string
    {
        if (! $this->share_token) {
            $this->forceFill(['share_token' => Str::random(40)])->save();
        }

        return $this->share_token;
    }
}
