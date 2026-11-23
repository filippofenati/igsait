<?php
// Copia questo file come config.php e inserisci i dati del database
// che trovi nel pannello del tuo hosting (es. Aruba: Pannello > Database MySQL).
return [
    'db_host' => 'localhost',
    'db_port' => 3306,
    'db_name' => 'NOME_DATABASE',
    'db_user' => 'UTENTE_DATABASE',
    'db_pass' => 'PASSWORD_DATABASE',

    // Durata massima di inattività della sessione, in minuti
    'sessione_minuti' => 240,

    // Nome mostrato nella barra in alto
    'nome_app' => 'Previsto Cantieri · IGSA',
];
