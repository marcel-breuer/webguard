<?php

declare(strict_types=1);

// Only the entries that the application uses. Every other key falls back to English.
return [
    'read' => 'Lu',
    'status' => [
        'success' => 'Réussi',
        'redirect' => 'Redirection',
        'client_error' => 'Erreur du client',
        'server_error' => 'Erreur du serveur',
        'unknown' => 'Inconnu',
        'maintenance' => 'Maintenance',
    ],
    'status_change' => [
        'up' => 'Dernier changement de statut : moniteur rétabli.',
        'down' => 'Dernier changement de statut : moniteur hors service.',
        'unknown' => 'Dernier changement de statut : statut inconnu.',
        'maintenance' => 'Dernier changement de statut : moniteur en maintenance.',
    ],
    'status_messages' => [
        'up' => 'Le statut du moniteur :name est passé à UP',
        'down' => 'Le statut du moniteur :name est passé à DOWN',
    ],
    'regional_consensus' => [
        'message' => 'Incident (:classification) : :failed_count des :reporting emplacements ayant répondu sont en échec. :required échecs étaient requis sur :total emplacements sélectionnés. En échec : :failed_locations. Résultats indisponibles : :unavailable_locations.',
        'none' => 'aucun',
        'statuses' => [
            'regional' => 'Panne régionale',
            'global' => 'Panne mondiale',
        ],
        'availability' => [
            'stale' => 'obsolète',
            'missing' => 'manquant',
        ],
    ],
    'ssl_messages' => [
        'expiring' => 'Le certificat SSL de :name expire bientôt.',
        'expired' => 'Le certificat SSL de :name a expiré.',
    ],
    'domain_messages' => [
        'expiring' => 'Le domaine :name expire bientôt.',
        'expired' => 'Le domaine :name a expiré.',
    ],
    'performance_messages' => [
        'degraded' => 'Le temps de réponse de :name à :location est de :current_ms ms, soit :increase_percent % au-dessus de sa médiane historique de :baseline_ms ms.',
        'recovered' => 'Le temps de réponse de :name à :location est revenu à :current_ms ms, pour une médiane historique de :baseline_ms ms.',
    ],
];
