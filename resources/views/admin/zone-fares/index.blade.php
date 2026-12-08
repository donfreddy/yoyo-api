<x-admin.layout :title="__('Fixed Zone Fares')">
    <x-admin.page-header :title="__('Fixed Zone Fares')" :subtitle="__('A fixed price between two zones replaces the distance and time charge of city rides. Fees, tax, waiting and tolls still apply.')">
        @can('pricing.edit')
            <x-admin.button icon="plus" :href="route('admin.zone-fares.create')">{{ __('Add fixed fare') }}</x-admin.button>
        @endcan
    </x-admin.page-header>

    <x-admin.card :padding="false">
        @if ($fares->isEmpty())
            <x-admin.empty :message="__('No fixed fares. Every ride is priced by distance and time.')" icon="arrows-right-left" />
        @else
            <div class="overflow-x-auto">
                <table class="table-base">
                    <thead><tr><th>{{ __('From') }}</th><th>{{ __('To') }}</th><th>{{ __('Vehicle type') }}</th><th class="!text-end">{{ __('Fare') }}</th><th>{{ __('Options') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($fares as $fare)
                            <tr>
                                <td>{{ $fare->pickupZone?->name }}<span class="block text-xs text-gray-500">{{ $fare->pickupZone?->city?->name }}</span></td>
                                <td>{{ $fare->dropZone?->name }}<span class="block text-xs text-gray-500">{{ $fare->dropZone?->city?->name }}</span></td>
                                <td>{{ $fare->vehicleType?->name ?? __('All vehicle types') }}</td>
                                <td class="text-end font-semibold tabular-nums">{{ money($fare->amount) }}</td>
                                <td class="text-xs text-gray-600 dark:text-gray-400">{{ $fare->both_ways ? __('Both ways') : __('This way only') }} · {{ $fare->apply_surge ? __('Surge applies') : __('No surge') }}</td>
                                <td><x-admin.status :value="$fare->is_active ? 'active' : 'inactive'" /></td>
                                <td class="text-end">
                                    @can('pricing.edit')
                                        <div class="flex justify-end gap-1">
                                            <x-admin.button size="sm" variant="ghost" icon="pencil-square" :href="route('admin.zone-fares.edit', $fare)">{{ __('Edit') }}</x-admin.button>
                                            <form method="POST" action="{{ route('admin.zone-fares.destroy', $fare) }}" data-confirm="{{ __('Delete this fixed fare?') }}">
                                                @csrf @method('DELETE')
                                                <x-admin.button size="sm" variant="ghost" icon="trash" type="submit">{{ __('Delete') }}</x-admin.button>
                                            </form>
                                        </div>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-admin.card>
</x-admin.layout>
