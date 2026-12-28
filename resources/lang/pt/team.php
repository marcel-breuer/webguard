<?php

declare(strict_types=1);

// Only the entries that public emails need. Every other key falls back to English.
return [
    'mail' => [
        'invitation' => [
            'subject' => 'Convite para participar de :team',
            'intro' => 'Aceite este convite para ver os monitores da equipe :team.',
            'action' => 'Aceitar convite',
            'expires' => 'Este convite expira em :date às :time.',
            'outro' => 'Se você não esperava este convite, pode ignorar este e-mail.',
        ],
    ],
];
