<?php

namespace App\Livewire;

use App\Models\Conversation;
use App\Models\TemplateNotification;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\Attributes\On;

/**
 * Notification Bell – shows unread notifications and messages for users.
 * Embedded in the layout sidebar or header area.
 * Listens for real-time broadcasts via Echo and phone filter changes.
 */
class NotificationBell extends Component
{
    public bool $showDropdown = false;
    public int  $unreadCount  = 0;

    protected $listeners = [
        'templateStatusChanged'         => 'refreshNotifications',
        'notificationCreated'           => 'refreshNotifications',
        'notificationRead'              => 'refreshNotifications',
        'wa-connected'                  => 'refreshNotifications',
        'wa-disconnected'               => 'refreshNotifications',
        'wa-connection-changed'         => 'refreshNotifications',
        'active-phone-filter-changed'   => 'handleActivePhoneFilterChanged',
        'filter-by-connected-phone'     => 'handleActivePhoneFilterChanged',
        'inbox-refresh'                 => 'refreshNotifications',
        'message-received'              => 'refreshNotifications',
    ];

    public function closeDropdown(): void
    {
        $this->showDropdown = false;
    }

    public function mount(): void
    {
        $this->refreshNotifications();
    }

    #[On('templateStatusChanged')]
    #[On('notificationCreated')]
    #[On('notificationRead')]
    #[On('wa-connected')]
    #[On('wa-disconnected')]
    #[On('wa-connection-changed')]
    #[On('inbox-refresh')]
    #[On('message-received')]
    public function refreshNotifications(): void
    {
        $user = Auth::user();
        if (! $user) {
            $this->unreadCount = 0;
            return;
        }

        $this->unreadCount = TemplateNotification::accessibleToUser($user)
            ->unread()
            ->count();
    }

    #[On('active-phone-filter-changed')]
    #[On('filter-by-connected-phone')]
    public function handleActivePhoneFilterChanged($phone = null): void
    {
        $this->refreshNotifications();
    }

    public function toggleDropdown(): void
    {
        $this->showDropdown = !$this->showDropdown;
        if ($this->showDropdown) {
            $this->refreshNotifications();
        }
    }

    public function markAsRead(int $id): void
    {
        $notification = TemplateNotification::where('user_id', Auth::id())
            ->findOrFail($id);
        $notification->markAsRead();
        $this->refreshNotifications();
    }

    public function markAsReadAndRedirect(int $id)
    {
        $user = Auth::user();
        $notification = TemplateNotification::accessibleToUser($user)
            ->findOrFail($id);
        $notification->markAsRead();
        $this->refreshNotifications();

        if ($notification->conversation_id) {
            // Guard: verify user still has access to the conversation before redirecting.
            // The conversation may have been re-assigned since the notification was created.
            $conv = \App\Models\Conversation::find($notification->conversation_id);
            if ($conv && $conv->isAccessibleBy($user)) {
                $params = ['conversation' => $notification->conversation_id];
                if (!empty($conv->connected_phone)) {
                    $params['phone'] = $conv->connected_phone;
                }
                return redirect()->to(route('chat', $params));
            }
            // No longer accessible — just close the dropdown silently
            return;
        } elseif ($notification->template_id) {
            return redirect()->to(route('templates'));
        }
    }

    public function markAllAsRead(): void
    {
        $user = Auth::user();
        TemplateNotification::accessibleToUser($user)
            ->unread()
            ->update(['is_read' => true, 'read_at' => now()]);

        $this->unreadCount = 0;
        // Dispatch a browser event so Alpine.js closes the dropdown.
        // ($this->showDropdown is not wired to the view — the blade uses
        //  Alpine's own `open` variable via x-show="open", so we must
        //  signal Alpine directly rather than setting the Livewire property.)
        $this->dispatch('close-notification-dropdown');
        // Use $this->js() instead of $this->dispatch('toast') to avoid the double-fire.
        // Livewire v3's $this->dispatch() fires BOTH a Livewire browser event (caught by
        // Livewire.on('toast')) AND a native DOM CustomEvent (caught by
        // document.addEventListener('toast')), causing two toasts. $this->js() runs
        // the expression exactly once, bypassing the event system entirely.
        $this->js("window.Toast.success('All notifications marked as read.')");
    }

    public function render()
    {
        $user = Auth::user();
        $notifications = TemplateNotification::accessibleToUser($user)
            ->with(['template', 'conversation'])
            ->latest()
            ->limit(15)
            ->get();

        return view('livewire.notification-bell', [
            'notifications' => $notifications,
        ]);
    }
}
