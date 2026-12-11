<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Message;
use App\Models\Setting;
use App\Models\WhatsAppDevice;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class MediaPageController extends Controller
{
    /**
     * Check if at least one WhatsApp device is actively connected.
     */
    protected function isWhatsAppConnected(): bool
    {
        return WhatsAppDevice::isAnyDeviceConnected();
    }

    public function index()
    {
        $isDeviceConnected = $this->isWhatsAppConnected();
        $user = Auth::user();
        $isAdmin = $user && ($user->hasRole('Super Admin') || $user->hasRole('Admin'));

        return view('media.index', compact('isDeviceConnected', 'isAdmin'));
    }

    /**
     * Quick AJAX endpoint to check connection status.
     */
    public function connectionStatus()
    {
        $connected = $this->isWhatsAppConnected();

        return response()->json([
            'connected' => $connected,
            'message'   => $connected ? 'WhatsApp device is connected!' : 'WhatsApp device is offline. Please connect in Settings.',
        ]);
    }

    public function fetch(Request $request)
    {
        $connectedPhones = WhatsAppDevice::where('status', 'connected')
            ->whereNotNull('phone_number')
            ->pluck('phone_number')
            ->toArray();
        $primaryPhone = Setting::getEncrypted('GOWA_CONNECTED_PHONE');
        if ($primaryPhone && !in_array($primaryPhone, $connectedPhones)) {
            $connectedPhones[] = $primaryPhone;
        }

        $selectedPhone = $request->input('phone') ?: session('active_connected_phone');

        $perPage = (int) $request->input('per_page', 10);
        if ($perPage < 1 || $perPage > 50) {
            $perPage = 10;
        }

        $query = Message::query()
            ->select(['id', 'conversation_id', 'type', 'media_url', 'meta_json', 'created_at'])
            ->with([
                'conversation:id,contact_id,is_group,group_name,connected_phone',
                'conversation.contact:id,name,phone,avatar_url'
            ])
            ->whereNotNull('media_url')
            ->where('media_url', '!=', '')
            ->whereHas('conversation', function ($q) use ($selectedPhone, $connectedPhones) {
                if ($selectedPhone && $selectedPhone !== 'all' && in_array($selectedPhone, $connectedPhones)) {
                    $q->where('connected_phone', $selectedPhone);
                } elseif (!empty($connectedPhones)) {
                    $q->where(function ($sq) use ($connectedPhones) {
                        $sq->whereIn('connected_phone', $connectedPhones)
                           ->orWhereNull('connected_phone');
                    });
                }
            });

        if ($request->filled('conversation_id')) {
            $query->where('conversation_id', $request->conversation_id);
        }

        if ($request->filled('contact_id')) {
            $query->whereHas('conversation', function ($q) use ($request) {
                $q->where('contact_id', $request->contact_id);
            });
        }

        // Search by contact name, group name, or file name
        if ($request->filled('search')) {
            $term = '%' . $request->search . '%';
            $query->where(function ($q) use ($term) {
                $q->whereHas('conversation.contact', function ($cq) use ($term) {
                    $cq->where('name', 'like', $term)
                       ->orWhere('phone', 'like', $term);
                })
                ->orWhereHas('conversation', function ($cq) use ($term) {
                    $cq->where('group_name', 'like', $term);
                })
                ->orWhere('meta_json', 'like', $term); // search filename in meta_json
            });
        }

        // Custom Date Range
        if ($request->filled('start_date') && $request->filled('end_date')) {
            $query->whereBetween('created_at', [
                $request->start_date . ' 00:00:00',
                $request->end_date . ' 23:59:59'
            ]);
        }

        // Media Type Filter (optional)
        if ($request->filled('type') && $request->type !== 'all') {
            $query->where('type', $request->type);
        } else {
            $query->whereIn('type', ['image', 'video', 'audio', 'document']);
        }

        // Sorting: size_desc (high to low), size_asc (low to high), date_asc, date_desc
        $sort = $request->input('sort', 'date_desc');
        if ($sort === 'size_desc') {
            $query->orderByRaw("CAST(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(meta_json, '$.file_size')), 0) AS UNSIGNED) DESC")
                  ->orderBy('id', 'desc');
        } elseif ($sort === 'size_asc') {
            $query->orderByRaw("CAST(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(meta_json, '$.file_size')), 0) AS UNSIGNED) ASC")
                  ->orderBy('id', 'asc');
        } elseif ($sort === 'date_asc') {
            $query->orderBy('created_at', 'asc')->orderBy('id', 'asc');
        } else {
            $query->orderBy('created_at', 'desc')->orderBy('id', 'desc');
        }

        // Pagination: defaults to 10 per page with explicit page number
        $page = (int) $request->input('page', 1);
        $media = $query->paginate($perPage, ['*'], 'page', $page);

        $items = collect($media->items())->map(function ($msg) {
            $contactName = $msg->conversation->is_group 
                ? ($msg->conversation->group_name ?? 'Group') 
                : ($msg->conversation->contact->name ?? 'Unknown');

            $meta = is_string($msg->meta_json) ? json_decode($msg->meta_json, true) : $msg->meta_json;
            $filename = $meta['filename'] ?? 'Media';
            $filesize = $meta['file_size'] ?? 0;
            
            // Format size
            $sizeStr = $filesize > 0 
                ? round($filesize / 1024 / 1024, 2) . ' MB' 
                : '';

            return [
                'id' => $msg->id,
                'conversation_id' => $msg->conversation_id,
                'contact_name' => $contactName,
                'is_group' => (bool) ($msg->conversation->is_group ?? false),
                'type' => $msg->type,
                'url' => route('media.stream', ['messageId' => $msg->id]),
                'thumbnail_url' => $msg->type === 'video' ? route('media.thumbnail', ['messageId' => $msg->id]) : null,
                'filename' => $filename,
                'size' => $sizeStr,
                'bytes' => (int) $filesize,
                'date' => $msg->created_at->format('M d, Y h:i A'),
            ];
        });

        return response()->json([
            'connected'    => $this->isWhatsAppConnected(),
            'items'        => $items,
            'total'        => $media->total(),
            'per_page'     => $media->perPage(),
            'last_page'    => $media->lastPage(),
            'current_page' => $media->currentPage()
        ]);
    }

    /**
     * Delete selected media files from server storage to free disk space.
     */
    public function deleteFromStorage(Request $request)
    {
        $user = Auth::user();
        $isAdmin = $user && ($user->hasRole('Super Admin') || $user->hasRole('Admin'));

        $ids = $request->input('ids', []);
        if (empty($ids) || !is_array($ids)) {
            return response()->json(['success' => false, 'message' => 'No media items selected.'], 400);
        }

        // Limit batch size to 500 per request
        $ids = array_slice($ids, 0, 500);

        $messages = Message::whereIn('id', $ids)->get();

        $deletedCount = 0;
        $totalBytesFreed = 0;
        $touchedConvIds = [];
        $deletedByName = $user?->name ?: 'Admin';
        $deletedAtIso  = now()->utc()->toIso8601String();

        foreach ($messages as $msg) {
            // Check access control if not admin
            if (!$isAdmin && $msg->conversation && !$msg->conversation->isAccessibleBy($user)) {
                continue;
            }

            $meta = is_string($msg->meta_json) ? json_decode($msg->meta_json, true) : ($msg->meta_json ?? []);
            $fileSize = $meta['file_size'] ?? 0;

            // 1. Delete physical file from storage disk if exists (never touches WhatsApp)
            if (!empty($msg->media_url) && !str_starts_with($msg->media_url, 'http')) {
                if (Storage::disk('public')->exists($msg->media_url)) {
                    $diskSize = Storage::disk('public')->size($msg->media_url);
                    if ($diskSize > 0) {
                        $totalBytesFreed += $diskSize;
                    } elseif ($fileSize > 0) {
                        $totalBytesFreed += (int) $fileSize;
                    }
                    Storage::disk('public')->delete($msg->media_url);
                } elseif ($fileSize > 0) {
                    $totalBytesFreed += (int) $fileSize;
                }
            }

            // 2. Delete any cached video thumbnail if exists
            if ($msg->type === 'video' && !empty($meta['thumbnail_path'])) {
                if (Storage::disk('public')->exists($meta['thumbnail_path'])) {
                    Storage::disk('public')->delete($meta['thumbnail_path']);
                }
            }

            // 3. Mark message as deleted from CRM storage (attribution + prevent auto-redownload)
            unset($meta['gowa_media_path'], $meta['thumbnail_path']);
            $meta['deleted_from_storage']     = true;
            $meta['storage_deleted_at']       = $deletedAtIso;
            $meta['storage_deleted_by_id']    = $user?->id;
            $meta['storage_deleted_by_name']  = $deletedByName;
            $meta['storage_freed_bytes']      = $fileSize;

            $msg->update([
                'media_url' => null,
                'media_id'  => null,
                'meta_json' => $meta,
            ]);

            if ($msg->conversation_id) {
                $touchedConvIds[$msg->conversation_id] = true;
            }

            $deletedCount++;
        }

        // Bust CRM chat & sidebar caches so open chats reflect deletion immediately
        if (!empty($touchedConvIds)) {
            $userIds = \App\Models\User::pluck('id')->all();
            foreach (array_keys($touchedConvIds) as $cid) {
                \Illuminate\Support\Facades\Cache::forget('messages_conv_' . $cid);
                foreach ($userIds as $uid) {
                    \Illuminate\Support\Facades\Cache::forget('active_conv_' . $cid . '_' . $uid);
                }
            }
            foreach ($userIds as $uid) {
                \Illuminate\Support\Facades\Cache::increment('contacts_sync_version_' . $uid);
            }
        }

        $formattedFreed = $totalBytesFreed > 0 
            ? round($totalBytesFreed / 1024 / 1024, 2) . ' MB' 
            : '0 MB';

        return response()->json([
            'success' => true,
            'deleted_count' => $deletedCount,
            'bytes_freed' => $totalBytesFreed,
            'formatted_freed' => $formattedFreed,
            'message' => "Successfully deleted {$deletedCount} media file(s) from storage ({$formattedFreed} freed).",
        ]);
    }

    public function contacts(Request $request)
    {
        $term = $request->search;

        $query = \App\Models\Contact::query();

        if ($term) {
            $query->where('name', 'like', "%$term%")
                  ->orWhere('phone', 'like', "%$term%");
        }

        $contacts = $query->limit(10)->get();

        $results = $contacts->map(function ($contact) {
            return [
                'id' => $contact->id,
                'name' => $contact->name ?? 'Unknown',
                'phone' => $contact->phone ?? '',
                'is_group' => false
            ];
        });

        return response()->json($results);
    }
}
