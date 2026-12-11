<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use App\Models\Message;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
         Message::where('type', 'document')
            ->whereNotNull('media_url')
            ->get()
            ->each(function (Message $message) {
                $meta = $message->meta_json ?? [];
 
                $changed = false;
 
                // Compute file_size from disk if missing
                if (empty($meta['file_size']) && $message->media_url) {
                    try {
                        $path = $message->media_url;
                        // Strip leading 'storage/' if present (legacy)
                        $path = ltrim(str_replace('storage/', '', $path), '/');
                        if (Storage::disk('public')->exists($path)) {
                            $meta['file_size'] = Storage::disk('public')->size($path);
                            $changed = true;
                        }
                    } catch (\Exception $e) {
                        // Non-fatal; leave file_size null
                    }
                }
 
                // Derive filename from body if missing
                if (empty($meta['filename']) && !empty($message->body)) {
                    $meta['filename'] = $message->body;
                    $changed = true;
                }
 
                if ($changed) {
                    $message->update(['meta_json' => $meta]);
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        //
    }
};
