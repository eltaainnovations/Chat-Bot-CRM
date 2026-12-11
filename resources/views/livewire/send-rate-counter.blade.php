<div
    wire:poll.5s.visible="refresh"
    title="Outbound WhatsApp messages sent in the last 60 seconds (all team members combined). Anti-ban safety limit: {{ $limit }}/min. Resets in {{ $secondsUntilReset }}s."
    class="flex-shrink-0 inline-flex items-center gap-1.5 h-[30px] px-2.5 rounded-full text-[11px] font-semibold leading-none whitespace-nowrap select-none transition-all duration-200 cursor-help
        {{ $count >= $limit
            ? 'bg-red-100 text-red-700 ring-1 ring-red-400'
            : ($count >= $limit * 0.75
                ? 'bg-amber-100 text-amber-700 ring-1 ring-amber-400'
                : 'bg-[#075E54]/10 text-[#075E54]') }}"
>
    <svg class="w-3.5 h-3.5 flex-shrink-0 {{ $count >= $limit ? 'text-red-600' : '' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/>
    </svg>
    <span>{{ $count }}/{{ $limit }}</span>
    @if ($count >= $limit)
        <span class="text-[10px] text-red-600 font-bold ml-0.5">({{ $secondsUntilReset }}s)</span>
    @endif
</div>
