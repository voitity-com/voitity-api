<?php

return [
    'public_origin' => env('MYSALMO_PUBLIC_ORIGIN', 'https://mysalmo.com'),
    'audio_version' => env('MYSALMO_AUDIO_VERSION', 'v3'),
    'mailer' => env('MYSALMO_MAILER', env('APP_ENV') === 'production' ? 'ses' : env('MAIL_MAILER', 'log')),
    'mail_from' => env('MYSALMO_MAIL_FROM', 'hello@mysalmo.com'),
    'preview_origin' => env('MYSALMO_PREVIEW_ORIGIN', 'https://d2uiq1inhal7ex.cloudfront.net'),
];
