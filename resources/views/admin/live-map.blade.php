<x-admin.layout :title="__('Live Map')">
    <x-slot:head>@vite('resources/js/live-map.js')</x-slot:head>

    <x-admin.page-header :title="__('Live Map')" :subtitle="__('Online drivers and active rides, refreshed every :s seconds.', ['s' => $refreshSeconds])" />

    <div class="mb-4 flex flex-wrap items-center gap-4 text-sm">
        @foreach (['free' => ['#10b981', __('Available')], 'on_trip' => ['#3b82f6', __('On trip')], 'stale' => ['#9ca3af', __('No recent GPS')], 'searching' => ['#f59e0b', __('Searching for driver')], 'rides' => ['#8b5cf6', __('Active rides')]] as $key => [$color, $label])
            <span class="inline-flex items-center gap-2 rounded-lg border border-gray-200 bg-white px-3 py-1.5 dark:border-gray-800 dark:bg-gray-900">
                <span class="size-2.5 rounded-full" style="background: {{ $color }}"></span>
                {{ $label }} <span class="font-semibold tabular-nums" data-counter="{{ $key }}">0</span>
            </span>
        @endforeach
        <span class="ms-auto inline-flex items-center gap-2 text-gray-500 dark:text-gray-400" role="timer">
            <x-heroicon-o-arrow-path class="size-4" data-countdown-icon />
            <span class="tabular-nums" data-countdown>{{ __('Updating…') }}</span>
        </span>
    </div>

    <div class="card overflow-hidden">
        <div id="live-map" class="h-[calc(100vh-16rem)] min-h-96"
             data-url="{{ route('admin.live-map.data') }}"
             data-tile-url="{{ setting('map.tile_url') }}"
             data-tile-attribution="{{ setting('map.tile_attribution') }}"
             data-center="{{ json_encode($center) }}"
             data-refresh-seconds="{{ $refreshSeconds }}"
             data-view-label="{{ __('Open') }}"
             data-next-label="{{ __('Next update in :s s') }}"
             data-updating-label="{{ __('Updating…') }}"
             data-failed-label="{{ __('Update failed. Retrying in :s s') }}"></div>
    </div>
</x-admin.layout>
