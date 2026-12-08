<x-admin.layout :title="__('Edit driver')">
    <x-admin.page-header :title="__('Edit driver')" :subtitle="$driver->user->name" :back="route('admin.drivers.show', $driver)" />

    <x-admin.card class="max-w-3xl">
        <form method="POST" action="{{ route('admin.drivers.update', $driver) }}" enctype="multipart/form-data" class="space-y-5">
            @csrf @method('PUT')
            <x-admin.file-input name="avatar" :label="__('Profile photo')" :preview="$driver->user->avatar ? $driver->user->avatar_url : null"
                :removeName="$driver->user->avatar ? 'remove_avatar' : null" :hint="__('Riders see this photo. Once the driver is verified, only an admin can change it.')" />
            @include('admin.partials.user-fields', ['user' => $driver->user])
            <div class="sm:w-1/2">
                <x-admin.select name="city_id" :label="__('Operating city')" :options="$cities" :value="$driver->city_id" :placeholder="__('Select a city')" required />
            </div>
            <div class="flex gap-2 pt-2">
                <x-admin.button type="submit">{{ __('Save changes') }}</x-admin.button>
                <x-admin.button variant="secondary" :href="route('admin.drivers.show', $driver)">{{ __('Cancel') }}</x-admin.button>
            </div>
        </form>
    </x-admin.card>
</x-admin.layout>
