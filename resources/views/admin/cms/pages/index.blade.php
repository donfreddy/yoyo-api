<x-admin.layout :title="__('Pages')">
    <x-admin.page-header :title="__('Content')" :subtitle="__('Pages the apps load by their slug, such as About Us, Terms and the Privacy Policy.')">
        @can('cms.edit')
            <x-admin.button icon="plus" :href="route('admin.cms.pages.create')">{{ __('Add page') }}</x-admin.button>
        @endcan
    </x-admin.page-header>

    @include('admin.cms.partials.nav')

    <x-admin.card :padding="false">
        @if ($pages->isEmpty())
            <x-admin.empty :message="__('No pages yet.')" icon="document-text" />
        @else
            <div class="overflow-x-auto">
                <table class="table-base">
                    <thead><tr><th>{{ __('Page') }}</th><th>{{ __('Slug') }}</th><th>{{ __('App') }}</th><th>{{ __('Translations') }}</th><th>{{ __('Updated') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($pages as $page)
                            <tr>
                                <td class="font-medium text-gray-900 dark:text-gray-100">{{ $page->title }}</td>
                                <td class="font-mono text-sm">{{ $page->slug }}</td>
                                <td>{{ __($page->app->label()) }}</td>
                                <td class="text-sm uppercase">{{ implode(', ', array_keys($page->translations ?? [])) ?: '—' }}</td>
                                <td class="text-sm">{{ $page->updated_at?->diffForHumans() }}</td>
                                <td><x-admin.status :value="$page->is_active ? 'active' : 'inactive'" /></td>
                                <td class="text-end">
                                    @can('cms.edit')
                                        <div class="flex justify-end gap-1">
                                            {{-- The public address, e.g. for the privacy policy link the app stores ask for. --}}
                                            @if ($page->is_active)
                                                <x-admin.button size="sm" variant="ghost" icon="arrow-top-right-on-square" :href="route('pages.show', $page->slug)" target="_blank" rel="noopener">{{ __('View') }}</x-admin.button>
                                            @endif
                                            <x-admin.button size="sm" variant="ghost" icon="pencil-square" :href="route('admin.cms.pages.edit', $page)">{{ __('Edit') }}</x-admin.button>
                                            <form method="POST" action="{{ route('admin.cms.pages.destroy', $page) }}" data-confirm="{{ __('Delete page “:name”? Apps that link to “:slug” will show an error.', ['name' => $page->title, 'slug' => $page->slug]) }}">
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
        @endif
    </x-admin.card>
</x-admin.layout>
