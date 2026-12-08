@props(['items'])
{{-- Label => value rows; empty values show a dash. --}}
<dl {{ $attributes->class('space-y-2.5 text-sm') }}>
    @foreach ($items as $label => $value)
        <div class="flex justify-between gap-4">
            <dt class="text-gray-500 dark:text-gray-400">{{ $label }}</dt>
            <dd class="truncate text-end font-medium">{{ $value ?: '—' }}</dd>
        </div>
    @endforeach
</dl>
