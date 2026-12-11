{{--
    resources/views/livewire/partials/conversation-actions.blade.php

    Drop-in replacement for the "Conversation Actions: Claim/Unclaim + Close/Reopen"
    block at the bottom of the contact-details sidebar in inbox.blade.php
    (around line 1127).

    Replace the entire:
        {{-- Conversation Actions: Claim/Unclaim + Close/Reopen --}}
        <div class="mt-auto ..."> ... </div>

    With:
        @include('livewire.partials.conversation-actions')

    What changed vs the original:
      - Claim button   → REMOVED for Team Members (Admin-only action)
      - Unclaim button → REMOVED for Team Members (Admin-only action)
      - Close/Reopen   → unchanged, still available to all team members
--}}

@php
    $isAdmin = auth()->user()->hasRole('Super Admin') || auth()->user()->hasRole('Admin');
@endphp

<div class="mt-auto pt-4 border-t border-gray-100 space-y-2.5">
    <h4 class="text-xs font-bold text-gray-400 uppercase tracking-widest mb-3 flex items-center gap-2">
        <svg style="width:14px;height:14px;flex-shrink:0;" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
        </svg>
        Actions
    </h4>

    {{-- ── Claim / Unclaim — Admin/Super Admin ONLY ──────────────────── --}}
    @if($isAdmin)
        @if(! $activeConversation->claimed_by)
        <button wire:click="claimConversation({{ $activeConversation->id }})"
            class="group w-full flex items-center justify-center gap-2.5 px-4 py-2.5 rounded-xl bg-[#075E54] text-white text-sm font-semibold shadow-sm hover:bg-[#064e46] active:scale-[0.98] transition-all duration-150">
            <svg class="w-4 h-4 transition-transform group-hover:scale-110" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
            </svg>
            Assign to Me
        </button>
        @else
        <button wire:click="unclaimConversation({{ $activeConversation->id }})"
            class="group w-full flex items-center justify-center gap-2.5 px-4 py-2.5 rounded-xl bg-white border border-gray-200 text-gray-600 text-sm font-semibold hover:bg-gray-50 hover:border-gray-300 active:scale-[0.98] transition-all duration-150 shadow-sm">
            <svg class="w-4 h-4 text-gray-400 transition-transform group-hover:scale-110" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
            </svg>
            Unassign Chat
        </button>
        @endif
    @endif
        <button type="button"
    x-on:click="$dispatch('openExportModal', {
        conversationId: {{ $activeConversation->id }},
        name: {{ Js::from($activeConversation->is_group ? ($activeConversation->group_name ?: ($activeConversation->contact?->name ?? 'Group Chat')) : (\App\Models\Contact::formatPhone($activeConversation->contact?->name ?? null) ?? 'Unknown Contact')) }},
        phone: {{ Js::from(\App\Models\Contact::formatPhone($activeConversation->contact?->phone ?? null) ?? '') }},
        status: {{ Js::from($activeConversation->status ?? 'Open') }}
    })"
    class="group w-full flex items-center justify-center gap-2.5 px-4 py-2.5 rounded-xl bg-blue-50 border border-blue-100 text-blue-700 text-sm font-semibold hover:bg-blue-100 hover:border-blue-200 active:scale-[0.98] transition-all duration-150 cursor-pointer"
>
    <svg class="w-4 h-4 transition-transform group-hover:scale-110" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
              d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
    </svg>
    Export Chat
</button>

    {{-- Team members: no claim/unclaim controls rendered here at all --}}

    {{-- ── Close / Reopen — available to all team members ──────────── --}}
    @if($activeConversation->status === 'Open')
    <button wire:click="closeConversation({{ $activeConversation->id }})"
        class="group w-full flex items-center justify-center gap-2.5 px-4 py-2.5 rounded-xl bg-red-50 border border-red-100 text-red-600 text-sm font-semibold hover:bg-red-100 hover:border-red-200 active:scale-[0.98] transition-all duration-150">
        <svg class="w-4 h-4 transition-transform group-hover:scale-110" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z"/>
        </svg>
        Close Conversation
    </button>
    @else
    <button wire:click="reopenConversation({{ $activeConversation->id }})"
        class="group w-full flex items-center justify-center gap-2.5 px-4 py-2.5 rounded-xl bg-emerald-50 border border-emerald-100 text-emerald-700 text-sm font-semibold hover:bg-emerald-100 hover:border-emerald-200 active:scale-[0.98] transition-all duration-150">
        <svg class="w-4 h-4 transition-transform group-hover:scale-110" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
        </svg>
        Reopen Conversation
    </button>
    @endif
</div>