<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>{{ $title ?? 'Sign In' }} &mdash; PulseDesk</title>

        {{-- Favicon --}}
        <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}?v=2">
        <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('favicon-16x16.png') }}?v=2">
        <link rel="icon" type="image/png" href="{{ asset('images/fav.png') }}?v=2">
        <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}?v=2">
        <link rel="shortcut icon" href="{{ asset('favicon.ico') }}?v=2">

        {{-- Typography --}}
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet" />

        @vite(['resources/css/app.css', 'resources/js/app.js'])

        <style>
            :root {
                --crm-bg: #F3F6FA;
                --crm-surface: #FFFFFF;
                --crm-surface-soft: #F8FAFC;
                --crm-ink: #0F172A;
                --crm-ink-secondary: #334155;
                --crm-muted: #475569;
                --crm-subtle: #64748B;
                --crm-primary: #047857;
                --crm-primary-hover: #065F46;
                --crm-primary-bright: #10B981;
                --crm-primary-soft: #ECFDF5;
                --crm-primary-border: #A7F3D0;
                --crm-accent: #2563EB;
                --crm-border: #E2E8F0;
                --crm-border-strong: #CBD5E1;
                --crm-ring: #059669;

                /* Dark Studio Left Panel Tokens */
                --studio-bg: #071311;
                --studio-surface: rgba(255, 255, 255, 0.055);
                --studio-surface-hover: rgba(255, 255, 255, 0.09);
                --studio-border: rgba(255, 255, 255, 0.11);
                --studio-ink: #F8FAFC;
                --studio-muted: #94A3B8;
                --studio-mint: #34D399;
            }

            *, *::before, *::after {
                font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
                box-sizing: border-box;
            }

            html, body {
                margin: 0;
                padding: 0;
                background-color: var(--crm-bg);
                color: var(--crm-ink);
                -webkit-font-smoothing: antialiased;
                overflow-x: hidden;
            }

            /* ========================================================= */
            /* SPLIT LAYOUT — MOBILE-FIRST (Auth Form First on <1024px)  */
            /* ========================================================= */
            .auth-root {
                display: flex;
                flex-direction: column;
                min-height: 100vh;
                width: 100%;
                background-color: var(--crm-bg);
            }

            /* Mobile shows Form first, Showcase below */
            .auth-right {
                order: 1;
                flex: 1;
                display: flex;
                flex-direction: column;
                justify-content: center;
                align-items: center;
                padding: 24px 16px 28px;
                background:
                    radial-gradient(circle at 85% 10%, rgba(16, 185, 129, 0.09) 0%, transparent 45%),
                    radial-gradient(circle at 12% 88%, rgba(37, 99, 235, 0.06) 0%, transparent 45%),
                    var(--crm-bg);
                position: relative;
            }

            .auth-left {
                order: 2;
                width: 100%;
                padding: 32px 18px 36px;
                background-color: var(--studio-bg);
                background-image:
                    radial-gradient(circle at 18% 18%, rgba(16, 185, 129, 0.16) 0%, transparent 50%),
                    radial-gradient(circle at 82% 82%, rgba(20, 184, 166, 0.1) 0%, transparent 48%);
                color: var(--studio-ink);
                position: relative;
                overflow: hidden;
            }

            @media (min-width: 640px) {
                .auth-right {
                    padding: 36px 28px;
                }
                .auth-left {
                    padding: 40px 32px;
                }
            }

            @media (min-width: 1024px) {
                .auth-root {
                    flex-direction: row;
                }
                .auth-left {
                    order: 1;
                    width: 52%;
                    padding: 44px 52px;
                    display: flex;
                    flex-direction: column;
                    justify-content: space-between;
                    border-right: 1px solid rgba(255, 255, 255, 0.08);
                }
                .auth-right {
                    order: 2;
                    width: 48%;
                    padding: 40px 44px;
                }
            }

            @media (min-width: 1440px) {
                .auth-left {
                    width: 54%;
                    padding: 52px 68px;
                }
                .auth-right {
                    width: 46%;
                    padding: 48px 56px;
                }
            }

            /* ========================================================= */
            /* LEFT PANEL (Classic Minimal Dark Studio)                  */
            /* ========================================================= */
            .studio-inner {
                width: 100%;
                max-width: 620px;
                margin: 0 auto;
                display: flex;
                flex-direction: column;
                gap: 28px;
                position: relative;
                z-index: 2;
            }

            @media (min-width: 1024px) {
                .studio-inner {
                    height: 100%;
                    justify-content: space-between;
                    gap: 32px;
                }
            }

            .studio-topbar {
                display: flex;
                align-items: center;
                justify-content: space-between;
            }

            .studio-brand {
                display: inline-flex;
                align-items: center;
                gap: 12px;
                text-decoration: none;
                color: #FFFFFF;
                border-radius: 12px;
            }

            .studio-brand:focus-visible {
                outline: 2px solid var(--studio-mint);
                outline-offset: 4px;
            }

            .studio-brand-mark {
                width: 40px;
                height: 40px;
                border-radius: 11px;
                background: linear-gradient(135deg, #25D366 0%, #059669 100%);
                display: flex;
                align-items: center;
                justify-content: center;
                box-shadow: 0 8px 20px -6px rgba(37, 211, 102, 0.4);
                flex-shrink: 0;
            }

            .studio-brand-mark svg {
                width: 21px;
                height: 21px;
                fill: #FFFFFF;
            }

            .studio-brand-name {
                font-size: 17.5px;
                font-weight: 700;
                letter-spacing: -0.02em;
                color: #FFFFFF;
                line-height: 1.2;
            }

            .studio-brand-name span {
                color: var(--studio-mint);
            }

            .studio-center {
                display: flex;
                flex-direction: column;
                gap: 24px;
            }

            .studio-hero {
                display: flex;
                flex-direction: column;
                gap: 10px;
            }

            .studio-title {
                margin: 0;
                font-size: clamp(24px, 3.8vw, 36px);
                font-weight: 800;
                line-height: 1.18;
                letter-spacing: -0.03em;
                color: #FFFFFF;
            }

            .studio-title span {
                color: var(--studio-mint);
                display: block;
            }

            .studio-sub {
                margin: 0;
                font-size: 15px;
                line-height: 1.55;
                color: #94A3B8;
                max-width: 480px;
            }

            /* Classic Dual-View Stage (Desktop + Mobile) */
            .classic-showcase-stage {
                position: relative;
                padding-right: 24px;
                padding-bottom: 16px;
            }

            @media (min-width: 640px) {
                .classic-showcase-stage {
                    padding-right: 44px;
                    padding-bottom: 20px;
                }
            }

            .classic-preview-frame {
                border-radius: 16px;
                padding: 7px;
                background: rgba(255, 255, 255, 0.06);
                border: 1px solid rgba(255, 255, 255, 0.14);
                box-shadow: 0 28px 56px -18px rgba(0, 0, 0, 0.58);
            }

            .classic-preview-screen {
                border-radius: 10px;
                overflow: hidden;
                background: #FFFFFF;
                aspect-ratio: 16 / 9.8;
            }

            .classic-preview-screen img {
                width: 100%;
                height: 100%;
                object-fit: cover;
                object-position: left top;
                transform: scale(1.065);
                transform-origin: center center;
                display: block;
            }

            .classic-phone-frame {
                position: absolute;
                right: 0;
                bottom: 0;
                width: 96px;
                aspect-ratio: 9 / 18.5;
                background: #0B1220;
                border-radius: 20px;
                padding: 4px;
                border: 1.5px solid rgba(255, 255, 255, 0.24);
                box-shadow:
                    0 22px 44px -8px rgba(0, 0, 0, 0.7),
                    0 0 0 1px rgba(15, 23, 42, 0.6);
                z-index: 4;
            }

            @media (min-width: 640px) {
                .classic-phone-frame {
                    width: 138px;
                    border-radius: 26px;
                    padding: 6px;
                }
            }

            .classic-phone-notch {
                position: absolute;
                top: 7px;
                left: 50%;
                transform: translateX(-50%);
                width: 28px;
                height: 6px;
                border-radius: 999px;
                background: #090D16;
                z-index: 6;
            }

            @media (min-width: 640px) {
                .classic-phone-notch {
                    top: 9px;
                    width: 40px;
                    height: 9px;
                }
            }

            .classic-phone-screen {
                width: 100%;
                height: 100%;
                border-radius: 15px;
                overflow: hidden;
                background: #FFFFFF;
            }

            @media (min-width: 640px) {
                .classic-phone-screen {
                    border-radius: 20px;
                }
            }

            .classic-phone-screen img {
                width: 100%;
                height: 100%;
                object-fit: cover;
                object-position: top center;
                display: block;
            }

            /* Quiet Classic Footer */
            .studio-footer {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 12px 20px;
                padding-top: 18px;
                border-top: 1px solid rgba(255, 255, 255, 0.08);
                flex-wrap: wrap;
                font-size: 12.5px;
                color: #94A3B8;
            }

            .classic-highlights {
                display: flex;
                align-items: center;
                gap: 16px;
                flex-wrap: wrap;
            }

            .classic-highlight-item {
                display: inline-flex;
                align-items: center;
                gap: 6px;
                color: #CBD5E1;
                font-weight: 500;
            }

            .classic-highlight-item svg {
                width: 15px;
                height: 15px;
                color: var(--studio-mint);
                flex-shrink: 0;
            }

            /* ========================================================= */
            /* RIGHT PANEL — MOBILE-FIRST AUTH FORM & CARD               */
            /* ========================================================= */
            .mobile-brand-bar {
                display: flex;
                align-items: center;
                justify-content: space-between;
                width: 100%;
                max-width: 448px;
                margin-bottom: 16px;
            }

            @media (min-width: 1024px) {
                .mobile-brand-bar {
                    display: none;
                }
            }

            .mobile-brand-link {
                display: inline-flex;
                align-items: center;
                gap: 10px;
                text-decoration: none;
                color: var(--crm-ink);
                font-weight: 800;
                font-size: 16px;
                letter-spacing: -0.02em;
            }

            .mobile-brand-link span em {
                font-style: normal;
                color: var(--crm-primary);
            }

            .mobile-brand-badge {
                font-size: 11px;
                font-weight: 700;
                color: var(--crm-primary-hover);
                background: var(--crm-primary-soft);
                border: 1px solid var(--crm-primary-border);
                padding: 4px 10px;
                border-radius: 999px;
            }

            .auth-form-card {
                width: 100%;
                max-width: 448px;
                background: #FFFFFF;
                border: 1px solid var(--crm-border);
                border-radius: 24px;
                padding: 26px 20px;
                box-shadow: 0 24px 56px -14px rgba(15, 23, 42, 0.12);
                position: relative;
                overflow: hidden;
            }

            .auth-form-card::before {
                content: "";
                position: absolute;
                top: 0;
                left: 0;
                right: 0;
                height: 4px;
                background: linear-gradient(90deg, #10B981 0%, #047857 55%, #2563EB 100%);
            }

            @media (min-width: 640px) {
                .auth-form-card {
                    padding: 36px 36px;
                }
            }

            .auth-right-bottom {
                font-size: 12.5px;
                color: var(--crm-subtle);
                text-align: center;
                margin-top: 20px;
                display: flex;
                align-items: center;
                gap: 10px;
                flex-wrap: wrap;
                justify-content: center;
            }

            .auth-right-bottom a {
                color: var(--crm-muted);
                text-decoration: none;
                font-weight: 600;
            }

            .auth-right-bottom a:hover {
                color: var(--crm-primary);
            }

            /* ========================================================= */
            /* SHARED AUTH FORM COMPONENTS                               */
            /* ========================================================= */
            .auth-mode-tabs {
                display: grid;
                grid-template-columns: 1fr 1fr;
                gap: 4px;
                padding: 4px;
                background: #F1F5F9;
                border-radius: 12px;
                margin-bottom: 22px;
            }

            .auth-mode-tab {
                display: flex;
                align-items: center;
                justify-content: center;
                height: 36px;
                border-radius: 9px;
                font-size: 13.5px;
                font-weight: 700;
                text-decoration: none;
                color: var(--crm-muted);
                transition: background-color 0.18s ease, color 0.18s ease, box-shadow 0.18s ease;
            }

            .auth-mode-tab:hover {
                color: var(--crm-ink);
            }

            .auth-mode-tab--active {
                background: #FFFFFF;
                color: var(--crm-ink);
                box-shadow: 0 2px 6px rgba(15, 23, 42, 0.08);
            }

            .auth-mode-tab:focus-visible {
                outline: 2px solid var(--crm-ring);
                outline-offset: 2px;
            }

            .auth-card-header {
                margin-bottom: 22px;
            }

            .auth-card-title-row {
                display: flex;
                align-items: center;
                gap: 11px;
                margin-bottom: 6px;
            }

            .auth-card-badge {
                width: 34px;
                height: 34px;
                border-radius: 10px;
                background: var(--crm-primary-soft);
                border: 1px solid var(--crm-primary-border);
                color: var(--crm-primary);
                display: flex;
                align-items: center;
                justify-content: center;
                flex-shrink: 0;
            }

            .auth-card-badge svg {
                width: 18px;
                height: 18px;
            }

            .auth-heading {
                font-size: 23px;
                font-weight: 800;
                color: var(--crm-ink);
                letter-spacing: -0.025em;
                margin: 0;
                line-height: 1.2;
            }

            .auth-subheading {
                font-size: 14px;
                color: var(--crm-muted);
                margin: 0;
                line-height: 1.5;
            }

            .auth-group {
                margin-bottom: 16px;
            }

            .auth-label {
                display: block;
                font-size: 13px;
                font-weight: 600;
                color: var(--crm-ink-secondary);
                margin-bottom: 6px;
            }

            .auth-input-box {
                position: relative;
                display: flex;
                align-items: center;
            }

            .auth-icon {
                position: absolute;
                left: 14px;
                pointer-events: none;
                color: #64748B;
                transition: color 0.2s ease;
                display: flex;
                align-items: center;
                justify-content: center;
            }

            .auth-icon svg {
                width: 18px;
                height: 18px;
            }

            .auth-input-box:focus-within .auth-icon {
                color: var(--crm-primary);
            }

            .auth-field {
                width: 100%;
                height: 48px;
                padding: 0 14px 0 42px;
                font-size: 16px;
                font-weight: 500;
                color: var(--crm-ink);
                background: var(--crm-surface-soft);
                border: 1.5px solid var(--crm-border);
                border-radius: 12px;
                outline: none;
                transition: border-color 0.2s ease, box-shadow 0.2s ease, background-color 0.2s ease;
            }

            @media (min-width: 640px) {
                .auth-field {
                    height: 46px;
                    font-size: 14.5px;
                }
            }

            .auth-field::placeholder {
                color: #94A3B8;
                font-weight: 400;
            }

            .auth-field:hover {
                border-color: var(--crm-border-strong);
            }

            .auth-field:focus {
                background: #FFFFFF;
                border-color: var(--crm-ring);
                box-shadow: 0 0 0 3.5px rgba(5, 150, 105, 0.14);
            }

            .auth-field:focus-visible {
                outline: 2px solid var(--crm-ring);
                outline-offset: 1px;
            }

            .auth-eye-toggle {
                position: absolute;
                right: 8px;
                background: transparent;
                border: none;
                min-width: 36px;
                min-height: 36px;
                padding: 8px;
                cursor: pointer;
                color: #64748B;
                display: flex;
                align-items: center;
                justify-content: center;
                border-radius: 9px;
                transition: color 0.15s ease, background-color 0.15s ease;
            }

            .auth-eye-toggle:hover {
                color: var(--crm-ink);
                background-color: #E2E8F0;
            }

            .auth-eye-toggle:focus-visible {
                outline: 2px solid var(--crm-ring);
                outline-offset: 1px;
            }

            .auth-eye-toggle svg {
                width: 18px;
                height: 18px;
            }

            .auth-meta-row {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 12px;
                margin: 16px 0 22px;
                flex-wrap: wrap;
            }

            .auth-remember-wrap {
                display: inline-flex;
                align-items: center;
                gap: 8px;
                cursor: pointer;
                user-select: none;
                min-height: 28px;
            }

            .auth-checkbox {
                width: 18px;
                height: 18px;
                border-radius: 5px;
                border: 1.5px solid var(--crm-border-strong);
                cursor: pointer;
                accent-color: var(--crm-primary);
            }

            .auth-checkbox:focus-visible {
                outline: 2px solid var(--crm-ring);
                outline-offset: 2px;
            }

            .auth-remember-text {
                font-size: 13.5px;
                font-weight: 500;
                color: var(--crm-muted);
            }

            .auth-link {
                font-size: 13.5px;
                font-weight: 600;
                color: var(--crm-primary);
                text-decoration: none;
                cursor: pointer;
                border-radius: 4px;
            }

            .auth-link:hover {
                color: var(--crm-primary-hover);
                text-decoration: underline;
            }

            .auth-link:focus-visible {
                outline: 2px solid var(--crm-ring);
                outline-offset: 2px;
            }

            .auth-submit-btn {
                width: 100%;
                height: 48px;
                border: none;
                border-radius: 12px;
                background: linear-gradient(135deg, #059669 0%, #047857 100%);
                color: #FFFFFF;
                font-size: 15px;
                font-weight: 700;
                letter-spacing: -0.01em;
                cursor: pointer;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                gap: 8px;
                white-space: nowrap;
                box-shadow: 0 10px 22px -6px rgba(4, 120, 87, 0.45);
                transition: transform 0.15s ease, box-shadow 0.2s ease, background 0.2s ease;
            }

            .auth-submit-btn:hover {
                background: linear-gradient(135deg, #047857 0%, #065F46 100%);
                box-shadow: 0 14px 26px -6px rgba(4, 120, 87, 0.5);
                transform: translateY(-1px);
            }

            .auth-submit-btn:active { transform: translateY(0); }
            .auth-submit-btn:focus-visible {
                outline: 2px solid var(--crm-ring);
                outline-offset: 2px;
            }

            .auth-submit-btn:disabled,
            .auth-submit-btn[disabled] {
                opacity: 0.72;
                cursor: not-allowed;
                transform: none !important;
            }

            .auth-secondary-btn {
                width: 100%;
                height: 46px;
                border: 1.5px solid var(--crm-border);
                border-radius: 12px;
                background: #FFFFFF;
                color: var(--crm-ink-secondary);
                font-size: 14px;
                font-weight: 600;
                cursor: pointer;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                gap: 8px;
                transition: background-color 0.15s ease, border-color 0.15s ease;
            }

            .auth-secondary-btn:hover {
                background: var(--crm-surface-soft);
                border-color: var(--crm-border-strong);
            }

            .auth-secondary-btn:focus-visible {
                outline: 2px solid var(--crm-ring);
                outline-offset: 2px;
            }

            .auth-btn-arrow { transition: transform 0.2s ease; }
            .auth-submit-btn:hover .auth-btn-arrow { transform: translateX(3px); }

            [wire\:loading] { display: none; }

            .auth-back-link-wrap {
                margin-top: 18px;
                text-align: center;
            }

            .auth-back-link {
                display: inline-flex;
                align-items: center;
                gap: 6px;
                font-size: 13.5px;
                font-weight: 600;
                color: var(--crm-muted);
                text-decoration: none;
                cursor: pointer;
                border-radius: 6px;
                padding: 4px 6px;
            }

            .auth-back-link span {
                color: var(--crm-primary);
                font-weight: 700;
            }

            .auth-back-link:hover span {
                color: var(--crm-primary-hover);
                text-decoration: underline;
            }

            .auth-back-link:focus-visible {
                outline: 2px solid var(--crm-ring);
                outline-offset: 2px;
            }

            .auth-status-alert {
                display: flex;
                align-items: flex-start;
                gap: 10px;
                padding: 12px 14px;
                background: var(--crm-primary-soft);
                border: 1px solid var(--crm-primary-border);
                border-radius: 12px;
                color: #065F46;
                font-size: 13.5px;
                line-height: 1.45;
                margin-bottom: 18px;
            }

            .auth-status-alert svg {
                width: 18px;
                height: 18px;
                color: var(--crm-primary);
                flex-shrink: 0;
                margin-top: 1px;
            }

            .auth-info-box {
                padding: 14px 16px;
                background: var(--crm-surface-soft);
                border: 1px solid var(--crm-border);
                border-radius: 12px;
                color: var(--crm-muted);
                font-size: 13.5px;
                line-height: 1.55;
                margin-bottom: 20px;
            }

            .auth-legal-text {
                font-size: 12.5px;
                color: var(--crm-subtle);
                text-align: center;
                margin-top: 18px;
                padding-top: 16px;
                border-top: 1px solid #F1F5F9;
                line-height: 1.5;
            }

            .auth-legal-text a {
                color: var(--crm-primary);
                font-weight: 600;
                text-decoration: none;
            }

            .auth-legal-text a:hover {
                color: var(--crm-primary-hover);
                text-decoration: underline;
            }

            .auth-legal-text a:focus-visible {
                outline: 2px solid var(--crm-ring);
                outline-offset: 2px;
                border-radius: 3px;
            }

            .spin-icon { animation: spin 0.9s linear infinite; }
            @keyframes spin {
                from { transform: rotate(0deg); }
                to { transform: rotate(360deg); }
            }

            @media (prefers-reduced-motion: reduce) {
                .pulse-dot, .spin-icon { animation: none !important; }
                .bento-tile, .auth-submit-btn { transition: none !important; transform: none !important; }
            }
        </style>
    </head>
    <body>

        <div class="auth-root">

            {{-- LEFT PANEL: Classic Minimal Dark Studio --}}
            <aside class="auth-left" aria-label="Platform overview">
                <div class="studio-inner">

                    <div class="studio-topbar">
                        <a href="{{ url('/') }}" class="studio-brand">
                            <div class="studio-brand-mark" aria-hidden="true">
                                <svg viewBox="0 0 24 24"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51a12.8 12.8 0 0 0-.57-.01c-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 0 1-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 0 1-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 0 1 2.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0 0 12.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 0 0 5.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 0 0-3.48-8.413Z"/></svg>
                            </div>
                            <div class="studio-brand-name">Pulse<span>Desk</span></div>
                        </a>
                    </div>

                    <div class="studio-center">
                        <div class="studio-hero">
                            <h1 class="studio-title">
                                All your customer chats.
                                <span>One calm workspace.</span>
                            </h1>
                            <p class="studio-sub">
                                Manage team conversations, leads, and automated replies on desktop and mobile.
                            </p>
                        </div>

                        <div class="classic-showcase-stage">
                            <div class="classic-preview-frame">
                                <div class="classic-preview-screen">
                                    <img src="{{ asset('images/crm_pc_screen.png') }}" alt="PulseDesk desktop workspace preview" />
                                </div>
                            </div>
                            <div class="classic-phone-frame">
                                <div class="classic-phone-notch" aria-hidden="true"></div>
                                <div class="classic-phone-screen">
                                    <img src="{{ asset('images/crm_mobile_screen.jpg') }}" alt="PulseDesk mobile view preview" />
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="studio-footer">
                        <div class="classic-highlights">
                            <span class="classic-highlight-item">
                                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                Shared Inbox
                            </span>
                            <span class="classic-highlight-item">
                                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                Smart Replies
                            </span>
                            <span class="classic-highlight-item">
                                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                256-Bit Encrypted
                            </span>
                        </div>
                        <span>Trusted by 5,000+ teams</span>
                    </div>

                </div>
            </aside>

            {{-- RIGHT PANEL: Mobile-First Auth Card --}}
            <div class="auth-right">
                <div class="mobile-brand-bar">
                    <a href="{{ url('/') }}" class="mobile-brand-link">
                        <span class="studio-brand-mark" style="width:36px; height:36px; border-radius:10px;" aria-hidden="true">
                            <svg style="width:19px; height:19px;" viewBox="0 0 24 24"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51a12.8 12.8 0 0 0-.57-.01c-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 0 1-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 0 1-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 0 1 2.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0 0 12.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 0 0 5.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 0 0-3.48-8.413Z"/></svg>
                        </span>
                        <span>Pulse<em>Desk</em></span>
                    </a>
                    <span class="mobile-brand-badge">Secure Portal</span>
                </div>

                <main class="auth-form-card">
                    {{ $slot }}
                </main>

                <footer class="auth-right-bottom">
                    <span>&copy; {{ date('Y') }} PulseDesk</span>
                    <span aria-hidden="true">&bull;</span>
                    <a href="{{ route('privacy-policy') }}">Privacy Policy</a>
                    <span aria-hidden="true">&bull;</span>
                    <a href="{{ route('terms-of-service') }}">Terms of Service</a>
                </footer>
            </div>

        </div>

        <x-toast-container />
    </body>
</html>
