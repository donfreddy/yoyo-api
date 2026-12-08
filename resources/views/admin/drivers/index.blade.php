<x-admin.layout :title="__('Drivers')">
    <x-admin.page-header :title="__('Drivers')" :subtitle="__(':count drivers', ['count' => number_format($counts->sum())])" />

    {{-- Approval tabs --}}
    <div class="mb-4 flex flex-wrap gap-1 border-b border-gray-200 text-sm dark:border-gray-800">
        @foreach (['' => __('All')] + $approvalStatuses as $value => $label)
            @php($active = (string) request('approval') === (string) $value)
            <a href="{{ route('admin.drivers.index', array_filter(['approval' => $value] + request()->except('approval', 'page'))) }}"
               @class(['-mb-px flex items-center gap-2 border-b-2 px-3 py-2.5 font-medium whitespace-nowrap',
                       'border-brand-500 text-brand-700 dark:text-brand-300' => $active,
                       'border-transparent text-gray-500 hover:text-gray-700 dark:hover:text-gray-300' => ! $active])>
                {{ __($label) }}
                <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs dark:bg-gray-800">{{ $value === '' ? $counts->sum() : ($counts[$value] ?? 0) }}</span>
            </a>
        @endforeach
    </div>

    <x-admin.card :padding="false">
        <form method="GET" class="flex flex-wrap items-end gap-3 border-b border-gray-200 p-4 dark:border-gray-800">
            <input type="hidden" name="approval" value="{{ request('approval') }}">
            <div class="min-w-56 flex-1"><x-admin.input name="search" :value="request('search')" :placeholder="__('Name, phone, email or plate number')" /></div>
            <div class="w-44"><x-admin.select name="city" :options="$cities" :value="request('city')" :placeholder="__('All cities')" /></div>
            <label class="flex items-center gap-2 pb-2 text-sm text-gray-600 dark:text-gray-400">
                <input type="checkbox" name="online" value="1" @checked(request('online') === '1') class="size-4 rounded border-gray-300 text-brand-600 dark:border-gray-700 dark:bg-gray-900"> {{ __('Online now') }}
            </label>
            <x-admin.button type="submit" variant="secondary" icon="magnifying-glass">{{ __('Filter') }}</x-admin.button>
        </form>

        @if ($drivers->isEmpty())
            <x-admin.empty :message="__('No drivers match your filters.')" icon="identification" />
        @else
            <div class="overflow-x-auto">
                <table class="table-base">
                    <thead><tr><th>{{ __('Driver') }}</th><th>{{ __('City') }}</th><th>{{ __('Vehicle') }}</th><th>{{ __('Trips') }}</th><th>{{ __('Rating') }}</th><th>{{ __('Acceptance') }}</th><th>{{ __('Approval') }}</th><th>{{ __('Account') }}</th><th></th></tr></thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($drivers as $driver)
                            <tr>
                                <td>
                                    <a href="{{ route('admin.drivers.show', $driver) }}" class="flex items-center gap-3">
                                        <span class="relative">
                                            <x-admin.avatar :user="$driver->user" />
                                            @if ($driver->is_online)<span class="absolute -end-0.5 -bottom-0.5 size-3 rounded-full bg-emerald-500 ring-2 ring-white dark:ring-gray-900" title="{{ __('Online') }}"></span>@endif
                                        </span>
                                        <span class="min-w-0">
                                            <span class="block truncate font-medium text-gray-900 dark:text-gray-100">{{ $driver->user->name ?? __('Unnamed driver') }}</span>
                                            <span class="block truncate text-xs text-gray-500">{{ $driver->user->full_phone }}</span>
                                        </span>
                                    </a>
                                </td>
                                <td>{{ $driver->city?->name ?? '—' }}</td>
                                <td>
                                    @if ($driver->currentVehicle)
                                        <span class="block">{{ $driver->currentVehicle->display_name }}</span>
                                        <span class="block text-xs text-gray-500">{{ $driver->currentVehicle->plate_number }} · {{ $driver->currentVehicle->vehicleType?->name }}</span>
                                    @else — @endif
                                </td>
                                <td class="tabular-nums">{{ number_format($driver->total_trips) }}</td>
                                <td class="tabular-nums"><span class="inline-flex items-center gap-1"><x-heroicon-s-star class="size-3.5 text-amber-400" />{{ number_format($driver->user->rating, 1) }}</span></td>
                                <td class="tabular-nums">{{ $driver->acceptance_rate }}%</td>
                                <td><x-admin.status :value="$driver->approval_status" /></td>
                                <td><x-admin.status :value="$driver->user->status" /></td>
                                <td class="text-end"><x-admin.button size="sm" variant="ghost" :href="route('admin.drivers.show', $driver)">{{ $driver->approval_status->value === 'under_review' ? __('Review') : __('View') }}</x-admin.button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-gray-200 px-4 py-3 dark:border-gray-800">{{ $drivers->links() }}</div>
        @endif
    </x-admin.card>
</x-admin.layout>
