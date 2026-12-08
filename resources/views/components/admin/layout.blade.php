@props(['title' => null])
@php($admin = auth('admin')->user())
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ in_array(app()->getLocale(), ['ar', 'he', 'fa', 'ur']) ? 'rtl' : 'ltr' }}" style="--brand: {{ brand_color() }}">
<head>
    <x-admin.head :title="$title" />
    {{ $head ?? '' }}
</head>
<body class="h-full bg-gray-50 font-sans text-gray-900 dark:bg-gray-950 dark:text-gray-100" x-data="{ sidebar: false }">

{{-- Mobile sidebar backdrop --}}
<div x-cloak x-show="sidebar" x-transition.opacity class="fixed inset-0 z-30 bg-gray-900/50 lg:hidden" @click="sidebar = false"></div>

{{-- Sidebar --}}
<aside class="fixed inset-y-0 start-0 z-40 flex w-64 -translate-x-full flex-col border-e border-gray-200 bg-white transition-transform lg:translate-x-0 rtl:translate-x-full rtl:lg:translate-x-0 dark:border-gray-800 dark:bg-gray-900"
       :class="sidebar && '!translate-x-0'">
    <div class="flex h-16 shrink-0 items-center gap-2.5 border-b border-gray-200 px-5 dark:border-gray-800">
        @if (\App\Models\Setting::getValue('branding.logo'))
            <img src="{{ setting_file_url('branding.logo') }}" alt="" class="size-8 shrink-0 rounded-lg object-contain">
        @else
            <span class="flex size-8 items-center justify-center rounded-lg bg-brand-500 text-sm font-bold text-white">{{ mb_substr(setting('branding.app_name'), 0, 1) }}</span>
        @endif
        <span class="truncate font-semibold">{{ setting('branding.app_name') }}</span>
        <span class="ms-auto rounded-md bg-gray-100 px-1.5 py-0.5 text-[10px] font-semibold tracking-wide text-gray-500 uppercase dark:bg-gray-800 dark:text-gray-400">Admin</span>
    </div>

    <nav class="flex-1 space-y-0.5 overflow-y-auto px-3 py-4 text-sm">
        @foreach (\App\Support\AdminMenu::for($admin) as $item)
            @isset($item['heading'])
                <p class="px-3 pt-4 pb-1.5 text-[11px] font-semibold tracking-wider text-gray-400 uppercase dark:text-gray-500">{{ __($item['heading']) }}</p>
            @else
                <a href="{{ route($item['route']) }}" @class([
                    'group flex items-center gap-3 rounded-lg px-3 py-2 font-medium transition',
                    'bg-brand-50 text-brand-700 dark:bg-brand-500/10 dark:text-brand-300' => $item['is_active'],
                    'text-gray-600 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-400 dark:hover:bg-gray-800 dark:hover:text-gray-100' => ! $item['is_active'],
                ])>
                    <x-dynamic-component :component="'heroicon-o-'.$item['icon']" class="size-5 shrink-0" />
                    <span class="truncate">{{ __($item['label']) }}</span>
                    @if (($item['badge_count'] ?? 0) > 0)
                        <span class="ms-auto rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-700 dark:bg-amber-500/15 dark:text-amber-300">{{ $item['badge_count'] }}</span>
                    @endif
                </a>
            @endisset
        @endforeach
    </nav>

    <div class="border-t border-gray-200 p-3 text-xs text-gray-400 dark:border-gray-800">
        {{ setting('branding.app_name') }} · v{{ config('app.version', '1.0.0') }}
    </div>
</aside>

<div class="lg:ps-64">
    {{-- Top bar --}}
    <header class="sticky top-0 z-20 flex h-16 items-center gap-3 border-b border-gray-200 bg-white/80 px-4 backdrop-blur sm:px-6 dark:border-gray-800 dark:bg-gray-900/80">
        <button type="button" class="-ms-1 rounded-lg p-2 text-gray-500 hover:bg-gray-100 lg:hidden dark:hover:bg-gray-800" @click="sidebar = true" aria-label="{{ __('Open menu') }}">
            <x-heroicon-o-bars-3 class="size-6" />
        </button>

        <div class="ms-auto flex items-center gap-1">
            <button type="button" class="rounded-lg p-2 text-gray-500 hover:bg-gray-100 dark:text-gray-400 dark:hover:bg-gray-800" @click="$store.theme.toggle()" aria-label="{{ __('Toggle dark mode') }}">
                <x-heroicon-o-moon class="size-5" x-show="!$store.theme.dark" />
                <x-heroicon-o-sun class="size-5" x-cloak x-show="$store.theme.dark" />
            </button>

            <div class="relative" x-data="{ open: false }" @click.outside="open = false">
                <button type="button" class="flex items-center gap-2 rounded-lg p-1.5 hover:bg-gray-100 dark:hover:bg-gray-800" @click="open = !open">
                    <span class="flex size-8 items-center justify-center rounded-full bg-brand-100 text-sm font-semibold text-brand-700 dark:bg-brand-500/20 dark:text-brand-300">{{ mb_strtoupper(mb_substr($admin->name, 0, 1)) }}</span>
                    <span class="hidden text-start sm:block">
                        <span class="block text-sm leading-tight font-medium">{{ $admin->name }}</span>
                        <span class="block text-xs leading-tight text-gray-500 dark:text-gray-400">{{ $admin->role?->name }}</span>
                    </span>
                    <x-heroicon-o-chevron-down class="size-4 text-gray-400" />
                </button>
                <div x-cloak x-show="open" x-transition class="absolute end-0 mt-2 w-48 overflow-hidden rounded-xl border border-gray-200 bg-white py-1 text-sm shadow-lg dark:border-gray-800 dark:bg-gray-900">
                    <a href="{{ route('admin.profile.edit') }}" class="flex items-center gap-2 px-4 py-2 hover:bg-gray-50 dark:hover:bg-gray-800">
                        <x-heroicon-o-user-circle class="size-4" /> {{ __('My profile') }}
                    </a>
                    <form method="POST" action="{{ route('admin.logout') }}">
                        @csrf
                        <button class="flex w-full items-center gap-2 px-4 py-2 text-start text-red-600 hover:bg-gray-50 dark:text-red-400 dark:hover:bg-gray-800">
                            <x-heroicon-o-arrow-right-start-on-rectangle class="size-4" /> {{ __('Sign out') }}
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </header>

    <main class="px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        <x-admin.flash />
        {{ $slot }}
    </main>
</div>

{{-- Global confirm dialog for forms with data-confirm="..." --}}
<div x-data="confirmDialog" @confirm-submit.window="ask($event.detail)" x-cloak>
    <div x-show="open" x-transition.opacity class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 p-4" @keydown.escape.window="open = false">
        <div class="card w-full max-w-sm p-6" @click.outside="open = false">
            <div class="flex gap-3">
                <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-amber-100 text-amber-600 dark:bg-amber-500/15"><x-heroicon-o-exclamation-triangle class="size-5" /></span>
                <div>
                    <h3 class="font-semibold">{{ __('Are you sure?') }}</h3>
                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-400" x-text="message"></p>
                </div>
            </div>
            <div class="mt-6 flex justify-end gap-2">
                <x-admin.button variant="secondary" @click="open = false">{{ __('Cancel') }}</x-admin.button>
                <x-admin.button variant="danger" @click="confirm()">{{ __('Confirm') }}</x-admin.button>
            </div>
        </div>
    </div>
</div>
</body>
</html>
