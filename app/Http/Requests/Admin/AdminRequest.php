<?php

namespace App\Http\Requests\Admin;

use App\Models\AdminRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class AdminRequest extends FormRequest
{
    /** Only accounts whose role this admin could grant (see Admin::canGrant). */
    public function authorize(): bool
    {
        $admin = $this->route('admin');

        return ! $admin || $this->user()->canGrant($admin->role);
    }

    /** Keeps the signed-in admin's own role and active flag when they edit themselves; otherwise reads an unticked "active" as false. */
    protected function prepareForValidation(): void
    {
        // No one changes their own role or switches themselves off, so a signed-in admin can't lock the panel out.
        $this->merge($this->isSelf()
            ? ['admin_role_id' => $this->user()->admin_role_id, 'is_active' => true]
            : ['is_active' => $this->boolean('is_active')]);
    }

    /** Admin account form: name, unique email, phone, a role this admin may grant and a confirmed password (optional on edit). */
    public function rules(): array
    {
        $admin = $this->route('admin');

        return [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', Rule::unique('admins', 'email')->ignore($admin)],
            'phone' => ['nullable', 'string', 'max:30'],
            'admin_role_id' => ['required', 'integer', Rule::in(AdminRole::grantableBy($this->user())->modelKeys())],
            'password' => [$admin ? 'nullable' : 'required', 'confirmed', Password::defaults()],
            'is_active' => ['boolean'],
        ];
    }

    /** Explains that a taken email may belong to a deleted admin account. */
    public function messages(): array
    {
        // Deleted accounts keep their email (unique index), so it stays taken.
        return ['email.unique' => __('Another admin account already uses this email, possibly a deleted one.')];
    }

    /** Calls admin_role_id "role" in validation messages. */
    public function attributes(): array
    {
        return ['admin_role_id' => __('role')];
    }

    /** A blank password on edit keeps the current one. */
    public function adminData(): array
    {
        return Arr::except($this->validated(), $this->filled('password') ? [] : ['password']);
    }

    /** Whether the admin being edited is the one signed in. */
    private function isSelf(): bool
    {
        return (bool) $this->route('admin')?->is($this->user());
    }
}
