<?php

namespace App\Livewire;

use App\Services\SendRateLimiter;
use Livewire\Component;
use Livewire\Attributes\On;

/**
 * SendRateCounter
 *
 * WhatsApp Anti-Ban Speedometer shown next to the inbox search bar.
 * Displays "current/limit" outbound WhatsApp messages sent in the current
 * rolling 60-second window across all team members combined.
 *
 * Polled frequently via Cache::get() (zero DB queries) and updated on real-time events.
 */
class SendRateCounter extends Component
{
    public int $count = 0;
    public int $limit = 20;
    public int $secondsUntilReset = 60;

    public function mount(): void
    {
        $this->refresh();
    }

    #[On('message-sent')]
    #[On('inbox-refresh')]
    public function refresh(): void
    {
        $limiter                 = new SendRateLimiter();
        $this->count             = $limiter->currentCount();
        $this->limit             = $limiter->limit();
        $this->secondsUntilReset = $limiter->secondsUntilReset();
    }

    public function render()
    {
        return view('livewire.send-rate-counter');
    }
}
