<x-admin.layout :title="__('Edit rider')">
    <x-admin.page-header :title="__('Edit rider')" :subtitle="$rider->name" :back="route('admin.riders.show', $rider)" />

    <x-admin.card class="max-w-3xl">
        <form method="POST" action="{{ route('admin.riders.update', $rider) }}" class="space-y-5">
            @csrf @method('PUT')
            @include('admin.partials.user-fields', ['user' => $rider])
            <div class="flex gap-2 pt-2">
                <x-admin.button type="submit">{{ __('Save changes') }}</x-admin.button>
                <x-admin.button variant="secondary" :href="route('admin.riders.show', $rider)">{{ __('Cancel') }}</x-admin.button>
            </div>
        </form>
    </x-admin.card>
</x-admin.layout>
