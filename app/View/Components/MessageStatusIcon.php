<?php 
// app/View/Components/MessageStatusIcon.php

namespace App\View\Components;

use App\Models\Message;
use Illuminate\View\Component;

class MessageStatusIcon extends Component
{
    public function __construct(
        public Message $message,
        public bool $showLabel = false
    ) {}

    public function render()
    {
        return view('components.message-status-icon');
    }

    public function getStatusClass(): string
    {
        return match ($this->message->status) {
            'sent' => 'text-gray-400',
            'delivered' => 'text-gray-500',
            'read' => 'text-blue-500',
            'failed' => 'text-red-500',
            default => 'text-gray-300',
        };
    }

    public function getStatusIcon(): string
    {
        return match ($this->message->status) {
            'sent' => '✓',
            'delivered' => '✓✓',
            'read' => '✓✓',
            'failed' => '✗',
            default => '⏳',
        };
    }
}