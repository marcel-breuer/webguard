<?php

declare(strict_types=1);

// Only the entries that the application uses. Every other key falls back to English.
return [
    'server_instances' => [
        'fields' => [
            'none' => 'Nenhum',
        ],
        'health' => [
            'healthy' => 'Acessível',
            'stale' => 'Inacessível',
            'never_seen' => 'Nenhum relatório',
            'inactive' => 'Inativa',
        ],
    ],
];
