<?php

namespace App\Models;

use App\Enums\AppTarget;
use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\ScopedToApp;
use Illuminate\Database\Eloquent\Model;

/** Predefined in-ride chat replies ("I'm on my way", "Please wait 2 minutes"...). */
class QuickMessage extends Model
{
    use HasTranslations, ScopedToApp;

    protected $fillable = ['app', 'message', 'translations', 'sort_order', 'is_active'];

    /** app reads as an AppTarget (rider, driver or both), translations (the text per language) as an array, is_active as a boolean. */
    protected function casts(): array
    {
        return [
            'app' => AppTarget::class,
            'translations' => 'array',
            'is_active' => 'boolean',
        ];
    }
}
