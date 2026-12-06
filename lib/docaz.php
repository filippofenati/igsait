<?php
/**
 * Documentazione aziendale (v201): descrizione dell'organizzazione, del sistema informativo e delle misure per la privacy,
 * costruita ogni volta dai dati e dal codice del programma (senza intelligenza artificiale), per i documenti della qualità.
 * - Organizzazione: aziende e divisioni, organigrammi, nomine, ruoli e permessi, funzioni, flussi autorizzativi, procedure, app.
 * - Sistema informativo: hosting, linguaggi, moduli (dalla descrizione in testa a ogni file), database, rilasci e regole di sviluppo
 *   (da lib/modelli/rilasci.json, rigenerato dai documenti di GitHub a ogni rilascio), backup, integrazioni.
 * - Privacy e sicurezza: accesso e password, permessi, dati personali trattati (dalla struttura del database), misure tecniche,
 *   organizzazione privacy, bozza di informativa.
 * Le procedure sono descritte qui sotto (DOCAZ_PROCEDURE) e completate con la configurazione attuale (flussi, stati, tipi di documento).
 */
declare(strict_types=1);

/** Procedure: titolo, scopo, funzioni coinvolte, passi; «flusso» = tipo di flusso autorizzativo da descrivere, «stati» = costante degli stati, «generi» = tipi di documento del motore. */
const DOCAZ_PROCEDURE = [
    'ferie' => ['Richiesta di ferie e permessi', 'Chiedere, autorizzare e registrare ferie e permessi a ore del personale.', ['str_ferie', 'app_ferie'], [
        'Il dipendente chiede ferie (a giornate) o permessi (a ore) dall\'app IGSA lavoro o dal gestionale, scegliendo i giorni sul calendario.',
        'La richiesta diventa un documento numerato (tipo FER) e passa ai passi del flusso autorizzativo delle ferie della divisione: ogni passo riceve la notifica (campanella, app ed email).',
        'Chi autorizza approva o rifiuta; al rifiuto la richiesta si chiude, all\'ultima approvazione è autorizzata e il dipendente riceve la notifica.',
        'Il dipendente può rettificare o annullare la propria richiesta; ogni rettifica è una nuova revisione del documento.',
        'Le giornate autorizzate entrano nella rilevazione delle presenze come giustificativi (FE ferie, RO permessi a ore).',
        'Se sono previste scadenze per la richiesta delle ferie (per esempio quelle estive), l\'app avvisa il dipendente e, scaduto il termine, blocca l\'inizio del lavoro finché non le chiede.'],
        'flusso' => 'ferie', 'stati' => 'FERIE_STATI'],
    'rda' => ['Richiesta d\'acquisto (RdA)', 'Richiedere materiali e servizi, verificarne la disponibilità, confrontare le offerte e ordinare.', ['rda', 'rda_prezzi', 'listini_fornitori'], [
        'Chi ha la funzione compila la RdA con le righe (articolo dall\'anagrafica o descrizione libera, quantità, data di esecuzione) e la invia.',
        'La RdA segue i passi del flusso autorizzativo degli acquisti della divisione (verifica della disponibilità a magazzino, autorizzazioni per soglia d\'importo).',
        'Chi vede i prezzi indica i fornitori, inserisce le offerte e sceglie la migliore; per gli articoli con un listino fornitore in vigore il prezzo è proposto.',
        'Dalla RdA si generano l\'ordine al fornitore e, se il materiale è a magazzino, la lista di prelievo; ogni passaggio di stato e ogni messaggio è registrato nella RdA.'],
        'flusso' => 'acquisti', 'stati' => 'STATI_RDA'],
    'personale' => ['Richieste all\'ufficio personale, selezione e assunzione', 'Chiedere personale o la valutazione di un candidato, seguire selezione, proposta e lettera di assunzione.', ['str_selezione', 'str_hr', 'str_hr_autorizza'], [
        'Chi ha la funzione «richieste all\'ufficio personale» invia la richiesta (ricerca di personale o valutazione di un CV) indicando area, ruolo e numero di posti.',
        'L\'ufficio personale prende in carico la richiesta, inserisce i candidati, programma e registra i colloqui con l\'esito.',
        'Per il candidato idoneo prepara la proposta e la lettera di assunzione dai modelli; la lettera va autorizzata da chi ha la firma del datore di lavoro.',
        'Firmata la lettera, il candidato diventa dipendente (anagrafica unica) con i documenti allegati.'],
        'stati' => 'HR_STATI_RICHIESTA'],
    'contestazioni' => ['Contestazioni e provvedimenti disciplinari', 'Gestire in modo riservato le contestazioni e i provvedimenti disciplinari.', ['str_personale', 'str_dip_sensibili'], [
        'La contestazione, la risposta del dipendente e il provvedimento si archiviano nella scheda del dipendente con il tipo di documento «Contestazioni e provvedimenti disciplinari».',
        'Il tipo di documento è segnato come sensibile: lo vede solo chi ha il permesso «dati sensibili» del personale.',
        'Ogni caricamento, modifica e lettura dei documenti resta tracciato (chi e quando).']],
    'programmazione' => ['Programmazione delle squadre e presa in carico', 'Organizzare il lavoro del giorno: cantiere, persone, mezzi, ruoli di sicurezza, documenti.', ['str_programma', 'app_programmazione'], [
        'Il programmatore compone le squadre del giorno (cantiere, persone, mezzi e attrezzature, ruoli di sicurezza come il preposto) e il programma verifica documenti e abilitazioni (errori e avvisi).',
        'Validata la programmazione, ogni membro la vede nell\'app con i documenti della squadra e dei cantieri.',
        'Il preposto apre i documenti obbligatori e prende in carico la squadra; ogni presa in carico e ogni modifica dopo la presa in carico è nel registro.'],
        'generi' => ['programmazione']],
    'giornata' => ['Inizio e fine del lavoro, sicurezza e prestazione', 'Registrare la giornata di lavoro in cantiere.', ['app_timbratura', 'app_sicurezza', 'app_prestazione', 'str_prestazioni', 'str_controlroom'], [
        'Dall\'app il dipendente timbra l\'inizio del lavoro: se previsto compila i «3 minuti per la sicurezza» e la checklist; la posizione è registrata con la timbratura.',
        'A fine lavoro timbra la fine; senza rete le timbrature restano sul telefono e partono appena c\'è campo.',
        'Il caposquadra o il preposto compila il documento prestazione dalla programmazione (persone e ore, mezzi, attrezzature, materiali del furgone, foto).',
        'La control room verifica le ore confrontando prestazioni, timbrature e GPS dei mezzi e sceglie le ore valide per le presenze e le paghe.']],
    'anomalie' => ['Segnalazione di anomalie dei mezzi', 'Segnalare e risolvere i problemi ai mezzi.', ['str_anomalie', 'app_anomalie'], [
        'Chi rileva un problema lo segnala dall\'app o dal gestionale (targa, descrizione, foto, mezzo fermo sì/no); anche il GPS dei mezzi apre segnalazioni automatiche.',
        'Un mezzo segnalato fermo compare come errore nella programmazione delle squadre finché l\'anomalia non è risolta.',
        'Chi gestisce i mezzi prende in carico la segnalazione, annota l\'intervento e la chiude.'],
        'stati' => 'SQ_STATI_ANOMALIA'],
    'documenti_app' => ['Documenti importanti e conferma di lettura', 'Comunicare ordini di servizio, circolari e manuali con prova di lettura.', ['documenti', 'app_documenti', 'app_condividi'], [
        'I documenti delle categorie segnate «nell\'app» sono visibili agli operai nell\'app.',
        'Un documento nuovo blocca le altre funzioni dell\'app finché il dipendente non lo apre e conferma di averlo letto.',
        'Chi ha il permesso vede chi ha letto ogni documento e quando.']],
    'corsi' => ['Corsi, visite mediche e scadenze del personale', 'Programmare formazione e sorveglianza sanitaria e tenere sotto controllo le scadenze.', ['str_eventi', 'str_pagamenti', 'str_personale'], [
        'I documenti del personale (attestati, idoneità, patenti…) hanno validità e rinnovo per tipo: il programma calcola le scadenze.',
        'Corsi e visite si programmano nel calendario con i partecipanti, che ricevono l\'avviso; i costi si prendono dal listino del fornitore.',
        'A evento svolto si registrano gli esiti; l\'amministrazione dichiara pagati i corsi e prepara la prefatturazione.']],
    'magazzino' => ['Documenti di magazzino, acquisti e vendite', 'Gestire il ciclo dei documenti con evasione (ordini, DDT, fatture, liste di prelievo, carichi e scarichi).', ['str_documenti', 'str_magazzino', 'str_doc_config'], [
        'Ogni documento ha un tipo con ciclo (attivo, passivo, magazzino, interno) e le causali di magazzino che muovono le giacenze.',
        'Un documento può evadere, in tutto o in parte, quelli dei tipi indicati (per esempio il DDT evade l\'ordine); lo stato mostra cosa resta da evadere.',
        'I tipi di documento e le causali si configurano senza modificare il programma.'],
        'generi' => ['motore'], 'stati' => 'MD_STATI'],
    'listini' => ['Listini dei clienti e dei fornitori', 'Tenere i prezzi per articolo con la loro validità.', ['listini', 'listini_fornitori', 'str_contratti'], [
        'I listini (dei clienti e dei fornitori) hanno una testata con validità dal/al e righe per articolo.',
        'Per un fornitore lo stesso articolo non può avere due prezzi validi nello stesso periodo: un nuovo prezzo si inserisce come nuova versione del listino.',
        'Il codice con cui il fornitore chiama l\'articolo si indica nella scheda dell\'articolo.']],
    'nomine' => ['Nomine e organigramma della sicurezza', 'Tenere aggiornati organigrammi e nomine (RSPP, medico competente, RLS, addetti…).', ['organigramma'], [
        'Le nomine si registrano con persona, ambito (azienda o aree), data, scadenza e lettera firmata allegata.',
        'Il programma avvisa a 60 e 30 giorni dalla scadenza, il giorno stesso e una settimana dopo.',
        'Gli organigrammi della sicurezza per area mostrano da soli le persone con la nomina valida; i dipendenti li vedono nell\'app per le proprie aree.']],
];
/** Parole dei nomi dei campi che indicano dati personali: categoria => espressione regolare. */
const DOCAZ_DATI_PERSONALI = [
    'Identificativi' => '/^(cognome|nome|nominativo|codice_fiscale|data_nascita|luogo_nascita|sesso|cittadinanza(_id)?|matricola|documento_identita)$/',
    'Contatti' => '/^(email|pec|telefono|cellulare|indirizzo|residenza|domicilio|cap|citta|provincia)$/',
    'Economici' => '/^(iban|retribuzione|costo_orario|costo|stipendio|livello|ccnl_livello_id)$/',
    'Posizione' => '/^(lat|lon|latitudine|longitudine|posizione|coord)$/',
    'Accesso al sistema' => '/^(username|password_hash|token_hash|ultimo_accesso|ip)$/',
];
/** Archivi con dati di persone: tabella => nome; per quelli senza campi riconoscibili, la descrizione. */
const DOCAZ_TABELLE_PERSONALI = ['dipendenti' => 'Dipendenti', 'dipendenti_amm' => 'Dati amministrativi dei dipendenti', 'utenti' => 'Utenti del gestionale', 'org_esterni' => 'Persone esterne (organigramma e nomine)',
    'str_timbrature' => 'Timbrature', 'app_posizioni' => 'Posizioni inviate dall\'app', 'app_dispositivi' => 'Telefoni collegati all\'app', 'login_tentativi' => 'Tentativi di accesso falliti', 'str_hr_candidati' => 'Candidati',
    'contatti' => 'Contatti di clienti e fornitori', 'documenti_personale' => ['Documenti del personale', 'attestati, idoneità, contratti, buste paga; alcuni tipi sono sensibili'],
    'pers_ferie' => ['Ferie e permessi', 'richieste di ferie e permessi con i giorni e le approvazioni'], 'nomine' => ['Nomine', 'incarichi della sicurezza e della privacy con date e lettere firmate']];

/* ---------- blocchi del documento ---------- */
function da_p(string $t): array { return ['t' => 'p', 'testo' => $t]; }
function da_ul(array $L): array { return ['t' => 'ul', 'voci' => array_values($L)]; }
function da_tab(array $int, array $righe): array { return ['t' => 'tab', 'int' => $int, 'righe' => array_values($righe)]; }
function da_h(string $t): array { return ['t' => 'h', 'testo' => $t]; }

/** Documento completo per l'azienda indicata. */
function docaz_dati(int $az): array
{
    $azn = (string)db()->query("SELECT nome FROM aziende WHERE id = $az")->fetchColumn();
    return ['azienda' => $azn, 'generato' => gmdate('Y-m-d H:i:s'), 'versione' => VERSIONE_WEB, 'schema' => SCHEMA_VERSIONE,
        'capitoli' => [docaz_organizzazione($az), docaz_tecnica(), docaz_privacy($az)]];
}

/* ================= 1. organizzazione ================= */
function docaz_organizzazione(int $az): array
{
    $S = [];
    // aziende, divisioni, aree
    $B = [];
    foreach (db()->query('SELECT a.id, a.nome FROM aziende a ORDER BY a.id')->fetchAll() as $a) {
        $D = db()->query('SELECT d.id, d.nome, d.codice, d.attivo, (SELECT COUNT(*) FROM aree x WHERE x.divisione_id = d.id) na, (SELECT COUNT(*) FROM utenti_accessi u WHERE u.divisione_id = d.id) nu FROM divisioni d WHERE d.azienda_id = ' . (int)$a['id'] . ' ORDER BY d.ordine, d.nome')->fetchAll();
        $B[] = da_h($a['nome']);
        $B[] = da_tab(['Divisione', 'Tipo', 'Aree', 'Utenti con accesso', 'Attiva'], array_map(fn($d) => [$d['nome'], TIPI_DIVISIONE[$d['codice']] ?? $d['codice'], (int)$d['na'], (int)$d['nu'], (int)$d['attivo'] ? 'sì' : 'no'], $D));
    }
    $ar = []; foreach (org_aree($az) as $x) $ar[$x['divisione']][] = $x['nome'];
    foreach ($ar as $dn => $L) $B[] = da_p("Aree di $dn: " . implode(', ', $L) . '.');
    $S[] = ['titolo' => 'Aziende, divisioni e aree', 'blocchi' => $B];
    // organigrammi
    $B = [];
    $sc = db()->query("SELECT s.*, a.nome an FROM org_schemi s LEFT JOIN aree a ON a.id = s.area_id WHERE s.azienda_id = $az ORDER BY s.tipo, a.nome")->fetchAll();
    if (!$sc) $B[] = da_p('Nessun organigramma ancora inserito (Personale → Organigramma e nomine).');
    foreach ($sc as $s) { $J = org_schema_json($s); $B[] = da_h($s['tipo'] === 'aziendale' ? 'Organigramma aziendale' : 'Organigramma della sicurezza · ' . $s['an']);
        $B[] = ['t' => 'albero', 'nodi' => $J['nodi']]; }
    $S[] = ['titolo' => 'Organigrammi', 'blocchi' => $B];
    // nomine
    $N = nomine_elenco($az, null, true);
    $S[] = ['titolo' => 'Nomine in vigore', 'blocchi' => $N ? [da_tab(['Nomina', 'Persona', 'Vale per', 'Dal', 'Scadenza'], array_map(fn($n) => [$n['tipo'], $n['persona'] . ($n['esterno'] ? ' (esterno' . ($n['qualifica'] ? ', ' . $n['qualifica'] : '') . ')' : ''),
        $n['ambito'] === 'azienda' ? 'tutta l\'azienda' : implode(', ', array_column($n['aree'], 'nome')), docaz_d($n['dataNomina']), $n['scadenza'] ? docaz_d($n['scadenza']) : '—'], $N))] : [da_p('Nessuna nomina registrata.')]];
    // ruoli e responsabilità
    $B = [da_p('Ogni utente ha un ruolo per azienda e divisione; il ruolo stabilisce per ogni funzione nessun accesso, sola lettura o modifica. I ruoli «solo app» entrano solo dall\'app IGSA lavoro. L\'amministratore generale ha accesso a tutto.')];
    foreach (db()->query("SELECT d.id, d.nome, d.codice FROM divisioni d WHERE d.azienda_id = $az AND d.attivo = 1 ORDER BY d.ordine")->fetchAll() as $d) {
        $P = permessi_div((int)$d['id']); $R = ruoli_div((int)$d['id']); $F = funzioni_div_attive((int)$d['id'], $d['codice']);
        $SA = colonna_esiste('ruoli_div', 'solo_app') ? ruoli_solo_app((int)$d['id']) : [];
        $nu = []; foreach (db()->query('SELECT ruolo, COUNT(*) n FROM utenti_accessi WHERE divisione_id = ' . (int)$d['id'] . ' GROUP BY ruolo') as $x) $nu[$x['ruolo']] = (int)$x['n'];
        $righe = [];
        foreach ($R as $c => $nome) {
            $m = []; $l = []; $app = [];
            foreach ($F as $k => [$lab, $tipo]) { $v = $P[$c][$k] ?? 'N'; if ($v === 'N') continue;
                if ($tipo === 'app') { if ($v === 'M') $app[] = preg_replace('/^App IGSA lavoro: /', '', $lab); continue; }
                if ($tipo === 'azione') { if ($v === 'M') $m[] = $lab; continue; }
                if ($v === 'M') $m[] = $lab; else $l[] = $lab; }
            $righe[] = [$nome . (in_array($c, $SA, true) ? ' (solo app)' : ''), $nu[$c] ?? 0, $m ? implode('; ', $m) : '—', $l ? implode('; ', $l) : '—', $app ? implode('; ', $app) : '—'];
        }
        $B[] = da_h($d['nome']); $B[] = da_tab(['Ruolo', 'Utenti', 'Modifica', 'Sola lettura', 'App'], $righe);
    }
    $S[] = ['titolo' => 'Ruoli e responsabilità', 'blocchi' => $B];
    // funzioni
    $B = [da_p('Funzioni del programma per area, con le divisioni in cui sono attive.')];
    $DV = db()->query("SELECT id, nome, codice FROM divisioni WHERE azienda_id = $az AND attivo = 1 ORDER BY ordine")->fetchAll(); $TUTTE = FUNZIONI + FUNZIONI_STRADE;
    foreach (FUNZ_AREE as $area => $L) {
        $righe = [];
        foreach ($L as $k) { if (!isset($TUTTE[$k])) continue; $dove = array_column(array_filter($DV, fn($d) => funzione_attiva((int)$d['id'], $d['codice'], $k)), 'nome');
            $righe[] = [$TUTTE[$k][0], $dove ? implode(', ', $dove) : 'non attiva']; }
        if ($righe) { $B[] = da_h($area); $B[] = da_tab(['Funzione', 'Attiva in'], $righe); }
    }
    $S[] = ['titolo' => 'Funzioni', 'blocchi' => $B];
    // flussi
    $B = [da_p('I flussi autorizzativi stabiliscono i passi di approvazione di richieste d\'acquisto, ferie e altre richieste: per ogni passo i ruoli che agiscono, le azioni possibili e le eventuali soglie d\'importo.')];
    foreach (docaz_flussi($az) as $f) { $B[] = da_h(docaz_tipo_flusso($f['tipo']) . ' · ' . $f['dn']); $B[] = docaz_passi($f['passi'], $f['div']); }
    $S[] = ['titolo' => 'Flussi autorizzativi', 'blocchi' => $B];
    // procedure
    $B = [];
    foreach (DOCAZ_PROCEDURE as $k => $p) {
        [$tit, $scopo, $fun, $passi] = $p;
        $B[] = da_h($tit); $B[] = da_p('Scopo: ' . $scopo);
        $fl = array_values(array_filter(array_map(fn($f) => $TUTTE[$f][0] ?? null, $fun)));
        if ($fl) $B[] = da_p('Funzioni del programma coinvolte: ' . implode('; ', $fl) . '.');
        $B[] = ['t' => 'ol', 'voci' => $passi];
        if (!empty($p['flusso'])) foreach (docaz_flussi($az, $p['flusso']) as $f) { $B[] = da_p('Flusso in uso · ' . $f['dn'] . ':'); $B[] = docaz_passi($f['passi'], $f['div']); }
        if ($k === 'ferie') { $c = ferie_cfg($az); $reg = array_map(fn($r) => 'ferie di ' . docaz_mese((int)($r['mese'] ?? 0)) . ' da chiedere entro il ' . preg_replace('/^(\d\d)-(\d\d)$/', '$2/$1', (string)($r['entro'] ?? '')), (array)($c['regole'] ?? []));
            $B[] = da_p(!empty($c['attivo']) ? 'Scadenze per la richiesta delle ferie: ' . ($reg ? implode('; ', $reg) : 'nessuna') . '.' : 'Scadenze per la richiesta delle ferie: non attive.'); }
        if (!empty($p['stati']) && defined($p['stati'])) $B[] = da_p('Stati: ' . implode(' → ', array_values(constant($p['stati']))) . '.');
        if (!empty($p['generi'])) { $T = db()->query("SELECT codice, nome, ciclo, evadibile_da FROM md_tipi WHERE azienda_id = $az AND attivo = 1 AND genere IN ('" . implode("','", $p['generi']) . "') ORDER BY ordine")->fetchAll();
            if ($T) $B[] = da_tab(['Codice', 'Tipo di documento', 'Ciclo', 'Evade'], array_map(fn($t) => [$t['codice'], $t['nome'], $t['ciclo'], $t['evadibile_da'] ? str_replace(',', ', ', $t['evadibile_da']) : '—'], $T)); }
    }
    $S[] = ['titolo' => 'Procedure', 'blocchi' => $B];
    // app
    $B = [da_p('L\'app «IGSA lavoro» (Android, anche dal browser del telefono) è lo strumento degli operai e dei capisquadra. Si entra con utente e password; poi un PIN di 6 cifre protegge l\'app e i dati salvati sul telefono, che sono cifrati. Funziona anche senza rete: le operazioni partono appena c\'è campo.')];
    $va = preg_match('/const VERSIONE = "([\d.]+)"/', (string)@file_get_contents(__DIR__ . '/../app/app.js'), $m) ? $m[1] : '';
    $nd = (int)db()->query("SELECT COUNT(*) FROM app_dispositivi WHERE revocato IS NULL AND azienda_id = $az")->fetchColumn();
    $B[] = da_p("Versione attuale: $va. Telefoni attivi: $nd.");
    $B[] = da_ul(array_map(fn($k) => preg_replace('/^App IGSA lavoro: /', '', FUNZIONI_STRADE[$k][0]), array_keys(array_filter(FUNZIONI_STRADE, fn($x) => $x[1] === 'app'))));
    $S[] = ['titolo' => 'Applicazione per il telefono', 'blocchi' => $B];
    return ['titolo' => 'Organizzazione aziendale', 'sezioni' => $S];
}
function docaz_tipo_flusso(string $t): string { return ['acquisti' => 'Richieste d\'acquisto', 'ferie' => 'Ferie e permessi', 'hr' => 'Selezione e assunzioni'][$t] ?? ucfirst($t); }
/** Flussi dell'azienda: quelli salvati e, per le divisioni con le ferie, quello delle ferie (anche se proposto dal programma). */
function docaz_flussi(int $az, ?string $tipo = null): array
{
    $out = [];
    foreach (db()->query("SELECT f.*, d.nome dn FROM flussi f JOIN divisioni d ON d.id = f.divisione_id WHERE d.azienda_id = $az ORDER BY d.ordine, f.tipo")->fetchAll() as $f)
        $out[$f['divisione_id'] . '|' . $f['tipo']] = ['tipo' => $f['tipo'], 'div' => (int)$f['divisione_id'], 'dn' => $f['dn'], 'passi' => json_decode((string)$f['passi'], true) ?: []];
    if (function_exists('ferie_flusso')) foreach (db()->query("SELECT id, nome, codice FROM divisioni WHERE azienda_id = $az AND attivo = 1 ORDER BY ordine")->fetchAll() as $d)
        if (!isset($out[$d['id'] . '|ferie']) && funzione_attiva((int)$d['id'], $d['codice'], 'str_ferie'))
            $out[$d['id'] . '|ferie'] = ['tipo' => 'ferie', 'div' => (int)$d['id'], 'dn' => $d['nome'] . ' (proposto dal programma)', 'passi' => ferie_flusso((int)$d['id'])];
    return array_values(array_filter($out, fn($f) => $tipo === null || $f['tipo'] === $tipo));
}
function docaz_passi(array $P, int $div): array
{
    $R = ruoli_div($div);
    return da_tab(['Passo', 'Ruoli', 'Azioni', 'Note'], array_map(function ($p, $i) use ($R) {
        $sog = ($p['sogliaMin'] ?? null) !== null || ($p['sogliaMax'] ?? null) !== null ? ' (importo ' . (($p['sogliaMin'] ?? null) !== null ? 'da ' . number_format((float)$p['sogliaMin'], 2, ',', '.') . ' € ' : '') . (($p['sogliaMax'] ?? null) !== null ? 'fino a ' . number_format((float)$p['sogliaMax'], 2, ',', '.') . ' €' : '') . ')' : '';
        return [($i + 1) . '. ' . ($p['nome'] ?? '') . $sog, implode(', ', array_map(fn($r) => $R[$r] ?? $r, (array)($p['ruoli'] ?? []))) ?: '—', implode(', ', (array)($p['azioni'] ?? [])) ?: '—', (string)($p['note'] ?? '')];
    }, $P, array_keys($P)));
}
function docaz_d(?string $d): string { return $d ? date('d/m/Y', strtotime($d)) : ''; }
function docaz_mese(int $m): string { return ['', 'gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre'][$m] ?? (string)$m; }

/* ================= 2. sistema informativo ================= */
function docaz_rilasci(): array { $j = json_decode((string)@file_get_contents(__DIR__ . '/modelli/rilasci.json'), true); return is_array($j) ? $j : []; }
function docaz_tecnica(): array
{
    $S = []; $pdo = db(); $root = dirname(__DIR__); $J = docaz_rilasci();
    $db = $pdo->query('SELECT VERSION() v, @@character_set_database cs, @@collation_database co')->fetch();
    $S[] = ['titolo' => 'Hosting e infrastruttura', 'blocchi' => [da_tab(['Voce', 'Valore'], [
        ['Indirizzo', ($_SERVER['HTTP_HOST'] ?? '') ?: (impostazione('url_pubblico', '') ?: '—')],
        ['Hosting', 'Hostinger (hosting condiviso), server web ' . (($_SERVER['SERVER_SOFTWARE'] ?? '') ?: 'n.d.')],
        ['Linguaggio lato server', 'PHP ' . PHP_VERSION . ' (tipi stretti)'],
        ['Database', 'MariaDB ' . preg_replace('/-.*/', '', (string)$db['v']) . ", caratteri {$db['cs']}, ordinamento {$db['co']}, orari in UTC"],
        ['Collegamento', 'solo HTTPS (HSTS), politica di sicurezza dei contenuti (CSP) sulla pagina'],
        ['Posta elettronica', 'invio tramite ' . ((config()['email']['modo'] ?? 'php') === 'smtp' ? 'server SMTP' : 'funzione di posta del server') . '; lettura delle caselle per le richieste da email (IMAP)'],
        ['Versione del programma', VERSIONE_WEB . ' · schema del database ' . SCHEMA_VERSIONE]])]];
    // architettura e moduli
    $mod = [];
    foreach (glob("$root/lib/*.php") ?: [] as $f) { $t = (string)file_get_contents($f);
        $d = preg_match('#/\*\*(.*?)\*/#s', $t, $m) ? trim(preg_replace('/\s*\n\s*\*\s?/', ' ', "\n" . $m[1])) : '';
        $d = preg_replace('/\s+/', ' ', strtok(preg_replace('/ - /', "\n", $d), "\n") ?: ''); $mod[] = [basename($f), mb_substr($d, 0, 220), substr_count($t, "\n")]; }
    $cont = fn(array $F) => array_sum(array_map(fn($f) => is_file($f) ? substr_count((string)file_get_contents($f), "\n") : 0, $F));
    $rS = $cont(array_merge(["$root/api.php", "$root/aggiorna.php"], glob("$root/lib/*.php") ?: [])); $rC = $cont(["$root/assets/app.js", "$root/assets/app.css", "$root/index.html"]); $rA = $cont(glob("$root/app/*.js") ?: []);
    $S[] = ['titolo' => 'Architettura e linguaggi', 'blocchi' => [
        da_ul(['Applicazione web a pagina unica: una pagina (HTML, CSS e JavaScript senza framework) che chiama un\'interfaccia JSON (api.php) sul server.',
            'Logica del server in PHP, divisa in moduli (cartella lib), con accesso al database solo tramite istruzioni preparate.',
            'App per il telefono «IGSA lavoro»: pagina web per smartphone impacchettata come app Android con Capacitor; il file di installazione (APK) è compilato da GitHub Actions a ogni versione.',
            'Librerie esterne, salvate sul server: SheetJS xlsx 0.18.5 (Excel), pdf-lib 1.17.1 (PDF), Leaflet 1.9.4 (mappe, con OpenStreetMap).',
            "Righe di codice: server $rS, pagina $rC, app $rA."]),
        da_h('Moduli del server'), da_tab(['File', 'Descrizione', 'Righe'], $mod)]];
    // database
    $n = $pdo->query("SELECT SUM(TABLE_TYPE = 'BASE TABLE') t, SUM(TABLE_TYPE = 'VIEW') v, SUM(DATA_LENGTH + INDEX_LENGTH) b FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()")->fetch();
    $fk = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE()")->fetchColumn();
    $ck = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE()")->fetchColumn();
    $S[] = ['titolo' => 'Database', 'blocchi' => [da_tab(['Voce', 'Valore'], [['Tabelle', (int)$n['t']], ['Viste', (int)$n['v']], ['Collegamenti (chiavi esterne)', $fk], ['Controlli sui valori', $ck], ['Dimensione', number_format((float)$n['b'] / 1048576, 1, ',', '.') . ' MB'], ['Versione dello schema', SCHEMA_VERSIONE]]),
        da_ul(['Le regole dei dati sono anche nel database: chiavi esterne (cosa succede alla cancellazione), controlli sui valori, campi calcolati; il programma traduce i blocchi del database in messaggi chiari.',
            'Ogni record principale registra chi l\'ha creato e quando; le modifiche alle anagrafiche hanno lo storico campo per campo.',
            'Le modifiche alla struttura sono migrazioni numerate, eseguite in automatico una volta sola (con un blocco contro le esecuzioni parallele), che non distruggono dati: ciò che si toglie viene archiviato.',
            'La struttura completa è documentata in docs/DATABASE.md su GitHub e si consulta in Amministrazione → Database.'])]];
    // rilasci e sviluppo
    $B = [];
    if ($J) {
        $B[] = da_p('Codice sorgente su GitHub (' . ($J['repo'] ?? 'filippofenati/igsait') . '): ' . ($J['commit'] ?? '') . '. Ogni versione è un commit con l\'etichetta «vNNN»; i resoconti delle versioni sono in docs/RESOCONTI.md, i dettagli tecnici in docs/SVILUPPI.md.');
        if (!empty($J['rilasci'])) $B[] = da_tab(['Versione', 'Data', 'Contenuto'], array_map(fn($r) => [$r['versione'], $r['data'], $r['titolo']], array_slice($J['rilasci'], 0, 40)));
        if (!empty($J['app'])) { $B[] = da_h('Versioni dell\'app'); $B[] = da_tab(['App', 'Rilascio', 'Data', 'Novità'], array_map(fn($r) => [$r[0], $r[1], $r[2], $r[3]], array_slice($J['app'], 0, 20))); }
    } else $B[] = da_p('Elenco dei rilasci non ancora disponibile sul server (si genera dai documenti di GitHub al prossimo rilascio).');
    $B[] = da_h('Processo di rilascio');
    $B[] = da_ul(['Ogni sviluppo si prova prima su una copia del database di produzione (prove automatiche dal browser), poi si pubblica.',
        'Prima di ogni modifica della struttura si fa una copia cifrata del database; la pubblicazione dei file verifica l\'impronta di ciascun file e conserva una copia dei file sostituiti.',
        'La pubblicazione remota usa una chiave che si genera in Amministrazione, scade dopo 14 giorni senza uso e a ogni uso avvisa gli amministratori per email.',
        'Dopo la pubblicazione si controllano il registro degli errori e il controllo di integrità; poi si aggiornano la documentazione e GitHub.']);
    if (!empty($J['regole'])) { $B[] = da_h('Regole di sviluppo e stile'); foreach ($J['regole'] as $sez) { $B[] = da_p($sez['titolo']); $B[] = da_ul($sez['voci']); } }
    $S[] = ['titolo' => 'Rilasci e stile di sviluppo', 'blocchi' => $B];
    // backup
    $dir = cartella_allegati() . '/backup_db'; $L = glob("$dir/db_*.sql.gz*") ?: []; rsort($L);
    $S[] = ['titolo' => 'Backup e continuità', 'blocchi' => [da_ul([
        'Copia completa del database prima di ogni modifica della struttura, prima di ogni azzeramento di dati e su richiesta; si conservano le ultime 30.',
        'Le copie sono cifrate (standard CMS, AES-256) con un certificato: sul server c\'è solo la parte pubblica, la chiave privata è conservata fuori dal server.',
        'Copie presenti: ' . count($L) . ($L ? ', l\'ultima del ' . date('d/m/Y H:i', filemtime($L[0])) . ' (UTC)' . (str_ends_with($L[0], '.p7m') ? ', cifrata' : '') : '') . '.',
        'Prima di ogni sostituzione di file del programma si conserva una copia dei file sostituiti; i dati tolti dalle migrazioni si archiviano cifrati.'])]];
    // integrazioni
    $I = [];
    if (impostazione('prj_sync_token', '') !== '' || tabella_esiste('prj_rec')) $I[] = ['Project (gestionale contabile)', 'lettura delle tabelle di Project tramite un programma sul server dell\'ufficio; importazione di anagrafiche, articoli, analitica'];
    if (impostazione('str_record_1', '') !== '' || tabella_esiste('str_gps')) $I[] = ['Record (GPS dei mezzi)', 'posizioni, km e presenza dei mezzi sul cantiere; allarmi del localizzatore'];
    $I[] = ['Open-Meteo', 'meteo del giorno del cantiere (dati pubblici dei servizi meteorologici)'];
    $I[] = ['OpenStreetMap', 'mappe dei cantieri e dei punti della segnaletica'];
    if (impostazione('age_utente', '') !== '') $I[] = ['AGE di Autostrade per l\'Italia', 'consultazione dell\'area riservata del committente'];
    if (impostazione('posta_in', '') !== '' || impostazione('posta_in_1', '') !== '') $I[] = ['Caselle email', 'lettura delle richieste che arrivano per email'];
    $S[] = ['titolo' => 'Integrazioni', 'blocchi' => [da_tab(['Sistema', 'Uso'], $I)]];
    return ['titolo' => 'Sistema informativo', 'sezioni' => $S];
}

/* ================= 3. privacy e sicurezza ================= */
function docaz_privacy(int $az): array
{
    $S = []; $min = (int)(config()['sessione_minuti'] ?? 240); $azn = (string)db()->query("SELECT nome FROM aziende WHERE id = $az")->fetchColumn();
    $S[] = ['titolo' => 'Accesso e password', 'blocchi' => [da_ul([
        'Ogni persona ha il suo utente: non si usano utenti condivisi. Gli utenti non più necessari si disattivano.',
        'Password di almeno 10 caratteri con lettere e numeri; la password data dall\'ufficio è provvisoria e va cambiata al primo accesso.',
        'Le password sono salvate solo come impronta irreversibile (bcrypt), aggiornata in automatico agli algoritmi più recenti; nessuno, nemmeno l\'amministratore, può leggerle.',
        'Accesso al gestionale con secondo fattore: un codice inviato per email, valido 10 minuti e con 5 tentativi; il dispositivo si può ricordare per 30 giorni.',
        'Dopo 8 tentativi sbagliati in 15 minuti l\'accesso si blocca per 15 minuti.',
        "La sessione si chiude dopo $min minuti di inattività; i cookie di sessione sono protetti (solo HTTPS, non leggibili dagli script, stesso sito).",
        'App del telefono: accesso con utente e password, poi PIN di 6 cifre; i dati sul telefono sono cifrati con una chiave protetta dal PIN (PBKDF2 e AES-GCM); 5 PIN sbagliati azzerano l\'app; il telefono si scollega dopo 30 giorni senza uso e si può scollegare dall\'ufficio.'])]];
    // permessi e dati sensibili
    $B = [da_ul(['I permessi sono per ruolo, azienda e divisione (nessun accesso, sola lettura, modifica) e valgono sia per il menu sia per il server.',
        'Chi lavora in un\'area vede solo i dati della propria area dove previsto (personale, cantieri, programmazione).',
        'I documenti del personale di tipo sensibile e i campi sensibili dell\'anagrafica si vedono solo con il permesso «dati sensibili».'])];
    $T = tabella_esiste('str_doc_tipi') ? db()->query("SELECT nome FROM str_doc_tipi WHERE sensibile = 1 ORDER BY nome")->fetchAll(PDO::FETCH_COLUMN) : [];
    if ($T) $B[] = da_p('Tipi di documento del personale sensibili: ' . implode(', ', array_unique($T)) . '.');
    $cs = json_decode((string)impostazione('str_campi_sensibili_' . $az, ''), true); if (is_array($cs) && $cs) $B[] = da_p('Campi sensibili dell\'anagrafica dei dipendenti: ' . implode(', ', array_map(fn($x) => str_replace('_', ' ', $x), $cs)) . '.');
    $chi = [];
    foreach (db()->query("SELECT d.id, d.nome, d.codice FROM divisioni d WHERE d.azienda_id = $az AND d.attivo = 1")->fetchAll() as $d) { $P = permessi_div((int)$d['id']); $R = ruoli_div((int)$d['id']);
        $r = array_keys(array_filter($P, fn($x) => ($x['str_dip_sensibili'] ?? 'N') === 'M')); if ($r) $chi[] = $d['nome'] . ': ' . implode(', ', array_map(fn($x) => $R[$x] ?? $x, $r)); }
    if ($chi) $B[] = da_p('Ruoli con il permesso «dati sensibili»: ' . implode('; ', $chi) . ' (oltre all\'amministratore generale).');
    $S[] = ['titolo' => 'Permessi e dati sensibili', 'blocchi' => $B];
    // dati personali trattati: dalla struttura del database
    $righe = [];
    foreach (DOCAZ_TABELLE_PERSONALI as $t => $nome) { if (!tabella_esiste($t)) continue;
        $n = (int)db()->query("SELECT COUNT(*) FROM `$t`")->fetchColumn();
        if (is_array($nome)) { $righe[] = [$nome[0], ucfirst($nome[1]), $n]; continue; }
        $C = db()->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = " . db()->quote($t))->fetchAll(PDO::FETCH_COLUMN); $cat = [];
        foreach ($C as $c) foreach (DOCAZ_DATI_PERSONALI as $k => $re) if (preg_match($re, $c)) $cat[$k][] = str_replace('_', ' ', preg_replace('/_id$/', '', $c));
        if (!$cat) continue;
        $righe[] = [$nome, implode('; ', array_map(fn($k, $v) => "$k: " . implode(', ', $v), array_keys($cat), $cat)), $n];
    }
    $S[] = ['titolo' => 'Dati personali trattati', 'blocchi' => [da_p('Elenco ricavato dalla struttura del database (tabelle con dati di persone e campi riconosciuti).'), da_tab(['Archivio', 'Dati', 'Righe'], $righe),
        da_p('Dati di posizione: posizione del telefono al momento della timbratura (non un tracciamento continuo) e posizione dei mezzi aziendali dal GPS. Dati relativi alla salute: solo come documenti sensibili del personale (visite mediche, infortuni, categorie protette).')]];
    $S[] = ['titolo' => 'Misure tecniche', 'blocchi' => [da_ul([
        'Collegamento sempre cifrato (HTTPS con HSTS) e politica di sicurezza dei contenuti: la pagina carica script solo dal proprio server.',
        'Protezione dalle richieste contraffatte (token CSRF) e istruzioni preparate verso il database; i file caricati hanno tipi ammessi e nomi casuali, le cartelle riservate non sono raggiungibili dal web.',
        'Copie del database cifrate, con la chiave privata fuori dal server.',
        'Credenziali dei servizi esterni salvate cifrate nelle impostazioni, mai nel codice né su GitHub.',
        'Registro delle operazioni (accessi, modifiche, pubblicazioni, query sul database) e storico delle modifiche alle anagrafiche; chi crea ogni record è registrato.',
        'La consultazione diretta del database (solo amministratore generale) è in sola lettura ed esclude password, token e impostazioni.',
        'I tentativi di accesso falliti si cancellano dopo un giorno; i dispositivi ricordati scadono dopo 30 giorni.'])]];
    // organizzazione privacy
    $N = array_filter(nomine_elenco($az, null, true), fn($n) => in_array($n['tipoCodice'], ['DPO', 'DDL', 'RSPP'], true));
    $B = [da_p("Titolare del trattamento: $azn, nella persona del suo legale rappresentante.")];
    $dpo = array_values(array_filter($N, fn($n) => $n['tipoCodice'] === 'DPO'));
    $B[] = da_p($dpo ? 'Responsabile della protezione dei dati (DPO): ' . $dpo[0]['persona'] . '.' : 'Responsabile della protezione dei dati (DPO): non nominato nel programma (se previsto, registrarlo in Nomine).');
    $nu = (int)db()->query("SELECT COUNT(DISTINCT u.id) FROM utenti u JOIN utenti_accessi a ON a.utente_id = u.id JOIN divisioni d ON d.id = a.divisione_id WHERE u.attivo = 1 AND d.azienda_id = $az")->fetchColumn();
    $B[] = da_p("Persone autorizzate al trattamento: gli utenti attivi del programma ($nu), ciascuno con i permessi del suo ruolo (capitolo «Ruoli e responsabilità»).");
    $B[] = da_p('Fornitori che trattano dati per conto dell\'azienda (da nominare responsabili del trattamento): fornitore dell\'hosting (Hostinger), GitHub (solo codice, senza dati), servizi di posta elettronica, Record (GPS dei mezzi) e chi sviluppa e assiste il programma.');
    $S[] = ['titolo' => 'Organizzazione della privacy', 'blocchi' => $B];
    $S[] = ['titolo' => 'Bozza di informativa per i dipendenti e gli utenti dell\'app', 'blocchi' => [da_p('Bozza generata dai dati del programma: va verificata da chi cura la privacy dell\'azienda prima di essere usata.'),
        da_p("Titolare del trattamento è $azn. " . ($dpo ? 'Il responsabile della protezione dei dati è ' . $dpo[0]['persona'] . '. ' : '') . 'I dati personali dei dipendenti e dei collaboratori sono trattati per la gestione del rapporto di lavoro: organizzazione e programmazione del lavoro, presenze, ferie e permessi, sicurezza sul lavoro (formazione, sorveglianza sanitaria, nomine), gestione dei mezzi e delle attrezzature, adempimenti amministrativi e fiscali.'),
        da_p('Dati trattati: dati anagrafici e di contatto, dati del rapporto di lavoro, presenze e timbrature, documenti del personale; la posizione del telefono solo al momento della timbratura; la posizione dei mezzi aziendali; dati relativi alla salute solo quando previsto dalla legge (idoneità, infortuni, categorie protette), visibili solo al personale autorizzato.'),
        da_p('Base giuridica: esecuzione del contratto di lavoro, obblighi di legge (lavoro, sicurezza, fisco), legittimo interesse del datore di lavoro alla sicurezza e all\'organizzazione, nei limiti della normativa sul controllo a distanza.'),
        da_p('I dati sono trattati con il programma aziendale e l\'app «IGSA lavoro», con le misure descritte in questo documento, da persone autorizzate e da fornitori nominati responsabili; non sono diffusi. Sono conservati per la durata del rapporto e per i tempi previsti dalla legge.'),
        da_p('L\'interessato può chiedere accesso, rettifica, cancellazione nei limiti di legge, limitazione e opposizione, e può presentare reclamo al Garante per la protezione dei dati personali.')]];
    return ['titolo' => 'Privacy e sicurezza', 'sezioni' => $S];
}
