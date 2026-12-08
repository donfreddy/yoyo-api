<x-admin.layout :title="__('FAQs')">
    <x-admin.page-header :title="__('Content')" :subtitle="__('Help-centre questions, grouped by category in the apps.')">
        @can('cms.edit')
            <x-admin.button icon="plus" :href="route('admin.cms.faqs.create')">{{ __('Add question') }}</x-admin.button>
        @endcan
    </x-admin.page-header>

    @include('admin.cms.partials.nav')
    <x-admin.tabs :tabs="$tabs" :current="$app" param="app" />

    <x-admin.card :padding="false">
        @if ($faqs->isEmpty())
            <x-admin.empty :message="__('No questions here yet.')" icon="question-mark-circle" />
        @else
            <div class="overflow-x-auto">
                <table class="table-base">
                    <thead><tr><th>{{ __('Question') }}</th><th>{{ __('Category') }}</th><th>{{ __('App') }}</th><th class="!text-end">{{ __('Order') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($faqs as $faq)
                            <tr>
                                <td class="max-w-md !whitespace-normal">
                                    <p class="font-medium text-gray-900 dark:text-gray-100">{{ $faq->question }}</p>
                                    <p class="line-clamp-1 text-xs text-gray-500">{{ $faq->answer }}</p>
                                </td>
                                <td>{{ str($faq->category)->replace('_', ' ')->ucfirst() }}</td>
                                <td>{{ __($faq->app->label()) }}</td>
                                <td class="text-end tabular-nums">{{ $faq->sort_order }}</td>
                                <td><x-admin.status :value="$faq->is_active ? 'active' : 'inactive'" /></td>
                                <td class="text-end">
                                    @can('cms.edit')
                                        <div class="flex justify-end gap-1">
                                            <x-admin.button size="sm" variant="ghost" icon="pencil-square" :href="route('admin.cms.faqs.edit', $faq)">{{ __('Edit') }}</x-admin.button>
                                            <form method="POST" action="{{ route('admin.cms.faqs.destroy', $faq) }}" data-confirm="{{ __('Delete this question?') }}">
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
            <div class="border-t border-gray-200 px-4 py-3 dark:border-gray-800">{{ $faqs->links() }}</div>
        @endif
    </x-admin.card>
</x-admin.layout>
