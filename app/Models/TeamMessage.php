<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class TeamMessage extends Model
{
    protected $fillable = [
        'user_id',
        'recipient_id',
        'body',
        'media_path',
        'media_type',
        'media_name',
        'media_size',
        'read_at',
    ];

    protected $casts = [
        'read_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function getMediaUrl(): ?string
    {
        if (!$this->media_path) {
            return null;
        }

        if (str_starts_with($this->media_path, 'http://') || str_starts_with($this->media_path, 'https://')) {
            return $this->media_path;
        }

        return Storage::disk('public')->url($this->media_path);
    }

    public function getFormattedSize(): string
    {
        if (!$this->media_size) {
            return '';
        }

        $bytes = $this->media_size;
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = 0;
        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }

        return round($bytes, 1) . ' ' . $units[$i];
    }
}
