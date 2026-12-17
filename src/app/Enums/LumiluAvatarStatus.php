<?php

namespace App\Enums;

enum LumiluAvatarStatus: string
{
    case Creating = 'CREATING';
    case Succeeded = 'SUCCEEDED';
    case Failed = 'FAILED';
}
