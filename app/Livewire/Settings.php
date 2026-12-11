<?php

namespace App\Livewire;

use Livewire\Component;
use Livewire\Attributes\On;
use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use App\Jobs\ReconnectSyncJob;
use App\Models\WhatsappDisconnectLog;

class Settings extends Component
{
    public $gowa_api_url   = 'http://127.0.0.1:3001';
    public $gowa_user      = 'admin';
    public $gowa_password  = '';
    public $gowa_device_id = ''; 
    public bool $hideNumbersFromTeammates = false;
    public bool $showNewMessagesToTeam = true;
    public string $systemTimezone = 'Asia/Kolkata';
    public bool $timezoneSaved = false;
    public array $storageStats = [];

    public $qrCodeImage      = null;
    public $qrRawData        = null;  
    public $qrLoading        = false;
    public $qrError          = null;
    public $connectionStatus = null;
    public $connectedPhone   = null;
    public ?string $connectedAvatar = null;
    public ?string $connectedName   = null;
    public $pollAttempts     = 0;
    public $configSaved      = false;
    public $debugInfo        = null;

    public bool $qrPending   = false;
    public int  $qrDuration  = 30; 

    // Multi-Device Slot Properties
    public int   $maxDevicesLimit       = 3;
    public int   $allowedDevicesCount   = 2;
    public array $deviceSlots           = [];
    public array $slotQrImages          = [];
    public array $slotQrRawData         = [];
    public array $slotQrPending         = [];
    public array $slotQrLoading         = [];
    public array $slotQrErrors          = [];
    public array $slotQrGeneratedAt     = [];
    public array $slotQrAutoRefreshCount = [];

    // AI Smart Assistant Properties
    public string $geminiApiKey         = '';
    public string $groqApiKey           = '';
    public string $aiBusinessContext    = '';
    public string $aiProvider           = 'auto'; // 'auto' | 'gemini' | 'groq'
    public bool   $enableAiAutocomplete = true;
    public bool   $enableAiSmartReplies = true;
    public bool   $aiSettingsSaved      = false;
    public string $geminiUsageText      = '';
    public string $groqTokensText       = '';

    private function syncConnectedPhoneFromStorage(): void
    {
        $stored = Setting::getEncrypted('GOWA_CONNECTED_PHONE', '');
        $this->connectedPhone = ($stored && preg_match('/^\d{7,20}$/', $stored)) ? $stored : null;

        $avatarPhone = Setting::getEncrypted('GOWA_AVATAR_PHONE', '');
        $avatarUrl   = Setting::getEncrypted('GOWA_MY_AVATAR_URL', '');

        // If stored avatar belongs to a different phone or no phone is connected, discard it
        if (!$this->connectedPhone || empty($avatarPhone) || $avatarPhone !== $this->connectedPhone) {
            $avatarUrl = '';
            Setting::setEncrypted('GOWA_MY_AVATAR_URL', '');
            Setting::setEncrypted('GOWA_AVATAR_PHONE', '');
        }

        // If phone is connected but avatar not yet resolved locally, fetch it for this phone (cooldown to avoid mount freeze)
        if (empty($avatarUrl) && $this->connectedPhone) {
            $avLock = 'own_av_res_' . $this->connectedPhone;
            if (!\Illuminate\Support\Facades\Cache::has($avLock)) {
                \Illuminate\Support\Facades\Cache::put($avLock, true, 300);
                try {
                    $wa = app(\App\Services\WhatsAppService::class);
                    $avatarUrl = $wa->resolveOwnAvatar($this->connectedPhone);
                } catch (\Throwable $e) {}
            }
        }

        if ($avatarUrl && $this->connectedPhone) {
            if (str_contains($avatarUrl, 'storage/')) {
                $clean = ltrim(substr($avatarUrl, strpos($avatarUrl, 'storage/')), '/');
                $avatarUrl = asset($clean);
            } elseif (request()->isSecure() && !str_contains($avatarUrl, 'localhost') && !str_contains($avatarUrl, '127.0.0.1')) {
                $avatarUrl = str_replace('http://', 'https://', $avatarUrl);
            }
            $this->connectedAvatar = $avatarUrl;
        } else {
            $this->connectedAvatar = null;
        }

        $name = Setting::getEncrypted('GOWA_DISPLAY_NAME', '');
        if (empty($name) && $this->connectedPhone) {
            $nameLock = 'own_name_res_' . $this->connectedPhone;
            if (!\Illuminate\Support\Facades\Cache::has($nameLock)) {
                \Illuminate\Support\Facades\Cache::put($nameLock, true, 300);
                try {
                    $wa = app(\App\Services\WhatsAppService::class);
                    $name = $wa->resolveOwnName($this->connectedPhone);
                } catch (\Throwable $e) {}
            }
        }
        $isUuid = preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', trim($name ?? ''));
        $this->connectedName = ($name && !$isUuid) ? $name : null;
    }

    public function mount()
    {
        $rawApiUrl            = Setting::getEncrypted('GOWA_API_URL') ?: config('gowa.api_url', env('GOWA_API_URL', 'http://127.0.0.1:3001'));
        $this->gowa_api_url   = preg_replace('#^http(s)?://localhost(:|/|$)#i', 'http$1://127.0.0.1$2', $rawApiUrl);
        $this->gowa_user      = Setting::getEncrypted('GOWA_USER')      ?: config('gowa.user',     env('GOWA_USER',     'admin'));
        $this->gowa_password  = Setting::getEncrypted('GOWA_PASSWORD')  ?: config('gowa.password', env('GOWA_PASSWORD', 'admin'));
        $this->gowa_device_id = Setting::getEncrypted('GOWA_DEVICE_ID') ?: config('gowa.device_id', env('GOWA_DEVICE_ID', ''));
        $this->hideNumbersFromTeammates = Setting::getEncrypted('HIDE_NUMBERS_FROM_TEAMMATES') === 'true';
        $this->showNewMessagesToTeam = Setting::getEncrypted('SHOW_NEW_MESSAGES_TO_TEAM') !== 'false';
        $this->systemTimezone = \App\Helpers\TimezoneHelper::getSystemTimezone();

        // Load AI Settings
        $this->geminiApiKey         = Setting::getEncrypted('GEMINI_API_KEY', '') ?: env('GEMINI_API_KEY', '');
        $this->groqApiKey           = Setting::getEncrypted('GROQ_API_KEY', '') ?: env('GROQ_API_KEY', '');
        $this->aiBusinessContext    = Setting::getEncrypted('AI_BUSINESS_CONTEXT', '') ?: env('AI_BUSINESS_CONTEXT', 'You are an intelligent, courteous customer support assistant for WhatsApp. Keep answers concise, polite, clear, and professional.');
        $this->aiProvider           = Setting::getEncrypted('AI_PROVIDER', 'auto') ?: 'auto';
        $this->enableAiAutocomplete = Setting::getEncrypted('ENABLE_AI_AUTOCOMPLETE', 'true') !== 'false';
        $this->enableAiSmartReplies = Setting::getEncrypted('ENABLE_AI_SMART_REPLIES', 'true') !== 'false';
        if (Setting::isAiEnabled()) {
            $this->geminiUsageText      = \App\Services\AiService::getGeminiUsageText();
            $this->groqTokensText       = \App\Services\AiService::getGroqRemainingTokensText();
        }

        $this->maxDevicesLimit = Setting::getMaxDevicesLimit();
        $this->allowedDevicesCount = (int) (Setting::getEncrypted('ALLOWED_WHATSAPP_DEVICES', '2') ?: 2);
        if ($this->allowedDevicesCount < 1) $this->allowedDevicesCount = 1;
        if ($this->allowedDevicesCount > $this->maxDevicesLimit) {
            $this->allowedDevicesCount = $this->maxDevicesLimit;
            Setting::setEncrypted('ALLOWED_WHATSAPP_DEVICES', (string) $this->allowedDevicesCount);
        }

        if (\App\Services\TrialService::isExpired()) {
            \App\Services\TrialService::disconnectAndLogoutWhatsApp();
            $this->connectionStatus = 'disconnected';
            $this->connectedPhone   = null;
            $this->connectedName    = null;
            $this->connectedAvatar  = null;
        } else {
            if ($this->gowa_device_id) {
                $persisted = Setting::getEncrypted('GOWA_CONNECTION_STATUS', '');
                if ($persisted === 'connected') {
                    $this->connectionStatus = 'connected';
                    $this->syncConnectedPhoneFromStorage();
                }
            }
        }

        $this->loadDeviceSlots();
        $this->loadStorageStats();
    }

    public function updatedAllowedDevicesCount($val): void
    {
        $this->maxDevicesLimit = Setting::getMaxDevicesLimit();
        $val = max(1, min($this->maxDevicesLimit, (int) $val));
        $this->allowedDevicesCount = $val;
        Setting::setEncrypted('ALLOWED_WHATSAPP_DEVICES', (string) $val);
        $this->loadDeviceSlots();
        $this->dispatch('toast', type: 'success', message: "Active WhatsApp device slots set to {$val}.");
    }

    public function getFirstUnconnectedSlot(): ?int
    {
        for ($s = 1; $s <= $this->allowedDevicesCount; $s++) {
            $st = $this->deviceSlots[$s]['status'] ?? 'disconnected';
            if ($st !== 'connected') {
                return $s;
            }
        }
        return null;
    }

    public function canAddDeviceSlot(): bool
    {
        $this->maxDevicesLimit = Setting::getMaxDevicesLimit();
        if ($this->allowedDevicesCount >= $this->maxDevicesLimit) {
            return false;
        }

        return $this->getFirstUnconnectedSlot() === null;
    }

    public function addDeviceSlot(): void
    {
        $this->maxDevicesLimit = Setting::getMaxDevicesLimit();
        if ($this->allowedDevicesCount >= $this->maxDevicesLimit) {
            $this->dispatch('toast', type: 'warning', message: "Maximum limit of {$this->maxDevicesLimit} WhatsApp " . ($this->maxDevicesLimit === 1 ? 'device' : 'devices') . " reached.");
            return;
        }

        $unconnected = $this->getFirstUnconnectedSlot();
        if ($unconnected !== null) {
            $label = $unconnected === 1 ? 'Primary Device (Slot #1)' : "Device #{$unconnected}";
            $this->dispatch('toast', type: 'warning', message: "Please connect {$label} first before opening another device slot.");
            return;
        }

        $this->allowedDevicesCount = min($this->maxDevicesLimit, $this->allowedDevicesCount + 1);
        Setting::setEncrypted('ALLOWED_WHATSAPP_DEVICES', (string) $this->allowedDevicesCount);
        $this->loadDeviceSlots();
        $this->dispatch('wa-connection-changed');
        $this->dispatch('toast', type: 'success', message: "Device Slot #{$this->allowedDevicesCount} added. Ready to connect!");
    }

    public function removeDeviceSlot(int $slot): void
    {
        if ($slot <= 1) {
            $this->dispatch('toast', type: 'error', message: 'Primary device (Slot #1) cannot be removed.');
            return;
        }

        if ($slot > $this->allowedDevicesCount) {
            return;
        }

        // 1. Disconnect the slot if connected or pending QR
        $this->disconnectSlot($slot);

        // 2. Remove from database
        \App\Models\WhatsAppDevice::where('slot_number', $slot)->delete();

        // 3. If removing a middle slot, shift all subsequent slots down by 1
        for ($shift = $slot + 1; $shift <= $this->allowedDevicesCount; $shift++) {
            $newSlot = $shift - 1;
            \App\Models\WhatsAppDevice::where('slot_number', $shift)->update([
                'slot_number' => $newSlot,
                'label'       => "Device #{$newSlot}",
            ]);
            if (isset($this->slotQrImages[$shift])) {
                $this->slotQrImages[$newSlot] = $this->slotQrImages[$shift];
                $this->slotQrPending[$newSlot] = $this->slotQrPending[$shift] ?? false;
                $this->slotQrErrors[$newSlot] = $this->slotQrErrors[$shift] ?? null;
                unset($this->slotQrImages[$shift], $this->slotQrPending[$shift], $this->slotQrErrors[$shift]);
            }
        }

        // 4. Decrement count
        $this->allowedDevicesCount = max(1, $this->allowedDevicesCount - 1);
        Setting::setEncrypted('ALLOWED_WHATSAPP_DEVICES', (string) $this->allowedDevicesCount);
        $this->loadDeviceSlots();
        $this->dispatch('wa-connection-changed');
        $this->dispatch('toast', type: 'success', message: "Device Slot #{$slot} removed.");
    }

    public function loadDeviceSlots(): void
    {
        $this->maxDevicesLimit = Setting::getMaxDevicesLimit();
        if ($this->allowedDevicesCount > $this->maxDevicesLimit) {
            $this->allowedDevicesCount = $this->maxDevicesLimit;
        }

        if (\App\Services\TrialService::isExpired()) {
            $this->deviceSlots = [];
            for ($slot = 1; $slot <= $this->allowedDevicesCount; $slot++) {
                $this->deviceSlots[$slot] = [
                    'slot_number'  => $slot,
                    'device_id'    => null,
                    'phone_number' => null,
                    'display_name' => null,
                    'avatar_url'   => null,
                    'status'       => 'disconnected',
                    'error'        => null,
                ];
            }
            $this->connectionStatus = 'disconnected';
            $this->connectedPhone   = null;
            $this->connectedName    = null;
            $this->connectedAvatar  = null;
            return;
        }

        $base = $this->getGowaBaseUrl();

        // 1. Fetch live devices from GoWA (fast 2s connect, 3s timeout)
        $gowaDevices = [];
        try {
            $resp = $this->http()->connectTimeout(2)->timeout(3)->get("{$base}/devices");
            if ($resp->successful()) {
                $raw = $resp->json('results') ?? $resp->json('data') ?? [];
                foreach ((array) $raw as $d) {
                    if (isset($d['id'])) {
                        $gowaDevices[$d['id']] = $d;
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('GoWA /devices fetch error in loadDeviceSlots', ['error' => $e->getMessage()]);
        }

        // 2. Fetch records from DB
        $dbDevices = \App\Models\WhatsAppDevice::orderBy('slot_number')->get()->keyBy('slot_number');

        $this->deviceSlots = [];
        for ($slot = 1; $slot <= $this->allowedDevicesCount; $slot++) {
            $dbDev = $dbDevices->get($slot);
            $deviceId = $dbDev?->device_id ?? ($slot === 1 ? $this->gowa_device_id : null);
            $gowaDev = ($deviceId && isset($gowaDevices[$deviceId])) ? $gowaDevices[$deviceId] : null;

            // Fallback for slot 1 if device ID exists in GoWA but not in settings
            if (!$deviceId && $slot === 1 && !empty($gowaDevices)) {
                $firstGowa = reset($gowaDevices);
                $deviceId  = $firstGowa['id'];
                $gowaDev   = $firstGowa;
            }

            $state   = strtolower($gowaDev['state'] ?? $dbDev?->status ?? 'disconnected');
            $jid     = $gowaDev['jid'] ?? '';
            $hasJid  = !empty($jid) && str_contains($jid, '@');
            $phone   = $dbDev?->phone_number;
            if (!$phone && $hasJid) {
                $phone = preg_replace('/[@:].*$/', '', $jid);
            }
            if ($slot === 1 && !$phone) {
                $phone = $this->connectedPhone;
            }

            $displayName = $gowaDev['display_name'] ?? $dbDev?->display_name ?? ($slot === 1 ? $this->connectedName : null);
            
            // GoWA state 'connected' means GoWA's WebSocket is connected to WhatsApp servers waiting for QR scan.
            // A phone is ONLY logged in when state is 'logged_in' or has a non-empty JID with phone number!
            $isConnected = ($state === 'logged_in') || ($hasJid && !empty($phone));
            if ($slot === 1 && !empty($this->connectedPhone) && ($state === 'logged_in' || $hasJid)) {
                $isConnected = true;
            }

            if ($deviceId) {
                \App\Models\WhatsAppDevice::updateOrInsert(
                    ['slot_number' => $slot],
                    [
                        'device_id'      => $deviceId,
                        'label'          => "Device #{$slot}" . ($slot === 1 ? ' (Primary)' : ''),
                        'phone_number'   => $phone,
                        'display_name'   => $displayName,
                        'status'         => $isConnected ? 'connected' : (($this->slotQrPending[$slot] ?? false) ? 'waiting_qr' : 'disconnected'),
                        'last_active_at' => now(),
                        'updated_at'     => now(),
                    ]
                );
            }

            $slotAvatar = $dbDev?->avatar_url;

            // If disconnected, ensure avatar is null in DB
            if (!$isConnected) {
                $slotAvatar = null;
                if ($dbDev && $dbDev->avatar_url) {
                    \App\Models\WhatsAppDevice::where('slot_number', $slot)->update(['avatar_url' => null]);
                }
            } elseif ($phone && $dbDev && $dbDev->phone_number && $dbDev->phone_number !== $phone) {
                // Phone changed on this slot: wipe previous phone's avatar
                $slotAvatar = null;
                \App\Models\WhatsAppDevice::where('slot_number', $slot)->update(['avatar_url' => null]);
            }

            // If connected with a phone but avatar is empty, resolve it (with 300s cooldown to prevent mount lag)
            if ($isConnected && $phone && empty($slotAvatar)) {
                $avSlotLock = 'slot_av_res_' . $slot . '_' . $phone;
                if (!\Illuminate\Support\Facades\Cache::has($avSlotLock)) {
                    \Illuminate\Support\Facades\Cache::put($avSlotLock, true, 300);
                    try {
                        $wa = app(\App\Services\WhatsAppService::class)->forDevice($deviceId ?: '');
                        $resolved = $wa->resolveContactAvatar($phone, true);
                        if ($resolved) {
                            $slotAvatar = $resolved;
                            \App\Models\WhatsAppDevice::where('slot_number', $slot)->update(['avatar_url' => $resolved]);
                            if ($slot === 1) {
                                Setting::setEncrypted('GOWA_MY_AVATAR_URL', $resolved);
                                Setting::setEncrypted('GOWA_AVATAR_PHONE', $phone);
                                $clean = ltrim(substr($resolved, strpos($resolved, 'storage/')), '/');
                                $this->connectedAvatar = asset($clean);
                            }
                        }
                    } catch (\Throwable $e) {}
                }
            }

            $formattedAvatar = $slotAvatar;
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
                'avatar_url'   => $isConnected ? ($formattedAvatar ?: ($slot === 1 && $phone === $this->connectedPhone ? $this->connectedAvatar : null)) : null,
                'status'       => $isConnected ? 'connected' : (($this->slotQrPending[$slot] ?? false) ? 'waiting_qr' : 'disconnected'),
            ];

            if ($slot === 1) {
                $this->connectionStatus = $isConnected ? 'connected' : (($this->slotQrPending[1] ?? false) ? 'waiting' : 'disconnected');
                if ($phone) $this->connectedPhone = $phone;
                if ($displayName) $this->connectedName = $displayName;
                Setting::setEncrypted('GOWA_CONNECTION_STATUS', $this->connectionStatus);
                if ($phone) {
                    Setting::setEncrypted('GOWA_CONNECTED_PHONE', $phone);
                }
                if ($displayName) {
                    Setting::setEncrypted('GOWA_DISPLAY_NAME', $displayName);
                }
            }
        }
    }

    public function generateQrForSlot(int $slot, bool $isAuto = false): void
    {
        if (\App\Services\TrialService::isExpired(\Illuminate\Support\Facades\Auth::user())) {
            $this->dispatch('toast', type: 'error', message: 'Your 14-day free trial has expired. Please upgrade your plan to connect WhatsApp.');
            $this->dispatch('open-upgrade-modal');
            return;
        }

        $slot = max(1, min(3, $slot));
        if (!$isAuto) {
            $this->slotQrAutoRefreshCount[$slot] = 0;
        }
        $this->slotQrLoading[$slot]     = true;
        $this->slotQrErrors[$slot]      = null;
        $this->slotQrImages[$slot]      = null;
        $this->slotQrPending[$slot]     = true;
        $this->slotQrGeneratedAt[$slot] = microtime(true);

        try {
            $base = $this->getGowaBaseUrl();
            $currentSlotData = $this->deviceSlots[$slot] ?? null;
            $deviceId = $currentSlotData['device_id'] ?? null;

            // 1. Resolve / create a clean device in GoWA
            // For secondary slots that are not yet authenticated, we cleanly delete any prior
            // incomplete session in GoWA to start a 100% fresh WhatsApp cryptographic handshake.
            if ($slot > 1) {
                if (!empty($deviceId)) {
                    try {
                        $this->http($deviceId)->timeout(3)->delete("{$base}/devices/{$deviceId}");
                    } catch (\Throwable $e) {}
                    $deviceId = null;
                }

                $resp = $this->http()->post("{$base}/devices", [
                    'id'           => (string) Str::uuid(),
                    'display_name' => "Device #{$slot}",
                ]);
                if (!$resp->successful()) {
                    $this->slotQrErrors[$slot]  = "Failed to register slot #{$slot} in GoWA: " . ($resp->json('message') ?? $resp->body());
                    $this->slotQrLoading[$slot] = false;
                    $this->slotQrPending[$slot] = false;
                    return;
                }
                $deviceId = $resp->json('results.id') ?? $resp->json('data.id') ?? $resp->json('id');
            } else {
                // Slot 1: keep existing device ID if valid
                $deviceValid = false;
                if (!empty($deviceId)) {
                    try {
                        $check = $this->http($deviceId)->timeout(4)->get("{$base}/devices/{$deviceId}");
                        if ($check->successful() && in_array($check->json('code'), ['SUCCESS', '200', 200], true)) {
                            $deviceValid = true;
                        }
                    } catch (\Throwable $e) {}
                }

                if (!$deviceValid) {
                    $resp = $this->http()->post("{$base}/devices", [
                        'id'           => (string) Str::uuid(),
                        'display_name' => "Device #1 (Primary)",
                    ]);
                    if (!$resp->successful()) {
                        $this->slotQrErrors[$slot]  = "Failed to register slot #{$slot} in GoWA: " . ($resp->json('message') ?? $resp->body());
                        $this->slotQrLoading[$slot] = false;
                        $this->slotQrPending[$slot] = false;
                        return;
                    }
                    $deviceId = $resp->json('results.id') ?? $resp->json('data.id') ?? $resp->json('id');
                }
            }

            if (empty($deviceId)) {
                $this->slotQrErrors[$slot]  = "Failed to retrieve device ID from GoWA.";
                $this->slotQrLoading[$slot] = false;
                $this->slotQrPending[$slot] = false;
                return;
            }

            \App\Models\WhatsAppDevice::updateOrInsert(
                ['slot_number' => $slot],
                [
                    'device_id'    => $deviceId,
                    'label'        => "Device #{$slot}" . ($slot === 1 ? ' (Primary)' : ''),
                    'phone_number' => null,
                    'display_name' => null,
                    'avatar_url'   => null,
                    'status'       => 'waiting_qr',
                    'updated_at'   => now(),
                ]
            );

            if ($slot === 1) {
                $this->gowa_device_id  = $deviceId;
                $this->connectedAvatar = null;
                $this->connectedPhone  = null;
                $this->connectedName   = null;
                Setting::setEncrypted('GOWA_DEVICE_ID', $deviceId);
                Setting::setEncrypted('GOWA_MY_AVATAR_URL', '');
                Setting::setEncrypted('GOWA_AVATAR_PHONE', '');
                Setting::setEncrypted('GOWA_CONNECTED_PHONE', '');
                Setting::setEncrypted('GOWA_DISPLAY_NAME', '');
            }

            // 3. Request login QR from GoWA
            $qrResp = $this->http($deviceId)->get("{$base}/app/login?device_id=" . urlencode($deviceId));

            // Auto-recovery: If GoWA returned 404 (device not found), create device and retry
            if (!$qrResp->successful()) {
                $errBody = (string) ($qrResp->json('message') ?? $qrResp->body());
                $errLow  = strtolower($errBody);

                if ($qrResp->status() === 404 || str_contains($errLow, 'device not found') || str_contains($errLow, 'create a device first')) {
                    $regResp = $this->http()->post("{$base}/devices", [
                        'id'           => (string) Str::uuid(),
                        'display_name' => "Device #{$slot}",
                    ]);
                    if ($regResp->successful()) {
                        $deviceId = $regResp->json('results.id') ?? $regResp->json('data.id') ?? $regResp->json('id') ?? $deviceId;
                        \App\Models\WhatsAppDevice::updateOrInsert(
                            ['slot_number' => $slot],
                            ['device_id' => $deviceId, 'status' => 'waiting_qr', 'updated_at' => now()]
                        );
                        if ($slot === 1) {
                            $this->gowa_device_id = $deviceId;
                            Setting::setEncrypted('GOWA_DEVICE_ID', $deviceId);
                        }
                        $qrResp = $this->http($deviceId)->get("{$base}/app/login?device_id=" . urlencode($deviceId));
                    }
                }
            }

            if (!$qrResp->successful()) {
                $errBody = $qrResp->json('message') ?? $qrResp->body();
                $errLow  = strtolower((string) $errBody);
                if (str_contains($errLow, 'already') || str_contains($errLow, 'logged') || str_contains($errLow, 'connected')) {
                    $this->slotQrLoading[$slot] = false;
                    $this->slotQrPending[$slot] = false;
                    $this->loadDeviceSlots();
                    return;
                }
                $this->slotQrErrors[$slot]  = "GoWA error (HTTP {$qrResp->status()}): {$errBody}";
                $this->slotQrLoading[$slot] = false;
                $this->slotQrPending[$slot] = false;
                return;
            }

            $parsed = $this->parseQrResponse($qrResp);
            if ($parsed) {
                $this->slotQrImages[$slot]      = $parsed;
                $this->slotQrGeneratedAt[$slot] = microtime(true);
            } else {
                $this->slotQrErrors[$slot]  = "Could not parse QR from GoWA response.";
                $this->slotQrPending[$slot] = false;
            }

            $this->loadDeviceSlots();
        } catch (\Throwable $e) {
            $this->slotQrErrors[$slot]  = "Error: " . $e->getMessage();
            $this->slotQrPending[$slot] = false;
        }

        $this->slotQrLoading[$slot] = false;
    }

    public function autoRefreshSlotQr(int $slot): void
    {
        $slot = max(1, min(3, $slot));

        if (\App\Services\TrialService::isExpired(\Illuminate\Support\Facades\Auth::user())) {
            return;
        }

        $slotData = $this->deviceSlots[$slot] ?? null;
        if (($slotData['status'] ?? '') === 'connected') {
            return;
        }

        $currentCount = $this->slotQrAutoRefreshCount[$slot] ?? 0;
        if ($currentCount >= 8) {
            // Auto-refresh paused after 8 consecutive cycles (4 minutes)
            return;
        }

        $this->slotQrAutoRefreshCount[$slot] = $currentCount + 1;
        $this->generateQrForSlot($slot, true);
    }

    public function pollSlotStatus(int $slot): bool
    {
        $slot = max(1, min(3, $slot));

        // If this slot is NOT actively waiting for a QR scan, exit immediately!
        if (!($this->slotQrPending[$slot] ?? false)) {
            return ($this->deviceSlots[$slot]['status'] ?? '') === 'connected';
        }

        $slotData = $this->deviceSlots[$slot] ?? null;
        if (($slotData['status'] ?? '') === 'connected') {
            $this->slotQrPending[$slot] = false;
            return true;
        }

        $deviceId = $slotData['device_id'] ?? null;
        if (!$deviceId) return false;

        try {
            $base = $this->getGowaBaseUrl();
            $resp = $this->http($deviceId)->timeout(5)->get("{$base}/devices/{$deviceId}");
            $data = $resp->json('results') ?? $resp->json('data') ?? [];

            $state      = strtolower($data['state'] ?? '');
            $jid        = $data['jid'] ?? '';
            $hasJid     = !empty($jid) && str_contains($jid, '@');
            $phone      = $hasJid ? preg_replace('/[@:].*$/', '', $jid) : null;
            $isLoggedIn = ($state === 'logged_in' || $hasJid) && !empty($phone);

            if ($isLoggedIn) {
                // Secondary check: if slotQrPending is already false, do not process again
                if (!($this->slotQrPending[$slot] ?? false)) {
                    return true;
                }

                // Immediately clear pending state FIRST to prevent duplicate toast dispatches
                $this->slotQrPending[$slot] = false;
                $this->slotQrImages[$slot]  = null;
                $this->slotQrErrors[$slot]  = null;
                unset($this->slotQrGeneratedAt[$slot], $this->slotQrAutoRefreshCount[$slot]);

                $name  = $data['display_name'] ?? null;

                // ── Duplicate Phone Protection ─────────────────────────────
                // If this phone is already connected to another slot (e.g. Slot #1),
                // prevent duplicate binding to avoid duplicate webhook messages and conflicts.
                if ($phone) {
                    $existingSlot = \App\Models\WhatsAppDevice::where('phone_number', $phone)
                        ->where('slot_number', '!=', $slot)
                        ->where('status', 'connected')
                        ->first();

                    if ($existingSlot) {
                        try {
                            $this->http($deviceId)->get("{$base}/app/logout?device_id=" . urlencode($deviceId));
                        } catch (\Throwable $e) {}

                        \App\Models\WhatsAppDevice::where('slot_number', $slot)->update([
                            'status'       => 'disconnected',
                            'phone_number' => null,
                            'display_name' => null,
                            'updated_at'   => now(),
                        ]);

                        $this->slotQrErrors[$slot] = "Duplicate phone detected (+{$phone})! This number is already connected in Slot #{$existingSlot->slot_number}. Each slot requires a DIFFERENT WhatsApp number (e.g. Sales, Support). Please scan Slot #{$slot} using your second phone.";

                        $this->dispatch('toast', type: 'error', message: "Phone +{$phone} is already linked to Slot #{$existingSlot->slot_number}! Please use a different phone for Slot #{$slot}.");
                        $this->loadDeviceSlots();
                        return false;
                    }
                }

                // Fetch fresh avatar directly for this newly connected phone
                $freshAvatar = null;
                try {
                    $wa = app(\App\Services\WhatsAppService::class)->forDevice($deviceId);
                    $freshAvatar = $wa->resolveContactAvatar($phone, true);
                } catch (\Throwable $e) {}

                \App\Models\WhatsAppDevice::updateOrInsert(
                    ['slot_number' => $slot],
                    [
                        'device_id'    => $deviceId,
                        'phone_number' => $phone,
                        'display_name' => $name,
                        'avatar_url'   => $freshAvatar,
                        'status'       => 'connected',
                        'updated_at'   => now(),
                    ]
                );

                if ($slot === 1 && $phone) {
                    Setting::setEncrypted('GOWA_CONNECTED_PHONE', $phone);
                    Setting::setEncrypted('GOWA_CONNECTION_STATUS', 'connected');
                    Setting::setEncrypted('GOWA_MY_AVATAR_URL', $freshAvatar ?? '');
                    Setting::setEncrypted('GOWA_AVATAR_PHONE', $phone);
                    if ($freshAvatar) {
                        $clean = ltrim(substr($freshAvatar, strpos($freshAvatar, 'storage/')), '/');
                        $this->connectedAvatar = asset($clean);
                    } else {
                        $this->connectedAvatar = null;
                    }
                    if ($name) Setting::setEncrypted('GOWA_DISPLAY_NAME', $name);
                }

                session(['active_connected_phone' => $phone]);
                $this->loadDeviceSlots();
                $this->dispatch('toast', type: 'success', message: "Device #{$slot} connected successfully! (+{$phone})");
                $this->dispatch('wa-connection-changed', status: 'connected');
                $this->dispatch('filter-by-connected-phone', phone: $phone);

                dispatch(function () use ($deviceId) {
                    try {
                        $wa = app(\App\Services\WhatsAppService::class)->forDevice($deviceId);
                        app(\App\Services\WhatsAppSyncService::class)->forService($wa)->syncContacts();
                    } catch (\Throwable $e) {}
                })->afterResponse();

                return true;
            }
        } catch (\Throwable $e) {}

        return false;
    }

    public function disconnectSlot(int $slot): void
    {
        $slotData = $this->deviceSlots[$slot] ?? null;
        $deviceId = $slotData['device_id'] ?? null;

        if ($deviceId) {
            $base = $this->getGowaBaseUrl();
            try {
                $this->http($deviceId)->get("{$base}/app/logout?device_id=" . urlencode($deviceId));
            } catch (\Throwable $e) {}

            try {
                $this->http($deviceId)->delete("{$base}/devices/" . urlencode($deviceId));
            } catch (\Throwable $e) {}
        }

        \App\Models\WhatsAppDevice::where('slot_number', $slot)->update([
            'status'         => 'disconnected',
            'phone_number'   => null,
            'display_name'   => null,
            'avatar_url'     => null,
            'last_active_at' => now(),
        ]);

        $remainingDevice = \App\Models\WhatsAppDevice::where('status', 'connected')
            ->whereNotNull('phone_number')
            ->orderBy('slot_number')
            ->first();

        if ($slot === 1) {
            if ($remainingDevice) {
                Setting::setEncrypted('GOWA_CONNECTION_STATUS', 'connected');
                Setting::setEncrypted('GOWA_CONNECTED_PHONE', $remainingDevice->phone_number);
                Setting::setEncrypted('GOWA_DISPLAY_NAME', $remainingDevice->display_name ?? '');
                Setting::setEncrypted('GOWA_MY_AVATAR_URL', $remainingDevice->avatar_url ?? '');
                Setting::setEncrypted('GOWA_AVATAR_PHONE', $remainingDevice->phone_number);
                Setting::setEncrypted('GOWA_DEVICE_ID', $remainingDevice->device_id ?? '');
                $this->connectionStatus = 'connected';
                $this->connectedPhone   = $remainingDevice->phone_number;
                $this->connectedName    = $remainingDevice->display_name;
                $this->connectedAvatar  = $remainingDevice->avatar_url;
            } else {
                Setting::setEncrypted('GOWA_CONNECTION_STATUS', 'disconnected');
                Setting::setEncrypted('GOWA_CONNECTED_PHONE', '');
                Setting::setEncrypted('GOWA_DISPLAY_NAME', '');
                Setting::setEncrypted('GOWA_MY_AVATAR_URL', '');
                Setting::setEncrypted('GOWA_AVATAR_PHONE', '');
                $this->connectionStatus = 'disconnected';
                $this->connectedPhone   = null;
                $this->connectedName    = null;
                $this->connectedAvatar  = null;
            }
        } elseif (!$remainingDevice) {
            Setting::setEncrypted('GOWA_CONNECTION_STATUS', 'disconnected');
            Setting::setEncrypted('GOWA_CONNECTED_PHONE', '');
            Setting::setEncrypted('GOWA_DISPLAY_NAME', '');
            Setting::setEncrypted('GOWA_MY_AVATAR_URL', '');
            Setting::setEncrypted('GOWA_AVATAR_PHONE', '');
            $this->connectionStatus = 'disconnected';
            $this->connectedPhone   = null;
            $this->connectedName    = null;
            $this->connectedAvatar  = null;
        }

        session()->forget('active_connected_phone');

        $this->slotQrImages[$slot]  = null;
        $this->slotQrPending[$slot] = false;
        $this->slotQrErrors[$slot]  = null;
        unset($this->slotQrGeneratedAt[$slot], $this->slotQrAutoRefreshCount[$slot]);
        $this->loadDeviceSlots();
        $this->dispatch('toast', type: 'info', message: "Device #{$slot} disconnected.");
        $this->dispatch('wa-device-disconnected', slot: $slot);

        if ($remainingDevice) {
            $this->dispatch('wa-connection-changed', status: 'connected');
        } else {
            $this->dispatch('wa-disconnected');
            $this->dispatch('wa-connection-changed', status: 'disconnected');
        }
        $this->dispatch('inbox-refresh');
    }

    public function syncSlot(int $slot): void
    {
        $slotData = $this->deviceSlots[$slot] ?? null;
        $deviceId = $slotData['device_id'] ?? null;
        $phone    = $slotData['phone_number'] ?? null;
        $status   = $slotData['status'] ?? '';

        if ($status === 'connected' && $phone && $deviceId) {
            try {
                $wa = app(\App\Services\WhatsAppService::class)->forDevice($deviceId);
                $resolved = $wa->resolveContactAvatar($phone, true);
                \App\Models\WhatsAppDevice::where('slot_number', $slot)->update(['avatar_url' => $resolved]);
                if ($slot === 1) {
                    Setting::setEncrypted('GOWA_MY_AVATAR_URL', $resolved ?? '');
                    Setting::setEncrypted('GOWA_AVATAR_PHONE', $phone);
                    if ($resolved) {
                        $clean = ltrim(substr($resolved, strpos($resolved, 'storage/')), '/');
                        $this->connectedAvatar = asset($clean);
                    } else {
                        $this->connectedAvatar = null;
                    }
                }
            } catch (\Throwable $e) {}
        }

        $this->loadDeviceSlots();
        $this->dispatch('toast', type: 'success', message: "Device #{$slot} status refreshed.");
    }

    #[On('wa-connection-changed')]
    public function handleConnectionStatusChanged($status = null)
    {
        if ($status === 'disconnected') {
            $this->markDisconnected();
        } elseif ($status === 'connected') {
            $this->checkStatus();
        }
    }

    #[On('profile-updated')]
    public function handleProfileUpdated($payload = null): void
    {
        $this->syncConnectedPhoneFromStorage();
    }

    private function getGowaBaseUrl(): string
    {
        $url = rtrim($this->gowa_api_url ?: (Setting::getEncrypted('GOWA_API_URL') ?: config('gowa.api_url', env('GOWA_API_URL', 'http://127.0.0.1:3001'))), '/');
        return preg_replace('#^http(s)?://localhost(:|/|$)#i', 'http$1://127.0.0.1$2', $url);
    }

    private function http(string $deviceId = ''): \Illuminate\Http\Client\PendingRequest
    {
        $user = !empty($this->gowa_user) ? $this->gowa_user : (Setting::getEncrypted('GOWA_USER') ?: config('gowa.user', env('GOWA_USER', 'admin')));
        $pass = !empty($this->gowa_password) ? $this->gowa_password : (Setting::getEncrypted('GOWA_PASSWORD') ?: config('gowa.password', env('GOWA_PASSWORD', 'admin')));

        $headers = [
            'Authorization' => 'Basic ' . base64_encode("{$user}:{$pass}"),
            'Accept'        => 'application/json',
            'Content-Type'  => 'application/json',
        ];
        if ($deviceId) {
            $headers['X-Device-Id'] = $deviceId;
        }
        return Http::withHeaders($headers)
            ->connectTimeout(2)
            ->timeout(4)
            ->withOptions([
                CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            ]);
    }

    public function saveConfig()
    {
        $cleanUrl = preg_replace('#^http(s)?://localhost(:|/|$)#i', 'http$1://127.0.0.1$2', $this->gowa_api_url ?? '');
        $this->gowa_api_url = $cleanUrl;
        Setting::setEncrypted('GOWA_API_URL',   $cleanUrl);
        Setting::setEncrypted('GOWA_USER',      $this->gowa_user      ?? '');
        Setting::setEncrypted('GOWA_PASSWORD',  $this->gowa_password  ?? '');
        Setting::setEncrypted('GOWA_DEVICE_ID', $this->gowa_device_id ?? '');
        $this->configSaved = true;
        $this->dispatch('config-saved');
    }

    public function saveAiSettings(): void
    {
        if (!Setting::isAiEnabled()) {
            $this->dispatch('toast', type: 'error', message: 'AI features are disabled by administrator in database settings.');
            return;
        }

        Setting::setEncrypted('GEMINI_API_KEY', trim($this->geminiApiKey));
        Setting::setEncrypted('GROQ_API_KEY', trim($this->groqApiKey));
        Setting::setEncrypted('AI_PROVIDER', $this->aiProvider);
        Setting::setEncrypted('ENABLE_AI_AUTOCOMPLETE', 'true');
        Setting::setEncrypted('ENABLE_AI_SMART_REPLIES', 'true');

        \App\Services\AiService::refreshGroqTokens();
        $this->geminiUsageText = \App\Services\AiService::getGeminiUsageText();
        $this->groqTokensText  = \App\Services\AiService::getGroqRemainingTokensText();

        $this->aiSettingsSaved = true;
        $this->dispatch('toast', type: 'success', message: 'AI Assistant settings saved successfully!');
    }

    public function updatedHideNumbersFromTeammates($value)
    {
        Setting::setEncrypted('HIDE_NUMBERS_FROM_TEAMMATES', $value ? 'true' : 'false');
        $this->dispatch('toast', type: 'success', message: $value ? 'Phone numbers hidden from teammates.' : 'Phone numbers visible to teammates.');
    }

    public function toggleHideNumbers(): void
    {
        $this->hideNumbersFromTeammates = !$this->hideNumbersFromTeammates;
        $this->updatedHideNumbersFromTeammates($this->hideNumbersFromTeammates);
    }

    public function toggleShowInquiries(): void
    {
        $this->showNewMessagesToTeam = !$this->showNewMessagesToTeam;
        $this->updatedShowNewMessagesToTeam($this->showNewMessagesToTeam);
    }

    public function updatedShowNewMessagesToTeam($value)
    {
        Setting::setEncrypted('SHOW_NEW_MESSAGES_TO_TEAM', $value ? 'true' : 'false');
        
        try {
            if ($value) {
                // When turned ON: approve all existing messages so they become visible to the team immediately
                \App\Models\Message::where('is_approved_for_team', false)->update(['is_approved_for_team' => true]);
            } else {
                // When turned OFF: mark messages in unassigned conversations as unapproved for team
                \App\Models\Message::whereIn('conversation_id', function ($query) {
                    $query->select('id')
                        ->from('conversations')
                        ->whereNull('claimed_by')
                        ->whereDoesntHave('assignedUsers')
                        ->whereDoesntHave('tickets', function ($tQ) {
                            $tQ->whereIn('status', ['open', 'in_progress', 'pending']);
                        });
                })->update(['is_approved_for_team' => false]);
            }

            foreach (\App\Models\User::all() as $u) {
                \Illuminate\Support\Facades\Cache::increment('contacts_sync_version_' . $u->id);
                \Illuminate\Support\Facades\Cache::forget('inbox_stats_' . $u->id);
            }
            \Illuminate\Support\Facades\Cache::flush();
        } catch (\Throwable $e) {}

        $this->dispatch('toast', type: 'success', message: $value ? 'New unassigned inquiries are now visible to all team members.' : 'New unassigned inquiries are now restricted to Super Admin only until assigned.');
    }

    public function saveSystemTimezone(): void
    {
        $this->systemTimezone = \App\Helpers\TimezoneHelper::normalizeTimezone($this->systemTimezone);
        $success = \App\Helpers\TimezoneHelper::setSystemTimezone($this->systemTimezone);
        if ($success) {
            $this->timezoneSaved = true;
            $offset = \App\Helpers\TimezoneHelper::getGmtOffset($this->systemTimezone);
            $this->dispatch('timezone-changed', $this->systemTimezone);
            $this->dispatch('toast', type: 'success', message: "System timezone updated to {$this->systemTimezone} ({$offset}).");
        } else {
            $this->dispatch('toast', type: 'error', message: 'Invalid timezone selected.');
        }
    }

    public function applyDetectedTimezone(string $detectedTz): void
    {
        $normalized = \App\Helpers\TimezoneHelper::normalizeTimezone($detectedTz);
        if (\App\Helpers\TimezoneHelper::isValid($normalized)) {
            $this->systemTimezone = $normalized;
            $this->saveSystemTimezone();
        } else {
            $this->dispatch('toast', type: 'warning', message: "Detected timezone '{$detectedTz}' is not supported.");
        }
    }

    public function loadStorageStats(bool $force = false): void
    {
        $host = app()->bound('request') ? request()->getHost() : null;
        if (!$host || $host === 'localhost' || $host === '127.0.0.1') {
            $parsed = parse_url(config('app.url'), PHP_URL_HOST);
            $host = $parsed ?: ($host ?: 'localhost');
        }
        $cacheKey = 'crm_storage_stats_' . md5($host . base_path());

        if ($force) {
            \Illuminate\Support\Facades\Cache::forget($cacheKey);
            \Illuminate\Support\Facades\Cache::forget('crm_storage_stats');
        }

        $this->storageStats = \Illuminate\Support\Facades\Cache::remember($cacheKey, 3600, function () use ($host) {
            try {
                $basePath   = base_path();

                // Subdomain directory footprint (only this instance, not overall device)
                $usedBytes = $this->calculateFolderSize($basePath);

                // Media folder size for this subdomain
                $mediaPath = is_dir(public_path('media')) ? public_path('media') : storage_path('app/public');
                $mediaBytes = $this->calculateFolderSize($mediaPath);

                // Framework cache & compiled views
                $cacheBytes = $this->calculateFolderSize(storage_path('framework/cache'))
                            + $this->calculateFolderSize(storage_path('framework/views'));
                $logBytes   = $this->calculateFolderSize(storage_path('logs'));

                // Check if an allocated storage quota is configured for this subdomain
                $allocatedGb = Setting::getAllocatedStorageGb();
                if ($allocatedGb !== null && $allocatedGb > 0) {
                    $totalBytes = (int) ($allocatedGb * 1024 * 1024 * 1024);
                    $freeBytes  = max(0, $totalBytes - $usedBytes);
                    $usedPercent = $totalBytes > 0 ? round(($usedBytes / $totalBytes) * 100, 1) : 0;
                    $freePercent = max(0, round(100 - $usedPercent, 1));
                } else {
                    $serverFreeBytes  = @disk_free_space($basePath) ?: 0;
                    $serverTotalBytes = @disk_total_space($basePath) ?: 0;

                    $totalBytes = $serverTotalBytes;
                    $freeBytes  = $serverFreeBytes;
                    
                    $usedPercent = $totalBytes > 0 ? round(($usedBytes / $totalBytes) * 100, 1) : 0;
                    $freePercent = $totalBytes > 0 ? round(($freeBytes / $totalBytes) * 100, 1) : 0;
                }

                return [
                    'subdomain'    => $host,
                    'total'        => $this->formatStorageBytes($totalBytes),
                    'free'         => $this->formatStorageBytes($freeBytes),
                    'used'         => $this->formatStorageBytes($usedBytes),
                    'used_percent' => max(1, min(100, $usedPercent)),
                    'free_percent' => $freePercent,
                    'media'        => $this->formatStorageBytes($mediaBytes),
                    'cache'        => $this->formatStorageBytes($cacheBytes),
                    'logs'         => $this->formatStorageBytes($logBytes),
                    'is_low'       => $freeBytes > 0 && ($freeBytes / (1024 * 1024 * 1024)) < 5, // Server < 5GB
                    'is_warning'   => $usedPercent >= 80,
                    'updated_at'   => now()->format('H:i:s'),
                ];
            } catch (\Throwable $e) {
                return [
                    'subdomain'    => $host,
                    'total'        => 'N/A',
                    'free'         => 'N/A',
                    'used'         => '0 B',
                    'used_percent' => 0,
                    'free_percent' => 100,
                    'media'        => '0 B',
                    'cache'        => '0 B',
                    'logs'         => '0 B',
                    'is_low'       => false,
                    'is_warning'   => false,
                    'updated_at'   => now()->format('H:i:s'),
                ];
            }
        });
    }

    private function calculateFolderSize(string $path): int
    {
        if (!is_dir($path)) return 0;

        // 1. Fast OS native command (takes < 15ms instead of walking thousands of files in PHP)
        if (function_exists('exec')) {
            try {
                $output = @exec('du -sk ' . escapeshellarg($path) . ' 2>/dev/null');
                if ($output && preg_match('/^(\d+)/', trim($output), $matches)) {
                    return (int) $matches[1] * 1024;
                }
            } catch (\Throwable $e) {}
        }

        // 2. Safe fallback with bounded traversal (prevents mount freeze)
        $size = 0;
        try {
            $count = 0;
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($iterator as $file) {
                try {
                    $size += $file->getSize();
                    $count++;
                    if ($count > 800) break;
                } catch (\Throwable $e) {}
            }
        } catch (\Throwable $e) {}
        return $size;
    }

    private function formatStorageBytes(int|float $bytes, int $precision = 1): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        return round($bytes / (1024 ** $pow), $precision) . ' ' . $units[$pow];
    }

    public function refreshStorageStats(): void
    {
        $this->loadStorageStats(true);
        $this->dispatch('toast', type: 'info', message: 'Subdomain storage & cache metrics refreshed.', title: 'Storage Updated');
    }

    public function clearSystemCache(): void
    {
        try {
            \Illuminate\Support\Facades\Cache::flush();
            \Illuminate\Support\Facades\Artisan::call('view:clear');
            \Illuminate\Support\Facades\Artisan::call('cache:clear');
            \Illuminate\Support\Facades\Artisan::call('config:clear');
            \Illuminate\Support\Facades\Artisan::call('route:clear');

            // Also silently truncate log files to free up disk space for this subdomain
            $logPath = storage_path('logs');
            if (is_dir($logPath)) {
                $files = glob($logPath . '/*.log');
                foreach ($files as $file) {
                    if (is_file($file)) {
                        @file_put_contents($file, '');
                    }
                }
            }

            $this->loadStorageStats(true);
            $this->dispatch('toast', type: 'success', message: 'Subdomain cache, compiled views, and logs cleared successfully.', title: 'Cache Cleared');
        } catch (\Throwable $e) {
            $this->dispatch('toast', type: 'error', message: 'Error clearing cache: ' . $e->getMessage(), title: 'Cache Error');
        }
    }

    public function clearSystemLogs(): void
    {
        try {
            $logPath = storage_path('logs');
            if (is_dir($logPath)) {
                $files = glob($logPath . '/*.log');
                foreach ($files as $file) {
                    if (is_file($file)) {
                        @file_put_contents($file, '');
                    }
                }
            }

            $this->loadStorageStats(true);
            $this->dispatch('toast', type: 'success', message: 'Server log files truncated and cleaned successfully.', title: 'Logs Cleaned');
        } catch (\Throwable $e) {
            $this->dispatch('toast', type: 'error', message: 'Error cleaning logs: ' . $e->getMessage(), title: 'Log Error');
        }
    }

    public function generateDeviceId()
    {
        $this->qrError        = null;
        $this->debugInfo      = null;
        $this->gowa_device_id = '';
        $this->qrPending      = false;
        $this->qrCodeImage    = null;
        $this->qrRawData      = null;
        $this->connectionStatus = null;

        try {
            $base = $this->getGowaBaseUrl();
            $newId    = (string) Str::uuid();

            $resp = $this->http()->post("{$base}/devices", ['id' => $newId]);

            $this->debugInfo = "POST /devices (id={$newId}) → HTTP {$resp->status()}: "
                . substr($resp->body(), 0, 400);

            if (!$resp->successful()) {
                $msg = $resp->json('message') ?? $resp->body();
                $this->qrError = "GoWA could not register device (HTTP {$resp->status()}): {$msg}";
                return;
            }

            $json     = $resp->json() ?? [];
            $deviceId = $json['results']['id']
                ?? $json['results']['device_id']
                ?? $json['data']['id']
                ?? $json['data']['device_id']
                ?? $json['id']
                ?? $json['device_id']
                ?? $newId;

            $this->gowa_device_id = $deviceId;
            Setting::setEncrypted('GOWA_DEVICE_ID', $deviceId);

            Setting::setEncrypted('GOWA_CONNECTION_STATUS', '');
            Setting::setEncrypted('GOWA_CONNECTED_PHONE', '');
            Setting::setEncrypted('GOWA_LAST_KNOWN_PHONE', '');

            $this->dispatch('config-saved');
            Log::info('GoWA device registered', ['device_id' => $deviceId]);

        } catch (\Throwable $e) {
            $this->qrError = 'Error connecting to GoWA: ' . $e->getMessage();
        }
    }

    public function generateQR()
    {
        if (empty($this->gowa_device_id)) {
            $this->generateDeviceId();
            if (empty($this->gowa_device_id)) {
                return;
            }
        }

        $this->qrLoading        = true;
        $this->qrError          = null;
        $this->debugInfo        = null;
        $this->pollAttempts     = 0;
        $this->qrPending        = true;
        $this->connectionStatus = 'waiting';

        try {
            $base = $this->getGowaBaseUrl();
            $id   = $this->gowa_device_id;

            $qrResp = $this->http($id)->get("{$base}/app/login?device_id={$id}");

            $this->debugInfo = "GET /app/login → HTTP {$qrResp->status()}: "
                . substr($qrResp->body(), 0, 300);

            if (!$qrResp->successful()) {
                $errBody = $qrResp->json('message') ?? $qrResp->body();
                $errLow  = strtolower((string) $errBody);

                if (str_contains($errLow, 'already') || str_contains($errLow, 'logged')
                    || str_contains($errLow, 'session') || str_contains($errLow, 'connected')) {
                    $this->qrLoading = false;
                    $this->qrPending = false;
                    $this->fetchConnectedDevice();
                    return;
                }

                if ($qrResp->status() === 404 || str_contains($errLow, 'device not found')) {
                    $this->qrError        = 'Device ID not found in GoWA. Click "🔑 Generate Device ID" to create a new one.';
                    $this->gowa_device_id = '';
                    Setting::setEncrypted('GOWA_DEVICE_ID', '');
                    $this->qrLoading      = false;
                    $this->qrPending      = false;
                    $this->connectionStatus = null;
                    return;
                }

                $this->qrError          = "GoWA error (HTTP {$qrResp->status()}): {$errBody}";
                $this->qrLoading        = false;
                $this->qrPending        = false;
                $this->connectionStatus = null;
                return;
            }

            $parsed = $this->parseQrResponse($qrResp);

            if ($parsed === '__raw__') {
                $this->qrCodeImage = '__raw__';
            } elseif ($parsed) {
                $this->qrCodeImage = $parsed;
            } else {
                $this->qrError          = 'Could not read QR from GoWA response. Debug: ' . $this->debugInfo;
                $this->qrPending        = false;
                $this->connectionStatus = null;
            }

        } catch (\Throwable $e) {
            $this->qrError          = 'Error: ' . $e->getMessage();
            $this->qrPending        = false;
            $this->connectionStatus = null;
        }

        $this->qrLoading = false;
    }

    private function fetchConnectedDevice(): void
    {
        try {
            $base = $this->getGowaBaseUrl();
            $id   = $this->gowa_device_id;
            $resp = $this->http($id)->get("{$base}/app/devices?device_id={$id}");

            $data    = $resp->json() ?? [];
            $devices = $data['results'] ?? $data['data'] ?? $data ?? [];
            if (isset($devices['device_id']) || isset($devices['ID']) || isset($devices['id']) || isset($devices['device'])) {
                $devices = [$devices];
            }

            foreach ((array) $devices as $device) {
                if (!is_array($device)) continue;

                $internalId = $device['device'] ?? $device['device_id'] ?? $device['ID'] ?? $device['id'] ?? null;

                if ($internalId && $id && $internalId !== $id) {
                    continue;
                }

                $jid = $device['jid'] ?? $device['JID'] ?? null;
                if (!$jid && $internalId && str_contains((string) $internalId, '@')) {
                    $jid = $internalId;
                }

                $phone = $device['phone'] ?? $device['Phone']
                    ?? ($jid ? preg_replace('/[@:].*$/', '', $jid) : null);

                if ($phone && preg_match('/^\d{7,20}$/', $phone)) {
                    $this->markConnected($device['name'] ?? $internalId, $phone);
                    return;
                }
            }

            $this->connectionStatus = 'waiting';
        } catch (\Exception $e) {
            Log::error('GoWA fetchConnectedDevice error', ['error' => $e->getMessage()]);
        }
    }

    public function checkStatus(): void
    {
        $this->syncConnectedPhoneFromStorage();

        try {
            $base = $this->getGowaBaseUrl();
            $id   = $this->gowa_device_id;
            $resp = $this->http($id)->get("{$base}/app/devices");

            if (!$resp->successful()) {
                $this->connectionStatus = 'waiting';
                $this->pollAttempts++;
                return;
            }

            $data = $resp->json() ?? [];

            if (!$this->extractConnectedDevice($data)) {
                $this->connectionStatus = 'waiting';
                $this->pollAttempts++;
            }

        } catch (\Exception $e) {
            $this->connectionStatus = 'waiting';
        }
    }

    public function pollStatus(): void
    {
        $this->checkStatus();
    }

    public function manualCheckStatus(): void
    {
        $this->checkStatus();
        if ($this->connectionStatus === 'connected') {
            $this->dispatch('toast', type: 'success', message: 'WhatsApp is connected successfully!');
        } else {
            $this->dispatch('toast', type: 'info', message: 'Waiting for QR scan on your phone...');
        }
    }

    public function liveCheck(): void
    {
        if ($this->connectionStatus !== 'connected') return;
        if (empty($this->gowa_device_id)) return;

        $this->syncConnectedPhoneFromStorage();

        // INSTANT RECOVERY: If UI is connected but missing the phone, resolve it right now
        if (empty($this->connectedPhone)) {
            $phone = $this->resolveCurrentPhone($this->gowa_device_id);
            if ($phone) {
                $this->connectedPhone = $phone;
                Setting::setEncrypted('GOWA_CONNECTED_PHONE', $phone);
                Setting::setEncrypted('GOWA_LAST_KNOWN_PHONE', $phone);
            }
        }

        try {
            $base = $this->getGowaBaseUrl();
            $resp = $this->http($this->gowa_device_id)->timeout(5)->get("{$base}/app/devices");

            if (!$resp->successful()) {
                $this->markDisconnected();
                return;
            }

            $data    = $resp->json() ?? [];
            $devices = $data['results'] ?? [];
            $found   = false;

            foreach ((array) $devices as $device) {
                $deviceId = $device['device'] ?? $device['device_id'] ?? $device['id'] ?? null;
                if ($deviceId !== $this->gowa_device_id) continue;

                $state = strtolower(trim((string) ($device['state'] ?? $device['status'] ?? '')));
                $jid   = trim((string) ($device['jid'] ?? ''));
                $name  = trim((string) ($device['name'] ?? $device['display_name'] ?? ''));

                Log::info('GoWA liveCheck device state', [
                    'device_id' => $deviceId,
                    'state'     => $state,
                    'jid'       => $jid,
                    'name'      => $name,
                ]);

                // GoWA does not reliably set "state" field.
                // Use JID presence as the primary connected signal:
                // - Connected phone:  jid = "919xxxxxxxxx@s.whatsapp.net" (non-empty)
                // - Logged out phone: jid = "" (empty)
                // Also honour explicit state strings as a fallback.
                $hasJid = !empty($jid) && str_contains($jid, '@');
                $explicitlyConnected = in_array($state, ['connected', 'online', 'authenticated', 'active', 'connect'], true);
                $explicitlyDisconnected = in_array($state, ['disconnected', 'disconnect', 'logout', 'logged_out', 'qr', 'close', 'closed'], true);

                if ($explicitlyDisconnected) {
                    $found = false;
                } elseif ($hasJid || $explicitlyConnected) {
                    $found = true;
                }
                // If state is empty AND jid is empty: treat as disconnected ($found stays false)
                break;
            }

            if (!$found) {
                $this->markDisconnected();
            }
        } catch (\Exception $e) {}
    }

    private function markDisconnected(): void
    {
        $this->connectionStatus = null;
        $this->connectedPhone   = null;
        $this->connectedAvatar  = null;
        $this->connectedName    = null;
        $this->qrCodeImage      = null;
        $this->qrRawData        = null;
        $this->qrPending        = false;

        $lastPhone = Setting::getEncrypted('GOWA_CONNECTED_PHONE', '');
        if ($lastPhone && preg_match('/^\d{7,20}$/', $lastPhone)) {
            Setting::setEncrypted('GOWA_LAST_KNOWN_PHONE', $lastPhone);
        }
        Setting::setEncrypted('GOWA_CONNECTION_STATUS', 'disconnected');
        Setting::setEncrypted('GOWA_CONNECTED_PHONE', '');
        Setting::setEncrypted('GOWA_DISPLAY_NAME', '');
        Setting::setEncrypted('GOWA_MY_AVATAR_URL', '');
        Setting::setEncrypted('GOWA_AVATAR_PHONE', '');

        \App\Models\WhatsAppDevice::where('slot_number', 1)->update([
            'status'         => 'disconnected',
            'phone_number'   => null,
            'display_name'   => null,
            'avatar_url'     => null,
            'last_active_at' => now(),
        ]);

        $remainingDevice = \App\Models\WhatsAppDevice::where('status', 'connected')
            ->whereNotNull('phone_number')
            ->where('slot_number', '!=', 1)
            ->orderBy('slot_number')
            ->first();

        if ($remainingDevice) {
            Setting::setEncrypted('GOWA_CONNECTION_STATUS', 'connected');
            Setting::setEncrypted('GOWA_CONNECTED_PHONE', $remainingDevice->phone_number);
            Setting::setEncrypted('GOWA_DISPLAY_NAME', $remainingDevice->display_name ?? '');
            Setting::setEncrypted('GOWA_MY_AVATAR_URL', $remainingDevice->avatar_url ?? '');
            Setting::setEncrypted('GOWA_AVATAR_PHONE', $remainingDevice->phone_number);
            Setting::setEncrypted('GOWA_DEVICE_ID', $remainingDevice->device_id ?? '');
            $this->connectionStatus = 'connected';
            $this->connectedPhone   = $remainingDevice->phone_number;
            $this->connectedName    = $remainingDevice->display_name;
            $this->connectedAvatar  = $remainingDevice->avatar_url;
            $this->dispatch('wa-connection-changed', status: 'connected');
        } else {
            Setting::setEncrypted('GOWA_CONNECTION_STATUS', 'disconnected');
            Setting::setEncrypted('GOWA_CONNECTED_PHONE', '');
            Setting::setEncrypted('GOWA_DISPLAY_NAME', '');
            Setting::setEncrypted('GOWA_MY_AVATAR_URL', '');
            Setting::setEncrypted('GOWA_AVATAR_PHONE', '');
            $this->dispatch('wa-disconnected');
            $this->dispatch('wa-connection-changed', status: 'disconnected');
        }

        try {
            $hasPending = \App\Models\WhatsappDisconnectLog::whereNotNull('last_synced_whatsapp_id')
                ->whereNull('reconnect_synced_at')
                ->exists();

            if (!$hasPending) {
                $checkpoint = \App\Models\WhatsappDisconnectLog::buildCheckpoint();
                \App\Models\WhatsappDisconnectLog::create(array_merge($checkpoint, [
                    'device_id'       => Setting::getEncrypted('GOWA_DEVICE_ID') ?: null,
                    'connected_phone' => null,
                ]));
            }
        } catch (\Throwable $e) {}

        if (!$remainingDevice) {
            $this->dispatch('profile-updated', [
                'name'   => 'Not connected',
                'avatar' => '',
            ]);
        }
        $this->dispatch('inbox-refresh');
    }

    private function extractConnectedDevice(array $data): bool
    {
        $devices = $data['results'] ?? $data['data'] ?? $data ?? [];
        if (!is_array($devices)) return false;
        if (!isset($devices[0])) $devices = [$devices];

        foreach ((array) $devices as $device) {
            if (!is_array($device)) continue;

            $deviceId = $device['device'] ?? $device['device_id'] ?? $device['ID'] ?? $device['jid'] ?? $device['id'] ?? null;
            $state = strtolower(trim((string) ($device['state'] ?? $device['status'] ?? $device['Status'] ?? '')));
            $name  = trim((string) ($device['name'] ?? $device['display_name'] ?? ''));
            $jid   = trim((string) ($device['jid'] ?? ''));

            if (!$deviceId || $deviceId !== $this->gowa_device_id) continue;

            $explicitlyDisconnected = in_array($state, ['disconnected', 'disconnect', 'logout', 'logged_out', 'qr', 'close', 'closed'], true);
            if ($explicitlyDisconnected) {
                return false;
            }

            $hasJid = !empty($jid) && str_contains($jid, '@');
            $explicitlyConnected = in_array($state, ['connected', 'online', 'authenticated', 'active', 'connect'], true);

            if ($hasJid || $explicitlyConnected) {
                $phone = $this->resolveCurrentPhone($deviceId);
                $this->markConnected($name ?: $deviceId, $phone);
                return true;
            }
        }
        return false;
    }

    /**
     * Instantly grabs the phone number bypassing slow API calls.
     * It relies directly on the webhook (log) which captures the JID instantly.
     */
    private function resolveCurrentPhone(string $deviceId): ?string
    {
        // 1. If GoWA returned the JID directly in the ID field, use it instantly.
        if (preg_match('/^(\d{7,20})@s\.whatsapp\.net$/', $deviceId, $m)) {
            return $m[1];
        }

        // 2. READ FROM WEBHOOK (DB): The webhook captures the number instantly.
        // We loop 6 times (checking every 0.5s). Because checking the DB is virtually
        // instant, this does not hang the UI but guarantees we catch the webhook's 
        // data the millisecond it arrives.
        for ($i = 0; $i < 6; $i++) {
            $stored = Setting::getEncrypted('GOWA_CONNECTED_PHONE', '');
            
            if ($stored && preg_match('/^\d{7,20}$/', $stored)) {
                return $stored; // Instant return!
            }
            
            // Sleep for just 0.5 seconds to let the background webhook finish saving
            usleep(500000); 
        }

        // 3. Absolute Last Resort: Quick single API check (No heavy loops or waiting)
        return $this->resolvePhoneAfterConnect($deviceId);
    }

    /**
     * Stripped-down API check with an aggressive timeout so it NEVER hangs your UI.
     */
    private function resolvePhoneAfterConnect(string $deviceId): ?string
    {
        $base = $this->getGowaBaseUrl();
        
        try {
            // Aggressive 2-second timeout: If GoWA is slow, we drop it immediately 
            // instead of making the user wait.
            $resp = $this->http($deviceId)->timeout(2)->get("{$base}/app/status");
            
            if ($resp->successful() && preg_match('/(\d{7,20})@s\.whatsapp\.net/', (string) $resp->body(), $m)) {
                return $m[1];
            }
        } catch (\Exception $e) {
            // Fails silently and instantly so the UI isn't blocked
        }

        return null;
    }

    public static function updatePhoneFromWebhook(?string $waDeviceJid): void
    {
        if (!$waDeviceJid || !str_contains($waDeviceJid, '@')) {
            return;
        }
        $phoneDigits = preg_replace('/[@:].*$/', '', $waDeviceJid);
        if (!preg_match('/^\d{7,20}$/', $phoneDigits)) {
            return;
        }
        Setting::setEncrypted('GOWA_CONNECTED_PHONE', $phoneDigits);
        Setting::setEncrypted('GOWA_LAST_KNOWN_PHONE', $phoneDigits);
        Setting::setEncrypted('GOWA_CONNECTION_STATUS', 'connected');
    }

    private function markConnected(string $displayName, ?string $phone = null): void
    {
        $wasAlreadyConnected = $this->connectionStatus === 'connected';

        $this->connectionStatus = 'connected';
        $this->qrCodeImage      = null;
        $this->qrRawData        = null;
        $this->qrPending        = false;
        $this->qrError          = null;

        $resolvedPhone = $phone ?: (preg_match('/^\d{7,20}$/', $displayName) ? $displayName : null);
        $wa            = app(\App\Services\WhatsAppService::class);

        if (!$resolvedPhone && $this->gowa_device_id) {
            $resolvedPhone = $wa->getPhoneFromDevices($this->gowa_device_id);
        }

        $liveName = null;
        $avatarUrl = null;
        if ($resolvedPhone) {
            Setting::setEncrypted('GOWA_CONNECTED_PHONE', $resolvedPhone);
            Setting::setEncrypted('GOWA_LAST_KNOWN_PHONE', $resolvedPhone);
            $this->connectedPhone = $resolvedPhone;

            // Fetch live name & avatar for this specific phone
            $liveName  = $wa->resolveOwnName($resolvedPhone);
            $avatarUrl = $wa->resolveOwnAvatar($resolvedPhone);
        } else {
            Setting::setEncrypted('GOWA_CONNECTED_PHONE', '');
            $this->connectedPhone = null;
        }

        $isUuid    = preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', trim($displayName));
        $isNumeric = preg_match('/^\+?\d{7,20}$/', trim($displayName));

        $isLiveNameValid = !empty($liveName) 
            && !preg_match('/^\+?\d{7,20}$/', trim($liveName)) 
            && trim($liveName) !== trim($resolvedPhone ?? '');

        if ($isLiveNameValid) {
            $displayName = $liveName;
        } elseif ($isUuid || $isNumeric || empty($displayName)) {
            $existingName = Setting::getEncrypted('GOWA_DISPLAY_NAME', '');
            if (!empty($existingName) && !preg_match('/^\+?\d{7,20}$/', trim($existingName))) {
                $displayName = $existingName;
            } else {
                $displayName = 'WhatsApp User';
            }
        }

        Setting::setEncrypted('GOWA_CONNECTION_STATUS', 'connected');
        Setting::setEncrypted('GOWA_DISPLAY_NAME', $displayName);

        // Immediately update Livewire reactive properties
        $this->syncConnectedPhoneFromStorage();

        $this->dispatch('wa-connected');
        $this->dispatch('profile-updated', [
            'name'   => $displayName,
            'avatar' => $avatarUrl ?? Setting::getEncrypted('GOWA_MY_AVATAR_URL', ''),
        ]);
        $this->dispatch('inbox-refresh');

    try {
        $pendingLog = \App\Models\WhatsappDisconnectLog::latest('id')
            ->whereNotNull('last_synced_whatsapp_id')
            ->first();

        if ($pendingLog) {
            // Reconnect after a known disconnect — still handled by your existing job/flow
            $pendingLog->update(['reconnect_synced_at' => null]);
            \App\Jobs\ReconnectSyncJob::dispatch($pendingLog->id)->onQueue('default');
        } elseif (!$wasAlreadyConnected) {
            // Fresh QR scan — sync right now, inline, no queue.
            $this->runInitialSync();
        }
    } catch (\Throwable $e) {
        Log::error('markConnected post-connect sync error: ' . $e->getMessage());
    }
}
/**
 * Synchronous contacts + last-24h history sync, run right after a fresh
 * QR scan connects. Blocks this one request until done — intentional,
 * per requirement to avoid queue workers.
 */
private function runInitialSync(): void
{
    try {
        $service = app(\App\Services\WhatsAppSyncService::class);

        $result = $service->syncAll(24, function (string $msg) {
            Log::info('Initial WA sync progress: ' . $msg);
        });

        $this->dispatch(
            'toast',
            type: 'success',
            message: "Connected! Synced {$result['contactsCreated']} new / {$result['contactsUpdated']} updated contacts, "
                . "{$result['convCount']} chats, {$result['msgCount']} messages from the last 24h."
        );

        $this->bustAllInboxCachesForCurrentUser();
        \Illuminate\Support\Facades\Cache::increment('contacts_sync_version_' . Auth::id());
    } catch (\Throwable $e) {
        Log::error('runInitialSync failed: ' . $e->getMessage());
        $this->dispatch('toast', type: 'error', message: 'Connected, but initial sync failed: ' . $e->getMessage());
    }
}
    private function parseQrResponse($response): ?string
    {
        $ct   = $response->header('Content-Type') ?? '';
        $body = $response->body();

        if (str_contains($ct, 'image/')) {
            return 'data:image/png;base64,' . base64_encode($body);
        }
        if (substr($body, 0, 4) === "\x89PNG" || substr($body, 0, 2) === "\xff\xd8") {
            return 'data:image/png;base64,' . base64_encode($body);
        }

        if (str_contains($ct, 'json') || str_starts_with(ltrim($body), '{')) {
            $json   = $response->json() ?? [];

            $duration = $json['results']['qr_duration'] ?? $json['data']['qr_duration'] ?? $json['qr_duration'] ?? null;
            if ($duration && is_numeric($duration) && (int)$duration > 5) {
                $this->qrDuration = max(10, (int)$duration - 5);
            }

            $qrData = $json['results']['qr_link'] ?? $json['results']['qr_code'] ?? $json['results']['qr']
                ?? $json['data']['qr_link']    ?? $json['data']['qr_code']    ?? $json['data']['qr']
                ?? $json['qr_link']            ?? $json['qr_code']            ?? $json['qr']
                ?? null;

            if (!$qrData) return null;
            if (str_starts_with($qrData, 'data:image')) return $qrData;

            if (str_starts_with($qrData, 'http://') || str_starts_with($qrData, 'https://')) {
                $fetchUrl = $qrData;
                $configuredBase = $this->getGowaBaseUrl();
                $parsedConfig   = parse_url($configuredBase);
                $parsedQr       = parse_url($qrData);
                if ($parsedConfig && $parsedQr) {
                    $configHost = ($parsedConfig['scheme'] ?? 'http') . '://' . ($parsedConfig['host'] ?? '127.0.0.1')
                        . (isset($parsedConfig['port']) ? ':' . $parsedConfig['port'] : '');
                    $qrPath     = $parsedQr['path'] ?? '';
                    $fetchUrl   = $configHost . $qrPath;
                }
                $fetchUrl = preg_replace('#^http(s)?://localhost(:|/|$)#i', 'http$1://127.0.0.1$2', $fetchUrl);

                try {
                    $imgResp = $this->http()->timeout(15)->get($fetchUrl);
                    if ($imgResp->successful()) {
                        $imgBody = $imgResp->body();
                        if (substr($imgBody, 0, 4) === "\x89PNG" || substr($imgBody, 0, 2) === "\xff\xd8") {
                            return 'data:image/png;base64,' . base64_encode($imgBody);
                        }
                        $imgCt = $imgResp->header('Content-Type') ?? '';
                        if (str_contains($imgCt, 'image/')) {
                            return 'data:image/png;base64,' . base64_encode($imgBody);
                        }
                    }
                } catch (\Throwable $e) {}
                return $fetchUrl;
            }

            $decoded = base64_decode($qrData, true);
            if ($decoded && strlen($qrData) > 100
                && (substr($decoded, 0, 4) === "\x89PNG" || substr($decoded, 0, 2) === "\xff\xd8")) {
                return 'data:image/png;base64,' . $qrData;
            }

            $this->qrRawData = $qrData;
            return '__raw__';
        }

        $plain = trim($body);
        if (strlen($plain) > 10) {
            $this->qrRawData = $plain;
            return '__raw__';
        }

        return null;
    }

    public function disconnect(): void
    {
        $id    = $this->gowa_device_id;
        $base = $this->getGowaBaseUrl();
        $phone = $this->connectedPhone;

        $checkpoint       = WhatsappDisconnectLog::buildCheckpoint();
        $logoutHttpStatus = null;
        $deleteHttpStatus = null;

        if ($id) {
            try {
                $resp             = $this->http($id)->get("{$base}/app/logout?device_id={$id}");
                $logoutHttpStatus = (string) $resp->status();
            } catch (\Exception $e) {}

            try {
                $resp             = $this->http($id)->delete("{$base}/devices/{$id}");
                $deleteHttpStatus = (string) $resp->status();
            } catch (\Exception $e) {}
        }

        try {
            WhatsappDisconnectLog::create(array_merge($checkpoint, [
                'device_id'                 => $id,
                'connected_phone'           => $phone,
                'logout_http_status'        => $logoutHttpStatus,
                'delete_device_http_status' => $deleteHttpStatus,
                'disconnected_by'           => auth()->id(),
            ]));
        } catch (\Throwable $e) {}

        $lastPhone = Setting::getEncrypted('GOWA_CONNECTED_PHONE', '');
        if ($lastPhone && preg_match('/^\d{7,20}$/', $lastPhone)) {
            Setting::setEncrypted('GOWA_LAST_KNOWN_PHONE', $lastPhone);
        }
        Setting::setEncrypted('GOWA_DEVICE_ID', '');
        Setting::setEncrypted('GOWA_CONNECTION_STATUS', 'disconnected');
        Setting::setEncrypted('GOWA_CONNECTED_PHONE', '');
        Setting::setEncrypted('GOWA_DISPLAY_NAME', '');
        Setting::setEncrypted('GOWA_MY_AVATAR_URL', '');
        Setting::setEncrypted('GOWA_AVATAR_PHONE', '');

        \App\Models\WhatsAppDevice::where('slot_number', 1)->update([
            'status'         => 'disconnected',
            'phone_number'   => null,
            'display_name'   => null,
            'avatar_url'     => null,
            'last_active_at' => now(),
        ]);

        $remainingDevice = \App\Models\WhatsAppDevice::where('status', 'connected')
            ->whereNotNull('phone_number')
            ->where('slot_number', '!=', 1)
            ->orderBy('slot_number')
            ->first();

        if ($remainingDevice) {
            Setting::setEncrypted('GOWA_CONNECTION_STATUS', 'connected');
            Setting::setEncrypted('GOWA_CONNECTED_PHONE', $remainingDevice->phone_number);
            Setting::setEncrypted('GOWA_DISPLAY_NAME', $remainingDevice->display_name ?? '');
            Setting::setEncrypted('GOWA_MY_AVATAR_URL', $remainingDevice->avatar_url ?? '');
            Setting::setEncrypted('GOWA_AVATAR_PHONE', $remainingDevice->phone_number);
            Setting::setEncrypted('GOWA_DEVICE_ID', $remainingDevice->device_id ?? '');
            $this->gowa_device_id   = $remainingDevice->device_id ?? '';
            $this->connectionStatus = 'connected';
            $this->connectedPhone   = $remainingDevice->phone_number;
            $this->connectedAvatar  = $remainingDevice->avatar_url;
            $this->connectedName    = $remainingDevice->display_name;
            $this->dispatch('wa-connection-changed', status: 'connected');
        } else {
            Setting::setEncrypted('GOWA_DEVICE_ID', '');
            Setting::setEncrypted('GOWA_CONNECTION_STATUS', 'disconnected');
            Setting::setEncrypted('GOWA_CONNECTED_PHONE', '');
            Setting::setEncrypted('GOWA_DISPLAY_NAME', '');
            Setting::setEncrypted('GOWA_MY_AVATAR_URL', '');
            Setting::setEncrypted('GOWA_AVATAR_PHONE', '');
            $this->gowa_device_id   = '';
            $this->connectionStatus = 'disconnected';
            $this->connectedPhone   = null;
            $this->connectedAvatar  = null;
            $this->connectedName    = null;
            $this->dispatch('wa-disconnected');
            $this->dispatch('wa-connection-changed', status: 'disconnected');
        }

        $this->qrCodeImage      = null;
        $this->qrRawData        = null;
        $this->qrLoading        = false;
        $this->qrError          = null;
        $this->qrPending        = false;
        $this->pollAttempts     = 0;

        session()->forget('active_connected_phone');

        if (!$remainingDevice) {
            $this->dispatch('profile-updated', [
                'name'   => 'Not connected',
                'avatar' => '',
            ]);
        }
        $this->dispatch('inbox-refresh');
    }

    public function testConnection()
    {
        try {
            $base = $this->getGowaBaseUrl();
            $id       = $this->gowa_device_id;
            $phone    = preg_replace('/@.*$/', '', $id);
            $response = $this->http($id)->post("{$base}/send/message?device_id={$id}", [
                'phone'   => $phone,
                'message' => '✅ CRM WhatsApp test — GoWA Docker connected!',
            ]);
            if ($response->successful()) {
                $this->connectionStatus = 'connected';
                $this->dispatch('config-saved');
            } else {
                $this->qrError = 'Test failed HTTP ' . $response->status() . ': '
                    . ($response->json('message') ?? $response->body());
            }
        } catch (\Exception $e) {
            $this->qrError = 'Test error: ' . $e->getMessage();
        }
    }

    public string  $pairingPhone     = '';
    public ?string $pairingCode      = null;
    public string  $newPushName      = '';
    public ?array  $accountInfo      = null;
    public string  $checkPhone       = '';
    public ?string $checkPhoneResult = null;

    public function reconnect(): void
    {
        $this->qrError = null;
        try {
            $wa     = app(\App\Services\WhatsAppService::class);
            $result = $wa->reconnect();
            $code   = strtolower($result['code'] ?? '');

            if (str_contains($code, 'success') || str_contains($code, 'connect')) {
                $this->connectionStatus = 'connected';
                $this->dispatch('toast', type: 'success', message: 'Reconnected!');

                $pendingLog = WhatsappDisconnectLog::latest('id')
                    ->whereNotNull('last_synced_whatsapp_id')
                    ->first();
                $pendingLog?->update(['reconnect_synced_at' => null]);
                ReconnectSyncJob::dispatch($pendingLog?->id)->onQueue('default');
            } else {
                $this->qrError = 'Reconnect: ' . ($result['message'] ?? json_encode($result));
            }
        } catch (\Exception $e) {
            $this->qrError = 'Reconnect error: ' . $e->getMessage();
        }
    }

    public function loginWithCode(): void
    {
        $this->validate(['pairingPhone' => 'required|string|min:8|max:20']);
        $this->pairingCode = null;
        $this->qrError     = null;
        try {
            $wa     = app(\App\Services\WhatsAppService::class);
            $result = $wa->loginWithCode($this->pairingPhone);
            $code   = $result['results']['code'] ?? $result['result']['code'] ?? $result['code'] ?? null;
            if ($code) {
                $this->pairingCode = $code;
            } else {
                $this->qrError = 'No pairing code in response: ' . json_encode($result);
            }
        } catch (\Exception $e) {
            $this->qrError = 'Login-with-code error: ' . $e->getMessage();
        }
    }

    public function setPushName(): void
    {
        $this->validate(['newPushName' => 'required|string|min:1|max:100']);
        try {
            app(\App\Services\WhatsAppService::class)->setPushName($this->newPushName);
            $this->dispatch('toast', type: 'success', message: "Name changed to \"{$this->newPushName}\".");
            $this->newPushName = '';
        } catch (\Exception $e) {
            $this->dispatch('toast', type: 'error', message: 'Failed: ' . $e->getMessage());
        }
    }

    public function loadAccountInfo(): void
    {
        try {
            $wa    = app(\App\Services\WhatsAppService::class);
            $phone = preg_replace('/@.*$/', '', $this->gowa_device_id);
            $info  = $wa->getUserInfo($phone);
            $av    = $wa->getUserAvatar($phone);
            $biz   = $wa->getBusinessProfile($phone);
            $cts   = $wa->getMyContacts();
            $this->accountInfo = [
                'name'              => $info['results']['name']         ?? $info['name']   ?? null,
                'status'            => $info['results']['status']       ?? $info['status'] ?? null,
                'avatar_url'        => $av['results']['url']            ?? $av['url']      ?? null,
                'business_name'     => $biz['results']['name']          ?? null,
                'business_category' => $biz['results']['category']      ?? null,
                'business_desc'     => $biz['results']['description']   ?? null,
                'contact_count'     => count($cts['results'] ?? $cts['data'] ?? []),
            ];
        } catch (\Exception $e) {
            $this->dispatch('toast', type: 'error', message: 'Cannot load account info: ' . $e->getMessage());
        }
    }

    public function checkUserOnWa(): void
    {
        $this->validate(['checkPhone' => 'required|string|min:7|max:20']);
        $this->checkPhoneResult = null;
        try {
            $result = app(\App\Services\WhatsAppService::class)->checkUserOnWhatsApp($this->checkPhone);
            $exists = $result['results'][0]['is_registered'] ?? $result['results'][0]['exists'] ?? $result['exists'] ?? false;
            $this->checkPhoneResult = $exists ? "✅ {$this->checkPhone} is on WhatsApp." : "❌ {$this->checkPhone} is NOT on WhatsApp.";
        } catch (\Exception $e) {
            $this->checkPhoneResult = '⚠️ Check failed: ' . $e->getMessage();
        }
    }

    public function debugGoWA(): void
    {
        $base = $this->getGowaBaseUrl();
        $id   = $this->gowa_device_id;

        $devResp   = $this->http($id)->get("{$base}/app/devices?device_id={$id}");
        $loginResp = $this->http($id)->get("{$base}/app/login?device_id={$id}");

        $this->debugInfo = implode("\n", [
            "=== /app/devices (HTTP {$devResp->status()}) ===",
            substr($devResp->body(), 0, 600),
            "",
            "=== /app/login (HTTP {$loginResp->status()}) ===",
            substr($loginResp->body(), 0, 300),
        ]);
    }

    public function render()
    {
        return view('livewire.settings', array_merge(get_object_vars($this), [
            'canAddSlot'      => $this->canAddDeviceSlot(),
            'unconnectedSlot' => $this->getFirstUnconnectedSlot(),
        ]))->layout('layouts.whatsapp');
    }
}