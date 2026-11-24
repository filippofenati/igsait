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

    // Accesso a due fattori: dopo utente e password arriva un codice via email
    'due_fattori' => true,

    // Invio email. Su Hostinger crea una casella (es. noreply@igsasrl.it) e usa:
    //   host smtp.hostinger.com, porta 465, sicurezza ssl, utente e password della casella.
    // modo: 'smtp' (consigliato), 'php' (funzione mail del server) oppure 'file' (solo prove: scrive in lib/email_inviate.log)
    'email' => [
        'modo' => 'smtp',
        'host' => 'smtp.hostinger.com',
        'porta' => 465,
        'sicurezza' => 'ssl',
        'utente' => 'noreply@igsasrl.it',
        'password' => 'PASSWORD_CASELLA_EMAIL',
        'mittente' => 'noreply@igsasrl.it',
        'nome_mittente' => 'Previsto Cantieri IGSA',
    ],

    // SOLO PER PROVE IN LOCALE: mostra il codice di accesso a video. Sul server lascia false.
    'mostra_codice_test' => false,
];
