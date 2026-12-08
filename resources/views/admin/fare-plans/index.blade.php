<x-admin.layout :title="__('Fare Plans')">
    <x-admin.page-header :title="__('Fare Plans')" :subtitle="__('Default plans apply everywhere; a zone plan overrides the default inside that zone.')">
        @can('pricing.edit')
            <x-admin.button icon="plus" :href="route('admin.fare-plans.create')">{{ __('Add fare plan') }}</x-admin.button>
        @endcan
    </x-admin.page-header>

    <x-admin.card :padding="false">
        <form method="GET" class="flex flex-wrap items-end gap-3 border-b border-gray-200 p-4 dark:border-gray-800">
            <div class="w-44"><x-admin.select name="vehicle_type" :options="$vehicleTypes" :value="request('vehicle_type')" :placeholder="__('All vehicle types')" /></div>
            <div class="w-40"><x-admin.select name="service" :options="$services" :value="request('service')" :placeholder="__('All services')" /></div>
            <div class="w-56"><x-admin.select name="zone" :options="['default' => __('Default (all zones)')] + $zones" :value="request('zone')" :placeholder="__('All zones')" /></div>
            <x-admin.button type="submit" variant="secondary" icon="funnel">{{ __('Filter') }}</x-admin.button>
        </form>

        @if ($plans->isEmpty())
            <x-admin.empty :message="__('No fare plans match. Vehicle types without a plan cannot be booked.')" icon="calculator" />
        @else
            <div class="overflow-x-auto">
                <table class="table-base">
                    <thead>
                        <tr><th>{{ __('Vehicle type') }}</th><th>{{ __('Zone') }}</th><th>{{ __('Service') }}</th><th class="!text-end">{{ __('Base') }}</th><th class="!text-end">{{ __('Per km') }}</th><th class="!text-end">{{ __('Per min') }}</th><th class="!text-end">{{ __('Minimum') }}</th><th class="!text-end">{{ __('Commission') }}</th><th>{{ __('Status') }}</th><th></th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($plans as $plan)
                            <tr>
                                <td class="font-medium text-gray-900 dark:text-gray-100">{{ $plan->vehicleType?->name }}</td>
                                <td>
                                    @if ($plan->zone)
                                        {{ $plan->zone->name }} <span class="text-xs text-gray-400">{{ $plan->zone->city?->name }}</span>
                                    @else
                                        <span class="rounded bg-gray-100 px-1.5 py-0.5 text-xs font-medium dark:bg-gray-800">{{ __('Default') }}</span>
                                    @endif
                                </td>
                                <td><x-admin.status :value="$plan->service_type" /></td>
                                @if ($plan->service_type->value === 'rental')
                                    <td colspan="3" class="text-end text-xs text-gray-500">{{ trans_choice(':count package|:count packages', count($plan->rental_packages ?? [])) }}: {{ collect($plan->rental_packages)->map(fn ($p) => $p['hours'].'h '.money($p['price']))->implode(' · ') }}</td>
                                @else
                                    <td class="text-end tabular-nums">{{ money($plan->base_fare) }}</td>
                                    <td class="text-end tabular-nums">{{ money($plan->service_type->value === 'outstation' ? data_get($plan->outstation_settings, 'per_km_one_way', $plan->per_km) : $plan->per_km) }}</td>
                                    <td class="text-end tabular-nums">{{ money($plan->per_minute) }}</td>
                                @endif
                                <td class="text-end tabular-nums">{{ money($plan->minimum_fare) }}</td>
                                <td class="text-end tabular-nums">{{ $plan->commission_type === 'percentage' ? rtrim(rtrim(number_format($plan->commission_value, 2), '0'), '.').'%' : money($plan->commission_value) }}</td>
                                <td><x-admin.status :value="$plan->is_active ? 'active' : 'inactive'" /></td>
                                <td class="text-end"><x-admin.button size="sm" variant="ghost" :href="route('admin.fare-plans.edit', $plan)">{{ auth('admin')->user()->can('pricing.edit') ? __('Edit') : __('View') }}</x-admin.button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-admin.card>
</x-admin.layout>
