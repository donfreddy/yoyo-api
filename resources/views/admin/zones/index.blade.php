<x-admin.layout :title="__('Zones')">
    <x-slot:head>@vite('resources/js/zone-map.js')</x-slot:head>

    <x-admin.page-header :title="__('Zones')" :subtitle="__('Service areas drawn on the map. Fare plans, surge rules and airport fees apply by zone; where zones overlap, the higher priority wins.')">
        @can('zones.create')
            <x-admin.button icon="plus" :href="route('admin.zones.create', array_filter(['city_id' => $cityId]))">{{ __('Add zone') }}</x-admin.button>
        @endcan
    </x-admin.page-header>

    @include('admin.zones.partials.nav')

    <form method="GET" class="mb-4 max-w-xs">
        <x-admin.select name="city_id" :options="$cities" :value="$cityId" :placeholder="__('All cities')" onchange="this.form.submit()" :aria-label="__('City')" />
    </form>

    @if ($mapZones)
        <div class="card mb-6 overflow-hidden">
            <div id="zones-map" class="h-96"
                 data-center="{{ json_encode($center) }}"
                 data-zones="{{ json_encode($mapZones) }}"
                 data-tile-url="{{ setting('map.tile_url') }}"
                 data-tile-attribution="{{ setting('map.tile_attribution') }}"></div>
            <div class="flex flex-wrap gap-4 border-t border-gray-200 px-5 py-3 text-xs text-gray-500 dark:border-gray-800 dark:text-gray-400">
                @foreach (['#0f9d58' => __('Zone'), '#8b5cf6' => __('Airport'), '#9ca3af' => __('Inactive')] as $color => $label)
                    <span class="inline-flex items-center gap-2"><span class="size-2.5 rounded-full" style="background: {{ $color }}"></span>{{ $label }}</span>
                @endforeach
                @can('zones.edit')<span>{{ __('Click a zone to edit it.') }}</span>@endcan
            </div>
        </div>
    @endif

    <x-admin.card :padding="false">
        @if ($zones->isEmpty())
            <x-admin.empty :message="__('No zones yet. Draw one to start taking rides in a city.')" icon="globe-alt" />
        @else
            <div class="overflow-x-auto">
                <table class="table-base">
                    <thead><tr><th>{{ __('Zone') }}</th><th>{{ __('City') }}</th><th class="!text-end">{{ __('Priority') }}</th><th>{{ __('Pricing') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($zones as $zone)
                            <tr>
                                <td>
                                    <p class="font-medium text-gray-900 dark:text-gray-100">{{ $zone->name }}</p>
                                    @if ($zone->is_airport)
                                        <p class="text-xs text-gray-500">✈ {{ __('Airport') }} · {{ __(':fee fee', ['fee' => money(data_get($zone->settings, 'airport_fee', 0))]) }}</p>
                                    @endif
                                </td>
                                <td>{{ $zone->city?->name ?? '—' }}</td>
                                <td class="text-end tabular-nums">{{ $zone->priority }}</td>
                                <td class="text-sm">{{ trans_choice(':count fare plan|:count fare plans', $zone->fare_plans_count) }}<span class="block text-xs text-gray-500">{{ trans_choice(':count surge rule|:count surge rules', $zone->surge_settings_count) }}</span></td>
                                <td><x-admin.status :value="$zone->is_active ? 'active' : 'inactive'" /></td>
                                <td class="text-end">
                                    <div class="flex justify-end gap-1">
                                        @can('zones.edit')<x-admin.button size="sm" variant="ghost" icon="pencil-square" :href="route('admin.zones.edit', $zone)">{{ __('Edit') }}</x-admin.button>@endcan
                                        @can('zones.delete')
                                            <form method="POST" action="{{ route('admin.zones.destroy', $zone) }}" data-confirm="{{ __('Delete zone “:name”? Past rides keep their history.', ['name' => $zone->name]) }}">
                                                @csrf @method('DELETE')
                                                <x-admin.button type="submit" size="sm" variant="ghost" icon="trash" class="text-red-600 dark:text-red-400" :aria-label="__('Delete')" />
                                            </form>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-gray-200 px-4 py-3 dark:border-gray-800">{{ $zones->links() }}</div>
        @endif
    </x-admin.card>
</x-admin.layout>
