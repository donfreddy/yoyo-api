<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;

class Language extends Model
{
    protected $fillable = ['name', 'native_name', 'code', 'direction', 'flag', 'is_default', 'is_active', 'sort_order'];

    /** is_default (the language kept in the base text columns) and is_active read as booleans. */
    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** Clears the cached list of active language codes whenever a language is saved or deleted. */
    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget('ridex.language_codes'));
        static::deleted(fn () => Cache::forget('ridex.language_codes'));
    }

    /** Active locale codes (cached) – used by the API locale middleware. */
    public static function activeCodes(): array
    {
        try {
            $codes = Cache::rememberForever('ridex.language_codes', fn () => static::active()->pluck('code')->all());
        } catch (QueryException $e) {
            report($e);
            $codes = [];
        }

        return $codes ?: ['en'];
    }

    /** Active languages, in their sort_order. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('sort_order');
    }

    /** Languages content can be translated into: the default language's text lives in the base columns. */
    public function scopeTranslatable(Builder $query): Builder
    {
        return $query->active()->where('is_default', false);
    }

    /** Whether the language is written right to left (direction "rtl", e.g. Arabic). */
    public function isRtl(): bool
    {
        return $this->direction === 'rtl';
    }
}
