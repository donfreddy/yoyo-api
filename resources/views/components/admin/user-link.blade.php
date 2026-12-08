@props(['user'])
{{-- Name linking to the rider / driver profile (drivers need `user.driver` loaded), with account type and phone. --}}
@php($url = match (true) { $user === null => null, $user->isDriver() => $user->driver ? route('admin.drivers.show', $user->driver) : null, default => route('admin.riders.show', $user) })
<div {{ $attributes }}>
    @if ($url)
        <a href="{{ $url }}" class="font-medium text-brand-600 hover:underline dark:text-brand-400">{{ $user->name }}</a>
    @else
        <span class="font-medium">{{ $user?->name ?? '—' }}</span>
    @endif
    @if ($user)<span class="block text-xs text-gray-400">{{ __($user->user_type->label()) }} · {{ $user->full_phone }}</span>@endif
</div>
