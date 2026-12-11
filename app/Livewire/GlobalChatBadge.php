<?php

namespace App\Livewire;

use Livewire\Component;
use Livewire\Attributes\On;
use App\Models\Conversation;
use App\Models\Setting;
use Illuminate\Support\Facades\Auth;

class GlobalChatBadge extends Component
{
    public int $unreadCount = 0;

    protected $listeners = [
        'inbox-refresh'     => 'refreshCount',
        'message-received'  => 'refreshCount',
        'conversation-read' => 'refreshCount',
        'wa-connected'      => 'refreshCount',
        'wa-disconnected'   => 'refreshCount',
    ];

    public function mount()
    {
        $this->refreshCount();
    }

    #[On('inbox-refresh')]
    #[On('message-received')]
    #[On('conversation-read')]
    #[On('wa-connected')]
    #[On('wa-disconnected')]
    public function refreshCount()
    {
        if (Auth::check()) {
            $connectedPhones = \App\Models\WhatsAppDevice::where('status', 'connected')
                ->whereNotNull('phone_number')
                ->pluck('phone_number')
                ->all();

            if (empty($connectedPhones)) {
                $fallback = Setting::getEncrypted('GOWA_CONNECTED_PHONE', '');
                if ($fallback) $connectedPhones = [$fallback];
            }

            if (empty($connectedPhones)) {
                $this->unreadCount = 0;
                return;
            }

            $this->unreadCount = (int) Conversation::visibleTo(Auth::user())
                ->whereIn('connected_phone', $connectedPhones)
                ->where('unread_count', '>', 0)
                ->sum('unread_count');
        }
    }

    public function render()
    {
        return <<<'HTML'
            <div>
                @if($unreadCount > 0)
                <span class="absolute -top-1 -right-1 flex items-center justify-center min-w-[18px] h-[18px] px-1 bg-[#25D366] text-white text-[10px] font-bold rounded-full border border-gray-900 shadow-sm leading-none z-50 pointer-events-none">
                    {{ $unreadCount > 99 ? '99+' : $unreadCount }}
                </span>
                @endif
            </div>
        HTML;
    }
}
