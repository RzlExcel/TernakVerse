<?php

use App\Http\Controllers\Api\ChatbotApiController;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes — TERNAKVERSE
|--------------------------------------------------------------------------
*/

Route::get('/', function () {
    return response()->json([
        'system' => 'TERNAKVERSE API (Kabupaten Banyumas)',
        'version' => '1.0.0',
        'status' => 'operational',
        'srid' => 'EPSG:4326',
        'timestamp' => now()->toIso8601String(),
    ]);
});

Route::prefix('v1/chatbot')
    ->middleware([
        EncryptCookies::class,
        AddQueuedCookiesToResponse::class,
        StartSession::class,
    ])
    ->group(function () {
        Route::post('/chat', [ChatbotApiController::class, 'chat']);
        Route::post('/feedback', [ChatbotApiController::class, 'feedback']);
        Route::get('/history/{conversationId}', [ChatbotApiController::class, 'history']);
    });
