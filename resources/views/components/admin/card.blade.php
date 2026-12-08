@props(['title' => null, 'padding' => true])
<section {{ $attributes->class(['card']) }}>
    @if ($title || isset($actions))
        <header class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 px-5 py-3.5 dark:border-gray-800">
            <h2 class="min-w-0 font-semibold">{{ $title }}</h2>
            @isset($actions)
                <div class="flex flex-wrap items-center gap-2 text-sm">{{ $actions }}</div>
            @endisset
        </header>
    @endif
    <div @class(['p-5' => $padding])>{{ $slot }}</div>
</section>
