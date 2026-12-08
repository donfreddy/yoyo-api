<x-admin.layout :title="__('My profile')">
    <x-admin.page-header :title="__('My profile')" :subtitle="__('Role: :role', ['role' => $admin->role?->name])" />

    <div class="grid gap-6 grid-cols-1 lg:grid-cols-2">
        <x-admin.card :title="__('Account details')">
            <form method="POST" action="{{ route('admin.profile.update') }}" class="space-y-4">
                @csrf @method('PUT')
                <x-admin.input name="name" :label="__('Name')" :value="$admin->name" required />
                <x-admin.input name="email" type="email" :label="__('Email')" :value="$admin->email" required />
                <x-admin.input name="phone" :label="__('Phone')" :value="$admin->phone" />
                <x-admin.button type="submit">{{ __('Save') }}</x-admin.button>
            </form>
        </x-admin.card>

        <x-admin.card :title="__('Change password')">
            <form method="POST" action="{{ route('admin.profile.password') }}" class="space-y-4">
                @csrf @method('PUT')
                <x-admin.input name="current_password" type="password" :label="__('Current password')" bag="password" required autocomplete="current-password" />
                <x-admin.input name="password" type="password" :label="__('New password')" bag="password" required autocomplete="new-password" :hint="__('At least 8 characters with letters and numbers.')" />
                <x-admin.input name="password_confirmation" type="password" :label="__('Confirm new password')" bag="password" required autocomplete="new-password" />
                <x-admin.button type="submit">{{ __('Update password') }}</x-admin.button>
            </form>
        </x-admin.card>
    </div>
</x-admin.layout>
