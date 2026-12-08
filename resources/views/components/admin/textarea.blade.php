@props(['name', 'label' => null, 'value' => null, 'rows' => 3, 'hint' => null])
@php($id = $attributes->get('id', $name))
@php($key = str_replace(['[', ']'], ['.', ''], $name)) {{-- errors and old input use dot keys --}}
<div>
    @if ($label)
        <label for="{{ $id }}" class="form-label">{{ $label }} @if ($attributes->get('required'))<span class="text-red-500">*</span>@endif</label>
    @endif
    <textarea name="{{ $name }}" id="{{ $id }}" rows="{{ $rows }}" {{ $attributes->except('id')->class(['form-control', '!border-red-500' => $errors->has($key)]) }}>{{ old($key, $value) }}</textarea>
    @if ($hint)<p class="mt-1.5 text-xs text-gray-500 dark:text-gray-400">{{ $hint }}</p>@endif
    @error($key)<p class="form-error">{{ $message }}</p>@enderror
</div>
