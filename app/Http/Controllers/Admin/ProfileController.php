<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/** The signed-in admin's own account. */
class ProfileController extends Controller
{
    /** The profile and change-password forms; open to every signed-in admin, whatever their role. */
    public function edit(Request $request): View
    {
        return view('admin.profile.edit', ['admin' => $request->user()]);
    }

    /** Saves the admin's own name, email (unique among admins) and phone. */
    public function update(Request $request): RedirectResponse
    {
        $admin = $request->user();

        $admin->update($request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', Rule::unique('admins', 'email')->ignore($admin->id)],
            'phone' => ['nullable', 'string', 'max:30'],
        ]));

        return back()->with('success', __('Profile updated.'));
    }

    /** Changes the admin's own password once the current one is confirmed; errors go to the "password" bag so each form shows its own. */
    public function updatePassword(Request $request): RedirectResponse
    {
        $validated = $request->validateWithBag('password', [
            'current_password' => ['required', 'current_password:admin'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $request->user()->update(['password' => $validated['password']]);

        return back()->with('success', __('Password changed.'));
    }
}
