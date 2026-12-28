<?php

declare(strict_types=1);

// Only the entries that the application uses. Every other key falls back to English.
return [
    'messages' => [
        'invitation_accepted' => 'Invito accettato.',
        'login_to_accept' => 'Accedi o registrati con l’indirizzo e-mail invitato per accettare l’invito del team.',
    ],
    'validation' => [
        'last_admin' => 'Un team deve avere sempre almeno un amministratore.',
        'already_member' => 'Questo indirizzo e-mail appartiene già a un membro del team.',
        'email_mismatch' => 'Questo invito è stato emesso per un altro indirizzo e-mail.',
        'not_admin' => 'Solo un amministratore del team può eseguire questa azione.',
        'delete_last_admin' => 'Questo utente è l’ultimo amministratore di :team.',
    ],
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
