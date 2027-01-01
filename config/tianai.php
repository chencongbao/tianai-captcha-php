<?php

return [
    'routes_enabled' => true,
    'scenes' => ['login'],
    'enhanced_font' => null,
    'prefix' => 'captcha',
    'middleware' => ['throttle:30,1'],
    'store' => null,
    'risk' => [
        'mode' => 'enforce', // enforce, observe, off
        'reject_score' => 70,
        'strict_score' => 55,
        'replay_ttl' => 300,
        'window' => 120,
        'step_up_after' => 4,
        'block_after' => 10,
        'block_seconds' => 90,
        'log' => false,
    ],
    'ttl' => 90,
    'proof_ttl' => 120,
    'types' => ['SLIDER', 'ROTATE', 'CONCAT', 'WORD_IMAGE_CLICK', 'POW'],
    'backgrounds' => [], // Local JPEG or PNG paths
    'font' => null,
    'alphabet' => 'ACDEFGHJKLMNPQRTUVWXYZ',
];
