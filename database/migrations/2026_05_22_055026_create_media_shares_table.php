<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * media_shares
 * ─────────────────────────────────────────────────────────────────────────────
 * Central registry for every media file shared inside the CRM.
 *
 * Design decisions:
 *  - Stores the file once (deduplication via sha256_hash) — forwarding a file
 *    to another conversation adds a new share row pointing to the same disk path.
 *  - `shared_from_message_id` tracks origin for forwarded media.
 *  - `expires_at` supports optional auto-expiry (null = never expires).
 *  - `download_count` / `last_downloaded_at` power the audit log / history view.
 *  - Fully indexed for the query patterns used by the UI:
 *      • All shares in a conversation  (conversation_id)
 *      • All shares by a sender        (sender_id)
 *      • Dedup lookup                  (sha256_hash)
 *      • Expiry sweep (cron job)       (expires_at)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_shares', function (Blueprint $table) {
            $table->id();

            // ── Ownership ──────────────────────────────────────────────
            $table->bigInteger('conversation_id');

            $table->bigInteger('sender_id')
                  ->comment('CRM user who uploaded / forwarded this media');

            // ── File metadata ─────────────────────────────────────────
            /**
             * Path relative to storage/app/public, e.g. "shared-media/2026/05/abc.mp4".
             * NULL when the share is a forward pointing to an existing message's media
             * (the original file is referenced via original_media_url instead).
             */
            $table->string('storage_path')->nullable();

            $table->string('original_filename', 512);
            $table->string('mime_type', 128);
            $table->unsignedBigInteger('file_size')->comment('bytes');

            /**
             * SHA-256 of the file contents.
             * Used for deduplication: if the same binary file is uploaded twice
             * we store it once on disk and point both rows at the same path.
             */
            $table->char('sha256_hash', 64)->nullable()->index();

            /**
             * Public URL for media that was forwarded from a WhatsApp inbound
             * message and already lives on disk (media_url from messages table).
             * Exactly one of (storage_path, original_media_url) will be non-null.
             */
            $table->string('original_media_url', 1024)->nullable();

            // ── Media type classification ─────────────────────────────
            $table->enum('media_type', ['image', 'video', 'audio', 'document'])
                  ->index();

            // ── Linked message (created on share / after forwarding) ──
            $table->bigInteger('message_id')
                  ->nullable()
                  ->comment('Message created in the conversation when this share was posted')
                  ->nullOnDelete();

            // ── Forwarding chain ─────────────────────────────────────
            $table->bigInteger('shared_from_message_id')
                  ->nullable()
                  ->comment('Original message this was forwarded from (null = direct upload)')
                  ->nullOnDelete();

            // ── Delivery status ───────────────────────────────────────
            // Mirrors WhatsApp statuses so the UI can show consistent ticks.
            $table->enum('status', ['uploading', 'sent', 'delivered', 'read', 'failed'])
                  ->default('uploading')
                  ->index();

            $table->string('status_error', 512)->nullable()
                  ->comment('Error detail when status = failed');

            // ── Access & expiry ───────────────────────────────────────
            $table->timestamp('expires_at')->nullable()->index()
                  ->comment('Auto-delete / revoke access after this timestamp; null = permanent');

            $table->boolean('is_deleted')->default(false)->index()
                  ->comment('Soft-delete flag — keeps the audit row but removes file access');

            // ── Audit / history ───────────────────────────────────────
            $table->unsignedInteger('download_count')->default(0);
            $table->timestamp('last_downloaded_at')->nullable();

            $table->timestamps();

            // ── Composite indexes for the most common queries ─────────
            $table->index(['conversation_id', 'media_type']);
            $table->index(['conversation_id', 'created_at']);
            $table->index(['sender_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_shares');
    }
};