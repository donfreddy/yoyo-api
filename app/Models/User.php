<?php

namespace App\Models;

use App\Enums\DeviceRisk;
use App\Enums\DriverApprovalStatus;
use App\Enums\RideStatus;
use App\Enums\UserStatus;
use App\Enums\UserType;
use App\Models\Concerns\HasUuid;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

/** Mobile app account – a rider or a driver (see `user_type`); drivers also own a {@see Driver} profile. */
class User extends Authenticatable implements HasLocalePreference
{
    use HasApiTokens, HasFactory, HasUuid, Notifiable, SoftDeletes;

    protected $fillable = [
        'user_type', 'name', 'email', 'country_code', 'phone', 'password', 'avatar',
        'gender', 'date_of_birth', 'address', 'status', 'language', 'referral_code', 'referred_by',
        'fcm_token', 'device_type', 'app_version', 'social_provider', 'social_id',
        'notification_preferences', 'email_verified_at', 'phone_verified_at', 'last_login_at',
        // wallet_balance, rating, total_ratings are intentionally NOT fillable:
        // only WalletService / RatingService may change them.
    ];

    protected $hidden = ['password', 'remember_token', 'fcm_token', 'social_id'];

    /** Mirror DB column defaults so freshly created (not re-fetched) models are complete. */
    protected $attributes = [
        'status' => 'active',
        'language' => 'en',
        'wallet_balance' => 0,
        'rating' => 5.00,
        'total_ratings' => 0,
    ];

    protected $appends = ['avatar_url'];

    /** user_type and status read as enums, the password is hashed when set, wallet_balance and rating with 2 decimals, JSON columns as arrays. */
    protected function casts(): array
    {
        return [
            'user_type' => UserType::class,
            'status' => UserStatus::class,
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'device_risks' => 'array',
            'device_risks_reported_at' => 'datetime',
            'date_of_birth' => 'date',
            'password' => 'hashed',
            'wallet_balance' => 'decimal:2',
            'rating' => 'decimal:2',
            'notification_preferences' => 'array',
        ];
    }

    /** Gives every new account a unique referral code unless one is set. */
    protected static function booted(): void
    {
        static::creating(function (User $user) {
            $user->referral_code ??= static::generateReferralCode();
        });
    }

    /** 8 random capitals and digits, retried until no user (deleted ones included) has the code. */
    public static function generateReferralCode(): string
    {
        do {
            $code = strtoupper(Str::random(8));
        } while (static::withTrashed()->where('referral_code', $code)->exists());

        return $code;
    }

    /** The driver profile (KYC state, vehicles, live dispatch fields); only driver accounts have one. */
    public function driver(): HasOne
    {
        return $this->hasOne(Driver::class);
    }

    /** The user whose referral code this user signed up with. */
    public function referrer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referred_by');
    }

    /** Users who signed up with this user's referral code. */
    public function referredUsers(): HasMany
    {
        return $this->hasMany(User::class, 'referred_by');
    }

    /** Referral records for the people this user invited, with each reward's status. */
    public function referrals(): HasMany
    {
        return $this->hasMany(Referral::class, 'referrer_id');
    }

    /** Rides booked as a rider. */
    public function rides(): HasMany
    {
        return $this->hasMany(Ride::class, 'rider_id');
    }

    /** Wallet ledger entries (credits and debits, each with the balance before and after). */
    public function walletTransactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class);
    }

    /** Payments the user made: ride fares, tips and wallet top-ups. */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** The rider's cards saved at Stripe (mirrored here); the default one is charged when a card ride ends. */
    public function savedCards(): HasMany
    {
        return $this->hasMany(SavedCard::class);
    }

    /** Payout requests from the wallet (drivers cashing out their earnings). */
    public function withdrawals(): HasMany
    {
        return $this->hasMany(Withdrawal::class);
    }

    /** The rider's saved places (home, work, other) for quick booking. */
    public function savedPlaces(): HasMany
    {
        return $this->hasMany(SavedPlace::class);
    }

    /** Contacts texted when the user presses SOS; those set to auto-share also get each trip's live link. */
    public function emergencyContacts(): HasMany
    {
        return $this->hasMany(EmergencyContact::class);
    }

    /** SOS alerts the user raised. */
    public function sosAlerts(): HasMany
    {
        return $this->hasMany(SosAlert::class);
    }

    /** Support tickets the user opened. */
    public function supportTickets(): HasMany
    {
        return $this->hasMany(SupportTicket::class);
    }

    /** Ratings this user gave the other side of their rides. */
    public function ratingsGiven(): HasMany
    {
        return $this->hasMany(Rating::class, 'rater_id');
    }

    /** Ratings this user received; the user's rating column is their average. */
    public function ratingsReceived(): HasMany
    {
        return $this->hasMany(Rating::class, 'ratee_id');
    }

    /** Rider accounts only. */
    public function scopeRiders(Builder $query): Builder
    {
        return $query->where('user_type', UserType::Rider);
    }

    /** Driver accounts only, whatever their approval state. */
    public function scopeDrivers(Builder $query): Builder
    {
        return $query->where('user_type', UserType::Driver);
    }

    /** Accounts whose status is active (not inactive, suspended or banned). */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', UserStatus::Active);
    }

    /** Whether this is a rider account. */
    public function isRider(): bool
    {
        return $this->user_type === UserType::Rider;
    }

    /** A driver's name, date of birth and photo were checked with their documents (or are being checked): support changes them. */
    public function identityLocked(): bool
    {
        return $this->isDriver() && in_array($this->driver?->approval_status, [DriverApprovalStatus::UnderReview, DriverApprovalStatus::Approved], true);
    }

    /** Whether this is a driver account; its driver profile may still be awaiting approval. */
    public function isDriver(): bool
    {
        return $this->user_type === UserType::Driver;
    }

    /** Whether the account status is active; the API refuses inactive, suspended and banned accounts. */
    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }

    /** Admin profile line: the latest findings from the app's security checks, or null if none reported yet. */
    public function deviceSecuritySummary(): ?string
    {
        if (! $this->device_risks_reported_at) {
            return null;
        }
        $labels = array_map(fn (string $code) => DeviceRisk::tryFrom($code)?->label() ?? $code, $this->device_risks ?? []);

        return ($labels ? implode(', ', $labels) : __('Passed')).' · '.$this->device_risks_reported_at->diffForHumans();
    }

    /** Full international number, e.g. +15550001111. */
    public function getFullPhoneAttribute(): ?string
    {
        return $this->phone ? full_phone($this->country_code, $this->phone) : null;
    }

    /** Public URL of the profile photo, or null without one; always included in the JSON as avatar_url. */
    public function getAvatarUrlAttribute(): ?string
    {
        return storage_url($this->avatar);
    }

    /** Profile completion gate after first login: a name and a verified phone (social sign-ups must add one). */
    public function isProfileComplete(): bool
    {
        return filled($this->name) && $this->phone_verified_at !== null;
    }

    /** The rider's ride that is currently in progress (if any). */
    public function activeRide(): ?Ride
    {
        return $this->rides()->whereIn('status', RideStatus::activeValues())->latest()->first();
    }

    /** Whether the user opted in to a notification channel (default: yes). */
    public function wantsNotification(string $key): bool
    {
        return (bool) data_get($this->notification_preferences, $key, true);
    }

    /** Notifications and mails are rendered in the user's app language. */
    public function preferredLocale(): ?string
    {
        return $this->language;
    }

    /** Used by Laravel's FCM/notification channels. */
    public function routeNotificationForFcm(): ?string
    {
        return $this->fcm_token;
    }
}
