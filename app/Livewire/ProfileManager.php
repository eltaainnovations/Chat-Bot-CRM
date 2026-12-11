<?php

namespace App\Livewire;

use Livewire\Component;
use Livewire\Attributes\On;
use Livewire\WithFileUploads;
use App\Services\WhatsAppService;
use App\Models\Setting;
use App\Models\Contact;
use App\Models\WhatsAppDevice;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Http;

class ProfileManager extends Component
{
    use WithFileUploads;

    /* ── Multi-Device State ── */
    public int     $maxDevicesLimit     = 3;
    public int     $allowedDevicesCount = 2;
    public array   $deviceSlots         = [];
    public int     $selectedSlot        = 1;
    public ?string $selectedDeviceId    = null;

    /* ── Current selected device account info ── */
    public ?array  $accountInfo        = null;
    public bool    $loadingAccount     = false;
    public string  $connectionStatus   = 'disconnected';

    /* ── Raw diagnostic info ── */
    public ?array  $connectionDebug    = null;

    /* ── Change Avatar ── */
    public string  $newAvatarUrl       = '';
    public $newAvatarFile              = null;
    public bool    $avatarLoading      = false;
    public ?string $avatarSuccess      = null;
    public ?string $avatarError        = null;

    /* ── Change Push Name ── */
    public string  $newPushName        = '';
    public bool    $pushNameLoading    = false;
    public ?string $pushNameSuccess    = null;
    public ?string $pushNameError      = null;

    /* ── User Info lookup ── */
    public string  $infoPhone          = '';
    public ?array  $lookedUpInfo       = null;
    public bool    $infoLoading        = false;
    public ?string $infoError          = null;

    /* ── Business Profile ── */
    public ?array  $businessProfile    = null;
    public bool    $bizLoading         = false;
    public ?string $bizError           = null;

    /* ── Contact Avatars (batch fetch) ── */
    public int     $avatarFetchLimit   = 20;
    public int     $avatarFetchedCount = 0;
    public bool    $avatarFetchRunning = false;
    public ?string $avatarFetchStatus  = null;

    public function mount(): void
    {
        $this->maxDevicesLimit = Setting::getMaxDevicesLimit();
        $this->allowedDevicesCount = (int) (Setting::getEncrypted('ALLOWED_WHATSAPP_DEVICES', '1') ?: 1);
        if ($this->allowedDevicesCount < 1) $this->allowedDevicesCount = 1;
        if ($this->allowedDevicesCount > $this->maxDevicesLimit) {
            $this->allowedDevicesCount = $this->maxDevicesLimit;
        }

        $this->syncLocalState();
    }

    /**
     * Synchronize device states with GoWA and local database.
     */
    public function syncLocalState(): void
    {
        $this->maxDevicesLimit = Setting::getMaxDevicesLimit();
        if ($this->allowedDevicesCount > $this->maxDevicesLimit) {
            $this->allowedDevicesCount = $this->maxDevicesLimit;
        }

        // 1. Query GoWA devices endpoint with 3s timeout
        $gowaDevices = [];
        try {
            $rawUrl = rtrim(Setting::getEncrypted('GOWA_API_URL') ?: config('gowa.api_url', env('GOWA_API_URL', 'http://127.0.0.1:3001')), '/');
            $apiUrl = preg_replace('#^http(s)?://localhost(:|/|$)#i', 'http$1://127.0.0.1$2', $rawUrl);
            $user   = Setting::getEncrypted('GOWA_USER') ?: config('gowa.user', env('GOWA_USER', 'admin'));
            $pass   = Setting::getEncrypted('GOWA_PASSWORD') ?: config('gowa.password', env('GOWA_PASSWORD', 'admin'));
            $resp   = Http::withHeaders([
                'Authorization' => 'Basic ' . base64_encode("{$user}:{$pass}"),
                'Accept'        => 'application/json',
            ])->timeout(3)->get("{$apiUrl}/devices");

            if ($resp->successful()) {
                $raw = $resp->json('results') ?? $resp->json('data') ?? [];
                foreach ((array) $raw as $d) {
                    if (isset($d['id'])) {
                        $gowaDevices[$d['id']] = $d;
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('ProfileManager syncLocalState GoWA fetch error: ' . $e->getMessage());
        }

        // 2. Query DB devices
        $dbDevices = WhatsAppDevice::orderBy('slot_number')->get()->keyBy('slot_number');
        $primaryDeviceId = Setting::getEncrypted('GOWA_DEVICE_ID', '');

        $this->deviceSlots = [];
        for ($slot = 1; $slot <= $this->allowedDevicesCount; $slot++) {
            $dbDev = $dbDevices->get($slot);
            $deviceId = $dbDev?->device_id ?? ($slot === 1 ? $primaryDeviceId : null);
            $gowaDev = ($deviceId && isset($gowaDevices[$deviceId])) ? $gowaDevices[$deviceId] : null;

            // Fallback for slot 1 if device ID exists in GoWA but not in settings/db
            if (!$deviceId && $slot === 1 && !empty($gowaDevices)) {
                $firstGowa = reset($gowaDevices);
                $deviceId  = $firstGowa['id'];
                $gowaDev   = $firstGowa;
            }

            $state  = strtolower($gowaDev['state'] ?? $dbDev?->status ?? 'disconnected');
            $jid    = $gowaDev['jid'] ?? '';
            $hasJid = !empty($jid) && str_contains($jid, '@');
            $phone  = $dbDev?->phone_number;
            if (!$phone && $hasJid) {
                $phone = preg_replace('/[@:].*$/', '', $jid);
            }
            if ($slot === 1 && !$phone) {
                $phone = Setting::getEncrypted('GOWA_CONNECTED_PHONE', '');
            }

            $displayName = $gowaDev['display_name'] ?? $dbDev?->display_name ?? ($slot === 1 ? Setting::getEncrypted('GOWA_DISPLAY_NAME', '') : null);

            $isConnected = ($state === 'logged_in') || ($hasJid && !empty($phone));
            if ($slot === 1 && !empty($phone) && ($state === 'logged_in' || $hasJid)) {
                $isConnected = true;
            }
            if (empty($gowaDevices) && $dbDev && $dbDev->status === 'connected') {
                $isConnected = true;
            }

            $avatarUrl = $dbDev?->avatar_url;
            if ($slot === 1 && empty($avatarUrl)) {
                $avatarUrl = Setting::getEncrypted('GOWA_MY_AVATAR_URL', null);
            }

            if ($deviceId) {
                WhatsAppDevice::updateOrInsert(
                    ['slot_number' => $slot],
                    [
                        'device_id'      => $deviceId,
                        'label'          => "Device #{$slot}" . ($slot === 1 ? ' (Primary)' : ''),
                        'phone_number'   => $phone,
                        'display_name'   => $displayName,
                        'status'         => $isConnected ? 'connected' : 'disconnected',
                        'last_active_at' => now(),
                        'updated_at'     => now(),
                    ]
                );
            }

            if ($slot === 1) {
                Setting::setEncrypted('GOWA_CONNECTION_STATUS', $isConnected ? 'connected' : 'disconnected');
                if ($phone) Setting::setEncrypted('GOWA_CONNECTED_PHONE', $phone);
                if ($displayName) Setting::setEncrypted('GOWA_DISPLAY_NAME', $displayName);
            }

            $formattedAvatar = $avatarUrl;
            if ($formattedAvatar && str_contains($formattedAvatar, 'storage/')) {
                $clean = ltrim(substr($formattedAvatar, strpos($formattedAvatar, 'storage/')), '/');
                $formattedAvatar = asset($clean);
            }

            $this->deviceSlots[$slot] = [
                'slot_number'  => $slot,
                'device_id'    => $deviceId,
                'label'        => "Device #{$slot}" . ($slot === 1 ? ' (Primary)' : ''),
                'phone_number' => $phone,
                'display_name' => $displayName,
                'avatar_url'   => $isConnected ? $formattedAvatar : null,
                'status'       => $isConnected ? 'connected' : 'disconnected',
            ];
        }

        // Validate or default selectedSlot
        if (!isset($this->deviceSlots[$this->selectedSlot])) {
            $firstConnected = null;
            foreach ($this->deviceSlots as $s => $dev) {
                if ($dev['status'] === 'connected') {
                    $firstConnected = $s;
                    break;
                }
            }
            $this->selectedSlot = $firstConnected ?? 1;
        }

        $active = $this->deviceSlots[$this->selectedSlot] ?? null;
        $this->selectedDeviceId  = $active['device_id'] ?? null;
        $this->connectionStatus  = $active['status'] ?? 'disconnected';

        if ($this->connectionStatus === 'connected' && $active) {
            $name  = $active['display_name'] ?? '';
            $phone = $active['phone_number'] ?? '';
            if (empty($name) || preg_match('/^\+?\d{7,20}$/', trim($name)) || trim($name) === trim($phone)) {
                $name = 'WhatsApp User';
            }
            $this->accountInfo = [
                'name'       => $name,
                'phone'      => $phone,
                'avatar_url' => $active['avatar_url'] ?? null,
                'slot'       => $this->selectedSlot,
                'label'      => $active['label'] ?? "Device #{$this->selectedSlot}",
            ];
        } else {
            $this->accountInfo = null;
        }
    }

    /**
     * Switch active device slot in the Profile Manager.
     */
    public function selectSlot(int $slot): void
    {
        if (!isset($this->deviceSlots[$slot])) {
            return;
        }

        $this->selectedSlot     = $slot;
        $active                 = $this->deviceSlots[$slot];
        $this->selectedDeviceId = $active['device_id'] ?? null;
        $this->connectionStatus = $active['status'] ?? 'disconnected';

        $this->newAvatarFile   = null;
        $this->newAvatarUrl    = '';
        $this->avatarSuccess   = null;
        $this->avatarError     = null;
        $this->newPushName     = '';
        $this->pushNameSuccess = null;
        $this->pushNameError   = null;

        $this->loadAccountInfo();
    }

    #[On('wa-connection-changed')]
    public function onWaConnectionChanged($event = null): void
    {
        $this->syncLocalState();
        $this->loadAccountInfo();
    }

    #[On('wa-disconnected')]
    public function onWaDisconnected(): void
    {
        $this->syncLocalState();
        $this->loadAccountInfo();
    }

    #[On('wa-connected')]
    public function onWaConnected(): void
    {
        $this->syncLocalState();
        $this->loadAccountInfo();
    }

    /* ═══════════════════════════════════════════════════
     |  ACCOUNT INFO  (deferred / on-demand)
     ╚══════════════════════════════════════════════════ */

    #[On('load-account-info')]
    public function loadAccountInfo(): void
    {
        $this->loadingAccount = true;
        try {
            $slotData = $this->deviceSlots[$this->selectedSlot] ?? null;
            if (!$slotData) {
                $this->accountInfo = null;
                return;
            }

            $this->connectionStatus = $slotData['status'] ?? 'disconnected';
            if ($this->connectionStatus !== 'connected') {
                $this->accountInfo = null;
                return;
            }

            $phone     = $slotData['phone_number'] ?? '';
            $name      = $slotData['display_name'] ?? '';
            $avatarUrl = $slotData['avatar_url'] ?? null;

            $wa = app(WhatsAppService::class)->forDevice($this->selectedDeviceId ?: '');

            // 1. If phone missing, resolve it
            if (empty($phone)) {
                try {
                    $resolved = $this->resolveOwnPhone($wa);
                    if ($resolved && preg_match('/^\d{7,20}$/', $resolved)) {
                        $phone = $resolved;
                        WhatsAppDevice::where('slot_number', $this->selectedSlot)->update(['phone_number' => $phone]);
                        if ($this->selectedSlot === 1) {
                            Setting::setEncrypted('GOWA_CONNECTED_PHONE', $phone);
                        }
                        $this->deviceSlots[$this->selectedSlot]['phone_number'] = $phone;
                    }
                } catch (\Throwable $e) {
                    Log::warning('ProfileManager loadAccountInfo: phone resolve failed', ['error' => $e->getMessage()]);
                }
            }

            // 2. Fetch live name if placeholder or missing
            $isUuid           = preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', trim($name ?? ''));
            $isNumericOrPhone = preg_match('/^\+?\d{7,20}$/', trim($name ?? '')) || trim($name ?? '') === trim($phone ?? '');
            $isPlaceholder    = empty($name) || $isUuid || $isNumericOrPhone || $name === 'WhatsApp User' || $name === 'WhatsApp';

            if (!empty($phone) && $isPlaceholder) {
                try {
                    $liveName = $wa->resolveOwnName($phone);
                    if (!empty($liveName)) {
                        $name = $liveName;
                        WhatsAppDevice::where('slot_number', $this->selectedSlot)->update(['display_name' => $name]);
                        if ($this->selectedSlot === 1) {
                            Setting::setEncrypted('GOWA_DISPLAY_NAME', $name);
                        }
                        $this->deviceSlots[$this->selectedSlot]['display_name'] = $name;
                    }
                } catch (\Throwable $e) {
                    Log::warning('ProfileManager live name fetch failed', ['error' => $e->getMessage()]);
                }
            }

            if (empty($name) || preg_match('/^\+?\d{7,20}$/', trim($name)) || trim($name) === trim($phone)) {
                $name = 'WhatsApp User';
            }

            // 3. Auto-fetch avatar if missing
            if (empty($avatarUrl) && !empty($phone)) {
                try {
                    $resolvedAvatar = $wa->resolveOwnAvatar($phone);
                    if ($resolvedAvatar) {
                        $avatarUrl = $resolvedAvatar;
                        if (str_contains($avatarUrl, 'storage/')) {
                            $clean = ltrim(substr($avatarUrl, strpos($avatarUrl, 'storage/')), '/');
                            $avatarUrl = asset($clean);
                        }
                        WhatsAppDevice::where('slot_number', $this->selectedSlot)->update(['avatar_url' => $resolvedAvatar]);
                        if ($this->selectedSlot === 1) {
                            Setting::setEncrypted('GOWA_MY_AVATAR_URL', $resolvedAvatar);
                        }
                        $this->deviceSlots[$this->selectedSlot]['avatar_url'] = $avatarUrl;
                    }
                } catch (\Throwable $e) {
                    Log::warning('ProfileManager auto-fetch avatar failed', ['error' => $e->getMessage()]);
                }
            }

            $this->accountInfo = [
                'name'       => $name ?: 'WhatsApp User',
                'phone'      => $phone,
                'avatar_url' => $avatarUrl,
                'slot'       => $this->selectedSlot,
                'label'      => $slotData['label'] ?? "Device #{$this->selectedSlot}",
            ];
        } catch (\Exception $e) {
            Log::error('ProfileManager loadAccountInfo', ['error' => $e->getMessage()]);
        } finally {
            $this->loadingAccount = false;
        }
    }

    public function refreshAccountInfo(): void
    {
        $this->syncLocalState();
        $this->loadAccountInfo();
    }

    /**
     * One-click sync from WhatsApp server for the selected device.
     */
    public function syncFromWhatsApp(): void
    {
        $this->avatarSuccess = null;
        $this->avatarError   = null;

        if ($this->connectionStatus !== 'connected') {
            $this->avatarError = "Device #{$this->selectedSlot} is disconnected. Please connect in Settings first.";
            return;
        }

        $this->loadingAccount = true;

        try {
            $wa = app(WhatsAppService::class)->forDevice($this->selectedDeviceId ?: '');
            $phone = $this->accountInfo['phone'] ?? $this->resolveOwnPhone($wa);

            if (!$phone) {
                $this->avatarError = 'WhatsApp account phone could not be resolved.';
                return;
            }

            // 1. Fetch live name (supports full emoji, e.g. 🤴)
            $liveName = $wa->resolveOwnName($phone);
            if (!empty($liveName)) {
                if ($this->accountInfo) {
                    $this->accountInfo['name'] = $liveName;
                }
                WhatsAppDevice::where('slot_number', $this->selectedSlot)->update(['display_name' => $liveName]);
                if ($this->selectedSlot === 1) {
                    Setting::setEncrypted('GOWA_DISPLAY_NAME', $liveName);
                }
                if (isset($this->deviceSlots[$this->selectedSlot])) {
                    $this->deviceSlots[$this->selectedSlot]['display_name'] = $liveName;
                }
            }

            // 2. Fetch live avatar
            $av = $wa->getMyAvatar($phone);
            $remoteUrl = $av['results']['url'] ?? $av['url'] ?? null;
            if ($remoteUrl && filter_var($remoteUrl, FILTER_VALIDATE_URL)) {
                $storedPath = $wa->downloadAndStoreMedia($remoteUrl, 'jpg', 'avatars');
                if ($storedPath) {
                    $storedUrl = Storage::disk('public')->url($storedPath);
                    WhatsAppDevice::where('slot_number', $this->selectedSlot)->update(['avatar_url' => $storedUrl]);
                    if ($this->selectedSlot === 1) {
                        Setting::setEncrypted('GOWA_MY_AVATAR_URL', $storedUrl);
                        Setting::setEncrypted('GOWA_AVATAR_PHONE', $phone);
                    }
                    if ($this->accountInfo) {
                        $this->accountInfo['avatar_url'] = $storedUrl;
                    }
                    if (isset($this->deviceSlots[$this->selectedSlot])) {
                        $this->deviceSlots[$this->selectedSlot]['avatar_url'] = $storedUrl;
                    }
                }
            }

            $this->avatarSuccess = "Device #{$this->selectedSlot} profile details & WhatsApp name synced successfully!";
        } catch (\Throwable $e) {
            Log::error('ProfileManager syncFromWhatsApp error: ' . $e->getMessage());
            $this->avatarError = 'Sync failed: ' . $e->getMessage();
        } finally {
            $this->loadingAccount = false;
        }
    }

    /**
     * Appends an emoji to the newPushName input field
     */
    public function appendEmoji(string $emoji): void
    {
        $this->newPushName .= $emoji;
    }

    /* ═══════════════════════════════════════════════════
     |  CHANGE AVATAR
     ╚══════════════════════════════════════════════════ */

    public function updatedNewAvatarFile(): void
    {
        $this->avatarError   = null;
        $this->avatarSuccess = null;
        $this->validateOnly('newAvatarFile', ['newAvatarFile' => 'nullable|image|max:5120']);
    }

    public function changeAvatar(): void
    {
        $this->avatarSuccess = null;
        $this->avatarError   = null;

        if ($this->connectionStatus !== 'connected') {
            $this->avatarError = "Cannot update photo: Device #{$this->selectedSlot} is disconnected. Please connect in Settings first.";
            return;
        }

        $this->avatarLoading = true;

        try {
            $wa      = app(WhatsAppService::class)->forDevice($this->selectedDeviceId ?: '');
            $hasFile = $this->newAvatarFile !== null;
            $hasUrl  = trim($this->newAvatarUrl) !== '';

            if (!$hasFile && !$hasUrl) {
                $this->avatarError = 'Please select an image file or paste an image URL first.';
                return;
            }

            // Step 1: Upload to GoWA
            if ($hasFile) {
                $this->validate(['newAvatarFile' => 'image|max:5120']);
                $mime    = $this->newAvatarFile->getMimeType() ?: 'image/jpeg';
                $ext     = $this->newAvatarFile->extension() ?: 'jpg';
                $tmpPath = sys_get_temp_dir() . '/' . uniqid('avatar_', true) . '.' . $ext;
                copy($this->newAvatarFile->getRealPath(), $tmpPath);
                try {
                    $wa->setMyAvatarFile($tmpPath, $mime);
                } finally {
                    @unlink($tmpPath);
                }
            } else {
                $wa->setMyAvatar(trim($this->newAvatarUrl));
            }

            // Step 2: Build the local display URL
            if ($hasFile) {
                $stored     = $this->newAvatarFile->storePublicly('avatars', 'public');
                $displayUrl = Storage::disk('public')->url($stored);
            } else {
                $displayUrl = trim($this->newAvatarUrl);
            }

            // Step 3: Persist in DB for this slot
            WhatsAppDevice::where('slot_number', $this->selectedSlot)->update([
                'avatar_url' => $displayUrl,
                'updated_at' => now(),
            ]);

            if ($this->selectedSlot === 1) {
                Setting::setEncrypted('GOWA_MY_AVATAR_URL', $displayUrl);
                $phone = $this->accountInfo['phone'] ?? '';
                if ($phone) {
                    Setting::setEncrypted('GOWA_AVATAR_PHONE', $phone);
                }
            }

            if ($this->accountInfo) {
                $this->accountInfo['avatar_url'] = $displayUrl;
            }
            if (isset($this->deviceSlots[$this->selectedSlot])) {
                $this->deviceSlots[$this->selectedSlot]['avatar_url'] = $displayUrl;
            }

            $this->avatarSuccess = "Profile photo updated for Device #{$this->selectedSlot}!";
            $this->newAvatarUrl  = '';
            $this->newAvatarFile = null;

            // Notify open Inbox/chat pages
            $this->dispatch('profile-updated', [
                'avatar'   => $displayUrl,
                'name'     => $this->accountInfo['name'] ?? null,
                'slot'     => $this->selectedSlot,
                'deviceId' => $this->selectedDeviceId,
            ]);

        } catch (\Exception $e) {
            $this->avatarError = 'Error: ' . $e->getMessage();
            Log::error('ProfileManager changeAvatar', ['error' => $e->getMessage()]);
        } finally {
            $this->avatarLoading = false;
        }
    }

    /* ═══════════════════════════════════════════════════
     |  CHANGE PUSH NAME
     ╚══════════════════════════════════════════════════ */

    public function changePushName(): void
    {
        $this->validate(['newPushName' => 'required|string|min:1|max:100']);
        $this->pushNameSuccess = null;
        $this->pushNameError   = null;

        if ($this->connectionStatus !== 'connected') {
            $this->pushNameError = "Cannot change display name: Device #{$this->selectedSlot} is disconnected. Please connect in Settings first.";
            return;
        }

        $this->pushNameLoading = true;

        try {
            $wa     = app(WhatsAppService::class)->forDevice($this->selectedDeviceId ?: '');
            $result = $wa->setPushName($this->newPushName);
            $code   = strtolower($result['code'] ?? '');

            if (str_contains($code, 'success') || isset($result['results'])) {
                $this->pushNameSuccess = "Display name changed to \"{$this->newPushName}\" for Device #{$this->selectedSlot}!";

                WhatsAppDevice::where('slot_number', $this->selectedSlot)->update([
                    'display_name' => $this->newPushName,
                    'updated_at'   => now(),
                ]);

                if ($this->selectedSlot === 1) {
                    Setting::setEncrypted('GOWA_DISPLAY_NAME', $this->newPushName);
                }

                if ($this->accountInfo) {
                    $this->accountInfo['name'] = $this->newPushName;
                }
                if (isset($this->deviceSlots[$this->selectedSlot])) {
                    $this->deviceSlots[$this->selectedSlot]['display_name'] = $this->newPushName;
                }

                $this->dispatch('profile-updated', [
                    'name'     => $this->newPushName,
                    'avatar'   => $this->accountInfo['avatar_url'] ?? null,
                    'slot'     => $this->selectedSlot,
                    'deviceId' => $this->selectedDeviceId,
                ]);

                $this->newPushName = '';
            } else {
                $this->pushNameError = 'Failed: ' . ($result['message'] ?? json_encode($result));
            }
        } catch (\Exception $e) {
            $this->pushNameError = 'Error: ' . $e->getMessage();
        } finally {
            $this->pushNameLoading = false;
        }
    }

    /* ═══════════════════════════════════════════════════
     |  USER INFO LOOKUP
     ╚══════════════════════════════════════════════════ */

    public function lookupUserInfo(): void
    {
        $this->validate(['infoPhone' => 'required|string|min:7|max:20']);
        $this->lookedUpInfo = null;
        $this->infoError    = null;
        $this->infoLoading  = true;

        try {
            $wa   = app(WhatsAppService::class)->forDevice($this->selectedDeviceId ?: '');
            $info = $this->safeApiCall(fn() => $wa->getUserInfo($this->infoPhone));
            $av   = $this->safeApiCall(fn() => $wa->getUserAvatar($this->infoPhone));

            $this->lookedUpInfo = [
                'phone'      => $this->infoPhone,
                'name'       => $info['results']['name']        ?? $info['results']['pushName']    ?? $info['name']        ?? $info['pushName']     ?? null,
                'status'     => $info['results']['status']      ?? $info['results']['about']       ?? $info['status']      ?? $info['about']         ?? null,
                'avatar_url' => $av['results']['url']           ?? $av['results']['profilePicUrl'] ?? $av['url']          ?? $av['profilePicUrl']  ?? $av['results']['profile_pic_url'] ?? $av['profile_pic_url'] ?? null,
            ];
        } catch (\Exception $e) {
            $this->infoError = 'Error: ' . $e->getMessage();
        } finally {
            $this->infoLoading = false;
        }
    }

    /* ═══════════════════════════════════════════════════
     |  BUSINESS PROFILE
     ╚══════════════════════════════════════════════════ */

    public function loadBusinessProfile(): void
    {
        $this->businessProfile = null;
        $this->bizError        = null;
        $this->bizLoading      = true;

        try {
            $wa    = app(WhatsAppService::class)->forDevice($this->selectedDeviceId ?: '');
            $phone = $this->accountInfo['phone'] ?? $this->resolveOwnPhone($wa);

            if (!$phone) {
                $this->bizError = 'WhatsApp not connected.';
                return;
            }

            $biz = $this->safeApiCall(fn() => $wa->getBusinessProfile($phone));
            $raw = $biz['results'] ?? $biz;

            $this->businessProfile = [
                'name'        => $raw['name']           ?? null,
                'category'    => $raw['category']       ?? null,
                'description' => $raw['description']    ?? null,
                'address'     => $raw['address']        ?? null,
                'email'       => $raw['email']          ?? null,
                'website'     => $raw['website'][0]     ?? ($raw['website'] ?? null),
                'hours'       => $raw['business_hours'] ?? null,
            ];
        } catch (\Exception $e) {
            $this->bizError = 'Error: ' . $e->getMessage();
        } finally {
            $this->bizLoading = false;
        }
    }

    /* ═══════════════════════════════════════════════════
     |  BATCH FETCH CONTACT AVATARS
     ╚══════════════════════════════════════════════════ */

    public function fetchContactAvatars(): void
    {
        if ($this->connectionStatus !== 'connected') {
            $this->avatarFetchStatus = "Cannot sync avatars: Device #{$this->selectedSlot} is disconnected. Please connect in Settings first.";
            return;
        }

        $this->avatarFetchRunning = true;
        $this->avatarFetchStatus  = 'Fetching avatars…';
        $this->avatarFetchedCount = 0;

        try {
            $wa = app(WhatsAppService::class)->forDevice($this->selectedDeviceId ?: '');

            $contacts = Contact::query()
                ->whereNotNull('phone')
                ->where(function ($q) {
                    $q->whereNull('avatar_fetched_at')
                      ->orWhere('avatar_fetched_at', '<', now()->subHours(24));
                })
                ->limit($this->avatarFetchLimit)
                ->get();

            $fetched = 0;
            foreach ($contacts as $contact) {
                try {
                    $av  = $this->safeApiCall(fn() => $wa->getUserAvatar($contact->phone));
                    $url = $av['results']['url'] ?? $av['url'] ?? null;

                    $contact->avatar_url        = $url;
                    $contact->avatar_fetched_at = now();
                    $contact->save();
                    $fetched++;
                } catch (\Exception $e) {
                    $contact->avatar_fetched_at = now();
                    $contact->save();
                    Log::warning('Avatar fetch failed', ['phone' => $contact->phone, 'error' => $e->getMessage()]);
                }
            }

            $this->avatarFetchedCount = $fetched;
            $total = Contact::where(function ($q) {
                $q->whereNull('avatar_url')
                  ->orWhere('avatar_fetched_at', '<', now()->subHours(24));
            })->count();

            $this->avatarFetchStatus = "Fetched {$fetched} avatars. "
                . ($total > 0 ? "{$total} contacts still pending (run again to continue)." : 'All contacts up to date!');

        } catch (\Exception $e) {
            $this->avatarFetchStatus = 'Error: ' . $e->getMessage();
            Log::error('ProfileManager fetchContactAvatars', ['error' => $e->getMessage()]);
        } finally {
            $this->avatarFetchRunning = false;
        }
    }

    /* ═══════════════════════════════════════════════════
     |  HELPER — resolve connected phone number
     ╚══════════════════════════════════════════════════ */

    private function resolveOwnPhone(WhatsAppService $wa): string
    {
        // 1. Check current slot in deviceSlots or DB
        $slotDev = WhatsAppDevice::where('slot_number', $this->selectedSlot)->first();
        if ($slotDev && !empty($slotDev->phone_number) && preg_match('/^\d{7,20}$/', $slotDev->phone_number)) {
            return $slotDev->phone_number;
        }

        if ($this->selectedSlot === 1) {
            $connectedPhone = (string) Setting::getEncrypted('GOWA_CONNECTED_PHONE', '');
            $connectedPhone = preg_replace('/[@:].*$/', '', $connectedPhone);
            if ($connectedPhone !== '' && preg_match('/^\d{7,20}$/', $connectedPhone)) {
                return $connectedPhone;
            }
        }

        // 2. Query GoWA live /app/status
        $status = $this->safeApiCall(fn() => $wa->getAppStatus());
        $jid = $status['results']['jid']
            ?? $status['results']['JID']
            ?? $status['results']['phone']
            ?? $status['jid']
            ?? $status['JID']
            ?? '';

        if (!$jid) {
            $raw = json_encode($status);
            if (preg_match('/(\d{7,20})@s\.whatsapp\.net/', $raw, $m)) {
                $jid = $m[1] . '@s.whatsapp.net';
            }
        }

        $phone = preg_replace('/[@:].*$/', '', $jid);
        if ($phone && preg_match('/^\d{7,20}$/', $phone)) {
            WhatsAppDevice::where('slot_number', $this->selectedSlot)->update(['phone_number' => $phone]);
            if ($this->selectedSlot === 1) {
                Setting::setEncrypted('GOWA_CONNECTED_PHONE', $phone);
            }
            return $phone;
        }

        // 3. Fallback: query /app/devices
        try {
            $deviceId = $this->selectedDeviceId ?: Setting::getEncrypted('GOWA_DEVICE_ID', '');
            $devResp  = $wa->getPhoneFromDevices($deviceId);
            if ($devResp && preg_match('/^\d{7,20}$/', $devResp)) {
                WhatsAppDevice::where('slot_number', $this->selectedSlot)->update(['phone_number' => $devResp]);
                if ($this->selectedSlot === 1) {
                    Setting::setEncrypted('GOWA_CONNECTED_PHONE', $devResp);
                }
                return $devResp;
            }
        } catch (\Exception $e) {
            Log::warning('ProfileManager resolveOwnPhone /app/devices fallback failed', ['error' => $e->getMessage()]);
        }

        return '';
    }

    private function safeApiCall(callable $fn): array
    {
        try {
            $result = $fn();
            return is_array($result) ? $result : [];
        } catch (\Exception $e) {
            Log::warning('ProfileManager safeApiCall failed', ['error' => $e->getMessage()]);
            return [];
        }
    }

    public function render()
    {
        return view('livewire.profile-manager')->layout('layouts.whatsapp');
    }
}