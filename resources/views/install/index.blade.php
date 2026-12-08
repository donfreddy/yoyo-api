<x-admin.guest :title="__('Install')">
    <div class="w-full max-w-2xl">
        <div class="mb-8 text-center">
            <span class="mx-auto flex size-12 items-center justify-center rounded-xl bg-brand-500 text-xl font-bold text-white">{{ mb_substr(setting('branding.app_name'), 0, 1) }}</span>
            <h1 class="mt-4 text-2xl font-semibold tracking-tight">{{ __('Install :app', ['app' => setting('branding.app_name')]) }}</h1>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('Create an empty MySQL or MariaDB database (utf8mb4) first. This page disappears once the installation is complete.') }}</p>
        </div>

        <x-admin.flash />

        <section class="card mb-6 p-6">
            <h2 class="font-semibold">{{ __('Server requirements') }}</h2>
            <ul class="mt-4 grid gap-2 text-sm sm:grid-cols-2">
                @foreach ($requirements as $requirement)
                    <li class="flex items-center gap-2">
                        @if ($requirement['passed'])
                            <x-heroicon-o-check-circle class="size-5 shrink-0 text-emerald-500" />
                        @else
                            <x-heroicon-o-x-circle class="size-5 shrink-0 text-red-500" />
                        @endif
                        {{ $requirement['label'] }}
                    </li>
                @endforeach
            </ul>
            @unless ($ready)
                <p class="mt-4 text-sm text-red-600 dark:text-red-400">{{ __('Fix the failed requirements (ask your host if needed), then reload this page.') }}</p>
            @endunless
        </section>

        @if ($ready)
            <form method="POST" action="{{ route('install.store') }}" class="card divide-y divide-gray-200 p-6 dark:divide-gray-800" x-data="{ busy: false }" @submit="busy = true">
                @csrf

                <section class="space-y-4 py-6 first-of-type:pt-0">
                    <h2 class="font-semibold">{{ __('Platform') }}</h2>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-admin.input name="app_name" :label="__('Name')" :value="setting('branding.app_name')" required />
                        <x-admin.input name="app_url" type="url" :label="__('URL')" :value="$defaultUrl" :hint="__('Where this backend is reached, e.g. https://api.example.com')" required />
                    </div>
                </section>

                <section class="space-y-4 py-6 first-of-type:pt-0">
                    <h2 class="font-semibold">{{ __('Database') }}</h2>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-admin.input name="db_host" :label="__('Host')" value="127.0.0.1" required />
                        <x-admin.input name="db_port" type="number" :label="__('Port')" value="3306" required />
                        <x-admin.input name="db_database" :label="__('Database name')" required />
                        <x-admin.input name="db_username" :label="__('Username')" required autocomplete="off" />
                        <x-admin.input name="db_password" type="password" :label="__('Password')" autocomplete="new-password" />
                    </div>
                </section>

                <section class="space-y-4 py-6 first-of-type:pt-0">
                    <h2 class="font-semibold">{{ __('Super admin') }}</h2>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-admin.input name="admin_name" :label="__('Name')" required />
                        <x-admin.input name="admin_email" type="email" :label="__('Email')" required autocomplete="username" />
                        <x-admin.input name="password" type="password" :label="__('Password')" :hint="__('At least 8 characters, with letters and numbers.')" required autocomplete="new-password" />
                        <x-admin.input name="password_confirmation" type="password" :label="__('Confirm password')" required autocomplete="new-password" />
                    </div>
                </section>

                <div class="py-6">
                    <x-admin.toggle name="demo_mode" :label="__('Demo mode')" :hint="__('Adds demo riders and drivers, the demo login code and a demo payment gateway. For trying the platform only; turn it off before going live.')" />
                </div>

                <div class="pt-6">
                    <x-admin.button type="submit" class="w-full" x-bind:disabled="busy">
                        <span x-show="! busy">{{ __('Install') }}</span>
                        <span x-show="busy" x-cloak>{{ __('Installing… this can take a minute') }}</span>
                    </x-admin.button>
                </div>
            </form>
        @endif
    </div>
</x-admin.guest>
