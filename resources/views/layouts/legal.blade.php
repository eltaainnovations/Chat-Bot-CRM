<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title') &mdash; PulseDesk</title>
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}?v=2">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('favicon-16x16.png') }}?v=2">
    <link rel="icon" type="image/png" href="{{ asset('images/fav.png') }}?v=2">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}?v=2">
    <link rel="shortcut icon" href="{{ asset('favicon.ico') }}?v=2">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <style>
        :root {
            --crm-bg: #F3F6FA;
            --crm-surface: #FFFFFF;
            --crm-ink: #0F172A;
            --crm-muted: #475569;
            --crm-primary: #047857;
            --crm-primary-hover: #065F46;
            --crm-border: #E2E8F0;
            --crm-ring: #059669;
        }
        *, *::before, *::after {
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
            box-sizing: border-box;
        }
        body {
            margin: 0;
            background:
                radial-gradient(circle at 12% 8%, rgba(16, 185, 129, 0.08) 0%, transparent 40%),
                radial-gradient(circle at 88% 20%, rgba(37, 99, 235, 0.06) 0%, transparent 42%),
                var(--crm-bg);
            color: var(--crm-ink);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            -webkit-font-smoothing: antialiased;
        }
        .legal-nav {
            position: sticky;
            top: 0;
            z-index: 20;
            background: #071311;
            border-bottom: 1px solid rgba(255, 255, 255, 0.09);
        }
        .legal-nav-inner {
            max-width: 56rem;
            margin: 0 auto;
            padding: 14px 18px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
        }
        @media (min-width: 640px) {
            .legal-nav-inner { padding: 14px 24px; }
        }
        .legal-brand {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            color: #FFFFFF;
            font-weight: 800;
            font-size: 16px;
            letter-spacing: -0.02em;
            text-decoration: none;
        }
        .legal-brand-mark {
            width: 34px;
            height: 34px;
            border-radius: 10px;
            background: linear-gradient(135deg, #25D366 0%, #059669 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .legal-brand-mark svg { width: 18px; height: 18px; fill: #FFFFFF; }
        .legal-brand-accent { color: #34D399; }
        .legal-links {
            display: flex;
            align-items: center;
            gap: 14px;
            font-size: 13.5px;
            font-weight: 600;
            flex-wrap: wrap;
        }
        @media (min-width: 640px) {
            .legal-links { gap: 20px; font-size: 14px; }
        }
        .legal-link {
            color: #CBD5E1;
            text-decoration: none;
            transition: color 0.15s ease;
        }
        .legal-link:hover,
        .legal-link--active { color: #34D399; }
        .legal-signin-btn {
            display: inline-flex;
            align-items: center;
            padding: 8px 15px;
            border-radius: 10px;
            background: linear-gradient(135deg, #059669 0%, #047857 100%);
            color: #FFFFFF;
            font-weight: 700;
            text-decoration: none;
            box-shadow: 0 4px 12px -2px rgba(4, 120, 87, 0.45);
            transition: background 0.15s ease, transform 0.15s ease;
        }
        .legal-signin-btn:hover {
            background: linear-gradient(135deg, #047857 0%, #065F46 100%);
            transform: translateY(-1px);
        }
        .legal-main {
            flex: 1;
            max-width: 56rem;
            width: 100%;
            margin: 0 auto;
            padding: 24px 16px 40px;
        }
        @media (min-width: 640px) {
            .legal-main { padding: 40px 24px 56px; }
        }
        .legal-card {
            background: #FFFFFF;
            border: 1px solid var(--crm-border);
            border-radius: 22px;
            padding: 26px 20px;
            box-shadow: 0 24px 56px -14px rgba(15, 23, 42, 0.1);
            position: relative;
            overflow: hidden;
        }
        @media (min-width: 640px) {
            .legal-card { padding: 40px 44px; border-radius: 24px; }
        }
        .legal-card::before {
            content: "";
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, #10B981 0%, #047857 55%, #2563EB 100%);
        }
        .legal-prose h1 { font-size: clamp(1.6rem, 4vw, 2rem); font-weight: 800; color: var(--crm-ink); letter-spacing: -0.025em; margin: 0 0 0.5rem; }
        .legal-prose h2 { margin-top: 2rem; margin-bottom: 0.75rem; font-weight: 700; font-size: 1.2rem; color: var(--crm-ink); }
        .legal-prose p { margin-bottom: 1.15rem; line-height: 1.75; color: var(--crm-muted); font-size: 0.96rem; }
        .legal-prose ul { margin-bottom: 1.15rem; list-style-type: disc; padding-left: 1.5rem; color: var(--crm-muted); }
        .legal-prose li { margin-bottom: 0.45rem; line-height: 1.65; }
        .legal-footer {
            border-top: 1px solid var(--crm-border);
            background: #FFFFFF;
            padding: 24px 16px;
            text-align: center;
            font-size: 13px;
            color: #64748B;
        }
    </style>
</head>
<body>
    <nav class="legal-nav">
        <div class="legal-nav-inner">
            <a href="{{ url('/') }}" class="legal-brand">
                <span class="legal-brand-mark" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><path d="M12.011 20.304c-1.022 0-2.042-.161-3.03-.484L6.152 21.23a.465.465 0 01-.703-.385l.006-2.527C3.998 16.924 3 15.023 3 12.96c0-4.043 4.025-7.324 8.989-7.324s8.99 3.281 8.99 7.324-4.025 7.324-8.989 7.324z"/></svg>
                </span>
                <span>Pulse<span class="legal-brand-accent">Desk</span></span>
            </a>

            <div class="legal-links">
                <a href="{{ route('privacy-policy') }}" class="legal-link {{ request()->routeIs('privacy-policy') ? 'legal-link--active' : '' }}">Privacy Policy</a>
                <a href="{{ route('terms-of-service') }}" class="legal-link {{ request()->routeIs('terms-of-service') ? 'legal-link--active' : '' }}">Terms of Service</a>
                <a href="{{ route('login') }}" class="legal-signin-btn">Sign In</a>
            </div>
        </div>
    </nav>

    <main class="legal-main">
        <div class="legal-card legal-prose">
            @yield('content')
        </div>
    </main>

    <footer class="legal-footer">
        &copy; {{ date('Y') }} PulseDesk. All rights reserved.
    </footer>
</body>
</html>
