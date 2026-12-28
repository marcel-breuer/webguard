<?php

declare(strict_types=1);

// Only the entries that the application uses. Every other key falls back to English.
return [
    'read' => 'Letta',
    'status' => [
        'success' => 'Riuscito',
        'redirect' => 'Reindirizzamento',
        'client_error' => 'Errore del client',
        'server_error' => 'Errore del server',
        'unknown' => 'Sconosciuto',
        'maintenance' => 'Manutenzione',
    ],
    'status_change' => [
        'up' => 'Ultimo cambio di stato: monitor ripristinato.',
        'down' => 'Ultimo cambio di stato: monitor non raggiungibile.',
        'unknown' => 'Ultimo cambio di stato: stato sconosciuto.',
        'maintenance' => 'Ultimo cambio di stato: monitor in manutenzione.',
    ],
    'status_messages' => [
        'up' => 'Lo stato del monitor :name è passato a UP',
        'down' => 'Lo stato del monitor :name è passato a DOWN',
    ],
    'alert_messages' => [
        'status_down' => ':name (:target) ora NON È RAGGIUNGIBILE.',
        'status_up' => ':name (:target) è di nuovo RAGGIUNGIBILE.',
        'performance_degraded' => 'Le prestazioni di :name (:target) sono peggiorate.',
        'performance_recovered' => 'Le prestazioni di :name (:target) sono tornate alla normalità.',
        'flapping' => ':name cambia stato di continuo. Le notifiche vengono raggruppate finché lo stato non resta stabile.',
        'escalation' => ':name non è ancora raggiungibile; passaggio di escalation :step.',
        'ssl_subject' => 'Certificato SSL',
        'domain_subject' => 'Registrazione del dominio',
        'expiry_unknown' => ':subject di :name (:target): data di scadenza sconosciuta.',
        'expired' => ':subject di :name (:target): scadenza superata il :expires_at.',
        'expiring' => ':subject di :name (:target): scade tra :days giorni, il :expires_at.',
    ],
    'regional_consensus' => [
        'message' => 'Incidente (:classification): controllo fallito in :failed_count delle :reporting posizioni che hanno risposto. Errori richiesti: :required su :total posizioni selezionate. Con errore: :failed_locations. Senza risultati: :unavailable_locations.',
        'none' => 'nessuna',
        'statuses' => [
            'regional' => 'Interruzione regionale',
            'global' => 'Interruzione globale',
        ],
        'availability' => [
            'stale' => 'non aggiornato',
            'missing' => 'mancante',
        ],
    ],
    'ssl_messages' => [
        'expiring' => 'Il certificato SSL di :name sta per scadere.',
        'expired' => 'Il certificato SSL di :name è scaduto.',
    ],
    'domain_messages' => [
        'expiring' => 'Il dominio :name sta per scadere.',
        'expired' => 'Il dominio :name è scaduto.',
    ],
    'performance_messages' => [
        'degraded' => 'Il tempo di risposta di :name da :location è di :current_ms ms, :increase_percent% sopra la mediana storica di :baseline_ms ms.',
        'recovered' => 'Il tempo di risposta di :name da :location è tornato a :current_ms ms, con una mediana storica di :baseline_ms ms.',
    ],
];
