<x-admin.layout :title="$wording['title']">
    <x-admin.page-header :title="__('Content')" :subtitle="$wording['subtitle']">
        @can('cms.edit')
            <x-admin.button icon="plus" :href="route($routeName.'.create')">{{ $wording['add'] }}</x-admin.button>
        @endcan
    </x-admin.page-header>

    @include('admin.cms.partials.nav')
    <x-admin.tabs :tabs="$tabs" :current="$app" param="app" />

    <x-admin.card :padding="false">
        @if ($items->isEmpty())
            <x-admin.empty :message="$wording['empty']" icon="chat-bubble-left-right" />
        @else
            <div class="overflow-x-auto">
                <table class="table-base">
                    <thead><tr><th>{{ $wording['label'] }}</th><th>{{ __('App') }}</th><th>{{ __('Translations') }}</th><th class="!text-end">{{ __('Order') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($items as $item)
                            <tr>
                                <td class="max-w-md !whitespace-normal font-medium text-gray-900 dark:text-gray-100">{{ $item->{$field} }}</td>
                                <td>{{ __($item->app->label()) }}</td>
                                <td class="text-sm uppercase">{{ implode(', ', array_keys($item->translations ?? [])) ?: '—' }}</td>
                                <td class="text-end tabular-nums">{{ $item->sort_order }}</td>
                                <td><x-admin.status :value="$item->is_active ? 'active' : 'inactive'" /></td>
                                <td class="text-end">
                                    @can('cms.edit')
                                        <div class="flex justify-end gap-1">
                                            <x-admin.button size="sm" variant="ghost" icon="pencil-square" :href="route($routeName.'.edit', $item->id)">{{ __('Edit') }}</x-admin.button>
                                            <form method="POST" action="{{ route($routeName.'.destroy', $item->id) }}" data-confirm="{{ __('Delete “:text”?', ['text' => str($item->{$field})->limit(60)]) }}">
                                                @csrf @method('DELETE')
                                                <x-admin.button type="submit" size="sm" variant="ghost" icon="trash" class="text-red-600 dark:text-red-400" :aria-label="__('Delete')" />
                                            </form>
                                        </div>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-gray-200 px-4 py-3 dark:border-gray-800">{{ $items->links() }}</div>
        @endif
    </x-admin.card>
</x-admin.layout>
