<?php

namespace App\Classes\LumiluCharacter;

interface CharacterClient
{
    public function create(string $photoUrl, array $profile): CharacterImage;

    public function get(string $id): CharacterImage;
}
