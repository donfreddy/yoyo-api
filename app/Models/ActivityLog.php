<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Audit trail, e.g. ActivityLog::record('approved', "Approved driver #{$driver->id}", $driver). */
class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['causer_type', 'causer_id', 'subject_type', 'subject_id', 'action', 'description', 'properties', 'ip_address', 'user_agent'];

    /** Extra details (properties, e.g. the changed field names) are stored as JSON and read back as an array. */
    protected function casts(): array
    {
        return ['properties' => 'array'];
    }

    /** Who did it: an Admin or an app User, or null for the system (no one signed in, e.g. a queued job). */
    public function causer(): MorphTo
    {
        return $this->morphTo();
    }

    /** The record the entry is about (a driver, a rider, a zone, a promo code...), or null for general actions. */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /** Entries about $subject, newest first, with who made them (the lists show the causer's name). */
    public function scopeAbout(Builder $query, Model $subject): Builder
    {
        return $query->whereMorphedTo('subject', $subject)->withCauser()->latest('id');
    }

    /** Loads who made each entry, including deleted accounts, so their past actions keep their name. */
    public function scopeWithCauser(Builder $query): Builder
    {
        return $query->with(['causer' => fn (MorphTo $causer) => $causer->withTrashed()]);
    }

    /** Saves an entry with the request's IP and user agent; the causer defaults to the signed-in admin, else the signed-in app user. */
    public static function record(string $action, string $description, ?Model $subject = null, array $properties = [], ?Model $causer = null): self
    {
        $causer ??= auth('admin')->user() ?? auth()->user();

        return static::create([
            'causer_type' => $causer?->getMorphClass(),
            'causer_id' => $causer?->getKey(),
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'action' => $action,
            'description' => $description,
            'properties' => $properties ?: null,
            'ip_address' => request()?->ip(),
            'user_agent' => substr((string) request()?->userAgent(), 0, 255) ?: null,
        ]);
    }
}
