{{-- Self-contained documentation page (php artisan ridex:docs): no external files, so it works offline and on any static host. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="{{ $product }} documentation: install the Laravel backend and admin panel, set up the Flutter rider and driver apps, and configure maps, payments and Firebase.">
    <title>{{ $product }} Documentation</title>
    @if ($logo)
        <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,{{ rawurlencode($logo) }}">
    @endif
    {{-- Lets the sidebar fold its topic lists; without scripts they all stay open. --}}
    <script>document.documentElement.classList.add('js');</script>
    <style>
        :root {
            --sidebar: 288px; --topbar: 56px;
            --bg: #ffffff; --fg: #111827; --muted: #6b7280; --border: #e5e7eb; --surface: #f8fafc; --code: #f1f5f9;
            --brand: #0f9d58; --brand-soft: #e7f6ee; --link: #0b7a44; --pre-bg: #0f172a; --pre-fg: #e2e8f0; --shadow: 0 1px 2px rgb(15 23 42 / 6%);
        }
        @media (prefers-color-scheme: dark) {
            :root { --bg: #0b0f14; --fg: #e5e7eb; --muted: #9ca3af; --border: #1f2937; --surface: #0f1620; --code: #1f2937; --brand: #34d399; --brand-soft: #0f2a20; --link: #6ee7b7; --pre-bg: #020617; --shadow: none; }
        }
        * { box-sizing: border-box; }
        html { scroll-behavior: smooth; }
        @media (prefers-reduced-motion: reduce) { html { scroll-behavior: auto; } .nav-expand svg { transition: none; } }
        body { margin: 0; background: var(--bg); color: var(--fg); font: 16px/1.7 -apple-system, BlinkMacSystemFont, "Segoe UI", Inter, Roboto, sans-serif; -webkit-font-smoothing: antialiased; }
        [id] { scroll-margin-top: 24px; }

        /* Sidebar: pinned to the left edge, scrolling on its own. */
        .sidebar { position: fixed; inset: 0 auto 0 0; z-index: 20; display: flex; flex-direction: column; width: var(--sidebar); border-right: 1px solid var(--border); background: var(--surface); }
        .brand { display: flex; align-items: center; gap: 12px; padding: 20px 24px; border-bottom: 1px solid var(--border); color: var(--fg); text-decoration: none; }
        .brand-mark { display: grid; flex: none; place-items: center; width: 40px; height: 40px; overflow: hidden; border-radius: 10px; background: var(--brand); color: #ffffff; font-weight: 700; }
        .brand-mark svg { width: 40px; height: 40px; }
        .brand-name { display: block; font-size: 18px; font-weight: 700; line-height: 1.2; }
        .brand-sub { display: flex; align-items: center; gap: 8px; color: var(--muted); font-size: 14px; line-height: 1.4; }
        .sidebar nav { flex: 1; overflow-y: auto; padding: 16px 12px 32px; font-size: 14px; scrollbar-width: thin; }
        .sidebar nav ul { list-style: none; margin: 0; padding: 0; }
        .sidebar nav > ul > li { margin-bottom: 8px; }
        .sidebar nav a { display: block; padding: 6px 12px; border-radius: 8px; color: var(--fg); line-height: 1.4; text-decoration: none; }
        .sidebar nav a:hover { background: var(--border); }
        .sidebar nav li li a { margin-left: 12px; padding-left: 14px; border-left: 2px solid var(--border); border-radius: 0 8px 8px 0; color: var(--muted); }
        .sidebar nav a.active { background: var(--brand-soft); color: var(--link); font-weight: 600; }
        .sidebar nav li li a.active { border-left-color: var(--brand); }
        .nav-section { font-weight: 600; }
        .sidebar nav li:has(a.active) > .nav-row .nav-section { color: var(--link); }
        .nav-row { display: flex; align-items: center; gap: 4px; }
        .nav-row .nav-section { flex: 1; min-width: 0; }
        .nav-icon { margin-right: 8px; }
        .nav-expand { display: none; flex: none; place-items: center; width: 28px; height: 28px; padding: 0; border: 0; border-radius: 8px; background: none; color: var(--muted); cursor: pointer; }
        .nav-expand:hover { background: var(--border); color: var(--fg); }
        .nav-expand svg { transition: transform 0.2s; }
        .nav-group.open .nav-expand svg { transform: rotate(90deg); }
        /* With the script, a section's topics show only while it's open: the one being read, or one opened with its arrow. */
        .js .nav-expand { display: grid; }
        .js .nav-group:not(.open) > ul { display: none; }

        /* Content: the full width right of the sidebar. */
        .content { min-width: 0; margin-left: var(--sidebar); }
        .topbar, .backdrop, .nav-toggle { display: none; }
        main { padding: 48px 64px 96px; }
        section + section { margin-top: 96px; }
        section > h2 { margin: 0 0 24px; padding-bottom: 16px; border-bottom: 1px solid var(--border); font-size: 32px; letter-spacing: -0.02em; line-height: 1.25; }
        h3 { margin: 40px 0 12px; font-size: 22px; line-height: 1.35; }
        h4 { margin: 28px 0 8px; font-size: 18px; }
        h5 { margin: 24px 0 8px; font-size: 16px; }
        a { color: var(--link); text-underline-offset: 2px; }
        a:hover { text-decoration-thickness: 2px; }
        main ul, main ol { padding-left: 24px; }
        main li + li { margin-top: 4px; }
        hr { margin: 32px 0; border: 0; border-top: 1px solid var(--border); }
        code { padding: 2px 6px; border: 1px solid var(--border); border-radius: 6px; background: var(--code); font: 0.875em/1.5 ui-monospace, SFMono-Regular, Menlo, monospace; overflow-wrap: anywhere; }
        pre { overflow-x: auto; margin: 20px 0; padding: 16px 20px; border-radius: 12px; background: var(--pre-bg); color: var(--pre-fg); font-size: 14px; line-height: 1.6; }
        pre code { padding: 0; border: 0; background: none; color: inherit; font-size: inherit; }
        main table { width: 100%; margin: 20px 0; border-collapse: collapse; font-size: 14px; }
        main img { display: block; max-width: 100%; height: auto; margin: 20px 0; border: 1px solid var(--border); border-radius: 12px; box-shadow: var(--shadow); }
        main figure { margin: 24px 0; }
        main figure img { width: auto; max-height: 720px; margin: 0 0 10px; } /* phone screenshots stay a readable height */
        figcaption { color: var(--muted); font-size: 14px; line-height: 1.5; }
        main th, main td { padding: 10px 14px; border: 1px solid var(--border); text-align: left; vertical-align: top; }
        main th { background: var(--surface); font-weight: 600; }
        main td code { overflow-wrap: normal; } /* a narrow screen scrolls the table instead of breaking paths */
        main tbody tr:nth-child(even) { background: var(--surface); }
        blockquote { margin: 20px 0; padding: 12px 20px; border-left: 4px solid var(--brand); border-radius: 0 8px 8px 0; background: var(--brand-soft); }
        blockquote p { margin: 4px 0; }
        .badge { padding: 2px 8px; border: 1px solid var(--border); border-radius: 999px; color: var(--muted); font-size: 12px; line-height: 1.5; }
        .endpoint { margin: 12px 0; padding: 14px 18px; border: 1px solid var(--border); border-radius: 12px; background: var(--bg); box-shadow: var(--shadow); overflow-wrap: anywhere; }
        .endpoint-head { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
        .endpoint p, .endpoint ul { margin: 8px 0 0; font-size: 14px; }
        .method { padding: 4px 8px; border-radius: 6px; background: #6b7280; color: #ffffff; font: 700 12px/1 ui-monospace, monospace; }
        .method-get { background: #2563eb; }
        .method-post { background: #059669; }
        .method-put, .method-patch { background: #d97706; }
        .method-delete { background: #dc2626; }
        footer { display: flex; flex-wrap: wrap; gap: 8px 24px; padding: 24px 64px; border-top: 1px solid var(--border); color: var(--muted); font-size: 14px; }
        .to-top { position: fixed; right: 24px; bottom: 24px; z-index: 10; display: grid; place-items: center; width: 44px; height: 44px; border-radius: 50%; background: var(--brand); color: #ffffff; font-size: 20px; text-decoration: none; box-shadow: 0 4px 12px rgb(0 0 0 / 15%); opacity: 0; visibility: hidden; transition: opacity 0.2s; }
        .to-top.visible { opacity: 1; visibility: visible; }

        /* Phones and tablets: the sidebar slides in from the left (a checkbox, so it also works without JavaScript). */
        @media (max-width: 960px) {
            [id] { scroll-margin-top: calc(var(--topbar) + 16px); }
            .sidebar { transform: translateX(-100%); transition: transform 0.2s; }
            .nav-toggle:checked ~ .sidebar { transform: none; box-shadow: 0 0 24px rgb(0 0 0 / 20%); }
            .nav-toggle:checked ~ .backdrop { position: fixed; inset: 0; z-index: 15; display: block; background: rgb(0 0 0 / 40%); }
            .content { margin-left: 0; }
            .topbar { position: sticky; top: 0; z-index: 10; display: flex; align-items: center; gap: 12px; height: var(--topbar); padding: 0 16px; border-bottom: 1px solid var(--border); background: var(--bg); }
            .menu-button { display: grid; place-items: center; width: 40px; height: 40px; border-radius: 8px; cursor: pointer; }
            .menu-button:hover { background: var(--surface); }
            main { padding: 24px 16px 64px; }
            main table { display: block; overflow-x: auto; }
            footer { padding: 24px 16px; }
        }
        @media print {
            .sidebar, .topbar, .backdrop, .to-top { display: none !important; }
            .content { margin-left: 0; }
            main { padding: 0; }
            pre { white-space: pre-wrap; }
        }
    </style>
</head>
<body id="top">
<input type="checkbox" id="nav-toggle" class="nav-toggle" aria-hidden="true">
<label for="nav-toggle" class="backdrop" aria-hidden="true"></label>
<aside class="sidebar" aria-label="Documentation">
    <a class="brand" href="#top">
        <span class="brand-mark">@if ($logo){{ $logo }}@else{{ mb_substr($product, 0, 1) }}@endif</span>
        <span>
            <span class="brand-name">{{ $product }}</span>
            <span class="brand-sub">Documentation @if ($version)<span class="badge">v{{ $version }}</span>@endif</span>
        </span>
    </a>
    <nav aria-label="Contents">
        <ul>
            @foreach ($sections as $section)
                <li @class(['nav-group' => $section['headings']])>
                    <div class="nav-row">
                        <a href="#{{ $section['id'] }}" class="nav-section"><span class="nav-icon" aria-hidden="true">{{ $section['icon'] }}</span>{{ $section['title'] }}</a>
                        @if ($section['headings'])
                            <button type="button" class="nav-expand" aria-expanded="true" aria-controls="nav-{{ $section['id'] }}" aria-label="{{ $section['title'] }} topics">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>
                            </button>
                        @endif
                    </div>
                    @if ($section['headings'])
                        <ul id="nav-{{ $section['id'] }}">
                            @foreach ($section['headings'] as $heading)
                                <li><a href="#{{ $heading['id'] }}">{{ $heading['text'] }}</a></li>
                            @endforeach
                        </ul>
                    @endif
                </li>
            @endforeach
        </ul>
    </nav>
</aside>
<div class="content">
    <div class="topbar">
        <label for="nav-toggle" class="menu-button" aria-label="Contents">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
        </label>
        <strong>{{ $product }}</strong>
        <span class="brand-sub">Documentation</span>
    </div>
    <main>
        @foreach ($sections as $section)
            <section id="{{ $section['id'] }}">
                <h2><span aria-hidden="true">{{ $section['icon'] }}</span> {{ $section['title'] }}</h2>
                {{ $section['html'] }}
            </section>
        @endforeach
    </main>
    <footer>
        <span>© 2026 Coder-Camp App. All rights reserved.</span>
        <span>{{ $product }} documentation @if ($version)· v{{ $version }}@endif</span>
    </footer>
</div>
<a class="to-top" href="#top" aria-label="Back to top">↑</a>
<script>
    // Marks the heading being read in the sidebar and opens its section, shows "back to top" after a screen, and closes the phone menu after a tap.
    (() => {
        const ACTIVE_OFFSET = 120; // a heading this close to the top of the window is the one being read
        const SETTLE_DELAY = 120; // ms without scrolling before the sidebar opens the section being read
        const toggle = document.getElementById('nav-toggle');
        const nav = document.querySelector('.sidebar nav');
        const toTop = document.querySelector('.to-top');
        const links = [...nav.querySelectorAll('a')];
        const targets = links.map((link) => document.getElementById(decodeURIComponent(link.hash.slice(1))));
        let active = null;
        let openGroup = null;
        let settle = 0;
        let queued = false;

        const setOpen = (group, open) => {
            group.classList.toggle('open', open);
            group.querySelector('.nav-expand').setAttribute('aria-expanded', String(open));
        };

        // Opens the section being read (closing the one opened before it) and keeps its link in view.
        const reveal = () => {
            const group = active.closest('.nav-group');
            if (group !== openGroup) {
                if (openGroup) setOpen(openGroup, false);
                if (group) setOpen(group, true);
                openGroup = group;
            }
            const link = active.getBoundingClientRect();
            const box = nav.getBoundingClientRect();
            if (link.top < box.top || link.bottom > box.bottom) nav.scrollTop += link.top - box.top - box.height / 2;
        };

        const update = () => {
            queued = false;
            toTop.classList.toggle('visible', window.scrollY > window.innerHeight);
            let index = 0;
            targets.forEach((target, i) => {
                if (target && target.getBoundingClientRect().top <= ACTIVE_OFFSET) index = i;
            });
            // At the bottom, a short last section is the one being read even though its heading can't reach the top.
            if (Math.ceil(window.scrollY + window.innerHeight) >= document.documentElement.scrollHeight) index = links.length - 1;
            if (links[index] === active) return;
            active?.classList.remove('active');
            active = links[index];
            active.classList.add('active');
            clearTimeout(settle); // once scrolling settles, so a long jump doesn't open every section it passes
            settle = setTimeout(reveal, SETTLE_DELAY);
        };

        window.addEventListener('scroll', () => {
            if (!queued) {
                queued = true;
                requestAnimationFrame(update);
            }
        }, { passive: true });
        nav.addEventListener('click', (event) => {
            const expand = event.target.closest('.nav-expand');
            if (expand) setOpen(expand.closest('.nav-group'), expand.getAttribute('aria-expanded') !== 'true');
            else if (event.target.closest('a')) toggle.checked = false;
        });
        nav.querySelectorAll('.nav-group').forEach((group) => setOpen(group, false));
        update();
        window.addEventListener('load', update); // again once the browser has restored the scroll position
    })();
</script>
</body>
</html>
