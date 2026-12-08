@props(['title' => null])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" style="--brand: {{ brand_color() }}" class="h-full">
<head>
    <x-admin.head :title="$title" />
</head>
<body class="flex min-h-full items-center justify-center bg-gray-50 px-4 py-12 font-sans text-gray-900 dark:bg-gray-950 dark:text-gray-100">
    {{ $slot }}
</body>
</html>
