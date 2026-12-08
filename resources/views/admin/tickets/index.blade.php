<x-admin.layout :title="__('Support Tickets')">
    <x-admin.page-header :title="__('Support Tickets')" :subtitle="__('Help requests, fare disputes and safety reports from riders and drivers, most urgent first.')" />

    <x-admin.tabs :tabs="$tabs" :current="$tab" />

    <x-admin.card :padding="false">
        <form method="GET" class="flex flex-wrap items-end gap-3 border-b border-gray-200 p-4 dark:border-gray-800">
            <input type="hidden" name="status" value="{{ $tab }}">
            <div class="min-w-56 flex-1"><x-admin.input name="search" :value="request('search')" :placeholder="__('Ticket no., subject, name or phone')" /></div>
            <div class="w-44"><x-admin.select name="category" :options="$categories" :value="request('category')" :placeholder="__('All categories')" /></div>
            <div class="w-36"><x-admin.select name="priority" :options="$priorities" :value="request('priority')" :placeholder="__('All priorities')" /></div>
            <label class="flex items-center gap-2 pb-2 text-sm"><input type="checkbox" name="mine" value="1" @checked(request()->boolean('mine')) class="rounded border-gray-300 text-brand-600 dark:border-gray-700 dark:bg-gray-900"> {{ __('Assigned to me') }}</label>
            <x-admin.button type="submit" variant="secondary" icon="funnel">{{ __('Filter') }}</x-admin.button>
        </form>

        @if ($tickets->isEmpty())
            <x-admin.empty :message="__('No tickets here.')" icon="lifebuoy" />
        @else
            <div class="overflow-x-auto">
                <table class="table-base">
                    <thead><tr><th>{{ __('Ticket') }}</th><th>{{ __('From') }}</th><th>{{ __('Category') }}</th><th>{{ __('Priority') }}</th><th>{{ __('Status') }}</th><th>{{ __('Assignee') }}</th><th>{{ __('Last activity') }}</th><th></th></tr></thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($tickets as $ticket)
                            <tr>
                                <td class="max-w-72"><span class="font-medium">{{ $ticket->ticket_number }}</span><span class="block truncate text-sm text-gray-500">{{ $ticket->subject }}</span></td>
                                <td><x-admin.user-link :user="$ticket->user" /></td>
                                <td class="text-sm">{{ __($ticket->category->label()) }}@if ($ticket->disputed_amount)<span class="block text-xs text-gray-400">{{ money($ticket->disputed_amount) }}</span>@endif</td>
                                <td><x-admin.status :value="$ticket->priority" /></td>
                                <td><x-admin.status :value="$ticket->status" /></td>
                                <td class="text-sm">{{ $ticket->assignee?->name ?? '—' }}</td>
                                <td class="whitespace-nowrap text-sm text-gray-500">{{ $ticket->updated_at->diffForHumans() }}</td>
                                <td class="text-end"><x-admin.button size="sm" variant="ghost" :href="route('admin.tickets.show', $ticket)">{{ __('Open') }}</x-admin.button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-gray-200 px-4 py-3 dark:border-gray-800">{{ $tickets->links() }}</div>
        @endif
    </x-admin.card>
</x-admin.layout>
