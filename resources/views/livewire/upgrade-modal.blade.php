<div x-data="{
    isOpen: @entangle('isOpen').live,
    selectedPlan: @entangle('selectedPlan').live,
    billingCycle: @entangle('billingCycle').live,
    init() {
        window.addEventListener('open-upgrade-modal', () => {
            this.isOpen = true;
        });
    },
    closeModal() {
        this.isOpen = false;
        $wire.closeModal();
    }
}"
@open-upgrade-modal.window="isOpen = true"
@keydown.escape.window="closeModal()"
x-cloak
x-show="isOpen"
class="fixed inset-0 z-[99999] flex items-center justify-center p-3 sm:p-5 overflow-y-auto bg-gray-950/70 backdrop-blur-sm select-none"
style="display: none;">

    {{-- Modal Dialog Container --}}
    <div class="relative w-full max-w-4xl bg-white rounded-3xl shadow-2xl border border-gray-100 overflow-hidden my-auto text-left transition-all transform pointer-events-auto max-h-[94vh] flex flex-col"
         x-show="isOpen"
         x-transition:enter="transition ease-out duration-200 transform"
         x-transition:enter-start="opacity-0 scale-95 translate-y-1"
         x-transition:enter-end="opacity-100 scale-100 translate-y-0"
         x-transition:leave="transition ease-in duration-150 transform"
         x-transition:leave-start="opacity-100 scale-100 translate-y-0"
         x-transition:leave-end="opacity-0 scale-95 translate-y-1"
         @click.outside="closeModal()">

        {{-- ── Header ── --}}
        <div class="relative px-6 pt-5 pb-4 bg-gradient-to-b from-gray-50/90 via-white to-white border-b border-gray-100 text-center shrink-0">
            {{-- Close Button --}}
            <button type="button"
                    @click="closeModal()"
                    class="absolute top-4 right-4 w-8 h-8 rounded-full bg-gray-100 hover:bg-gray-200 text-gray-400 hover:text-gray-700 flex items-center justify-center transition-colors cursor-pointer active:scale-90 z-20">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>

            {{-- Status Pill --}}
            <div class="inline-flex items-center gap-1.5 px-3 py-0.5 rounded-full text-[11px] font-bold uppercase tracking-wider mb-1.5 {{ $isExpired ? 'bg-rose-50 text-rose-700 border border-rose-200' : ($isUpgraded ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-amber-50 text-amber-700 border border-amber-200') }}">
                @if($isExpired)
                    <span class="w-1.5 h-1.5 rounded-full bg-rose-500 animate-ping"></span>
                    <span>14-Day Free Trial Expired</span>
                @elseif($isUpgraded)
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                    <span>Pro Plan Active</span>
                @else
                    <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                    <span>{{ $daysRemaining }} Days Left on Trial</span>
                @endif
            </div>

            <h2 class="text-xl sm:text-2xl font-black text-gray-900 tracking-tight">Upgrade Your WBC Workspace</h2>
            <p class="text-xs sm:text-sm text-gray-500 mt-0.5 max-w-md mx-auto">
                Restore multi-device WhatsApp sync, AI message drafting, and unlimited team messaging.
            </p>

            {{-- Billing Cycle Switcher --}}
            <div class="mt-3 flex items-center justify-center">
                <div class="inline-flex items-center p-1 bg-gray-100 rounded-xl border border-gray-200/80 text-xs font-semibold">
                    <button type="button"
                            @click="billingCycle = 'monthly'; $wire.setBillingCycle('monthly')"
                            :class="billingCycle === 'monthly' ? 'bg-white text-gray-900 shadow-xs' : 'text-gray-500 hover:text-gray-900'"
                            class="px-3.5 py-1 rounded-lg transition-all cursor-pointer">
                        Monthly
                    </button>
                    <button type="button"
                            @click="billingCycle = 'annual'; $wire.setBillingCycle('annual')"
                            :class="billingCycle === 'annual' ? 'bg-white text-gray-900 shadow-xs' : 'text-gray-500 hover:text-gray-900'"
                            class="px-3.5 py-1 rounded-lg transition-all cursor-pointer flex items-center gap-1.5">
                        <span>Yearly</span>
                        <span class="px-1.5 py-0.2 rounded-md bg-emerald-100 text-emerald-800 text-[10px] font-black uppercase tracking-wider">Save 20%</span>
                    </button>
                </div>
            </div>
        </div>

        {{-- ── Plan Cards Grid ── --}}
        <div class="p-5 sm:p-6 overflow-y-auto flex-1 bg-white">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 sm:gap-5 items-stretch">

                {{-- 1. Starter Plan --}}
                <div class="rounded-2xl p-5 border border-gray-200 hover:border-gray-300 bg-white transition-all duration-200 flex flex-col justify-between hover:shadow-md relative">
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <h3 class="font-bold text-gray-900 text-base">Starter</h3>
                            <span class="text-[10px] font-bold px-2 py-0.5 rounded-md bg-gray-100 text-gray-600 uppercase">Solo</span>
                        </div>
                        <p class="text-[11px] text-gray-500">For single account &amp; freelancers</p>

                        <div class="my-3 pb-3 border-b border-gray-100">
                            <div class="flex items-baseline gap-1">
                                <span class="text-2xl sm:text-3xl font-black text-gray-900" x-text="billingCycle === 'annual' ? '₹799' : '₹999'">₹999</span>
                                <span class="text-xs text-gray-500 font-medium">/ mo</span>
                            </div>
                            <span class="text-[10px] text-gray-400" x-text="billingCycle === 'annual' ? 'billed annually (₹9,588/yr)' : 'billed monthly'"></span>
                        </div>

                        <ul class="space-y-2.5 text-xs text-gray-700">
                            <li class="flex items-start gap-2">
                                <svg class="w-4 h-4 text-emerald-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                <span><strong>1 Connected WhatsApp</strong> Number</span>
                            </li>
                            <li class="flex items-start gap-2">
                                <svg class="w-4 h-4 text-emerald-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                <span>Up to <strong>3 Team Members</strong></span>
                            </li>
                            <li class="flex items-start gap-2">
                                <svg class="w-4 h-4 text-emerald-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                <span>Real-Time Chats &amp; Contacts Sync</span>
                            </li>
                            <li class="flex items-start gap-2">
                                <svg class="w-4 h-4 text-emerald-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                <span>Quick Templates &amp; Tags</span>
                            </li>
                            <li class="flex items-start gap-2 text-gray-400">
                                <svg class="w-4 h-4 text-gray-300 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                                <span class="line-through">Dual Device Slot #2</span>
                            </li>
                            <li class="flex items-start gap-2 text-gray-400">
                                <svg class="w-4 h-4 text-gray-300 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                                <span class="line-through">AI Message Suggestions</span>
                            </li>
                        </ul>
                    </div>

                    <button type="button"
                            wire:click="confirmUpgrade('starter')"
                            wire:loading.attr="disabled"
                            class="w-full mt-5 py-2.5 px-3 rounded-xl text-xs font-bold bg-gray-100 hover:bg-gray-200 text-gray-800 transition-all cursor-pointer flex items-center justify-center gap-1 active:scale-95 disabled:opacity-50">
                        <span>Select Starter</span>
                    </button>
                </div>

                {{-- 2. Professional Plan (Hero Card) --}}
                <div class="rounded-2xl p-5 border-2 border-[#00A884] bg-gradient-to-b from-emerald-50/30 via-white to-white shadow-xl shadow-emerald-500/10 transition-all duration-200 flex flex-col justify-between relative">
                    {{-- Most Popular Floating Badge --}}
                    <div class="absolute -top-3 left-1/2 -translate-x-1/2 px-3 py-0.5 rounded-full bg-gradient-to-r from-emerald-600 via-[#00A884] to-teal-700 text-white text-[10px] font-black uppercase tracking-wider shadow-sm flex items-center gap-1 whitespace-nowrap">
                        <svg class="w-3 h-3 text-amber-300" fill="currentColor" viewBox="0 0 20 20"><path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/></svg>
                        <span>Most Popular • Best Value</span>
                    </div>

                    <div>
                        <div class="flex items-center justify-between mb-1 mt-0.5">
                            <h3 class="font-black text-gray-900 text-base">Professional</h3>
                            <span class="text-[10px] font-black px-2 py-0.5 rounded-md bg-emerald-100 text-emerald-800 uppercase">PRO</span>
                        </div>
                        <p class="text-[11px] text-emerald-700 font-semibold">Dual WhatsApp &amp; Team Power</p>

                        <div class="my-3 pb-3 border-b border-emerald-100">
                            <div class="flex items-baseline gap-1">
                                <span class="text-2xl sm:text-3xl font-black text-gray-900" x-text="billingCycle === 'annual' ? '₹1,999' : '₹2,499'">₹2,499</span>
                                <span class="text-xs text-gray-500 font-medium">/ mo</span>
                            </div>
                            <span class="text-[10px] text-emerald-700 font-medium" x-text="billingCycle === 'annual' ? 'billed annually (2 Months Free)' : 'billed monthly'"></span>
                        </div>

                        <ul class="space-y-2.5 text-xs text-gray-800">
                            <li class="flex items-start gap-2">
                                <svg class="w-4 h-4 text-[#00A884] shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                <span><strong>2 Connected WhatsApp Numbers</strong> (Simultaneous)</span>
                            </li>
                            <li class="flex items-start gap-2">
                                <svg class="w-4 h-4 text-[#00A884] shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                <span><strong>Unlimited Team Members</strong> &amp; Roles</span>
                            </li>
                            <li class="flex items-start gap-2">
                                <svg class="w-4 h-4 text-[#00A884] shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                <span><strong>AI Message Studio</strong> (Google Gemini &amp; Groq)</span>
                            </li>
                            <li class="flex items-start gap-2">
                                <svg class="w-4 h-4 text-[#00A884] shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                <span>Instant Real-Time Browser Notifications</span>
                            </li>
                            <li class="flex items-start gap-2">
                                <svg class="w-4 h-4 text-[#00A884] shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                <span>Team Mentions, Internal Notes &amp; Tasks</span>
                            </li>
                            <li class="flex items-start gap-2">
                                <svg class="w-4 h-4 text-[#00A884] shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                <span>Message Analytics &amp; Chat Audits</span>
                            </li>
                        </ul>
                    </div>

                    <button type="button"
                            wire:click="confirmUpgrade('pro')"
                            wire:loading.attr="disabled"
                            class="w-full mt-5 py-2.5 px-3 rounded-xl text-xs font-black bg-gradient-to-r from-emerald-600 via-[#00A884] to-teal-700 hover:from-emerald-700 hover:to-teal-800 text-white shadow-md shadow-emerald-600/30 transition-all cursor-pointer flex items-center justify-center gap-1.5 hover:scale-[1.01] active:scale-95 disabled:opacity-50">
                        <svg class="w-3.5 h-3.5 text-amber-300" fill="currentColor" viewBox="0 0 20 20"><path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/></svg>
                        <span>Upgrade to Pro Now →</span>
                    </button>
                </div>

                {{-- 3. Enterprise Plan --}}
                <div class="rounded-2xl p-5 border border-gray-200 hover:border-gray-300 bg-white transition-all duration-200 flex flex-col justify-between hover:shadow-md relative">
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <h3 class="font-bold text-gray-900 text-base">Enterprise</h3>
                            <span class="text-[10px] font-bold px-2 py-0.5 rounded-md bg-purple-100 text-purple-700 uppercase">Scale</span>
                        </div>
                        <p class="text-[11px] text-gray-500">For high message volume &amp; agencies</p>

                        <div class="my-3 pb-3 border-b border-gray-100">
                            <div class="flex items-baseline gap-1">
                                <span class="text-2xl sm:text-3xl font-black text-gray-900" x-text="billingCycle === 'annual' ? '₹4,799' : '₹5,999'">₹5,999</span>
                                <span class="text-xs text-gray-500 font-medium">/ mo</span>
                            </div>
                            <span class="text-[10px] text-gray-400" x-text="billingCycle === 'annual' ? 'billed annually (₹57,588/yr)' : 'billed monthly'"></span>
                        </div>

                        <ul class="space-y-2.5 text-xs text-gray-700">
                            <li class="flex items-start gap-2">
                                <svg class="w-4 h-4 text-emerald-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                <span><strong>Unlimited WhatsApp Numbers</strong></span>
                            </li>
                            <li class="flex items-start gap-2">
                                <svg class="w-4 h-4 text-emerald-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                <span>Dedicated High-Throughput Gateway</span>
                            </li>
                            <li class="flex items-start gap-2">
                                <svg class="w-4 h-4 text-emerald-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                <span>Webhook &amp; Custom REST API</span>
                            </li>
                            <li class="flex items-start gap-2">
                                <svg class="w-4 h-4 text-emerald-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                <span>Custom Domain &amp; White-labeling</span>
                            </li>
                            <li class="flex items-start gap-2">
                                <svg class="w-4 h-4 text-emerald-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                <span>24/7 Dedicated Account Manager &amp; SLA</span>
                            </li>
                        </ul>
                    </div>

                    <button type="button"
                            wire:click="confirmUpgrade('enterprise')"
                            wire:loading.attr="disabled"
                            class="w-full mt-5 py-2.5 px-3 rounded-xl text-xs font-bold bg-gray-100 hover:bg-gray-200 text-gray-800 transition-all cursor-pointer flex items-center justify-center gap-1 active:scale-95 disabled:opacity-50">
                        <span>Select Enterprise</span>
                    </button>
                </div>

            </div>
        </div>

        {{-- ── Bottom Trust Signals & Testing Bar ── --}}
        <div class="px-6 py-3 bg-gray-50 border-t border-gray-100 shrink-0 flex flex-wrap items-center justify-between gap-3 text-xs text-gray-500">
            {{-- Trust Badges --}}
            <div class="flex items-center gap-4 text-[11px]">
                <div class="flex items-center gap-1 text-gray-600">
                    <svg class="w-3.5 h-3.5 text-emerald-600" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M2.166 4.999A11.954 11.954 0 0010 1.944 11.954 11.954 0 0017.834 5c.11.65.166 1.32.166 2.001 0 5.225-3.34 9.67-8 11.317C5.34 16.67 2 12.225 2 7c0-.682.057-1.35.166-2.001zm11.541 3.708a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
                    <span class="font-medium">256-Bit SSL Encrypted</span>
                </div>
                <div class="flex items-center gap-1 text-gray-600">
                    <svg class="w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                    <span>Instant Activation</span>
                </div>
                <div class="flex items-center gap-1 text-gray-600 hidden sm:flex">
                    <svg class="w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                    <span>Cancel Anytime</span>
                </div>
            </div>

            {{-- Admin Developer Tools --}}
            <div class="flex items-center gap-1.5 text-[10px] ml-auto">
                <span class="text-gray-400 font-mono hidden md:inline">Test:</span>
                <button type="button"
                        wire:click="resetTrialForTesting"
                        wire:loading.attr="disabled"
                        title="Reset 14-day timer for testing"
                        class="px-2 py-0.5 rounded-md text-[10px] font-semibold bg-white hover:bg-gray-100 text-gray-600 border border-gray-200 transition-colors cursor-pointer">
                    Reset Trial
                </button>
                <button type="button"
                        wire:click="expireTrialForTesting"
                        wire:loading.attr="disabled"
                        title="Simulate expired trial"
                        class="px-2 py-0.5 rounded-md text-[10px] font-semibold bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 transition-colors cursor-pointer">
                    Expire Plan
                </button>
            </div>
        </div>

    </div>
</div>
