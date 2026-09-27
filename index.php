<?php

Kirby::plugin('garzelice/social', [
    'fields' => [
        'social-overwrite' => [
            'extends' => 'toggle',
            'props' => [
                'copy' => fn (array $copy = []) => $copy,
            ],
        ],
    ],
]);
