<?php

declare(strict_types=1);

// Only the entries that the application uses. Every other key falls back to English.
return [
    'form' => [
        'public_label' => 'Statut public',
        'public_label_enabled' => 'Activer le statut public',
    ],
    'messages' => [
        'limit_reached' => 'Vous avez atteint votre nombre maximal de moniteurs.',
    ],
    'validation' => [
        'target_invalid_domain' => 'Le champ :attribute doit être un nom de domaine valide pour le type :type.',
        'check_interval_invalid_config' => 'L’intervalle de contrôle n’est réglable que pour les moniteurs HTTP ou Mot-clé.',
        'check_interval_invalid_value' => 'Choisissez un intervalle de 1, 5, 10, 15, 30 ou 60 minutes.',
        'expected_http_statuses_invalid_config' => 'Les codes de statut HTTP attendus ne sont valables que pour les moniteurs HTTP ou Mot-clé.',
        'expected_http_statuses_invalid_format' => 'Les codes de statut HTTP attendus doivent être des valeurs ou des plages croissantes entre 100 et 599, par exemple 200-299, 204.',
        'response_time_threshold_invalid_config' => 'Les alertes de temps de réponse ne sont valables que pour les moniteurs HTTP ou Mot-clé.',
        'dns_record_type_invalid_config' => 'Le type d’enregistrement DNS n’est valable que pour les moniteurs d’enregistrement DNS.',
        'dns_expected_values_invalid_config' => 'Les valeurs DNS attendues ne sont valables que pour les moniteurs d’enregistrement DNS.',
        'dns_expected_values_invalid_format' => 'Les valeurs DNS attendues doivent contenir au moins une valeur valable pour le type d’enregistrement choisi.',
        'dns_expected_values_too_many' => 'Les valeurs DNS attendues peuvent contenir 50 valeurs au maximum.',
        'server_health_threshold_invalid_config' => 'Les seuils d’état du serveur ne sont valables que pour les moniteurs d’état du serveur.',
        'server_health_threshold_required' => 'Les seuils sont obligatoires pour les moniteurs d’état du serveur.',
        'server_health_threshold_range' => 'Les seuils d’état du serveur doivent être des nombres entre 1 et 100 %.',
        'headers_invalid_format' => 'Les en-têtes doivent être fournis sous forme de tableau.',
        'headers_invalid_json' => 'Les en-têtes doivent être au format JSON valide.',
    ],
];
