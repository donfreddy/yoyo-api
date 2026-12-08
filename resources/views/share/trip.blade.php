<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" style="--brand: {{ brand_color() }}" class="h-full">
<head>
    <x-admin.head :title="__('Live trip')" :admin="false" />
    @vite('resources/js/trip-share.js')
</head>
<body class="flex h-full flex-col bg-gray-50 font-sans text-gray-900 dark:bg-gray-950 dark:text-gray-100">
    <header class="flex items-center gap-3 border-b border-gray-200 bg-white px-4 py-3 dark:border-gray-800 dark:bg-gray-900">
        <span class="flex size-8 items-center justify-center rounded-lg bg-brand-500 text-sm font-bold text-white">{{ mb_substr(setting('branding.app_name'), 0, 1) }}</span>
        <div class="min-w-0">
            <p id="trip-status" class="truncate font-semibold">{{ __('Loading trip…') }}</p>
            <p id="trip-vehicle" class="truncate text-sm text-gray-500 dark:text-gray-400"></p>
        </div>
    </header>
    <div id="trip-map" class="flex-1"
         data-url="{{ route('api.v1.trips.share', request()->route('token')) }}"
         data-tile-url="{{ setting('map.tile_url') }}"
         data-tile-attribution="{{ setting('map.tile_attribution') }}"
         data-status-accepted="{{ __('Driver is on the way to pick up') }}"
         data-status-arrived="{{ __('Driver has arrived at pickup') }}"
         data-status-started="{{ __('On the way to the destination') }}"
         data-status-searching="{{ __('Looking for a driver') }}"
         data-status-scheduled="{{ __('Ride scheduled') }}"></div>
</body>
</html>
