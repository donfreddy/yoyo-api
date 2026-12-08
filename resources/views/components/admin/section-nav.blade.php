@props(['links'])
{{-- Pills linking the pages of one section (route name => label); a link stays active on its whole route group. --}}
<nav {{ $attributes->class('mb-6 flex flex-wrap gap-2') }}>
    @foreach ($links as $route => $label)
        @php($active = request()->routeIs(\Illuminate\Support\Str::beforeLast($route, '.').'.*'))
        <a href="{{ route($route) }}" @if ($active) aria-current="page" @endif
           @class(['pill', 'pill-active' => $active, 'pill-idle' => ! $active])>
            {{ $label }}
        </a>
    @endforeach
</nav>
