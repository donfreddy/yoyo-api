<x-admin.layout :title="$promo->code">
    <x-admin.page-header :title="$promo->code" :subtitle="$promo->title.' · '.$promo->discountLabel()" :back="route('admin.promo-codes.index')">
        <x-admin.status :value="$promo->state()" />
        @can('promo_codes.edit')
            <x-admin.button variant="secondary" icon="pencil-square" :href="route('admin.promo-codes.edit', $promo)">{{ __('Edit') }}</x-admin.button>
        @endcan
    </x-admin.page-header>

    <div class="mb-6 grid gap-4 sm:grid-cols-3">
        <x-admin.stat :label="__('Times used')" :value="number_format($promo->used_count)" icon="ticket"
                      :hint="$promo->usage_limit ? __('of :limit', ['limit' => number_format($promo->usage_limit)]) : __('No total limit')" />
        <x-admin.stat :label="__('Riders')" :value="number_format($riders)" icon="users" tone="blue" />
        <x-admin.stat :label="__('Discount given')" :value="money($totalDiscount)" icon="banknotes" tone="violet" />
    </div>

    <x-admin.card :title="__('Redemptions')" :padding="false">
        @if ($usages->isEmpty())
            <x-admin.empty :message="__('Nobody has used this code yet.')" icon="ticket" />
        @else
            <div class="overflow-x-auto">
                <table class="table-base">
                    <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Rider') }}</th><th>{{ __('Ride') }}</th><th class="!text-end">{{ __('Discount') }}</th></tr></thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($usages as $usage)
                            <tr>
                                <td class="text-sm">{{ $usage->created_at->toDayDateTimeString() }}</td>
                                <td><x-admin.user-link :user="$usage->user" /></td>
                                <td>
                                    @if ($usage->ride)
                                        <a href="{{ route('admin.rides.show', $usage->ride) }}" class="font-mono text-sm text-brand-600 hover:underline dark:text-brand-400">{{ $usage->ride->booking_number }}</a>
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="text-end font-semibold tabular-nums">{{ money($usage->discount_amount) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-gray-200 px-4 py-3 dark:border-gray-800">{{ $usages->links() }}</div>
        @endif
    </x-admin.card>
</x-admin.layout>
