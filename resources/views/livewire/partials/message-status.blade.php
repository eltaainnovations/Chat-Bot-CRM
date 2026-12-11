{{--
    message-status.blade.php
    Renders WhatsApp-style delivery tick for outbound messages.
    Variable: $message (Message model)
--}}

@if($message->status === 'read')
    {{-- Double blue ticks --}}
    <svg class="w-[14px] h-[14px] text-[#53bdeb] flex-shrink-0" viewBox="0 0 18 11" fill="currentColor">
        <path d="M1 6l3.5 3.5L12 1"/>
        <path d="M5 6l3.5 3.5L16 1" opacity="0.9"/>
    </svg>
@elseif($message->status === 'delivered')
    {{-- Double grey ticks --}}
    <svg class="w-[14px] h-[14px] text-gray-400 flex-shrink-0" viewBox="0 0 18 11" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <path d="M1 6l3.5 3.5L12 1"/>
        <path d="M5 6l3.5 3.5L16 1"/>
    </svg>
@elseif($message->status === 'sent' || $message->whatsapp_id)
    {{-- Single grey tick --}}
    <svg class="w-[14px] h-[14px] text-gray-400 flex-shrink-0" viewBox="0 0 18 11" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <path d="M1 6l3.5 3.5L12 1"/>
    </svg>
@elseif($message->status === 'failed')
    {{-- Red error icon --}}
    <svg class="w-[14px] h-[14px] text-red-500 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
        <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/>
    </svg>
@elseif($message->sender_id)
    {{-- Sending / pending — clock icon (no status yet, but we are the sender) --}}
    <svg class="w-[14px] h-[14px] text-gray-400 flex-shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>
    </svg>
@endif