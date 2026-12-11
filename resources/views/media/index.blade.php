@extends('layouts.whatsapp')

@section('content')
{{-- Flatpickr --}}
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>

<style>
/* ══════════════════════════════════════════════════════════════════
   Media Library — Classic CRM Aesthetics & High Performance
══════════════════════════════════════════════════════════════════ */
.ml-page {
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
    --radius: 16px;
    --shadow: 0 1px 3px rgba(0, 0, 0, 0.04), 0 4px 16px -2px rgba(0, 0, 0, 0.05);
    --shadow-hover: 0 8px 24px -4px rgba(0, 0, 0, 0.08), 0 2px 8px -2px rgba(0, 0, 0, 0.04);

    font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, system-ui, sans-serif;
    -webkit-font-smoothing: antialiased;
    background: var(--bg);
}

/* ── Type Filter Pills ── */
.ml-pill-tab {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 7px 14px;
    border-radius: 12px;
    font-size: 0.75rem;
    font-weight: 700;
    cursor: pointer;
    border: 1px solid #E2E8F0;
    background: #FFFFFF;
    color: #64748B;
    transition: all 0.2s cubic-bezier(0.16, 1, 0.3, 1);
    user-select: none;
    box-shadow: 0 1px 2px rgba(0,0,0,0.03);
}
.ml-pill-tab:hover {
    background: #F8FAFC;
    color: #1E293B;
    border-color: #CBD5E1;
    transform: translateY(-1px);
}
.ml-pill-tab.active {
    background: #16A34A;
    border-color: #16A34A;
    color: #FFFFFF;
    box-shadow: 0 4px 12px rgba(22, 163, 74, 0.25);
}

/* ── Search & Filter Controls ── */
.ml-search-wrap {
    position: relative;
    width: 260px;
}
.ml-search-input {
    width: 100%;
    height: 38px;
    padding: 0 32px 0 36px;
    background: #FFFFFF;
    border: 1px solid #E2E8F0;
    border-radius: 12px;
    font-size: 0.8rem;
    font-weight: 600;
    color: #1E293B;
    outline: none;
    box-shadow: 0 1px 2px rgba(0,0,0,0.03);
    transition: all 0.2s;
}
.ml-search-input:focus {
    border-color: #16A34A;
    box-shadow: 0 0 0 3px rgba(22, 163, 74, 0.12);
}
.ml-search-icon {
    position: absolute;
    left: 11px;
    top: 50%;
    transform: translateY(-50%);
    width: 15px;
    height: 15px;
    color: #94A3B8;
    pointer-events: none;
}
.ml-search-clear {
    position: absolute;
    right: 10px;
    top: 50%;
    transform: translateY(-50%);
    width: 18px;
    height: 18px;
    border-radius: 50%;
    background: #F1F5F9;
    color: #64748B;
    display: none;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: background 0.15s;
}
.ml-search-clear:hover { background: #E2E8F0; color: #EF4444; }
.ml-search-clear.visible { display: flex; }

/* ── Autocomplete Dropdown ── */
.autocomplete-box {
    position: absolute;
    top: calc(100% + 8px);
    left: 0;
    width: 320px;
    max-height: 320px;
    background: #FFFFFF;
    border: 1px solid #E2E8F0;
    border-radius: 14px;
    box-shadow: 0 16px 36px rgba(0, 0, 0, 0.1), 0 2px 6px rgba(0, 0, 0, 0.04);
    overflow-y: auto;
    z-index: 1000;
    display: none;
    padding: 6px;
}
.ac-header {
    padding: 6px 10px 8px;
    font-size: 0.65rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: #94A3B8;
    border-bottom: 1px solid #F1F5F9;
}
.autocomplete-item {
    padding: 8px 10px;
    display: flex;
    align-items: center;
    gap: 10px;
    cursor: pointer;
    border-radius: 10px;
    transition: all 0.15s;
}
.autocomplete-item:hover {
    background: #F8FAFC;
    transform: translateX(2px);
}
.ac-icon {
    width: 32px;
    height: 32px;
    border-radius: 8px;
    background: #F1F5F9;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #64748B;
    flex-shrink: 0;
}
.autocomplete-item:hover .ac-icon {
    background: #ECFDF5;
    color: #16A34A;
}
.ac-name {
    font-size: 0.82rem;
    font-weight: 700;
    color: #1E293B;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.ac-phone {
    font-size: 0.7rem;
    color: #94A3B8;
}

/* ── Date Range Button ── */
.ml-date-btn {
    display: flex;
    align-items: center;
    gap: 8px;
    height: 38px;
    padding: 0 14px;
    background: #FFFFFF;
    border: 1px solid #E2E8F0;
    border-radius: 12px;
    font-size: 0.8rem;
    font-weight: 600;
    color: #64748B;
    cursor: pointer;
    box-shadow: 0 1px 2px rgba(0,0,0,0.03);
    transition: all 0.2s;
    user-select: none;
    min-width: 210px;
}
.ml-date-btn:hover {
    border-color: #16A34A;
    color: #1E293B;
}
.ml-date-btn.active {
    border-color: #16A34A;
    box-shadow: 0 0 0 3px rgba(22, 163, 74, 0.1);
    color: #1E293B;
}
.ml-date-label { flex: 1; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.ml-date-clear {
    width: 16px;
    height: 16px;
    border-radius: 50%;
    background: #F1F5F9;
    display: none;
    align-items: center;
    justify-content: center;
    color: #64748B;
    flex-shrink: 0;
}
.ml-date-clear:hover { background: #E2E8F0; color: #EF4444; }
.ml-date-clear.visible { display: flex; }

#media-sort {
    -webkit-appearance: none !important;
    -moz-appearance: none !important;
    appearance: none !important;
    background-image: none !important;
}
#media-sort::-ms-expand {
    display: none;
}

/* ── Media Card Styling (Classic & High-Performance) ── */
.ml-card {
    background: #FFFFFF;
    border: 1px solid #E8EAED;
    border-radius: 16px;
    overflow: hidden;
    box-shadow: 0 1px 3px rgba(0,0,0,0.03), 0 4px 12px -2px rgba(0,0,0,0.04);
    transition: transform 0.22s cubic-bezier(0.16, 1, 0.3, 1), box-shadow 0.22s cubic-bezier(0.16, 1, 0.3, 1), border-color 0.15s ease;
    cursor: pointer;
    display: flex;
    flex-direction: column;
    position: relative;
}
.ml-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 8px 24px -4px rgba(0, 0, 0, 0.08), 0 2px 6px -1px rgba(0, 0, 0, 0.03);
    border-color: #A7F3D0;
}
.ml-card-select-btn {
    position: absolute;
    top: 8px;
    left: 8px;
    z-index: 25;
    background: rgba(255, 255, 255, 0.94);
    backdrop-filter: blur(4px);
    border: 1px solid rgba(0, 0, 0, 0.12);
    border-radius: 7px;
    width: 24px;
    height: 24px;
    display: flex;
    align-items: center;
    justify-content: center;
    box-shadow: 0 1px 3px rgba(0,0,0,0.12);
    cursor: pointer;
    transition: transform 0.15s ease, background-color 0.15s ease, border-color 0.15s ease;
}
.ml-card-select-btn:hover {
    transform: scale(1.08);
    background: #ffffff;
    border-color: #00A884;
}
.ml-card.is-selected .ml-card-select-btn {
    background: #ffffff;
    border-color: #00A884;
    box-shadow: 0 0 0 1px #00A884, 0 2px 6px rgba(0, 168, 132, 0.25);
}
.ml-card.is-selected {
    border-color: #00A884 !important;
    box-shadow: 0 0 0 2px #00A884, 0 6px 18px rgba(0, 168, 132, 0.18) !important;
}

/* Card Preview Area */
.ml-card-thumb {
    position: relative;
    width: 100%;
    aspect-ratio: 4 / 3;
    background: #F8FAFC;
    overflow: hidden;
    display: flex;
    align-items: center;
    justify-content: center;
}
.ml-card-img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    transition: transform 0.35s cubic-bezier(0.16, 1, 0.3, 1);
}
.ml-card:hover .ml-card-img {
    transform: scale(1.05);
}

/* Video Thumbnail Preview with Poster & Fallback */
.ml-video-thumb {
    width: 100%;
    height: 100%;
    background: #0F172A;
    display: flex;
    align-items: center;
    justify-content: center;
    position: relative;
    overflow: hidden;
}
.ml-video-thumb-img,
.ml-video-thumb-video {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    object-fit: cover;
    transition: transform 0.35s cubic-bezier(0.16, 1, 0.3, 1);
}
.ml-card:hover .ml-video-thumb-img,
.ml-card:hover .ml-video-thumb-video {
    transform: scale(1.06);
}
.ml-video-overlay {
    position: absolute;
    inset: 0;
    background: linear-gradient(to top, rgba(0, 0, 0, 0.45) 0%, rgba(0, 0, 0, 0.05) 50%, rgba(0, 0, 0, 0.25) 100%);
    pointer-events: none;
    z-index: 2;
}
.ml-play-btn {
    position: relative;
    z-index: 5;
    width: 44px;
    height: 44px;
    border-radius: 50%;
    background: rgba(0, 0, 0, 0.45);
    backdrop-filter: blur(8px);
    -webkit-backdrop-filter: blur(8px);
    border: 1.5px solid rgba(255, 255, 255, 0.6);
    display: flex;
    align-items: center;
    justify-content: center;
    color: #FFFFFF;
    box-shadow: 0 4px 16px rgba(0,0,0,0.35);
    transition: transform 0.2s cubic-bezier(0.16, 1, 0.3, 1), background 0.2s, border-color 0.2s;
}
.ml-card:hover .ml-play-btn {
    transform: scale(1.15);
    background: #16A34A;
    border-color: #16A34A;
    box-shadow: 0 6px 20px rgba(22, 163, 74, 0.45);
}

/* Audio Thumbnail */
.ml-audio-thumb {
    width: 100%;
    height: 100%;
    background: linear-gradient(135deg, #EEF2FF 0%, #E0E7FF 100%);
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 8px;
}
.ml-audio-bars {
    display: flex;
    align-items: flex-end;
    gap: 3px;
    height: 20px;
}
.ml-audio-bar {
    width: 3px;
    border-radius: 3px;
    background: #6366F1;
}
.ml-audio-bar:nth-child(1) { height: 8px; }
.ml-audio-bar:nth-child(2) { height: 16px; }
.ml-audio-bar:nth-child(3) { height: 20px; }
.ml-audio-bar:nth-child(4) { height: 12px; }
.ml-audio-bar:nth-child(5) { height: 18px; }
.ml-audio-bar:nth-child(6) { height: 10px; }

/* Document Thumbnail */
.ml-doc-thumb {
    width: 100%;
    height: 100%;
    background: #F8FAFC;
    display: flex;
    align-items: center;
    justify-content: center;
}
.ml-doc-icon {
    width: 48px;
    height: 58px;
    border-radius: 8px;
    background: #FFFFFF;
    border: 1px solid #E2E8F0;
    box-shadow: 0 2px 6px rgba(0,0,0,0.04);
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: space-between;
    padding: 6px;
}
.ml-doc-badge {
    width: 100%;
    text-align: center;
    padding: 2px 0;
    border-radius: 4px;
    font-size: 0.6rem;
    font-weight: 800;
    color: #FFFFFF;
}

/* Floating Card Badges */
.ml-type-tag {
    position: absolute;
    top: 8px;
    right: 8px;
    padding: 3px 8px;
    border-radius: 6px;
    font-size: 0.62rem;
    font-weight: 800;
    letter-spacing: 0.4px;
    text-transform: uppercase;
    box-shadow: 0 2px 6px rgba(0,0,0,0.18);
    z-index: 15;
    pointer-events: none;
}
.ml-type-image { background: #EC4899; color: #FFFFFF; }
.ml-type-video { background: #8B5CF6; color: #FFFFFF; }
.ml-type-audio { background: #6366F1; color: #FFFFFF; }
.ml-type-document { background: #3B82F6; color: #FFFFFF; }

.ml-size-tag {
    position: absolute;
    bottom: 8px;
    right: 8px;
    padding: 2.5px 7px;
    border-radius: 6px;
    font-size: 0.62rem;
    font-weight: 700;
    background: rgba(15, 23, 42, 0.72);
    backdrop-filter: blur(4px);
    -webkit-backdrop-filter: blur(4px);
    color: #FFFFFF;
    letter-spacing: 0.2px;
    z-index: 15;
    pointer-events: none;
}

/* Card Body Content */
.ml-card-body {
    padding: 12px 14px 14px;
    display: flex;
    flex-direction: column;
    gap: 6px;
    flex: 1;
}
.ml-card-contact {
    display: flex;
    align-items: center;
    gap: 5px;
    font-size: 0.78rem;
    font-weight: 700;
    color: #1E293B;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.ml-card-contact svg { width: 13px; height: 13px; color: #16A34A; flex-shrink: 0; }

.ml-card-filename {
    font-size: 0.72rem;
    font-weight: 600;
    color: #64748B;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.ml-card-date {
    display: flex;
    align-items: center;
    gap: 4px;
    font-size: 0.68rem;
    font-weight: 500;
    color: #94A3B8;
    margin-top: auto;
    padding-top: 4px;
    border-top: 1px solid #F1F5F9;
}
.ml-card-date svg { width: 11px; height: 11px; }

/* ── Load More Controls ── */
.ml-load-more-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 11px 28px;
    border-radius: 14px;
    font-size: 0.82rem;
    font-weight: 700;
    background: #16A34A;
    color: #FFFFFF;
    border: none;
    box-shadow: 0 2px 6px rgba(22, 163, 74, 0.2), 0 4px 16px rgba(22, 163, 74, 0.15);
    cursor: pointer;
    transition: all 0.2s cubic-bezier(0.16, 1, 0.3, 1);
}
.ml-load-more-btn:hover {
    background: #15803D;
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba(22, 163, 74, 0.3), 0 6px 20px rgba(22, 163, 74, 0.2);
}
.ml-load-more-btn:active {
    transform: translateY(0);
}

/* ── Modal Preview Dialog ── */
.ml-modal-backdrop {
    position: fixed;
    inset: 0;
    background: rgba(15, 23, 42, 0.65);
    backdrop-filter: blur(8px);
    z-index: 99999;
}
.ml-modal-content {
    position: fixed;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    width: 90%;
    max-width: 940px;
    max-height: 88vh;
    background: #FFFFFF;
    border-radius: 20px;
    box-shadow: 0 25px 60px -15px rgba(0,0,0,0.3);
    z-index: 100000;
    display: flex;
    flex-direction: column;
    overflow: hidden;
}

/* ── Disconnected Locked State: softly blurred, visible & read-only ── */
.media-disconnected-locked {
    filter: blur(2px) !important;
    opacity: 0.75 !important;
    pointer-events: none !important;
    user-select: none !important;
    cursor: not-allowed !important;
    transition: all 0.3s ease !important;
}
</style>

<div class="ml-page flex-1 flex flex-col overflow-hidden h-full relative"
     x-data="{
         isDeviceConnected: {{ $isDeviceConnected ? 'true' : 'false' }},
         isChecking: false,
         retryNotice: '',
         autoCheckTimer: null,
         startAutoCheck() {
             if (this.autoCheckTimer) return;
             this.autoCheckTimer = setInterval(() => {
                 if (this.isDeviceConnected) {
                     this.stopAutoCheck();
                     return;
                 }
                 if (window.navigator && !window.navigator.onLine) return;
                 this.checkConnection(true);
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
                 if (!val) this.startAutoCheck();
                 else this.stopAutoCheck();
             });
             if (!this.isDeviceConnected) {
                 this.startAutoCheck();
             }
             window.addEventListener('wa-connection-changed', (e) => {
                 const status = e?.detail?.status || (typeof e?.detail === 'string' ? e.detail : null);
                 if (status === 'connected') {
                     this.setConnected(true);
                     this.stopAutoCheck();
                 } else if (status === 'disconnected') {
                     this.checkConnection();
                 }
             });
             window.addEventListener('wa-disconnected', () => {
                 this.checkConnection();
             });
             window.addEventListener('wa-connected', () => {
                 this.setConnected(true);
                 this.stopAutoCheck();
             });
             if (window.Livewire) {
                 window.Livewire.on('wa-connection-changed', (payload) => {
                     const status = payload?.status || payload;
                     if (status === 'connected') {
                         this.setConnected(true);
                         this.stopAutoCheck();
                     } else if (status === 'disconnected') {
                         this.checkConnection();
                     }
                 });
             }
         },
         setConnected(connected) {
             if (this.isDeviceConnected === connected) return;
             this.isDeviceConnected = connected;
             if (window.onConnectionStateChange) {
                 window.onConnectionStateChange(connected);
             }
         },
         checkConnection(silent = false) {
             if (!silent) {
                 this.isChecking = true;
                 this.retryNotice = '';
             }
             fetch('{{ route('media.connection-status') }}')
                 .then(res => res.json())
                 .then(data => {
                     if (!silent) this.isChecking = false;
                     if (data.connected) {
                         this.setConnected(true);
                         this.stopAutoCheck();
                     } else if (!silent) {
                         this.retryNotice = 'WhatsApp is still disconnected. Please connect in Settings.';
                         setTimeout(() => { this.retryNotice = ''; }, 4500);
                     }
                 })
                 .catch(() => {
                     if (!silent) {
                         this.isChecking = false;
                         this.retryNotice = 'Could not check status. Please try again.';
                         setTimeout(() => { this.retryNotice = ''; }, 4500);
                     }
                 });
         }
     }">

    {{-- ══════════════════════════════════════════════════════════
         MAIN CONTENT (Locked & Faded when disconnected)
    ══════════════════════════════════════════════════════════ --}}
    <div class="flex-1 flex flex-col overflow-hidden h-full transition-all duration-300 {{ !$isDeviceConnected ? 'media-disconnected-locked' : '' }}"
         :class="{ 'media-disconnected-locked': !isDeviceConnected }">

        {{-- ══════════════════════════════════════════════════════════
             PAGE HEADER
        ══════════════════════════════════════════════════════════ --}}
        <header class="bg-white border-b border-gray-200 flex-shrink-0 z-20 shadow-sm">
            <div class="w-full px-5 sm:px-7 lg:px-8 py-3.5">
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-3.5">
                    
                    {{-- Title & Count --}}
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-2xl bg-gradient-to-br from-[#16A34A] to-[#15803D] flex items-center justify-center text-white shadow-sm flex-shrink-0">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                      d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                            </svg>
                        </div>
                        <div>
                            <div class="flex items-center gap-2.5">
                                <h1 class="text-xl font-extrabold text-gray-900 tracking-tight leading-tight">Media Library</h1>
                                <span id="media-count-badge" class="px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $isDeviceConnected ? 'bg-emerald-50 text-emerald-700 border border-emerald-100' : 'bg-amber-50 text-amber-700 border border-amber-200' }}">
                                    {{ $isDeviceConnected ? 'Loading…' : 'Disconnected' }}
                                </span>
                            </div>
                            <p class="text-xs text-gray-500 mt-0.5">Browse images, videos, audio & documents shared across all conversations</p>
                        </div>
                    </div>

                {{-- Type Filter Pills --}}
                <div class="flex items-center gap-2 flex-wrap">
                    <button type="button" class="ml-pill-tab active" data-type="all">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <rect x="3" y="3" width="7" height="7" rx="1.5"/>
                            <rect x="14" y="3" width="7" height="7" rx="1.5"/>
                            <rect x="14" y="14" width="7" height="7" rx="1.5"/>
                            <rect x="3" y="14" width="7" height="7" rx="1.5"/>
                        </svg>
                        <span>All Media</span>
                    </button>
                    <button type="button" class="ml-pill-tab" data-type="image">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <rect x="3" y="3" width="18" height="18" rx="3.5"/>
                            <circle cx="8.5" cy="8.5" r="1.5"/>
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21 15l-5-5L5 21"/>
                        </svg>
                        <span>Images</span>
                    </button>
                    <button type="button" class="ml-pill-tab" data-type="video">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <rect x="2" y="5" width="14" height="14" rx="2.5"/>
                            <path stroke-linecap="round" stroke-linejoin="round" d="M16 10l5-3v10l-5-3"/>
                        </svg>
                        <span>Videos</span>
                    </button>
                    <button type="button" class="ml-pill-tab" data-type="audio">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 19V6l12-3v13M9 19c0 1.657-1.343 3-3 3s-3-1.343-3-3 1.343-3 3-3 3 1.343 3 3zm12-3c0 1.657-1.343 3-3 3s-3-1.343-3-3 1.343-3 3-3 3 1.343 3 3z"/>
                        </svg>
                        <span>Audio</span>
                    </button>
                    <button type="button" class="ml-pill-tab" data-type="document">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                        </svg>
                        <span>Docs</span>
                    </button>
                </div>

            </div>

            {{-- Secondary Row: Search & Date Range Filters --}}
            <div class="flex flex-wrap items-center justify-between gap-3 mt-3 pt-3 border-t border-gray-100">
                <div class="flex flex-wrap items-center gap-2.5 flex-1">
                    
                    {{-- Contact / Search Autocomplete --}}
                    <div class="ml-search-wrap">
                        <svg class="ml-search-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                        </svg>
                        <input type="text" id="media-search" class="ml-search-input" placeholder="Search contacts or files…">
                        <span class="ml-search-clear" id="search-clear-btn" title="Clear search">
                            <svg style="width:10px;height:10px" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M6 18L18 6M6 6l12 12"/></svg>
                        </span>
                        <div class="autocomplete-box" id="autocomplete-box"></div>
                    </div>

                    {{-- Date Range Picker --}}
                    <div class="ml-date-btn" id="date-range-btn">
                        <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                        </svg>
                        <span class="ml-date-label" id="date-range-label">Date range…</span>
                        <span class="ml-date-clear" id="date-clear-btn" title="Clear date filter">
                            <svg style="width:9px;height:9px" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M6 18L18 6M6 6l12 12"/></svg>
                        </span>
                    </div>

                    {{-- ── 1. Sort by Size (High / Low) & Date Dropdown ── --}}
                    <div class="relative">
                        <select id="media-sort" title="Sort media files"
                                class="h-[38px] pl-3.5 pr-8 rounded-xl bg-white border border-gray-200 text-gray-700 text-xs font-semibold hover:border-gray-300 focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 transition shadow-2xs cursor-pointer">
                            <option value="date_desc">Newest First</option>
                            <option value="date_asc">Oldest First</option>
                            <option value="size_desc">Size: High to Low</option>
                            <option value="size_asc">Size: Low to High</option>
                        </select>
                        <svg class="w-3.5 h-3.5 text-gray-400 absolute right-2.5 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
                        </svg>
                    </div>

                    <input type="hidden" id="start-date" value="">
                    <input type="hidden" id="end-date" value="">
                    <input type="hidden" id="contact-id" value="">
                </div>

                {{-- Right Actions: Select All, Bulk Delete from Storage & Refresh --}}
                <div class="flex items-center gap-2">
                    {{-- ── 2. Select All Checkbox Button ── --}}
                    <button type="button" id="select-all-btn" title="Select / Deselect all loaded files"
                            class="h-[38px] px-3 rounded-xl bg-white border border-gray-200 text-gray-700 text-xs font-semibold hover:bg-gray-50 hover:border-gray-300 shadow-2xs transition flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" id="select-all-checkbox" class="w-3.5 h-3.5 rounded border-gray-300 text-emerald-600 focus:ring-emerald-500 cursor-pointer pointer-events-none">
                        <span id="select-all-text">Select All</span>
                    </button>

                    {{-- Bulk Actions (visible when items are selected) --}}
                    <div id="selection-bar" class="hidden flex items-center gap-2">
                        <button type="button" id="bulk-delete-btn" title="Delete selected files from server storage"
                                class="h-[38px] px-3.5 rounded-xl bg-red-600 hover:bg-red-700 active:scale-95 text-white text-xs font-bold shadow-sm transition flex items-center gap-1.5 cursor-pointer">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                            </svg>
                            <span>Delete from Storage</span>
                        </button>
                    </div>

                    {{-- Quick Refresh Button --}}
                    <button type="button" id="refresh-media-btn" title="Refresh Media Grid"
                            class="h-[38px] px-3.5 rounded-xl bg-white border border-gray-200 text-gray-700 text-xs font-semibold hover:bg-gray-50 hover:border-gray-300 shadow-sm transition flex items-center gap-1.5 active:scale-95 cursor-pointer">
                        <svg class="w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                        </svg>
                        <span>Refresh</span>
                    </button>
                </div>
            </div>
        </div>
    </header>

    {{-- ══════════════════════════════════════════════════════════
         SCROLLABLE BODY
    ══════════════════════════════════════════════════════════ --}}
    <div class="flex-1 overflow-y-auto p-5 sm:p-7 lg:p-8" id="media-scroll-container">
        <div class="w-full max-w-7xl mx-auto space-y-6">

            {{-- ── Grid ── --}}
            <div id="media-grid" class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-4">
                <!-- Media Cards dynamically loaded here (10 items at a time) -->
            </div>

            {{-- ── Loading Spinner State ── --}}
            <div id="media-loading" class="py-12 flex flex-col items-center justify-center space-y-3">
                <div class="w-8 h-8 border-3 border-emerald-600/20 border-t-emerald-600 rounded-full animate-spin"></div>
                <p class="text-xs font-bold text-gray-500">Loading media files…</p>
            </div>

            {{-- ── Empty State ── --}}
            <div id="media-empty" class="hidden py-16 text-center bg-white rounded-2xl border border-gray-200/80 shadow-sm p-8 max-w-md mx-auto">
                <div class="w-14 h-14 rounded-2xl bg-gray-50 text-gray-400 mx-auto flex items-center justify-center mb-3">
                    <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                              d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                    </svg>
                </div>
                <h3 class="text-sm font-bold text-gray-800">No media found</h3>
                <p class="text-xs text-gray-500 mt-1">Try selecting a different filter type, date range, or search keyword.</p>
            </div>

            {{-- ── Load More Section (Loads 10 more items) ── --}}
            <div id="load-more-container" class="hidden text-center py-6 border-t border-gray-200/60 space-y-3">
                <div class="flex items-center justify-center gap-3">
                    <button id="load-more-btn" class="ml-load-more-btn">
                        <svg id="load-more-spinner" class="w-4 h-4 animate-spin hidden" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                        <span id="load-more-text">Load 10 More Files</span>
                    </button>
                </div>
                <p id="media-progress-text" class="text-xs font-semibold text-gray-400">Showing 10 of -- items</p>
            </div>

            {{-- ── All Loaded Indicator ── --}}
            <div id="all-loaded-indicator" class="hidden text-center py-6">
                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-bold bg-gray-100 text-gray-600 border border-gray-200">
                    <svg class="w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                    <span id="all-loaded-text">All media files loaded</span>
                </span>
            </div>

        </div>
    </div>
    </div>{{-- END MAIN CONTENT (media-disconnected-locked) --}}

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
                Your WhatsApp device is currently offline. Connect your device in Settings to browse, search, and manage media files.
            </p>

            {{-- Action Buttons --}}
            <div class="flex items-center justify-center gap-2.5 w-full">
                @if ($isAdmin)
                    <a href="{{ route('settings') }}"
                       class="flex-1 inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-gradient-to-r from-emerald-600 via-[#00A884] to-teal-700 hover:from-emerald-700 hover:to-[#008f6f] text-white font-bold text-xs sm:text-sm transition-all shadow-md shadow-emerald-600/25 hover:shadow-lg hover:shadow-emerald-600/35 cursor-pointer">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1" />
                        </svg>
                        <span>Connect in Settings</span>
                    </a>
                @else
                    <p class="text-xs text-gray-400 font-medium">Contact your administrator to connect the WhatsApp device.</p>
                @endif

                <button type="button"
                        @click="checkConnection()"
                        :disabled="isChecking"
                        class="inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-xl bg-gray-100 hover:bg-gray-200 text-gray-700 font-bold text-xs sm:text-sm transition-colors cursor-pointer disabled:opacity-50">
                    <svg x-show="!isChecking" class="w-4 h-4 text-gray-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                    </svg>
                    <svg x-show="isChecking" class="w-4 h-4 text-gray-600 animate-spin" fill="none" viewBox="0 0 24 24" style="display: none;">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                    </svg>
                    <span>Retry</span>
                </button>
            </div>

            {{-- Retry Feedback Notice --}}
            <p x-show="retryNotice" x-text="retryNotice" class="mt-3 text-xs text-amber-600 font-medium" style="display: none;"></p>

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

{{-- ══════════════════════════════════════════════════════════
     MODAL PREVIEW DIALOG
══════════════════════════════════════════════════════════ --}}
<div id="media-modal" class="hidden">
    <div class="ml-modal-backdrop" onclick="closeMediaModal()"></div>
    <div class="ml-modal-content">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100 bg-gray-50/50">
            <div class="flex items-center gap-2">
                <span id="modal-badge" class="px-2.5 py-0.5 rounded-full text-[11px] font-extrabold uppercase tracking-wider"></span>
                <span id="modal-filename" class="text-sm font-bold text-gray-800 truncate max-w-md"></span>
            </div>
            <button class="w-8 h-8 rounded-full bg-white border border-gray-200 hover:bg-gray-100 flex items-center justify-center text-gray-500 shadow-sm transition" onclick="closeMediaModal()">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <div class="flex flex-col lg:flex-row flex-1 overflow-hidden" style="max-height: calc(88vh - 125px);">
            {{-- Media Player Area --}}
            <div class="flex-1 bg-black flex items-center justify-center p-4 overflow-hidden" id="modal-preview-container">
               <!-- dynamically populated -->
            </div>

            {{-- Metadata Sidebar --}}
            <div class="w-full lg:w-80 bg-white border-t lg:border-t-0 lg:border-l border-gray-100 p-6 flex flex-col justify-between overflow-y-auto">
                <div class="space-y-4">
                    <div>
                        <span class="text-[11px] font-bold text-gray-400 uppercase tracking-wider block">Sender / Contact</span>
                        <span id="modal-contact" class="text-sm font-bold text-gray-900 mt-0.5 block"></span>
                    </div>
                    <div>
                        <span class="text-[11px] font-bold text-gray-400 uppercase tracking-wider block">Sent Date & Time</span>
                        <span id="modal-date" class="text-xs font-semibold text-gray-700 mt-0.5 block"></span>
                    </div>
                    <div>
                        <span class="text-[11px] font-bold text-gray-400 uppercase tracking-wider block">File Size</span>
                        <span id="modal-size" class="text-xs font-semibold text-gray-700 mt-0.5 block"></span>
                    </div>
                </div>

                <div class="pt-6 border-t border-gray-100 space-y-2">
                    <a id="modal-download-btn" href="#" target="_blank"
                       class="w-full py-2.5 px-4 rounded-xl bg-gray-100 hover:bg-gray-200 text-gray-800 text-xs font-bold flex items-center justify-center gap-2 transition">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                        <span>Download Original</span>
                    </a>
                    <a id="modal-chat-btn" href="#"
                       class="w-full py-2.5 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold flex items-center justify-center gap-2 shadow-sm transition">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
                        <span>Open in WhatsApp Chat</span>
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- ══════════════════════════════════════════════════════════
     CONFIRM DELETE FROM STORAGE MODAL
══════════════════════════════════════════════════════════ --}}
<div id="delete-storage-modal" class="hidden fixed inset-0 z-[9999] flex items-center justify-center p-4 bg-gray-900/40 backdrop-blur-xs select-none">
    <div class="bg-white rounded-2xl shadow-xl max-w-md w-full p-5 text-gray-900 border border-gray-100 animate-in fade-in zoom-in-95 relative">
        <button type="button" id="delete-modal-close-btn"
                class="absolute top-4 right-4 text-gray-400 hover:text-gray-600 p-1 rounded-lg hover:bg-gray-100 transition cursor-pointer">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
        </button>

        <div class="flex items-start gap-3.5">
            <div class="w-10 h-10 rounded-xl bg-red-50 text-red-600 flex items-center justify-center shrink-0 border border-red-100 mt-0.5">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                </svg>
            </div>
            <div class="flex-1 min-w-0 pr-3">
                <h3 id="delete-modal-title" class="text-sm font-bold text-gray-900 leading-snug">Delete selected files?</h3>
                <p class="text-xs text-gray-600 leading-relaxed mt-1" id="delete-modal-msg">
                    Permanently remove the selected files from Media Gallery &amp; CRM Chat to free up server disk space?
                </p>

                <div class="mt-3 space-y-2 rounded-xl bg-gray-50 border border-gray-100 p-3 text-[11.5px] leading-snug">
                    <p class="text-amber-800 flex items-start gap-2">
                        <svg class="w-3.5 h-3.5 text-amber-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
                        </svg>
                        <span>
                            <strong>Also deleted from CRM Chat:</strong> It cannot be viewed or re-downloaded in CRM after deletion (a <em>Deleted by</em> note &amp; time will show). <strong>Download first if you want a copy.</strong>
                        </span>
                    </p>
                    <p class="text-emerald-800 flex items-start gap-2">
                        <svg class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                        </svg>
                        <span>
                            <strong>Original WhatsApp stays safe:</strong> This will <strong>not</strong> delete the media from your WhatsApp phone or the customer's WhatsApp.
                        </span>
                    </p>
                    <p class="text-gray-500 flex items-start gap-2">
                        <svg class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                        </svg>
                        <span>Chat text messages and conversation history remain safe.</span>
                    </p>
                </div>
            </div>
        </div>

        <div class="mt-5 flex items-center justify-between gap-2 pt-3 border-t border-gray-100">
            <button type="button" id="download-before-delete-btn"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 rounded-xl text-xs font-semibold border border-emerald-200 transition cursor-pointer">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                </svg>
                <span>Download First</span>
            </button>
            <div class="flex items-center gap-2">
                <button type="button" id="cancel-delete-btn"
                        class="px-3.5 py-1.5 bg-white hover:bg-gray-50 text-gray-700 rounded-xl text-xs font-semibold border border-gray-200 transition cursor-pointer">
                    Cancel
                </button>
                <button type="button" id="confirm-delete-btn"
                        class="px-4 py-1.5 bg-red-600 hover:bg-red-700 active:scale-[0.98] text-white rounded-xl text-xs font-semibold transition shadow-2xs flex items-center gap-1.5 cursor-pointer">
                    <span id="confirm-delete-spinner" class="hidden w-3 h-3 border-2 border-white/30 border-t-white rounded-full animate-spin"></span>
                    <span id="confirm-delete-text">Delete Files</span>
                </button>
            </div>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script>
$(document).ready(function () {
    let isConnected = {{ $isDeviceConnected ? 'true' : 'false' }};
    let currentPage = 1, lastPage = 1, totalCount = 0, loadedCount = 0;
    let isLoading = false, activeType = 'all', currentSort = 'date_desc';
    let selectedMediaIds = new Set();
    window.mediaItemsData = {};

    window.toggleItemSelection = function(id) {
        if (selectedMediaIds.has(id)) {
            selectedMediaIds.delete(id);
            $(`#card-media-${id}`).removeClass('is-selected');
            $(`#card-media-${id} .media-select-cb`).prop('checked', false);
        } else {
            selectedMediaIds.add(id);
            $(`#card-media-${id}`).addClass('is-selected');
            $(`#card-media-${id} .media-select-cb`).prop('checked', true);
        }
        updateSelectionUI();
    };

    window.handleCardClick = function(event, id) {
        if ($(event.target).closest('.ml-card-select-btn').length) {
            return;
        }
        window.openMediaModal(id);
    };

    function formatBytesFriendly(bytes) {
        if (!bytes || bytes <= 0) return '';
        const units = ['B', 'KB', 'MB', 'GB'];
        const i = Math.floor(Math.log(bytes) / Math.log(1024));
        const formatted = (bytes / Math.pow(1024, i)).toFixed(i >= 2 ? 1 : 0);
        return `${formatted} ${units[i]}`;
    }

    function updateSelectionUI() {
        const count = selectedMediaIds.size;
        let totalBytes = 0;
        
        selectedMediaIds.forEach(id => {
            const item = window.mediaItemsData[id];
            if (item && item.bytes) totalBytes += item.bytes;
        });

        const sizeStr = formatBytesFriendly(totalBytes);

        if (count > 0) {
            $('#selection-bar').removeClass('hidden');
            $('#select-all-text').text(`Select All (${count})`);
        } else {
            $('#selection-bar').addClass('hidden');
            $('#select-all-text').text('Select All');
        }

        const totalVisible = $('.media-select-cb').length;
        if (totalVisible > 0 && count === totalVisible) {
            $('#select-all-checkbox').prop('checked', true).prop('indeterminate', false);
        } else if (count > 0) {
            $('#select-all-checkbox').prop('checked', false).prop('indeterminate', true);
        } else {
            $('#select-all-checkbox').prop('checked', false).prop('indeterminate', false);
        }
    }

    window.onConnectionStateChange = function(status) {
        isConnected = !!status;
        if (isConnected) {
            $('#media-count-badge')
                .attr('class', 'px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-100')
                .text(totalCount > 0 ? totalCount + ' Files' : 'Loading…');
            fetchMedia(1, false);
        } else {
            closeMediaModal();
            $('#media-count-badge')
                .attr('class', 'px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-amber-50 text-amber-700 border border-amber-200')
                .text('Disconnected');
        }
    };

    window.openMediaModal = function(id) {
        const item = window.mediaItemsData[id];
        if (!item) return;

        const badgeMap = {
            image:    'bg-pink-100 text-pink-700',
            video:    'bg-purple-100 text-purple-700',
            audio:    'bg-indigo-100 text-indigo-700',
            document: 'bg-blue-100 text-blue-700'
        };

        $('#modal-badge').attr('class', 'px-2.5 py-0.5 rounded-full text-[11px] font-extrabold uppercase tracking-wider ' + (badgeMap[item.type] || 'bg-gray-100 text-gray-700')).text(item.type);
        $('#modal-filename').text(item.filename);
        $('#modal-contact').text(item.contact_name);
        $('#modal-date').text(item.date);
        $('#modal-size').text(item.size || 'Unknown');
        
        $('#modal-download-btn').attr('href', item.url);
        $('#modal-chat-btn').attr('href', `/chat?open=${item.conversation_id}&msg=${item.id}`);

        const previewContainer = $('#modal-preview-container');
        previewContainer.empty();
        if (item.type === 'image') {
            previewContainer.html(`<img src="${item.url}" alt="Preview" style="max-width:100%;max-height:100%;object-fit:contain;border-radius:12px;">`);
        } else if (item.type === 'video') {
            previewContainer.html(`<video src="${item.url}" controls autoplay style="max-width:100%;max-height:100%;border-radius:12px;"></video>`);
        } else if (item.type === 'audio') {
            previewContainer.html(`<audio src="${item.url}" controls autoplay style="width:85%;max-width:400px;"></audio>`);
        } else {
            previewContainer.html(`
                <div class="text-center text-gray-400 py-12">
                    <svg class="w-16 h-16 mx-auto mb-3 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                    </svg>
                    <p class="text-sm font-semibold text-gray-300">Document preview</p>
                    <p class="text-xs text-gray-500 mt-1">Click "Download Original" to view this file</p>
                </div>
            `);
        }

        $('#media-modal').removeClass('hidden');
    };

    window.closeMediaModal = function() {
        $('#media-modal').addClass('hidden');
        $('#modal-preview-container').empty(); 
    };

    /**
     * Fetch media with exact 10 items pagination
     */
    function fetchMedia(page, append) {
        if (isLoading) return;
        isLoading = true;

        if (!append) {
            $('#media-grid').empty();
            $('#media-empty, #load-more-container, #all-loaded-indicator').addClass('hidden');
            loadedCount = 0;
        }

        if (append) {
            $('#load-more-spinner').removeClass('hidden');
            $('#load-more-text').text('Loading 10 More…');
        } else {
            $('#media-loading').removeClass('hidden');
        }

        $.ajax({
            url: '{{ route('media.fetch') }}',
            type: 'GET',
            data: {
                page:       page || 1,
                per_page:   10, // Exact 10 items requested
                search:     $('#contact-id').val() ? '' : $('#media-search').val(),
                contact_id: $('#contact-id').val(),
                type:       activeType,
                sort:       currentSort,
                start_date: $('#start-date').val(),
                end_date:   $('#end-date').val()
            },
            success: function (r) {
                $('#media-loading').addClass('hidden');
                $('#load-more-spinner').addClass('hidden');
                $('#load-more-text').text('Load 10 More Files');
                isLoading = false;

                if (r.connected === false) {
                    const alpineRoot = document.querySelector('[x-data]');
                    if (alpineRoot && alpineRoot._x_dataStack && alpineRoot._x_dataStack[0]) {
                        alpineRoot._x_dataStack[0].setConnected(false);
                    }
                }

                currentPage = r.current_page;
                lastPage    = r.last_page;
                totalCount  = r.total || 0;

                let items = Array.isArray(r.items) ? r.items : Object.values(r.items || {});
                loadedCount += items.length;

                // Update Header Count Pill
                if (isConnected) {
                    $('#media-count-badge')
                        .attr('class', 'px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-100')
                        .text(totalCount + ' Files');
                } else {
                    $('#media-count-badge')
                        .attr('class', 'px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-amber-50 text-amber-700 border border-amber-200')
                        .text('Disconnected');
                }

                if (!items.length && !append) { 
                    $('#media-empty').removeClass('hidden'); 
                    $('#load-more-container').addClass('hidden');
                    return; 
                }

                items.forEach(item => {
                    window.mediaItemsData[item.id] = item;
                    $('#media-grid').append(buildCard(item));
                });

                // Update Load More Progress
                $('#media-progress-text').text(`Showing ${loadedCount} of ${totalCount} media files`);

                if (currentPage < lastPage) {
                    $('#load-more-container').removeClass('hidden');
                    $('#all-loaded-indicator').addClass('hidden');
                } else {
                    $('#load-more-container').addClass('hidden');
                    if (totalCount > 0) {
                        $('#all-loaded-indicator').removeClass('hidden');
                        $('#all-loaded-text').text(`All ${totalCount} media files loaded`);
                    }
                }
            },
            error: function (xhr) { 
                $('#media-loading, #load-more-spinner').addClass('hidden'); 
                $('#load-more-text').text('Load 10 More Files');
                isLoading = false; 
                if (!append) $('#media-empty').removeClass('hidden');
            }
        });
    }

    /**
     * Card builder with ZERO heavy video preloading
     */
    function buildCard(item) {
        let preview = '';

        if (item.type === 'image') {
            preview = `
                <div class="ml-card-thumb">
                    <img src="${item.url}" class="ml-card-img" alt="Media" loading="lazy">
                    <span class="ml-type-tag ml-type-image">IMAGE</span>
                    ${item.size ? `<span class="ml-size-tag">${item.size}</span>` : ''}
                </div>
            `;
        } else if (item.type === 'video') {
            const thumbUrl = item.thumbnail_url || '';
            preview = `
                <div class="ml-card-thumb">
                    <div class="ml-video-thumb">
                        ${thumbUrl ? `
                            <img src="${thumbUrl}"
                                 class="ml-video-thumb-img"
                                 alt="Video Thumbnail"
                                 loading="lazy"
                                 onerror="this.style.display='none'; const v = this.nextElementSibling; if(v) v.style.display='block';">
                        ` : ''}
                        <video src="${item.url}#t=0.5"
                               preload="metadata"
                               muted
                               playsinline
                               class="ml-video-thumb-video"
                               style="${thumbUrl ? 'display:none;' : ''}">
                        </video>
                        <div class="ml-video-overlay"></div>
                        <div class="ml-play-btn">
                            <svg class="w-5 h-5 ml-0.5" fill="currentColor" viewBox="0 0 20 20"><path d="M4 4l12 6-12 6z"/></svg>
                        </div>
                    </div>
                    <span class="ml-type-tag ml-type-video z-10">VIDEO</span>
                    ${item.size ? `<span class="ml-size-tag z-10">${item.size}</span>` : ''}
                </div>
            `;
        } else if (item.type === 'audio') {
            preview = `
                <div class="ml-card-thumb">
                    <div class="ml-audio-thumb">
                        <div class="w-10 h-10 rounded-full bg-indigo-100 flex items-center justify-center text-indigo-600 mb-1">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19V6l12-3v13M9 19c0 1.105-1.343 2-3 2s-3-.895-3-2 1.343-2 3-2 3 .895 3 2zm12-3c0 1.105-1.343 2-3 2s-3-.895-3-2 1.343-2 3-2 3 .895 3 2zM9 10l12-3"/></svg>
                        </div>
                        <div class="ml-audio-bars">
                            <div class="ml-audio-bar"></div><div class="ml-audio-bar"></div>
                            <div class="ml-audio-bar"></div><div class="ml-audio-bar"></div>
                            <div class="ml-audio-bar"></div><div class="ml-audio-bar"></div>
                        </div>
                    </div>
                    <span class="ml-type-tag ml-type-audio">AUDIO</span>
                    ${item.size ? `<span class="ml-size-tag">${item.size}</span>` : ''}
                </div>
            `;
        } else {
            const raw = (item.filename || 'FILE').split('.').pop().toUpperCase();
            const ext = raw.length <= 4 ? raw : 'DOC';
            let extBg = '#3B82F6';
            if (ext === 'PDF') extBg = '#EF4444';
            else if (['XLS','XLSX','CSV'].includes(ext)) extBg = '#10B981';
            else if (['ZIP','RAR'].includes(ext)) extBg = '#F59E0B';

            preview = `
                <div class="ml-card-thumb">
                    <div class="ml-doc-thumb">
                        <div class="ml-doc-icon">
                            <svg class="w-6 h-6 text-gray-400 mt-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                            <div class="ml-doc-badge" style="background:${extBg}">${ext}</div>
                        </div>
                    </div>
                    <span class="ml-type-tag ml-type-document">DOC</span>
                    ${item.size ? `<span class="ml-size-tag">${item.size}</span>` : ''}
                </div>
            `;
        }

        const contactIcon = item.is_group 
            ? `<svg viewBox="0 0 20 20" fill="currentColor"><path d="M13 6a3 3 0 11-6 0 3 3 0 016 0zM18 8a2 2 0 11-4 0 2 2 0 014 0zM14 15a4 4 0 00-8 0v3h8v-3zM6 8a2 2 0 11-4 0 2 2 0 014 0zM16 18v-3a5.972 5.972 0 00-.75-2.906A3.005 3.005 0 0119 15v3h-3zM4.75 12.094A5.973 5.973 0 004 15v3H1v-3a3 3 0 013.75-2.906z"/></svg>`
            : `<svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>`;

        const isSelected = selectedMediaIds.has(item.id);

        return `
            <div class="ml-card ${isSelected ? 'is-selected' : ''}" id="card-media-${item.id}" onclick="handleCardClick(event, ${item.id})">
                <div class="ml-card-select-btn" onclick="event.stopPropagation(); toggleItemSelection(${item.id});" title="Select for storage cleanup">
                    <input type="checkbox"
                           class="media-select-cb w-3.5 h-3.5 rounded border-gray-300 text-emerald-600 focus:ring-emerald-500 cursor-pointer pointer-events-none"
                           data-id="${item.id}"
                           data-size="${item.bytes || 0}"
                           ${isSelected ? 'checked' : ''}>
                </div>
                ${preview}
                <div class="ml-card-body">
                    <div class="ml-card-contact" title="${item.contact_name}">
                        ${contactIcon}
                        <span>${item.contact_name}</span>
                    </div>
                    <div class="ml-card-filename" title="${item.filename}">
                        ${item.filename}
                    </div>
                    <div class="ml-card-date">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <span>${item.date}</span>
                    </div>
                </div>
            </div>
        `;
    }

    // ── Sort Dropdown Handler ──
    $('#media-sort').on('change', function () {
        currentSort = $(this).val();
        selectedMediaIds.clear();
        updateSelectionUI();
        fetchMedia(1, false);
    });

    // ── Select All Toggle ──
    $('#select-all-btn').on('click', function (e) {
        const totalVisible = $('.media-select-cb').length;
        if (!totalVisible) return;

        const shouldSelectAll = (selectedMediaIds.size < totalVisible);

        $('.media-select-cb').each(function () {
            const id = parseInt($(this).data('id'), 10);
            if (shouldSelectAll) {
                selectedMediaIds.add(id);
                $(this).prop('checked', true);
                $(`#card-media-${id}`).addClass('is-selected');
            } else {
                selectedMediaIds.delete(id);
                $(this).prop('checked', false);
                $(`#card-media-${id}`).removeClass('is-selected');
            }
        });

        updateSelectionUI();
    });

    // ── Bulk Delete from Storage Handlers ──
    $('#bulk-delete-btn').on('click', function () {
        if (!selectedMediaIds.size) return;

        let totalBytes = 0;
        selectedMediaIds.forEach(id => {
            const item = window.mediaItemsData[id];
            if (item && item.bytes) totalBytes += item.bytes;
        });

        const count = selectedMediaIds.size;
        const countText = count === 1 ? '1 file' : `${count} files`;
        const sizeStr = formatBytesFriendly(totalBytes);

        $('#delete-modal-title').text(`Delete ${countText}?`);

        if (sizeStr) {
            $('#delete-modal-msg').html(
                `Permanently remove <strong>${countText}</strong> (<span class="font-medium text-gray-700">${sizeStr}</span>) from Media Gallery &amp; CRM Chat to free up disk space?`
            );
        } else {
            $('#delete-modal-msg').html(
                `Permanently remove <strong>${countText}</strong> from Media Gallery &amp; CRM Chat to free up disk space?`
            );
        }

        $('#delete-storage-modal').removeClass('hidden');
    });

    $('#download-before-delete-btn').on('click', function () {
        const ids = Array.from(selectedMediaIds);
        if (!ids.length) return;

        let started = 0;
        ids.forEach((id, idx) => {
            const item = window.mediaItemsData[id];
            if (!item || !item.url) return;
            started++;
            setTimeout(() => {
                const a = document.createElement('a');
                a.href = item.url;
                a.download = item.filename || `media-${id}`;
                document.body.appendChild(a);
                a.click();
                document.body.removeChild(a);
            }, idx * 250);
        });

        if (started > 0 && window.Toast) {
            window.Toast.info(`Downloading ${started} file(s)… Check your downloads before deleting.`, {
                title: 'Download Started'
            });
        }
    });

    $('#cancel-delete-btn, #delete-modal-close-btn').on('click', function () {
        $('#delete-storage-modal').addClass('hidden');
    });

    $('#delete-storage-modal').on('click', function (e) {
        if (e.target === this) {
            $(this).addClass('hidden');
        }
    });

    $('#confirm-delete-btn').on('click', function () {
        const ids = Array.from(selectedMediaIds);
        if (!ids.length) return;

        $('#confirm-delete-spinner').removeClass('hidden');
        $('#confirm-delete-btn').prop('disabled', true);
        $('#confirm-delete-text').text('Deleting…');

        $.ajax({
            url: '{{ route('media.delete-from-storage') }}',
            type: 'POST',
            headers: {
                'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') || '{{ csrf_token() }}'
            },
            data: {
                ids: ids
            },
            success: function (resp) {
                $('#confirm-delete-spinner').addClass('hidden');
                $('#confirm-delete-btn').prop('disabled', false);
                $('#confirm-delete-text').text('Delete Files');
                $('#delete-storage-modal').addClass('hidden');

                if (resp.success) {
                    ids.forEach(id => {
                        $(`#card-media-${id}`).fadeOut(250, function () {
                            $(this).remove();
                            delete window.mediaItemsData[id];
                        });
                    });

                    selectedMediaIds.clear();
                    updateSelectionUI();

                    totalCount = Math.max(0, totalCount - (resp.deleted_count || ids.length));
                    loadedCount = Math.max(0, loadedCount - (resp.deleted_count || ids.length));
                    $('#media-count-badge').text(totalCount + ' Files');
                    $('#media-progress-text').text(`Showing ${loadedCount} of ${totalCount} media files`);

                    if (window.Toast) {
                        window.Toast.success(resp.message || 'Media deleted from storage.', {
                            title: 'Storage Cleaned'
                        });
                    }

                    if (loadedCount === 0) {
                        fetchMedia(1, false);
                    }
                } else {
                    alert(resp.message || 'Failed to delete files.');
                }
            },
            error: function (xhr) {
                $('#confirm-delete-spinner').addClass('hidden');
                $('#confirm-delete-btn').prop('disabled', false);
                $('#confirm-delete-text').text('Delete Files');
                $('#delete-storage-modal').addClass('hidden');

                const msg = xhr.responseJSON?.message || 'Error deleting files from storage.';
                if (window.Toast) {
                    window.Toast.error(msg, { title: 'Delete Error' });
                } else {
                    alert(msg);
                }
            }
        });
    });

    // ── Type Filter Click Handlers ──
    $('.ml-pill-tab').on('click', function () {
        $('.ml-pill-tab').removeClass('active');
        $(this).addClass('active');
        activeType = $(this).data('type');
        fetchMedia(1, false);
    });

    // ── Contact / Search Autocomplete ──
    let searchTimer = null;
    $('#media-search').on('input', function () {
        clearTimeout(searchTimer);
        let val = $(this).val().trim();

        if (!val) {
            $('#search-clear-btn').removeClass('visible');
            $('#autocomplete-box').hide();
            $('#contact-id').val('');
            fetchMedia(1, false);
            return;
        }

        $('#contact-id').val('');
        $('#search-clear-btn').addClass('visible');

        searchTimer = setTimeout(() => {
            $.ajax({
                url: '{{ route('media.contacts') }}',
                type: 'GET',
                data: { search: val },
                success: function (contacts) {
                    let box = $('#autocomplete-box');
                    box.empty();

                    if (!contacts.length) {
                        box.hide();
                        fetchMedia(1, false);
                        return;
                    }

                    box.append(`<div class="ac-header">Contacts matching "${val}"</div>`);
                    contacts.forEach(c => {
                        let icon = c.is_group 
                            ? `<svg style="width:14px;height:14px" fill="currentColor" viewBox="0 0 20 20"><path d="M13 6a3 3 0 11-6 0 3 3 0 016 0zM18 8a2 2 0 11-4 0 2 2 0 014 0zM14 15a4 4 0 00-8 0v3h8v-3z"/></svg>`
                            : `<svg style="width:14px;height:14px" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>`;

                        box.append(`
                            <div class="autocomplete-item" data-id="${c.id}" data-name="${c.name}">
                                <div class="ac-icon">${icon}</div>
                                <div class="flex-1 min-w-0">
                                    <div class="ac-name">${c.name}</div>
                                    ${c.phone && !c.is_group ? `<div class="ac-phone">${c.phone}</div>` : ''}
                                </div>
                            </div>
                        `);
                    });

                    box.show();
                }
            });
        }, 300);
    });

    $(document).on('click', '.autocomplete-item', function () {
        let id = $(this).data('id');
        let name = $(this).data('name');
        $('#media-search').val(name);
        $('#contact-id').val(id);
        $('#autocomplete-box').hide();
        $('#search-clear-btn').addClass('visible');
        fetchMedia(1, false);
    });

    $(document).on('click', function (e) {
        if (!$(e.target).closest('.ml-search-wrap').length) {
            $('#autocomplete-box').hide();
        }
    });

    $('#search-clear-btn').on('click', function () {
        $('#media-search').val('');
        $('#contact-id').val('');
        $(this).removeClass('visible');
        $('#autocomplete-box').hide();
        fetchMedia(1, false);
    });

    // ── Load More Click Handler (Loads next 10 items) ──
    $('#load-more-btn').on('click', function () {
        if (currentPage < lastPage) {
            fetchMedia(currentPage + 1, true);
        }
    });

    // ── Refresh Button ──
    $('#refresh-media-btn').on('click', function () {
        fetchMedia(1, false);
    });

    // ── Flatpickr Date Range ──
    const fp = flatpickr('#date-range-btn', {
        mode: 'range',
        dateFormat: 'Y-m-d',
        maxDate: 'today',
        animate: true,
        disableMobile: true,
        onChange: function (selectedDates, dateStr) {
            if (selectedDates.length === 2) {
                const startStr = fp.formatDate(selectedDates[0], 'Y-m-d');
                const endStr   = fp.formatDate(selectedDates[1], 'Y-m-d');
                $('#start-date').val(startStr);
                $('#end-date').val(endStr);
                const label = fp.formatDate(selectedDates[0], 'M j') + ' – ' + fp.formatDate(selectedDates[1], 'M j, Y');
                $('#date-range-label').text(label);
                $('#date-clear-btn').addClass('visible');
                $('#date-range-btn').addClass('active');
                fetchMedia(1, false);
            } else if (selectedDates.length === 1) {
                const label = fp.formatDate(selectedDates[0], 'M j, Y') + ' – …';
                $('#date-range-label').text(label);
                $('#date-clear-btn').removeClass('visible');
            }
        }
    });

    $('#date-clear-btn').on('click', function (e) {
        e.stopPropagation();
        fp.clear();
        $('#start-date').val('');
        $('#end-date').val('');
        $('#date-range-label').text('Date range…');
        $(this).removeClass('visible');
        $('#date-range-btn').removeClass('active');
        fetchMedia(1, false);
    });

    // Initial Load: fetch media to populate background grid
    fetchMedia(1, false);
});
</script>
@endsection
