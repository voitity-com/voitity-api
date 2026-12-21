<?php

namespace App\Providers;

use App\Classes\LumiluCharacter\CharacterClient;
use App\Classes\LumiluCharacter\CharacterManager;
use Illuminate\Support\ServiceProvider;

final class LumiluCharacterServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CharacterManager::class, fn ($app) => new CharacterManager($app));
        $this->app->bind(CharacterClient::class, fn ($app) => $app->make(CharacterManager::class)->driver());
    }
}
