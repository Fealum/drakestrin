<?php

return [
    'enabled' => env('WEB_PUSH_ENABLED', false),
    'pilot_user_ids' => array_map(
        static fn (string $id) => ctype_digit($id) ? (int) $id : 0,
        preg_split('/\s*,\s*/', trim((string) env('WEB_PUSH_PILOT_USER_IDS', '')), flags: PREG_SPLIT_NO_EMPTY),
    ),
    'vapid' => [
        'subject' => env('WEB_PUSH_SUBJECT', 'https://drakestrin.de'),
        'publicKey' => env('WEB_PUSH_PUBLIC_KEY'),
        'privateKey' => env('WEB_PUSH_PRIVATE_KEY'),
    ],
];
