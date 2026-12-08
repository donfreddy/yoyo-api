<x-admin.layout :title="__('Surge Pricing')">
    <x-admin.page-header :title="__('Surge Pricing')" :subtitle="__('The highest matching multiplier applies to city rides (capped at :cap×). Times are local to each zone’s city.', ['cap' => $cap])">
        @can('surge.create')
            <x-admin.button icon="plus" :href="route('admin.surge.create')">{{ __('Add surge rule') }}</x-admin.button>
        @endcan
    </x-admin.page-header>

    @unless ($enabled)
        <div class="mb-6 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800 dark:border-amber-500/20 dark:bg-amber-500/10 dark:text-amber-300">
            {{ __('Surge pricing is switched off globally (setting surge.enabled). Rules below are not applied.') }}
        </div>
    @endunless

    <x-admin.card :padding="false">
        @if ($rules->isEmpty())
            <x-admin.empty :message="__('No surge rules. Fares are never multiplied.')" icon="bolt" />
        @else
            <div class="overflow-x-auto">
                <table class="table-base">
                    <thead><tr><th>{{ __('Rule') }}</th><th>{{ __('When') }}</th><th>{{ __('Applies to') }}</th><th class="!text-end">{{ __('Multiplier') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($rules as $rule)
                            <tr>
                                <td>
                                    <p class="font-medium text-gray-900 dark:text-gray-100">{{ $rule->name }}</p>
                                    <p class="text-xs text-gray-500">{{ __($rule->type->label()) }}</p>
                                </td>
                                <td class="text-sm">
                                    @switch($rule->type->value)
                                        @case('peak_hour')
                                            {{ collect($rule->days_of_week)->sort()->map(fn ($d) => $days[$d])->implode(', ') }}<br>
                                            <span class="text-gray-500">{{ substr($rule->start_time, 0, 5) }} – {{ substr($rule->end_time, 0, 5) }}</span>
                                            @break
                                        @case('manual')
                                            {{ $rule->starts_at?->toDayDateTimeString() }}<br><span class="text-gray-500">→ {{ $rule->ends_at?->toDayDateTimeString() }}</span>
                                            @break
                                        @default
                                            {{ __('Demand ≥ :ratio requests per free driver', ['ratio' => $rule->demand_ratio]) }}
                                    @endswitch
                                </td>
                                <td class="text-sm">
                                    {{ $rule->zone ? $rule->zone->name : __('All zones') }}<br>
                                    <span class="text-gray-500">{{ $rule->vehicleType?->name ?? __('All vehicle types') }}</span>
                                </td>
                                <td class="text-end text-base font-semibold tabular-nums">{{ rtrim(rtrim(number_format($rule->multiplier, 2), '0'), '.') }}×</td>
                                <td>
                                    @if ($liveIds->contains($rule->id) && $enabled)
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-orange-50 px-2 py-0.5 text-xs font-semibold text-orange-700 ring-1 ring-orange-600/20 ring-inset dark:bg-orange-500/10 dark:text-orange-300">
                                            <span class="size-1.5 animate-pulse rounded-full bg-orange-500"></span>{{ __('Live now') }}
                                        </span>
                                    @else
                                        <x-admin.status :value="$rule->is_active ? 'active' : 'inactive'" />
                                    @endif
                                </td>
                                <td class="text-end">
                                    <div class="flex justify-end gap-1">
                                        @can('surge.edit')<x-admin.button size="sm" variant="ghost" icon="pencil-square" :href="route('admin.surge.edit', $rule)">{{ __('Edit') }}</x-admin.button>@endcan
                                        @can('surge.delete')
                                            <form method="POST" action="{{ route('admin.surge.destroy', $rule) }}" data-confirm="{{ __('Delete surge rule “:name”?', ['name' => $rule->name]) }}">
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
        @endif
    </x-admin.card>
</x-admin.layout>
