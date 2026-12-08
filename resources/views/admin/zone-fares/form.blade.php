@php($editing = $fare->exists)
<x-admin.layout :title="$editing ? __('Edit fixed fare') : __('New fixed fare')">
    <x-admin.page-header :title="$editing ? __('Edit fixed fare') : __('New fixed fare')" :back="route('admin.zone-fares.index')" />

    <form method="POST" action="{{ $editing ? route('admin.zone-fares.update', $fare) : route('admin.zone-fares.store') }}" class="max-w-3xl space-y-6">
        @csrf
        @if ($editing) @method('PUT') @endif

        <x-admin.card :title="__('Fare')">
            <div class="grid gap-5 sm:grid-cols-2">
                <x-admin.select name="pickup_zone_id" :label="__('From zone')" :options="$zones" :value="$fare->pickup_zone_id" required />
                <x-admin.select name="drop_zone_id" :label="__('To zone')" :options="$zones" :value="$fare->drop_zone_id" required />
                <x-admin.select name="vehicle_type_id" :label="__('Vehicle type')" :options="$vehicleTypes" :value="$fare->vehicle_type_id" :placeholder="__('All vehicle types')" />
                <x-admin.input name="amount" type="number" min="0" step="0.01" :label="__('Fixed fare')" :value="$fare->amount" required :hint="__('Replaces the distance and time charge; fees, tax, waiting and tolls are added as usual.')" />
            </div>
        </x-admin.card>

        <x-admin.card>
            <div class="space-y-4">
                <x-admin.toggle name="both_ways" :label="__('Both ways')" :checked="$fare->both_ways" :hint="__('The same price from the second zone back to the first.')" />
                <x-admin.toggle name="apply_surge" :label="__('Surge applies')" :checked="$fare->apply_surge" :hint="__('Off: the price stays fixed at busy times too.')" />
                <x-admin.toggle name="is_active" :label="__('Active')" :checked="$fare->is_active" />
            </div>
            <div class="mt-5 flex gap-2">
                <x-admin.button type="submit">{{ $editing ? __('Save changes') : __('Create fixed fare') }}</x-admin.button>
                <x-admin.button variant="secondary" :href="route('admin.zone-fares.index')">{{ __('Cancel') }}</x-admin.button>
            </div>
        </x-admin.card>
    </form>
</x-admin.layout>
