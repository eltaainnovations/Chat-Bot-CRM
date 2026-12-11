<?php

use App\Livewire\Forms\LoginForm;
use Illuminate\Support\Facades\Session;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.guest')] #[Title('Sign In')] class extends Component
{
    public LoginForm $form;

    /**
     * Handle an incoming authentication request.
     */
    public function login(): void
    {
        $this->validate();

        $this->form->authenticate();

        Session::regenerate();

        $this->redirectIntended(default: route('dashboard', absolute: false), navigate: false);
    }
}; ?>

<div class="w-full" x-data="{ showPwd: false }">

    @if (Route::has('register'))
        <nav class="auth-mode-tabs" aria-label="Authentication mode">
            <a href="{{ route('login') }}" class="auth-mode-tab auth-mode-tab--active" aria-current="page">Sign In</a>
            <a href="{{ route('register') }}" class="auth-mode-tab">Create Account</a>
        </nav>
    @endif

    <div class="auth-card-header">
        <div class="auth-card-title-row">
            <div class="auth-card-badge" aria-hidden="true">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1"/></svg>
            </div>
            <h2 class="auth-heading">Welcome back</h2>
        </div>
        <p class="auth-subheading">Sign in to access your shared inbox, leads, and automations.</p>
    </div>

    {{-- Session Status --}}
    @if (session('status'))
        <div class="auth-status-alert" role="status">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            <div>{{ session('status') }}</div>
        </div>
    @endif

    <form wire:submit="login">

        {{-- Email Address --}}
        <div class="auth-group">
            <label for="email" class="auth-label">Email Address</label>
            <div class="auth-input-box">
                <div class="auth-icon" aria-hidden="true">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 12a4 4 0 10-8 0 4 4 0 008 0zm0 0v1.5a2.5 2.5 0 005 0V12a9 9 0 10-9 9m4.5-1.206a8.959 8.959 0 01-4.5 1.207"/></svg>
                </div>
                <input
                    wire:model="form.email"
                    id="email"
                    type="email"
                    name="email"
                    required
                    autofocus
                    autocomplete="username"
                    placeholder="you@company.com"
                    class="auth-field"
                />
            </div>
            <x-input-error :messages="$errors->get('form.email')" class="mt-1.5" />
        </div>

        {{-- Password --}}
        <div class="auth-group">
            <label for="password" class="auth-label">Password</label>
            <div class="auth-input-box">
                <div class="auth-icon" aria-hidden="true">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                </div>
                <input
                    wire:model="form.password"
                    id="password"
                    :type="showPwd ? 'text' : 'password'"
                    name="password"
                    required
                    autocomplete="current-password"
                    placeholder="Enter your password"
                    class="auth-field"
                    style="padding-right: 48px;"
                />
                <button
                    type="button"
                    class="auth-eye-toggle"
                    @click="showPwd = !showPwd"
                    :aria-pressed="showPwd.toString()"
                    aria-label="Toggle password visibility"
                >
                    <svg x-show="!showPwd" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                    <svg x-show="showPwd" x-cloak fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/></svg>
                </button>
            </div>
            <x-input-error :messages="$errors->get('form.password')" class="mt-1.5" />
        </div>

        {{-- Remember & Forgot Password --}}
        <div class="auth-meta-row">
            <label class="auth-remember-wrap">
                <input wire:model="form.remember" id="remember" type="checkbox" name="remember" class="auth-checkbox">
                <span class="auth-remember-text">Remember me</span>
            </label>
            @if (Route::has('password.request'))
                <a href="{{ route('password.request') }}" class="auth-link">Forgot password?</a>
            @endif
        </div>

        {{-- Submit Button --}}
        <button type="submit" class="auth-submit-btn" wire:loading.attr="disabled" wire:target="login">
            <span wire:loading.remove wire:target="login">Sign In to Workspace</span>
            <svg wire:loading.remove wire:target="login" class="auth-btn-arrow" style="width: 16px; height: 16px; flex-shrink: 0;" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>

            <svg wire:loading wire:target="login" class="spin-icon" style="width: 16px; height: 16px; flex-shrink: 0;" fill="none" viewBox="0 0 24 24" aria-hidden="true"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"/></svg>
            <span wire:loading wire:target="login">Signing in...</span>
        </button>

        {{-- Legal / TOS --}}
        <div class="auth-legal-text">
            By signing in, you agree to our
            <a href="{{ route('terms-of-service') }}">Terms of Service</a>
            and
            <a href="{{ route('privacy-policy') }}">Privacy Policy</a>.
        </div>

    </form>

</div>
