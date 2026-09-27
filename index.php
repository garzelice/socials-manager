<?php

Kirby::plugin('garzelice/social', [
    'fields' => [
        'social-overwrite' => [
            'extends' => 'toggle',
            'props' => [
                'copy' => fn (array $copy = []) => $copy,
                'source' => fn (?string $source = 'blocks') => $source,
            ],
        ],
    ],

    'sections' => [
        'instagram-preview' => [
            'props' => [
                'account' => fn (array $account = []) => $account,
                'label' => fn (?string $label = null) => $label,
            ],
        ],
        'telegram-preview' => [
            'props' => [
                'channel' => fn (array $channel = []) => $channel,
                'label' => fn (?string $label = null) => $label,
            ],
        ],
    ],
]);
