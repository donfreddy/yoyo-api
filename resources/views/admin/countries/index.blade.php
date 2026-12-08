<x-admin.layout :title="__('Countries')">
    <x-admin.page-header :title="__('Countries')" :subtitle="__('Dialling code, currency and default timezone for the cities in each country.')">
        @can('zones.create')
            <x-admin.button icon="plus" :href="route('admin.countries.create')">{{ __('Add country') }}</x-admin.button>
        @endcan
    </x-admin.page-header>

    @include('admin.zones.partials.nav')

    <x-admin.card :padding="false">
        @if ($countries->isEmpty())
            <x-admin.empty :message="__('No countries yet.')" icon="flag" />
        @else
            <div class="overflow-x-auto">
                <table class="table-base">
                    <thead><tr><th>{{ __('Country') }}</th><th>{{ __('Dialling code') }}</th><th>{{ __('Currency') }}</th><th>{{ __('Timezone') }}</th><th class="!text-end">{{ __('Cities') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($countries as $country)
                            <tr>
                                <td>
                                    <p class="font-medium text-gray-900 dark:text-gray-100">{{ $country->flag }} {{ $country->name }}</p>
                                    <p class="text-xs text-gray-500">{{ $country->iso2 }}{{ $country->iso3 ? ' · '.$country->iso3 : '' }}</p>
                                </td>
                                <td class="tabular-nums">{{ $country->phone_code }}</td>
                                <td>{{ $country->currency_code }} <span class="text-gray-500">{{ $country->currency_symbol }}</span></td>
                                <td class="text-sm">{{ $country->timezone ?? '—' }}</td>
                                <td class="text-end tabular-nums">{{ number_format($country->cities_count) }}</td>
                                <td><x-admin.status :value="$country->is_active ? 'active' : 'inactive'" /></td>
                                <td class="text-end">
                                    <div class="flex justify-end gap-1">
                                        @can('zones.edit')<x-admin.button size="sm" variant="ghost" icon="pencil-square" :href="route('admin.countries.edit', $country)">{{ __('Edit') }}</x-admin.button>@endcan
                                        @can('zones.delete')
                                            <form method="POST" action="{{ route('admin.countries.destroy', $country) }}" data-confirm="{{ __('Delete country “:name”?', ['name' => $country->name]) }}">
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
            <div class="border-t border-gray-200 px-4 py-3 dark:border-gray-800">{{ $countries->links() }}</div>
        @endif
    </x-admin.card>
</x-admin.layout>
