<?php

declare(strict_types=1);

// Only the entries that public emails need. Every other key falls back to English.
return [
    'mail' => [
        'invitation' => [
            'subject' => 'Invito a unirti a :team',
            'intro' => 'Accetta questo invito per vedere i monitor del team :team.',
            'action' => 'Accetta invito',
            'expires' => 'Questo invito scade il :date alle :time.',
            'outro' => 'Se non ti aspettavi questo invito, puoi ignorare questa e-mail.',
        ],
    ],
];
