<?php

declare(strict_types=1);

// Only the entries that the application uses. Every other key falls back to English.
return [
    'failed' => 'Ces identifiants ne correspondent à aucun compte.',
    'password' => 'Le mot de passe est incorrect.',
    'throttle' => 'Trop de tentatives de connexion. Réessayez dans :seconds secondes.',
    'suspended' => 'Votre compte a été suspendu. Veuillez contacter le support.',
    'suspend_self' => 'Vous ne pouvez pas suspendre votre propre compte.',
    'suspend_demo' => 'Les comptes de démonstration ne peuvent pas être suspendus.',
    'register' => [
        'captcha_required' => 'Remplissez le contrôle de sécurité.',
        'captcha_invalid' => 'Le contrôle de sécurité est incorrect. Réessayez.',
    ],
    'verify_email' => [
        'link_sent' => 'Un nouveau lien de vérification a été envoyé à l’adresse e-mail indiquée lors de l’inscription.',
    ],
    'guest_login' => [
        'no_guest_user_found' => 'Aucun utilisateur de démonstration trouvé.',
    ],
];
