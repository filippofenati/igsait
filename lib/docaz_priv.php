<?php
/**
 * Privacy per la Documentazione aziendale (v202): registro delle attività di trattamento (art. 30 GDPR) con gli archivi e i campi presi dalla struttura
 * del database, misure di sicurezza (art. 32) dalla configurazione del programma, bozza di informativa per il personale.
 * Finalità, destinatari e tempi di conservazione hanno un testo proposto modificabile per ogni trattamento (docaz_testi, chiavi tr_<codice>_…).
 */
declare(strict_types=1);

/** Parole dei nomi dei campi che indicano dati personali: categoria => espressione regolare. */
const DOCAZ_DATI_PERSONALI = [
    'anagrafici' => '/^(cognome|nome|nominativo|codice_fiscale|data_nascita|luogo_nascita(_id)?|sesso|cittadinanza(_id)?|matricola)$/',
    'di contatto' => '/^(email|pec|telefono|cellulare|indirizzo|residenza|domicilio|cap|comune|citta|provincia)$/',
    'economici' => '/^(iban|retribuzione|costo_orario|stipendio|livello|ccnl_livello_id)$/',
    'di posizione' => '/^(lat|lon|latitudine|longitudine|precisione|distanza)$/',
    'di accesso al sistema' => '/^(username|password_hash|token_hash|ultimo_accesso|ip|selettore)$/',
];

/**
 * Trattamenti: codice => nome, finalità, base giuridica, interessati, categorie di dati, categorie particolari, destinatari, conservazione, archivi (tabelle), funzioni.
 */
const DOCAZ_TRATTAMENTI = [
    'per' => ['Gestione del rapporto di lavoro', 'Instaurazione e gestione del rapporto di lavoro: anagrafica, contratto, mansione, documenti del personale, adempimenti retributivi, contributivi e fiscali tramite il consulente del lavoro.',
        'Esecuzione del contratto di lavoro (art. 6.1.b); obblighi di legge (art. 6.1.c); per i dati particolari art. 9.2.b (obblighi in materia di diritto del lavoro).', 'Dipendenti, ex dipendenti e loro familiari (per detrazioni e assegni)',
        'Anagrafici, di contatto, contratto e livello, documenti del personale, buste paga, taglie per i DPI', 'Eventuali dati relativi alla salute (categorie protette, infortuni) e all\'adesione sindacale, solo come documenti sensibili',
        'Consulente del lavoro, enti previdenziali e assistenziali, amministrazione finanziaria, istituti bancari per i pagamenti, fornitore dell\'hosting', 'Durata del rapporto e 10 anni dalla cessazione (art. 2220 c.c. e normativa fiscale e previdenziale); i documenti con termini di legge più lunghi per il tempo previsto',
        ['dipendenti', 'dipendenti_amm', 'documenti_personale', 'dipendenti_divisioni'], ['str_personale', 'str_dip_sensibili', 'paghe']],
    'pre' => ['Presenze, timbrature, ferie e permessi', 'Rilevazione delle presenze e dell\'orario di lavoro, gestione delle ferie e dei permessi, preparazione delle ore per le paghe.',
        'Esecuzione del contratto di lavoro; obblighi di legge sulla registrazione dell\'orario (art. 6.1.b e c).', 'Dipendenti', 'Timbrature con data, ora e posizione al momento della timbratura; ore lavorate, giustificativi, richieste di ferie e permessi con le approvazioni', 'Nessuna',
        'Consulente del lavoro, fornitore dell\'hosting', 'Durata del rapporto e 5 anni per timbrature e posizioni; 10 anni per le ore usate nelle paghe',
        ['str_timbrature', 'pers_ferie', 'pers_ferie_giorni', 'str_ore_scelte'], ['str_presenze', 'str_ferie', 'app_timbratura', 'app_ferie']],
    'sic' => ['Salute e sicurezza sul lavoro, formazione e sorveglianza sanitaria', 'Adempimenti del D.Lgs. 81/2008: formazione e addestramento, idoneità alla mansione, nomine, organigrammi della sicurezza, schede di sicurezza a inizio lavoro, verifica dei requisiti nella programmazione.',
        'Obbligo di legge (art. 6.1.c); per i dati relativi alla salute art. 9.2.b e 9.2.h (medicina del lavoro).', 'Dipendenti, collaboratori, professionisti esterni nominati', 'Attestati, abilitazioni, giudizi di idoneità con eventuali limitazioni, nomine, schede «3 minuti» e checklist',
        'Giudizi di idoneità e limitazioni (dati relativi alla salute), visibili solo con il permesso «dati sensibili»', 'Medico competente, RSPP, enti di formazione, organi di vigilanza su richiesta', 'Durata del rapporto e 10 anni; documentazione sanitaria secondo il D.Lgs. 81/2008',
        ['str_eventi', 'str_evento_part', 'nomine', 'org_esterni', 'str_sic_schede'], ['str_eventi', 'organigramma', 'str_sicurezza', 'app_sicurezza']],
    'sel' => ['Ricerca e selezione del personale', 'Valutazione dei curriculum e dei candidati, colloqui, proposte e lettere di assunzione.',
        'Misure precontrattuali su richiesta dell\'interessato (art. 6.1.b); consenso per conservare il curriculum per selezioni future (art. 6.1.a).', 'Candidati', 'Anagrafici, di contatto, curriculum con esperienze e competenze, esito dei colloqui, dati della proposta', 'Nessuna (si chiede di non indicarne nel curriculum)',
        'Fornitore dell\'hosting', '24 mesi dall\'ultimo contatto per i candidati non assunti; per gli assunti come «Gestione del rapporto di lavoro»',
        ['str_hr_richieste', 'str_hr_candidati', 'str_hr_lettere'], ['str_hr', 'str_selezione']],
    'org' => ['Organizzazione e programmazione del lavoro, app aziendale', 'Programmazione delle squadre, assegnazione di cantieri, mezzi e ruoli, prestazioni, comunicazioni e documenti al personale tramite l\'app con conferma di lettura.',
        'Esecuzione del contratto di lavoro e legittimo interesse all\'organizzazione del lavoro (art. 6.1.b e f).', 'Dipendenti', 'Squadre, cantieri, ruoli, ore nelle prestazioni, foto dei lavori, conferme di lettura, telefono collegato all\'app', 'Nessuna',
        'Committenti per i dati richiesti dai contratti (elenco del personale in cantiere), fornitore dell\'hosting', 'Permanente per i documenti di cantiere; durata del rapporto per i dati dell\'app',
        ['str_prog_squadre', 'str_prestazioni', 'app_dispositivi', 'app_letture'], ['str_programma', 'str_prestazioni', 'app_programmazione', 'app_documenti']],
    'gps' => ['Geolocalizzazione dei mezzi aziendali', 'Sicurezza dei mezzi e dei lavoratori, gestione della flotta, verifica della presenza dei mezzi sui cantieri e dei km, consumi di carburante.',
        'Legittimo interesse (art. 6.1.f) nei limiti dell\'art. 4 della Legge 300/1970 (accordo sindacale o autorizzazione dell\'Ispettorato, informativa ai lavoratori).', 'Dipendenti che guidano i mezzi', 'Posizione, percorsi, km e orari dei mezzi, autista abbinato', 'Nessuna',
        'Fornitore del servizio GPS (Record), fornitore dell\'hosting', '12 mesi, salvo diverso termine dell\'accordo sindacale o dell\'autorizzazione',
        ['str_gps', 'str_gps_viaggi', 'rec_posizioni'], ['str_controlroom', 'str_gasolio']],
    'cli' => ['Clienti, committenti e contratti', 'Gestione di offerte, contratti, cantieri, fatturazione e rapporti con i referenti dei clienti.',
        'Esecuzione del contratto e misure precontrattuali (art. 6.1.b); obblighi fiscali (art. 6.1.c).', 'Referenti e persone di contatto dei clienti e dei committenti, clienti persone fisiche', 'Anagrafici e di contatto, ruolo, comunicazioni, dati contrattuali e di fatturazione', 'Nessuna',
        'Consulenti amministrativi e fiscali, istituti bancari, fornitore dell\'hosting', '10 anni dalla fine del rapporto (art. 2220 c.c.)',
        ['clienti', 'contatti', 'destinazioni'], ['anagrafiche', 'str_anagrafiche', 'preventivi', 'contratti']],
    'for' => ['Fornitori e acquisti', 'Gestione dei fornitori, delle richieste d\'acquisto, degli ordini e dei pagamenti.', 'Esecuzione del contratto (art. 6.1.b); obblighi fiscali (art. 6.1.c).',
        'Referenti dei fornitori, fornitori persone fisiche e professionisti', 'Anagrafici, di contatto, dati fiscali e bancari, documenti di qualifica', 'Nessuna', 'Consulenti amministrativi e fiscali, istituti bancari, fornitore dell\'hosting', '10 anni dalla fine del rapporto',
        ['fornitori', 'contatti'], ['acq_anagrafiche', 'rda']],
    'seg' => ['Richieste e segnalazioni dei clienti', 'Gestione delle richieste ricevute per email e delle segnalazioni, reclami e non conformità.', 'Esecuzione del contratto (art. 6.1.b) e legittimo interesse al miglioramento del servizio (art. 6.1.f).',
        'Mittenti delle email, persone che segnalano', 'Nome, indirizzo email, contenuto della comunicazione e allegati', 'Nessuna (eventuali dati presenti negli allegati si trattano solo se necessari)', 'Fornitore dell\'hosting e della casella email', '10 anni',
        ['posta_arrivo', 'segnalazioni'], ['segnalazioni', 'richieste']],
    'sis' => ['Gestione degli utenti e sicurezza del sistema informativo', 'Autenticazione degli utenti, controllo degli accessi e dei permessi, registro delle operazioni, protezione da accessi non autorizzati.',
        'Obbligo di sicurezza (art. 32) e legittimo interesse alla protezione del sistema (art. 6.1.f).', 'Utenti del gestionale e dell\'app', 'Nome utente, email, impronta della password, codici di accesso, dispositivi ricordati, indirizzo IP dei tentativi falliti, registro delle operazioni', 'Nessuna',
        'Fornitore dell\'hosting, chi sviluppa e assiste il programma', 'Utenti: finché attivi e poi disattivati; tentativi falliti: 1 giorno; dispositivi ricordati: 30 giorni; registro delle operazioni: permanente',
        ['utenti', 'dispositivi_fidati', 'login_tentativi', 'registro'], []],
];

const DOCAZ_ARCHIVI = ['dipendenti' => 'Anagrafica dei dipendenti', 'dipendenti_amm' => 'Dati amministrativi dei dipendenti', 'documenti_personale' => 'Documenti del personale', 'dipendenti_divisioni' => 'Divisioni e aree dei dipendenti',
    'str_timbrature' => 'Timbrature', 'pers_ferie' => 'Richieste di ferie e permessi', 'pers_ferie_giorni' => 'Giorni di ferie e permessi', 'str_ore_scelte' => 'Ore scelte dalla control room', 'str_eventi' => 'Corsi, visite ed eventi',
    'str_evento_part' => 'Partecipanti agli eventi', 'nomine' => 'Nomine', 'org_esterni' => 'Persone esterne nominate', 'str_sic_schede' => 'Schede «3 minuti» e checklist', 'str_hr_richieste' => 'Richieste di personale',
    'str_hr_candidati' => 'Candidati', 'str_hr_lettere' => 'Proposte e lettere di assunzione', 'str_prog_squadre' => 'Squadre programmate', 'str_prestazioni' => 'Documenti prestazione', 'app_dispositivi' => 'Telefoni collegati all\'app',
    'app_letture' => 'Conferme di lettura', 'str_gps' => 'Posizioni GPS dei mezzi', 'str_gps_viaggi' => 'Viaggi dei mezzi', 'rec_posizioni' => 'Posizioni GPS dei mezzi', 'clienti' => 'Clienti e committenti', 'contatti' => 'Contatti di clienti e fornitori',
    'destinazioni' => 'Destinazioni dei clienti', 'fornitori' => 'Fornitori', 'posta_arrivo' => 'Posta in arrivo', 'segnalazioni' => 'Segnalazioni', 'utenti' => 'Utenti', 'dispositivi_fidati' => 'Dispositivi ricordati', 'login_tentativi' => 'Tentativi di accesso falliti', 'registro' => 'Registro delle operazioni'];
function docaz_etichetta(string $t): string { return DOCAZ_ARCHIVI[$t] ?? ucfirst(tab_etichetta($t)); }

/** Campi personali riconosciuti in una tabella: categoria => campi. */
function docaz_campi(string $t): array
{
    if (!tabella_esiste($t)) return [];
    $cat = [];
    foreach (db()->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = " . db()->quote($t))->fetchAll(PDO::FETCH_COLUMN) as $c)
        foreach (DOCAZ_DATI_PERSONALI as $k => $re) if (preg_match($re, $c)) $cat[$k][] = str_replace('_', ' ', preg_replace('/_id$/', '', $c));
    return $cat;
}

/* ================= ALL-B registro ================= */
function docaz_registro(int $az): array
{
    $azn = docaz_azienda($az); $S = [];
    $N = array_filter(nomine_elenco($az, null, true), fn($n) => $n['tipoCodice'] === 'DPO'); $dpo = array_values($N)[0]['persona'] ?? '';
    $S[] = ['titolo' => '1. Titolare del trattamento', 'blocchi' => [da_tab(['Voce', 'Valore'], [['Titolare', "$azn, in persona del legale rappresentante"], ['Responsabile della protezione dei dati (DPO)', $dpo ?: 'non nominato nel programma (se previsto, registrarlo in Personale → Organigramma e nomine)']]), da_txt($az, 'all_dpo'),
        da_p('Il registro è generato dal programma: gli archivi e le categorie di dati di ogni trattamento sono ricavati dalla struttura del database e dalle funzioni attive; finalità, destinatari e tempi di conservazione hanno un testo proposto che il titolare verifica e può modificare. Ogni modifica genera una nuova revisione di questo allegato.')]];
    $TUTTE = FUNZIONI + FUNZIONI_STRADE; $i = 1;
    foreach (DOCAZ_TRATTAMENTI as $cod => $t) {
        [$nome, $fin, $base, $int, $cat, $part, $dest, $cons, $tab, $funz] = $t;
        $arch = [];
        foreach ($tab as $x) { if (!tabella_esiste($x)) continue; $c = docaz_campi($x); $arch[] = docaz_etichetta($x) . ($c ? ' (dati ' . implode('; ', array_map(fn($k, $v) => "$k: " . implode(', ', $v), array_keys($c), $c)) . ')' : ''); }
        $f = array_values(array_filter(array_map(fn($k) => $TUTTE[$k][0] ?? null, $funz)));
        $tf = da_txt($az, "tr_{$cod}_finalita"); $td = da_txt($az, "tr_{$cod}_destinatari"); $tc = da_txt($az, "tr_{$cod}_conservazione");
        if ($tf['proposto']) $tf['testo'] = $fin; if ($td['proposto']) $td['testo'] = $dest; if ($tc['proposto']) $tc['testo'] = $cons;
        $S[] = ['titolo' => ($i + 1) . '. ' . $nome, 'blocchi' => [
            $tf, da_tab(['Voce', 'Contenuto'], [['Base giuridica', $base], ['Categorie di interessati', $int], ['Categorie di dati', $cat], ['Categorie particolari di dati', $part],
                ['Archivi del programma', $arch ? implode('; ', $arch) : '—'], ['Funzioni del programma', $f ? implode('; ', $f) : 'gestione degli utenti e del sistema'],
                ['Trasferimenti fuori dall\'Unione europea', 'Nessuno previsto (da verificare la localizzazione dei server dei fornitori)'], ['Misure di sicurezza', 'Allegato C']]),
            $td, $tc]];
        $i++;
    }
    $righe = [];
    foreach (DOCAZ_TRATTAMENTI as $t) foreach ($t[8] as $x) if (tabella_esiste($x)) $righe[$x] = [docaz_etichetta($x), docaz_fmt(docaz_n("SELECT COUNT(*) FROM `$x`"))];
    $S[] = ['titolo' => ($i + 1) . '. Consistenza degli archivi', 'blocchi' => [da_p('Righe presenti in ogni archivio alla data del documento (tutte le aziende).'), da_tab(['Archivio', 'Righe'], array_values($righe), true)]];
    $S[] = ['titolo' => ($i + 2) . '. Responsabili del trattamento (art. 28)', 'blocchi' => [da_p('Fornitori che trattano dati per conto dell\'azienda e da nominare responsabili, con la nomina archiviata nella gestione documentale:'),
        da_ul(['Hostinger: hosting del programma e del database.', 'Fornitore della casella email aziendale.', 'Record: servizio GPS dei mezzi.', 'Consulente del lavoro: elaborazione delle paghe.', 'Chi sviluppa e assiste il programma gestionale (accesso tecnico ai dati per manutenzione).',
            'GitHub conserva solo il codice sorgente, senza dati aziendali: non è responsabile del trattamento.'])]];
    return $S;
}

/* ================= ALL-C misure ================= */
function docaz_misure(int $az): array
{
    $min = (int)(config()['sessione_minuti'] ?? 240); $S = [];
    $S[] = ['titolo' => '1. Controllo degli accessi', 'blocchi' => [da_ul([
        'Ogni persona ha il suo utente: non si usano utenti condivisi; gli utenti non più necessari si disattivano (PR-16).',
        'Password di almeno 10 caratteri con lettere e numeri; la password iniziale è provvisoria e va cambiata al primo accesso.',
        'Le password sono salvate solo come impronta irreversibile (bcrypt), aggiornata automaticamente agli algoritmi più recenti; nessuno, nemmeno l\'amministratore, può leggerle.',
        'Secondo fattore per il gestionale: codice inviato per email, valido 10 minuti con 5 tentativi; il dispositivo si può ricordare per 30 giorni.',
        'Blocco per 15 minuti dopo 8 tentativi errati in 15 minuti.',
        "Chiusura della sessione dopo $min minuti di inattività; cookie di sessione solo su HTTPS, non leggibili dagli script, limitati al sito.",
        'App: accesso con utente e password, poi PIN di 6 cifre; 5 PIN errati azzerano l\'app; il telefono si scollega dopo 30 giorni senza uso e si può scollegare dall\'ufficio.'])]];
    $B = [da_ul(['Permessi per ruolo, azienda e divisione (nessun accesso, sola lettura, modifica), controllati sia nel menu sia dal server su ogni richiesta.',
        'Visibilità per area: chi è assegnato a un\'area vede solo personale, cantieri e programmazione della propria area.',
        'Documenti e campi sensibili del personale visibili solo con il permesso «dati sensibili».'])];
    $T = tabella_esiste('str_doc_tipi') ? db()->query("SELECT DISTINCT nome FROM str_doc_tipi WHERE sensibile = 1 AND azienda_id = $az ORDER BY nome")->fetchAll(PDO::FETCH_COLUMN) : [];
    if ($T) $B[] = da_p('Tipi di documento del personale sensibili: ' . implode(', ', $T) . '.');
    $cs = json_decode((string)impostazione('str_campi_sensibili_' . $az, ''), true); if (is_array($cs) && $cs) $B[] = da_p('Campi sensibili dell\'anagrafica: ' . implode(', ', array_map(fn($x) => str_replace('_', ' ', $x), $cs)) . '.');
    $chi = [];
    foreach (docaz_divisioni($az) as $d) { $P = permessi_div((int)$d['id']); $R = ruoli_div((int)$d['id']);
        $r = array_keys(array_filter($P, fn($x) => ($x['str_dip_sensibili'] ?? 'N') === 'M')); if ($r) $chi[] = $d['nome'] . ': ' . implode(', ', array_map(fn($x) => $R[$x] ?? $x, $r)); }
    $B[] = da_p('Ruoli con il permesso «dati sensibili»: ' . ($chi ? implode('; ', $chi) : 'nessuno') . ' (oltre all\'amministratore generale).');
    $S[] = ['titolo' => '2. Autorizzazioni e minimizzazione', 'blocchi' => $B];
    $S[] = ['titolo' => '3. Riservatezza e integrità', 'blocchi' => [da_ul([
        'Collegamento sempre cifrato (HTTPS con HSTS) e politica di sicurezza dei contenuti: la pagina esegue solo script del proprio server.',
        'Protezione dalle richieste contraffatte (token CSRF) e istruzioni preparate verso il database.',
        'File caricati con tipi ammessi e nomi casuali, in cartelle non raggiungibili dal web; i documenti si scaricano solo con i permessi sull\'oggetto a cui appartengono.',
        'Dati sul telefono cifrati con una chiave protetta dal PIN (PBKDF2 e AES-GCM): token, programmazione, invii in attesa, foto, documenti.',
        'Credenziali dei servizi esterni salvate cifrate nelle impostazioni, mai nel codice né su GitHub.',
        'Regole di integrità nel database (chiavi esterne, controlli) e controllo di integrità periodico.',
        'Consultazione diretta del database solo per l\'amministratore generale, in sola lettura, escluse password, token e impostazioni.'])]];
    $S[] = ['titolo' => '4. Disponibilità e ripristino', 'blocchi' => [da_ul([
        'Copie complete del database, cifrate con certificato (CMS, AES-256), prima di ogni modifica della struttura e di ogni azzeramento; si conservano le ultime 10; la chiave privata è fuori dal server.',
        'Copia dei file sostituiti a ogni pubblicazione (ultimi 20 rilasci); codice sorgente anche su GitHub.',
        'L\'app funziona senza rete e invia i dati appena possibile.'])]];
    $S[] = ['titolo' => '5. Tracciabilità e verifica', 'blocchi' => [da_ul([
        'Registro delle operazioni (accessi, modifiche rilevanti, pubblicazioni del programma, query sul database).',
        'Storico delle modifiche alle anagrafiche campo per campo; chi crea ogni record e quando.',
        'Tentativi di accesso falliti conservati un giorno; dispositivi ricordati scadono dopo 30 giorni.',
        'Ogni modifica del programma è provata prima della pubblicazione e documentata (PR-15).',
        'Il titolare verifica le misure almeno una volta l\'anno nel riesame (PR-18).'])]];
    $S[] = ['titolo' => '6. Misure organizzative', 'blocchi' => [da_ul([
        'Gli utenti sono autorizzati al trattamento nei limiti del proprio ruolo; l\'informativa e le istruzioni si pubblicano nell\'app con conferma di lettura.',
        'Posizione del telefono registrata solo al momento della timbratura, non in modo continuo.',
        'Contestazioni disciplinari e dati relativi alla salute archiviati solo come documenti sensibili.',
        'Fornitori nominati responsabili del trattamento (allegato B).']), da_txt($az, 'priv_breach')]];
    return $S;
}

/* ================= ALL-D informativa ================= */
function docaz_informativa(int $az): array
{
    $azn = docaz_azienda($az); $N = array_values(array_filter(nomine_elenco($az, null, true), fn($n) => $n['tipoCodice'] === 'DPO'));
    $dpo = $N ? ' Il responsabile della protezione dei dati è ' . $N[0]['persona'] . '.' : '';
    return [
        ['titolo' => 'Avvertenza', 'blocchi' => [da_p('Bozza generata dal programma sulla base dei trattamenti realmente svolti: va verificata e approvata da chi cura la privacy dell\'azienda prima della consegna. Una volta approvata si pubblica nell\'app con conferma di lettura.')]],
        ['titolo' => '1. Titolare del trattamento', 'blocchi' => [da_p("Titolare del trattamento è $azn, in persona del legale rappresentante.$dpo"), da_txt($az, 'all_dpo')]],
        ['titolo' => '2. Finalità e basi giuridiche', 'blocchi' => [da_tab(['Finalità', 'Base giuridica'], array_map(fn($t) => [$t[0] . ': ' . lcfirst($t[1]), $t[2]], array_filter(DOCAZ_TRATTAMENTI, fn($k) => in_array($k, ['per', 'pre', 'sic', 'org', 'gps', 'sis'], true), ARRAY_FILTER_USE_KEY)))]],
        ['titolo' => '3. Dati trattati', 'blocchi' => [da_ul(['Dati anagrafici e di contatto, dati del contratto, mansione, livello, documenti del personale.', 'Presenze, timbrature, ferie e permessi; la posizione del telefono solo nel momento in cui si timbra, per verificare il luogo di lavoro.',
            'Squadre, cantieri, ore e foto dei lavori, conferme di lettura dei documenti aziendali.', 'Posizione, percorsi e km dei mezzi aziendali tramite il sistema GPS, nei limiti dell\'art. 4 della Legge 300/1970.',
            'Dati relativi alla salute (idoneità, infortuni, categorie protette) solo quando previsto dalla legge, visibili solo al personale autorizzato.', 'Nome utente, accessi e operazioni nel programma e nell\'app, per la sicurezza del sistema.'])]],
        ['titolo' => '4. Modalità del trattamento', 'blocchi' => [da_p('I dati sono trattati con il programma gestionale aziendale e con l\'app «IGSA lavoro», da persone autorizzate ciascuna per le proprie mansioni, con le misure di sicurezza descritte nell\'allegato C (accessi personali con secondo fattore, permessi per ruolo, cifratura del collegamento, dei dati sul telefono e delle copie di sicurezza). Non sono usati sistemi di decisione automatizzata né di profilazione.')]],
        ['titolo' => '5. Destinatari', 'blocchi' => [da_p('I dati possono essere comunicati al consulente del lavoro, agli enti previdenziali e assistenziali, all\'amministrazione finanziaria, al medico competente, agli enti di formazione, ai committenti quando lo richiedono i contratti (elenco del personale in cantiere), ai fornitori che gestiscono per conto dell\'azienda hosting, posta e GPS, nominati responsabili del trattamento. I dati non sono diffusi né trasferiti fuori dall\'Unione europea.')]],
        ['titolo' => '6. Conservazione', 'blocchi' => [da_tab(['Dati', 'Periodo'], array_map(fn($t) => [$t[0], $t[7]], array_filter(DOCAZ_TRATTAMENTI, fn($k) => in_array($k, ['per', 'pre', 'sic', 'org', 'gps', 'sis'], true), ARRAY_FILTER_USE_KEY)))]],
        ['titolo' => '7. Diritti dell\'interessato', 'blocchi' => [da_p('L\'interessato può chiedere al titolare l\'accesso ai propri dati, la rettifica, la cancellazione nei limiti di legge, la limitazione e la portabilità, e può opporsi ai trattamenti basati sul legittimo interesse (artt. 15-22 GDPR). Può presentare reclamo al Garante per la protezione dei dati personali (www.garanteprivacy.it).')]],
        ['titolo' => '8. Natura del conferimento', 'blocchi' => [da_p('Il conferimento dei dati è necessario per la gestione del rapporto di lavoro e per gli obblighi di legge: senza i dati non è possibile instaurare o proseguire il rapporto.')]],
    ];
}
