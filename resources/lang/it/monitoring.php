<?php

declare(strict_types=1);

// Only the entries that the application uses. Every other key falls back to English.
return [
    'form' => [
        'public_label' => 'Stato pubblico',
        'public_label_enabled' => 'Attiva stato pubblico',
    ],
    'messages' => [
        'limit_reached' => 'Hai raggiunto il tuo limite di monitor.',
    ],
    'validation' => [
        'target_invalid_domain' => 'Il campo :attribute deve essere un nome di dominio valido per il tipo :type.',
        'check_interval_invalid_config' => 'L’intervallo di controllo si può scegliere solo per i monitor HTTP o Parola chiave.',
        'check_interval_invalid_value' => 'Scegli un intervallo di 1, 5, 10, 15, 30 o 60 minuti.',
        'expected_http_statuses_invalid_config' => 'I codici di stato HTTP attesi valgono solo per i monitor HTTP o Parola chiave.',
        'expected_http_statuses_invalid_format' => 'I codici di stato HTTP attesi devono essere valori o intervalli crescenti tra 100 e 599, ad esempio 200-299, 204.',
        'response_time_threshold_invalid_config' => 'Gli avvisi sul tempo di risposta valgono solo per i monitor HTTP o Parola chiave.',
        'dns_record_type_invalid_config' => 'Il tipo di record DNS vale solo per i monitor Record DNS.',
        'dns_expected_values_invalid_config' => 'I valori DNS attesi valgono solo per i monitor Record DNS.',
        'dns_expected_values_invalid_format' => 'I valori DNS attesi devono contenere almeno un valore valido per il tipo di record selezionato.',
        'dns_expected_values_too_many' => 'I valori DNS attesi possono contenere al massimo 50 valori.',
        'server_health_threshold_invalid_config' => 'Le soglie dello stato del server valgono solo per i monitor Stato del server.',
        'server_health_threshold_required' => 'Per i monitor Stato del server le soglie sono obbligatorie.',
        'server_health_threshold_range' => 'Le soglie dello stato del server devono essere numeri tra 1 e 100 percento.',
        'headers_invalid_format' => 'Gli header devono essere forniti come array.',
        'headers_invalid_json' => 'Gli header devono essere in formato JSON valido.',
    ],
];
