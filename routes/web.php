<?php

use Illuminate\Support\Facades\Route;
use App\Livewire\Inbox;
use App\Livewire\Dashboard;
use App\Livewire\Settings;
use App\Livewire\Reports;
use App\Livewire\TemplateManager;
use App\Livewire\TeamManagement;
use App\Livewire\GroupManager;
use App\Livewire\ProfileManager;
use App\Http\Controllers\LegalController;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use App\Http\Controllers\MediaShareController;
use Livewire\Volt\Volt;

// ── Connectivity ping (used by offline-detection poller in toast.js) ──
Route::match(['GET', 'HEAD'], '/ping', fn() => response('', 200))
    ->withoutMiddleware([\App\Http\Middleware\VerifyCsrfToken::class]);

Route::get('/privacy-policy', [LegalController::class, 'privacy'])
    ->name('privacy-policy')
    ->withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, ValidateCsrfToken::class]);

Route::get('/terms-of-service', [LegalController::class, 'terms'])
    ->name('terms-of-service')
    ->withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, ValidateCsrfToken::class]);
Route::post('/messages/{message}/download-media', [\App\Http\Controllers\WebhookController::class, 'downloadPendingMedia'])
    ->middleware(['auth', 'verified'])
    ->name('messages.download-media');

Volt::route('/', 'pages.auth.login')
    ->middleware('guest')
    ->name('login');

Route::get('/login', fn() => redirect('/'))->middleware('guest');

Route::get('/chat/export/download', [\App\Http\Controllers\ChatExportController::class, 'download'])
    ->middleware(['auth', 'signed'])
    ->name('chat.export.download');

// Large exports (background job): download from storage once job completes.
Route::get('/chat/export/job-download', [\App\Http\Controllers\ChatExportController::class, 'jobDownload'])
    ->middleware(['auth', 'signed'])
    ->name('chat.export.job-download');


Route::get('dashboard', Dashboard::class)
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::get('chat', Inbox::class)
    ->middleware(['auth', 'verified'])
    ->name('chat');

Route::get('team-discussion', \App\Livewire\TeamDiscussion::class)
    ->middleware(['auth', 'verified'])
    ->name('team.discussion');

Route::post('/upload-attachment', [App\Http\Controllers\AttachmentUploadController::class, 'store'])
    ->middleware(['web', 'auth'])
    ->name('upload.attachment');

// Lightweight endpoint to stream WhatsApp contacts cached by getWhatsAppContacts().
// Returns the pre-processed array stored in the session — bypassing Livewire's
// response-size limits for large payloads (1000+ contacts).
Route::get('/wa/contacts', function () {
    $contacts = \App\Models\Contact::query()
        ->whereNotNull('phone')
        ->whereNotNull('name')
        ->where('name', '!=', '')
        ->orderBy('name')
        ->limit(1000)
        ->get(['id', 'name', 'phone'])
        ->toArray();

    \Illuminate\Support\Facades\Log::info('wa.contacts endpoint hit', ['count' => count($contacts)]);

    return response()->json(['contacts' => $contacts]);
})->middleware(['auth', 'verified'])->name('wa.contacts');
Route::get('/media/stream/{messageId}', [MediaShareController::class, 'stream'])
     ->middleware(['auth', 'verified'])
     ->name('media.stream');

Route::get('/media/audio/mp3/{messageId}', [MediaShareController::class, 'downloadMp3'])
     ->middleware(['auth', 'verified'])
     ->name('media.audio.mp3');

Route::get('/media/thumbnail/{messageId}', [MediaShareController::class, 'thumbnail'])
     ->middleware(['auth', 'verified'])
     ->name('media.thumbnail');

Route::get('/media/share/{id}/download', [MediaShareController::class, 'download'])
     ->middleware(['auth', 'verified'])
     ->name('media.share.download');

Route::get('/media/download-audio-mp3', [MediaShareController::class, 'downloadAudioMp3'])
     ->middleware(['auth', 'verified'])
     ->name('media.download-audio-mp3');

Route::get('/api/url-preview', [\App\Http\Controllers\UrlPreviewController::class, 'preview'])
     ->middleware(['auth', 'verified'])
     ->name('api.url-preview');

// ─── AI Assistant & Smart Suggestions ─────────────────────────────────────────
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/api/ai/autocomplete', [\App\Http\Controllers\AiChatController::class, 'autocomplete'])->name('api.ai.autocomplete');
    Route::get('/api/ai/smart-replies', [\App\Http\Controllers\AiChatController::class, 'smartReplies'])->name('api.ai.smart-replies');
    Route::post('/api/ai/generate', [\App\Http\Controllers\AiChatController::class, 'generate'])->name('api.ai.generate');
});
// ─── WhatsApp Template Management ────────────────────────────────────────────
// Admin/Super Admin: full CRUD + submit + sync
// Team members: view approved templates + use in chat
Route::get('templates', TemplateManager::class)
    ->middleware(['auth', 'verified'])
    ->name('templates');

Route::get('settings', Settings::class)
    ->middleware(['auth', 'verified', 'role:Super Admin'])
    ->name('settings');

Route::get('groups', GroupManager::class)
    ->middleware(['auth', 'verified', 'role:Super Admin'])
    ->name('groups');

Route::get('status', \App\Livewire\WhatsAppStatus::class)
    ->middleware(['auth', 'verified'])
    ->name('status');

Route::get('team-management', TeamManagement::class)
    ->middleware(['auth', 'verified', 'role:Super Admin'])
    ->name('team-management');

Route::get('profile-management', ProfileManager::class)
    ->middleware(['auth', 'verified', 'role:Super Admin'])
    ->name('profile-management');


Route::get('reports', Reports::class)
    ->middleware(['auth', 'verified', 'role:Super Admin'])
    ->name('reports');

Route::get('tickets', \App\Livewire\TicketManager::class)
    ->middleware(['auth', 'verified'])
    ->name('tickets');

Route::get('tasks', \App\Livewire\TaskManager::class)
    ->middleware(['auth', 'verified'])
    ->name('tasks');

Route::get('media', [\App\Http\Controllers\MediaPageController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('media.index');

Route::get('media/fetch', [\App\Http\Controllers\MediaPageController::class, 'fetch'])
    ->middleware(['auth', 'verified'])
    ->name('media.fetch');

Route::get('media/contacts', [\App\Http\Controllers\MediaPageController::class, 'contacts'])
    ->middleware(['auth', 'verified'])
    ->name('media.contacts');

Route::get('media/connection-status', [\App\Http\Controllers\MediaPageController::class, 'connectionStatus'])
    ->middleware(['auth', 'verified'])
    ->name('media.connection-status');

Route::post('media/delete-from-storage', [\App\Http\Controllers\MediaPageController::class, 'deleteFromStorage'])
    ->middleware(['auth', 'verified'])
    ->name('media.delete-from-storage');

Route::view('profile', 'profile')
    ->middleware(['auth'])
    ->name('profile');

Route::post('logout', function (\Illuminate\Http\Request $request, \App\Livewire\Actions\Logout $logout) {
    $logout();
    return redirect('/');
})->middleware('auth')->name('logout');

if (app()->environment('local', 'staging')) {
    Route::get('/dev/token', function () {
        /** @var \App\Models\User $user */
        $user  = \App\Models\User::first();
        $token = $user->createToken('staging-dev-token')->plainTextToken;
        return response()->json([
            'note'  => 'STAGING ONLY — Delete this route before production',
            'user'  => $user->email,
            'token' => $token,
            'usage' => 'curl -H "Authorization: Bearer ' . $token . '" /api/chats',
        ]);
    })->middleware('auth')->name('dev.token');

    Route::get('/dev/utf8-fix', function () {
        $templates = \App\Models\WhatsappTemplate::withTrashed()->get();
        $results = [];

        foreach ($templates as $t) {
            $fixedFields = [];
            $isDirty = false;
            foreach (['name', 'display_name', 'category', 'language', 'status', 'meta_template_id', 'quality_score', 'header', 'body', 'body_examples', 'footer', 'buttons', 'rejection_reason'] as $field) {
                $val = $t->getRawOriginal($field);
                if ($val !== null) {
                    if (!mb_check_encoding($val, 'UTF-8')) {
                        $sanitized = mb_convert_encoding($val, 'UTF-8', 'UTF-8');
                        
                        // If it's a casted json attribute, decode it after sanitizing the raw JSON string
                        if (in_array($field, ['header', 'body_examples', 'buttons'])) {
                            $decoded = json_decode($sanitized, true);
                            if (json_last_error() === JSON_ERROR_NONE) {
                                $t->$field = $decoded;
                            } else {
                                $t->$field = [];
                            }
                        } else {
                            $t->$field = $sanitized;
                        }
                        
                        $fixedFields[$field] = [
                            'before_hex' => bin2hex($val),
                            'after' => $t->$field,
                        ];
                        $isDirty = true;
                    }
                }
            }

            if ($isDirty) {
                $t->save();
                $results[] = [
                    'id' => $t->id,
                    'name' => $t->name,
                    'fixed_fields' => $fixedFields,
                ];
            }
        }

        return response()->json([
            'status' => 'success',
            'fixed_templates_count' => count($results),
            'fixed_templates' => $results,
            'total_templates_checked' => count($templates),
        ]);
    })->name('dev.utf8-fix');

    Route::post('/dev/webhook-test', function (\Illuminate\Http\Request $request) {
        $phone = $request->input('phone', '919999999999');
        $name  = $request->input('name', 'Test User');
        $body  = $request->input('body', 'Hello! This is a test message.');
        $waId  = 'wamid.test_' . time() . '_' . rand(1000, 9999);

        $fakePayload = [
            'entry' => [[
                'changes' => [[
                    'value' => [
                        'contacts' => [['wa_id' => $phone, 'profile' => ['name' => $name]]],
                        'messages' => [[
                            'id'        => $waId,
                            'from'      => $phone,
                            'type'      => 'text',
                            'timestamp' => time(),
                            'text'      => ['body' => $body],
                        ]],
                    ],
                ]],
            ]],
        ];

        $controller  = new \App\Http\Controllers\WebhookController();
        $fakeRequest = \Illuminate\Http\Request::create('/api/webhook', 'POST', $fakePayload);
        $response    = $controller->handle($fakeRequest);

        return response()->json([
            'note'   => 'STAGING ONLY — Simulated inbound message',
            'phone'  => $phone,
            'name'   => $name,
            'body'   => $body,
            'wa_id'  => $waId,
            'result' => $response->getContent(),
        ]);
    })->name('dev.webhook-test');
}

require __DIR__.'/auth.php';Route::get('/php-limits', function () { return ['upload_max_filesize' => ini_get('upload_max_filesize'), 'post_max_size' => ini_get('post_max_size')]; });
