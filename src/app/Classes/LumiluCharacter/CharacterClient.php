<?php

namespace App\Classes\LumiluCharacter;

use App\Classes\VideoAIService\AiImage;

interface CharacterClient
{
    public function create(string $photoUrl, array $profile): AiImage;

    public function get(string $id): AiImage;
}
