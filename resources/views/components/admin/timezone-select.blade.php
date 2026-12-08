@props(['name' => 'timezone', 'label' => null, 'value' => null, 'placeholder' => null, 'hint' => null])
{{-- Every IANA timezone (e.g. America/New_York) in a searchable select. --}}
@php($timezones = timezone_identifiers_list())
<x-admin.searchable-select :name="$name" :label="$label" :options="array_combine($timezones, $timezones)" :value="$value" :placeholder="$placeholder" :hint="$hint" {{ $attributes }} />
