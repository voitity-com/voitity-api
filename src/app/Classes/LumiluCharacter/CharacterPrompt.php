<?php

namespace App\Classes\LumiluCharacter;

final class CharacterPrompt
{
    public function build(array $profile, string $tag): string
    {
        $age = (int) $profile['age'];
        $gender = $profile['gender'] === 'girl' ? 'girl' : 'boy';
        $size = match ($profile['size']) {
            'small' => 'short', 'large' => 'tall', default => 'medium-height'
        };

        return 'Use @'.$tag.' as the sole identity reference. Transform this SAME recognizable child into an original Pixar-inspired 3D family-animation character. '
            .'Identity fidelity is the highest priority: preserve skin tone, face outline, eye color and spacing, brows, nose, lips, ears, freckles, hair color, texture, length and hairstyle. '
            .'Stylize materials and lighting while keeping their individual facial proportions recognizable. '
            .'Parent-selected age '.$age.', '.$gender.', '.$size.' child proportions. One child, centered full body from head to feet, front three-quarter standing pose, unobstructed face and gentle smile. '
            .'Cozy navy pajamas, cream piping, one gold star, soft dimensional materials, warm cinematic light and subtle lavender rim light. '
            .'Plain dark navy #111e38 background, clean composition without text, logos, furniture or other people. An illustration, not a photograph.';
    }
}
