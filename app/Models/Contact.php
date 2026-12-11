<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Contact extends Model
{
    use \App\Traits\SanitizesUtf8;

    protected $fillable = ['phone', 'name', 'tags', 'avatar_url', 'avatar_fetched_at'];

    protected $casts = [
        'tags'               => 'array',
        'avatar_fetched_at'  => 'datetime',
    ];

    /**
     * Sanitize contact name — customer-supplied data, may contain bad UTF-8.
     */
    public function getNameAttribute(?string $value): ?string
    {
        if ($value !== null && strcasecmp(trim($value), 'Our WhatsApp') === 0) {
            return null;
        }
        return $value !== null ? \App\Models\WhatsappTemplate::sanitizeUtf8($value) : null;
    }

    /**
     * Sanitize phone — unlikely but safe to guard.
     */
    public function getPhoneAttribute(?string $value): ?string
    {
        return $value !== null ? \App\Models\WhatsappTemplate::sanitizeUtf8($value) : null;
    }

    /**
     * Format a raw phone number (e.g. 918128505330) with a leading '+' for display.
     */
    public static function formatPhone(?string $phone): ?string
    {
        if ($phone === null || $phone === '') {
            return $phone;
        }
        $trimmed = trim($phone);
        if (str_starts_with($trimmed, '+')) {
            return $trimmed;
        }
        if (preg_match('/^[0-9]{7,15}$/', $trimmed)) {
            return '+' . $trimmed;
        }
        return $trimmed;
    }

    /**
     * Formatted phone with '+' prefix for UI presentation.
     */
    public function getFormattedPhoneAttribute(): string
    {
        return self::formatPhone($this->phone) ?? '';
    }

    /**
     * Avatar URL accessor:
     *  1. Forces http:// → https:// to prevent mixed-content browser warnings.
     *  2. Returns null for expired WhatsApp CDN URLs (pps.whatsapp.net) so the
     *     UI falls back to the contact's initial instead of firing a 404 request.
     */
    public function getAvatarUrlAttribute(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        // If stored as local public storage path/url, format with root-relative path /storage/...
        if (str_contains($value, 'storage/')) {
            return '/' . ltrim(substr($value, strpos($value, 'storage/')), '/');
        }

        // Force HTTPS for external URLs only when on HTTPS and not localhost/127.0.0.1
        if (request()->isSecure() && !str_contains($value, 'localhost') && !str_contains($value, '127.0.0.1')) {
            return str_replace('http://', 'https://', $value);
        }

        return $value;
    }

    public function getMaskedPhoneAttribute()
    {
        $phone = $this->phone;
        if (empty($phone)) return $phone;

        if (auth()->check() && !auth()->user()->hasRole('Super Admin')) {
            if (\App\Models\Setting::getEncrypted('HIDE_NUMBERS_FROM_TEAMMATES') === 'true') {
                return '';
            }
        }
        return $phone;
    }

    public function getMaskedNameAttribute()
    {
        $name = $this->name;
        if (empty($name) || strcasecmp($name, 'Our WhatsApp') === 0) {
            $maskedPhone = $this->masked_phone;
            return empty($maskedPhone) ? 'Unknown' : $maskedPhone;
        }
        
        // If the name consists mostly of digits (e.g. an unsaved number)
        if (preg_match('/^[0-9\+\-\s]+$/', $name)) {
            if (auth()->check() && !auth()->user()->hasRole('Super Admin')) {
                if (\App\Models\Setting::getEncrypted('HIDE_NUMBERS_FROM_TEAMMATES') === 'true') {
                    return 'Unknown';
                }
            }
        }
        
        return $name;
    }

    public function conversations()
    {
        return $this->hasMany(Conversation::class);
    }
}