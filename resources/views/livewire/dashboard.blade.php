{{--
    Dashboard View — WhatsApp CRM
    Classic, clean card layout (white cards, light page background)
--}}
@php
    use Illuminate\Support\Str;

    $user           = auth()->user();
    $firstName      = Str::before(trim($user->name), ' ');
    $isAdmin        = $isAdmin ?? false;
    $isTrialExpired = \App\Services\TrialService::isExpired($user);
    $trialDaysLeft  = \App\Services\TrialService::getDaysRemaining($user);
    $trialRegDate   = \App\Services\TrialService::getRegistrationDate($user);
    $isPlanUpgraded = \App\Models\Setting::getEncrypted('IS_PLAN_UPGRADED') === 'true';

    /* ── WhatsApp connection (null-safe) ───────────────────────── */
    $wa          = $waConnection ?? null;
    $waStatus    = $wa['status'] ?? 'disconnected';
    $waConnected = $waStatus === 'connected';
    $waPhone     = \App\Models\Contact::formatPhone($wa['phone'] ?? null);
    $waName      = $wa['name']  ?? null;

    $waTone  = match ($waStatus) { 'connected' => 'ok', 'waiting' => 'warn', default => 'bad' };
    $waLabel = match ($waStatus) {
        'connected' => 'Connected & Active',
        'waiting'   => 'Waiting for QR Scan',
        default     => 'Not Connected',
    };
    $waTitle = match ($waStatus) {
        'connected' => 'WhatsApp account connected',
        'waiting'   => 'WhatsApp awaiting connection',
        default     => 'WhatsApp not connected',
    };

    /* ── Numbers (null-safe) ───────────────────────────────────── */
    $convTotal  = (int) ($conversationStats['total']  ?? 0);
    $convOpen   = (int) ($conversationStats['open']   ?? 0);
    $convClosed = (int) ($conversationStats['closed'] ?? 0);
    $msgs7d     = (int) ($messagesThisWeek ?? 0);

    $members     = collect($teamMembers ?? []);
    $teamCount   = $members->count();
    $activeCount = $members->where('is_blocked', false)->count();
    $shownMembers = $members->take(8);
    $moreMembers  = max(0, $teamCount - $shownMembers->count());

    $tplTotal    = (int) ($templateStats['total']    ?? 0);
    $tplApproved = (int) ($templateStats['approved'] ?? 0);
    $tplPct      = $tplTotal > 0 ? min(100, round($tplApproved / $tplTotal * 100)) : 0;

    $taggedTotal = (int) ($memberStats['tagged_total']      ?? 0);
    $assigned    = (int) ($memberStats['assigned_total']    ?? 0);
    $myMsgs7d    = (int) ($memberStats['my_messages_7d']    ?? 0);
    $myMsgsAll   = (int) ($memberStats['my_messages_total'] ?? 0);
    $taggedPct   = $convTotal > 0 ? min(100, round($taggedTotal / $convTotal * 100)) : 0;

    /* ── Icons (static inner SVG markup) ───────────────────────── */
    $icons = [
        'chat'     => '<path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/>',
        'mail'     => '<path d="M4 4h16a2 2 0 012 2v12a2 2 0 01-2 2H4a2 2 0 01-2-2V6a2 2 0 012-2z"/><polyline points="22,6 12,13 2,6"/>',
        'file'     => '<path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="8" y1="13" x2="16" y2="13"/><line x1="8" y1="17" x2="14" y2="17"/>',
        'users'    => '<path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/>',
        'tag'      => '<path d="M20.59 13.41l-7.17 7.17a2 2 0 01-2.83 0L2 12V2h10l8.59 8.59a2 2 0 010 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/>',
        'pen'      => '<path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 013 3L7 19l-4 1 1-4L16.5 3.5z"/>',
        'chart'    => '<line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/>',
        'settings' => '<line x1="4" y1="21" x2="4" y2="14"/><line x1="4" y1="10" x2="4" y2="3"/><line x1="12" y1="21" x2="12" y2="12"/><line x1="12" y1="8" x2="12" y2="3"/><line x1="20" y1="21" x2="20" y2="16"/><line x1="20" y1="12" x2="20" y2="3"/><line x1="1" y1="14" x2="7" y2="14"/><line x1="9" y1="8" x2="15" y2="8"/><line x1="17" y1="16" x2="23" y2="16"/>',
        'ticket'   => '<path d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"/>',
        'media'    => '<rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/>',
        'chevron'  => '<polyline points="9 18 15 12 9 6"/>',
    ];

    /* ── Stat cards ────────────────────────────────────────────── */
    if ($isAdmin) {
        $stats = [
            ['label' => 'Conversations', 'value' => number_format($convTotal), 'tone' => 'green',
             'icon' => 'chat', 'badge' => $convOpen . ' open', 'sub' => $convClosed . ' closed'],
            ['label' => 'Messages · 7 days', 'value' => number_format($msgs7d), 'tone' => 'blue',
             'icon' => 'mail', 'sub' => 'Inbound & outbound'],
            ['label' => 'Team members', 'value' => number_format($teamCount), 'tone' => 'amber',
             'icon' => 'users', 'sub' => $activeCount . ' active'],
        ];

        $actions = [
            ['label' => 'Open inbox', 'desc' => 'Reply to customers',     'icon' => 'chat',     'url' => route('chat'),     'primary' => true],
            ['label' => 'Reports',    'desc' => 'Performance & activity', 'icon' => 'chart',    'url' => route('reports')],
            ['label' => 'Settings',   'desc' => 'WhatsApp & account',     'icon' => 'settings', 'url' => route('settings')],
        ];
    } else {
        $stats = [
            ['label' => 'Conversations', 'value' => number_format($convTotal), 'tone' => 'green',
             'icon' => 'chat', 'badge' => $convOpen . ' open', 'sub' => $convClosed . ' closed'],
            ['label' => 'Messages · 7 days', 'value' => number_format($msgs7d), 'tone' => 'blue',
             'icon' => 'mail', 'sub' => 'Inbound & outbound'],
            ['label' => 'Tagged', 'value' => number_format($taggedTotal), 'tone' => 'purple',
             'icon' => 'tag', 'sub' => 'of ' . number_format($convTotal) . ' total', 'progress' => $taggedPct],
            ['label' => 'My messages', 'value' => number_format($myMsgs7d), 'tone' => 'amber',
             'icon' => 'pen', 'sub' => number_format($myMsgsAll) . ' all time'],
        ];

        $actions = [
            ['label' => 'Open inbox',       'desc' => 'Reply to your conversations',          'icon' => 'chat',   'url' => route('chat'), 'primary' => true],
            ['label' => 'Team discussion',  'desc' => 'Internal team chat & collaboration',   'icon' => 'users',  'url' => route('team.discussion')],
            ['label' => 'Tickets & tasks',  'desc' => 'Manage assigned tasks & follow-ups',    'icon' => 'ticket', 'url' => route('tickets')],
            ['label' => 'Media gallery',    'desc' => 'Browse photos, audio & documents',     'icon' => 'media',  'url' => route('media.index')],
        ];
    }
@endphp

<div class="crm-dash bg-[#F8F9FA] relative overflow-hidden"
     x-data="{
        isDeviceConnected: @entangle('isDeviceConnected').live,
        autoCheckTimer: null,
        startAutoCheck() {
            if (this.autoCheckTimer) return;
            this.autoCheckTimer = setInterval(() => {
                if (this.isDeviceConnected) {
                    this.stopAutoCheck();
                    return;
                }
                if (window.navigator && !window.navigator.onLine) return;
                if (this.$wire && this.$wire.checkConnectionStatus) {
                    this.$wire.checkConnectionStatus(true);
                }
            }, 3500);
        },
        stopAutoCheck() {
            if (this.autoCheckTimer) {
                clearInterval(this.autoCheckTimer);
                this.autoCheckTimer = null;
            }
        },
        init() {
            document.addEventListener('livewire:navigated', () => {
                this.stopAutoCheck();
            });
            this.$watch('isDeviceConnected', (val) => {
                if (!val) {
                    this.startAutoCheck();
                } else {
                    this.stopAutoCheck();
                }
            });
            if (!this.isDeviceConnected) {
                this.startAutoCheck();
            }
            window.addEventListener('wa-connection-changed', (e) => {
                const status = e?.detail?.status || (typeof e?.detail === 'string' ? e.detail : null);
                if (status === 'connected') {
                    this.isDeviceConnected = true;
                    this.stopAutoCheck();
                } else if (status === 'disconnected') {
                    @this.call('handleConnectionStatusChanged', 'disconnected');
                }
            });
            window.addEventListener('wa-disconnected', () => {
                @this.call('handleConnectionStatusChanged', 'disconnected');
            });
            window.addEventListener('wa-connected', () => {
                this.isDeviceConnected = true;
                this.stopAutoCheck();
            });
            window.addEventListener('filter-by-connected-phone', (e) => {
                const phone = e?.detail?.phone || (typeof e?.detail === 'string' ? e.detail : null);
                @this.call('handleFilterByConnectedPhone', phone);
            });
            window.addEventListener('active-phone-filter-changed', (e) => {
                const phone = e?.detail?.phone || (typeof e?.detail === 'string' ? e.detail : null);
                @this.call('handleFilterByConnectedPhone', phone);
            });
        },
        greet() {
            const h = new Date().getHours();
            return h < 12 ? 'Good morning' : (h < 18 ? 'Good afternoon' : 'Good evening');
        },
        today: new Date().toLocaleDateString(undefined, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })
     }">

<style>
/* ══════════════════════════════════════════════════════════════════
   Dashboard — scoped under .crm-dash
══════════════════════════════════════════════════════════════════ */
[x-cloak] { display: none !important; }

/* ── Disconnected Locked State: softly blurred, visible & read-only ── */
.dashboard-disconnected-locked {
    filter: blur(2px) !important;
    opacity: 0.75 !important;
    pointer-events: none !important;
    user-select: none !important;
    cursor: not-allowed !important;
    transition: all 0.3s ease !important;
}

.crm-dash {
    --bg: #F8F9FA;
    --surface: #FFFFFF;
    --border: #E8EAED;
    --border-soft: #F1F3F5;
    --text: #111827;
    --text-2: #374151;
    --muted: #6B7280;
    --faint: #9CA3AF;
    --brand: #16A34A;
    --brand-dark: #15803D;
    --brand-soft: #ECFDF3;
    --radius: 14px;
    --shadow: 0 1px 3px rgba(0, 0, 0, 0.04), 0 4px 16px -2px rgba(0, 0, 0, 0.06), 0 2px 6px -1px rgba(0, 0, 0, 0.03);
    --shadow-hover: 0 4px 8px -1px rgba(0, 0, 0, 0.04), 0 14px 28px -4px rgba(0, 0, 0, 0.10), 0 4px 10px -2px rgba(0, 0, 0, 0.04);

    display: flex; flex-direction: column;
    width: 100%; height: 100%;
    background: var(--bg);
    color: var(--text);
    font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, system-ui, sans-serif;
    -webkit-font-smoothing: antialiased;
}
.crm-dash *, .crm-dash *::before, .crm-dash *::after { box-sizing: border-box; }
.crm-dash svg { flex-shrink: 0; }
.crm-dash :focus-visible { outline: 2px solid var(--brand); outline-offset: 2px; border-radius: 6px; }

/* ── Header ──────────────────────────────────────────────────────── */
.crm-header {
    flex-shrink: 0;
    display: flex; align-items: center; justify-content: space-between;
    gap: 16px; flex-wrap: wrap;
    padding: 18px 28px;
    background: var(--surface);
    border-bottom: 1px solid var(--border);
}
.crm-header__title { font-size: 22px; font-weight: 700; letter-spacing: -.4px; margin: 0; line-height: 1.25; }
.crm-header__sub {
    display: flex; align-items: center; flex-wrap: wrap; gap: 10px;
    margin: 6px 0 0; font-size: 13px; color: var(--muted);
}
.crm-header__right { display: flex; align-items: center; gap: 12px; }

/* ── Buttons ─────────────────────────────────────────────────────── */
.crm-btn {
    display: inline-flex; align-items: center; justify-content: center; gap: 8px;
    padding: 9px 16px; border-radius: 9px;
    font-size: 13px; font-weight: 600; line-height: 1;
    text-decoration: none; white-space: nowrap; cursor: pointer;
    border: 1px solid transparent;
    transition: background .15s ease, border-color .15s ease, box-shadow .15s ease;
}
.crm-btn--primary { background: var(--brand); color: #fff; box-shadow: 0 1px 2px rgba(22,163,74,.3); }
.crm-btn--primary:hover { background: var(--brand-dark); }
.crm-btn--outline { background: var(--surface); color: var(--text-2); border-color: var(--border); }
.crm-btn--outline:hover { background: #F9FAFB; border-color: #D1D5DB; }

/* ── User avatar (header) ────────────────────────────────────────── */
.crm-me {
    width: 38px; height: 38px; border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    background: var(--brand-soft); color: var(--brand-dark);
    border: 1px solid #BBF7D0;
    font-size: 13px; font-weight: 700;
    overflow: hidden;
    object-fit: cover;
    flex-shrink: 0;
}
.crm-me--admin { background: #EEF2FF; color: #4338CA; border-color: #C7D2FE; }

/* ── Body / container ────────────────────────────────────────────── */
.crm-body { flex: 1; overflow-y: auto; padding: 24px 28px 36px; }
.crm-container { width: 100%; max-width: 100%; margin: 0; display: flex; flex-direction: column; gap: 20px; }

/* ── Card ────────────────────────────────────────────────────────── */
.crm-card {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius);
    box-shadow: var(--shadow);
    transition: transform .24s cubic-bezier(0.16, 1, 0.3, 1), box-shadow .24s cubic-bezier(0.16, 1, 0.3, 1), border-color .2s ease;
}
.crm-card:hover {
    transform: translateY(-3px);
    box-shadow: var(--shadow-hover);
    border-color: #D1D5DB;
}
.crm-card__head {
    display: flex; align-items: center; justify-content: space-between; gap: 12px;
    padding: 16px 20px;
    border-bottom: 1px solid var(--border-soft);
}
.crm-card__title { margin: 0; font-size: 15px; font-weight: 600; letter-spacing: -.1px; }
.crm-card__hint  { margin: 2px 0 0; font-size: 12px; color: var(--muted); }
.crm-link { font-size: 13px; font-weight: 600; color: var(--brand-dark); text-decoration: none; white-space: nowrap; }
.crm-link:hover { text-decoration: underline; }

/* ── Pills ───────────────────────────────────────────────────────── */
.crm-pill {
    display: inline-flex; align-items: center; gap: 6px;
    padding: 3px 10px; border-radius: 99px;
    font-size: 11px; font-weight: 600; line-height: 1.5; white-space: nowrap;
}
.crm-pill--green  { background: #ECFDF3; color: #166534; }
.crm-pill--blue   { background: #EFF6FF; color: #1D4ED8; }
.crm-pill--indigo { background: #EEF2FF; color: #4338CA; }
.crm-pill--red    { background: #FEF2F2; color: #B91C1C; }
.crm-pill--amber  { background: #FFFBEB; color: #B45309; }
.crm-pill--gray   { background: #F3F4F6; color: #4B5563; }
.crm-dot { width: 6px; height: 6px; border-radius: 50%; background: currentColor; }

/* ── WhatsApp banner ─────────────────────────────────────────────── */
.crm-wa { display: flex; align-items: center; gap: 16px; flex-wrap: wrap; padding: 18px 20px; position: relative; overflow: hidden; }
.crm-wa::before { content: ''; position: absolute; left: 0; top: 0; bottom: 0; width: 4px; background: var(--wa-color); }
.crm-wa--ok   { --wa-color: #16A34A; --wa-bg: #ECFDF3; }
.crm-wa--warn { --wa-color: #D97706; --wa-bg: #FFFBEB; }
.crm-wa--bad  { --wa-color: #DC2626; --wa-bg: #FEF2F2; }

.crm-wa__icon {
    width: 46px; height: 46px; border-radius: 12px;
    display: flex; align-items: center; justify-content: center;
    background: var(--wa-bg); color: var(--wa-color);
}
.crm-wa__body { flex: 1; min-width: 180px; }
.crm-wa__title { margin: 0; font-size: 14px; font-weight: 600; }
.crm-wa__phone { margin: 4px 0 0; font-size: 20px; font-weight: 700; letter-spacing: -.4px; line-height: 1.2; }
.crm-wa__name  { font-size: 13px; font-weight: 500; color: var(--muted); margin-left: 6px; letter-spacing: 0; }
.crm-wa__status { display: inline-flex; align-items: center; gap: 6px; margin-top: 6px; font-size: 12px; color: var(--muted); }
.crm-wa__status i { width: 8px; height: 8px; border-radius: 50%; background: var(--wa-color); }
.crm-wa--ok .crm-wa__status i { animation: crm-pulse 2s ease-in-out infinite; }
@keyframes crm-pulse { 0%, 100% { opacity: 1; } 50% { opacity: .35; } }

/* ── Stats grid ──────────────────────────────────────────────────── */
.crm-stats { display: grid; grid-template-columns: repeat(var(--stat-cols, 3), minmax(0, 1fr)); gap: 16px; }
.crm-stats--4 { grid-template-columns: repeat(4, minmax(0, 1fr)); }
.crm-stats--3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
.crm-stats--4 .crm-stat { padding: 18px 18px; }
.crm-stats--4 .crm-stat__top { padding-right: 46px; }
.crm-stats--4 .crm-stat__icon { width: 52px; height: 52px; border-bottom-left-radius: 46px; }
.crm-stats--4 .crm-stat__value { font-size: 26px; margin: 6px 0 10px; }
.crm-stat {
    position: relative;
    overflow: hidden;
    padding: 20px 22px;
}

.crm-stat--green  { --tone: #16A34A; --tone-bg: #ECFDF3; --tone-hover: #DCFCE7; }
.crm-stat--blue   { --tone: #2563EB; --tone-bg: #EFF6FF; --tone-hover: #DBEAFE; }
.crm-stat--purple { --tone: #7C3AED; --tone-bg: #F5F3FF; --tone-hover: #EDE9FE; }
.crm-stat--amber  { --tone: #D97706; --tone-bg: #FFFBEB; --tone-hover: #FEF3C7; }

.crm-stat__top {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 10px;
    padding-right: 52px;
}
.crm-stat__label { font-size: 13px; font-weight: 500; color: var(--muted); margin: 0; }
.crm-stat__icon {
    position: absolute;
    top: 0;
    right: 0;
    width: 62px;
    height: 62px;
    border-bottom-left-radius: 54px;
    border-top-right-radius: 14px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: var(--tone-bg);
    color: var(--tone);
    padding-left: 10px;
    padding-bottom: 10px;
    transition: transform .25s cubic-bezier(0.16, 1, 0.3, 1), background .2s ease;
}
.crm-stat:hover .crm-stat__icon {
    background: var(--tone-hover, var(--tone-bg));
    transform: scale(1.08);
}
.crm-stat__value { margin: 8px 0 12px; font-size: 30px; font-weight: 700; letter-spacing: -.8px; line-height: 1.1; }
.crm-stat__foot  { display: flex; align-items: center; flex-wrap: wrap; gap: 8px; font-size: 12px; color: var(--muted); min-height: 22px; }
.crm-stat__bar   { height: 4px; background: #F1F3F5; border-radius: 99px; margin-top: 12px; overflow: hidden; }
.crm-stat__bar > span { display: block; height: 100%; background: var(--tone); border-radius: 99px; }

/* ── Two-column split & subgrids ────────────────────────────────── */
.crm-split { display: grid; grid-template-columns: minmax(0, 1.45fr) minmax(0, 1fr); gap: 20px; align-items: start; }
.crm-split--top { display: grid; grid-template-columns: minmax(0, 1.85fr) minmax(0, 1fr); gap: 20px; align-items: stretch; }
.crm-side-stack { display: flex; flex-direction: column; gap: 20px; }
.crm-subgrid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; align-items: stretch; }

/* ── Team list ───────────────────────────────────────────────────── */
.crm-list { list-style: none; margin: 0; padding: 0; }
.crm-row {
    display: flex; align-items: center; gap: 12px;
    padding: 13px 20px; border-bottom: 1px solid var(--border-soft);
    transition: background .12s ease;
}
.crm-row:last-child { border-bottom: 0; }
.crm-row:hover { background: #FAFBFC; }
.crm-row--blocked .crm-row__info { opacity: .55; }

.crm-av {
    position: relative; width: 40px; height: 40px; border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    font-size: 13px; font-weight: 700; flex-shrink: 0;
}
.crm-av--0 { background: #EEF2FF; color: #4338CA; }
.crm-av--1 { background: #FDF2F8; color: #BE185D; }
.crm-av--2 { background: #FFFBEB; color: #B45309; }
.crm-av--3 { background: #ECFDF5; color: #047857; }
.crm-av--4 { background: #F0F9FF; color: #0369A1; }
.crm-av--5 { background: #FEF2F2; color: #B91C1C; }
.crm-av__online {
    position: absolute; right: -1px; bottom: -1px;
    width: 11px; height: 11px; border-radius: 50%;
    background: #22C55E; border: 2px solid #fff;
}
.crm-row__info  { flex: 1; min-width: 0; }
.crm-row__name  { margin: 0; font-size: 14px; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.crm-row__email { margin: 2px 0 0; font-size: 12px; color: var(--muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.crm-row__tags  { display: flex; align-items: center; gap: 6px; flex-shrink: 0; }

.crm-foot { padding: 12px 20px; border-top: 1px solid var(--border-soft); text-align: center; }

.crm-empty { padding: 36px 20px; text-align: center; color: var(--muted); font-size: 13px; }
.crm-empty strong { display: block; color: var(--text); font-size: 14px; margin-bottom: 4px; }

/* ── Quick actions ───────────────────────────────────────────────── */
.crm-actions { display: flex; flex-direction: column; padding: 8px; gap: 2px; }
.crm-action {
    display: flex; align-items: center; gap: 12px;
    padding: 11px 12px; border-radius: 10px;
    text-decoration: none; color: var(--text);
    transition: background .15s ease, transform .15s ease;
}
.crm-action:hover { background: #F8FAFC; transform: translateX(3px); }
.crm-action__icon {
    width: 36px; height: 36px; border-radius: 9px;
    display: flex; align-items: center; justify-content: center;
    background: var(--brand-soft); color: var(--brand-dark);
    transition: background .15s ease, color .15s ease, transform .15s ease;
}
.crm-action:hover .crm-action__icon {
    background: #DCFCE7;
    color: #15803D;
    transform: scale(1.06);
}
.crm-action__text  { flex: 1; min-width: 0; }
.crm-action__label { display: block; font-size: 14px; font-weight: 600; }
.crm-action__desc  { display: block; font-size: 12px; color: var(--muted); margin-top: 1px; }
.crm-action__chev  { color: var(--faint); transition: color .15s ease, transform .15s ease; }
.crm-action:hover .crm-action__chev { color: var(--brand); transform: translateX(2px); }

/* ── Profile (team member) ───────────────────────────────────────── */
.crm-profile { display: flex; align-items: center; gap: 18px; flex-wrap: wrap; padding: 20px 22px; }
.crm-profile__avatar {
    width: 60px; height: 60px; border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    background: var(--brand-soft); color: var(--brand-dark);
    border: 1px solid #BBF7D0; font-size: 20px; font-weight: 700;
    overflow: hidden;
    object-fit: cover;
    flex-shrink: 0;
}
.crm-profile__info  { flex: 1; min-width: 200px; }
.crm-profile__name  { margin: 0; font-size: 18px; font-weight: 700; letter-spacing: -.3px; }
.crm-profile__email { margin: 3px 0 10px; font-size: 13px; color: var(--muted); display: flex; align-items: center; gap: 6px; word-break: break-all; }
.crm-profile__tags  { display: flex; flex-wrap: wrap; gap: 8px; }

/* ── Chart ───────────────────────────────────────────────────────── */
.crm-chart-wrap { padding: 20px 24px; display: flex; flex-direction: column; gap: 0; }
.crm-chart-legend { display: flex; align-items: center; gap: 16px; font-size: 12px; color: var(--muted); }
.crm-chart-legend-item { display: flex; align-items: center; gap: 6px; }
.crm-chart-legend-dot { width: 8px; height: 8px; border-radius: 50%; }

.crm-chart-bars-container {
    position: relative;
    height: 142px;
    margin-top: 14px;
    padding-top: 16px;
}
.crm-chart-gridline {
    position: absolute;
    left: 0; right: 0;
    height: 1px;
    border-bottom: 1px dashed #F1F3F5;
    pointer-events: none;
}
.crm-chart-axis-line {
    position: absolute;
    left: 0; right: 0; bottom: 0;
    height: 1px;
    background: #E5E7EB;
}

.crm-chart-bars {
    display: grid;
    grid-template-columns: repeat(7, 1fr);
    gap: 14px;
    height: 100%;
    align-items: flex-end;
    position: relative;
    z-index: 1;
}
.crm-chart-col {
    display: flex;
    flex-direction: column;
    align-items: center;
    height: 100%;
    justify-content: flex-end;
    position: relative;
    cursor: default;
}
.crm-chart-col__val {
    font-size: 11px;
    font-weight: 700;
    color: var(--text-2);
    margin-bottom: 6px;
    min-height: 16px;
    transition: all .15s ease;
}
.crm-chart-col__val--peak {
    color: var(--brand-dark);
}
.crm-chart-col:hover .crm-chart-col__val {
    color: var(--brand-dark);
    transform: scale(1.18);
    font-weight: 800;
}
.crm-chart-col__track {
    width: 38px;
    max-width: 52px;
    height: 104px;
    background: #F3F4F6;
    border-radius: 6px 6px 0 0;
    display: flex;
    flex-direction: column-reverse;
    overflow: hidden;
    gap: 1px;
    transition: background .15s ease, transform .15s ease;
}
.crm-chart-col:hover .crm-chart-col__track {
    background: #E5E7EB;
    transform: translateY(-2px);
}
.crm-chart-col__bar {
    width: 100%;
    border-radius: 2px 2px 0 0;
    transition: height .3s cubic-bezier(0.4, 0, 0.2, 1);
}
.crm-chart-col__bar--inbound  { background: #10B981; }
.crm-chart-col__bar--outbound { background: #6366F1; }
.crm-chart-col:hover .crm-chart-col__bar--inbound  { background: #059669; }
.crm-chart-col:hover .crm-chart-col__bar--outbound { background: #4F46E5; }

/* Day & Date Labels well below the baseline */
.crm-chart-labels {
    display: grid;
    grid-template-columns: repeat(7, 1fr);
    gap: 14px;
    padding-top: 12px;
    padding-bottom: 2px;
}
.crm-chart-label {
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
}
.crm-chart-label__day {
    font-size: 12px;
    font-weight: 600;
    color: var(--text-2);
    line-height: 1.3;
}
.crm-chart-label__date {
    font-size: 11px;
    color: var(--muted);
    line-height: 1.2;
    margin-top: 2px;
}
.crm-chart-label--peak .crm-chart-label__day {
    color: #111827;
    font-weight: 700;
}

/* ══════════════════════════════════════════════════════════════════
   Responsive
══════════════════════════════════════════════════════════════════ */
@media (max-width: 1280px) {
    .crm-subgrid { grid-template-columns: minmax(0, 1fr); }
}
@media (max-width: 1024px) {
    .crm-stats,
    .crm-stats--4,
    .crm-stats--3 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .crm-split, .crm-split--top { grid-template-columns: minmax(0, 1fr); }
}
@media (max-width: 640px) {
    .crm-header { padding: 14px 16px; }
    .crm-header__title { font-size: 18px; }
    .crm-body { padding: 16px 16px 24px; }
    .crm-container { gap: 16px; }
    .crm-stats,
    .crm-stats--4,
    .crm-stats--3 { gap: 12px; }
    .crm-stat { padding: 14px 14px; }
    .crm-stat__value { font-size: 24px; }
    .crm-stat__icon { width: 32px; height: 32px; }
    .crm-card__head, .crm-row, .crm-foot { padding-left: 16px; padding-right: 16px; }
    .crm-wa { padding: 16px; }
    .crm-wa__phone { font-size: 17px; }
    .crm-row__tags .crm-pill--gray { display: none; }
    .crm-btn__label { display: none; }
    .crm-btn--primary { padding: 10px 12px; }
    .crm-date { display: none; }
}
@media (max-width: 480px) {
    .crm-stats,
    .crm-stats--4,
    .crm-stats--3 { grid-template-columns: minmax(0, 1fr); }
}
@media (prefers-reduced-motion: reduce) {
    .crm-dash * { animation: none !important; transition: none !important; }
}
</style>
    {{-- ══════════════════════════════════════════════════════════
         MAIN CONTENT (Locked & Blurred when disconnected)
    ══════════════════════════════════════════════════════════ --}}
    <div class="flex-1 flex flex-col overflow-hidden h-full w-full transition-all duration-300 {{ !$isDeviceConnected ? 'dashboard-disconnected-locked' : '' }}"
         :class="{ 'dashboard-disconnected-locked': !isDeviceConnected }">

    {{-- ═════════════════ HEADER ═════════════════ --}}
    <header class="crm-header">
        <div>
            <h1 class="crm-header__title">
                <span x-text="greet()">Welcome back</span>, {{ $firstName }}
            </h1>
            <p class="crm-header__sub">
                <span class="crm-date" x-text="today"></span>
                @if($isAdmin)
                    <span class="crm-pill crm-pill--indigo">Super Admin</span>
                @else
                    <span class="crm-pill crm-pill--green">Team Member</span>
                @endif
            </p>
        </div>

        <div class="crm-header__right">
            @if($isTrialExpired)
                <button type="button"
                        @click="$dispatch('open-upgrade-modal')"
                        onclick="window.dispatchEvent(new CustomEvent('open-upgrade-modal'))"
                        class="crm-btn crm-btn--primary !bg-gradient-to-r !from-amber-500 !to-rose-600 !text-white !border-none cursor-pointer hover:opacity-95 active:scale-95 transition-all shadow-md"
                        aria-label="Upgrade Plan">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                    <span class="crm-btn__label">Trial Expired · Upgrade</span>
                </button>
            @else
                <a href="{{ route('chat') }}" class="crm-btn crm-btn--primary" aria-label="Open Inbox">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $icons['chat'] !!}</svg>
                    <span class="crm-btn__label">Open Inbox</span>
                </a>
            @endif
            @if(!empty($avatarUrl))
                <img src="{{ $avatarUrl }}" alt="{{ $user->name }}" class="crm-me {{ $isAdmin ? 'crm-me--admin' : '' }}" title="{{ $user->name }}" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                <div class="crm-me {{ $isAdmin ? 'crm-me--admin' : '' }}" title="{{ $user->name }}" style="display:none;" aria-hidden="true">{{ $userInitials ?: 'SA' }}</div>
            @elseif(!empty($userInitials))
                <div class="crm-me {{ $isAdmin ? 'crm-me--admin' : '' }}" title="{{ $user->name }}" aria-hidden="true">{{ $userInitials }}</div>
            @else
                <div class="crm-me {{ $isAdmin ? 'crm-me--admin' : '' }}" title="{{ $user->name }}" aria-hidden="true">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" /></svg>
                </div>
            @endif
        </div>
    </header>

    {{-- ═════════════════ BODY ═════════════════ --}}
    <main class="crm-body">
        <div class="crm-container">

            {{-- ───────── Line / Device Switcher (when multiple connected devices > 1) ───────── --}}
            @if(isset($connectedDevices) && count($connectedDevices) > 1)
                <div class="flex items-center justify-between flex-wrap gap-2.5 p-2 px-3.5 bg-white border border-gray-200/90 rounded-2xl shadow-2xs">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-gray-500 pl-0.5">Switch Line:</span>
                        <div class="flex items-center gap-1.5 flex-wrap">
                            {{-- All Lines Combined --}}
                            <button
                                type="button"
                                wire:click="selectPhoneFilter('all')"
                                class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full text-xs font-semibold transition-all cursor-pointer {{ ($activePhoneFilter === 'all' || empty($activePhoneFilter)) ? 'bg-emerald-50 text-emerald-950 border border-emerald-300 shadow-2xs ring-2 ring-emerald-500/20 font-bold' : 'bg-gray-50 text-gray-600 hover:text-gray-900 hover:bg-gray-100 border border-gray-200/80' }}">
                                <svg class="w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/></svg>
                                <span>All Lines</span>
                            </button>

                            @foreach($connectedDevices as $dev)
                                @php
                                    $isSelected = ($activePhoneFilter === $dev->phone_number);
                                    $slotNum    = $dev->slot_number;
                                    $rawName    = $dev->display_name ?: '';
                                    if (empty($rawName) || preg_match('/^\+?\d{7,20}$/', trim($rawName)) || $rawName === 'WhatsApp User') {
                                        $labelName = !empty($dev->phone_number) ? '+' . ltrim($dev->phone_number, '+') : "Device #{$slotNum}";
                                    } else {
                                        $labelName = $rawName;
                                    }
                                @endphp
                                <button
                                    type="button"
                                    wire:click="selectPhoneFilter('{{ $dev->phone_number }}')"
                                    class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full text-xs font-semibold transition-all cursor-pointer {{ $isSelected ? 'bg-emerald-50 text-emerald-950 border border-emerald-300 shadow-2xs ring-2 ring-emerald-500/20 font-bold' : 'bg-gray-50 text-gray-600 hover:text-gray-900 hover:bg-gray-100 border border-gray-200/80' }}">

                                    {{-- Round Profile Avatar --}}
                                    <div class="relative w-5 h-5 rounded-full overflow-hidden shrink-0 border {{ $isSelected ? 'border-emerald-500 ring-1 ring-emerald-500/30' : 'border-gray-200' }}">
                                        @if(!empty($dev->avatar_url))
                                            <img src="{{ $dev->avatar_url }}" alt="Device {{ $slotNum }}" class="w-full h-full object-cover rounded-full">
                                        @else
                                            <div class="w-full h-full bg-gradient-to-br from-emerald-600 to-teal-700 text-white flex items-center justify-center font-bold text-[9px] rounded-full">
                                                {{ mb_substr($dev->display_name ?? 'W', 0, 1, 'UTF-8') }}
                                            </div>
                                        @endif
                                        <span class="absolute bottom-0 right-0 w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                    </div>

                                    <span>{{ $labelName }}</span>
                                    @if(!empty($dev->phone_number))
                                        <span class="text-[10px] font-mono opacity-60">(+{{ ltrim($dev->phone_number, '+') }})</span>
                                    @endif
                                </button>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endif

            {{-- ───────── Trial Expiration Alert ───────── --}}
            @if($isTrialExpired)
                <div class="crm-card" style="margin-bottom: 1.5rem; background: linear-gradient(135deg, #fff1f2 0%, #fffbeb 50%, #ffffff 100%); border: 1px solid #fecdd3; border-left: 5px solid #e11d48; box-shadow: 0 4px 14px -2px rgba(225, 29, 72, 0.08);">
                    <div style="padding: 1.25rem 1.5rem; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem;">
                        <div style="display: flex; align-items: center; gap: 1rem;">
                            <div style="width: 44px; height: 44px; border-radius: 12px; background: #e11d48; color: white; display: flex; align-items: center; justify-content: center; flex-shrink: 0; box-shadow: 0 2px 8px rgba(225, 29, 72, 0.35);">
                                <svg width="22" height="22" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                            </div>
                            <div>
                                <div style="display: flex; align-items: center; gap: 0.5rem; flex-wrap: wrap;">
                                    <h3 style="font-size: 0.95rem; font-weight: 700; color: #881337; margin: 0;">14-Day Free Registration Trial Expired</h3>
                                    <span style="font-size: 0.65rem; font-weight: 700; text-transform: uppercase; background: #ffe4e6; color: #9f1239; border: 1px solid #fecdd3; border-radius: 9999px; padding: 2px 8px;">Action Required</span>
                                </div>
                                <p style="font-size: 0.8rem; color: #4b5563; margin: 0.25rem 0 0 0;">
                                    WhatsApp has been automatically disconnected and other CRM pages are locked. Registered on {{ $trialRegDate->format('M d, Y') }}. Upgrade your plan to restore full access.
                                </p>
                            </div>
                        </div>
                        <div style="display: flex; align-items: center; gap: 0.5rem; flex-shrink: 0;">
                            @if($isAdmin)
                                <a href="{{ route('settings') }}" class="crm-btn crm-btn--outline" style="font-size: 0.8rem; padding: 8px 14px;">Settings</a>
                            @endif
                            <button type="button"
                                    @click="$dispatch('open-upgrade-modal')"
                                    onclick="window.dispatchEvent(new CustomEvent('open-upgrade-modal'))"
                                    style="cursor: pointer; background: linear-gradient(135deg, #059669 0%, #00A884 100%); color: white; font-weight: 700; font-size: 0.8rem; border-radius: 10px; border: none; padding: 8px 18px; box-shadow: 0 4px 12px rgba(5, 150, 105, 0.25); display: inline-flex; align-items: center; gap: 6px;">
                                <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z"/></svg>
                                <span>Upgrade Plan</span>
                            </button>
                        </div>
                    </div>
                </div>
            @endif

            @if($isAdmin)
                {{-- ───────── WhatsApp connection ───────── --}}
                @if($wa)
                <section class="crm-card crm-wa crm-wa--{{ $waTone }}" aria-label="WhatsApp connection status">
                    <div class="crm-wa__icon" aria-hidden="true">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="currentColor"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413Z"/></svg>
                    </div>

                    <div class="crm-wa__body">
                        <p class="crm-wa__title">{{ $waTitle }}</p>
                        @if($waPhone)
                            <p class="crm-wa__phone">
                                {{ $waPhone }}
                                @if($waConnected && $waName)
                                    <span class="crm-wa__name">· {{ $waName }}</span>
                                @endif
                            </p>
                        @endif
                        <span class="crm-wa__status"><i></i>{{ $waLabel }}</span>
                    </div>

                    @if($waConnected)
                        <span class="crm-pill crm-pill--green"><span class="crm-dot"></span>Live</span>
                    @else
                        <a href="{{ route('settings') }}" class="crm-btn crm-btn--outline">Go to Settings</a>
                    @endif
                </section>
                @endif
            @else
                {{-- ───────── Member profile ───────── --}}
                <section class="crm-card crm-profile" aria-label="Your profile">
                    @if(!empty($avatarUrl))
                        <img src="{{ $avatarUrl }}" alt="{{ $user->name }}" class="crm-profile__avatar" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';" />
                        <div class="crm-profile__avatar" style="display:none;" aria-hidden="true">{{ $userInitials ?: 'SA' }}</div>
                    @elseif(!empty($userInitials))
                        <div class="crm-profile__avatar" aria-hidden="true">{{ $userInitials }}</div>
                    @else
                        <div class="crm-profile__avatar" aria-hidden="true">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" /></svg>
                        </div>
                    @endif
                    <div class="crm-profile__info">
                        <h2 class="crm-profile__name">{{ $user->name }}</h2>
                        <p class="crm-profile__email">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $icons['mail'] !!}</svg>
                            {{ $user->email }}
                        </p>
                        <div class="crm-profile__tags">
                            <span class="crm-pill crm-pill--green">Team Member</span>
                            <span class="crm-pill crm-pill--blue">{{ number_format($assigned) }} Assigned</span>
                        </div>
                    </div>
                </section>
            @endif

            {{-- ───────── Stat cards (shared loop) ───────── --}}
            <section class="crm-stats {{ count($stats) === 4 ? 'crm-stats--4' : (count($stats) === 3 ? 'crm-stats--3' : '') }}" style="--stat-cols: {{ count($stats) }};" aria-label="Key numbers">
                @foreach($stats as $stat)
                <article class="crm-card crm-stat crm-stat--{{ $stat['tone'] }}">
                    <div class="crm-stat__top">
                        <p class="crm-stat__label">{{ $stat['label'] }}</p>
                        <span class="crm-stat__icon" aria-hidden="true">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">{!! $icons[$stat['icon']] !!}</svg>
                        </span>
                    </div>
                    <p class="crm-stat__value">{{ $stat['value'] }}</p>
                    <div class="crm-stat__foot">
                        @if(!empty($stat['badge']))
                            <span class="crm-pill crm-pill--green"><span class="crm-dot"></span>{{ $stat['badge'] }}</span>
                        @endif
                        <span>{{ $stat['sub'] }}</span>
                    </div>
                    @if(isset($stat['progress']))
                        <div class="crm-stat__bar" role="progressbar" aria-valuenow="{{ $stat['progress'] }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ $stat['label'] }} progress">
                            <span style="width: {{ $stat['progress'] }}%"></span>
                        </div>
                    @endif
                </article>
                @endforeach
            </section>

            {{-- ───────── Activity Chart & Quick Actions ───────── --}}
            <div class="crm-split--top">
                {{-- 7-Day Traffic Chart --}}
                <section class="crm-card" aria-label="Message traffic activity chart">
                    <div class="crm-card__head">
                        <div>
                            <h2 class="crm-card__title">Message Activity (Last 7 Days)</h2>
                            <p class="crm-card__hint">
                                <span class="font-semibold text-gray-800">{{ number_format($totalTraffic) }}</span> messages this week
                                @if(!empty($peakTrafficDay) && $peakTrafficDay['total'] > 0)
                                    · Peak on <span class="font-semibold text-gray-800">{{ $peakTrafficDay['day'] }} ({{ $peakTrafficDay['total'] }} msgs)</span>
                                @endif
                            </p>
                        </div>
                        <div class="crm-chart-legend">
                            <span class="crm-chart-legend-item">
                                <span class="crm-chart-legend-dot" style="background:#10B981;"></span>
                                <span>Inbound ({{ array_sum(array_column($trafficList, 'inbound')) }})</span>
                            </span>
                            <span class="crm-chart-legend-item">
                                <span class="crm-chart-legend-dot" style="background:#6366F1;"></span>
                                <span>Outbound ({{ array_sum(array_column($trafficList, 'outbound')) }})</span>
                            </span>
                        </div>
                    </div>

                    <div class="crm-chart-wrap">
                        {{-- Bars container with faint gridlines and solid baseline --}}
                        <div class="crm-chart-bars-container">
                            <div class="crm-chart-gridline" style="bottom: 75%;"></div>
                            <div class="crm-chart-gridline" style="bottom: 50%;"></div>
                            <div class="crm-chart-gridline" style="bottom: 25%;"></div>

                            <div class="crm-chart-bars">
                                @foreach($trafficList as $t)
                                    @php
                                        $inboundPct  = $maxTraffic > 0 ? round(($t['inbound'] / $maxTraffic) * 100) : 0;
                                        $outboundPct = $maxTraffic > 0 ? round(($t['outbound'] / $maxTraffic) * 100) : 0;
                                        $isPeak = (!empty($peakTrafficDay) && $peakTrafficDay['total'] > 0 && $peakTrafficDay['date'] === $t['date']);
                                    @endphp
                                    <div class="crm-chart-col" title="{{ $t['date'] }}: {{ $t['inbound'] }} incoming, {{ $t['outbound'] }} outgoing ({{ $t['total'] }} total)">
                                        <div class="crm-chart-col__val {{ $isPeak ? 'crm-chart-col__val--peak' : '' }}">{{ $t['total'] > 0 ? $t['total'] : '' }}</div>
                                        <div class="crm-chart-col__track">
                                            <div class="crm-chart-col__bar crm-chart-col__bar--inbound" style="height: {{ $inboundPct }}%;"></div>
                                            <div class="crm-chart-col__bar crm-chart-col__bar--outbound" style="height: {{ $outboundPct }}%;"></div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                            <div class="crm-chart-axis-line"></div>
                        </div>

                        {{-- Weekday & Date labels positioned below the axis line with clean spacing --}}
                        <div class="crm-chart-labels">
                            @foreach($trafficList as $t)
                                @php
                                    $isPeak = (!empty($peakTrafficDay) && $peakTrafficDay['total'] > 0 && $peakTrafficDay['date'] === $t['date']);
                                @endphp
                                <div class="crm-chart-label {{ $isPeak ? 'crm-chart-label--peak' : '' }}">
                                    <span class="crm-chart-label__day">{{ $t['day'] }}</span>
                                    <span class="crm-chart-label__date">{{ $t['date'] }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </section>

                {{-- Quick actions --}}
                <section class="crm-card flex flex-col justify-between" aria-label="Quick actions">
                    <div class="crm-card__head">
                        <div>
                            <h2 class="crm-card__title">Quick actions</h2>
                            <p class="crm-card__hint">Common shortcuts & tools</p>
                        </div>
                    </div>
                    <nav class="crm-actions flex-1 flex flex-col justify-around py-1">
                        @foreach($actions as $action)
                            @if($isTrialExpired && $action['label'] !== 'Settings')
                                <button type="button"
                                        @click="$dispatch('open-upgrade-modal')"
                                        onclick="window.dispatchEvent(new CustomEvent('open-upgrade-modal'))"
                                        class="crm-action {{ !empty($action['primary']) ? 'crm-action--primary' : '' }} text-left w-full cursor-pointer opacity-75 hover:opacity-100">
                                    <span class="crm-action__icon" aria-hidden="true">
                                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                                    </span>
                                    <span class="crm-action__text">
                                        <span class="crm-action__label flex items-center gap-1.5">
                                            {{ $action['label'] }}
                                            <span style="font-size: 0.65rem; background: #fee2e2; color: #991b1b; padding: 1px 6px; border-radius: 4px; font-weight: 700;">LOCKED</span>
                                        </span>
                                        <span class="crm-action__desc">{{ $action['desc'] }}</span>
                                    </span>
                                    <svg class="crm-action__chev" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $icons['chevron'] !!}</svg>
                                </button>
                            @else
                                <a href="{{ $action['url'] }}" class="crm-action {{ !empty($action['primary']) ? 'crm-action--primary' : '' }}">
                                    <span class="crm-action__icon" aria-hidden="true">
                                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">{!! $icons[$action['icon']] !!}</svg>
                                    </span>
                                    <span class="crm-action__text">
                                        <span class="crm-action__label">{{ $action['label'] }}</span>
                                        <span class="crm-action__desc">{{ $action['desc'] }}</span>
                                    </span>
                                    <svg class="crm-action__chev" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $icons['chevron'] !!}</svg>
                                </a>
                            @endif
                        @endforeach
                    </nav>
                </section>
            </div>

            {{-- ───────── Pending Tasks ───────── --}}
            @if(isset($pendingTasks) && $pendingTasks->count() > 0)
            <div class="crm-card" style="margin-bottom: 2rem; border-left: 4px solid var(--brand); background: #fdfdfd;">
                <div class="crm-card__head">
                    <div>
                        <h2 class="crm-card__title" style="color: var(--brand-dark);">My Pending Tasks</h2>
                        <p class="crm-card__hint">Internal notes where you have been mentioned</p>
                    </div>
                </div>
                <div style="padding: 0 1.5rem 1.5rem;">
                    <ul style="display: flex; flex-direction: column; gap: 0.75rem;">
                        @foreach($pendingTasks as $task)
                        @php
                            $msgId = \App\Models\Message::where('conversation_id', $task->conversation_id)
                                ->where('body', $task->message)
                                ->where('is_internal', true)
                                ->latest()
                                ->value('id');
                        @endphp
                        <li wire:key="task-{{ $task->id }}" style="display: flex; align-items: flex-start; justify-content: space-between; gap: 1rem; padding: 1rem; background: var(--surface); border: 1px solid var(--border); border-radius: 8px; box-shadow: var(--shadow);">
                            <div style="display: flex; flex-direction: column; gap: 0.25rem; flex: 1;">
                                <div style="display: flex; items-center; gap: 0.5rem;">
                                    <span style="font-size: 0.85rem; font-weight: 600; color: var(--text);">{{ $task->title }}</span>
                                    <span style="font-size: 0.75rem; color: var(--muted);">{{ $task->created_at->diffForHumans() }}</span>
                                </div>
                                <div style="font-size: 0.95rem; color: var(--text-2); line-height: 1.4;">
                                    {{ $task->message }}
                                </div>
                                @if($task->conversation && $task->conversation->contact)
                                <div style="font-size: 0.8rem; color: var(--muted); margin-top: 0.25rem;">
                                    Customer: <strong>{{ $task->conversation->contact->name ?? $task->conversation->contact->phone }}</strong>
                                </div>
                                @endif
                            </div>
                            <div style="display: flex; gap: 0.5rem; flex-shrink: 0;">
                                <a href="{{ route('chat', ['conversation' => $task->conversation_id, 'msg' => $msgId]) }}" style="padding: 0.35rem 0.75rem; font-size: 0.85rem; font-weight: 500; border: 1px solid var(--brand); color: var(--brand); border-radius: 6px; text-decoration: none; transition: all 0.2s;" onmouseover="this.style.background='var(--brand)'; this.style.color='#fff';" onmouseout="this.style.background='transparent'; this.style.color='var(--brand)';">
                                    Open Chat
                                </a>
                                <button type="button" wire:click="markTaskDone({{ $task->id }})" wire:loading.attr="disabled" style="padding: 0.35rem 0.75rem; font-size: 0.85rem; font-weight: 500; background: var(--brand); color: #fff; border: 1px solid var(--brand); border-radius: 6px; cursor: pointer; transition: all 0.2s;" onmouseover="this.style.background='var(--brand-dark)';" onmouseout="this.style.background='var(--brand)';">
                                    Mark Done
                                </button>
                            </div>
                        </li>
                        @endforeach
                    </ul>
                </div>
            </div>
            @endif

            @php
                $getTagStyle = function($tagName) {
                    $lower = mb_strtolower(trim($tagName));
                    if (str_contains($lower, 'lead') || str_contains($lower, 'new')) {
                        return ['bg' => '#DBEAFE', 'text' => '#1E40AF', 'bar' => '#3B82F6'];
                    }
                    if (str_contains($lower, 'product') || str_contains($lower, 'prod')) {
                        return ['bg' => '#DCFCE7', 'text' => '#166534', 'bar' => '#10B981'];
                    }
                    if (str_contains($lower, 'hot') || str_contains($lower, 'urgent') || str_contains($lower, 'priority')) {
                        return ['bg' => '#FEE2E2', 'text' => '#991B1B', 'bar' => '#EF4444'];
                    }
                    if (str_contains($lower, 'follow') || str_contains($lower, 'pending') || str_contains($lower, 'wait')) {
                        return ['bg' => '#FEF3C7', 'text' => '#92400E', 'bar' => '#F59E0B'];
                    }
                    if (str_contains($lower, 'vip') || str_contains($lower, 'gold') || str_contains($lower, 'client')) {
                        return ['bg' => '#EDE9FE', 'text' => '#5B21B6', 'bar' => '#8B5CF6'];
                    }
                    if (str_contains($lower, 'convert') || str_contains($lower, 'done') || str_contains($lower, 'won')) {
                        return ['bg' => '#CCFBF1', 'text' => '#115E59', 'bar' => '#14B8A6'];
                    }
                    $palettes = [
                        ['bg' => '#DCFCE7', 'text' => '#166534', 'bar' => '#10B981'],
                        ['bg' => '#DBEAFE', 'text' => '#1E40AF', 'bar' => '#3B82F6'],
                        ['bg' => '#FEE2E2', 'text' => '#991B1B', 'bar' => '#EF4444'],
                        ['bg' => '#FEF3C7', 'text' => '#92400E', 'bar' => '#F59E0B'],
                        ['bg' => '#EDE9FE', 'text' => '#5B21B6', 'bar' => '#8B5CF6'],
                        ['bg' => '#E0E7FF', 'text' => '#3730A3', 'bar' => '#6366F1'],
                        ['bg' => '#FCE7F3', 'text' => '#9D174D', 'bar' => '#EC4899'],
                        ['bg' => '#CFFAFE', 'text' => '#155E75', 'bar' => '#06B6D4'],
                    ];
                    $hash = abs(crc32($lower));
                    return $palettes[$hash % count($palettes)];
                };
            @endphp

            {{-- ───────── Recent Active Chats & CRM Breakdown ───────── --}}
            <div class="crm-split">
                {{-- Recent Active Conversations Live Feed --}}
                <section class="crm-card" aria-label="Recent active chats">
                    <div class="crm-card__head">
                        <div>
                            <h2 class="crm-card__title">Recent Active Conversations</h2>
                            <p class="crm-card__hint">Latest customer & group message threads</p>
                        </div>
                        <a href="{{ route('chat') }}" class="crm-link">Open Inbox →</a>
                    </div>
                    @if(!empty($recentChats) && count($recentChats) > 0)
                        <ul class="crm-list">
                            @foreach($recentChats as $chat)
                                <li class="crm-row">
                                    @if(!empty($chat['avatar']))
                                        <img src="{{ $chat['avatar'] }}" alt="{{ $chat['name'] }}" class="crm-av object-cover">
                                    @else
                                        <div class="crm-av {{ $chat['is_group'] ? 'crm-av--0' : 'crm-av--3' }}">
                                            @if($chat['is_group'])
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                                            @else
                                                {{ mb_strtoupper(mb_substr(ltrim($chat['name'], '+'), 0, 1, 'UTF-8')) }}
                                            @endif
                                        </div>
                                    @endif
                                    <div class="crm-row__info">
                                        <div class="flex items-center gap-2">
                                            <p class="crm-row__name">{{ $chat['name'] }}</p>
                                            @if($chat['unread'] > 0)
                                                <span class="crm-pill crm-pill--green text-[10px] py-0 px-1.5">{{ $chat['unread'] }} new</span>
                                            @endif
                                            @if($chat['is_group'])
                                                <span class="crm-pill crm-pill--indigo text-[10px] py-0 px-1.5">Group</span>
                                            @endif
                                        </div>
                                        @if(!empty($chat['tags']))
                                            <div class="flex items-center gap-1 flex-wrap mt-0.5">
                                                @foreach($chat['tags'] as $t)
                                                    @php $tStyle = $getTagStyle($t); @endphp
                                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[9px] font-semibold"
                                                          style="background: {{ $tStyle['bg'] }}; color: {{ $tStyle['text'] }};">
                                                        {{ $t }}
                                                    </span>
                                                @endforeach
                                            </div>
                                        @endif
                                        <p class="crm-row__email">
                                            @if($chat['last_type'] === 'image')
                                                <span class="inline-flex items-center gap-1 text-blue-600 font-medium"><svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg> Photo</span>
                                            @elseif($chat['last_type'] === 'video')
                                                <span class="inline-flex items-center gap-1 text-amber-600 font-medium"><svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2" ry="2"/></svg> Video</span>
                                            @elseif($chat['last_type'] === 'audio')
                                                <span class="inline-flex items-center gap-1 text-pink-600 font-medium"><svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 1a3 3 0 00-3 3v8a3 3 0 006 0V4a3 3 0 00-3-3z"/><path d="M19 10v2a7 7 0 01-14 0v-2"/><line x1="12" y1="19" x2="12" y2="23"/><line x1="8" y1="23" x2="16" y2="23"/></svg> Audio</span>
                                            @elseif($chat['last_type'] === 'document')
                                                <span class="inline-flex items-center gap-1 text-purple-600 font-medium"><svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/></svg> Document</span>
                                            @else
                                                {{ $chat['last_message'] ?: 'Conversation open' }}
                                            @endif
                                        </p>
                                    </div>
                                    <div class="flex items-center gap-3 flex-shrink-0">
                                        <span class="text-xs text-gray-400 whitespace-nowrap">{{ $chat['time'] }}</span>
                                        <a href="{{ route('chat', ['conversation' => $chat['id']]) }}" class="crm-btn crm-btn--outline text-xs py-1.5 px-3">
                                            Reply
                                        </a>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <div class="crm-empty">No active conversations yet</div>
                    @endif
                </section>

                {{-- Right Column: Lead Tags & Media Insights (+ Team Members for Admin) --}}
                <div class="crm-side-stack">
                    {{-- Side-by-side subgrid for Tags & Media --}}
                    <div class="crm-subgrid">
                        {{-- Lead Pipeline Tags --}}
                        <section class="crm-card" aria-label="Lead & Contact Tags">
                            <div class="crm-card__head">
                                <div>
                                    <h2 class="crm-card__title">Lead & Contact Tags</h2>
                                    <p class="crm-card__hint">
                                        @if(($totalTaggedEntities ?? 0) > 0)
                                            <span class="font-medium text-emerald-600">{{ number_format($totalTaggedEntities) }} tagged</span> · {{ number_format($totalContacts) }} contacts
                                        @else
                                            {{ number_format($totalContacts) }} total contacts
                                        @endif
                                    </p>
                                </div>
                                <a href="{{ route('chat') }}" class="crm-link" title="Open chat inbox">View in Chat →</a>
                            </div>
                            <div style="padding: 16px 20px;" class="space-y-3">
                                @if(!empty($tagCounts) && count($tagCounts) > 0)
                                    @php
                                        $totalTagOccurrences = max(1, array_sum($tagCounts));
                                    @endphp
                                    @foreach($tagCounts as $tagName => $count)
                                        @php
                                            $style = $getTagStyle($tagName);
                                            $pct = max(1, round(($count / $totalTagOccurrences) * 100));
                                        @endphp
                                        <a href="{{ route('chat', ['tag' => $tagName]) }}"
                                           class="group block p-1.5 -mx-1.5 rounded-lg hover:bg-gray-50/80 transition-colors"
                                           title="Filter {{ $tagName }} chats in Inbox">
                                            <div class="flex items-center justify-between text-xs mb-1">
                                                <span class="inline-flex items-center gap-1.5 font-semibold px-2 py-0.5 rounded-full text-[11px] group-hover:ring-1 group-hover:ring-black/5 transition-all" style="background: {{ $style['bg'] }}; color: {{ $style['text'] }};">
                                                    <span class="w-1.5 h-1.5 rounded-full" style="background: {{ $style['bar'] }};"></span>
                                                    {{ $tagName }}
                                                </span>
                                                <div class="flex items-center gap-1.5">
                                                    <span class="font-bold text-gray-700 text-xs">{{ $count }}</span>
                                                    <span class="text-gray-400 font-normal text-[11px]">({{ $pct }}%)</span>
                                                    <svg class="w-3 h-3 text-gray-400 opacity-0 group-hover:opacity-100 transition-opacity" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                                                    </svg>
                                                </div>
                                            </div>
                                            <div class="w-full bg-gray-100 rounded-full h-1.5 overflow-hidden">
                                                <div class="h-full rounded-full transition-all duration-300" style="width: {{ $pct }}%; background: {{ $style['bar'] }};"></div>
                                            </div>
                                        </a>
                                    @endforeach
                                @else
                                    <p class="text-xs text-gray-400 text-center py-2">No tags assigned yet. Tag contacts or chats in inbox to organize leads.</p>
                                @endif
                            </div>
                        </section>

                        {{-- Interaction Media Breakdown --}}
                        <section class="crm-card" aria-label="Interaction Media Distribution">
                            <div class="crm-card__head">
                                <div>
                                    <h2 class="crm-card__title">Interaction Media</h2>
                                    <p class="crm-card__hint">{{ number_format($totalAllMsgs) }} total interactions</p>
                                </div>
                            </div>
                            <div style="padding: 16px 20px;" class="space-y-3">
                                @php
                                    $mediaItems = [
                                        [
                                            'type'  => 'text',
                                            'label' => 'Text Messages',
                                            'color' => '#10B981',
                                            'bg'    => '#ECFDF5',
                                            'svg'   => '<svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/></svg>',
                                        ],
                                        [
                                            'type'  => 'image',
                                            'label' => 'Photos & Images',
                                            'color' => '#3B82F6',
                                            'bg'    => '#EFF6FF',
                                            'svg'   => '<svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>',
                                        ],
                                        [
                                            'type'  => 'video',
                                            'label' => 'Videos',
                                            'color' => '#F59E0B',
                                            'bg'    => '#FFFBEB',
                                            'svg'   => '<svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2" ry="2"/></svg>',
                                        ],
                                        [
                                            'type'  => 'document',
                                            'label' => 'Documents & PDF',
                                            'color' => '#8B5CF6',
                                            'bg'    => '#F5F3FF',
                                            'svg'   => '<svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>',
                                        ],
                                        [
                                            'type'  => 'audio',
                                            'label' => 'Voice & Audio',
                                            'color' => '#EC4899',
                                            'bg'    => '#FDF2F8',
                                            'svg'   => '<svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 1a3 3 0 00-3 3v8a3 3 0 006 0V4a3 3 0 00-3-3z"/><path d="M19 10v2a7 7 0 01-14 0v-2"/><line x1="12" y1="19" x2="12" y2="23"/><line x1="8" y1="23" x2="16" y2="23"/></svg>',
                                        ],
                                    ];
                                @endphp
                                @foreach($mediaItems as $item)
                                    @php
                                        $cnt = $mediaCounts[$item['type']] ?? 0;
                                        $pct = min(100, round(($cnt / $totalAllMsgs) * 100));
                                    @endphp
                                    <div>
                                        <div class="flex items-center justify-between text-xs mb-1.5">
                                            <span class="font-medium text-gray-700 flex items-center gap-2">
                                                <span class="w-5 h-5 rounded-md flex items-center justify-center flex-shrink-0" style="background: {{ $item['bg'] }}; color: {{ $item['color'] }};">
                                                    {!! $item['svg'] !!}
                                                </span>
                                                {{ $item['label'] }}
                                            </span>
                                            <span class="font-bold text-gray-800 text-xs">{{ $cnt }} <span class="text-gray-400 font-normal">({{ $pct }}%)</span></span>
                                        </div>
                                        <div class="w-full bg-gray-100 rounded-full h-1.5 overflow-hidden">
                                            <div class="h-full rounded-full transition-all duration-300" style="width: {{ $pct }}%; background: {{ $item['color'] }};"></div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </section>
                    </div>

                    @if($isAdmin)
                    {{-- Team members --}}
                    <section class="crm-card" aria-label="Team members">
                        <div class="crm-card__head">
                            <div>
                                <h2 class="crm-card__title">Team members</h2>
                                <p class="crm-card__hint">{{ $activeCount }} active of {{ $teamCount }}</p>
                            </div>
                            <a href="{{ route('team-management') }}" class="crm-link">Manage →</a>
                        </div>

                        @if($shownMembers->isNotEmpty())
                            <ul class="crm-list">
                                @foreach($shownMembers as $index => $member)
                                    @php
                                        $isBlocked = (bool) ($member['is_blocked'] ?? false);
                                        $isAdminRole = in_array($member['role'] ?? '', ['Super Admin', 'Admin'], true);
                                    @endphp
                                    <li class="crm-row {{ $isBlocked ? 'crm-row--blocked' : '' }}">
                                        <div class="crm-av crm-av--{{ $index % 6 }}">
                                            {{ $member['initials'] ?? '' }}
                                            @if(isset($member['id']))
                                                <span x-cloak
                                                      x-show="$store.presence && $store.presence.isOnline({{ (int) $member['id'] }})"
                                                      class="crm-av__online" title="Online"></span>
                                            @endif
                                        </div>
                                        <div class="crm-row__info">
                                            <p class="crm-row__name">{{ $member['name'] ?? '—' }}</p>
                                            <p class="crm-row__email">{{ $member['email'] ?? '' }}</p>
                                            
                                            {{-- Activity, Reply Rate & Avg Response Time --}}
                                            <div class="flex items-center gap-1.5 text-[11px] text-gray-500 mt-1 flex-wrap">
                                                <span class="text-gray-400 text-[10.5px]">
                                                    Active {{ !empty($member['last_active_at']) ? \Carbon\Carbon::parse($member['last_active_at'])->diffForHumans() : 'never' }}
                                                </span>
                                                <span class="text-gray-300">•</span>
                                                
                                                {{-- Reply Rate Badge --}}
                                                @php
                                                    $rateVal = $member['reply_rate'] ?? null;
                                                    $rateClass = $rateVal !== null && $rateVal >= 80 
                                                        ? 'text-emerald-700 bg-emerald-50 border-emerald-200/90' 
                                                        : ($rateVal !== null && $rateVal >= 50 
                                                            ? 'text-amber-700 bg-amber-50 border-amber-200/90' 
                                                            : 'text-gray-600 bg-gray-50 border-gray-200/90');
                                                    $iconColor = $rateVal !== null && $rateVal >= 80 ? 'text-emerald-600' : ($rateVal !== null && $rateVal >= 50 ? 'text-amber-500' : 'text-gray-400');
                                                @endphp
                                                <span class="inline-flex items-center gap-1 font-semibold {{ $rateClass }} px-1.5 py-0.5 rounded text-[10.5px] border shadow-2xs"
                                                      title="Reply Rate: percentage of inquiries and conversations replied">
                                                    <svg class="w-3 h-3 {{ $iconColor }}" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z" />
                                                    </svg>
                                                    <span>{{ $member['reply_rate_label'] ?? '—' }} Reply Rate</span>
                                                </span>

                                                {{-- Avg Reply Time --}}
                                                @if(!empty($member['avg_reply_time']))
                                                <span class="text-gray-300">•</span>
                                                <span class="inline-flex items-center gap-1 font-medium text-gray-700 bg-gray-50 border border-gray-200/90 px-1.5 py-0.5 rounded text-[10.5px] shadow-2xs"
                                                      title="Average response time to customer messages">
                                                    <svg class="w-3 h-3 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                                    </svg>
                                                    <span>Avg. {{ $member['avg_reply_time'] }}</span>
                                                </span>
                                                @endif

                                                {{-- Total Replies Sent --}}
                                                @if(isset($member['replies_count']) && $member['replies_count'] > 0)
                                                <span class="text-gray-300">•</span>
                                                <span class="text-gray-400 text-[10.5px]">
                                                    {{ $member['replies_count'] }} {{ \Illuminate\Support\Str::plural('reply', $member['replies_count']) }} sent
                                                </span>
                                                @endif
                                            </div>
                                        </div>
                                        <div class="crm-row__tags">
                                            @if($isAdminRole)
                                                <span class="crm-pill crm-pill--blue">Admin</span>
                                            @else
                                                <span class="crm-pill crm-pill--gray">Member</span>
                                            @endif
                                            @if($isBlocked)
                                                <span class="crm-pill crm-pill--red">Blocked</span>
                                            @endif
                                        </div>
                                    </li>
                                @endforeach
                            </ul>

                            @if($moreMembers > 0)
                                <div class="crm-foot">
                                    <a href="{{ route('team-management') }}" class="crm-link">View all · {{ $moreMembers }} more</a>
                                </div>
                            @endif
                        @else
                            <div class="crm-empty">
                                <strong>No team members yet</strong>
                                Invite your team from the management page.
                            </div>
                        @endif
                    </section>
                    @endif
                </div>
            </div>

        </div>
    </main>
    </div>{{-- END MAIN CONTENT (dashboard-disconnected-locked) --}}

    {{-- ══════════════════════════════════════════════════════════ --}}
    {{-- DEVICE DISCONNECTED OVERLAY (Frosted Glass Premium Modal)   --}}
    {{-- ══════════════════════════════════════════════════════════ --}}
    <div x-show="!isDeviceConnected"
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         @if($isDeviceConnected) style="display: none;" @endif
         wire:key="dashboard-device-disconnected-overlay"
         class="absolute inset-0 z-50 flex items-center justify-center p-4 bg-black/20 backdrop-blur-[2px] select-none">

        <div class="relative w-full max-w-md bg-white rounded-3xl shadow-2xl border border-gray-100 p-7 sm:p-8 text-center pointer-events-auto transform transition-all"
             style="filter: none !important; opacity: 1 !important;"
             x-transition:enter="transition ease-out duration-200 transform"
             x-transition:enter-start="scale-95 opacity-0"
             x-transition:enter-end="scale-100 opacity-100"
             x-transition:leave="transition ease-in duration-150 transform"
             x-transition:leave-start="scale-100 opacity-100"
             x-transition:leave-end="scale-95 opacity-0">

            {{-- Floating Pulsing Offline Icon Badge --}}
            <div class="relative w-16 h-16 rounded-2xl bg-gradient-to-br from-amber-50 to-orange-50 border border-amber-200/80 flex items-center justify-center mx-auto mb-4 shadow-sm">
                <span class="absolute -top-1 -right-1 flex h-3.5 w-3.5">
                    <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-rose-400 opacity-75"></span>
                    <span class="relative inline-flex rounded-full h-3.5 w-3.5 bg-rose-500 border-2 border-white"></span>
                </span>
                <svg class="w-8 h-8 text-amber-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" />
                </svg>
            </div>

            {{-- Offline Tag --}}
            <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-amber-50 border border-amber-200/80 text-[11px] font-bold text-amber-800 mb-2.5">
                <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span>
                WhatsApp Offline
            </div>

            {{-- Title --}}
            <h3 class="text-lg sm:text-xl font-extrabold text-gray-900 tracking-tight mb-2">
                WhatsApp Disconnected
            </h3>

            {{-- Description --}}
            <p class="text-xs sm:text-sm text-gray-500 leading-relaxed mb-6">
                Your WhatsApp device is currently offline. Connect your device in Settings to sync live messaging metrics, chats, and team activities.
            </p>

            {{-- Action Buttons --}}
            <div class="flex items-center justify-center gap-2.5 w-full">
                @if ($isAdmin)
                    <a href="{{ route('settings') }}" wire:navigate
                       class="flex-1 inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-gradient-to-r from-emerald-600 via-[#00A884] to-teal-700 hover:from-emerald-700 hover:to-[#008f6f] text-white font-bold text-xs sm:text-sm transition-all shadow-md shadow-emerald-600/25 hover:shadow-lg hover:shadow-emerald-600/35 cursor-pointer">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1" />
                        </svg>
                        <span>Connect in Settings</span>
                    </a>
                @else
                    <p class="text-xs text-gray-400 font-medium">Contact your administrator to connect the WhatsApp device.</p>
                @endif

                <button wire:click="checkConnectionStatus"
                        type="button"
                        class="inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-xl bg-gray-100 hover:bg-gray-200 text-gray-700 font-bold text-xs sm:text-sm transition-colors cursor-pointer">
                    <svg wire:loading.remove wire:target="checkConnectionStatus" class="w-4 h-4 text-gray-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                    </svg>
                    <svg wire:loading wire:target="checkConnectionStatus" class="w-4 h-4 text-gray-600 animate-spin" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                    </svg>
                    <span>Retry</span>
                </button>
            </div>

            {{-- Subtle Reconnection Hint --}}
            <div class="mt-5 pt-3.5 border-t border-gray-100 flex items-center justify-center gap-1.5 text-[11px] text-gray-400">
                <svg class="w-3.5 h-3.5 text-emerald-500 animate-pulse" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                </svg>
                <span>Auto-reconnects when your device is linked</span>
            </div>
        </div>
    </div>
</div>