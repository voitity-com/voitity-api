<?php

namespace App\Classes\LumiluCharacter\Runway;

use App\Classes\LumiluCharacter\CharacterClient;
use App\Classes\LumiluCharacter\CharacterPrompt;
use App\Classes\VideoAIService\AiImage;
use App\Classes\VideoAIService\VideoAIClient;

final class RunwayCharacterClient implements CharacterClient
{
    public function __construct(private readonly VideoAIClient $images, private readonly CharacterPrompt $prompt) {}

    public function create(string $photoUrl, array $profile): AiImage
    {
        return $this->images->createImage($photoUrl, $this->prompt->build($profile, config('videoai.drivers.runway.reference_image_tag', 'base_image')), '1080:1440');
    }

    public function get(string $id): AiImage
    {
        return $this->images->getImage($id);
    }
}
