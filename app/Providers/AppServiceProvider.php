<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
    	ini_set('upload_max_filesize', '100M');
    	ini_set('post_max_size', '110M');
    	ini_set('memory_limit', '256M');

        try {
            $sysTz = \App\Helpers\TimezoneHelper::getSystemTimezone();
            if ($sysTz) {
                config(['app.timezone' => $sysTz]);
                date_default_timezone_set($sysTz);
            }
        } catch (\Throwable $e) {}
        \Illuminate\Support\Facades\Blade::directive('wamd', function ($expression) {
        return "<?php echo \App\Helpers\WhatsAppFormatter::toHtml($expression); ?>";
    });
		\Illuminate\Support\Facades\DB::listen(function ($query) {
    if ($query->time > 200) {
        \Illuminate\Support\Facades\Log::channel('webhook')->warning('SLOW QUERY', [
            'sql'  => $query->sql,
            'time' => $query->time,
        ]);
    }
});
        // ── Livewire 3 ComponentHook: sanitize public properties pre-JSON ─
        \Livewire\Livewire::componentHook(\App\Livewire\Hooks\Utf8SanitizationHook::class);

        // Stamp session auth issue time, password hash, and device metadata on login.
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Login::class, function (\Illuminate\Auth\Events\Login $event) {
            if ($event->guard === 'web' && $event->user) {
                $nowTs = time();
                session()->put('auth_session_issued_at', microtime(true));
                session()->put('auth_password_hash', (string) $event->user->getAuthPassword());
                session()->put('auth_session_meta', [
                    'ip'               => (string) request()->ip(),
                    'user_agent'       => (string) request()->userAgent(),
                    'logged_in_at'     => $nowTs,
                    'last_activity_at' => $nowTs,
                ]);
            }
        });
    }
}
