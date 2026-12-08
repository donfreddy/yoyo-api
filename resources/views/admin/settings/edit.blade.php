<x-admin.layout :title="$section['title']">
    <x-admin.page-header :title="$nav ? __('Settings') : $section['title']" :subtitle="$nav ? __('Changes apply to the apps and this panel right away.') : $section['description']" />

    <div class="flex flex-col gap-6 lg:flex-row lg:items-start">
        @if ($nav)
            <nav class="flex gap-1 overflow-x-auto text-sm lg:sticky lg:top-24 lg:w-56 lg:shrink-0 lg:flex-col" aria-label="{{ __('Settings') }}">
                @foreach ($nav as $key => $item)
                    <a href="{{ route('admin.settings.edit', $key) }}" @class([
                        'flex shrink-0 items-center gap-3 rounded-lg px-3 py-2 font-medium transition',
                        'bg-brand-50 text-brand-700 dark:bg-brand-500/10 dark:text-brand-300' => $key === $current,
                        'text-gray-600 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-400 dark:hover:bg-gray-800 dark:hover:text-gray-100' => $key !== $current,
                    ])>
                        <x-dynamic-component :component="'heroicon-o-'.$item['icon']" class="size-5 shrink-0" />
                        {{ $item['title'] }}
                    </a>
                @endforeach
            </nav>
        @endif

        <form method="POST" action="{{ $action }}" enctype="multipart/form-data" class="min-w-0 max-w-4xl flex-1 space-y-6">
            @csrf @method('PUT')

            @if ($nav)
                <div>
                    <h2 class="text-lg font-semibold">{{ $section['title'] }}</h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $section['description'] }}</p>
                </div>
            @endif

            @include('admin.settings.partials.groups', ['groups' => $groups, 'readonly' => ! $canEdit])

            @if ($canEdit)
                <div class="flex justify-end">
                    <x-admin.button type="submit" icon="check">{{ __('Save changes') }}</x-admin.button>
                </div>
            @endif
        </form>
    </div>
</x-admin.layout>
