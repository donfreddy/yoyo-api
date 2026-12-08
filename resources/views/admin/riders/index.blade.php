<x-admin.layout :title="__('Riders')">
    <x-admin.page-header :title="__('Riders')" :subtitle="__(':count riders', ['count' => number_format($riders->total())])" />

    <x-admin.card :padding="false">
        <form method="GET" class="flex flex-wrap items-end gap-3 border-b border-gray-200 p-4 dark:border-gray-800">
            <div class="min-w-56 flex-1">
                <x-admin.input name="search" :value="request('search')" :placeholder="__('Name, phone, email or referral code')" />
            </div>
            <div class="w-44">
                <x-admin.select name="status" :options="$statuses" :value="request('status')" :placeholder="__('All statuses')" />
            </div>
            <x-admin.button type="submit" variant="secondary" icon="magnifying-glass">{{ __('Filter') }}</x-admin.button>
            @if (request()->hasAny(['search', 'status']))
                <x-admin.button variant="ghost" :href="route('admin.riders.index')">{{ __('Reset') }}</x-admin.button>
            @endif
        </form>

        @if ($riders->isEmpty())
            <x-admin.empty :message="__('No riders match your filters.')" icon="users" />
        @else
            <div class="overflow-x-auto">
                <table class="table-base">
                    <thead>
                        <tr><th>{{ __('Rider') }}</th><th>{{ __('Phone') }}</th><th>{{ __('Rides') }}</th><th>{{ __('Rating') }}</th><th>{{ __('Wallet') }}</th><th>{{ __('Status') }}</th><th>{{ __('Joined') }}</th><th></th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($riders as $rider)
                            <tr>
                                <td>
                                    <a href="{{ route('admin.riders.show', $rider) }}" class="flex items-center gap-3">
                                        <x-admin.avatar :user="$rider" />
                                        <span class="min-w-0">
                                            <span class="block truncate font-medium text-gray-900 dark:text-gray-100">{{ $rider->name ?? __('No name yet') }}</span>
                                            <span class="block truncate text-xs text-gray-500">{{ $rider->email }}</span>
                                        </span>
                                    </a>
                                </td>
                                <td class="tabular-nums">{{ $rider->full_phone ?? '—' }}</td>
                                <td class="tabular-nums">{{ $rider->completed_rides_count }}</td>
                                <td class="tabular-nums"><span class="inline-flex items-center gap-1"><x-heroicon-s-star class="size-3.5 text-amber-400" />{{ number_format($rider->rating, 1) }}</span></td>
                                <td class="tabular-nums">{{ money($rider->wallet_balance) }}</td>
                                <td><x-admin.status :value="$rider->status" /></td>
                                <td class="text-gray-500">{{ $rider->created_at->toFormattedDateString() }}</td>
                                <td class="text-end"><x-admin.button size="sm" variant="ghost" :href="route('admin.riders.show', $rider)">{{ __('View') }}</x-admin.button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-gray-200 px-4 py-3 dark:border-gray-800">{{ $riders->links() }}</div>
        @endif
    </x-admin.card>
</x-admin.layout>
