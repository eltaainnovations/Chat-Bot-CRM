/**
 * Toast Notification System
 * ─────────────────────────
 * Usage:
 *   window.Toast.error('Something went wrong.');
 *   window.Toast.success('Chat assigned successfully.');
 *   window.Toast.warning('Session expiring soon.');
 *   window.Toast.info('New message received.');
 *
 * Also listens for custom DOM events:
 *   document.dispatchEvent(new CustomEvent('toast', { detail: { type: 'error', message: '...' } }));
 */

(function () {
    'use strict';

    // ── Config ─────────────────────────────────────────────────────────────
    const DURATION   = 5000;   // ms before auto-dismiss
    const ANIM_IN    = 350;    // entrance animation (ms)
    const ANIM_OUT   = 300;    // exit animation (ms)
    const MAX_TOASTS = 5;      // max simultaneous toasts

    // ── Icons (Clean circular line icons matching classic WhatsApp & modern dashboard UI) ───
    const ICONS = {
        success: `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="w-6 h-6 flex-shrink-0">
                    <circle cx="12" cy="12" r="9"/>
                    <polyline points="8.5 12.5 11 15 15.5 9.5"/>
                  </svg>`,

        info: `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="w-6 h-6 flex-shrink-0">
                 <circle cx="12" cy="12" r="9"/>
                 <line x1="12" y1="8" x2="12.01" y2="8" stroke-width="2.5"/>
                 <line x1="12" y1="11" x2="12" y2="16"/>
               </svg>`,

        warning: `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="w-6 h-6 flex-shrink-0">
                    <circle cx="12" cy="12" r="9"/>
                    <line x1="12" y1="8" x2="12" y2="13"/>
                    <line x1="12" y1="16" x2="12.01" y2="16" stroke-width="2.5"/>
                  </svg>`,

        error: `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="w-6 h-6 flex-shrink-0">
                  <circle cx="12" cy="12" r="9"/>
                  <line x1="15" y1="9" x2="9" y2="15"/>
                  <line x1="9" y1="9" x2="15" y2="15"/>
                </svg>`,
    };

    // ── Theme per type ──────────────────────────────────────────────────────
    const THEMES = {
        success: {
            bar:        'bg-[#00A884]',
            barColor:   '#00A884',
            icon:       'text-[#00A884]',
            title:      'text-[#065F46]',
            titleColor: '#065F46',
            msg:        'text-[#047857]',
            msgColor:   '#047857',
            label:      'Success',
        },
        info: {
            bar:        'bg-[#2563EB]',
            barColor:   '#2563EB',
            icon:       'text-[#2563EB]',
            title:      'text-[#1D4ED8]',
            titleColor: '#1D4ED8',
            msg:        'text-[#2563EB]',
            msgColor:   '#2563EB',
            label:      'Info',
        },
        warning: {
            bar:        'bg-[#F59E0B]',
            barColor:   '#F59E0B',
            icon:       'text-[#F59E0B]',
            title:      'text-[#92400E]',
            titleColor: '#92400E',
            msg:        'text-[#B45309]',
            msgColor:   '#B45309',
            label:      'Warning',
        },
        error: {
            bar:        'bg-[#EF4444]',
            barColor:   '#EF4444',
            icon:       'text-[#EF4444]',
            title:      'text-[#991B1B]',
            titleColor: '#991B1B',
            msg:        'text-[#B91C1C]',
            msgColor:   '#B91C1C',
            label:      'Error',
        },
    };

    // ── Core ────────────────────────────────────────────────────────────────
    let _timers = {};
    let _id = 0;

    function getStack() {
        return document.getElementById('toast-stack');
    }

    function show(type, message, opts = {}) {
        const stack = getStack();
        if (!stack) {
            console.warn('[Toast] #toast-stack not found in DOM');
            return;
        }

        // Enforce max toasts — remove oldest if needed
        const existing = stack.querySelectorAll('.toast-item');
        if (existing.length >= MAX_TOASTS) {
            dismiss(existing[0]);
        }

        const theme = THEMES[type] || THEMES.info;
        const id    = `toast-${++_id}`;
        const title = opts.title || theme.label;

        // Build toast element
        const el = document.createElement('div');
        el.id          = id;
        el.className   = 'toast-item pointer-events-auto w-full';
        el.setAttribute('role', type === 'error' ? 'alert' : 'status');
        el.setAttribute('aria-live', type === 'error' ? 'assertive' : 'polite');
        el.innerHTML   = buildHTML(id, type, theme, title, message);
        // Click-to-navigate support
if (typeof opts.onClick === 'function') {
    el.style.cursor = 'pointer';
    el.addEventListener('click', (ev) => {
        if (ev.target.closest('.toast-close')) return; // don't trigger on close button
        opts.onClick();
        clearTimeout(_timers[id]);
        dismiss(el);
    });
}

        // Entrance: start hidden (translate + opacity)
        el.style.cssText = 'opacity:0;transform:translateX(100%) scale(0.95);transition:none;';

        stack.appendChild(el);

        // Trigger animation on next frame
        requestAnimationFrame(() => {
            requestAnimationFrame(() => {
                el.style.cssText = `
                    opacity:1;
                    transform:translateX(0) scale(1);
                    transition: opacity ${ANIM_IN}ms cubic-bezier(0.16,1,0.3,1),
                                transform ${ANIM_IN}ms cubic-bezier(0.16,1,0.3,1);
                `;
            });
        });

        // Progress bar animation
        const progressBar = el.querySelector('.toast-progress');
        if (progressBar) {
            progressBar.style.transition = 'none';
            progressBar.style.width      = '100%';
            requestAnimationFrame(() => {
                requestAnimationFrame(() => {
                    progressBar.style.transition = `width ${DURATION}ms linear`;
                    progressBar.style.width      = '0%';
                });
            });
        }

        // Auto-dismiss
        _timers[id] = setTimeout(() => dismiss(el), DURATION);

        // Pause on hover
        el.addEventListener('mouseenter', () => {
            clearTimeout(_timers[id]);
            if (progressBar) {
                const pct = parseFloat(progressBar.style.width) || 0;
                progressBar.style.transition = 'none';
                progressBar.style.width      = pct + '%';
            }
        });
        el.addEventListener('mouseleave', () => {
            const pct          = parseFloat((progressBar ? progressBar.style.width : null)) || 0;
            const remaining    = (pct / 100) * DURATION;
            if (progressBar) {
                progressBar.style.transition = `width ${remaining}ms linear`;
                progressBar.style.width      = '0%';
            }
            _timers[id] = setTimeout(() => dismiss(el), remaining);
        });

        // Close button
        el.querySelector('.toast-close')?.addEventListener('click', () => {
            clearTimeout(_timers[id]);
            dismiss(el);
        });

        return id;
    }

    function dismiss(el) {
        if (!el || el._dismissing) return;
        el._dismissing = true;
        el.style.pointerEvents = 'none';

        el.style.cssText = `
            opacity:0;
            transform:translateX(110%) scale(0.95);
            transition: opacity ${ANIM_OUT}ms cubic-bezier(0.4,0,1,1),
                        transform ${ANIM_OUT}ms cubic-bezier(0.4,0,1,1);
            max-height: ${el.offsetHeight}px;
            overflow: hidden;
            pointer-events: none;
        `;

        // Collapse height after slide-out
        setTimeout(() => {
            el.style.maxHeight  = '0';
            el.style.marginBottom = '0';
            el.style.transition += `, max-height 200ms ease, margin 200ms ease`;
            setTimeout(() => el.remove(), 220);
        }, ANIM_OUT);
    }

    function buildHTML(id, type, theme, title, message) {
        return `
<div class="toast-card relative flex items-center gap-3.5 pl-4 pr-3.5 py-3.5 rounded-2xl bg-white border border-black/[0.04] overflow-hidden select-none"
     style="box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.08), 0 8px 10px -6px rgba(0, 0, 0, 0.04); background-color: #ffffff; min-width: 270px; max-width: 360px;">

  <!-- Left vertical accent bar -->
  <div class="absolute left-0 top-0 bottom-0 w-[5px] ${theme.bar}" style="background-color: ${theme.barColor};"></div>

  <!-- Left Icon -->
  <div class="flex-shrink-0 ml-1 flex items-center justify-center ${theme.icon}" style="color: ${theme.barColor};">
    ${ICONS[type] || ICONS.info}
  </div>

  <!-- Body -->
  <div class="flex-1 min-w-0 pr-5 flex flex-col justify-center">
    <div class="font-bold text-[14.5px] leading-tight tracking-tight ${theme.title}" style="color: ${theme.titleColor};">${escHtml(title)}</div>
    ${message ? `<div class="text-[13px] font-medium leading-snug mt-1 ${theme.msg} break-words" style="color: ${theme.msgColor};">${escHtml(message)}</div>` : ''}
  </div>

  <!-- Close button -->
  <button type="button"
          class="toast-close absolute top-2.5 right-2.5 p-1 rounded-full
                 text-gray-400 hover:text-gray-600 hover:bg-gray-100/70
                 transition-colors focus:outline-none"
          aria-label="Dismiss notification">
    <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
      <line x1="18" y1="6" x2="6" y2="18"/>
      <line x1="6" y1="6" x2="18" y2="18"/>
    </svg>
  </button>

  <!-- Progress bar -->
  <div class="absolute bottom-0 left-0 right-0 h-[2px] bg-transparent overflow-hidden rounded-b-2xl pointer-events-none">
    <div class="toast-progress h-full ${theme.bar} rounded-b-2xl" style="background-color: ${theme.barColor}; opacity: 0.35; width: 100%;"></div>
  </div>

</div>
        `.trim();
    }

    function escHtml(str) {
        const d = document.createElement('div');
        d.textContent = str;
        return d.innerHTML;
    }

    // ── Public API ──────────────────────────────────────────────────────────
    window.Toast = {
        error:   (msg, opts) => show('error',   msg, opts),
        success: (msg, opts) => show('success', msg, opts),
        warning: (msg, opts) => show('warning', msg, opts),
        info:    (msg, opts) => show('info',    msg, opts),
        show,
        dismiss,
    };

    // ── Universal Toast Event Listener ──────────────────────────────────────
    // Deduplication tracker so multiple event sources don't double-fire within 350ms
    let _lastToastKey = '';
    let _lastToastTime = 0;

    function handleToastPayload(payload) {
        if (!payload) return;
        if (Array.isArray(payload)) {
            payload = payload[0] || {};
        }
        const { type = 'info', message = '', title, onClick } = payload;
        if (!message && !title) return;

        const key = type + ':' + (title || '') + ':' + (message || '');
        const now = Date.now();
        if (key === _lastToastKey && (now - _lastToastTime) < 350) {
            return; // ignore duplicate fire within 350ms
        }
        _lastToastKey = key;
        _lastToastTime = now;

        window.Toast.show(type, message, { title, onClick });
    }

    // Listen on window and document for native CustomEvents
    window.addEventListener('toast', (e) => handleToastPayload(e.detail));
    document.addEventListener('toast', (e) => handleToastPayload(e.detail));

    // Listen for Livewire 3 events
    document.addEventListener('livewire:init', () => {
        if (window.Livewire) {
            Livewire.on('toast', (eventData) => {
                handleToastPayload(eventData);
            });
        }
    });

    // ── Swal Shim (route Swal.fire({ toast: true }) through Toast) ──────────
    if (typeof window !== 'undefined') {
        const patchSwal = function () {
            if (window.Swal && !window.Swal._toastPatched) {
                const origFire = window.Swal.fire;
                window.Swal.fire = function (...args) {
                    if (args[0] && typeof args[0] === 'object' && args[0].toast) {
                        const opts = args[0];
                        const type = opts.icon || 'info';
                        const msg = opts.text || (opts.title ? '' : 'Notification');
                        const title = opts.title || undefined;
                        window.Toast.show(type, msg, { title });
                        return Promise.resolve({ isConfirmed: true });
                    }
                    return origFire.apply(this, args);
                };
                window.Swal._toastPatched = true;
            }
        };
        patchSwal();
        document.addEventListener('DOMContentLoaded', patchSwal);
        document.addEventListener('livewire:init', patchSwal);
    }

    // ── Safety net: intercept Livewire's XHR at fetch level ─────────────────
    // Livewire v3 sometimes renders its overlay before the commit hook fires.
    // We patch window.fetch to intercept 403/422/4xx/5xx from Livewire's
    // /_livewire/update endpoint and handle them as toasts.
    (function patchFetchForLivewire() {
        const _originalFetch = window.fetch;
        // Save original fetch globally so the offline ping poller can use it
        // without going through this patch (avoids recursive offline triggers).
        window._rawFetch = _originalFetch;

        window.fetch = async function (...args) {
            const url = typeof args[0] === 'string' ? args[0] : (args[0]?.url || '');

            // Only intercept Livewire's own update endpoint
            if (!url.includes('/livewire/update') && !url.includes('livewire/message')) {
                return _originalFetch.apply(this, args);
            }

            let response;
            try {
                response = await _originalFetch.apply(this, args);
            } catch (networkError) {
                // Aborted requests (e.g. typing debounces or user navigating) are normal, not offline errors
                if (networkError.name === 'AbortError') {
                    throw networkError;
                }

                // Only trigger offline mode if browser itself confirms it's offline
                if (navigator.onLine === false) {
                    if (window._triggerOfflineMode) {
                        window._triggerOfflineMode();
                    }
                }
                throw networkError;
            }

            // If the response is an error status, intercept it
            if (!response.ok && response.status >= 400) {
                const cloned = response.clone();

                // Parse and show toast asynchronously (don't block the return)
                cloned.json().then(body => {
                    const msg = body?.message || body?.error || 'An unexpected error occurred.';
                    const clean = String(msg).replace(/<[^>]*>/g, '').trim();

                    if (response.status === 403) {
                        window.Toast.error(clean, { title: 'Permission Denied' });
                    } else if (response.status === 422) {
                        window.Toast.warning(clean, { title: 'Validation Error' });
                    } else if (response.status === 401) {
                        window.Toast.warning('Your session has expired. Please refresh the page.', { title: 'Session Expired' });
                    } else if (response.status >= 500) {
                        window.Toast.error('A server error occurred. Please try again.', { title: 'Server Error' });
                    } else {
                        window.Toast.warning(clean, { title: `Error ${response.status}` });
                    }
                }).catch(() => {
                    if (response.status === 403) {
                        window.Toast.error(
                            'You do not have permission to perform this action.',
                            { title: 'Permission Denied' }
                        );
                    }
                });
            }

            return response;
        };
    })();

    // ── Livewire v3 global error hook ───────────────────────────────────────
    // Livewire v3 uses the 'commit' hook (not 'request').
    // The fail() callback fires when the server returns a non-2xx response.
    // We call preventDefault() to suppress Livewire's own black-screen overlay,
    // then parse the JSON body and show a toast instead.
    document.addEventListener('livewire:init', () => {

        Livewire.hook('commit', ({ fail }) => {
            fail(({ status, response, preventDefault }) => {

                // ── Suppress Livewire's native black-screen error overlay ──
                preventDefault();

                // Clone the response so we can read its body (responses are single-use)
                const cloned = response.clone();

                cloned.json().then((body) => {

                    let userMessage = 'An unexpected error occurred. Please try again.';

                    if (body?.message) {
                        userMessage = body.message;
                    } else if (body?.error) {
                        userMessage = body.error;
                    } else if (typeof body === 'string' && body.length < 300) {
                        userMessage = body;
                    }

                    // Strip any stray HTML (e.g. from Laravel debug error pages)
                    userMessage = userMessage.replace(/<[^>]*>/g, '').trim();

                    if (status === 403) {
                        window.Toast.error(userMessage, { title: 'Permission Denied' });
                    } else if (status === 422) {
                        window.Toast.warning(userMessage, { title: 'Validation Error' });
                    } else if (status === 401) {
                        window.Toast.warning('Your session has expired. Please refresh the page.', { title: 'Session Expired' });
                    } else if (status >= 500) {
                        window.Toast.error('A server error occurred. Please try again or contact support.', { title: 'Server Error' });
                    } else {
                        window.Toast.warning(userMessage, { title: `Error ${status}` });
                    }

                }).catch(() => {
                    // Body wasn't JSON — fall back to a safe generic message
                    if (status === 403) {
                        window.Toast.error(
                            'You do not have permission to perform this action.',
                            { title: 'Permission Denied' }
                        );
                    } else {
                        window.Toast.error(
                            'An unexpected error occurred. Please refresh the page.',
                            { title: `Error ${status}` }
                        );
                    }
                });
            });
        });
    });

    // ── Offline / Online detection ──────────────────────────────────────────
    // We run a continuous background ping every 5 seconds rather than relying
    // on the browser 'offline'/'online' events (which are unreliable) or waiting
    // for a Livewire fetch to fail (which only happens on user interaction).
    //
    // Flow:
    //   • Ping succeeds and we were offline → dismiss banner, show "Back Online",
    //     reload after 1.5 s.
    //   • Ping fails and we were online → show persistent offline banner.
    //   • Ping fails and we were already offline → do nothing (banner already up).

    var _offlineActive       = false;
    var _offlineEl           = null;
    var _consecutiveFailures = 0;
    var MAX_CONSECUTIVE_FAIL = 3;

    function _getPingUrl() {
        var base = (window.location.pathname.startsWith('/WBC') ? '/WBC' : '');
        return base + '/ping?_=' + Date.now();
    }

    function _showOfflineBanner() {
        if (_offlineActive) return;
        _offlineActive = true;

        var toastId = window.Toast.show('error',
            'You are offline. Waiting for connection\u2026',
            { title: 'No Internet Connection' }
        );

        if (toastId) {
            // Cancel the auto-dismiss timer (uses IIFE-scoped _timers directly)
            clearTimeout(_timers[toastId]);
            delete _timers[toastId];

            // Freeze the progress bar at 100%
            var stack = document.getElementById('toast-stack');
            var el    = stack ? stack.querySelector('#' + toastId) : null;
            if (el) {
                var bar = el.querySelector('.toast-progress');
                if (bar) { bar.style.transition = 'none'; bar.style.width = '100%'; }
                _offlineEl = el;
            }
        }
    }

    function _onReconnected() {
        if (!_offlineActive) return;
        _offlineActive = false;
        _consecutiveFailures = 0;

        if (_offlineEl) { dismiss(_offlineEl); _offlineEl = null; }

        window.Toast.show('success',
            'Internet connection restored.',
            { title: 'Back Online' }
        );
    }

    // Expose for the fetch-patch error handler
    window._triggerOfflineMode = _showOfflineBanner;

    // Background connectivity ping — runs every 8 seconds
    (function _bgPoll() {
        var rawFetch = window._rawFetch || window.fetch;
        rawFetch(_getPingUrl(), { method: 'HEAD', cache: 'no-store' })
            .then(function (r) {
                if (r.status < 500) {
                    _consecutiveFailures = 0;
                    _onReconnected();
                } else {
                    _consecutiveFailures++;
                    if (_consecutiveFailures >= MAX_CONSECUTIVE_FAIL || navigator.onLine === false) {
                        _showOfflineBanner();
                    }
                }
            })
            .catch(function () {
                _consecutiveFailures++;
                if (_consecutiveFailures >= MAX_CONSECUTIVE_FAIL || navigator.onLine === false) {
                    _showOfflineBanner();
                }
            })
            .finally(function () {
                setTimeout(_bgPoll, 8000);
            });
    })();

    // Instant browser offline event (e.g. WiFi turned off)
    window.addEventListener('offline', function () {
        _consecutiveFailures = MAX_CONSECUTIVE_FAIL;
        _showOfflineBanner();
    });

    window.addEventListener('online', function () {
        var rawFetch = window._rawFetch || window.fetch;
        rawFetch(_getPingUrl(), { method: 'HEAD', cache: 'no-store' })
            .then(function (r) {
                if (r.status < 500) {
                    _consecutiveFailures = 0;
                    _onReconnected();
                }
            })
            .catch(function () { /* still offline */ });
    });


})();