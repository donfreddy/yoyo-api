<x-admin.layout :title="__('Transactions')">
    <x-admin.page-header :title="__('Transactions')" :subtitle="__('Every wallet movement for riders and drivers. Entries are never edited; corrections are new entries.')" />

    <x-admin.card :padding="false">
        <form method="GET" class="flex flex-wrap items-end gap-3 border-b border-gray-200 p-4 dark:border-gray-800">
            <div class="min-w-56 flex-1"><x-admin.input name="search" :value="request('search')" :placeholder="__('Name or phone')" /></div>
            <div class="w-32"><x-admin.select name="type" :options="$types" :value="request('type')" :placeholder="__('All types')" /></div>
            <div class="w-44"><x-admin.select name="source" :options="$sources" :value="request('source')" :placeholder="__('All sources')" /></div>
            <div class="w-40"><x-admin.input name="date" type="date" :value="request('date')" /></div>
            @if (request('user'))<input type="hidden" name="user" value="{{ request('user') }}">@endif
            <x-admin.button type="submit" variant="secondary" icon="funnel">{{ __('Filter') }}</x-admin.button>
        </form>

        @if ($transactions->isEmpty())
            <x-admin.empty :message="__('No transactions match your filters.')" icon="banknotes" />
        @else
            <div class="overflow-x-auto">
                <table class="table-base">
                    <thead><tr><th>{{ __('Date') }}</th><th>{{ __('User') }}</th><th>{{ __('Source') }}</th><th>{{ __('Details') }}</th><th class="!text-end">{{ __('Amount') }}</th><th class="!text-end">{{ __('Balance after') }}</th></tr></thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($transactions as $transaction)
                            <tr>
                                <td class="whitespace-nowrap text-sm">{{ $transaction->created_at->toDayDateTimeString() }}</td>
                                <td>
                                    <span class="font-medium">{{ $transaction->user?->name ?? '—' }}</span>
                                    <span class="block text-xs text-gray-400">{{ __(ucfirst($transaction->user?->user_type?->value ?? '')) }} · {{ $transaction->user?->full_phone }}</span>
                                </td>
                                <td><x-admin.status :value="$transaction->source->value" /></td>
                                <td class="max-w-72 text-sm">
                                    <span class="block truncate">{{ $transaction->description }}</span>
                                    @if ($transaction->reference instanceof \App\Models\Ride)
                                        <a href="{{ route('admin.rides.show', $transaction->reference) }}" class="text-xs text-brand-600 hover:underline dark:text-brand-400">{{ $transaction->reference->booking_number }}</a>
                                    @endif
                                    @if ($transaction->createdByAdmin)<span class="block text-xs text-gray-400">{{ __('By :admin', ['admin' => $transaction->createdByAdmin->name]) }}</span>@endif
                                </td>
                                <td @class(['text-end font-semibold tabular-nums', 'text-emerald-600 dark:text-emerald-400' => $transaction->signed_amount > 0, 'text-red-600 dark:text-red-400' => $transaction->signed_amount < 0])>
                                    {{ $transaction->signed_amount > 0 ? '+' : '−' }}{{ money($transaction->amount) }}
                                </td>
                                <td class="text-end tabular-nums text-gray-500">{{ money($transaction->balance_after) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-gray-200 px-4 py-3 dark:border-gray-800">{{ $transactions->links() }}</div>
        @endif
    </x-admin.card>
</x-admin.layout>
