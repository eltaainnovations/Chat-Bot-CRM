<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\WebhookController;
use App\Http\Controllers\ChatApiController;
use App\Http\Controllers\MediaShareController;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// ── Meta Webhook Routes (no auth — Meta calls these) ──────────────────────
Route::get('/webhook',  [WebhookController::class, 'verify']);
Route::post('/webhook', [WebhookController::class, 'handle']);

// ── Chat API (requires auth via Sanctum) ─────────────────────────────────
Route::middleware('auth:sanctum')->group(function () {

    // GET  /api/chats  — list conversations visible to the authenticated user
    Route::get('/chats', [ChatApiController::class, 'index']);

    // GET  /api/chats/{id}/messages
    // middleware 'conversation.access' checks DB-level visibility before serving messages
    Route::get('/chats/{id}/messages', [ChatApiController::class, 'messages'])
         ->middleware('conversation.access');

    // POST /api/messages/send — send a message (access checked inside controller)
    Route::post('/messages/send', [ChatApiController::class, 'send']);
	Route::patch('/messages/{id}', [ChatApiController::class, 'update']);

    // PATCH /api/chats/{id}/assign — Super Admin: reassign + set visibility mode
    Route::patch('/chats/{id}/assign', [ChatApiController::class, 'assign']);

	Route::get('/conversations/{id}/media', [MediaShareController::class, 'index'])
     ->middleware('conversation.access');

	Route::delete('/media-shares/{id}', [MediaShareController::class, 'destroy']);

});