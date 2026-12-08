@php($rider = $from?->rider)
<x-admin.layout :title="__('Book a ride')">
    <x-slot:head>@vite('resources/js/ride-booking.js')</x-slot:head>
    <x-admin.page-header :title="__('Book a ride')" :subtitle="__('For a rider who calls in. The ride is priced and sent to drivers exactly like an app booking.')" :back="route('admin.rides.index')" />

    <form method="POST" action="{{ route('admin.rides.store') }}" class="max-w-4xl space-y-6" x-data="{ rideType: '{{ old('ride_type', 'instant') }}' }">
        @csrf

        <x-admin.card :title="__('Rider')">
            <div class="grid gap-5 sm:grid-cols-3">
                <x-admin.input name="country_code" :label="__('Country code')" :value="$rider?->country_code ?? $defaultCountryCode" required />
                <x-admin.input name="phone" :label="__('Phone')" :value="$rider?->phone" required inputmode="numeric" />
                <x-admin.input name="name" :label="__('Name')" :value="$rider?->name" :hint="__('Needed only for a new rider.')" />
            </div>
        </x-admin.card>

        <x-admin.card :title="__('Trip')" :padding="false">
            <div class="flex flex-wrap items-center gap-2 border-b border-gray-200 px-5 py-3 dark:border-gray-800">
                <span class="text-sm text-gray-500 dark:text-gray-400">{{ __('Click the map to set:') }}</span>
                <button type="button" data-booking-point="pickup" aria-pressed="true" class="pill pill-idle aria-pressed:bg-brand-600 aria-pressed:text-white">{{ __('Pickup') }}</button>
                <button type="button" data-booking-point="drop" aria-pressed="false" class="pill pill-idle aria-pressed:bg-brand-600 aria-pressed:text-white">{{ __('Destination') }}</button>
            </div>
            <div id="ride-booking-map" class="h-80 w-full"
                 data-center="{{ json_encode($center) }}"
                 data-tile-url="{{ setting('map.tile_url') }}"
                 data-tile-attribution="{{ setting('map.tile_attribution') }}"></div>
            @foreach (['pickup', 'drop'] as $point)
                <input type="hidden" name="{{ $point }}_lat" id="{{ $point }}_lat" value="{{ old($point.'_lat', $from?->{$point.'_lat'}) }}">
                <input type="hidden" name="{{ $point }}_lng" id="{{ $point }}_lng" value="{{ old($point.'_lng', $from?->{$point.'_lng'}) }}">
            @endforeach
            <div class="grid gap-5 p-5 sm:grid-cols-2">
                <div>
                    <x-admin.input name="pickup_address" :label="__('Pickup address')" :value="$from?->pickup_address" :hint="__('Leave empty to look it up from the map point.')" />
                    @error('pickup_lat')<p class="form-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <x-admin.input name="drop_address" :label="__('Destination address')" :value="$from?->drop_address" :hint="__('Leave empty to look it up from the map point.')" />
                    @error('drop_lat')<p class="form-error">{{ $message }}</p>@enderror
                </div>
            </div>
        </x-admin.card>

        <x-admin.card :title="__('Ride')">
            <div class="grid gap-5 sm:grid-cols-2">
                <x-admin.select name="vehicle_type_id" :label="__('Vehicle type')" :options="$vehicleTypes" :value="$from?->vehicle_type_id" required />
                <x-admin.select name="payment_method" :label="__('Payment')" :options="['cash' => __('Cash'), 'wallet' => __('Wallet')]" :value="$from?->payment_method?->value === 'wallet' ? 'wallet' : 'cash'" required />
                <x-admin.select name="ride_type" :label="__('When')" :options="['instant' => __('Now'), 'scheduled' => __('Later')]" value="instant" x-model="rideType" required />
                <div x-show="rideType === 'scheduled'" x-cloak>
                    <x-admin.input name="scheduled_at" type="datetime-local" :label="__('Pickup time')" :hint="__('In the server timezone (:tz).', ['tz' => config('app.timezone')])" />
                </div>
                <x-admin.input name="passenger_count" type="number" min="1" :label="__('People')" :value="$from?->passenger_count" />
                <x-admin.input name="luggage_count" type="number" min="0" :label="__('Bags')" :value="$from?->luggage_count" />
                <div class="sm:col-span-2"><x-admin.input name="pickup_note" :label="__('Note for the driver')" :value="$from?->pickup_note" :placeholder="__('e.g. Gate 3')" /></div>
            </div>
            <div class="mt-5">
                <x-admin.toggle name="auto_dispatch" :label="__('Send to nearby drivers automatically')" :checked="true"
                                :hint="__('Off: the ride waits on its page and you choose the driver.')" />
            </div>
            <div class="mt-5 flex gap-2">
                <x-admin.button type="submit" icon="check">{{ __('Book ride') }}</x-admin.button>
                <x-admin.button variant="secondary" :href="route('admin.rides.index')">{{ __('Cancel') }}</x-admin.button>
            </div>
        </x-admin.card>
    </form>
</x-admin.layout>
