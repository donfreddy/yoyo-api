@props(['tabs', 'current', 'param' => 'status', 'counts' => []])
{{-- Filter pills linking to this page with ?{param}=value (other filters kept); counts are optional hints per tab. --}}
<div {{ $attributes->class('mb-4 flex flex-wrap gap-2') }}>
    @foreach ($tabs as $value => $label)
        <a href="{{ request()->fullUrlWithQuery([$param => $value, 'page' => null]) }}"
           @class(['pill', 'pill-active' => $current === $value, 'pill-idle' => $current !== $value])>
            {{ $label }}
            @if (isset($counts[$value]))<span class="ms-1 opacity-75">{{ $counts[$value] }}</span>@endif
        </a>
    @endforeach
</div>
