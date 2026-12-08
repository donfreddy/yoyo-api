<x-admin.layout :title="__('Rides')">
    <x-admin.page-header :title="__('Rides')" :subtitle="__(':active in progress · :total total', ['active' => $activeCount, 'total' => number_format($rides->total())])">
        @can('rides.create')
            <x-admin.button icon="plus" :href="route('admin.rides.create')">{{ __('Book a ride') }}</x-admin.button>
        @endcan
    </x-admin.page-header>

    <x-admin.card :padding="false">
        <form method="GET" class="flex flex-wrap items-end gap-3 border-b border-gray-200 p-4 dark:border-gray-800">
            <div class="min-w-56 flex-1"><x-admin.input name="search" :value="request('search')" :placeholder="__('Booking no., rider or driver name / phone')" /></div>
            <div class="w-40"><x-admin.select name="status" :options="$statuses" :value="request('status')" :placeholder="__('All statuses')" /></div>
            <div class="w-36"><x-admin.select name="type" :options="$types" :value="request('type')" :placeholder="__('All types')" /></div>
            <div class="w-36"><x-admin.select name="vehicle_type" :options="$vehicleTypes" :value="request('vehicle_type')" :placeholder="__('All vehicles')" /></div>
            <div class="w-40"><x-admin.input name="date" type="date" :value="request('date')" /></div>
            <x-admin.button type="submit" variant="secondary" icon="funnel">{{ __('Filter') }}</x-admin.button>
        </form>

        @if ($rides->isEmpty())
            <x-admin.empty :message="__('No rides match your filters.')" icon="map-pin" />
        @else
            <div class="overflow-x-auto">
                <table class="table-base">
                    <thead><tr><th>{{ __('Booking') }}</th><th>{{ __('Rider') }}</th><th>{{ __('Driver') }}</th><th>{{ __('Route') }}</th><th>{{ __('Type') }}</th><th class="!text-end">{{ __('Fare') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($rides as $ride)
                            <tr>
                                <td><span class="font-medium">{{ $ride->booking_number }}</span><span class="block text-xs text-gray-400">{{ ($ride->scheduled_at ?? $ride->created_at)->toDayDateTimeString() }}</span></td>
                                <td>{{ $ride->rider?->name ?? '—' }}</td>
                                <td>{{ $ride->driver?->user?->name ?? '—' }}</td>
                                <td class="max-w-64"><span class="block truncate">{{ $ride->pickup_address }}</span><span class="block truncate text-xs text-gray-400">→ {{ $ride->drop_address ?? __('Open-ended') }}</span></td>
                                <td><span class="text-sm">{{ __($ride->ride_type->label()) }}</span><span class="block text-xs text-gray-400">{{ $ride->vehicleType?->name }}</span></td>
                                <td class="text-end tabular-nums">{{ money($ride->total_fare ?? $ride->estimated_fare) }}</td>
                                <td><x-admin.status :value="$ride->status" /></td>
                                <td class="text-end"><x-admin.button size="sm" variant="ghost" :href="route('admin.rides.show', $ride)">{{ __('View') }}</x-admin.button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-gray-200 px-4 py-3 dark:border-gray-800">{{ $rides->links() }}</div>
        @endif
    </x-admin.card>
</x-admin.layout>
