<?php

declare(strict_types=1);

// Only the entries that the application uses. Every other key falls back to English.
return [
    'config' => [
        'team_not_manageable' => 'Il team selezionato non è valido.',
        'invalid_escalation_policy' => 'Il criterio di escalation selezionato non appartiene al team scelto.',
        'invalid_policy_step' => 'Il passaggio del criterio di escalation fa riferimento a un membro, un calendario o un canale non valido.',
        'policy_has_history' => 'Il criterio di escalation non può essere modificato perché ha già una cronologia di escalation.',
        'team_groups_unsupported' => 'I monitor del team non possono essere assegnati a gruppi di monitor.',
        'unknown_group_key' => 'Chiave di gruppo sconosciuta: :key',
        'invalid_group' => 'Il gruppo di monitor selezionato non è valido.',
        'invalid_monitoring' => 'Il monitor selezionato non è valido.',
    ],
    'docs' => [
        'heading' => 'Riferimento API',
        'description' => 'Consulta gli endpoint dei monitor, l’autenticazione e gli esempi di richiesta per le tue integrazioni.',
        'link' => 'Apri il riferimento API.',
    ],
];
