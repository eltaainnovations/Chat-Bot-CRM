{{-- ── Scheduled Messages Panel ──────────────────────── --}}
<div class="w-full" x-show="isDeviceConnected" style="{{ !$isDeviceConnected ? 'display: none;' : '' }}">
    <div class="flex items-center justify-between mb-3">
        <h4 class="text-xs font-bold text-[#00A884] flex items-center gap-2">
            <svg class="w-3.5 h-3.5 text-amber-500 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                <circle cx="12" cy="12" r="10"/>
                <polyline points="12 6 12 12 16 14"/>
            </svg>
            <span>Scheduled Messages</span>
        </h4>
        <div class="flex items-center gap-2">
            @if(($pendingScheduledCount ?? 0) > 0)
            <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-amber-50 text-amber-700 border border-amber-200">
                {{ $pendingScheduledCount }} pending
            </span>
            @endif
            <button type="button" @click.prevent.stop wire:click="openScheduleModal" wire:loading.attr="disabled"
                class="text-[11px] font-bold text-[#00A884] hover:text-[#075E54] hover:underline inline-flex items-center gap-1 cursor-pointer transition-colors disabled:opacity-50">
                <svg wire:loading.remove wire:target="openScheduleModal" class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                <svg wire:loading wire:target="openScheduleModal" class="w-3 h-3 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path></svg>
                <span>Schedule</span>
            </button>
        </div>
    </div>

    @if(($pendingScheduledCount ?? 0) > 0)
    <div wire:poll.60s.visible="checkAndSendDueScheduledMessages" class="hidden"></div>
    @endif

    @if(isset($scheduledMessages) && $scheduledMessages->count() > 0)
    <div class="space-y-2.5">
        @foreach($scheduledMessages as $sched)
        <div class="p-3 rounded-2xl border border-amber-200/70 bg-gradient-to-br from-amber-50/60 to-orange-50/30 hover:border-amber-300 transition-all flex flex-col gap-2 shadow-2xs">
            @php
                $metaTz = $sched->meta_json['timezone'] ?? null;
                $targetFmt = $sched->meta_json['target_formatted'] ?? null;
                $sysTz = \App\Helpers\TimezoneHelper::getSystemTimezone();
                $isDiffTz = $metaTz && $metaTz !== $sysTz;
            @endphp
            <div class="flex items-start justify-between gap-2">
                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-1.5 text-amber-900 font-semibold text-xs">
                        <svg class="w-3.5 h-3.5 text-amber-600 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <circle cx="12" cy="12" r="10"/>
                            <polyline points="12 6 12 12 16 14"/>
                        </svg>
                        <span class="truncate" title="Office Time: {{ $sched->scheduled_at->format('l, d F Y, h:i A') }} ({{ $sysTz }})">
                            {{ $sched->scheduled_at->format('d M, h:i A') }}
                        </span>
                        @if($isDiffTz && $targetFmt)
                        <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-blue-100 text-blue-700 border border-blue-200 shrink-0" title="Recipient Local Time">
                            Client: {{ explode(',', $targetFmt)[1] ?? $targetFmt }}
                        </span>
                        @endif
                    </div>
                    @if($isDiffTz)
                    <div class="text-[10px] text-gray-500 font-medium flex items-center gap-1 mt-0.5 truncate">
                        <span class="inline-block w-1.5 h-1.5 rounded-full bg-blue-500"></span>
                        <span class="truncate" title="{{ $metaTz }}">Target TZ: {{ str_replace('_', ' ', explode('/', $metaTz)[1] ?? $metaTz) }}</span>
                    </div>
                    @endif
                </div>
                <span class="text-[10px] font-medium text-amber-600/90 whitespace-nowrap bg-white/80 px-1.5 py-0.5 rounded border border-amber-200/60 shrink-0">
                    {{ $sched->scheduled_at->diffForHumans() }}
                </span>
            </div>

            <p class="text-xs text-gray-800 bg-white/85 p-2.5 rounded-xl border border-amber-100/80 leading-relaxed whitespace-pre-wrap break-words max-h-24 overflow-y-auto">
                {{ $sched->message_body }}
            </p>

            <div class="flex items-center justify-between pt-1 border-t border-amber-100/80">
                <span class="text-[10px] text-gray-400 truncate max-w-[120px]">
                    by {{ $sched->user?->name ?? 'You' }}
                </span>

                <div class="flex items-center gap-1.5">
                    {{-- Send Now button --}}
                    <button type="button" wire:click="sendScheduledMessageNow({{ $sched->id }})" wire:loading.attr="disabled"
                        class="px-2.5 py-1 rounded-lg bg-[#00A884] hover:bg-[#075E54] text-white text-[11px] font-semibold flex items-center gap-1 transition-all shadow-xs active:scale-95 cursor-pointer"
                        title="Send immediately to WhatsApp">
                        <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 24 24"><path d="M2.01 21L23 12 2.01 3 2 10l15 2-15 2z"/></svg>
                        <span>Send Now</span>
                    </button>

                    {{-- Edit / Reschedule button --}}
                    <button type="button" wire:click="startEditScheduledMessage({{ $sched->id }})"
                        class="p-1 rounded-lg text-gray-500 hover:text-gray-800 hover:bg-white border border-transparent hover:border-gray-200 transition-all cursor-pointer"
                        title="Edit text or reschedule time">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                        </svg>
                    </button>

                    {{-- Cancel button --}}
                    <button type="button" wire:click="cancelScheduledMessage({{ $sched->id }})"
                        class="p-1 rounded-lg text-red-400 hover:text-red-600 hover:bg-red-50 border border-transparent hover:border-red-200 transition-all cursor-pointer"
                        title="Cancel this scheduled message">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                        </svg>
                    </button>
                </div>
            </div>
        </div>
        @endforeach
    </div>
    @else
    <div class="flex flex-col items-center py-5 text-center bg-gray-50/70 rounded-2xl border border-dashed border-gray-200/80 p-4">
        <div class="w-9 h-9 rounded-xl flex items-center justify-center mb-2 bg-amber-500/10 text-amber-600">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                <circle cx="12" cy="12" r="10"/>
                <polyline points="12 6 12 12 16 14"/>
            </svg>
        </div>
        <p class="text-xs text-gray-500 font-medium">No pending scheduled messages</p>
        <p class="text-[10px] text-gray-400 mt-0.5 max-w-[200px]">Schedule a message to send automatically at a specific time.</p>
        <button type="button" @click.prevent.stop wire:click="openScheduleModal" wire:loading.attr="disabled"
            class="mt-3 px-3 py-1 rounded-lg bg-white border border-gray-200 text-gray-700 hover:border-[#00A884] hover:text-[#00A884] text-[11px] font-semibold transition-colors shadow-2xs cursor-pointer inline-flex items-center gap-1.5 disabled:opacity-50">
            <svg wire:loading.remove wire:target="openScheduleModal" class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
            <svg wire:loading wire:target="openScheduleModal" class="w-3 h-3 animate-spin text-[#00A884]" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path></svg>
            <span>Schedule Message</span>
        </button>
    </div>
    @endif
</div>
