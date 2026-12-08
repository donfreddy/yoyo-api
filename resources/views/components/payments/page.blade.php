@props(['title'])
{{-- Minimal branded page for hosted-checkout returns and the demo gateway (opened inside the apps). --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" style="--brand: {{ brand_color() }}" class="h-full">
<head>
    <x-admin.head :title="$title" :admin="false" />
</head>
<body class="flex min-h-full items-center justify-center bg-gray-50 p-4 font-sans text-gray-900 dark:bg-gray-950 dark:text-gray-100">
    <main class="w-full max-w-sm rounded-2xl border border-gray-200 bg-white p-6 text-center shadow-sm dark:border-gray-800 dark:bg-gray-900">
        <p class="mb-4 text-sm font-semibold text-brand-600 dark:text-brand-400">{{ setting('branding.app_name') }}</p>
        {{ $slot }}
    </main>
</body>
</html>
