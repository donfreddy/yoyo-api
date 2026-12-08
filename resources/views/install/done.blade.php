<x-admin.guest :title="__('Installed')">
    <div class="w-full max-w-2xl">
        <div class="mb-8 text-center">
            <span class="mx-auto flex size-12 items-center justify-center rounded-xl bg-emerald-500 text-white"><x-heroicon-o-check class="size-6" /></span>
            <h1 class="mt-4 text-2xl font-semibold tracking-tight">{{ __(':app is installed', ['app' => setting('branding.app_name')]) }}</h1>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('The installer is now switched off.') }}</p>
        </div>

        @foreach ($warnings as $warning)
            <div class="mb-6 flex gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800 dark:border-amber-500/20 dark:bg-amber-500/10 dark:text-amber-300" role="alert">
                <x-heroicon-o-exclamation-triangle class="size-5 shrink-0" />
                <p>{{ $warning }}</p>
            </div>
        @endforeach

        <section class="card mb-6 p-6 text-sm">
            <h2 class="text-base font-semibold">{{ __('Admin panel') }}</h2>
            <p class="mt-2">{{ __('Sign in as :email with the password you chose.', ['email' => $adminEmail]) }}</p>
            <x-admin.button :href="$adminUrl" class="mt-4">{{ __('Open the admin panel') }}</x-admin.button>
        </section>

        <section class="card space-y-4 p-6 text-sm">
            <h2 class="text-base font-semibold">{{ __('Finish the setup') }}</h2>
            <div>
                <p class="font-medium">{{ __('1. Add this cron job (every minute):') }}</p>
                <code class="mt-2 block overflow-x-auto rounded-lg bg-gray-100 p-2 text-xs dark:bg-gray-800">* * * * * cd {{ base_path() }} && php artisan schedule:run >> /dev/null 2>&1</code>
            </div>
            <div>
                <p class="font-medium">{{ __('2. Keep a queue worker running. Without it, rides never reach drivers:') }}</p>
                <code class="mt-2 block overflow-x-auto rounded-lg bg-gray-100 p-2 text-xs dark:bg-gray-800">php {{ base_path('artisan') }} queue:work --queue=dispatch,notifications,default</code>
            </div>
            <p>{{ __('3. Add your Google Maps, Firebase, Twilio and payment gateway keys. DEPLOYMENT.md (section 5) walks through each one, including Supervisor for the worker.') }}</p>
        </section>
    </div>
</x-admin.guest>
