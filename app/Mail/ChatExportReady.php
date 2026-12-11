<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * ChatExportReady
 *
 * Sent to the user when their large chat export (queued via ExportChatJob) is ready.
 * Includes a 24-hour signed download link.
 *
 * Usage:
 *   Mail::to($user->email)->send(new ChatExportReady($user, $url, $filename));
 */
class ChatExportReady extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly User   $user,
        public readonly string $downloadUrl,
        public readonly string $filename,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your Chat Export is Ready');
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.chat-export-ready',
            with: [
                'user'        => $this->user,
                'downloadUrl' => $this->downloadUrl,
                'filename'    => $this->filename,
            ]
        );
    }
}
