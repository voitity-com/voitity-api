<?php

namespace App\Classes\LumiluCharacter;

use App\Classes\VideoAIService\AiImage;

final class CharacterImage extends AiImage
{
    public bool $retryable = false;

    public string $errorCode = 'GENERATION_FAILED';
}
