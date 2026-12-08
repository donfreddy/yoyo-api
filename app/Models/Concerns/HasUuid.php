<?php

namespace App\Models\Concerns;

use Illuminate\Support\Str;

/**
 * Numeric `id` stays the primary key (fast joins); the UUID is exposed publicly
 * (share links, receipts) so sequential IDs never leak business volume.
 */
trait HasUuid
{
    /** Gives each new record a random UUID before it is first saved, unless one was already set. */
    protected static function bootHasUuid(): void
    {
        static::creating(function ($model) {
            $model->uuid ??= (string) Str::uuid();
        });
    }
}
