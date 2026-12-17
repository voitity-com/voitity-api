<?php

use App\Http\Controllers\api\v1\MySalmo\AccountController;
use App\Http\Controllers\api\v1\MySalmo\FavoritesController;
use App\Http\Controllers\api\v1\MySalmo\PasswordController;
use App\Http\Controllers\api\v1\MySalmo\ReadingController;
use App\Http\Controllers\api\v1\MySalmo\VerseFavoritesController;
use App\Http\Middleware\MySalmoSession;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/mysalmo')->name('mysalmo.')->group(function () {
    Route::middleware('throttle:120,1,mysalmo-reading:')->group(function () {
        Route::get('media', fn () => response()->json(['data' => [
            'base_url' => rtrim(config('mysalmo.public_origin'), '/').'/audio/'.config('mysalmo.audio_version'),
        ]]))->name('media');
        Route::get('daily', [ReadingController::class, 'daily'])->name('daily');
        Route::get('random', [ReadingController::class, 'random'])->name('random');
        Route::get('psalms', [ReadingController::class, 'index'])->name('psalms.index');
        Route::get('psalms/{psalm}', [ReadingController::class, 'show'])->whereNumber('psalm')->name('psalms.show');
    });

    Route::prefix('auth')->middleware([MySalmoSession::class, 'throttle:20,1,mysalmo-auth:'])->group(function () {
        Route::post('register', [AccountController::class, 'register'])->name('register');
        Route::post('login', [AccountController::class, 'login'])->name('login');
        Route::post('mobile/register', [AccountController::class, 'register'])->name('mobile.register');
        Route::post('mobile/login', [AccountController::class, 'login'])->name('mobile.login');
        Route::post('password/forgot', [PasswordController::class, 'forgot'])->name('password.forgot');
        Route::post('password/reset', [PasswordController::class, 'reset'])->name('password.reset');
        Route::post('logout', [AccountController::class, 'logout'])->name('logout');
    });

    Route::middleware([MySalmoSession::class.':required', 'throttle:60,1,mysalmo-account:'])->group(function () {
        Route::post('auth/password/change', [PasswordController::class, 'change'])->middleware('throttle:8,1,mysalmo-password:')->name('password.change');
        Route::get('auth/me', [AccountController::class, 'me'])->name('me');
        Route::delete('auth/account', [AccountController::class, 'destroy'])->middleware('throttle:5,1,mysalmo-delete:')->name('account.destroy');
        Route::get('favorites/verses', [VerseFavoritesController::class, 'index'])->name('verse-favorites.index');
        Route::prefix('favorites/verses/{language}/{psalm}/{verse}')
            ->where(['language' => 'es|en', 'psalm' => '[0-9]{1,3}', 'verse' => '[0-9]{1,3}'])->group(function () {
                Route::get('/', [VerseFavoritesController::class, 'show'])->name('verse-favorites.show');
                Route::put('/', [VerseFavoritesController::class, 'store'])->name('verse-favorites.store');
                Route::delete('/', [VerseFavoritesController::class, 'destroy'])->name('verse-favorites.destroy');
            });
        Route::get('favorites', [FavoritesController::class, 'index'])->name('favorites.index');
        Route::get('favorites/{psalm}', [FavoritesController::class, 'show'])->whereNumber('psalm')->name('favorites.show');
        Route::put('favorites/{psalm}', [FavoritesController::class, 'store'])->whereNumber('psalm')->name('favorites.store');
        Route::delete('favorites/{psalm}', [FavoritesController::class, 'destroy'])->whereNumber('psalm')->name('favorites.destroy');
    });
});
