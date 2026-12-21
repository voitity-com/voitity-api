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

        return 'Transform the ONE child shown in @'.$tag.' into that SAME recognizable child as an original Pixar-inspired 3D family-animation character. '
            .'The uploaded photograph is the sole identity reference, not a style example. Identity fidelity is the highest priority. '
            .'Keep their actual skin tone, face outline, eye color and spacing, eyebrow shape, nose, lips, ears, freckles, hair color, texture, length and hairstyle. '
            .'Stylize surfaces and lighting, not ethnicity or identity. Do not substitute a generic cute child, a different face, different hair or oversized generic eyes. '
            .'Parent-selected age '.$age.', '.$gender.', '.$size.' child body proportions. Show a clear unobstructed face and the whole body, head to feet, front three-quarter standing pose, gentle natural smile. '
            .'Cozy navy pajamas with cream piping and one small gold star; soft dimensional materials, expressive but recognizable features, cinematic warm light, restrained lavender rim light. '
            .'Plain dark navy #111e38 background. Only one child, no text, no names, no logos, no book, furniture, moon, other people or copied background objects. This is a stylized illustration, not a photograph.';
    }
}
