<?php

namespace App\Livewire;

use App\Events\TeamMessageSent;
use App\Models\TeamMessage;
use App\Models\User;
use App\Notifications\TeamMessageNotification;
use App\Support\BroadcastChannel;
use Illuminate\Http\File;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\WithFileUploads;

class TeamDiscussion extends Component
{
    use WithFileUploads;

    public string $newMessage = '';
    public $attachment = null;
    public ?int $activeUserId = null;
    public string $activeChatName = 'General Group';
    public string $searchQuery = '';
    public string $tabFilter = 'all'; // 'all', 'groups', 'direct'
    public string $inChatMessageSearch = '';
    public bool $showSearchInChat = false;

    protected function getListeners(): array
    {
        $userId = Auth::id();
        $teamChannel = BroadcastChannel::name('team.discussion');
        $userInboxChannel = BroadcastChannel::name("user.{$userId}.inbox");

        return [
            "echo-private:{$teamChannel},.team.message.sent"      => 'onTeamMessageReceived',
            "echo-private:{$userInboxChannel},.team.message.sent" => 'onTeamMessageReceived',
            'team-message-received'                               => '$refresh',
            'teamMessageReceived'                                 => 'onTeamMessageReceived',
        ];
    }

    public function onTeamMessageReceived($payload = null): void
    {
        $this->markCurrentChatAsRead();
        $this->dispatch('team-message-received');
    }

    public function mount()
    {
        $this->activeUserId = null;
        $this->activeChatName = 'General Group';
        $this->markCurrentChatAsRead();
    }

    public function selectChat(?int $userId, string $userName): void
    {
        $this->activeUserId = $userId;
        $this->activeChatName = $userName;
        $this->inChatMessageSearch = '';
        $this->showSearchInChat = false;
        $this->attachment = null;
        $this->markCurrentChatAsRead();
        $this->dispatch('chat-switched');
    }

    public function markCurrentChatAsRead(): void
    {
        $currentUserId = Auth::id();
        if (!$currentUserId) {
            return;
        }

        if ($this->activeUserId) {
            TeamMessage::where('user_id', $this->activeUserId)
                ->where('recipient_id', $currentUserId)
                ->whereNull('read_at')
                ->update(['read_at' => now()]);
        } else {
            User::where('id', $currentUserId)->update([
                'last_read_team_group_at' => now(),
            ]);
        }
    }

    public function setTabFilter(string $tab): void
    {
        $this->tabFilter = in_array($tab, ['all', 'groups', 'direct'], true) ? $tab : 'all';
    }

    public function toggleInChatSearch(): void
    {
        $this->showSearchInChat = !$this->showSearchInChat;
        if (!$this->showSearchInChat) {
            $this->inChatMessageSearch = '';
        }
    }

    public function removeAttachment(): void
    {
        $this->attachment = null;
    }

    /**
     * Resolve media category from MIME type and file extension.
     */
    private function detectMediaType(string $mime, string $extension): string
    {
        $mime = strtolower($mime);
        $extension = strtolower($extension);

        if (str_starts_with($mime, 'image/') || in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'bmp', 'ico', 'heic', 'heif'], true)) {
            return 'image';
        }
        if (str_starts_with($mime, 'video/') || in_array($extension, ['mp4', 'mov', 'avi', 'mkv', 'webm', '3gp', 'm4v'], true)) {
            return 'video';
        }
        if (str_starts_with($mime, 'audio/') || in_array($extension, ['mp3', 'wav', 'ogg', 'm4a', 'aac', 'opus', 'flac'], true)) {
            return 'audio';
        }

        return 'document';
    }

    /**
     * Persist a TeamMessage, broadcast it over Echo, and send notifications.
     */
    private function createAndBroadcastMessage(
        string $body,
        ?string $mediaPath,
        ?string $mediaType,
        ?string $mediaName,
        ?int $mediaSize
    ): TeamMessage {
        $clean = trim($body);

        $msg = TeamMessage::create([
            'user_id'      => Auth::id(),
            'recipient_id' => $this->activeUserId,
            'body'         => $clean !== '' ? $clean : null,
            'media_path'   => $mediaPath,
            'media_type'   => $mediaType,
            'media_name'   => $mediaName,
            'media_size'   => $mediaSize,
        ]);

        // Real-time broadcast to team members
        try {
            broadcast(new TeamMessageSent($msg))->toOthers();
        } catch (\Throwable $e) {
            Log::warning('TeamMessageSent broadcast warning: ' . $e->getMessage());
        }

        $notifText = $clean !== '' ? $clean : ('[Attachment: ' . ($mediaName ?: ucfirst((string) $mediaType)) . ']');

        // Fast & Safe Notifications (non-blocking)
        try {
            if ($this->activeUserId) {
                $recipient = User::find($this->activeUserId);
                if ($recipient) {
                    $recipient->notify(new TeamMessageNotification(Auth::user()->name, $notifText, 'direct'));
                }
            } else {
                // General Group: check mentions
                $allUsers = User::where('id', '!=', Auth::id())->get();
                foreach ($allUsers as $u) {
                    $mentionStr = '@' . str_replace(' ', '', $u->name);
                    if ($clean !== '' && stripos($clean, $mentionStr) !== false) {
                        $u->notify(new TeamMessageNotification(Auth::user()->name, $notifText, 'mention'));
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Team notification warning: ' . $e->getMessage());
        }

        return $msg;
    }

    /**
     * Resolve and validate a temporary upload path inside storage/app/livewire-tmp.
     */
    private function resolveTempUploadPath(string $tmpPath): ?string
    {
        $tmpRel = ltrim($tmpPath, '/');
        if (!str_starts_with($tmpRel, 'livewire-tmp/') || str_contains($tmpRel, '..')) {
            return null;
        }

        $tmpBase = realpath(storage_path('app/livewire-tmp'));
        $tmpFull = realpath(storage_path('app/' . $tmpRel));

        if (!$tmpBase || !$tmpFull || !str_starts_with($tmpFull, $tmpBase . DIRECTORY_SEPARATOR) || !is_file($tmpFull)) {
            return null;
        }

        return $tmpFull;
    }

    /**
     * Remove unused temporary files created by chunked uploads when cancelled or deleted.
     */
    public function discardTempFiles(array $tmpPaths): void
    {
        foreach ($tmpPaths as $path) {
            if (!is_string($path)) {
                continue;
            }
            $full = $this->resolveTempUploadPath($path);
            if ($full) {
                @unlink($full);
            }
        }
    }

    /**
     * Send one or more pre-uploaded media/document files from /upload-attachment with an optional caption.
     */
    public function sendUploadedMedia(array $files, string $caption = ''): void
    {
        if (empty($files)) {
            $this->dispatch('toast', type: 'error', message: 'No files ready to send.');
            return;
        }

        $maxBytes = 51200 * 1024; // 50MB max, matching sendMessage validation
        $cleanCaption = trim($caption);
        $sentCount = 0;

        foreach (array_values($files) as $index => $item) {
            if (!is_array($item)) {
                continue;
            }

            $tmpFull = $this->resolveTempUploadPath((string) ($item['tmpPath'] ?? ''));
            if (!$tmpFull) {
                $this->dispatch('toast', type: 'error', message: 'Uploaded file expired or missing. Please try dropping it again.');
                continue;
            }

            $origName = trim((string) ($item['origName'] ?? ''));
            if ($origName === '') {
                $origName = basename($tmpFull);
            }

            $fileSize = (int) (@filesize($tmpFull) ?: ($item['size'] ?? 0));
            if ($fileSize > $maxBytes) {
                @unlink($tmpFull);
                $this->dispatch('toast', type: 'error', message: "{$origName} exceeds the 50 MB limit.");
                continue;
            }

            $mime = (string) ($item['mime'] ?? '') ?: (@mime_content_type($tmpFull) ?: '');
            $extension = strtolower(pathinfo($origName, PATHINFO_EXTENSION) ?: pathinfo($tmpFull, PATHINFO_EXTENSION));
            $mediaType = $this->detectMediaType($mime, $extension);

            $storedPath = Storage::disk('public')->putFile('team_media', new File($tmpFull));
            @unlink($tmpFull);

            if (!$storedPath) {
                $this->dispatch('toast', type: 'error', message: "Failed to save {$origName}.");
                continue;
            }

            $msgBody = ($index === 0 && $cleanCaption !== '') ? $cleanCaption : '';
            $this->createAndBroadcastMessage($msgBody, $storedPath, $mediaType, $origName, $fileSize);
            $sentCount++;
        }

        if ($sentCount > 0) {
            $this->newMessage = '';
            $this->attachment = null;
            $this->dispatch('team-message-sent');
        }
    }

    public function sendMessage(): void
    {
        $clean = trim($this->newMessage);
        if ($clean === '' && !$this->attachment) {
            return;
        }

        $mediaPath = null;
        $mediaType = null;
        $mediaName = null;
        $mediaSize = null;

        if ($this->attachment) {
            $this->validate([
                'attachment' => 'file|max:51200', // 50MB max
            ]);

            $mime = $this->attachment->getMimeType() ?: '';
            $extension = strtolower($this->attachment->getClientOriginalExtension());
            $mediaName = $this->attachment->getClientOriginalName();
            $mediaSize = $this->attachment->getSize();
            $mediaType = $this->detectMediaType($mime, $extension);

            $mediaPath = $this->attachment->store('team_media', 'public');
        }

        $this->createAndBroadcastMessage($clean, $mediaPath, $mediaType, $mediaName, $mediaSize);

        $this->newMessage = '';
        $this->attachment = null;
        $this->dispatch('team-message-sent');
    }

    public function deleteMessage(int $messageId): void
    {
        $msg = TeamMessage::where('id', $messageId)
            ->where('user_id', Auth::id())
            ->first();

        if ($msg) {
            $msg->delete();
            $this->dispatch('toast', type: 'info', message: 'Message deleted');
        }
    }

    public function render()
    {
        $currentUserId = Auth::id();

        // Mark active conversation read on render so incoming messages while active are cleared
        $this->markCurrentChatAsRead();

        // 1. Messages query
        $query = TeamMessage::with('user:id,name,email')
            ->orderBy('created_at', 'asc');

        if ($this->activeUserId) {
            $query->where(function ($q) use ($currentUserId) {
                $q->where('user_id', $currentUserId)->where('recipient_id', $this->activeUserId);
            })->orWhere(function ($q) use ($currentUserId) {
                $q->where('user_id', $this->activeUserId)->where('recipient_id', $currentUserId);
            });
        } else {
            $query->whereNull('recipient_id');
        }

        if (!empty($this->inChatMessageSearch)) {
            $term = trim($this->inChatMessageSearch);
            $query->where(function ($q) use ($term) {
                $q->where('body', 'like', "%{$term}%")
                  ->orWhere('media_name', 'like', "%{$term}%");
            });
        }

        $messages = $query->take(250)->get();

        // Group messages by date
        $groupedMessages = $messages->groupBy(function ($item) {
            return $item->created_at->format('Y-m-d');
        });

        // 2. Members list
        $members = User::where('id', '!=', $currentUserId)
            ->orderBy('name', 'asc')
            ->get();

        // 3. Latest General Group message
        $latestGeneralMessage = TeamMessage::whereNull('recipient_id')
            ->with('user:id,name')
            ->latest('created_at')
            ->first();

        // 4. Optimized direct conversations: Fetch all latest direct messages in ONE query instead of N+1
        $directMessages = TeamMessage::where(function ($q) use ($currentUserId) {
                $q->where('user_id', $currentUserId)->whereNotNull('recipient_id');
            })->orWhere(function ($q) use ($currentUserId) {
                $q->where('recipient_id', $currentUserId);
            })
            ->with('user:id,name')
            ->orderBy('created_at', 'desc')
            ->get();

        $latestByMember = [];
        foreach ($directMessages as $dMsg) {
            $otherId = ($dMsg->user_id === $currentUserId) ? $dMsg->recipient_id : $dMsg->user_id;
            if (!isset($latestByMember[$otherId])) {
                $latestByMember[$otherId] = $dMsg;
            }
        }

        // 5. Unread count by member (single grouped query)
        $unreadCountsByMember = TeamMessage::where('recipient_id', $currentUserId)
            ->whereNull('read_at')
            ->groupBy('user_id')
            ->selectRaw('user_id, count(*) as count')
            ->pluck('count', 'user_id')
            ->toArray();

        // 6. Unread count for General Group
        $lastReadGroup = Auth::user()?->last_read_team_group_at;
        $generalUnreadQuery = TeamMessage::whereNull('recipient_id')
            ->where('user_id', '!=', $currentUserId);
        if ($lastReadGroup) {
            $generalUnreadQuery->where('created_at', '>', $lastReadGroup);
        }
        $generalUnreadCount = $generalUnreadQuery->count();

        $directConversations = [];
        foreach ($members as $m) {
            $lastMsg = $latestByMember[$m->id] ?? null;
            $directConversations[] = [
                'user'          => $m,
                'latestMessage' => $lastMsg,
                'latestTime'    => $lastMsg?->created_at,
                'unreadCount'   => $unreadCountsByMember[$m->id] ?? 0,
            ];
        }

        usort($directConversations, function ($a, $b) {
            $tA = $a['latestTime'] ? $a['latestTime']->timestamp : 0;
            $tB = $b['latestTime'] ? $b['latestTime']->timestamp : 0;
            return $tB <=> $tA;
        });

        // Mention suggestions array
        $allTeamArray = $members->map(fn($u) => [
            'id'    => $u->id,
            'name'  => $u->name,
            'email' => $u->email,
        ])->values()->toArray();

        return view('livewire.team-discussion', [
            'groupedMessages'       => $groupedMessages,
            'latestGeneralMessage'  => $latestGeneralMessage,
            'generalUnreadCount'    => $generalUnreadCount,
            'directConversations'   => $directConversations,
            'allTeamArray'          => $allTeamArray,
            'totalMembersCount'     => $members->count() + 1,
        ])->layout('layouts.whatsapp');
    }
}
