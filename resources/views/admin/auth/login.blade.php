<x-admin.guest :title="__('Sign in')">
    <div class="w-full max-w-sm">
        <div class="mb-8 text-center">
            <span class="mx-auto flex size-12 items-center justify-center rounded-xl bg-brand-500 text-xl font-bold text-white">{{ mb_substr(setting('branding.app_name'), 0, 1) }}</span>
            <h1 class="mt-4 text-2xl font-semibold tracking-tight">{{ __('Sign in to :app', ['app' => setting('branding.app_name')]) }}</h1>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('Admin panel') }}</p>
        </div>

        <form method="POST" action="{{ route('admin.login.store') }}" class="card space-y-5 p-6">
            @csrf
            <x-admin.input name="email" type="email" :label="__('Email')" required autofocus autocomplete="username" />
            <x-admin.input name="password" type="password" :label="__('Password')" required autocomplete="current-password" />

            <label class="flex items-center gap-2 text-sm text-gray-600 dark:text-gray-400">
                <input type="checkbox" name="remember" value="1" class="size-4 rounded border-gray-300 text-brand-600 focus:ring-brand-500 dark:border-gray-700 dark:bg-gray-900">
                {{ __('Keep me signed in') }}
            </label>

            <x-admin.button type="submit" class="w-full">{{ __('Sign in') }}</x-admin.button>
        </form>

        @if (config('ridex.auth.demo_mode'))
            <div class="mt-4 rounded-xl border border-dashed border-gray-300 p-4 text-xs text-gray-500 dark:border-gray-700 dark:text-gray-400">
                <p class="font-semibold text-gray-700 dark:text-gray-300">{{ __('Demo accounts') }}</p>
                <p class="mt-1">admin@ridex.test · operations@ridex.test · finance@ridex.test · support@ridex.test</p>
                <p>{{ __('Password') }}: <code>password</code></p>
            </div>
        @endif
    </div>
</x-admin.guest>
