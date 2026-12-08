@props(['title' => null, 'admin' => true])
{{-- Shared <head>: branding, fonts, compiled assets, no-flash dark mode. --}}
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="robots" content="noindex, nofollow">
<title>{{ $title ? $title.' · ' : '' }}{{ setting('branding.app_name') }}{{ $admin ? ' Admin' : '' }}</title>
<link rel="icon" href="{{ setting_file_url('branding.favicon') }}">
<link rel="preconnect" href="https://fonts.bunny.net">
<link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet">
{{-- Apply the saved theme before first paint to avoid a light flash. --}}
<script>
    try {
        const t = localStorage.getItem('ridex-admin-theme');
        if (t === 'dark' || (!t && matchMedia('(prefers-color-scheme: dark)').matches)) document.documentElement.classList.add('dark');
    } catch (e) {}
</script>
@vite(['resources/css/admin.css', 'resources/js/admin.js'])
