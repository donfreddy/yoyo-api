<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}" style="--brand: {{ brand_color() }}">
<head>
    <x-admin.head :title="$page->translate('title')" :admin="false" />
    {{-- The text is the admin's rich text (cleaned on save); these rules give it readable spacing. --}}
    <style>
        .page-text { line-height: 1.7; }
        .page-text > * + * { margin-top: 1rem; }
        .page-text h1 { font-size: 1.5rem; font-weight: 700; }
        .page-text h2, .page-text h3 { font-size: 1.25rem; font-weight: 600; }
        .page-text ul { list-style: disc; padding-inline-start: 1.5rem; }
        .page-text ol { list-style: decimal; padding-inline-start: 1.5rem; }
        .page-text a { color: var(--brand); text-decoration: underline; }
        .page-text blockquote { border-inline-start: 4px solid currentColor; padding-inline-start: 1rem; opacity: 0.8; }
    </style>
</head>
<body class="bg-gray-50 font-sans text-gray-900 dark:bg-gray-950 dark:text-gray-100">
    <main class="mx-auto max-w-3xl px-4 py-6">
        <p class="text-sm font-semibold text-brand-600">{{ setting('branding.app_name') }}</p>
        <h1 class="mt-1 text-2xl font-bold">{{ $page->translate('title') }}</h1>
        <div class="page-text mt-6">{!! $page->translate('content') !!}</div>
    </main>
</body>
</html>
