<x-admin.layout :title="__('Activity Log')">
    <x-admin.page-header :title="__('Activity Log')" :subtitle="__('Who did what in this panel, plus important events from the apps. Entries can\'t be changed or deleted.')" />

    <x-admin.card :padding="false">
        <form method="GET" class="flex flex-wrap items-end gap-3 border-b border-gray-200 p-4 dark:border-gray-800">
            <div class="min-w-56 flex-1">
                <x-admin.input name="search" :label="__('Search')" :value="request('search')" :placeholder="__('Description')" />
            </div>
            <div class="w-44"><x-admin.select name="causer" :label="__('Who')" :options="$causers" :value="request('causer')" :placeholder="__('Anyone')" /></div>
            <div class="w-44"><x-admin.select name="action" :label="__('Action')" :options="$actions" :value="request('action')" :placeholder="__('Any action')" /></div>
            <div class="w-44"><x-admin.select name="type" :label="__('Record')" :options="$types" :value="request('type')" :placeholder="__('Any record')" /></div>
            <div class="w-40"><x-admin.input name="from" type="date" :label="__('From')" :value="request('from')" /></div>
            <div class="w-40"><x-admin.input name="to" type="date" :label="__('To')" :value="request('to')" /></div>
            <x-admin.button type="submit" variant="secondary" icon="funnel">{{ __('Filter') }}</x-admin.button>
            @if (request()->hasAny(['search', 'causer', 'action', 'type', 'from', 'to']))
                <x-admin.button variant="ghost" :href="route('admin.activity-logs.index')">{{ __('Reset') }}</x-admin.button>
            @endif
        </form>

        @if ($logs->isEmpty())
            <x-admin.empty :message="__('No activity matches.')" icon="clipboard-document-list" />
        @else
            <div class="overflow-x-auto">
                <table class="table-base">
                    <thead><tr><th>{{ __('When') }}</th><th>{{ __('Who') }}</th><th>{{ __('Action') }}</th><th>{{ __('What') }}</th></tr></thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($logs as $log)
                            <tr x-data="{ open: false }">
                                <td class="text-sm" title="{{ $log->created_at->diffForHumans() }}">
                                    {{ $log->created_at->toFormattedDateString() }}
                                    <span class="block text-xs text-gray-500">{{ $log->created_at->format('g:i A') }}</span>
                                </td>
                                <td class="text-sm">
                                    {{ $log->causer?->name ?? __('System') }}
                                    @if ($log->causer instanceof \App\Models\User)<span class="block text-xs text-gray-500">{{ __($log->causer->user_type->label()) }}</span>@endif
                                    @if ($log->causer?->trashed())<span class="block text-xs text-gray-500">{{ __('Deleted account') }}</span>@endif
                                    @if ($log->ip_address)<span class="block text-xs text-gray-500" title="{{ $log->user_agent }}">{{ $log->ip_address }}</span>@endif
                                </td>
                                <td><x-admin.status :value="$log->action" :label="$actions[$log->action] ?? $log->action" /></td>
                                <td class="!whitespace-normal text-sm">
                                    <p class="max-w-lg">{{ $log->description }}</p>
                                    @if ($log->subject_type)
                                        <p class="text-xs text-gray-500">{{ $types[$log->subject_type] ?? $log->subject_type }} #{{ $log->subject_id }}</p>
                                    @endif
                                    @if ($log->properties)
                                        <button type="button" @click="open = ! open" :aria-expanded="open" class="mt-1 text-xs font-medium text-brand-600 hover:underline dark:text-brand-400">
                                            <span x-show="! open">{{ __('Show details') }}</span><span x-show="open" x-cloak>{{ __('Hide details') }}</span>
                                        </button>
                                        <pre x-show="open" x-cloak class="mt-2 max-h-64 max-w-lg overflow-auto rounded-lg bg-gray-50 p-3 text-xs break-words whitespace-pre-wrap dark:bg-gray-800">{{ json_encode($log->properties, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-gray-200 px-4 py-3 dark:border-gray-800">{{ $logs->links() }}</div>
        @endif
    </x-admin.card>
</x-admin.layout>
