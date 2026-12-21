<?php

namespace App\Classes\LumiluCharacter\Runway;

use App\Classes\LumiluCharacter\CharacterClient;
use App\Classes\LumiluCharacter\CharacterImage;
use App\Classes\LumiluCharacter\CharacterPrompt;
use App\Classes\VideoAIService\AiImage;
use App\Classes\VideoAIService\VideoAIClient;

final class RunwayCharacterClient implements CharacterClient
{
    public function __construct(private readonly VideoAIClient $images, private readonly CharacterPrompt $prompt, private readonly string $ratio = '1440:1920') {}

    public function create(string $photoUrl, array $profile): CharacterImage
    {
        return $this->normalize($this->images->createImage($photoUrl, $this->prompt->build($profile, config('videoai.drivers.runway.reference_image_tag', 'base_image')), $this->ratio));
    }

    public function get(string $id): CharacterImage
    {
        $source = $this->images->getImage($id);
        // Transport/query failures do not mean the paid provider task failed. Query it again.
        if ($source->isFailed() && strtoupper($source->response['status'] ?? '') !== 'FAILED') {
            return new CharacterImage(id: $id, status: 'pending');
        }

        return $this->normalize($source);
    }

    private function normalize(AiImage $source): CharacterImage
    {
        $result = new CharacterImage(id: $source->id, status: $source->status, output: $source->output);
        $code = $source->response['failureCode'] ?? '';
        // Only documented internal output failures; never retry SAFETY failures.
        $result->retryable = $source->isFailed() && str_starts_with($code, 'INTERNAL.BAD_OUTPUT.');
        if (str_starts_with($code, 'SAFETY.')) {
            $result->errorCode = 'PHOTO_NOT_ACCEPTED';
        }

        return $result;
    }
}
