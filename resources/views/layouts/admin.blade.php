<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-bs-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ $title ?? 'Super Admin Control Center' }} — SocialHubPost Platform</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">

    @vite(['resources/css/app.scss', 'resources/js/app.js'])
    @livewireStyles

    <style>
        :root {
            --finora-bg: #f6f8f7;
            --finora-surface: #ffffff;
            --finora-surface-alt: #f8faf9;
            --finora-border: #e5ece8;
            --finora-border-strong: #d5dfd9;
            --finora-ink: #0f172a;
            --finora-ink-soft: #334155;
            --finora-muted: #64748b;
            --finora-emerald: #064e3b;
            --finora-emerald-mid: #047857;
            --finora-emerald-soft: #ecfdf5;
            --finora-mint: #eef6df;
            --finora-mint-border: #dcebc6;
            --finora-lime-active: #eef6d6;
            --finora-cta: #d9f94b;
            --finora-cta-hover: #cdf238;
            --sidebar-width: 260px;
        }

        body.admin-body {
            background-color: var(--finora-bg);
            background-image: none;
            color: var(--finora-ink);
            font-family: 'Plus Jakarta Sans', 'Inter', system-ui, -apple-system, sans-serif;
            min-block-size: 100vh;
            min-block-size: 100dvh;
            -webkit-font-smoothing: antialiased;
        }

        .tabular-nums {
            font-variant-numeric: tabular-nums;
        }

        .mono {
            font-family: 'JetBrains Mono', monospace;
        }

        .admin-shell {
            display: flex;
            min-block-size: 100vh;
            min-block-size: 100dvh;
        }

        /* Crisp White Finora Sidebar */
        .admin-sidebar {
            inline-size: var(--sidebar-width);
            background: var(--finora-surface);
            border-inline-end: 1px solid var(--finora-border);
            display: flex;
            flex-direction: column;
            position: fixed;
            inset-block: 0;
            inset-inline-start: 0;
            z-index: 1055;
            padding: 1.25rem 1rem max(1.15rem, env(safe-area-inset-bottom, 0px));
            overflow-y: auto;
            overscroll-behavior: contain;
            transition: inline-size 0.24s ease, transform 0.28s cubic-bezier(0.4, 0, 0.2, 1), visibility 0.28s;
        }

        .admin-shell.is-collapsed .admin-sidebar {
            inline-size: 84px;
            padding-inline: 0.75rem;
        }

        .admin-shell.is-collapsed .admin-sidebar .hide-when-collapsed {
            display: none !important;
        }

        .admin-shell.is-collapsed .admin-sidebar .admin-nav-item {
            justify-content: center;
            padding-inline: 0.5rem;
        }

        .admin-shell.is-collapsed .admin-main {
            margin-inline-start: 84px;
        }

        .admin-backdrop {
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.36);
            backdrop-filter: blur(3px);
            z-index: 1050;
            display: none;
        }

        .admin-backdrop.show {
            display: block;
        }

        .admin-brand {
            padding: 0.25rem 0.35rem 1.15rem;
            margin-block-end: 0.75rem;
            border-block-end: 1px solid var(--finora-border);
        }

        .admin-brand-mark {
            inline-size: 36px;
            block-size: 36px;
            border-radius: 11px;
            background: linear-gradient(135deg, var(--finora-emerald), var(--finora-emerald-mid));
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: var(--finora-cta);
            font-size: 1.05rem;
            flex-shrink: 0;
            box-shadow: 0 4px 12px rgba(6, 78, 59, 0.2);
        }

        .sidebar-collapse-btn {
            inline-size: 28px;
            block-size: 28px;
            border-radius: 8px;
            border: 1px solid var(--finora-border);
            background: var(--finora-surface-alt);
            color: var(--finora-muted);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: all 0.15s ease;
        }

        .sidebar-collapse-btn:hover {
            color: var(--finora-ink);
            background: var(--finora-lime-active);
            border-color: var(--finora-mint-border);
        }

        .admin-nav-section-label {
            font-size: 0.68rem;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: #94a3b8;
            padding: 0.35rem 0.75rem;
            margin-block-start: 0.75rem;
            margin-block-end: 0.25rem;
        }

        .admin-nav-item {
            display: flex;
            align-items: center;
            gap: 0.72rem;
            padding: 0.62rem 0.85rem;
            border-radius: 11px;
            color: var(--finora-muted);
            font-weight: 500;
            font-size: 0.87rem;
            text-decoration: none;
            transition: background-color 0.18s ease, color 0.18s ease, box-shadow 0.18s ease;
            cursor: pointer;
            border: 1px solid transparent;
            margin-block-end: 0.2rem;
            background: transparent;
            inline-size: 100%;
            text-align: start;
        }

        .admin-nav-item i {
            font-size: 1rem;
            color: #64748b;
            transition: color 0.18s ease;
            flex-shrink: 0;
        }

        .admin-nav-item:hover {
            color: var(--finora-ink);
            background: #f3f7f4;
        }

        .admin-nav-item.active {
            color: var(--finora-ink);
            background: var(--finora-lime-active);
            border-color: #dcebc2;
            font-weight: 700;
        }

        .admin-nav-item.active i {
            color: var(--finora-emerald);
        }

        /* Sidebar Bottom Dark Emerald Health Card */
        .sidebar-emerald-card {
            background: radial-gradient(circle at 95% 10%, rgba(217, 249, 75, 0.18), transparent 45%),
                        linear-gradient(160deg, #064e3b 0%, #033a2c 100%);
            border-radius: 16px;
            padding: 1rem;
            color: #ffffff;
            margin-block-start: 1rem;
            box-shadow: 0 12px 24px rgba(6, 78, 59, 0.18);
        }

        .sidebar-emerald-btn {
            background: #ffffff;
            color: var(--finora-ink);
            border: none;
            border-radius: 10px;
            font-weight: 700;
            font-size: 0.8rem;
            padding: 0.5rem 0.75rem;
            inline-size: 100%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.4rem;
            transition: background-color 0.18s ease, transform 0.15s ease;
        }

        .sidebar-emerald-btn:hover {
            background: var(--finora-cta);
            color: var(--finora-ink);
            transform: translateY(-1px);
        }

        /* Main Area & Sticky White Topbar */
        .admin-main {
            flex: 1;
            margin-inline-start: var(--sidebar-width);
            display: flex;
            flex-direction: column;
            min-inline-size: 0;
            transition: margin-inline-start 0.24s ease;
        }

        .admin-topbar {
            min-block-size: 68px;
            background: var(--finora-surface);
            border-block-end: 1px solid var(--finora-border);
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 0.65rem 1rem;
            padding: 0.65rem 1.75rem;
            position: sticky;
            inset-block-start: 0;
            z-index: 1030;
        }

        .topbar-search-pill {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            background: var(--finora-surface-alt);
            border: 1px solid var(--finora-border);
            border-radius: 12px;
            padding: 0.38rem 0.65rem 0.38rem 0.85rem;
            inline-size: min(340px, 100%);
            transition: border-color 0.18s ease, box-shadow 0.18s ease;
        }

        .topbar-search-pill:focus-within {
            background: #ffffff;
            border-color: var(--finora-emerald-mid);
            box-shadow: 0 0 0 3px rgba(6, 78, 59, 0.08);
        }

        .topbar-search-pill input {
            border: none;
            background: transparent;
            outline: none;
            font-size: 0.84rem;
            color: var(--finora-ink);
            inline-size: 100%;
            min-inline-size: 0;
        }

        .topbar-search-pill input::placeholder {
            color: #94a3b8;
        }

        .kbd-badge {
            font-size: 0.68rem;
            font-weight: 700;
            color: var(--finora-muted);
            background: #ffffff;
            border: 1px solid var(--finora-border);
            border-radius: 6px;
            padding: 0.12rem 0.42rem;
            white-space: nowrap;
        }

        .topbar-icon-btn {
            inline-size: 38px;
            block-size: 38px;
            border-radius: 11px;
            border: 1px solid var(--finora-border);
            background: var(--finora-surface);
            color: var(--finora-ink-soft);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            position: relative;
            transition: all 0.16s ease;
        }

        .topbar-icon-btn:hover {
            background: var(--finora-lime-active);
            border-color: var(--finora-mint-border);
            color: var(--finora-emerald);
        }

        .admin-content {
            padding: 1.5rem 1.75rem 2.25rem;
            flex: 1;
            min-inline-size: 0;
        }

        /* Shared Finora Bento Cards & Components */
        .finora-card {
            background: var(--finora-surface);
            border: 1px solid var(--finora-border);
            border-radius: 18px;
            box-shadow: 0 2px 10px rgba(15, 23, 42, 0.025);
        }

        .finora-kpi-hero {
            background: var(--finora-mint);
            border: 1px solid var(--finora-mint-border);
            border-radius: 18px;
            padding: 1.25rem;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            block-size: 100%;
        }

        .finora-kpi-card {
            background: var(--finora-surface);
            border: 1px solid var(--finora-border);
            border-radius: 18px;
            padding: 1.25rem;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            block-size: 100%;
            transition: transform 0.18s ease, border-color 0.18s ease, box-shadow 0.18s ease;
        }

        .finora-kpi-card:hover {
            transform: translateY(-2px);
            border-color: var(--finora-mint-border);
            box-shadow: 0 8px 20px rgba(15, 23, 42, 0.045);
        }

        .finora-icon-badge {
            inline-size: 36px;
            block-size: 36px;
            border-radius: 10px;
            background: #f1f6f3;
            color: var(--finora-emerald);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1rem;
            flex-shrink: 0;
        }

        .finora-icon-badge.hero {
            background: rgba(255, 255, 255, 0.85);
            color: var(--finora-emerald);
        }

        .finora-corner-btn {
            inline-size: 32px;
            block-size: 32px;
            border-radius: 9px;
            border: 1px solid var(--finora-border);
            background: var(--finora-surface-alt);
            color: var(--finora-ink-soft);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: all 0.15s ease;
        }

        .finora-corner-btn:hover {
            background: var(--finora-lime-active);
            border-color: var(--finora-mint-border);
            color: var(--finora-emerald);
        }

        .btn-finora-lime {
            background: var(--finora-cta);
            color: var(--finora-ink);
            border: 1px solid #c5e834;
            font-weight: 700;
            border-radius: 999px;
            transition: background-color 0.16s ease, transform 0.15s ease;
        }

        .btn-finora-lime:hover {
            background: var(--finora-cta-hover);
            color: var(--finora-ink);
            transform: translateY(-1px);
        }

        .btn-finora-white {
            background: #ffffff;
            color: var(--finora-ink);
            border: 1px solid var(--finora-border-strong);
            font-weight: 600;
            border-radius: 999px;
            transition: all 0.16s ease;
        }

        .btn-finora-white:hover {
            background: var(--finora-surface-alt);
            border-color: #cbd5e1;
            color: var(--finora-ink);
        }

        .btn-finora-emerald {
            background: var(--finora-emerald);
            color: #ffffff;
            border: 1px solid var(--finora-emerald);
            font-weight: 600;
            border-radius: 999px;
        }

        .btn-finora-emerald:hover {
            background: var(--finora-emerald-mid);
            color: #ffffff;
        }

        /* Status Pills */
        .pill-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
            padding: 0.25rem 0.65rem;
            border-radius: 999px;
            font-size: 0.72rem;
            font-weight: 700;
            white-space: nowrap;
        }

        .pill-success { background: #dcfce7; color: #15803d; }
        .pill-warning { background: #fef3c7; color: #b45309; }
        .pill-danger  { background: #fee2e2; color: #b91c1c; }
        .pill-info    { background: #e0f2fe; color: #0369a1; }
        .pill-neutral { background: #f1f5f9; color: #475569; }

        /* Overview Emerald Vertical Bar Chart */
        .finora-chart-stage {
            position: relative;
            block-size: 245px;
            display: flex;
            align-items: flex-end;
            gap: clamp(0.25rem, 1.2vw, 0.7rem);
            padding-block-start: 1.75rem;
            padding-inline: 0.25rem;
            border-block-end: 1px solid var(--finora-border);
            background-image: repeating-linear-gradient(
                to bottom,
                transparent,
                transparent 48px,
                #eff4f1 48px,
                #eff4f1 49px
            );
        }

        .finora-bar-col {
            flex: 1;
            min-inline-size: 0;
            block-size: 100%;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: flex-end;
            position: relative;
        }

        .finora-bar-pill {
            inline-size: clamp(12px, 56%, 38px);
            background: linear-gradient(180deg, #065f46 0%, #047857 60%, #0d9488 100%);
            border-radius: 10px 10px 4px 4px;
            position: relative;
            transition: transform 0.2s ease, filter 0.2s ease;
            cursor: pointer;
        }

        .finora-bar-pill.is-empty {
            background: #e2ebe6;
        }

        .finora-bar-col:hover .finora-bar-pill,
        .finora-bar-col:focus-within .finora-bar-pill {
            filter: brightness(1.08);
            transform: scaleY(1.03);
            transform-origin: bottom;
        }

        .finora-bar-tooltip {
            position: absolute;
            inset-block-end: calc(100% + 10px);
            inset-inline-start: 50%;
            transform: translateX(-50%) translateY(4px);
            background: #ffffff;
            color: var(--finora-ink);
            border: 1px solid var(--finora-border);
            border-radius: 12px;
            padding: 0.45rem 0.65rem;
            box-shadow: 0 10px 24px rgba(15, 23, 42, 0.12);
            font-size: 0.72rem;
            white-space: nowrap;
            max-inline-size: min(210px, 75dvw);
            opacity: 0;
            pointer-events: none;
            transition: opacity 0.16s ease, transform 0.16s ease;
            z-index: 20;
        }

        .finora-bar-col:first-child .finora-bar-tooltip {
            inset-inline-start: 0;
            transform: translateY(4px);
        }

        .finora-bar-col:last-child .finora-bar-tooltip {
            inset-inline-start: auto;
            inset-inline-end: 0;
            transform: translateY(4px);
        }

        .finora-bar-col:hover .finora-bar-tooltip,
        .finora-bar-col:focus-within .finora-bar-tooltip {
            opacity: 1;
            transform: translateX(-50%) translateY(0);
        }

        .finora-bar-col:first-child:hover .finora-bar-tooltip,
        .finora-bar-col:first-child:focus-within .finora-bar-tooltip,
        .finora-bar-col:last-child:hover .finora-bar-tooltip,
        .finora-bar-col:last-child:focus-within .finora-bar-tooltip {
            transform: translateY(0);
        }

        /* Table refinements on light surface */
        .finora-table thead th {
            background: #f8faf9;
            color: #64748b;
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            border-block-end: 1px solid var(--finora-border);
            padding-block: 0.85rem;
        }

        .finora-table tbody tr {
            border-block-end: 1px solid #f1f5f9;
        }

        .finora-table tbody tr:hover {
            background-color: #fafdfb;
        }

        .finora-card .table-stack-mobile tbody tr {
            background: #ffffff !important;
            border-color: var(--finora-border) !important;
        }

        .finora-card .table-stack-mobile tbody td {
            border-bottom-color: #f1f5f9 !important;
        }

        /* Quick Tab Pill Bar */
        .finora-tab-strip {
            display: flex;
            flex-wrap: wrap;
            gap: 0.4rem;
            background: #ffffff;
            border: 1px solid var(--finora-border);
            border-radius: 14px;
            padding: 0.35rem;
            max-inline-size: 100%;
        }

        @media (max-width: 767.98px) {
            .finora-tab-strip {
                flex-wrap: nowrap;
                overflow-x: auto;
                scrollbar-width: none;
                -webkit-overflow-scrolling: touch;
            }
            .finora-tab-strip::-webkit-scrollbar {
                display: none;
            }
            .finora-tab-btn {
                flex: 0 0 auto;
                white-space: nowrap;
            }
        }

        .finora-tab-btn {
            border: none;
            background: transparent;
            color: var(--finora-muted);
            font-size: 0.8rem;
            font-weight: 600;
            padding: 0.42rem 0.85rem;
            border-radius: 10px;
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            transition: all 0.15s ease;
        }

        .finora-tab-btn:hover {
            color: var(--finora-ink);
            background: #f4f7f5;
        }

        .finora-tab-btn.active {
            background: var(--finora-lime-active);
            color: var(--finora-ink);
            font-weight: 700;
        }

        .pulse-live {
            display: inline-block;
            inline-size: 8px;
            block-size: 8px;
            border-radius: 50%;
            background: var(--finora-cta);
            box-shadow: 0 0 8px rgba(217, 249, 75, 0.8);
            animation: pulse-dot 2s infinite;
        }

        @keyframes pulse-dot {
            0% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(217, 249, 75, 0.7); }
            70% { transform: scale(1); box-shadow: 0 0 0 6px rgba(217, 249, 75, 0); }
            100% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(217, 249, 75, 0); }
        }

        @media (max-width: 991.98px) {
            .admin-sidebar {
                inline-size: min(272px, 85dvw) !important;
                block-size: 100svh;
                transform: translateX(-105%);
                visibility: hidden;
            }
            .admin-sidebar.show {
                transform: translateX(0);
                visibility: visible;
            }
            .admin-shell.is-collapsed .admin-main,
            .admin-main {
                margin-inline-start: 0;
            }
            .admin-topbar {
                padding: 0.55rem 1rem;
            }
            .admin-content {
                padding: 1rem 1rem 1.75rem;
            }
        }
    </style>
</head>
<body class="admin-body">
    <div class="admin-shell" id="adminShell">
        <!-- Left Sidebar (Finora Crisp White Shell) -->
        <aside class="admin-sidebar" id="adminSidebar" aria-label="Super Admin navigation">
            <div class="admin-brand d-flex align-items-center justify-content-between gap-2">
                <a href="{{ route('admin.dashboard') }}" class="d-flex align-items-center gap-2 text-decoration-none min-w-0">
                    <div class="admin-brand-mark">
                        <i class="bi bi-layers-half"></i>
                    </div>
                    <div class="hide-when-collapsed min-w-0">
                        <div class="fw-bold text-dark fs-6 lh-1 text-truncate">SocialHubPost</div>
                        <div class="small fw-semibold mt-1" style="font-size: 0.68rem; color: var(--finora-emerald); letter-spacing: 0.06em;">MASTER ADMIN</div>
                    </div>
                </a>
                <button type="button" class="sidebar-collapse-btn d-none d-lg-inline-flex" id="desktopSidebarToggle" onclick="toggleDesktopSidebar()" aria-label="Toggle compact sidebar" title="Collapse / Expand sidebar">
                    <i class="bi bi-chevron-double-left" id="collapseChevronIcon"></i>
                </button>
                <button class="btn-close d-lg-none" type="button" onclick="toggleAdminSidebar(false)" aria-label="Close admin sidebar"></button>
            </div>

            <nav class="flex-grow-1" aria-label="Admin menu sections">
                <div class="admin-nav-section-label hide-when-collapsed">Main Menu</div>

                <button type="button" data-admin-tab="overview" class="admin-nav-item active" onclick="switchAdminTab('overview')">
                    <i class="bi bi-grid-1x2-fill"></i>
                    <span class="hide-when-collapsed">Dashboard</span>
                </button>

                <button type="button" data-admin-tab="users" class="admin-nav-item" onclick="switchAdminTab('users')">
                    <i class="bi bi-people-fill"></i>
                    <span class="hide-when-collapsed">Users &amp; Admins</span>
                </button>

                <button type="button" data-admin-tab="workspaces" class="admin-nav-item" onclick="switchAdminTab('workspaces')">
                    <i class="bi bi-buildings-fill"></i>
                    <span class="hide-when-collapsed">Workspaces</span>
                </button>

                <button type="button" data-admin-tab="social_profiles" class="admin-nav-item" onclick="switchAdminTab('social_profiles')">
                    <i class="bi bi-share-fill"></i>
                    <span class="hide-when-collapsed">Social Channels</span>
                </button>

                <button type="button" data-admin-tab="posts" class="admin-nav-item" onclick="switchAdminTab('posts')">
                    <i class="bi bi-send-check-fill"></i>
                    <span class="hide-when-collapsed">Publishing Queue</span>
                </button>

                <div class="admin-nav-section-label hide-when-collapsed">Manage</div>

                <button type="button" data-admin-tab="diagnostics" class="admin-nav-item" onclick="switchAdminTab('diagnostics')">
                    <i class="bi bi-cpu-fill"></i>
                    <span class="hide-when-collapsed">Diagnostics &amp; Logs</span>
                </button>

                <button type="button" class="admin-nav-item" onclick="Livewire.dispatch('trigger-cron')">
                    <i class="bi bi-clock-history"></i>
                    <span class="hide-when-collapsed">Run Scheduler</span>
                </button>

                <button type="button" class="admin-nav-item" onclick="Livewire.dispatch('clear-cache')">
                    <i class="bi bi-lightning-charge"></i>
                    <span class="hide-when-collapsed">Flush Caches</span>
                </button>

                <div class="admin-nav-section-label hide-when-collapsed">Support</div>

                <a href="{{ route('dashboard') }}" class="admin-nav-item">
                    <i class="bi bi-arrow-left-circle"></i>
                    <span class="hide-when-collapsed">Exit to Agency</span>
                </a>
            </nav>

            <!-- Bottom Emerald Operations Card (Finora Signature) -->
            <div class="sidebar-emerald-card hide-when-collapsed">
                <div class="d-flex align-items-center justify-content-between mb-1">
                    <span class="fw-bold" style="font-size: 0.88rem;">Platform Engine</span>
                    <span class="d-inline-flex align-items-center gap-1 fw-bold" style="font-size: 0.68rem; color: var(--finora-cta);">
                        <span class="pulse-live"></span> LIVE
                    </span>
                </div>
                <p class="mb-3 opacity-75" style="font-size: 0.72rem; line-height: 1.45;">
                    PHP {{ PHP_VERSION }} · Laravel {{ app()->version() }}. Sync metrics &amp; inspect background jobs.
                </p>
                <button type="button" class="sidebar-emerald-btn" onclick="Livewire.dispatch('sync-all-analytics')">
                    <i class="bi bi-arrow-repeat"></i>
                    <span>Sync All Analytics</span>
                </button>
            </div>
        </aside>

        <!-- Mobile Backdrop -->
        <div class="admin-backdrop d-lg-none" id="adminBackdrop" onclick="toggleAdminSidebar(false)"></div>

        <!-- Main Viewport -->
        <div class="admin-main">
            <!-- Top Header Bar -->
            <header class="admin-topbar">
                <div class="d-flex align-items-center gap-2 gap-sm-3 flex-grow-1 min-w-0">
                    <button class="btn btn-light border d-lg-none px-2 py-1 rounded-3" type="button" onclick="toggleAdminSidebar(true)" aria-label="Open admin menu">
                        <i class="bi bi-list fs-5 text-dark"></i>
                    </button>

                    <div class="topbar-search-pill">
                        <i class="bi bi-search text-muted" style="font-size: 0.85rem;"></i>
                        <input type="search" id="adminGlobalSearchInput" placeholder="Search users, workspaces, posts..." aria-label="Search platform resources">
                        <span class="kbd-badge d-none d-sm-inline">⌘ K</span>
                    </div>
                </div>

                <div class="d-flex align-items-center gap-2 flex-shrink-0">
                    <button type="button" onclick="Livewire.dispatch('trigger-cron')" class="topbar-icon-btn" title="Trigger Background Scheduler" aria-label="Run cron scheduler">
                        <i class="bi bi-clock-history"></i>
                    </button>

                    <button type="button" onclick="Livewire.dispatch('clear-cache')" class="topbar-icon-btn" title="Flush System Cache" aria-label="Flush system caches">
                        <i class="bi bi-lightning-charge"></i>
                    </button>

                    <button type="button" onclick="switchAdminTab('posts')" class="topbar-icon-btn" title="Inspect Publishing Queue" aria-label="Inspect publishing queue">
                        <i class="bi bi-bell"></i>
                    </button>

                    <button type="button" onclick="switchAdminTab('diagnostics')" class="topbar-icon-btn d-none d-sm-inline-flex" title="System Diagnostics" aria-label="System diagnostics">
                        <i class="bi bi-gear"></i>
                    </button>

                    <!-- Super Admin Profile Dropdown -->
                    <div class="dropdown ms-1">
                        <button class="btn btn-light border d-flex align-items-center gap-2 rounded-pill px-2 px-sm-3 py-1 bg-white" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <div class="rounded-circle text-white d-flex align-items-center justify-content-center flex-shrink-0" style="width: 30px; height: 30px; background: var(--finora-emerald); font-size: 0.8rem; font-weight: 700;">
                                {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
                            </div>
                            <div class="text-start d-none d-sm-block lh-1">
                                <div class="fw-bold text-dark" style="font-size: 0.78rem;">{{ auth()->user()->name }}</div>
                                <div class="text-muted" style="font-size: 0.67rem;">Super Admin</div>
                            </div>
                            <i class="bi bi-chevron-down text-muted small d-none d-sm-inline"></i>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm border p-2" style="min-width: 225px; border-radius: 14px; border-color: var(--finora-border) !important;">
                            <li class="px-3 py-2 border-bottom mb-2" style="border-color: var(--finora-border) !important;">
                                <div class="fw-bold text-dark small">{{ auth()->user()->name }}</div>
                                <div class="text-muted small text-truncate" style="font-size: 0.74rem;">{{ auth()->user()->email }}</div>
                                <span class="pill-badge pill-success mt-1">Platform Super Admin</span>
                            </li>
                            <li>
                                <a class="dropdown-item rounded-3 py-2 small" href="{{ route('dashboard') }}">
                                    <i class="bi bi-grid me-2 text-success"></i> Workspace Dashboard
                                </a>
                            </li>
                            <li>
                                <button type="button" class="dropdown-item rounded-3 py-2 small" onclick="switchAdminTab('diagnostics')">
                                    <i class="bi bi-cpu me-2 text-secondary"></i> Diagnostics &amp; Logs
                                </button>
                            </li>
                            <li><hr class="dropdown-divider my-1"></li>
                            <li>
                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf
                                    <button type="submit" class="dropdown-item rounded-3 py-2 small text-danger">
                                        <i class="bi bi-box-arrow-right me-2"></i> Log Out
                                    </button>
                                </form>
                            </li>
                        </ul>
                    </div>
                </div>
            </header>

            <!-- Page Slot -->
            <main class="admin-content">
                {{ $slot }}
            </main>
        </div>
    </div>

    @livewireScripts
    @stack('scripts')
    <script>
        function highlightSidebarTab(tab) {
            document.querySelectorAll('#adminSidebar [data-admin-tab]').forEach((el) => {
                el.classList.toggle('active', el.getAttribute('data-admin-tab') === tab);
            });
        }

        function switchAdminTab(tab) {
            highlightSidebarTab(tab);
            if (window.Livewire) {
                Livewire.dispatch('set-admin-tab', { tab });
            }
            if (window.innerWidth < 992) {
                toggleAdminSidebar(false);
            }
        }

        function toggleAdminSidebar(forceOpen) {
            const sb = document.getElementById('adminSidebar');
            const bd = document.getElementById('adminBackdrop');
            if (!sb || !bd) return;
            const open = typeof forceOpen === 'boolean' ? forceOpen : !sb.classList.contains('show');
            sb.classList.toggle('show', open);
            bd.classList.toggle('show', open);
            document.body.classList.toggle('overflow-hidden', open);
        }

        function toggleDesktopSidebar() {
            const shell = document.getElementById('adminShell');
            const icon = document.getElementById('collapseChevronIcon');
            if (!shell) return;
            const collapsed = shell.classList.toggle('is-collapsed');
            if (icon) {
                icon.className = collapsed ? 'bi bi-chevron-double-right' : 'bi bi-chevron-double-left';
            }
        }

        document.addEventListener('DOMContentLoaded', () => {
            const params = new URLSearchParams(window.location.search);
            highlightSidebarTab(params.get('activeTab') || 'overview');

            const searchInput = document.getElementById('adminGlobalSearchInput');
            let searchTimer = null;
            if (searchInput) {
                searchInput.addEventListener('input', (e) => {
                    clearTimeout(searchTimer);
                    const term = e.target.value;
                    searchTimer = setTimeout(() => {
                        if (window.Livewire) {
                            Livewire.dispatch('admin-global-search', { term });
                        }
                    }, 260);
                });
            }
        });

        document.addEventListener('livewire:init', () => {
            if (window.Livewire) {
                Livewire.on('admin-tab-changed', (payload) => {
                    const tab = payload?.tab || (Array.isArray(payload) ? payload[0]?.tab : null);
                    if (tab) highlightSidebarTab(tab);
                });
            }
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                toggleAdminSidebar(false);
            }
            if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') {
                e.preventDefault();
                document.getElementById('adminGlobalSearchInput')?.focus();
            }
        });
    </script>
</body>
</html>
