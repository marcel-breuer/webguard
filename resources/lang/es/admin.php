<?php

declare(strict_types=1);

// Only the entries that public emails need. Every other key falls back to English.
return [
    'server_instances' => [
        'health' => [
            'healthy' => 'Accesible',
            'stale' => 'Inaccesible',
            'never_seen' => 'Sin informes',
            'inactive' => 'Inactiva',
        ],
    ],
];
