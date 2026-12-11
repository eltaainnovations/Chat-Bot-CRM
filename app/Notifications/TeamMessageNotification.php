<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class TeamMessageNotification extends Notification
{
    use Queueable;

    public $messageBody;
    public $senderName;
    public $type;
    
    public function __construct($senderName, $messageBody, $type = 'direct')
    {
        $this->senderName = $senderName;
        $this->messageBody = $messageBody;
        $this->type = $type; // 'direct' or 'mention'
    }

    public function via(object $notifiable): array
    {
        return ['broadcast'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'sender_name' => $this->senderName,
            'message' => $this->messageBody,
            'type' => $this->type,
        ];
    }
}
