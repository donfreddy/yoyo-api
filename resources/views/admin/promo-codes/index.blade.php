<x-admin.layout :title="__('Promo Codes')">
    <x-admin.page-header :title="__('Promo Codes')" :subtitle="__('Codes riders enter when booking. The platform pays the discount, so drivers still earn on the full fare.')">
        @can('promo_codes.create')
            <x-admin.button icon="plus" :href="route('admin.promo-codes.create')">{{ __('Add promo code') }}</x-admin.button>
        @endcan
    </x-admin.page-header>

    <x-admin.tabs :tabs="$tabs" :current="$status" />

    <x-admin.card :padding="false">
        <form method="GET" class="flex flex-wrap items-end gap-3 border-b border-gray-200 p-4 dark:border-gray-800">
            <input type="hidden" name="status" value="{{ $status }}">
            <div class="min-w-56 flex-1">
                <x-admin.input name="search" :value="request('search')" :placeholder="__('Code or title')" :aria-label="__('Search')" />
            </div>
            <x-admin.button type="submit" variant="secondary" icon="magnifying-glass">{{ __('Search') }}</x-admin.button>
            @if (request()->filled('search'))
                <x-admin.button variant="ghost" :href="route('admin.promo-codes.index', ['status' => $status])">{{ __('Reset') }}</x-admin.button>
            @endif
        </form>

        @if ($promos->isEmpty())
            <x-admin.empty :message="__('No promo codes here.')" icon="ticket" />
        @else
            <div class="overflow-x-auto">
                <table class="table-base">
                    <thead><tr><th>{{ __('Code') }}</th><th>{{ __('Discount') }}</th><th>{{ __('Limits') }}</th><th class="!text-end">{{ __('Used') }}</th><th>{{ __('Valid') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($promos as $promo)
                            <tr>
                                <td>
                                    <a href="{{ route('admin.promo-codes.show', $promo) }}" class="font-mono font-semibold text-brand-600 hover:underline dark:text-brand-400">{{ $promo->code }}</a>
                                    <p class="text-xs text-gray-500">{{ $promo->title }}</p>
                                </td>
                                <td class="text-sm">
                                    {{ $promo->discountLabel() }}
                                    @if ($promo->max_discount)<span class="block text-xs text-gray-500">{{ __('up to :amount', ['amount' => money($promo->max_discount)]) }}</span>@endif
                                    @if ($promo->min_fare > 0)<span class="block text-xs text-gray-500">{{ __('fares from :amount', ['amount' => money($promo->min_fare)]) }}</span>@endif
                                </td>
                                <td class="text-sm">
                                    {{ trans_choice(':count use per rider|:count uses per rider', $promo->usage_limit_per_user) }}
                                    @if ($promo->first_ride_only)<span class="block text-xs text-gray-500">{{ __('First ride only') }}</span>@endif
                                    @if ($promo->vehicle_type_ids || $promo->zone_ids)<span class="block text-xs text-gray-500">{{ __('Selected vehicle types or zones') }}</span>@endif
                                </td>
                                <td class="text-end tabular-nums">{{ number_format($promo->used_count) }}<span class="text-gray-400"> / {{ $promo->usage_limit ? number_format($promo->usage_limit) : '∞' }}</span></td>
                                <td class="text-sm">
                                    {{ $promo->starts_at?->toFormattedDateString() ?? __('Now') }} – {{ $promo->expires_at?->toFormattedDateString() ?? __('no end date') }}
                                </td>
                                <td><x-admin.status :value="$promo->state()" /></td>
                                <td class="text-end">
                                    <div class="flex justify-end gap-1">
                                        @can('promo_codes.edit')<x-admin.button size="sm" variant="ghost" icon="pencil-square" :href="route('admin.promo-codes.edit', $promo)">{{ __('Edit') }}</x-admin.button>@endcan
                                        @can('promo_codes.delete')
                                            <form method="POST" action="{{ route('admin.promo-codes.destroy', $promo) }}" data-confirm="{{ __('Delete promo code :code? Riders can no longer use it; past discounts are kept.', ['code' => $promo->code]) }}">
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
            <div class="border-t border-gray-200 px-4 py-3 dark:border-gray-800">{{ $promos->links() }}</div>
        @endif
    </x-admin.card>
</x-admin.layout>
