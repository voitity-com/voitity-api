<?php

return [
    'character_driver' => 'runway',
    'character_image_model' => 'gpt_image_2',
    'character_image_ratio' => '1440:1920',
    'mailer' => env('LUMILU_MAILER', env('APP_ENV') === 'production' ? 'ses' : env('MAIL_MAILER', 'array')),
    'mail_from' => env('LUMILU_MAIL_FROM', 'noreply@lumilu.app'),
    'daily_avatar_limit' => (int) env('LUMILU_DAILY_AVATAR_LIMIT', 20),
    'disk' => 'lumilu',
];
