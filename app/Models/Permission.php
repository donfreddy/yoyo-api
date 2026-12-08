<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

class Permission extends Model
{
    /** Role editor names where a module's slug reads badly; the rest are the slug in words. */
    private const MODULE_LABELS = [
        'documents' => 'KYC documents', 'pricing' => 'Fare plans', 'surge' => 'Surge pricing', 'zones' => 'Zones, cities & countries',
        'wallet' => 'Wallet transactions', 'sos' => 'SOS alerts', 'lost_items' => 'Lost & found', 'notifications' => 'Push notifications',
        'cms' => 'Content (CMS)', 'activity_logs' => 'Activity log',
    ];

    protected $fillable = ['name', 'slug', 'module'];

    /** Admin roles that hold this permission (admin_role_permission pivot). */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(AdminRole::class, 'admin_role_permission');
    }

    /** A module's translated heading in the role editor: its MODULE_LABELS name, else the slug in words ("promo_codes" → "Promo codes"). */
    public static function moduleLabel(string $module): string
    {
        return __(self::MODULE_LABELS[$module] ?? Str::ucfirst(str_replace('_', ' ', $module)));
    }

    /** "drivers.approve" → "Approve". */
    public function actionLabel(): string
    {
        return __(Str::ucfirst(Str::after($this->slug, '.')));
    }
}
