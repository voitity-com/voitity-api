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

        return 'Use @'.$tag.' as the sole identity reference for the child. Create an original Pixar-inspired stylized 3D family-animation character, visibly animated rather than photographic. '
            .'Preserve recognizable skin tone, face outline, eye color, brows, nose, smile, hair color, length and hairstyle. '
            .'Use a slightly oversized rounded head, large expressive eyes, soft rounded cheeks, sculpted hair and smooth shaded skin, like a polished animated movie character. '
            .'Parent-selected age '.$age.', '.$gender.', '.$size.' child proportions. One child standing, centered full body with both feet visible, front three-quarter pose, face clear and smiling. '
            .'Cozy navy pajamas with cream piping and one gold star. Soft dimensional fabric, warm cinematic lighting, lavender rim light. '
            .'Plain dark navy background. No text, logos, furniture or other people.';
    }
}
