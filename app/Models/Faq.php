<?php

namespace App\Models;

use App\Enums\AppTarget;
use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\ScopedToApp;
use Illuminate\Database\Eloquent\Model;

class Faq extends Model
{
    use HasTranslations, ScopedToApp;

    protected $fillable = ['category', 'question', 'answer', 'translations', 'app', 'sort_order', 'is_active'];

    /** app reads as an AppTarget (which app shows the question), translations as the per-language texts, is_active as a boolean. */
    protected function casts(): array
    {
        return [
            'app' => AppTarget::class,
            'translations' => 'array',
            'is_active' => 'boolean',
        ];
    }
}
