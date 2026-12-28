<?php

declare(strict_types=1);

// Only the entries that the application uses. Every other key falls back to English.
return [
    'messages' => [
        'invitation_accepted' => 'Invitation acceptée.',
        'login_to_accept' => 'Connectez-vous ou inscrivez-vous avec l’adresse e-mail invitée pour accepter l’invitation.',
    ],
    'validation' => [
        'last_admin' => 'Une équipe doit toujours avoir au moins un administrateur.',
        'already_member' => 'Cette adresse e-mail appartient déjà à un membre de l’équipe.',
        'email_mismatch' => 'Cette invitation a été émise pour une autre adresse e-mail.',
        'not_admin' => 'Seul un administrateur de l’équipe peut effectuer cette action.',
        'delete_last_admin' => 'Cet utilisateur est le dernier administrateur de :team.',
    ],
    'mail' => [
        'invitation' => [
            'subject' => 'Invitation à rejoindre :team',
            'intro' => 'Acceptez cette invitation pour voir les moniteurs de l’équipe :team.',
            'action' => 'Accepter l’invitation',
            'expires' => 'Cette invitation expire le :date à :time.',
            'outro' => 'Si vous n’attendiez pas cette invitation, vous pouvez ignorer cet e-mail.',
        ],
    ],
];
