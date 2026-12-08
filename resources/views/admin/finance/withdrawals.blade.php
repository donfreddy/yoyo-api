@php($tabs = ['pending' => __('Pending'), 'approved' => __('Approved'), 'paid' => __('Paid'), 'rejected' => __('Rejected'), 'all' => __('All')])
<x-admin.layout :title="__('Withdrawals')">
    <x-admin.page-header :title="__('Withdrawals')" :subtitle="__('Driver payout requests. The amount is held from the driver\'s wallet until you decide.')" />

    <x-admin.tabs :tabs="$tabs" :current="$status" :counts="$counts->map(fn ($count) => $count->total.' · '.money($count->amount))->all()" />

    <x-admin.card :padding="false">
        @if ($withdrawals->isEmpty())
            <x-admin.empty :message="__('No withdrawals here.')" icon="arrow-down-tray" />
        @else
            <div class="overflow-x-auto">
                <table class="table-base">
                    <thead><tr><th>{{ __('Requested') }}</th><th>{{ __('Driver') }}</th><th>{{ __('Pay to') }}</th><th class="!text-end">{{ __('Amount') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($withdrawals as $withdrawal)
                            @php($account = $withdrawal->account_details)
                            <tr>
                                <td class="whitespace-nowrap text-sm">{{ $withdrawal->created_at->toDayDateTimeString() }}</td>
                                <td><span class="font-medium">{{ $withdrawal->user?->name }}</span><span class="block text-xs text-gray-400">{{ $withdrawal->user?->full_phone }}</span></td>
                                <td class="text-sm">
                                    <span class="font-medium">{{ $account['account_name'] ?? '—' }}</span>
                                    <span class="block text-xs text-gray-500">
                                        {{ __(ucwords(str_replace('_', ' ', $withdrawal->method))) }}
                                        · {{ collect([$account['bank_name'] ?? $account['provider'] ?? null, $account['account_number'] ?? $account['paypal_email'] ?? null, $account['routing_code'] ?? null])->filter()->implode(' · ') }}
                                    </span>
                                </td>
                                <td class="text-end font-semibold tabular-nums">{{ money($withdrawal->amount) }}</td>
                                <td>
                                    <x-admin.status :value="$withdrawal->status" />
                                    @if ($withdrawal->transaction_reference)<span class="block text-xs text-gray-400">{{ $withdrawal->transaction_reference }}</span>@endif
                                    @if ($withdrawal->admin_note)<span class="block max-w-56 truncate text-xs text-gray-400" title="{{ $withdrawal->admin_note }}">{{ $withdrawal->admin_note }}</span>@endif
                                </td>
                                <td class="text-end">
                                    @can('withdrawals.approve')
                                        @if (in_array($withdrawal->status->value, ['pending', 'approved'], true))
                                            <div class="flex justify-end gap-1">
                                                @if ($withdrawal->status->value === 'pending')
                                                    <form method="POST" action="{{ route('admin.withdrawals.approve', $withdrawal) }}">@csrf
                                                        <x-admin.button type="submit" size="sm" variant="secondary" icon="check">{{ __('Approve') }}</x-admin.button>
                                                    </form>
                                                @endif
                                                <x-admin.button size="sm" icon="banknotes" @click="$dispatch('open-modal', 'pay-{{ $withdrawal->id }}')">{{ __('Mark paid') }}</x-admin.button>
                                                <x-admin.button size="sm" variant="ghost" icon="x-mark" class="text-red-600 dark:text-red-400" @click="$dispatch('open-modal', 'reject-withdrawal-{{ $withdrawal->id }}')">{{ __('Reject') }}</x-admin.button>
                                            </div>

                                            <x-admin.modal :name="'pay-'.$withdrawal->id" :title="__('Mark :amount as paid', ['amount' => money($withdrawal->amount)])">
                                                <form method="POST" action="{{ route('admin.withdrawals.pay', $withdrawal) }}" class="space-y-4 text-start">
                                                    @csrf
                                                    <input type="hidden" name="_modal" value="pay-{{ $withdrawal->id }}">
                                                    <x-admin.input name="reference" :id="'reference-'.$withdrawal->id" :label="__('Transfer reference')" required maxlength="100" />
                                                    <x-admin.textarea name="note" :id="'note-'.$withdrawal->id" :label="__('Note (optional)')" rows="2" />
                                                    <div class="flex justify-end gap-2">
                                                        <x-admin.button variant="secondary" @click="open = false">{{ __('Cancel') }}</x-admin.button>
                                                        <x-admin.button type="submit">{{ __('Mark paid') }}</x-admin.button>
                                                    </div>
                                                </form>
                                            </x-admin.modal>
                                            <x-admin.reject-modal :name="'reject-withdrawal-'.$withdrawal->id" :title="__('Reject withdrawal')" :action="route('admin.withdrawals.reject', $withdrawal)"
                                                                  :hint="__('The amount goes back to the driver\'s wallet and they are notified.')" />
                                        @endif
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-gray-200 px-4 py-3 dark:border-gray-800">{{ $withdrawals->links() }}</div>
        @endif
    </x-admin.card>
</x-admin.layout>
