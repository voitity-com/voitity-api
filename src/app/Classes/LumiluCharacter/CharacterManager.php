<?php

namespace App\Classes\LumiluCharacter;

use App\Classes\LumiluCharacter\Runway\RunwayCharacterClient;
use App\Classes\VideoAIService\VideoAIManager;
use Illuminate\Support\Manager;

class CharacterManager extends Manager
{
    public function getDefaultDriver(): string
    {
        return $this->config->get('lumilu.character_driver', 'runway');
    }

    protected function createRunwayDriver(): CharacterClient
    {
        return new RunwayCharacterClient($this->container->make(VideoAIManager::class)->driver('runway'), new CharacterPrompt);
    }
}
