<?php

declare(strict_types=1);

// Only the entries that the application uses. Every other key falls back to English.
return [
    'messages' => [
        'invitation_accepted' => 'Invitación aceptada.',
        'login_to_accept' => 'Inicia sesión o regístrate con el correo invitado para aceptar la invitación al equipo.',
    ],
    'validation' => [
        'last_admin' => 'Un equipo debe tener siempre al menos un administrador.',
        'already_member' => 'Este correo ya pertenece a un miembro del equipo.',
        'email_mismatch' => 'Esta invitación se emitió para otro correo.',
        'not_admin' => 'Debes ser administrador del equipo para realizar esta acción.',
        'delete_last_admin' => 'Este usuario es el último administrador de :team.',
    ],
    'mail' => [
        'invitation' => [
            'subject' => 'Invitación para unirte a :team',
            'intro' => 'Acepta esta invitación para ver los monitores del equipo :team.',
            'action' => 'Aceptar invitación',
            'expires' => 'Esta invitación caduca el :date a las :time.',
            'outro' => 'Si no esperabas esta invitación, puedes ignorar este correo.',
        ],
    ],
];
