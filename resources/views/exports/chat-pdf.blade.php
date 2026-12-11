<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"/>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
<title>WhatsApp Chat Export</title>
<style>
    /* ── Page Setup ──────────────────────────────────────────────── */
    @page {
        margin: 13mm 12mm 19mm 12mm;
    }

    body {
        font-family: DejaVu Sans, sans-serif;
        font-size: 9.5px;
        color: #1e293b;
        line-height: 1.45;
        background: #ffffff;
        margin: 0;
        padding: 0;
    }

    h1, h2, h3, p, ul, ol, div, table, tr, td {
        box-sizing: border-box;
    }

    a {
        color: #075E54;
        text-decoration: none;
    }

    /* ── Fixed Page Footer (sits inside @page bottom margin) ─────── */
    .page-footer {
        position: fixed;
        bottom: -12mm;
        left: 0;
        right: 0;
        height: 9mm;
        border-top: 1px solid #e2e8f0;
        padding-top: 5px;
        font-size: 7.5px;
        color: #94a3b8;
    }
    .page-footer-table {
        width: 100%;
        border-collapse: collapse;
    }
    .page-footer-left {
        text-align: left;
    }
    .page-footer-right {
        text-align: right;
    }

    /* ── Cover Masthead ──────────────────────────────────────────── */
    .masthead {
        background: #075E54;
        border-bottom: 3px solid #00A884;
        border-radius: 7px;
        color: #ffffff;
        padding: 13px 16px;
        margin-bottom: 12px;
    }
    .masthead-table {
        width: 100%;
        border-collapse: collapse;
    }
    .masthead-eyebrow {
        font-size: 7px;
        font-weight: bold;
        letter-spacing: 1.2px;
        text-transform: uppercase;
        color: #a7f3d0;
    }
    .masthead-title {
        font-size: 15px;
        font-weight: bold;
        color: #ffffff;
        margin-top: 2px;
    }
    .masthead-meta {
        text-align: right;
        vertical-align: middle;
        font-size: 8px;
        color: #d1fae5;
        line-height: 1.55;
    }
    .masthead-meta strong {
        color: #ffffff;
    }

    /* ── Conversation Section ────────────────────────────────────── */
    .conversation {
        margin-bottom: 16px;
    }
    .conv-divider {
        border-top: 1px dashed #cbd5e1;
        margin: 16px 0;
    }

    /* Conversation Header Card */
    .conv-card {
        background: #f8fdfb;
        border: 1px solid #cceae2;
        border-left: 4px solid #00A884;
        border-radius: 6px;
        padding: 9px 12px;
        margin-bottom: 10px;
        page-break-inside: avoid;
        page-break-after: avoid;
    }
    .conv-card-table {
        width: 100%;
        border-collapse: collapse;
    }
    .conv-avatar {
        width: 34px;
        height: 34px;
        border-radius: 17px;
        background: #075E54;
        color: #ffffff;
        font-size: 11px;
        font-weight: bold;
        text-align: center;
        vertical-align: middle;
    }
    .conv-name {
        font-size: 11.5px;
        font-weight: bold;
        color: #0f172a;
    }
    .conv-sub {
        font-size: 8px;
        color: #64748b;
        margin-top: 2px;
    }
    .conv-tags {
        margin-top: 4px;
    }
    .conv-tag {
        display: inline-block;
        font-size: 7px;
        font-weight: bold;
        color: #0f766e;
        background: #e6f7f3;
        border: 1px solid #b5e7dc;
        border-radius: 3px;
        padding: 1px 5px;
        margin-right: 3px;
    }
    .status-badge {
        display: inline-block;
        padding: 2px 8px;
        border-radius: 9px;
        font-size: 7px;
        font-weight: bold;
        letter-spacing: 0.4px;
        text-transform: uppercase;
    }
    .status-open {
        background: #dcfce7;
        color: #166534;
        border: 1px solid #86efac;
    }
    .status-closed {
        background: #f1f5f9;
        color: #475569;
        border: 1px solid #cbd5e1;
    }

    /* ── Date Separator ──────────────────────────────────────────── */
    .date-sep-wrap {
        text-align: center;
        margin: 10px 0 8px 0;
        page-break-inside: avoid;
        page-break-after: avoid;
    }
    .date-sep-pill {
        display: inline-block;
        background: #eef2f6;
        border: 1px solid #dce3ec;
        color: #475569;
        font-size: 7.5px;
        font-weight: bold;
        padding: 2px 11px;
        border-radius: 10px;
    }

    /* ── Message Row (2-column DomPDF-safe table) ────────────────── */
    .msg-row-table {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 6px;
    }
    .msg-keep-together {
        page-break-inside: avoid;
    }

    /* Inner shrink-wrap table for authentic WhatsApp bubbles */
    .bubble-table {
        border-collapse: separate;
        border-spacing: 0;
        width: auto;
        max-width: 100%;
    }
    .bubble-cell {
        padding: 0;
        vertical-align: top;
        text-align: left;
    }
    .bubble-box {
        padding: 7px 11px 6px 11px;
    }

    /* Inbound Bubble (Left - Clean Light Card) */
    .bubble-in {
        background: #f4f6f8;
        border: 1px solid #e2e8f0;
        border-radius: 3px 10px 10px 10px;
        color: #0f172a;
    }

    /* Outbound Bubble (Right - Classic WhatsApp Mint) */
    .bubble-out {
        background: #e7f9ed;
        border: 1px solid #b9e6c9;
        border-radius: 10px 3px 10px 10px;
        color: #0f172a;
    }

    /* Internal Team Note (Centered - Soft Amber) */
    .bubble-note {
        background: #fffbeb;
        border: 1px dashed #f59e0b;
        border-radius: 8px;
        color: #78350f;
    }

    /* Sender Header */
    .msg-sender {
        font-size: 7.8px;
        font-weight: bold;
        margin-bottom: 3px;
    }
    .sender-in   { color: #075E54; }
    .sender-out  { color: #047857; }
    .sender-note { color: #b45309; }

    .internal-pill {
        display: inline-block;
        font-size: 6.5px;
        font-weight: bold;
        text-transform: uppercase;
        background: #fde68a;
        color: #92400e;
        padding: 1px 5px;
        border-radius: 3px;
        margin-left: 4px;
    }

    /* Body Text */
    .msg-body {
        font-size: 9px;
        line-height: 1.45;
        color: #1e293b;
        word-wrap: break-word;
        word-break: break-word;
        white-space: pre-wrap;
    }
    .msg-deleted {
        font-style: italic;
        color: #94a3b8;
        font-size: 8.5px;
    }

    /* ── Embedded Image & Sticker Media ──────────────────────────── */
    .media-img-box {
        margin-top: 2px;
        margin-bottom: 4px;
    }
    .media-img {
        display: block;
        max-width: 230px;
        max-height: 220px;
        width: auto;
        height: auto;
        border-radius: 5px;
        border: 1px solid #cbd5e1;
        background: #ffffff;
    }
    .media-sticker {
        display: block;
        max-width: 115px;
        max-height: 115px;
        width: auto;
        height: auto;
    }
    .media-caption-gap {
        margin-top: 4px;
    }

    /* ── Rich Attachment Cards (Document / Video / Audio / Fallback) ─ */
    .attach-card {
        background: #ffffff;
        border: 1px solid #d5e2dc;
        border-radius: 6px;
        padding: 6px 8px;
        margin-top: 2px;
        margin-bottom: 4px;
        min-width: 175px;
    }
    .attach-card-video {
        background: #0f172a;
        border: 1px solid #334155;
        color: #f8fafc;
    }
    .attach-table {
        width: 100%;
        border-collapse: collapse;
    }
    .attach-badge-cell {
        width: 38px;
        vertical-align: middle;
        padding-right: 8px;
    }
    .attach-badge {
        display: block;
        width: 34px;
        padding: 5px 0;
        text-align: center;
        border-radius: 5px;
        font-size: 6.8px;
        font-weight: bold;
        color: #ffffff;
        letter-spacing: 0.3px;
    }
    .badge-pdf   { background: #dc2626; }
    .badge-doc   { background: #2563eb; }
    .badge-xls   { background: #15803d; }
    .badge-zip   { background: #d97706; }
    .badge-img   { background: #0d9488; }
    .badge-vid   { background: #00A884; }
    .badge-aud   { background: #059669; }
    .badge-loc   { background: #e11d48; }
    .badge-poll  { background: #7c3aed; }
    .badge-file  { background: #475569; }

    .attach-info-cell {
        vertical-align: middle;
        text-align: left;
    }
    .attach-name {
        font-size: 8.3px;
        font-weight: bold;
        color: #0f172a;
        word-break: break-all;
    }
    .attach-card-video .attach-name {
        color: #ffffff;
    }
    .attach-meta {
        font-size: 7.2px;
        color: #64748b;
        margin-top: 1px;
    }
    .attach-card-video .attach-meta {
        color: #cbd5e1;
    }
    .attach-link {
        display: inline-block;
        margin-top: 2px;
        font-size: 7.2px;
        font-weight: bold;
        color: #00A884;
    }
    .attach-card-video .attach-link {
        color: #5eead4;
    }

    /* Video Thumbnail Strip */
    .video-thumb-wrap {
        border: 1px solid #334155;
        border-radius: 6px;
        overflow: hidden;
        background: #0f172a;
        margin-top: 2px;
        margin-bottom: 4px;
    }
    .video-thumb-bar {
        padding: 4px 8px;
        font-size: 7.5px;
        color: #e2e8f0;
        background: #0f172a;
    }
    .video-tag {
        display: inline-block;
        background: #00A884;
        color: #ffffff;
        font-size: 6.5px;
        font-weight: bold;
        padding: 1px 5px;
        border-radius: 3px;
        margin-right: 4px;
    }

    /* Poll Options */
    .poll-list {
        margin-top: 4px;
        padding-left: 12px;
        font-size: 8px;
        color: #334155;
    }
    .poll-list li {
        margin-bottom: 1px;
    }

    /* ── Message Footer (Time + Status Checkmarks) ───────────────── */
    .msg-meta {
        margin-top: 4px;
        font-size: 7px;
        color: #64748b;
        text-align: right;
        white-space: nowrap;
    }
    .tick-read      { color: #0284c7; font-weight: bold; }
    .tick-delivered { color: #64748b; font-weight: bold; }
    .tick-sent      { color: #94a3b8; }
    .tick-failed    { color: #dc2626; font-weight: bold; }

    .no-messages {
        text-align: center;
        color: #94a3b8;
        font-size: 9px;
        padding: 16px;
        font-style: italic;
        border: 1px dashed #cbd5e1;
        border-radius: 6px;
    }
</style>
</head>
<body>

@php
    $totalConversations = count($conversations);
    $totalMessages = collect($conversations)->sum(fn($c) => count($c['messages']));
    $generatedAt = now()->format('M j, Y · g:i A');
@endphp

{{-- ── Fixed Repeating Page Footer ─────────────────────────────── --}}
<div class="page-footer">
    <table class="page-footer-table">
        <tr>
            <td class="page-footer-left">
                WhatsApp Business CRM &nbsp;&middot;&nbsp; Chat Transcript Export
            </td>
            <td class="page-footer-right">
                Generated {{ $generatedAt }} &nbsp;&middot;&nbsp; {{ $totalConversations }} conversation{{ $totalConversations !== 1 ? 's' : '' }}
            </td>
        </tr>
    </table>
</div>

{{-- ── Report Masthead ─────────────────────────────────────────── --}}
<div class="masthead">
    <table class="masthead-table">
        <tr>
            <td style="vertical-align: middle;">
                <div class="masthead-eyebrow">WhatsApp Business CRM</div>
                <div class="masthead-title">Chat Transcript Export</div>
            </td>
            <td class="masthead-meta">
                <div>Generated: <strong>{{ $generatedAt }}</strong></div>
                <div>
                    <strong>{{ $totalConversations }}</strong> conversation{{ $totalConversations !== 1 ? 's' : '' }}
                    &nbsp;&middot;&nbsp;
                    <strong>{{ $totalMessages }}</strong> message{{ $totalMessages !== 1 ? 's' : '' }}
                </div>
            </td>
        </tr>
    </table>
</div>

{{-- ── Conversations Loop ──────────────────────────────────────── --}}
@foreach($conversations as $convIndex => $conv)

    @if($convIndex > 0)
        <div class="conv-divider"></div>
    @endif

    <div class="conversation">

        {{-- Conversation Summary Card --}}
        <div class="conv-card">
            <table class="conv-card-table">
                <tr>
                    <td style="width: 44px; vertical-align: middle;">
                        <table cellpadding="0" cellspacing="0" style="border-collapse: separate; width: 34px; height: 34px;">
                            <tr>
                                <td class="conv-avatar">{{ $conv['contact']['initials'] ?? 'WA' }}</td>
                            </tr>
                        </table>
                    </td>
                    <td style="vertical-align: middle;">
                        <div class="conv-name">
                            {{ $conv['contact']['name'] ?? 'Unknown Contact' }}
                            @if(!empty($conv['is_group']))
                                <span style="font-size: 7.5px; color: #0f766e; font-weight: normal;">(Group)</span>
                            @endif
                        </div>
                        <div class="conv-sub">
                            @if(!empty($conv['contact']['phone']))
                                {{ $conv['contact']['phone'] }} &nbsp;&middot;&nbsp;
                            @endif
                            Conversation #{{ $conv['id'] }}
                            @if(!empty($conv['started_at']))
                                &nbsp;&middot;&nbsp; Started {{ $conv['started_at'] }}
                            @endif
                            &nbsp;&middot;&nbsp; {{ count($conv['messages']) }} message{{ count($conv['messages']) !== 1 ? 's' : '' }}
                        </div>
                        @if(!empty($conv['contact']['tags']))
                            <div class="conv-tags">
                                @foreach($conv['contact']['tags'] as $tag)
                                    @if(is_string($tag) && trim($tag) !== '')
                                        <span class="conv-tag">{{ $tag }}</span>
                                    @endif
                                @endforeach
                            </div>
                        @endif
                    </td>
                    <td style="width: 72px; text-align: right; vertical-align: top;">
                        @php $isOpen = strtolower((string) ($conv['status'] ?? '')) === 'open'; @endphp
                        <span class="status-badge {{ $isOpen ? 'status-open' : 'status-closed' }}">
                            {{ strtoupper((string) ($conv['status'] ?? 'OPEN')) }}
                        </span>
                    </td>
                </tr>
            </table>
        </div>

        {{-- Messages Timeline --}}
        @php $lastDateKey = null; @endphp

        @forelse($conv['messages'] as $msg)
            @php
                $isInternal = !empty($msg['is_internal']);
                $isOutbound = !$isInternal && ($msg['direction'] ?? 'inbound') === 'outbound';
                $media      = $msg['media'] ?? null;
                $location   = $msg['location'] ?? null;
                $poll       = $msg['poll'] ?? null;
                $bodyText   = $msg['body'] ?? '';
                $keepSafe   = mb_strlen($bodyText) < 600;
                $dateKey    = $msg['date_key'] ?? '';

                // Badge colour helper for documents
                $extUpper = strtoupper((string) ($media['ext'] ?? 'FILE'));
                $docBadgeClass = match (true) {
                    $extUpper === 'PDF'                                      => 'badge-pdf',
                    in_array($extUpper, ['DOC', 'DOCX', 'RTF'], true)        => 'badge-doc',
                    in_array($extUpper, ['XLS', 'XLSX', 'CSV'], true)        => 'badge-xls',
                    in_array($extUpper, ['ZIP', 'RAR', '7Z', 'TAR'], true)   => 'badge-zip',
                    default                                                  => 'badge-file',
                };
            @endphp

            {{-- Date Pill Divider --}}
            @if($dateKey !== '' && $dateKey !== $lastDateKey)
                @php $lastDateKey = $dateKey; @endphp
                <div class="date-sep-wrap">
                    <span class="date-sep-pill">{{ $msg['date_label'] }}</span>
                </div>
            @endif

            {{-- Message Row --}}
            <table class="msg-row-table {{ $keepSafe ? 'msg-keep-together' : '' }}" cellpadding="0" cellspacing="0">
                <tr>
                    @if($isInternal)
                        <td style="width: 8%;"></td>
                        <td style="width: 84%; vertical-align: top;">
                    @elseif($isOutbound)
                        <td style="width: 24%;"></td>
                        <td style="width: 76%; vertical-align: top; text-align: right;">
                    @else
                        <td style="width: 76%; vertical-align: top; text-align: left;">
                    @endif

                        {{-- Shrink-wrap Bubble Table --}}
                        <table class="bubble-table" @if($isOutbound) align="right" style="margin-left: auto;" @elseif($isInternal) style="width: 100%;" @endif cellpadding="0" cellspacing="0">
                            <tr>
                                <td class="bubble-cell">
                                    <div class="bubble-box {{ $isInternal ? 'bubble-note' : ($isOutbound ? 'bubble-out' : 'bubble-in') }}">

                                    {{-- Sender Label --}}
                                    <div class="msg-sender {{ $isInternal ? 'sender-note' : ($isOutbound ? 'sender-out' : 'sender-in') }}">
                                        {{ $msg['sender'] }}
                                        @if($isInternal)
                                            <span class="internal-pill">Internal Note</span>
                                        @endif
                                    </div>

                                    {{-- Deleted Message --}}
                                    @if(!empty($msg['is_deleted']))
                                        <div class="msg-deleted">{{ $bodyText ?: 'This message was deleted.' }}</div>
                                    @else

                                        {{-- 1. Embedded Image or Sticker --}}
                                        @if($media && in_array($media['category'], ['image', 'sticker'], true))
                                            @if(!empty($media['data_uri']))
                                                <div class="media-img-box">
                                                    <img src="{{ $media['data_uri'] }}"
                                                         alt="{{ $media['filename'] }}"
                                                         class="{{ $media['category'] === 'sticker' ? 'media-sticker' : 'media-img' }}"/>
                                                </div>
                                            @else
                                                <div class="attach-card">
                                                    <table class="attach-table">
                                                        <tr>
                                                            <td class="attach-badge-cell">
                                                                <span class="attach-badge badge-img">{{ $media['category'] === 'sticker' ? 'STKR' : 'IMG' }}</span>
                                                            </td>
                                                            <td class="attach-info-cell">
                                                                <div class="attach-name">{{ $media['filename'] }}</div>
                                                                <div class="attach-meta">
                                                                    {{ $media['category'] === 'sticker' ? 'Sticker' : 'Image' }}
                                                                    @if(!empty($media['size_label'])) &middot; {{ $media['size_label'] }} @endif
                                                                </div>
                                                                @if(!empty($media['url']))
                                                                    <a href="{{ $media['url'] }}" class="attach-link">Open image &rarr;</a>
                                                                @endif
                                                            </td>
                                                        </tr>
                                                    </table>
                                                </div>
                                            @endif

                                        {{-- 2. Video (with Thumbnail or Sleek Dark Card) --}}
                                        @elseif($media && $media['category'] === 'video')
                                            @if(!empty($media['data_uri']))
                                                <div class="video-thumb-wrap">
                                                    <img src="{{ $media['data_uri'] }}" alt="{{ $media['filename'] }}" class="media-img" style="border: none; border-radius: 0;"/>
                                                    <div class="video-thumb-bar">
                                                        <span class="video-tag">VIDEO</span>
                                                        {{ $media['filename'] }}
                                                        @if(!empty($media['size_label'])) &middot; {{ $media['size_label'] }} @endif
                                                    </div>
                                                </div>
                                            @else
                                                <div class="attach-card attach-card-video">
                                                    <table class="attach-table">
                                                        <tr>
                                                            <td class="attach-badge-cell">
                                                                <span class="attach-badge badge-vid">VIDEO</span>
                                                            </td>
                                                            <td class="attach-info-cell">
                                                                <div class="attach-name">{{ $media['filename'] }}</div>
                                                                <div class="attach-meta">
                                                                    Video Attachment
                                                                    @if(!empty($media['size_label'])) &middot; {{ $media['size_label'] }} @endif
                                                                </div>
                                                                @if(!empty($media['url']))
                                                                    <a href="{{ $media['url'] }}" class="attach-link">Open video &rarr;</a>
                                                                @endif
                                                            </td>
                                                        </tr>
                                                    </table>
                                                </div>
                                            @endif

                                        {{-- 3. Audio / Voice Note --}}
                                        @elseif($media && $media['category'] === 'audio')
                                            <div class="attach-card">
                                                <table class="attach-table">
                                                    <tr>
                                                        <td class="attach-badge-cell">
                                                            <span class="attach-badge badge-aud">AUDIO</span>
                                                        </td>
                                                        <td class="attach-info-cell">
                                                            <div class="attach-name">{{ $media['filename'] }}</div>
                                                            <div class="attach-meta">
                                                                Voice / Audio Message
                                                                @if(!empty($media['size_label'])) &middot; {{ $media['size_label'] }} @endif
                                                            </div>
                                                            @if(!empty($media['url']))
                                                                <a href="{{ $media['url'] }}" class="attach-link">Listen to audio &rarr;</a>
                                                            @endif
                                                        </td>
                                                    </tr>
                                                </table>
                                            </div>

                                        {{-- 4. Document (PDF / DOCX / XLSX / Generic File) --}}
                                        @elseif($media && $media['category'] === 'document')
                                            <div class="attach-card">
                                                <table class="attach-table">
                                                    <tr>
                                                        <td class="attach-badge-cell">
                                                            <span class="attach-badge {{ $docBadgeClass }}">{{ substr($extUpper, 0, 4) }}</span>
                                                        </td>
                                                        <td class="attach-info-cell">
                                                            <div class="attach-name">{{ $media['filename'] }}</div>
                                                            <div class="attach-meta">
                                                                {{ $extUpper }} Document
                                                                @if(!empty($media['size_label'])) &middot; {{ $media['size_label'] }} @endif
                                                            </div>
                                                            @if(!empty($media['url']))
                                                                <a href="{{ $media['url'] }}" class="attach-link">Open document &rarr;</a>
                                                            @endif
                                                        </td>
                                                    </tr>
                                                </table>
                                            </div>
                                        @endif

                                        {{-- 5. Location Card --}}
                                        @if($location)
                                            <div class="attach-card">
                                                <table class="attach-table">
                                                    <tr>
                                                        <td class="attach-badge-cell">
                                                            <span class="attach-badge badge-loc">MAP</span>
                                                        </td>
                                                        <td class="attach-info-cell">
                                                            <div class="attach-name">{{ $location['name'] ?: 'Shared Location' }}</div>
                                                            @if(!empty($location['address']))
                                                                <div class="attach-meta">{{ $location['address'] }}</div>
                                                            @endif
                                                            <div class="attach-meta">Lat: {{ $location['latitude'] }}, Lng: {{ $location['longitude'] }}</div>
                                                        </td>
                                                    </tr>
                                                </table>
                                            </div>
                                        @endif

                                        {{-- 6. Poll Card --}}
                                        @if($poll)
                                            <div class="attach-card">
                                                <table class="attach-table">
                                                    <tr>
                                                        <td class="attach-badge-cell">
                                                            <span class="attach-badge badge-poll">POLL</span>
                                                        </td>
                                                        <td class="attach-info-cell">
                                                            <div class="attach-name">{{ $poll['question'] }}</div>
                                                            @if(!empty($poll['options']))
                                                                <ul class="poll-list">
                                                                    @foreach($poll['options'] as $opt)
                                                                        <li>{{ is_array($opt) ? ($opt['name'] ?? $opt['title'] ?? '') : $opt }}</li>
                                                                    @endforeach
                                                                </ul>
                                                            @endif
                                                        </td>
                                                    </tr>
                                                </table>
                                            </div>
                                        @endif

                                        {{-- Message Body / Caption --}}
                                        @if($bodyText !== '')
                                            <div class="msg-body {{ ($media || $location || $poll) ? 'media-caption-gap' : '' }}">{{ $bodyText }}</div>
                                        @elseif(!$media && !$location && !$poll)
                                            <div class="msg-deleted">(empty message)</div>
                                        @endif

                                    @endif

                                    {{-- Message Timestamp & Delivery Checks --}}
                                    <div class="msg-meta">
                                        {{ $msg['time_label'] ?: $msg['timestamp'] }}
                                        @if($isOutbound)
                                            @if($msg['status'] === 'read')
                                                &nbsp;<span class="tick-read">&#10003;&#10003;</span>
                                            @elseif($msg['status'] === 'delivered')
                                                &nbsp;<span class="tick-delivered">&#10003;&#10003;</span>
                                            @elseif($msg['status'] === 'sent')
                                                &nbsp;<span class="tick-sent">&#10003;</span>
                                            @elseif($msg['status'] === 'failed')
                                                &nbsp;<span class="tick-failed">Failed</span>
                                            @endif
                                        @endif
                                    </div>

                                    </div>
                                </td>
                            </tr>
                        </table>

                    @if($isInternal)
                        </td>
                        <td style="width: 8%;"></td>
                    @elseif($isOutbound)
                        </td>
                    @else
                        </td>
                        <td style="width: 24%;"></td>
                    @endif
                </tr>
            </table>

        @empty
            <div class="no-messages">No messages found in this conversation for the selected period.</div>
        @endforelse

    </div>

@endforeach

{{-- ── Dynamic Page X of Y via DomPDF Canvas ───────────────────── --}}
<script type="text/php">
    if (isset($pdf)) {
        $font = $fontMetrics->getFont("DejaVu Sans", "normal");
        $size = 7.5;
        $color = [0.58, 0.64, 0.72];
        $text = "Page {PAGE_NUM} of {PAGE_COUNT}";
        $width = $fontMetrics->get_text_width("Page 10 of 10", $font, $size);
        $pdf->page_text($pdf->get_width() / 2 - ($width / 2), $pdf->get_height() - 41, $text, $font, $size, $color);
    }
</script>

</body>
</html>
