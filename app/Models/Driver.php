<?php

namespace App\Models;

use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Enums\DriverApprovalStatus;
use App\Enums\RideStatus;
use App\Enums\VehicleStatus;
use App\Services\Maps\GeoPoint;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Driver profile (1:1 with a "driver" User). Holds KYC state and the live dispatch fields:
 * is_online, is_on_trip, current_lat/lng, location_updated_at.
 */
class Driver extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id', 'city_id', 'zone_id', 'current_vehicle_id', 'approval_status', 'rejection_reason',
        'approved_at', 'approved_by', 'is_online', 'is_on_trip', 'current_lat', 'current_lng',
        'heading', 'location_updated_at', 'last_online_at', 'last_trip_ended_at', 'payout_details',
    ];

    /** approval_status reads as a DriverApprovalStatus, flags as booleans, GPS as floats; payout_details (bank details) is stored encrypted. */
    protected function casts(): array
    {
        return [
            'approval_status' => DriverApprovalStatus::class,
            'approved_at' => 'datetime',
            'is_online' => 'boolean',
            'is_on_trip' => 'boolean',
            'current_lat' => 'float',
            'current_lng' => 'float',
            'location_updated_at' => 'datetime',
            'last_online_at' => 'datetime',
            'last_trip_ended_at' => 'datetime',
            'last_spoof_at' => 'datetime',
            'total_earnings' => 'decimal:2',
            'payout_details' => 'encrypted:array', // Bank details encrypted at rest
        ];
    }

    /** The app account behind this profile (a "driver" User), which holds the name, phone and wallet. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The city the driver works in; its timezone sets the driver's local day and earnings periods. */
    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    /** The zone the driver's latest GPS position is in (updated with each location report), or null outside every zone. */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    /** Every vehicle the driver has added, any status. */
    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class);
    }

    /** The active vehicle (current_vehicle_id); its type decides which ride requests the driver is offered. */
    public function currentVehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'current_vehicle_id');
    }

    /** The driver's documents in any status: personal ones (vehicle_id null) and vehicle ones. */
    public function documents(): HasMany
    {
        return $this->hasMany(DriverDocument::class);
    }

    /** The rides this driver took, any status. */
    public function rides(): HasMany
    {
        return $this->hasMany(Ride::class);
    }

    /** Every dispatch offer sent to this driver: pending, accepted, rejected, timed out or cancelled. */
    public function rideRequests(): HasMany
    {
        return $this->hasMany(RideRequest::class);
    }

    /** One row per stretch online (going online to going offline); the open one has no ended_at. Feeds online-time totals. */
    public function onlineSessions(): HasMany
    {
        return $this->hasMany(DriverOnlineSession::class);
    }

    /** Every destination the driver set in destination mode, ended ones included (they count towards the daily limit). */
    public function destinations(): HasMany
    {
        return $this->hasMany(DriverDestination::class);
    }

    /** Destination mode: where the driver is heading now, if anywhere (at most one open row). */
    public function activeDestination(): HasOne
    {
        return $this->hasOne(DriverDestination::class)->whereNull('ended_at');
    }

    /** The driver's progress towards incentives, one row per incentive and period. */
    public function incentiveProgress(): HasMany
    {
        return $this->hasMany(DriverIncentiveProgress::class);
    }

    /** The admin who approved the driver; null if the driver was never approved. */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'approved_by');
    }

    /** Drivers whose application an admin has approved. */
    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('approval_status', DriverApprovalStatus::Approved);
    }

    /**
     * Drivers eligible for a new offer: approved, online, free, with a fresh GPS fix.
     * The dispatch service adds distance & vehicle filters.
     */
    public function scopeAvailable(Builder $query): Builder
    {
        $staleAfter = (int) setting('dispatch.location_stale_seconds');

        return $query->approved()
            ->where('is_online', true)
            ->where('is_on_trip', false)
            ->whereNotNull('current_lat')
            ->where('location_updated_at', '>=', now()->subSeconds($staleAfter));
    }

    /** Indexed bounding-box pre-filter; exact distance is checked afterwards. */
    public function scopeWithinBoundingBox(Builder $query, float $lat, float $lng, float $radiusKm): Builder
    {
        [$minLat, $maxLat, $minLng, $maxLng] = (new GeoPoint($lat, $lng))->boundingBox($radiusKm);

        return $query->whereBetween('current_lat', [$minLat, $maxLat])->whereBetween('current_lng', [$minLng, $maxLng]);
    }

    /** Drivers whose current vehicle is approved (and of $vehicleTypeId, when given). */
    public function scopeServingVehicleType(Builder $query, ?int $vehicleTypeId = null): Builder
    {
        return $query->whereHas('currentVehicle', fn ($q) => $q->where('status', VehicleStatus::Approved)
            ->when($vehicleTypeId, fn ($q) => $q->where('vehicle_type_id', $vehicleTypeId)));
    }

    /** Whether an admin has approved the driver; going online, taking rides and earnings need it (EnsureDriverApproved). */
    public function isApproved(): bool
    {
        return $this->approval_status === DriverApprovalStatus::Approved;
    }

    /** Acceptance rate in % of the offers the driver got, less withdrawn ones (100 for new drivers with no requests yet). */
    public function getAcceptanceRateAttribute(): float
    {
        return $this->total_requests > 0
            ? round($this->accepted_requests / $this->total_requests * 100, 1)
            : 100.0;
    }

    /** The driver's city timezone: "today", earnings periods and incentive periods follow local time. */
    public function timezone(): string
    {
        return $this->city?->effective_timezone ?? config('app.timezone');
    }

    /** Start of the driver's local day, in the app timezone that stored timestamps use. */
    public function localStartOfDay(): CarbonInterface
    {
        return today($this->timezone())->setTimezone(config('app.timezone'));
    }

    /** The ride the driver is on now (the newest one in an active status), or null when free. */
    public function activeRide(): ?Ride
    {
        return $this->rides()->whereIn('status', RideStatus::activeValues())->latest()->first();
    }

    /**
     * Personal KYC documents still missing or rejected (driver app onboarding checklist).
     *
     * @return array<int, DocumentType>
     */
    public function missingDocuments(): array
    {
        $valid = $this->documents()
            ->whereNull('vehicle_id')
            ->whereIn('status', [DocumentStatus::Pending, DocumentStatus::Approved])
            ->pluck('document_type')
            ->map(fn ($type) => $type instanceof DocumentType ? $type->value : $type)
            ->all();

        return array_values(array_filter(
            DocumentType::requiredForDriver(),
            fn (DocumentType $type) => ! in_array($type->value, $valid, true)
        ));
    }
}
