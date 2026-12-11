@php
    $isAdmin = auth()->user()->hasRole('Super Admin') || auth()->user()->hasRole('Admin');
@endphp

@if($isAdmin)
<div>
    <h4 class="text-xs font-bold text-gray-400 uppercase tracking-widest mb-3 flex items-center gap-2">
        <svg style="width:14px;height:14px;flex-shrink:0;" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                  d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
        </svg>
        Assigned To
    </h4>

    {{-- Show assigned users as tag chips --}}
    <div class="flex flex-wrap gap-1.5 mb-3">
        @forelse($activeConversation->assignedUsers ?? [] as $assignedUser)
        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-blue-100 text-blue-700 uppercase group">
            {{ $assignedUser->name }}
            @if($isAdmin)
            <button wire:click="removeAssignedUser({{ $activeConversation->id }}, {{ $assignedUser->id }})" class="ml-1 text-blue-600 hover:text-blue-900 focus:outline-none">
                <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd"/></svg>
            </button>
            @endif
        </span>
        @empty
        <p class="text-xs text-gray-400 italic">Unassigned</p>
        @endforelse
    </div>

    {{-- Dropdown selector to assign another member - Admins only --}}
    @if($isAdmin)
    <select 
        wire:change="assignConversation({{ $activeConversation->id }}, $event.target.value); $event.target.value = ''"
        class="w-full px-3 py-1.5 bg-gray-50 border border-gray-200 rounded-lg text-xs outline-none focus:border-green-400 transition-all mb-3">
        <option value="">+ Assign team member...</option>
        @foreach($agents as $agent)
            @if(!($activeConversation->assignedUsers ?? collect())->contains($agent->id))
            <option value="{{ $agent->id }}">
                {{ $agent->name }}
            </option>
            @endif
        @endforeach
    </select>

    {{-- Visibility mode toggle --}}
    <div class="mt-1 mb-1">
        <p class="text-[10px] text-gray-400 font-semibold uppercase tracking-widest mb-1.5">Visibility</p>
        <div class="flex gap-2">
            <button
                wire:click="setVisibilityMode({{ $activeConversation->id }}, 'private')"
                title="Only assigned agents + Admins can see this chat"
                class="flex-1 py-1.5 rounded-lg text-[11px] font-semibold border transition-colors
                    {{ $activeConversation->visibility_mode === 'private'
                        ? 'bg-gray-800 text-white border-gray-800 shadow-2xs'
                        : 'bg-white text-gray-500 border-gray-200 hover:border-gray-400' }}">
                🔒 Private
            </button>
            <button
                wire:click="setVisibilityMode({{ $activeConversation->id }}, 'shared')"
                title="All team members can view this chat"
                class="flex-1 py-1.5 rounded-lg text-[11px] font-semibold border transition-colors
                    {{ $activeConversation->visibility_mode === 'shared'
                        ? 'bg-blue-600 text-white border-blue-600 shadow-2xs'
                        : 'bg-white text-gray-500 border-gray-200 hover:border-gray-400' }}">
                👁 Shared
            </button>
        </div>
        <p class="text-[10px] text-gray-400 mt-1.5 leading-relaxed">
            @if($activeConversation->visibility_mode === 'private')
                @if(($activeConversation->assignedUsers ?? collect())->isNotEmpty())
                    Only assigned members and Admins can access this chat.
                @else
                    Restricted to Admins only until assigned to a team member.
                @endif
            @else
                All team members can view this chat.
            @endif
        </p>
    </div>
    @endif
</div>
@endif
