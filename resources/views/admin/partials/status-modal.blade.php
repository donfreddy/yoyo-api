{{-- Change account status (riders & drivers). Expects $action, $current, $statuses. --}}
<x-admin.modal name="{{ $name ?? 'rider-status' }}" :title="__('Change account status')">
    <form method="POST" action="{{ $action }}" class="space-y-4" x-data="{ status: '{{ old('status', $current->value) }}' }">
        @csrf @method('PUT')
        <input type="hidden" name="_modal" value="{{ $name ?? 'rider-status' }}">
        <x-admin.select name="status" :id="($name ?? 'rider-status').'-status'" :label="__('Status')" :options="$statuses" :value="$current" x-model="status" required />
        <div x-show="status !== 'active'">
            <x-admin.textarea name="reason" :id="($name ?? 'rider-status').'-reason'" :label="__('Reason (shown to the user)')" rows="3" maxlength="500" />
        </div>
        <p class="text-xs text-gray-500 dark:text-gray-400" x-show="status !== 'active'">{{ __('The user is signed out of the app immediately. Drivers are taken offline.') }}</p>
        <div class="flex justify-end gap-2">
            <x-admin.button variant="secondary" @click="open = false">{{ __('Cancel') }}</x-admin.button>
            <x-admin.button type="submit">{{ __('Save') }}</x-admin.button>
        </div>
    </form>
</x-admin.modal>
