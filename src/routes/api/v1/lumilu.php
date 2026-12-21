<?php

use App\Http\Controllers\api\v1\Lumilu\AuthController;
use App\Http\Controllers\api\v1\Lumilu\AvatarController;
use App\Http\Middleware\LumiluSession;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/lumilu')->middleware('throttle:120,1,lumilu:')->group(function () {
    Route::get('health', fn () => response()->json(['status' => 'ok', 'version' => '0.1.0', 'storiesPlayable' => false, 'subscriptionsEnabled' => false]));
    Route::post('session', [AvatarController::class, 'session']);
    Route::post('auth/{action}', AuthController::class)->where('action', 'register|login|refresh|verify|resend|forgot|reset');
    Route::middleware(LumiluSession::class)->group(function () {
        Route::post('avatars', [AvatarController::class, 'store']);
        Route::get('avatars/latest', [AvatarController::class, 'latest']);
        Route::get('avatars/{id}', [AvatarController::class, 'show'])->whereUuid('id');
        Route::get('profile', [AvatarController::class, 'profile']);
        Route::put('profile', [AvatarController::class, 'update']);
    });
    Route::middleware(LumiluSession::class.':family')->group(function () {
        Route::post('claim', [AvatarController::class, 'claim']);
        Route::post('logout', [AvatarController::class, 'logout']);
        Route::delete('account', [AvatarController::class, 'delete']);
    });
});
