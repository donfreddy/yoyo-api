<x-admin.layout :title="__('Cities')">
    <x-admin.page-header :title="__('Cities')" :subtitle="__('Each city has its own zones and local time for surge windows and night charges.')">
        @can('zones.create')
            <x-admin.button icon="plus" :href="route('admin.cities.create')">{{ __('Add city') }}</x-admin.button>
        @endcan
    </x-admin.page-header>

    @include('admin.zones.partials.nav')

    <x-admin.card :padding="false">
        @if ($cities->isEmpty())
            <x-admin.empty :message="__('No cities yet.')" icon="building-office-2" />
        @else
            <div class="overflow-x-auto">
                <table class="table-base">
                    <thead><tr><th>{{ __('City') }}</th><th>{{ __('Country') }}</th><th>{{ __('Timezone') }}</th><th class="!text-end">{{ __('Zones') }}</th><th class="!text-end">{{ __('Drivers') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($cities as $city)
                            <tr>
                                <td>
                                    <p class="font-medium text-gray-900 dark:text-gray-100">{{ $city->name }}</p>
                                    <p class="text-xs text-gray-500 tabular-nums">{{ $city->latitude }}, {{ $city->longitude }}</p>
                                </td>
                                <td>{{ $city->country?->flag }} {{ $city->country?->name ?? '—' }}</td>
                                <td class="text-sm">{{ $city->effective_timezone }}@unless ($city->timezone)<span class="block text-xs text-gray-500">{{ __('From the country') }}</span>@endunless</td>
                                <td class="text-end tabular-nums"><a href="{{ route('admin.zones.index', ['city_id' => $city->id]) }}" class="text-brand-600 hover:underline dark:text-brand-400">{{ number_format($city->zones_count) }}</a></td>
                                <td class="text-end tabular-nums">{{ number_format($city->drivers_count) }}</td>
                                <td><x-admin.status :value="$city->is_active ? 'active' : 'inactive'" /></td>
                                <td class="text-end">
                                    <div class="flex justify-end gap-1">
                                        @can('zones.edit')<x-admin.button size="sm" variant="ghost" icon="pencil-square" :href="route('admin.cities.edit', $city)">{{ __('Edit') }}</x-admin.button>@endcan
                                        @can('zones.delete')
                                            <form method="POST" action="{{ route('admin.cities.destroy', $city) }}" data-confirm="{{ __('Delete city “:name”?', ['name' => $city->name]) }}">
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
            <div class="border-t border-gray-200 px-4 py-3 dark:border-gray-800">{{ $cities->links() }}</div>
        @endif
    </x-admin.card>
</x-admin.layout>
