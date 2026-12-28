<?php

declare(strict_types=1);

// Only the entries that the application uses. Every other key falls back to English.
return [
    'messages' => [
        'invitation_accepted' => 'Convite aceito.',
        'login_to_accept' => 'Entre ou cadastre-se com o endereço de e-mail convidado para aceitar o convite da equipe.',
    ],
    'validation' => [
        'last_admin' => 'Uma equipe deve ter sempre pelo menos um administrador.',
        'already_member' => 'Este endereço de e-mail já pertence a um membro da equipe.',
        'email_mismatch' => 'Este convite foi emitido para outro endereço de e-mail.',
        'not_admin' => 'Você precisa ser administrador da equipe para realizar esta ação.',
        'delete_last_admin' => 'Este usuário é o último administrador de :team.',
    ],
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
