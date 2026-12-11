<?php

namespace App\Livewire;

use Livewire\Component;
use Livewire\Attributes\On;
use App\Models\WhatsAppDevice;
use App\Models\Conversation;
use App\Models\Setting;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

class SidebarConnectedAccounts extends Component
{
    public array $connectedDevices = [];
    public ?string $selectedPhone  = null;
    public int $totalUnread        = 0;
    public bool $onChatRoute       = false;

    public function mount(): void
    {
        $this->onChatRoute = (bool) (request()->routeIs('chat*') || request()->is('chat*'));
        $this->selectedPhone = request()->query('phone') ?? session('active_connected_phone');
        $this->loadAccounts();
    }

    public function isChatRoute(): bool
    {
        $isLivewire = request()->is('livewire/*') || request()->routeIs('livewire.*');

        // Normal full-page request (GET /dashboard, GET /chat, etc.):
        // NEVER inspect Referer because it points to the previous page!
        if (!$isLivewire) {
            $this->onChatRoute = (bool) (request()->routeIs('chat*') || request()->is('chat*'));
            return $this->onChatRoute;
        }

        // Livewire AJAX requests (wire:poll, actions, events):
        // Inspect Referer to know the page the client is currently viewing.
        $referer = request()->header('referer', '');
        if ($referer) {
            $path = parse_url($referer, PHP_URL_PATH) ?? '';
            // If the referer indicates a known non-chat route, onChatRoute is definitely false
            if (preg_match('#/(dashboard|team-discussion|tickets|tasks|media|status|templates|reports|settings|groups|team-management|profile)(/|$|\?)#i', $path)) {
                $this->onChatRoute = false;
                return false;
            }
            if (preg_match('#/chat(?:[/?\#]|$)#i', $path)) {
                $this->onChatRoute = true;
                return true;
            }
        }

        return (bool) $this->onChatRoute;
    }

    #[On('active-phone-filter-changed')]
    public function handleActivePhoneFilterChanged($phone = null): void
    {
        if (is_array($phone)) {
            $phone = $phone['phone'] ?? null;
        }
        $this->selectedPhone = !empty($phone) ? (string)$phone : 'all';
        session(['active_connected_phone' => $this->selectedPhone]);
    }

    #[On('wa-connection-changed')]
    #[On('wa-connected')]
    #[On('wa-disconnected')]
    #[On('config-saved')]
    #[On('account-name-updated')]
    #[On('inbox-refresh')]
    #[On('message-received')]
    public function loadAccounts(): void
    {
        if (!Auth::check() || \App\Services\TrialService::isExpired()) {
            $this->connectedDevices = [];
            $this->totalUnread = 0;
            return;
        }

        // Only query accounts that are actively connected and have a valid phone number
        $devices = WhatsAppDevice::where('status', 'connected')
            ->whereNotNull('phone_number')
            ->orderBy('slot_number')
            ->get();

        $user = Auth::user();

        $this->connectedDevices = $devices->map(function ($dev) use ($user) {
            $cacheKey = "sb_unread_{$user->id}_{$dev->phone_number}";
            $unread = Cache::remember($cacheKey, 15, function () use ($user, $dev) {
                return (int) Conversation::visibleTo($user)
                    ->where('connected_phone', $dev->phone_number)
                    ->where('unread_count', '>', 0)
                    ->sum('unread_count');
            });

            $avatar = $dev->avatar_url;
            if ($avatar && str_contains($avatar, 'storage/')) {
                $avatar = '/' . ltrim(substr($avatar, strpos($avatar, 'storage/')), '/');
            }

            return [
                'id'           => $dev->id,
                'slot_number'  => $dev->slot_number,
                'phone_number' => $dev->phone_number,
                'display_name' => $dev->display_name ?: "Device #{$dev->slot_number}",
                'avatar_url'   => $avatar,
                'unread_count' => (int) $unread,
            ];
        })->toArray();

        $this->totalUnread = array_sum(array_column($this->connectedDevices, 'unread_count'));

        $deviceDigits = $devices->pluck('phone_number')->map(fn($p) => preg_replace('/\D/', '', $p))->filter()->values()->all();
        $selDigits = preg_replace('/\D/', '', $this->selectedPhone ?? '');

        if (!empty($selDigits) && $this->selectedPhone !== 'all' && !in_array($selDigits, $deviceDigits)) {
            $this->selectedPhone = 'all';
            session(['active_connected_phone' => 'all']);
        }

        if ($devices->count() === 1) {
            $this->selectedPhone = $devices->first()->phone_number;
            session(['active_connected_phone' => $this->selectedPhone]);
        } elseif ($devices->count() > 1 && empty($this->selectedPhone)) {
            $this->selectedPhone = 'all';
            session(['active_connected_phone' => 'all']);
        } elseif ($devices->count() === 0) {
            $this->selectedPhone = null;
            session()->forget('active_connected_phone');
        }
    }

    #[On('conversation-read')]
    public function handleConversationRead(): void
    {
        if ($user = Auth::user()) {
            foreach ($this->connectedDevices as $d) {
                Cache::forget("sb_unread_{$user->id}_{$d['phone_number']}");
            }
        }
        $this->loadAccounts();
    }

    public function selectAllChats(): void
    {
        $this->selectedPhone = 'all';
        session(['active_connected_phone' => 'all']);

        if ($this->isChatRoute()) {
            $this->dispatch('filter-by-connected-phone', phone: 'all');
        } else {
            $this->redirect(route('chat', ['phone' => 'all']), navigate: false);
        }
    }

    public function selectAccount(string $phone): void
    {
        $this->selectedPhone = $phone;
        session(['active_connected_phone' => $phone]);

        if ($this->isChatRoute()) {
            $this->dispatch('filter-by-connected-phone', phone: $phone);
        } else {
            $this->redirect(route('chat', ['phone' => $phone]), navigate: false);
        }
    }

    public function render()
    {
        return view('livewire.sidebar-connected-accounts', [
            'totalUnreadCount' => $this->totalUnread,
            'connectedDevices' => $this->connectedDevices,
            'selectedPhone'    => $this->selectedPhone,
            'isChatRoute'      => $this->isChatRoute(),
        ]);
    }
}
