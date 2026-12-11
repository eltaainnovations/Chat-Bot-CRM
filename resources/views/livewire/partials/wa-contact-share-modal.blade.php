{{--
    ═══════════════════════════════════════════════════════════════════════
    resources/views/livewire/partials/wa-contact-share-modal.blade.php

    "Share to WhatsApp Contact" modal.

    Features:
    ─ Loads contacts from session cache (via /wa/contacts endpoint)
    ─ Search + multi-select contacts with avatars
    ─ Message input (with send-on-Enter support)
    ─ Per-contact sent / failed badges after sending
    ─ Auto-close 2 s after all messages delivered

    Livewire props:
      $showWaShareModal   bool
      $waShareResults     [phone => 'sent'|'failed']

    Wire methods:
      closeWaShareModal()
      sendToWaContacts(array $contacts, string $message)
      getWhatsAppContacts()   ← reused from existing flow
    ═══════════════════════════════════════════════════════════════════════
--}}

@if($showWaShareModal)
<div
    x-data="waContactShareModal()"
    x-init="init()"
    class="fixed inset-0 z-[700] flex items-end sm:items-center justify-center p-0 sm:p-4"
    style="background: rgba(0,0,0,0.78); backdrop-filter: blur(4px);"
    @keydown.escape.window="$wire.closeWaShareModal()"
    @wa-contacts-fetch.window="fetchContactsFromEndpoint()"
    @wa-contacts-loaded.window="onContactsLoaded($event)"
>
    <div
        class="relative w-full sm:max-w-lg rounded-t-2xl sm:rounded-2xl overflow-hidden shadow-2xl flex flex-col"
        style="background: #1D282F; border: 1px solid #2A3942; max-height: 92vh;"
        @click.stop
        x-transition:enter="transition ease-out duration-250"
        x-transition:enter-start="opacity-0 translate-y-8 sm:translate-y-0 sm:scale-95"
        x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
    >

        {{-- ══ Header ══════════════════════════════════════════════════ --}}
        <div class="flex-shrink-0 px-5 py-4 flex items-center justify-between"
             style="background: #075E54;">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-full bg-white/20 flex items-center justify-center">
                    <svg class="w-5 h-5 text-white" fill="currentColor" viewBox="0 0 24 24">
                        <path d="M20.572 3.428A11.934 11.934 0 0012.002 0C5.459 0 .08 5.378.08 11.921c0 2.1.549 4.15 1.594 5.958L0 24l6.335-1.662a11.944 11.944 0 005.667 1.441h.005c6.54 0 11.918-5.378 11.918-11.921 0-3.185-1.238-6.18-3.353-8.43zM12.002 21.785a9.907 9.907 0 01-5.054-1.383l-.362-.215-3.758.986 1.002-3.662-.236-.376a9.88 9.88 0 01-1.515-5.214c0-5.465 4.448-9.914 9.926-9.914 2.65 0 5.14 1.033 7.012 2.908a9.864 9.864 0 012.907 7.006c-.003 5.465-4.451 9.864-9.922 9.864zm5.44-7.417c-.298-.15-1.765-.871-2.038-.97-.273-.099-.472-.149-.671.15-.199.298-.77.97-.944 1.17-.174.199-.347.224-.645.075-.298-.149-1.259-.464-2.398-1.48-.887-.79-1.485-1.765-1.659-2.063-.174-.298-.018-.459.131-.607.134-.134.298-.348.447-.522.149-.174.199-.298.298-.497.1-.199.05-.373-.025-.522-.075-.149-.671-1.617-.919-2.215-.242-.58-.487-.502-.671-.511-.174-.01-.373-.012-.572-.012-.199 0-.522.075-.795.373-.273.298-1.044 1.02-1.044 2.487s1.069 2.885 1.218 3.084c.149.199 2.104 3.21 5.097 4.5.712.308 1.268.491 1.701.629.715.227 1.367.195 1.882.118.574-.085 1.765-.722 2.014-1.419.248-.697.248-1.295.174-1.42-.074-.124-.273-.198-.571-.348z"/>
                    </svg>
                </div>
                <div>
                    <h3 class="text-sm font-semibold text-white">Share to Contact</h3>
                    <p class="text-[11px] text-green-200">
                        Select contacts and send a message
                    </p>
                </div>
            </div>
            <button wire:click="closeWaShareModal"
                    class="p-1.5 rounded-full hover:bg-white/20 text-white/70 hover:text-white transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>

        {{-- ══ Search + Refresh ════════════════════════════════════════ --}}
        <div class="flex-shrink-0 px-4 py-3 border-b border-[#2A3942]" style="background: #1D282F;">
            <div class="flex gap-2">
                <div class="flex-1 relative">
                    <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-[#8696A0]"
                         fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                              d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                    <input
                        x-model="search"
                        type="text"
                        placeholder="Search contacts…"
                        autocomplete="off"
                        class="w-full pl-9 pr-4 py-2 rounded-full text-sm text-[#E9EDEF]
                               placeholder-[#8696A0] focus:outline-none focus:ring-1 focus:ring-[#00A884]"
                        style="background: #2A3942;"
                    >
                </div>
                <button type="button" @click="loadContacts()"
                        :disabled="loading"
                        title="Refresh contacts"
                        class="px-3 py-2 rounded-full border border-[#3D5466] hover:border-[#00A884]
                               text-[#8696A0] hover:text-[#00A884] transition-all disabled:opacity-40"
                        style="background: #2A3942;">
                    <svg class="w-4 h-4" :class="loading ? 'animate-spin' : ''"
                         fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                              d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                    </svg>
                </button>
            </div>
        </div>

        {{-- ══ Contact list ════════════════════════════════════════════ --}}
        <div class="flex-1 overflow-y-auto overscroll-contain" style="min-height:0; max-height: 340px;">

            {{-- Loading --}}
            <div x-show="loading" class="flex flex-col items-center justify-center py-12 gap-2">
                <svg class="w-7 h-7 text-[#00A884] animate-spin" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"/>
                </svg>
                <p class="text-xs text-[#8696A0]">Loading contacts…</p>
            </div>

            {{-- Error --}}
            <div x-show="!loading && error" class="flex flex-col items-center justify-center py-10 gap-2 px-4 text-center">
                <svg class="w-8 h-8 text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                          d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                </svg>
                <p class="text-xs text-red-400" x-text="error"></p>
                <button @click="loadContacts()" type="button"
                        class="mt-1 text-xs text-[#00A884] hover:underline">Try again</button>
            </div>

            {{-- Empty search result --}}
            <div x-show="!loading && !error && filtered.length === 0 && contacts.length > 0"
                 class="flex flex-col items-center justify-center py-10 gap-2">
                <svg class="w-8 h-8 text-[#3D5466]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                          d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                </svg>
                <p class="text-xs text-[#8696A0]">No contacts match your search</p>
            </div>

            {{-- Contacts --}}
            <template x-for="c in filtered" :key="c.id">
                <button type="button"
                    @click="toggle(c)"
                    :disabled="sending"
                    class="w-full flex items-center gap-3 px-4 py-3 transition-colors text-left border-b border-[#2A3942]/40"
                    :class="isSelected(c) ? 'bg-[#182229]' : 'hover:bg-[#202C33]'"
                >
                    {{-- Avatar --}}
                    <div class="w-11 h-11 rounded-full flex items-center justify-center
                                text-white text-base font-bold uppercase flex-shrink-0"
                         :style="`background: ${avatarColor(c.name || c.phone)}`"
                         x-text="(c.name || c.phone || '?')[0].toUpperCase()">
                    </div>

                    {{-- Name + phone --}}
                    <div class="flex-1 min-w-0">
                        <p class="text-sm font-semibold text-[#E9EDEF] truncate" x-text="c.name || 'Unknown'"></p>
                        <p class="text-xs text-[#8696A0] truncate" x-text="'+' + c.phone"></p>
                    </div>

                    {{-- Status / checkbox --}}
                    <div class="flex-shrink-0 w-6 h-6 flex items-center justify-center">
                        <template x-if="resultFor(c) === 'sent'">
                            <svg class="w-5 h-5 text-[#34B7F1]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"
                                      d="M1.5 12.5l5 5 5-5M7 12.5L12 7.5M11.5 12.5l5 5 5-5M17 12.5L22 7.5"/>
                            </svg>
                        </template>
                        <template x-if="resultFor(c) === 'failed'">
                            <svg class="w-5 h-5 text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                      d="M6 18L18 6M6 6l12 12"/>
                            </svg>
                        </template>
                        <template x-if="!resultFor(c) && isSelected(c)">
                            <div class="w-5 h-5 rounded-full bg-[#00A884] flex items-center justify-center">
                                <svg class="w-3 h-3 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/>
                                </svg>
                            </div>
                        </template>
                        <template x-if="!resultFor(c) && !isSelected(c)">
                            <div class="w-5 h-5 rounded-full border-2 border-[#3D5466]"></div>
                        </template>
                    </div>
                </button>
            </template>
        </div>

        {{-- ══ Selected pill strip ════════════════════════════════════ --}}
        <div x-show="selected.length > 0"
             class="flex-shrink-0 px-4 py-2 border-t border-[#2A3942] overflow-x-auto"
             style="background: #202C33;">
            <div class="flex gap-2 min-w-max">
                <template x-for="c in selected" :key="c.id">
                    <div class="flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-medium text-white"
                         style="background: #075E54;">
                        <span x-text="c.name || c.phone"></span>
                        <button @click="toggle(c)" type="button"
                                class="text-white/70 hover:text-white ml-0.5">
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                            </svg>
                        </button>
                    </div>
                </template>
            </div>
        </div>

        {{-- ══ Message input ════════════════════════════════════════ --}}
        <div class="flex-shrink-0 px-4 py-3 border-t border-[#2A3942]" style="background: #202C33;">
            <textarea
                x-model="message"
                @keydown.enter.prevent.exact="canSend && send()"
                rows="3"
                placeholder="Type a message… (Enter to send)"
                :disabled="sending"
                class="w-full px-4 py-2.5 rounded-2xl text-sm text-[#E9EDEF] placeholder-[#8696A0]
                       resize-none focus:outline-none focus:ring-1 focus:ring-[#00A884]
                       disabled:opacity-50"
                style="background: #2A3942;"
            ></textarea>
        </div>

        {{-- ══ Footer ══════════════════════════════════════════════ --}}
        <div class="flex-shrink-0 px-4 py-3 flex items-center justify-between gap-3"
             style="background: #202C33; border-top: 1px solid #2A3942;">

            <button wire:click="closeWaShareModal"
                    :disabled="sending"
                    class="px-4 py-2 text-sm rounded-lg text-[#8696A0] hover:text-[#E9EDEF]
                           hover:bg-[#2A3942] transition-colors disabled:opacity-40">
                Cancel
            </button>

            <div class="flex items-center gap-3">
                <span x-show="selected.length > 0" class="text-xs text-[#8696A0]"
                      x-text="selected.length + ' contact' + (selected.length > 1 ? 's' : '') + ' selected'">
                </span>

                <button
                    @click="send()"
                    :disabled="!canSend || sending"
                    type="button"
                    class="flex items-center gap-2 px-5 py-2.5 rounded-full text-sm font-semibold
                           transition-all active:scale-95"
                    :class="canSend && !sending
                        ? 'bg-[#00A884] hover:bg-[#06CF9C] text-white'
                        : 'bg-[#2A3942] text-[#3D5466] cursor-not-allowed'"
                >
                    <template x-if="sending">
                        <svg class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
                        </svg>
                    </template>
                    <template x-if="!sending">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/>
                        </svg>
                    </template>
                    <span x-text="sending ? 'Sending…' : 'Send'"></span>
                </button>
            </div>
        </div>

        {{-- Contact count footer --}}
        <div x-show="!loading && !error && contacts.length > 0"
             class="flex-shrink-0 px-4 py-1.5 text-center border-t border-[#2A3942]"
             style="background: #1D282F;">
            <p class="text-[10px] text-[#8696A0]"
               x-text="filtered.length + ' of ' + contacts.length + ' contacts'"></p>
        </div>
    </div>
</div>
@endif

<script>
if (typeof window.waContactShareModal === 'undefined') {
    window.waContactShareModal = function() {
        return {
            contacts: [],
            selected: [],
            search:   '',
            message:  '',
            loading:  false,
            error:    '',
            sending:  false,
            results:  {},   // phone => 'sent'|'failed'

            // Avatar colour palette (deterministic from name)
            avatarColors: ['#075E54','#128C7E','#25D366','#34B7F1','#6B7280','#7C3AED','#DB2777','#D97706'],
            avatarColor(name) {
                let h = 0;
                for (let i = 0; i < (name||'').length; i++) h = (h * 31 + name.charCodeAt(i)) & 0xFFFFFF;
                return this.avatarColors[Math.abs(h) % this.avatarColors.length];
            },

            init() {
                // Sync results from Livewire
                this.$watch('$wire.waShareResults', v => {
                    this.results = v || {};
                    this.sending = false;
                });
                // Load contacts immediately
                this.loadContacts();
            },

            get filtered() {
                if (!this.search) return this.contacts;
                const q = this.search.toLowerCase();
                return this.contacts.filter(c =>
                    (c.name || '').toLowerCase().includes(q) ||
                    (c.phone || '').includes(q)
                );
            },

            get canSend() {
                return this.selected.length > 0 && this.message.trim().length > 0;
            },

            toggle(c) {
                const idx = this.selected.findIndex(s => s.id === c.id);
                if (idx >= 0) this.selected.splice(idx, 1);
                else this.selected.push(c);
            },

            isSelected(c) {
                return this.selected.some(s => s.id === c.id);
            },

            resultFor(c) {
                // results keyed by raw phone (digits only)
                const phone = (c.phone || '').replace(/\D/g, '');
                return this.results[phone] || null;
            },

            loadContacts() {
                // If already in global chatApp state, reuse
                const chatEl = document.querySelector('[x-data]');
                if (chatEl && chatEl._x_dataStack) {
                    for (const scope of chatEl._x_dataStack) {
                        if (scope.waContacts && scope.waContacts.length > 0) {
                            this.contacts = scope.waContacts;
                            return;
                        }
                    }
                }
                // Otherwise fetch fresh via Livewire
                this.loading = true;
                this.error   = '';
                this.$wire.getWhatsAppContacts();
            },

            fetchContactsFromEndpoint() {
                fetch('/wa/contacts', {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                })
                .then(r => r.json())
                .then(data => {
                    window.dispatchEvent(new CustomEvent('wa-contacts-loaded', {
                        detail: { contacts: data, error: '' }
                    }));
                })
                .catch(err => {
                    window.dispatchEvent(new CustomEvent('wa-contacts-loaded', {
                        detail: { contacts: [], error: err.message || 'Failed to load contacts' }
                    }));
                });
            },

            onContactsLoaded(event) {
                const { contacts, error } = event.detail || {};
                this.loading  = false;
                this.error    = error || '';
                if (!error && Array.isArray(contacts)) {
                    this.contacts = contacts;
                }
            },

            send() {
                if (!this.canSend) return;
                this.sending = true;
                this.results = {};
                this.$wire.sendToWaContacts(
                    this.selected.map(c => ({ name: c.name, phone: c.phone })),
                    this.message
                );
            },
        };
    };
}
</script>