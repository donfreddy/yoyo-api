<?php

namespace App\Http\Requests\Admin;

use App\Models\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RoleRequest extends FormRequest
{
    /** Any admin with roles.edit may create a role; editing refuses the Super Admin role, their own role and roles with more access. */
    public function authorize(): bool
    {
        $role = $this->route('role');

        return ! $role || $this->user()->canEditRole($role);
    }

    /** Admin role form: unique name, description and at least one permission, each one the admin holds themselves. */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:50', Rule::unique('admin_roles', 'name')->ignore($this->route('role'))],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['required', 'array'],
            // Only permissions the admin holds, so no one can grant more than they have (see Admin::canGrant).
            'permissions.*' => ['integer', Rule::in(Permission::whereIn('slug', $this->user()->grantablePermissions())->pluck('id')->all())],
        ];
    }

    /** Asks for at least one permission and explains that admins can only grant permissions they hold. */
    public function messages(): array
    {
        return [
            'permissions.required' => __('Pick at least one permission.'),
            'permissions.*.in' => __('You can only grant permissions you have yourself.'),
        ];
    }

    /** The role's name and description, without the permissions. */
    public function roleData(): array
    {
        return $this->safe()->only(['name', 'description']);
    }

    /** The ticked permission IDs as integers, ready to sync to the role. */
    public function permissionIds(): array
    {
        return array_map('intval', $this->validated('permissions'));
    }
}
