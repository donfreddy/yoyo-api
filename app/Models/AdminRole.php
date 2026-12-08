<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class AdminRole extends Model
{
    public const SUPER_ADMIN = 'super-admin';

    protected $fillable = ['name', 'slug', 'description', 'is_system'];

    /** is_system reads as a boolean; it marks the built-in roles, which cannot be deleted. */
    protected function casts(): array
    {
        return ['is_system' => 'boolean'];
    }

    /** Clears the role's cached permission list whenever the role is saved or deleted. */
    protected static function booted(): void
    {
        static::saved(fn (AdminRole $role) => $role->flushPermissionCache());
        static::deleted(fn (AdminRole $role) => $role->flushPermissionCache());
    }

    /** The admin accounts that use this role. */
    public function admins(): HasMany
    {
        return $this->hasMany(Admin::class);
    }

    /** The permissions this role grants (pivot table admin_role_permission). */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'admin_role_permission');
    }

    /** Cached per role – permission checks run on every admin request. */
    public function permissionSlugs(): array
    {
        return Cache::rememberForever("admin_role:{$this->id}:permissions", fn () => $this->permissions()->pluck('slug')->all());
    }

    /** Whether the role grants this permission slug (e.g. "rides.view"), checked against the cached list. */
    public function hasPermission(string $permission): bool
    {
        return in_array($permission, $this->permissionSlugs(), true);
    }

    /** Whether this is the built-in Super Admin role (slug "super-admin"). */
    public function isSuperAdmin(): bool
    {
        return $this->slug === self::SUPER_ADMIN;
    }

    /** Roles $admin may assign: none with access beyond their own. */
    public static function grantableBy(Admin $admin): Collection
    {
        return static::orderBy('name')->get()->filter(fn (AdminRole $role) => $admin->canGrant($role))->values();
    }

    /** A new role's slug from its name, numbered when another role already uses it. */
    public static function uniqueSlug(string $name): string
    {
        $slug = $base = Str::slug($name) ?: 'role';
        for ($number = 2; static::where('slug', $slug)->exists(); $number++) {
            $slug = "{$base}-{$number}";
        }

        return $slug;
    }

    /** Call after syncing permissions: $role->permissions()->sync($ids); $role->flushPermissionCache(); */
    public function flushPermissionCache(): void
    {
        Cache::forget("admin_role:{$this->id}:permissions");
    }
}
