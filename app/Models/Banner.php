<?php

namespace App\Models;

use App\Enums\AppTarget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Banner extends Model
{
    /**
     * App screens a banner can open (AppTarget value => key => label). The apps map the same keys to their routes
     * in ridex_core's CoreRoutes.bannerScreens and each app's Routes.bannerScreens, so keep them in sync.
     */
    public const SCREENS = [
        'both' => ['wallet' => 'Wallet', 'referrals' => 'Refer & earn', 'history' => 'Ride history', 'notifications' => 'Notifications', 'support' => 'Help & support', 'settings' => 'Settings'],
        'rider' => ['promotions' => 'Promotions', 'payment_methods' => 'Payment methods', 'saved_places' => 'Saved places', 'safety' => 'Safety'],
        'driver' => ['earnings' => 'Earnings', 'incentives' => 'Incentives', 'payouts' => 'Payouts', 'vehicles' => 'Vehicles'],
    ];

    protected $fillable = ['title', 'image', 'action_type', 'action_value', 'app', 'zone_id', 'starts_at', 'ends_at', 'sort_order', 'is_active'];

    protected $appends = ['image_url'];

    /** app reads as an AppTarget (rider, driver or both), starts_at and ends_at as dates, is_active as a boolean. */
    protected function casts(): array
    {
        return [
            'app' => AppTarget::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    /** The zone the banner is limited to; null shows it in every zone. */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    /** Banners currently live, optionally for a zone (NULL zone = everywhere). */
    public function scopeLive(Builder $query, ?int $zoneId = null): Builder
    {
        return $query->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->where(fn ($q) => $q->whereNull('zone_id')->orWhere('zone_id', $zoneId))
            ->orderBy('sort_order');
    }

    /** What a tap should do (action_type => label); action_value holds the URL, promo code or app screen key. */
    public static function actionLabels(): array
    {
        return ['url' => __('Open a link'), 'promo' => __('Apply a promo code'), 'screen' => __('Open an app screen')];
    }

    /** Screens a banner shown in $app can open: the ones both apps have, plus that app's own. */
    public static function screensFor(AppTarget $app): array
    {
        return self::SCREENS[AppTarget::Both->value] + ($app === AppTarget::Both ? [] : self::SCREENS[$app->value]);
    }

    /** Translated label of an app screen key from SCREENS; an unknown key is shown as it is. */
    public static function screenLabel(string $key): string
    {
        return __(array_merge(...array_values(self::SCREENS))[$key] ?? $key);
    }

    /** Same rules as scopeLive(), for one banner. */
    public function state(): string
    {
        return match (true) {
            ! $this->is_active => 'inactive',
            (bool) $this->starts_at?->isFuture() => 'scheduled',
            (bool) $this->ends_at?->isPast() => 'expired',
            default => 'active',
        };
    }

    /** Full URL of the banner image (image_url, added to the JSON), or null when there is no image. */
    public function getImageUrlAttribute(): ?string
    {
        return storage_url($this->image);
    }
}
