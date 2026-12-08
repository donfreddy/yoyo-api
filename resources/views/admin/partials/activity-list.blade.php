{{-- Admin audit entries for a rider / driver. Expects $activity. --}}
<x-admin.card :title="__('Activity')" :padding="false">
    @forelse ($activity as $log)
        <div class="border-b border-gray-100 px-5 py-3 text-sm last:border-0 dark:border-gray-800">
            <p>{{ $log->description }}</p>
            @if ($reason = data_get($log->properties, 'reason'))<p class="text-xs text-gray-500">“{{ $reason }}”</p>@endif
            <p class="text-xs text-gray-400">{{ $log->causer?->name ?? __('System') }} · {{ $log->created_at->diffForHumans() }}</p>
        </div>
    @empty
        <x-admin.empty :message="__('No admin actions yet')" icon="clipboard-document-list" />
    @endforelse
</x-admin.card>
