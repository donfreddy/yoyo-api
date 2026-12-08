<x-admin.layout :title="__('Banners')">
    <x-admin.page-header :title="__('Content')" :subtitle="__('Banners on the app home screen, in order. Limit one to a zone or a time window when it only applies there.')">
        @can('cms.edit')
            <x-admin.button icon="plus" :href="route('admin.cms.banners.create')">{{ __('Add banner') }}</x-admin.button>
        @endcan
    </x-admin.page-header>

    @include('admin.cms.partials.nav')
    <x-admin.tabs :tabs="$tabs" :current="$app" param="app" />

    <x-admin.card :padding="false">
        @if ($banners->isEmpty())
            <x-admin.empty :message="__('No banners here yet.')" icon="photo" />
        @else
            <div class="overflow-x-auto">
                <table class="table-base">
                    <thead><tr><th>{{ __('Banner') }}</th><th>{{ __('Shown in') }}</th><th>{{ __('On tap') }}</th><th>{{ __('Schedule') }}</th><th class="!text-end">{{ __('Order') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($banners as $banner)
                            <tr>
                                <td>
                                    <div class="flex items-center gap-3">
                                        <img src="{{ $banner->image_url }}" alt="" class="h-12 w-24 shrink-0 rounded-lg bg-gray-100 object-cover dark:bg-gray-800">
                                        <span class="font-medium text-gray-900 dark:text-gray-100">{{ $banner->title }}</span>
                                    </div>
                                </td>
                                <td class="text-sm">{{ __($banner->app->label()) }}<span class="block text-xs text-gray-500">{{ $banner->zone?->name ?? __('All zones') }}</span></td>
                                <td class="max-w-56 truncate text-sm">
                                    @if ($banner->action_type)
                                        {{ \App\Models\Banner::actionLabels()[$banner->action_type] ?? $banner->action_type }}<span class="block truncate text-xs text-gray-500">{{ $banner->action_type === 'screen' ? \App\Models\Banner::screenLabel($banner->action_value) : $banner->action_value }}</span>
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="text-sm">{{ $banner->starts_at?->toFormattedDateString() ?? __('Now') }} – {{ $banner->ends_at?->toFormattedDateString() ?? __('no end date') }}</td>
                                <td class="text-end tabular-nums">{{ $banner->sort_order }}</td>
                                <td><x-admin.status :value="$banner->state()" /></td>
                                <td class="text-end">
                                    @can('cms.edit')
                                        <div class="flex justify-end gap-1">
                                            <x-admin.button size="sm" variant="ghost" icon="pencil-square" :href="route('admin.cms.banners.edit', $banner)">{{ __('Edit') }}</x-admin.button>
                                            <form method="POST" action="{{ route('admin.cms.banners.destroy', $banner) }}" data-confirm="{{ __('Delete banner “:name”?', ['name' => $banner->title]) }}">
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
            <div class="border-t border-gray-200 px-4 py-3 dark:border-gray-800">{{ $banners->links() }}</div>
        @endif
    </x-admin.card>
</x-admin.layout>
