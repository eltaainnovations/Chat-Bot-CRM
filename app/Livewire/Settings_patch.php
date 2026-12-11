<?php
/**
 * PATCH for app/Livewire/Settings.php
 *
 * Replace the existing WA credential properties and mount/save logic
 * with GoWA equivalents. Everything else in Settings.php stays the same.
 *
 * ── FIND this block in Settings.php ──────────────────────────────────────
 *
 *   public $wa_phone_id;
 *   public $wa_account_id;
 *   public $wa_access_token;
 *   public $wa_verify_token;
 *
 *   public function mount() {
 *       $this->wa_phone_id     = Setting::getEncrypted('WA_PHONE_ID');
 *       $this->wa_account_id   = Setting::getEncrypted('WA_ACCOUNT_ID');
 *       $this->wa_access_token = Setting::getEncrypted('WA_ACCESS_TOKEN');
 *       $this->wa_verify_token = Setting::getEncrypted('WA_VERIFY_TOKEN');
 *   }
 *
 *   public function save() {
 *       Setting::setEncrypted('WA_PHONE_ID',     $this->wa_phone_id     ?? '');
 *       Setting::setEncrypted('WA_ACCOUNT_ID',   $this->wa_account_id   ?? '');
 *       Setting::setEncrypted('WA_ACCESS_TOKEN', $this->wa_access_token ?? '');
 *       Setting::setEncrypted('WA_VERIFY_TOKEN', $this->wa_verify_token ?? '');
 *   }
 *
 * ── REPLACE WITH ─────────────────────────────────────────────────────────
 */

// Properties
public $gowa_api_url;
public $gowa_user;
public $gowa_password;
public $gowa_device_id;

// In mount():
public function mount()
{
    $this->gowa_api_url   = Setting::getEncrypted('GOWA_API_URL')   ?: env('GOWA_API_URL',   'http://localhost:3001');
    $this->gowa_user      = Setting::getEncrypted('GOWA_USER')      ?: env('GOWA_USER',      'admin');
    $this->gowa_password  = Setting::getEncrypted('GOWA_PASSWORD')  ?: env('GOWA_PASSWORD',  '');
    $this->gowa_device_id = Setting::getEncrypted('GOWA_DEVICE_ID') ?: env('GOWA_DEVICE_ID', '');
}

// In save():
public function save()
{
    Setting::setEncrypted('GOWA_API_URL',   $this->gowa_api_url   ?? '');
    Setting::setEncrypted('GOWA_USER',      $this->gowa_user      ?? '');
    Setting::setEncrypted('GOWA_PASSWORD',  $this->gowa_password  ?? '');
    Setting::setEncrypted('GOWA_DEVICE_ID', $this->gowa_device_id ?? '');
    $this->dispatch('saved');
}

// testApiConnection() — replace the existing one:
public function testApiConnection(\App\Services\WhatsAppService $waService)
{
    $result = $waService->checkConnection();
    $this->connectionStatus = $result['success']
        ? '✅ Connected to GoWA! Device: ' . ($this->gowa_device_id ?: 'None set')
        : '❌ Failed: ' . ($result['message'] ?? 'Could not reach GoWA container');
}

/**
 * ── BLADE VIEW PATCH ─────────────────────────────────────────────────────
 * In your settings Blade view, replace the Meta credential form fields with:
 *
 * <div>
 *     <label>GoWA API URL</label>
 *     <input type="text" wire:model="gowa_api_url" placeholder="http://localhost:3000" />
 *     <p class="hint">URL where your Docker container is running</p>
 * </div>
 *
 * <div>
 *     <label>GoWA Username</label>
 *     <input type="text" wire:model="gowa_user" placeholder="admin" />
 * </div>
 *
 * <div>
 *     <label>GoWA Password</label>
 *     <input type="password" wire:model="gowa_password" />
 *     <p class="hint">Set via APP_BASIC_AUTH in docker-compose.yml</p>
 * </div>
 *
 * <div>
 *     <label>Device ID (WhatsApp JID)</label>
 *     <input type="text" wire:model="gowa_device_id" placeholder="917624037438@s.whatsapp.net" />
 *     <p class="hint">Your WhatsApp number JID — visible in Docker logs on first connect</p>
 * </div>
 *
 * <button wire:click="testApiConnection">Test Connection</button>
 */
