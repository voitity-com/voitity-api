<?php

return [
    'character_driver' => 'runway',
    'character_image_model' => 'gpt_image_2',
    'character_image_ratio' => '1440:1920',
    // Production ALB subnets; the API security group accepts HTTP only from that ALB.
    'trusted_proxy_cidrs' => array_filter(explode(',', env('LUMILU_TRUSTED_PROXY_CIDRS', '172.31.80.0/20,172.31.0.0/20'))),
    'mailer' => env('LUMILU_MAILER', env('APP_ENV') === 'production' ? 'ses' : env('MAIL_MAILER', 'array')),
    'mail_from' => env('LUMILU_MAIL_FROM', 'noreply@lumilu.app'),
    'daily_avatar_limit' => (int) env('LUMILU_DAILY_AVATAR_LIMIT', 20),
    'disk' => 'lumilu',
];
