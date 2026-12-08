<x-admin.layout :title="__('Incentives')">
    <x-admin.page-header :title="__('Incentives')" :subtitle="__('Targets drivers reach per day, week or month; the reward is added to their wallet automatically.')">
        @can('incentives.create')
            <x-admin.button icon="plus" :href="route('admin.incentives.create')">{{ __('Add incentive') }}</x-admin.button>
        @endcan
    </x-admin.page-header>

    <x-admin.card :padding="false">
        @if ($incentives->isEmpty())
            <x-admin.empty :message="__('No incentives yet.')" icon="trophy" />
        @else
            <div class="overflow-x-auto">
                <table class="table-base">
                    <thead><tr><th>{{ __('Incentive') }}</th><th>{{ __('Target') }}</th><th>{{ __('Applies to') }}</th><th class="!text-end">{{ __('Reward') }}</th><th class="!text-end">{{ __('Achieved') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($incentives as $incentive)
                            <tr>
                                <td>
                                    <p class="font-medium text-gray-900 dark:text-gray-100">{{ $incentive->title }}</p>
                                    <p class="text-xs text-gray-500">{{ $incentive->starts_on->toFormattedDateString() }} – {{ $incentive->ends_on?->toFormattedDateString() ?? __('no end date') }}</p>
                                </td>
                                <td class="text-sm">
                                    {{ rtrim(rtrim(number_format($incentive->target_value, 2), '0'), '.') }} {{ __($incentive->target_type->label()) }}
                                    <span class="block text-xs text-gray-500">{{ __($incentive->period->label()) }}</span>
                                </td>
                                <td class="text-sm">{{ $incentive->zone?->name ?? __('All zones') }}<span class="block text-xs text-gray-500">{{ $incentive->vehicleType?->name ?? __('All vehicle types') }}</span></td>
                                <td class="text-end font-semibold tabular-nums">{{ money($incentive->reward_amount) }}</td>
                                <td class="text-end tabular-nums">{{ number_format($incentive->achieved_count) }}</td>
                                <td><x-admin.status :value="$incentive->is_active ? 'active' : 'inactive'" /></td>
                                <td class="text-end">
                                    <div class="flex justify-end gap-1">
                                        @can('incentives.edit')<x-admin.button size="sm" variant="ghost" icon="pencil-square" :href="route('admin.incentives.edit', $incentive)">{{ __('Edit') }}</x-admin.button>@endcan
                                        @can('incentives.delete')
                                            <form method="POST" action="{{ route('admin.incentives.destroy', $incentive) }}" data-confirm="{{ __('Delete incentive “:name”? Rewards already paid are kept.', ['name' => $incentive->title]) }}">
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
            <div class="border-t border-gray-200 px-4 py-3 dark:border-gray-800">{{ $incentives->links() }}</div>
        @endif
    </x-admin.card>
</x-admin.layout>
