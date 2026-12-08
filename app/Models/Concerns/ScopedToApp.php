<?php

namespace App\Models\Concerns;

use App\Enums\AppTarget;
use Illuminate\Database\Eloquent\Builder;

/** Content with an `app` column (rider / driver / both) and an `is_active` flag. */
trait ScopedToApp
{
    /** Active rows meant for $app ("rider" or "driver") or for both apps. */
    public function scopeForApp(Builder $query, string $app): Builder
    {
        return $query->where('is_active', true)->whereIn('app', [$app, AppTarget::Both->value]);
    }
}
