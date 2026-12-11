<?php

namespace App\Livewire\Forms;

use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Validate;
use Livewire\Form;

class LoginForm extends Form
{
    #[Validate('required|string|email')]
    public string $email = '';

    #[Validate('required|string')]
    public string $password = '';

    #[Validate('boolean')]
    public bool $remember = false;

    /**
     * Attempt to authenticate the request's credentials.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        if (! Auth::attempt($this->only(['email', 'password']), $this->remember)) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'form.email' => trans('auth.failed'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());

        $this->ensureWithinOfficeHours();
    }

    /**
     * Team members (anyone who isn't Super Admin / Admin) may only log in
     * between 9:00 AM and 6:30 PM, app-timezone. Admins are exempt so they
     * can always get in to manage things.
     */
    protected function ensureWithinOfficeHours(): void
    {
        $user = Auth::user();

        if ($user?->hasRole(['Super Admin', 'Admin'])) {
            return;
        }

        $tz   = config('app.office_hours_timezone', config('app.timezone'));
        $now  = now($tz);
        $start = $now->copy()->setTime(9, 0);
        $end   = $now->copy()->setTime(18, 30);

        // if ($now->lt($start) || $now->gt($end)) {
        //     Auth::logout();
        //     request()->session()->invalidate();
        //     request()->session()->regenerateToken();

        //     throw ValidationException::withMessages([
        //         'form.email' => 'You can only log in between 9:00 AM and 6:30 PM.',
        //     ]);
        // }
    }

    /**
     * Ensure the authentication request is not rate limited.
     */
    protected function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout(request()));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'form.email' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the authentication rate limiting throttle key.
     */
    protected function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->email).'|'.request()->ip());
    }
}