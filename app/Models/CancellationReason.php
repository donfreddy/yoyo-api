<?php

namespace App\Models;

use App\Enums\AppTarget;
use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\ScopedToApp;
use Illuminate\Database\Eloquent\Model;

class CancellationReason extends Model
{
    use HasTranslations, ScopedToApp;

    protected $fillable = ['app', 'reason', 'translations', 'sort_order', 'is_active'];

    /** app reads as an AppTarget (which app offers the reason), translations as the per-language texts, is_active as a boolean. */
    protected function casts(): array
    {
        return [
            'app' => AppTarget::class,
            'translations' => 'array',
            'is_active' => 'boolean',
        ];
    }
}
