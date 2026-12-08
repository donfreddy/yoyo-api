<?php

namespace App\Models;

use App\Enums\AppTarget;
use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\ScopedToApp;
use Illuminate\Database\Eloquent\Model;

/** CMS page: About Us, Terms & Conditions, Privacy Policy... */
class Page extends Model
{
    use HasTranslations, ScopedToApp;

    protected $fillable = ['slug', 'title', 'content', 'translations', 'app', 'is_active'];

    /** app reads as an AppTarget (which app shows the page), translations as the per-language texts, is_active as a boolean. */
    protected function casts(): array
    {
        return [
            'app' => AppTarget::class,
            'translations' => 'array',
            'is_active' => 'boolean',
        ];
    }
}
