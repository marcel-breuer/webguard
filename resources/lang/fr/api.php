<?php

declare(strict_types=1);

// Only the entries that the application uses. Every other key falls back to English.
return [
    'config' => [
        'team_not_manageable' => 'L’équipe sélectionnée n’est pas valide.',
        'invalid_escalation_policy' => 'La règle d’escalade sélectionnée n’appartient pas à l’équipe choisie.',
        'invalid_policy_step' => 'L’étape de la règle d’escalade fait référence à un membre, un planning ou un canal non valide.',
        'policy_has_history' => 'La règle d’escalade ne peut pas être modifiée, car elle a un historique d’escalades.',
        'team_groups_unsupported' => 'Les moniteurs d’équipe ne peuvent pas être affectés à des groupes de moniteurs.',
        'unknown_group_key' => 'Clé de groupe inconnue : :key',
        'invalid_group' => 'Le groupe de moniteurs sélectionné n’est pas valide.',
        'invalid_monitoring' => 'Le moniteur sélectionné n’est pas valide.',
    ],
    'docs' => [
        'heading' => 'Référence de l’API',
        'description' => 'Consultez les points de terminaison des moniteurs, l’authentification et des exemples de requêtes pour vos intégrations.',
        'link' => 'Ouvrir la référence de l’API.',
    ],
];
