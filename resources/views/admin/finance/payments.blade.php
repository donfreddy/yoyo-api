<x-admin.layout :title="__('Payments')">
    <x-admin.page-header :title="__('Payments')" :subtitle="__('Money received from riders: ride fares, wallet top-ups and tips.')" />

    <x-admin.card :padding="false">
        <form method="GET" class="flex flex-wrap items-end gap-3 border-b border-gray-200 p-4 dark:border-gray-800">
            <div class="min-w-56 flex-1"><x-admin.input name="search" :value="request('search')" :placeholder="__('Payer name, payment ID or gateway reference')" /></div>
            <div class="w-40"><x-admin.select name="status" :options="$statuses" :value="request('status')" :placeholder="__('All statuses')" /></div>
            <div class="w-36"><x-admin.select name="purpose" :options="$purposes" :value="request('purpose')" :placeholder="__('All purposes')" /></div>
            <div class="w-32"><x-admin.select name="method" :options="$methods" :value="request('method')" :placeholder="__('All methods')" /></div>
            <div class="w-40"><x-admin.select name="gateway" :options="$gateways" :value="request('gateway')" :placeholder="__('All gateways')" /></div>
            <x-admin.button type="submit" variant="secondary" icon="funnel">{{ __('Filter') }}</x-admin.button>
        </form>

        @if ($payments->isEmpty())
            <x-admin.empty :message="__('No payments match your filters.')" icon="credit-card" />
        @else
            <div class="overflow-x-auto">
                <table class="table-base">
                    <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Payer') }}</th><th>{{ __('For') }}</th><th>{{ __('Method') }}</th><th class="!text-end">{{ __('Amount') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($payments as $payment)
                            <tr>
                                <td class="whitespace-nowrap text-sm">{{ $payment->created_at->toDayDateTimeString() }}</td>
                                <td>{{ $payment->user?->name ?? '—' }}</td>
                                <td class="text-sm">
                                    {{ __($payment->purpose->label()) }}
                                    @if ($payment->ride)<a href="{{ route('admin.rides.show', $payment->ride) }}" class="block text-xs text-brand-600 hover:underline dark:text-brand-400">{{ $payment->ride->booking_number }}</a>@endif
                                </td>
                                <td class="text-sm">{{ __($payment->method->label()) }}@if ($payment->gateway)<span class="block text-xs text-gray-400">{{ $gateways[$payment->gateway] ?? $payment->gateway }}</span>@endif</td>
                                <td class="text-end tabular-nums">
                                    <span class="font-semibold">{{ money($payment->amount) }}</span>
                                    @if ((float) $payment->refunded_amount > 0)<span class="block text-xs text-red-600 dark:text-red-400">−{{ money($payment->refunded_amount) }}</span>@endif
                                </td>
                                <td>
                                    <x-admin.status :value="$payment->status" />
                                    @if ($payment->failure_reason)<span class="block max-w-48 truncate text-xs text-gray-400" title="{{ $payment->failure_reason }}">{{ $payment->failure_reason }}</span>@endif
                                </td>
                                <td class="text-end">
                                    @can('payments.refund')
                                        @if (in_array($payment->status->value, ['paid', 'partially_refunded'], true))
                                            <x-admin.button size="sm" variant="ghost" icon="arrow-uturn-left" @click="$dispatch('open-modal', 'refund-{{ $payment->id }}')">{{ __('Refund') }}</x-admin.button>
                                            <x-admin.modal :name="'refund-'.$payment->id" :title="__('Refund payment')">
                                                <form method="POST" action="{{ route('admin.payments.refund', $payment) }}" class="space-y-4 text-start">
                                                    @csrf
                                                    <input type="hidden" name="_modal" value="refund-{{ $payment->id }}">
                                                    <x-admin.input name="amount" :id="'amount-'.$payment->id" type="number" step="0.01" min="0.01" :max="$payment->refundableAmount()"
                                                                   :value="$payment->refundableAmount()" :label="__('Amount')" :hint="__('Up to :amount. :where', ['amount' => money($payment->refundableAmount()), 'where' => $payment->gateway ? __('Returned through the gateway.') : __('Returned as wallet credit.')])" required />
                                                    <x-admin.textarea name="reason" :id="'reason-'.$payment->id" :label="__('Reason')" rows="2" required minlength="5" />
                                                    <div class="flex justify-end gap-2">
                                                        <x-admin.button variant="secondary" @click="open = false">{{ __('Cancel') }}</x-admin.button>
                                                        <x-admin.button type="submit" variant="danger">{{ __('Refund') }}</x-admin.button>
                                                    </div>
                                                </form>
                                            </x-admin.modal>
                                        @endif
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-gray-200 px-4 py-3 dark:border-gray-800">{{ $payments->links() }}</div>
        @endif
    </x-admin.card>
</x-admin.layout>
