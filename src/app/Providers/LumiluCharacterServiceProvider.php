<?php

namespace App\Providers;

use App\Classes\LumiluCharacter\CharacterClient;
use App\Classes\LumiluCharacter\CharacterManager;
use App\Support\Lumilu\ClientAddress;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class LumiluCharacterServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('lumilu', fn (Request $request) => Limit::perMinute(120)->by('lumilu:'.ClientAddress::from($request)));
    }

    public function register(): void
    {
        $this->app->singleton(CharacterManager::class, fn ($app) => new CharacterManager($app));
        $this->app->bind(CharacterClient::class, fn ($app) => $app->make(CharacterManager::class)->driver());
    }
}
