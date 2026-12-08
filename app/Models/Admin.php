<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/** Admin panel user (guard: "admin", session based). */
class Admin extends Authenticatable
{
    use Notifiable, SoftDeletes;

    protected $fillable = [
        'admin_role_id', 'name', 'email', 'phone', 'password', 'avatar',
        'is_active', 'last_login_at', 'last_login_ip',
    ];

    protected $hidden = ['password', 'remember_token'];

    /** Hashes the password when it is set; is_active reads as a boolean and last_login_at as a date. */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    /** The role whose permissions this admin holds (admin_role_id). */
    public function role(): BelongsTo
    {
        return $this->belongsTo(AdminRole::class, 'admin_role_id');
    }

    /** Whether the admin's role is Super Admin (false when no role is set); such admins pass every permission check. */
    public function isSuperAdmin(): bool
    {
        return (bool) $this->role?->isSuperAdmin();
    }

    /** Used by the admin Gate (e.g. @can('rides.view')); super admins implicitly hold every permission. */
    public function hasPermission(string $permission): bool
    {
        return $this->isSuperAdmin() || ($this->role?->hasPermission($permission) ?? false);
    }

    /** Permission slugs this admin may put into a role: their own (a Super Admin holds them all). */
    public function grantablePermissions(): array
    {
        return $this->isSuperAdmin() ? Permission::pluck('slug')->all() : ($this->role?->permissionSlugs() ?? []);
    }

    /** Admins hand out only access they hold themselves (roles and the accounts using them), so no one can raise their own. */
    public function canGrant(AdminRole $role): bool
    {
        return $this->isSuperAdmin() || (! $role->isSuperAdmin() && ! array_diff($role->permissionSlugs(), $this->grantablePermissions()));
    }

    /** Super Admin and the admin's own role are fixed; any other role needs roles.edit and no access beyond the admin's. */
    public function canEditRole(AdminRole $role): bool
    {
        return $this->hasPermission('roles.edit') && ! $role->isSuperAdmin() && ! $role->is($this->role) && $this->canGrant($role);
    }
}
