<?php

namespace App\Classes\LumiluCharacter;

use App\Classes\LumiluCharacter\Runway\RunwayCharacterClient;
use App\Classes\VideoAIService\Runway\RunwayVideoAI;
use Illuminate\Support\Manager;

class CharacterManager extends Manager
{
    public function getDefaultDriver(): string
    {
        return $this->config->get('lumilu.character_driver', 'runway');
    }

    protected function createRunwayDriver(): CharacterClient
    {
        // A scoped instance reuses BigMelo's Runway credentials without changing its image model.
        return new RunwayCharacterClient(new RunwayVideoAI(imageModel: config('lumilu.character_image_model')), new CharacterPrompt, config('lumilu.character_image_ratio'));
    }
}
