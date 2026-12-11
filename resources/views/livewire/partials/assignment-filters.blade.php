{{--
    resources/views/livewire/partials/assignment-filters.blade.php

    Assignment filter bar — rendered below the status (Open/Closed/All) tabs
    inside the left sidebar of inbox.blade.php.

    Replace the existing status-tabs block with:
        @include('livewire.partials.assignment-filters')

    Or add it directly BELOW the existing status tabs <div>.
--}}

<div class="px-3 py-2 bg-white border-b border-gray-100 flex-shrink-0">
    <div class="flex items-center gap-1 overflow-x-auto scrollbar-none">

        {{-- "All" tab — always shown; on non-admin this shows all visible convs --}}
        <button wire:click="setAssignmentFilter('all')"
            class="flex-shrink-0 px-2.5 py-1 rounded-full text-[11px] font-medium transition-colors
                {{ $assignmentFilter === 'all'
                    ? 'bg-[#075E54] text-white'
                    : 'bg-gray-100 text-gray-600 hover:bg-gray-200' }}">
            All Chats
        </button>

        {{-- "My Chats" — conversations assigned to the current user --}}
        <button wire:click="setAssignmentFilter('mine')"
            class="flex-shrink-0 px-2.5 py-1 rounded-full text-[11px] font-medium transition-colors
                {{ $assignmentFilter === 'mine'
                    ? 'bg-blue-600 text-white'
                    : 'bg-gray-100 text-gray-600 hover:bg-gray-200' }}">
            My Chats
        </button>

        {{-- "Unassigned" — claimed_by IS NULL --}}
        <button wire:click="setAssignmentFilter('unassigned')"
            class="flex-shrink-0 px-2.5 py-1 rounded-full text-[11px] font-medium transition-colors
                {{ $assignmentFilter === 'unassigned'
                    ? 'bg-amber-500 text-white'
                    : 'bg-gray-100 text-gray-600 hover:bg-gray-200' }}">
            Unassigned
        </button>

        {{-- "Assigned" — Admin/Super Admin only: see all assigned convs --}}
        @if(auth()->user()->hasRole('Super Admin') || auth()->user()->hasRole('Admin'))
        <button wire:click="setAssignmentFilter('assigned')"
            class="flex-shrink-0 px-2.5 py-1 rounded-full text-[11px] font-medium transition-colors
                {{ $assignmentFilter === 'assigned'
                    ? 'bg-purple-600 text-white'
                    : 'bg-gray-100 text-gray-600 hover:bg-gray-200' }}">
            Assigned
        </button>
        @endif

    </div>
</div>