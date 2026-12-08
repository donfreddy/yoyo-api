<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;

/**
 * All rows live in one cache entry as stored, so API secrets stay encrypted there; any write flushes it.
 * Encrypted rows are decrypted only into the in-process memo.
 */
class Setting extends Model
{
    // v2: the cached rows include is_public, so the apps' config is served from the cache too.
    public const CACHE_KEY = 'ridex.settings.rows.v2';

    /** In-process memo on top of the persistent cache (reset by flushCache()). */
    private static ?array $memo = null;

    protected $fillable = ['group', 'key', 'value', 'type', 'is_public', 'is_encrypted'];

    protected $hidden = ['value'];

    /** is_public (sent to the mobile apps) and is_encrypted (value stored encrypted) read as booleans. */
    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
            'is_encrypted' => 'boolean',
        ];
    }

    /** Saving or deleting any setting flushes the settings cache, so the next read loads fresh values. */
    protected static function booted(): void
    {
        static::saved(fn () => static::flushCache());
        static::deleted(fn () => static::flushCache());
    }

    /** @return array<string, mixed> key => typed value */
    public static function allCached(): array
    {
        try {
            return static::$memo ??= static::hydrate(static::cachedRows())->mapWithKeys(fn (Setting $s) => [$s->key => $s->typedValue()])->all();
        } catch (QueryException $e) {
            // Not cached, so settings load once the DB is reachable / migrated; config applies meanwhile.
            report($e);

            return [];
        }
    }

    /** The setting's typed value from the cache, or $default when it is unset or empty (setting() passes the config value). */
    public static function getValue(string $key, mixed $default = null): mixed
    {
        $value = static::allCached()[$key] ?? null;

        return $value ?? $default;
    }

    /** Create or update a setting, keeping its existing type/flags. */
    public static function setValue(string $key, mixed $value, string $group = 'general', string $type = 'string', bool $isPublic = false, bool $encrypted = false): self
    {
        $setting = static::firstOrNew(['key' => $key]);
        if (! $setting->exists) {
            $setting->fill(['group' => $group, 'type' => $type, 'is_public' => $isPublic, 'is_encrypted' => $encrypted]);
        }
        $setting->value = $setting->serialize($value);
        $setting->save();

        return $setting;
    }

    /** Public settings for the mobile apps (branding, currency, feature flags...), read from the settings cache. */
    public static function publicSettings(): array
    {
        return static::hydrate(array_values(array_filter(static::cachedRows(), fn (array $row) => (bool) $row['is_public'])))
            ->mapWithKeys(fn (Setting $s) => [$s->key => $s->typedValue()])
            ->undot()
            ->all();
    }

    /** Every row as stored (encrypted values stay encrypted), from the persistent cache. */
    private static function cachedRows(): array
    {
        return Cache::rememberForever(self::CACHE_KEY,
            fn () => static::query()->get(['key', 'value', 'type', 'is_encrypted', 'is_public'])->map->getAttributes()->all());
    }

    /** Forgets the cached rows and this process's memo; the next read reloads every setting from the database. */
    public static function flushCache(): void
    {
        static::$memo = null;
        Cache::forget(self::CACHE_KEY);
    }

    /** Before installation there is no database: every setting() falls back to config until the next flushCache(). */
    public static function useConfigDefaults(): void
    {
        static::$memo = [];
    }

    /**
     * The stored value, decrypted when flagged and cast by its type (integer, float, boolean, json → array, else string).
     * Empty reads as null; so does a value that no longer decrypts (APP_KEY changed), which also logs a warning.
     */
    public function typedValue(): mixed
    {
        $raw = $this->value;
        if ($raw === null || $raw === '') {
            return null;
        }
        if ($this->is_encrypted) {
            try {
                $raw = Crypt::decryptString($raw);
            } catch (DecryptException) {
                Log::warning("Setting [{$this->key}] cannot be decrypted (APP_KEY changed?) – re-enter it in Admin → Settings.");

                return null;
            }
        }

        return match ($this->type) {
            'integer' => (int) $raw,
            'float' => (float) $raw,
            'boolean' => filter_var($raw, FILTER_VALIDATE_BOOLEAN),
            'json' => json_decode($raw, true),
            default => $raw,
        };
    }

    /** Turns a value into the stored text for this setting's type (JSON, 1/0 for booleans), encrypted when flagged; null stays null. */
    public function serialize(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $string = match ($this->type) {
            'json' => json_encode($value),
            'boolean' => $value ? '1' : '0',
            default => (string) $value,
        };

        return $this->is_encrypted ? Crypt::encryptString($string) : $string;
    }
}
