<?php

declare(strict_types=1);

// Only the entries that the application uses. Every other key falls back to English.
return [
    'failed' => 'Queste credenziali non corrispondono ad alcun account.',
    'password' => 'La password non è corretta.',
    'throttle' => 'Troppi tentativi di accesso. Riprova tra :seconds secondi.',
    'suspended' => 'Il tuo account è stato sospeso. Contatta l’assistenza.',
    'suspend_self' => 'Non puoi sospendere il tuo account.',
    'suspend_demo' => 'Gli account demo non possono essere sospesi.',
    'register' => [
        'captcha_required' => 'Compila il controllo di sicurezza.',
        'captcha_invalid' => 'Il controllo di sicurezza non è corretto. Riprova.',
    ],
    'verify_email' => [
        'link_sent' => 'Un nuovo link di verifica è stato inviato all’indirizzo e-mail indicato alla registrazione.',
    ],
    'guest_login' => [
        'no_guest_user_found' => 'Nessun utente demo trovato.',
    ],
];
