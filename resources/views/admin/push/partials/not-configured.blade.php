<div class="mb-6 flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800 dark:border-amber-500/20 dark:bg-amber-500/10 dark:text-amber-300">
    <x-heroicon-o-exclamation-triangle class="mt-0.5 size-5 shrink-0" />
    <p>
        {{ __('Firebase is not configured, so campaigns reach the in-app inbox only, without a push.') }}
        @can(\App\Models\AdminRole::SUPER_ADMIN)
            <a href="{{ route('admin.firebase.edit') }}" class="font-medium underline">{{ __('Upload the Firebase key') }}</a>
        @endcan
    </p>
</div>
