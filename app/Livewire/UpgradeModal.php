<?php

namespace App\Livewire;

use Livewire\Component;
use Livewire\Attributes\On;
use App\Services\TrialService;
use App\Models\Setting;
use Illuminate\Support\Facades\Auth;

class UpgradeModal extends Component
{
    public bool $isOpen = false;
    public string $selectedPlan = 'pro';
    public string $billingCycle = 'monthly';

    public function mount(): void
    {
        // Auto-open if flash session indicates trial expired and on settings
        if (session('trial_expired')) {
            $this->isOpen = true;
        }
    }

    #[On('open-upgrade-modal')]
    public function openModal(): void
    {
        $this->isOpen = true;
    }

    public function closeModal(): void
    {
        $this->isOpen = false;
    }

    public function selectPlan(string $plan): void
    {
        $this->selectedPlan = in_array($plan, ['starter', 'pro', 'enterprise']) ? $plan : 'pro';
    }

    public function setBillingCycle(string $cycle): void
    {
        $this->billingCycle = in_array($cycle, ['monthly', 'annual']) ? $cycle : 'monthly';
    }

    public function confirmUpgrade(?string $plan = null): void
    {
        if ($plan && in_array($plan, ['starter', 'pro', 'enterprise'])) {
            $this->selectedPlan = $plan;
        }

        TrialService::upgradePlan();
        $this->isOpen = false;

        $planName = match ($this->selectedPlan) {
            'starter'    => 'Starter',
            'enterprise' => 'Enterprise',
            default      => 'Professional',
        };

        $this->dispatch('toast', type: 'success', message: "🎉 Congratulations! Your account has been upgraded to the {$planName} Plan with lifetime unlimited access.");
        
        $targetRoute = Auth::user()?->hasRole('Super Admin') ? route('settings') : route('dashboard');
        $this->redirect($targetRoute);
    }

    public function resetTrialForTesting(): void
    {
        TrialService::resetTrial(14);
        $this->isOpen = false;

        $this->dispatch('toast', type: 'info', message: '14-Day Free Trial has been reset successfully to today for testing.');
        
        $targetRoute = Auth::user()?->hasRole('Super Admin') ? route('settings') : route('dashboard');
        $this->redirect($targetRoute);
    }

    public function expireTrialForTesting(): void
    {
        TrialService::expireTrialForTesting();
        $this->isOpen = false;

        $this->dispatch('toast', type: 'warning', message: 'Trial has been set to EXPIRED (15 days elapsed) for testing. CRM features are now locked.');
        
        $targetRoute = Auth::user()?->hasRole('Super Admin') ? route('settings') : route('dashboard');
        $this->redirect($targetRoute);
    }

    public function render()
    {
        $user = Auth::user();
        $isExpired = TrialService::isExpired($user);
        $daysRemaining = TrialService::getDaysRemaining($user);
        $regDate = TrialService::getRegistrationDate($user);
        $isUpgraded = Setting::getEncrypted('IS_PLAN_UPGRADED') === 'true';

        return view('livewire.upgrade-modal', [
            'isExpired'     => $isExpired,
            'daysRemaining' => $daysRemaining,
            'regDate'       => $regDate,
            'isUpgraded'    => $isUpgraded,
            'trialDays'     => TrialService::getTrialDays(),
        ]);
    }
}
