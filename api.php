<?php
declare(strict_types=1);
define('PREVISTO', 1);
// errori gravi (file incompleto, memoria, ecc.): risposta comunque in JSON, con la causa, invece di una pagina vuota
register_shutdown_function(function () {
    $e = error_get_last();
    if (!$e || !in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true) || headers_sent()) return;
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['errore' => 'Errore grave del server: ' . mb_substr((string)$e['message'], 0, 300) . ' (' . basename((string)$e['file']) . ':' . $e['line'] . ')'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
});
require __DIR__ . '/lib/core.php';

set_exception_handler(function (Throwable $e) {
    error_log('[previsto] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    try { if (db_in_transazione()) db()->rollBack(); } catch (Throwable $x) {}
    $msg = 'Errore interno del server.';
    if ($e instanceof RuntimeException && str_contains($e->getMessage(), 'config.php')) $msg = $e->getMessage();
    $st400 = false;
    if ($e instanceof PDOException && ($vm = vincolo_messaggio($e)) !== null) { $msg = $vm; $st400 = true; }
    elseif ($e instanceof PDOException && $e->getCode() === '23000') {
        $m = $e->getMessage();
        if (str_contains($m, 'Duplicate entry') && preg_match("/Duplicate entry '([^']*)'/", $m, $x)) $msg = 'Valore già usato da un altro record (' . mb_substr(str_replace('-', ' ', $x[1]), 0, 80) . '): i codici devono essere unici. Operazione non eseguita.';
        elseif (str_contains($m, 'Cannot delete or update a parent row')) $msg = 'Il record è usato da altri dati e non si può eliminare: disattivalo, oppure elimina prima ciò che lo usa.';
        elseif (str_contains($m, 'Cannot add or update a child row')) $msg = 'Il dato fa riferimento a un record che non esiste (forse eliminato nel frattempo): ricarica la pagina e riprova.';
        else $msg = 'Dato duplicato o collegato ad altri record: operazione non eseguita.';
    }
    // all'amministratore si mostra anche il dettaglio tecnico, per capire subito la causa
    try { $cu = utente_corrente(); if ($cu && ($cu['ruolo'] ?? '') === 'admin') $msg .= ' Dettaglio: ' . mb_substr($e->getMessage(), 0, 300) . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')'; } catch (Throwable $x) {}
    try { if (!db_in_transazione()) registra('errore', mb_substr(($_GET['a'] ?? '') . ': ' . $e->getMessage(), 0, 250)); } catch (Throwable $x) {}
    json_out(['errore' => $msg], $st400 ? 400 : 500);
});

if (is_file(__DIR__ . '/install.php') && !is_file(__DIR__ . '/installato.lock')) {
    errore('Installazione non completata: apri install.php.', 503);
}

// app degli operai: autenticata dal token del telefono, senza la sessione del gestionale
if (str_starts_with((string)($_GET['a'] ?? ''), 'app_')) { aggiorna_schema(); app_api((string)$_GET['a']); exit; }
avvia_sessione();
aggiorna_schema();
$a = (string)($_GET['a'] ?? '');
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($metodo === 'POST') { if (!in_array($a, ['dip_doc_upload', 'prjc_sync'], true)) verifica_csrf(); }   // la timbratura dal link personale è autenticata dal link
elseif ($metodo !== 'GET') errore('Metodo non consentito.', 405);
$GET_OK = ['md_cantieri', 'cpa_dati', 'cpa_contratto', 'cpa_rate', 'fi_dati', 'fi_img', 'fi_test', 'fi_scheda', 'fi_file', 'fi_refresh', 'fi_refresh_stampa', 'fi_domande', 'fi_domanda', 'docaz_dati', 'dbs_struttura', 'org_dati', 'org_schema', 'lf_dati', 'lf_listino', 'lf_articoli', 'funzdiv_dati', 'sto_dati', 'sto_rapportino', 'sto_proposta', 'ferie_dati', 'ferie_doc', 'appu_dati', 'appdoc_letture', 'sqt_dati', 'gas_dati', 'gas_movimenti', 'gas_senza_mezzo', 'gas_consumi', 'gas_mezzo_storico', 'gas_bilancio', 'gas_adempimento', 'tabelle_base', 'prjc_corse', 'prjc_corsa_righe', 'prjc_registro', 'prjc_sync', 'prjc_stato', 'prjc_dati', 'prjc_agente_scarica', 'dip_doc_upload', 'str_eventi_scadenze_mz', 'str_mz_dati', 'str_mz', 'rec_v2_stato', 'menu_cfg', 'aut_elenco', 'sg_pkm', 'sg_dati', 'sg_doc', 'sg_righe', 'prog_apri', 'prog_log', 'md_voci', 'md_dati', 'md', 'md_stampa', 'md_config', 'tb_allegato', 'anom_dati', 'prog_dati', 'prog_cantieri', 'prog_stampa', 'prog_mia', 'sic_elenco', 'sic_pdf', 'timbra', 'tb_dati', 'tb_cantieri', 'tb_link', 'mag_dati', 'mag_giacenze', 'cr_verifica', 'rec_cfg', 'presenze', 'sic_scheda', 'hr_dati', 'hr_cv_cerca', 'hr_lettera', 'hr_lettera_stampa', 'hr_lettera_word', 'hr_pacchetto', 'hr_doc', 'hr_modulo_file', 'hr_modello', 'str_forn_listino', 'str_eventi_dati', 'str_eventi_scadenze', 'str_eventi_stampa', 'str_corsi', 'str_rp_stampa', 'str_pers_dati', 'str_dip', 'str_ods_stampa', 'str_tariffe', 'str_costi_cantieri', 'str_costi_cantiere', 'str_costi_giorno', 'str_costi_data', 'md_con_dest', 'str_risorse', 'str_prestazioni', 'str_prestazione', 'str_prezzi', 'str_listino', 'posta_config', 'posta_arrivo', 'posta_eml', 'storico', 'integrita', 'deploy_stato', 'contratti_report', 'contratti_report_dest', 'acc_aree', 'anag_dati', 'all_elenco', 'rda_dati', 'rda', 'notifiche', 'str_dati', 'flusso_divisione', 'acc_struttura', 'acc_permessi', 'acc_flusso', 'documenti', 'contratti', 'contratto', 'contratto_word', 'modello_contratto', 'segnalazioni', 'segnalazione', 'preventivi', 'preventivo', 'preventivo_word', 'modello_preventivo', 'prj_stato', 'prj_movimenti', 'confronto', 'costi_mensili', 'paghe', 'permessi', 'me', 'dati', 'mese', 'utenti', 'registro', 'budget', 'richieste', 'rapportini', 'allegato', 'riepilogo_extra', 'azzera_conteggio', 'documenti_cliente', 'listini', 'rendiconto', 'rate', 'analitica'];
if (!in_array($a, $GET_OK, true) && $metodo !== 'POST') errore('Metodo non consentito.', 405);
if ($metodo === 'POST') storico_apri($a);   // storico delle modifiche alle anagrafiche

$ADMIN = ['admin'];

switch ($a) {

/* ================= autenticazione ================= */
case 'me':
    $u = utente_corrente();
    if ($u && !empty($_SESSION['azienda']) && !in_array((int)$_SESSION['azienda'], array_map(fn($a) => (int)$a['id'], aziende_utente($u)), true)) { $_SESSION['azienda'] = 0; $_SESSION['divisione'] = 0; }
    if ($u && empty($_SESSION['azienda']) && count($l = aziende_utente($u)) === 1) $_SESSION['azienda'] = (int)$l[0]['id'];
    if ($u) $u = scegli_divisione_unica($u);
    json_out(['utente' => $u ? pubblico($u) : null, 'csrf' => $_SESSION['csrf'], 'nomeApp' => nome_app(), 'versione' => VERSIONE_APP]);

case 'azienda_scegli':
    $u = richiedi();
    $id = (int)(input()['aziendaId'] ?? 0);
    if (!in_array($id, array_map(fn($a) => (int)$a['id'], aziende_utente($u)), true)) errore('Non sei abilitato a lavorare su questa azienda.', 403);
    $_SESSION['azienda'] = $id;
    $_SESSION['divisione'] = 0;
    registra('azienda', nome_azienda($id));
    $u = scegli_divisione_unica(utente_corrente(true));
    json_out(['ok' => true, 'utente' => pubblico($u)]);

case 'divisione_scegli':
    $u = richiedi();
    $id = (int)(input()['divisioneId'] ?? 0);
    $az = (int)($_SESSION['azienda'] ?? 0);
    if (!in_array($id, array_map(fn($d) => (int)$d['id'], divisioni_utente($u, $az)), true)) errore('Non sei abilitato a lavorare in questa divisione.', 403);
    $_SESSION['divisione'] = $id;
    divisione_corrente(true);
    $u = utente_corrente(true);
    registra('divisione', nome_azienda($az) . ' · ' . (divisione_corrente()['nome'] ?? ''));
    json_out(['ok' => true, 'utente' => pubblico($u)]);

case 'login':
    $in = input();
    $user = testo($in['username'] ?? '', 60, true, 'utente');
    $pass = (string)($in['password'] ?? '');
    $ip = ip_client();
    db()->exec("DELETE FROM login_tentativi WHERE ts < (UTC_TIMESTAMP() - INTERVAL 1 DAY)");
    $st = db()->prepare("SELECT COUNT(*) n FROM login_tentativi WHERE (ip = ? OR username = ?) AND ts > (UTC_TIMESTAMP() - INTERVAL 15 MINUTE)");
    $st->execute([$ip, $user]);
    if ((int)$st->fetch()['n'] >= 8) errore('Troppi tentativi non riusciti. Riprova tra 15 minuti.', 429);
    $st = db()->prepare('SELECT * FROM utenti WHERE username = ?');
    $st->execute([$user]);
    $u = $st->fetch();
    if (!$u || !password_verify($pass, $u['password_hash']) || (int)$u['attivo'] !== 1) {
        db()->prepare('INSERT INTO login_tentativi (ip, username, ts) VALUES (?, ?, UTC_TIMESTAMP())')->execute([$ip, $user]);
        usleep(400000);
        errore('Nome utente o password non corretti.', 401);
    }
    if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
        db()->prepare('UPDATE utenti SET password_hash = ? WHERE id = ?')->execute([password_hash($pass, PASSWORD_DEFAULT), $u['id']]);
    }
    if (utente_solo_app($u)) errore('Il tuo utente entra solo dall\'app «IGSA lavoro» sul telefono, non dal gestionale.', 403);
    // secondo fattore: codice via email (salvo dispositivo ricordato)
    if (due_fattori_attivo()) {
        if (dispositivo_fidato((int)$u['id'])) { completa_login($u, $user); }
        if (trim((string)$u['email']) === '') {
            if ($u['ruolo'] !== 'admin') errore('Per accedere serve un indirizzo email associato al tuo utente: contatta l\'amministratore.', 403);
            completa_login($u, $user, 'Attenzione: il tuo utente non ha un indirizzo email, quindi l\'accesso a due fattori non è attivo. Inseriscilo nella scheda Utenti.');
        }
        $codice = invia_codice($u);
        $out = ['otp' => true, 'email' => maschera_email($u['email'])];
        if (!empty(config()['mostra_codice_test'])) $out['codiceTest'] = $codice;
        json_out($out);
    }
    completa_login($u, $user);

case 'verifica_otp':
    $in = input();
    $p = $_SESSION['otp'] ?? null;
    if (!$p) errore('Codice scaduto: rifai l\'accesso con utente e password.', 401);
    if (time() > $p['scade']) { unset($_SESSION['otp']); errore('Il codice è scaduto (valido 10 minuti): rifai l\'accesso.', 401); }
    $cod = preg_replace('/\D/', '', (string)($in['codice'] ?? ''));
    if (!hash_equals($p['hash'], hash_hmac('sha256', $cod, $_SESSION['csrf'] . $p['uid']))) {
        $_SESSION['otp']['tentativi'] = ++$p['tentativi'];
        db()->prepare('INSERT INTO login_tentativi (ip, username, ts) VALUES (?, ?, UTC_TIMESTAMP())')->execute([ip_client(), $p['username']]);
        if ($p['tentativi'] >= 5) { unset($_SESSION['otp']); errore('Troppi codici errati: rifai l\'accesso.', 401); }
        errore('Codice non corretto. Tentativi rimasti: ' . (5 - $p['tentativi']) . '.');
    }
    $st = db()->prepare('SELECT * FROM utenti WHERE id = ? AND attivo = 1');
    $st->execute([$p['uid']]);
    $u = $st->fetch();
    if (!$u) errore('Utente non attivo.', 401);
    unset($_SESSION['otp']);
    if (!empty($in['ricorda'])) ricorda_dispositivo((int)$u['id']);
    completa_login($u, $u['username']);

case 'reinvia_otp':
    $p = $_SESSION['otp'] ?? null;
    if (!$p) errore('Rifai l\'accesso con utente e password.', 401);
    if (time() - $p['inviato'] < 60) errore('Attendi un minuto prima di chiedere un nuovo codice.');
    $st = db()->prepare('SELECT * FROM utenti WHERE id = ? AND attivo = 1');
    $st->execute([$p['uid']]);
    $u = $st->fetch();
    if (!$u) errore('Utente non attivo.', 401);
    $codice = invia_codice($u);
    json_out(['ok' => true, 'codiceTest' => !empty(config()['mostra_codice_test']) ? $codice : null]);

case 'logout':
    if (utente_corrente()) registra('logout');
    $_SESSION = [];
    session_regenerate_id(true);
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    json_out(['ok' => true, 'csrf' => $_SESSION['csrf']]);

case 'cambia_password':
    $u = richiedi();
    $in = input();
    $st = db()->prepare('SELECT password_hash FROM utenti WHERE id = ?');
    $st->execute([$u['id']]);
    if (!password_verify((string)($in['attuale'] ?? ''), $st->fetch()['password_hash'])) errore('La password attuale non è corretta.');
    $nuova = (string)($in['nuova'] ?? '');
    controlla_password($nuova);
    db()->prepare('UPDATE utenti SET password_hash = ?, cambio_password = 0 WHERE id = ?')->execute([password_hash($nuova, PASSWORD_DEFAULT), $u['id']]);
    db()->prepare('DELETE FROM dispositivi_fidati WHERE utente_id = ?')->execute([$u['id']]);
    registra('cambio_password');
    json_out(['ok' => true]);

/* ================= lettura dati ================= */
case 'dati':
    $u = richiedi_programma('facility', 'L');
    // anagrafiche complete a chi vede anagrafiche o contabilità
    $admin = puo($u, 'anagrafiche') || puo($u, 'listini') || puo($u, 'rate') || puo($u, 'analitica') || puo($u, 'preventivi') || puo($u, 'segnalazioni') || puo($u, 'contratti');
    [$w, $p] = filtro_area($u, 'k');
    $st = db()->prepare("SELECT k.*, c.ragione_sociale, a.nome AS area, s.nome AS servizio, d.nome AS destinazione, cf.ragione_sociale AS cliente_fatt, az.nome AS azienda, f.nome AS frequenza, f.mesi AS freq_mesi
        FROM v_cantieri_facility k JOIN clienti c ON c.id = k.cliente_id LEFT JOIN clienti cf ON cf.id = k.cliente_fatt_id LEFT JOIN frequenze_fatturazione f ON f.id = k.frequenza_id
        LEFT JOIN aziende az ON az.id = k.azienda_id LEFT JOIN aree a ON a.id = k.area_id LEFT JOIN servizi s ON s.id = k.servizio_id LEFT JOIN destinazioni d ON d.id = k.destinazione_id WHERE $w ORDER BY c.ragione_sociale, k.id_riga");
    $st->execute($p);
    $cant = [];
    $cliVisibili = [];
    foreach ($st as $r) {
        $cliVisibili[(int)$r['cliente_id']] = true;
        $cant[] = ['id' => (int)$r['id'], 'idRiga' => (int)$r['id_riga'], 'clienteId' => (int)$r['cliente_id'], 'cliente' => $r['ragione_sociale'],
            'cantiere' => $r['nome'], 'inizio' => $r['inizio'] ?? '', 'fine' => $r['fine'] ?? '', 'gestione' => $r['gestione_festivi'],
            'ore' => json_decode($r['ore'], true), 'versione' => (int)$r['versione'], 'aggiornato' => $r['aggiornato'], 'aggiornatoDa' => $r['aggiornato_da'],
            'areaId' => $r['area_id'] === null ? 0 : (int)$r['area_id'], 'area' => $r['area'] ?? '', 'tipologia' => $r['tipologia'],
            'servizioId' => $r['servizio_id'] === null ? 0 : (int)$r['servizio_id'], 'servizio' => $r['servizio'] ?? '',
            'destinazioneId' => $r['destinazione_id'] === null ? 0 : (int)$r['destinazione_id'], 'destinazione' => $r['destinazione'] ?? '', 'codiceProject' => $r['codice_project'] ?? '', 'cdcProject' => $r['cdc_project'] ?? '',
            'note' => $r['note'] ?? '', 'clienteFattId' => (int)($r['cliente_fatt_id'] ?? 0), 'clienteFatt' => $r['cliente_fatt'] ?? '',
            'aziendaId' => (int)($r['azienda_id'] ?? 0), 'azienda' => $r['azienda'] ?? ''];
        if ($admin) $cant[count($cant) - 1] += ['canoneMensile' => $r['canone_mensile'] === null ? null : (float)$r['canone_mensile'], 'frequenzaId' => (int)($r['frequenza_id'] ?? 0),
            'frequenza' => $r['frequenza'] ?? '', 'fatturazione' => $r['fatturazione'], 'contoRicavoId' => (int)($r['conto_ricavo_id'] ?? 0)];
    }
    if ($admin) {
        $clienti = db()->query("SELECT c.*, (SELECT COUNT(*) FROM v_cantieri_facility k WHERE k.cliente_id = c.id) AS n_cantieri,
            (SELECT COUNT(*) FROM v_documenti_cliente d WHERE d.cliente_id = c.id) AS n_documenti,
            (SELECT MIN(d.data_rinnovo) FROM v_documenti_cliente d WHERE d.cliente_id = c.id AND d.data_rinnovo >= (UTC_DATE() - INTERVAL 60 DAY)) AS prossimo_rinnovo
            FROM clienti c WHERE c.azienda_id = " . AZ() . " AND " . CLI_FACILITY . " ORDER BY ragione_sociale")->fetchAll();
        foreach ($clienti as &$c) { $c['n_documenti'] = (int)$c['n_documenti']; $c['id'] = (int)$c['id']; $c['attivo'] = (int)$c['attivo']; $c['versione'] = (int)$c['versione']; $c['n_cantieri'] = (int)$c['n_cantieri']; $c['note'] = $c['note'] ?? ''; }
        unset($c);
    } else {
        $clienti = [];
        if ($cliVisibili) {
            $ids = implode(',', array_map('intval', array_keys($cliVisibili)));
            foreach (db()->query("SELECT id, ragione_sociale, attivo FROM clienti WHERE id IN ($ids) ORDER BY ragione_sociale") as $c) {
                $clienti[] = ['id' => (int)$c['id'], 'ragione_sociale' => $c['ragione_sociale'], 'attivo' => (int)$c['attivo']];
            }
        }
    }
    $ass = []; $somm = [];
    $st = db()->prepare("SELECT s.assunzione_id, s.budget_id FROM assunzioni_sommati s JOIN v_assunzioni a ON a.id = s.assunzione_id JOIN v_cantieri_facility k ON k.id = a.cantiere_id WHERE $w");
    $st->execute($p);
    foreach ($st as $r) $somm[(int)$r['assunzione_id']][] = (int)$r['budget_id'];
    $st = db()->prepare("SELECT a.*, k.id_riga AS padre FROM v_assunzioni a JOIN v_cantieri_facility k ON k.id = a.cantiere_id WHERE $w ORDER BY a.id_riga");
    $st->execute($p);
    foreach ($st as $r) {
        $ass[] = ['id' => (int)$r['id'], 'idRiga' => (int)$r['id_riga'], 'idPadre' => (int)$r['padre'], 'cantiereId' => (int)$r['cantiere_id'], 'dipendenteId' => (int)$r['dipendente_id'],
            'dipendente' => $r['dipendente'], 'cantiereTesto' => $r['cantiere_testo'], 'inizio' => $r['inizio'] ?? '', 'fine' => $r['fine'] ?? '',
            'ore' => json_decode($r['ore'], true), 'budgetId' => (int)($r['budget_id'] ?? 0), 'sommati' => $somm[(int)$r['id']] ?? []];
    }
    // canoni (importi solo a chi vede anagrafiche/contabilità) e budget ore
    $canoni = [];
    $st = db()->prepare("SELECT cn.*, f.nome AS frequenza, (SELECT MAX(r.periodo_al) FROM rate_fatturazione r WHERE r.canone_id = cn.id) AS fatt_fino FROM canoni cn JOIN v_cantieri_facility k ON k.id = cn.cantiere_id LEFT JOIN frequenze_fatturazione f ON f.id = cn.frequenza_id WHERE $w ORDER BY cn.inizio IS NULL DESC, cn.inizio, cn.id");
    $st->execute($p);
    foreach ($st as $r) {
        $x = ['id' => (int)$r['id'], 'cantiereId' => (int)$r['cantiere_id'], 'contrattoId' => (int)($r['contratto_id'] ?? 0), 'descrizione' => $r['descrizione'], 'inizio' => $r['inizio'] ?? '', 'fine' => $r['fine'] ?? ''];
        if ($admin && puo($u, 'canoni_importi')) $x += ['importo' => $r['importo'] === null ? null : (float)$r['importo'], 'frequenzaId' => (int)($r['frequenza_id'] ?? 0), 'frequenza' => $r['frequenza'] ?? '',
            'fatturazione' => $r['fatturazione'], 'contoRicavoId' => (int)($r['conto_ricavo_id'] ?? 0), 'note' => $r['note'], 'fatturatoFino' => $r['fatt_fino'] ?? ''];
        $canoni[] = $x;
    }
    $budgetOre = [];
    $st = db()->prepare("SELECT b.* FROM budget_ore b JOIN v_cantieri_facility k ON k.id = b.cantiere_id WHERE $w ORDER BY b.id");
    $st->execute($p);
    foreach ($st as $r) $budgetOre[] = ['id' => (int)$r['id'], 'cantiereId' => (int)$r['cantiere_id'], 'canoneId' => (int)$r['canone_id'], 'descrizione' => $r['descrizione'],
        'inizio' => $r['inizio'] ?? '', 'fine' => $r['fine'] ?? '', 'ore' => json_decode($r['ore'], true), 'insiemeA' => (int)($r['insieme_a'] ?? 0)];
    $fest = db()->query("SELECT id, DATE_FORMAT(data,'%Y-%m-%d') AS data, descrizione, chiave_cantiere AS cantiere FROM festivi ORDER BY data")->fetchAll();
    foreach ($fest as &$f) $f['id'] = (int)$f['id'];
    unset($f);
    $aree = aree_divisione((int)(divisione_corrente()['id'] ?? 0));
    $st = db()->prepare('SELECT c.id, c.anno, c.numero, c.cliente_id, c.oggetto, c.stato, c.decorrenza, c.scadenza, c.cliente_fatt_id, c.magg_parziale, cf.ragione_sociale AS cliente_fatt FROM v_contratti c LEFT JOIN clienti cf ON cf.id = c.cliente_fatt_id WHERE c.azienda_id = ? ORDER BY c.anno DESC, c.numero DESC'); $st->execute([AZ()]);
    $contrBrevi = array_map(fn($r) => ['id' => (int)$r['id'], 'protocollo' => $r['numero'] . '/' . $r['anno'], 'clienteId' => (int)$r['cliente_id'], 'clienteFattId' => (int)($r['cliente_fatt_id'] ?? 0), 'clienteFatt' => $r['cliente_fatt'] ?? '', 'maggParziale' => $r['magg_parziale'] === null ? null : (float)$r['magg_parziale'], 'oggetto' => $r['oggetto'], 'stato' => $r['stato'],
        'decorrenza' => $r['decorrenza'] ?? '', 'scadenza' => $r['scadenza'] ?? ''], $st->fetchAll());
    $serv = array_map(fn($r) => ['id' => (int)$r['id'], 'nome' => $r['nome']], db()->query('SELECT id, nome FROM servizi ORDER BY nome')->fetchAll());
    $giust = array_map(fn($r) => ['id' => (int)$r['id'], 'codice' => $r['codice'], 'descrizione' => $r['descrizione'], 'tipo' => $r['tipo'], 'attivo' => (int)$r['attivo'], 'codicePaghe' => $r['codice_paghe'] ?? ''],
        db()->query('SELECT * FROM giustificativi ORDER BY codice')->fetchAll());
    if ($admin) {
        $dest = db()->query('SELECT d.*, (SELECT COUNT(*) FROM v_cantieri_facility k WHERE k.destinazione_id = d.id) AS n_cantieri FROM destinazioni d WHERE d.azienda_id = ' . AZ() . ' ORDER BY nome')->fetchAll();
        foreach ($dest as &$d) { $d['id'] = (int)$d['id']; $d['attivo'] = (int)$d['attivo']; $d['n_cantieri'] = (int)$d['n_cantieri']; $d['note'] = $d['note'] ?? ''; }
        unset($d);
        $dip = db()->query('SELECT d.id, d.nominativo, d.codice_fiscale, d.codice_project, d.attivo, d.stato, d.note, d.aggiornato, d.aggiornato_da FROM v_dipendenti_facility d WHERE d.azienda_id = ' . AZ() . ' ORDER BY nominativo')->fetchAll();
        $DC = dip_date_contratto(array_column($dip, 'id'));   // date di assunzione e cessazione (documenti del contratto, comuni a tutte le divisioni)
        foreach ($dip as &$d) { $d['id'] = (int)$d['id']; $d['attivo'] = (int)$d['attivo']; $d['codice_fiscale'] = $d['codice_fiscale'] ?? ''; $d['codice_project'] = $d['codice_project'] ?? ''; $d['note'] = $d['note'] ?? '';
            $d['dataAssunzione'] = $DC[$d['id']]['assunzione'] ?? ''; $d['dataCessazione'] = $DC[$d['id']]['cessazione'] ?? ''; }
        unset($d);
        $art = db()->query("SELECT a.*, t.categoria, t.codice = 'DPI' AS dpi FROM articoli a JOIN articoli_tipi t ON t.id = a.tipo_id WHERE a.azienda_id = " . AZ() . ' AND ' . in_div('articoli', 'a') . ' ORDER BY a.codice')->fetchAll();
        foreach ($art as &$x) { $x['id'] = (int)$x['id']; $x['attivo'] = (int)$x['attivo']; $x['note'] = $x['note'] ?? ''; $x['contoId'] = (int)($x['conto_id'] ?? 0); }
        unset($x);
    } else {
        $dest = [];
        foreach ($cant as $k) if ($k['destinazioneId']) $dest[$k['destinazioneId']] = ['id' => $k['destinazioneId'], 'nome' => $k['destinazione']];
        $dest = array_values($dest);
        $dip = array_map(fn($r) => ['id' => (int)$r['id'], 'nominativo' => $r['nominativo'], 'attivo' => 1, 'note' => $r['note'] ?? ''], db()->query('SELECT id, nominativo, note FROM v_dipendenti_facility WHERE attivo = 1 AND azienda_id = ' . AZ() . ' ORDER BY nominativo')->fetchAll());
        $art = [];
    }
    json_out(['canoni' => $canoni, 'budgetOre' => $budgetOre, 'clienti' => $clienti, 'cantieri' => $cant, 'assunzioni' => $ass, 'festivi' => $fest, 'aree' => $aree, 'contrattiBrevi' => $contrBrevi, 'servizi' => $serv, 'giustificativi' => $giust,
        'destinazioni' => $dest, 'dipendenti' => $dip, 'articoli' => $art,
        'ruoli' => ($dvc = divisione_corrente()) ? ruoli_div((int)$dvc['id']) : [],
        'aziende' => array_map(fn($r) => ['id' => (int)$r['id'], 'nome' => $r['nome'], 'codicePaghe' => $r['codice_paghe'] ?? ''], db()->query('SELECT id, nome, codice_paghe FROM aziende ORDER BY nome')->fetchAll()),
        'frequenze' => array_map(fn($r) => ['id' => (int)$r['id'], 'nome' => $r['nome'], 'mesi' => (int)$r['mesi']], db()->query('SELECT * FROM frequenze_fatturazione ORDER BY mesi, nome')->fetchAll()),
        'pianoConti' => $admin ? array_map(fn($r) => ['id' => (int)$r['id'], 'codice' => $r['codice'], 'descrizione' => $r['descrizione'], 'tipo' => $r['tipo'], 'attivo' => (int)$r['attivo'], 'uso' => $r['uso']],
            db()->query('SELECT * FROM piano_conti WHERE azienda_id = ' . AZ() . ' ORDER BY tipo DESC, codice')->fetchAll()) : [],
        'tipiAllegato' => array_map(fn($r) => ['id' => (int)$r['id'], 'nome' => $r['nome'], 'inFatturazione' => (int)$r['in_fatturazione'], 'attivo' => (int)$r['attivo'],
            'ambito' => $r['ambito'], 'campiContratto' => (int)$r['campi_contratto']], db()->query("SELECT * FROM doc_categorie WHERE divisione_id IS NULL AND padre_id IS NOT NULL AND ambito IN ('cliente', 'richiesta') ORDER BY ambito DESC, ordine, nome")->fetchAll()),
        'parametri' => puo($u, 'impostazioni') ? ['emailFatturazione' => impostazione('email_fatturazione', 'amministrazione@igsasrl.it')] : [], 'maggParziale' => magg_parziale_azienda()]);

case 'mese':
    $u = richiedi_perm('rilevazione', 'L');
    $y = (int)($_GET['anno'] ?? 0);
    $m = (int)($_GET['mese'] ?? 0);
    if ($y < 2000 || $y > 2100 || $m < 1 || $m > 12) errore('Mese non valido.');
    [$w, $p] = filtro_area($u, 'k');
    $base = array_merge($p, [$y, $m]);
    $stati = [];
    $st = db()->prepare("SELECT s.* FROM stato_mese s JOIN v_cantieri_facility k ON k.id = s.cantiere_id WHERE $w AND s.anno = ? AND s.mese = ?");
    $st->execute($base);
    foreach ($st as $r) $stati[] = ['cantiereId' => (int)$r['cantiere_id'], 'stato' => $r['stato'], 'snapshot' => $r['snapshot'] ? json_decode($r['snapshot'], true) : null,
        'aggiornato' => $r['aggiornato'], 'aggiornatoDa' => $r['aggiornato_da']];
    $righe = [];
    $st = db()->prepare("SELECT r.* FROM v_righe_mese r JOIN v_cantieri_facility k ON k.id = r.cantiere_id WHERE $w AND r.anno = ? AND r.mese = ? ORDER BY r.id");
    $st->execute($base);
    foreach ($st as $r) $righe[] = ['id' => (int)$r['id'], 'cantiereId' => (int)$r['cantiere_id'], 'dipendente' => $r['dipendente'], 'note' => $r['note'], 'budgetId' => (int)($r['budget_id'] ?? 0)];
    $celle = [];
    $st = db()->prepare("SELECT c.cantiere_id, c.riga, c.giorno, c.valore FROM v_celle_manuali c JOIN v_cantieri_facility k ON k.id = c.cantiere_id WHERE $w AND c.anno = ? AND c.mese = ?");
    $st->execute($base);
    foreach ($st as $r) $celle[] = [(int)$r['cantiere_id'], $r['riga'], (int)$r['giorno'], $r['valore']];
    $da = sprintf('%04d-%02d-01', $y, $m);
    $st = db()->prepare("SELECT dipendente, DATE_FORMAT(data,'%Y-%m-%d') AS data, codice FROM v_assenze_giornata WHERE azienda_id = ? AND data BETWEEN ? AND LAST_DAY(?)");
    $st->execute([AZ(), $da, $da]);
    $assenze = $st->fetchAll();
    $coll = [];
    $st = db()->prepare("SELECT c.cantiere_id, c.riga, c.giorno, r.id AS rid, r.stato, q.id AS qid, q.anno AS qanno, q.numero, q.oggetto, s.id AS sid, s.anno AS sanno, s.numero AS snum, s.oggetto AS sogg
        FROM collegamenti_extra c JOIN v_rapportini r ON r.id = c.rapportino_id LEFT JOIN v_richieste_extra q ON q.id = r.richiesta_id LEFT JOIN v_segnalazioni s ON s.id = r.segnalazione_id
        JOIN v_cantieri_facility k ON k.id = c.cantiere_id WHERE $w AND c.anno = ? AND c.mese = ?");
    $st->execute($base);
    foreach ($st as $r) $coll[] = ['cantiereId' => (int)$r['cantiere_id'], 'riga' => $r['riga'], 'giorno' => (int)$r['giorno'], 'rapportinoId' => (int)$r['rid'],
        'stato' => $r['stato'], 'richiestaId' => (int)$r['qid'], 'segnalazioneId' => (int)$r['sid'],
        'numero' => $r['qid'] ? sprintf('%d/%03d', $r['qanno'], $r['numero']) : sprintf('S%d/%03d', $r['sanno'], $r['snum']), 'oggetto' => $r['qid'] ? $r['oggetto'] : ($r['sogg'] ?? ''), 'segnalazione' => !$r['qid']];
    json_out(['anno' => $y, 'mese' => $m, 'stati' => $stati, 'righe' => $righe, 'celle' => $celle, 'assenze' => $assenze, 'collegamenti' => $coll]);

/* ================= previsto del mese: celle, righe, stato ================= */
case 'cella_salva':
    $u = richiedi_perm('rilevazione', 'M');
    $in = input();
    [$c, $y, $m] = cantiere_mese_modificabile($u, $in);
    $g = (int)($in['giorno'] ?? 0);
    if ($g < 1 || $g > giorni_mese($y, $m)) errore('Giorno non valido.');
    $riga = (string)($in['riga'] ?? '');
    $dip = norm_nome(nome_riga((int)$c['id'], $y, $m, $riga));
    $data = sprintf('%04d-%02d-%02d', $y, $m, $g);
    $st = db()->prepare("SELECT r.id FROM collegamenti_extra ce JOIN v_rapportini r ON r.id = ce.rapportino_id WHERE ce.cantiere_id = ? AND ce.anno = ? AND ce.mese = ? AND ce.riga = ? AND ce.giorno = ? AND r.stato IN ('fatturabile','fatturato')");
    $st->execute([$c['id'], $y, $m, $riga, $g]);
    if ($st->fetch()) errore('Queste ore sono collegate a un rapportino già mandato in fatturazione: non si possono modificare.', 409);
    $val = $in['valore'] ?? null;
    $avviso = '';
    $pdo = db();
    $pdo->beginTransaction();
    $tok = $val === null ? null : interpreta_valore((string)$val);
    // un valore diverso da un giustificativo di giornata cancella l'eventuale assenza del giorno (vale per tutti i cantieri)
    $didR = riga_dipendente_id($riga);
    $st = $pdo->prepare('SELECT codice FROM v_assenze_giornata WHERE dipendente_id = ? AND data = ? AND azienda_id = ?');
    $st->execute([$didR, $data, AZ()]);
    $assPrima = $st->fetch()['codice'] ?? null;
    if ($assPrima && (!$tok || $tok['tipo'] !== 'giornata')) {
        $pdo->prepare('DELETE FROM assenze_giornata WHERE dipendente_id = ? AND data = ? AND azienda_id = ?')->execute([$didR, $data, AZ()]);
        $pdo->prepare('DELETE FROM ore_registro WHERE id IN (SELECT id FROM (SELECT c.id FROM v_celle_manuali c WHERE c.dipendente = ? AND c.anno = ? AND c.mese = ? AND c.giorno = ? AND c.valore = ? AND c.cantiere_id IN (SELECT id FROM v_cantieri_facility WHERE azienda_id = ?)) z)')->execute([$dip, $y, $m, $g, $assPrima, AZ()]);
        $avviso = "$assPrima del " . sprintf('%02d/%02d', $g, $m) . " tolto da tutti i cantieri di questo dipendente.";
    }
    if ($tok === null) {
        ore_cella_scrivi((int)$c['id'], $riga, $data, null, $u['username']);
    } else {
        ore_cella_scrivi((int)$c['id'], $riga, $data, (string)$tok['valore'], $u['username']);
        if ($tok['tipo'] === 'giornata') {
            if ($didR) $pdo->prepare('INSERT INTO assenze_giornata (dipendente_id, data, codice, aggiornato, aggiornato_da, azienda_id) VALUES (?, ?, ?, UTC_TIMESTAMP(), ?, ?)
                ON DUPLICATE KEY UPDATE codice = VALUES(codice), aggiornato = UTC_TIMESTAMP(), aggiornato_da = VALUES(aggiornato_da)')
                ->execute([$didR, $data, $tok['valore'], $u['username'], AZ()]);
            $bloccati = cantieri_bloccati_dipendente($dip, $y, $m, (int)$c['id']);
            $avviso = $tok['valore'] . ' riportato su tutti i cantieri del dipendente in quel giorno.'
                . ($bloccati ? ' Non riportato nei cantieri già inseriti/controllati: ' . implode(', ', $bloccati) . '.' : '');
        }
    }
    $pdo->commit();
    if ($tok && $tok['tipo'] !== 'ore_lavorate') registra('giustificativo', "$dip $data {$tok['valore']} - {$c['nome']}");
    json_out(['ok' => true, 'avviso' => $avviso]);

case 'riga_mese_salva':
    $u = richiedi_perm('rilevazione', 'M');
    $in = input();
    [$c, $y, $m] = cantiere_mese_modificabile($u, $in);
    $did = dipendente_id_da_nome(testo($in['dipendente'] ?? '', 160, true, 'Dipendente'), $u['username']);
    $dip = nome_dipendente($did);
    $note = testo($in['note'] ?? '', 255, false, 'Note');
    $bud = (int)($in['budgetId'] ?? 0) ?: null;   // riga di budget su cui conta il dipendente (budget separati)
    if ($bud) { $st = db()->prepare('SELECT COUNT(*) FROM budget_ore WHERE id = ? AND cantiere_id = ?'); $st->execute([$bud, $c['id']]); if (!(int)$st->fetchColumn()) errore('Riga di budget non valida per questo cantiere.'); }
    $id = (int)($in['id'] ?? 0);
    if ($id) {
        $st = db()->prepare('UPDATE righe_mese SET dipendente_id = ?, note = ?, budget_id = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ? AND cantiere_id = ? AND anno = ? AND mese = ?');
        $st->execute([$did, $note, $bud, $u['username'], $id, $c['id'], $y, $m]);
        ore_allinea_righe((int)$c['id']);
    } else {
        db()->prepare('INSERT INTO righe_mese (cantiere_id, anno, mese, dipendente_id, note, budget_id, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$c['id'], $y, $m, $did, $note, $bud, $u['username']]);
        $id = (int)db()->lastInsertId();
        registra('riga_aggiunta', "$dip - {$c['nome']} ($m/$y)");
    }
    json_out(['ok' => true, 'id' => $id]);

case 'riga_mese_elimina':
    $u = richiedi_perm('rilevazione', 'M');
    $in = input();
    [$c, $y, $m] = cantiere_mese_modificabile($u, $in);
    $id = (int)($in['id'] ?? 0);
    $st = db()->prepare("SELECT COUNT(*) n FROM collegamenti_extra ce JOIN v_rapportini r ON r.id = ce.rapportino_id WHERE ce.cantiere_id = ? AND ce.anno = ? AND ce.mese = ? AND ce.riga = ? AND r.stato IN ('fatturabile','fatturato')");
    $st->execute([$c['id'], $y, $m, 'x' . $id]);
    if ((int)$st->fetch()['n'] > 0) errore('La riga ha ore collegate a un rapportino mandato in fatturazione: non può essere eliminata.');
    db()->prepare('DELETE FROM collegamenti_extra WHERE cantiere_id = ? AND anno = ? AND mese = ? AND riga = ?')->execute([$c['id'], $y, $m, 'x' . $id]);
    pulisci_rapportini_vuoti();
    db()->prepare("DELETE FROM ore_registro WHERE origine = 'rilevazione' AND cantiere_id = ? AND YEAR(data) = ? AND MONTH(data) = ? AND riga = ?")->execute([$c['id'], $y, $m, 'x' . $id]);
    db()->prepare('DELETE FROM righe_mese WHERE id = ? AND cantiere_id = ? AND anno = ? AND mese = ?')->execute([$id, $c['id'], $y, $m]);
    registra('riga_eliminata', "{$c['nome']} ($m/$y)");
    json_out(['ok' => true]);

case 'stato_salva':
    $u = richiedi_perm('rilevazione', 'M');
    $in = input();
    $c = cantiere_visibile($u, (int)($in['cantiereId'] ?? 0));
    $y = (int)($in['anno'] ?? 0);
    $m = (int)($in['mese'] ?? 0);
    if ($y < 2000 || $y > 2100 || $m < 1 || $m > 12) errore('Mese non valido.');
    $nuovo = (string)($in['stato'] ?? '');
    if (!in_array($nuovo, STATI, true)) errore('Stato non valido.');
    $attuale = stato_cantiere((int)$c['id'], $y, $m);
    if (($in['atteso'] ?? $attuale) !== $attuale) errore('Lo stato del cantiere è stato cambiato da un altro utente: ricarica la pagina.', 409);
    if ($nuovo === $attuale) json_out(['ok' => true]);
    if (!transizione_consentita($u, $attuale, $nuovo)) {
        errore($u['ruolo'] === 'gestore' && ($attuale === 'controllato' || $nuovo === 'controllato')
            ? 'Solo il direttore o l\'amministratore possono gestire lo stato "Controllato".' : 'Cambio di stato non consentito per il tuo ruolo.', 403);
    }
    $snap = null;
    if ($nuovo !== 'da_inserire') {
        if ($attuale === 'da_inserire') {
            $s = $in['snapshot'] ?? null;
            if (!is_array($s) || !isset($s['P'], $s['righe']) || !is_array($s['righe'])) errore('Dati del mese mancanti: ricarica la pagina e riprova.');
            $snap = json_encode($s, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
            if (strlen($snap) > 1000000) errore('Dati del mese troppo grandi.');
        } else {
            $st = db()->prepare('SELECT snapshot FROM stato_mese WHERE cantiere_id = ? AND anno = ? AND mese = ?');
            $st->execute([$c['id'], $y, $m]);
            $snap = $st->fetch()['snapshot'] ?? null;
        }
    }
    db()->prepare('INSERT INTO stato_mese (cantiere_id, anno, mese, stato, snapshot, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)
        ON DUPLICATE KEY UPDATE stato = VALUES(stato), snapshot = VALUES(snapshot), aggiornato = UTC_TIMESTAMP(), aggiornato_da = VALUES(aggiornato_da)')
        ->execute([$c['id'], $y, $m, $nuovo, $snap, $u['username']]);
    registra('stato_' . $nuovo, "{$c['nome']} ($m/$y)");
    json_out(['ok' => true]);

/* ================= clienti (admin) ================= */
case 'cliente_salva':
    $u = richiedi_perm('anagrafiche', 'M');
    $in = input();
    $campi = [
        'ragione_sociale' => testo($in['ragione_sociale'] ?? '', 200, true, 'Ragione sociale'),
        'partita_iva' => testo($in['partita_iva'] ?? '', 20, false, 'Partita IVA'),
        'codice_fiscale' => strtoupper(testo($in['codice_fiscale'] ?? '', 20, false, 'Codice fiscale')),
        'indirizzo' => testo($in['indirizzo'] ?? '', 200, false, 'Indirizzo'),
        'cap' => testo($in['cap'] ?? '', 10, false, 'CAP'),
        'citta' => testo($in['citta'] ?? '', 100, false, 'Città'),
        'provincia' => strtoupper(testo($in['provincia'] ?? '', 4, false, 'Provincia')),
        'email' => testo($in['email'] ?? '', 160, false, 'Email'),
        'pec' => testo($in['pec'] ?? '', 160, false, 'PEC'),
        'telefono' => testo($in['telefono'] ?? '', 40, false, 'Telefono'),
        'codice_sdi' => strtoupper(testo($in['codice_sdi'] ?? '', 10, false, 'Codice SDI')),
        'referente' => testo($in['referente'] ?? '', 120, false, 'Referente'),
        'note' => testo($in['note'] ?? '', 4000, false, 'Note'),
        'attivo' => empty($in['attivo']) ? 0 : 1,
    ];
    $campi['partita_iva'] = strtoupper(str_replace([' ', '.'], '', $campi['partita_iva']));
    $id = (int)($in['id'] ?? 0);
    if ($id) della_azienda('clienti', $id, 'Cliente');
    controlla_anagrafica('clienti', $campi, $id, 'cliente');
    $st = db()->prepare('SELECT id FROM clienti WHERE azienda_id = ? AND LOWER(TRIM(ragione_sociale)) = LOWER(TRIM(?)) AND id <> ?'); $st->execute([AZ(), $campi['ragione_sociale'], $id]);
    if ($st->fetch()) errore('Esiste già un cliente con questa ragione sociale.');
    if ($id) {
        $sets = implode(', ', array_map(fn($k) => "$k = :$k", array_keys($campi)));
        della_azienda('clienti', $id, 'Cliente');
        $st = db()->prepare("UPDATE clienti SET $sets, versione = versione + 1, aggiornato = UTC_TIMESTAMP(), aggiornato_da = :u WHERE id = :id AND versione = :v");
        $st->execute($campi + ['u' => $u['username'], 'id' => $id, 'v' => (int)($in['versione'] ?? 0)]);
        if ($st->rowCount() === 0) errore('Il cliente è stato modificato da un altro utente: ricarica e riprova.', 409);
        registra('cliente_modifica', $campi['ragione_sociale']);
    } else {
        $cols = implode(', ', array_keys($campi));
        $vals = implode(', ', array_map(fn($k) => ":$k", array_keys($campi)));
        db()->prepare("INSERT INTO clienti ($cols, aggiornato, aggiornato_da, azienda_id) VALUES ($vals, UTC_TIMESTAMP(), :u, :az)")->execute($campi + ['u' => $u['username'], 'az' => AZ()]);
        $id = (int)db()->lastInsertId(); anag_div('clienti', $id, 'facility', AZ());
        registra('cliente_nuovo', $campi['ragione_sociale']);
    }
    json_out(['ok' => true, 'id' => $id]);

case 'cliente_elimina':
    richiedi_perm('anagrafiche', 'M');
    $id = (int)(input()['id'] ?? 0);
    della_azienda('clienti', $id, 'Cliente');
    verifica_eliminabile('clienti', $id, 'il cliente');
    if (in_array('strade', cli_div_codici($id), true)) errore('Il cliente è anche committente della divisione Strade e autostrade: toglilo prima da lì (Committenti), oppure segnalo come non attivo.');
    db()->prepare("DELETE FROM contatti WHERE tipo = 'cliente' AND ref_id = ?")->execute([$id]);
    $st = db()->prepare('SELECT ragione_sociale FROM clienti WHERE id = ?');
    $st->execute([$id]);
    $nome = $st->fetch()['ragione_sociale'] ?? '';
    db()->prepare('DELETE FROM clienti WHERE id = ?')->execute([$id]);
    registra('cliente_elimina', $nome);
    json_out(['ok' => true]);

/* ================= cantieri + assunzioni (admin) ================= */
case 'cantiere_salva':
    // anagrafica del cantiere + canoni -> budget ore -> previsti dei dipendenti (assunzioni), salvati insieme
    // modo "contratto" (Operativo → Contratti): si modificano canoni, budget e assunzioni; l'anagrafica del cantiere resta quella salvata
    $in = input();
    $modoContratto = ($in['modo'] ?? '') === 'contratto';
    $u = richiedi_perm($modoContratto ? 'contratti' : 'anagrafiche', 'M');
    $c = $in['cantiere'] ?? null;
    if (!is_array($c)) errore('Dati del cantiere mancanti.');
    if ($modoContratto) {
        $st = db()->prepare('SELECT * FROM v_cantieri_facility WHERE id = ? AND azienda_id = ?'); $st->execute([(int)($c['id'] ?? 0), AZ()]); $kc = $st->fetch();
        if (!$kc) errore('Cantiere non trovato in questa azienda.', 404);
        $c = ['id' => (int)$kc['id'], 'cantiere' => $kc['nome'], 'clienteId' => (int)$kc['cliente_id'], 'inizio' => $kc['inizio'] ?? '', 'fine' => $kc['fine'] ?? '', 'gestione' => $kc['gestione_festivi'],
            'tipologia' => $kc['tipologia'], 'areaId' => (int)($kc['area_id'] ?? 0), 'servizioId' => (int)($kc['servizio_id'] ?? 0), 'destinazioneId' => (int)($kc['destinazione_id'] ?? 0),
            'codiceProject' => $kc['codice_project'] ?? '', 'cdcProject' => $kc['cdc_project'] ?? '', 'note' => $kc['note'] ?? '', 'clienteFattId' => (int)($kc['cliente_fatt_id'] ?? 0), 'versione' => (int)($c['versione'] ?? 0)];
    }
    $nome = testo($c['cantiere'] ?? '', 200, true, 'Cantiere');
    if (!$modoContratto) {   // nome univoco nell'azienda (controllato quando è nuovo o cambia)
        $cid0 = (int)($c['id'] ?? 0);
        $st = db()->prepare('SELECT nome FROM v_cantieri_facility WHERE id = ?'); $st->execute([$cid0]); $prima = $st->fetchColumn();
        $st = db()->prepare('SELECT COUNT(*) FROM v_cantieri_facility WHERE azienda_id = ? AND LOWER(TRIM(nome)) = LOWER(TRIM(?)) AND id <> ?'); $st->execute([AZ(), $nome, $cid0]);
        if ($prima !== $nome && (int)$st->fetchColumn()) errore("Esiste già un cantiere chiamato \"$nome\": usa un nome diverso (es. aggiungi il servizio o la sede).");
    }
    $clienteId = (int)($c['clienteId'] ?? 0);
    $st = db()->prepare('SELECT id FROM clienti WHERE id = ? AND azienda_id = ?');
    $st->execute([$clienteId, AZ()]);
    if (!$st->fetch()) errore('Scegli un cliente dall\'anagrafica.');
    $ini = data_iso($c['inizio'] ?? '', 'data inizio cantiere');
    $fin = data_iso($c['fine'] ?? '', 'data fine cantiere');
    if ($ini && $fin && $fin < $ini) errore('La data fine del cantiere è precedente alla data inizio.');
    $regola = regola_valida($c['gestione'] ?? '');
    $tipologia = in_array($c['tipologia'] ?? '', TIPOLOGIE, true) ? $c['tipologia'] : 'ordinario';
    $areaId = area_della_divisione($c['areaId'] ?? 0, (int)(divisione_corrente()['id'] ?? 0));
    $servId = id_o_null('servizi', $c['servizioId'] ?? 0, 'Tipo servizio');
    $destId = id_o_null('destinazioni', $c['destinazioneId'] ?? 0, 'Destinazione');
    if ($destId) { $dc = db()->query('SELECT cliente_id FROM destinazioni WHERE id = ' . (int)$destId)->fetchColumn(); if ($dc !== null && (int)$dc !== $clienteId) errore('La destinazione scelta è una sede di un altro cliente.'); }
    $noteC = testo($c['note'] ?? '', 10000, false, 'Note');
    $cliFatt = id_o_null('clienti', $c['clienteFattId'] ?? 0, 'Cliente di fatturazione');
    $azId = AZ();   // il cantiere appartiene sempre all'azienda su cui si sta lavorando
    $id = (int)($c['id'] ?? 0);
    if ($id) della_azienda('cantieri', $id, 'Cantiere');
    $proj = testo($c['codiceProject'] ?? '', 50, false, 'Codice project');
    $proj = $proj === '' ? null : $proj;
    $cdcP = implode(',', lista_cdc($c['cdcProject'] ?? '')) ?: null;
    if ($proj !== null) {
        $st = db()->prepare('SELECT nome FROM v_cantieri_facility WHERE codice_project = ? AND id <> ? AND azienda_id = ?');
        $st->execute([$proj, $id, AZ()]);
        if ($dup = $st->fetch()) errore("Il codice project $proj è già usato dal cantiere \"{$dup['nome']}\".");
    }
    // canoni, budget e previsti: controlli prima di scrivere
    $canoni = is_array($in['canoni'] ?? null) ? $in['canoni'] : [];
    $assLibere = is_array($in['assunzioni'] ?? null) ? $in['assunzioni'] : [];   // solo cantieri extra: dipendenti senza budget
    $C = [];
    // chi non vede i dati economici dei canoni non li riceve e quindi non li può cambiare: restano quelli salvati
    $vedeImp = puo($u, 'canoni_importi');
    $vecchi = [];
    if (!$vedeImp && $id) {
        $st = db()->prepare('SELECT id, importo, frequenza_id, fatturazione, conto_ricavo_id FROM canoni WHERE cantiere_id = ?');
        $st->execute([$id]);
        foreach ($st as $r) $vecchi[(int)$r['id']] = $r;
    }
    foreach (array_values($canoni) as $i => $x) {
        if (!is_array($x)) continue;
        if (!$vedeImp) {
            $o = $vecchi[(int)($x['id'] ?? 0)] ?? null;
            $x['importo'] = $o['importo'] ?? null; $x['frequenzaId'] = (int)($o['frequenza_id'] ?? 0);
            $x['fatturazione'] = $o['fatturazione'] ?? 'posticipata'; $x['contoRicavoId'] = (int)($o['conto_ricavo_id'] ?? 0);
        }
        $nc = 'Canone ' . ($i + 1);
        $imp = numero_o_null($x['importo'] ?? null, "$nc: importo mensile", 99999999);
        $ci = data_iso($x['inizio'] ?? '', "$nc: data inizio");
        $cf = data_iso($x['fine'] ?? '', "$nc: data fine");
        if ($ci && $cf && $cf < $ci) errore("$nc: la data fine è precedente alla data inizio.");
        $freq = id_o_null('frequenze_fatturazione', $x['frequenzaId'] ?? 0, "$nc: frequenza");
        if ($imp && !$freq) errore("$nc: indica la frequenza di fatturazione.");
        if ($imp && !$ci) errore("$nc: indica la data inizio (i periodi di fatturazione partono da lì).");
        if ($vedeImp && $modoContratto && (int)($x['contrattoId'] ?? 0) === (int)($in['contrattoId'] ?? -1) && !(int)($x['contoRicavoId'] ?? 0)) errore("$nc: scegli il conto di ricavo (analitica): è obbligatorio.");
        $B = [];
        foreach (array_values(is_array($x['budget'] ?? null) ? $x['budget'] : []) as $j => $b) {
            $nb = "$nc, budget ore " . ($j + 1);
            $bi = data_iso($b['inizio'] ?? '', "$nb: data inizio");
            $bf = data_iso($b['fine'] ?? '', "$nb: data fine");
            if ($bi && $bf && $bf < $bi) errore("$nb: la data fine è precedente alla data inizio.");
            $A = [];
            foreach (array_values(is_array($b['assunzioni'] ?? null) ? $b['assunzioni'] : []) as $a) $A[] = assunzione_valida($a);
            $B[] = ['id' => (int)($b['id'] ?? 0), 'descrizione' => testo($b['descrizione'] ?? '', 150, false, "$nb: descrizione"), 'inizio' => $bi, 'fine' => $bf,
                'ore' => ore_valide($b['ore'] ?? null, 9999), 'A' => $A,
                'insieme' => is_array($b['insieme'] ?? null) && count($b['insieme']) === 2 ? [(int)$b['insieme'][0], (int)$b['insieme'][1]] : null];   // il budget è il monte ore del cantiere: nessun limite di 24 ore al giorno
        }
        $ctr = (int)($x['contrattoId'] ?? 0) ?: null;
        if ($ctr) { $st = db()->prepare('SELECT cliente_id FROM v_contratti WHERE id = ? AND azienda_id = ?'); $st->execute([$ctr, AZ()]); $cc = $st->fetchColumn();
            if ($cc === false) errore("$nc: contratto non trovato in questa azienda.");
            if ((int)$cc !== $clienteId) errore("$nc: il contratto è di un altro cliente rispetto al cantiere."); }
        $C[] = ['id' => (int)($x['id'] ?? 0), 'contratto' => $ctr, 'descrizione' => testo($x['descrizione'] ?? '', 150, false, "$nc: descrizione"), 'importo' => $imp, 'frequenza' => $freq,
            'fatturazione' => ($x['fatturazione'] ?? '') === 'anticipata' ? 'anticipata' : 'posticipata', 'conto' => id_o_null('piano_conti', $x['contoRicavoId'] ?? 0, "$nc: conto di ricavo"),
            'inizio' => $ci, 'fine' => $cf, 'note' => testo($x['note'] ?? '', 500, false, "$nc: note"), 'B' => $B];
    }
    $AL = array_map('assunzione_valida', array_values($assLibere));
    $pdo = db();
    $pdo->beginTransaction();
    $st0 = $pdo->prepare('SELECT DISTINCT contratto_id FROM canoni WHERE cantiere_id = ? AND contratto_id IS NOT NULL'); $st0->execute([(int)($c['id'] ?? 0)]); $ctPrima = array_map('intval', $st0->fetchAll(PDO::FETCH_COLUMN));
    if ($id) {
        $st = $pdo->prepare('UPDATE cantieri SET versione = versione + 1 WHERE id = ? AND versione = ?'); $st->execute([$id, (int)($c['versione'] ?? 0)]);
        if ($st->rowCount() === 0) errore('Il cantiere è stato modificato da un altro utente: ricarica e riprova.', 409);
        cant_scrivi($id, ['cliente_id' => $clienteId, 'nome' => $nome, 'inizio' => $ini, 'fine' => $fin, 'gestione_festivi' => $regola, 'tipologia' => $tipologia, 'area_id' => $areaId, 'servizio_id' => $servId,
            'destinazione_id' => $destId, 'codice_project' => $proj ?: null, 'note' => $noteC, 'cliente_fatt_id' => $cliFatt, 'azienda_id' => $azId, 'cdc_project' => $cdcP], 'facility', $azId, $u['username']);
    } else {
        $id = cant_scrivi(0, ['cliente_id' => $clienteId, 'nome' => $nome, 'inizio' => $ini, 'fine' => $fin, 'gestione_festivi' => $regola, 'tipologia' => $tipologia, 'area_id' => $areaId, 'servizio_id' => $servId,
            'destinazione_id' => $destId, 'codice_project' => $proj ?: null, 'note' => $noteC, 'cliente_fatt_id' => $cliFatt, 'azienda_id' => $azId, 'cdc_project' => $cdcP], 'facility', $azId, $u['username']);
    }
    // elementi tolti dalla scheda
    $tieniC = array_filter(array_column($C, 'id'));
    $tieniB = []; $tieniA = array_filter(array_column($AL, 'id'));
    foreach ($C as $x) foreach ($x['B'] as $b) { if ($b['id']) $tieniB[] = $b['id']; foreach ($b['A'] as $a) if ($a['id']) $tieniA[] = $a['id']; }
    foreach (['canoni' => $tieniC, 'budget_ore' => $tieniB, 'assunzioni' => $tieniA] as $t => $ids) {
        $st = $pdo->prepare("SELECT id FROM $t WHERE cantiere_id = ?");
        $st->execute([$id]);
        if (array_diff($ids, array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)))) errore('I dati del cantiere sono cambiati nel frattempo: ricarica la pagina e riprova.', 409);
    }
    $st = $pdo->prepare('SELECT cn.id, (SELECT COUNT(*) FROM rate_fatturazione r WHERE r.canone_id = cn.id) n FROM canoni cn WHERE cn.cantiere_id = ?');
    $st->execute([$id]);
    foreach ($st->fetchAll() as $r) if (!in_array((int)$r['id'], $tieniC, true)) {
        if ((int)$r['n'] > 0) errore('Un canone che hai tolto ha già rate fatturate: non può essere eliminato. Chiudilo con una data fine.');
        $pdo->prepare('UPDATE assunzioni SET budget_id = NULL WHERE budget_id IN (SELECT id FROM budget_ore WHERE canone_id = ?)')->execute([$r['id']]);
        $pdo->prepare('DELETE FROM canoni WHERE id = ?')->execute([$r['id']]);
    }
    $st = $pdo->prepare('SELECT id FROM budget_ore WHERE cantiere_id = ?');
    $st->execute([$id]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $bid) if (!in_array((int)$bid, $tieniB, true)) $pdo->prepare('DELETE FROM budget_ore WHERE id = ?')->execute([$bid]);
    $st = $pdo->prepare('SELECT id FROM v_assunzioni WHERE cantiere_id = ?');
    $st->execute([$id]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $aid) if (!in_array((int)$aid, $tieniA, true)) $pdo->prepare('DELETE FROM assunzioni WHERE id = ?')->execute([$aid]);
    // scrittura
    $legami = [];   // [id assunzione, [[canone, budget], ...]]
    $salvaA = function (array $a, ?int $bid) use ($pdo, $id, $u, &$legami) {
        $did = dipendente_id_da_nome($a['dipendente'], $u['username']);
        $dip = nome_dipendente($did);
        if ($a['id']) $pdo->prepare('UPDATE assunzioni SET dipendente_id = ?, inizio = ?, fine = ?, ore = ?, budget_id = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ? AND cantiere_id = ?')
            ->execute([$did, $a['inizio'], $a['fine'], $a['ore'], $bid, $u['username'], $a['id'], $id]);
        else $pdo->prepare('INSERT INTO assunzioni (id_riga, cantiere_id, dipendente_id, cantiere_testo, inizio, fine, ore, budget_id, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)')
            ->execute([prossimo_id_riga(), $id, $did, '', $a['inizio'], $a['fine'], $a['ore'], $bid, $u['username']]);
        $legami[] = [$a['id'] ?: (int)$pdo->lastInsertId(), $bid, $a['sommati'] ?? []];
        ore_allinea_righe((int)$id);   // le celle della rilevazione seguono il dipendente della riga
    };
    $mappaB = [];   // "canone.budget" (posizioni nel salvataggio) => id del budget
    foreach ($C as $i => $x) if ($x['id']) {   // non si può chiudere (o spostare) un canone prima delle rate già fatturate
        $st = $pdo->prepare('SELECT MIN(periodo_dal) dal, MAX(periodo_al) al FROM rate_fatturazione WHERE canone_id = ?');
        $st->execute([$x['id']]);
        $r = $st->fetch();
        if ($r['al'] && $x['fine'] && $x['fine'] < $r['al']) errore('Canone ' . ($i + 1) . ': ha rate già fatturate fino al ' . date('d/m/Y', strtotime($r['al'])) . '; la data fine non può essere precedente. Per rinnovarlo scegli una data successiva, oppure annulla prima quelle rate.');
        if ($r['dal'] && $x['inizio'] && $x['inizio'] > $r['dal']) errore('Canone ' . ($i + 1) . ': ha rate già fatturate dal ' . date('d/m/Y', strtotime($r['dal'])) . '; la data inizio non può essere successiva.');
    }
    foreach ($C as $ci => $x) {
        $v = [$x['descrizione'], $x['importo'], $x['frequenza'], $x['fatturazione'], $x['conto'], $x['inizio'], $x['fine'], $x['note'], $u['username'], $x['contratto']];
        if ($x['id']) { $pdo->prepare('UPDATE canoni SET descrizione = ?, importo = ?, frequenza_id = ?, fatturazione = ?, conto_ricavo_id = ?, inizio = ?, fine = ?, note = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ?, contratto_id = ? WHERE id = ? AND cantiere_id = ?')
            ->execute(array_merge($v, [$x['id'], $id])); $cnid = $x['id']; }
        else { $pdo->prepare('INSERT INTO canoni (descrizione, importo, frequenza_id, fatturazione, conto_ricavo_id, inizio, fine, note, aggiornato_da, contratto_id, cantiere_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute(array_merge($v, [$id])); $cnid = (int)$pdo->lastInsertId(); }
        foreach ($x['B'] as $bj => $b) {
            $vb = [$cnid, $b['descrizione'], $b['inizio'], $b['fine'], $b['ore'], $u['username']];
            if ($b['id']) { $pdo->prepare('UPDATE budget_ore SET canone_id = ?, descrizione = ?, inizio = ?, fine = ?, ore = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ? AND cantiere_id = ?')
                ->execute(array_merge($vb, [$b['id'], $id])); $bid = $b['id']; }
            else { $pdo->prepare('INSERT INTO budget_ore (canone_id, descrizione, inizio, fine, ore, aggiornato_da, cantiere_id) VALUES (?, ?, ?, ?, ?, ?, ?)')->execute(array_merge($vb, [$id])); $bid = (int)$pdo->lastInsertId(); }
            $mappaB["$ci.$bj"] = $bid;
            foreach ($b['A'] as $a) $salvaA($a, $bid);
        }
    }
    foreach ($AL as $a) $salvaA($a, null);
    // budget sommati: oltre al budget principale, il previsto conta anche su questi (stesso cantiere)
    $pdo->prepare('DELETE s FROM assunzioni_sommati s JOIN v_assunzioni a ON a.id = s.assunzione_id WHERE a.cantiere_id = ?')->execute([$id]);
    $insS = $pdo->prepare('INSERT IGNORE INTO assunzioni_sommati (assunzione_id, budget_id) VALUES (?, ?)');
    foreach ($legami as [$aid, $bid, $somm]) foreach ($somm as [$ci, $bj]) { $sb = $mappaB["$ci.$bj"] ?? null; if ($sb && $sb !== $bid) $insS->execute([$aid, $sb]); }
    // budget "insieme" a un altro budget dello stesso cantiere (una sola riga in rilevazione)
    $updI = $pdo->prepare('UPDATE budget_ore SET insieme_a = ? WHERE id = ? AND cantiere_id = ?');
    foreach ($C as $ci => $x) foreach ($x['B'] as $bj => $b) {
        $bid = $mappaB["$ci.$bj"]; $con = $b['insieme'] ? ($mappaB[$b['insieme'][0] . '.' . $b['insieme'][1]] ?? null) : null;
        $updI->execute([$con && $con !== $bid ? $con : null, $bid, $id]);
    }
    // un contratto ha un solo cliente di fatturazione: quello dei suoi cantieri
    $st = $pdo->prepare('SELECT DISTINCT contratto_id FROM canoni WHERE cantiere_id = ? AND contratto_id IS NOT NULL'); $st->execute([$id]);
    $toccati = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    foreach ($toccati as $ct) {
        $st = $pdo->prepare("SELECT CONCAT(c.numero, '/', c.anno) p, GROUP_CONCAT(DISTINCT COALESCE(cf.ragione_sociale, cl.ragione_sociale) SEPARATOR ', ') f, COUNT(DISTINCT COALESCE(k.cliente_fatt_id, k.cliente_id)) n
            FROM v_contratti c JOIN canoni cn ON cn.contratto_id = c.id JOIN v_cantieri_facility k ON k.id = cn.cantiere_id JOIN clienti cl ON cl.id = k.cliente_id LEFT JOIN clienti cf ON cf.id = k.cliente_fatt_id WHERE c.id = ? GROUP BY c.id");
        $st->execute([$ct]); $x = $st->fetch();
        if ($x && (int)$x['n'] > 1) errore("Il contratto {$x['p']} avrebbe cantieri con clienti di fatturazione diversi ({$x['f']}): il cliente di fatturazione è quello del cantiere e un contratto ne ha uno solo. Metti il cantiere in un altro contratto, oppure correggi il cliente di fatturazione dei cantieri.");
    }
    contratti_allinea_fatturazione(array_merge($toccati, $ctPrima ?? []));
    $pdo->commit();
    registra('cantiere_salva', $nome);
    json_out(['ok' => true, 'id' => $id]);

case 'cantiere_elimina':
    richiedi_perm('anagrafiche', 'M');
    $id = (int)(input()['id'] ?? 0);
    della_azienda('cantieri', $id, 'Cantiere');
    verifica_eliminabile('cantieri', $id, 'il cantiere', 'imposta una data fine per chiuderlo');
    $st = db()->prepare('SELECT nome FROM v_cantieri_facility WHERE id = ?');
    $st->execute([$id]);
    $nome = $st->fetch()['nome'] ?? '';
    db()->prepare('DELETE FROM cantieri WHERE id = ?')->execute([$id]);
    registra('cantiere_elimina', $nome);
    json_out(['ok' => true]);

/* ================= festivi (admin) ================= */
case 'festivo_aggiungi':
    richiedi_perm('impostazioni', 'M');
    $in = input();
    $d = data_iso($in['data'] ?? '', 'data festività');
    if (!$d) errore('Indica la data della festività.');
    db()->prepare('INSERT INTO festivi (data, descrizione, chiave_cantiere) VALUES (?, ?, ?)')
        ->execute([$d, testo($in['descrizione'] ?? '', 160), testo($in['cantiere'] ?? '', 120)]);
    registra('festivo_aggiungi', $d);
    json_out(['ok' => true]);

case 'festivo_elimina':
    richiedi_perm('impostazioni', 'M');
    db()->prepare('DELETE FROM festivi WHERE id = ?')->execute([(int)(input()['id'] ?? 0)]);
    registra('festivo_elimina');
    json_out(['ok' => true]);

/* ================= tabelle (admin): aree, servizi, giustificativi ================= */
case 'tabella_salva':
    $in = input();
    richiedi_perm(['articoli' => 'anagrafiche', 'piano_conti' => 'analitica'][$in['tabella'] ?? ''] ?? 'impostazioni', 'M');
    $t = (string)($in['tabella'] ?? '');
    $id = (int)($in['id'] ?? 0);
    if ($t === 'aziende') {
        $nome = testo($in['nome'] ?? '', 100, true, 'Nome');
        $cp = testo($in['codicePaghe'] ?? '', 20, false, 'Codice filiale paghe');
        if ($id) db()->prepare('UPDATE aziende SET nome = ?, codice_paghe = ? WHERE id = ?')->execute([$nome, $cp, $id]);
        else db()->prepare('INSERT INTO aziende (nome, codice_paghe) VALUES (?, ?)')->execute([$nome, $cp]);
        registra('aziende_salva', $nome);
    } elseif ($t === 'aree') { errore('Le aree si gestiscono in Amministrazione → Aree, per azienda e divisione.');
    } elseif ($t === 'servizi') {
        $nome = testo($in['nome'] ?? '', 100, true, 'Nome');
        if ($id) db()->prepare("UPDATE $t SET nome = ? WHERE id = ?")->execute([$nome, $id]);
        else db()->prepare("INSERT INTO $t (nome) VALUES (?)")->execute([$nome]);
        registra($t . '_salva', $nome);
    } elseif ($t === 'articoli') {
        $cod = testo($in['codice'] ?? '', 40, true, 'Codice articolo');
        $desc = testo($in['descrizione'] ?? '', 200, true, 'Descrizione');
        $um = testo($in['um'] ?? '', 10, false, 'Unità di misura');
        $cat = array_key_exists($in['categoria'] ?? '', CATEGORIE_ART) ? $in['categoria'] : 'materiale';
        $att = empty($in['attivo']) ? 0 : 1;
        $noteA = testo($in['note'] ?? '', 2000, false, 'Note');
        $contoA = id_o_null('piano_conti', $in['contoId'] ?? 0, 'Voce di spesa');
        $st = db()->prepare('SELECT id FROM articoli WHERE codice = ? AND id <> ? AND azienda_id = ?');
        $st->execute([$cod, $id, AZ()]);
        if ($st->fetch()) errore("Il codice articolo $cod esiste già.");
        if ($id) della_azienda('articoli', $id, 'Articolo');
        $tp = art_tipi(AZ())[art_tipo_codice($cat, false)];   // la categoria di prima diventa la tipologia (se l'articolo ha già una tipologia della stessa categoria resta quella)
        if ($id) db()->prepare('UPDATE articoli a JOIN articoli_tipi t ON t.id = a.tipo_id SET a.codice = ?, a.descrizione = ?, a.um = ?, a.tipo_id = IF(t.categoria = ?, a.tipo_id, ?), a.movimenta = IF(t.categoria = ?, a.movimenta, ?), a.note = ?, a.conto_id = ?, a.attivo = ? WHERE a.id = ?')->execute([$cod, $desc, $um, $cat, $tp['id'], $cat, $tp['movimenta'], $noteA, $contoA, $att, $id]);
        else { db()->prepare('INSERT INTO articoli (codice, descrizione, um, tipo_id, movimenta, note, conto_id, attivo, azienda_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute([$cod, $desc, $um, $tp['id'], $tp['movimenta'], $noteA, $contoA, $att, AZ()]); anag_div_salva('articoli', (int)db()->lastInsertId(), [], AZ()); }
        registra('articolo_salva', $cod);
    } elseif ($t === 'frequenze') {
        $nome = testo($in['nome'] ?? '', 60, true, 'Nome');
        $mesi = (int)($in['mesi'] ?? 0);
        if ($mesi < 1 || $mesi > 24) errore('Il numero di mesi deve essere tra 1 e 24.');
        if ($id) db()->prepare('UPDATE frequenze_fatturazione SET nome = ?, mesi = ? WHERE id = ?')->execute([$nome, $mesi, $id]);
        else db()->prepare('INSERT INTO frequenze_fatturazione (nome, mesi) VALUES (?, ?)')->execute([$nome, $mesi]);
        registra('frequenza_salva', $nome);
    } elseif ($t === 'piano_conti') {
        $cod = testo($in['codice'] ?? '', 20, true, 'Codice conto');
        $desc = testo($in['descrizione'] ?? '', 150, true, 'Descrizione');
        $tipo = ($in['tipo'] ?? '') === 'ricavo' ? 'ricavo' : 'costo';
        $att = empty($in['attivo']) ? 0 : 1;
        $st = db()->prepare('SELECT id FROM piano_conti WHERE codice = ? AND id <> ? AND azienda_id = ?');
        $st->execute([$cod, $id, AZ()]);
        if ($st->fetch()) errore("Il conto $cod esiste già.");
        if ($id) della_azienda('piano_conti', $id, 'Conto');
        $uso = $in['uso'] ?? '';
        if ($uso === 'canoni' && $tipo !== 'ricavo') errore('Per i ricavi da canone scegli un conto di tipo ricavo.');
        if ($uso === 'personale' && $tipo !== 'costo') errore('Per il costo del personale scegli un conto di tipo costo.');
        if (!in_array($uso, ['canoni', 'personale'], true)) $uso = '';
        if ($uso !== '') db()->prepare("UPDATE piano_conti SET uso = '' WHERE uso = ? AND id <> ? AND azienda_id = ?")->execute([$uso, $id, AZ()]);
        if ($id) db()->prepare('UPDATE piano_conti SET codice = ?, descrizione = ?, tipo = ?, attivo = ?, uso = ? WHERE id = ?')->execute([$cod, $desc, $tipo, $att, $uso, $id]);
        else db()->prepare('INSERT INTO piano_conti (codice, descrizione, tipo, attivo, uso, azienda_id) VALUES (?, ?, ?, ?, ?, ?)')->execute([$cod, $desc, $tipo, $att, $uso, AZ()]);
        registra('conto_salva', $cod);
    } elseif ($t === 'giustificativi') {
        $cod = strtoupper(testo($in['codice'] ?? '', 8, true, 'Codice'));
        if (!preg_match('/^[A-Z0-9]{1,8}$/', $cod)) errore('Il codice può contenere solo lettere e numeri (max 8).');
        $tipo = in_array($in['tipo'] ?? '', ['ore', 'lavoro'], true) ? $in['tipo'] : 'giornata';
        if (ctype_digit($cod) && (int)$cod <= 24) errore('Un codice solo numerico deve essere maggiore di 24, per non confondersi con le ore.');
        if ($tipo !== 'giornata' && !ctype_alpha($cod[0])) errore('Un codice a ore deve iniziare con una lettera (es. RO, N).');
        $desc = testo($in['descrizione'] ?? '', 100, false, 'Descrizione');
        $att = empty($in['attivo']) ? 0 : 1;
        $cp = strtoupper(testo($in['codicePaghe'] ?? '', 4, false, 'Codice paghe'));
        if ($cp !== '' && !preg_match('/^[A-Z0-9]{1,4}$/', $cp)) errore('Il codice paghe può contenere solo lettere e numeri (max 4).');
        if ($id) db()->prepare('UPDATE giustificativi SET codice = ?, descrizione = ?, tipo = ?, attivo = ?, codice_paghe = ? WHERE id = ?')->execute([$cod, $desc, $tipo, $att, $cp, $id]);
        else db()->prepare('INSERT INTO giustificativi (codice, descrizione, tipo, attivo, codice_paghe) VALUES (?, ?, ?, ?, ?)')->execute([$cod, $desc, $tipo, $att, $cp]);
        registra('giustificativo_salva', $cod);
    } else errore('Tabella non valida.');
    json_out(['ok' => true]);

case 'tabella_elimina':
    $in = input();
    richiedi_perm(['articoli' => 'anagrafiche', 'piano_conti' => 'analitica'][$in['tabella'] ?? ''] ?? 'impostazioni', 'M');
    $t = (string)($in['tabella'] ?? '');
    $id = (int)($in['id'] ?? 0);
    if ($t === 'aziende') {
        $st = db()->prepare('SELECT ' . implode(' + ', array_map(fn($t) => "(SELECT COUNT(*) FROM $t WHERE azienda_id = ?)", TABELLE_AZIENDA)) . ' n');
        $st->execute(array_fill(0, count(TABELLE_AZIENDA), $id));
        if ((int)$st->fetch()['n'] > 0) errore('L\'azienda contiene dei dati (anagrafiche, cantieri, rate, analitica...): non può essere eliminata.');
        if ($id === (int)($_SESSION['azienda'] ?? 0)) errore('Non puoi eliminare l\'azienda su cui stai lavorando.');
        db()->prepare('DELETE FROM aziende WHERE id = ?')->execute([$id]);
    } elseif ($t === 'aree') { errore('Le aree si gestiscono in Amministrazione → Aree, per azienda e divisione.');
    } elseif ($t === 'servizi') {
        verifica_eliminabile('servizi', $id, 'il servizio', 'rinominalo se serve');
        db()->prepare("DELETE FROM $t WHERE id = ?")->execute([$id]);
    } elseif ($t === 'articoli') {
        della_azienda('articoli', $id, 'Articolo');
        verifica_eliminabile('articoli', $id, 'l\'articolo', 'disattivalo invece di eliminarlo');
        db()->prepare('DELETE FROM articoli WHERE id = ?')->execute([$id]);
    } elseif ($t === 'frequenze') {
        verifica_eliminabile('frequenze_fatturazione', $id, 'la frequenza', 'rinominala se serve');
        db()->prepare('DELETE FROM frequenze_fatturazione WHERE id = ?')->execute([$id]);
    } elseif ($t === 'piano_conti') {
        della_azienda('piano_conti', $id, 'Conto');
        verifica_eliminabile('piano_conti', $id, 'il conto', 'disattivalo invece di eliminarlo');
        db()->prepare('DELETE FROM piano_conti WHERE id = ?')->execute([$id]);
    } elseif ($t === 'giustificativi') {
        $st = db()->prepare('SELECT codice FROM giustificativi WHERE id = ?');
        $st->execute([$id]);
        $cod = $st->fetch()['codice'] ?? '';
        $st = db()->prepare('SELECT (SELECT COUNT(*) FROM v_assenze_giornata WHERE codice = ?) + (SELECT COUNT(*) FROM v_celle_manuali WHERE valore = ? OR valore LIKE ?) AS n');
        $st->execute([$cod, $cod, $cod . '%']);
        if ((int)$st->fetch()['n'] > 0) errore('Il giustificativo è già stato usato: disattivalo invece di eliminarlo.');
        db()->prepare('DELETE FROM giustificativi WHERE id = ?')->execute([$id]);
    } else errore('Tabella non valida.');
    registra($t . '_elimina', (string)$id);
    json_out(['ok' => true]);

/* ================= richieste extra ================= */
case 'richieste':
    $u = richiedi_perm('richieste', 'L');
    [$w, $p] = solo_area($u, 'k');
    $sql = "SELECT q.*, c.ragione_sociale, cf.ragione_sociale AS cliente_fatt, d.nome AS destinazione, k0.nome AS cantiere, s.nome AS servizio,
        (SELECT COUNT(*) FROM allegati a WHERE a.tipo = 'richiesta' AND a.ref_id = q.id) AS n_allegati,
        (SELECT COUNT(*) FROM v_rapportini r WHERE r.richiesta_id = q.id) AS n_rapportini,
        (SELECT CONCAT(pv.id, '|', pv.numero, '/', pv.revisione) FROM v_preventivi pv WHERE pv.richiesta_id = q.id ORDER BY pv.id DESC LIMIT 1) AS prev_orig,
        (SELECT ROUND(SUM(rr.quantita * rr.prezzo), 2) FROM richiesta_righe rr WHERE rr.richiesta_id = q.id) AS tot_rendiconto,
        (SELECT COALESCE(SUM(" . sql_ore_cella() . "),0) FROM collegamenti_extra ce JOIN v_rapportini r ON r.id = ce.rapportino_id
            LEFT JOIN v_celle_manuali cm ON cm.cantiere_id = ce.cantiere_id AND cm.anno = ce.anno AND cm.mese = ce.mese AND cm.riga = ce.riga AND cm.giorno = ce.giorno
            WHERE r.richiesta_id = q.id) AS ore_collegate
        FROM v_richieste_extra q JOIN clienti c ON c.id = q.cliente_id LEFT JOIN clienti cf ON cf.id = q.cliente_fatt_id LEFT JOIN destinazioni d ON d.id = q.destinazione_id
        LEFT JOIN v_cantieri_facility k0 ON k0.id = q.cantiere_id LEFT JOIN servizi s ON s.id = q.servizio_id
        WHERE q.azienda_id = " . AZ() . " AND " . ($p ? "((q.cantiere_id IS NOT NULL AND EXISTS (SELECT 1 FROM v_cantieri_facility k WHERE k.id = q.cantiere_id AND $w))
           OR (q.cantiere_id IS NULL AND EXISTS (SELECT 1 FROM v_cantieri_facility k WHERE (k.cliente_id = q.cliente_id OR k.destinazione_id = q.destinazione_id) AND $w)))" : '1=1') . "
        ORDER BY q.anno DESC, q.numero DESC";
    $st = db()->prepare($sql);
    $st->execute($p ? array_merge($p, $p) : []);
    $out = [];
    foreach ($st as $r) $out[] = richiesta_json($r);
    json_out(['richieste' => $out]);

case 'richiesta_salva':
    $u = richiedi_perm('richieste', 'M');
    $in = input();
    $id = (int)($in['id'] ?? 0);
    $data = data_iso($in['data'] ?? '', 'data richiesta') ?? gmdate('Y-m-d');
    $cli = id_o_null('clienti', $in['clienteId'] ?? 0, 'Cliente');
    $cliFatt = id_o_null('clienti', $in['clienteFattId'] ?? 0, 'Cliente di fatturazione');
    if (!$cli) errore('Scegli il cliente.');
    $dest = id_o_null('destinazioni', $in['destinazioneId'] ?? 0, 'Destinazione');
    $cant = id_o_null('cantieri', $in['cantiereId'] ?? 0, 'Cantiere');
    if ($cant) {
        $k = cantiere_visibile($u, $cant);
        if ((int)$k['cliente_id'] !== $cli) errore('Il cantiere scelto non appartiene al cliente.');
        $cliFatt = (int)($k['cliente_fatt_id'] ?? 0) ?: (int)$k['cliente_id'];   // il cliente di fatturazione è quello del cantiere
    }
    $serv = id_o_null('servizi', $in['servizioId'] ?? 0, 'Tipo servizio');
    $ogg = testo($in['oggetto'] ?? '', 200, true, 'Oggetto');
    $desc = testo($in['descrizione'] ?? '', 10000, false, 'Descrizione');
    $cat = ($in['categoria'] ?? '') === 'consuntivo' ? 'consuntivo' : 'preventivo';
    $imp = numero_o_null($in['importo'] ?? null, 'Importo', 99999999);
    $ore = numero_o_null($in['budgetOre'] ?? null, 'Budget ore', 99999);
    $stato = in_array($in['stato'] ?? '', ['chiusa', 'da_controllare'], true) ? $in['stato'] : 'aperta';
    if ($stato !== 'da_controllare' && $cli === (int)impostazione('cliente_da_assegnare_' . AZ(), '0')) errore('Scegli il cliente: la richiesta arrivata per email non è ancora assegnata a un cliente.');
    $pdo = db();
    $pdo->beginTransaction();
    if ($id) {
        richiesta_visibile($u, $id);
        gen_scrivi('richiesta', $id, ['data_richiesta' => $data, 'cliente_id' => $cli, 'destinazione_id' => $dest, 'cantiere_id' => $cant, 'servizio_id' => $serv, 'oggetto' => $ogg, 'descrizione' => $desc,
            'categoria' => $cat, 'importo' => $imp, 'budget_ore' => $ore, 'stato' => $stato, 'cliente_fatt_id' => $cliFatt], $u['username']);
    } else {
        $id = gen_scrivi('richiesta', 0, ['azienda_id' => AZ(), 'data_richiesta' => $data, 'cliente_id' => $cli, 'destinazione_id' => $dest, 'cantiere_id' => $cant, 'servizio_id' => $serv, 'oggetto' => $ogg,
            'descrizione' => $desc, 'categoria' => $cat, 'importo' => $imp, 'budget_ore' => $ore, 'stato' => $stato, 'cliente_fatt_id' => $cliFatt], $u['username']);
    }
    $pdo->commit();
    registra('richiesta_salva', $ogg);
    json_out(['ok' => true, 'id' => $id]);

case 'richiesta_elimina':
    $u = richiedi_perm('richieste', 'M');
    $id = (int)(input()['id'] ?? 0);
    richiesta_visibile($u, $id);
    verifica_eliminabile('richieste_extra', $id, 'la richiesta', 'puoi segnarla come chiusa');
    elimina_allegati('richiesta', $id);
    db()->prepare('DELETE FROM md_teste WHERE id = (SELECT testa_id FROM richieste_extra WHERE id = ?)')->execute([$id]);
    registra('richiesta_elimina', (string)$id);
    json_out(['ok' => true]);

/* ================= rapportini ================= */
case 'rapportini':
    $u = richiedi_perm('rapportini', 'L');
    [$w, $p] = filtro_area($u, 'k');
    $st = db()->prepare("SELECT r.*, q.anno AS qanno, q.numero, q.oggetto, q.importo, q.budget_ore, q.categoria, q.cliente_id, c.ragione_sociale, k.nome AS cantiere, d.nome AS destinazione, (SELECT nome FROM aziende WHERE id = k.azienda_id) AS azienda,
        (SELECT ragione_sociale FROM clienti WHERE id = COALESCE(q.cliente_fatt_id, k.cliente_fatt_id, k.cliente_id)) AS cliente_fatt,
        (SELECT CONCAT('FT ', h.anno, '/', h.numero, IF(h.riferimento <> '', CONCAT(' · n. ', h.riferimento), '')) FROM md_righe x JOIN md_teste h ON h.id = x.testa_id WHERE x.id = r.md_riga_id) AS fattura,
        (SELECT h.data FROM md_righe x JOIN md_teste h ON h.id = x.testa_id WHERE x.id = r.md_riga_id) AS fattura_data,
        (SELECT COALESCE(SUM(" . sql_ore_cella() . "),0) FROM collegamenti_extra ce LEFT JOIN v_celle_manuali cm ON cm.cantiere_id = ce.cantiere_id AND cm.anno = ce.anno AND cm.mese = ce.mese AND cm.riga = ce.riga AND cm.giorno = ce.giorno WHERE ce.rapportino_id = r.id) AS ore,
        (SELECT COALESCE(SUM(" . sql_ore_cella() . "),0) FROM collegamenti_extra ce JOIN v_rapportini r2 ON r2.id = ce.rapportino_id LEFT JOIN v_celle_manuali cm ON cm.cantiere_id = ce.cantiere_id AND cm.anno = ce.anno AND cm.mese = ce.mese AND cm.riga = ce.riga AND cm.giorno = ce.giorno WHERE r2.richiesta_id = r.richiesta_id) AS ore_richiesta,
        (SELECT MIN(DATE(CONCAT(ce.anno,'-',ce.mese,'-',ce.giorno))) FROM collegamenti_extra ce WHERE ce.rapportino_id = r.id) AS dal,
        (SELECT MAX(DATE(CONCAT(ce.anno,'-',ce.mese,'-',ce.giorno))) FROM collegamenti_extra ce WHERE ce.rapportino_id = r.id) AS al,
        (SELECT COUNT(*) FROM collegamenti_extra ce WHERE ce.rapportino_id = r.id) AS n_celle
        FROM v_rapportini r JOIN v_richieste_extra q ON q.id = r.richiesta_id JOIN v_cantieri_facility k ON k.id = r.cantiere_id JOIN clienti c ON c.id = k.cliente_id
        LEFT JOIN destinazioni d ON d.id = k.destinazione_id WHERE $w ORDER BY r.id DESC");
    $st->execute($p);
    $rows = $st->fetchAll();
    $all = [];
    if ($rows) {
        $ids = implode(',', array_map(fn($r) => (int)$r['id'], $rows));
        foreach (db()->query("SELECT a.id, a.ref_id, a.nome, a.mime, a.dimensione, a.caricato, a.caricato_da, a.categoria_id, t.nome AS tipo_nome FROM allegati a LEFT JOIN doc_categorie t ON t.id = a.categoria_id WHERE a.tipo = 'rapportino' AND a.ref_id IN ($ids) ORDER BY a.id") as $a) $all[(int)$a['ref_id']][] = allegato_json($a);
        $celle = [];
        foreach (db()->query("SELECT ce.rapportino_id, ce.anno, ce.mese, ce.giorno, ce.riga, COALESCE(rm.dipendente, an.dipendente, '') AS dipendente, cm.valore
            FROM collegamenti_extra ce LEFT JOIN v_celle_manuali cm ON cm.cantiere_id = ce.cantiere_id AND cm.anno = ce.anno AND cm.mese = ce.mese AND cm.riga = ce.riga AND cm.giorno = ce.giorno
            LEFT JOIN v_righe_mese rm ON ce.riga = CONCAT('x', rm.id) LEFT JOIN v_assunzioni an ON ce.riga = CONCAT('a', an.id)
            WHERE ce.rapportino_id IN ($ids) ORDER BY ce.anno, ce.mese, ce.giorno") as $c)
            $celle[(int)$c['rapportino_id']][] = ['data' => sprintf('%04d-%02d-%02d', $c['anno'], $c['mese'], $c['giorno']), 'dipendente' => $c['dipendente'], 'valore' => $c['valore'] ?? ''];
    }
    $rend = [];
    if ($rows) {
        $qids = implode(',', array_unique(array_map(fn($r) => (int)$r['richiesta_id'], $rows)));
        foreach (db()->query("SELECT * FROM richiesta_righe WHERE richiesta_id IN ($qids) ORDER BY ordine, id") as $x)
            $rend[(int)$x['richiesta_id']][] = ['data' => $x['data_esecuzione'] ?? '', 'codice' => $x['codice'], 'descrizione' => $x['descrizione'], 'note' => $x['note'], 'um' => $x['um'],
                'quantita' => (float)$x['quantita'], 'prezzo' => (float)$x['prezzo'], 'importo' => round((float)$x['quantita'] * (float)$x['prezzo'], 2)];
    }
    $out = [];
    foreach ($rows as $r) $out[] = ['rendiconto' => $rend[(int)$r['richiesta_id']] ?? [], 'clienteFatt' => $r['cliente_fatt'] ?? '', 'id' => (int)$r['id'], 'richiestaId' => (int)$r['richiesta_id'], 'numero' => sprintf('%d/%03d', $r['qanno'], $r['numero']), 'oggetto' => $r['oggetto'],
        'categoria' => $r['categoria'], 'importo' => $r['importo'] === null ? null : (float)$r['importo'], 'budgetOre' => $r['budget_ore'] === null ? null : (float)$r['budget_ore'],
        'azienda' => $r['azienda'] ?? '', 'cantiereId' => (int)$r['cantiere_id'], 'cantiere' => $r['cantiere'], 'cliente' => $r['ragione_sociale'], 'clienteId' => (int)$r['cliente_id'], 'destinazione' => $r['destinazione'] ?? '',
        'stato' => $r['stato'], 'note' => $r['note'], 'ore' => (float)$r['ore'], 'oreRichiesta' => (float)$r['ore_richiesta'],
        'dataChiusura' => $r['data_chiusura'] ?? '', 'dal' => $r['dal'], 'al' => $r['al'], 'nCelle' => (int)$r['n_celle'], 'manuale' => (int)$r['manuale'], 'eseguitoIl' => $r['eseguito_il'], 'eseguitoDa' => $r['eseguito_da'],
        'fattura' => $r['fattura'] ?? '', 'fatturaData' => $r['fattura_data'] ?? '', 'creato' => $r['creato'], 'creatoDa' => $r['creato_da'], 'allegati' => $all[(int)$r['id']] ?? [], 'celle' => $celle[(int)$r['id']] ?? [],
        'valore' => $r['stato'] === 'fatturabile' ? ext_valore((int)$r['richiesta_id']) : null, 'fattRichiestaIl' => $r['fatt_richiesta_il'], 'fattRichiestaDa' => $r['fatt_richiesta_da'], 'fattRichiestaA' => $r['fatt_richiesta_a'],
        'allegatiRichiesta' => array_map('allegato_json', array_values(array_filter(allegati_di('richiesta', (int)$r['richiesta_id']), fn($a) => (int)$a['in_fatturazione'] === 1)))];
    json_out(['rapportini' => $out]);

case 'rapportino_salva':
    // collega le celle selezionate (stesso cantiere e mese) a un rapportino nuovo o esistente
    $u = richiedi_perm('rilevazione', 'M');
    $in = input();
    [$c, $y, $m] = cantiere_mese_modificabile($u, $in);
    $sid = (int)($in['segnalazioneId'] ?? 0);
    if ($sid) {   // ore collegate a una segnalazione (costo interno, fuori dalla fatturazione)
        $sg = segnalazione_visibile($u, $sid);
        if (in_array($sg['stato'], ['chiusa', 'annullata'], true)) errore('La segnalazione è ' . STATI_SEGNALAZIONE[$sg['stato']] . ': riaprila per collegare altre ore.');
        if ($sg['richiesta_id']) errore('La segnalazione è a carico del cliente: collega le ore alla sua richiesta extra.');
        if (!segnalazione_per_cantiere($sg, $c)) errore('La segnalazione non riguarda questo cantiere.');
        $q = ['id' => null];
    } else {
    $q = richiesta_visibile($u, (int)($in['richiestaId'] ?? 0));
    if ($q['stato'] === 'chiusa') errore('La richiesta è chiusa: riaprila per collegare altre ore.');
    if (!richiesta_per_cantiere($q, $c)) errore('La richiesta non riguarda questo cantiere.');
    }
    $celle = valida_celle($in['celle'] ?? null, (int)$c['id'], $y, $m);
    $note = testo($in['note'] ?? '', 255, false, 'Note');
    $chius = data_iso($in['dataChiusura'] ?? '', 'data chiusura');
    $pdo = db();
    $pdo->beginTransaction();
    $id = (int)($in['rapportinoId'] ?? 0);
    if ($id) {
        $r = rapportino_visibile($u, $id);
        if ($chius) $pdo->prepare('UPDATE rapportini SET data_chiusura = ? WHERE id = ?')->execute([$chius, $id]);
        if ((int)$r['richiesta_id'] !== (int)$q['id'] || (int)$r['segnalazione_id'] !== $sid || (int)$r['cantiere_id'] !== (int)$c['id']) errore('Il rapportino scelto appartiene a un\'altra richiesta o segnalazione, o a un altro cantiere.');
        if (in_array($r['stato'], STATI_RAP_BLOCCATI, true)) errore('Il rapportino è già in fatturazione: non si possono aggiungere ore.');
        if ($note !== '') gen_scrivi('rapportino', $id, ['note' => $note], $u['username']);
    } else {
        $id = gen_scrivi('rapportino', 0, ['richiesta_id' => $q['id'], 'segnalazione_id' => $sid ?: null, 'cantiere_id' => $c['id'], 'note' => $note, 'data_chiusura' => $chius], $u['username']);
    }
    blocca_se_fatturate($c['id'], $y, $m, $celle, $id);
    $ins = $pdo->prepare('INSERT INTO collegamenti_extra (rapportino_id, cantiere_id, anno, mese, riga, giorno) VALUES (?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE rapportino_id = VALUES(rapportino_id)');
    foreach ($celle as [$riga, $g]) $ins->execute([$id, $c['id'], $y, $m, $riga, $g]);
    pulisci_rapportini_vuoti();
    $pdo->commit();
    registra('ore_collegate', count($celle) . " celle -> rapportino $id ({$c['nome']})");
    json_out(['ok' => true, 'id' => $id]);

case 'celle_scollega':
    $u = richiedi_perm('rilevazione', 'M');
    $in = input();
    [$c, $y, $m] = cantiere_mese_modificabile($u, $in);
    $celle = valida_celle($in['celle'] ?? null, (int)$c['id'], $y, $m);
    $pdo = db();
    $pdo->beginTransaction();
    blocca_se_fatturate($c['id'], $y, $m, $celle, 0);
    $del = $pdo->prepare('DELETE FROM collegamenti_extra WHERE cantiere_id = ? AND anno = ? AND mese = ? AND riga = ? AND giorno = ?');
    foreach ($celle as [$riga, $g]) $del->execute([$c['id'], $y, $m, $riga, $g]);
    pulisci_rapportini_vuoti();
    $pdo->commit();
    registra('ore_scollegate', count($celle) . " celle ({$c['nome']})");
    json_out(['ok' => true]);

case 'extra_fattura':
    // v216: fatture degli extra (sempre a parte dalle rate): per i rapportini fatturabili scelti, una fattura FT per cliente di fatturazione, una riga per richiesta extra
    // (valore delle righe rendicontate o importo della richiesta, meno quanto già fatturato); i rapportini diventano «fatturati»
    $u = richiedi_perm('rapportini', 'L'); if (!puo($u, 'rap_fatturato', 'M')) errore('Non hai il permesso di fatturare gli extra.', 403);
    $in = input(); $data = data_iso($in['data'] ?? '', 'data della fattura') ?: gmdate('Y-m-d'); $az = AZ();
    $P = []; foreach (array_unique(array_map('intval', (array)($in['ids'] ?? []))) as $rid) { $r = rapportino_visibile($u, $rid); if ($r['stato'] !== 'fatturabile') errore("Il rapportino $rid non è fatturabile."); $P[] = $r; }
    if (!$P) errore('Scegli i rapportini fatturabili.');
    $G = [];
    foreach ($P as $r) {
        $q = db()->query("SELECT q.id, q.cliente_fatt_id, h.anno, h.numero, h.oggetto, h.cliente_id, h.cantiere_id, k.cliente_fatt_id kcf, k.cliente_id kc FROM richieste_extra q JOIN md_teste h ON h.id = q.testa_id LEFT JOIN cantieri k ON k.id = h.cantiere_id WHERE q.id = " . (int)$r['richiesta_id'])->fetch();
        $cli = (int)($q['cliente_fatt_id'] ?: ($q['kcf'] ?: ($q['kc'] ?: $q['cliente_id']))); if (!$cli) errore("La richiesta {$q['anno']}/{$q['numero']} non ha il cliente di fatturazione.");
        $G[$cli][(int)$q['id']]['q'] = $q; $G[$cli][(int)$q['id']]['rap'][] = (int)$r['id'];
    }
    $pdo = db(); $pdo->beginTransaction(); $fatte = [];
    foreach ($G as $cli => $Q) {
        $R = [];
        foreach ($Q as $qid => $x) { $v = ext_valore($qid); if ($v === null) errore("La richiesta {$x['q']['anno']}/{$x['q']['numero']} non ha importo né righe rendicontate: completale prima di fatturare.");
            $R[] = ['descrizione' => mb_substr("Richiesta extra {$x['q']['anno']}/{$x['q']['numero']} · {$x['q']['oggetto']}", 0, 255), 'um' => '', 'quantita' => 1, 'prezzo' => round($v - ext_fatturato($qid), 2), 'cantiere_id' => $x['q']['cantiere_id'], 'note' => 'Rapportini ' . implode(', ', $x['rap'])]; }
        [$ft, $ids] = ft_crea($az, (int)$cli, $data, $R, 'Fattura degli extra', $u['username']);
        $i = 0; foreach ($Q as $x) { foreach ($x['rap'] as $rid) { $pdo->exec("UPDATE rapportini SET md_riga_id = {$ids[$i]} WHERE id = $rid"); gen_scrivi('rapportino', $rid, ['stato' => 'fatturato'], $u['username']); } $i++; }
        $n = $pdo->query("SELECT anno, numero FROM md_teste WHERE id = $ft")->fetch(); $fatte[] = "FT {$n['anno']}/{$n['numero']}";
    }
    $pdo->commit(); registra('extra_fattura', implode(', ', $fatte) . ' (' . count($P) . ' rapportini)'); json_out(['ok' => true, 'fatture' => $fatte]);

case 'extra_annulla':
    // v216: toglie la richiesta extra dalla fattura (riga) e riporta i suoi rapportini a «fatturabile»
    $u = richiedi_perm('rapportini', 'L'); if (!puo($u, 'rap_fatturato', 'M')) errore('Non hai il permesso di fatturare gli extra.', 403);
    $r = rapportino_visibile($u, (int)(input()['id'] ?? 0)); if (!$r['md_riga_id']) errore('Il rapportino non è in una fattura.');
    $pdo = db(); $pdo->beginTransaction(); $riga = (int)$r['md_riga_id'];
    foreach ($pdo->query("SELECT id FROM rapportini WHERE md_riga_id = $riga")->fetchAll(PDO::FETCH_COLUMN) as $rid) gen_scrivi('rapportino', (int)$rid, ['stato' => 'fatturabile'], $u['username']);
    ft_togli_riga($riga); $pdo->commit(); registra('extra_annulla', "rapportino {$r['id']}"); json_out(['ok' => true]);

case 'rapportino_stato':
    $u = richiedi_perm('rapportini', 'L');
    $in = input();
    $r = rapportino_visibile($u, (int)($in['id'] ?? 0));
    $nuovo = (string)($in['stato'] ?? '');
    $da = $r['stato'];
    // passaggi ammessi e ruoli che possono farli
    $ammesse = [
        'in_corso>eseguito' => 'rapportini', 'eseguito>in_corso' => 'rapportini',
        'eseguito>fatturabile' => 'rap_fatturabile', 'fatturabile>eseguito' => 'rap_fatturabile',
        // v216: «fatturato» solo generando la fattura extra (Rapportini → Genera fatture extra) e si toglie annullandola
    ];
    $chi = $ammesse["$da>$nuovo"] ?? null;
    if ($chi === null) errore('Passaggio di stato non consentito.');
    if ($r['segnalazione_id'] && !in_array($nuovo, ['in_corso', 'eseguito'], true)) errore('Le ore di una segnalazione non si fatturano: se è a carico del cliente crea la richiesta extra collegata.');
    if (!puo($u, $chi, 'M')) errore($nuovo === 'fatturabile' || $da === 'fatturabile' ? 'Non hai il permesso di rendere fatturabile un rapportino.' : 'Hai accesso ai rapportini in sola lettura.', 403);
    if ($nuovo === 'eseguito' && $da === 'in_corso') {
        $st = db()->prepare("SELECT COUNT(*) n FROM allegati WHERE tipo = 'rapportino' AND ref_id = ?");
        $st->execute([$r['id']]);
        if ((int)$st->fetch()['n'] === 0) errore('Carica prima almeno un PDF del rapportino di lavoro.');
    }
    $set = 'id = id'; $par = [];
    gen_scrivi('rapportino', (int)$r['id'], ['stato' => $nuovo], $u['username']);
    if ($nuovo === 'eseguito' && $da === 'in_corso') { $set .= ', eseguito_il = UTC_TIMESTAMP(), eseguito_da = ?'; $par[] = $u['username']; }
    if ($nuovo === 'in_corso') { $set .= ", eseguito_il = NULL, eseguito_da = ''"; }
    if ($nuovo === 'fatturabile' && $da === 'eseguito') { $set .= ', fatt_richiesta_il = UTC_TIMESTAMP(), fatt_richiesta_da = ?'; $par[] = $u['username']; }
    if ($nuovo === 'eseguito' && $da === 'fatturabile') { $set .= ", fatt_richiesta_il = NULL, fatt_richiesta_da = '', fatt_richiesta_a = ''"; }
    $par[] = $r['id'];
    db()->prepare("UPDATE rapportini SET $set WHERE id = ?")->execute($par);
    registra('rapportino_' . $nuovo, "rapportino {$r['id']}");
    json_out(['ok' => true]);

case 'rapportino_chiusura':
    $u = richiedi_perm('rapportini', 'M');
    $in = input();
    $r = rapportino_visibile($u, (int)($in['id'] ?? 0));
    if ($r['stato'] === 'fatturato') errore('Il rapportino è già fatturato: la data di chiusura non si modifica.');
    $d = data_iso($in['data'] ?? '', 'data chiusura');
    db()->prepare('UPDATE rapportini SET data_chiusura = ? WHERE id = ?')->execute([$d, $r['id']]);
    registra('rapportino_chiusura', "rapportino {$r['id']}: " . ($d ?? '-'));
    json_out(['ok' => true]);

case 'rapportino_elimina':
    $u = richiedi_perm('rapportini', 'M');
    $r = rapportino_visibile($u, (int)(input()['id'] ?? 0));
    if (in_array($r['stato'], STATI_RAP_BLOCCATI, true)) errore('Un rapportino in fatturazione o fatturato non può essere eliminato.');
    $st = db()->prepare("SELECT DISTINCT anno, mese FROM collegamenti_extra WHERE rapportino_id = ?");
    $st->execute([$r['id']]);
    foreach ($st as $am) if (stato_cantiere((int)$r['cantiere_id'], (int)$am['anno'], (int)$am['mese']) !== 'da_inserire') errore('Il cantiere è già inserito/controllato per ' . $am['mese'] . '/' . $am['anno'] . ': riporta prima lo stato indietro.', 409);
    elimina_allegati('rapportino', (int)$r['id']);
    db()->prepare('DELETE FROM md_teste WHERE id = (SELECT testa_id FROM rapportini WHERE id = ?)')->execute([$r['id']]);
    registra('rapportino_elimina', "rapportino {$r['id']}");
    json_out(['ok' => true]);

/* ================= allegati ================= */
case 'allegato_carica':
    $u = richiedi();
    $tipo = (string)($_POST['tipo'] ?? '');
    $ref = (int)($_POST['ref'] ?? 0);
    if ($tipo === 'richiesta') { richiedi_perm('richieste', 'M'); richiesta_visibile($u, $ref); $ammessi = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];
        $tipoAll = tipo_documento_valido($_POST['tipoAllegato'] ?? 0, 'richiesta'); }
    elseif ($tipo === 'cliente') { richiedi_perm('anagrafiche', 'M'); documento_cliente($ref);
        $ammessi = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx', 'application/msword' => 'doc', 'application/zip' => 'docx'];
        $tipoAll = null; }
    elseif ($tipo === 'rapportino') { richiedi_perm('rapportini', 'M'); $r = rapportino_visibile($u, $ref); if (in_array($r['stato'], STATI_RAP_BLOCCATI, true)) errore('Il rapportino è già in fatturazione.'); $ammessi = ['application/pdf' => 'pdf'];
        $tipoAll = (int)(db()->query("SELECT id FROM doc_categorie WHERE ambito = 'richiesta' AND padre_id IS NOT NULL AND nome = 'Rapportino' ORDER BY id LIMIT 1")->fetch()['id'] ?? 0) ?: null; }
    elseif (in_array($tipo, ['prev_stampa', 'prev_corredo', 'prev_pdf'], true)) {
        richiedi_perm('preventivi', 'M'); preventivo_carica($ref); $tipoAll = null;
        $ammessi = $tipo === 'prev_pdf' ? ['application/pdf' => 'pdf'] : ($tipo === 'prev_stampa' ? ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png']
            : ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx', 'application/msword' => 'doc',
               'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx', 'application/vnd.ms-excel' => 'xls', 'application/vnd.ms-excel.sheet.macroEnabled.12' => 'xlsm',
               'application/zip' => 'zip', 'application/x-zip-compressed' => 'zip', 'text/plain' => 'txt', 'text/csv' => 'csv', 'application/octet-stream' => 'bin',
               'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx', 'message/rfc822' => 'eml', 'application/vnd.ms-outlook' => 'msg', 'application/CDFV2' => 'msg']);
        if ($tipo === 'prev_pdf') elimina_allegati('prev_pdf', $ref);   // un solo PDF sostitutivo dell'offerta
    }
    elseif (in_array($tipo, ['contr_stampa', 'contr_corredo', 'contr_pdf'], true)) {
        richiedi_perm('contratti', 'M'); contratto_carica($ref); $tipoAll = null;
        $ammessi = $tipo === 'contr_pdf' ? ['application/pdf' => 'pdf'] : ($tipo === 'contr_stampa' ? ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png']
            : ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx', 'application/msword' => 'doc',
               'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx', 'application/vnd.ms-excel' => 'xls', 'application/vnd.ms-excel.sheet.macroEnabled.12' => 'xlsm',
               'application/zip' => 'zip', 'application/x-zip-compressed' => 'zip', 'text/plain' => 'txt', 'text/csv' => 'csv', 'application/octet-stream' => 'bin',
               'message/rfc822' => 'eml', 'application/vnd.ms-outlook' => 'msg', 'application/CDFV2' => 'msg']);
        if ($tipo === 'contr_pdf') elimina_allegati('contr_pdf', $ref);
    }
    elseif ($tipo === 'documento') {
        richiedi_perm('documenti', 'M'); $ref = 0; $tipoAll = null;
        $ammessi = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/heic' => 'heic', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx', 'application/msword' => 'doc',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx', 'application/vnd.ms-excel' => 'xls', 'application/vnd.ms-excel.sheet.macroEnabled.12' => 'xlsm',
            'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx', 'message/rfc822' => 'eml', 'application/vnd.ms-outlook' => 'msg', 'application/CDFV2' => 'msg',
            'text/plain' => 'txt', 'text/csv' => 'csv', 'application/zip' => 'zip', 'application/x-zip-compressed' => 'zip', 'application/pkcs7-mime' => 'p7m', 'application/octet-stream' => 'bin',
            'video/mp4' => 'mp4', 'video/quicktime' => 'mov'];
    }
    elseif ($tipo === 'segnalazione') {
        richiedi_perm('segnalazioni', 'M'); segnalazione_visibile($u, $ref); $tipoAll = null;
        $ammessi = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/heic' => 'heic', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx', 'application/msword' => 'doc',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx', 'application/vnd.ms-excel' => 'xls', 'message/rfc822' => 'eml', 'application/vnd.ms-outlook' => 'msg', 'application/CDFV2' => 'msg',
            'text/plain' => 'txt', 'application/zip' => 'zip', 'application/x-zip-compressed' => 'zip', 'video/mp4' => 'mp4', 'video/quicktime' => 'mov', 'application/octet-stream' => 'bin'];
    }
    elseif (allegato_extra_richiedi($u, $tipo, $ref, 'M')) {
        $tipoAll = all_tipi($tipo) ? all_tipo_valido($tipo, $_POST['tipoAllegato'] ?? 0) : null;   // tipo di documento (anagrafiche: categorie dei documenti; programmazione e prestazione: foto dei lavori)
        $ammessi = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/heic' => 'heic', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx', 'application/msword' => 'doc',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx', 'application/vnd.ms-excel' => 'xls', 'application/vnd.ms-excel.sheet.macroEnabled.12' => 'xlsm',
            'message/rfc822' => 'eml', 'application/vnd.ms-outlook' => 'msg', 'application/CDFV2' => 'msg', 'text/plain' => 'txt', 'text/csv' => 'csv', 'application/zip' => 'zip', 'application/x-zip-compressed' => 'zip',
            'application/pkcs7-mime' => 'p7m', 'application/octet-stream' => 'bin', 'application/vnd.google-earth.kml+xml' => 'kml', 'application/vnd.google-earth.kmz' => 'kmz', 'text/xml' => 'xml', 'application/xml' => 'xml'];
    }
    else errore('Tipo di allegato non valido.');
    $files = $_FILES['file'] ?? null;
    if (!$files || !is_array($files['name'])) errore('Nessun file ricevuto.');
    $dir = cartella_allegati() . '/' . gmdate('Y');
    if (!is_dir($dir) && !@mkdir($dir, 0750, true)) errore('Impossibile salvare il file sul server.', 500);
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $salvati = 0; $nuovi = [];
    foreach ($files['name'] as $i => $nome) {
        if ($files['error'][$i] !== UPLOAD_ERR_OK) errore("Caricamento di \"$nome\" non riuscito (file troppo grande o interrotto).");
        if ($files['size'][$i] > 20 * 1024 * 1024) errore("\"$nome\" supera 20 MB.");
        $mime = $finfo->file($files['tmp_name'][$i]) ?: '';
        if (!isset($ammessi[$mime])) errore("\"$nome\": formato non ammesso (" . (in_array($tipo, ['rapportino', 'prev_pdf'], true) ? 'solo PDF' : ($tipo === 'cliente' ? 'PDF, Word, JPG o PNG' : ($tipo === 'prev_corredo' ? 'PDF, Word, Excel, immagini, ZIP, testo' : 'PDF, JPG o PNG'))) . ').');
        $file = gmdate('Y') . '/' . bin2hex(random_bytes(16)) . '.dat';
        if (!move_uploaded_file($files['tmp_name'][$i], cartella_allegati() . '/' . $file)) errore('Impossibile salvare il file sul server.', 500);
        $nomeOk = mb_substr(preg_replace('/[^\p{L}\p{N} ._()-]/u', '_', basename((string)$nome)), 0, 200);
        $ord = (int)db()->query('SELECT COALESCE(MAX(ordine),0) + 1 o FROM allegati WHERE tipo = ' . db()->quote($tipo) . ' AND ref_id = ' . (int)$ref)->fetch()['o'];
        db()->prepare('INSERT INTO allegati (tipo, ref_id, nome, file, mime, dimensione, caricato_da, categoria_id, ordine, azienda_id, divisione_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute(array_merge([$tipo, $ref, $nomeOk, $file, $mime, (int)$files['size'][$i], $u['username'], $tipoAll, $ord], all_ctx($tipo)));
        $nuovi[] = (int)db()->lastInsertId();
        $salvati++;
    }
    if ($tipo === 'documento') {   // metadati e collegamenti indicati nel caricamento
        $E = documenti_elenco($u);
        $cat = (int)($_POST['categoriaId'] ?? 0) ?: null;
        if ($cat && !in_array($cat, array_column($E['categorie'], 'id'), true)) $cat = null;
        $link = json_decode((string)($_POST['link'] ?? '{}'), true) ?: [];
        foreach ($nuovi as $nid) {
            db()->prepare('UPDATE allegati SET azienda_id = ?, divisione_id = ?, categoria_id = ?, descrizione = ?, data_doc = ?, scadenza = ? WHERE id = ?')
                ->execute([AZ(), (int)(divisione_corrente()['id'] ?? 0) ?: null, $cat, testo($_POST['descrizione'] ?? '', 255, false, 'Descrizione'), data_iso($_POST['dataDoc'] ?? '', 'Data del documento'), data_iso($_POST['scadenza'] ?? '', 'Scadenza'), $nid]);
            allegati_link_salva($nid, $link, $E['oggetti']);
            if (in_array($_POST['lingua'] ?? '', FI_LINGUE, true) && colonna_esiste('allegati', 'lingua')) db()->prepare('UPDATE allegati SET lingua = ? WHERE id = ?')->execute([$_POST['lingua'], $nid]);   // v205: lingua (materiale formativo)
        }
    }
    if ($tipo === 'rda') {
        $st = db()->prepare('SELECT * FROM v_rda WHERE id = ?'); $st->execute([$ref]); $rr = $st->fetch();
        foreach ($nuovi as $nid) db()->prepare('UPDATE allegati SET gruppo = ? WHERE id = ?')->execute([substr($rr['stato'], 0, 5), $nid]);
        rda_evento($rr, $u, 'documenti', '', '', $salvati . ' documento/i: ' . implode(', ', array_map(fn($n) => basename((string)$n), $files['name'])));
    }
    registra('allegato_carica', "$tipo $ref: $salvati file");
    json_out(['ok' => true, 'caricati' => $salvati]);

case 'allegato':
    $u = richiedi();
    $st = db()->prepare('SELECT * FROM allegati WHERE id = ?');
    $st->execute([(int)($_GET['id'] ?? 0)]);
    $a = $st->fetch();
    if (!$a) errore('Allegato non trovato.', 404);
    if ($a['tipo'] === 'cliente') richiedi_perm('anagrafiche', 'L');
    elseif (str_starts_with($a['tipo'], 'prev_')) { richiedi_perm('preventivi', 'L'); preventivo_carica((int)$a['ref_id']); }
    elseif ($a['tipo'] === 'segnalazione') { richiedi_perm('segnalazioni', 'L'); segnalazione_visibile($u, (int)$a['ref_id']); }
    elseif (str_starts_with($a['tipo'], 'contr_')) { richiedi_perm('contratti', 'L'); contratto_carica((int)$a['ref_id']); }
    elseif (allegato_extra_richiedi($u, $a['tipo'], (int)$a['ref_id'], 'L')) {}
    elseif ($a['tipo'] === 'documento') { richiedi_perm('documenti', 'L'); if ((int)$a['azienda_id'] !== AZ()) errore('Documento di un\'altra azienda.', 403); }
    elseif ($a['tipo'] === 'richiesta') { if (!puo($u, 'richieste') && !puo($u, 'rapportini')) errore('Non hai accesso a questo documento.', 403); richiesta_visibile($u, (int)$a['ref_id']); }
    else { richiedi_perm('rapportini', 'L'); rapportino_visibile($u, (int)$a['ref_id']); }
    $path = cartella_allegati() . '/' . $a['file'];
    if (!is_file($path)) errore('File non trovato sul server.', 404);
    header('Content-Type: ' . $a['mime']);
    header('Content-Length: ' . filesize($path));
    header("Content-Disposition: inline; filename*=UTF-8''" . rawurlencode($a['nome']));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    readfile($path);
    exit;

case 'allegato_classifica':
    $u = richiedi_perm('richieste', 'M');
    $in = input();
    $st = db()->prepare("SELECT * FROM allegati WHERE id = ? AND tipo = 'richiesta'");
    $st->execute([(int)($in['id'] ?? 0)]);
    $a = $st->fetch();
    if (!$a) errore('Allegato non trovato.', 404);
    richiesta_visibile($u, (int)$a['ref_id']);
    db()->prepare('UPDATE allegati SET categoria_id = ? WHERE id = ?')->execute([tipo_documento_valido($in['tipoAllegatoId'] ?? 0, 'richiesta'), $a['id']]);
    json_out(['ok' => true]);

case 'allegato_elimina':
    $u = richiedi();
    $st = db()->prepare('SELECT * FROM allegati WHERE id = ?');
    $st->execute([(int)(input()['id'] ?? 0)]);
    $a = $st->fetch();
    if (!$a) errore('Allegato non trovato.', 404);
    if ($a['tipo'] === 'cliente') richiedi_perm('anagrafiche', 'M');
    elseif (str_starts_with($a['tipo'], 'prev_')) { richiedi_perm('preventivi', 'M'); preventivo_carica((int)$a['ref_id']); }
    elseif ($a['tipo'] === 'segnalazione') { richiedi_perm('segnalazioni', 'M'); segnalazione_visibile($u, (int)$a['ref_id']); }
    elseif (str_starts_with($a['tipo'], 'contr_')) { richiedi_perm('contratti', 'M'); contratto_carica((int)$a['ref_id']); }
    elseif ($a['tipo'] === 'richiesta') { richiedi_perm('richieste', 'M'); richiesta_visibile($u, (int)$a['ref_id']); }
    elseif (allegato_extra_richiedi($u, $a['tipo'], (int)$a['ref_id'], 'M')) {
        if ($a['tipo'] === 'rda' && $u['ruolo'] !== 'admin' && $a['caricato_da'] !== $u['username']) errore('Puoi eliminare solo i documenti che hai caricato tu.', 403);
    }
    else {
        richiedi_perm('rapportini', 'M');
        $r = rapportino_visibile($u, (int)$a['ref_id']);
        if ($r['stato'] !== 'in_corso') {
            $n = db()->prepare("SELECT COUNT(*) n FROM allegati WHERE tipo = 'rapportino' AND ref_id = ?");
            $n->execute([$r['id']]);
            if (in_array($r['stato'], STATI_RAP_BLOCCATI, true)) errore('Il rapportino è in fatturazione: gli allegati non si possono eliminare.');
            if ((int)$n->fetch()['n'] <= 1) errore('È l\'ultimo PDF di un rapportino "Lavoro eseguito": riporta prima lo stato a "In corso".');
        }
    }
    @unlink(cartella_allegati() . '/' . $a['file']);
    db()->prepare('DELETE FROM allegati WHERE id = ?')->execute([$a['id']]);
    registra('allegato_elimina', $a['nome']);
    json_out(['ok' => true]);

/* ================= riepilogo ore extra per cantiere ================= */
case 'riepilogo_extra':
    $u = richiedi_perm('richieste', 'L');
    $y = (int)($_GET['anno'] ?? 0);
    if ($y < 2000 || $y > 2100) errore('Anno non valido.');
    [$w, $p] = filtro_area($u, 'k');
    $st = db()->prepare("SELECT k.id, cm.mese, SUM(" . sql_ore_cella() . ") AS ore,
        SUM(CASE WHEN ce.id IS NULL THEN 0 ELSE " . sql_ore_cella() . " END) AS collegate
        FROM v_celle_manuali cm JOIN v_cantieri_facility k ON k.id = cm.cantiere_id
        LEFT JOIN collegamenti_extra ce ON ce.cantiere_id = cm.cantiere_id AND ce.anno = cm.anno AND ce.mese = cm.mese AND ce.riga = cm.riga AND ce.giorno = cm.giorno
        WHERE k.tipologia = 'extra' AND cm.anno = ? AND $w GROUP BY k.id, cm.mese");
    $st->execute(array_merge([$y], $p));
    $out = [];
    foreach ($st as $r) $out[] = ['cantiereId' => (int)$r['id'], 'mese' => (int)$r['mese'], 'ore' => (float)$r['ore'], 'collegate' => (float)$r['collegate']];
    json_out(['righe' => $out]);

/* ================= documenti del cliente (admin) ================= */
case 'documenti_cliente':
    richiedi_perm('anagrafiche', 'L');
    $cid = (int)($_GET['cliente'] ?? 0);
    della_azienda('clienti', $cid, 'Cliente');
    $st = db()->prepare('SELECT d.*, t.nome AS tipo_nome, t.campi_contratto FROM v_documenti_cliente d LEFT JOIN doc_categorie t ON t.id = d.tipo_allegato_id WHERE d.cliente_id = ? ORDER BY d.data_inizio DESC, d.id DESC');
    $st->execute([$cid]);
    $out = [];
    foreach ($st as $d) $out[] = ['id' => (int)$d['id'], 'tipoAllegatoId' => (int)($d['tipo_allegato_id'] ?? 0), 'tipo' => $d['tipo_nome'] ?? '', 'campiContratto' => (int)($d['campi_contratto'] ?? 0),
        'descrizione' => $d['descrizione'], 'dataInizio' => $d['data_inizio'] ?? '', 'dataFine' => $d['data_fine'] ?? '', 'dataRinnovo' => $d['data_rinnovo'] ?? '', 'istat' => (int)$d['istat'],
        'note' => $d['note'] ?? '', 'aggiornato' => $d['aggiornato'], 'aggiornatoDa' => $d['aggiornato_da'], 'allegati' => array_map('allegato_json', allegati_di('cliente', (int)$d['id']))];
    json_out(['documenti' => $out]);

case 'documento_salva':
    $u = richiedi_perm('anagrafiche', 'M');
    $in = input();
    $id = (int)($in['id'] ?? 0);
    $cli = id_o_null('clienti', $in['clienteId'] ?? 0, 'Cliente');
    if (!$cli) errore('Cliente mancante.');
    $tipo = tipo_documento_valido($in['tipoAllegatoId'] ?? 0, 'cliente');
    if (!$tipo) errore('Scegli il tipo di documento (es. Contratto).');
    $st = db()->prepare("SELECT campi_contratto FROM doc_categorie WHERE id = ? AND ambito = 'cliente'");
    $st->execute([$tipo]);
    $tt = $st->fetch();
    if (!$tt) errore('Tipo di documento non valido per un cliente.');
    $desc = testo($in['descrizione'] ?? '', 200, false, 'Descrizione');
    $note = testo($in['note'] ?? '', 10000, false, 'Note');
    $ini = $fin = $rin = null;
    $istat = 0;
    if ((int)$tt['campi_contratto'] === 1) {
        $ini = data_iso($in['dataInizio'] ?? '', 'data inizio');
        $fin = data_iso($in['dataFine'] ?? '', 'data fine');
        $rin = data_iso($in['dataRinnovo'] ?? '', 'data rinnovo');
        if ($ini && $fin && $fin < $ini) errore('La data fine è precedente alla data inizio.');
        $istat = empty($in['istat']) ? 0 : 1;
    }
    if ($id) {
        $d = documento_cliente($id);
        dcli_scrivi($id, ['tipo_allegato_id' => $tipo, 'descrizione' => $desc, 'data_inizio' => $ini, 'data_fine' => $fin, 'data_rinnovo' => $rin, 'istat' => $istat, 'note' => $note], $u['username']);
    } else {
        $id = dcli_scrivi(0, ['cliente_id' => $cli, 'tipo_allegato_id' => $tipo, 'descrizione' => $desc, 'data_inizio' => $ini, 'data_fine' => $fin, 'data_rinnovo' => $rin, 'istat' => $istat, 'note' => $note], $u['username']);
    }
    registra('documento_cliente_salva', "cliente $cli doc $id");
    json_out(['ok' => true, 'id' => $id]);

case 'documento_elimina':
    richiedi_perm('anagrafiche', 'M');
    $d = documento_cliente((int)(input()['id'] ?? 0));
    elimina_allegati('cliente', (int)$d['id']);
    db()->prepare('DELETE FROM documenti WHERE id = ?')->execute([$d['id']]);
    registra('documento_cliente_elimina', "doc {$d['id']}");
    json_out(['ok' => true]);

/* ================= destinazione dal nome del cantiere (admin) ================= */
case 'destinazione_da_cantiere':
    $u = richiedi_perm('anagrafiche', 'M');
    $in = input();
    $ids = !empty($in['tutti'])
        ? array_map('intval', array_column(db()->query('SELECT id FROM v_cantieri_facility WHERE destinazione_id IS NULL AND azienda_id = ' . AZ())->fetchAll(), 'id'))
        : [(int)($in['cantiereId'] ?? 0)];
    $pdo = db();
    $pdo->beginTransaction();
    $create = 0; $collegati = 0; $ultima = null;
    $trova = $pdo->prepare('SELECT id FROM destinazioni WHERE nome = ? AND cliente_id = ? AND azienda_id = ' . AZ());
    foreach ($ids as $kid) {
        $st = $pdo->prepare('SELECT id, nome, cliente_id FROM v_cantieri_facility WHERE id = ? AND azienda_id = ?');
        $st->execute([$kid, AZ()]);
        $k = $st->fetch();
        if (!$k) errore('Cantiere non trovato.', 404);
        $nome = mb_substr(nome_destinazione_da_cantiere($k['nome']), 0, 200);
        if ($nome === '') { if (empty($in['tutti'])) errore('Il nome del cantiere prima del carattere "_" è vuoto.'); continue; }
        $trova->execute([$nome, $k['cliente_id']]);
        $did = $trova->fetch()['id'] ?? null;
        if (!$did) {
            $pdo->prepare('INSERT INTO destinazioni (cliente_id, nome, aggiornato_da, azienda_id) VALUES (?, ?, ?, ?)')->execute([$k['cliente_id'], $nome, $u['username'], AZ()]);
            $did = (int)$pdo->lastInsertId();
            $create++;
        }
        $pdo->prepare('UPDATE cantieri SET destinazione_id = ?, versione = versione + 1, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute([$did, $u['username'], $kid]);
        $collegati++;
        $ultima = ['id' => (int)$did, 'nome' => $nome];
    }
    $pdo->commit();
    registra('destinazioni_da_cantieri', "$create create, $collegati cantieri collegati");
    json_out(['ok' => true, 'create' => $create, 'collegati' => $collegati, 'destinazione' => $ultima]);

/* ================= listini (admin) ================= */
case 'listini':
    richiedi_perm('listini', 'L');
    $L = db()->query('SELECT l.*, c.ragione_sociale AS cliente, k.nome AS cantiere, kc.ragione_sociale AS cliente_cantiere,
        (SELECT COUNT(*) FROM listino_righe r WHERE r.listino_id = l.id) AS n_righe
        FROM listini l LEFT JOIN clienti c ON c.id = l.cliente_id LEFT JOIN v_cantieri_facility k ON k.id = l.cantiere_id LEFT JOIN clienti kc ON kc.id = k.cliente_id
        WHERE l.azienda_id = ' . AZ() . " AND l.divisione_id = " . (int)(divisione_corrente()['id'] ?? 0) . '
        ORDER BY COALESCE(c.ragione_sociale, kc.ragione_sociale), l.cantiere_id IS NOT NULL, k.nome, l.valido_dal DESC')->fetchAll();
    $righe = [];
    foreach (db()->query("SELECT r.*, a.codice, a.descrizione, a.um AS um_art FROM listino_righe r JOIN articoli a ON a.id = r.articolo_id JOIN listini l ON l.id = r.listino_id
        WHERE l.azienda_id = " . AZ() . " AND l.divisione_id = " . (int)(divisione_corrente()['id'] ?? 0) . ' ORDER BY a.codice') as $r)
        $righe[(int)$r['listino_id']][] = ['id' => (int)$r['id'], 'articoloId' => (int)$r['articolo_id'], 'codice' => $r['codice'], 'descrizione' => $r['descrizione'], 'um' => $r['um'], 'prezzo' => (float)$r['prezzo']];
    json_out(['listini' => array_map(fn($l) => ['id' => (int)$l['id'], 'nome' => $l['nome'], 'clienteId' => (int)($l['cliente_id'] ?? 0), 'cantiereId' => (int)($l['cantiere_id'] ?? 0),
        'cliente' => $l['cliente'] ?? $l['cliente_cantiere'] ?? '', 'cantiere' => $l['cantiere'] ?? '', 'validoDal' => $l['valido_dal'] ?? '', 'validoAl' => $l['valido_al'] ?? '',
        'note' => $l['note'] ?? '', 'attivo' => (int)$l['attivo'], 'nRighe' => (int)$l['n_righe'], 'aggiornato' => $l['aggiornato'], 'aggiornatoDa' => $l['aggiornato_da'],
        'righe' => $righe[(int)$l['id']] ?? []], $L)]);

case 'dbs_struttura':
    // Amministrazione → Database: struttura, query salvate, tipi dei campi
    dbs_richiedi();
    json_out(['tabelle' => dbs_struttura(), 'query' => db()->query('SELECT id, nome, testo, note, aggiornato, aggiornato_da, creato_da FROM dbs_query ORDER BY nome')->fetchAll(),
        'tipi' => array_map(fn($k, $v) => ['tipo' => $k, 'nome' => $v[0], 'lunghezza' => $v[1], 'decimali' => $v[2]], array_keys(DBS_TIPI), DBS_TIPI), 'prefisso' => DBS_PREFISSO,
        'vietate' => ['tabelle' => DBS_VIETATE_TAB, 'colonne' => DBS_VIETATE_COL], 'maxRighe' => DBS_MAX_RIGHE, 'secondi' => DBS_SECONDI]);

case 'dbs_esegui':
    $u = dbs_richiedi(); $q = (string)(input()['sql'] ?? '');
    $r = dbs_esegui($q); registra('dbs_query', mb_substr(preg_replace('/\s+/', ' ', trim($q)), 0, 240));
    json_out($r);

case 'dbs_query_salva':
    $u = dbs_richiedi(); $in = input(); $id = (int)($in['id'] ?? 0);
    $nome = testo($in['nome'] ?? '', 120, true, 'Nome della query'); $q = trim((string)($in['testo'] ?? '')); dbs_controlla($q);
    $st = db()->prepare('SELECT id FROM dbs_query WHERE nome = ? AND id <> ?'); $st->execute([$nome, $id]); if ($st->fetch()) errore('C\'è già una query con questo nome.');
    if ($id) db()->prepare('UPDATE dbs_query SET nome = ?, testo = ?, note = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute([$nome, $q, testo($in['note'] ?? '', 500, false, 'Note'), $u['username'], $id]);
    else { db()->prepare('INSERT INTO dbs_query (nome, testo, note, aggiornato, aggiornato_da) VALUES (?, ?, ?, UTC_TIMESTAMP(), ?)')->execute([$nome, $q, testo($in['note'] ?? '', 500, false, 'Note'), $u['username']]); $id = (int)db()->lastInsertId(); }
    registra('dbs_query_salva', $nome); json_out(['ok' => true, 'id' => $id]);

case 'dbs_query_elimina':
    dbs_richiedi(); $id = (int)(input()['id'] ?? 0); db()->prepare('DELETE FROM dbs_query WHERE id = ?')->execute([$id]); registra('dbs_query_elimina', (string)$id); json_out(['ok' => true]);

case 'dbs_tab_crea':
    // nuova tabella personalizzata: id, (azienda), campi, creato/aggiornato; con esegui = 0 restituisce solo l'anteprima delle istruzioni
    $u = dbs_richiedi(); $in = input(); $pdo = db();
    $t = dbs_nome(DBS_PREFISSO . preg_replace('/^' . DBS_PREFISSO . '/', '', strtolower(trim((string)($in['nome'] ?? '')))), 'Nome della tabella');
    if (tabella_esiste($t)) errore("La tabella $t esiste già.");
    $col = ['`id` INT AUTO_INCREMENT PRIMARY KEY']; $agg = []; $visti = DBS_CAMPI_FISSI;
    if (!empty($in['azienda'])) { $col[] = '`azienda_id` INT NOT NULL COMMENT ' . $pdo->quote('Azienda'); $agg[] = 'ADD CONSTRAINT `' . dbs_vincolo('fk', $t, 'azienda_id') . '` FOREIGN KEY (`azienda_id`) REFERENCES `aziende`(id)'; }
    foreach (array_values((array)($in['campi'] ?? [])) as $i => $c) {
        $n = dbs_nome((string)($c['nome'] ?? ''), 'Nome del campo ' . ($i + 1)); if (in_array($n, $visti, true)) errore("Il campo $n è già previsto o ripetuto."); $visti[] = $n;
        [$def, $chk] = dbs_def_campo($c, $pdo); $col[] = "`$n` $def";
        if ($chk) $agg[] = 'ADD CONSTRAINT `' . dbs_vincolo('ck', $t, $n) . "` CHECK (`$n` $chk)";
        if (($c['tipo'] ?? '') === 'collegamento') $agg[] = dbs_fk_sql($t, $n, (array)($c['collegamento'] ?? []), empty($c['obbligatorio']));
        if (!empty($c['unico'])) $agg[] = 'ADD UNIQUE KEY `' . dbs_vincolo('uk', $t, $n) . "` (`$n`)";
    }
    $col[] = "`creato` DATETIME NULL DEFAULT CURRENT_TIMESTAMP"; $col[] = "`creato_da` VARCHAR(60) NOT NULL DEFAULT ''"; $col[] = "`aggiornato` DATETIME NULL ON UPDATE CURRENT_TIMESTAMP"; $col[] = "`aggiornato_da` VARCHAR(60) NOT NULL DEFAULT ''";
    $et = mb_substr(trim((string)($in['etichetta'] ?? '')), 0, 120);
    $sql = ["CREATE TABLE `$t` (\n  " . implode(",\n  ", $col) . "\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci" . ($et !== '' ? ' COMMENT=' . $pdo->quote($et) : '')];
    if ($agg) $sql[] = "ALTER TABLE `$t`\n  " . implode(",\n  ", $agg);
    try { $r = dbs_ddl($sql, !empty($in['esegui']), "nuova tabella $t"); }
    catch (Throwable $e) { if (!empty($in['esegui'])) $pdo->exec("DROP TABLE IF EXISTS `$t`"); throw $e; }   // a metà: la tabella non resta senza i suoi vincoli
    if (!empty($in['esegui'])) $pdo->prepare('INSERT INTO dbs_tabelle (nome, etichetta, descrizione, aggiornato, aggiornato_da) VALUES (?, ?, ?, UTC_TIMESTAMP(), ?)')->execute([$t, $et, testo($in['descrizione'] ?? '', 1000, false, 'Descrizione'), $u['username']]);
    json_out($r + ['tabella' => $t]);

case 'dbs_tab_desc':
    $u = dbs_richiedi(); $in = input(); $t = dbs_tab_cx((string)($in['tabella'] ?? '')); $et = mb_substr(trim((string)($in['etichetta'] ?? '')), 0, 120);
    db()->prepare('INSERT INTO dbs_tabelle (nome, etichetta, descrizione, aggiornato, aggiornato_da) VALUES (?, ?, ?, UTC_TIMESTAMP(), ?) ON DUPLICATE KEY UPDATE etichetta = VALUES(etichetta), descrizione = VALUES(descrizione), aggiornato = VALUES(aggiornato), aggiornato_da = VALUES(aggiornato_da)')
        ->execute([$t, $et, testo($in['descrizione'] ?? '', 1000, false, 'Descrizione'), $u['username']]);
    db()->exec("ALTER TABLE `$t` COMMENT = " . db()->quote($et)); registra('dbs_struttura', "$t: descrizione"); json_out(['ok' => true]);

case 'dbs_campo_salva':
    // aggiunge un campo o cambia quello indicato (nome, tipo, proprietà, collegamento); i campi fissi non si toccano
    $u = dbs_richiedi(); $in = input(); $pdo = db(); $t = dbs_tab_cx((string)($in['tabella'] ?? ''));
    $vecchio = trim((string)($in['campo'] ?? '')); $c = (array)($in['def'] ?? []); $n = dbs_nome((string)($c['nome'] ?? ''), 'Nome del campo');
    if (in_array($n, DBS_CAMPI_FISSI, true) || in_array($vecchio, DBS_CAMPI_FISSI, true)) errore('I campi id, azienda, creato e aggiornato sono fissi.');
    $esiste = fn($x) => (bool)$pdo->query("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = " . $pdo->quote($t) . " AND COLUMN_NAME = " . $pdo->quote($x))->fetchColumn();
    if ($vecchio !== '' && !$esiste($vecchio)) errore("Il campo $vecchio non esiste.");
    if ($n !== $vecchio && $esiste($n)) errore("Il campo $n esiste già.");
    [$def, $chk] = dbs_def_campo($c, $pdo); $sql = [];
    if ($vecchio !== '') {
        [$fk, $ck] = dbs_vincoli_campo($t, $vecchio); $drop = [];
        foreach ($fk as $x) $drop[] = "DROP FOREIGN KEY `$x`"; foreach ($ck as $x) $drop[] = "DROP CONSTRAINT `$x`";
        if ($drop) $sql[] = "ALTER TABLE `$t` " . implode(', ', $drop);
        // un campo obbligatorio nuovo su righe vuote: serve il valore predefinito
        if (!empty($c['obbligatorio']) && ($c['predefinito'] ?? '') === '' && !in_array($c['tipo'], ['si_no'], true) && (int)$pdo->query("SELECT COUNT(*) FROM `$t` WHERE `$vecchio` IS NULL")->fetchColumn())
            errore('Ci sono righe con il campo vuoto: per renderlo obbligatorio indica il valore predefinito o compila prima le righe.');
        $sql[] = "ALTER TABLE `$t` CHANGE `$vecchio` `$n` $def";
    } else {
        if (!empty($c['obbligatorio']) && ($c['predefinito'] ?? '') === '' && !in_array($c['tipo'], ['si_no'], true) && (int)$pdo->query("SELECT COUNT(*) FROM `$t`")->fetchColumn())
            errore('La tabella ha già righe: per un campo obbligatorio indica il valore predefinito.');
        $dopo = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = " . $pdo->quote($t) . " AND COLUMN_NAME NOT IN ('creato', 'creato_da', 'aggiornato', 'aggiornato_da') ORDER BY ORDINAL_POSITION DESC LIMIT 1")->fetchColumn();
        $sql[] = "ALTER TABLE `$t` ADD `$n` $def" . ($dopo ? " AFTER `$dopo`" : '');
    }
    $agg = [];
    if ($chk) $agg[] = 'ADD CONSTRAINT `' . dbs_vincolo('ck', $t, $n) . "` CHECK (`$n` $chk)";
    if (($c['tipo'] ?? '') === 'collegamento') $agg[] = dbs_fk_sql($t, $n, (array)($c['collegamento'] ?? []), empty($c['obbligatorio']));
    $uk = dbs_vincolo('uk', $t, $n); $haUk = (bool)$pdo->query("SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = " . $pdo->quote($t) . " AND INDEX_NAME = " . $pdo->quote(dbs_vincolo('uk', $t, $vecchio ?: $n)))->fetchColumn();
    if (!empty($c['unico']) && !$haUk) $agg[] = "ADD UNIQUE KEY `$uk` (`$n`)";
    if (empty($c['unico']) && $haUk) $agg[] = 'DROP INDEX `' . dbs_vincolo('uk', $t, $vecchio ?: $n) . '`';
    if ($agg) $sql[] = "ALTER TABLE `$t` " . implode(', ', $agg);
    json_out(dbs_ddl($sql, !empty($in['esegui']), "$t: campo $n"));

case 'dbs_campo_elimina':
    $u = dbs_richiedi(); $in = input(); $t = dbs_tab_cx((string)($in['tabella'] ?? '')); $n = dbs_nome((string)($in['campo'] ?? ''), 'Campo');
    if (in_array($n, DBS_CAMPI_FISSI, true)) errore('I campi id, azienda, creato e aggiornato sono fissi.');
    [$fk, $ck] = dbs_vincoli_campo($t, $n); $sql = [];
    if ($fk || $ck) $sql[] = "ALTER TABLE `$t` " . implode(', ', array_merge(array_map(fn($x) => "DROP FOREIGN KEY `$x`", $fk), array_map(fn($x) => "DROP CONSTRAINT `$x`", $ck)));
    $sql[] = "ALTER TABLE `$t` DROP COLUMN `$n`";
    $arch = !empty($in['esegui']) ? dbs_archivia($t, $n) : null;
    json_out(dbs_ddl($sql, !empty($in['esegui']), "$t: tolto il campo $n" . ($arch ? " (dati in $arch)" : '')) + ['archivio' => $arch]);

case 'dbs_indice':
    $u = dbs_richiedi(); $in = input(); $t = dbs_tab_cx((string)($in['tabella'] ?? ''));
    if (!empty($in['elimina'])) { $ix = dbs_nome((string)($in['nome'] ?? ''), 'Indice'); if ($ix === 'primary') errore('La chiave primaria non si toglie.');
        json_out(dbs_ddl(["ALTER TABLE `$t` DROP INDEX `$ix`"], !empty($in['esegui']), "$t: tolto l'indice $ix")); }
    $C = array_values(array_unique(array_map(fn($x) => dbs_nome((string)$x, 'Campo'), (array)($in['campi'] ?? [])))); if (!$C) errore('Scegli i campi dell\'indice.');
    $ix = dbs_vincolo(!empty($in['unico']) ? 'uk' : 'ix', $t, implode('_', $C));
    json_out(dbs_ddl(["ALTER TABLE `$t` ADD " . (!empty($in['unico']) ? 'UNIQUE ' : '') . "KEY `$ix` (`" . implode('`, `', $C) . '`)'], !empty($in['esegui']), "$t: indice"));

case 'dbs_tab_elimina':
    $u = dbs_richiedi(); $in = input(); $t = dbs_tab_cx((string)($in['tabella'] ?? ''));
    $figli = db()->query("SELECT DISTINCT TABLE_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = " . db()->quote($t) . " AND TABLE_NAME <> " . db()->quote($t))->fetchAll(PDO::FETCH_COLUMN);
    if ($figli) errore('La tabella è collegata da: ' . implode(', ', $figli) . '. Togli prima quei collegamenti.');
    if (!empty($in['esegui']) && ($in['conferma'] ?? '') !== $t) errore('Per eliminare scrivi il nome esatto della tabella.');
    $arch = !empty($in['esegui']) ? dbs_archivia($t) : null;
    $r = dbs_ddl(["DROP TABLE `$t`"], !empty($in['esegui']), "eliminata la tabella $t" . ($arch ? " (dati in $arch)" : ''));
    if (!empty($in['esegui'])) db()->prepare('DELETE FROM dbs_tabelle WHERE nome = ?')->execute([$t]);
    json_out($r + ['archivio' => $arch]);

case 'org_dati':
    // Personale → Organigramma e nomine: organigrammi dell'azienda, persone, nomine
    $u = richiedi_perm('organigramma', 'L'); $az = AZ();
    if (!(int)db()->query("SELECT COUNT(*) FROM nomine_tipi WHERE azienda_id = $az")->fetchColumn()) nomine_tipi_semina(db(), $az);
    $S = db()->query("SELECT s.*, a.nome an, (SELECT COUNT(*) FROM org_nodi n WHERE n.schema_id = s.id) nn FROM org_schemi s LEFT JOIN aree a ON a.id = s.area_id WHERE s.azienda_id = $az ORDER BY s.tipo, a.nome")->fetchAll();
    $D = db()->query("SELECT d.id, CONCAT(d.cognome, ' ', d.nome) n, d.stato, d.utente_id FROM dipendenti d WHERE d.azienda_id = $az AND d.stato <> 'potenziale' ORDER BY d.cognome, d.nome")->fetchAll();
    json_out(['schemi' => array_map(fn($x) => ['id' => (int)$x['id'], 'tipo' => $x['tipo'], 'areaId' => (int)($x['area_id'] ?? 0), 'area' => $x['an'] ?? '', 'nome' => $x['nome'], 'nNodi' => (int)$x['nn']], $S),
        'aree' => org_aree($az),
        'dipendenti' => array_map(fn($x) => ['id' => (int)$x['id'], 'nome' => $x['n'], 'cessato' => $x['stato'] === 'cessato' ? 1 : 0, 'conUtente' => $x['utente_id'] ? 1 : 0], $D),
        'esterni' => array_map(fn($x) => ['id' => (int)$x['id'], 'nominativo' => $x['nominativo'], 'qualifica' => $x['qualifica'], 'fornitoreId' => (int)($x['fornitore_id'] ?? 0), 'email' => $x['email'], 'telefono' => $x['telefono'], 'note' => $x['note'], 'attivo' => (int)$x['attivo']],
            db()->query("SELECT * FROM org_esterni WHERE azienda_id = $az ORDER BY nominativo")->fetchAll()),
        'tipiNomina' => array_map(fn($x) => ['id' => (int)$x['id'], 'codice' => $x['codice'], 'nome' => $x['nome'], 'ambito' => $x['ambito'], 'durataMesi' => $x['durata_mesi'] === null ? null : (int)$x['durata_mesi'], 'attivo' => (int)$x['attivo']],
            db()->query("SELECT * FROM nomine_tipi WHERE azienda_id = $az ORDER BY ordine, nome")->fetchAll()),
        'nomine' => nomine_elenco($az), 'modifica' => puo($u, 'organigramma', 'M'), 'azienda' => nome_azienda($az)]);

case 'org_schema':
    richiedi_perm('organigramma', 'L');
    $st = db()->prepare('SELECT * FROM org_schemi WHERE id = ? AND azienda_id = ?'); $st->execute([(int)($_GET['id'] ?? 0), AZ()]); $s = $st->fetch() ?: errore('Organigramma non trovato.', 404);
    json_out(org_schema_json($s));

case 'org_schema_salva':
    $u = richiedi_perm('organigramma', 'M'); $in = input(); $id = (int)($in['id'] ?? 0); $az = AZ();
    $tipo = ($in['tipo'] ?? '') === 'sicurezza' ? 'sicurezza' : 'aziendale'; $area = $tipo === 'sicurezza' ? (int)($in['areaId'] ?? 0) : null;
    if ($tipo === 'sicurezza') { if (!in_array($area, array_column(org_aree($az), 'id'), true)) errore('Scegli l\'area.'); }
    $nome = testo($in['nome'] ?? '', 160, false, 'Nome') ?: ($tipo === 'aziendale' ? 'Organigramma aziendale' : 'Organigramma della sicurezza');
    $dup = db()->prepare('SELECT id FROM org_schemi WHERE azienda_id = ? AND tipo = ? AND area_id <=> ? AND id <> ?'); $dup->execute([$az, $tipo, $area, $id]);
    if ($dup->fetch()) errore($tipo === 'aziendale' ? 'L\'organigramma aziendale c\'è già.' : 'Per questa area c\'è già l\'organigramma della sicurezza.');
    if ($id) { $st = db()->prepare('SELECT * FROM org_schemi WHERE id = ? AND azienda_id = ?'); $st->execute([$id, $az]); $st->fetch() ?: errore('Organigramma non trovato.', 404);
        db()->prepare('UPDATE org_schemi SET nome = ?, note = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute([$nome, testo($in['note'] ?? '', 1000, false, 'Note'), $u['username'], $id]); }
    else {
        db()->prepare('INSERT INTO org_schemi (azienda_id, tipo, area_id, nome, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, UTC_TIMESTAMP(), ?)')->execute([$az, $tipo, $area, $nome, $u['username']]); $id = (int)db()->lastInsertId();
        // da dove partire: copia di un altro organigramma della sicurezza o la casella di vertice
        $da = (int)($in['copiaDa'] ?? 0);
        if ($da) { $st = db()->prepare('SELECT id FROM org_schemi WHERE id = ? AND azienda_id = ?'); $st->execute([$da, $az]); if ($st->fetch()) org_copia_nodi($da, $id, $u['username']); }
        else db()->prepare("INSERT INTO org_nodi (schema_id, tipo, nome, aggiornato, aggiornato_da) VALUES (?, ?, ?, UTC_TIMESTAMP(), ?)")->execute([$id, $tipo === 'aziendale' ? 'ufficio' : 'ruolo', $tipo === 'aziendale' ? 'Direzione' : 'Datore di lavoro', $u['username']]);
    }
    registra('org_schema_salva', $nome);
    json_out(['ok' => true, 'id' => $id]);

case 'org_schema_elimina':
    $u = richiedi_perm('organigramma', 'M'); $id = (int)(input()['id'] ?? 0);
    $st = db()->prepare('SELECT * FROM org_schemi WHERE id = ? AND azienda_id = ?'); $st->execute([$id, AZ()]); $s = $st->fetch() ?: errore('Organigramma non trovato.', 404);
    db()->prepare('DELETE FROM org_schemi WHERE id = ?')->execute([$id]); registra('org_schema_elimina', $s['nome']); json_out(['ok' => true]);

case 'org_nodo_salva':
    // casella: nome, tipo, descrizione, tipo di nomina collegato, persone (dipendenti o esterni, responsabile, mansione)
    $u = richiedi_perm('organigramma', 'M'); $in = input(); $id = (int)($in['id'] ?? 0); $az = AZ();
    $sid = (int)($in['schemaId'] ?? 0); $st = db()->prepare('SELECT id FROM org_schemi WHERE id = ? AND azienda_id = ?'); $st->execute([$sid, $az]); $st->fetch() ?: errore('Organigramma non trovato.', 404);
    $padre = (int)($in['padreId'] ?? 0) ?: null;
    if ($padre && !db()->query("SELECT 1 FROM org_nodi WHERE id = $padre AND schema_id = $sid")->fetch()) errore('Casella superiore non valida.');
    if (!$id && !$padre && (int)db()->query("SELECT COUNT(*) FROM org_nodi WHERE schema_id = $sid AND padre_id IS NULL")->fetchColumn()) errore('Al vertice c\'è già una casella: aggiungi la nuova sotto una casella.');
    $nt = (int)($in['nominaTipoId'] ?? 0) ?: null; if ($nt && !db()->query("SELECT 1 FROM nomine_tipi WHERE id = $nt AND azienda_id = $az")->fetch()) errore('Tipo di nomina non valido.');
    $c = [testo($in['nome'] ?? '', 160, true, 'Nome della casella'), ($in['tipo'] ?? '') === 'ruolo' ? 'ruolo' : 'ufficio', testo($in['descrizione'] ?? '', 500, false, 'Descrizione'), $nt];
    $pdo = db(); $pdo->beginTransaction();
    if ($id) { if (!$pdo->query("SELECT 1 FROM org_nodi WHERE id = $id AND schema_id = $sid")->fetch()) errore('Casella non trovata.', 404);
        $pdo->prepare('UPDATE org_nodi SET nome = ?, tipo = ?, descrizione = ?, nomina_tipo_id = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute(array_merge($c, [$u['username'], $id])); }
    else { $ord = (int)$pdo->query("SELECT COALESCE(MAX(ordine), 0) + 10 FROM org_nodi WHERE schema_id = $sid AND padre_id " . ($padre ? "= $padre" : 'IS NULL'))->fetchColumn();
        $pdo->prepare('INSERT INTO org_nodi (schema_id, padre_id, nome, tipo, descrizione, nomina_tipo_id, ordine, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)')->execute(array_merge([$sid, $padre], $c, [$ord, $u['username']])); $id = (int)$pdo->lastInsertId(); }
    if (isset($in['persone']) && is_array($in['persone'])) {
        $pdo->exec("DELETE FROM org_nodi_persone WHERE nodo_id = $id"); $ins = $pdo->prepare('INSERT INTO org_nodi_persone (nodo_id, dipendente_id, esterno_id, responsabile, mansione, ordine) VALUES (?, ?, ?, ?, ?, ?)'); $visti = [];
        foreach (array_values($in['persone']) as $i => $p) {
            $d = (int)($p['dipendenteId'] ?? 0) ?: null; $e = $d ? null : ((int)($p['esternoId'] ?? 0) ?: null); if (!$d && !$e) continue;
            $k = $d ? "d$d" : "e$e"; if (isset($visti[$k])) errore('La stessa persona è indicata due volte nella casella.'); $visti[$k] = 1;
            if ($d && !$pdo->query("SELECT 1 FROM dipendenti WHERE id = $d AND azienda_id = $az")->fetch()) errore('Dipendente non valido.');
            if ($e && !$pdo->query("SELECT 1 FROM org_esterni WHERE id = $e AND azienda_id = $az")->fetch()) errore('Persona esterna non valida.');
            $ins->execute([$id, $d, $e, empty($p['responsabile']) ? 0 : 1, testo($p['mansione'] ?? '', 120, false, 'Mansione'), $i]);
        }
    }
    $pdo->commit(); registra('org_nodo_salva', $c[0]);
    json_out(['ok' => true, 'id' => $id]);

case 'org_nodo_sposta':
    // trascinamento: nuova casella superiore e posizione tra le sorelle (la casella non può finire sotto una sua sottocasella)
    $u = richiedi_perm('organigramma', 'M'); $in = input(); $id = (int)($in['id'] ?? 0);
    $n = db()->query("SELECT n.* FROM org_nodi n JOIN org_schemi s ON s.id = n.schema_id WHERE n.id = $id AND s.azienda_id = " . AZ())->fetch() ?: errore('Casella non trovata.', 404);
    $padre = (int)($in['padreId'] ?? 0) ?: null; $sid = (int)$n['schema_id'];
    if ($padre) { if (!db()->query("SELECT 1 FROM org_nodi WHERE id = $padre AND schema_id = $sid")->fetch()) errore('Casella superiore non valida.');
        for ($x = $padre, $g = 0; $x && $g < 100; $g++) { if ($x === $id) errore('Una casella non può andare sotto una sua sottocasella.'); $x = (int)db()->query("SELECT padre_id FROM org_nodi WHERE id = $x")->fetchColumn(); } }
    elseif ((int)db()->query("SELECT COUNT(*) FROM org_nodi WHERE schema_id = $sid AND padre_id IS NULL AND id <> $id")->fetchColumn()) errore('Al vertice c\'è già una casella: trascina sopra una casella.');
    $fr = array_map('intval', db()->query("SELECT id FROM org_nodi WHERE schema_id = $sid AND padre_id " . ($padre ? "= $padre" : 'IS NULL') . " AND id <> $id ORDER BY ordine, id")->fetchAll(PDO::FETCH_COLUMN));
    $pos = max(0, min(count($fr), (int)($in['posizione'] ?? count($fr)))); array_splice($fr, $pos, 0, [$id]);
    $pdo = db(); $pdo->beginTransaction(); $pdo->prepare('UPDATE org_nodi SET padre_id = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute([$padre, $u['username'], $id]);
    $up = $pdo->prepare('UPDATE org_nodi SET ordine = ? WHERE id = ?'); foreach ($fr as $i => $x) $up->execute([($i + 1) * 10, $x]);
    $pdo->commit(); json_out(['ok' => true]);

case 'org_nodo_elimina':
    $u = richiedi_perm('organigramma', 'M'); $id = (int)(input()['id'] ?? 0);
    $n = db()->query("SELECT n.* FROM org_nodi n JOIN org_schemi s ON s.id = n.schema_id WHERE n.id = $id AND s.azienda_id = " . AZ())->fetch() ?: errore('Casella non trovata.', 404);
    if (!$n['padre_id'] && (int)db()->query("SELECT COUNT(*) FROM org_nodi WHERE padre_id = $id")->fetchColumn()) errore('La casella di vertice si elimina solo quando non ha sottocaselle.');
    $pdo = db(); $pdo->beginTransaction();
    $pdo->prepare('UPDATE org_nodi SET padre_id = ? WHERE padre_id = ?')->execute([$n['padre_id'], $id]);   // le sottocaselle salgono di un livello
    $pdo->exec("DELETE FROM org_nodi WHERE id = $id"); $pdo->commit(); registra('org_nodo_elimina', $n['nome']); json_out(['ok' => true]);

case 'org_esterno_salva':
    $u = richiedi_perm('organigramma', 'M'); $in = input(); $id = (int)($in['id'] ?? 0); $az = AZ();
    $c = [testo($in['nominativo'] ?? '', 160, true, 'Cognome e nome'), testo($in['qualifica'] ?? '', 120, false, 'Qualifica'), id_o_null('fornitori', $in['fornitoreId'] ?? 0, 'Fornitore'),
        testo($in['email'] ?? '', 160, false, 'Email'), testo($in['telefono'] ?? '', 40, false, 'Telefono'), testo($in['note'] ?? '', 500, false, 'Note'), empty($in['attivo']) ? 0 : 1];
    if ($c[3] !== '' && !filter_var($c[3], FILTER_VALIDATE_EMAIL)) errore('Email non valida.');
    if ($id) { della_azienda('org_esterni', $id, 'Persona'); db()->prepare('UPDATE org_esterni SET nominativo = ?, qualifica = ?, fornitore_id = ?, email = ?, telefono = ?, note = ?, attivo = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute(array_merge($c, [$u['username'], $id])); }
    else { db()->prepare('INSERT INTO org_esterni (nominativo, qualifica, fornitore_id, email, telefono, note, attivo, aggiornato, aggiornato_da, azienda_id) VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?, ?)')->execute(array_merge($c, [$u['username'], $az])); $id = (int)db()->lastInsertId(); }
    registra('org_esterno_salva', $c[0]); json_out(['ok' => true, 'id' => $id]);

case 'org_esterno_elimina':
    $u = richiedi_perm('organigramma', 'M'); $id = (int)(input()['id'] ?? 0); della_azienda('org_esterni', $id, 'Persona');
    verifica_eliminabile('org_esterni', $id, 'la persona', 'segnala come non attiva');
    db()->prepare('DELETE FROM org_esterni WHERE id = ?')->execute([$id]); registra('org_esterno_elimina', (string)$id); json_out(['ok' => true]);

case 'nomina_tipo_salva':
    $u = richiedi_perm('organigramma', 'M'); $in = input(); $id = (int)($in['id'] ?? 0); $az = AZ();
    $cod = strtoupper(testo($in['codice'] ?? '', 10, true, 'Codice')); $dm = numero_o_null($in['durataMesi'] ?? null, 'Durata in mesi', 600);
    $c = [$cod, testo($in['nome'] ?? '', 160, true, 'Nome'), ($in['ambito'] ?? '') === 'area' ? 'area' : 'azienda', $dm === null || $dm <= 0 ? null : (int)$dm, empty($in['attivo']) ? 0 : 1];
    $st = db()->prepare('SELECT id FROM nomine_tipi WHERE azienda_id = ? AND codice = ? AND id <> ?'); $st->execute([$az, $cod, $id]); if ($st->fetch()) errore("Il codice $cod c'è già.");
    if ($id) { della_azienda('nomine_tipi', $id, 'Tipo di nomina'); db()->prepare('UPDATE nomine_tipi SET codice = ?, nome = ?, ambito = ?, durata_mesi = ?, attivo = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute(array_merge($c, [$u['username'], $id])); }
    else { db()->prepare('INSERT INTO nomine_tipi (codice, nome, ambito, durata_mesi, attivo, ordine, aggiornato, aggiornato_da, azienda_id) VALUES (?, ?, ?, ?, ?, (SELECT o FROM (SELECT COALESCE(MAX(ordine), 0) + 10 o FROM nomine_tipi WHERE azienda_id = ?) x), UTC_TIMESTAMP(), ?, ?)')
        ->execute(array_merge($c, [$az, $u['username'], $az])); $id = (int)db()->lastInsertId(); }
    registra('nomina_tipo_salva', $cod); json_out(['ok' => true, 'id' => $id]);

case 'nomina_tipo_elimina':
    $u = richiedi_perm('organigramma', 'M'); $id = (int)(input()['id'] ?? 0); della_azienda('nomine_tipi', $id, 'Tipo di nomina');
    verifica_eliminabile('nomine_tipi', $id, 'il tipo di nomina', 'segnalo come non attivo');
    db()->prepare('DELETE FROM nomine_tipi WHERE id = ?')->execute([$id]); registra('nomina_tipo_elimina', (string)$id); json_out(['ok' => true]);

case 'nomina_salva':
    $u = richiedi_perm('organigramma', 'M'); $in = input(); $id = (int)($in['id'] ?? 0); $az = AZ();
    $tp = (int)($in['tipoId'] ?? 0); $st = db()->prepare('SELECT * FROM nomine_tipi WHERE id = ? AND azienda_id = ?'); $st->execute([$tp, $az]); $T = $st->fetch() ?: errore('Scegli il tipo di nomina.');
    $d = (int)($in['dipendenteId'] ?? 0) ?: null; $e = $d ? null : ((int)($in['esternoId'] ?? 0) ?: null);
    if (!$d && !$e) errore('Scegli la persona nominata.');
    if ($d && !db()->query("SELECT 1 FROM dipendenti WHERE id = $d AND azienda_id = $az")->fetch()) errore('Dipendente non valido.');
    if ($e && !db()->query("SELECT 1 FROM org_esterni WHERE id = $e AND azienda_id = $az")->fetch()) errore('Persona esterna non valida.');
    $amb = ($in['ambito'] ?? $T['ambito']) === 'area' ? 'area' : 'azienda';
    $aree = $amb === 'area' ? array_values(array_intersect(array_map('intval', (array)($in['aree'] ?? [])), array_column(org_aree($az), 'id'))) : [];
    if ($amb === 'area' && !$aree) errore('Indica almeno un\'area della nomina.');
    $dn = data_iso($in['dataNomina'] ?? '', 'data della nomina') ?: errore('Indica la data della nomina.');
    $sc = data_iso($in['scadenza'] ?? '', 'scadenza'); $ce = data_iso($in['cessataIl'] ?? '', 'cessata il');
    if ($sc === null && $T['durata_mesi'] && empty($in['senzaScadenza'])) $sc = gmdate('Y-m-d', strtotime("$dn +{$T['durata_mesi']} months -1 day"));   // scadenza proposta dalla durata del tipo
    if ($sc && $sc < $dn) errore('La scadenza è prima della data della nomina.'); if ($ce && $ce < $dn) errore('La cessazione è prima della data della nomina.');
    $c = [$tp, $d, $e, $amb, $dn, $sc, $ce, testo($in['note'] ?? '', 1000, false, 'Note')];
    $pdo = db(); $pdo->beginTransaction();
    if ($id) { della_azienda('nomine', $id, 'Nomina'); $pdo->prepare('UPDATE nomine SET tipo_id = ?, dipendente_id = ?, esterno_id = ?, ambito = ?, data_nomina = ?, scadenza = ?, cessata_il = ?, note = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute(array_merge($c, [$u['username'], $id])); }
    else { $pdo->prepare('INSERT INTO nomine (tipo_id, dipendente_id, esterno_id, ambito, data_nomina, scadenza, cessata_il, note, aggiornato, aggiornato_da, azienda_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?, ?)')->execute(array_merge($c, [$u['username'], $az])); $id = (int)$pdo->lastInsertId(); }
    $pdo->exec("DELETE FROM nomine_aree WHERE nomina_id = $id"); $ia = $pdo->prepare('INSERT INTO nomine_aree (nomina_id, area_id) VALUES (?, ?)'); foreach ($aree as $a) $ia->execute([$id, $a]);
    $pdo->commit(); registra('nomina_salva', $T['codice'] . ' ' . $id); json_out(['ok' => true, 'id' => $id]);

case 'nomina_elimina':
    $u = richiedi_perm('organigramma', 'M'); $id = (int)(input()['id'] ?? 0); della_azienda('nomine', $id, 'Nomina');
    elimina_allegati('nomina', $id); db()->prepare('DELETE FROM nomine WHERE id = ?')->execute([$id]); registra('nomina_elimina', (string)$id); json_out(['ok' => true]);

case 'lf_dati':
    // Acquisti → Listini fornitori: i listini sono documenti LIF (v213) con il flusso autorizzativo «listini» (in Strade; nel Facility sono autorizzati da subito)
    $u = lf_richiedi(); $az = AZ(); $F = lf_flusso(); $t = (int)lif_tipo($az)['id'];
    $H = db()->query("SELECT h.*, f.ragione_sociale fornitore, (SELECT COUNT(*) FROM md_righe r WHERE r.testa_id = h.id) n, (SELECT COUNT(*) FROM md_righe r JOIN md_righe x ON x.origine_riga_id = r.id WHERE r.testa_id = h.id) usi
        FROM md_teste h JOIN fornitori f ON f.id = h.fornitore_id WHERE h.azienda_id = $az AND h.tipo_id = $t ORDER BY f.ragione_sociale, h.data DESC, h.id DESC")->fetchAll();
    $SG = flusso_doc_storico(array_column($H, 'id')); $PS = $F ? flusso_doc_passi_aut($F, null) : [];
    $L = array_map(fn($h) => lf_json($h, $SG[(int)$h['id']] ?? [], $u, $F, $PS), $H);
    $st = db()->prepare('SELECT id, ragione_sociale, attivo FROM fornitori WHERE azienda_id = ? ORDER BY ragione_sociale'); $st->execute([$az]);
    json_out(['listini' => $L, 'fornitori' => array_map(fn($f) => ['id' => (int)$f['id'], 'nome' => $f['ragione_sociale'], 'attivo' => (int)$f['attivo']], $st->fetchAll()),
        'modifica' => lf_puo_proporre($u) ? 1 : 0, 'approvazione' => $F ? 1 : 0, 'autorizza' => count(array_filter($L, fn($l) => $l['puoDecidere'])) ? 1 : 0, 'passi' => array_column($PS, 'nome'), 'utente' => $u['username']]);

case 'lf_listino':
    lf_richiedi();
    $h = lif_mio((int)($_GET['id'] ?? 0));
    $st = db()->prepare('SELECT r.*, a.codice, a.descrizione ades, a.um um_art, af.codice cod_forn, (SELECT COUNT(*) FROM md_righe x WHERE x.origine_riga_id = r.id) usi FROM md_righe r JOIN articoli a ON a.id = r.articolo_id
        LEFT JOIN articoli_fornitori af ON af.articolo_id = r.articolo_id AND af.fornitore_id = ? WHERE r.testa_id = ? ORDER BY a.codice'); $st->execute([$h['fornitore_id'], $h['id']]);
    $SG = flusso_doc_storico([(int)$h['id']]);
    json_out(['righe' => array_map(fn($r) => ['articoloId' => (int)$r['articolo_id'], 'codice' => $r['codice'], 'descrizione' => $r['ades'], 'um' => $r['um'] ?: $r['um_art'],
        'prezzo' => (float)$r['prezzo'], 'note' => $r['note'] ?? '', 'codiceFornitore' => $r['cod_forn'] ?? '', 'usi' => (int)$r['usi']], $st->fetchAll()), 'storico' => $SG[(int)$h['id']]['eventi'] ?? []]);

case 'cpa_dati':
    // v215: Acquisti → Contratti passivi (Strade): contratti con il flusso «contratti_passivi», tabelle di Project per le righe
    $u = cpa_richiedi(); $az = AZ(); $F = cpa_flusso(); $t = (int)cp_tipo($az)['id'];
    $H = db()->query("SELECT h.*, f.ragione_sociale fornitore, (SELECT COUNT(*) FROM md_righe r WHERE r.testa_id = h.id) n FROM md_teste h JOIN fornitori f ON f.id = h.fornitore_id WHERE h.azienda_id = $az AND h.tipo_id = $t ORDER BY h.anno DESC, h.numero DESC")->fetchAll();
    $SG = flusso_doc_storico(array_column($H, 'id')); $PS = $F;
    $L = array_map(function ($h) use ($SG, $u, $F) { $R = db()->query("SELECT * FROM md_righe WHERE testa_id = {$h['id']}")->fetchAll(); $v = cp_valore($R);
        return ['numero' => 'CP ' . $h['anno'] . '/' . $h['numero']] + lf_json($h, $SG[(int)$h['id']] ?? [], $u, $F, flusso_doc_passi_aut($F, $v), $v) + ['oggetto' => $h['oggetto'] ?? '', 'data' => $h['data'], 'valore' => $v,
            'dal' => $R ? min(array_column($R, 'data_inizio')) : '', 'al' => $R && !in_array(null, array_column($R, 'data_fine'), true) ? max(array_column($R, 'data_fine')) : '']; }, $H);
    $tab = fn($q) => array_map(fn($x) => ['id' => (int)$x['id'], 'codice' => $x['codice'], 'descrizione' => $x['descrizione']], db()->query($q)->fetchAll());
    $st = db()->prepare('SELECT id, ragione_sociale, attivo FROM fornitori WHERE azienda_id = ? ORDER BY ragione_sociale'); $st->execute([$az]);
    json_out(['contratti' => $L, 'fornitori' => array_map(fn($f) => ['id' => (int)$f['id'], 'nome' => $f['ragione_sociale'], 'attivo' => (int)$f['attivo']], $st->fetchAll()),
        'vds' => $tab("SELECT id, codice, descrizione FROM voci_spesa WHERE azienda_id = $az AND attivo = 1 ORDER BY codice"), 'cdc' => $tab("SELECT id, codice, descrizione FROM centri_costo WHERE azienda_id = $az AND attivo = 1 ORDER BY codice"),
        'pdc' => $tab("SELECT id, codice, descrizione FROM pdc WHERE azienda_id = $az AND attivo = 1 ORDER BY codice"), 'frequenze' => CP_FREQUENZE,
        'modifica' => cpa_puo_proporre($u) ? 1 : 0, 'fattura' => puo($u, 'contratti_passivi', 'M') ? 1 : 0, 'autorizza' => count(array_filter($L, fn($l) => $l['puoDecidere'])) ? 1 : 0, 'utente' => $u['username']]);

case 'cpa_contratto':
    cpa_richiedi(); $h = cpa_mio((int)($_GET['id'] ?? 0));
    $R = db()->query("SELECT r.*, (SELECT COUNT(*) FROM md_righe f JOIN md_teste x ON x.id = f.testa_id WHERE f.origine_riga_id = r.id AND x.stato <> 'annullato') usi FROM md_righe r WHERE r.testa_id = {$h['id']} ORDER BY r.ordine")->fetchAll();
    $SG = flusso_doc_storico([(int)$h['id']]);
    json_out(['righe' => array_map(fn($r) => ['id' => (int)$r['id'], 'descrizione' => $r['descrizione'], 'voceSpesaId' => (int)($r['voce_spesa_id'] ?? 0), 'centroCostoId' => (int)($r['centro_costo_id'] ?? 0), 'pdcId' => (int)($r['pdc_id'] ?? 0),
        'dataInizio' => $r['data_inizio'], 'dataFine' => $r['data_fine'] ?? '', 'canone' => (float)$r['prezzo'], 'frequenza' => (int)$r['frequenza'], 'anticipata' => (int)$r['anticipata'], 'usi' => (int)$r['usi']], $R), 'storico' => $SG[(int)$h['id']]['eventi'] ?? []]);

case 'cpa_salva':
    // v215: testata e righe del contratto passivo; ogni salvataggio lo propone (flusso «contratti_passivi», soglie sul valore); le righe già fatturate restano collegate
    $u = cpa_richiedi(true); $in = input(); $id = (int)($in['id'] ?? 0); $az = AZ(); $t = cp_tipo($az);
    $forn = (int)($in['fornitoreId'] ?? 0); if (!$forn) errore('Scegli il fornitore.'); della_azienda('fornitori', $forn, 'Fornitore');
    $h = ['fornitore_id' => $forn, 'riferimento' => testo($in['riferimento'] ?? '', 80, false, 'Numero del contratto del fornitore'), 'data' => data_iso($in['data'] ?? '', 'data del contratto') ?: errore('Indica la data del contratto.'),
        'oggetto' => testo($in['oggetto'] ?? '', 2000, true, 'Oggetto del contratto'), 'note' => testo($in['note'] ?? '', 4000, false, 'Note')];
    $att = !isset($in['attivo']) || !empty($in['attivo']);
    $R = [];
    foreach (array_values((array)($in['righe'] ?? [])) as $i => $r) {
        $n = 'Riga ' . ($i + 1); $chk = fn($tab, $x, $lab) => ($x = (int)$x) && db()->query("SELECT 1 FROM $tab WHERE id = $x AND azienda_id = $az")->fetchColumn() ? $x : errore("$n: scegli $lab.");
        $f = (int)($r['frequenza'] ?? -1); if (!isset(CP_FREQUENZE[$f])) errore("$n: scegli la frequenza di fatturazione.");
        $dal = data_iso($r['dataInizio'] ?? '', 'inizio') ?: errore("$n: indica la data di inizio."); $al = data_iso($r['dataFine'] ?? '', 'fine'); if ($al && $al < $dal) errore("$n: la fine è prima dell'inizio.");
        $c = numero_o_null($r['canone'] ?? null, "$n: canone", 99999999); if ($c === null || $c <= 0) errore("$n: indica il canone del periodo.");
        $R[] = ['id' => (int)($r['id'] ?? 0), 'descrizione' => testo($r['descrizione'] ?? '', 255, true, "$n: descrizione"), 'voce_spesa_id' => $chk('voci_spesa', $r['voceSpesaId'] ?? 0, 'la voce di spesa (VdS) di Project'),
            'centro_costo_id' => $chk('centri_costo', $r['centroCostoId'] ?? 0, 'il centro di costo di Project'), 'pdc_id' => ($p = (int)($r['pdcId'] ?? 0)) ? $chk('pdc', $p, 'il conto') : null,
            'data_inizio' => $dal, 'data_fine' => $al, 'prezzo' => $c, 'quantita' => 1, 'importo' => $c, 'frequenza' => $f, 'anticipata' => $f === 0 ? 1 : (empty($r['anticipata']) ? 0 : 1), 'note' => '', 'um' => ''];
    }
    if (!$R) errore('Aggiungi almeno una riga (canone).');
    $pdo = db(); $pdo->beginTransaction();
    if ($id) { cpa_mio($id); $pdo->prepare('UPDATE md_teste SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($h))) . ', aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute(array_merge(array_values($h), [$u['username'], $id]));
        $V = []; foreach ($pdo->query("SELECT r.id, r.descrizione, (SELECT COUNT(*) FROM md_righe f WHERE f.origine_riga_id = r.id) usi FROM md_righe r WHERE r.testa_id = $id") as $x) $V[(int)$x['id']] = $x;
        $keep = array_filter(array_column($R, 'id'), fn($x) => isset($V[$x]));
        foreach ($V as $rid => $x) if (!in_array($rid, $keep, true)) { if ((int)$x['usi']) errore("La riga «{$x['descrizione']}» è già fatturata: non si toglie (mettile una data di fine)."); $pdo->exec("DELETE FROM md_righe WHERE id = $rid"); }
        $cols = ['descrizione', 'voce_spesa_id', 'centro_costo_id', 'pdc_id', 'data_inizio', 'data_fine', 'prezzo', 'quantita', 'importo', 'frequenza', 'anticipata'];
        $up = $pdo->prepare('UPDATE md_righe SET ' . implode(', ', array_map(fn($k) => "$k = ?", $cols)) . ', ordine = ? WHERE id = ?');
        $ins = $pdo->prepare('INSERT INTO md_righe (testa_id, ' . implode(', ', $cols) . ', ordine, um, note) VALUES (?, ' . str_repeat('?, ', count($cols)) . "?, '', '')");
        foreach ($R as $o => $r) { $v = array_map(fn($k) => $r[$k], $cols); if ($r['id'] && isset($V[$r['id']])) $up->execute(array_merge($v, [$o + 1, $r['id']])); else $ins->execute(array_merge([$id], $v, [$o + 1])); }
        md_totale($id);
    } else $id = md_crea($az, 'CP', $h + ['stato' => 'bozza'], $R, $u['username']);
    $fn = (string)db()->query("SELECT ragione_sociale FROM fornitori WHERE id = $forn")->fetchColumn(); $val = cp_valore(db()->query("SELECT * FROM md_righe WHERE testa_id = $id")->fetchAll());
    $stato = !$att ? 'chiuso' : flusso_doc_proponi($id, 'contratti_passivi', $u, $val, "contratto passivo «" . mb_substr($h['oggetto'], 0, 80) . "» di $fn (valore € " . number_format($val, 2, ',', '.') . ')');
    if (!$att) $pdo->prepare("UPDATE md_teste SET stato = 'chiuso', passo_aut = NULL WHERE id = ?")->execute([$id]);
    $pdo->commit(); registra('cpa_salva', "CP $id $stato"); json_out(['ok' => true, 'id' => $id, 'stato' => $stato]);

case 'cpa_approva':
    $u = cpa_richiedi(); $in = input(); $h = cpa_mio((int)($in['id'] ?? 0)); $az_ = ($in['azione'] ?? '') === 'rifiuta' ? 'rifiuta' : 'approva';
    $val = cp_valore(db()->query("SELECT * FROM md_righe WHERE testa_id = {$h['id']}")->fetchAll()); $fn = (string)db()->query('SELECT ragione_sociale FROM fornitori WHERE id = ' . (int)$h['fornitore_id'])->fetchColumn();
    $pdo = db(); $pdo->beginTransaction();
    $st = flusso_doc_decidi((int)$h['id'], 'contratti_passivi', $u, $az_, testo($in['note'] ?? '', 500, false, 'Note'), $val, "contratto passivo «" . mb_substr((string)$h['oggetto'], 0, 80) . "» di $fn");
    $pdo->commit(); registra('cpa_approva', "CP {$h['id']} $az_ → $st"); json_out(['ok' => true, 'stato' => $st]);

case 'cpa_elimina':
    $u = cpa_richiedi(true); $h = cpa_mio((int)(input()['id'] ?? 0));
    if ((int)db()->query("SELECT COUNT(*) FROM md_righe r JOIN md_righe f ON f.origine_riga_id = r.id WHERE r.testa_id = {$h['id']}")->fetchColumn()) errore('Il contratto ha rate fatturate: non si elimina (segnalo come non attivo o metti la data di fine alle righe).');
    if ($h['stato'] === 'autorizzato' && !puo($u, 'contratti_passivi', 'M')) errore('Un contratto autorizzato lo elimina solo chi gestisce i contratti passivi.', 403);
    db()->prepare('DELETE FROM md_teste WHERE id = ?')->execute([$h['id']]); registra('cpa_elimina', "CP {$h['id']}"); json_out(['ok' => true]);

case 'cpa_rate':
    // rate dei contratti autorizzati da fatturare nel mese (e arretrate) e già fatturate nel mese, come le rate dei contratti attivi
    cpa_richiedi(); $anno = (int)($_GET['anno'] ?? date('Y')); $mese = max(1, min(12, (int)($_GET['mese'] ?? date('n'))));
    json_out(['rate' => cp_rate(AZ(), $anno, $mese, !empty($_GET['arretrate']))]);

case 'cpa_fattura':
    // genera la fattura del fornitore (FF confermata) con le rate scelte: numero e data della fattura ricevuta; ogni periodo si fattura una volta
    $u = cpa_richiedi(); if (!puo($u, 'contratti_passivi', 'M') && !puo($u, 'str_documenti', 'M')) errore('Non hai i permessi per registrare le fatture dei fornitori.', 403);
    $in = input(); $az = AZ(); $num = testo($in['numero'] ?? '', 80, true, 'Numero della fattura del fornitore'); $data = data_iso($in['data'] ?? '', 'data della fattura') ?: errore('Indica la data della fattura.');
    $X = []; $forn = null;
    foreach ((array)($in['rate'] ?? []) as $i => $x) {
        $rid = (int)($x['rigaId'] ?? 0); $dal = data_iso($x['dal'] ?? '', 'periodo') ?: errore('Rata non valida.');
        $r = db()->query("SELECT r.*, h.fornitore_id, h.stato, h.azienda_id FROM md_righe r JOIN md_teste h ON h.id = r.testa_id JOIN md_tipi t ON t.id = h.tipo_id WHERE r.id = $rid AND t.codice = 'CP'")->fetch();
        if (!$r || (int)$r['azienda_id'] !== $az) errore('Rata non trovata.', 404); if ($r['stato'] !== 'autorizzato') errore('Il contratto della rata non è autorizzato.');
        if ($forn !== null && $forn !== (int)$r['fornitore_id']) errore('Le rate devono essere dello stesso fornitore (una fattura per fornitore).'); $forn = (int)$r['fornitore_id'];
        $P = (int)$r['frequenza'] === 0 ? [[$r['data_inizio'], $r['data_inizio'], 1.0]] : cp_periodi($r['data_inizio'], $r['data_fine'] ?: date('Y-m-d', strtotime("$dal +1 year")), (int)$r['frequenza']);
        $p = array_values(array_filter($P, fn($q) => $q[0] === $dal))[0] ?? errore('Il periodo della rata non corrisponde al contratto.');
        if (db()->query("SELECT 1 FROM md_righe f JOIN md_teste h ON h.id = f.testa_id WHERE f.origine_riga_id = $rid AND f.data_inizio = '$dal' AND h.stato <> 'annullato'")->fetchColumn()) errore("La rata dal " . date('d/m/Y', strtotime($dal)) . ' è già fatturata.');
        $imp = numero_o_null($x['importo'] ?? null, 'Importo', 99999999) ?? round((float)$r['prezzo'] * $p[2], 2);
        $X[] = ['descrizione' => mb_substr($r['descrizione'] . ' · ' . date('d/m/Y', strtotime($p[0])) . ($p[1] !== $p[0] ? '–' . date('d/m/Y', strtotime($p[1])) : ''), 0, 255), 'um' => '', 'quantita' => 1, 'prezzo' => $imp,
            'origine_riga_id' => $rid, 'voce_spesa_id' => $r['voce_spesa_id'], 'centro_costo_id' => $r['centro_costo_id'], 'pdc_id' => $r['pdc_id'], 'data_inizio' => $p[0], 'data_fine' => $p[1], 'note' => ''];
    }
    if (!$X) errore('Scegli le rate da fatturare.');
    $pdo = db(); $pdo->beginTransaction();
    $id = md_crea($az, 'FF', ['data' => $data, 'fornitore_id' => $forn, 'riferimento' => $num, 'data_rif' => $data, 'stato' => 'confermato', 'note' => 'Fattura dalle rate dei contratti passivi'], $X, $u['username']);
    $pdo->commit(); registra('cpa_fattura', "FF $id n. $num (" . count($X) . ' rate)'); json_out(['ok' => true, 'id' => $id]);

case 'lf_articoli':
    // articoli attivi da mettere nel listino, con il codice del fornitore (codifica sull'articolo)
    lf_richiedi(); $az = AZ(); $f = (int)($_GET['fornitore'] ?? 0);
    $st = db()->prepare('SELECT a.id, a.codice, a.descrizione, a.um, af.codice cod_forn FROM articoli a LEFT JOIN articoli_fornitori af ON af.articolo_id = a.id AND af.fornitore_id = ?
        WHERE a.azienda_id = ? AND a.attivo = 1 ORDER BY af.articolo_id IS NULL, a.codice'); $st->execute([$f, $az]);
    json_out(['articoli' => array_map(fn($a) => ['id' => (int)$a['id'], 'codice' => $a['codice'], 'descrizione' => $a['descrizione'], 'um' => $a['um'], 'codiceFornitore' => $a['cod_forn'], 'delFornitore' => $a['cod_forn'] !== null ? 1 : 0], $st->fetchAll())]);

case 'lf_salva':
    // v213: testata e righe del documento LIF; in Strade ogni salvataggio (nuovo o modifica) lo propone: si usa solo dopo l'autorizzazione del flusso «listini»
    $u = lf_richiedi(true); $in = input(); $id = (int)($in['id'] ?? 0); $az = AZ(); $F = lf_flusso(); $t = lif_tipo($az);
    $forn = (int)($in['fornitoreId'] ?? 0); if (!$forn) errore('Scegli il fornitore.'); della_azienda('fornitori', $forn, 'Fornitore');
    $cod = testo($in['codice'] ?? '', 80, false, 'Codice'); $nome = testo($in['nome'] ?? '', 200, true, 'Nome del listino');
    $dal = data_iso($in['validoDal'] ?? '', 'valido dal'); $al = data_iso($in['validoAl'] ?? '', 'valido al');
    if (!$dal) errore('Indica da quando vale il listino (valido dal).');
    if ($al && $al < $dal) errore('La data «valido al» è prima di «valido dal».');
    $note = testo($in['note'] ?? '', 4000, false, 'Note'); $att = empty($in['attivo']) ? 0 : 1;
    if ($cod !== '') { $st = db()->prepare('SELECT 1 FROM md_teste WHERE azienda_id = ? AND tipo_id = ? AND LOWER(riferimento) = LOWER(?) AND id <> ?'); $st->execute([$az, $t['id'], $cod, $id]); if ($st->fetch()) errore("Il codice $cod è già usato da un altro listino."); }
    $R = []; $chk = db()->prepare('SELECT id, codice, um FROM articoli WHERE id = ? AND azienda_id = ?');
    foreach (array_values((array)($in['righe'] ?? [])) as $i => $r) {
        $aid = (int)($r['articoloId'] ?? 0); $chk->execute([$aid, $az]); $a = $chk->fetch(); if (!$a) errore('Riga ' . ($i + 1) . ': articolo non trovato.');
        if (isset($R[$aid])) errore("L'articolo {$a['codice']} compare due volte nel listino.");
        $pz = numero_o_null($r['prezzo'] ?? null, 'Prezzo dell\'articolo ' . $a['codice'], 99999999); if ($pz === null) errore("Manca il prezzo dell'articolo {$a['codice']}.");
        $R[$aid] = ['um' => testo($r['um'] ?? '', 10, false, 'Unità di misura') ?: $a['um'], 'prezzo' => $pz, 'note' => testo($r['note'] ?? '', 255, false, 'Note della riga'), 'codice' => $a['codice']];
    }
    // lo stesso articolo non può avere due prezzi validi nello stesso periodo per lo stesso fornitore (listini attivi non rifiutati)
    if ($att && $R) {
        $st = db()->prepare("SELECT DISTINCT a.codice, h.oggetto nome FROM md_righe r JOIN md_teste h ON h.id = r.testa_id JOIN articoli a ON a.id = r.articolo_id
            WHERE h.tipo_id = ? AND h.stato IN " . LIF_ATTIVI . " AND h.fornitore_id = ? AND h.id <> ? AND r.articolo_id IN (" . implode(',', array_keys($R)) . ")
            AND (h.data_fine IS NULL OR h.data_fine >= ?) AND (? IS NULL OR h.data <= ?) ORDER BY a.codice LIMIT 6");
        $st->execute([$t['id'], $forn, $id, $dal, $al, $al]); $X = $st->fetchAll();
        if ($X) errore('Questi articoli hanno già un prezzo valido nello stesso periodo in un altro listino del fornitore («' . $X[0]['nome'] . '»): ' . implode(', ', array_slice(array_column($X, 'codice'), 0, 5))
            . (count($X) > 5 ? '…' : '') . '. Chiudi prima l\'altro listino (valido al) o togli gli articoli.');
    }
    $pdo = db(); $pdo->beginTransaction();
    $h = ['data' => $dal, 'data_fine' => $al, 'fornitore_id' => $forn, 'oggetto' => $nome, 'riferimento' => $cod, 'note' => $note];
    if ($id) { $prima = lif_mio($id);
        if ($F && $prima['stato'] === 'in_autorizzazione' && !lf_puo_proporre($u)) errore('Il listino è in autorizzazione.');
        $pdo->prepare('UPDATE md_teste SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($h))) . ', aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute(array_merge(array_values($h), [$u['username'], $id]));
        // righe: si aggiornano per articolo (le righe già usate da RP e altri documenti restano collegate)
        $V = []; foreach ($pdo->query("SELECT r.id, r.articolo_id, (SELECT COUNT(*) FROM md_righe x WHERE x.origine_riga_id = r.id) usi, a.codice FROM md_righe r JOIN articoli a ON a.id = r.articolo_id WHERE r.testa_id = $id") as $x) $V[(int)$x['articolo_id']] = $x;
        foreach ($V as $aid => $x) if (!isset($R[$aid])) { if ((int)$x['usi']) errore("L'articolo {$x['codice']} del listino è già usato in documenti: non si toglie (chiudi il listino e fanne una nuova versione)."); $pdo->exec("DELETE FROM md_righe WHERE id = {$x['id']}"); }
        $up = $pdo->prepare('UPDATE md_righe SET um = ?, prezzo = ?, note = ?, ordine = ? WHERE id = ?'); $ins = $pdo->prepare('INSERT INTO md_righe (testa_id, ordine, articolo_id, um, quantita, prezzo, note) VALUES (?, ?, ?, ?, 0, ?, ?)');
        $o = 0; foreach ($R as $aid => $r) { $o++; if (isset($V[$aid])) $up->execute([$r['um'], $r['prezzo'], $r['note'], $o, $V[$aid]['id']]); else $ins->execute([$id, $o, $aid, $r['um'], $r['prezzo'], $r['note']]); }
    } else {
        $id = md_crea($az, 'LIF', $h + ['stato' => 'bozza'], array_map(fn($aid, $r) => ['articolo_id' => $aid, 'um' => $r['um'], 'quantita' => 0, 'prezzo' => $r['prezzo'], 'note' => $r['note']], array_keys($R), $R), $u['username']);
        $pdo->prepare('UPDATE md_teste SET data_fine = ? WHERE id = ?')->execute([$al, $id]);
    }
    $fn = (string)db()->query("SELECT ragione_sociale FROM fornitori WHERE id = $forn")->fetchColumn();
    if (!$att) $stato = 'chiuso';
    elseif ($F) $stato = flusso_doc_proponi($id, 'listini', $u, null, "listino «{$nome}» di {$fn} (" . count($R) . ' articoli, dal ' . date('d/m/Y', strtotime($dal)) . ($al ? ' al ' . date('d/m/Y', strtotime($al)) : '') . ')');
    else $stato = 'autorizzato';   // Facility: senza flusso
    if (!$F || !$att) $pdo->prepare('UPDATE md_teste SET stato = ?, passo_aut = NULL WHERE id = ?')->execute([$stato, $id]);
    $pdo->commit();
    registra('lf_salva', "$nome (" . count($R) . " articoli) $stato");
    json_out(['ok' => true, 'id' => $id, 'proposto' => $stato === 'in_autorizzazione' ? 1 : 0, 'stato' => $stato]);

case 'lf_approva':
    // v213: autorizza o rifiuta il passo corrente del flusso «listini» (Amministrazione → Flussi autorizzativi)
    $u = lf_richiedi(); if (!lf_flusso()) errore('L\'autorizzazione dei listini vale nella divisione Strade.');
    $in = input(); $h = lif_mio((int)($in['id'] ?? 0)); $az_ = ($in['azione'] ?? '') === 'rifiuta' ? 'rifiuta' : 'approva';
    if ($az_ === 'approva' && ($X = lif_sovrapposti($h))) errore('Questi articoli hanno già un prezzo autorizzato nello stesso periodo nel listino «' . $X[0]['nome'] . '»: ' . implode(', ', array_column($X, 'codice')) . '. Va chiuso prima quel listino (valido al).');
    $pdo = db(); $pdo->beginTransaction();
    $fn = (string)db()->query('SELECT ragione_sociale FROM fornitori WHERE id = ' . (int)$h['fornitore_id'])->fetchColumn();
    $st = flusso_doc_decidi((int)$h['id'], 'listini', $u, $az_, testo($in['note'] ?? '', 500, false, 'Note'), null, "listino «{$h['oggetto']}» di $fn");
    $pdo->commit(); registra('lf_approva', "{$h['oggetto']} $az_ → $st"); json_out(['ok' => true, 'stato' => $st]);

case 'lf_elimina':
    $u = lf_richiedi(true);
    $h = lif_mio((int)(input()['id'] ?? 0));
    if ($h['stato'] === 'autorizzato' && !puo($u, 'listini_fornitori', 'M')) errore('Un listino autorizzato lo elimina solo chi gestisce i listini dei fornitori.', 403);
    if ($n = (int)db()->query("SELECT COUNT(*) FROM md_righe r JOIN md_righe x ON x.origine_riga_id = r.id WHERE r.testa_id = {$h['id']}")->fetchColumn()) errore("Il listino è usato in $n righe di documenti (RP, ordini…): non si elimina. Segnalo come non attivo o chiudilo con la data «valido al».");
    db()->prepare('DELETE FROM md_teste WHERE id = ?')->execute([$h['id']]);
    registra('lf_elimina', $h['oggetto']);
    json_out(['ok' => true]);

case 'listino_salva':
    $u = richiedi_perm('listini', 'M');
    $in = input();
    $id = (int)($in['id'] ?? 0);
    $nome = testo($in['nome'] ?? '', 150, true, 'Nome del listino');
    $cli = id_o_null('clienti', $in['clienteId'] ?? 0, 'Cliente di fatturazione');
    $cant = id_o_null('cantieri', $in['cantiereId'] ?? 0, 'Cantiere');
    if (!$cli === !$cant) errore('Collega il listino a un cliente di fatturazione oppure a un cantiere (uno dei due).');
    $dal = data_iso($in['validoDal'] ?? '', 'valido dal');
    $al = data_iso($in['validoAl'] ?? '', 'valido al');
    if ($dal && $al && $al < $dal) errore('La data "valido al" è precedente a "valido dal".');
    $note = testo($in['note'] ?? '', 5000, false, 'Note');
    $att = empty($in['attivo']) ? 0 : 1;
    $righe = $in['righe'] ?? [];
    if (!is_array($righe)) errore('Righe non valide.');
    $pdo = db();
    $pdo->beginTransaction();
    if ($id) {
        listino_mio($id);
        $pdo->prepare('UPDATE listini SET nome = ?, cliente_id = ?, cantiere_id = ?, valido_dal = ?, valido_al = ?, note = ?, attivo = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')
            ->execute([$nome, $cli, $cant, $dal, $al, $note, $att, $u['username'], $id]);
    } else {
        $pdo->prepare("INSERT INTO listini (divisione_id, nome, cliente_id, cantiere_id, valido_dal, valido_al, note, attivo, aggiornato_da, azienda_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
            ->execute([(int)divisione_corrente()['id'], $nome, $cli, $cant, $dal, $al, $note, $att, $u['username'], AZ()]);
        $id = (int)$pdo->lastInsertId();
    }
    $pdo->prepare('DELETE FROM listino_righe WHERE listino_id = ?')->execute([$id]);
    $ins = $pdo->prepare('INSERT INTO listino_righe (listino_id, articolo_id, um, prezzo) VALUES (?, ?, ?, ?)');
    $visti = [];
    foreach ($righe as $r) {
        $aid = id_o_null('articoli', $r['articoloId'] ?? 0, 'Articolo');
        if (!$aid) errore('Ogni riga del listino deve avere un articolo.');
        if (isset($visti[$aid])) errore('Lo stesso articolo compare due volte nel listino.');
        $visti[$aid] = 1;
        $pr = numero_o_null($r['prezzo'] ?? null, 'Prezzo unitario', 99999999) ?? 0;
        $ins->execute([$id, $aid, testo($r['um'] ?? '', 10, false, 'Unità di misura'), $pr]);
    }
    $pdo->commit();
    registra('listino_salva', "$nome (" . count($righe) . ' articoli)');
    json_out(['ok' => true, 'id' => $id]);

case 'listino_elimina':
    richiedi_perm('listini', 'M');
    $id = (int)(input()['id'] ?? 0);
    listino_mio($id);
    verifica_eliminabile('listini', $id, 'il listino', 'segnalo come non attivo');
    db()->prepare('DELETE FROM listini WHERE id = ?')->execute([$id]);
    registra('listino_elimina', (string)$id);
    json_out(['ok' => true]);

/* ================= rendicontazione delle richieste extra ================= */
case 'rendiconto':
    $u = richiedi_perm('richieste', 'L');
    $q = richiesta_visibile($u, (int)($_GET['richiesta'] ?? 0));
    $st = db()->prepare('SELECT * FROM richiesta_righe WHERE richiesta_id = ? ORDER BY ordine, id');
    $st->execute([$q['id']]);
    $righe = array_map(fn($r) => ['data' => $r['data_esecuzione'] ?? '', 'note' => $r['note'] ?? '', 'id' => (int)$r['id'], 'articoloId' => (int)($r['articolo_id'] ?? 0), 'listinoId' => (int)($r['listino_id'] ?? 0), 'origine' => $r['origine'],
        'codice' => $r['codice'], 'descrizione' => $r['descrizione'], 'um' => $r['um'], 'quantita' => (float)$r['quantita'], 'prezzo' => (float)$r['prezzo']], $st->fetchAll());
    json_out(['righe' => $righe, 'prezzi' => prezzi_disponibili($q), 'bloccato' => rendiconto_bloccato((int)$q['id'])]);

case 'rendiconto_salva':
    $u = richiedi_perm('richieste', 'M');
    $in = input();
    $q = richiesta_visibile($u, (int)($in['richiestaId'] ?? 0));
    if (rendiconto_bloccato((int)$q['id'])) errore('La richiesta ha rapportini in fatturazione: la rendicontazione non è più modificabile.');
    $righe = $in['righe'] ?? [];
    if (!is_array($righe) || count($righe) > 500) errore('Righe non valide.');
    $listini = [];
    foreach (prezzi_disponibili($q) as $p) $listini[$p['articoloId']][$p['origine']] = $p['listinoId'];
    $pdo = db();
    $pdo->beginTransaction();
    $pdo->prepare('DELETE FROM richiesta_righe WHERE richiesta_id = ?')->execute([$q['id']]);
    $ins = $pdo->prepare('INSERT INTO richiesta_righe (richiesta_id, ordine, articolo_id, listino_id, origine, codice, descrizione, um, quantita, prezzo, data_esecuzione, note) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    foreach (array_values($righe) as $i => $r) {
        $aid = id_o_null('articoli', $r['articoloId'] ?? 0, 'Articolo');
        $orig = in_array($r['origine'] ?? '', ['cantiere', 'cliente', 'manuale', 'libera'], true) ? $r['origine'] : ($aid ? 'manuale' : 'libera');
        if (!$aid) $orig = 'libera';
        elseif ($orig === 'libera') $orig = 'manuale';
        $lis = $aid && in_array($orig, ['cantiere', 'cliente'], true) ? ($listini[$aid][$orig] ?? null) : null;
        if ($aid && in_array($orig, ['cantiere', 'cliente'], true) && !$lis) $orig = 'manuale';
        $desc = testo($r['descrizione'] ?? '', 255, true, 'Descrizione della riga ' . ($i + 1));
        $qta = numero_o_null($r['quantita'] ?? null, 'Quantità', 9999999) ?? 0;
        $pr = numero_o_null($r['prezzo'] ?? null, 'Prezzo', 99999999) ?? 0;
        $ins->execute([$q['id'], $i, $aid, $lis, $orig, testo($r['codice'] ?? '', 40, false, 'Codice'), $desc, testo($r['um'] ?? '', 10, false, 'UM'), $qta, $pr,
            data_iso($r['data'] ?? '', 'data esecuzione della riga ' . ($i + 1)), testo($r['note'] ?? '', 500, false, 'Note della riga ' . ($i + 1))]);
    }
    $pdo->commit();
    registra('rendiconto_salva', "richiesta {$q['id']}: " . count($righe) . ' righe');
    json_out(['ok' => true]);

case 'rapportino_manuale':
    // rapportino senza ore collegate (es. lavori rendicontati solo ad articoli)
    $u = richiedi_perm('richieste', 'M');
    $in = input();
    $q = richiesta_visibile($u, (int)($in['richiestaId'] ?? 0));
    if ($q['stato'] === 'chiusa') errore('La richiesta è chiusa.');
    $cid = (int)($in['cantiereId'] ?? 0) ?: (int)($q['cantiere_id'] ?? 0);
    if (!$cid) errore('Scegli il cantiere del rapportino.');
    $k = cantiere_visibile($u, $cid);
    if (!richiesta_per_cantiere($q, $k)) errore('Il cantiere non riguarda questa richiesta.');
    $note = testo($in['note'] ?? '', 255, false, 'Note');
    $id = gen_scrivi('rapportino', 0, ['richiesta_id' => $q['id'], 'cantiere_id' => $cid, 'note' => $note, 'manuale' => 1, 'data_chiusura' => data_iso($in['dataChiusura'] ?? '', 'data chiusura')], $u['username']);
    registra('rapportino_manuale', "rapportino $id richiesta {$q['id']}");
    json_out(['ok' => true, 'id' => $id]);

/* ================= rate di canone da fatturare (admin) ================= */
case 'rate':
    richiedi_perm('rate', 'L');
    $y = (int)($_GET['anno'] ?? 0); $m = (int)($_GET['mese'] ?? 0);
    if ($y < 2000 || $m < 1 || $m > 12) errore('Mese non valido.');
    $ym = $y * 12 + $m - 1;
    $arr = !empty($_GET['arretrate']);
    $fatte = [];
    foreach (db()->query(RATA_SQL . ' WHERE r.azienda_id = ' . AZ()) as $r) $fatte[$r['canone_id'] . '|' . $r['periodo_dal']] = $r;   // v216: con la riga e la fattura
    $out = [];
    // una serie di rate per ogni canone (sullo stesso cantiere possono essercene più di uno, es. dopo un rinnovo)
    foreach (db()->query(sql_canoni_rate() . ' AND k.azienda_id = ' . AZ()) as $k) {
        foreach (rate_cantiere($k, $arr ? 0 : $ym, $ym, true) as $r) {
            $f = $fatte[$k['canone_id'] . '|' . $r['dal']] ?? null;
            $prec = $r['anno'] * 12 + $r['mese'] - 1 < $ym;
            if ($prec && $f) continue;           // arretrate: solo quelle non ancora fatturate
            $calc = $r['calcolo']; unset($r['calcolo']);
            $out[] = $r + ['aziendaId' => (int)($f['azienda_id'] ?? $k['azienda_id'] ?? 0), 'azienda' => $f ? nome_azienda($f['azienda_id']) : ($k['azienda'] ?? ''), 'canoneId' => (int)$k['canone_id'], 'canoneDesc' => $k['canone_desc'], 'cantiereId' => (int)$k['id'], 'cantiere' => $k['nome'], 'codiceProject' => $k['codice_project'] ?? '', 'cliente' => $k['cliente'], 'clienteFattId' => (int)$k['cf_id'],
                'clienteFatt' => $k['cliente_fatt'], 'destinazione' => $k['destinazione'] ?? '', 'frequenza' => $k['frequenza'], 'fatturazione' => $k['fatturazione'], 'arretrata' => $prec,
                'rataId' => $f ? (int)$f['id'] : 0, 'importoFatturato' => $f ? (float)$f['importo'] : null, 'fattura' => $f ? rata_fattura_txt($f) : '', 'fatturaId' => (int)($f['fid'] ?? 0),
                'fatturataDa' => $f['creato_da'] ?? '', 'contrattoId' => (int)($k['contr_id'] ?? 0), 'contratto' => $k['contr_prot'] ?? '',
                'calcolo' => $f ? (json_decode((string)($f['calcolo'] ?? ''), true) ?: []) : $calc];
        }
    }
    // rate già segnate per questo mese il cui cantiere non ha più canone (per non perderle di vista)
    $st = db()->prepare(str_replace(' FROM rate_fatturazione r ', ', k.nome, c.ragione_sociale FROM rate_fatturazione r ', RATA_SQL) . ' JOIN v_cantieri_facility k ON k.id = r.cantiere_id JOIN clienti c ON c.id = COALESCE(r.cliente_fatt_id, k.cliente_id) WHERE r.anno = ? AND r.mese = ? AND r.azienda_id = ?');
    $st->execute([$y, $m, AZ()]);
    $giaIn = array_flip(array_map(fn($o) => $o['rataId'], $out));
    foreach ($st as $f) if (!isset($giaIn[(int)$f['id']])) $out[] = ['aziendaId' => (int)($f['azienda_id'] ?? 0), 'azienda' => nome_azienda($f['azienda_id']), 'dal' => $f['periodo_dal'], 'al' => $f['periodo_al'], 'anno' => (int)$f['anno'], 'mese' => (int)$f['mese'], 'mesi' => (int)$f['mesi'],
        'canone' => (float)$f['canone'], 'importo' => (float)$f['importo'], 'canoneId' => (int)($f['canone_id'] ?? 0), 'canoneDesc' => '', 'cantiereId' => (int)$f['cantiere_id'], 'cantiere' => $f['nome'], 'codiceProject' => '', 'cliente' => $f['ragione_sociale'],
        'clienteFattId' => (int)$f['cliente_fatt_id'], 'clienteFatt' => $f['ragione_sociale'], 'destinazione' => '', 'frequenza' => '', 'fatturazione' => '', 'arretrata' => false, 'rataId' => (int)$f['id'],
        'importoFatturato' => (float)$f['importo'], 'fattura' => rata_fattura_txt($f), 'fatturaId' => (int)$f['fid'], 'fatturataDa' => $f['creato_da'],
        'dalEff' => $f['periodo_dal'], 'alEff' => $f['periodo_al'], 'contrattoId' => (int)($f['contratto_id'] ?? 0), 'contratto' => '', 'calcolo' => json_decode((string)($f['calcolo'] ?? ''), true) ?: []];
    usort($out, fn($a, $b) => [$a['azienda'], $a['clienteFatt'], $a['contratto'], $a['cantiere'], $a['dal']] <=> [$b['azienda'], $b['clienteFatt'], $b['contratto'], $b['cantiere'], $b['dal']]);
    json_out(['rate' => $out]);

case 'rate_fattura':
    // v216: genera la fattura (documento FT) con le rate scelte, di un solo cliente di fatturazione: una riga per rata; il numero fiscale lo darà Project
    $u = richiedi_perm('rate', 'M');
    $in = input(); $data = data_iso($in['data'] ?? '', 'data della fattura') ?: gmdate('Y-m-d');
    $L = $in['rate'] ?? [];
    if (!is_array($L) || !$L) errore('Seleziona almeno una rata.');
    $pdo = db(); $pdo->beginTransaction();
    $clientiF = []; $R = []; $X = [];
    foreach ($L as $x) {
        $st = $pdo->prepare(sql_canoni_rate() . ' AND cn.id = ? AND k.azienda_id = ?');
        $st->execute([(int)($x['canoneId'] ?? 0), AZ()]);
        $k = $st->fetch();
        if (!$k) errore('Canone non trovato: ricarica la pagina.', 404);
        $clientiF[(int)$k['cf_id']] = $k['cliente_fatt'];
        if (count($clientiF) > 1) errore('Le rate selezionate sono di clienti di fatturazione diversi (' . implode(', ', $clientiF) . '): ogni fattura va a un solo cliente.');
        $rata = null;
        $dYm = (int)substr((string)($x['dal'] ?? ''), 0, 4) * 12 + (int)substr((string)($x['dal'] ?? ''), 5, 2) - 1;
        foreach (rate_cantiere($k, $dYm, $dYm + 24, true) as $r) if ($r['dal'] === ($x['dal'] ?? '')) { $rata = $r; break; }
        if (!$rata) errore("La rata del cantiere {$k['nome']} non corrisponde più all'anagrafica: ricarica la pagina.");
        if ($pdo->query('SELECT 1 FROM rate_fatturazione WHERE canone_id = ' . (int)$k['canone_id'] . ' AND periodo_dal = ' . $pdo->quote($rata['dal']))->fetchColumn()) errore("La rata del cantiere {$k['nome']} dal " . date('d/m/Y', strtotime($rata['dal'])) . ' è già fatturata.');
        $imp = numero_o_null($x['importo'] ?? $rata['importo'], 'Importo', 99999999) ?? $rata['importo'];
        $R[] = ['descrizione' => mb_substr('Canone ' . $k['nome'] . ($k['canone_desc'] ? ' (' . $k['canone_desc'] . ')' : '') . ' · ' . date('d/m/Y', strtotime($rata['dal'])) . '–' . date('d/m/Y', strtotime($rata['al'])), 0, 255),
            'um' => '', 'quantita' => 1, 'prezzo' => $imp, 'cantiere_id' => (int)$k['id'], 'data_inizio' => $rata['dal'], 'data_fine' => $rata['al'], 'note' => ''];
        $X[] = [$k, $rata];
    }
    [$ft, $ids] = ft_crea(AZ(), (int)array_key_first($clientiF), $data, $R, 'Fattura delle rate dei canoni', $u['username']);
    $ins = $pdo->prepare('INSERT INTO rate_fatturazione (canone_id, cantiere_id, periodo_dal, periodo_al, anno, mese, mesi, canone, cliente_fatt_id, azienda_id, creato_da, calcolo, contratto_id, md_riga_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    foreach ($X as $i => [$k, $rata]) $ins->execute([$k['canone_id'], $k['id'], $rata['dal'], $rata['al'], $rata['anno'], $rata['mese'], $rata['mesi'], $rata['canone'], $k['cf_id'], $k['azienda_id'], $u['username'],
        $rata['calcolo'] ? json_encode($rata['calcolo'], JSON_UNESCAPED_UNICODE) : null, $k['contr_id'] ?: null, $ids[$i]]);
    $pdo->commit();
    $n = db()->query("SELECT anno, numero FROM md_teste WHERE id = $ft")->fetch();
    registra('rate_fatturate', count($X) . " rate fattura FT {$n['anno']}/{$n['numero']}");
    json_out(['ok' => true, 'n' => count($X), 'id' => $ft, 'numero' => "FT {$n['anno']}/{$n['numero']}"]);

case 'rata_annulla':
    // v216: toglie la rata dalla sua fattura (la fattura vuota si elimina)
    richiedi_perm('rate', 'M');
    $id = (int)(input()['id'] ?? 0);
    della_azienda('rate_fatturazione', $id, 'Rata');
    $pdo = db(); $pdo->beginTransaction(); ft_togli_riga((int)$pdo->query("SELECT md_riga_id FROM rate_fatturazione WHERE id = $id")->fetchColumn()); $pdo->prepare('DELETE FROM rate_fatturazione WHERE id = ?')->execute([$id]); $pdo->commit();
    registra('rata_annulla', (string)$id);
    json_out(['ok' => true]);

/* ================= contabilità analitica (admin) ================= */
case 'analitica':
    richiedi_perm('analitica', 'L');
    $y = (int)($_GET['anno'] ?? 0); $m = (int)($_GET['mese'] ?? 0);
    if ($y < 2000 || $m < 0 || $m > 12) errore('Periodo non valido.');
    $st = db()->prepare('SELECT ma.*, pc.codice AS conto_codice, pc.descrizione AS conto, pc.tipo, k.nome AS cantiere, k.codice_project, c.ragione_sociale AS cliente,
        cf.ragione_sociale AS cliente_fatt, d.nome AS destinazione, s.nome AS servizio, a.nome AS area, az.nome AS azienda
        FROM movimenti_analitici ma LEFT JOIN aziende az ON az.id = ma.azienda_id JOIN piano_conti pc ON pc.id = ma.conto_id LEFT JOIN v_cantieri_facility k ON k.id = ma.cantiere_id LEFT JOIN clienti c ON c.id = ma.cliente_id
        LEFT JOIN clienti cf ON cf.id = ma.cliente_fatt_id LEFT JOIN destinazioni d ON d.id = ma.destinazione_id LEFT JOIN servizi s ON s.id = ma.servizio_id LEFT JOIN aree a ON a.id = ma.area_id
        WHERE ma.azienda_id = ' . AZ() . ' AND ma.anno = ? AND (? = 0 OR ma.mese = ?) ORDER BY ma.mese, c.ragione_sociale, k.nome, pc.tipo DESC, pc.codice');
    $st->execute([$y, $m, $m]);
    $mov = array_map(fn($r) => ['aziendaId' => (int)($r['azienda_id'] ?? 0), 'azienda' => $r['azienda'] ?? '', 'dipendenteId' => (int)($r['dipendente_id'] ?? 0), 'ore' => $r['ore'] === null ? null : (float)$r['ore'], 'id' => (int)$r['id'], 'anno' => (int)$r['anno'], 'mese' => (int)$r['mese'], 'cantiereId' => (int)($r['cantiere_id'] ?? 0), 'cantiere' => $r['cantiere'] ?? '',
        'codiceProject' => $r['codice_project'] ?? '', 'contoId' => (int)$r['conto_id'], 'contoCodice' => $r['conto_codice'], 'conto' => $r['conto'], 'tipo' => $r['tipo'],
        'importo' => (float)$r['importo'], 'descrizione' => $r['descrizione'], 'origine' => $r['origine'], 'rif' => $r['rif'], 'clienteId' => (int)($r['cliente_id'] ?? 0),
        'cliente' => $r['cliente'] ?? '', 'clienteFatt' => $r['cliente_fatt'] ?? '', 'destinazioneId' => (int)($r['destinazione_id'] ?? 0), 'destinazione' => $r['destinazione'] ?? '',
        'servizio' => $r['servizio'] ?? '', 'areaId' => (int)($r['area_id'] ?? 0), 'area' => $r['area'] ?? '', 'tipologia' => $r['tipologia'], 'creato' => $r['creato'], 'creatoDa' => $r['creato_da']], $st->fetchAll());
    $st = db()->prepare('SELECT * FROM mesi_analitica WHERE anno = ? AND azienda_id = ?');
    $st->execute([$y, AZ()]);
    $mesi = [];
    foreach ($st as $r) $mesi[(int)$r['mese']] = ['chiuso' => (int)$r['chiuso'], 'generato' => $r['generato'], 'generatoDa' => $r['generato_da'], 'chiusoIl' => $r['chiuso_il'], 'chiusoDa' => $r['chiuso_da']];
    json_out(['movimenti' => $mov, 'mesi' => (object)$mesi]);

case 'analitica_genera':
    // scrive per competenza la quota mensile del canone di ogni cantiere attivo nel mese
    $u = richiedi_perm('analitica', 'M');
    $in = input();
    [$y, $m] = mese_analitica_aperto($in);
    $primo = sprintf('%04d-%02d-01', $y, $m);
    $ultimo = date('Y-m-t', strtotime($primo));
    $def = db()->query("SELECT id FROM piano_conti WHERE tipo = 'ricavo' AND attivo = 1 AND azienda_id = " . AZ() . " ORDER BY uso = 'canoni' DESC, codice LIMIT 1")->fetch()['id'] ?? null;
    $st = db()->prepare(sql_canoni_rate() . ' AND k.azienda_id = ? AND (cn.inizio IS NULL OR cn.inizio <= ?) AND (cn.fine IS NULL OR cn.fine >= ?)');
    $st->execute([AZ(), $ultimo, $primo]);
    $kk = $st->fetchAll();
    foreach ($kk as $k) if (!$k['conto_ricavo_id'] && !$def) errore('Nel piano dei conti non c\'è nessun conto di ricavo attivo.');
    $pdo = db();
    $pdo->beginTransaction();
    $pdo->prepare("DELETE FROM movimenti_analitici WHERE anno = ? AND mese = ? AND origine = 'canone' AND azienda_id = ?")->execute([$y, $m, AZ()]);
    $ins = $pdo->prepare("INSERT INTO movimenti_analitici (anno, mese, cantiere_id, conto_id, importo, descrizione, origine, rif, cliente_id, cliente_fatt_id, destinazione_id, servizio_id, area_id, tipologia, azienda_id, creato_da, canone_id)
        VALUES (?, ?, ?, ?, ?, ?, 'canone', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $tot = 0.0;
    foreach ($kk as $k) {
        $q = quota_canone_mese($k, $y, $m);   // mese parziale: quota parte sulle ore di budget
        $desc = "Quota canone " . ($k['canone_desc'] !== '' ? $k['canone_desc'] . ' ' : '') . sprintf('%02d/%04d', $m, $y) . ($q['pieno'] ? '' : ' dal ' . date('d/m', strtotime($q['dal'])) . ' al ' . date('d/m', strtotime($q['al'])) . ($q['metodo'] === 'ore' ? ': ' . fmt_ore($q['orePeriodo']) . ' h su ' . fmt_ore($q['oreMese']) . ' h' : ": {$q['giorni']} gg su {$q['giorniMese']}") . ($q['magg'] > 0 ? ' + ' . fmt_ore($q['magg']) . '% costi non frazionabili' : ''))
            . ($k['frequenza'] ? " (fatturazione {$k['frequenza']} {$k['fatturazione']})" : '');
        $ins->execute([$y, $m, $k['id'], $k['conto_ricavo_id'] ?: $def, $q['importo'], mb_substr($desc, 0, 255),
            'canone', $k['cliente_id'], $k['cf_id'], $k['destinazione_id'], $k['servizio_id'], $k['area_id'], $k['tipologia'], $k['azienda_id'], $u['username'], $k['canone_id']]);
        $tot += (float)$q['importo'];
    }
    $pdo->prepare('INSERT INTO mesi_analitica (azienda_id, anno, mese, generato, generato_da) VALUES (?, ?, ?, UTC_TIMESTAMP(), ?) ON DUPLICATE KEY UPDATE generato = UTC_TIMESTAMP(), generato_da = VALUES(generato_da)')
        ->execute([AZ(), $y, $m, $u['username']]);
    $pdo->commit();
    registra('analitica_genera', sprintf('%02d/%04d: %d movimenti, %.2f', $m, $y, count($kk), $tot));
    json_out(['ok' => true, 'n' => count($kk), 'totale' => round($tot, 2)]);

case 'analitica_chiudi':
    $u = richiedi_perm('analitica', 'M');
    $in = input();
    $y = (int)($in['anno'] ?? 0); $m = (int)($in['mese'] ?? 0);
    if ($y < 2000 || $m < 1 || $m > 12) errore('Mese non valido.');
    $c = empty($in['chiuso']) ? 0 : 1;
    db()->prepare('INSERT INTO mesi_analitica (azienda_id, anno, mese, chiuso, chiuso_il, chiuso_da) VALUES (?, ?, ?, ?, UTC_TIMESTAMP(), ?) ON DUPLICATE KEY UPDATE chiuso = VALUES(chiuso), chiuso_il = UTC_TIMESTAMP(), chiuso_da = VALUES(chiuso_da)')
        ->execute([AZ(), $y, $m, $c, $u['username']]);
    registra($c ? 'analitica_chiudi' : 'analitica_riapri', sprintf('%02d/%04d', $m, $y));
    json_out(['ok' => true]);

case 'movimento_salva':
    $u = richiedi_perm('analitica', 'M');
    $in = input();
    [$y, $m] = mese_analitica_aperto($in);
    $id = (int)($in['id'] ?? 0);
    $conto = id_o_null('piano_conti', $in['contoId'] ?? 0, 'Conto');
    if (!$conto) errore('Scegli il conto.');
    $imp = numero_o_null($in['importo'] ?? null, 'Importo', 99999999);
    if ($imp === null) errore('Indica l\'importo.');
    $neg = !empty($in['negativo']) ? -1 : 1;
    $desc = testo($in['descrizione'] ?? '', 255, false, 'Descrizione');
    $cid = id_o_null('cantieri', $in['cantiereId'] ?? 0, 'Cantiere');
    $k = null;
    if ($cid) { $st = db()->prepare('SELECT * FROM v_cantieri_facility WHERE id = ?'); $st->execute([$cid]); $k = $st->fetch(); }
    else $k = ['cliente_id' => null, 'cliente_fatt_id' => null];
    $k['azienda_id'] = AZ();
    $val = [$y, $m, $cid, $conto, $imp * $neg, $desc, $k['cliente_id'] ?? null, $cid ? ($k['cliente_fatt_id'] ?: $k['cliente_id']) : null, $k['destinazione_id'] ?? null, $k['servizio_id'] ?? null, $k['area_id'] ?? null, $k['tipologia'] ?? '', $k['azienda_id'] ?? null];
    if ($id) {
        $st = db()->prepare("SELECT origine, anno, mese FROM movimenti_analitici WHERE id = ? AND azienda_id = ?");
        $st->execute([$id, AZ()]);
        $old = $st->fetch();
        if (!$old) errore('Movimento non trovato.', 404);
        if ($old['origine'] !== 'manuale') errore('I movimenti generati (canoni, personale) si aggiornano rigenerandoli dal mese.');
        mese_analitica_aperto(['anno' => $old['anno'], 'mese' => $old['mese']]);
        db()->prepare('UPDATE movimenti_analitici SET anno = ?, mese = ?, cantiere_id = ?, conto_id = ?, importo = ?, descrizione = ?, cliente_id = ?, cliente_fatt_id = ?, destinazione_id = ?, servizio_id = ?, area_id = ?, tipologia = ?, azienda_id = ?, creato_da = ? WHERE id = ?')
            ->execute(array_merge($val, [$u['username'], $id]));
    } else {
        db()->prepare("INSERT INTO movimenti_analitici (anno, mese, cantiere_id, conto_id, importo, descrizione, cliente_id, cliente_fatt_id, destinazione_id, servizio_id, area_id, tipologia, azienda_id, origine, creato_da)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'manuale', ?)")->execute(array_merge($val, [$u['username']]));
    }
    registra('movimento_salva', sprintf('%02d/%04d %.2f', $m, $y, $imp));
    json_out(['ok' => true]);

case 'movimento_elimina':
    richiedi_perm('analitica', 'M');
    $st = db()->prepare('SELECT * FROM movimenti_analitici WHERE id = ? AND azienda_id = ?');
    $st->execute([(int)(input()['id'] ?? 0), AZ()]);
    $mv = $st->fetch();
    if (!$mv) errore('Movimento non trovato.', 404);
    mese_analitica_aperto(['anno' => $mv['anno'], 'mese' => $mv['mese']]);
    db()->prepare('DELETE FROM movimenti_analitici WHERE id = ?')->execute([$mv['id']]);
    registra('movimento_elimina', (string)$mv['id']);
    json_out(['ok' => true]);

/* ================= destinazioni (admin) ================= */
case 'destinazione_salva':
    $u = richiedi_perm('anagrafiche', 'M');
    $in = input();
    $campi = [
        'nome' => testo($in['nome'] ?? '', 200, true, 'Nome destinazione'),
        'indirizzo' => testo($in['indirizzo'] ?? '', 200, false, 'Indirizzo'),
        'cap' => testo($in['cap'] ?? '', 10, false, 'CAP'),
        'citta' => testo($in['citta'] ?? '', 100, false, 'Città'),
        'provincia' => strtoupper(testo($in['provincia'] ?? '', 4, false, 'Provincia')),
        'note' => testo($in['note'] ?? '', 4000, false, 'Note'),
        'attivo' => empty($in['attivo']) ? 0 : 1,
        'cliente_id' => (int)($in['cliente_id'] ?? ($in['clienteId'] ?? 0)),
    ];
    if (!$campi['cliente_id']) errore('Indica il cliente di cui è sede la destinazione.'); della_azienda('clienti', $campi['cliente_id'], 'Cliente');
    $id = (int)($in['id'] ?? 0);
    if ($id) { $st = db()->prepare('SELECT COUNT(*) FROM v_cantieri_facility WHERE destinazione_id = ? AND cliente_id <> ?'); $st->execute([$id, $campi['cliente_id']]); if ((int)$st->fetchColumn()) errore('La destinazione è usata da cantieri di un altro cliente: non puoi cambiarle cliente.'); }
    $st = db()->prepare('SELECT id FROM destinazioni WHERE nome = ? AND id <> ? AND azienda_id = ?');
    $st->execute([$campi['nome'], $id, AZ()]);
    if ($st->fetch()) errore('Esiste già una destinazione con questo nome.');
    if ($id) {
        della_azienda('destinazioni', $id, 'Destinazione');
        $sets = implode(', ', array_map(fn($k) => "$k = :$k", array_keys($campi)));
        db()->prepare("UPDATE destinazioni SET $sets, aggiornato = UTC_TIMESTAMP(), aggiornato_da = :u WHERE id = :id")->execute($campi + ['u' => $u['username'], 'id' => $id]);
    } else {
        $cols = implode(', ', array_keys($campi));
        $vals = implode(', ', array_map(fn($k) => ":$k", array_keys($campi)));
        db()->prepare("INSERT INTO destinazioni ($cols, aggiornato_da, azienda_id) VALUES ($vals, :u, :az)")->execute($campi + ['u' => $u['username'], 'az' => AZ()]);
        $id = (int)db()->lastInsertId();
    }
    registra('destinazione_salva', $campi['nome']);
    json_out(['ok' => true, 'id' => $id]);

case 'destinazione_elimina':
    richiedi_perm('anagrafiche', 'M');
    $id = (int)(input()['id'] ?? 0);
    della_azienda('destinazioni', $id, 'Destinazione');
    verifica_eliminabile('destinazioni', $id, 'la destinazione', 'segnala la destinazione come non attiva');
    db()->prepare('DELETE FROM destinazioni WHERE id = ?')->execute([$id]);
    registra('destinazione_elimina', (string)$id);
    json_out(['ok' => true]);

/* ================= dipendenti (admin) ================= */
case 'dipendente_salva':
    $u = richiedi_perm('anagrafiche', 'M');
    $in = input();
    $id = (int)($in['id'] ?? 0);
    $nome = preg_replace('/\s+/', ' ', testo($in['nominativo'] ?? '', 160, true, 'Cognome e nome'));
    $n = norm_nome($nome);
    $cf = strtoupper(str_replace(' ', '', testo($in['codice_fiscale'] ?? '', 16, false, 'Codice fiscale')));
    if ($cf !== '' && !preg_match('/^([A-Z]{6}[0-9LMNPQRSTUV]{2}[A-EHLMPRST][0-9LMNPQRSTUV]{2}[A-Z][0-9LMNPQRSTUV]{3}[A-Z]|\d{11})$/', $cf)) errore('Codice fiscale non valido: 16 caratteri (o 11 cifre).');
    if ($cf !== '') { $st = db()->prepare('SELECT codice_fiscale FROM dipendenti WHERE id = ?'); $st->execute([$id]); if ($st->fetchColumn() !== $cf && !cf_valido($cf)) errore('Codice fiscale non valido: il carattere di controllo non torna.'); }
    if ($id) della_azienda('dipendenti', $id, 'Dipendente');
    $st = db()->prepare('SELECT id FROM v_dipendenti_facility WHERE nominativo_norm = ? AND id <> ? AND azienda_id = ?');
    $st->execute([$n, $id, AZ()]);
    if ($st->fetch()) errore('Esiste già un dipendente con questo nome. Se è una persona diversa, aggiungi un elemento per distinguerlo (es. la data di nascita).');
    if ($cf !== '') {
        $st = db()->prepare('SELECT nominativo FROM dipendenti WHERE codice_fiscale = ? AND id <> ? AND azienda_id = ?');
        $st->execute([$cf, $id, AZ()]);
        if ($d = $st->fetch()) errore("Codice fiscale già assegnato a {$d['nominativo']}.");
    }
    $note = testo($in['note'] ?? '', 4000, false, 'Note');
    $att = empty($in['attivo']) ? 0 : 1;
    $dAss = data_iso($in['dataAssunzione'] ?? '', 'data di assunzione'); $dCess = data_iso($in['dataCessazione'] ?? '', 'data di cessazione');
    if ($dAss && $dCess && $dCess < $dAss) errore('La data di cessazione è prima di quella di assunzione.');
    $proj = strtoupper(str_replace(' ', '', testo($in['codice_project'] ?? '', 20, false, 'Codice project')));
    if ($proj !== '') {
        $st = db()->prepare('SELECT nominativo FROM dipendenti WHERE codice_project = ? AND id <> ? AND azienda_id = ?');
        $st->execute([$proj, $id, AZ()]);
        if ($d = $st->fetch()) errore("Codice project $proj già assegnato a {$d['nominativo']}.");
    }
    $pdo = db();
    $pdo->beginTransaction();
    if ($id) {
        $st = $pdo->prepare('SELECT nominativo_norm FROM dipendenti WHERE id = ?');
        $st->execute([$id]);
        $vecchio = $st->fetch()['nominativo_norm'] ?? null;
        if ($vecchio === null) errore('Dipendente non trovato.', 404);
        dip_scrivi($id, ['nominativo' => $nome, 'codice_fiscale' => (string)$cf, 'codice_project' => $proj ?: null, 'stato' => $att ? 'in_forza' : 'cessato', 'note' => $note], 'facility', AZ(), $u['username']);
        // il nome si legge dall'anagrafica: righe, celle e assenze seguono da sole
    } else {
        $id = dip_scrivi(0, ['nominativo' => $nome, 'codice_fiscale' => (string)$cf, 'codice_project' => $proj ?: null, 'stato' => $att ? 'in_forza' : 'cessato', 'note' => $note], 'facility', AZ(), $u['username']);
    }
    // date di assunzione e cessazione: con una data lo stato lo decidono le date (come in tutte le divisioni)
    dip_date_salva(AZ(), $id, $dAss, $dCess, 'facility', $u['username']);
    $pdo->commit();
    $stato = (string)db()->query("SELECT stato FROM dipendenti WHERE id = $id")->fetchColumn();
    registra('dipendente_salva', $nome);
    json_out(['ok' => true, 'id' => $id, 'stato' => STR_DIP_STATI[$stato] ?? $stato]);

case 'dipendente_elimina':
    richiedi_perm('anagrafiche', 'M');
    $id = (int)(input()['id'] ?? 0);
    della_azienda('dipendenti', $id, 'Dipendente');
    $altre = (int)db()->query("SELECT COUNT(*) FROM dipendenti_divisioni dd JOIN divisioni dv ON dv.id = dd.divisione_id WHERE dd.dipendente_id = $id AND dv.codice <> 'facility'")->fetchColumn();
    if ($altre) db()->prepare("DELETE dd FROM dipendenti_divisioni dd JOIN divisioni dv ON dv.id = dd.divisione_id WHERE dd.dipendente_id = ? AND dv.codice = 'facility'")->execute([$id]);   // resta nelle altre divisioni
    else { verifica_eliminabile('dipendenti', $id, 'il dipendente'); db()->prepare('DELETE FROM dipendenti WHERE id = ?')->execute([$id]); }
    registra('dipendente_elimina', (string)$id);
    json_out(['ok' => true]);

/* ================= Budget materiali e attrezzature (admin) ================= */
case 'budget':
    richiedi_perm('anagrafiche', 'L');
    $cid = (int)($_GET['cantiere'] ?? 0);
    $y = (int)($_GET['anno'] ?? 0);
    $where = 'b.anno = ? AND b.cantiere_id IN (SELECT id FROM v_cantieri_facility WHERE azienda_id = ' . AZ() . ')';
    $par = [$y];
    if ($cid) { $where .= ' AND b.cantiere_id = ?'; $par[] = $cid; }
    $st = db()->prepare("SELECT b.*, a.codice, a.descrizione, a.um, t.categoria FROM budget_mat b JOIN articoli a ON a.id = b.articolo_id JOIN articoli_tipi t ON t.id = a.tipo_id WHERE $where ORDER BY a.codice");
    $st->execute($par);
    $out = [];
    foreach ($st as $r) $out[] = ['id' => (int)$r['id'], 'cantiereId' => (int)$r['cantiere_id'], 'articoloId' => (int)$r['articolo_id'], 'anno' => (int)$r['anno'],
        'mesi' => json_decode($r['mesi'], true), 'note' => $r['note'], 'codice' => $r['codice'], 'descrizione' => $r['descrizione'], 'um' => $r['um'], 'categoria' => $r['categoria'],
        'aggiornato' => $r['aggiornato'], 'aggiornatoDa' => $r['aggiornato_da']];
    json_out(['budget' => $out]);

case 'budget_salva':
    $u = richiedi_perm('anagrafiche', 'M');
    $in = input();
    $c = cantiere_visibile($u, (int)($in['cantiereId'] ?? 0));
    $y = (int)($in['anno'] ?? 0);
    if ($y < 2000 || $y > 2100) errore('Anno non valido.');
    $art = (int)($in['articoloId'] ?? 0);
    $st = db()->prepare('SELECT id FROM articoli WHERE id = ? AND azienda_id = ?');
    $st->execute([$art, AZ()]);
    if (!$st->fetch()) errore('Articolo non trovato.');
    $mesi = $in['mesi'] ?? null;
    if (!is_array($mesi) || count($mesi) !== 12) errore('Servono 12 valori mensili.');
    $mesi = array_map(function ($v) { if (!is_numeric($v)) errore('Importo non valido.'); $f = round((float)$v, 2); if ($f < 0 || $f > 99999999) errore('Importo fuori limite.'); return $f; }, $mesi);
    $note = testo($in['note'] ?? '', 255, false, 'Note');
    $id = (int)($in['id'] ?? 0);
    $j = json_encode($mesi, JSON_PRESERVE_ZERO_FRACTION);
    if ($id) {
        db()->prepare('UPDATE budget_mat SET articolo_id = ?, mesi = ?, note = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ? AND cantiere_id = ? AND anno = ?')
            ->execute([$art, $j, $note, $u['username'], $id, $c['id'], $y]);
    } else {
        $st = db()->prepare('SELECT id FROM budget_mat WHERE cantiere_id = ? AND articolo_id = ? AND anno = ?');
        $st->execute([$c['id'], $art, $y]);
        if ($st->fetch()) errore('Questo articolo ha già un budget per il cantiere e l\'anno scelti.');
        db()->prepare('INSERT INTO budget_mat (cantiere_id, articolo_id, anno, mesi, note, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?)')->execute([$c['id'], $art, $y, $j, $note, $u['username']]);
        $id = (int)db()->lastInsertId();
        registra('budget_nuovo', "{$c['nome']} $y");
    }
    json_out(['ok' => true, 'id' => $id]);

case 'budget_duplica':
    // copia le righe di budget scelte su altri cantieri (stesso articolo; anno scelto)
    $u = richiedi_perm('anagrafiche', 'M');
    $in = input();
    $ids = array_values(array_filter(array_map('intval', is_array($in['ids'] ?? null) ? $in['ids'] : [])));
    $dest = array_values(array_unique(array_filter(array_map('intval', is_array($in['cantieri'] ?? null) ? $in['cantieri'] : []))));
    $y = (int)($in['anno'] ?? 0);
    $sovr = !empty($in['sovrascrivi']);
    if (!$ids) errore('Seleziona almeno una riga di budget.');
    if (!$dest) errore('Seleziona almeno un cantiere di destinazione.');
    if ($y < 2000 || $y > 2100) errore('Anno non valido.');
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $st = db()->prepare("SELECT * FROM budget_mat WHERE id IN ($ph) AND cantiere_id IN (SELECT id FROM v_cantieri_facility WHERE azienda_id = " . AZ() . ")");
    $st->execute($ids);
    $righe = $st->fetchAll();
    if (!$righe) errore('Righe di budget non trovate.');
    $pdo = db();
    $pdo->beginTransaction();
    $nuove = 0; $agg = 0; $saltate = 0;
    $cerca = $pdo->prepare('SELECT id FROM budget_mat WHERE cantiere_id = ? AND articolo_id = ? AND anno = ?');
    $ins = $pdo->prepare('INSERT INTO budget_mat (cantiere_id, articolo_id, anno, mesi, note, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?)');
    $upd = $pdo->prepare('UPDATE budget_mat SET mesi = ?, note = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?');
    foreach ($dest as $cid) {
        cantiere_visibile($u, $cid);
        foreach ($righe as $r) {
            if ((int)$r['cantiere_id'] === $cid && (int)$r['anno'] === $y) { $saltate++; continue; }
            $cerca->execute([$cid, $r['articolo_id'], $y]);
            $esiste = $cerca->fetch();
            if ($esiste) { if ($sovr) { $upd->execute([$r['mesi'], $r['note'], $u['username'], $esiste['id']]); $agg++; } else $saltate++; }
            else { $ins->execute([$cid, $r['articolo_id'], $y, $r['mesi'], $r['note'], $u['username']]); $nuove++; }
        }
    }
    $pdo->commit();
    registra('budget_duplica', count($righe) . " righe su " . count($dest) . " cantieri ($y): $nuove nuove, $agg aggiornate, $saltate saltate");
    json_out(['ok' => true, 'nuove' => $nuove, 'aggiornate' => $agg, 'saltate' => $saltate]);

case 'budget_elimina':
    richiedi_perm('anagrafiche', 'M');
    db()->prepare('DELETE FROM budget_mat WHERE id = ? AND cantiere_id IN (SELECT id FROM v_cantieri_facility WHERE azienda_id = ?)')->execute([(int)(input()['id'] ?? 0), AZ()]);
    registra('budget_elimina');
    json_out(['ok' => true]);

/* ================= import destinazioni e cantieri (admin) ================= */
case 'importa_anagrafiche':
    $u = richiedi_perm('impostazioni', 'M');
    $in = input();
    $D = is_array($in['destinazioni'] ?? null) ? $in['destinazioni'] : [];
    $K = is_array($in['cantieri'] ?? null) ? $in['cantieri'] : [];
    if (count($D) + count($K) > 5000) errore('File troppo grande.');
    $pdo = db();
    $pdo->beginTransaction();
    $cont = ['destNuove' => 0, 'destAgg' => 0, 'cantNuovi' => 0, 'cantAgg' => 0, 'clientiNuovi' => 0];
    $avvisi = [];
    $idPerNome = function (string $tab, string $col, string $val, bool $crea, array &$cont, string $chiave) use ($pdo, $u) {
        if ($val === '') return null;
        $st = $pdo->prepare("SELECT id FROM $tab WHERE LOWER($col) = LOWER(?)" . (in_array($tab, TABELLE_AZIENDA, true) ? ' AND azienda_id = ' . AZ() : '') . ' LIMIT 1');
        $st->execute([$val]);
        $id = $st->fetch()['id'] ?? null;
        if ($id || !$crea) return $id ? (int)$id : null;
        if ($tab === 'clienti') $pdo->prepare('INSERT INTO clienti (ragione_sociale, aggiornato_da, azienda_id) VALUES (?, ?, ?)')->execute([$val, $u['username'], AZ()]);
        elseif ($tab === 'destinazioni') return null;   // le destinazioni (sedi del cliente) si creano con il cliente: vedi sotto
        else $pdo->prepare("INSERT INTO $tab ($col) VALUES (?)")->execute([$val]);
        $nid = (int)$pdo->lastInsertId(); if ($tab === 'clienti') anag_div('clienti', $nid, 'facility', AZ());
        if ($chiave) $cont[$chiave]++;
        return $nid;
    };
    foreach ($D as $i => $d) {
        $nome = testo($d['nome'] ?? '', 200);
        if ($nome === '') { $avvisi[] = 'Destinazioni riga ' . ($i + 2) . ': nome mancante, saltata.'; continue; }
        $vals = [testo($d['indirizzo'] ?? '', 200), testo($d['cap'] ?? '', 10), testo($d['citta'] ?? '', 100), strtoupper(testo($d['provincia'] ?? '', 4)), testo($d['note'] ?? '', 4000)];
        $id = $idPerNome('destinazioni', 'nome', $nome, false, $cont, '');
        $cliD = $idPerNome('clienti', 'ragione_sociale', testo($d['cliente'] ?? '', 200), false, $cont, '');
        if (!$id && !$cliD) { $avvisi[] = 'Destinazioni riga ' . ($i + 2) . ": $nome: indica il cliente (colonna Cliente, già in anagrafica), saltata."; continue; }
        if ($id) { $pdo->prepare('UPDATE destinazioni SET indirizzo = ?, cap = ?, citta = ?, provincia = ?, note = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute(array_merge($vals, [$u['username'], $id])); $cont['destAgg']++; }
        else { $pdo->prepare('INSERT INTO destinazioni (cliente_id, nome, indirizzo, cap, citta, provincia, note, aggiornato_da, azienda_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute(array_merge([$cliD, $nome], $vals, [$u['username'], AZ()])); $cont['destNuove']++; }
    }
    foreach ($K as $i => $k) {
        $riga = 'Cantieri riga ' . ($i + 2);
        $nome = testo($k['cantiere'] ?? '', 200);
        $cli = testo($k['cliente'] ?? '', 200);
        if ($nome === '' || $cli === '') { $avvisi[] = "$riga: servono almeno Cantiere e Cliente, saltata."; continue; }
        $azNome = testo($k['azienda'] ?? '', 100);
        if ($azNome !== '' && mb_strtolower($azNome) !== mb_strtolower(nome_azienda(AZ()))) { $avvisi[] = "$riga: è dell'azienda \"$azNome\", non di " . nome_azienda(AZ()) . ': saltata (importala lavorando su quell\'azienda).'; continue; }
        $cliId = $idPerNome('clienti', 'ragione_sociale', $cli, true, $cont, 'clientiNuovi');
        $destNome = testo($k['destinazione'] ?? '', 200); $destId = null;
        if ($destNome !== '') { $st = $pdo->prepare('SELECT id, cliente_id FROM destinazioni WHERE LOWER(nome) = LOWER(?) AND azienda_id = ' . AZ() . ' ORDER BY (cliente_id = ?) DESC LIMIT 1'); $st->execute([$destNome, $cliId]); $dx = $st->fetch();
            if ($dx && (int)$dx['cliente_id'] === $cliId) $destId = (int)$dx['id'];
            elseif ($dx) { $avvisi[] = "$riga: la destinazione «{$destNome}» è una sede di un altro cliente: cantiere importato senza destinazione."; }
            else { $pdo->prepare('INSERT INTO destinazioni (cliente_id, nome, aggiornato_da, azienda_id) VALUES (?, ?, ?, ?)')->execute([$cliId, $destNome, $u['username'], AZ()]); $destId = (int)$pdo->lastInsertId(); $cont['destNuove']++; } }
        $servId = $idPerNome('servizi', 'nome', testo($k['servizio'] ?? '', 100), true, $cont, '');
        $areaId = area_per_nome(testo($k['area'] ?? '', 100), (int)(divisione_corrente()['id'] ?? 0));
        $azId = AZ();
        $tip = mb_strtolower(testo($k['tipologia'] ?? '', 40));
        $tip = str_starts_with($tip, 'extra') ? 'extra' : (str_starts_with($tip, 'period') ? 'periodico' : 'ordinario');
        $proj = testo($k['codiceProject'] ?? '', 50);
        $ini = data_iso($k['inizio'] ?? '', "$riga data inizio");
        $fin = data_iso($k['fine'] ?? '', "$riga data fine");
        $reg = regola_valida($k['gestione'] ?? '');
        $ore = isset($k['ore']) ? ore_valide($k['ore'], 9999) : null;
        $id = null;
        if ($proj !== '') { $st = $pdo->prepare('SELECT id FROM v_cantieri_facility WHERE codice_project = ? AND azienda_id = ?'); $st->execute([$proj, AZ()]); $id = $st->fetch()['id'] ?? null; }
        if (!$id) { $st = $pdo->prepare('SELECT id FROM v_cantieri_facility WHERE cliente_id = ? AND nome = ?'); $st->execute([$cliId, $nome]); $id = $st->fetch()['id'] ?? null; }
        if ($id) {
            $pdo->prepare('UPDATE cantieri SET versione = versione + 1 WHERE id = ?')->execute([$id]);
            cant_scrivi((int)$id, ['nome' => $nome, 'cliente_id' => $cliId, 'destinazione_id' => $destId, 'servizio_id' => $servId, 'area_id' => $areaId, 'tipologia' => $tip, 'codice_project' => $proj ?: null,
                'inizio' => $ini, 'fine' => $fin, 'gestione_festivi' => $reg] + ($ore !== null ? ['ore' => $ore] : []) + ($azId ? ['azienda_id' => $azId] : []), 'facility', AZ(), $u['username']);
            $cont['cantAgg']++;
            if ($ore !== null && !ore_su_budget((int)$id, $ore, $ini, $u['username'])) $avvisi[] = "$riga: il cantiere ha più budget ore, il mese teorico non è stato aggiornato (modificalo nella scheda del cantiere).";
        } else {
            cant_scrivi(0, ['cliente_id' => $cliId, 'nome' => $nome, 'inizio' => $ini, 'fine' => $fin, 'gestione_festivi' => $reg, 'ore' => $ore ?? json_encode(array_fill(0, 28, 0.0)), 'tipologia' => $tip,
                'area_id' => $areaId, 'servizio_id' => $servId, 'destinazione_id' => $destId, 'codice_project' => $proj ?: null, 'azienda_id' => $azId], 'facility', AZ(), $u['username']);
            $cont['cantNuovi']++;
            if ($tip !== 'extra') ore_su_budget((int)$pdo->lastInsertId(), $ore ?? json_encode(array_fill(0, 28, 0.0)), $ini, $u['username']);
        }
    }
    $pdo->commit();
    registra('importa_anagrafiche', json_encode($cont));
    json_out(['ok' => true, 'conteggi' => $cont, 'avvisi' => $avvisi]);

case 'magg_parziale_salva':
    richiedi_perm('impostazioni', 'M');
    $p = numero_o_null(input()['valore'] ?? null, 'Maggiorazione %', 100);
    if ($p === null) errore('Indica la percentuale (0 = nessuna maggiorazione).');
    db()->prepare('INSERT INTO impostazioni (chiave, valore) VALUES (?, ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)')->execute(['magg_parziale_' . AZ(), (string)$p]);
    registra('magg_parziale_salva', "$p%");
    json_out(['ok' => true]);

case 'parametri_salva':
    richiedi_perm('impostazioni', 'M');
    $in = input();
    $em = testo($in['emailFatturazione'] ?? '', 255, true, 'Email amministrazione');
    foreach (array_map('trim', explode(',', $em)) as $x) if (!filter_var($x, FILTER_VALIDATE_EMAIL)) errore("Indirizzo non valido: $x");
    db()->prepare("INSERT INTO impostazioni (chiave, valore) VALUES ('email_fatturazione', ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)")->execute([$em]);
    registra('parametri_salva', "email fatturazione: $em");
    json_out(['ok' => true]);

case 'azzera_conteggio':
    // dati inseriti (non anagrafiche) dell'azienda e della divisione su cui si sta lavorando
    richiedi($ADMIN);
    $G = azzera_gruppi();
    $out = [];
    foreach ($G as $k => $g) { $n = []; foreach ($g['tabelle'] as [$t, $w, $etichetta]) { [$ws, $wp] = azzera_q($w); $st = db()->prepare("SELECT COUNT(*) FROM $t WHERE $ws"); $st->execute($wp); if ($etichetta) $n[] = [$etichetta, (int)$st->fetchColumn()]; }
        $out[] = ['chiave' => $k, 'titolo' => $g['titolo'], 'descrizione' => $g['descrizione'], 'conteggi' => $n]; }
    $d = divisione_corrente();
    json_out(['gruppi' => $out, 'azienda' => nome_azienda(AZ()), 'divisione' => $d['nome'] ?? '']);

case 'azzera_dati':
    // SOLO dati inseriti nella divisione corrente dell'azienda corrente: le anagrafiche non vengono toccate
    $u = richiedi($ADMIN);
    $in = input();
    if (($in['conferma'] ?? '') !== 'AZZERA') errore('Per confermare scrivi AZZERA.');
    $st = db()->prepare('SELECT password_hash FROM utenti WHERE id = ?');
    $st->execute([$u['id']]);
    if (!password_verify((string)($in['password'] ?? ''), $st->fetch()['password_hash'])) errore('Password non corretta.');
    $G = azzera_gruppi();
    $scelti = array_values(array_intersect(array_keys($G), (array)($in['gruppi'] ?? [])));
    if (!$scelti) errore('Scegli cosa azzerare.');
    if (in_array('previsto', $scelti, true) && !in_array('extra', $scelti, true)) {
        [$ws, $wp] = azzera_q($G['extra']['tabelle'][0][1]); $st = db()->prepare("SELECT COUNT(*) FROM collegamenti_extra WHERE $ws"); $st->execute($wp);
        if ((int)$st->fetchColumn()) errore('Ci sono ore della Rilevazione collegate a richieste extra: per azzerare la Rilevazione ore azzera anche gli Extra.');
    }
    foreach ($scelti as $k) foreach ($G[$k]['blocchi'] ?? [] as [$t, $w, $serve, $msg]) {
        if (in_array($serve, $scelti, true)) continue;
        [$ws, $wp] = azzera_q($w); $st = db()->prepare("SELECT COUNT(*) FROM $t WHERE $ws"); $st->execute($wp);
        if ((int)$st->fetchColumn()) errore($msg);
    }
    // copia completa del database prima di qualsiasi cancellazione
    require_once __DIR__ . '/lib/backup_db.php';
    try { $bk = backup_db_esegui(db(), cartella_allegati() . '/backup_db', (string)SCHEMA_VERSIONE, 'prima-azzeramento'); }
    catch (Throwable $e) { errore('Copia del database non riuscita: nessun dato cancellato. ' . $e->getMessage(), 500); }
    registra('backup_database', "{$bk['file']}: {$bk['tabelle']} tabelle, {$bk['righe']} righe (prima dell'azzeramento)");
    // copia di sicurezza prima di cancellare (righe e file)
    $dirB = cartella_allegati() . '/backup_azzeramenti';
    if (!is_dir($dirB) && !@mkdir($dirB, 0750, true)) errore('Impossibile creare la cartella della copia di sicurezza.', 500);
    $stamp = gmdate('Ymd_His');
    $d = divisione_corrente();
    $copia = ['creato' => gmdate('c'), 'da' => $u['username'], 'azienda' => nome_azienda(AZ()), 'divisione' => $d['nome'] ?? '', 'gruppi' => $scelti, 'tabelle' => []];
    $piano = [];
    foreach ($scelti as $k) foreach ($G[$k]['tabelle'] as [$t, $w]) { [$ws, $wp] = azzera_q($w); $st = db()->prepare("SELECT * FROM $t WHERE $ws"); $st->execute($wp); $righe = $st->fetchAll();
        $copia['tabelle']["$k.$t"] = $righe; $piano[] = [$t, $w, $righe]; }
    if (file_put_contents("$dirB/azzeramento_$stamp.json", json_encode($copia, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)) === false) errore('Copia di sicurezza non riuscita: nessun dato cancellato.', 500);
    require_once __DIR__ . '/lib/backup_cifra.php';
    try { $copiaFile = basename(backup_cifra_file("$dirB/azzeramento_$stamp.json")); } catch (Throwable $e) { @unlink("$dirB/azzeramento_$stamp.json"); errore('Cifratura della copia di sicurezza non riuscita: nessun dato cancellato. ' . $e->getMessage(), 500); }
    @mkdir("$dirB/allegati_$stamp", 0750, true);
    $pdo = db();
    $pdo->beginTransaction();
    $conti = [];
    foreach ($piano as [$t, $w, $righe]) {
        if (!$righe) continue;
        // si cancella per id (gli insiemi calcolati con sottoquery cambiano mentre si cancella)
        $ids = array_column($righe, 'id');
        if ($ids) { foreach (array_chunk($ids, 500) as $ch) $pdo->exec("DELETE FROM $t WHERE id IN (" . implode(',', array_map('intval', $ch)) . ')'); }
        else { [$ws, $wp] = azzera_q($w); $st = $pdo->prepare("DELETE FROM $t WHERE $ws"); $st->execute($wp); }
        $conti[$t] = ($conti[$t] ?? 0) + count($righe);
        if ($t === 'allegati') foreach ($righe as $a) { $src = cartella_allegati() . '/' . $a['file']; if (is_file($src)) @rename($src, "$dirB/allegati_$stamp/" . basename($a['file'])); }
    }
    // collegamenti rimasti senza oggetto
    $pdo->exec('UPDATE preventivi SET richiesta_id = NULL WHERE richiesta_id IS NOT NULL AND richiesta_id NOT IN (SELECT id FROM v_richieste_extra)');
    foreach (['richiesta' => 'richieste_extra', 'segnalazione' => 'segnalazioni', 'rapportino' => 'rapportini', 'rda' => 'rda', 'str_cantiere' => 'cantieri', 'str_aq' => 'str_accordi_quadro', 'str_att' => 'str_attuativi', 'str_odl' => 'str_odl', 'str_dipendente' => 'dipendenti'] as $og => $tab) $pdo->exec("DELETE FROM allegati_link WHERE oggetto = '$og' AND ref_id NOT IN (SELECT id FROM $tab)");
    $pdo->commit();
    registra('azzeramento_dati', ($d['nome'] ?? '') . ' ' . nome_azienda(AZ()) . ': ' . implode(', ', $scelti) . ' ' . json_encode($conti));
    json_out(['ok' => true, 'eliminati' => $conti, 'copia' => "allegati/backup_azzeramenti/$copiaFile", 'backupDb' => "allegati/backup_db/{$bk['file']}"]);

case 'utente_revoca_dispositivi':
    richiedi($ADMIN);
    $id = (int)(input()['id'] ?? 0);
    db()->prepare('DELETE FROM dispositivi_fidati WHERE utente_id = ?')->execute([$id]);
    registra('revoca_dispositivi', (string)$id);
    json_out(['ok' => true]);

/* ================= import da Excel (admin) ================= */
case 'importa':
    $u = richiedi_perm('impostazioni', 'M');
    $in = input();
    $modo = ($in['modo'] ?? '') === 'sostituisci' ? 'sostituisci' : 'aggiorna';
    $P = is_array($in['P'] ?? null) ? $in['P'] : [];
    $A = is_array($in['A'] ?? null) ? $in['A'] : [];
    $F = is_array($in['F'] ?? null) ? $in['F'] : [];
    if (count($P) + count($A) > 5000) errore('File troppo grande.');
    $pdo = db();
    $pdo->beginTransaction();
    $avvisi = [];
    $nuoviClienti = 0;
    if ($modo === 'sostituisci') {
        $idsP = array_map(fn($p) => (int)($p['idRiga'] ?? 0), $P);
        $idsA = array_map(fn($a) => (int)($a['idRiga'] ?? 0), $A);
        // solo i cantieri dell'azienda su cui si sta lavorando
        $pdo->exec('DELETE FROM assunzioni WHERE cantiere_id IN (SELECT id FROM v_cantieri_facility WHERE azienda_id = ' . AZ() . ')' . ($idsA ? ' AND id_riga NOT IN (' . implode(',', $idsA) . ')' : ''));
        $pdo->exec("DELETE FROM cantieri WHERE azienda_id = " . AZ() . " AND id IN (SELECT cantiere_id FROM cantieri_facility) AND id NOT IN (SELECT cantiere_id FROM stato_mese WHERE stato <> 'da_inserire')
            AND id NOT IN (SELECT cantiere_id FROM rate_fatturazione) AND id NOT IN (SELECT cantiere_id FROM movimenti_analitici WHERE cantiere_id IS NOT NULL)
            AND id NOT IN (SELECT cantiere_id FROM v_rapportini)" . ($idsP ? ' AND id NOT IN (SELECT cantiere_id FROM cantieri_facility WHERE id_riga IN (' . implode(',', $idsP) . '))' : ''));
    }
    $trovaCliente = $pdo->prepare('SELECT id FROM clienti WHERE LOWER(ragione_sociale) = LOWER(?) AND azienda_id = ' . AZ() . ' LIMIT 1');
    $nuovoCliente = $pdo->prepare('INSERT INTO clienti (ragione_sociale, aggiornato, aggiornato_da, azienda_id) VALUES (?, UTC_TIMESTAMP(), ?, ' . AZ() . ')');
    $altraAz = $pdo->prepare('SELECT azienda_id FROM v_cantieri_facility WHERE id_riga = ?');
    $idDaRiga = $pdo->prepare('SELECT id FROM v_cantieri_facility WHERE id_riga = ?');

    foreach ($P as $p) {
        $idr = (int)($p['idRiga'] ?? 0);
        if ($idr <= 0) continue;
        $altraAz->execute([$idr]);
        if (($x = $altraAz->fetch()) && (int)$x['azienda_id'] !== AZ()) { $avvisi[] = "Cantiere Id $idr: appartiene a " . nome_azienda($x['azienda_id']) . ', non aggiornato.'; continue; }
        $cli = testo($p['cliente'] ?? '', 200) ?: 'Cliente senza nome';
        $trovaCliente->execute([$cli]);
        $cid = $trovaCliente->fetch()['id'] ?? null;
        if (!$cid) { $nuovoCliente->execute([$cli, $u['username']]); $cid = (int)$pdo->lastInsertId(); anag_div('clienti', $cid, 'facility', AZ()); $nuoviClienti++; }
        $campiP = ['cliente_id' => $cid, 'nome' => testo($p['cantiere'] ?? '', 200) ?: "Cantiere $idr", 'inizio' => data_iso($p['inizio'] ?? '', "riga $idr"), 'fine' => data_iso($p['fine'] ?? '', "riga $idr"),
            'gestione_festivi' => regola_valida($p['gestione'] ?? ''), 'ore' => ore_valide($p['ore'] ?? null, 9999)];
        $idDaRiga->execute([$idr]);
        if ($idEs = (int)$idDaRiga->fetchColumn()) { $pdo->prepare('UPDATE cantieri SET versione = versione + 1 WHERE id = ?')->execute([$idEs]); cant_scrivi($idEs, $campiP, 'facility', AZ(), $u['username']); }
        else cant_scrivi(0, $campiP + ['id_riga' => $idr], 'facility', AZ(), $u['username']);
        $trovaCant0 = $pdo->prepare('SELECT id, inizio FROM v_cantieri_facility WHERE id_riga = ?'); $trovaCant0->execute([$idr]); $kk = $trovaCant0->fetch();
        if ($kk && !ore_su_budget((int)$kk['id'], ore_valide($p['ore'] ?? null, 9999), $kk['inizio'], $u['username'])) $avvisi[] = "Cantiere Id $idr: ha più budget ore, il mese teorico non è stato aggiornato.";
    }
    $trovaCant = $pdo->prepare('SELECT id FROM v_cantieri_facility WHERE id_riga = ? AND azienda_id = ' . AZ());
    $upA = $pdo->prepare('INSERT INTO assunzioni (id_riga, cantiere_id, dipendente_id, cantiere_testo, inizio, fine, ore, aggiornato, aggiornato_da, budget_id)
        VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?, ?)
        ON DUPLICATE KEY UPDATE cantiere_id = VALUES(cantiere_id), dipendente_id = VALUES(dipendente_id), cantiere_testo = VALUES(cantiere_testo),
        inizio = VALUES(inizio), fine = VALUES(fine), ore = VALUES(ore), aggiornato = UTC_TIMESTAMP(), aggiornato_da = VALUES(aggiornato_da)');
    $nA = 0;
    foreach ($A as $a) {
        $idr = (int)($a['idRiga'] ?? 0);
        if ($idr <= 0) continue;
        $trovaCant->execute([(int)($a['idPadre'] ?? 0)]);
        $kid = $trovaCant->fetch()['id'] ?? null;
        if (!$kid) { $avvisi[] = 'Assunzione ' . ($a['dipendente'] ?? $idr) . ': Id padre ' . (int)($a['idPadre'] ?? 0) . ' non trovato, non importata.'; continue; }
        $did = dipendente_id_da_nome(testo($a['dipendente'] ?? '', 160) ?: "Dipendente $idr", $u['username']);
        $upA->execute([$idr, $kid, $did, testo($a['cantiereTesto'] ?? '', 200),
            data_iso($a['inizio'] ?? '', "riga $idr"), data_iso($a['fine'] ?? '', "riga $idr"), ore_valide($a['ore'] ?? null), $u['username'], budget_predefinito((int)$kid, $u['username'])]);
        $nA++;
    }
    foreach (db()->query('SELECT id FROM v_cantieri_facility WHERE azienda_id = ' . AZ())->fetchAll(PDO::FETCH_COLUMN) as $kk) ore_allinea_righe((int)$kk);   // celle della rilevazione allineate ai dipendenti delle righe
    $esiste = $pdo->prepare('SELECT id FROM festivi WHERE data = ? AND LOWER(chiave_cantiere) = LOWER(?)');
    $insF = $pdo->prepare('INSERT INTO festivi (data, descrizione, chiave_cantiere) VALUES (?, ?, ?)');
    $nF = 0;
    foreach ($F as $f) {
        $d = data_iso($f['data'] ?? '', 'festività');
        if (!$d) continue;
        $k = testo($f['cantiere'] ?? '', 120);
        $esiste->execute([$d, $k]);
        if ($esiste->fetch()) continue;
        $insF->execute([$d, testo($f['descrizione'] ?? '', 160), $k]);
        $nF++;
    }
    $pdo->commit();
    registra('importa_' . $modo, count($P) . ' cantieri, ' . $nA . ' assunzioni');
    json_out(['ok' => true, 'cantieri' => count($P), 'assunzioni' => $nA, 'festivi' => $nF, 'nuoviClienti' => $nuoviClienti, 'avvisi' => $avvisi]);

/* ================= utenti (admin) ================= */
/* ================= Ore paghe (ufficio del personale) ================= */
case 'paghe':
    // ore del mese per dipendente e cantiere, dai soli cantieri in stato Controllato dell'azienda scelta
    $u = richiedi_perm('paghe', 'L');
    $y = (int)($_GET['anno'] ?? 0); $m = (int)($_GET['mese'] ?? 0); $az = AZ();
    if ($y < 2000 || $m < 1 || $m > 12) errore('Mese non valido.');
    $nd = (int)date('t', strtotime(sprintf('%04d-%02d-01', $y, $m)));
    $primo = sprintf('%04d-%02d-01', $y, $m); $ultimo = sprintf('%04d-%02d-%02d', $y, $m, $nd);
    $giust = []; foreach (db()->query('SELECT codice, tipo, codice_paghe, descrizione FROM giustificativi') as $g) $giust[$g['codice']] = $g;
    $lav = codici_lavoro();
    $leggi = function ($t) use ($giust, $lav) {   // token di cella -> [tipo, codice, ore]
        if ($t === null || $t === '' || is_int($t) || is_float($t) || is_numeric($t)) return ['num', null, (float)$t];
        $s = strtoupper((string)$t);
        if (isset($giust[$s]) && $giust[$s]['tipo'] === 'giornata') return ['giornata', $s, 0.0];
        $cand = array_map("strval", array_keys($giust)); usort($cand, fn($a, $b) => strlen($b) - strlen($a));
        foreach ($cand as $c) if ($giust[$c]['tipo'] !== 'giornata' && str_starts_with($s, $c) && is_numeric(substr($s, strlen($c)))) return [$giust[$c]['tipo'], $c, (float)substr($s, strlen($c))];
        return ['altro', $s, 0.0];
    };
    $dipDaKey = [];
    foreach (db()->query('SELECT id, dipendente_id FROM v_assunzioni') as $a) $dipDaKey['a' . $a['id']] = (int)($a['dipendente_id'] ?? 0);
    $st = db()->prepare('SELECT id, dipendente_id FROM v_righe_mese WHERE anno = ? AND mese = ?'); $st->execute([$y, $m]);
    foreach ($st as $r) $dipDaKey['x' . $r['id']] = (int)($r['dipendente_id'] ?? 0);
    $dipNome = []; $dipInfo = [];
    foreach (db()->query('SELECT id, nominativo, nominativo_norm, codice_fiscale, codice_project FROM v_dipendenti_facility WHERE azienda_id = ' . AZ()) as $d) { $dipNome[$d['nominativo_norm']] = (int)$d['id']; $dipInfo[(int)$d['id']] = $d; }
    $st = db()->prepare("SELECT s.snapshot, k.id, k.nome, k.codice_project FROM stato_mese s JOIN v_cantieri_facility k ON k.id = s.cantiere_id
        WHERE s.anno = ? AND s.mese = ? AND s.stato = 'controllato' AND k.azienda_id = ? ORDER BY k.codice_project, k.nome");
    $st->execute([$y, $m, $az]);
    $D = [];
    foreach ($st as $k) {
        $snap = json_decode((string)$k['snapshot'], true);
        foreach ($snap['righe'] ?? [] as $r) {
            $did = $dipDaKey[$r['key'] ?? ''] ?? 0;
            if (!$did) $did = $dipNome[norm_nome((string)($r['nome'] ?? ''))] ?? 0;
            $kd = $did ?: 'n:' . norm_nome((string)$r['nome']);
            $kc = (int)$k['id'];
            if (!isset($D[$kd])) $D[$kd] = ['id' => $did, 'nome' => $did ? $dipInfo[$did]['nominativo'] : $r['nome'], 'cf' => $did ? ($dipInfo[$did]['codice_fiscale'] ?? '') : '', 'codice' => $did ? ($dipInfo[$did]['codice_project'] ?? '') : '', 'cantieri' => [], 'assenze' => []];
            if (!isset($D[$kd]['cantieri'][$kc])) $D[$kd]['cantieri'][$kc] = ['cantiereId' => $kc, 'cantiere' => $k['nome'], 'project' => $k['codice_project'] ?? '',
                'ord' => array_fill(0, $nd, 0.0), 'base' => array_fill(0, $nd, 0.0), 'giust' => []];
            $C = &$D[$kd]['cantieri'][$kc];
            for ($i = 0; $i < $nd; $i++) {
                $base = (float)($r['base'][$i] ?? 0);
                $C['base'][$i] += $base;
                [$tipo, $cod, $ore] = $leggi($r['tok'][$i] ?? 0);
                $v = (float)($r['v'][$i] ?? 0);
                if ($tipo === 'num') { $C['ord'][$i] += $v; continue; }
                if ($tipo === 'lavoro') { $C['giust'][$cod][$i] = ($C['giust'][$cod][$i] ?? 0) + $ore; continue; }   // es. notturno: resta nel suo giorno
                if ($tipo === 'ore') { $C['ord'][$i] += $v; $C['giust'][$cod][$i] = ($C['giust'][$cod][$i] ?? 0) + $ore; continue; }   // permesso a ore
                if ($tipo === 'giornata') { $D[$kd]['assenze'][$i] = $cod; if ($base > 0) $C['giust'][$cod][$i] = ($C['giust'][$cod][$i] ?? 0) + $base; continue; }   // ore giornaliere di contratto
                $C['ord'][$i] += $v;
            }
            unset($C);
        }
    }
    // giorni di assunzione e sabato abituale (dal modello di orario delle assunzioni)
    foreach ($D as &$d) {
        $d['attivo'] = array_fill(0, $nd, $d['id'] ? false : true);
        $d['sabato'] = false;
        if ($d['id']) {
            $st = db()->prepare('SELECT inizio, fine, ore FROM v_assunzioni WHERE dipendente_id = ? AND (inizio IS NULL OR inizio <= ?) AND (fine IS NULL OR fine >= ?)');
            $st->execute([$d['id'], $ultimo, $primo]);
            $trovate = false;
            foreach ($st as $a) {
                $trovate = true;
                $o = json_decode($a['ore'], true) ?: [];
                for ($w = 0; $w < 4; $w++) if ((float)($o[$w * 7 + 5] ?? 0) > 0) $d['sabato'] = true;
                for ($i = 0; $i < $nd; $i++) { $g = sprintf('%04d-%02d-%02d', $y, $m, $i + 1); if ((!$a['inizio'] || $a['inizio'] <= $g) && (!$a['fine'] || $a['fine'] >= $g)) $d['attivo'][$i] = true; }
            }
            if (!$trovate) $d['attivo'] = array_fill(0, $nd, true);   // solo righe aggiunte nel mese
        }
        $d['cantieri'] = array_values($d['cantieri']);
        $d['assenze'] = (object)$d['assenze'];
        foreach ($d['cantieri'] as &$c) foreach ($c['giust'] as $g => $arr) { $full = array_fill(0, $nd, 0.0); foreach ($arr as $i => $h) $full[$i] = $h; $c['giust'][$g] = $full; }
        unset($c);
    }
    unset($d);
    $L = array_values($D);
    usort($L, fn($a, $b) => strcmp($a['nome'], $b['nome']));
    // cantieri dell'azienda attivi nel mese ma non ancora Controllati
    $st = db()->prepare("SELECT k.nome, COALESCE(s.stato, 'da_inserire') AS stato FROM v_cantieri_facility k LEFT JOIN stato_mese s ON s.cantiere_id = k.id AND s.anno = ? AND s.mese = ?
        WHERE k.azienda_id = ? AND (k.inizio IS NULL OR k.inizio <= ?) AND (k.fine IS NULL OR k.fine >= ?) AND COALESCE(s.stato, 'da_inserire') <> 'controllato'
        AND (EXISTS (SELECT 1 FROM v_assunzioni a WHERE a.cantiere_id = k.id) OR EXISTS (SELECT 1 FROM v_righe_mese r WHERE r.cantiere_id = k.id AND r.anno = ? AND r.mese = ?)) ORDER BY k.nome");
    $st->execute([$y, $m, $az, $ultimo, $primo, $y, $m]);
    $nonC = $st->fetchAll();
    $st = db()->prepare('SELECT * FROM paghe_mese WHERE anno = ? AND mese = ? AND azienda_id = ?');
    $st->execute([$y, $m, $az]);
    $sv = $st->fetch();
    json_out(['giorni' => $nd, 'dipendenti' => $L, 'nonControllati' => $nonC,
        'salvato' => $sv ? ['dati' => json_decode($sv['dati'], true), 'preparato' => $sv['preparato'], 'preparatoDa' => $sv['preparato_da']] : null]);

case 'paghe_salva':
    $u = richiedi_perm('paghe', 'M');
    $in = input();
    $y = (int)($in['anno'] ?? 0); $m = (int)($in['mese'] ?? 0); $az = AZ();
    if ($y < 2000 || $m < 1 || $m > 12) errore('Dati non validi.');
    $dati = $in['dati'] ?? null;
    if (!is_array($dati)) errore('Dati non validi.');
    $json = json_encode($dati);
    if (strlen($json) > 8000000) errore('Dati troppo grandi.');
    db()->prepare('INSERT INTO paghe_mese (anno, mese, azienda_id, dati, preparato, preparato_da) VALUES (?, ?, ?, ?, UTC_TIMESTAMP(), ?)
        ON DUPLICATE KEY UPDATE dati = VALUES(dati), preparato = UTC_TIMESTAMP(), preparato_da = VALUES(preparato_da)')->execute([$y, $m, $az, $json, $u['username']]);
    registra('paghe_salva', sprintf('%02d/%04d azienda %d', $m, $y, $az));
    json_out(['ok' => true]);

case 'paghe_elimina':
    $u = richiedi_perm('paghe', 'M');
    $in = input();
    db()->prepare('DELETE FROM paghe_mese WHERE anno = ? AND mese = ? AND azienda_id = ?')->execute([(int)($in['anno'] ?? 0), (int)($in['mese'] ?? 0), AZ()]);
    registra('paghe_ripristina', json_encode($in));
    json_out(['ok' => true]);

/* ================= permessi per ruolo (solo admin) ================= */
/* ================= duplica un'anagrafica in un'altra azienda ================= */
case 'duplica_azienda':
    $u = richiedi();
    $in = input();
    $tipo = (string)($in['tipo'] ?? '');
    $perm = ['cliente' => 'anagrafiche', 'destinazione' => 'anagrafiche', 'dipendente' => 'anagrafiche', 'cantiere' => 'anagrafiche', 'articolo' => 'anagrafiche',
        'conto' => 'analitica', 'listino' => 'listini'][$tipo] ?? null;
    if (!$perm) errore('Tipo non valido.');
    richiedi_perm($perm, 'M');
    $dest = (int)($in['aziendaId'] ?? 0);
    if ($dest === AZ()) errore('Scegli un\'azienda diversa da quella su cui stai lavorando.');
    if (!in_array($dest, array_map(fn($a) => (int)$a['id'], aziende_utente($u)), true)) errore('Non sei abilitato a lavorare su quell\'azienda.', 403);
    $tab = DUP_TABELLE[$tipo][0];
    $id = (int)($in['id'] ?? 0);
    della_azienda($tab, $id);
    $pdo = db();
    $pdo->beginTransaction();
    [$nuovo, $creato] = duplica_in_azienda($tipo, $id, $dest, $u['username']);
    $pdo->commit();
    registra('duplica_azienda', "$tipo $id -> " . nome_azienda($dest) . " ($nuovo)");
    json_out(['ok' => true, 'id' => $nuovo, 'creato' => $creato, 'azienda' => nome_azienda($dest),
        'messaggio' => $creato ? 'Copiato in ' . nome_azienda($dest) . '.' : 'In ' . nome_azienda($dest) . ' esiste già: non è stato copiato di nuovo.']);

/* ================= Dati Project: analitica importata da Excel ================= */
case 'prj_stato':
    // riepilogo per l'azienda: import fatti, centri di costo e VdS trovati (con collegamenti a cantieri e piano dei conti)
    richiedi_perm('prj_analitica', 'L');
    $ok = pa_ok('pa');
    $st = db()->prepare('SELECT * FROM prj_import_excel WHERE azienda_id = ? AND stato <> \'annullato\' ORDER BY id DESC LIMIT 40');
    $st->execute([AZ()]);
    $I = array_map(fn($r) => ['id' => (int)$r['id'], 'file' => $r['file'], 'stato' => $r['stato'], 'dal' => $r['dal'] ?? '', 'al' => $r['al'] ?? '', 'mesi' => $r['mesi'] ?? '', 'rami' => $r['rami'], 'righe' => (int)$r['righe'],
        'sostituite' => (int)$r['sostituite'], 'ricavi' => (float)$r['ricavi'], 'costi' => (float)$r['costi'], 'creato' => $r['creato'], 'creatoDa' => $r['creato_da']], $st->fetchAll());
    $cant = [];
    $st = db()->prepare('SELECT k.id, k.nome, k.cdc_project, k.codice_project, k.tipologia, k.cliente_id, c.ragione_sociale FROM v_cantieri_facility k JOIN clienti c ON c.id = k.cliente_id WHERE k.azienda_id = ? ORDER BY c.ragione_sociale, k.nome');
    $st->execute([AZ()]);
    foreach ($st as $r) $cant[] = ['id' => (int)$r['id'], 'nome' => $r['nome'], 'cliente' => $r['ragione_sociale'], 'clienteId' => (int)$r['cliente_id'], 'cdc' => lista_cdc($r['cdc_project'] ?? ''), 'codiceProject' => $r['codice_project'] ?? '', 'tipologia' => $r['tipologia']];
    $cdc = db()->query("SELECT pa.cdc, MAX(pa.cdc_desc) d, MAX(pa.cdc_l1) l1, MAX(pa.cdc_l2) l2, MAX(pa.cdc_l3) l3, SUM(pa.ricavi) r, SUM(pa.costi) c, COUNT(*) n, MIN(pa.anno * 100 + pa.mese) dal, MAX(pa.anno * 100 + pa.mese) al
        FROM prj_analitica pa WHERE $ok GROUP BY pa.cdc ORDER BY pa.cdc")->fetchAll();
    $vds = db()->query("SELECT pa.vds, MAX(pa.vds_l1) l1, MAX(pa.vds_l2) l2, SUM(pa.ricavi) r, SUM(pa.costi) c, COUNT(*) n, m.conto_id
        FROM prj_analitica pa LEFT JOIN prj_vds_map m ON m.azienda_id = pa.azienda_id AND m.vds = pa.vds WHERE $ok GROUP BY pa.vds, m.conto_id ORDER BY MAX(pa.vds_l1), MAX(pa.vds_l2), pa.vds")->fetchAll();
    $conti = array_map(fn($r) => ['id' => (int)$r['id'], 'codice' => $r['codice'], 'descrizione' => $r['descrizione'], 'tipo' => $r['tipo'], 'uso' => $r['uso'], 'attivo' => (int)$r['attivo']],
        db()->query('SELECT * FROM piano_conti WHERE azienda_id = ' . AZ() . ' ORDER BY tipo DESC, codice')->fetchAll());
    $mesi = db()->query("SELECT pa.anno, pa.mese, COUNT(*) n, SUM(pa.ricavi) r, SUM(pa.costi) c, GROUP_CONCAT(DISTINCT LEFT(pa.cdc, 3) ORDER BY pa.cdc) rami, MAX(i.id) imp
        FROM prj_analitica pa JOIN prj_import_excel i ON i.id = pa.import_id WHERE $ok GROUP BY pa.anno, pa.mese ORDER BY pa.anno DESC, pa.mese DESC")->fetchAll();
    $impMap = []; foreach ($I as $x) $impMap[$x['id']] = $x;
    $mesi = array_map(fn($r) => ['anno' => (int)$r['anno'], 'mese' => (int)$r['mese'], 'righe' => (int)$r['n'], 'ricavi' => (float)$r['r'], 'costi' => (float)$r['c'], 'rami' => $r['rami'],
        'file' => $impMap[(int)$r['imp']]['file'] ?? '', 'importato' => $impMap[(int)$r['imp']]['creato'] ?? '', 'importatoDa' => $impMap[(int)$r['imp']]['creatoDa'] ?? ''], $mesi);
    $cli = array_map(fn($r) => ['id' => (int)$r['id'], 'nome' => $r['ragione_sociale']], db()->query('SELECT id, ragione_sociale FROM clienti c WHERE attivo = 1 AND azienda_id = ' . AZ() . ' AND ' . CLI_FACILITY . ' ORDER BY ragione_sociale')->fetchAll());
    json_out(['import' => $I, 'mesi' => $mesi, 'cantieri' => $cant, 'conti' => $conti, 'clienti' => $cli,
        'cdc' => array_map(fn($r) => ['cdc' => $r['cdc'], 'descrizione' => $r['d'], 'l1' => $r['l1'], 'l2' => $r['l2'], 'l3' => $r['l3'], 'ricavi' => (float)$r['r'], 'costi' => (float)$r['c'], 'n' => (int)$r['n'], 'dal' => $r['dal'] ?? '', 'al' => $r['al'] ?? ''], $cdc),
        'vds' => array_map(fn($r) => ['vds' => $r['vds'], 'l1' => $r['l1'], 'l2' => $r['l2'], 'ricavi' => (float)$r['r'], 'costi' => (float)$r['c'], 'n' => (int)$r['n'], 'contoId' => (int)($r['conto_id'] ?? 0)], $vds)]);

case 'prj_excel_inizia':
    $u = richiedi_perm('prj_analitica', 'M');
    $in = input();
    // mesi di competenza del file (colonne Mese e Anno): l'import sostituisce solo quei mesi
    $mesi = array_values(array_unique(array_filter(is_array($in['mesi'] ?? null) ? $in['mesi'] : [], fn($x) => is_string($x) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $x))));
    sort($mesi);
    if (!$mesi) errore('Nel file non trovo il mese e l\'anno di competenza (colonne "Mese" e "Anno").');
    $dal = $mesi[0] . '-01'; $al = date('Y-m-t', strtotime(end($mesi) . '-01'));
    $rami = array_values(array_unique(array_filter(array_map(fn($x) => preg_replace('/[^0-9A-Za-z]/', '', (string)$x), is_array($in['rami'] ?? null) ? $in['rami'] : []))));
    if (!$rami) errore('Nel file non trovo codici dei centri di costo (colonna "Cod.Cantiere").');
    db()->prepare("UPDATE prj_import_excel SET stato = 'annullato' WHERE azienda_id = ? AND stato = 'in_corso' AND creato < (UTC_TIMESTAMP() - INTERVAL 1 HOUR)")->execute([AZ()]);
    db()->prepare("DELETE pa FROM prj_analitica pa JOIN prj_import_excel i ON i.id = pa.import_id WHERE i.azienda_id = ? AND i.stato = 'annullato'")->execute([AZ()]);
    db()->prepare("INSERT INTO prj_import_excel (azienda_id, file, dal, al, mesi, rami, creato, creato_da) VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)")
        ->execute([AZ(), testo($in['file'] ?? '', 200, false, 'Nome file'), $dal, $al, mb_substr(implode(',', $mesi), 0, 500), implode(',', $rami), $u['username']]);
    json_out(['ok' => true, 'id' => (int)db()->lastInsertId()]);

case 'prj_excel_righe':
    richiedi_perm('prj_analitica', 'M');
    $in = input();
    $imp = pie_import((int)($in['id'] ?? 0));
    if ($imp['stato'] !== 'in_corso') errore('Import già concluso.', 409);
    $R = $in['righe'] ?? null;
    if (!is_array($R) || count($R) > 3000) errore('Righe non valide.');
    $campi = ['anno', 'mese', 'data_reg', 'comp_ini', 'comp_fin', 'cdc', 'cdc_desc', 'cdc_l1', 'cdc_l2', 'cdc_l3', 'vds_l1', 'vds_l2', 'vds', 'tipo', 'nr_doc', 'protocollo', 'cli_for', 'descrizione', 'risorsa', 'um', 'quantita', 'prezzo', 'ricavi', 'costi', 'altro'];
    $lung = ['cdc' => 20, 'cdc_desc' => 200, 'cdc_l1' => 200, 'cdc_l2' => 200, 'cdc_l3' => 200, 'vds_l1' => 150, 'vds_l2' => 150, 'vds' => 150, 'tipo' => 10, 'nr_doc' => 60, 'protocollo' => 40, 'cli_for' => 200, 'descrizione' => 250, 'risorsa' => 120, 'um' => 10];
    $buf = [];
    foreach ($R as $r) {
        if (!is_array($r)) continue;
        $v = [AZ(), $imp['id']];
        foreach ($campi as $c) {
            $x = $r[$c] ?? null;
            if ($c === 'anno') { $y = (int)($r['anno'] ?? 0); $v[] = $y >= 2000 && $y <= 2100 ? $y : null; continue; }
            if ($c === 'mese') { $mm = (int)($r['mese'] ?? 0); $v[] = $mm >= 1 && $mm <= 12 ? $mm : null; continue; }
            if (in_array($c, ['data_reg', 'comp_ini', 'comp_fin'], true)) $v[] = is_string($x) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $x) ? $x : null;
            elseif (in_array($c, ['quantita', 'prezzo'], true)) $v[] = is_numeric($x) ? round((float)$x, 4) : null;
            elseif (in_array($c, ['ricavi', 'costi'], true)) $v[] = is_numeric($x) ? round((float)$x, 2) : 0;
            elseif ($c === 'altro') $v[] = is_array($x) && $x ? json_encode($x, JSON_UNESCAPED_UNICODE) : null;
            else $v[] = mb_substr(trim((string)$x), 0, $lung[$c]);
        }
        $buf[] = $v;
        if (count($buf) >= 300) { pie_scrivi($campi, $buf); $buf = []; }
    }
    if ($buf) pie_scrivi($campi, $buf);
    json_out(['ok' => true]);

case 'prj_excel_fine':
    // il nuovo import sostituisce le righe già presenti dello stesso periodo di competenza e degli stessi rami (es. 221)
    $u = richiedi_perm('prj_analitica', 'M');
    $imp = pie_import((int)(input()['id'] ?? 0));
    if ($imp['stato'] !== 'in_corso') errore('Import già concluso.', 409);
    $pdo = db();
    $pdo->beginTransaction();
    $rami = array_filter(explode(',', $imp['rami']));
    $wr = implode(' OR ', array_map(fn($x) => 'pa.cdc LIKE ' . $pdo->quote($x . '%'), $rami));
    $ym = array_map(fn($x) => (int)str_replace('-', '', $x), array_filter(explode(',', $imp['mesi'])));
    if ($ym) {
        $st = $pdo->prepare("DELETE pa FROM prj_analitica pa WHERE pa.azienda_id = ? AND pa.import_id <> ? AND (pa.anno * 100 + pa.mese) IN (" . implode(',', $ym) . ") AND ($wr)");
        $st->execute([AZ(), $imp['id']]);
    } else {
        $st = $pdo->prepare("DELETE pa FROM prj_analitica pa WHERE pa.azienda_id = ? AND pa.import_id <> ? AND pa.comp_ini BETWEEN ? AND ? AND ($wr)");
        $st->execute([AZ(), $imp['id'], $imp['dal'], $imp['al']]);
    }
    $sost = $st->rowCount();
    $t = $pdo->query('SELECT COUNT(*) n, COALESCE(SUM(ricavi),0) r, COALESCE(SUM(costi),0) c FROM prj_analitica WHERE import_id = ' . (int)$imp['id'])->fetch();
    $pdo->prepare("UPDATE prj_import_excel SET stato = 'completato', righe = ?, sostituite = ?, ricavi = ?, costi = ? WHERE id = ?")->execute([(int)$t['n'], $sost, $t['r'], $t['c'], $imp['id']]);
    // import precedenti rimasti senza righe
    $pdo->prepare("UPDATE prj_import_excel i SET stato = 'annullato' WHERE i.azienda_id = ? AND i.id <> ? AND i.stato = 'completato' AND NOT EXISTS (SELECT 1 FROM prj_analitica pa WHERE pa.import_id = i.id)")->execute([AZ(), $imp['id']]);
    $pdo->commit();
    registra('project_import_excel', "{$imp['file']} (" . nome_azienda(AZ()) . "): {$t['n']} righe, $sost sostituite");
    json_out(['ok' => true, 'righe' => (int)$t['n'], 'sostituite' => $sost]);

case 'prj_excel_annulla':
    richiedi_perm('prj_analitica', 'M');
    $imp = pie_import((int)(input()['id'] ?? 0));
    db()->prepare('DELETE FROM prj_analitica WHERE import_id = ?')->execute([$imp['id']]);
    db()->prepare("UPDATE prj_import_excel SET stato = 'annullato' WHERE id = ?")->execute([$imp['id']]);
    if ($imp['stato'] === 'completato') registra('project_import_elimina', "{$imp['file']} ({$imp['righe']} righe)");
    json_out(['ok' => true]);

case 'prj_mese_elimina':
    // toglie dall'analitica importata tutte le righe di un mese (si potrà reimportare)
    richiedi_perm('prj_analitica', 'M');
    $in = input();
    $y = (int)($in['anno'] ?? 0); $m = (int)($in['mese'] ?? 0);
    if ($y < 2000 || $m < 1 || $m > 12) errore('Mese non valido.');
    $st = db()->prepare('DELETE FROM prj_analitica WHERE azienda_id = ? AND anno = ? AND mese = ?');
    $st->execute([AZ(), $y, $m]);
    db()->prepare("UPDATE prj_import_excel i SET stato = 'annullato' WHERE i.azienda_id = ? AND i.stato = 'completato' AND NOT EXISTS (SELECT 1 FROM prj_analitica pa WHERE pa.import_id = i.id)")->execute([AZ()]);
    registra('project_mese_elimina', sprintf('%02d/%04d: %d righe', $m, $y, $st->rowCount()));
    json_out(['ok' => true, 'eliminate' => $st->rowCount()]);

case 'prj_vds_salva':
    $u = richiedi_perm('prj_analitica', 'M');
    $in = input();
    $vds = testo($in['vds'] ?? '', 150, true, 'VdS');
    $conto = id_o_null('piano_conti', $in['contoId'] ?? 0, 'Voce del piano dei conti');
    db()->prepare('INSERT INTO prj_vds_map (azienda_id, vds, conto_id, aggiornato, aggiornato_da) VALUES (?, ?, ?, UTC_TIMESTAMP(), ?)
        ON DUPLICATE KEY UPDATE conto_id = VALUES(conto_id), aggiornato = UTC_TIMESTAMP(), aggiornato_da = VALUES(aggiornato_da)')->execute([AZ(), $vds, $conto, $u['username']]);
    json_out(['ok' => true]);

case 'prj_cdc_collega':
    // collega (o scollega) un cantiere al centro di costo di Project di IV livello
    $u = richiedi_perm('prj_analitica', 'M');
    $in = input();
    $cid = (int)($in['cantiereId'] ?? 0);
    della_azienda('cantieri', $cid, 'Cantiere');
    $cdc = preg_replace('/[^0-9A-Za-z]/', '', (string)($in['cdc'] ?? ''));
    if ($cdc === '') errore('Centro di costo mancante.');
    $st = db()->prepare('SELECT cdc_project FROM v_cantieri_facility WHERE id = ?');
    $st->execute([$cid]);
    $L = lista_cdc($st->fetch()['cdc_project'] ?? '');
    $togli = ($in['azione'] ?? '') === 'togli';
    $L = $togli ? array_values(array_diff($L, [$cdc])) : array_values(array_unique(array_merge($L, [$cdc])));
    db()->prepare('UPDATE cantieri SET versione = versione + 1 WHERE id = ?')->execute([$cid]);
    cant_scrivi($cid, ['cdc_project' => $L ? implode(',', $L) : null], 'facility', AZ(), $u['username']);
    registra('cdc_collega', "cantiere $cid " . ($togli ? '-' : '+') . " $cdc");
    json_out(['ok' => true]);

case 'prj_cdc_generale':
    // crea un cantiere "generale" per un centro di costo di livello superiore (costi comuni) e lo collega
    $u = richiedi_perm('prj_analitica', 'M');
    $in = input();
    $cdc = preg_replace('/[^0-9A-Za-z]/', '', (string)($in['cdc'] ?? ''));
    if ($cdc === '') errore('Centro di costo mancante.');
    $nome = testo($in['nome'] ?? '', 200, true, 'Nome del cantiere');
    $cli = (int)($in['clienteId'] ?? 0);
    della_azienda('clienti', $cli, 'Cliente');
    $id = cant_scrivi(0, ['cliente_id' => $cli, 'nome' => $nome, 'gestione_festivi' => 'Previsto', 'tipologia' => 'generale', 'cdc_project' => $cdc, 'codice' => 'GEN-' . $cdc,
        'note' => "Cantiere generale: costi e ricavi comuni del centro di costo $cdc di Project."], 'facility', AZ(), $u['username']);
    registra('cdc_generale', "$nome ($cdc)");
    json_out(['ok' => true, 'id' => $id]);

case 'prj_movimenti':
    // consultazione delle righe importate, con filtri
    richiedi_perm('prj_analitica', 'L');
    $w = [pa_ok('pa')]; $p = [];
    foreach (['dal' => '>=', 'al' => '<='] as $k => $op) if (preg_match('/^(\d{4})-(\d{2})$/', (string)($_GET[$k] ?? ''), $mm)) { $w[] = "(pa.anno * 100 + pa.mese) $op ?"; $p[] = (int)($mm[1] . $mm[2]); }
    if (($x = trim((string)($_GET['cdc'] ?? ''))) !== '') { $w[] = 'pa.cdc LIKE ?'; $p[] = $x . '%'; }
    if (($x = trim((string)($_GET['vds'] ?? ''))) !== '') { $w[] = 'pa.vds = ?'; $p[] = $x; }
    if (($x = trim((string)($_GET['q'] ?? ''))) !== '') { $w[] = 'CONCAT_WS(\' \', pa.cdc_desc, pa.vds, pa.cli_for, pa.descrizione, pa.risorsa, pa.nr_doc) LIKE ?'; $p[] = '%' . $x . '%'; }
    $W = implode(' AND ', $w);
    $pag = max(0, (int)($_GET['pagina'] ?? 0));
    $st = db()->prepare("SELECT COUNT(*) n, COALESCE(SUM(ricavi),0) r, COALESCE(SUM(costi),0) c, COALESCE(SUM(quantita),0) q FROM prj_analitica pa WHERE $W");
    $st->execute($p);
    $t = $st->fetch();
    $st = db()->prepare("SELECT pa.* FROM prj_analitica pa WHERE $W ORDER BY pa.anno, pa.mese, pa.cdc, pa.comp_ini, pa.id LIMIT 100 OFFSET " . ($pag * 100));
    $st->execute($p);
    $L = array_map(fn($r) => ['anno' => (int)$r['anno'], 'mese' => (int)$r['mese'], 'dataReg' => $r['data_reg'] ?? '', 'dal' => $r['comp_ini'] ?? '', 'al' => $r['comp_fin'] ?? '', 'cdc' => $r['cdc'], 'cdcDesc' => $r['cdc_desc'], 'vds' => $r['vds'], 'tipo' => $r['tipo'],
        'doc' => trim($r['nr_doc'] . ($r['protocollo'] !== '' ? ' prot. ' . $r['protocollo'] : '')), 'cliFor' => $r['cli_for'], 'descrizione' => $r['descrizione'], 'risorsa' => $r['risorsa'], 'um' => $r['um'],
        'quantita' => $r['quantita'] === null ? null : (float)$r['quantita'], 'prezzo' => $r['prezzo'] === null ? null : (float)$r['prezzo'], 'ricavi' => (float)$r['ricavi'], 'costi' => (float)$r['costi']], $st->fetchAll());
    json_out(['righe' => $L, 'totale' => (int)$t['n'], 'ricavi' => (float)$t['r'], 'costi' => (float)$t['c'], 'quantita' => (float)$t['q'], 'pagina' => $pag]);

/* ================= Facility Management: preventivo / consuntivo ================= */
case 'confronto':
    // dati per il confronto preventivo (programma) / consuntivo (Project) di un periodo: il calcolo si completa nel browser
    $u = richiedi_perm('prj_analitica', 'L');
    $y = (int)($_GET['anno'] ?? 0); $m1 = (int)($_GET['mda'] ?? 1); $m2 = (int)($_GET['ma'] ?? 12);
    if ($y < 2000 || $m1 < 1 || $m2 > 12 || $m2 < $m1) errore('Periodo non valido.');
    $dal = sprintf('%04d-%02d-01', $y, $m1); $al = date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $y, $m2)));
    $st = db()->prepare("SELECT pa.cdc, CONCAT(pa.anno, '-', LPAD(pa.mese, 2, '0')) ym, COALESCE(m.conto_id, 0) conto, IF(m.conto_id IS NULL, pa.vds, '') vds,
        SUM(pa.ricavi) r, SUM(pa.costi) c, SUM(COALESCE(pa.quantita,0)) q, COUNT(*) n, MAX(pa.cdc_desc) d
        FROM prj_analitica pa LEFT JOIN prj_vds_map m ON m.azienda_id = pa.azienda_id AND m.vds = pa.vds
        WHERE " . pa_ok('pa') . " AND pa.anno = ? AND pa.mese BETWEEN ? AND ? GROUP BY pa.cdc, ym, conto, vds");
    $st->execute([$y, $m1, $m2]);
    $prj = array_map(fn($r) => [$r['cdc'], $r['ym'], (int)$r['conto'], $r['vds'], (float)$r['r'], (float)$r['c'], (float)$r['q'], (int)$r['n'], $r['d']], $st->fetchAll());
    [$w, $p] = filtro_area($u, 'k');
    $st = db()->prepare("SELECT b.cantiere_id, b.mesi, a.conto_id, a.codice, a.descrizione FROM budget_mat b JOIN articoli a ON a.id = b.articolo_id JOIN v_cantieri_facility k ON k.id = b.cantiere_id WHERE b.anno = ? AND $w");
    $st->execute(array_merge([$y], $p));
    $bud = array_map(fn($r) => [(int)$r['cantiere_id'], (int)($r['conto_id'] ?? 0), json_decode($r['mesi'], true), $r['codice'] . ' ' . $r['descrizione']], $st->fetchAll());
    // richieste extra: valore (rendicontazione, o importo) nel mese di chiusura dei rapportini
    $st = db()->prepare("SELECT q.id, q.anno, q.numero, q.oggetto, q.importo, COALESCE(q.cantiere_id, MIN(r.cantiere_id)) cant, MAX(r.data_chiusura) chiusura,
        (SELECT ROUND(SUM(rr.quantita * rr.prezzo), 2) FROM richiesta_righe rr WHERE rr.richiesta_id = q.id) rend
        FROM v_richieste_extra q JOIN v_rapportini r ON r.richiesta_id = q.id WHERE q.azienda_id = ? GROUP BY q.id HAVING chiusura BETWEEN ? AND ?");
    $st->execute([AZ(), $dal, $al]);
    $ric = [];
    foreach ($st as $r) $ric[] = ['id' => (int)$r['id'], 'numero' => sprintf('%d/%03d', $r['anno'], $r['numero']), 'oggetto' => $r['oggetto'], 'cantiereId' => (int)$r['cant'], 'ym' => substr($r['chiusura'], 0, 7),
        'valore' => $r['rend'] !== null ? (float)$r['rend'] : (float)($r['importo'] ?? 0), 'daRendiconto' => $r['rend'] !== null];
    $st = db()->prepare('SELECT cm.dipendente_id, cm.anno, cm.mese, cm.costo, d.nominativo FROM v_costi_mensili cm JOIN v_dipendenti_facility d ON d.id = cm.dipendente_id
        WHERE d.azienda_id = ? AND cm.anno = ? AND cm.mese BETWEEN ? AND ?');
    $st->execute([AZ(), $y, $m1, $m2]);
    $cm = array_map(fn($r) => [(int)$r['dipendente_id'], (int)$r['mese'], (float)$r['costo'], $r['nominativo']], $st->fetchAll());
    json_out(['progetto' => $prj, 'budget' => $bud, 'richieste' => $ric, 'costi' => $cm, 'importato' => (bool)db()->query('SELECT 1 FROM prj_import_excel WHERE stato = \'completato\' AND azienda_id = ' . AZ() . ' LIMIT 1')->fetch()]);

/* ================= Facility Management: costo mensile dei dipendenti ================= */
case 'costi_mensili':
    richiedi_perm('paghe', 'L');
    $y = (int)($_GET['anno'] ?? 0); $m = (int)($_GET['mese'] ?? 0);
    if ($y < 2000 || $m < 1 || $m > 12) errore('Mese non valido.');
    $st = db()->prepare('SELECT d.id, d.nominativo, d.codice_fiscale, d.codice_project, d.attivo, cm.costo, cm.aggiornato, cm.aggiornato_da
        FROM v_dipendenti_facility d LEFT JOIN v_costi_mensili cm ON cm.dipendente_id = d.id AND cm.anno = ? AND cm.mese = ? WHERE d.azienda_id = ? ORDER BY d.nominativo');
    $st->execute([$y, $m, AZ()]);
    json_out(['dipendenti' => array_map(fn($r) => ['id' => (int)$r['id'], 'nominativo' => $r['nominativo'], 'cf' => $r['codice_fiscale'] ?? '', 'codiceProject' => $r['codice_project'] ?? '', 'attivo' => (int)$r['attivo'],
        'costo' => $r['costo'] === null ? null : (float)$r['costo'], 'aggiornato' => $r['aggiornato'] ?? '', 'aggiornatoDa' => $r['aggiornato_da'] ?? ''], $st->fetchAll())]);

case 'costi_mensili_salva':
    // costo mensile per dipendente: a mano (dipendenteId) o da Excel (codice fiscale)
    $u = richiedi_perm('paghe', 'M');
    $in = input();
    $y = (int)($in['anno'] ?? 0); $m = (int)($in['mese'] ?? 0);
    if ($y < 2000 || $m < 1 || $m > 12) errore('Mese non valido.');
    $R = is_array($in['righe'] ?? null) ? $in['righe'] : [];
    $cf = [];
    $st = db()->prepare('SELECT id, codice_fiscale FROM v_dipendenti_facility WHERE azienda_id = ? AND codice_fiscale IS NOT NULL');
    $st->execute([AZ()]);
    foreach ($st as $r) $cf[strtoupper($r['codice_fiscale'])] = (int)$r['id'];
    $ok = 0; $nonTrovati = [];
    $pdo = db(); $pdo->beginTransaction();
    foreach ($R as $r) {
        $id = (int)($r['dipendenteId'] ?? 0);
        if (!$id) { $k = strtoupper(preg_replace('/\s/', '', (string)($r['cf'] ?? ''))); if ($k === '') continue; $id = $cf[$k] ?? 0; if (!$id) { $nonTrovati[] = $k; continue; } }
        else della_azienda('dipendenti', $id, 'Dipendente');
        $c = $r['costo'] ?? null;
        if ($c === null || $c === '') { $pdo->prepare("DELETE FROM costi WHERE genere = 'dipendente' AND tipo = 'mensile' AND ref_id = ? AND anno = ? AND mese = ?")->execute([$id, $y, $m]); $ok++; continue; }
        if (!is_numeric($c) || (float)$c < 0 || (float)$c > 1000000) errore('Costo non valido: ' . $c);
        $pdo->prepare("INSERT INTO costi (azienda_id, genere, ref_id, tipo, anno, mese, costo, aggiornato, aggiornato_da) VALUES (?, 'dipendente', ?, 'mensile', ?, ?, ?, UTC_TIMESTAMP(), ?)
            ON DUPLICATE KEY UPDATE costo = VALUES(costo), aggiornato = UTC_TIMESTAMP(), aggiornato_da = VALUES(aggiornato_da)")->execute([AZ(), $id, $y, $m, round((float)$c, 2), $u['username']]);
        $ok++;
    }
    $pdo->commit();
    registra('costi_mensili', sprintf('%02d/%04d: %d dipendenti', $m, $y, $ok));
    json_out(['ok' => true, 'salvati' => $ok, 'nonTrovati' => array_values(array_unique($nonTrovati))]);

/* ================= Commerciale: preventivi ================= */
case 'preventivi':
    richiedi_perm('preventivi', 'L');
    $st = db()->prepare("SELECT p.*, c.ragione_sociale, (SELECT MAX(p2.revisione) FROM v_preventivi p2 WHERE p2.azienda_id = p.azienda_id AND p2.anno = p.anno AND p2.numero = p.numero) AS ultima,
        (SELECT COUNT(*) FROM allegati a WHERE a.tipo IN ('prev_stampa','prev_corredo','prev_pdf') AND a.ref_id = p.id) AS n_all,
        (SELECT CONCAT(ct.numero, '/', ct.anno) FROM v_contratti ct WHERE ct.id = p.contratto_id) AS contr_num,
        (SELECT CONCAT(rq.anno, '/', LPAD(rq.numero, 3, '0')) FROM v_richieste_extra rq WHERE rq.id = p.richiesta_id) AS ric_num
        FROM v_preventivi p LEFT JOIN clienti c ON c.id = p.cliente_id WHERE p.azienda_id = ? ORDER BY p.anno DESC, p.numero DESC, p.revisione DESC");
    $st->execute([AZ()]);
    json_out(['preventivi' => array_map(fn($r) => ['id' => (int)$r['id'], 'anno' => (int)$r['anno'], 'numero' => (int)$r['numero'], 'revisione' => (int)$r['revisione'], 'ultima' => (int)$r['revisione'] === (int)$r['ultima'],
        'protocollo' => $r['numero'] . '/' . $r['revisione'], 'data' => $r['data'], 'clienteId' => (int)($r['cliente_id'] ?? 0), 'cliente' => $r['ragione_sociale'] ?? '', 'oggetto' => $r['oggetto'] ?? '',
        'importo' => $r['importo'] === null ? null : (float)$r['importo'], 'valoreAnnuo' => $r['valore_annuo'] === null ? null : (float)$r['valore_annuo'],
        'valoreTotale' => $r['valore_totale'] === null ? null : (float)$r['valore_totale'], 'contratto' => $r['contr_num'] ?? '', 'contrattoId' => (int)($r['contratto_id'] ?? 0), 'richiesta' => $r['ric_num'] ?? '', 'richiestaId' => (int)($r['richiesta_id'] ?? 0),
        'stato' => $r['stato'], 'nAllegati' => (int)$r['n_all'], 'aggiornato' => $r['aggiornato'], 'aggiornatoDa' => $r['aggiornato_da']], $st->fetchAll())]);

case 'preventivo':
    richiedi_perm('preventivi', 'L');
    $p = preventivo_carica((int)($_GET['id'] ?? 0));
    json_out(['preventivo' => preventivo_json($p)]);

case 'preventivo_salva':
    $u = richiedi_perm('preventivi', 'M');
    $in = input();
    $id = (int)($in['id'] ?? 0);
    $data = data_iso($in['data'] ?? '', 'data') ?? gmdate('Y-m-d');
    $cli = id_o_null('clienti', $in['clienteId'] ?? 0, 'Cliente');
    if (!$cli) errore('Scegli il cliente.');
    $sez = preventivo_sezioni_valide($in['sezioni'] ?? []);
    $importo = 0.0; $haImp = false;
    foreach ($sez as $s) if ($s['tipo'] === 'offerta') foreach ($s['righe'] as $r) if ($r['importo'] !== null) { $importo += $r['importo']; $haImp = true; }
    $v = ['destinatario' => testo($in['destinatario'] ?? '', 1000, false, 'Destinatario'), 'attenzione' => testo($in['attenzione'] ?? '', 200, false, 'Alla cortese attenzione'),
        'luogo' => testo($in['luogo'] ?? '', 100, false, 'Luogo'), 'referente' => testo($in['referente'] ?? '', 150, false, 'Referente'), 'oggetto' => testo($in['oggetto'] ?? '', 2000, false, 'Oggetto'),
        'note' => testo($in['note'] ?? '', 5000, false, 'Note interne')];
    $pdo = db();
    $pdo->beginTransaction();
    if ($id) {
        $p = preventivo_carica($id);
        $st = $pdo->prepare('UPDATE preventivi SET versione = versione + 1 WHERE id = ? AND versione = ?');
        $st->execute([$id, (int)($in['versione'] ?? 0)]);
        if ($st->rowCount() === 0) errore('Il preventivo è stato modificato da un altro utente: ricarica e riprova.', 409);
        gen_scrivi('preventivo', $id, ['data' => $data, 'cliente_id' => $cli, 'destinatario' => $v['destinatario'], 'attenzione' => $v['attenzione'], 'luogo' => $v['luogo'], 'referente' => $v['referente'],
            'oggetto' => $v['oggetto'], 'sezioni' => json_encode($sez, JSON_UNESCAPED_UNICODE), 'importo' => $haImp ? $importo : null, 'note' => $v['note']], $u['username']);
    } else {
        $anno = (int)substr($data, 0, 4);
        // progressivo unico per tutte le aziende del gruppo: un preventivo si può spostare tra aziende senza cambiare numero
        $st = $pdo->prepare("SELECT COALESCE(MAX(h.numero),0) + 1 n FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id WHERE t.genere = 'preventivo' AND h.anno = ? FOR UPDATE");
        $st->execute([$anno]);
        $num = (int)$st->fetch()['n'];
        $man = (int)($in['numero'] ?? 0);
        if ($man > 0) {
            $c = $pdo->prepare('SELECT a.nome FROM v_preventivi p JOIN aziende a ON a.id = p.azienda_id WHERE p.anno = ? AND p.numero = ? LIMIT 1');
            $c->execute([$anno, $man]);
            if ($az = $c->fetchColumn()) errore("Il numero $man/$anno è già usato (da $az): lascia vuoto per il numero automatico ($num).");
            $num = $man;
        }
        $id = gen_scrivi('preventivo', 0, ['azienda_id' => AZ(), 'anno' => $anno, 'numero' => $num, 'revisione' => 1, 'data' => $data, 'cliente_id' => $cli, 'destinatario' => $v['destinatario'], 'attenzione' => $v['attenzione'],
            'luogo' => $v['luogo'], 'referente' => $v['referente'], 'oggetto' => $v['oggetto'], 'sezioni' => json_encode($sez, JSON_UNESCAPED_UNICODE), 'importo' => $haImp ? $importo : null, 'note' => $v['note'], 'stato' => 'richiesto',
            'modello_id' => modello_preventivo_versione($data, (int)($in['modelloId'] ?? 0))[1]['id'] ?? null], $u['username']);
        $pdo->prepare("INSERT INTO preventivi_stati (preventivo_id, stato, nota, quando, utente) VALUES (?, 'richiesto', 'Preventivo creato', UTC_TIMESTAMP(), ?)")->execute([$id, $u['username']]);
    }
    $pdo->prepare('UPDATE preventivi SET valore_annuo = ?, valore_totale = ? WHERE id = ?')
        ->execute([numero_o_null($in['valoreAnnuo'] ?? null, 'Valore annuo', 999999999), numero_o_null($in['valoreTotale'] ?? null, 'Valore complessivo', 9999999999), $id]);
    $pdo->commit();
    registra('preventivo_salva', "preventivo $id");
    json_out(['ok' => true, 'id' => $id]);

case 'preventivo_stato':
    $u = richiedi_perm('preventivi', 'M');
    $in = input();
    $p = preventivo_carica((int)($in['id'] ?? 0));
    $stato = (string)($in['stato'] ?? '');
    if (!array_key_exists($stato, STATI_PREVENTIVO)) errore('Stato non valido.');
    $nota = testo($in['nota'] ?? '', 500, false, 'Nota');
    if ($stato === $p['stato'] && $nota === '') json_out(['ok' => true]);
    db()->prepare('UPDATE preventivi SET versione = versione + 1 WHERE id = ?')->execute([$p['id']]);
    gen_scrivi('preventivo', (int)$p['id'], ['stato' => $stato], $u['username']);
    db()->prepare('INSERT INTO preventivi_stati (preventivo_id, stato, nota, quando, utente) VALUES (?, ?, ?, UTC_TIMESTAMP(), ?)')->execute([$p['id'], $stato, $nota, $u['username']]);
    registra('preventivo_stato', "{$p['numero']}/{$p['revisione']}: " . STATI_PREVENTIVO[$stato]);
    json_out(['ok' => true]);

/* ================= utenti, ruoli e flussi per azienda e divisione ================= */
case 'flusso_divisione':
    // flusso autorizzativo della divisione corrente, in consultazione per chi ci lavora
    $u = richiedi();
    $d = divisione_corrente();
    if (!$d) errore('Scegli prima la divisione.', 428);
    $st = db()->prepare("SELECT passi FROM flussi WHERE divisione_id = ? AND tipo = 'acquisti'"); $st->execute([$d['id']]);
    json_out(['divisione' => $d['nome'], 'passi' => json_decode((string)$st->fetchColumn(), true) ?: [], 'ruoli' => ruoli_div((int)$d['id'])]);

case 'acc_struttura':
    // aziende amministrabili con divisioni, ruoli e utenti di ciascuna divisione; aree; utenti con i loro accessi
    $u = richiedi_amministratore();
    $mie = aziende_amministrate($u);
    $glob = $u['ruolo_globale'] === 'admin';
    $az = [];
    foreach (db()->query('SELECT id, nome FROM aziende ORDER BY nome') as $a) {
        if (!in_array((int)$a['id'], $mie, true)) continue;
        $st = db()->prepare('SELECT id, codice, nome, ordine, attivo FROM divisioni WHERE azienda_id = ? ORDER BY ordine, nome'); $st->execute([$a['id']]);
        $divs = [];
        foreach ($st->fetchAll() as $d) {
            $r = []; foreach (ruoli_div((int)$d['id']) as $c => $n) $r[] = ['codice' => $c, 'nome' => $n];
            $divs[] = ['id' => (int)$d['id'], 'codice' => $d['codice'], 'nome' => $d['nome'], 'attivo' => (int)$d['attivo'], 'ruoli' => $r];
        }
        $az[] = ['id' => (int)$a['id'], 'nome' => $a['nome'], 'divisioni' => $divs];
    }
    $divIds = array_merge(...array_map(fn($a) => array_column($a['divisioni'], 'id'), $az ?: [['divisioni' => []]]));
    $acc = []; $adm = [];
    foreach (db()->query('SELECT utente_id, divisione_id, ruolo, area_id, sola_lettura FROM utenti_accessi') as $x)
        $acc[(int)$x['utente_id']][] = ['divisioneId' => (int)$x['divisione_id'], 'ruolo' => $x['ruolo'], 'areaId' => (int)($x['area_id'] ?? 0), 'solaLettura' => (int)$x['sola_lettura']];
    foreach (db()->query('SELECT utente_id, azienda_id FROM utenti_aziende WHERE admin = 1') as $x) $adm[(int)$x['utente_id']][] = (int)$x['azienda_id'];
    $ut = [];
    foreach (db()->query('SELECT id, username, nome, email, ruolo, attivo, cambio_password, creato, ultimo_accesso, (SELECT COUNT(*) FROM dispositivi_fidati f WHERE f.utente_id = utenti.id AND f.scadenza > UTC_TIMESTAMP()) AS dispositivi FROM utenti ORDER BY username') as $r) {
        $id = (int)$r['id']; $a = $acc[$id] ?? []; $ad = $adm[$id] ?? [];
        // l'admin di azienda vede gli utenti con accesso alle sue divisioni (o senza alcun accesso, appena creati)
        if (!$glob && ($r['ruolo'] === 'admin' || (!array_filter($a, fn($x) => in_array($x['divisioneId'], $divIds, true)) && !array_intersect($ad, $mie) && ($a || $ad)))) continue;
        $ut[] = ['id' => $id, 'username' => $r['username'], 'nome' => $r['nome'], 'email' => $r['email'], 'adminGenerale' => $r['ruolo'] === 'admin', 'attivo' => (int)$r['attivo'],
            'cambioPassword' => (int)$r['cambio_password'], 'ultimoAccesso' => $r['ultimo_accesso'], 'dispositivi' => (int)$r['dispositivi'], 'accessi' => $a, 'adminAziende' => $ad,
            'modificabile' => $glob || !array_diff($ad, $mie)];
    }
    json_out(['aziende' => $az, 'aree' => array_values(array_filter(array_map(fn($r) => ['id' => (int)$r['id'], 'nome' => $r['nome'], 'divisioneId' => (int)$r['divisione_id'], 'attivo' => (int)$r['attivo']], db()->query('SELECT id, nome, divisione_id, attivo FROM aree ORDER BY nome')->fetchAll()),
        fn($r) => in_array($r['divisioneId'], array_merge(...array_map(fn($a) => array_map(fn($d) => (int)$d['id'], $a['divisioni']), $az ?: [[ 'divisioni' => []]])), true))), 'utenti' => $ut, 'adminGenerale' => $glob, 'funzioniDivisione' => ['facility' => count(FUNZIONI), 'strade' => count(FUNZIONI_STRADE)]]);

case 'acc_utente_salva':
    $me = richiedi_amministratore();
    $in = input();
    $glob = $me['ruolo_globale'] === 'admin';
    $mie = aziende_amministrate($me);
    $id = (int)($in['id'] ?? 0);
    $username = testo($in['username'] ?? '', 60, true, 'Nome utente');
    if (!preg_match('/^[A-Za-z0-9._@-]{3,60}$/', $username)) errore('Il nome utente può contenere lettere, numeri e . _ - @ (minimo 3 caratteri).');
    $nome = testo($in['nome'] ?? '', 120, false, 'Nome');
    $email = testo($in['email'] ?? '', 160, false, 'Email');
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) errore('Email non valida.');
    $soloApp = !empty($in['accessi']) && !array_filter((array)$in['accessi'], fn($x) => ($x['ruolo'] ?? '') !== '' && !in_array($x['ruolo'], ruoli_solo_app((int)($x['divisioneId'] ?? 0)), true)) && empty($in['adminGenerale']) && empty($in['adminAziende']);
    if (due_fattori_attivo() && $email === '' && !$soloApp) errore('Con l\'accesso a due fattori attivo l\'email è obbligatoria: il codice di accesso viene inviato lì (non serve solo per gli utenti che entrano dall\'app).');
    if ($email !== '') { $st = db()->prepare('SELECT username FROM utenti WHERE LOWER(email) = LOWER(?) AND id <> ?'); $st->execute([$email, (int)($in['id'] ?? 0)]);
        if ($x = $st->fetchColumn()) errore("L'email $email è già usata dall'utente $x: ogni utente deve avere la sua (lì arriva il codice di accesso)."); }
    $attivo = empty($in['attivo']) ? 0 : 1;
    $pass = (string)($in['password'] ?? '');
    $old = null;
    if ($id) {
        $st = db()->prepare('SELECT * FROM utenti WHERE id = ?'); $st->execute([$id]); $old = $st->fetch();
        if (!$old) errore('Utente non trovato.', 404);
        $st = db()->prepare('SELECT azienda_id FROM utenti_aziende WHERE utente_id = ? AND admin = 1'); $st->execute([$id]);
        if (!$glob && ($old['ruolo'] === 'admin' || array_diff(array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)), $mie))) errore('Questo utente lo può modificare solo l\'amministratore generale.', 403);
    }
    $ruoloG = $glob ? (!empty($in['adminGenerale']) ? 'admin' : 'utente') : ($old['ruolo'] ?? 'utente');
    if ($ruoloG !== 'admin') $ruoloG = 'utente';
    if ($id === (int)$me['id'] && $glob && ($ruoloG !== 'admin' || !$attivo)) errore('Non puoi togliere a te stesso il ruolo di amministratore generale o disattivarti.');
    // accessi: solo nelle divisioni delle aziende che chi salva amministra
    $divOk = [];
    foreach ($mie as $a) { $st = db()->prepare('SELECT id FROM divisioni WHERE azienda_id = ?'); $st->execute([$a]); foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $d) $divOk[(int)$d] = $a; }
    $nuovi = [];
    foreach ((array)($in['accessi'] ?? []) as $x) {
        $d = (int)($x['divisioneId'] ?? 0); $r = (string)($x['ruolo'] ?? '');
        if (!isset($divOk[$d]) || $r === '') continue;
        if (!isset(ruoli_div($d)[$r])) errore('Ruolo non valido per una delle divisioni.');
        $nuovi[] = [$d, $r, area_della_divisione($x['areaId'] ?? 0, (int)$d), empty($x['solaLettura']) ? 0 : 1];
    }
    $admAz = array_values(array_intersect(array_map('intval', (array)($in['adminAziende'] ?? [])), $mie));
    $pdo = db();
    $pdo->beginTransaction();
    if ($id) {
        $pdo->prepare('UPDATE utenti SET username = ?, nome = ?, email = ?, ruolo = ?, attivo = ? WHERE id = ?')->execute([$username, $nome, $email, $ruoloG, $attivo, $id]);
        if ($pass !== '') {
            controlla_password($pass);
            $pdo->prepare('UPDATE utenti SET password_hash = ?, cambio_password = 1 WHERE id = ?')->execute([password_hash($pass, PASSWORD_DEFAULT), $id]);
            $pdo->prepare('DELETE FROM dispositivi_fidati WHERE utente_id = ?')->execute([$id]);
        }
        if (!$attivo) $pdo->prepare('DELETE FROM dispositivi_fidati WHERE utente_id = ?')->execute([$id]);
        registra('utente_modifica', $username);
    } else {
        controlla_password($pass);
        $pdo->prepare('INSERT INTO utenti (username, nome, email, ruolo, attivo, password_hash, cambio_password) VALUES (?, ?, ?, ?, ?, ?, 1)')->execute([$username, $nome, $email, $ruoloG, $attivo, password_hash($pass, PASSWORD_DEFAULT)]);
        $id = (int)$pdo->lastInsertId();
        registra('utente_nuovo', $username);
    }
    if ($divOk) {
        $pdo->prepare('DELETE FROM utenti_accessi WHERE utente_id = ? AND divisione_id IN (' . implode(',', array_keys($divOk)) . ')')->execute([$id]);
        $ins = $pdo->prepare('INSERT INTO utenti_accessi (utente_id, divisione_id, ruolo, area_id, sola_lettura) VALUES (?, ?, ?, ?, ?)');
        foreach ($nuovi as $n) $ins->execute(array_merge([$id], $n));
        // aziende abilitate (compatibilità) e amministratori di azienda
        foreach ($mie as $a) {
            $ha = (bool)array_filter($nuovi, fn($n) => $divOk[$n[0]] === $a);
            $adm = $glob ? in_array($a, $admAz, true) : null;
            if ($adm === null) { $st = $pdo->prepare('SELECT admin FROM utenti_aziende WHERE utente_id = ? AND azienda_id = ?'); $st->execute([$id, $a]); $adm = (int)($st->fetchColumn() ?: 0) === 1; }
            if ($ha || $adm) $pdo->prepare('INSERT INTO utenti_aziende (utente_id, azienda_id, admin) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE admin = VALUES(admin)')->execute([$id, $a, $adm ? 1 : 0]);
            else $pdo->prepare('DELETE FROM utenti_aziende WHERE utente_id = ? AND azienda_id = ?')->execute([$id, $a]);
        }
    }
    $pdo->commit();
    json_out(['ok' => true, 'id' => $id]);

case 'acc_utente_elimina':
    $me = richiedi($ADMIN);
    $id = (int)(input()['id'] ?? 0);
    if ($id === (int)$me['id']) errore('Non puoi eliminare il tuo utente.');
    verifica_eliminabile('utenti', $id, 'l\'utente', 'disattivalo invece di eliminarlo');
    $st = db()->prepare('SELECT username FROM utenti WHERE id = ?'); $st->execute([$id]);
    $un = $st->fetchColumn() ?: '';
    db()->prepare('DELETE FROM utenti WHERE id = ?')->execute([$id]);
    registra('utente_elimina', $un);
    json_out(['ok' => true]);

case 'docaz_dati':
    // Amministrazione → Documentazione aziendale: organizzazione, sistema informativo, privacy (costruita dai dati e dal codice)
    $u = richiedi_amministratore(); $AZ = aziende_amministrate($u);
    $az = (int)($_GET['azienda'] ?? 0); if (!in_array($az, $AZ, true)) $az = $AZ[0] ?? 0;
    if (!$az) errore('Nessuna azienda da documentare.');
    $L = db()->query('SELECT id, nome FROM aziende ORDER BY id')->fetchAll();
    json_out(['aziende' => array_values(array_filter(array_map(fn($x) => ['id' => (int)$x['id'], 'nome' => $x['nome']], $L), fn($x) => in_array($x['id'], $AZ, true))), 'aziendaId' => $az, 'doc' => docaz_dati($az)]);

case 'docaz_testo_salva':
    // Documentazione aziendale: testo modificabile (politica, contesto, note delle procedure, registro dei trattamenti…); vuoto = testo proposto
    $u = richiedi_amministratore(); $in = input(); $az = (int)($in['azienda'] ?? 0);
    if (!in_array($az, aziende_amministrate($u), true)) errore('Azienda non amministrata.', 403);
    $k = (string)($in['chiave'] ?? ''); docaz_testo_salva($az, $k, (string)($in['testo'] ?? ''), $u['username']);
    registra('docaz_testo', nome_azienda($az) . ' · ' . $k);
    json_out(['ok' => true]);

case 'funzdiv_dati':
case 'funzdiv_salva':
    // Amministrazione → Funzioni delle divisioni: catalogo delle funzioni e quali sono accese in ogni divisione
    $u = richiedi_amministratore();
    $AZ = aziende_amministrate($u);
    if ($a === 'funzdiv_salva') {
        $in = input(); $d = acc_divisione($u, (int)($in['divisioneId'] ?? 0)); $f = (string)($in['funzione'] ?? ''); $on = !empty($in['attiva']) ? 1 : 0;
        $TUTTE = FUNZIONI + FUNZIONI_STRADE;
        if (!isset($TUTTE[$f]) || isset(FUNZ_SEZIONE[$f])) errore('Funzione non trovata.');
        if (!in_array($d['codice'], funz_native($f), true)) errore('Questa funzione è di un altro tipo di divisione: va prima adattata.');
        db()->prepare('INSERT INTO divisioni_funzioni (divisione_id, funzione, attiva, aggiornato, aggiornato_da) VALUES (?, ?, ?, UTC_TIMESTAMP(), ?) ON DUPLICATE KEY UPDATE attiva = VALUES(attiva), aggiornato = VALUES(aggiornato), aggiornato_da = VALUES(aggiornato_da)')
            ->execute([$d['id'], $f, $on, $u['username']]);
        registra('funzdiv_salva', ($on ? 'accesa: ' : 'spenta: ') . $TUTTE[$f][0] . ' (' . $d['nome'] . ' ' . nome_azienda((int)$d['azienda_id']) . ')');
    }
    $D = db()->query("SELECT d.id, d.codice, d.nome, d.azienda_id, a.nome az FROM divisioni d JOIN aziende a ON a.id = d.azienda_id WHERE d.attivo = 1 ORDER BY a.id, d.ordine, d.nome")->fetchAll();
    $D = array_values(array_filter($D, fn($x) => in_array((int)$x['azienda_id'], $AZ, true)));
    $ult = db()->query("SELECT ts, utente, dettaglio FROM registro WHERE azione = 'funzdiv_salva' ORDER BY id DESC LIMIT 10")->fetchAll();
    json_out(['divisioni' => array_map(fn($x) => ['id' => (int)$x['id'], 'codice' => $x['codice'], 'nome' => $x['nome'], 'azienda' => $x['az'], 'tipo' => TIPI_DIVISIONE[$x['codice']] ?? $x['codice']], $D),
        'catalogo' => funz_catalogo($D), 'ultimi' => $ult]);

case 'acc_permessi':
    // ruoli e permessi di una divisione
    $u = richiedi_amministratore();
    $d = acc_divisione($u, (int)($_GET['divisione'] ?? 0));
    $f = [];
    $spente = [];
    foreach (funzioni_div($d['codice']) as $k => [$nome, $tipo]) { if (funzione_spenta((int)$d['id'], $d['codice'], $k)) { $spente[] = $nome; continue; } $f[] = ['chiave' => $k, 'nome' => $nome, 'tipo' => $tipo, 'area' => funz_area($k)]; }
    $st = db()->prepare('SELECT ruolo, COUNT(*) n FROM utenti_accessi WHERE divisione_id = ? GROUP BY ruolo'); $st->execute([$d['id']]);
    $nUt = array_column($st->fetchAll(), 'n', 'ruolo');
    $ruoli = [];
    $SA = colonna_esiste('ruoli_div', 'solo_app') ? ruoli_solo_app((int)$d['id']) : [];
    foreach (ruoli_div((int)$d['id']) as $c => $n) $ruoli[] = ['codice' => $c, 'nome' => $n, 'utenti' => (int)($nUt[$c] ?? 0), 'soloApp' => in_array($c, $SA, true) ? 1 : 0];
    // ordine: aree e sezioni come in FUNZ_AREE, le azioni subito sotto la loro sezione
    $AO = array_keys(FUNZ_AREE); $pos = []; foreach (FUNZ_AREE as $L) foreach ($L as $i => $k) $pos[$k] = $i;
    foreach ($f as $i => &$x) { $sz = funz_sezione($x['chiave']); $x['_k'] = [array_search($x['area'], $AO, true) === false ? 99 : array_search($x['area'], $AO, true), $pos[$sz] ?? 99, $sz === $x['chiave'] ? 0 : 1, $i]; } unset($x);
    usort($f, fn($a, $b) => $a['_k'] <=> $b['_k']); foreach ($f as &$x) unset($x['_k']); unset($x);
    json_out(['divisione' => ['id' => (int)$d['id'], 'codice' => $d['codice'], 'nome' => $d['nome']], 'funzioni' => $f, 'spente' => $spente, 'aree' => array_keys(FUNZ_AREE), 'elencoRuoli' => $ruoli,
        'ruoli' => ruoli_div((int)$d['id']), 'permessi' => (object)permessi_div((int)$d['id'])]);

case 'acc_ruolo_salva':
    $u = richiedi_amministratore();
    $in = input();
    $d = acc_divisione($u, (int)($in['divisioneId'] ?? 0));
    $nome = testo($in['nome'] ?? '', 60, true, 'Nome del ruolo');
    $cod = (string)($in['codice'] ?? '');
    $R = ruoli_div((int)$d['id']);
    foreach ($R as $c => $n) if ($c !== $cod && mb_strtolower($n) === mb_strtolower($nome)) errore("Esiste già un ruolo chiamato \"$nome\" in questa divisione.");
    $soloApp = empty($in['soloApp']) ? 0 : 1;
    if ($cod !== '') {
        if (!isset($R[$cod])) errore('Ruolo non trovato.', 404);
        db()->prepare('UPDATE ruoli_div SET nome = ?, solo_app = ? WHERE divisione_id = ? AND codice = ?')->execute([$nome, $soloApp, $d['id'], $cod]);
    } else {
        $base = trim(substr(preg_replace('/[^a-z0-9]+/', '_', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $nome) ?: $nome)), 0, 16), '_') ?: 'ruolo';
        if ($base === 'admin') $base = 'admin_div';
        $cod = $base; $i = 2;
        while (isset($R[$cod])) $cod = substr($base, 0, 16) . $i++;
        db()->prepare('INSERT INTO ruoli_div (divisione_id, codice, nome, ordine, solo_app) VALUES (?, ?, ?, 90, ?)')->execute([$d['id'], $cod, $nome, $soloApp]);
        $ins = db()->prepare("INSERT IGNORE INTO permessi_div (divisione_id, ruolo, funzione, livello) VALUES (?, ?, ?, 'N')");
        foreach (array_keys(funzioni_div($d['codice'])) as $f) $ins->execute([$d['id'], $cod, $f]);   // un ruolo nuovo parte senza accessi
    }
    registra('ruolo_salva', "{$d['nome']}: $cod $nome");
    json_out(['ok' => true, 'codice' => $cod]);

case 'acc_ruolo_elimina':
    $u = richiedi_amministratore();
    $in = input();
    $d = acc_divisione($u, (int)($in['divisioneId'] ?? 0));
    $cod = (string)($in['codice'] ?? '');
    $st = db()->prepare('SELECT COUNT(*) FROM utenti_accessi WHERE divisione_id = ? AND ruolo = ?'); $st->execute([$d['id'], $cod]);
    if (($n = (int)$st->fetchColumn()) > 0) errore("Il ruolo è assegnato a $n " . ($n === 1 ? 'utente' : 'utenti') . ': cambia prima il loro ruolo.');
    db()->prepare('DELETE FROM permessi_div WHERE divisione_id = ? AND ruolo = ?')->execute([$d['id'], $cod]);
    db()->prepare('DELETE FROM ruoli_div WHERE divisione_id = ? AND codice = ?')->execute([$d['id'], $cod]);
    registra('ruolo_elimina', "{$d['nome']}: $cod");
    json_out(['ok' => true]);

case 'acc_permessi_salva':
    $u = richiedi_amministratore();
    $in = input();
    $d = acc_divisione($u, (int)($in['divisioneId'] ?? 0));
    $P = $in['permessi'] ?? null;
    if (!is_array($P)) errore('Dati non validi.');
    $R = ruoli_div((int)$d['id']);
    $pdo = db();
    $pdo->beginTransaction();
    $ins = $pdo->prepare('INSERT INTO permessi_div (divisione_id, ruolo, funzione, livello) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE livello = VALUES(livello)');
    foreach ($P as $r => $fs) {
        if (!isset($R[$r]) || !is_array($fs)) continue;
        foreach ($fs as $f => $l) {
            $FD = funzioni_div($d['codice']);
            if (!isset($FD[$f])) continue;
            if (!in_array($l, ['N', 'L', 'M'], true)) errore('Livello non valido.');
            if ($FD[$f][1] !== 'sezione' && $l === 'L') $l = 'N';   // azioni e funzioni dell'app: Sì/No
            $ins->execute([$d['id'], $r, $f, $l]);
        }
    }
    $pdo->commit();
    registra('permessi_salva', $d['nome']);
    json_out(['ok' => true]);

case 'acc_ruoli_copia':
    // copia ruoli e permessi da un'altra divisione dello stesso tipo (i ruoli con lo stesso codice vengono aggiornati)
    $u = richiedi_amministratore();
    $in = input();
    $a = acc_divisione($u, (int)($in['daId'] ?? 0)); $b = acc_divisione($u, (int)($in['aId'] ?? 0));
    if ($a['codice'] !== $b['codice']) errore('Si copiano ruoli e permessi solo tra divisioni dello stesso tipo.');
    $pdo = db(); $pdo->beginTransaction();
    $SA = ruoli_solo_app((int)$a['id']);
    foreach (ruoli_div((int)$a['id']) as $c => $n) $pdo->prepare('INSERT INTO ruoli_div (divisione_id, codice, nome, ordine, solo_app) VALUES (?, ?, ?, 90, ?) ON DUPLICATE KEY UPDATE nome = VALUES(nome), solo_app = VALUES(solo_app)')->execute([$b['id'], $c, $n, in_array($c, $SA, true) ? 1 : 0]);
    $ins = $pdo->prepare('INSERT INTO permessi_div (divisione_id, ruolo, funzione, livello) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE livello = VALUES(livello)');
    foreach (permessi_div((int)$a['id']) as $r => $fs) foreach ($fs as $f => $l) $ins->execute([$b['id'], $r, $f, $l]);
    $pdo->commit();
    registra('ruoli_copia', "{$a['nome']} -> {$b['nome']}");
    json_out(['ok' => true]);

case 'acc_azienda_salva':
    richiedi($ADMIN);
    $in = input();
    $nome = testo($in['nome'] ?? '', 100, true, 'Nome dell\'azienda');
    $id = (int)($in['id'] ?? 0);
    if ($id) db()->prepare('UPDATE aziende SET nome = ? WHERE id = ?')->execute([$nome, $id]);
    else {
        db()->prepare('INSERT INTO aziende (nome) VALUES (?)')->execute([$nome]);
        $id = (int)db()->lastInsertId();
        db()->prepare("INSERT INTO divisioni (azienda_id, codice, nome, ordine) VALUES (?, 'facility', 'Facility Management', 1)")->execute([$id]);
        prepara_divisione((int)db()->lastInsertId(), 'facility', utente_corrente()['username'] ?? '');
    }
    registra('azienda_salva', $nome);
    json_out(['ok' => true, 'id' => $id]);

case 'acc_divisione_salva':
    $u = richiedi($ADMIN);
    $in = input();
    $id = (int)($in['id'] ?? 0);
    $nome = testo($in['nome'] ?? '', 100, true, 'Nome della divisione');
    $att = empty($in['attivo']) ? 0 : 1;
    if ($id) db()->prepare('UPDATE divisioni SET nome = ?, attivo = ? WHERE id = ?')->execute([$nome, $att, $id]);
    else {
        $az = (int)($in['aziendaId'] ?? 0);
        $cod = (string)($in['codice'] ?? '');
        if (!isset(TIPI_DIVISIONE[$cod])) errore('Tipo di divisione non valido.');
        $st = db()->prepare('SELECT COUNT(*) FROM divisioni WHERE azienda_id = ? AND codice = ?'); $st->execute([$az, $cod]);
        if ($st->fetchColumn()) errore('L\'azienda ha già questa divisione.');
        db()->prepare('INSERT INTO divisioni (azienda_id, codice, nome, ordine, attivo) VALUES (?, ?, ?, 9, ?)')->execute([$az, $cod, $nome, $att]);
        $id = (int)db()->lastInsertId();
        prepara_divisione($id, $cod, $u['username']);   // ruoli, permessi e flusso: da un'altra divisione dello stesso tipo o quelli proposti
    }
    registra('divisione_salva', $nome);
    json_out(['ok' => true, 'id' => $id]);

case 'dip_doc_upload':
    // caricamento dal PC dei file del piano di importazione dei documenti del personale (codice temporaneo, a pezzi)
    $tok = (string)($_SERVER['HTTP_X_TOKEN'] ?? ''); if (!dip_doc_import_token_ok($tok)) errore('Codice non valido o scaduto.', 403);
    if ($metodo === 'GET') {   // file ancora da caricare
        json_out(['file' => array_map(fn($r) => [$r['k'], (int)$r['ricevuti']], db()->query('SELECT k, ricevuti FROM import_file WHERE caricato IS NULL ORDER BY k')->fetchAll())]); }
    $k = (string)($_SERVER['HTTP_X_FILE'] ?? ''); $off = (int)($_SERVER['HTTP_X_OFFSET'] ?? 0); $tot = (int)($_SERVER['HTTP_X_TOTALE'] ?? -1);
    $f = db()->prepare('SELECT f.*, d.azienda_id daz, d.divisione_id ddiv, d.genere FROM import_file f LEFT JOIN documenti d ON d.id = f.doc_id WHERE f.k = ?'); $f->execute([$k]); $f = $f->fetch();
    if (!$f || (!$f['doc_id'] && !$f['all_tipo'])) errore('File non previsto.', 404);
    if ($f['caricato']) json_out(['ok' => true, 'gia' => 1]);
    $dir = cartella_allegati() . '/_import'; if (!is_dir($dir)) @mkdir($dir, 0750, true); $tmp = "$dir/$k.part";
    if ($off === 0) @unlink($tmp); clearstatcache(); $have = is_file($tmp) ? filesize($tmp) : 0;
    if ($off !== $have) json_out(['ok' => false, 'ricevuti' => $have]);
    $in = fopen('php://input', 'rb'); $out = fopen($tmp, 'ab'); stream_copy_to_stream($in, $out); fclose($out); fclose($in); clearstatcache(); $have = filesize($tmp);
    db()->prepare('UPDATE import_file SET ricevuti = ? WHERE k = ?')->execute([$have, $k]);
    if ($tot >= 0 && $have >= $tot) {
        if ($have !== (int)$f['dimensione'] && (int)$f['dimensione'] > 0) { @unlink($tmp); db()->prepare('UPDATE import_file SET ricevuti = 0 WHERE k = ?')->execute([$k]); errore('Dimensione diversa da quella prevista: riprova.', 409); }
        $ad = cartella_allegati() . '/' . gmdate('Y'); if (!is_dir($ad)) @mkdir($ad, 0750, true); $file = gmdate('Y') . '/' . bin2hex(random_bytes(16)) . '.dat';
        if (!rename($tmp, cartella_allegati() . '/' . $file)) errore('Impossibile salvare il file.', 500);
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file(cartella_allegati() . '/' . $file) ?: 'application/octet-stream';
        // documenti del personale, documenti dei mezzi o file diretti della gestione documentale (manuali per modello)
        if ($f['all_tipo']) { $tipo = $f['all_tipo']; $ref = (int)$f['all_ref']; $az = (int)$f['azienda_id']; $div = mz_div($az) ?: null; $chi = 'importazione cartella mezzi'; }
        else { $tipo = $f['genere'] === 'mezzo' ? 'str_mezzodoc' : 'str_dipdoc'; $ref = (int)$f['doc_id']; $az = (int)$f['daz']; $div = $f['ddiv']; $chi = $f['genere'] === 'mezzo' ? 'importazione cartella mezzi' : 'importazione cartella personale'; }
        db()->prepare('INSERT INTO allegati (tipo, ref_id, nome, file, mime, dimensione, caricato_da, ordine, azienda_id, divisione_id, data_doc, scadenza, categoria_id) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?, ?, ?)')
            ->execute([$tipo, $ref, $f['nome'], $file, $mime, $have, $chi, $az, $div, $f['data_doc'], $f['scadenza'] ?? null, $f['categoria_id'] ?? null]);
        db()->prepare('UPDATE import_file SET caricato = UTC_TIMESTAMP(), allegato_id = ? WHERE k = ?')->execute([(int)db()->lastInsertId(), $k]);
        json_out(['ok' => true, 'fatto' => 1]); }
    json_out(['ok' => true, 'ricevuti' => $have]);

case 'prjc_sync':
    // agente del collegamento Project (senza sessione, codice dedicato): inventario, lotti di differenze, chiavi, fine del giro
    if (!prj_token_ok((string)($_SERVER['HTTP_X_TOKEN'] ?? '')) || !prj_ip_ok()) {
        $perche = prj_token_ok((string)($_SERVER['HTTP_X_TOKEN'] ?? '')) ? 'indirizzo non abilitato' : 'codice non valido';
        if (tabella_esiste('prj_sync_anomalie')) prj_anomalia('accesso_negato', "Collegamento rifiutato da " . ip_client() . ": $perche.", 'errore', ['chiave' => 'acc' . ip_client() . gmdate('YmdH')]);
        errore($perche === 'indirizzo non abilitato' ? 'Indirizzo non abilitato.' : 'Codice non valido.', 403); }
    @set_time_limit(300);
    $fase = (string)($_GET['fase'] ?? '');
    if ($fase === 'ordine') json_out(prj_ordine(mb_substr((string)($_GET['agente'] ?? ''), 0, 80)));
    if ($fase === 'chiavi') json_out(['chiavi' => prj_chiavi((string)($_GET['tabella'] ?? ''), (int)($_GET['da'] ?? 0), 50000)]);
    $raw = file_get_contents('php://input') ?: '';
    if (stripos((string)($_SERVER['HTTP_CONTENT_ENCODING'] ?? ''), 'gzip') !== false) { $raw = @gzdecode($raw); if ($raw === false) errore('Dati compressi non validi.'); }
    $in = json_decode($raw, true); if (!is_array($in)) errore('Richiesta non valida.');
    if ($fase === 'inventario') { if (!empty($in['cartella'])) db()->prepare("INSERT INTO impostazioni (chiave, valore) VALUES ('prj_cartella', ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)")->execute([mb_substr((string)$in['cartella'], 0, 255)]); json_out(prj_inventario($in)); }
    if ($fase === 'lotto') json_out(prj_lotto($in));
    if ($fase === 'fine') json_out(prj_fine($in));
    errore('Fase non valida.');

case 'prjc_stato':
    // collegamento Project: tabelle, righe, giri dell'agente (solo amministratore)
    richiedi(['admin']); try { prj_controlli(); } catch (Throwable $e) { error_log('[project] ' . $e->getMessage()); } try { org_avvisi(); } catch (Throwable $e) { error_log('[nomine] ' . $e->getMessage()); } json_out(prj_stato());

case 'prjc_tab_salva':
    $u = richiedi(['admin']); $in = input(); $t = prj_nome((string)($in['tabella'] ?? ''));
    $st = db()->prepare('UPDATE prj_sync_tab SET attiva = ?, chiave = ?, note = ? WHERE tabella = ?');
    $st->execute([empty($in['attiva']) ? 0 : 1, mb_substr(strtoupper(preg_replace('/[^A-Za-z0-9_,]/', '', (string)($in['chiave'] ?? ''))), 0, 200), mb_substr(trim((string)($in['note'] ?? '')), 0, 255), $t]);
    if (!$st->rowCount() && !db()->query('SELECT 1 FROM prj_sync_tab WHERE tabella = ' . db()->quote($t))->fetch()) errore('Tabella non trovata.', 404);
    registra('prj_tab_salva', $t); json_out(['ok' => true]);

case 'prjc_impostazioni':
    // orari dei giri (ora italiana), indirizzi abilitati per l'agente, giro subito
    $u = richiedi(['admin']); $in = input(); $set = fn($k, $v) => db()->prepare('INSERT INTO impostazioni (chiave, valore) VALUES (?, ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)')->execute([$k, $v]);
    if (array_key_exists('orari', $in)) { $O = []; foreach (preg_split('/[\s,;]+/', (string)$in['orari']) as $o) { if ($o === '') continue; if (!preg_match('/^([01]?\d|2[0-3])[:.]([0-5]\d)$/', $o, $m)) errore("Orario non valido: $o (es. 06:30)"); $O[] = sprintf('%02d:%02d', $m[1], $m[2]); }
        if (!$O) errore('Indica almeno un orario.'); sort($O); $set('prj_orari', implode(',', array_unique($O))); }
    if (array_key_exists('ip', $in)) { $I = array_values(array_filter(array_map('trim', preg_split('/[\s,;]+/', (string)$in['ip'])))); foreach ($I as $x) if (!filter_var($x, FILTER_VALIDATE_IP)) errore("Indirizzo non valido: $x"); $set('prj_ip', implode(',', $I)); }
    if (!empty($in['subito'])) { $t = gmdate('Y-m-d H:i:s'); $set('prj_richiesta', $t); $set('prj_richiesta_da', $u['username']); prj_anomalia('richiesta', 'Giro richiesto da ' . $u['username'] . '.', 'info', ['chiave' => 'req' . $t]); }
    if (array_key_exists('principale', $in)) $set('prj_principale', mb_substr(trim((string)$in['principale']), 0, 80));
    registra('prjc_impostazioni', json_encode(array_intersect_key($in, ['orari' => 1, 'ip' => 1, 'subito' => 1, 'principale' => 1])));
    json_out(['ok' => true]);

case 'prjc_corse':
    // importazioni dalla copia di Project nelle anagrafiche: archivi e ultime corse (prova e definitive)
    richiedi(['admin']);
    $C = array_map(fn($r) => ['id' => (int)$r['id'], 'archivio' => $r['archivio'], 'tipo' => $r['tipo'], 'creato' => $r['creato'], 'creatoDa' => $r['creato_da'], 'durata' => $r['durata'] === null ? null : (float)$r['durata'],
        'riepilogo' => json_decode($r['riepilogo'] ?? '{}', true) ?: (object)[], 'esito' => $r['esito'], 'messaggio' => $r['messaggio']], db()->query('SELECT * FROM prj_corse WHERE azienda_id = ' . AZ() . ' ORDER BY id DESC LIMIT 60')->fetchAll());
    json_out(['archivi' => array_map(fn($k, $v) => ['codice' => $k, 'nome' => $v[0], 'descrizione' => $v[1]], array_keys(PRJI_ARCHIVI), PRJI_ARCHIVI), 'corse' => $C, 'azioni' => PRJI_AZIONI]);

case 'prjc_corsa':
    $u = richiedi(['admin']); $in = input(); $def = !empty($in['definitiva']);
    $r = prji_corsa(AZ(), (string)($in['archivio'] ?? ''), $def, $u['username'] . ' (Project)');
    registra('prjc_corsa', ($def ? 'definitiva ' : 'prova ') . ($in['archivio'] ?? '') . ' ' . json_encode($r));
    json_out(['ok' => true] + $r);

case 'prjc_corsa_righe':
    richiedi(['admin']); $id = (int)($_GET['id'] ?? 0); $az = (string)($_GET['azione'] ?? ''); $q = trim((string)($_GET['q'] ?? '')); $pag = max(0, (int)($_GET['pag'] ?? 0));
    $w = 'corsa_id = ?'; $p = [$id]; if ($az !== '') { $w .= ' AND azione = ?'; $p[] = $az; } if ($q !== '') { $w .= ' AND (codice LIKE ? OR descrizione LIKE ? OR motivo LIKE ?)'; array_push($p, "%$q%", "%$q%", "%$q%"); }
    $st = db()->prepare("SELECT COUNT(*) FROM prj_corse_righe WHERE $w"); $st->execute($p); $n = (int)$st->fetchColumn();
    $st = db()->prepare("SELECT * FROM prj_corse_righe WHERE $w ORDER BY id LIMIT 200 OFFSET " . ($pag * 200)); $st->execute($p);
    json_out(['totale' => $n, 'righe' => array_map(fn($r) => ['oggetto' => $r['oggetto'], 'codice' => $r['codice'], 'descrizione' => $r['descrizione'], 'azione' => $r['azione'], 'dettaglio' => json_decode($r['dettaglio'] ?? 'null', true), 'motivo' => $r['motivo']], $st->fetchAll())]);

case 'tabelle_base':
    // tabelle di base di Project (sola lettura: si aggiornano dalle importazioni): centri di costo, piano dei conti, voci di spesa, pagamenti, aliquote IVA, banche
    $u = richiedi(); if ($u['ruolo'] !== 'admin' && !puo($u, 'str_anagrafiche') && !puo($u, 'anagrafiche')) errore('Non hai accesso alle tabelle.', 403);
    $T = ['centri_costo' => 'Centri di costo', 'pdc' => 'Piano dei conti', 'voci_spesa' => 'Voci di spesa', 'pagamenti' => 'Pagamenti', 'aliquote_iva' => 'Aliquote IVA', 'banche' => 'Banche dell\'azienda'];
    $t = (string)($_GET['tipo'] ?? 'centri_costo'); if (!isset($T[$t])) errore('Tabella non prevista.'); $az = AZ();
    $conta = []; foreach ($T as $k => $x) $conta[$k] = tabella_esiste($k) ? (int)db()->query("SELECT COUNT(*) FROM $k WHERE azienda_id = $az")->fetchColumn() : 0;
    $R = tabella_esiste($t) ? db()->query("SELECT * FROM $t WHERE azienda_id = $az ORDER BY codice")->fetchAll() : [];
    $cod = array_column($R, 'codice', 'id');
    $extra = $t === 'pdc' ? array_column(db()->query("SELECT id, codice FROM voci_spesa WHERE azienda_id = $az")->fetchAll(), 'codice', 'id') : ($t === 'banche' ? array_column(db()->query("SELECT id, codice FROM pdc WHERE azienda_id = $az")->fetchAll(), 'codice', 'id') : []);
    json_out(['tabelle' => $T, 'conteggi' => $conta, 'tipo' => $t, 'righe' => array_map(function ($r) use ($cod, $extra, $t) {
        $x = array_diff_key($r, array_flip(['id', 'azienda_id', 'aggiornato_da', 'padre_id', 'voce_spesa_id', 'pdc_id']));
        if (array_key_exists('padre_id', $r)) $x['padre'] = $r['padre_id'] ? ($cod[$r['padre_id']] ?? '') : '';
        if ($t === 'pdc') $x['voce_spesa'] = $r['voce_spesa_id'] ? ($extra[$r['voce_spesa_id']] ?? '') : '';
        if ($t === 'banche') $x['conto'] = $r['pdc_id'] ? ($extra[$r['pdc_id']] ?? '') : '';
        return $x; }, $R)]);

case 'prjc_registro':
    // registro archiviato dei giri (dettaglio per tabella) e delle anomalie, con filtri
    richiedi(['admin']); $dal = data_iso($_GET['dal'] ?? '', 'dal') ?? gmdate('Y-m-d', strtotime('-30 days')); $al = data_iso($_GET['al'] ?? '', 'al') ?? gmdate('Y-m-d');
    json_out(prj_registro($dal, $al, prj_nome((string)($_GET['tabella'] ?? '')), !empty($_GET['anomalie'])));

case 'prjc_anomalie_viste':
    $u = richiedi(['admin']); $ids = array_values(array_filter(array_map('intval', (array)(input()['ids'] ?? []))));
    if ($ids) db()->prepare('UPDATE prj_sync_anomalie SET vista_da = ?, vista_il = UTC_TIMESTAMP() WHERE vista_il IS NULL AND id IN (' . implode(',', $ids) . ')')->execute([$u['username']]);
    json_out(['ok' => true]);

case 'prjc_codice_nuovo':
    // nuovo codice dell'agente: quello di prima smette di funzionare (bisogna riscaricare il pacchetto)
    $u = richiedi(['admin']); prj_token_nuovo(); registra('prj_codice_nuovo', 'agente Project'); json_out(['ok' => true]);

case 'prjc_agente_scarica':
    $u = richiedi(['admin']); $f = prj_pacchetto(); registra('prj_agente_scarica', 'pacchetto agente Project');
    header('Content-Type: application/zip'); header('Content-Disposition: attachment; filename="IGSA_agente_Project.zip"'); header('Content-Length: ' . filesize($f)); readfile($f); @unlink($f); exit;

case 'prjc_dati':
    // copia di Project: righe di una tabella con ricerca (solo amministratore)
    richiedi(['admin']); $t = prj_nome((string)($_GET['tabella'] ?? '')); $q = trim((string)($_GET['q'] ?? '')); $pag = max(0, (int)($_GET['pag'] ?? 0)); $tutte = !empty($_GET['eliminati']);
    $w = 'tabella = ?' . ($tutte ? '' : ' AND eliminato IS NULL') . ($q !== '' ? ' AND (chiave LIKE ? OR dati LIKE ?)' : ''); $p = $q !== '' ? [$t, "%$q%", "%$q%"] : [$t];
    $st = db()->prepare("SELECT COUNT(*) FROM prj_rec WHERE $w"); $st->execute($p); $n = (int)$st->fetchColumn();
    $st = db()->prepare("SELECT chiave, dati, aggiornato, eliminato FROM prj_rec WHERE $w ORDER BY chiave LIMIT 100 OFFSET " . ($pag * 100)); $st->execute($p);
    json_out(['tabella' => $t, 'totale' => $n, 'righe' => array_map(fn($r) => ['chiave' => $r['chiave'], 'dati' => json_decode($r['dati'], true), 'aggiornato' => $r['aggiornato'], 'eliminato' => $r['eliminato'] ?? ''], $st->fetchAll())]);

case 'menu_cfg':
    // menu e nomi delle funzioni di tutte le aziende e divisioni (solo l'amministratore generale)
    $u = richiedi(['admin']);
    $D = array_map(fn($d) => ['id' => (int)$d['id'], 'aziendaId' => (int)$d['azienda_id'], 'azienda' => $d['az'], 'codice' => $d['codice'], 'nome' => $d['nome']],
        db()->query("SELECT d.id, d.azienda_id, d.codice, d.nome, a.nome az FROM divisioni d JOIN aziende a ON a.id = d.azienda_id WHERE d.codice IN ('facility', 'strade') ORDER BY a.id, d.id")->fetchAll());
    $R = []; foreach (db()->query('SELECT * FROM menu_cfg') as $m) $R[(int)$m['divisione_id']][$m['chiave']] = ['etichetta' => $m['etichetta'], 'padre' => $m['padre'], 'ordine' => $m['ordine'] === null ? null : (int)$m['ordine'], 'nascosta' => (int)$m['nascosta']];
    json_out(['divisioni' => $D, 'cfg' => (object)array_map(fn($x) => (object)$x, $R)]);

case 'menu_cfg_salva':
    // una divisione: le voci diverse dal menu di base (etichetta, menu in cui stanno o menu principale, ordine, nascosta)
    $u = richiedi(['admin']); $in = input(); $did = (int)($in['divisioneId'] ?? 0);
    $az = (int)db()->query("SELECT azienda_id FROM divisioni WHERE id = $did")->fetchColumn(); if (!$az) errore('Divisione non trovata.', 404);
    $pdo = db(); $pdo->beginTransaction(); $pdo->prepare('DELETE FROM menu_cfg WHERE divisione_id = ?')->execute([$did]);
    $ins = $pdo->prepare('INSERT INTO menu_cfg (azienda_id, divisione_id, chiave, etichetta, padre, ordine, nascosta, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)');
    foreach ((array)($in['voci'] ?? []) as $v) {
        $k = (string)($v['chiave'] ?? ''); if (!preg_match('/^[a-z0-9:#@_\-]{1,60}$/i', $k)) continue;
        $p = array_key_exists('padre', $v) && $v['padre'] !== null ? mb_substr((string)$v['padre'], 0, 60) : null;
        $ins->execute([$az, $did, $k, testo($v['etichetta'] ?? '', 120, false, 'Nome'), $p, isset($v['ordine']) && $v['ordine'] !== '' && $v['ordine'] !== null ? (int)$v['ordine'] : null, empty($v['nascosta']) ? 0 : 1, $u['username']]);
    }
    $pdo->commit(); registra('menu_cfg_salva', "divisione $did"); json_out(['ok' => true]);

case 'acc_aree':
    $u = richiedi_amministratore();
    $d = acc_divisione($u, (int)($_GET['divisione'] ?? 0));
    $st = db()->prepare("SELECT a.*, (SELECT COUNT(*) FROM utenti_accessi x WHERE x.area_id = a.id) n_ut,
        (SELECT COUNT(*) FROM v_cantieri_facility k WHERE k.area_id = a.id) + (SELECT COUNT(*) FROM v_cantieri_strade k WHERE k.area_id = a.id) n_cant,
        (SELECT COUNT(*) FROM movimenti_analitici m WHERE m.area_id = a.id) + (SELECT COUNT(*) FROM v_rda r WHERE r.area_id = a.id) n_altro FROM aree a WHERE a.divisione_id = ? ORDER BY a.nome");
    $st->execute([$d['id']]);
    json_out(['aree' => array_map(fn($a) => ['id' => (int)$a['id'], 'nome' => $a['nome'], 'attivo' => (int)$a['attivo'], 'utenti' => (int)$a['n_ut'], 'cantieri' => (int)$a['n_cant'], 'altro' => (int)$a['n_altro']], $st->fetchAll())]);

case 'acc_area_salva':
    $u = richiedi_amministratore();
    $in = input();
    $d = acc_divisione($u, (int)($in['divisioneId'] ?? 0));
    $id = (int)($in['id'] ?? 0);
    $nome = testo($in['nome'] ?? '', 100, true, "Nome dell'area");
    $st = db()->prepare('SELECT id FROM aree WHERE divisione_id = ? AND LOWER(nome) = LOWER(?) AND id <> ?'); $st->execute([$d['id'], $nome, $id]);
    if ($st->fetch()) errore("Esiste già un'area \"$nome\" in questa divisione.");
    if ($id) { area_della_divisione($id, (int)$d['id']); db()->prepare('UPDATE aree SET nome = ?, attivo = ? WHERE id = ?')->execute([$nome, empty($in['attivo']) ? 0 : 1, $id]); }
    else { db()->prepare('INSERT INTO aree (nome, divisione_id, attivo) VALUES (?, ?, 1)')->execute([$nome, $d['id']]); $id = (int)db()->lastInsertId(); }
    registra('area_salva', "{$d['nome']}: $nome");
    json_out(['ok' => true, 'id' => $id]);

case 'acc_area_elimina':
    $u = richiedi_amministratore();
    $in = input();
    $d = acc_divisione($u, (int)($in['divisioneId'] ?? 0));
    $id = area_della_divisione($in['id'] ?? 0, (int)$d['id']);
    if (!$id) errore('Area non trovata.', 404);
    $st = db()->prepare('SELECT (SELECT COUNT(*) FROM utenti_accessi WHERE area_id = ?) + (SELECT COUNT(*) FROM v_cantieri_facility WHERE area_id = ?) + (SELECT COUNT(*) FROM v_cantieri_strade WHERE area_id = ?)
        + (SELECT COUNT(*) FROM movimenti_analitici WHERE area_id = ?) + (SELECT COUNT(*) FROM v_rda WHERE area_id = ?)');
    $st->execute([$id, $id, $id, $id, $id]);
    if ((int)$st->fetchColumn()) errore("L'area è usata da utenti, cantieri, movimenti o richieste d'acquisto: rendila non attiva invece di eliminarla.");
    db()->prepare('DELETE FROM aree WHERE id = ?')->execute([$id]);
    registra('area_elimina', "{$d['nome']}: $id");
    json_out(['ok' => true]);

case 'acc_flusso':
    $u = richiedi_amministratore();
    $d = acc_divisione($u, (int)($_GET['divisione'] ?? 0));
    $tipo = preg_replace('/[^a-z_]/', '', (string)($_GET['tipo'] ?? 'acquisti'));
    $st = db()->prepare('SELECT passi, aggiornato, aggiornato_da FROM flussi WHERE divisione_id = ? AND tipo = ?'); $st->execute([$d['id'], $tipo]);
    $r = $st->fetch();
    $prop = $tipo === 'ferie' ? ferie_flusso_proposta((int)$d['id']) : (isset(FLUSSI_DOC[$tipo]) ? flusso_doc_proposta((int)$d['id'], $tipo) : FLUSSO_ACQUISTI_BASE);   // v213: flussi dei documenti (listini)
    json_out(['passi' => $r ? (json_decode($r['passi'], true) ?: []) : ($tipo === 'ferie' || isset(FLUSSI_DOC[$tipo]) ? $prop : []), 'aggiornato' => $r['aggiornato'] ?? '', 'aggiornatoDa' => $r['aggiornato_da'] ?? '', 'ruoli' => ruoli_div((int)$d['id']), 'proposta' => $prop]);

case 'acc_flusso_salva':
    $u = richiedi_amministratore();
    $in = input();
    $d = acc_divisione($u, (int)($in['divisioneId'] ?? 0));
    $tipo = preg_replace('/[^a-z_]/', '', (string)($in['tipo'] ?? 'acquisti'));
    $R = ruoli_div((int)$d['id']);
    $passi = [];
    foreach (array_values((array)($in['passi'] ?? [])) as $i => $p) {
        $n = 'Passo ' . ($i + 1);
        $ru = array_values(array_filter((array)($p['ruoli'] ?? []), fn($r) => isset($R[$r])));
        if (!$ru) errore("$n: indica almeno un ruolo.");
        $min = numero_o_null($p['sogliaMin'] ?? null, "$n: soglia minima", 999999999); $max = numero_o_null($p['sogliaMax'] ?? null, "$n: soglia massima", 999999999);
        if ($min !== null && $max !== null && $max < $min) errore("$n: la soglia massima è inferiore alla minima.");
        $passi[] = ['nome' => testo($p['nome'] ?? '', 100, true, "$n: nome"), 'tipo' => in_array($p['tipo'] ?? '', ['richiesta', 'verifica', 'preventivi', 'autorizzazione', 'altro'], true) ? $p['tipo'] : 'altro',
            'ruoli' => $ru, 'approvatori' => ($p['approvatori'] ?? '') === 'tutti' ? 'tutti' : 'uno', 'sogliaMin' => $min, 'sogliaMax' => $max,
            'saltabile' => empty($p['saltabile']) ? 0 : 1, 'seSalta' => in_array($p['seSalta'] ?? '', ['chiudi', 'prosegui'], true) ? $p['seSalta'] : '',
            'azioni' => array_values(array_intersect((array)($p['azioni'] ?? []), ['invia', 'approva', 'rifiuta', 'rimanda'])), 'note' => testo($p['note'] ?? '', 500, false, "$n: note")];
    }
    db()->prepare('INSERT INTO flussi (divisione_id, tipo, passi, aggiornato, aggiornato_da) VALUES (?, ?, ?, UTC_TIMESTAMP(), ?) ON DUPLICATE KEY UPDATE passi = VALUES(passi), aggiornato = VALUES(aggiornato), aggiornato_da = VALUES(aggiornato_da)')
        ->execute([$d['id'], $tipo, json_encode($passi, JSON_UNESCAPED_UNICODE), $u['username']]);
    registra('flusso_salva', "{$d['nome']} · $tipo");
    json_out(['ok' => true]);

/* ================= gestione documentale ================= */
case 'documenti':
    $u = richiedi_perm('documenti', 'L');
    json_out(documenti_elenco($u));

case 'doc_salva':
    // metadati (categoria, descrizione, data, scadenza) e collegamenti aggiuntivi di un documento visibile
    $u = richiedi_perm('documenti', 'M');
    $in = input();
    $E = documenti_elenco($u);
    $id = (int)($in['id'] ?? 0);
    if (!in_array($id, array_column($E['documenti'], 'id'), true)) errore('Documento non trovato.', 404);
    $cat = (int)($in['categoriaId'] ?? 0) ?: null;
    if ($cat && !in_array($cat, array_column($E['categorie'], 'id'), true)) errore('Categoria non valida.');
    $pdo = db();
    $pdo->beginTransaction();
    $pdo->prepare('UPDATE allegati SET categoria_id = ?, descrizione = ?, data_doc = ?, scadenza = ? WHERE id = ?')
        ->execute([$cat, testo($in['descrizione'] ?? '', 255, false, 'Descrizione'), data_iso($in['dataDoc'] ?? '', 'Data del documento'), data_iso($in['scadenza'] ?? '', 'Scadenza'), $id]);
    allegati_link_salva($id, $in['link'] ?? [], $E['oggetti']);
    $pdo->commit();
    registra('documento_salva', "documento $id");
    json_out(['ok' => true]);

case 'doc_elimina':
    $u = richiedi_perm('documenti', 'M');
    $st = db()->prepare("SELECT * FROM allegati WHERE id = ? AND tipo = 'documento' AND azienda_id = ?");
    $st->execute([(int)(input()['id'] ?? 0), AZ()]);
    $a = $st->fetch();
    if (!$a) errore('Si eliminano da qui solo i documenti caricati nella gestione documentale: gli altri si eliminano dalla loro scheda.');
    @unlink(cartella_allegati() . '/' . $a['file']);
    db()->prepare('DELETE FROM allegati WHERE id = ?')->execute([$a['id']]);
    registra('documento_elimina', $a['nome']);
    json_out(['ok' => true]);

case 'doc_categorie_salva':
    // albero dei tipi e delle categorie dei documenti della divisione (fino a tre livelli): nomi, ordine, attiva, «nell'app»; i figli hanno l'ambito della radice
    richiedi_perm('documenti', 'M');
    $in = input();
    $dvc = divisione_corrente(); $dcDiv = ($dvc['codice'] ?? '') === 'facility' ? null : (int)$dvc['id'];
    $tutte = []; foreach (doc_categorie_div() as $x) $tutte[(int)$x['id']] = $x;
    $conApp = colonna_esiste('doc_categorie', 'in_app');
    $pdo = db();
    $pdo->beginTransaction();
    $nomi = [];
    $scrivi = function (array $c, ?int $padre, string $amb, int $liv, int $ord, string $dove) use (&$scrivi, $tutte, $pdo, $dcDiv, $conApp): void {
        $nome = testo($c['nome'] ?? '', 120, false, 'Categoria'); if ($nome === '') return;
        $cid = (int)($c['id'] ?? 0); if ($cid && !isset($tutte[$cid])) return;
        if ($cid && $padre === null) $amb = $tutte[$cid]['ambito'] ?? 'archivio';   // le radici tengono il loro ambito (personale, mezzi, foto dei lavori, clienti, richieste)
        $inf = $amb === 'richiesta' && !empty($c['inFatturazione']) ? 1 : 0; $cc = $amb === 'cliente' && !empty($c['campiContratto']) ? 1 : 0;
        $app = $conApp && $dcDiv !== null && in_array($amb, ['archivio', 'personale', 'mezzi'], true) && !empty($c['inApp']) ? 1 : 0;   // solo Strade: l'app è degli operai stradali
        $att = empty($c['attivo']) ? 0 : 1;
        if ($cid) $pdo->prepare('UPDATE doc_categorie SET nome = ?, attivo = ?, ordine = ?, padre_id = ?, ambito = ?, in_fatturazione = ?, campi_contratto = ?' . ($conApp ? ', in_app = ' . $app : '') . ' WHERE id = ?')->execute([$nome, $att, $ord, $padre, $amb, $inf, $cc, $cid]);
        else {
            if (in_array($amb, ['personale', 'mezzi'], true) && $liv >= 3) errore("«{$nome}»: i nuovi tipi di documento del " . ($amb === 'personale' ? 'personale' : 'mezzi') . ' si creano con «+ Nuovo tipo», perché hanno anche campi, validità e rinnovo.');
            $pdo->prepare('INSERT INTO doc_categorie (nome, padre_id, ordine, attivo, divisione_id, ambito, in_fatturazione, campi_contratto' . ($conApp ? ', in_app' : '') . ') VALUES (?, ?, ?, ?, ?, ?, ?, ?' . ($conApp ? ", $app" : '') . ')')->execute([$nome, $padre, $ord, $att, $dcDiv, $amb, $inf, $cc]);
            $cid = (int)$pdo->lastInsertId();
        }
        $visti = [];
        foreach (array_values((array)($c['figli'] ?? [])) as $j => $f) {
            if ($liv >= 3) errore("«{$nome}» ha già tre livelli: categoria › sottocategoria › tipo.");
            $nf = mb_strtolower(trim((string)($f['nome'] ?? ''))); if ($nf === '') continue;
            if (isset($visti[$nf])) errore("«" . trim((string)$f['nome']) . "» è ripetuto in «{$nome}».");
            $visti[$nf] = 1; $scrivi($f, $cid, $amb, $liv + 1, ($j + 1) * 10, $nome);
        }
    };
    foreach (array_values((array)($in['categorie'] ?? [])) as $i => $c) {
        $n = mb_strtolower(trim((string)($c['nome'] ?? ''))); if ($n === '') continue;
        if (isset($nomi[$n])) errore('La categoria «' . trim((string)$c['nome']) . '» è ripetuta: i nomi devono essere diversi.');
        $nomi[$n] = 1; $scrivi($c, null, 'archivio', 1, ($i + 1) * 10, '');
    }
    $pdo->commit();
    registra('doc_categorie_salva', $dvc['nome'] ?? '');
    json_out(['ok' => true]);

/* ================= contratti ================= */
case 'contratti':
    richiedi_perm('contratti', 'L');
    $st = db()->prepare("SELECT c.*, k.ragione_sociale, (SELECT COUNT(*) FROM allegati a WHERE a.tipo LIKE 'contr\\_%' AND a.ref_id = c.id) AS n_allegati,
        (SELECT GROUP_CONCAT(CONCAT(p.numero, '/', p.revisione) ORDER BY p.numero SEPARATOR ', ') FROM v_preventivi p WHERE p.contratto_id = c.id) AS preventivi,
        (SELECT COUNT(DISTINCT cn.cantiere_id) FROM canoni cn WHERE cn.contratto_id = c.id) AS n_cant, cf.ragione_sociale AS cliente_fatt FROM v_contratti c JOIN clienti k ON k.id = c.cliente_id LEFT JOIN clienti cf ON cf.id = c.cliente_fatt_id WHERE c.azienda_id = ? ORDER BY c.anno DESC, c.numero DESC");
    $st->execute([AZ()]);
    json_out(['contratti' => array_map(fn($r) => ['id' => (int)$r['id'], 'anno' => (int)$r['anno'], 'numero' => (int)$r['numero'], 'protocollo' => $r['numero'] . '/' . $r['anno'],
        'data' => $r['data'], 'clienteId' => (int)$r['cliente_id'], 'cliente' => $r['ragione_sociale'], 'clienteFattId' => (int)($r['cliente_fatt_id'] ?? 0), 'clienteFatt' => $r['cliente_fatt'] ?? '', 'oggetto' => $r['oggetto'], 'decorrenza' => $r['decorrenza'] ?? '', 'scadenza' => $r['scadenza'] ?? '',
        'preavviso' => (int)$r['preavviso_gg'], 'valoreAnnuo' => $r['valore_annuo'] === null ? null : (float)$r['valore_annuo'], 'valoreTotale' => $r['valore_totale'] === null ? null : (float)$r['valore_totale'],
        'stato' => $r['stato'], 'preventivi' => $r['preventivi'] ?? '', 'nCantieri' => (int)$r['n_cant'], 'nAllegati' => (int)$r['n_allegati'], 'aggiornato' => $r['aggiornato'], 'aggiornatoDa' => $r['aggiornato_da']], $st->fetchAll())]);

case 'contratto':
    richiedi_perm('contratti', 'L');
    json_out(['contratto' => contratto_json(contratto_carica((int)($_GET['id'] ?? 0)))]);

case 'contratto_salva':
    $u = richiedi_perm('contratti', 'M');
    $in = input();
    $id = (int)($in['id'] ?? 0);
    $data = data_iso($in['data'] ?? '', 'data') ?? gmdate('Y-m-d');
    $cli = id_o_null('clienti', $in['clienteId'] ?? 0, 'Cliente');
    if (!$cli) errore('Scegli il cliente.');
    della_azienda('clienti', $cli, 'Cliente');
    $dec = data_iso($in['decorrenza'] ?? '', 'Decorrenza'); $sca = data_iso($in['scadenza'] ?? '', 'Scadenza');
    if ($dec && $sca && $sca < $dec) errore('La scadenza è precedente alla decorrenza.');
    $cliF = $id ? contratto_cliente_fatt($id) : null;   // pilotato dai cantieri del contratto
    if ($cliF === $cli) $cliF = null;
    $mp = numero_o_null($in['maggParziale'] ?? null, 'Maggiorazione rate non piene %', 100) ?? magg_parziale_azienda();
    $v = ['data' => $data, 'cliente_id' => $cli, 'cliente_fatt_id' => $cliF, 'magg_parziale' => $mp, 'oggetto' => testo($in['oggetto'] ?? '', 500, false, 'Oggetto'), 'decorrenza' => $dec, 'scadenza' => $sca,
        'preavviso_gg' => max(0, min(999, (int)($in['preavviso'] ?? 60))),
        'valore_annuo' => numero_o_null($in['valoreAnnuo'] ?? null, 'Valore annuo', 999999999), 'valore_totale' => numero_o_null($in['valoreTotale'] ?? null, 'Valore complessivo', 9999999999),
        'luogo' => testo($in['luogo'] ?? '', 100, false, 'Luogo'), 'appaltatore_nome' => testo($in['appaltatoreNome'] ?? '', 200, false, 'Ragione sociale appaltatore'),
        'appaltatore' => testo($in['appaltatore'] ?? '', 3000, false, 'Dati dell\'appaltatore'), 'committente' => testo($in['committente'] ?? '', 3000, false, 'Dati del committente'),
        'firmatario' => testo($in['firmatario'] ?? '', 150, false, 'Firmatario'), 'titolo' => testo($in['titolo'] ?? '', 200, false, 'Titolo'),
        'intestazione' => testo($in['intestazione'] ?? '', 5000, false, 'Intestazione'), 'sezioni' => json_encode(preventivo_sezioni_valide($in['sezioni'] ?? []), JSON_UNESCAPED_UNICODE),
        'clausole' => testo($in['clausole'] ?? '', 5000, false, 'Clausole'), 'allegati_doc' => json_encode(contratto_allegati_validi($in['allegatiDoc'] ?? []), JSON_UNESCAPED_UNICODE),
        'note' => testo($in['note'] ?? '', 5000, false, 'Note interne')];
    $pdo = db();
    $pdo->beginTransaction();
    $set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($v)));
    if ($id) {
        contratto_carica($id);
        $st = $pdo->prepare('UPDATE contratti SET versione = versione + 1 WHERE id = ? AND versione = ?');
        $st->execute([$id, (int)($in['versione'] ?? 0)]);
        if ($st->rowCount() === 0) errore('Il contratto è stato modificato da un altro utente: ricarica e riprova.', 409);
        gen_scrivi('contratto', $id, $v, $u['username']);
    } else {
        $id = contratto_nuovo($pdo, $u, $v, (int)($in['modelloId'] ?? 0) ?: null);
    }
    $pdo->commit();
    registra('contratto_salva', "contratto $id");
    json_out(['ok' => true, 'id' => $id]);

case 'contratto_stato':
    $u = richiedi_perm('contratti', 'M');
    $in = input();
    $c = contratto_carica((int)($in['id'] ?? 0));
    $nuovo = (string)($in['stato'] ?? '');
    if (!isset(STATI_CONTRATTO[$nuovo])) errore('Stato non valido.');
    $nota = testo($in['nota'] ?? '', 500, false, 'Nota');
    if ($nuovo === 'firmato' && (!$c['decorrenza'] || !$c['scadenza'])) errore('Indica decorrenza e scadenza (e salva) prima di segnare il contratto come firmato.');
    if (in_array($nuovo, ['disdetto', 'annullato'], true) && $nota === '') errore('Indica il motivo nella nota.');
    $ora = gmdate('Y-m-d H:i:s');
    $pdo = db();
    $pdo->beginTransaction();
    $pdo->prepare('UPDATE contratti SET versione = versione + 1 WHERE id = ?')->execute([(int)$c['id']]);
    gen_scrivi('contratto', (int)$c['id'], ['stato' => $nuovo, 'aggiornato' => $ora], $u['username']);
    $pdo->prepare('INSERT INTO contratti_stati (contratto_id, stato, nota, quando, utente) VALUES (?, ?, ?, ?, ?)')->execute([(int)$c['id'], $nuovo, $nota, $ora, $u['username']]);
    $pdo->commit();
    registra('contratto_stato', "contratto {$c['numero']}/{$c['anno']} -> $nuovo");
    json_out(['ok' => true]);

case 'contratto_elimina':
    $u = richiedi_perm('contratti', 'M');
    $c = contratto_carica((int)(input()['id'] ?? 0));
    if (in_array($c['stato'], ['firmato', 'scaduto', 'disdetto'], true)) errore('Il contratto è stato firmato: non si elimina, al massimo si annulla.');
    verifica_eliminabile('contratti', (int)$c['id'], 'il contratto', 'sposta o elimina prima i canoni e scollega i preventivi, oppure segnalo come annullato');
    foreach (['contr_stampa', 'contr_corredo', 'contr_pdf'] as $t) elimina_allegati($t, (int)$c['id']);
    db()->prepare('DELETE FROM md_teste WHERE id = (SELECT testa_id FROM contratti WHERE id = ?)')->execute([$c['id']]);
    registra('contratto_elimina', "{$c['numero']}/{$c['anno']}");
    json_out(['ok' => true]);

case 'contratti_unisci':
    // unisce più contratti in uno: canoni (con budget e assunzioni), preventivi, file e documenti passano al contratto scelto
    $u = richiedi_perm('contratti', 'M');
    $in = input();
    $dest = contratto_carica((int)($in['destinazione'] ?? 0));
    $da = [];
    foreach ((array)($in['ids'] ?? []) as $i) if ((int)$i && (int)$i !== (int)$dest['id']) $da[] = contratto_carica((int)$i);
    if (!$da) errore('Seleziona almeno due contratti.');
    foreach ($da as $c) {
        if ((int)$c['cliente_id'] !== (int)$dest['cliente_id']) errore("Il contratto {$c['numero']}/{$c['anno']} è di un altro cliente: si uniscono solo contratti dello stesso cliente.");
        if ((int)$c['cliente_fatt_id'] !== (int)$dest['cliente_fatt_id']) errore("Il contratto {$c['numero']}/{$c['anno']} ha un altro cliente di fatturazione: si uniscono solo contratti con lo stesso cliente di fatturazione.");
    }
    $pdo = db();
    $pdo->beginTransaction();
    contratti_unisci_dati($pdo, (int)$dest['id'], array_map(fn($c) => (int)$c['id'], $da), $u['username']);
    contratti_allinea_fatturazione([(int)$dest['id']]);
    $pdo->commit();
    registra('contratti_unisci', "{$dest['numero']}/{$dest['anno']} <- " . implode(', ', array_map(fn($c) => "{$c['numero']}/{$c['anno']}", $da)));
    json_out(['ok' => true, 'id' => (int)$dest['id']]);

case 'contratto_da_preventivo':
    // dal preventivo accettato nasce il contratto: cliente, oggetto e valori dal preventivo, testi dal modello in vigore
    $u = richiedi_perm('contratti', 'M');
    $p = preventivo_carica((int)(input()['preventivoId'] ?? 0));
    if ($p['stato'] !== 'accettato') errore('Si crea il contratto solo da un preventivo Accettato.');
    if ($p['contratto_id']) errore('Il preventivo è già collegato a un contratto.');
    if ($p['richiesta_id']) errore('Il preventivo è già evaso con una richiesta extra: scollegala prima.');
    $pdo = db();
    $pdo->beginTransaction();
    $id = contratto_nuovo($pdo, $u, ['data' => gmdate('Y-m-d'), 'cliente_id' => (int)$p['cliente_id'], 'oggetto' => (string)$p['oggetto'],
        'valore_annuo' => $p['valore_annuo'], 'valore_totale' => $p['valore_totale'] ?? $p['importo']], null, true);
    $pdo->prepare('UPDATE preventivi SET contratto_id = ? WHERE id = ?')->execute([$id, $p['id']]);
    $pdo->commit();
    registra('contratto_da_preventivo', "preventivo {$p['numero']}/{$p['revisione']} -> contratto $id");
    json_out(['ok' => true, 'id' => $id]);

case 'preventivo_richiesta':
    // evasione del preventivo accettato con una richiesta extra: crea (dai dati del preventivo), collega una esistente o scollega
    $u = richiedi_perm('preventivi', 'M');
    $in = input();
    $p = preventivo_carica((int)($in['id'] ?? 0));
    $az = (string)($in['azione'] ?? '');
    $pdo = db();
    if ($az === 'togli') {
        $pdo->prepare('UPDATE preventivi SET richiesta_id = NULL WHERE id = ?')->execute([$p['id']]);
        registra('preventivo_richiesta', "preventivo {$p['numero']}/{$p['revisione']}: scollegata la richiesta");
        json_out(['ok' => true]);
    }
    richiedi_perm('richieste', 'M');
    if ($p['stato'] !== 'accettato') errore('Si evade con una richiesta extra solo un preventivo Accettato.');
    if ($p['contratto_id']) errore('Il preventivo è già collegato a un contratto.');
    if ($p['richiesta_id']) errore('Il preventivo è già collegato a una richiesta extra.');
    $pdo->beginTransaction();
    if ($az === 'crea') {
        $anno = (int)gmdate('Y');
        $num = gen_numero(AZ(), 'richiesta', $anno);
        $imp = $p['valore_totale'] ?? $p['importo'];
        $qid = gen_scrivi('richiesta', 0, ['azienda_id' => AZ(), 'anno' => $anno, 'numero' => $num, 'data_richiesta' => gmdate('Y-m-d'), 'cliente_id' => $p['cliente_id'],
            'oggetto' => mb_substr('Preventivo ' . $p['numero'] . '/' . $p['revisione'] . ': ' . preg_replace('/\s+/', ' ', (string)$p['oggetto']), 0, 200), 'descrizione' => $p['oggetto'], 'categoria' => 'preventivo',
            'importo' => $imp, 'stato' => 'aperta'], $u['username']);
    } else {
        $q = richiesta_visibile($u, (int)($in['richiestaId'] ?? 0));
        $c = $pdo->prepare('SELECT COUNT(*) FROM v_preventivi WHERE richiesta_id = ? AND NOT (anno = ? AND numero = ?)'); $c->execute([$q['id'], $p['anno'], $p['numero']]);
        if ($c->fetchColumn() > 0) errore('Quella richiesta è già collegata a un altro preventivo.');
        $qid = (int)$q['id'];
    }
    $pdo->prepare('UPDATE preventivi SET richiesta_id = ? WHERE id = ?')->execute([$qid, $p['id']]);
    $pdo->prepare('INSERT INTO preventivi_stati (preventivo_id, stato, nota, quando, utente) VALUES (?, ?, ?, ?, ?)')
        ->execute([$p['id'], $p['stato'], 'Evaso con la richiesta extra ' . preventivo_richiesta_num($qid), gmdate('Y-m-d H:i:s'), $u['username']]);
    $pdo->commit();
    registra('preventivo_richiesta', "preventivo {$p['numero']}/{$p['revisione']} -> richiesta $qid");
    json_out(['ok' => true, 'richiestaId' => $qid, 'numero' => preventivo_richiesta_num($qid)]);

case 'contratto_collega':
    $u = richiedi_perm('contratti', 'M');
    $in = input();
    $c = contratto_carica((int)($in['id'] ?? 0));
    $p = preventivo_carica((int)($in['preventivoId'] ?? 0));
    if (!empty($in['togli'])) {
        if ((int)$p['contratto_id'] !== (int)$c['id']) errore('Il preventivo non è collegato a questo contratto.');
        db()->prepare('UPDATE preventivi SET contratto_id = NULL WHERE id = ?')->execute([$p['id']]);
    } else {
        if ($p['stato'] !== 'accettato') errore('Si collegano solo preventivi Accettati.');
        if ($p['contratto_id'] && (int)$p['contratto_id'] !== (int)$c['id']) errore('Il preventivo è già collegato a un altro contratto.');
        if ($p['richiesta_id']) errore('Il preventivo è già evaso con una richiesta extra.');
        db()->prepare('UPDATE preventivi SET contratto_id = ? WHERE id = ?')->execute([$c['id'], $p['id']]);
    }
    registra('contratto_collega', "contratto {$c['id']} " . (!empty($in['togli']) ? '-' : '+') . " preventivo {$p['numero']}/{$p['revisione']}");
    json_out(['ok' => true]);

case 'contratto_ordina':
    // ordine e posizione (dopo l'allegato A, B... oppure in coda) dei file da stampare
    richiedi_perm('contratti', 'M');
    $in = input();
    $c = contratto_carica((int)($in['id'] ?? 0));
    $st = db()->prepare("UPDATE allegati SET ordine = ?, gruppo = ? WHERE id = ? AND tipo = 'contr_stampa' AND ref_id = ?");
    foreach (array_values((array)($in['allegati'] ?? [])) as $i => $a)
        $st->execute([$i + 1, preg_replace('/[^A-Z]/', '', strtoupper((string)($a['gruppo'] ?? ''))) ?: '', (int)($a['id'] ?? 0), $c['id']]);
    json_out(['ok' => true]);

case 'contratto_word':
    richiedi_perm('contratti', 'L');
    $c = contratto_carica((int)($_GET['id'] ?? 0));
    $file = contratto_docx($c);
    $nome = 'Contratto_' . $c['numero'] . '-' . $c['anno'] . '_' . preg_replace('/[^A-Za-z0-9]+/', '_', mb_substr(nome_cliente((int)$c['cliente_id']), 0, 40)) . '.docx';
    header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    header('Content-Disposition: attachment; filename="' . $nome . '"');
    header('Content-Length: ' . filesize($file));
    readfile($file);
    @unlink($file);
    exit;

case 'modello_contratto':
    $u = richiedi_perm('contratti', 'L');
    modelli_contratto_init($u);
    $d = data_iso($_GET['data'] ?? '', 'data') ?? gmdate('Y-m-d');
    [$m, $ver] = modello_contratto_versione($d, (int)($_GET['id'] ?? 0));
    $st = db()->prepare('SELECT cm.id, cm.valido_dal, cm.nota, cm.aggiornato, cm.aggiornato_da, (SELECT COUNT(*) FROM v_contratti c WHERE c.modello_id = cm.id) n FROM contratti_modelli cm WHERE cm.azienda_id = ? ORDER BY cm.valido_dal DESC');
    $st->execute([AZ()]);
    json_out(['modello' => $m, 'versione' => $ver, 'versioni' => array_map(fn($r) => ['id' => (int)$r['id'], 'dal' => $r['valido_dal'], 'nota' => $r['nota'], 'aggiornato' => $r['aggiornato'], 'aggiornatoDa' => $r['aggiornato_da'], 'nContratti' => (int)$r['n']], $st->fetchAll())]);

case 'modello_contratto_salva':
    $u = richiedi_perm('contratti', 'M');
    $in = input();
    modelli_contratto_init($u);
    $vid = (int)($in['id'] ?? 0);
    $dal = data_iso($in['dal'] ?? '', 'Valido dal');
    if (!$dal) errore('Indica la data da cui vale questa versione del modello.');
    $m = ['titolo' => testo($in['titolo'] ?? '', 200, true, 'Titolo'), 'luogo' => testo($in['luogo'] ?? '', 100, false, 'Luogo'),
        'appaltatoreNome' => testo($in['appaltatoreNome'] ?? '', 200, false, 'Ragione sociale appaltatore'), 'firmatario' => testo($in['firmatario'] ?? '', 150, false, 'Firmatario'),
        'appaltatore' => testo($in['appaltatore'] ?? '', 3000, false, 'Dati dell\'appaltatore'), 'oggetto' => testo($in['oggetto'] ?? '', 500, false, 'Oggetto'),
        'intestazione' => testo($in['intestazione'] ?? '', 5000, false, 'Intestazione'), 'sezioni' => preventivo_sezioni_valide($in['sezioni'] ?? []),
        'clausole' => testo($in['clausole'] ?? '', 5000, false, 'Clausole'), 'allegati' => contratto_allegati_validi($in['allegati'] ?? [])];
    $c = db()->prepare('SELECT id FROM contratti_modelli WHERE azienda_id = ? AND valido_dal = ? AND id <> ?'); $c->execute([AZ(), $dal, $vid]);
    if ($c->fetchColumn()) errore('Esiste già una versione del modello valida dal ' . date('d/m/Y', strtotime($dal)) . ': scegli un\'altra data.');
    $js = json_encode($m, JSON_UNESCAPED_UNICODE); $nota = testo($in['nota'] ?? '', 200, false, 'Nota');
    if ($vid) db()->prepare('UPDATE contratti_modelli SET valido_dal = ?, nota = ?, modello = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ? AND azienda_id = ?')->execute([$dal, $nota, $js, $u['username'], $vid, AZ()]);
    else { db()->prepare('INSERT INTO contratti_modelli (azienda_id, valido_dal, nota, modello, creato, creato_da, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, UTC_TIMESTAMP(), ?, UTC_TIMESTAMP(), ?)')->execute([AZ(), $dal, $nota, $js, $u['username'], $u['username']]); $vid = (int)db()->lastInsertId(); }
    registra('modello_contratto', nome_azienda(AZ()) . ' · versione dal ' . $dal);
    json_out(['ok' => true, 'id' => $vid]);

case 'modello_contratto_elimina':
    richiedi_perm('contratti', 'M');
    $id = (int)(input()['id'] ?? 0);
    db()->prepare('UPDATE contratti SET modello_id = NULL WHERE modello_id = ? AND testa_id IN (SELECT id FROM md_teste WHERE azienda_id = ?)')->execute([$id, AZ()]);
    db()->prepare('DELETE FROM contratti_modelli WHERE id = ? AND azienda_id = ?')->execute([$id, AZ()]);
    json_out(['ok' => true]);

/* ================= segnalazioni ================= */
case 'segnalazioni':
    $u = richiedi_perm('segnalazioni', 'L');
    [$w, $p] = filtro_area($u, 'k');
    $st = db()->prepare("SELECT s.*, c.ragione_sociale, k.nome AS cantiere, d.nome AS destinazione, t.nome AS tipo, ut.nome AS resp_nome, ut.username AS resp_user,
        q.anno AS qanno, q.numero AS qnum,
        (SELECT COUNT(*) FROM allegati a WHERE a.tipo = 'segnalazione' AND a.ref_id = s.id) AS n_allegati,
        (SELECT COALESCE(SUM(" . sql_ore_cella() . "),0) FROM collegamenti_extra ce JOIN v_rapportini r ON r.id = ce.rapportino_id LEFT JOIN v_celle_manuali cm ON cm.cantiere_id = ce.cantiere_id AND cm.anno = ce.anno AND cm.mese = ce.mese AND cm.riga = ce.riga AND cm.giorno = ce.giorno
            WHERE r.segnalazione_id = s.id OR (s.richiesta_id IS NOT NULL AND r.richiesta_id = s.richiesta_id)) AS ore
        FROM v_segnalazioni s JOIN clienti c ON c.id = s.cliente_id LEFT JOIN v_cantieri_facility k ON k.id = s.cantiere_id LEFT JOIN destinazioni d ON d.id = s.destinazione_id
        LEFT JOIN tipi_segnalazione t ON t.id = s.tipo_id LEFT JOIN utenti ut ON ut.id = s.responsabile_id LEFT JOIN v_richieste_extra q ON q.id = s.richiesta_id
        WHERE s.azienda_id = ? AND (s.cantiere_id IS NULL OR $w) ORDER BY s.anno DESC, s.numero DESC");
    $st->execute(array_merge([AZ()], $p));
    $L = array_map('segnalazione_json', $st->fetchAll());
    json_out(['segnalazioni' => $L] + segnalazioni_tabelle());

case 'segnalazione':
    $u = richiedi_perm('segnalazioni', 'L');
    $s = segnalazione_visibile($u, (int)($_GET['id'] ?? 0));
    json_out(['segnalazione' => segnalazione_dettaglio($s)]);

case 'segnalazione_salva':
    $u = richiedi_perm('segnalazioni', 'M');
    $in = input();
    $id = (int)($in['id'] ?? 0);
    $cli = id_o_null('clienti', $in['clienteId'] ?? 0, 'Cliente');
    if (!$cli) errore('Scegli il cliente.');
    della_azienda('clienti', $cli, 'Cliente');
    $cant = id_o_null('cantieri', $in['cantiereId'] ?? 0, 'Cantiere');
    if ($cant) { della_azienda('cantieri', $cant, 'Cantiere'); cantiere_visibile($u, $cant); }
    $dest = id_o_null('destinazioni', $in['destinazioneId'] ?? 0, 'Destinazione');
    if ($cant && !$dest) { $x = db()->prepare('SELECT destinazione_id FROM v_cantieri_facility WHERE id = ?'); $x->execute([$cant]); $dest = $x->fetchColumn() ?: null; }
    $resp = (int)($in['responsabileId'] ?? 0) ?: null;
    if ($resp && !in_array($resp, array_column(segnalazioni_tabelle()['utenti'], 'id'), true)) errore('Responsabile non valido.');
    $dataS = trim((string)($in['data'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}(:\d{2})?)?$/', str_replace('T', ' ', $dataS))) $dataS = gmdate('Y-m-d H:i');
    $dataS = str_replace('T', ' ', $dataS);
    $prio = in_array($in['priorita'] ?? '', ['bassa', 'media', 'alta', 'urgente'], true) ? $in['priorita'] : 'media';
    $canale = array_key_exists($in['canale'] ?? '', CANALI_SEGNALAZIONE) ? $in['canale'] : '';
    $v = [$cli, $dest, $cant, id_o_null('tipi_segnalazione', $in['tipoId'] ?? 0, 'Tipo'), $prio, testo($in['oggetto'] ?? '', 200, true, 'Oggetto'),
        testo($in['descrizione'] ?? '', 20000, false, 'Descrizione'), data_iso($in['scadenza'] ?? '', 'Scadenza'), $resp, $dataS,
        testo($in['segnalatoDa'] ?? '', 150, false, 'Segnalato da'), $canale, empty($in['aCaricoCliente']) ? 0 : 1,
        testo($in['causa'] ?? '', 5000, false, 'Causa'), testo($in['azione'] ?? '', 5000, false, 'Azione correttiva'), testo($in['note'] ?? '', 5000, false, 'Note interne')];
    $pdo = db();
    $pdo->beginTransaction();
    $campi = array_combine(['cliente_id', 'destinazione_id', 'cantiere_id', 'tipo_id', 'priorita', 'oggetto', 'descrizione', 'scadenza', 'responsabile_id', 'data', 'segnalato_da', 'canale', 'a_carico_cliente', 'causa', 'azione', 'note'], $v);
    if ($id) {
        $s = segnalazione_visibile($u, $id);
        if (in_array($s['stato'], ['risolta', 'chiusa'], true) && trim($v[14]) === '') errore('La segnalazione è risolta: l\'azione correttiva non può restare vuota.');
        $st = $pdo->prepare('UPDATE segnalazioni SET versione = versione + 1 WHERE id = ? AND versione = ?');
        $st->execute([$id, (int)($in['versione'] ?? 0)]);
        if ($st->rowCount() === 0) errore('La segnalazione è stata modificata da un altro utente: ricarica e riprova.', 409);
        gen_scrivi('segnalazione', $id, $campi, $u['username']);
    } else {
        $id = gen_scrivi('segnalazione', 0, $campi + ['azienda_id' => AZ(), 'stato' => 'aperta'], $u['username']);
        $pdo->prepare("INSERT INTO segnalazioni_stati (segnalazione_id, stato, nota, quando, utente) VALUES (?, 'aperta', 'Segnalazione registrata', UTC_TIMESTAMP(), ?)")->execute([$id, $u['username']]);
    }
    $pdo->commit();
    registra('segnalazione_salva', "segnalazione $id: " . $v[5]);
    json_out(['ok' => true, 'id' => $id]);

case 'segnalazione_stato':
    $u = richiedi_perm('segnalazioni', 'M');
    $in = input();
    $s = segnalazione_visibile($u, (int)($in['id'] ?? 0));
    $nuovo = (string)($in['stato'] ?? '');
    if (!isset(STATI_SEGNALAZIONE[$nuovo])) errore('Stato non valido.');
    $nota = testo($in['nota'] ?? '', 500, false, 'Nota');
    if (in_array($nuovo, ['risolta', 'chiusa'], true) && trim((string)$s['azione']) === '') errore('Per segnare la segnalazione come ' . STATI_SEGNALAZIONE[$nuovo] . ' scrivi prima l\'azione correttiva (e salva).');
    if ($nuovo === 'annullata' && $nota === '') errore('Indica il motivo dell\'annullamento nella nota.');
    if ($nuovo === 'chiusa' && $s['stato'] !== 'risolta') errore('Si chiude una segnalazione già Risolta: segnala prima Risolta.');
    $pdo = db();
    $pdo->beginTransaction();
    $ora = gmdate('Y-m-d H:i:s');
    $risolta = in_array($nuovo, ['risolta', 'chiusa'], true) ? ($s['risolta_il'] ?: $ora) : null;
    $chiusa = $nuovo === 'chiusa' ? $ora : null;
    $pdo->prepare('UPDATE segnalazioni SET versione = versione + 1 WHERE id = ?')->execute([(int)$s['id']]);
    gen_scrivi('segnalazione', (int)$s['id'], ['stato' => $nuovo, 'risolta_il' => $risolta, 'chiusa_il' => $chiusa, 'aggiornato' => $ora], $u['username']);
    $pdo->prepare('INSERT INTO segnalazioni_stati (segnalazione_id, stato, nota, quando, utente) VALUES (?, ?, ?, ?, ?)')->execute([(int)$s['id'], $nuovo, $nota, $ora, $u['username']]);
    $pdo->commit();
    registra('segnalazione_stato', "segnalazione {$s['id']} -> $nuovo");
    json_out(['ok' => true]);

case 'segnalazione_elimina':
    $u = richiedi_perm('segnalazioni', 'M');
    $s = segnalazione_visibile($u, (int)(input()['id'] ?? 0));
    verifica_eliminabile('segnalazioni', (int)$s['id'], 'la segnalazione', 'scollega prima le ore dalla Rilevazione ore, oppure annulla la segnalazione');
    elimina_allegati('segnalazione', (int)$s['id']);
    db()->prepare('DELETE FROM md_teste WHERE id = (SELECT testa_id FROM segnalazioni WHERE id = ?)')->execute([$s['id']]);
    registra('segnalazione_elimina', segnalazione_numero($s) . ' ' . $s['oggetto']);
    json_out(['ok' => true]);

case 'segnalazione_richiesta':
    // segnalazione a carico del cliente: crea la richiesta extra collegata, dove si collegano le ore da fatturare
    $u = richiedi_perm('segnalazioni', 'M');
    richiedi_perm('richieste', 'M');
    $s = segnalazione_visibile($u, (int)(input()['id'] ?? 0));
    if ($s['richiesta_id']) errore('La segnalazione ha già una richiesta extra collegata.');
    $pdo = db();
    $pdo->beginTransaction();
    $anno = (int)gmdate('Y');
    $num = gen_numero(AZ(), 'richiesta', $anno);
    $qid = gen_scrivi('richiesta', 0, ['azienda_id' => AZ(), 'anno' => $anno, 'numero' => $num, 'data_richiesta' => gmdate('Y-m-d'), 'cliente_id' => $s['cliente_id'], 'destinazione_id' => $s['destinazione_id'],
        'cantiere_id' => $s['cantiere_id'], 'oggetto' => mb_substr('Segnalazione ' . segnalazione_numero($s) . ': ' . $s['oggetto'], 0, 200), 'descrizione' => $s['descrizione'], 'categoria' => 'consuntivo', 'stato' => 'aperta'], $u['username']);
    $pdo->prepare('UPDATE segnalazioni SET richiesta_id = ?, a_carico_cliente = 1, versione = versione + 1 WHERE id = ?')->execute([$qid, $s['id']]);   // dati propri: nella tabella della segnalazione
    $pdo->prepare('INSERT INTO segnalazioni_stati (segnalazione_id, stato, nota, quando, utente) VALUES (?, ?, ?, UTC_TIMESTAMP(), ?)')
        ->execute([$s['id'], $s['stato'], sprintf('Creata la richiesta extra %d/%03d (a carico del cliente)', $anno, $num), $u['username']]);
    $pdo->commit();
    registra('segnalazione_richiesta', segnalazione_numero($s) . " -> richiesta $anno/$num");
    json_out(['ok' => true, 'richiestaId' => $qid, 'numero' => sprintf('%d/%03d', $anno, $num)]);

case 'tipi_segnalazione_salva':
    richiedi_perm('segnalazioni', 'M');
    $in = input();
    $pdo = db();
    foreach ((array)($in['tipi'] ?? []) as $i => $t) {
        $nome = testo($t['nome'] ?? '', 80, false, 'Tipo');
        $tid = (int)($t['id'] ?? 0);
        if ($nome === '') continue;
        if ($tid) $pdo->prepare('UPDATE tipi_segnalazione SET nome = ?, attivo = ?, ordine = ? WHERE id = ?')->execute([$nome, empty($t['attivo']) ? 0 : 1, $i, $tid]);
        else $pdo->prepare('INSERT IGNORE INTO tipi_segnalazione (nome, ordine) VALUES (?, ?)')->execute([$nome, $i]);
    }
    json_out(['ok' => true] + segnalazioni_tabelle());

case 'preventivo_sposta_info':
    // aziende in cui si può spostare il preventivo e clienti dell'azienda scelta, con quello che corrisponde (stessa P.IVA o stesso nome)
    $u = richiedi_perm('preventivi', 'M');
    $in = input();
    $p = preventivo_carica((int)($in['id'] ?? 0));
    $az = array_values(array_filter(aziende_utente($u), fn($a) => (int)$a['id'] !== AZ()));
    $dest = (int)($in['aziendaId'] ?? 0);
    $cli = []; $sugg = 0;
    $o = db()->prepare('SELECT ragione_sociale, partita_iva FROM clienti WHERE id = ?'); $o->execute([$p['cliente_id']]); $o = $o->fetch() ?: ['ragione_sociale' => '', 'partita_iva' => ''];
    if ($dest) {
        if (!in_array($dest, array_map(fn($a) => (int)$a['id'], $az), true)) errore('Non sei abilitato su quell\'azienda.', 403);
        $norm = fn($x) => preg_replace('/[^a-z0-9]/', '', strtolower((string)$x));
        $st = db()->prepare('SELECT id, ragione_sociale, partita_iva, attivo FROM clienti WHERE azienda_id = ? ORDER BY ragione_sociale'); $st->execute([$dest]);
        $rows = $st->fetchAll();
        foreach ($rows as $r) {
            $cli[] = ['id' => (int)$r['id'], 'nome' => $r['ragione_sociale'] . ($r['partita_iva'] ? ' · P.IVA ' . $r['partita_iva'] : ''), 'attivo' => (int)$r['attivo']];
            if (!$sugg && trim($o['partita_iva']) !== '' && $norm($r['partita_iva']) === $norm($o['partita_iva'])) $sugg = (int)$r['id'];
        }
        if (!$sugg) foreach ($rows as $r) if ($norm($r['ragione_sociale']) === $norm($o['ragione_sociale'])) { $sugg = (int)$r['id']; break; }
    }
    $nr = db()->prepare('SELECT COUNT(*) FROM v_preventivi WHERE azienda_id = ? AND anno = ? AND numero = ?'); $nr->execute([AZ(), $p['anno'], $p['numero']]);
    json_out(['aziende' => array_map(fn($a) => ['id' => (int)$a['id'], 'nome' => $a['nome']], $az), 'clienti' => $cli, 'suggerito' => $sugg, 'clienteOrigine' => $o['ragione_sociale'], 'revisioni' => (int)$nr->fetchColumn()]);

case 'preventivo_sposta':
    // sposta il preventivo (tutte le revisioni dello stesso numero) in un'altra azienda: numero, testi, stati e allegati restano
    $u = richiedi_perm('preventivi', 'M');
    $in = input();
    $p = preventivo_carica((int)($in['id'] ?? 0));
    $dest = (int)($in['aziendaId'] ?? 0);
    if ($dest === AZ() || !in_array($dest, array_map(fn($a) => (int)$a['id'], aziende_utente($u)), true)) errore('Scegli un\'altra azienda su cui sei abilitato.');
    $pdo = db();
    $pdo->beginTransaction();
    $c = $pdo->prepare('SELECT COUNT(*) FROM v_preventivi WHERE azienda_id = ? AND anno = ? AND numero = ?'); $c->execute([$dest, $p['anno'], $p['numero']]);
    if ($c->fetchColumn() > 0) errore("Nell'azienda di destinazione esiste già un preventivo {$p['numero']}/{$p['anno']}: non si può spostare.");
    if (!empty($in['copiaCliente'])) {
        $o = $pdo->prepare('SELECT * FROM clienti WHERE id = ?'); $o->execute([$p['cliente_id']]); $o = $o->fetch();
        if (!$o) errore('Cliente di origine non trovato: scegline uno dell\'azienda di destinazione.');
        $pdo->prepare('INSERT INTO clienti (azienda_id, ragione_sociale, partita_iva, codice_fiscale, indirizzo, cap, citta, provincia, email, pec, telefono, codice_sdi, referente, note, attivo, aggiornato_da)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)')->execute([$dest, $o['ragione_sociale'], $o['partita_iva'], $o['codice_fiscale'], $o['indirizzo'], $o['cap'], $o['citta'], $o['provincia'],
            $o['email'], $o['pec'], $o['telefono'], $o['codice_sdi'], $o['referente'], $o['note'], $u['username']]);
        $cli = (int)$pdo->lastInsertId(); anag_div('clienti', $cli, 'facility', $dest);
    } else {
        $cli = (int)($in['clienteId'] ?? 0);
        $c = $pdo->prepare('SELECT COUNT(*) FROM clienti WHERE id = ? AND azienda_id = ?'); $c->execute([$cli, $dest]);
        if (!$cli || !$c->fetchColumn()) errore('Scegli il cliente nell\'azienda di destinazione (oppure copia l\'anagrafica del cliente).');
    }
    $ids = $pdo->prepare('SELECT id FROM v_preventivi WHERE azienda_id = ? AND anno = ? AND numero = ?'); $ids->execute([AZ(), $p['anno'], $p['numero']]);
    $ids = array_map('intval', $ids->fetchAll(PDO::FETCH_COLUMN));
    $daNome = nome_azienda(AZ()); $aNome = nome_azienda($dest);
    $in_ = implode(',', $ids);
    $pdo->exec("UPDATE preventivi SET modello_id = NULL, versione = versione + 1 WHERE id IN ($in_)");
    $pdo->prepare("UPDATE md_teste SET azienda_id = ?, tipo_id = ?, divisione_id = ?, cliente_id = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id IN (SELECT testa_id FROM preventivi WHERE id IN ($in_))")
        ->execute([$dest, gen_tipo($dest, 'preventivo'), divisione_di($dest, 'facility'), $cli, $u['username']]);
    $sl = $pdo->prepare('INSERT INTO preventivi_stati (preventivo_id, stato, nota, quando, utente) SELECT id, stato, ?, UTC_TIMESTAMP(), ? FROM v_preventivi WHERE id IN (' . $in_ . ')');
    $sl->execute(["Spostato da $daNome a $aNome", $u['username']]);
    registra('preventivo_sposta', "{$p['numero']}/{$p['anno']} da $daNome a $aNome");
    $pdo->commit();
    json_out(['ok' => true, 'azienda' => $aNome]);

case 'preventivo_revisione':
    // nuova revisione: stessa numerazione, revisione + 1; si copiano testi e allegati
    $u = richiedi_perm('preventivi', 'M');
    $p = preventivo_carica((int)(input()['id'] ?? 0));
    $pdo = db();
    $pdo->beginTransaction();
    $st = $pdo->prepare("SELECT COALESCE(MAX(h.revisione),0) + 1 r FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id WHERE t.genere = 'preventivo' AND h.azienda_id = ? AND h.anno = ? AND h.numero = ? FOR UPDATE");
    $st->execute([AZ(), $p['anno'], $p['numero']]);
    $rev = (int)$st->fetch()['r'];
    $nuovo = gen_scrivi('preventivo', 0, ['azienda_id' => AZ(), 'anno' => $p['anno'], 'numero' => $p['numero'], 'revisione' => $rev, 'data' => gmdate('Y-m-d'), 'cliente_id' => $p['cliente_id'], 'destinatario' => $p['destinatario'],
        'attenzione' => $p['attenzione'], 'luogo' => $p['luogo'], 'referente' => $p['referente'], 'oggetto' => (string)$p['oggetto'], 'sezioni' => $p['sezioni'], 'importo' => $p['importo'], 'note' => $p['note'], 'stato' => 'richiesto',
        'modello_id' => $p['modello_id'] ?? null], $u['username']);
    $pdo->prepare('UPDATE preventivi SET valore_annuo = ?, valore_totale = ? WHERE id = ?')->execute([$p['valore_annuo'] ?? null, $p['valore_totale'] ?? null, $nuovo]);
    $pdo->prepare("INSERT INTO preventivi_stati (preventivo_id, stato, nota, quando, utente) VALUES (?, 'richiesto', ?, UTC_TIMESTAMP(), ?)")->execute([$nuovo, "Revisione creata dalla {$p['numero']}/{$p['revisione']}", $u['username']]);
    // copia fisica degli allegati (ogni revisione ha i suoi file)
    $st = $pdo->prepare("SELECT * FROM allegati WHERE tipo IN ('prev_stampa','prev_corredo') AND ref_id = ? ORDER BY ordine, id");
    $st->execute([$p['id']]);
    foreach ($st->fetchAll() as $a) {
        $src = cartella_allegati() . '/' . $a['file'];
        if (!is_file($src)) continue;
        $file = gmdate('Y') . '/' . bin2hex(random_bytes(16)) . '.dat';
        @mkdir(cartella_allegati() . '/' . gmdate('Y'), 0750, true);
        if (!@copy($src, cartella_allegati() . '/' . $file)) continue;
        $pdo->prepare('INSERT INTO allegati (tipo, ref_id, nome, file, mime, dimensione, caricato_da, ordine, azienda_id, divisione_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute(array_merge([$a['tipo'], $nuovo, $a['nome'], $file, $a['mime'], $a['dimensione'], $u['username'], $a['ordine']], all_ctx($a['tipo'])));
    }
    $pdo->commit();
    registra('preventivo_revisione', "{$p['numero']}/$rev");
    json_out(['ok' => true, 'id' => $nuovo, 'protocollo' => "{$p['numero']}/$rev"]);

case 'preventivo_elimina':
    $u = richiedi_perm('preventivi', 'M');
    $p = preventivo_carica((int)(input()['id'] ?? 0));
    verifica_eliminabile('preventivi', (int)$p['id'], 'il preventivo', 'scollegalo prima, oppure segnalo come annullato');
    foreach (['prev_stampa', 'prev_corredo', 'prev_pdf'] as $t) elimina_allegati($t, (int)$p['id']);
    db()->prepare('DELETE FROM md_teste WHERE id = (SELECT testa_id FROM preventivi WHERE id = ?)')->execute([$p['id']]);
    registra('preventivo_elimina', "{$p['numero']}/{$p['revisione']}");
    json_out(['ok' => true]);

case 'preventivo_ordina':
    // ordine degli allegati da stampare in coda all'offerta
    richiedi_perm('preventivi', 'M');
    $in = input();
    $p = preventivo_carica((int)($in['id'] ?? 0));
    $up = db()->prepare("UPDATE allegati SET ordine = ? WHERE id = ? AND ref_id = ? AND tipo = 'prev_stampa'");
    foreach (array_values(is_array($in['allegati'] ?? null) ? $in['allegati'] : []) as $i => $aid) $up->execute([$i + 1, (int)$aid, $p['id']]);
    json_out(['ok' => true]);

case 'preventivo_word':
    richiedi_perm('preventivi', 'L');
    $p = preventivo_carica((int)($_GET['id'] ?? 0));
    $file = preventivo_docx($p);
    $nome = sprintf('Offerta_%d-%d_%s.docx', $p['numero'], $p['revisione'], preg_replace('/[^A-Za-z0-9]+/', '_', mb_substr((string)nome_cliente((int)$p['cliente_id']), 0, 40)));
    header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    header('Content-Length: ' . filesize($file));
    header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($nome));
    header('Cache-Control: private, no-store');
    readfile($file);
    @unlink($file);
    exit;

case 'modello_preventivo':
    // ?data=AAAA-MM-GG: versione in vigore a quella data (default oggi); ?id=N: una versione precisa. Restituisce anche l'elenco delle versioni.
    $u = richiedi_perm('preventivi', 'L');
    modelli_preventivo_init($u);
    $d = data_iso($_GET['data'] ?? '', 'data') ?? gmdate('Y-m-d');
    [$m, $ver] = modello_preventivo_versione($d, (int)($_GET['id'] ?? 0));
    $st = db()->prepare('SELECT pm.id, pm.valido_dal, pm.nota, pm.aggiornato, pm.aggiornato_da, (SELECT COUNT(*) FROM v_preventivi p WHERE p.modello_id = pm.id) n FROM preventivi_modelli pm WHERE pm.azienda_id = ? ORDER BY pm.valido_dal DESC');
    $st->execute([AZ()]);
    $vers = array_map(fn($r) => ['id' => (int)$r['id'], 'dal' => $r['valido_dal'], 'nota' => $r['nota'], 'aggiornato' => $r['aggiornato'], 'aggiornatoDa' => $r['aggiornato_da'], 'nPreventivi' => (int)$r['n']], $st->fetchAll());
    json_out(['modello' => $m, 'versione' => $ver, 'versioni' => $vers]);

case 'modello_preventivo_elimina':
    $u = richiedi_perm('preventivi', 'M');
    $id = (int)(input()['id'] ?? 0);
    $st = db()->prepare('SELECT valido_dal FROM preventivi_modelli WHERE id = ? AND azienda_id = ?'); $st->execute([$id, AZ()]);
    $dal = $st->fetchColumn();
    if (!$dal) errore('Versione non trovata.', 404);
    // i preventivi già fatti hanno i loro testi: perdono solo il riferimento alla versione
    db()->prepare('UPDATE preventivi SET modello_id = NULL WHERE modello_id = ?')->execute([$id]);
    db()->prepare('DELETE FROM preventivi_modelli WHERE id = ?')->execute([$id]);
    registra('modello_preventivo_elimina', 'versione dal ' . $dal);
    json_out(['ok' => true]);

case 'modello_preventivo_salva':
    $u = richiedi_perm('preventivi', 'M');
    $in = input();
    $vid = (int)($in['id'] ?? 0);
    $dal = data_iso($in['dal'] ?? '', 'Valido dal');
    if (!$dal) errore('Indica la data da cui vale questa versione del modello.');
    $nota = testo($in['nota'] ?? '', 200, false, 'Nota');
    $m = ['titolo' => testo($in['titolo'] ?? '', 120, true, 'Titolo'), 'luogo' => testo($in['luogo'] ?? '', 100, false, 'Luogo'), 'referente' => testo($in['referente'] ?? '', 150, false, 'Referente'),
        'oggetto' => testo($in['oggetto'] ?? '', 2000, false, 'Oggetto'), 'sezioni' => preventivo_sezioni_valide($in['sezioni'] ?? [])];
    modelli_preventivo_init($u);
    $c = db()->prepare('SELECT id FROM preventivi_modelli WHERE azienda_id = ? AND valido_dal = ? AND id <> ?'); $c->execute([AZ(), $dal, $vid]);
    if ($c->fetchColumn()) errore('Esiste già una versione del modello valida dal ' . date('d/m/Y', strtotime($dal)) . ': scegli un\'altra data.');
    $js = json_encode($m, JSON_UNESCAPED_UNICODE);
    if ($vid) {
        $st = db()->prepare('UPDATE preventivi_modelli SET valido_dal = ?, nota = ?, modello = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ? AND azienda_id = ?');
        $st->execute([$dal, $nota, $js, $u['username'], $vid, AZ()]);
    } else {
        db()->prepare('INSERT INTO preventivi_modelli (azienda_id, valido_dal, nota, modello, creato, creato_da, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, UTC_TIMESTAMP(), ?, UTC_TIMESTAMP(), ?)')
            ->execute([AZ(), $dal, $nota, $js, $u['username'], $u['username']]);
        $vid = (int)db()->lastInsertId();
    }
    registra('modello_preventivo', nome_azienda(AZ()) . ' · versione dal ' . $dal);
    json_out(['ok' => true, 'id' => $vid]);

/* ================= divisione Strade e autostrade: anagrafiche ================= */
case 'str_dati':
    $u = str_richiedi();
    $vA = puo($u, 'str_anagrafiche'); $vC = puo($u, 'str_contratti'); $vK = puo($u, 'str_cantieri') || puo($u, 'str_prestazioni'); $imp = puo($u, 'str_importi');   // chi compila le prestazioni vede i cantieri (della sua area)
    if (!$vA && !$vC && !$vK) errore('Non hai accesso alle anagrafiche della divisione.', 403);
    $az = AZ();
    $cont = [];
    if ($vA) foreach (db()->query("SELECT * FROM contatti WHERE tipo IN ('cliente','fornitore') ORDER BY ordine, id") as $c)
        $cont[$c['tipo']][(int)$c['ref_id']][] = ['nome' => $c['nome'], 'ruolo' => $c['ruolo'], 'email' => $c['email'], 'telefono' => $c['telefono'], 'scopi' => array_values(array_filter(explode(',', $c['scopi']))), 'note' => $c['note']];
    $st = db()->prepare("SELECT c.*, ((SELECT COUNT(*) FROM str_accordi_quadro x WHERE x.committente_id = c.id) + (SELECT COUNT(*) FROM str_attuativi x WHERE x.committente_id = c.id) + (SELECT COUNT(*) FROM str_odl x WHERE x.committente_id = c.id)) n_contr, (SELECT COUNT(*) FROM v_cantieri_strade x WHERE x.committente_id = c.id) n_cant,
        (SELECT COUNT(*) FROM v_cantieri_facility x WHERE x.cliente_id = c.id) n_fac, (SELECT GROUP_CONCAT(dd.codice) FROM clienti_divisioni xd JOIN divisioni dd ON dd.id = xd.divisione_id WHERE xd.cliente_id = c.id) divs
        , g.portale_age, g.siv_email, g.siv_richiesto FROM clienti c LEFT JOIN str_committenti_cfg g ON g.cliente_id = c.id WHERE c.azienda_id = ? AND " . cli_div_sql('c', 'strade') . " ORDER BY c.ragione_sociale");
    $st->execute([$az]); $AMMC = $vA ? amm_json($az, 'cliente_id') : []; $AMMF = $vA ? amm_json($az, 'fornitore_id') : [];
    $comm = array_map(fn($c) => ['id' => (int)$c['id'], 'nome' => $c['ragione_sociale'], 'attivo' => (int)$c['attivo'],
        'ancheFacility' => in_array('facility', explode(',', (string)$c['divs']), true), 'nFacility' => (int)$c['n_fac'], 'nContratti' => (int)$c['n_contr'], 'nCantieri' => (int)$c['n_cant'], 'versione' => (int)$c['versione'], 'portaleAge' => (int)($c['portale_age'] ?? 0), 'sivEmail' => (string)($c['siv_email'] ?? ''), 'sivRichiesto' => (int)(!empty($c['siv_richiesto']) || (string)($c['siv_email'] ?? '') !== '')]
        + ($vA ? ['partitaIva' => $c['partita_iva'], 'codiceFiscale' => $c['codice_fiscale'], 'indirizzo' => $c['indirizzo'], 'cap' => $c['cap'], 'citta' => $c['citta'], 'provincia' => $c['provincia'],
            'email' => $c['email'], 'pec' => $c['pec'], 'telefono' => $c['telefono'], 'codiceSdi' => $c['codice_sdi'], 'note' => $c['note'] ?? '', 'contatti' => $cont['cliente'][(int)$c['id']] ?? [], 'amm' => $AMMC[(int)$c['id']] ?? null] : []), $st->fetchAll());
    $forn = [];
    if ($vA) {
        $st = db()->prepare('SELECT f.*, (SELECT COUNT(*) FROM allegati a WHERE a.tipo = \'str_fornitore\' AND a.ref_id = f.id) n_all FROM fornitori f WHERE f.azienda_id = ? AND ' . in_div('fornitori', 'f') . ' ORDER BY f.ragione_sociale'); $st->execute([$az]);
        foreach ($st as $f) $forn[] = ['id' => (int)$f['id'], 'nome' => $f['ragione_sociale'], 'partitaIva' => $f['partita_iva'], 'codiceFiscale' => $f['codice_fiscale'], 'indirizzo' => $f['indirizzo'],
            'cap' => $f['cap'], 'citta' => $f['citta'], 'provincia' => $f['provincia'], 'email' => $f['email'], 'pec' => $f['pec'], 'telefono' => $f['telefono'], 'iban' => $f['iban'],
            'categorie' => $f['categorie'], 'note' => $f['note'] ?? '', 'attivo' => (int)$f['attivo'], 'nAllegati' => (int)$f['n_all'], 'contatti' => $cont['fornitore'][(int)$f['id']] ?? [], 'amm' => $AMMF[(int)$f['id']] ?? null];
    }
    // accordi quadro, attuativi e ODL (tre tabelle separate) con i cantieri collegati e i loro importi stimati
    $contr = [];
    if ($vC || $vK) foreach (STR_TABELLE as $tp => $tab) {
        $st = db()->prepare("SELECT x.*, (SELECT COUNT(*) FROM allegati a WHERE a.tipo = 'str_$tp' AND a.ref_id = x.id) n_all, (SELECT COUNT(*) FROM v_cantieri_strade k WHERE k.{$tp}_id = x.id) n_cant,
            (SELECT COALESCE(SUM(k.importo_stimato), 0) FROM v_cantieri_strade k WHERE k.{$tp}_id = x.id) stimato FROM $tab x WHERE x.azienda_id = ? ORDER BY x.data_inizio IS NULL, x.data_inizio, x.codice");
        $st->execute([$az]);
        foreach ($st as $x) $contr[] = ['id' => (int)$x['id'], 'tipo' => $tp, 'committenteId' => (int)$x['committente_id'], 'aqId' => (int)($x['aq_id'] ?? 0), 'attId' => (int)($x['att_id'] ?? 0), 'listinoId' => (int)($x['listino_id'] ?? 0),
            'codice' => $x['codice'], 'codiceCommittente' => $x['codice_committente'], 'descrizione' => $x['descrizione'], 'cig' => $x['cig'], 'cup' => $x['cup'],
            'dataStipula' => $x['data_stipula'] ?? '', 'dataInizio' => $x['data_inizio'] ?? '', 'dataScadenza' => $x['data_scadenza'] ?? '', 'stato' => $x['stato'], 'note' => $x['note'] ?? '',
            'nCantieri' => (int)$x['n_cant'], 'nAllegati' => (int)$x['n_all'], 'aggiornato' => $x['aggiornato'], 'aggiornatoDa' => $x['aggiornato_da']]
            + ($imp ? ['importo' => $x['importo'] === null ? null : (float)$x['importo'], 'stimato' => round((float)$x['stimato'], 2)] : []);
    }
    $cant = [];
    if ($vK) {
        [$w, $p] = solo_area($u, 'k');
        $st = db()->prepare("SELECT k.*, a.nome area, (SELECT COUNT(*) FROM allegati x WHERE x.tipo = 'str_cantiere' AND x.ref_id = k.id) n_all, sc.stati sto_stati, sc.codici sto_codici, sc.chiuso sto_chiuso
            FROM v_cantieri_strade k LEFT JOIN aree a ON a.id = k.area_id LEFT JOIN v_sto_cantieri sc ON sc.cantiere_id = k.id WHERE k.azienda_id = ? AND $w ORDER BY k.codice");
        $st->execute(array_merge([$az], $p));
        foreach ($st as $k) $cant[] = str_cantiere_json($k, $imp);
    }
    $altri = [];
    if (puo($u, 'str_anagrafiche', 'M')) { $st = db()->prepare("SELECT c.id, c.ragione_sociale FROM clienti c WHERE c.azienda_id = ? AND NOT " . cli_div_sql('c', 'strade') . " ORDER BY c.ragione_sociale"); $st->execute([$az]);
        $altri = array_map(fn($r) => ['id' => (int)$r['id'], 'nome' => $r['ragione_sociale']], $st->fetchAll()); }
    $listini = [];
    if ($vC || $vK) { $st = db()->prepare("SELECT l.id, l.codice, l.nome, l.ribasso, l.cliente_id committente_id, l.attivo, (SELECT COUNT(*) FROM listino_righe r WHERE r.listino_id = l.id) n FROM listini l WHERE l.azienda_id = ? AND l.divisione_id = " . (int)(divisione_corrente()['id'] ?? 0) . ' ORDER BY l.codice'); $st->execute([$az]);
        foreach ($st as $l) $listini[] = ['id' => (int)$l['id'], 'codice' => $l['codice'], 'nome' => $l['nome'], 'ribasso' => (float)$l['ribasso'], 'committenteId' => (int)($l['committente_id'] ?? 0), 'attivo' => (int)$l['attivo'], 'nVoci' => (int)$l['n']]; }
    json_out(['committenti' => $comm, 'fornitori' => $forn, 'contratti' => $contr, 'cantieri' => $cant, 'altriClienti' => $altri, 'listini' => $listini,
        'aree' => aree_divisione((int)(divisione_corrente()['id'] ?? 0)),
        'tipiLavorazione' => tabella_esiste('str_tipi_lavorazione') ? array_map(fn($t) => ['id' => (int)$t['id'], 'nome' => $t['nome'], 'attivo' => (int)$t['attivo']], db()->query('SELECT id, nome, attivo FROM str_tipi_lavorazione WHERE azienda_id = ' . AZ() . ' ORDER BY ordine, nome')->fetchAll()) : [],
        'areaUtente' => $u['ruolo'] === 'admin' || $u['area_id'] === null ? 0 : (int)$u['area_id'], 'livelli' => LIVELLI_STR, 'stati' => STATI_STR_CONTRATTO, 'scopi' => SCOPI_CONTATTO,
        'haFacility' => (bool)db()->query("SELECT 1 FROM divisioni WHERE azienda_id = $az AND codice = 'facility' AND attivo = 1")->fetchColumn(),
        'perm' => ['anagrafiche' => permesso($u, 'str_anagrafiche'), 'contratti' => permesso($u, 'str_contratti'), 'cantieri' => permesso($u, 'str_cantieri'), 'importi' => $imp]]);

case 'str_committente_salva':
    $u = str_richiedi('str_anagrafiche', 'M');
    $in = input();
    $id = (int)($in['id'] ?? 0);
    $campi = anagrafica_campi($in) + ['codice_sdi' => strtoupper(testo($in['codiceSdi'] ?? '', 10, false, 'Codice SDI'))];
    controlla_anagrafica('clienti', $campi, $id, 'cliente');
    $pdo = db();
    $pdo->beginTransaction();
    if ($id) {
        $k = str_committente($id);
        $fac = (int)$pdo->query('SELECT COUNT(*) FROM v_cantieri_facility WHERE cliente_id = ' . $id)->fetchColumn();
        anag_div('clienti', $id, 'strade', AZ()); anag_div('clienti', $id, 'facility', AZ(), !empty($in['ancheFacility']) || $fac);
        $sets = implode(', ', array_map(fn($c) => "$c = :$c", array_keys($campi)));
        $st = $pdo->prepare("UPDATE clienti SET $sets, versione = versione + 1, aggiornato = UTC_TIMESTAMP(), aggiornato_da = :u WHERE id = :id AND versione = :v");
        $st->execute($campi + ['u' => $u['username'], 'id' => $id, 'v' => (int)($in['versione'] ?? 0)]);
        if ($st->rowCount() === 0) errore('Il committente è stato modificato da un altro utente: ricarica e riprova.', 409);
    } else {
        $st = $pdo->prepare('SELECT id FROM clienti WHERE azienda_id = ? AND LOWER(ragione_sociale) = LOWER(?)'); $st->execute([AZ(), $campi['ragione_sociale']]);
        if ($st->fetch()) errore('Esiste già un cliente con questo nome: usa "Aggiungi da clienti esistenti".');
        $cols = implode(', ', array_keys($campi)); $vals = implode(', ', array_map(fn($c) => ":$c", array_keys($campi)));
        $pdo->prepare("INSERT INTO clienti ($cols, aggiornato, aggiornato_da, azienda_id) VALUES ($vals, UTC_TIMESTAMP(), :u, :az)")
            ->execute($campi + ['u' => $u['username'], 'az' => AZ()]);
        $id = (int)$pdo->lastInsertId(); anag_div('clienti', $id, 'strade', AZ()); if (!empty($in['ancheFacility'])) anag_div('clienti', $id, 'facility', AZ());
    }
    contatti_salva('cliente', $id, $in['contatti'] ?? []);
    if (array_key_exists('sivEmail', $in) || array_key_exists('portaleAge', $in) || array_key_exists('sivRichiesto', $in)) {   // portale Autostrade e richiesta SIV
        $sv = implode(', ', array_filter(array_map('trim', preg_split('/[,;\s]+/', (string)($in['sivEmail'] ?? '')))));
        foreach (array_filter(explode(', ', $sv)) as $e) if (!filter_var($e, FILTER_VALIDATE_EMAIL)) errore("Email per la richiesta SIV non valida: $e");
        $pdo->prepare('INSERT INTO str_committenti_cfg (cliente_id, portale_age, siv_richiesto, siv_email, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, UTC_TIMESTAMP(), ?) ON DUPLICATE KEY UPDATE portale_age = VALUES(portale_age), siv_richiesto = VALUES(siv_richiesto), siv_email = VALUES(siv_email), aggiornato = VALUES(aggiornato), aggiornato_da = VALUES(aggiornato_da)')
            ->execute([$id, empty($in['portaleAge']) ? 0 : 1, empty($in['sivRichiesto']) && $sv === '' ? 0 : 1, mb_substr($sv, 0, 300), $u['username']]); }
    $pdo->commit();
    registra('str_committente_salva', $campi['ragione_sociale']);
    json_out(['ok' => true, 'id' => $id]);

case 'str_committente_aggiungi':
    $u = str_richiedi('str_anagrafiche', 'M');
    $id = (int)(input()['clienteId'] ?? 0);
    della_azienda('clienti', $id, 'Cliente');
    anag_div('clienti', $id, 'strade', AZ()); db()->prepare('UPDATE clienti SET versione = versione + 1 WHERE id = ?')->execute([$id]);
    registra('str_committente_aggiungi', "cliente $id");
    json_out(['ok' => true, 'id' => $id]);

case 'str_committente_togli':
    $u = str_richiedi('str_anagrafiche', 'M');
    $k = str_committente((int)(input()['id'] ?? 0));
    $st = db()->prepare('SELECT (SELECT COUNT(*) FROM str_accordi_quadro WHERE committente_id = ?) + (SELECT COUNT(*) FROM str_attuativi WHERE committente_id = ?) + (SELECT COUNT(*) FROM str_odl WHERE committente_id = ?) + (SELECT COUNT(*) FROM v_cantieri_strade WHERE committente_id = ?)'); $st->execute(array_fill(0, 4, $k['id']));
    if ((int)$st->fetchColumn()) errore('Il committente ha accordi, attuativi, ODL o cantieri: eliminali prima, oppure segnalo come non attivo.');
    $div = array_values(array_diff(cli_div_codici((int)$k['id']), ['strade']));
    if ($div) {   // resta cliente delle altre divisioni (Facility Management)
        anag_div('clienti', (int)$k['id'], 'strade', AZ(), false); db()->prepare('UPDATE clienti SET versione = versione + 1 WHERE id = ?')->execute([$k['id']]);
        $esito = 'tolto';
    } else {
        try { db()->prepare("DELETE FROM contatti WHERE tipo = 'cliente' AND ref_id = ?")->execute([$k['id']]); db()->prepare('DELETE FROM clienti WHERE id = ?')->execute([$k['id']]); $esito = 'eliminato'; }
        catch (PDOException $e) { anag_div('clienti', (int)$k['id'], 'strade', AZ(), false); anag_div('clienti', (int)$k['id'], 'facility', AZ()); $esito = 'tolto'; }
    }
    registra('str_committente_togli', $k['ragione_sociale'] . " ($esito)");
    json_out(['ok' => true, 'esito' => $esito]);

case 'str_fornitore_salva':
    $u = richiedi_acq('M');
    $in = input();
    $id = (int)($in['id'] ?? 0);
    $campi = anagrafica_campi($in) + ['iban' => strtoupper(str_replace(' ', '', testo($in['iban'] ?? '', 40, false, 'IBAN'))), 'categorie' => testo($in['categorie'] ?? '', 255, false, 'Categorie')];
    unset($campi['codice_sdi']);
    controlla_anagrafica('fornitori', $campi, $id, 'fornitore');
    $TF = array_map('intval', db()->query('SELECT id FROM tipi_fornitore')->fetchAll(PDO::FETCH_COLUMN));
    $campi['tipi'] = implode(',', array_values(array_intersect($TF, array_map('intval', (array)($in['tipi'] ?? [])))));
    $pdo = db();
    $pdo->beginTransaction();
    $st = $pdo->prepare('SELECT id FROM fornitori WHERE azienda_id = ? AND LOWER(ragione_sociale) = LOWER(?) AND id <> ?'); $st->execute([AZ(), $campi['ragione_sociale'], $id]);
    if ($st->fetch()) errore('Esiste già un fornitore con questo nome.');
    if ($id) {
        della_azienda('fornitori', $id, 'Fornitore');
        $sets = implode(', ', array_map(fn($c) => "$c = :$c", array_keys($campi)));
        $pdo->prepare("UPDATE fornitori SET $sets, aggiornato = UTC_TIMESTAMP(), aggiornato_da = :u WHERE id = :id")->execute($campi + ['u' => $u['username'], 'id' => $id]);
    } else {
        $cols = implode(', ', array_keys($campi)); $vals = implode(', ', array_map(fn($c) => ":$c", array_keys($campi)));
        $pdo->prepare("INSERT INTO fornitori ($cols, aggiornato, aggiornato_da, azienda_id) VALUES ($vals, UTC_TIMESTAMP(), :u, :az)")->execute($campi + ['u' => $u['username'], 'az' => AZ()]);
        $id = (int)$pdo->lastInsertId();
    }
    if (isset($in['divisioni']) || empty($in['id'])) anag_div_salva('fornitori', $id, $in['divisioni'] ?? [], AZ());
    contatti_salva('fornitore', $id, $in['contatti'] ?? []);
    $pdo->commit();
    registra('str_fornitore_salva', $campi['ragione_sociale']);
    json_out(['ok' => true, 'id' => $id]);

case 'str_fornitore_elimina':
    $u = richiedi_acq('M');
    $id = (int)(input()['id'] ?? 0);
    della_azienda('fornitori', $id, 'Fornitore');
    verifica_eliminabile('fornitori', $id, 'il fornitore');
    elimina_allegati('str_fornitore', $id);
    db()->prepare("DELETE FROM contatti WHERE tipo = 'fornitore' AND ref_id = ?")->execute([$id]);
    db()->prepare('DELETE FROM fornitori WHERE id = ?')->execute([$id]);
    registra('str_fornitore_elimina', "fornitore $id");
    json_out(['ok' => true]);

case 'str_contratto_salva':
    // accordo quadro, attuativo o ODL: ognuno nella sua tabella, senza livello superiore
    $u = str_richiedi('str_contratti', 'M');
    $in = input();
    $id = (int)($in['id'] ?? 0);
    $k = str_committente((int)($in['committenteId'] ?? 0));
    $tipo = (string)($in['tipo'] ?? '');
    if (!isset(STR_TABELLE[$tipo])) errore('Tipo non valido.');
    $tab = STR_TABELLE[$tipo];
    $campi = ['codice' => testo($in['codice'] ?? '', 60, true, 'Codice'), 'codice_committente' => testo($in['codiceCommittente'] ?? '', 80, false, 'Codice del committente'),
        'descrizione' => testo($in['descrizione'] ?? '', 255, true, 'Descrizione'), 'cig' => strtoupper(testo($in['cig'] ?? '', 20, false, 'CIG')), 'cup' => strtoupper(testo($in['cup'] ?? '', 20, false, 'CUP')),
        'data_stipula' => data_iso($in['dataStipula'] ?? '', 'data di stipula'), 'data_inizio' => data_iso($in['dataInizio'] ?? '', 'data di inizio'), 'data_scadenza' => data_iso($in['dataScadenza'] ?? '', 'scadenza'),
        'stato' => array_key_exists($in['stato'] ?? '', STATI_STR_CONTRATTO) ? $in['stato'] : 'attivo', 'note' => testo($in['note'] ?? '', 4000, false, 'Note'),
        'committente_id' => (int)$k['id']];
    if ($campi['data_inizio'] && $campi['data_scadenza'] && $campi['data_scadenza'] < $campi['data_inizio']) errore('La scadenza è prima della data di inizio.');
    if (puo($u, 'str_importi', 'M')) $campi['importo'] = numero_o_null($in['importo'] ?? null, 'Importo', 9999999999);
    // l'attuativo richiama l'accordo quadro, l'ODL l'attuativo (dello stesso committente)
    $sup = ['att' => ['aq', 'aq_id', 'aqId'], 'odl' => ['att', 'att_id', 'attId']][$tipo] ?? null;
    if ($sup) { $pid = (int)($in[$sup[2]] ?? 0) ?: null;
        if ($pid) { $s2 = db()->prepare('SELECT committente_id FROM ' . STR_TABELLE[$sup[0]] . ' WHERE id = ? AND azienda_id = ?'); $s2->execute([$pid, AZ()]);
            if ((int)$s2->fetchColumn() !== (int)$k['id']) errore(LIVELLI_STR[$sup[0]] . ' non valido per questo committente.'); }
        $campi[$sup[1]] = $pid; }
    $lis = (int)($in['listinoId'] ?? 0) ?: null;
    if ($lis) listino_mio($lis);
    $campi['listino_id'] = $lis;
    $st = db()->prepare("SELECT id FROM $tab WHERE azienda_id = ? AND committente_id = ? AND LOWER(codice) = LOWER(?) AND id <> ?");
    $st->execute([AZ(), $k['id'], $campi['codice'], $id]);
    if ($st->fetch()) errore('Esiste già ' . LIVELLI_STR[$tipo] . ' con questo codice per il committente.');
    if ($id) {
        $st = db()->prepare("SELECT * FROM $tab WHERE id = ? AND azienda_id = ?"); $st->execute([$id, AZ()]); $old = $st->fetch();
        if (!$old) errore('Non trovato in questa azienda.', 404);
        $nk = (int)db()->query("SELECT COUNT(*) FROM v_cantieri_strade WHERE {$tipo}_id = $id")->fetchColumn();
        if ($nk && (int)$old['committente_id'] !== (int)$k['id']) errore('Ha già cantieri collegati: non puoi cambiare il committente.');
        $sets = implode(', ', array_map(fn($c) => "$c = :$c", array_keys($campi)));
        db()->prepare("UPDATE $tab SET $sets, aggiornato = UTC_TIMESTAMP(), aggiornato_da = :u WHERE id = :id")->execute($campi + ['u' => $u['username'], 'id' => $id]);
    } else {
        $cols = implode(', ', array_keys($campi)); $vals = implode(', ', array_map(fn($c) => ":$c", array_keys($campi)));
        db()->prepare("INSERT INTO $tab ($cols, aggiornato, aggiornato_da, azienda_id) VALUES ($vals, UTC_TIMESTAMP(), :u, :az)")->execute($campi + ['u' => $u['username'], 'az' => AZ()]);
        $id = (int)db()->lastInsertId();
    }
    registra('str_contratto_salva', LIVELLI_STR[$tipo] . ' ' . $campi['codice']);
    json_out(['ok' => true, 'id' => $id, 'tipo' => $tipo]);

case 'str_contratto_elimina':
    $u = str_richiedi('str_contratti', 'M');
    $in = input(); $id = (int)($in['id'] ?? 0); $tipo = (string)($in['tipo'] ?? '');
    if (!isset(STR_TABELLE[$tipo])) errore('Tipo non valido.');
    della_azienda(STR_TABELLE[$tipo], $id, LIVELLI_STR[$tipo]);
    verifica_eliminabile(STR_TABELLE[$tipo], $id, 'l\'elemento', 'elimina o sposta prima ciò che è collegato');
    elimina_allegati('str_' . $tipo, $id);
    db()->prepare('DELETE FROM ' . STR_TABELLE[$tipo] . ' WHERE id = ?')->execute([$id]);
    registra('str_contratto_elimina', LIVELLI_STR[$tipo] . " id $id");
    json_out(['ok' => true]);

case 'str_cantiere_salva':
    $u = str_richiedi('str_cantieri', 'M');
    $in = input();
    $id = (int)($in['id'] ?? 0);
    $k = str_committente((int)($in['committenteId'] ?? 0));
    $old = $id ? str_cantiere_visibile($u, $id) : null;
    $liv = [];   // accordo quadro, attuativo e ODL del committente del cantiere; dall'ODL si risale all'attuativo e da questo all'accordo quadro
    foreach (['odl', 'att', 'aq'] as $tp) {
        $tab = STR_TABELLE[$tp];
        $liv[$tp] = $liv[$tp] ?? ((int)($in[$tp . 'Id'] ?? 0) ?: null);
        if (!$liv[$tp]) continue;
        $st = db()->prepare("SELECT * FROM $tab WHERE id = ? AND azienda_id = ?"); $st->execute([$liv[$tp], AZ()]); $x = $st->fetch();
        if (!$x || (int)$x['committente_id'] !== (int)$k['id']) errore(LIVELLI_STR[$tp] . ' non valido per questo committente.');
        $sopra = ['odl' => ['att', 'att_id'], 'att' => ['aq', 'aq_id']][$tp] ?? null;
        if ($sopra && $x[$sopra[1]]) {
            $chiesto = (int)($in[$sopra[0] . 'Id'] ?? 0);
            if ($chiesto && $chiesto !== (int)$x[$sopra[1]]) errore(LIVELLI_STR[$tp] . ' ' . $x['codice'] . ' appartiene a un altro ' . mb_strtolower(LIVELLI_STR[$sopra[0]]) . ': correggi la scelta.');
            $liv[$sopra[0]] = (int)$x[$sopra[1]];
        }
    }
    $area = area_della_divisione($in['areaId'] ?? 0, (int)(divisione_corrente()['id'] ?? 0));
    if ($u['ruolo'] !== 'admin' && $u['area_id'] !== null) $area = (int)$u['area_id'];   // chi ha un gruppo lavora solo nel suo
    $coord = fn($v, $n, $max) => ($v === null || $v === '') ? null : (is_numeric($v) && abs((float)$v) <= $max ? round((float)$v, 7) : errore("$n non valida."));
    $campi = ['codice' => testo($in['codice'] ?? '', 40, true, 'Codice'), 'codice_project' => testo($in['codiceProject'] ?? '', 40, false, 'Codice Project') ?: null,
        'codice_committente' => testo($in['codiceCommittente'] ?? '', 80, false, 'Codice del committente'), 'descrizione' => testo($in['descrizione'] ?? '', 255, true, 'Descrizione'),
        'descrizione_lunga' => testo($in['descrizioneLunga'] ?? '', 8000, false, 'Descrizione lunga'),
        'latitudine' => $coord($in['latitudine'] ?? null, 'Latitudine', 90), 'longitudine' => $coord($in['longitudine'] ?? null, 'Longitudine', 180),
        'committente_id' => (int)$k['id'], 'aq_id' => $liv['aq'], 'att_id' => $liv['att'], 'odl_id' => $liv['odl'], 'area_id' => $area, 'note' => testo($in['note'] ?? '', 4000, false, 'Note'), 'attivo' => empty($in['attivo']) ? 0 : 1];
    if (($campi['latitudine'] === null) !== ($campi['longitudine'] === null)) errore('Indica sia la latitudine sia la longitudine (o nessuna delle due).');
    if (array_key_exists('autostradaId', $in)) $campi = array_merge($campi, sg_geo_input($in));
    foreach (['prev' => 'prevista', 'prog' => 'programmata', 'eff' => 'effettiva'] as $p => $n) {
        $campi["{$p}_inizio"] = data_iso($in[$p . 'Inizio'] ?? '', "data $n di inizio"); $campi["{$p}_fine"] = data_iso($in[$p . 'Fine'] ?? '', "data $n di fine");
        if ($campi["{$p}_inizio"] && $campi["{$p}_fine"] && $campi["{$p}_fine"] < $campi["{$p}_inizio"]) errore("La data $n di fine è prima di quella di inizio.");
    }
    if ($campi['eff_fine'] && !$campi['eff_inizio']) errore('Indica anche la data effettiva di inizio.');
    if (puo($u, 'str_importi', 'M')) $campi['importo_stimato'] = numero_o_null($in['importoStimato'] ?? null, 'Importo stimato', 9999999999);
    if (array_key_exists('tipoLavorazioneId', $in)) { $tl = (int)$in['tipoLavorazioneId'] ?: null; if ($tl) della_azienda('str_tipi_lavorazione', $tl, 'Tipo di lavorazione'); $campi['tipo_lavorazione_id'] = $tl; }
    $st = db()->prepare('SELECT codice, codice_project FROM v_cantieri_strade WHERE azienda_id = ? AND id <> ? AND (LOWER(codice) = LOWER(?) OR (codice_project IS NOT NULL AND LOWER(codice_project) = LOWER(?)))');
    $st->execute([AZ(), $id, $campi['codice'], $campi['codice_project'] ?? '']);
    if ($r = $st->fetch()) errore(mb_strtolower($r['codice']) === mb_strtolower($campi['codice']) ? 'Esiste già un cantiere con questo codice.' : 'Il codice Project è già usato dal cantiere ' . $r['codice'] . '.');
    $id = cant_scrivi($id, $campi, 'strade', AZ(), $u['username']);
    registra('str_cantiere_salva', $campi['codice']);
    json_out(['ok' => true, 'id' => $id]);

case 'str_prezzi':
    // elenco prezzi: voci (distinte dagli articoli di magazzino) e listini con ribasso
    $u = str_richiedi('str_contratti', 'L'); $az = AZ();
    $st = db()->prepare("SELECT v.*, (SELECT COUNT(*) FROM listino_righe r JOIN listini l ON l.id = r.listino_id WHERE r.articolo_id = v.id) n FROM str_voci v WHERE v.azienda_id = ? ORDER BY v.codice"); $st->execute([$az]);
    $voci = array_map(fn($v) => ['id' => (int)$v['id'], 'codice' => $v['codice'], 'descrizione' => $v['descrizione'], 'um' => $v['um'], 'note' => $v['note'] ?? '', 'attivo' => (int)$v['attivo'], 'nListini' => (int)$v['n']], $st->fetchAll());
    $lst = [];
    $st = db()->prepare("SELECT l.*, l.cliente_id committente_id, (SELECT COUNT(*) FROM listino_righe r WHERE r.listino_id = l.id) n FROM listini l WHERE l.azienda_id = ? AND l.divisione_id = " . (int)(divisione_corrente()['id'] ?? 0) . ' ORDER BY l.codice'); $st->execute([$az]);
    foreach ($st as $l) {
        $col = [];
        foreach (STR_TABELLE as $tp => $tab) foreach (db()->query("SELECT id, codice, descrizione FROM $tab WHERE listino_id = " . (int)$l['id'] . ' ORDER BY codice') as $x) $col[] = ['tipo' => $tp, 'id' => (int)$x['id'], 'codice' => $x['codice'], 'descrizione' => $x['descrizione']];
        $lst[] = ['id' => (int)$l['id'], 'codice' => $l['codice'], 'nome' => $l['nome'], 'committenteId' => (int)($l['committente_id'] ?? 0), 'ribasso' => (float)$l['ribasso'], 'note' => $l['note'] ?? '', 'attivo' => (int)$l['attivo'],
            'nVoci' => (int)$l['n'], 'collegati' => $col, 'aggiornato' => $l['aggiornato'], 'aggiornatoDa' => $l['aggiornato_da']];
    }
    json_out(['voci' => $voci, 'listini' => $lst, 'modifica' => puo($u, 'str_contratti', 'M'), 'importi' => puo($u, 'str_importi')]);

case 'str_listino':
    $u = str_richiedi('str_contratti', 'L');
    $id = (int)($_GET['id'] ?? 0); listino_mio($id);
    $st = db()->prepare('SELECT r.articolo_id voce_id, r.prezzo, v.codice, v.descrizione, v.um FROM listino_righe r JOIN str_voci v ON v.id = r.articolo_id WHERE r.listino_id = ? ORDER BY v.codice'); $st->execute([$id]);
    json_out(['righe' => array_map(fn($r) => ['voceId' => (int)$r['voce_id'], 'codice' => $r['codice'], 'descrizione' => $r['descrizione'], 'um' => $r['um'], 'prezzo' => (float)$r['prezzo']], $st->fetchAll())]);

case 'str_voce_salva':
    $u = str_richiedi('str_contratti', 'M');
    $in = input(); $id = (int)($in['id'] ?? 0);
    $c = ['codice' => testo($in['codice'] ?? '', 40, true, 'Codice'), 'descrizione' => testo($in['descrizione'] ?? '', 8000, true, 'Descrizione'), 'um' => strtoupper(testo($in['um'] ?? '', 12, false, 'Unità di misura')),
        'note' => testo($in['note'] ?? '', 4000, false, 'Note'), 'attivo' => empty($in['attivo']) ? 0 : 1];
    // la voce è un articolo di tipologia «Articoli contabilità» (anagrafica articoli unica)
    $st = db()->prepare('SELECT id FROM articoli WHERE azienda_id = ? AND LOWER(codice) = LOWER(?) AND id <> ?'); $st->execute([AZ(), $c['codice'], $id]);
    if ($st->fetch()) errore('Esiste già un articolo con questo codice.');
    [$breve, $estesa] = art_descrizioni($c['descrizione']); $um = mb_substr($c['um'], 0, 10);
    if ($id) { della_azienda('str_voci', $id, 'Voce'); db()->prepare('UPDATE articoli SET codice = ?, descrizione = ?, descrizione_estesa = ?, um = ?, note = ?, attivo = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute([$c['codice'], $breve, $estesa, $um, $c['note'], $c['attivo'], $u['username'], $id]); }
    else { $id = art_voce_crea(AZ(), $c['codice'], $c['descrizione'], $um, $u['username']); db()->prepare('UPDATE articoli SET note = ?, attivo = ? WHERE id = ?')->execute([$c['note'], $c['attivo'], $id]); }
    registra('str_voce_salva', $c['codice']);
    json_out(['ok' => true, 'id' => $id]);

case 'str_voce_elimina':
    $u = str_richiedi('str_contratti', 'M');
    $id = (int)(input()['id'] ?? 0); della_azienda('str_voci', $id, 'Voce');
    verifica_eliminabile('articoli', $id, 'la voce', 'toglila prima dai listini o segnala come non attiva');
    db()->prepare('DELETE FROM articoli WHERE id = ?')->execute([$id]);
    registra('str_voce_elimina', "voce $id");
    json_out(['ok' => true]);

case 'str_listino_salva':
    // testata e righe del listino (le righe passate sostituiscono quelle esistenti); collegamenti ad AQ / attuativi / ODL
    $u = str_richiedi('str_contratti', 'M');
    $in = input(); $id = (int)($in['id'] ?? 0);
    $c = ['codice' => testo($in['codice'] ?? '', 40, true, 'Codice'), 'nome' => testo($in['nome'] ?? '', 200, true, 'Nome'), 'cliente_id' => (int)($in['committenteId'] ?? 0) ?: null,
        'ribasso' => numero_o_null($in['ribasso'] ?? 0, 'Ribasso', 100) ?? 0, 'note' => testo($in['note'] ?? '', 4000, false, 'Note'), 'attivo' => empty($in['attivo']) ? 0 : 1];
    if ($c['ribasso'] < 0) errore('Il ribasso non può essere negativo.');
    if ($c['cliente_id']) str_committente($c['cliente_id']);
    $st = db()->prepare('SELECT id FROM listini WHERE azienda_id = ? AND LOWER(codice) = LOWER(?) AND id <> ?'); $st->execute([AZ(), $c['codice'], $id]);
    if ($st->fetch()) errore('Esiste già un listino con questo codice.');
    $pdo = db(); $pdo->beginTransaction();
    if ($id) { listino_mio($id); $pdo->prepare('UPDATE listini SET codice = ?, nome = ?, cliente_id = ?, ribasso = ?, note = ?, attivo = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute(array_merge(array_values($c), [$u['username'], $id])); }
    else { $pdo->prepare("INSERT INTO listini (codice, nome, cliente_id, ribasso, note, attivo, aggiornato, aggiornato_da, azienda_id, divisione_id) VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?, ?, ?)")->execute(array_merge(array_values($c), [$u['username'], AZ(), (int)divisione_corrente()['id']])); $id = (int)$pdo->lastInsertId(); }
    if (isset($in['righe']) && is_array($in['righe'])) {
        $pdo->prepare('DELETE FROM listino_righe WHERE listino_id = ?')->execute([$id]);
        $ins = $pdo->prepare('INSERT INTO listino_righe (listino_id, articolo_id, um, prezzo) SELECT ?, id, um, ? FROM articoli WHERE id = ? ON DUPLICATE KEY UPDATE prezzo = VALUES(prezzo)');
        $chk = $pdo->prepare('SELECT 1 FROM str_voci WHERE id = ? AND azienda_id = ?');
        foreach ($in['righe'] as $r) { $v = (int)($r['voceId'] ?? 0); $chk->execute([$v, AZ()]); if (!$chk->fetch()) continue;
            $p = numero_o_null($r['prezzo'] ?? null, 'Prezzo', 99999999); if ($p === null) continue; $ins->execute([$id, $p, $v]); }
    }
    if (isset($in['collegati']) && is_array($in['collegati'])) {
        foreach (STR_TABELLE as $tp => $tab) $pdo->prepare("UPDATE $tab SET listino_id = NULL WHERE listino_id = ? AND azienda_id = ?")->execute([$id, AZ()]);
        foreach ($in['collegati'] as $x) { $tp = (string)($x['tipo'] ?? ''); if (!isset(STR_TABELLE[$tp])) continue;
            $pdo->prepare('UPDATE ' . STR_TABELLE[$tp] . ' SET listino_id = ? WHERE id = ? AND azienda_id = ?')->execute([$id, (int)$x['id'], AZ()]); }
    }
    $pdo->commit();
    registra('str_listino_salva', $c['codice']);
    json_out(['ok' => true, 'id' => $id]);

case 'str_listino_elimina':
    $u = str_richiedi('str_contratti', 'M');
    $id = (int)(input()['id'] ?? 0); listino_mio($id);
    verifica_eliminabile('listini', $id, 'il listino', 'scollegalo prima da accordi quadro, attuativi e ODL');
    db()->prepare('DELETE FROM listini WHERE id = ?')->execute([$id]);
    registra('str_listino_elimina', "listino $id");
    json_out(['ok' => true]);

case 'str_listino_importa':
    // righe incollate o lette da Excel: codice, descrizione, unità di misura, prezzo (crea le voci mancanti)
    $u = str_richiedi('str_contratti', 'M');
    $in = input(); $id = (int)($in['id'] ?? 0); $l = listino_mio($id);
    $r = str_importa_listino(AZ(), ['codice' => $l['codice'], 'nome' => $l['nome'], 'righe' => array_slice((array)($in['righe'] ?? []), 0, 20000)], $u['username']);
    registra('str_listino_importa', $l['codice'] . ': ' . $r['prezzi'] . ' prezzi');
    json_out(['ok' => true] + $r);

case 'str_importa':
    // elenco cantieri del gestionale (a blocchi): committenti, accordi quadro, attuativi, ODL e cantieri
    $u = str_richiedi('str_cantieri', 'M'); richiedi_perm('str_contratti', 'M'); richiedi_perm('str_anagrafiche', 'M');
    $righe = (array)(input()['righe'] ?? []);
    if (count($righe) > 5000) errore('Massimo 5000 righe per volta.');
    @set_time_limit(300);
    $r = str_importa_righe(AZ(), $righe, $u['username']);
    registra('str_importa', json_encode($r));
    json_out(['ok' => true] + $r);

/* ---------- squadre tipo: squadre e programma tipo per tipo di lavorazione e area ---------- */
case 'sqt_dati':
    $u = str_richiedi('str_programma'); $az = AZ(); personale_inizializza($az); [$w, $p] = sqt_filtro($u);
    [$wd, $pd] = str_dip_filtro($u);
    $DA = []; foreach (db()->query('SELECT dipendente_id, area_id FROM str_dip_aree') as $x) $DA[(int)$x['dipendente_id']][] = (int)$x['area_id'];
    $st = db()->prepare("SELECT d.id, d.cognome, d.nome, d.codice_project, d.caposquadra, d.area_id, m.valore mansione FROM v_dipendenti_strade d LEFT JOIN str_tabelle m ON m.id = d.mansione_id WHERE d.azienda_id = ? AND d.stato IN ('in_forza','assunzione_programmata') AND $wd ORDER BY d.cognome, d.nome");
    $st->execute(array_merge([$az], $pd));
    $dip = array_map(fn($d) => ['id' => (int)$d['id'], 'nome' => trim($d['cognome'] . ' ' . $d['nome']), 'matricola' => $d['codice_project'] ?? '', 'caposquadra' => (int)$d['caposquadra'], 'mansione' => $d['mansione'] ?? '', 'aree' => array_values(array_unique(array_filter(array_merge([(int)($d['area_id'] ?? 0)], $DA[(int)$d['id']] ?? []))))], $st->fetchAll());
    $RA = []; foreach (db()->query('SELECT genere, ref_id, area_id FROM str_risorsa_aree') as $x) $RA[$x['genere'] . $x['ref_id']][] = (int)$x['area_id'];
    $ris = [];
    foreach (['mezzo' => 'mezzi', 'attrezzatura' => 'attrezzature'] as $g => $t) { [$wr, $pr] = sq_risorse_filtro($u, $g);
        $st = db()->prepare("SELECT x.id, x.codice, x.descrizione, x.tipo, x.area_id, " . ($g === 'mezzo' ? 'x.targa, x.padre_id' : "'' targa, NULL padre_id") . " FROM $t x WHERE x.azienda_id = ? AND x.attivo = 1 AND x.stato = 'in_forza' AND " . in_div($t, 'x') . " AND $wr ORDER BY x.codice");
        $st->execute(array_merge([$az], $pr));
        foreach ($st as $x) $ris[] = ['genere' => $g, 'id' => (int)$x['id'], 'codice' => $x['codice'], 'descrizione' => $x['descrizione'], 'tipo' => $x['tipo'], 'targa' => $x['targa'] ?? '', 'padreId' => (int)($x['padre_id'] ?? 0),
            'aree' => array_values(array_unique(array_filter(array_merge([(int)($x['area_id'] ?? 0)], $RA[$g . $x['id']] ?? []))))]; }
    $aree = array_map(fn($a) => ['id' => (int)$a['id'], 'nome' => $a['nome']], db()->query("SELECT a.id, a.nome FROM aree a JOIN divisioni d ON d.id = a.divisione_id WHERE d.azienda_id = $az AND d.codice = 'strade' AND a.attivo = 1 ORDER BY a.nome")->fetchAll());
    json_out(['squadre' => sqt_json($az, $w, $p), 'dipendenti' => $dip, 'risorse' => $ris, 'aree' => $aree, 'areaUtente' => $u['ruolo'] === 'admin' ? 0 : (int)($u['area_id'] ?? 0),
        'tipi' => array_map(fn($t) => ['id' => (int)$t['id'], 'nome' => $t['nome'], 'attivo' => (int)$t['attivo'], 'nCantieri' => (int)$t['nk']], db()->query("SELECT t.*, (SELECT COUNT(*) FROM cantieri_strade s WHERE s.tipo_lavorazione_id = t.id) nk FROM str_tipi_lavorazione t WHERE t.azienda_id = $az ORDER BY t.ordine, t.nome")->fetchAll()),
        'ruoli' => sq_ruoli($az), 'turni' => SQ_TURNI, 'oggi' => pr_oggi(), 'modifica' => puo($u, 'str_programma', 'M')]);

case 'sqt_tipo_salva':
    $u = str_richiedi('str_programma', 'M'); $in = input(); $az = AZ(); $id = (int)($in['id'] ?? 0); if ($id) della_azienda('str_tipi_lavorazione', $id, 'Tipo di lavorazione');
    if (!empty($in['elimina'])) { db()->prepare('DELETE FROM str_tipi_lavorazione WHERE id = ?')->execute([$id]); registra('sqt_tipo_elimina', "#$id"); json_out(['ok' => true]); }
    $nome = maiusc_frase(testo($in['nome'] ?? '', 120, true, 'Nome'));
    $st = db()->prepare('SELECT id FROM str_tipi_lavorazione WHERE azienda_id = ? AND nome = ? AND id <> ?'); $st->execute([$az, $nome, $id]); if ($st->fetch()) errore('Esiste già un tipo di lavorazione con questo nome.');
    if ($id) db()->prepare('UPDATE str_tipi_lavorazione SET nome = ?, attivo = ? WHERE id = ?')->execute([$nome, empty($in['attivo']) ? 0 : 1, $id]);
    else { db()->prepare('INSERT INTO str_tipi_lavorazione (azienda_id, nome, ordine) VALUES (?, ?, (SELECT COALESCE(MAX(x.ordine), 0) + 10 FROM str_tipi_lavorazione x WHERE x.azienda_id = ?))')->execute([$az, $nome, $az]); $id = (int)db()->lastInsertId(); }
    registra('sqt_tipo_salva', $nome); json_out(['ok' => true, 'id' => $id]);

case 'sqt_salva':
    $u = str_richiedi('str_programma', 'M'); $in = input(); $az = AZ(); $id = (int)($in['id'] ?? 0); if ($id) sqt_squadra($u, $id);
    $tl = (int)($in['tipoId'] ?? 0) ?: null; if ($tl) della_azienda('str_tipi_lavorazione', $tl, 'Tipo di lavorazione');
    $area = array_key_exists('areaId', $in) ? area_della_divisione($in['areaId'] ?? 0, (int)(divisione_corrente()['id'] ?? 0)) : null;
    if ($u['ruolo'] !== 'admin' && $u['area_id'] !== null) $area = (int)$u['area_id'];
    $c = ['nome' => testo($in['nome'] ?? '', 120, true, 'Nome'), 'tipo_lavorazione_id' => $tl, 'area_id' => $area, 'descrizione' => testo($in['descrizione'] ?? '', 4000, false, 'Descrizione dei lavori'),
        'turno' => isset(SQ_TURNI[$in['turno'] ?? '']) ? $in['turno'] : 'diurno', 'orario' => testo($in['orario'] ?? '', 40, false, 'Orario'), 'note' => testo($in['note'] ?? '', 4000, false, 'Note'), 'attiva' => array_key_exists('attiva', $in) && empty($in['attiva']) ? 0 : 1];
    if ($id) db()->prepare('UPDATE str_squadre_tipo SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($c))) . ', aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute(array_merge(array_values($c), [$u['username'], $id]));
    else { $c += ['azienda_id' => $az, 'aggiornato' => gmdate('Y-m-d H:i:s'), 'aggiornato_da' => $u['username']]; db()->prepare('INSERT INTO str_squadre_tipo (' . implode(', ', array_keys($c)) . ') VALUES (' . implode(', ', array_fill(0, count($c), '?')) . ')')->execute(array_values($c)); $id = (int)db()->lastInsertId(); }
    if (!empty($in['copiaDa'])) { $src = sqt_squadra($u, (int)$in['copiaDa']); $sid0 = (int)$src['id'];   // duplicato: stesse persone, sostituti e mezzi
        foreach (db()->query("SELECT * FROM str_squadre_tipo_membri WHERE squadra_id = $sid0")->fetchAll() as $m) { db()->prepare('INSERT INTO str_squadre_tipo_membri (squadra_id, dipendente_id, ruoli, ordine) VALUES (?, ?, ?, ?)')->execute([$id, $m['dipendente_id'], $m['ruoli'], $m['ordine']]); $nm = (int)db()->lastInsertId();
            db()->exec("INSERT INTO str_squadre_tipo_sostituti (membro_id, dipendente_id, ordine) SELECT $nm, dipendente_id, ordine FROM str_squadre_tipo_sostituti WHERE membro_id = {$m['id']}"); }
        db()->exec("INSERT INTO str_squadre_tipo_risorse (squadra_id, genere, ref_id, dipendente_id, ordine) SELECT $id, genere, ref_id, dipendente_id, ordine FROM str_squadre_tipo_risorse WHERE squadra_id = $sid0"); }
    registra('sqt_salva', $c['nome']); json_out(['ok' => true, 'id' => $id]);

case 'sqt_elimina':
    $u = str_richiedi('str_programma', 'M'); $id = (int)(input()['id'] ?? 0); $t = sqt_squadra($u, $id);
    db()->prepare('DELETE FROM str_squadre_tipo WHERE id = ?')->execute([$id]); registra('sqt_elimina', $t['nome']); json_out(['ok' => true]);

case 'sqt_membro':
    // aggiungi / togli una persona (titolare), ruoli di sicurezza; da un'altra squadra tipo si copia (la stessa persona può stare in più squadre tipo)
    $u = str_richiedi('str_programma', 'M'); $in = input(); $sid = (int)($in['squadraId'] ?? 0); sqt_squadra($u, $sid); $dip = (int)($in['dipendenteId'] ?? 0); str_dip_visibile($u, $dip);
    if (($in['azione'] ?? '') === 'togli') { db()->prepare('DELETE FROM str_squadre_tipo_membri WHERE squadra_id = ? AND dipendente_id = ?')->execute([$sid, $dip]); db()->prepare('UPDATE str_squadre_tipo_risorse SET dipendente_id = NULL WHERE squadra_id = ? AND dipendente_id = ?')->execute([$sid, $dip]); }
    else {
        if (!empty($in['daSquadraId']) && (int)$in['daSquadraId'] !== $sid && !empty($in['sposta'])) { $da = sqt_squadra($u, (int)$in['daSquadraId']); db()->prepare('DELETE FROM str_squadre_tipo_membri WHERE squadra_id = ? AND dipendente_id = ?')->execute([$da['id'], $dip]); db()->prepare('UPDATE str_squadre_tipo_risorse SET dipendente_id = NULL WHERE squadra_id = ? AND dipendente_id = ?')->execute([$da['id'], $dip]); }
        $validi = array_column(sq_ruoli(AZ()), 'codice'); $ruoli = isset($in['ruoli']) ? implode(',', array_intersect(array_map('strval', (array)$in['ruoli']), $validi)) : null;
        $ord = (int)db()->query("SELECT COALESCE(MAX(ordine), 0) + 1 FROM str_squadre_tipo_membri WHERE squadra_id = $sid")->fetchColumn();
        db()->prepare('INSERT INTO str_squadre_tipo_membri (squadra_id, dipendente_id, ruoli, ordine) VALUES (?, ?, ?, ?)' . ($ruoli === null ? ' ON DUPLICATE KEY UPDATE ordine = ordine' : ' ON DUPLICATE KEY UPDATE ruoli = VALUES(ruoli)'))->execute([$sid, $dip, $ruoli ?? '', $ord]);
        if ($ruoli !== null && in_array('preposto', explode(',', $ruoli), true)) foreach (db()->query("SELECT id, ruoli FROM str_squadre_tipo_membri WHERE squadra_id = $sid AND dipendente_id <> $dip AND FIND_IN_SET('preposto', ruoli) > 0") as $o)
            db()->prepare('UPDATE str_squadre_tipo_membri SET ruoli = ? WHERE id = ?')->execute([implode(',', array_diff(explode(',', $o['ruoli']), ['preposto'])), $o['id']]);
        // chi diventa titolare non resta sostituto nella stessa squadra
        db()->prepare('DELETE x FROM str_squadre_tipo_sostituti x JOIN str_squadre_tipo_membri m ON m.id = x.membro_id WHERE m.squadra_id = ? AND x.dipendente_id = ?')->execute([$sid, $dip]);
    }
    sqt_toccata($sid, $u['username']); json_out(['ok' => true]);

case 'sqt_sostituto':
    // sostituti di un posto (in ordine di preferenza)
    $u = str_richiedi('str_programma', 'M'); $in = input(); $mid = (int)($in['membroId'] ?? 0);
    $m = db()->query("SELECT m.*, t.azienda_id FROM str_squadre_tipo_membri m JOIN str_squadre_tipo t ON t.id = m.squadra_id WHERE m.id = $mid")->fetch(); if (!$m || (int)$m['azienda_id'] !== AZ()) errore('Posto non trovato.', 404);
    sqt_squadra($u, (int)$m['squadra_id']); $dip = (int)($in['dipendenteId'] ?? 0); str_dip_visibile($u, $dip);
    if ($dip === (int)$m['dipendente_id']) errore('È già il titolare del posto.');
    if (($in['azione'] ?? '') === 'togli') db()->prepare('DELETE FROM str_squadre_tipo_sostituti WHERE membro_id = ? AND dipendente_id = ?')->execute([$mid, $dip]);
    else { if ((int)db()->query("SELECT COUNT(*) FROM str_squadre_tipo_membri WHERE squadra_id = {$m['squadra_id']} AND dipendente_id = $dip")->fetchColumn()) errore('È già titolare di un altro posto della squadra.');
        $ord = isset($in['ordine']) ? (int)$in['ordine'] : (int)db()->query("SELECT COALESCE(MAX(ordine), 0) + 1 FROM str_squadre_tipo_sostituti WHERE membro_id = $mid")->fetchColumn();
        db()->prepare('INSERT INTO str_squadre_tipo_sostituti (membro_id, dipendente_id, ordine) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE ordine = VALUES(ordine)')->execute([$mid, $dip, $ord]); }
    sqt_toccata((int)$m['squadra_id'], $u['username']); json_out(['ok' => true]);

case 'sqt_risorsa':
    $u = str_richiedi('str_programma', 'M'); $in = input(); $sid = (int)($in['squadraId'] ?? 0); sqt_squadra($u, $sid);
    $g = ($in['genere'] ?? '') === 'attrezzatura' ? 'attrezzatura' : 'mezzo'; $ref = (int)($in['refId'] ?? 0); della_azienda($g === 'mezzo' ? 'mezzi' : 'attrezzature', $ref, ucfirst($g));
    if (($in['azione'] ?? '') === 'togli') db()->prepare('DELETE FROM str_squadre_tipo_risorse WHERE squadra_id = ? AND genere = ? AND ref_id = ?')->execute([$sid, $g, $ref]);
    else {
        if (!empty($in['daSquadraId']) && (int)$in['daSquadraId'] !== $sid && !empty($in['sposta'])) { $da = sqt_squadra($u, (int)$in['daSquadraId']); db()->prepare('DELETE FROM str_squadre_tipo_risorse WHERE squadra_id = ? AND genere = ? AND ref_id = ?')->execute([$da['id'], $g, $ref]); }
        $dip = array_key_exists('dipendenteId', $in) ? ((int)$in['dipendenteId'] ?: null) : false; if ($dip) str_dip_visibile($u, $dip);
        $ord = (int)db()->query("SELECT COALESCE(MAX(ordine), 0) + 1 FROM str_squadre_tipo_risorse WHERE squadra_id = $sid")->fetchColumn();
        db()->prepare('INSERT INTO str_squadre_tipo_risorse (squadra_id, genere, ref_id, dipendente_id, ordine) VALUES (?, ?, ?, ?, ?)' . ($dip === false ? ' ON DUPLICATE KEY UPDATE ordine = ordine' : ' ON DUPLICATE KEY UPDATE dipendente_id = VALUES(dipendente_id)'))->execute([$sid, $g, $ref, $dip ?: null, $ord]);
        if ($g === 'mezzo') foreach (db()->query("SELECT id FROM mezzi WHERE padre_id = $ref AND attivo = 1")->fetchAll(PDO::FETCH_COLUMN) as $gru)
            db()->prepare("INSERT IGNORE INTO str_squadre_tipo_risorse (squadra_id, genere, ref_id, dipendente_id, ordine) VALUES (?, 'mezzo', ?, ?, ?)")->execute([$sid, $gru, $dip ?: null, $ord]);
    }
    sqt_toccata($sid, $u['username']); json_out(['ok' => true]);

case 'prog_applica_tipo':
    // nella programmazione: la squadra tipo scelta riempie la squadra del giorno (titolari o sostituti disponibili, mezzi con chi li guida)
    $u = str_richiedi('str_programma', 'M'); $in = input(); $r = sqt_applica($u, (int)($in['squadraId'] ?? 0), (int)($in['tipoId'] ?? 0));
    registra('prog_applica_tipo', 'squadra ' . (int)$in['squadraId'] . ' tipo ' . (int)$in['tipoId']); json_out(['ok' => true] + $r);

/* ---------- registro gasolio (Strade): cisterne, movimenti, consumi, controlli, adempimenti ---------- */
case 'gas_dati':
    $u = str_richiedi('str_gasolio'); $az = AZ(); $pdo = db();
    $ci = array_map(fn($c) => ['id' => (int)$c['id'], 'codice' => $c['codice'], 'nome' => $c['nome'], 'tipo' => $c['tipo'], 'capacita' => $c['capacita'] !== null ? (float)$c['capacita'] : null, 'codiceDitta' => $c['codice_ditta'],
        'matricola' => $c['matricola'], 'indirizzo' => $c['indirizzo'], 'comune' => $c['comune'], 'provincia' => $c['provincia'], 'lat' => $c['lat'] !== null ? (float)$c['lat'] : null, 'lon' => $c['lon'] !== null ? (float)$c['lon'] : null,
        'raggio' => (int)$c['raggio'], 'centroCostoId' => $c['centro_costo_id'] ? (int)$c['centro_costo_id'] : null, 'dogane' => (int)$c['dogane'], 'tollDef' => (float)$c['toll_deficienza'], 'tollEcc' => (float)$c['toll_eccedenza'],
        'scadVerifica' => $c['scad_verifica'] ?? '', 'attiva' => (int)$c['attiva'], 'note' => $c['note'] ?? '', 'alias' => $c['alias'] ? explode("\n", $c['alias']) : [],
        'misure' => $c['misure'] ? array_map(fn($m) => ['data' => explode('=', $m)[0], 'litri' => (float)explode('=', $m)[1]], explode(',', $c['misure'])) : []],
        $pdo->query("SELECT c.*, (SELECT GROUP_CONCAT(a.testo SEPARATOR '\n') FROM gas_alias a WHERE a.cisterna_id = c.id) alias, (SELECT GROUP_CONCAT(CONCAT(m.data, '=', m.litri) ORDER BY m.data DESC SEPARATOR ',') FROM gas_misure m WHERE m.cisterna_id = c.id) misure FROM gas_cisterne c WHERE c.azienda_id = $az ORDER BY c.tipo, c.codice")->fetchAll());
    $mz = array_map(fn($m) => ['id' => (int)$m['id'], 'codice' => $m['codice'], 'targa' => $m['targa'], 'descrizione' => $m['descrizione'], 'categoria' => $m['categoria_project'], 'euro' => $m['euro'], 'attivo' => (int)$m['attivo'],
        'gas' => $m['g'] ? ['serbatoio' => $m['serbatoio'] !== null ? (float)$m['serbatoio'] : null, 'unita' => $m['unita'], 'consumoRif' => $m['consumo_rif'] !== null ? (float)$m['consumo_rif'] : null, 'accise' => (int)$m['accise'],
            'titolo' => $m['titolo_possesso'], 'dal' => $m['possesso_dal'] ?? '', 'al' => $m['possesso_al'] ?? ''] : null],
        $pdo->query("SELECT x.id, x.codice, x.targa, x.descrizione, x.categoria_project, x.euro, x.attivo, g.mezzo_id g, g.serbatoio, g.unita, g.consumo_rif, g.accise, g.titolo_possesso, g.possesso_dal, g.possesso_al FROM mezzi x LEFT JOIN mezzi_gasolio g ON g.mezzo_id = x.id WHERE x.azienda_id = $az ORDER BY x.codice")->fetchAll());
    $bd = array_map(fn($b) => ['id' => (int)$b['id'], 'badge' => $b['badge'], 'nome' => $b['nome'], 'dipendenteId' => $b['dipendente_id'] ? (int)$b['dipendente_id'] : null, 'dipendente' => $b['dn'], 'attivo' => (int)$b['attivo']],
        $pdo->query("SELECT b.*, CONCAT(d.cognome, ' ', d.nome) dn FROM gas_badge b LEFT JOIN dipendenti d ON d.id = b.dipendente_id WHERE b.azienda_id = $az ORDER BY b.nome")->fetchAll());
    $al = $pdo->query("SELECT a.id, a.testo, a.mezzo_id, a.attrezzatura_id FROM gas_alias a WHERE a.azienda_id = $az AND a.tipo = 'mezzo' ORDER BY a.testo")->fetchAll();
    $att = array_map(fn($x) => ['id' => (int)$x['id'], 'codice' => $x['codice'], 'descrizione' => $x['descrizione']], $pdo->query("SELECT id, codice, descrizione FROM attrezzature WHERE azienda_id = $az AND attivo = 1 ORDER BY codice")->fetchAll());
    $dip = array_map(fn($d) => ['id' => (int)$d['id'], 'nome' => $d['n']], $pdo->query("SELECT id, CONCAT(cognome, ' ', nome) n FROM dipendenti WHERE azienda_id = $az AND stato IN ('in_forza','assunzione_programmata') ORDER BY cognome, nome")->fetchAll());
    $an = (int)date('Y');
    json_out(['cisterne' => $ci, 'mezzi' => $mz, 'attrezzature' => $att, 'badge' => $bd, 'dipendenti' => $dip, 'aliasMezzi' => array_map(fn($a) => ['id' => (int)$a['id'], 'testo' => $a['testo'], 'mezzoId' => $a['mezzo_id'] ? (int)$a['mezzo_id'] : null, 'attrezzaturaId' => $a['attrezzatura_id'] ? (int)$a['attrezzatura_id'] : null], $al),
        'tipi' => GAS_TIPI_MOV, 'anomalie' => GAS_ANOMALIE, 'scadenze' => gas_scadenze($an - 1) + ['accise' => gas_scadenze($an)['accise']], 'anno' => $an, 'modifica' => puo($u, 'str_gasolio', 'M') ? 1 : 0,
        'ultimo' => $pdo->query("SELECT MAX(data) FROM gas_movimenti WHERE azienda_id = $az")->fetchColumn() ?: '', 'totale' => (int)$pdo->query("SELECT COUNT(*) FROM gas_movimenti WHERE azienda_id = $az")->fetchColumn()]);

case 'gas_movimenti':
    str_richiedi('str_gasolio'); $az = AZ(); $pdo = db();
    $dal = data_o_null($_GET['dal'] ?? '') ?? date('Y-m-01'); $al = data_o_null($_GET['al'] ?? '') ?? date('Y-m-d');
    $w = ["m.azienda_id = $az", 'm.data BETWEEN ' . $pdo->quote($dal) . ' AND ' . $pdo->quote($al)];
    if ($c = (int)($_GET['cisterna'] ?? 0)) $w[] = "(m.cisterna_id = $c OR m.cisterna_dest_id = $c)";
    if ($mz = (int)($_GET['mezzo'] ?? 0)) $w[] = "m.mezzo_id = $mz";
    if (($t = (string)($_GET['tipo'] ?? '')) !== '' && isset(GAS_TIPI_MOV[$t])) $w[] = 'm.tipo = ' . $pdo->quote($t);
    if (!empty($_GET['anomalie'])) $w[] = "m.anomalie <> ''";
    if (($q = trim((string)($_GET['q'] ?? ''))) !== '') { $qq = $pdo->quote('%' . $q . '%'); $w[] = "(m.destinatario LIKE $qq OR x.targa LIKE $qq OR x.codice LIKE $qq OR b.nome LIKE $qq OR m.fornitore LIKE $qq OR m.das LIKE $qq)"; }
    $R = $pdo->query("SELECT m.*, c.nome cn, c2.nome dn, x.codice mc, x.targa mt, x.descrizione md, a.codice ac, a.descrizione ad, b.nome bn, b.badge bb, CONCAT(d.cognome, ' ', d.nome) dipn FROM gas_movimenti m JOIN gas_cisterne c ON c.id = m.cisterna_id
        LEFT JOIN gas_cisterne c2 ON c2.id = m.cisterna_dest_id LEFT JOIN mezzi x ON x.id = m.mezzo_id LEFT JOIN attrezzature a ON a.id = m.attrezzatura_id LEFT JOIN gas_badge b ON b.id = m.badge_id LEFT JOIN dipendenti d ON d.id = m.dipendente_id
        WHERE " . implode(' AND ', $w) . ' ORDER BY m.data DESC, m.id DESC LIMIT 3001')->fetchAll();
    $tot = $pdo->query("SELECT m.tipo, SUM(m.litri) l, COUNT(*) n FROM gas_movimenti m LEFT JOIN mezzi x ON x.id = m.mezzo_id LEFT JOIN gas_badge b ON b.id = m.badge_id WHERE " . implode(' AND ', $w) . ' GROUP BY m.tipo')->fetchAll();
    json_out(['dal' => $dal, 'al' => $al, 'troppi' => count($R) > 3000 ? 1 : 0, 'totali' => array_map(fn($t) => ['tipo' => $t['tipo'], 'litri' => round((float)$t['l'], 2), 'n' => (int)$t['n']], $tot),
        'righe' => array_map(fn($r) => ['id' => (int)$r['id'], 'data' => $r['data'], 'tipo' => $r['tipo'], 'litri' => (float)$r['litri'], 'cisternaId' => (int)$r['cisterna_id'], 'cisterna' => $r['cn'], 'destId' => $r['cisterna_dest_id'] ? (int)$r['cisterna_dest_id'] : null, 'dest' => $r['dn'],
            'mezzoId' => $r['mezzo_id'] ? (int)$r['mezzo_id'] : null, 'mezzo' => $r['mezzo_id'] ? trim($r['mc'] . ' ' . $r['mt'] . ' ' . $r['md']) : null, 'attrezzaturaId' => $r['attrezzatura_id'] ? (int)$r['attrezzatura_id'] : null,
            'attrezzatura' => $r['attrezzatura_id'] ? $r['ac'] . ' ' . $r['ad'] : null, 'destinatario' => $r['destinatario'], 'badge' => $r['bn'] ? $r['bn'] . ' (' . $r['bb'] . ')' : '', 'dipendenteId' => $r['dipendente_id'] ? (int)$r['dipendente_id'] : null, 'dipendente' => $r['dipn'],
            'km' => $r['km'] !== null ? (int)$r['km'] : null, 'fornitore' => $r['fornitore'], 'fornitoreId' => $r['fornitore_id'] ? (int)$r['fornitore_id'] : null, 'das' => $r['das'], 'documento' => $r['documento'], 'ordine' => $r['ordine'],
            'prezzo' => $r['prezzo'] !== null ? (float)$r['prezzo'] : null, 'note' => $r['note'], 'anomalie' => $r['anomalie'] !== '' ? explode(',', $r['anomalie']) : [], 'origine' => $r['origine']], array_slice($R, 0, 3000))]);

case 'gas_mov_salva':
    $u = str_richiedi('str_gasolio', 'M'); $in = input(); $az = AZ(); $pdo = db(); $id = (int)($in['id'] ?? 0);
    if ($id) della_azienda('gas_movimenti', $id, 'Movimento');
    $tipo = (string)($in['tipo'] ?? ''); if (!isset(GAS_TIPI_MOV[$tipo])) errore('Tipo di movimento non valido.');
    $data = data_o_null($in['data'] ?? '') ?? errore('Data obbligatoria.');
    $ci = (int)($in['cisternaId'] ?? 0); della_azienda('gas_cisterne', $ci, 'Cisterna');
    $litri = round((float)str_replace(',', '.', (string)($in['litri'] ?? 0)), 2); if ($litri <= 0) errore('Indica i litri.');
    $dest = $tipo === 'trasferimento' ? (int)($in['destId'] ?? 0) : 0; if ($tipo === 'trasferimento') { della_azienda('gas_cisterne', $dest, 'Cisterna di destinazione'); if ($dest === $ci) errore('La cisterna di destinazione deve essere diversa.'); }
    $mz = $tipo === 'erogazione' ? ((int)($in['mezzoId'] ?? 0) ?: null) : null; if ($mz) della_azienda('mezzi', $mz, 'Mezzo');
    $at = $tipo === 'erogazione' ? ((int)($in['attrezzaturaId'] ?? 0) ?: null) : null; if ($at) della_azienda('attrezzature', $at, 'Attrezzatura');
    $dip = (int)($in['dipendenteId'] ?? 0) ?: null; $km = (int)($in['km'] ?? 0) ?: null;
    $f = ['cisterna_id' => $ci, 'data' => $data, 'tipo' => $tipo, 'litri' => $litri, 'mezzo_id' => $mz, 'attrezzatura_id' => $at, 'cisterna_dest_id' => $dest ?: null, 'destinatario' => testo($in['destinatario'] ?? '', 160, false, 'Destinatario'),
        'dipendente_id' => $dip, 'km' => $tipo === 'erogazione' ? $km : null, 'fornitore_id' => $tipo === 'carico' ? ((int)($in['fornitoreId'] ?? 0) ?: null) : null, 'fornitore' => testo($in['fornitore'] ?? '', 160, false, 'Fornitore'),
        'das' => testo($in['das'] ?? '', 40, false, 'DAS'), 'documento' => testo($in['documento'] ?? '', 60, false, 'Documento'), 'ordine' => testo($in['ordine'] ?? '', 40, false, 'Ordine'), 'note' => testo($in['note'] ?? '', 500, false, 'Note')];
    if ($id) $pdo->prepare('UPDATE gas_movimenti SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($f))) . ' WHERE id = ?')->execute(array_merge(array_values($f), [$id]));
    else { $f += ['azienda_id' => $az, 'origine' => 'manuale', 'creato' => gmdate('Y-m-d H:i:s'), 'creato_da' => $u['username']];
        $pdo->prepare('INSERT INTO gas_movimenti (' . implode(', ', array_keys($f)) . ') VALUES (' . implode(', ', array_fill(0, count($f), '?')) . ')')->execute(array_values($f)); $id = (int)$pdo->lastInsertId(); }
    if ($mz) gas_controlla($az, date('Y-m-d', strtotime("$data -1 day")), date('Y-m-d', strtotime("$data +60 days")));
    registra('gas_mov_salva', "#$id $tipo $litri l"); json_out(['ok' => true, 'id' => $id]);

case 'gas_mov_elimina':
    str_richiedi('str_gasolio', 'M'); $id = (int)(input()['id'] ?? 0); della_azienda('gas_movimenti', $id, 'Movimento');
    db()->prepare('DELETE FROM gas_movimenti WHERE id = ?')->execute([$id]); registra('gas_mov_elimina', "#$id"); json_out(['ok' => true]);

case 'gas_cisterna_salva':
    $u = str_richiedi('str_gasolio', 'M'); $in = input(); $az = AZ(); $pdo = db(); $id = (int)($in['id'] ?? 0); if ($id) della_azienda('gas_cisterne', $id, 'Cisterna');
    $num = fn($k) => ($v = trim(str_replace(',', '.', (string)($in[$k] ?? '')))) === '' ? null : (float)$v;
    $f = ['codice' => strtoupper(testo($in['codice'] ?? '', 20, true, 'Codice')), 'nome' => testo($in['nome'] ?? '', 120, true, 'Nome'), 'tipo' => in_array($in['tipo'] ?? '', ['fissa', 'mobile', 'esterno'], true) ? $in['tipo'] : 'fissa',
        'capacita' => $num('capacita'), 'codice_ditta' => strtoupper(testo($in['codiceDitta'] ?? '', 20, false, 'Codice ditta')), 'matricola' => testo($in['matricola'] ?? '', 40, false, 'Matricola'),
        'indirizzo' => testo($in['indirizzo'] ?? '', 200, false, 'Indirizzo'), 'comune' => testo($in['comune'] ?? '', 100, false, 'Comune'), 'provincia' => strtoupper(testo($in['provincia'] ?? '', 2, false, 'Provincia')),
        'lat' => $num('lat'), 'lon' => $num('lon'), 'raggio' => max(50, (int)($in['raggio'] ?? 500)), 'dogane' => empty($in['dogane']) ? 0 : 1, 'toll_deficienza' => $num('tollDef') ?? 0.83, 'toll_eccedenza' => $num('tollEcc') ?? 5,
        'scad_verifica' => data_o_null($in['scadVerifica'] ?? ''), 'attiva' => empty($in['attiva']) ? 0 : 1, 'note' => testo($in['note'] ?? '', 2000, false, 'Note'), 'aggiornato' => gmdate('Y-m-d H:i:s'), 'aggiornato_da' => $u['username']];
    $st = $pdo->prepare('SELECT id FROM gas_cisterne WHERE azienda_id = ? AND codice = ? AND id <> ?'); $st->execute([$az, $f['codice'], $id]); if ($st->fetchColumn()) errore('Codice già usato da un\'altra cisterna.');
    if ($id) $pdo->prepare('UPDATE gas_cisterne SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($f))) . ' WHERE id = ?')->execute(array_merge(array_values($f), [$id]));
    else { $f['azienda_id'] = $az; $pdo->prepare('INSERT INTO gas_cisterne (' . implode(', ', array_keys($f)) . ') VALUES (' . implode(', ', array_fill(0, count($f), '?')) . ')')->execute(array_values($f)); $id = (int)$pdo->lastInsertId(); }
    if (isset($in['alias'])) { $pdo->prepare("DELETE FROM gas_alias WHERE cisterna_id = ?")->execute([$id]);
        foreach (array_unique(array_filter(array_map('trim', (array)$in['alias']))) as $a) $pdo->prepare("INSERT INTO gas_alias (azienda_id, tipo, testo, cisterna_id) VALUES (?, 'cisterna', ?, ?) ON DUPLICATE KEY UPDATE cisterna_id = VALUES(cisterna_id)")->execute([$az, mb_substr($a, 0, 160), $id]); }
    registra('gas_cisterna_salva', $f['codice']); json_out(['ok' => true, 'id' => $id]);

case 'gas_misura_salva':
    $u = str_richiedi('str_gasolio', 'M'); $in = input(); $ci = (int)($in['cisternaId'] ?? 0); della_azienda('gas_cisterne', $ci, 'Cisterna');
    $d = data_o_null($in['data'] ?? '') ?? errore('Data obbligatoria.');
    if (!empty($in['elimina'])) db()->prepare('DELETE FROM gas_misure WHERE cisterna_id = ? AND data = ?')->execute([$ci, $d]);
    else db()->prepare('INSERT INTO gas_misure (cisterna_id, data, litri, note, creato, creato_da) VALUES (?, ?, ?, ?, UTC_TIMESTAMP(), ?) ON DUPLICATE KEY UPDATE litri = VALUES(litri), note = VALUES(note)')
        ->execute([$ci, $d, round((float)str_replace(',', '.', (string)($in['litri'] ?? 0)), 2), testo($in['note'] ?? '', 255, false, 'Note'), $u['username']]);
    registra('gas_misura_salva', "cisterna $ci $d"); json_out(['ok' => true]);

case 'gas_badge_salva':
    str_richiedi('str_gasolio', 'M'); $in = input(); $id = (int)($in['id'] ?? 0); della_azienda('gas_badge', $id, 'Badge');
    $dip = (int)($in['dipendenteId'] ?? 0) ?: null; if ($dip) della_azienda('dipendenti', $dip, 'Dipendente');
    db()->prepare('UPDATE gas_badge SET dipendente_id = ?, attivo = ? WHERE id = ?')->execute([$dip, empty($in['attivo']) ? 0 : 1, $id]);
    if ($dip) db()->prepare('UPDATE gas_movimenti SET dipendente_id = ? WHERE badge_id = ? AND dipendente_id IS NULL')->execute([$dip, $id]);
    json_out(['ok' => true]);

case 'gas_mezzo_salva':
    $u = str_richiedi('str_gasolio', 'M'); $in = input(); $mz = (int)($in['mezzoId'] ?? 0); della_azienda('mezzi', $mz, 'Mezzo');
    $num = fn($k) => ($v = trim(str_replace(',', '.', (string)($in[$k] ?? '')))) === '' ? null : (float)$v;
    db()->prepare('INSERT INTO mezzi_gasolio (mezzo_id, serbatoio, unita, consumo_rif, accise, titolo_possesso, possesso_dal, possesso_al, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)
        ON DUPLICATE KEY UPDATE serbatoio = VALUES(serbatoio), unita = VALUES(unita), consumo_rif = VALUES(consumo_rif), accise = VALUES(accise), titolo_possesso = VALUES(titolo_possesso), possesso_dal = VALUES(possesso_dal), possesso_al = VALUES(possesso_al), aggiornato = VALUES(aggiornato), aggiornato_da = VALUES(aggiornato_da)')
        ->execute([$mz, $num('serbatoio'), ($in['unita'] ?? '') === 'ore' ? 'ore' : 'km', $num('consumoRif'), empty($in['accise']) ? 0 : 1, testo($in['titolo'] ?? '', 160, false, 'Titolo di possesso'), data_o_null($in['dal'] ?? ''), data_o_null($in['al'] ?? ''), $u['username']]);
    json_out(['ok' => true]);

case 'gas_alias_salva':
    // testo del software delle pompe (es. «AAF282 SILVER100») abbinato a un mezzo o a un'attrezzatura: i movimenti già importati con quel testo si abbinano subito
    str_richiedi('str_gasolio', 'M'); $in = input(); $az = AZ(); $pdo = db(); $t = trim((string)($in['testo'] ?? '')); if ($t === '') errore('Testo mancante.');
    $mz = (int)($in['mezzoId'] ?? 0) ?: null; $at = (int)($in['attrezzaturaId'] ?? 0) ?: null; if ($mz) della_azienda('mezzi', $mz, 'Mezzo'); if ($at) della_azienda('attrezzature', $at, 'Attrezzatura');
    if (!$mz && !$at) $pdo->prepare("DELETE FROM gas_alias WHERE azienda_id = ? AND tipo = 'mezzo' AND testo = ?")->execute([$az, $t]);
    else $pdo->prepare("INSERT INTO gas_alias (azienda_id, tipo, testo, mezzo_id, attrezzatura_id) VALUES (?, 'mezzo', ?, ?, ?) ON DUPLICATE KEY UPDATE mezzo_id = VALUES(mezzo_id), attrezzatura_id = VALUES(attrezzatura_id)")->execute([$az, mb_substr($t, 0, 160), $mz, $at]);
    $n = 0; if ($mz || $at) { $q = $pdo->prepare("UPDATE gas_movimenti SET mezzo_id = ?, attrezzatura_id = ? WHERE azienda_id = ? AND tipo = 'erogazione' AND destinatario = ? AND mezzo_id IS NULL AND attrezzatura_id IS NULL"); $q->execute([$mz, $at, $az, $t]); $n = $q->rowCount(); }
    json_out(['ok' => true, 'abbinati' => $n]);

case 'gas_senza_mezzo':
    // testi delle erogazioni non abbinate a un mezzo (per abbinarli)
    str_richiedi('str_gasolio'); $az = AZ();
    json_out(['righe' => array_map(fn($r) => ['testo' => $r['destinatario'], 'n' => (int)$r['n'], 'litri' => round((float)$r['l'], 1), 'ultima' => $r['u']],
        db()->query("SELECT destinatario, COUNT(*) n, SUM(litri) l, MAX(data) u FROM gas_movimenti WHERE azienda_id = $az AND tipo = 'erogazione' AND mezzo_id IS NULL AND attrezzatura_id IS NULL GROUP BY destinatario ORDER BY l DESC LIMIT 500")->fetchAll())]);

case 'gas_importa':
    $u = str_richiedi('str_gasolio', 'M'); $in = input(); $az = AZ(); @set_time_limit(600);
    $righe = (array)($in['righe'] ?? []); if (count($righe) > 40000) errore('Massimo 40.000 righe per volta.');
    $r = gas_importa($az, $righe, !empty($in['scrivi']), $u['username']);
    if (!empty($in['scrivi']) && $r['nuovi']) { $d = array_filter(array_map(fn($x) => substr((string)($x['data'] ?? ''), 0, 10), $righe), fn($x) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $x));
        if ($d) $r['controlli'] = gas_controlla($az, min($d), max($d)); registra('gas_importa', $r['nuovi'] . ' movimenti'); }
    json_out(['ok' => true] + $r);

case 'gas_controlla':
    str_richiedi('str_gasolio', 'M'); $in = input(); @set_time_limit(300);
    json_out(['ok' => true] + gas_controlla(AZ(), data_o_null($in['dal'] ?? '') ?? date('Y-01-01'), data_o_null($in['al'] ?? '') ?? date('Y-m-d')));

case 'gas_consumi':
    str_richiedi('str_gasolio'); $dal = data_o_null($_GET['dal'] ?? '') ?? date('Y-m-01', strtotime('-2 months')); $al = data_o_null($_GET['al'] ?? '') ?? date('Y-m-d');
    json_out(['dal' => $dal, 'al' => $al, 'righe' => gas_consumi(AZ(), $dal, $al)]);

case 'gas_mezzo_storico':
    // rifornimenti di un mezzo con km tra un rifornimento e l'altro, consumo e km del GPS del periodo
    str_richiedi('str_gasolio'); $az = AZ(); $mz = (int)($_GET['mezzo'] ?? 0); della_azienda('mezzi', $mz, 'Mezzo'); $pdo = db();
    $dal = data_o_null($_GET['dal'] ?? '') ?? date('Y-01-01'); $al = data_o_null($_GET['al'] ?? '') ?? date('Y-m-d');
    $R = $pdo->query("SELECT m.id, m.data, m.litri, m.km, m.anomalie, c.nome cn, b.nome bn FROM gas_movimenti m JOIN gas_cisterne c ON c.id = m.cisterna_id LEFT JOIN gas_badge b ON b.id = m.badge_id WHERE m.mezzo_id = $mz AND m.tipo = 'erogazione' AND m.data BETWEEN " . $pdo->quote($dal) . ' AND ' . $pdo->quote($al) . ' ORDER BY m.data, m.km IS NULL, m.km, m.id')->fetchAll();
    $G = []; foreach ($pdo->query("SELECT data, SUM(km) km, MAX(km_fine) odo FROM str_gps WHERE mezzo_id = $mz AND data BETWEEN " . $pdo->quote($dal) . ' AND ' . $pdo->quote($al) . ' GROUP BY data') as $g) $G[$g['data']] = $g;
    $o = []; $prev = null; $gpsDa = $dal;
    foreach ($R as $r) { $kmd = $r['km'] && $prev && $prev['km'] ? (int)$r['km'] - (int)$prev['km'] : null;
        $kg = 0.0; $ok = false; foreach ($G as $d => $g) if ($d > $gpsDa && $d <= $r['data'] && $g['km'] !== null) { $kg += (float)$g['km']; $ok = true; }
        $o[] = ['id' => (int)$r['id'], 'data' => $r['data'], 'litri' => (float)$r['litri'], 'km' => $r['km'] !== null ? (int)$r['km'] : null, 'kmTratto' => $kmd, 'kmGps' => $prev && $ok ? round($kg) : null,
            'l100' => $kmd && $kmd > 0 ? round((float)$r['litri'] / $kmd * 100, 1) : null, 'odo' => isset($G[$r['data']]['odo']) ? (float)$G[$r['data']]['odo'] : null, 'cisterna' => $r['cn'], 'operatore' => $r['bn'], 'anomalie' => $r['anomalie'] !== '' ? explode(',', $r['anomalie']) : []];
        if ($r['km']) $prev = $r; $gpsDa = $r['data']; }
    json_out(['righe' => $o]);

case 'gas_bilancio':
    str_richiedi('str_gasolio'); $ci = (int)($_GET['cisterna'] ?? 0); della_azienda('gas_cisterne', $ci, 'Cisterna');
    json_out(gas_bilancio($ci, data_o_null($_GET['dal'] ?? '') ?? date('Y-01-01'), data_o_null($_GET['al'] ?? '') ?? date('Y-m-d')));

case 'gas_adempimento':
    str_richiedi('str_gasolio'); $az = AZ(); $t = (string)($_GET['tipo'] ?? ''); $anno = (int)($_GET['anno'] ?? date('Y')); $per = (int)($_GET['periodo'] ?? 0); $ci = (int)($_GET['cisterna'] ?? 0) ?: null;
    if ($t === 'accise') { if ($per < 1 || $per > 4) errore('Indica il trimestre.'); $d = gas_accise($az, $anno, $per); }
    elseif ($t === 'dogane') { if (!$ci) errore('Indica la cisterna.'); della_azienda('gas_cisterne', $ci, 'Cisterna'); $d = gas_dogane($ci, $anno); }
    elseif ($t === 'trento') $d = gas_trento($az, $anno);
    else errore('Adempimento non previsto.');
    $st = db()->prepare('SELECT id, stato, protocollo, inviata, note, creato, creato_da FROM gas_dichiarazioni WHERE azienda_id = ? AND tipo = ? AND anno = ? AND periodo = ? AND cisterna_id <=> ? ORDER BY id DESC'); $st->execute([$az, $t, $anno, $per, $ci]);
    json_out(['tipo' => $t, 'dati' => $d, 'salvate' => $st->fetchAll()]);

case 'gas_dich_salva':
    // fotografia dei dati inviati (bozza o inviata, con protocollo e data di invio)
    $u = str_richiedi('str_gasolio', 'M'); $in = input(); $az = AZ(); $pdo = db(); $t = (string)($in['tipo'] ?? ''); if (!in_array($t, ['accise', 'dogane', 'trento'], true)) errore('Adempimento non previsto.');
    $id = (int)($in['id'] ?? 0); if ($id) della_azienda('gas_dichiarazioni', $id, 'Dichiarazione');
    $ci = (int)($in['cisterna'] ?? 0) ?: null; if ($ci) della_azienda('gas_cisterne', $ci, 'Cisterna');
    $f = ['stato' => ($in['stato'] ?? '') === 'inviata' ? 'inviata' : 'bozza', 'protocollo' => testo($in['protocollo'] ?? '', 60, false, 'Protocollo'), 'inviata' => data_o_null($in['inviata'] ?? ''), 'note' => testo($in['note'] ?? '', 2000, false, 'Note'),
        'aggiornato' => gmdate('Y-m-d H:i:s'), 'aggiornato_da' => $u['username']];
    if (isset($in['dati'])) $f['dati'] = json_encode($in['dati'], JSON_UNESCAPED_UNICODE);
    if ($id) $pdo->prepare('UPDATE gas_dichiarazioni SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($f))) . ' WHERE id = ?')->execute(array_merge(array_values($f), [$id]));
    else { $f += ['azienda_id' => $az, 'tipo' => $t, 'anno' => (int)($in['anno'] ?? 0), 'periodo' => (int)($in['periodo'] ?? 0), 'cisterna_id' => $ci, 'creato' => gmdate('Y-m-d H:i:s'), 'creato_da' => $u['username']];
        $pdo->prepare('INSERT INTO gas_dichiarazioni (' . implode(', ', array_keys($f)) . ') VALUES (' . implode(', ', array_fill(0, count($f), '?')) . ')')->execute(array_values($f)); $id = (int)$pdo->lastInsertId(); }
    registra('gas_dich_salva', "$t #$id " . $f['stato']); json_out(['ok' => true, 'id' => $id]);

/* ---------- mezzi e attrezzature (anagrafiche della divisione Strade) ---------- */
case 'str_risorse':
    $u = str_richiedi();
    if (!puo($u, 'str_anagrafiche') && !puo($u, 'str_prestazioni') && !puo($u, 'str_programma') && !puo($u, 'str_mezzi_doc')) errore('Non hai accesso a mezzi e attrezzature.', 403);
    $out = []; $az = AZ(); personale_inizializza($az);
    foreach (['mezzi' => ['mezzi', 'mezzo'], 'attrezzature' => ['attrezzature', 'attrezzatura']] as $k => [$t, $g]) {
        $st = db()->prepare("SELECT x.*, (SELECT COUNT(*) FROM v_str_prest_righe r WHERE r." . ($g === 'mezzo' ? 'mezzo_id' : 'attrezzatura_id') . " = x.id) n FROM $t x WHERE x.azienda_id = ? AND " . in_div($t, 'x') . " ORDER BY x.codice"); $st->execute([$az]);
        $abil = []; foreach (db()->query("SELECT ref_id, tipo_id, categoria FROM str_risorsa_abilitazioni WHERE genere = '$g'") as $a) $abil[(int)$a['ref_id']][] = ['tipoId' => (int)$a['tipo_id'], 'categoria' => $a['categoria']];
        $ar = []; foreach (db()->query("SELECT ref_id, area_id FROM str_risorsa_aree WHERE genere = '$g'") as $a) $ar[(int)$a['ref_id']][] = (int)$a['area_id'];
        $out[$k] = array_map(fn($x) => sq_risorsa_json($x, $g, $abil[(int)$x['id']] ?? [], $ar[(int)$x['id']] ?? []), $st->fetchAll());
        if (tabella_esiste($t . '_amm')) {   // v170: dati di Project (categoria, titolo di possesso, centro di costo dell'officina), sola lettura
            $col = $g === 'mezzo' ? 'mezzo_id' : 'attrezzatura_id'; $P = [];
            foreach (db()->query("SELECT m.$col i, c.descrizione cat, p.descrizione pos, k.codice kc, k.descrizione kd, m.aggiornato FROM {$t}_amm m LEFT JOIN mezzi_classi c ON c.id = m.categoria_id LEFT JOIN mezzi_classi p ON p.id = m.possesso_id
                LEFT JOIN centri_costo k ON k.id = m.centro_costo_id") as $r) $P[(int)$r['i']] = ['categoria' => $r['cat'], 'possesso' => $r['pos'], 'centroCosto' => $r['kc'] ? $r['kc'] . ' ' . $r['kd'] : null, 'aggiornato' => $r['aggiornato']];
            foreach ($out[$k] as &$x) $x['prj'] = $P[$x['id']] ?? null; unset($x);
        }
    }
    $an = []; foreach (db()->query("SELECT mezzo_id, COUNT(*) n, MAX(fermo) f FROM str_anomalie WHERE azienda_id = $az AND stato <> 'risolta' AND mezzo_id IS NOT NULL GROUP BY mezzo_id") as $a) $an[(int)$a['mezzo_id']] = ['n' => (int)$a['n'], 'fermo' => (int)$a['f']];
    foreach ($out['mezzi'] as &$m) $m['anomalie'] = $an[$m['id']] ?? null; unset($m);
    $out['tipiDoc'] = array_map(fn($t) => ['id' => (int)$t['id'], 'nome' => $t['nome'], 'speciale' => $t['speciale']], db()->query('SELECT id, nome, speciale FROM str_doc_tipi WHERE azienda_id = ' . $az . " AND attivo = 1 AND speciale NOT IN ('assunzione', 'variazione', 'visita', 'ods') ORDER BY ordine")->fetchAll());
    $out['categoriePatente'] = STR_PATENTE_CAT;
    $out['capisquadra'] = array_map(fn($d) => ['id' => (int)$d['id'], 'nome' => $d['n']], db()->query('SELECT id, CONCAT(cognome, \' \', nome) n FROM v_dipendenti_strade WHERE azienda_id = ' . $az . " AND stato = 'in_forza' ORDER BY caposquadra DESC, cognome, nome")->fetchAll());
    $out['aree'] = array_map(fn($a) => ['id' => (int)$a['id'], 'nome' => $a['nome']], db()->query("SELECT a.id, a.nome FROM aree a JOIN divisioni d ON d.id = a.divisione_id WHERE d.azienda_id = $az AND d.codice = 'strade' AND a.attivo = 1 ORDER BY a.nome")->fetchAll());
    $out['campi'] = ['mezzo' => array_map(fn($d) => ['etichetta' => $d[0], 'tipo' => $d[1], 'gruppo' => $d[3]], SQ_CAMPI_MEZZO), 'attrezzatura' => array_map(fn($d) => ['etichetta' => $d[0], 'tipo' => $d[1], 'gruppo' => $d[3]], SQ_CAMPI_ATTR)];
    $out['stati'] = SQ_STATI_RISORSA; $out['areaUtente'] = $u['ruolo'] === 'admin' ? 0 : (int)($u['area_id'] ?? 0);
    json_out($out + ['modifica' => puo($u, 'str_anagrafiche', 'M')]);

case 'str_risorsa_salva':
    $u = str_richiedi('str_anagrafiche', 'M');
    $in = input(); $id = (int)($in['id'] ?? 0); $mz = ($in['genere'] ?? '') === 'mezzo'; $t = $mz ? 'mezzi' : 'attrezzature'; $g = $mz ? 'mezzo' : 'attrezzatura';
    $c = ['codice' => testo($in['codice'] ?? '', 40, true, 'Codice'), 'descrizione' => testo($in['descrizione'] ?? '', 200, true, 'Descrizione'), ($mz ? 'targa' : 'matricola') => strtoupper(testo($in[$mz ? 'targa' : 'matricola'] ?? '', $mz ? 20 : 60, false, $mz ? 'Targa' : 'Matricola')),
        'tipo' => testo($in['tipo'] ?? '', 80, false, 'Tipo'), 'note' => testo($in['note'] ?? '', 4000, false, 'Note'),
        'costo_orario' => numero_o_null($in['costoOrario'] ?? null, 'Costo orario', 99999),
        'stato' => isset(SQ_STATI_RISORSA[$in['stato'] ?? '']) ? $in['stato'] : 'in_forza', 'ubicazione' => testo($in['ubicazione'] ?? '', 255, false, 'Ubicazione')];
    $c['attivo'] = $c['stato'] === 'in_forza' && !empty($in['attivo']) ? 1 : 0;
    $area = (int)($in['areaId'] ?? 0) ?: null; if ($area && !db()->query("SELECT 1 FROM aree a JOIN divisioni d ON d.id = a.divisione_id WHERE a.id = $area AND d.azienda_id = " . AZ())->fetchColumn()) errore('Area non valida.'); $c['area_id'] = $area;
    foreach (sq_campi($g) as $k => $def) if (array_key_exists($k, (array)($in['campi'] ?? []))) $c[$k] = sq_valore($def, $in['campi'][$k]);
    if ($mz) {
        $c['furgone'] = empty($in['furgone']) ? 0 : 1; $cs = (int)($in['caposquadraId'] ?? 0) ?: null; if ($cs) della_azienda('dipendenti', $cs, 'Caposquadra'); $c['caposquadra_id'] = $cs;
        $pa = (int)($in['padreId'] ?? 0) ?: null; if ($pa) { if ($pa === $id) errore('Un mezzo non può essere montato su se stesso.'); della_azienda('mezzi', $pa, 'Mezzo su cui è montato'); } $c['padre_id'] = $pa;
        $por = []; foreach ((array)($in['portate'] ?? []) as $x) { $r = (float)str_replace(',', '.', (string)($x[0] ?? '')); $kg = (float)str_replace(',', '.', (string)($x[1] ?? '')); if ($r > 0 && $kg > 0) $por[] = [$r, $kg]; }
        usort($por, fn($a, $b) => $a[0] <=> $b[0]); $c['portate'] = $por ? json_encode($por) : null;
    }
    $st = db()->prepare("SELECT id FROM $t WHERE azienda_id = ? AND LOWER(codice) = LOWER(?) AND id <> ?"); $st->execute([AZ(), $c['codice'], $id]);
    if ($st->fetch()) errore('Codice già usato.');
    $pdo = db(); $pdo->beginTransaction();
    if ($id) { della_azienda($t, $id, $mz ? 'Mezzo' : 'Attrezzatura'); $sets = implode(', ', array_map(fn($k) => "$k = ?", array_keys($c)));
        $pdo->prepare("UPDATE $t SET $sets, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?")->execute(array_merge(array_values($c), [$u['username'], $id])); }
    else { $pdo->prepare("INSERT INTO $t (" . implode(', ', array_keys($c)) . ', aggiornato, aggiornato_da, azienda_id) VALUES (' . str_repeat('?, ', count($c)) . 'UTC_TIMESTAMP(), ?, ?)')->execute(array_merge(array_values($c), [$u['username'], AZ()])); $id = (int)$pdo->lastInsertId(); anag_div($t, $id, 'strade', AZ()); }
    if (isset($in['divisioni'])) anag_div_salva($t, $id, $in['divisioni'], AZ());
    // aree secondarie (decidono quali capi cantiere vedono il mezzo nella programmazione; la principale è compresa)
    if (isset($in['aree'])) { $pdo->prepare('DELETE FROM str_risorsa_aree WHERE genere = ? AND ref_id = ?')->execute([$g, $id]);
        foreach (array_unique(array_map('intval', (array)$in['aree'])) as $a) if ($a && $a !== $area && db()->query("SELECT 1 FROM aree a JOIN divisioni d ON d.id = a.divisione_id WHERE a.id = $a AND d.azienda_id = " . AZ())->fetchColumn())
            $pdo->prepare('INSERT IGNORE INTO str_risorsa_aree (genere, ref_id, area_id) VALUES (?, ?, ?)')->execute([$g, $id, $a]); }
    // abilitazioni documentali richieste a chi usa il mezzo o l'attrezzatura (verificate nei documenti prestazione e nella programmazione)
    if (isset($in['abilitazioni'])) { $pdo->prepare('DELETE FROM str_risorsa_abilitazioni WHERE genere = ? AND ref_id = ?')->execute([$g, $id]);
        foreach ((array)$in['abilitazioni'] as $a) { $tid = (int)($a['tipoId'] ?? 0); della_azienda('str_doc_tipi', $tid, 'Abilitazione');
            $pdo->prepare('INSERT IGNORE INTO str_risorsa_abilitazioni (genere, ref_id, tipo_id, categoria) VALUES (?, ?, ?, ?)')->execute([$g, $id, $tid, mb_substr(trim((string)($a['categoria'] ?? '')), 0, 10)]); } }
    $pdo->commit();
    registra('str_risorsa_salva', $g . ' ' . $c['codice']);
    json_out(['ok' => true, 'id' => $id]);

case 'str_risorsa_elimina':
    $u = str_richiedi('str_anagrafiche', 'M');
    $in = input(); $id = (int)($in['id'] ?? 0); $t = ($in['genere'] ?? '') === 'mezzo' ? 'mezzi' : 'attrezzature';
    della_azienda($t, $id, 'Elemento');
    verifica_eliminabile($t, $id, 'l\'elemento', 'segnalo come non attivo');
    db()->prepare("DELETE FROM $t WHERE id = ?")->execute([$id]);
    registra('str_risorsa_elimina', "$t $id");
    json_out(['ok' => true]);

/* ---------- documenti prestazione (uno o più per giorno e cantiere) ---------- */
case 'str_prestazioni':
    $u = str_richiedi('str_prestazioni', 'L');
    [$w, $p] = solo_area($u, 'k');
    $W = ["p.azienda_id = ?", $w]; $P = array_merge([AZ()], $p);
    if ($c = (int)($_GET['cantiere'] ?? 0)) { $W[] = 'p.cantiere_id = ?'; $P[] = $c; }
    if ($d = data_iso($_GET['dal'] ?? '', 'dal')) { $W[] = 'p.data >= ?'; $P[] = $d; }
    if ($d = data_iso($_GET['al'] ?? '', 'al')) { $W[] = 'p.data <= ?'; $P[] = $d; }
    if (($q = trim((string)($_GET['q'] ?? ''))) !== '') { $W[] = '(k.codice LIKE ? OR k.descrizione LIKE ? OR k.codice_committente LIKE ? OR p.descrizione LIKE ?)'; array_push($P, "%$q%", "%$q%", "%$q%", "%$q%"); }
    $st = db()->prepare("SELECT p.*, k.codice k_codice, k.descrizione k_desc,
        (SELECT COALESCE(SUM(quantita), 0) FROM v_str_prest_righe r WHERE r.prestazione_id = p.id AND r.tipo = 'personale') ore_personale,
        (SELECT COALESCE(SUM(quantita), 0) FROM v_str_prest_righe r WHERE r.prestazione_id = p.id AND r.tipo = 'mezzo') ore_mezzi,
        (SELECT COALESCE(SUM(quantita), 0) FROM v_str_prest_righe r WHERE r.prestazione_id = p.id AND r.tipo = 'attrezzatura') ore_attr,
        (SELECT COUNT(*) FROM v_str_prest_righe r WHERE r.prestazione_id = p.id AND r.tipo IN ('materiale', 'noleggio')) n_mat
        FROM v_str_prestazioni p JOIN v_cantieri_strade k ON k.id = p.cantiere_id WHERE " . implode(' AND ', $W) . ' ORDER BY p.data DESC, p.id DESC LIMIT 500');
    $st->execute($P);
    json_out(['prestazioni' => array_map(fn($x) => str_prestazione_json($x), $st->fetchAll()), 'modifica' => puo($u, 'str_prestazioni', 'M')]);

case 'str_prestazione':
    $u = str_richiedi('str_prestazioni', 'L');
    $id = (int)($_GET['id'] ?? 0);
    $tab = [];
    if (!empty($_GET['tabelle'])) {
        $az = AZ();
        [$wd, $pd] = str_dip_filtro($u); $sd = db()->prepare("SELECT d.id, CONCAT(d.cognome, ' ', d.nome) nominativo FROM v_dipendenti_strade d WHERE d.azienda_id = ? AND d.stato = 'in_forza' AND $wd ORDER BY d.cognome, d.nome"); $sd->execute(array_merge([$az], $pd));
        $tab['dipendenti'] = $sd->fetchAll();
        $tab['mezzi'] = db()->query("SELECT id, codice, descrizione, targa FROM mezzi x WHERE azienda_id = $az AND attivo = 1 AND " . in_div('mezzi', 'x') . " ORDER BY codice")->fetchAll();
        $tab['attrezzature'] = db()->query("SELECT id, codice, descrizione FROM attrezzature x WHERE azienda_id = $az AND attivo = 1 AND " . in_div('attrezzature', 'x') . " ORDER BY codice")->fetchAll();
        $tab['articoli'] = db()->query("SELECT id, codice, descrizione, um FROM articoli a WHERE azienda_id = $az AND attivo = 1 AND movimenta = 1 AND " . in_div('articoli', 'a') . " ORDER BY codice")->fetchAll();
        $tab['fornitori'] = db()->query("SELECT id, ragione_sociale nome FROM fornitori f WHERE azienda_id = $az AND attivo = 1 AND " . in_div('fornitori', 'f') . " ORDER BY ragione_sociale")->fetchAll();
        $tab['furgoni'] = db()->query("SELECT id, codice, descrizione, targa, caposquadra_id FROM mezzi x WHERE azienda_id = $az AND attivo = 1 AND furgone = 1 AND " . in_div('mezzi', 'x') . "  ORDER BY codice")->fetchAll();
        $tab['io'] = (int)db()->query('SELECT id FROM v_dipendenti_strade WHERE utente_id = ' . (int)$u['id'] . ' LIMIT 1')->fetchColumn();
    }
    json_out(['prestazione' => $id ? str_prestazione_json(str_prestazione_visibile($u, $id), true) : null, 'tabelle' => $tab, 'modifica' => puo($u, 'str_prestazioni', 'M')]);

case 'str_prestazione_salva':
    json_out(str_prestazione_scrivi(str_richiedi('str_prestazioni', 'M'), input()));

case 'str_prestazione_meteo':
    $u = str_richiedi('str_prestazioni', 'M');
    $p = str_prestazione_visibile($u, (int)(input()['id'] ?? 0));
    $err = str_prestazione_meteo((int)$p['id'], $u['username']);
    json_out(['ok' => $err === '', 'meteoErrore' => $err]);

case 'str_prestazione_elimina':
    $u = str_richiedi('str_prestazioni', 'M');
    $p = str_prestazione_visibile($u, (int)(input()['id'] ?? 0));
    foreach (db()->query("SELECT h.id, t.codice, h.anno, h.numero FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id WHERE h.prestazione_id = {$p['id']} AND h.stato <> 'annullato'")->fetchAll() as $h) {
        try { md_annulla((int)$h['id'], $u['username']); } catch (Throwable $e) { errore("Il magazzino ha già registrato il rientro di {$h['codice']} {$h['anno']}/{$h['numero']}: il documento prestazione non si elimina."); } }
    elimina_allegati('str_prest', (int)$p['id']);
    db()->prepare("DELETE FROM str_movimenti WHERE doc_tipo = 'prestazione' AND doc_id = ?")->execute([$p['id']]);
    db()->prepare('DELETE FROM md_teste WHERE id = (SELECT testa_id FROM str_prestazioni WHERE id = ?)')->execute([$p['id']]);
    registra('str_prestazione_elimina', str_prest_numero($p));
    json_out(['ok' => true]);

/* ---------- costi orari per mese (dipendenti, mezzi, attrezzature) ---------- */
case 'str_tariffe':
    $u = str_richiedi('str_tariffe', 'L');
    $g = (string)($_GET['genere'] ?? 'dipendente'); if (!in_array($g, ['dipendente', 'mezzo', 'attrezzatura'], true)) errore('Tipo non valido.');
    $anno = max(2000, min(2100, (int)($_GET['anno'] ?? gmdate('Y')))); $az = AZ(); $tutti = !empty($_GET['tutti']);
    $col = ['dipendente' => 'dipendente_id', 'mezzo' => 'mezzo_id', 'attrezzatura' => 'attrezzatura_id'][$g];
    $usati = "EXISTS (SELECT 1 FROM v_str_prest_righe r JOIN v_str_prestazioni p ON p.id = r.prestazione_id WHERE r.$col = x.id AND YEAR(p.data) = $anno) OR EXISTS (SELECT 1 FROM v_costi_orari c WHERE c.azienda_id = $az AND c.genere = '$g' AND c.ref_id = x.id AND c.anno = $anno)";
    $sql = ['dipendente' => "SELECT x.id, CONCAT(x.cognome, ' ', x.nome) nome, x.stato = 'in_forza' attivo FROM v_dipendenti_strade x WHERE x.azienda_id = $az", 'mezzo' => "SELECT x.id, CONCAT(x.codice, ' · ', x.descrizione) nome, x.attivo FROM mezzi x WHERE x.azienda_id = $az",
        'attrezzatura' => "SELECT x.id, CONCAT(x.codice, ' · ', x.descrizione) nome, x.attivo FROM attrezzature x WHERE x.azienda_id = $az"][$g] . ($tutti ? ($g === 'dipendente' ? " AND x.stato = 'in_forza'" : ' AND x.attivo = 1') : " AND ($usati)") . ' ORDER BY nome';
    $R = [];
    foreach (db()->query($sql) as $x) $R[(int)$x['id']] = ['id' => (int)$x['id'], 'nome' => $x['nome'], 'costi' => array_fill(0, 12, null)];
    $st = db()->prepare("SELECT ref_id, mese, costo FROM v_costi_orari WHERE azienda_id = ? AND genere = ? AND anno = ?"); $st->execute([$az, $g, $anno]);
    foreach ($st as $c) if (isset($R[(int)$c['ref_id']])) $R[(int)$c['ref_id']]['costi'][(int)$c['mese'] - 1] = (float)$c['costo'];
    json_out(['righe' => array_values($R), 'modifica' => puo($u, 'str_tariffe', 'M')]);

case 'str_tariffe_salva':
    $u = str_richiedi('str_tariffe', 'M');
    $in = input(); $g = (string)($in['genere'] ?? ''); if (!in_array($g, ['dipendente', 'mezzo', 'attrezzatura'], true)) errore('Tipo non valido.');
    $anno = (int)($in['anno'] ?? 0); if ($anno < 2000 || $anno > 2100) errore('Anno non valido.');
    $tab = ['dipendente' => 'dipendenti', 'mezzo' => 'mezzi', 'attrezzatura' => 'attrezzature'][$g];
    $pdo = db(); $pdo->beginTransaction(); $n = 0; $ok = [];
    $ins = $pdo->prepare("INSERT INTO costi (azienda_id, genere, ref_id, tipo, anno, mese, costo, aggiornato, aggiornato_da) VALUES (?, ?, ?, 'orario', ?, ?, ?, UTC_TIMESTAMP(), ?) ON DUPLICATE KEY UPDATE costo = VALUES(costo), aggiornato = VALUES(aggiornato), aggiornato_da = VALUES(aggiornato_da)");
    $del = $pdo->prepare("DELETE FROM costi WHERE azienda_id = ? AND genere = ? AND ref_id = ? AND tipo = 'orario' AND anno = ? AND mese = ?");
    foreach ((array)($in['celle'] ?? []) as $c) {
        $rid = (int)($c['refId'] ?? 0); $m = (int)($c['mese'] ?? 0); if ($m < 1 || $m > 12 || !$rid) continue;
        if (!isset($ok[$rid])) { della_azienda($tab, $rid, 'Elemento'); $ok[$rid] = 1; }
        $v = numero_o_null($c['costo'] ?? null, 'Costo orario', 99999);
        if ($v === null) $del->execute([AZ(), $g, $rid, $anno, $m]); else { if ($v < 0) errore('Il costo orario non può essere negativo.'); $ins->execute([AZ(), $g, $rid, $anno, $m, $v, $u['username']]); }
        $n++;
    }
    $pdo->commit();
    registra('str_tariffe_salva', "$g $anno: $n celle");
    json_out(['ok' => true, 'celle' => $n]);

/* ---------- vista del capo cantiere: costi, contabilità sulle voci di elenco prezzi, costi/ricavi ---------- */
case 'str_costi_cantieri':
    $u = str_richiedi('str_costi', 'L');
    [$w, $p] = solo_area($u, 'k');
    $q = trim((string)($_GET['q'] ?? '')); $con = !empty($_GET['conCosti']);
    $W = ['k.azienda_id = ?', $w]; $P = array_merge([AZ()], $p);
    if ($q !== '') { $W[] = '(k.codice LIKE ? OR k.descrizione LIKE ? OR k.codice_committente LIKE ? OR o.codice_committente LIKE ?)'; array_push($P, "%$q%", "%$q%", "%$q%", "%$q%"); }
    if ($con) $W[] = '(EXISTS (SELECT 1 FROM v_str_prestazioni x WHERE x.cantiere_id = k.id) OR EXISTS (SELECT 1 FROM str_contabilita x WHERE x.cantiere_id = k.id))';
    $st = db()->prepare("SELECT k.id, k.codice, k.descrizione, k.codice_committente, c.ragione_sociale comm, o.codice_committente odl_cli,
        (SELECT COUNT(DISTINCT x.data) FROM v_str_prestazioni x WHERE x.cantiere_id = k.id) giorni, (SELECT MAX(x.data) FROM v_str_prestazioni x WHERE x.cantiere_id = k.id) ultima
        FROM v_cantieri_strade k JOIN clienti c ON c.id = k.committente_id LEFT JOIN str_odl o ON o.id = k.odl_id WHERE " . implode(' AND ', $W) . ' ORDER BY ultima IS NULL, ultima DESC, k.codice LIMIT 300');
    $st->execute($P);
    json_out(['cantieri' => array_map(fn($k) => ['id' => (int)$k['id'], 'codice' => $k['codice'], 'descrizione' => $k['descrizione'], 'codiceCommittente' => $k['codice_committente'], 'odlCliente' => $k['odl_cli'] ?? '',
        'committente' => $k['comm'], 'giorni' => (int)$k['giorni'], 'ultima' => $k['ultima'] ?? ''], $st->fetchAll())]);

case 'str_costi_cantiere':
    // date del cantiere con costi o contabilità, con i totali del giorno; listino valido per il cantiere
    $u = str_richiedi('str_costi', 'L');
    $k = str_cantiere_visibile($u, (int)($_GET['id'] ?? 0));
    $date = []; $VAL = db()->query("SELECT data, 1 FROM str_cont_giorni WHERE cantiere_id = {$k['id']}")->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach (db()->query("SELECT DISTINCT data FROM v_str_prestazioni WHERE cantiere_id = {$k['id']} UNION SELECT DISTINCT data FROM str_contabilita WHERE cantiere_id = {$k['id']} ORDER BY data DESC") as $d) {
        $c = str_costi_cantiere((int)$k['id'], $d['data']);
        $date[] = ['data' => $d['data'], 'costi' => $c['totaleCosti'], 'ricavi' => $c['ricavi'], 'ore' => $c['costi']['personale']['quantita'], 'mancanti' => $c['costiMancanti'], 'validata' => isset($VAL[$d['data']]) ? 1 : 0];
    }
    $l = str_listino_cantiere($k); $voci = [];
    if ($l) { $st = db()->prepare('SELECT v.id, v.codice, v.descrizione, v.um, r.prezzo FROM listino_righe r JOIN str_voci v ON v.id = r.articolo_id WHERE r.listino_id = ? AND v.attivo = 1 ORDER BY v.codice'); $st->execute([$l['id']]);
        $voci = array_map(fn($v) => ['id' => (int)$v['id'], 'codice' => $v['codice'], 'descrizione' => $v['descrizione'], 'um' => $v['um'], 'prezzo' => (float)$v['prezzo']], $st->fetchAll()); }
    $liv = [];
    foreach (STR_TABELLE as $tp => $tab) if ($k[$tp . '_id']) { $x = db()->query("SELECT codice, descrizione, codice_committente FROM $tab WHERE id = " . (int)$k[$tp . '_id'])->fetch(); if ($x) $liv[] = ['tipo' => $tp, 'codice' => $x['codice'], 'descrizione' => $x['descrizione'], 'codiceCommittente' => $x['codice_committente']]; }
    json_out(['cantiere' => ['id' => (int)$k['id'], 'codice' => $k['codice'], 'descrizione' => $k['descrizione'], 'codiceCommittente' => $k['codice_committente'], 'livelli' => $liv],
        'date' => $date, 'listino' => $l ? ['id' => (int)$l['id'], 'codice' => $l['codice'], 'nome' => $l['nome'], 'ribasso' => (float)$l['ribasso'], 'da' => LIVELLI_STR[$l['da_tipo']] . ' ' . $l['da_codice']] : null,
        'voci' => $voci, 'modifica' => puo($u, 'str_costi', 'M'), 'documenti' => md_cantiere_riepilogo(AZ(), (int)$k['id']) + ['importoStimato' => $k['importo_stimato'] === null ? null : (float)$k['importo_stimato']]]);

case 'str_costi_giorno':
    $u = str_richiedi('str_costi', 'L');
    $k = str_cantiere_visibile($u, (int)($_GET['id'] ?? 0));
    $data = data_iso($_GET['data'] ?? '', 'data'); $al = str_costi_al($data, $_GET['al'] ?? '');
    $R = str_costi_cantiere((int)$k['id'], $data ?: null, $al) + ['data' => $data ?: '', 'al' => $al ?? ''];
    if ($data && !$al) {   // righe di costo contabilizzate (in questa contabilità e nelle altre), costi non contabilizzati dei giorni precedenti, stato della validazione
        $M = cont_mappa((int)$k['id']); cont_annota($R['costi'], $M, $data);
        $R['precedenti'] = !empty($_GET['prec']) ? cont_precedenti((int)$k['id'], $data, $M) : null;
        $R['validata'] = cont_validata((int)$k['id'], $data);
        $R['salAperti'] = array_map(fn($h) => ['id' => (int)$h['id'], 'numero' => 'CON ' . $h['anno'] . '/' . $h['numero'], 'sal' => (int)$h['sal_numero'], 'aq' => $h['aqc'], 'att' => $h['attc'] ?? '', 'stato' => $h['stato']],
            db()->query("SELECT h.id, h.anno, h.numero, h.sal_numero, h.stato, aq.codice aqc, att.codice attc FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id JOIN str_accordi_quadro aq ON aq.id = h.aq_id LEFT JOIN str_attuativi att ON att.id = h.att_id
                WHERE h.azienda_id = " . AZ() . " AND t.codice = 'CON' AND h.stato IN ('confermato', 'parziale') AND h.cliente_id = " . (int)$k['committente_id'] . " ORDER BY h.sal_numero DESC, h.id DESC LIMIT 30")->fetchAll());
    }
    json_out($R);

case 'str_costi_data':
    // cantieri con costi (documenti prestazione, ore scelte) o contabilità in un giorno, con i totali e lo stato della contabilità
    $u = str_richiedi('str_costi', 'L');
    $data = data_iso($_GET['data'] ?? '', 'data') ?: errore('Scegli il giorno.'); $al = str_costi_al($data, $_GET['al'] ?? ''); $fine = $al ?? $data;
    [$w, $p] = solo_area($u, 'k');
    $st = db()->prepare("SELECT k.id, k.codice, k.descrizione, k.codice_committente, c.ragione_sociale comm FROM v_cantieri_strade k JOIN clienti c ON c.id = k.committente_id WHERE k.azienda_id = ? AND $w
        AND (EXISTS (SELECT 1 FROM v_str_prestazioni x WHERE x.cantiere_id = k.id AND x.data BETWEEN ? AND ?) OR EXISTS (SELECT 1 FROM str_contabilita x WHERE x.cantiere_id = k.id AND x.data BETWEEN ? AND ?) OR EXISTS (SELECT 1 FROM str_ore_scelte x WHERE x.cantiere_id = k.id AND x.data BETWEEN ? AND ?))
        ORDER BY k.codice LIMIT 300");
    $st->execute(array_merge([AZ()], $p, [$data, $fine, $data, $fine, $data, $fine]));
    $L = [];
    foreach ($st->fetchAll() as $k) { $c = str_costi_cantiere((int)$k['id'], $data, $al); $v = (int)db()->query("SELECT COUNT(*) FROM str_cont_giorni WHERE cantiere_id = {$k['id']} AND data BETWEEN " . db()->quote($data) . ' AND ' . db()->quote($fine))->fetchColumn();
        $L[] = ['id' => (int)$k['id'], 'codice' => $k['codice'], 'descrizione' => $k['descrizione'], 'committente' => $k['comm'], 'codiceCommittente' => $k['codice_committente'], 'costi' => $c['totaleCosti'], 'ricavi' => $c['ricavi'],
            'ore' => $c['costi']['personale']['quantita'], 'mancanti' => $c['costiMancanti'], 'contabilita' => count($c['contabilita']), 'validata' => $v]; }
    json_out(['data' => $data, 'al' => $al ?? '', 'cantieri' => $L]);

case 'str_contabilita_valida':
    // valida la contabilità del giorno: numero SAL, accordo quadro e attuativo (devono essere quelli del cantiere) → documento Contabilità
    $u = str_richiedi('str_costi', 'M');
    $in = input(); $k = str_cantiere_visibile($u, (int)($in['cantiereId'] ?? 0));
    $data = data_iso($in['data'] ?? '', 'data') ?: errore('Scegli il giorno.');
    $pdo = db(); $pdo->beginTransaction();
    $r = cont_valida($k, $data, (int)($in['sal'] ?? 0), (string)($in['aq'] ?? ''), (string)($in['att'] ?? ''), $u['username']);
    $pdo->commit(); registra('str_contabilita_valida', "cantiere {$k['codice']} $data → {$r['numero']}"); json_out(['ok' => true] + $r);

case 'str_contabilita_riapri':
    $u = str_richiedi('str_costi', 'M');
    $in = input(); $k = str_cantiere_visibile($u, (int)($in['cantiereId'] ?? 0));
    $data = data_iso($in['data'] ?? '', 'data') ?: errore('Scegli il giorno.');
    $pdo = db(); $pdo->beginTransaction(); cont_riapri((int)$k['id'], $data, $u['username']); $pdo->commit();
    registra('str_contabilita_riapri', "cantiere {$k['codice']} $data"); json_out(['ok' => true]);

case 'str_contabilita_salva':
    // righe di contabilità del cantiere in un giorno (sostituiscono quelle esistenti): voce dell'elenco prezzi e quantità; prezzo e ribasso dal listino del cantiere
    $u = str_richiedi('str_costi', 'M');
    $in = input(); $k = str_cantiere_visibile($u, (int)($in['cantiereId'] ?? 0));
    $data = data_iso($in['data'] ?? '', 'data'); if (!$data) errore('Scegli il giorno.');
    $l = str_listino_cantiere($k);
    if (cont_validata((int)$k['id'], $data)) errore('La contabilità di questo giorno è validata: per modificarla riaprila.');
    $pdo = db(); $pdo->beginTransaction();
    // righe di costo contabilizzate in questa contabilità (quantità non oltre il residuo)
    if (isset($in['costi'])) {
        $M = cont_mappa((int)$k['id']); $Q = []; $ok = [];
        $pdo->prepare('DELETE FROM str_cont_costi WHERE cantiere_id = ? AND cont_data = ?')->execute([$k['id'], $data]);
        $insC = $pdo->prepare('INSERT INTO str_cont_costi (azienda_id, cantiere_id, cont_data, costo_data, chiave, descrizione, quantita, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)');
        foreach ((array)$in['costi'] as $c) {
            $q = round((float)($c['quantita'] ?? 0), 3); $ch = (string)($c['chiave'] ?? ''); $cd = data_iso($c['costoData'] ?? '', 'data del costo'); if ($q <= 0 || $ch === '' || !$cd) continue;
            if ($cd > $data) errore('Non si contabilizzano costi di giorni successivi alla contabilità.');
            if (!isset($Q[$cd])) { $Q[$cd] = []; foreach (str_costi_cantiere((int)$k['id'], $cd)['costi'] as $X) foreach ($X['righe'] as $r) if (!empty($r['chiave'])) $Q[$cd][$r['chiave']] = [(float)$r['quantita'], $r['nome']]; }
            if (!isset($Q[$cd][$ch])) continue;
            $E = $M[$ch] ?? []; unset($E[$data]); $res = $Q[$cd][$ch][0] - array_sum($E);
            if ($q > $res + 0.0005) errore('«' . $Q[$cd][$ch][1] . '»: la quantità contabilizzata (' . str_replace('.', ',', (string)$q) . ') supera il residuo (' . str_replace('.', ',', (string)round($res, 3)) . ').');
            if (isset($ok[$ch])) continue; $ok[$ch] = 1;
            $insC->execute([AZ(), $k['id'], $data, $cd, $ch, mb_substr((string)$Q[$cd][$ch][1], 0, 255), $q, $u['username']]);
        }
    }
    $pdo->prepare('DELETE FROM str_contabilita WHERE cantiere_id = ? AND data = ?')->execute([$k['id'], $data]);
    $ins = $pdo->prepare('INSERT INTO str_contabilita (azienda_id, cantiere_id, data, voce_id, quantita, prezzo, ribasso, listino_id, note, ordine, origine, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)');
    $pz = $l ? $pdo->prepare('SELECT prezzo FROM listino_righe WHERE listino_id = ? AND articolo_id = ?') : null;
    foreach ((array)($in['righe'] ?? []) as $i => $r) {
        $v = (int)($r['voceId'] ?? 0); della_azienda('str_voci', $v, 'Voce');
        $q = numero_o_null($r['quantita'] ?? null, 'Quantità', 99999999); if (!$q) continue;
        $prezzo = null; if ($pz) { $pz->execute([$l['id'], $v]); $x = $pz->fetchColumn(); if ($x !== false) $prezzo = (float)$x; }
        if ($prezzo === null) $prezzo = numero_o_null($r['prezzo'] ?? null, 'Prezzo', 99999999) ?? errore('La voce non è nel listino del cantiere: indica il prezzo.');
        $ins->execute([AZ(), $k['id'], $data, $v, $q, $prezzo, $l ? (float)$l['ribasso'] : 0, $l['id'] ?? null, testo($r['note'] ?? '', 255, false, 'Note'), $i, in_array($r['origine'] ?? '', ['manuale', 'ai', 'storico'], true) ? $r['origine'] : 'manuale', $u['username']]);
    }
    $pdo->commit();
    registra('str_contabilita_salva', "cantiere {$k['codice']} $data");
    json_out(['ok' => true]);

/* ---------- personale della divisione Strade ---------- */
case 'str_pers_dati':
    $u = pers_richiedi('str_personale', 'L'); $az = AZ(); personale_inizializza($az); str_dip_stati_giro();
    $sens = puo($u, 'str_dip_sensibili');
    $tipi = array_map(fn($t) => ['id' => (int)$t['id'], 'categoriaId' => (int)($t['categoria_id'] ?? 0), 'inApp' => (int)($t['in_app'] ?? 0), 'codice' => $t['codice'], 'nome' => $t['nome'], 'gruppo' => $t['gruppo'], 'speciale' => $t['speciale'], 'campi' => array_values(array_filter(explode(',', $t['campi']))),
        'validitaMesi' => $t['validita_mesi'] === null ? null : (int)$t['validita_mesi'], 'rinnovo' => $t['rinnovo'] ?? 'nuovo', 'occorrente' => $t['occorrente'] ?? '', 'sensibile' => (int)$t['sensibile'], 'inRiepilogo' => (int)$t['in_riepilogo'], 'ordine' => (int)$t['ordine'], 'attivo' => (int)$t['attivo']],
        db()->query("SELECT * FROM str_doc_tipi WHERE azienda_id = $az ORDER BY ordine, nome")->fetchAll());
    $vis = array_column(array_filter($tipi, fn($t) => $sens || !$t['sensibile']), 'id');
    $tab = []; foreach (db()->query("SELECT t.id, t.tipo, t.valore, t.codice, t.attivo, cl.lingua FROM str_tabelle t LEFT JOIN cittadinanze_lingue cl ON cl.cittadinanza_id = t.id WHERE t.azienda_id = $az ORDER BY t.tipo, t.ordine, t.valore") as $r)
        $tab[$r['tipo']][] = ['id' => (int)$r['id'], 'valore' => $r['valore'], 'codice' => $r['codice'], 'attivo' => (int)$r['attivo']] + ($r['tipo'] === 'cittadinanza' ? ['lingua' => $r['lingua'] ?? ''] : []);
    $allog = array_map(fn($a) => ['id' => (int)$a['id'], 'nome' => $a['nome'], 'indirizzo' => $a['indirizzo'], 'posti' => $a['posti'] === null ? null : (int)$a['posti'], 'note' => $a['note'] ?? '', 'attivo' => (int)$a['attivo']],
        db()->query("SELECT * FROM str_alloggi WHERE azienda_id = $az ORDER BY nome")->fetchAll());
    $ccnl = [];
    foreach (db()->query("SELECT c.*, (SELECT COUNT(*) FROM allegati a WHERE a.tipo = 'str_ccnl' AND a.ref_id = c.id) n_all FROM str_ccnl c WHERE c.azienda_id = $az ORDER BY c.nome, c.variante") as $c)
        $ccnl[] = ['id' => (int)$c['id'], 'nome' => $c['nome'], 'variante' => $c['variante'], 'note' => $c['note'] ?? '', 'attivo' => (int)$c['attivo'], 'nAllegati' => (int)$c['n_all'],
            'livelli' => array_map(fn($l) => ['id' => (int)$l['id'], 'livello' => $l['livello'], 'qualifica' => $l['qualifica'], 'descrizione' => $l['descrizione']], db()->query('SELECT * FROM str_ccnl_livelli WHERE ccnl_id = ' . (int)$c['id'] . ' ORDER BY ordine, livello, qualifica')->fetchAll())];
    [$w, $p] = str_dip_filtro($u); $sv = (string)($_GET['stato'] ?? 'in_forza'); $stato = $sv === 'tutti' ? '' : " AND d.stato = " . db()->quote(isset(STR_DIP_STATI[$sv]) ? $sv : 'in_forza');
    $st = db()->prepare("SELECT d.*, (SELECT GROUP_CONCAT(area_id) FROM str_dip_aree x WHERE x.dipendente_id = d.id) aree FROM " . pers_vista() . " d WHERE d.azienda_id = ? AND $w$stato ORDER BY d.cognome, d.nome"); $st->execute(array_merge([$az], $p));
    $dip = []; $ids = [];
    $nasc = str_dip_campi_nascosti($u);
    foreach ($st as $d) { $ids[] = (int)$d['id']; $dip[(int)$d['id']] = str_dip_json($d, $nasc) + ['docs' => []]; }
    if ($ids && $vis) {
        $q = db()->query('SELECT d.*, (SELECT COUNT(*) FROM allegati a WHERE a.tipo = \'str_dipdoc\' AND a.ref_id = d.id) n_all FROM v_str_dip_doc d WHERE d.dipendente_id IN (' . implode(',', $ids) . ') AND d.tipo_id IN (' . implode(',', $vis) . ') ORDER BY d.dipendente_id, COALESCE(d.data, d.scadenza), d.id');
        foreach ($q as $x) $dip[(int)$x['dipendente_id']]['docs'][] = str_dipdoc_json($x);
    }
    $aq = db()->query("SELECT id, codice, descrizione, codice_committente FROM str_accordi_quadro WHERE azienda_id = $az ORDER BY codice")->fetchAll();
    $att = db()->query("SELECT id, codice, descrizione, codice_committente, aq_id FROM str_attuativi WHERE azienda_id = $az ORDER BY codice")->fetchAll();
    json_out(['tipi' => $tipi, 'tabelle' => $tab, 'lingue' => app_lingue_elenco(), 'nomiTabelle' => STR_TABELLE_PERS, 'alloggi' => $allog, 'ccnl' => $ccnl, 'aree' => aree_divisione((int)(divisione_corrente()['id'] ?? 0)),
        'dipendenti' => array_values($dip), 'tipiContratto' => STR_TIPI_CONTRATTO, 'categoriePatente' => STR_PATENTE_CAT,
        'aq' => array_map(fn($x) => ['id' => (int)$x['id'], 'codice' => $x['codice'], 'descrizione' => $x['descrizione'], 'cliente' => $x['codice_committente']], $aq),
        'att' => array_map(fn($x) => ['id' => (int)$x['id'], 'codice' => $x['codice'], 'descrizione' => $x['descrizione'], 'cliente' => $x['codice_committente'], 'aqId' => (int)($x['aq_id'] ?? 0)], $att),
        'utenti' => array_map(fn($x) => ['id' => (int)$x['id'], 'nome' => $x['nome'] . ' (' . $x['username'] . ')'], db()->query("SELECT u.id, u.username, u.nome FROM utenti u JOIN utenti_aziende a ON a.utente_id = u.id WHERE a.azienda_id = $az AND u.attivo = 1 ORDER BY u.nome")->fetchAll()),
        'campi' => array_map(fn($k, $v) => ['k' => $k, 'nome' => $v[0]], array_keys(STR_DIP_CAMPI), STR_DIP_CAMPI), 'campiSensibili' => str_dip_campi_sensibili($az), 'campiNascosti' => $nasc,
        'modifica' => puo($u, 'str_personale', 'M'), 'sensibili' => $sens, 'areaUtente' => $u['ruolo'] === 'admin' || $u['area_id'] === null ? 0 : (int)$u['area_id']]);

case 'str_dip':
    $u = pers_richiedi('str_personale', 'L');
    $d = str_dip_visibile($u, (int)($_GET['id'] ?? 0)); $sens = puo($u, 'str_dip_sensibili');
    $d['aree'] = implode(',', db()->query('SELECT area_id FROM str_dip_aree WHERE dipendente_id = ' . (int)$d['id'])->fetchAll(PDO::FETCH_COLUMN));
    $q = db()->prepare('SELECT x.*, (SELECT COUNT(*) FROM allegati a WHERE a.tipo = \'str_dipdoc\' AND a.ref_id = x.id) n_all FROM v_str_dip_doc x JOIN str_doc_tipi t ON t.id = x.tipo_id WHERE x.dipendente_id = ?' . ($sens ? '' : ' AND t.sensibile = 0') . ' ORDER BY t.ordine, COALESCE(x.data, x.scadenza) DESC, x.id DESC');
    $q->execute([$d['id']]); $docs = array_map('str_dipdoc_json', $q->fetchAll());
    if ($docs) {   // storico delle date dei documenti che si aggiornano
        $R = []; foreach (db()->query('SELECT * FROM str_dip_doc_rinnovi WHERE doc_id IN (' . implode(',', array_column($docs, 'id')) . ') ORDER BY COALESCE(scadenza, data) DESC, id DESC') as $r)
            $R[(int)$r['doc_id']][] = ['id' => (int)$r['id'], 'data' => $r['data'] ?? '', 'scadenza' => $r['scadenza'] ?? '', 'prevista' => $r['prevista'] ?? '', 'numero' => $r['numero'], 'ore' => $r['ore'] === null ? null : (float)$r['ore'],
                'livello' => $r['livello'], 'stato' => $r['stato'], 'registrato' => $r['registrato'], 'registratoDa' => $r['registrato_da']];
        foreach ($docs as &$x) $x['rinnovi'] = $R[$x['id']] ?? []; unset($x);
    }
    $prj = null;   // v170: dati di Project (sede, date, costi orari: i costi solo a chi vede gli importi)
    if (tabella_esiste('dipendenti_amm') && ($r = db()->query('SELECT m.*, v.codice vc, v.descrizione vd FROM dipendenti_amm m LEFT JOIN voci_spesa v ON v.id = m.voce_spesa_id WHERE m.dipendente_id = ' . (int)$d['id'])->fetch())) {
        $imp = puo($u, 'str_importi');
        $prj = ['sede' => $r['sede'], 'assunzione' => $r['assunzione'] ?? '', 'cessazione' => $r['cessazione'] ?? '', 'aggiornato' => $r['aggiornato']]
            + ($imp ? ['costoOrario' => $r['costo_orario'] === null ? null : (float)$r['costo_orario'], 'costoNotturno' => $r['costo_notturno'] === null ? null : (float)$r['costo_notturno'], 'voceSpesa' => $r['vc'] ? $r['vc'] . ' ' . $r['vd'] : null] : []);
    }
    json_out(['dipendente' => str_dip_json($d, str_dip_campi_nascosti($u)) + ['docs' => $docs, 'statoDaDate' => str_dip_stato_da_date((int)$d['id']) ? 1 : 0, 'prj' => $prj]]);

case 'str_dip_salva':
    $u = pers_richiedi('str_personale', 'M');
    $in = input(); $id = (int)($in['id'] ?? 0); $az = AZ();
    $t = function ($k, $tipo) use ($in, $az) { $v = (int)($in[$k] ?? 0); if (!$v) return null; $s = db()->prepare('SELECT 1 FROM str_tabelle WHERE id = ? AND azienda_id = ? AND tipo = ?'); $s->execute([$v, $az, $tipo]); if (!$s->fetch()) errore('Valore non valido.'); return $v; };
    $cf = strtoupper(preg_replace('/\s/', '', (string)($in['codiceFiscale'] ?? '')));
    if ($cf !== '' && !cf_valido($cf)) errore('Codice fiscale non valido.');
    $div = (int)(divisione_corrente()['id'] ?? 0);
    $aree = array_values(array_unique(array_filter(array_map(fn($a) => area_della_divisione($a, $div), (array)($in['aree'] ?? [])))));
    $area = area_della_divisione($in['areaId'] ?? 0, $div); if ($area && !in_array($area, $aree, true)) $aree[] = $area;
    if ($u['ruolo'] !== 'admin' && $u['area_id'] !== null && !in_array((int)$u['area_id'], $aree, true)) errore('Il dipendente deve avere anche la tua area.');
    $al = (int)($in['alloggioId'] ?? 0) ?: null; if ($al) della_azienda('str_alloggi', $al, 'Alloggio');
    $det = implode(',', array_filter(array_map(fn($x) => (int)$x, (array)($in['dettagli'] ?? []))));
    $c = ['codice_project' => testo($in['codiceProject'] ?? '', 20, false, 'Codice Project') ?: null, 'cognome' => maiusc_nome(testo($in['cognome'] ?? '', 80, true, 'Cognome')), 'nome' => maiusc_nome(testo($in['nome'] ?? '', 80, true, 'Nome')),
        'sesso' => in_array($in['sesso'] ?? '', ['M', 'F'], true) ? $in['sesso'] : '', 'codice_fiscale' => $cf, 'data_nascita' => data_iso($in['dataNascita'] ?? '', 'data di nascita'),
        'luogo_nascita_id' => $t('luogoNascitaId', 'luogo_nascita'), 'cittadinanza_id' => $t('cittadinanzaId', 'cittadinanza'), 'email' => strtolower(testo($in['email'] ?? '', 160, false, 'Email')), 'telefono' => testo($in['telefono'] ?? '', 40, false, 'Telefono'),
        'mansione_id' => $t('mansioneId', 'mansione'), 'dettagli_mansione' => $det, 'alloggio_id' => $al, 'area_id' => $area,
        'taglia_scarpe_id' => $t('tagliaScarpeId', 'taglia_scarpe'), 'taglia_giubbotto_id' => $t('tagliaGiubbottoId', 'taglia_giubbotto'), 'taglia_maglia_id' => $t('tagliaMagliaId', 'taglia_maglia'), 'taglia_pantaloni_id' => $t('tagliaPantaloniId', 'taglia_pantaloni'),
        'stato' => isset(STR_DIP_STATI[$in['stato'] ?? '']) ? $in['stato'] : 'in_forza', 'note' => testo($in['note'] ?? '', 4000, false, 'Note'),
        'timbra_fisso' => empty($in['timbraFisso']) ? 0 : 1, 'timbra_luogo' => testo($in['timbraLuogo'] ?? '', 150, false, 'Luogo di timbratura'),
        'timbra_lat' => numero_o_null($in['timbraLat'] ?? null, 'Latitudine', 90), 'timbra_lon' => numero_o_null($in['timbraLon'] ?? null, 'Longitudine', 180), 'utente_id' => (function () use ($in) { $x = (int)($in['utenteId'] ?? 0); if (!$x) return null;
            $st = db()->prepare('SELECT 1 FROM utenti_aziende WHERE utente_id = ? AND azienda_id = ?'); $st->execute([$x, AZ()]); if (!$st->fetch()) errore('Utente non valido.'); return $x; })(),
        'indirizzo' => testo($in['indirizzo'] ?? '', 200, false, 'Indirizzo'), 'cap' => testo($in['cap'] ?? '', 10, false, 'CAP'), 'comune' => testo($in['comune'] ?? '', 100, false, 'Comune'), 'provincia' => strtoupper(testo($in['provincia'] ?? '', 4, false, 'Provincia'))];
    // chi non vede i campi sensibili non li può cambiare: restano quelli salvati
    foreach (str_dip_campi_nascosti($u) as $k) foreach (STR_DIP_CAMPI[$k][1] as $col) unset($c[$col]);
    if (isset($c['codice_fiscale'])) $cf = $c['codice_fiscale']; else $cf = '';
    if (($c['email'] ?? '') !== '' && !filter_var($c['email'], FILTER_VALIDATE_EMAIL)) errore('Email non valida.');
    $w = []; $pp = [$az, $id]; if ($c['codice_project'] !== null) { $w[] = 'codice_project = ?'; $pp[] = $c['codice_project']; } if ($cf !== '') { $w[] = 'codice_fiscale = ?'; $pp[] = $cf; }
    $x = false; if ($w) { $st = db()->prepare('SELECT cognome, nome FROM dipendenti WHERE azienda_id = ? AND id <> ? AND (' . implode(' OR ', $w) . ')'); $st->execute($pp); $x = $st->fetch(); }
    if ($x) errore("Codice Project o codice fiscale già usati da {$x['cognome']} {$x['nome']}.");
    $pdo = db(); $pdo->beginTransaction();
    if ($id) { str_dip_visibile($u, $id); $sets = implode(', ', array_map(fn($k) => "$k = ?", array_keys($c)));
        $st = $pdo->prepare('UPDATE dipendenti SET versione = versione + 1 WHERE id = ? AND versione = ?'); $st->execute([$id, (int)($in['versione'] ?? 0)]);
        if (!$st->rowCount()) errore('Il dipendente è stato modificato da un altro utente: ricarica e riprova.', 409); }
    $id = dip_scrivi($id, $c, pers_div(), $az, $u['username']);
    $pdo->prepare('DELETE FROM str_dip_aree WHERE dipendente_id = ?')->execute([$id]);
    foreach ($aree as $a) $pdo->prepare('INSERT INTO str_dip_aree (dipendente_id, area_id) VALUES (?, ?)')->execute([$id, $a]);
    str_dip_stati_aggiorna($az, $id, $u['username'] . ' (date del contratto)');   // con i documenti del contratto lo stato lo decidono le date
    $pdo->commit();
    registra('str_dip_salva', $c['cognome'] . ' ' . $c['nome']);
    json_out(['ok' => true, 'id' => $id]);

case 'str_dip_elimina':
    $u = pers_richiedi('str_personale', 'M');
    $d = str_dip_visibile($u, (int)(input()['id'] ?? 0));
    verifica_eliminabile('dipendenti', (int)$d['id'], 'il dipendente', 'segnalo come cessato');
    $altre = (int)db()->query('SELECT COUNT(*) FROM dipendenti_divisioni dd JOIN divisioni dv ON dv.id = dd.divisione_id WHERE dd.dipendente_id = ' . (int)$d['id'] . " AND dv.codice <> '" . pers_div() . "'")->fetchColumn();
    if ($altre) db()->prepare('DELETE FROM dipendenti_divisioni WHERE dipendente_id = ? AND divisione_id = ?')->execute([$d['id'], $d['divisione_id']]);   // resta nelle altre divisioni
    else db()->prepare('DELETE FROM dipendenti WHERE id = ?')->execute([$d['id']]);
    registra('str_dip_elimina', $d['cognome'] . ' ' . $d['nome']);
    json_out(['ok' => true]);

case 'str_dipdoc_salva':
    $u = pers_richiedi('str_personale', 'M');
    $in = input(); $id = (int)($in['id'] ?? 0);
    $dip = str_dip_visibile($u, (int)($in['dipendenteId'] ?? 0));
    $st = db()->prepare('SELECT * FROM str_doc_tipi WHERE id = ? AND azienda_id = ?'); $st->execute([(int)($in['tipoId'] ?? 0), AZ()]); $tp = $st->fetch();
    if (!$tp) errore('Tipo di documento non valido.');
    if ((int)$tp['sensibile'] && !puo($u, 'str_dip_sensibili')) errore('Documento con dati sensibili: non hai i permessi.', 403);
    if ($id) { $o = db()->query('SELECT * FROM v_str_dip_doc WHERE id = ' . $id)->fetch(); if (!$o || (int)$o['dipendente_id'] !== (int)$dip['id']) errore('Documento non trovato.', 404); }
    $data = data_iso($in['data'] ?? '', 'data'); $scad = data_iso($in['scadenza'] ?? '', 'scadenza');
    if (!$scad && $data && $tp['validita_mesi'] && empty($in['senzaScadenza'])) $scad = date('Y-m-d', strtotime("$data +{$tp['validita_mesi']} months -1 day"));
    if ($data && $scad && $scad < $data) errore('La scadenza è prima della data.');
    $aq = (int)($in['aqId'] ?? 0) ?: null; $att = (int)($in['attId'] ?? 0) ?: null;
    if ($aq) della_azienda('str_accordi_quadro', $aq, 'Accordo quadro'); if ($att) { della_azienda('str_attuativi', $att, 'Attuativo'); $aq = $aq ?: ((int)db()->query("SELECT aq_id FROM str_attuativi WHERE id = $att")->fetchColumn() ?: null); }
    $ccl = (int)($in['ccnlLivelloId'] ?? 0) ?: null; if ($ccl && !db()->query("SELECT 1 FROM str_ccnl_livelli l JOIN str_ccnl c ON c.id = l.ccnl_id WHERE l.id = $ccl AND c.azienda_id = " . AZ())->fetch()) errore('Livello non valido.');
    $padre = (int)($in['padreId'] ?? 0) ?: null; if ($padre && (int)db()->query("SELECT dipendente_id FROM v_str_dip_doc WHERE id = $padre")->fetchColumn() !== (int)$dip['id']) errore('Documento collegato non valido.');
    $cat = null;
    if ($tp['speciale'] === 'patente') { $cat = []; foreach ((array)($in['categorie'] ?? []) as $x) { $k = trim((string)($x['cat'] ?? '')); if ($k === '') continue; $cat[] = ['cat' => mb_substr($k, 0, 20), 'scadenza' => data_iso($x['scadenza'] ?? '', 'scadenza categoria') ?: null]; } $cat = json_encode($cat); }
    $c = ['tipo_id' => (int)$tp['id'], 'padre_id' => $padre, 'data' => $data, 'scadenza' => $scad, 'prevista' => data_iso($in['prevista'] ?? '', 'data prevista'), 'stato' => testo($in['stato'] ?? '', 30, false, 'Stato'),
        'numero' => testo($in['numero'] ?? '', 60, false, 'Numero'), 'ore' => numero_o_null($in['ore'] ?? null, 'Ore', 9999), 'livello' => testo($in['livello'] ?? '', 40, false, 'Livello'), 'rischio' => testo($in['rischio'] ?? '', 20, false, 'Rischio'),
        'tronco' => strtoupper(testo($in['tronco'] ?? '', 20, false, 'Tronco')), 'aq_id' => $aq, 'att_id' => $att, 'contratto_cliente' => testo($in['contratto'] ?? '', 60, false, 'Contratto del cliente'), 'ccnl_livello_id' => $ccl,
        'tipo_contratto' => array_key_exists($in['tipoContratto'] ?? '', STR_TIPI_CONTRATTO) ? $in['tipoContratto'] : '', 'categorie' => $cat, 'giudizio' => testo($in['giudizio'] ?? '', 60, false, 'Giudizio'),
        'limitazioni' => testo($in['limitazioni'] ?? '', 4000, false, 'Limitazioni'), 'descrizione' => testo($in['descrizione'] ?? '', 4000, false, 'Descrizione'), 'tag' => implode(', ', array_unique(array_filter(array_map(fn($x) => mb_strtolower(trim($x)), explode(',', testo($in['tag'] ?? '', 500, false, 'Tag')))))), 'note' => testo($in['note'] ?? '', 4000, false, 'Note')];
    // documento che si aggiorna (es. formazione sicurezza): se cambiano le date, quelle di prima restano nello storico del documento
    $rinnovato = false;
    if ($id && ($tp['rinnovo'] ?? 'nuovo') === 'aggiorna' && ($o['data'] || $o['scadenza']) && ($o['data'] !== $c['data'] || $o['scadenza'] !== $c['scadenza'])) {
        db()->prepare('INSERT INTO str_dip_doc_rinnovi (doc_id, data, scadenza, prevista, numero, ore, livello, stato, registrato, registrato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)')
            ->execute([$id, $o['data'], $o['scadenza'], $o['prevista'], $o['numero'], $o['ore'], $o['livello'], $o['stato'], $u['username']]);
        $rinnovato = true;
    }
    $id = $id ? dpers_scrivi($id, $c, $u['username']) : dpers_scrivi(0, ['dipendente_id' => (int)$dip['id'], 'divisione_id' => (int)(divisione_corrente()['id'] ?? 0) ?: null] + $c + ['origine' => 'manuale'], $u['username']);
    // dalla visita medica con limitazioni nasce l'ordine di servizio (senza dati sanitari: solo le limitazioni operative)
    $ods = null;
    if ($tp['speciale'] === 'visita' && !empty($in['generaOds']) && trim((string)$c['limitazioni']) !== '') {
        $to = db()->query("SELECT id FROM str_doc_tipi WHERE azienda_id = " . AZ() . " AND speciale = 'ods' LIMIT 1")->fetchColumn();
        if ($to) $ods = dpers_scrivi(0, ['dipendente_id' => (int)$dip['id'], 'tipo_id' => (int)$to, 'data' => $data ?: gmdate('Y-m-d'), 'limitazioni' => $c['limitazioni'], 'note' => 'Generato dalla visita medica', 'origine' => 'manuale'], $u['username']);
    }
    $cambio = in_array($tp['speciale'], ['assunzione', 'variazione'], true) ? (str_dip_stati_aggiorna(AZ(), (int)$dip['id'], $u['username'] . ' (date del contratto)')[(int)$dip['id']] ?? null) : null;
    registra('str_dipdoc_salva', $tp['nome'] . ' · ' . $dip['cognome'] . ' ' . $dip['nome'] . ($rinnovato ? ' (rinnovo)' : ''));
    json_out(['ok' => true, 'id' => $id, 'odsId' => $ods, 'rinnovato' => $rinnovato, 'stato' => $cambio ? STR_DIP_STATI[$cambio[1]] : null]);

case 'str_dipdoc_rinnovo_elimina':
    // toglie una riga dallo storico delle date (es. inserita per errore)
    $u = pers_richiedi('str_personale', 'M');
    $id = (int)(input()['id'] ?? 0);
    $x = db()->query("SELECT r.id, d.dipendente_id, t.sensibile FROM str_dip_doc_rinnovi r JOIN v_str_dip_doc d ON d.id = r.doc_id JOIN str_doc_tipi t ON t.id = d.tipo_id WHERE r.id = $id")->fetch(); if (!$x) errore('Riga non trovata.', 404);
    str_dip_visibile($u, (int)$x['dipendente_id']); if ((int)$x['sensibile'] && !puo($u, 'str_dip_sensibili')) errore('Non hai i permessi.', 403);
    db()->prepare('DELETE FROM str_dip_doc_rinnovi WHERE id = ?')->execute([$id]);
    registra('str_dipdoc_rinnovo_elimina', "riga $id");
    json_out(['ok' => true]);

case 'str_dipdoc_elimina':
    $u = pers_richiedi('str_personale', 'M');
    $id = (int)(input()['id'] ?? 0);
    $x = db()->query('SELECT d.*, t.sensibile, t.nome FROM v_str_dip_doc d JOIN str_doc_tipi t ON t.id = d.tipo_id WHERE d.id = ' . $id)->fetch(); if (!$x) errore('Documento non trovato.', 404);
    str_dip_visibile($u, (int)$x['dipendente_id']); if ((int)$x['sensibile'] && !puo($u, 'str_dip_sensibili')) errore('Non hai i permessi.', 403);
    foreach (array_merge([$id], db()->query("SELECT id FROM v_str_dip_doc WHERE padre_id = $id")->fetchAll(PDO::FETCH_COLUMN)) as $did) elimina_allegati('str_dipdoc', (int)$did);
    db()->prepare('DELETE FROM documenti WHERE id = ?')->execute([$id]);
    str_dip_stati_aggiorna(AZ(), (int)$x['dipendente_id'], $u['username'] . ' (date del contratto)');
    registra('str_dipdoc_elimina', $x['nome'] . " doc $id");
    json_out(['ok' => true]);

case 'str_ods_stampa':
    // ordine di servizio da stampare e far firmare (solo le limitazioni operative)
    $u = pers_richiedi('str_personale', 'L');
    $id = (int)($_GET['id'] ?? 0);
    $x = db()->query("SELECT d.*, t.speciale FROM v_str_dip_doc d JOIN str_doc_tipi t ON t.id = d.tipo_id WHERE d.id = $id")->fetch();
    if (!$x || $x['speciale'] !== 'ods') errore('Ordine di servizio non trovato.', 404);
    $dp = str_dip_visibile($u, (int)$x['dipendente_id']); $az = nome_azienda(AZ()); $e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    header('Content-Type: text/html; charset=utf-8'); header('X-Content-Type-Options: nosniff');
    echo '<!DOCTYPE html><html lang="it"><head><meta charset="utf-8"><title>Ordine di servizio</title><style>body{font:14px/1.5 Arial,sans-serif;max-width:720px;margin:40px auto}h1{font-size:20px}.f{margin-top:60px;display:flex;justify-content:space-between}.f div{width:45%;border-top:1px solid #000;padding-top:4px}@media print{button{display:none}}</style></head><body>'
        . '<button onclick="print()">Stampa</button><p><b>' . $e($az) . '</b></p><h1>Ordine di servizio</h1><p>Data: ' . ($x['data'] ? date('d/m/Y', strtotime($x['data'])) : '') . '</p>'
        . '<p>Al lavoratore <b>' . $e($dp['cognome'] . ' ' . $dp['nome']) . '</b>' . ($dp['codice_project'] ? ' (matricola ' . $e($dp['codice_project']) . ')' : '') . '</p>'
        . '<p>A seguito del giudizio di idoneità del medico competente, nello svolgimento della mansione deve osservare le seguenti prescrizioni / limitazioni:</p><ul>'
        . implode('', array_map(fn($l) => '<li>' . $e($l) . '</li>', array_filter(array_map('trim', explode("\n", (string)$x['limitazioni']))))) . '</ul>'
        . '<p>I preposti sono tenuti a farle rispettare nell\'assegnazione delle attività.</p><div class="f"><div>Il datore di lavoro</div><div>Il lavoratore, per ricevuta</div></div></body></html>';
    exit;

case 'str_doctipo_salva':
    $u = pers_richiedi('str_personale', 'M');
    $in = input(); $id = (int)($in['id'] ?? 0);
    $CAMPI = ['data', 'scadenza', 'prevista', 'numero', 'ore', 'livello', 'rischio', 'tronco', 'contratto', 'categorie', 'stato', 'giudizio', 'limitazioni', 'tipo_contratto', 'ccnl', 'tag', 'descrizione'];
    $c = ['nome' => testo($in['nome'] ?? '', 120, true, 'Nome'), 'gruppo' => testo($in['gruppo'] ?? '', 120, false, 'Gruppo') ?: 'Formazione', 'campi' => implode(',', array_values(array_intersect($CAMPI, (array)($in['campi'] ?? [])))),
        'validita_mesi' => ($v = (int)($in['validitaMesi'] ?? 0)) > 0 ? $v : null, 'rinnovo' => ($in['rinnovo'] ?? '') === 'aggiorna' ? 'aggiorna' : 'nuovo', 'occorrente' => testo($in['occorrente'] ?? '', 4000, false, 'DPI e attrezzatura'), 'sensibile' => empty($in['sensibile']) ? 0 : 1, 'in_riepilogo' => empty($in['inRiepilogo']) ? 0 : 1, 'ordine' => (int)($in['ordine'] ?? 0), 'attivo' => empty($in['attivo']) ? 0 : 1];
    if ($c['sensibile'] && !puo($u, 'str_dip_sensibili')) errore('Solo chi vede i dati sensibili può segnare un tipo come sensibile.', 403);
    // nome, gruppo (sottocategoria), ordine e attivo nella categoria dei documenti; le proprietà nell'estensione del personale
    $id = doc_tipo_scrivi('personale', AZ(), $id, $c, doc_tipo_codice($c['nome']));
    registra('str_doctipo_salva', $c['nome']);
    json_out(['ok' => true, 'id' => $id]);

case 'str_mz_dati':
    // documenti dei mezzi: riepilogo (mezzi o attrezzature × tipi di documento), tipi, modelli con i manuali
    $u = str_richiedi('str_mezzi_doc', 'L'); $az = AZ(); mz_inizializza($az);
    $og = ($_GET['ogg'] ?? 'm') === 'a' ? 'a' : 'm'; $tutti = !empty($_GET['tutti']);
    $tipi = array_map('mz_tipo_json', db()->query("SELECT * FROM mezzi_doc_tipi WHERE azienda_id = $az ORDER BY ordine, nome")->fetchAll());
    $R = [];
    if ($og === 'm') foreach (db()->query("SELECT * FROM mezzi WHERE azienda_id = $az" . ($tutti ? '' : " AND stato <> 'non_in_forza'") . ' ORDER BY codice') as $m) $R[(int)$m['id']] = mz_mezzo_json($m) + ['docs' => []];
    else foreach (db()->query("SELECT * FROM attrezzature WHERE azienda_id = $az" . ($tutti ? '' : " AND stato <> 'non_in_forza'") . ' ORDER BY codice') as $m) $R[(int)$m['id']] = mz_attr_json($m) + ['docs' => []];
    $col = $og === 'm' ? 'mezzo_id' : 'attrezzatura_id';
    if ($R) foreach (db()->query("SELECT x.*, (SELECT COUNT(*) FROM allegati a WHERE a.tipo = 'str_mezzodoc' AND a.ref_id = x.id) n_all FROM v_mz_doc x WHERE x.azienda_id = $az AND x.$col IS NOT NULL ORDER BY COALESCE(x.data, x.scadenza), x.id") as $x)
        if (isset($R[(int)$x[$col]])) $R[(int)$x[$col]]['docs'][] = mz_doc_json($x);
    json_out(['ogg' => $og, 'tipi' => $tipi, 'righe' => array_values($R), 'modelli' => mz_modelli($az), 'campiScadenza' => MZ_CAMPI_SCAD, 'modifica' => puo($u, 'str_mezzi_doc', 'M') ? 1 : 0, 'oggi' => date('Y-m-d')]);

case 'str_mz':
    // scheda documenti del mezzo (o dell'attrezzatura): documenti con lo storico delle date, manuali del modello
    $u = str_richiedi('str_mezzi_doc', 'L'); $az = AZ();
    $og = ($_GET['ogg'] ?? 'm') === 'a' ? 'a' : 'm'; $id = (int)($_GET['id'] ?? 0);
    $m = db()->query('SELECT * FROM ' . ($og === 'm' ? 'mezzi' : 'attrezzature') . " WHERE id = $id AND azienda_id = $az")->fetch(); if (!$m) errore('Mezzo non trovato.', 404);
    $col = $og === 'm' ? 'mezzo_id' : 'attrezzatura_id';
    $docs = array_map('mz_doc_json', db()->query("SELECT x.*, (SELECT COUNT(*) FROM allegati a WHERE a.tipo = 'str_mezzodoc' AND a.ref_id = x.id) n_all FROM v_mz_doc x JOIN mezzi_doc_tipi t ON t.id = x.tipo_id WHERE x.$col = $id ORDER BY t.ordine, COALESCE(x.data, x.scadenza) DESC, x.id DESC")->fetchAll());
    if ($docs) { $RR = []; foreach (db()->query('SELECT * FROM str_dip_doc_rinnovi WHERE doc_id IN (' . implode(',', array_column($docs, 'id')) . ') ORDER BY COALESCE(scadenza, data) DESC, id DESC') as $r)
            $RR[(int)$r['doc_id']][] = ['id' => (int)$r['id'], 'data' => $r['data'] ?? '', 'scadenza' => $r['scadenza'] ?? '', 'numero' => $r['numero'], 'stato' => $r['stato'], 'registrato' => $r['registrato'], 'registratoDa' => $r['registrato_da']];
        foreach ($docs as &$x) $x['rinnovi'] = $RR[$x['id']] ?? []; unset($x); }
    $man = []; if ($m['modello_id']) foreach (db()->query("SELECT id, nome, dimensione, data_doc FROM allegati WHERE tipo = 'mz_modello' AND ref_id = " . (int)$m['modello_id'] . ' ORDER BY nome') as $a)
        $man[] = ['id' => (int)$a['id'], 'nome' => $a['nome'], 'dimensione' => (int)$a['dimensione'], 'data' => $a['data_doc'] ?? ''];
    $ev = array_map(fn($e) => ['id' => (int)$e['id'], 'data' => $e['data'], 'titolo' => $e['titolo'], 'stato' => $e['stato']], db()->query("SELECT e.id, e.data, e.titolo, e.stato FROM str_eventi e JOIN str_evento_mezzi p ON p.evento_id = e.id WHERE p." . ($og === 'm' ? 'mezzo_id' : 'attrezzatura_id') . " = $id ORDER BY e.data DESC LIMIT 30")->fetchAll());
    mz_inizializza($az);
    json_out(['mezzo' => ($og === 'm' ? mz_mezzo_json($m) : mz_attr_json($m)) + ['ogg' => $og, 'docs' => $docs, 'manuali' => $man, 'eventi' => $ev],
        'conf' => ['tipi' => array_map('mz_tipo_json', db()->query("SELECT * FROM mezzi_doc_tipi WHERE azienda_id = $az ORDER BY ordine, nome")->fetchAll()), 'modelli' => mz_modelli($az), 'campiScadenza' => MZ_CAMPI_SCAD, 'modifica' => puo($u, 'str_mezzi_doc', 'M') ? 1 : 0]]);

case 'str_mz_modello_salva':
    // modello del mezzo o dell'attrezzatura (anche nuovo): i suoi allegati sono i manuali e le dichiarazioni CE
    $u = str_richiedi('str_mezzi_doc', 'M'); $az = AZ(); $in = input();
    $og = ($in['ogg'] ?? 'm') === 'a' ? 'a' : 'm'; $tab = $og === 'm' ? 'mezzi' : 'attrezzature'; $id = (int)($in['id'] ?? 0); della_azienda($tab, $id, 'Mezzo');
    $mid = (int)($in['modelloId'] ?? 0) ?: null; $nuovo = trim((string)($in['nuovo'] ?? ''));
    if ($nuovo !== '') $mid = mz_modello_crea($az, testo($nuovo, 120, true, 'Modello'));
    elseif ($mid) della_azienda('mezzi_modelli', $mid, 'Modello');
    db()->prepare("UPDATE $tab SET modello_id = ? WHERE id = ?")->execute([$mid, $id]);
    registra('str_mz_modello_salva', "$tab $id → " . ($mid ?? '—'));
    json_out(['ok' => true, 'modelloId' => $mid, 'modelli' => mz_modelli($az)]);

case 'str_mzdoc_salva':
    $u = str_richiedi('str_mezzi_doc', 'M'); $az = AZ(); $in = input(); $id = (int)($in['id'] ?? 0);
    $og = ($in['ogg'] ?? 'm') === 'a' ? 'a' : 'm'; $ref = (int)($in['mezzoId'] ?? 0); della_azienda($og === 'm' ? 'mezzi' : 'attrezzature', $ref, 'Mezzo');
    $st = db()->prepare('SELECT * FROM mezzi_doc_tipi WHERE id = ? AND azienda_id = ?'); $st->execute([(int)($in['tipoId'] ?? 0), $az]); $tp = $st->fetch(); if (!$tp) errore('Tipo di documento non valido.');
    $col = $og === 'm' ? 'mezzo_id' : 'attrezzatura_id';
    if ($id) { $o = db()->query("SELECT * FROM v_mz_doc WHERE id = $id")->fetch(); if (!$o || (int)$o[$col] !== $ref) errore('Documento non trovato.', 404); }
    $data = data_iso($in['data'] ?? '', 'data'); $scad = data_iso($in['scadenza'] ?? '', 'scadenza');
    if (!$scad && $data && $tp['validita_mesi'] && empty($in['senzaScadenza'])) $scad = date('Y-m-d', strtotime("$data +{$tp['validita_mesi']} months -1 day"));
    if ($data && $scad && $scad < $data) errore('La scadenza è prima della data.');
    $c = ['tipo_id' => (int)$tp['id'], 'data' => $data, 'scadenza' => $scad, 'prevista' => data_iso($in['prevista'] ?? '', 'data prevista'), 'stato' => testo($in['stato'] ?? '', 30, false, 'Stato'),
        'numero' => testo($in['numero'] ?? '', 60, false, 'Numero'), 'descrizione' => testo($in['descrizione'] ?? '', 4000, false, 'Descrizione'), 'note' => testo($in['note'] ?? '', 4000, false, 'Note')];
    // documento che si aggiorna (bollo, revisione, assicurazione…): se cambiano le date, quelle di prima vanno nello storico del documento
    $rinnovato = false;
    if ($id && $tp['rinnovo'] === 'aggiorna' && ($o['data'] || $o['scadenza']) && ($o['data'] !== $c['data'] || $o['scadenza'] !== $c['scadenza'])) {
        db()->prepare('INSERT INTO str_dip_doc_rinnovi (doc_id, data, scadenza, prevista, numero, stato, registrato, registrato_da) VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)')->execute([$id, $o['data'], $o['scadenza'], $o['prevista'], $o['numero'], $o['stato'], $u['username']]);
        $rinnovato = true; }
    $id = mz_scrivi($id, $c + ($id ? [] : [$col => $ref, 'origine' => 'manuale']), $u['username']);
    registra('str_mzdoc_salva', $tp['nome'] . " · $col $ref" . ($rinnovato ? ' (rinnovo)' : ''));
    json_out(['ok' => true, 'id' => $id, 'rinnovato' => $rinnovato]);

case 'str_mzdoc_elimina':
    $u = str_richiedi('str_mezzi_doc', 'M'); $id = (int)(input()['id'] ?? 0);
    $x = db()->query("SELECT x.*, t.nome FROM v_mz_doc x JOIN mezzi_doc_tipi t ON t.id = x.tipo_id WHERE x.id = $id AND x.azienda_id = " . AZ())->fetch(); if (!$x) errore('Documento non trovato.', 404);
    elimina_allegati('str_mezzodoc', $id);
    db()->prepare('DELETE FROM documenti WHERE id = ?')->execute([$id]);
    registra('str_mzdoc_elimina', $x['nome'] . " doc $id");
    json_out(['ok' => true]);

case 'str_mzdoc_rinnovo_elimina':
    $u = str_richiedi('str_mezzi_doc', 'M'); $id = (int)(input()['id'] ?? 0);
    $x = db()->query("SELECT r.id FROM str_dip_doc_rinnovi r JOIN v_mz_doc d ON d.id = r.doc_id WHERE r.id = $id AND d.azienda_id = " . AZ())->fetch(); if (!$x) errore('Riga non trovata.', 404);
    db()->prepare('DELETE FROM str_dip_doc_rinnovi WHERE id = ?')->execute([$id]);
    registra('str_mzdoc_rinnovo_elimina', "riga $id");
    json_out(['ok' => true]);

case 'str_mztipo_salva':
    $u = str_richiedi('str_mezzi_doc', 'M'); $az = AZ(); $in = input(); $id = (int)($in['id'] ?? 0);
    $c = ['nome' => testo($in['nome'] ?? '', 120, true, 'Nome'), 'gruppo' => testo($in['gruppo'] ?? '', 120, false, 'Gruppo') ?: 'Altro',
        'campi' => implode(',', array_values(array_intersect(['data', 'scadenza', 'prevista', 'numero', 'stato', 'descrizione'], (array)($in['campi'] ?? [])))),
        'validita_mesi' => ($v = (int)($in['validitaMesi'] ?? 0)) > 0 ? $v : null, 'rinnovo' => ($in['rinnovo'] ?? '') === 'aggiorna' ? 'aggiorna' : 'nuovo',
        'campo_mezzo' => isset(MZ_CAMPI_SCAD[$in['campoMezzo'] ?? '']) ? $in['campoMezzo'] : '', 'in_riepilogo' => empty($in['inRiepilogo']) ? 0 : 1, 'operai' => empty($in['operai']) ? 0 : 1, 'ordine' => (int)($in['ordine'] ?? 0), 'attivo' => empty($in['attivo']) ? 0 : 1,
        'costi' => empty($in['costi']) ? 0 : 1, 'calendario' => empty($in['calendario']) && empty($in['costi']) ? 0 : 1];   // v208: i costi stanno sugli eventi, quindi «costi» vuole il calendario
    $id = doc_tipo_scrivi('mezzi', $az, $id, $c, doc_tipo_codice($c['nome']));   // nome, gruppo, ordine, attivo nella categoria; proprietà nell'estensione
    registra('str_mztipo_salva', $c['nome']);
    json_out(['ok' => true, 'id' => $id]);

case 'str_mztipo_elimina':
    $u = str_richiedi('str_mezzi_doc', 'M'); $id = (int)(input()['id'] ?? 0); della_azienda('mezzi_doc_tipi', $id, 'Tipo');
    if ((int)db()->query("SELECT COUNT(*) FROM documenti_mezzi WHERE tipo_id = $id")->fetchColumn()) errore('Ci sono documenti di questo tipo: disattivalo invece di eliminarlo.');
    doc_tipo_elimina('mezzi', $id);
    registra('str_mztipo_elimina', "tipo $id");
    json_out(['ok' => true]);

case 'str_eventi_dati':
    // calendario: eventi nel periodo con partecipanti, tipi di documento, fornitori, dipendenti
    // v209: calendario separato per il personale (menu Personale) e per mezzi e attrezzature (menu Mezzi): ambito=personale|mezzi
    $soloAmb = in_array($_GET['ambito'] ?? '', ['personale', 'mezzi'], true) ? $_GET['ambito'] : null;
    $u = ev_richiedi('L', $soloAmb); $az = AZ(); personale_inizializza($az); mz_inizializza($az); ev_url_salva(); $AMB = ev_ambiti($u); if ($soloAmb) $AMB = [$soloAmb => $AMB[$soloAmb]];
    $sens = puo($u, 'str_dip_sensibili');
    $dal = data_iso($_GET['dal'] ?? '', 'dal') ?? date('Y-m-01'); $al = data_iso($_GET['al'] ?? '', 'al') ?? date('Y-m-t', strtotime($dal));
    if ((strtotime($al) - strtotime($dal)) / 86400 > 120) errore('Periodo troppo lungo.');
    $tipi = array_map(fn($t) => ['id' => (int)$t['id'], 'nome' => $t['nome'], 'gruppo' => $t['gruppo'], 'occorrente' => $t['occorrente'] ?? '', 'rinnovo' => $t['rinnovo'] ?? 'nuovo', 'sensibile' => (int)$t['sensibile'], 'attivo' => (int)$t['attivo'], 'validitaMesi' => $t['validita_mesi'] === null ? null : (int)$t['validita_mesi']],
        db()->query("SELECT * FROM str_doc_tipi WHERE azienda_id = $az" . ($sens ? '' : ' AND sensibile = 0') . ' ORDER BY gruppo, ordine, nome')->fetchAll());
    $forn = array_map(fn($f) => ['id' => (int)$f['id'], 'nome' => $f['ragione_sociale'], 'attivo' => (int)$f['attivo']], db()->query("SELECT id, ragione_sociale, attivo FROM fornitori f WHERE azienda_id = $az AND " . in_div('fornitori', 'f') . " ORDER BY ragione_sociale")->fetchAll());
    [$w, $p] = str_dip_filtro($u);
    $st = db()->prepare("SELECT d.id, d.cognome, d.nome, d.codice_project, d.stato, d.area_id, CHAR_LENGTH(d.email) > 3 has_mail, CHAR_LENGTH(d.telefono) > 5 has_tel FROM v_dipendenti_strade d WHERE d.azienda_id = ? AND $w ORDER BY d.cognome, d.nome"); $st->execute(array_merge([$az], $p));
    $dip = array_map(fn($d) => ['id' => (int)$d['id'], 'nome' => trim($d['cognome'] . ' ' . $d['nome']), 'matricola' => $d['codice_project'] ?? '', 'inForza' => $d['stato'] === 'in_forza' ? 1 : 0, 'email' => (int)$d['has_mail'], 'tel' => (int)$d['has_tel']], $st->fetchAll());
    $mzTipi = isset($AMB['mezzi']) ? array_map('mz_tipo_json', db()->query("SELECT * FROM mezzi_doc_tipi WHERE azienda_id = $az ORDER BY gruppo, ordine, nome")->fetchAll()) : [];
    // v208: mezzi e attrezzature con chiave «m12» / «a5»
    $mezzi = isset($AMB['mezzi']) ? array_merge(array_map(fn($m) => ['id' => 'm' . $m['id'], 'nome' => trim($m['codice'] . ' · ' . ($m['targa'] ? $m['targa'] . ' · ' : '') . $m['descrizione']), 'inForza' => $m['stato'] !== 'non_in_forza' ? 1 : 0, 'genere' => 'mezzo'],
        db()->query("SELECT id, codice, targa, descrizione, stato FROM mezzi WHERE azienda_id = $az ORDER BY codice")->fetchAll()),
        array_map(fn($m) => ['id' => 'a' . $m['id'], 'nome' => trim($m['codice'] . ' · ' . ($m['matricola'] ? $m['matricola'] . ' · ' : '') . $m['descrizione']), 'inForza' => $m['stato'] !== 'non_in_forza' && (int)$m['attivo'] ? 1 : 0, 'genere' => 'attrezzatura'],
        db()->query("SELECT id, codice, matricola, descrizione, stato, attivo FROM attrezzature WHERE azienda_id = $az ORDER BY codice")->fetchAll())) : [];
    json_out(['eventi' => ev_elenco($u, "e.azienda_id = $az AND e.data BETWEEN " . db()->quote($dal) . ' AND ' . db()->quote($al) . ($soloAmb ? " AND e.ambito = '$soloAmb'" : '')), 'tipi' => isset($AMB['personale']) ? $tipi : [], 'fornitori' => $forn, 'dipendenti' => isset($AMB['personale']) ? $dip : [],
        'ambiti' => $AMB, 'mzTipi' => $mzTipi, 'mezzi' => $mezzi,
        'modifica' => in_array('M', $AMB, true) ? 1 : 0, 'pagamenti' => puo($u, 'str_pagamenti', 'M') ? 1 : 0, 'config' => puo($u, 'str_eventi', 'M') ? ev_config_json($az) : null, 'oggi' => ev_oggi()]);

case 'str_eventi_scadenze':
    // dipendenti in forza con il documento del tipo scaduto, in scadenza (entro N giorni) o mancante, non già programmati
    $u = str_richiedi('str_eventi', 'L'); $az = AZ();
    $tipo = (int)($_GET['tipo'] ?? 0); $gg = max(0, min(365, (int)($_GET['giorni'] ?? 60))); $manc = !empty($_GET['mancanti']);
    $tp = db()->query("SELECT * FROM str_doc_tipi WHERE id = $tipo AND azienda_id = $az")->fetch(); if (!$tp) errore('Tipo non valido.');
    if ((int)$tp['sensibile'] && !puo($u, 'str_dip_sensibili')) errore('Non hai i permessi.', 403);
    [$w, $p] = str_dip_filtro($u); $lim = date('Y-m-d', strtotime(ev_oggi() . " +$gg days"));
    $st = db()->prepare("SELECT d.id, (SELECT MAX(x.scadenza) FROM v_str_dip_doc x WHERE x.dipendente_id = d.id AND x.tipo_id = ? AND x.data IS NOT NULL) scad,
          (SELECT COUNT(*) FROM v_str_dip_doc x WHERE x.dipendente_id = d.id AND x.tipo_id = ? AND x.data IS NOT NULL) n,
          (SELECT MIN(x.prevista) FROM v_str_dip_doc x WHERE x.dipendente_id = d.id AND x.tipo_id = ? AND x.prevista >= ?) prev
        FROM v_dipendenti_strade d WHERE d.azienda_id = ? AND d.stato = 'in_forza' AND $w");
    $st->execute(array_merge([$tipo, $tipo, $tipo, ev_oggi(), $az], $p));
    $L = [];
    foreach ($st as $r) { if ($r['prev']) continue; if ((int)$r['n'] === 0) { if ($manc) $L[] = ['id' => (int)$r['id'], 'scadenza' => '', 'stato' => 'mancante']; continue; }
        if ($r['scad'] && $r['scad'] <= $lim) $L[] = ['id' => (int)$r['id'], 'scadenza' => $r['scad'], 'stato' => $r['scad'] < ev_oggi() ? 'scaduto' : 'in scadenza']; }
    json_out(['dipendenti' => $L]);

case 'str_eventi_scadenze_mz':
    // mezzi e attrezzature in uso con il documento del tipo scaduto, in scadenza (entro N giorni) o mancante, non già programmati (chiavi «m12» / «a5»)
    $u = ev_richiedi('L', 'mezzi'); $az = AZ();
    $tipo = (int)($_GET['tipo'] ?? 0); $gg = max(0, min(365, (int)($_GET['giorni'] ?? 60))); $manc = !empty($_GET['mancanti']);
    if (!db()->query("SELECT 1 FROM mezzi_doc_tipi WHERE id = $tipo AND azienda_id = $az")->fetch()) errore('Tipo non valido.');
    $lim = date('Y-m-d', strtotime(ev_oggi() . " +$gg days")); $L = [];
    foreach (['m' => ['mezzi', 'mezzo_id', "m.stato <> 'non_in_forza'"], 'a' => ['attrezzature', 'attrezzatura_id', "m.stato <> 'non_in_forza' AND m.attivo = 1"]] as $pre => [$tab, $col, $vivo]) {
        $st = db()->prepare("SELECT m.id, (SELECT MAX(x.scadenza) FROM v_mz_doc x WHERE x.$col = m.id AND x.tipo_id = ? AND x.data IS NOT NULL) scad, (SELECT COUNT(*) FROM v_mz_doc x WHERE x.$col = m.id AND x.tipo_id = ? AND (x.data IS NOT NULL OR x.scadenza IS NOT NULL)) n,
            (SELECT MIN(x.prevista) FROM v_mz_doc x WHERE x.$col = m.id AND x.tipo_id = ? AND x.prevista >= ?) prev FROM $tab m WHERE m.azienda_id = ? AND $vivo");
        $st->execute([$tipo, $tipo, $tipo, ev_oggi(), $az]);
        foreach ($st as $r) { if ($r['prev']) continue; if ((int)$r['n'] === 0) { if ($manc && $pre === 'm') $L[] = ['id' => $pre . $r['id'], 'scadenza' => '', 'stato' => 'mancante']; continue; }   // le attrezzature senza documento non si propongono (sono tante)
            if ($r['scad'] && $r['scad'] <= $lim) $L[] = ['id' => $pre . $r['id'], 'scadenza' => $r['scad'], 'stato' => $r['scad'] < ev_oggi() ? 'scaduto' : 'in scadenza']; }
    }
    json_out(['mezzi' => $L]);

case 'str_evento_salva':
    $in = input(); $id = (int)($in['id'] ?? 0); $az = AZ();
    if ($id) $amb = (string)(db()->query("SELECT ambito FROM str_eventi WHERE id = $id AND azienda_id = $az")->fetchColumn() ?: 'personale'); else $amb = ($in['ambito'] ?? '') === 'mezzi' ? 'mezzi' : 'personale';
    $u = ev_richiedi('M', $amb); ev_url_salva();
    if ($amb === 'mezzi') mz_evento_salva($u, $id, $in);
    $sens = puo($u, 'str_dip_sensibili');
    $tipo = (int)($in['tipoId'] ?? 0) ?: null;
    if ($tipo) { $tp = db()->query("SELECT * FROM str_doc_tipi WHERE id = $tipo AND azienda_id = $az")->fetch(); if (!$tp) errore('Tipo di documento non valido.'); if ((int)$tp['sensibile'] && !$sens) errore('Tipo di documento sensibile: non hai i permessi.', 403); }
    $forn = (int)($in['fornitoreId'] ?? 0) ?: null; if ($forn) della_azienda('fornitori', $forn, 'Fornitore');
    $ora = function ($v, $c) { $v = trim((string)$v); if ($v === '') return null; if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v)) errore("Ora non valida in $c."); return $v . ':00'; };
    $c = ['tipo_id' => $tipo, 'titolo' => testo($in['titolo'] ?? '', 200, true, 'Descrizione'), 'data' => data_iso($in['data'] ?? '', 'data') ?? errore('Manca la data.'),
        'ora_inizio' => $ora($in['oraInizio'] ?? '', 'ora inizio'), 'ora_fine' => $ora($in['oraFine'] ?? '', 'ora fine'), 'fornitore_id' => $forn, 'luogo' => testo($in['luogo'] ?? '', 255, false, 'Luogo'),
        'occorrente' => testo($in['occorrente'] ?? '', 4000, false, 'DPI e attrezzatura'), 'note' => testo($in['note'] ?? '', 4000, false, 'Note')];
    if ($c['ora_inizio'] && $c['ora_fine'] && $c['ora_fine'] <= $c['ora_inizio']) errore("L'ora di fine è prima dell'inizio.");
    $vecchio = null;
    if ($id) { $vecchio = db()->query("SELECT * FROM str_eventi WHERE id = $id AND azienda_id = $az")->fetch(); if (!$vecchio) errore('Evento non trovato.', 404);
        if ($vecchio['stato'] !== 'programmato') errore('Evento ' . ($vecchio['stato'] === 'svolto' ? 'già svolto' : 'annullato') . ': non si modifica più.');
        $ot = $vecchio['tipo_id'] ? db()->query('SELECT sensibile FROM str_doc_tipi WHERE id = ' . (int)$vecchio['tipo_id'])->fetchColumn() : 0; if ((int)$ot && !$sens) errore('Non hai i permessi.', 403); }
    // partecipanti (solo dipendenti visibili all'utente)
    $nuovi = array_values(array_unique(array_filter(array_map('intval', (array)($in['partecipanti'] ?? [])))));
    foreach ($nuovi as $d) str_dip_visibile($u, $d);
    $pdo = db(); $pdo->beginTransaction();
    if ($id) { $sets = implode(', ', array_map(fn($k) => "$k = ?", array_keys($c))); $pdo->prepare("UPDATE str_eventi SET $sets, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?")->execute(array_merge(array_values($c), [$u['username'], $id])); }
    else { $pdo->prepare('INSERT INTO str_eventi (azienda_id, ' . implode(', ', array_keys($c)) . ', creato, aggiornato, aggiornato_da) VALUES (?, ' . str_repeat('?, ', count($c)) . 'UTC_TIMESTAMP(), UTC_TIMESTAMP(), ?)')->execute(array_merge([$az], array_values($c), [$u['username']])); $id = (int)$pdo->lastInsertId(); }
    $prima = []; foreach ($pdo->query("SELECT * FROM str_evento_part WHERE evento_id = $id")->fetchAll() as $p) $prima[(int)$p['dipendente_id']] = $p;
    foreach ($prima as $d => $p) if (!in_array($d, $nuovi, true)) { cp_togli_partecipante($vecchio, 'part_id', (int)$p['id']); ev_scollega($p, $vecchio ?: $c); $pdo->prepare('DELETE FROM str_evento_part WHERE id = ?')->execute([$p['id']]); }
    $aggiunti = array_values(array_diff($nuovi, array_keys($prima)));
    foreach ($aggiunti as $d) $pdo->prepare('INSERT INTO str_evento_part (evento_id, dipendente_id, aggiunto) VALUES (?, ?, UTC_TIMESTAMP())')->execute([$id, $d]);
    if ($vecchio && $vecchio['data'] !== $c['data']) foreach ($pdo->query("SELECT doc_id FROM str_evento_part WHERE evento_id = $id AND doc_id IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN) as $doc)
        $pdo->prepare('UPDATE documenti_personale SET prevista = NULL WHERE documento_id = ? AND prevista = ?')->execute([$doc, $vecchio['data']]);
    ev_collega_documenti($id, $u['username']);
    // v209: il costo non si scrive più a mano sull'evento: è la somma delle voci per partecipante (Costi formazione e visite)
    $pdo->commit();
    // avvisi: conferma ai nuovi; variazione a chi c'era già se cambiano data, ora o luogo (solo per eventi non passati)
    $avvisi = ['conferma' => [], 'modifica' => []];
    if ($c['data'] >= ev_oggi()) {
        if ($aggiunti) $avvisi['conferma'] = ev_avvisa($id, 'conferma', $aggiunti);
        $rimasti = array_values(array_intersect(array_keys($prima), $nuovi));
        if ($vecchio && $rimasti && ($vecchio['data'] !== $c['data'] || (string)$vecchio['ora_inizio'] !== (string)$c['ora_inizio'] || (string)$vecchio['ora_fine'] !== (string)$c['ora_fine'] || $vecchio['luogo'] !== $c['luogo']))
            $avvisi['modifica'] = ev_avvisa($id, 'modifica', $rimasti);
    }
    registra('str_evento_salva', $c['data'] . ' ' . $c['titolo'] . ' (' . count($nuovi) . ' partecipanti)');
    json_out(['ok' => true, 'id' => $id, 'avvisi' => $avvisi]);

case 'str_evento_annulla':
    $u = ev_richiedi('M'); $id = (int)(input()['id'] ?? 0); $e = ev_mio($u, $id, 'M');
    if ($e['stato'] !== 'programmato') errore('Si annullano solo gli eventi programmati.');
    db()->prepare("UPDATE str_eventi SET stato = 'annullato', aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?")->execute([$u['username'], $id]);
    foreach (db()->query("SELECT * FROM str_evento_part WHERE evento_id = $id")->fetchAll() as $p) ev_scollega($p, $e);
    foreach (db()->query("SELECT * FROM str_evento_mezzi WHERE evento_id = $id")->fetchAll() as $p) mz_ev_scollega($p, $e);
    $n = $e['data'] >= ev_oggi() ? ev_avvisa($id, 'annullato') : [];
    registra('str_evento_annulla', $e['data'] . ' ' . $e['titolo']);
    json_out(['ok' => true, 'avvisi' => $n]);

case 'str_evento_elimina':
    $u = ev_richiedi('M'); $id = (int)(input()['id'] ?? 0); $e = ev_mio($u, $id, 'M');
    if (ev_rp((int)$e['id'])) errore('Evento in un RP: non si elimina (toglilo prima dall\'RP).');
    if ($e['stato'] === 'svolto') errore('Evento già svolto (i documenti sono stati aggiornati): non si elimina.');
    $inviati = (int)db()->query("SELECT COUNT(*) FROM str_evento_avvisi WHERE evento_id = $id AND esito = 'ok'")->fetchColumn();
    if ($inviati && $e['stato'] === 'programmato' && $e['data'] >= ev_oggi()) errore('Ai partecipanti sono già arrivati gli avvisi: annulla l\'evento (ricevono l\'avviso di annullamento) invece di eliminarlo.');
    foreach (db()->query("SELECT * FROM str_evento_part WHERE evento_id = $id")->fetchAll() as $p) ev_scollega($p, $e);
    foreach (db()->query("SELECT * FROM str_evento_mezzi WHERE evento_id = $id")->fetchAll() as $p) mz_ev_scollega($p, $e);
    db()->prepare('DELETE FROM str_eventi WHERE id = ?')->execute([$id]);
    registra('str_evento_elimina', $e['data'] . ' ' . $e['titolo']);
    json_out(['ok' => true]);

case 'str_evento_esito':
    $u = ev_richiedi('M'); $in = input(); $id = (int)($in['id'] ?? 0); $e = ev_mio($u, $id, 'M');
    if ($e['stato'] !== 'programmato') errore('Esito già registrato o evento annullato.');
    if ($e['data'] > ev_oggi()) errore("L'evento non si è ancora svolto.");
    $n = $e['ambito'] === 'mezzi' ? mz_ev_esito($id, array_map(fn($k) => (($x = mz_chiave($k))[0] === 'mezzo_id' ? 'm' : 'a') . $x[1], (array)($in['presenti'] ?? [])), $u['username']) : ev_registra_esito($id, array_map('intval', (array)($in['presenti'] ?? [])), $u['username']);
    registra('str_evento_esito', $e['data'] . ' ' . $e['titolo'] . ": {$n['presenti']} presenti, {$n['assenti']} assenti");
    json_out(['ok' => true] + $n);

case 'str_evento_riavvisa':
    // reinvia la conferma a chi non l'ha ricevuta (errori o dati mancanti poi corretti)
    $u = ev_richiedi('M'); $id = (int)(input()['id'] ?? 0); $e = ev_mio($u, $id, 'M');
    if ($e['stato'] !== 'programmato' || $e['data'] < ev_oggi()) errore('Evento non più da avvisare.');
    json_out(['ok' => true, 'avvisi' => ev_avvisa($id, 'conferma')]);

case 'str_eventi_stampa':
    // riepilogo stampabile del giorno o della settimana
    $u = ev_richiedi('L'); $az = AZ();
    $dal = data_iso($_GET['dal'] ?? '', 'dal') ?? ev_oggi(); $al = data_iso($_GET['al'] ?? '', 'al') ?? $dal;
    $E = array_filter(ev_elenco($u, "e.azienda_id = $az AND e.data BETWEEN " . db()->quote($dal) . ' AND ' . db()->quote($al)), fn($e) => $e['stato'] !== 'annullato');
    $h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); $it = fn($d) => date('d/m/Y', strtotime($d));
    header('Content-Type: text/html; charset=utf-8'); header('X-Content-Type-Options: nosniff');
    echo '<!DOCTYPE html><html lang="it"><head><meta charset="utf-8"><title>Eventi ' . $h($it($dal)) . ($al !== $dal ? ' - ' . $h($it($al)) : '') . '</title><style>body{font:12.5px/1.4 Arial,sans-serif;margin:24px}h1{font-size:18px;margin:0 0 4px}h2{font-size:15px;margin:18px 0 6px;border-bottom:2px solid #333}
      .ev{border:1px solid #999;border-radius:6px;padding:8px 10px;margin:8px 0;page-break-inside:avoid}.ev b.t{font-size:14px}table{border-collapse:collapse;width:100%;margin-top:6px}td,th{border:1px solid #bbb;padding:3px 6px;text-align:left;font-size:12px}th{background:#eee}.k{color:#555;width:150px}@media print{button{display:none}}</style></head><body>'
        . '<button onclick="print()">Stampa</button><h1>' . $h(nome_azienda($az)) . ' · Calendario</h1><div>' . ($al === $dal ? 'Giorno ' . $h(ev_quando(['data' => $dal])) : 'Dal ' . $h($it($dal)) . ' al ' . $h($it($al))) . ' · ' . count($E) . ' eventi</div>';
    $per = []; foreach ($E as $e) $per[$e['data']][] = $e;
    if (!$per) echo '<p>Nessun evento nel periodo.</p>';
    foreach ($per as $g => $L) {
        echo '<h2>' . $h(ucfirst(ev_quando(['data' => $g]))) . '</h2>';
        foreach ($L as $e) {
            echo '<div class="ev"><b class="t">' . ($e['oraInizio'] ? $h($e['oraInizio'] . ($e['oraFine'] ? '-' . $e['oraFine'] : '')) . ' · ' : '') . $h($e['titolo']) . '</b>' . ($e['stato'] === 'svolto' ? ' (svolto)' : '')
                . '<table><tr><td class="k">Documento da fare/aggiornare</td><td>' . $h($e['tipoNome'] ?: '-') . '</td></tr><tr><td class="k">Fornitore</td><td>' . $h($e['fornitore'] ?: '-') . '</td></tr><tr><td class="k">Luogo</td><td>' . $h($e['luogo'] ?: '-') . '</td></tr>'
                . '<tr><td class="k">DPI e attrezzatura</td><td>' . nl2br($h($e['occorrente'] ?: '-')) . '</td></tr>' . ($e['note'] ? '<tr><td class="k">Note</td><td>' . nl2br($h($e['note'])) . '</td></tr>' : '') . '</table>'
                . '<table><tr><th>#</th><th>Partecipante</th><th>Matricola</th><th>Esito</th><th>Firma</th></tr>';
            foreach ($e['partecipanti'] as $i => $p) echo '<tr><td>' . ($i + 1) . '</td><td>' . $h($p['nome']) . '</td><td>' . $h($p['matricola'] ?? '') . '</td><td>' . $h($p['esito']) . '</td><td style="width:180px"></td></tr>';
            echo '</table></div>';
        }
    }
    echo '</body></html>'; exit;

case 'str_avvisi_config_salva':
    $u = str_richiedi('str_eventi', 'M'); $az = AZ(); $in = input(); $c = ev_config($az);
    $c['canale'] = in_array($in['canale'] ?? '', ['nessuno', 'whatsapp', 'sms'], true) ? $in['canale'] : 'nessuno';
    $c['wa_phone_id'] = testo($in['waPhoneId'] ?? '', 40, false, 'ID numero WhatsApp'); $c['wa_template'] = testo($in['waTemplate'] ?? '', 80, false, 'Modello WhatsApp') ?: 'promemoria_evento';
    $c['wa_lingua'] = testo($in['waLingua'] ?? '', 10, false, 'Lingua') ?: 'it'; $c['wa_versione'] = preg_match('/^v\d+\.\d+$/', (string)($in['waVersione'] ?? '')) ? $in['waVersione'] : 'v23.0';
    $c['sms_key'] = testo($in['smsKey'] ?? '', 120, false, 'Chiave SMS'); $c['sms_mittente'] = testo($in['smsMittente'] ?? '', 11, false, 'Mittente SMS') ?: 'IGSA';
    $c['telefono_avvisi'] = testo($in['telefonoAvvisi'] ?? '', 30, false, 'Telefono per avvisare') ?: '3402308459';
    $em = array_filter(array_map('trim', explode(',', (string)($in['emailAmministrazione'] ?? ''))));
    foreach ($em as $x) if (!filter_var($x, FILTER_VALIDATE_EMAIL)) errore("Email non valida: $x");
    $c['email_amministrazione'] = implode(', ', $em); $c['email_attiva'] = empty($in['emailAttiva']) ? 0 : 1;
    if (trim((string)($in['waToken'] ?? '')) !== '') $c['wa_token'] = posta_cifra(trim((string)$in['waToken']));
    if (trim((string)($in['smsSecret'] ?? '')) !== '') $c['sms_secret'] = posta_cifra(trim((string)$in['smsSecret']));
    ev_config_salva($az, $c);
    registra('str_avvisi_config', 'canale ' . $c['canale']);
    json_out(['ok' => true, 'config' => ev_config_json($az)]);

case 'str_avvisi_prova':
    // messaggio di prova a un numero e/o un'email
    $u = str_richiedi('str_eventi', 'M'); $in = input(); $cfg = ev_config(AZ());
    $p = ['intestazione' => 'Prova', 'nome' => trim((string)($u['nome'] ?? $u['username'])), 'titolo' => 'Messaggio di prova del calendario personale', 'quando' => ev_quando(['data' => ev_oggi(), 'ora_inizio' => '08:30']),
        'dove' => 'Sede IGSA', 'occorrente' => 'scarpe antinfortunistiche, gilet alta visibilità', 'note' => '', 'telefono' => $cfg['telefono_avvisi'] ?: '3402308459'];
    $r = [];
    if (trim((string)($in['telefono'] ?? '')) !== '') { $tel = ev_telefono((string)$in['telefono']); if ($tel === '') errore('Numero non valido.'); $r['messaggio'] = ev_invia_messaggio($cfg, $tel, $p, 'conferma'); }
    if (trim((string)($in['email'] ?? '')) !== '') { $m = trim((string)$in['email']); if (!filter_var($m, FILTER_VALIDATE_EMAIL)) errore('Email non valida.');
        try { invia_email($m, 'Prova: calendario personale', ev_testo($p, 'conferma')); $r['email'] = ['ok', 'email inviata']; } catch (Throwable $x) { $r['email'] = ['errore', $x->getMessage()]; } }
    json_out(['ok' => true, 'esito' => $r, 'testo' => ev_testo($p, 'conferma')]);

case 'fi_dati':
    // formazione interna: test del mese, azioni correttive, refresh, materiale per committente e lingua
    $u = str_richiedi('str_formazione'); $az = AZ(); $mese = (string)($_GET['mese'] ?? '') ?: substr(pr_oggi(), 0, 7);
    if (!preg_match('/^\d{4}-\d\d$/', $mese)) errore('Mese non valido.');
    json_out(fi_dati($az, $mese, $u));

case 'fi_assegna':
    $u = str_richiedi('str_formazione', 'M'); $mese = (string)(input()['mese'] ?? '') ?: substr(pr_oggi(), 0, 7);
    if ($mese < substr(pr_oggi(), 0, 7)) errore('Non si assegnano test per i mesi passati.');
    $n = fi_assegna(AZ(), $mese); registra('fi_assegna', "$mese: $n test"); json_out(['ok' => true, 'assegnati' => $n]);

case 'fi_test':
    // dettaglio di un test: domande in italiano con la risposta data e quella giusta
    $u = str_richiedi('str_formazione'); $st = db()->prepare('SELECT t.*, d.cognome, d.nome FROM fi_test t JOIN dipendenti d ON d.id = t.dipendente_id WHERE t.id = ? AND t.azienda_id = ?');
    $st->execute([(int)($_GET['id'] ?? 0), AZ()]); $t = $st->fetch(); if (!$t) errore('Test non trovato.', 404); str_dip_visibile($u, (int)$t['dipendente_id']);
    json_out(['id' => (int)$t['id'], 'dipendente' => trim($t['cognome'] . ' ' . $t['nome']), 'mese' => $t['mese'], 'lingua' => $t['lingua'], 'stato' => fi_stato($t), 'punteggio' => $t['punteggio'] === null ? null : (int)$t['punteggio'],
        'esito' => fi_esito($t['punteggio'] === null ? null : (int)$t['punteggio']), 'iniziato' => $t['iniziato'] ? pr_locale($t['iniziato'], 'Y-m-d H:i') : null, 'consegnato' => $t['consegnato'] ? pr_locale($t['consegnato'], 'Y-m-d H:i') : null,
        'durata' => fi_durata($t), 'domande' => $t['consegnato'] !== null ? fi_correzione($t, 'it') : fi_domande_test($t, 'it'), 'errori' => fi_errori_arg($t)]);

case 'fi_test_annulla':
    // test assegnato per errore o da rifare: si toglie (se non consegnato) e al prossimo accesso ne arriva uno nuovo
    $u = str_richiedi('str_formazione', 'M'); $id = (int)(input()['id'] ?? 0);
    $t = db()->query("SELECT * FROM fi_test WHERE id = $id AND azienda_id = " . AZ())->fetch(); if (!$t) errore('Test non trovato.', 404);
    if ($t['consegnato'] !== null) errore('Test già consegnato: il risultato resta nello storico.');
    db()->prepare('DELETE FROM fi_test WHERE id = ?')->execute([$id]); registra('fi_test_annulla', "test $id ({$t['mese']}) dipendente {$t['dipendente_id']}"); json_out(['ok' => true]);

case 'fi_img':
    // immagine di una domanda (schema ASPI ritagliato o disegno), per il gestionale
    str_richiedi('str_formazione'); $x = fi_img_file((string)($_GET['r'] ?? '')); if (!$x) errore('Immagine non trovata.', 404);
    header('Content-Type: ' . $x[1]); header('Cache-Control: private, max-age=86400'); header('X-Content-Type-Options: nosniff'); readfile($x[0]); exit;
case 'fi_scheda':
    // anteprima di una scheda IGSA in una lingua (dal testo del programma)
    str_richiedi('str_formazione'); $c = (string)($_GET['codice'] ?? ''); $l = (string)($_GET['lingua'] ?? 'it');
    $html = fi_scheda_html($c, in_array($l, FI_LINGUE, true) ? $l : 'it'); if ($html === '') errore('Scheda non trovata.', 404);
    header('Content-Type: text/html; charset=utf-8'); header('X-Content-Type-Options: nosniff'); echo $html; exit;

case 'fi_domande':
    // v207: banca delle domande (programma + modifiche del gestionale) in una lingua; lingue in cui ogni domanda è disponibile
    str_richiedi('str_formazione'); $l = in_array($_GET['lingua'] ?? '', FI_LINGUE, true) ? $_GET['lingua'] : 'it'; $T = fi_testi($l); $B = fi_banca();
    json_out(['lingua' => $l, 'rtl' => in_array($l, FI_RTL, true) ? 1 : 0, 'argomenti' => $T['argomenti'], 'aiChiave' => impostazione('fi_ai_chiave', '') !== '' ? 1 : 0,
        'lingue' => fi_lingue_elenco(), 'immagini' => fi_immagini(),
        'domande' => array_map(function ($k, $q) use ($l) { $x = fi_dom($k, $l); return ['id' => $k, 'argomento' => $q['arg'], 'testo' => $x[0], 'giusta' => $x[1], 'sbagliate' => [$x[2], $x[3]], 'spiegazione' => $x[4],
            'liv' => $q['liv'], 'img' => $q['img'], 'attiva' => $q['attiva'], 'stato' => $q['stato'], 'lingue' => array_keys($q['t']), 'tradotta' => isset($q['t'][$l]) ? 1 : 0,
            'modificato' => $q['modificato'] ? pr_locale($q['modificato'], 'Y-m-d H:i') : null, 'modificatoDa' => $q['modificatoDa']]; }, array_keys($B), $B)]);

case 'fi_domanda':
    // una domanda con i testi in tutte le lingue (per l'editor)
    str_richiedi('str_formazione'); $id = (string)($_GET['id'] ?? ''); $q = fi_banca()[$id] ?? null; if (!$q) errore('Domanda non trovata.', 404);
    json_out(['id' => $id, 'argomento' => $q['arg'], 'livello' => $q['liv'], 'img' => $q['img'], 'attiva' => $q['attiva'], 'stato' => $q['stato'], 'testi' => (object)$q['t']]);

case 'fi_domanda_salva':
    $u = str_richiedi('str_formazione', 'M'); $in = input(); $nuova = ($in['id'] ?? '') === ''; $id = fi_domanda_salva($in, $u['username']);
    registra('fi_domanda_salva', ($nuova ? 'nuova ' : '') . "domanda $id"); json_out(['ok' => true, 'id' => $id, 'lingue' => array_keys(fi_banca()[$id]['t'])]);

case 'fi_domanda_ripristina':
    str_richiedi('str_formazione', 'M'); $id = (string)(input()['id'] ?? ''); $x = fi_domanda_ripristina($id); registra('fi_domanda_ripristina', "domanda $id: $x"); json_out(['ok' => true, 'esito' => $x]);

case 'fi_traduci':
    str_richiedi('str_formazione', 'M'); $in = input(); json_out(['ok' => true, 'testi' => (object)fi_traduci((array)($in['it'] ?? []), (array)($in['lingue'] ?? []))]);

case 'fi_ai_chiave':
    // chiave della traduzione automatica (cifrata nelle impostazioni; vuota = toglie)
    $u = str_richiedi('str_formazione', 'M'); $k = trim((string)(input()['chiave'] ?? ''));
    db()->prepare('INSERT INTO impostazioni (chiave, valore) VALUES (?, ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)')->execute(['fi_ai_chiave', $k === '' ? '' : posta_cifra($k)]);
    registra('fi_ai_chiave', $k === '' ? 'tolta' : 'impostata'); json_out(['ok' => true]);

case 'fi_genera':
    // schede IGSA come documenti della gestione documentale (Sicurezza › Formazione interna), per committente e lingua
    $u = str_richiedi('str_formazione', 'M'); $in = input(); $cli = array_values(array_filter(array_map('intval', (array)($in['committenti'] ?? []))));
    if (!$cli) errore('Scegli almeno un committente.');
    $n = fi_genera(AZ(), $cli, (array)($in['lingue'] ?? []), $u['username']); registra('fi_genera', count($cli) . " committenti: {$n['creati']} nuovi, {$n['aggiornati']} aggiornati"); json_out(['ok' => true] + $n);

case 'fi_materiale_salva':
    // lingua e committenti di un documento del materiale formativo
    $u = str_richiedi('str_formazione', 'M'); $in = input(); $id = (int)($in['id'] ?? 0); $az = AZ(); $div = fi_div_strade($az);
    $st = db()->prepare("SELECT * FROM allegati WHERE id = ? AND tipo = 'documento' AND azienda_id = ? AND categoria_id IN (" . implode(',', fi_categorie($div)) . ')'); $st->execute([$id, $az]); if (!$st->fetch()) errore('Documento non trovato.', 404);
    $l = (string)($in['lingua'] ?? ''); if ($l !== '' && !in_array($l, FI_LINGUE, true)) errore('Lingua non valida.');
    db()->prepare('UPDATE allegati SET lingua = ?, descrizione = ? WHERE id = ?')->execute([$l ?: null, testo($in['titolo'] ?? '', 255, true, 'Titolo'), $id]);
    if (isset($in['committenti'])) { db()->prepare("DELETE FROM allegati_link WHERE allegato_id = ? AND oggetto = 'cliente'")->execute([$id]);
        foreach (array_unique(array_map('intval', (array)$in['committenti'])) as $c) if ($c && db()->query("SELECT 1 FROM clienti WHERE id = $c AND azienda_id = $az")->fetchColumn()) db()->prepare("INSERT INTO allegati_link (allegato_id, oggetto, ref_id) VALUES (?, 'cliente', ?)")->execute([$id, $c]); }
    json_out(['ok' => true]);

case 'fi_materiale_carica':
    $u = str_richiedi('str_formazione', 'M'); $n = fi_materiale_carica(AZ(), $_FILES['file'] ?? [], testo($_POST['titolo'] ?? '', 255, false, 'Titolo'), (string)($_POST['lingua'] ?? ''), json_decode((string)($_POST['committenti'] ?? '[]'), true) ?: [], (int)($_POST['categoriaId'] ?? 0), $u['username']);
    registra('fi_materiale_carica', "$n documenti"); json_out(['ok' => true, 'caricati' => $n]);

case 'fi_materiale_elimina':
    $u = str_richiedi('str_formazione', 'M'); $id = (int)(input()['id'] ?? 0); $az = AZ();
    $st = db()->prepare("SELECT * FROM allegati WHERE id = ? AND tipo = 'documento' AND azienda_id = ? AND categoria_id IN (" . implode(',', fi_categorie(fi_div_strade($az))) . ')'); $st->execute([$id, $az]); $x = $st->fetch(); if (!$x) errore('Documento non trovato.', 404);
    db()->prepare('DELETE FROM allegati WHERE id = ?')->execute([$id]); @unlink(cartella_allegati() . '/' . $x['file']); registra('fi_materiale_elimina', "$id {$x['nome']}"); json_out(['ok' => true]);

case 'fi_file':
    // materiale formativo o foto di un refresh (per chi gestisce la formazione)
    str_richiedi('str_formazione'); $az = AZ(); $st = db()->prepare('SELECT * FROM allegati WHERE id = ? AND azienda_id = ?'); $st->execute([(int)($_GET['id'] ?? 0), $az]); $x = $st->fetch();
    if (!$x || !($x['tipo'] === 'fi_refresh' || ($x['tipo'] === 'documento' && in_array((int)$x['categoria_id'], fi_categorie(fi_div_strade($az)), true)))) errore('Documento non trovato.', 404);
    $path = cartella_allegati() . '/' . $x['file']; if (!is_file($path)) errore('File non trovato sul server.', 404);
    header('Content-Type: ' . $x['mime'] . (str_starts_with($x['mime'], 'text/') ? '; charset=utf-8' : '')); header('Content-Length: ' . filesize($path)); header("Content-Disposition: inline; filename*=UTF-8''" . rawurlencode($x['nome']));
    header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, no-store'); readfile($path); exit;

case 'fi_azioni_crea':
    // azioni correttive dai test (argomenti sbagliati) o per dipendenti scelti
    $u = str_richiedi('str_formazione', 'M'); $in = input(); $az = AZ(); $tipo = array_key_exists($in['tipo'] ?? '', FI_AZIONI) ? $in['tipo'] : 'refresh';
    $desc = testo($in['descrizione'] ?? '', 2000, false, 'Descrizione'); $scad = data_iso($in['scadenza'] ?? '', 'Scadenza'); $n = 0;
    $ins = db()->prepare("INSERT INTO fi_azioni (azienda_id, dipendente_id, test_id, tipo, argomenti, descrizione, scadenza, creato, creato_da) VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)");
    foreach (array_filter(array_map('intval', (array)($in['test'] ?? []))) as $tid) {
        $t = db()->query("SELECT * FROM fi_test WHERE id = $tid AND azienda_id = $az")->fetch(); if (!$t) continue; str_dip_visibile($u, (int)$t['dipendente_id']);
        if (db()->query("SELECT 1 FROM fi_azioni WHERE test_id = $tid AND stato = 'aperta'")->fetchColumn()) continue;   // già aperta per questo test
        $E = fi_errori_arg($t); arsort($E); $ins->execute([$az, $t['dipendente_id'], $tid, $tipo, implode(',', array_keys($E)), $desc ?: null, $scad, $u['username']]); $n++;
    }
    foreach (array_filter(array_map('intval', (array)($in['dipendenti'] ?? []))) as $d) { str_dip_visibile($u, $d);
        $arg = implode(',', array_intersect(array_keys(FI_ARGOMENTI), (array)($in['argomenti'] ?? []))); $ins->execute([$az, $d, null, $tipo, $arg, $desc ?: null, $scad, $u['username']]); $n++; }
    registra('fi_azioni_crea', "$n azioni ($tipo)"); json_out(['ok' => true, 'create' => $n]);

case 'fi_azione_salva':
    $u = str_richiedi('str_formazione', 'M'); $in = input(); $id = (int)($in['id'] ?? 0); $a = db()->query("SELECT * FROM fi_azioni WHERE id = $id AND azienda_id = " . AZ())->fetch(); if (!$a) errore('Azione non trovata.', 404);
    if (!empty($in['elimina'])) { if ($a['evento_id']) errore('L\'azione è in un refresh programmato: toglila dal refresh o chiudila.'); db()->prepare('DELETE FROM fi_azioni WHERE id = ?')->execute([$id]); registra('fi_azione_elimina', "azione $id"); json_out(['ok' => true]); }
    $stato = ($in['stato'] ?? $a['stato']) === 'chiusa' ? 'chiusa' : 'aperta'; $tipo = array_key_exists($in['tipo'] ?? '', FI_AZIONI) ? $in['tipo'] : $a['tipo'];
    $arg = isset($in['argomenti']) ? implode(',', array_intersect(array_keys(FI_ARGOMENTI), (array)$in['argomenti'])) : $a['argomenti'];
    db()->prepare("UPDATE fi_azioni SET tipo = ?, argomenti = ?, descrizione = ?, scadenza = ?, esito = ?, stato = ?, chiuso = IF(? = 'chiusa', COALESCE(chiuso, UTC_TIMESTAMP()), NULL), chiuso_da = IF(? = 'chiusa', ?, '') WHERE id = ?")
        ->execute([$tipo, $arg, testo($in['descrizione'] ?? $a['descrizione'], 2000, false, 'Descrizione') ?: null, data_iso($in['scadenza'] ?? $a['scadenza'], 'Scadenza'), testo($in['esito'] ?? $a['esito'], 2000, false, 'Esito') ?: null, $stato, $stato, $stato, $u['username'], $id]);
    registra('fi_azione_salva', "azione $id: $stato"); json_out(['ok' => true]);

case 'fi_refresh_programma':
    $u = str_richiedi('str_formazione', 'M'); $id = fi_refresh_programma(AZ(), $u, input()); registra('fi_refresh_programma', "evento $id"); json_out(['ok' => true, 'id' => $id]);

case 'fi_refresh':
    $u = str_richiedi('str_formazione'); $r = fi_refresh_json(fi_refresh_carica(AZ(), (int)($_GET['id'] ?? 0)), true); $r['modifica'] = puo($u, 'str_formazione', 'M') ? 1 : 0; json_out($r);

case 'fi_refresh_salva':
    // report del refresh dal gestionale (form multipart: verbale, esiti in JSON, foto; «chiudi» registra le presenze)
    $u = str_richiedi('str_formazione', 'M'); $az = AZ(); $id = (int)($_POST['id'] ?? 0);
    $in = ['esiti' => json_decode((string)($_POST['esiti'] ?? '{}'), true) ?: [], 'chiudi' => !empty($_POST['chiudi'])]; if (isset($_POST['verbale'])) $in['verbale'] = (string)$_POST['verbale'];
    if (isset($_POST['docenteId'])) { $doc = (int)$_POST['docenteId'] ?: null; if ($doc && !db()->query("SELECT 1 FROM v_dipendenti_strade WHERE id = $doc AND azienda_id = $az")->fetchColumn()) errore('Docente non valido.'); fi_refresh_carica($az, $id); db()->prepare('UPDATE fi_refresh SET docente_id = ? WHERE evento_id = ?')->execute([$doc, $id]); }
    $nf = fi_refresh_foto($az, $id, $_FILES['file'] ?? [], $u['username']); $x = fi_refresh_salva($az, $id, $in, $u['username']);
    registra('fi_refresh_salva', "refresh $id" . ($nf ? ", $nf foto" : '') . ($in['chiudi'] ? ', chiuso' : '')); json_out($x + ['foto' => $nf]);

case 'fi_foto_elimina':
    $u = str_richiedi('str_formazione', 'M'); $id = (int)(input()['id'] ?? 0); $x = db()->query("SELECT * FROM allegati WHERE id = $id AND tipo = 'fi_refresh' AND azienda_id = " . AZ())->fetch(); if (!$x) errore('Foto non trovata.', 404);
    db()->prepare('DELETE FROM allegati WHERE id = ?')->execute([$id]); @unlink(cartella_allegati() . '/' . $x['file']); registra('fi_foto_elimina', "foto $id del refresh {$x['ref_id']}"); json_out(['ok' => true]);

case 'fi_refresh_stampa':
    str_richiedi('str_formazione'); header('Content-Type: text/html; charset=utf-8'); echo fi_refresh_stampa(AZ(), (int)($_GET['id'] ?? 0), 'api.php?a=fi_file&id='); exit;

case 'str_corsi':
    // Costi e pagamenti: eventi (non annullati) con totale da pagare, stato del pagamento e RP, del personale o dei mezzi e attrezzature (v208: solo i tipi che generano costi)
    $amb = ($_GET['ambito'] ?? '') === 'mezzi' ? 'mezzi' : 'personale'; $u = cp_richiedi($amb); $az = AZ();
    $anno = (int)($_GET['anno'] ?? date('Y'));
    $A = ev_ambiti($u); $soloPag = !isset($A[$amb]);   // chi registra i pagamenti vede i costi anche senza il calendario (i tipi sensibili solo con il permesso)
    $E = array_values(array_filter(ev_elenco($u, "e.azienda_id = $az AND e.ambito = '$amb' AND YEAR(e.data) = $anno" . ($amb === 'mezzi' ? ' AND mt.costi = 1' : '') . ($soloPag && !puo($u, 'str_dip_sensibili') ? ' AND COALESCE(t.sensibile, 0) = 0' : ''), $soloPag), fn($e) => $e['stato'] !== 'annullato'));
    $t = (int)rp_tipo($az)['id'];   // v214: RP = documenti RP con righe degli eventi di questo ambito
    $rp = array_map(fn($r) => ['id' => (int)$r['id'], 'numero' => 'RP ' . $r['anno'] . '/' . $r['numero'], 'data' => $r['data'], 'fornitore' => $r['fornitore'] ?? '', 'totale' => (float)$r['totale'], 'creatoDa' => $r['creato_da'], 'stato' => $r['stato'],
        'n' => (int)$r['n']], db()->query("SELECT h.*, f.ragione_sociale fornitore, COUNT(DISTINCT x.evento_id) n FROM md_teste h JOIN md_righe r ON r.testa_id = h.id JOIN md_righe_eventi x ON x.riga_id = r.id JOIN str_eventi e ON e.id = x.evento_id
            LEFT JOIN fornitori f ON f.id = h.fornitore_id WHERE h.azienda_id = $az AND h.tipo_id = $t AND h.anno = $anno AND e.ambito = '$amb' GROUP BY h.id ORDER BY h.numero DESC")->fetchAll());
    json_out(['eventi' => $E, 'rp' => $rp, 'ambito' => $amb, 'ambiti' => array_values(array_filter(['personale', 'mezzi'], fn($x) => isset($A[$x]) || puo($u, 'str_pagamenti'))),
        'modifica' => ($A[$amb] ?? '') === 'M' ? 1 : 0, 'pagamenti' => puo($u, 'str_pagamenti', 'M') ? 1 : 0,
        'emailAmministrazione' => ev_config($az)['email_amministrazione'], 'anni' => array_map('intval', db()->query("SELECT DISTINCT YEAR(data) FROM str_eventi WHERE azienda_id = $az AND ambito = '$amb' ORDER BY 1 DESC")->fetchAll(PDO::FETCH_COLUMN))]);

case 'str_forn_listino':
    // voci dei listini del fornitore in vigore oggi (articoli con prezzo), per le righe di costo dei corsi
    $u = richiedi(); if (!puo($u, 'str_eventi') && !puo($u, 'str_eventi_mezzi') && !puo($u, 'str_pagamenti')) errore('Non hai accesso.', 403); str_richiedi();
    $f = (int)($_GET['fornitore'] ?? 0); della_azienda('fornitori', $f, 'Fornitore'); $oggi = data_iso($_GET['data'] ?? '', 'data') ?? gmdate('Y-m-d'); $V = [];   // v209: listino in vigore alla data dell'evento
    foreach (lif_voci($f, $oggi) as $r) $V[] = ['id' => (int)$r['articolo_id'], 'codice' => $r['codice'], 'descrizione' => $r['descrizione'], 'um' => $r['um'], 'prezzo' => (float)$r['prezzo'], 'listinoId' => (int)$r['listino_id'], 'listino' => $r['listino'], 'attivo' => 1];   // v213: documenti LIF autorizzati
    $st = db()->prepare("SELECT COUNT(*) FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id WHERE t.codice = 'LIF' AND h.fornitore_id = ? AND h.stato = 'in_autorizzazione'"); $st->execute([$f]);   // listini in attesa di autorizzazione
    json_out(['voci' => $V, 'gestisce' => lf_puo_proporre($u) ? 1 : 0, 'inAttesa' => (int)$st->fetchColumn()]);

case 'rp_dati':
    // v214: RP di prefatturazione (documento RP): testata, eventi con partecipanti e righe; per un RP nuovo gli eventi scelti (stesso fornitore e ambito)
    $in = input(); $id = (int)($in['id'] ?? 0); $az = AZ();
    if ($id) { $h = rp_mio($id); $amb = rp_ambito($id); $u = cp_richiedi($amb); $ids = array_map('intval', db()->query("SELECT DISTINCT x.evento_id FROM md_righe_eventi x JOIN md_righe r ON r.id = x.riga_id WHERE r.testa_id = $id")->fetchAll(PDO::FETCH_COLUMN)); }
    else { $ids = array_values(array_unique(array_map('intval', (array)($in['eventi'] ?? [])))); if (!$ids) errore('Scegli gli eventi.'); $h = null; $amb = (string)db()->query('SELECT ambito FROM str_eventi WHERE id = ' . $ids[0])->fetchColumn(); $u = cp_richiedi($amb); }
    json_out(rp_json($u, $h, $ids, $amb));

case 'rp_salva':
    // v214: testata e righe dell'RP: ogni riga è di un evento e di un suo partecipante (persona, mezzo o attrezzatura) con l'articolo del listino autorizzato del fornitore valido alla data dell'evento (prezzo del listino)
    $in = input(); $id = (int)($in['id'] ?? 0); $az = AZ(); $t = rp_tipo($az);
    $old = $id ? rp_mio($id) : null; if ($old && $old['stato'] !== 'bozza') errore('L\'RP è confermato: per modificarlo riaprilo.');
    $forn = (int)($in['fornitoreId'] ?? 0); if (!$forn) errore('Scegli il fornitore.'); della_azienda('fornitori', $forn, 'Fornitore');
    $data = data_iso($in['data'] ?? '', 'data') ?: gmdate('Y-m-d'); $note = testo($in['note'] ?? '', 4000, false, 'Note');
    $R = array_values((array)($in['righe'] ?? [])); if (!$R) errore('Aggiungi almeno una riga (un articolo del listino per un partecipante).');
    $EV = []; $amb = null; $altri = $id ? " AND r.testa_id <> $id" : '';
    foreach (array_unique(array_map(fn($r) => (int)($r['eventoId'] ?? 0), $R)) as $eid) {
        $e = db()->query("SELECT * FROM str_eventi WHERE id = $eid AND azienda_id = $az")->fetch(); if (!$e) errore('Evento non trovato.', 404);
        if ((int)$e['fornitore_id'] !== $forn) errore("«{$e['titolo']}» è di un altro fornitore: un RP è per un solo fornitore.");
        if ($e['stato'] === 'annullato') errore("«{$e['titolo']}» è annullato.");
        if ($amb !== null && $e['ambito'] !== $amb) errore('Un RP è per un solo ambito (personale oppure mezzi e attrezzature).'); $amb = $e['ambito'];
        if ($x = db()->query("SELECT h.anno, h.numero FROM md_righe_eventi x JOIN md_righe r ON r.id = x.riga_id JOIN md_teste h ON h.id = r.testa_id WHERE x.evento_id = $eid$altri LIMIT 1")->fetch()) errore("«{$e['titolo']}» è già nell'RP {$x['anno']}/{$x['numero']}.");
        $P = []; if ($e['ambito'] === 'mezzi') { foreach (db()->query("SELECT id, mezzo_id, attrezzatura_id FROM str_evento_mezzi WHERE evento_id = $eid") as $p) $P[$p['attrezzatura_id'] ? 'a' . $p['attrezzatura_id'] : 'm' . $p['mezzo_id']] = ['mzpart_id', (int)$p['id']]; }
        else foreach (db()->query("SELECT id, dipendente_id FROM str_evento_part WHERE evento_id = $eid") as $p) $P['d' . $p['dipendente_id']] = ['part_id', (int)$p['id']];
        $EV[$eid] = ['e' => $e, 'P' => $P, 'V' => lif_voci($forn, $e['data'])];
    }
    $u = cp_richiedi($amb, 'M');
    $X = []; foreach ($R as $i => $r) {
        $n = 'Riga ' . ($i + 1); $ev = $EV[(int)$r['eventoId']]; $k = (string)($r['part'] ?? '');
        if (!isset($ev['P'][$k])) errore("$n («{$ev['e']['titolo']}»): scegli " . ($amb === 'mezzi' ? 'il mezzo o l\'attrezzatura' : 'la persona') . ' dell\'evento.');
        $art = (int)($r['voceId'] ?? 0); if (!$art) errore("$n: scegli l'articolo dal listino del fornitore.");
        if (!isset($ev['V'][$art])) { $a = db()->query("SELECT codice FROM articoli WHERE id = $art")->fetchColumn(); errore("$n: l'articolo " . ($a ?: $art) . ' non è in un listino autorizzato del fornitore valido il ' . date('d/m/Y', strtotime($ev['e']['data'])) . ': proponilo in Acquisti → Listini fornitori.'); }
        $q = numero_dec_o_null($r['quantita'] ?? null, 'Quantità', 999999, 3); if ($q === null || $q <= 0) errore("$n: indica la quantità.");
        $v = $ev['V'][$art];
        $X[] = ['articolo_id' => $art, 'descrizione' => testo($r['descrizione'] ?? '', 255, false, 'Descrizione') ?: $v['descrizione'], 'um' => $v['um'], 'quantita' => $q, 'prezzo' => (float)$v['prezzo'], 'origine_riga_id' => (int)$v['riga_id'],
            'note' => '', 'ev' => [(int)$r['eventoId'], $ev['P'][$k]]];
    }
    $pdo = db(); $pdo->beginTransaction();
    if ($id) { $pdo->prepare('UPDATE md_teste SET data = ?, fornitore_id = ?, note = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute([$data, $forn, $note, $u['username'], $id]); md_righe_scrivi($id, $X); md_totale($id); }
    else $id = md_crea($az, 'RP', ['data' => $data, 'fornitore_id' => $forn, 'note' => $note, 'stato' => 'bozza'], $X, $u['username']);
    $ins = $pdo->prepare('INSERT INTO md_righe_eventi (riga_id, evento_id, part_id, mzpart_id) VALUES (?, ?, ?, ?)');
    foreach ($pdo->query("SELECT id FROM md_righe WHERE testa_id = $id ORDER BY ordine")->fetchAll(PDO::FETCH_COLUMN) as $i => $rid) { [$eid, [$col, $pid]] = $X[$i]['ev']; $ins->execute([$rid, $eid, $col === 'part_id' ? $pid : null, $col === 'mzpart_id' ? $pid : null]); }
    if (!empty($in['conferma'])) $pdo->exec("UPDATE md_teste SET stato = 'confermato', confermato_il = UTC_TIMESTAMP(), confermato_da = " . $pdo->quote($u['username']) . " WHERE id = $id");
    $pdo->commit(); $h = rp_mio($id);
    registra('rp_salva', "RP {$h['anno']}/{$h['numero']} € " . number_format((float)$h['totale'], 2, ',', '.') . (!empty($in['conferma']) ? ' confermato' : ''));
    json_out(['ok' => true, 'id' => $id]);

case 'rp_azione':
    // v214: riapri (torna in bozza) o elimina l'RP (gli eventi tornano liberi), se nessun evento è pagato
    $in = input(); $h = rp_mio((int)($in['id'] ?? 0)); $u = cp_richiedi(rp_ambito((int)$h['id']), 'M'); $az_ = (string)($in['azione'] ?? '');
    if ((int)db()->query("SELECT COUNT(*) FROM md_righe r JOIN md_righe f ON f.origine_riga_id = r.id JOIN md_teste x ON x.id = f.testa_id WHERE r.testa_id = {$h['id']} AND x.stato <> 'annullato'")->fetchColumn()) errore('L\'RP è già nella fattura del fornitore.');
    if ($az_ === 'riapri') db()->prepare("UPDATE md_teste SET stato = 'bozza', confermato_il = NULL, confermato_da = '' WHERE id = ?")->execute([$h['id']]);
    elseif ($az_ === 'conferma') { if ($h['stato'] !== 'bozza') errore('L\'RP è già confermato.'); db()->prepare("UPDATE md_teste SET stato = 'confermato', confermato_il = UTC_TIMESTAMP(), confermato_da = ? WHERE id = ?")->execute([$u['username'], $h['id']]); }
    elseif ($az_ === 'elimina') db()->prepare('DELETE FROM md_teste WHERE id = ?')->execute([$h['id']]);
    else errore('Azione non valida.');
    registra('rp_' . $az_, "RP {$h['anno']}/{$h['numero']}"); json_out(['ok' => true]);

case 'str_rp_stampa':
    $u = richiedi(); if (!puo($u, 'str_eventi') && !puo($u, 'str_eventi_mezzi') && !puo($u, 'str_pagamenti')) errore('Non hai accesso.', 403); str_richiedi(); $az = AZ();
    $r = rp_mio((int)($_GET['id'] ?? 0)); $id = (int)$r['id']; $amb = rp_ambito($id);
    $f = db()->query('SELECT * FROM fornitori WHERE id = ' . (int)$r['fornitore_id'])->fetch() ?: [];
    $D = rp_json($u, $r, array_map('intval', db()->query("SELECT DISTINCT x.evento_id FROM md_righe_eventi x JOIN md_righe q ON q.id = x.riga_id WHERE q.testa_id = $id")->fetchAll(PDO::FETCH_COLUMN)), $amb, true);
    $h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); $eur = fn($v) => '€ ' . number_format((float)$v, 2, ',', '.'); $num = 'RP ' . $r['anno'] . '/' . $r['numero'];
    header('Content-Type: text/html; charset=utf-8'); header('X-Content-Type-Options: nosniff');
    echo '<!DOCTYPE html><html lang="it"><head><meta charset="utf-8"><title>' . $num . '</title><style>body{font:12.5px/1.45 Arial,sans-serif;margin:30px;max-width:900px}h1{font-size:20px;margin:0}table{border-collapse:collapse;width:100%;margin-top:10px}td,th{border:1px solid #bbb;padding:4px 7px;text-align:left;vertical-align:top}th{background:#eee}.n{text-align:right;white-space:nowrap}.box{display:flex;gap:30px;margin:14px 0}.box>div{flex:1;border:1px solid #ccc;border-radius:6px;padding:8px}@media print{button{display:none}}</style></head><body>'
        . '<button onclick="print()">Stampa</button><h1>' . $h(nome_azienda($az)) . ' · Prefatturazione ' . $num . ($r['stato'] === 'bozza' ? ' (bozza)' : '') . '</h1><div>Data ' . date('d/m/Y', strtotime($r['data'])) . ' · preparato da ' . $h($r['creato_da']) . '</div>'
        . '<div class="box"><div><b>Fornitore</b><br>' . $h($f['ragione_sociale'] ?? '-') . '<br>' . $h(trim(($f['indirizzo'] ?? '') . ' ' . ($f['cap'] ?? '') . ' ' . ($f['citta'] ?? '') . (!empty($f['provincia']) ? ' (' . $f['provincia'] . ')' : ''))) . (!empty($f['partita_iva']) ? '<br>P.IVA ' . $h($f['partita_iva']) : '') . (!empty($f['codice_fiscale']) ? ' · CF ' . $h($f['codice_fiscale']) : '') . (!empty($f['iban']) ? '<br>IBAN ' . $h($f['iban']) : '') . '</div>'
        . '<div><b>Scopo</b><br>' . ($amb === 'mezzi' ? 'Riepilogo dei lavori svolti dal fornitore su mezzi e attrezzature (revisioni, verifiche, manutenzioni…)' : 'Riepilogo dei corsi ed eventi svolti dal fornitore per il personale') . ', da usare per il controllo e la registrazione della fattura del fornitore.</div></div>'
        . '<table><tr><th>Data</th><th>Evento</th><th>' . ($amb === 'mezzi' ? 'Mezzo / attrezzatura' : 'Persona') . '</th><th>Articolo</th><th class="n">Q.tà</th><th class="n">Prezzo</th><th class="n">Importo</th></tr>';
    foreach ($D['eventi'] as $e) foreach ($D['righe'] as $k) if ($k['eventoId'] === $e['id'])
        echo '<tr><td>' . date('d/m/Y', strtotime($e['data'])) . '</td><td>' . $h($e['titolo']) . ($e['tipoNome'] ? '<br><small>' . $h($e['tipoNome']) . '</small>' : '') . '</td><td>' . $h($k['partNome']) . '</td><td>' . $h(trim($k['codice'] . ' ' . $k['descrizione'])) . '</td><td class="n">' . $h(rtrim(rtrim(number_format($k['quantita'], 3, ',', ''), '0'), ',')) . ' ' . $h($k['um']) . '</td><td class="n">' . $eur($k['prezzo']) . '</td><td class="n">' . $eur($k['importo']) . '</td></tr>';
    echo '<tr><th colspan="6" class="n">Totale imponibile</th><th class="n">' . $eur($r['totale']) . '</th></tr></table>' . ($r['note'] ? '<p><b>Note:</b> ' . nl2br($h($r['note'])) . '</p>' : '') . '</body></html>'; exit;

/* ================= timbrature: il vecchio link personale è disattivato (v191), si timbra dall'app IGSA lavoro ================= */
case 'timbra':
    http_response_code(410); header('Content-Type: text/html; charset=utf-8'); header('X-Robots-Tag: noindex');
    exit('<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><p style="font:18px system-ui;padding:20px">Questo link di timbratura non è più attivo: per timbrare usa l\'app <b>IGSA lavoro</b>. Chiedi utente e password all\'ufficio.</p>');
case 'tb_dati':
case 'tb_cantieri':
case 'tb_registra':
case 'tb_anomalia':
    errore('Il link di timbratura non è più attivo: per timbrare usa l\'app IGSA lavoro.', 410);
case 'tb_link':
    errore('Il link personale di timbratura non esiste più: si timbra dall\'app IGSA lavoro (Amministrazione › Utenti dell\'app).', 410);
case 'tb_allegato':
    errore('Il link di timbratura non è più attivo: per timbrare usa l\'app IGSA lavoro.', 410);

case 'appu_dati':
case 'appu_crea':
case 'appu_ruolo':
case 'appu_password':
case 'appu_attivo':
case 'appu_revoca':
    // Amministrazione › Utenti dell'app: dipendenti in forza della divisione stradale con utente, ruolo e telefono; creazione dell'utente con password provvisoria
    $me = richiedi_amministratore(); $in = $metodo === 'POST' ? input() : $_GET;
    $d = acc_divisione($me, (int)($in['divisione'] ?? $in['divisioneId'] ?? 0)); if ($d['codice'] !== 'strade') errore('L\'app è della divisione Strade e autostrade.');
    $div = (int)$d['id']; $az = (int)$d['azienda_id']; $R = ruoli_div($div); $SA = ruoli_solo_app($div); $P = permessi_div($div);
    $appR = array_values(array_filter(array_keys($R), fn($c) => (bool)array_filter(array_keys(FUNZIONI_STRADE), fn($f) => str_starts_with($f, 'app_') && FUNZIONI_STRADE[$f][1] === 'app' && ($P[$c][$f] ?? 'N') === 'M')));
    $dipDi = function (int $id) use ($div) { $st = db()->prepare("SELECT * FROM v_dipendenti_strade WHERE id = ? AND divisione_id = ?"); $st->execute([$id, $div]); return $st->fetch() ?: errore('Dipendente non trovato.', 404); };
    $utDi = function (int $id) use ($az) { $st = db()->prepare('SELECT u.* FROM utenti u JOIN dipendenti d ON d.utente_id = u.id WHERE u.id = ? AND d.azienda_id = ?'); $st->execute([$id, $az]); return $st->fetch() ?: errore('Utente non trovato.', 404); };
    if ($a === 'appu_crea') {
        $x = $dipDi((int)($in['dipendenteId'] ?? 0)); if ($x['stato'] !== 'in_forza') errore('Il dipendente non è in forza.');
        if ($x['utente_id']) errore('Il dipendente ha già un utente: cambia il ruolo o crea una nuova password.');
        $r = (string)($in['ruolo'] ?? ''); if (!in_array($r, $appR, true)) errore('Scegli un ruolo con le funzioni dell\'app (es. Operaio, Caposquadra).');
        $un = app_username($x['cognome'], $x['nome']); $pw = app_password_provvisoria(); $pdo = db(); $pdo->beginTransaction();
        $pdo->prepare("INSERT INTO utenti (username, nome, email, ruolo, attivo, password_hash, cambio_password) VALUES (?, ?, '', 'utente', 1, ?, 1)")->execute([$un, mb_substr(trim($x['cognome'] . ' ' . $x['nome']), 0, 120), password_hash($pw, PASSWORD_DEFAULT)]);
        $uid = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO utenti_accessi (utente_id, divisione_id, ruolo, area_id, sola_lettura) VALUES (?, ?, ?, ?, 0)')->execute([$uid, $div, $r, $x['area_id'] ?: null]);
        $pdo->prepare('INSERT IGNORE INTO utenti_aziende (utente_id, azienda_id, admin) VALUES (?, ?, 0)')->execute([$uid, $az]);
        $pdo->prepare('UPDATE dipendenti SET utente_id = ? WHERE id = ?')->execute([$uid, $x['id']]);
        $pdo->commit(); registra('appu_crea', "$un ({$x['cognome']} {$x['nome']}) ruolo $r");
        json_out(['ok' => true, 'username' => $un, 'password' => $pw, 'nome' => trim($x['cognome'] . ' ' . $x['nome']), 'telefono' => ev_telefono((string)$x['telefono']), 'url' => ev_url() . 'app/']);
    }
    if ($a === 'appu_ruolo') {
        $u = $utDi((int)($in['utenteId'] ?? 0)); $r = (string)($in['ruolo'] ?? '');
        if (!in_array($r, $appR, true)) errore('Scegli un ruolo con le funzioni dell\'app.');
        if (!utente_solo_app($u)) errore('Questo utente entra anche nel gestionale: cambia il suo ruolo in Utenti e accessi.');
        $st = db()->prepare('SELECT area_id FROM dipendenti_divisioni WHERE dipendente_id = (SELECT id FROM dipendenti WHERE utente_id = ? LIMIT 1) AND divisione_id = ?'); $st->execute([$u['id'], $div]);
        db()->prepare('INSERT INTO utenti_accessi (utente_id, divisione_id, ruolo, area_id, sola_lettura) VALUES (?, ?, ?, ?, 0) ON DUPLICATE KEY UPDATE ruolo = VALUES(ruolo)')->execute([$u['id'], $div, $r, $st->fetchColumn() ?: null]);
        registra('appu_ruolo', "{$u['username']} ruolo $r"); json_out(['ok' => true]);
    }
    if ($a === 'appu_password') {
        $u = $utDi((int)($in['utenteId'] ?? 0)); if (!utente_solo_app($u)) errore('Questo utente entra anche nel gestionale: la password si cambia in Utenti e accessi.');
        $pw = app_password_provvisoria(); db()->prepare('UPDATE utenti SET password_hash = ?, cambio_password = 1 WHERE id = ?')->execute([password_hash($pw, PASSWORD_DEFAULT), $u['id']]);
        $x = db()->query('SELECT * FROM dipendenti WHERE utente_id = ' . (int)$u['id'] . ' LIMIT 1')->fetch();
        registra('appu_password', $u['username']); json_out(['ok' => true, 'username' => $u['username'], 'password' => $pw, 'nome' => $u['nome'], 'telefono' => ev_telefono((string)($x['telefono'] ?? '')), 'url' => ev_url() . 'app/']);
    }
    if ($a === 'appu_attivo') {
        $u = $utDi((int)($in['utenteId'] ?? 0)); if (!utente_solo_app($u)) errore('Questo utente entra anche nel gestionale: si disattiva in Utenti e accessi.');
        db()->prepare('UPDATE utenti SET attivo = ? WHERE id = ?')->execute([empty($in['attivo']) ? 0 : 1, $u['id']]);
        registra('appu_attivo', $u['username'] . (empty($in['attivo']) ? ' disattivato' : ' attivato')); json_out(['ok' => true]);
    }
    if ($a === 'appu_revoca') {
        $x = db()->query('SELECT * FROM app_dispositivi WHERE id = ' . (int)($in['id'] ?? 0) . " AND azienda_id = $az")->fetch(); if (!$x) errore('Telefono non trovato.', 404);
        db()->prepare('UPDATE app_dispositivi SET revocato = UTC_TIMESTAMP(), revocato_da = ? WHERE id = ? AND revocato IS NULL')->execute([$me['username'], $x['id']]);
        registra('app_revoca', "dispositivo {$x['id']} dipendente {$x['dipendente_id']}"); json_out(['ok' => true]);
    }
    $U = []; foreach (db()->query("SELECT u.id, u.username, u.attivo, u.cambio_password, u.ultimo_accesso, a.ruolo FROM utenti u LEFT JOIN utenti_accessi a ON a.utente_id = u.id AND a.divisione_id = $div") as $r) $U[(int)$r['id']] = $r;
    $T = []; foreach (db()->query("SELECT * FROM app_dispositivi WHERE azienda_id = $az AND revocato IS NULL ORDER BY id") as $t) $T[(int)$t['dipendente_id']] = $t;
    $out = [];
    foreach (db()->query("SELECT d.id, d.cognome, d.nome, d.codice_project, d.utente_id, d.area_id, m.valore mansione FROM v_dipendenti_strade d LEFT JOIN str_tabelle m ON m.id = d.mansione_id WHERE d.divisione_id = $div AND d.stato = 'in_forza' ORDER BY d.cognome, d.nome") as $x) {
        $u = $x['utente_id'] ? ($U[(int)$x['utente_id']] ?? null) : null; $t = $T[(int)$x['id']] ?? null;
        $out[] = ['id' => (int)$x['id'], 'nome' => trim($x['cognome'] . ' ' . $x['nome']), 'matricola' => $x['codice_project'] ?? '', 'mansione' => $x['mansione'] ?? '',
            'utente' => $u ? ['id' => (int)$x['utente_id'], 'username' => $u['username'], 'attivo' => (int)$u['attivo'], 'provvisoria' => (int)$u['cambio_password'], 'ruolo' => $u['ruolo'] ?? '', 'soloApp' => utente_solo_app(['id' => (int)$x['utente_id'], 'ruolo' => 'utente'])] : null,
            'telefono' => $t ? ['id' => (int)$t['id'], 'nome' => $t['nome'], 'piattaforma' => $t['piattaforma'], 'versione' => $t['versione'], 'creato' => $t['creato'], 'ultimo' => $t['ultimo_accesso'], 'conUtente' => $t['utente_id'] !== null] : null];
    }
    $Rl = []; foreach ($R as $c => $n) $Rl[] = ['codice' => $c, 'nome' => $n, 'soloApp' => in_array($c, $SA, true) ? 1 : 0, 'app' => in_array($c, $appR, true) ? 1 : 0,
        'funzioni' => array_values(array_map(fn($f) => substr($f, 4), array_filter(array_keys(FUNZIONI_STRADE), fn($f) => FUNZIONI_STRADE[$f][1] === 'app' && ($P[$c][$f] ?? 'N') === 'M')))];
    json_out(['divisione' => ['id' => $div, 'nome' => $d['nome']], 'ruoli' => $Rl, 'dipendenti' => $out, 'url' => ev_url() . 'app/',
        'funzioni' => array_values(array_map(fn($f) => ['k' => substr($f, 4), 'nome' => preg_replace('/^App IGSA lavoro: /', '', FUNZIONI_STRADE[$f][0])], array_filter(array_keys(FUNZIONI_STRADE), fn($f) => FUNZIONI_STRADE[$f][1] === 'app')))]);

case 'sic_scheda':
    // scheda di sicurezza compilata dal caposquadra (stampabile)
    $u = str_richiedi(); if (!puo($u, 'str_prestazioni') && !puo($u, 'str_controlroom')) errore('Non hai accesso.', 403);
    $id = (int)($_GET['id'] ?? 0); $x = db()->query('SELECT s.*, CONCAT(d.cognome, \' \', d.nome) dn, k.codice kc, k.descrizione kd FROM str_sic_schede s JOIN v_dipendenti_strade d ON d.id = s.dipendente_id LEFT JOIN v_cantieri_strade k ON k.id = s.cantiere_id WHERE s.id = ' . $id . ' AND s.azienda_id = ' . AZ())->fetch();
    if (!$x) errore('Scheda non trovata.', 404); $M = sic_moduli()[$x['modulo']]; $h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    $R = []; foreach (db()->query("SELECT * FROM str_sic_risposte WHERE scheda_id = $id ORDER BY id") as $r) $R[$r['codice']] = $r;
    $out = '';
    foreach ($M['intestazione'] as $c => $l) $out .= '<tr><td class="k">' . $h($l) . '</td><td colspan="2">' . $h($R["i_$c"]['testo'] ?? '') . '</td></tr>';
    foreach ($M['sezioni'] as $sz) { $out .= '<tr><th colspan="3">' . $h($sz['titolo']) . '</th></tr>';
        foreach ($sz['domande'] as $c => $q) $out .= '<tr><td>' . $h($q) . '</td><td style="white-space:nowrap;font-weight:bold;' . (($R[$c]['valore'] ?? '') === 'no' ? 'color:#b3261e' : '') . '">' . $h($sz['risposte'][$R[$c]['valore'] ?? ''] ?? '') . '</td><td>' . $h($R[$c]['testo'] ?? '') . '</td></tr>'; }
    foreach ($M['testi'] as $c => $l) $out .= '<tr><td class="k">' . $h($l) . '</td><td colspan="2">' . nl2br($h($R["t_$c"]['testo'] ?? '')) . '</td></tr>';
    header('Content-Type: text/html; charset=utf-8'); header('X-Content-Type-Options: nosniff');
    echo '<!DOCTYPE html><html lang="it"><head><meta charset="utf-8"><title>' . $h($M['titolo']) . '</title><style>body{font:13px/1.4 Arial,sans-serif;margin:24px;max-width:900px}table{border-collapse:collapse;width:100%}td,th{border:1px solid #bbb;padding:4px 6px;text-align:left;vertical-align:top}th{background:#eee}.k{color:#555;width:35%}@media print{button{display:none}}</style></head><body><button onclick="print()">Stampa</button>'
        . '<h1 style="font-size:18px">' . $h($M['titolo']) . '</h1><p>' . $h(nome_azienda(AZ())) . ' · cantiere ' . $h(($x['kc'] ?? '') . ' ' . ($x['kd'] ?? '')) . ' · ' . date('d/m/Y', strtotime($x['data'])) . ' ore ' . substr($x['ora'], 0, 5) . ' · compilata da <b>' . $h($x['dn']) . '</b> (firma: ' . $h($x['firma']) . ')</p><table>' . $out . '</table><p><i>' . $h($M['chiusura']) . '</i></p></body></html>';
    exit;

/* ================= magazzini, BT e giacenze ================= */
case 'mag_dati':
    $u = str_richiedi(); if (!puo($u, 'str_magazzino') && !puo($u, 'str_prestazioni')) errore('Non hai accesso.', 403); $az = AZ(); pr_inizializza($az);
    $mag = db()->query("SELECT * FROM str_magazzini WHERE azienda_id = $az ORDER BY nome")->fetchAll();
    $mz = db()->query("SELECT m.id, m.codice, m.descrizione, m.targa, m.furgone, m.caposquadra_id, CONCAT(d.cognome, ' ', d.nome) capo FROM mezzi m LEFT JOIN v_dipendenti_strade d ON d.id = m.caposquadra_id WHERE m.azienda_id = $az AND m.attivo = 1 ORDER BY m.furgone DESC, m.codice")->fetchAll();
    $MA = []; foreach (db()->query('SELECT magazzino_id, area_id FROM str_magazzino_aree') as $x) $MA[(int)$x['magazzino_id']][] = (int)$x['area_id'];
    $MU = []; foreach (db()->query('SELECT magazzino_id, utente_id FROM str_magazzino_utenti') as $x) $MU[(int)$x['magazzino_id']][] = (int)$x['utente_id'];
    json_out(['magazzini' => array_map(fn($g) => ['id' => (int)$g['id'], 'nome' => $g['nome'], 'indirizzo' => $g['indirizzo'], 'lat' => $g['latitudine'] === null ? null : (float)$g['latitudine'], 'lon' => $g['longitudine'] === null ? null : (float)$g['longitudine'], 'note' => $g['note'] ?? '', 'attivo' => (int)$g['attivo'],
            'areaId' => (int)($g['area_id'] ?? 0), 'aree' => $MA[(int)$g['id']] ?? [], 'centrale' => (int)($g['centrale'] ?? 0), 'utenti' => $MU[(int)$g['id']] ?? []], $mag),
        'aree' => array_map(fn($x) => ['id' => (int)$x['id'], 'nome' => $x['nome']], db()->query("SELECT a.id, a.nome FROM aree a JOIN divisioni d ON d.id = a.divisione_id WHERE d.azienda_id = $az AND d.codice = 'strade' AND a.attivo = 1 ORDER BY a.nome")->fetchAll()),
        'utenti' => array_map(fn($x) => ['id' => (int)$x['id'], 'nome' => $x['nome'] ?: $x['username']], db()->query("SELECT DISTINCT u.id, u.nome, u.username FROM utenti u JOIN utenti_accessi ua ON ua.utente_id = u.id JOIN divisioni d ON d.id = ua.divisione_id WHERE d.azienda_id = $az AND d.codice = 'strade' AND u.attivo = 1 ORDER BY u.nome")->fetchAll()),
        'mezzi' => array_map(fn($m) => ['id' => (int)$m['id'], 'nome' => $m['codice'] . ' · ' . $m['descrizione'] . ($m['targa'] ? ' (' . $m['targa'] . ')' : ''), 'furgone' => (int)$m['furgone'], 'caposquadraId' => (int)($m['caposquadra_id'] ?? 0), 'capo' => $m['capo'] ?? ''], $mz),
        'articoli' => array_map(fn($x) => ['id' => (int)$x['id'], 'nome' => $x['codice'] . ' · ' . $x['descrizione'], 'um' => $x['um']], db()->query("SELECT id, codice, descrizione, um FROM articoli a WHERE a.movimenta = 1 AND azienda_id = $az AND attivo = 1 AND " . in_div('articoli', 'a') . " ORDER BY codice")->fetchAll()),
        'capisquadra' => array_map(fn($d) => ['id' => (int)$d['id'], 'nome' => $d['n']], db()->query("SELECT id, CONCAT(cognome, ' ', nome) n FROM v_dipendenti_strade WHERE azienda_id = $az AND stato = 'in_forza' ORDER BY caposquadra DESC, cognome")->fetchAll()),
        'modifica' => puo($u, 'str_magazzino', 'M') ? 1 : 0]);

case 'mag_salva':
    $u = str_richiedi('str_magazzino', 'M'); $in = input(); $id = (int)($in['id'] ?? 0);
    $c = ['nome' => testo($in['nome'] ?? '', 100, true, 'Nome'), 'indirizzo' => testo($in['indirizzo'] ?? '', 200, false, 'Indirizzo'), 'latitudine' => numero_o_null($in['lat'] ?? null, 'Latitudine', 90), 'longitudine' => numero_o_null($in['lon'] ?? null, 'Longitudine', 180),
        'note' => testo($in['note'] ?? '', 2000, false, 'Note'), 'attivo' => empty($in['attivo']) ? 0 : 1, 'area_id' => null, 'centrale' => empty($in['centrale']) ? 0 : 1];
    $okArea = fn($x) => $x && db()->query('SELECT 1 FROM aree a JOIN divisioni d ON d.id = a.divisione_id WHERE a.id = ' . (int)$x . ' AND d.azienda_id = ' . AZ())->fetchColumn();
    if (($x = (int)($in['areaId'] ?? 0)) && $okArea($x)) $c['area_id'] = $x;
    $pdo = db(); $pdo->beginTransaction();
    if ($c['centrale']) $pdo->prepare('UPDATE str_magazzini SET centrale = 0 WHERE azienda_id = ?')->execute([AZ()]);   // un solo magazzino centrale
    if ($id) { della_azienda('str_magazzini', $id, 'Magazzino'); $sets = implode(', ', array_map(fn($x) => "$x = ?", array_keys($c))); $pdo->prepare("UPDATE str_magazzini SET $sets WHERE id = ?")->execute(array_merge(array_values($c), [$id])); }
    else { $pdo->prepare('INSERT INTO str_magazzini (azienda_id, ' . implode(', ', array_keys($c)) . ') VALUES (?' . str_repeat(', ?', count($c)) . ')')->execute(array_merge([AZ()], array_values($c))); $id = (int)$pdo->lastInsertId(); }
    if (isset($in['aree'])) { $pdo->prepare('DELETE FROM str_magazzino_aree WHERE magazzino_id = ?')->execute([$id]); foreach (array_unique(array_map('intval', (array)$in['aree'])) as $x) if ($x !== (int)$c['area_id'] && $okArea($x)) $pdo->prepare('INSERT IGNORE INTO str_magazzino_aree (magazzino_id, area_id) VALUES (?, ?)')->execute([$id, $x]); }
    if (isset($in['utenti'])) { $pdo->prepare('DELETE FROM str_magazzino_utenti WHERE magazzino_id = ?')->execute([$id]); foreach (array_unique(array_map('intval', (array)$in['utenti'])) as $x) if ($x && db()->query('SELECT 1 FROM utenti_aziende WHERE utente_id = ' . $x . ' AND azienda_id = ' . AZ())->fetchColumn()) $pdo->prepare('INSERT IGNORE INTO str_magazzino_utenti (magazzino_id, utente_id) VALUES (?, ?)')->execute([$id, $x]); }
    $pdo->commit();
    registra('mag_salva', $c['nome']); json_out(['ok' => true, 'id' => $id]);

case 'mag_giacenze':
    // giacenze di un magazzino o di un mezzo (furgone)
    $u = str_richiedi(); if (!puo($u, 'str_magazzino') && !puo($u, 'str_prestazioni')) errore('Non hai accesso.', 403); $az = AZ();
    $tipo = ($_GET['tipo'] ?? '') === 'mezzo' ? 'mezzo' : 'magazzino'; $id = (int)($_GET['id'] ?? 0); della_azienda($tipo === 'mezzo' ? 'mezzi' : 'str_magazzini', $id, 'Luogo');
    $G = mag_giacenze($az, $tipo, $id);
    $escl = (int)($_GET['esclusa'] ?? 0);   // prestazione in modifica: le sue quantità tornano disponibili
    if ($escl) foreach (db()->query("SELECT articolo_id, SUM(quantita) q FROM str_movimenti WHERE ((doc_tipo = 'prestazione' AND doc_id = $escl) OR (doc_tipo = 'md' AND doc_id IN (SELECT h.id FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id WHERE h.prestazione_id = $escl AND t.codice = 'SF'))) AND da_tipo = " . db()->quote($tipo) . " AND da_id = $id GROUP BY articolo_id") as $r) $G[(int)$r['articolo_id']] = round(($G[(int)$r['articolo_id']] ?? 0) + (float)$r['q'], 3);
    $A = $G ? db()->query('SELECT id, codice, descrizione, um FROM articoli WHERE id IN (' . implode(',', array_keys($G)) . ') ORDER BY codice')->fetchAll() : [];
    $RIS = $tipo === 'magazzino' ? md_riservate($az, $id) : []; $KC = [];
    foreach ($RIS as $K) foreach (array_keys($K) as $kk) $KC[$kk] = true; if ($KC) foreach (db()->query('SELECT id, codice FROM v_cantieri_strade WHERE id IN (' . implode(',', array_keys($KC)) . ')') as $x) $KC[(int)$x['id']] = $x['codice'];
    $ult = db()->prepare('SELECT MAX(data) FROM str_movimenti WHERE azienda_id = ? AND articolo_id = ? AND ((a_tipo = ? AND a_id = ?) OR (da_tipo = ? AND da_id = ?))');
    json_out(['giacenze' => array_map(function ($x) use ($G, $ult, $az, $tipo, $id, $RIS, $KC) { $ult->execute([$az, $x['id'], $tipo, $id, $tipo, $id]); $R2 = $RIS[(int)$x['id']] ?? [];
        return ['articoloId' => (int)$x['id'], 'codice' => $x['codice'], 'descrizione' => $x['descrizione'], 'um' => $x['um'], 'quantita' => $G[(int)$x['id']], 'ultimo' => $ult->fetchColumn() ?: '',
            'riservata' => round(array_sum($R2), 3), 'riservataPer' => implode(', ', array_map(fn($k, $q) => ($KC[$k] ?? $k) . ': ' . rtrim(rtrim(number_format($q, 3, ',', ''), '0'), ','), array_keys($R2), $R2))]; }, $A)]);

/* ================= motore documenti: magazzino, acquisti, vendite ================= */
case 'md_dati':
    $u = md_accesso(); $az = AZ(); $fac = md_fac(); if ($fac) md_fac_tipi($az); else md_inizializza($az, $u['username']);   // v217: anche nel Facility (ciclo passivo e fatture)
    $tf = $fac ? " AND t.codice IN ('" . implode("', '", MD_TIPI_FACILITY) . "')" : '';
    $tipi = db()->query("SELECT t.*, (SELECT COUNT(*) FROM md_teste h WHERE h.tipo_id = t.id AND h.stato IN ('confermato', 'parziale')) aperti, (SELECT COUNT(*) FROM md_teste h WHERE h.tipo_id = t.id) tot FROM md_tipi t WHERE t.azienda_id = $az AND t.genere = 'motore' AND t.codice NOT IN ('LIF', 'CP')$tf ORDER BY t.ordine, t.id")->fetchAll();
    $w = "h.azienda_id = $az AND " . md_div_sql('h') . $tf; $p = [];
    if (!empty($_GET['tipo'])) { $w .= ' AND t.codice = ?'; $p[] = (string)$_GET['tipo']; }
    if (!empty($_GET['ciclo'])) { $w .= ' AND t.ciclo = ?'; $p[] = (string)$_GET['ciclo']; }
    $stf = (string)($_GET['stato'] ?? 'aperti'); if ($stf === 'aperti') $w .= " AND h.stato IN ('bozza', 'confermato', 'parziale')"; elseif (isset(MD_STATI[$stf])) { $w .= ' AND h.stato = ?'; $p[] = $stf; }
    if (!empty($_GET['mag'])) { $w .= " AND ((h.orig_tipo = 'magazzino' AND h.orig_id = ?) OR (h.dest_tipo = 'magazzino' AND h.dest_id = ?))"; $p[] = (int)$_GET['mag']; $p[] = (int)$_GET['mag']; }
    if (($q = trim((string)($_GET['q'] ?? ''))) !== '') { $w .= " AND (CONCAT(t.codice, ' ', h.anno, '/', h.numero) LIKE ? OR h.riferimento LIKE ? OR cl.ragione_sociale LIKE ? OR f.ragione_sociale LIKE ? OR k.codice LIKE ? OR k.descrizione LIKE ?)"; array_push($p, "%$q%", "%$q%", "%$q%", "%$q%", "%$q%", "%$q%"); }
    $st = db()->prepare("SELECT h.*, t.codice tc, t.nome tn, t.ciclo, cl.ragione_sociale cli, f.ragione_sociale forn, COALESCE(NULLIF(k.codice, ''), k.descrizione) kc, (SELECT COUNT(*) FROM md_righe r WHERE r.testa_id = h.id) nr, (SELECT codice FROM str_accordi_quadro WHERE id = h.aq_id) aqc, (SELECT codice FROM str_attuativi WHERE id = h.att_id) attc,
        CASE h.orig_tipo WHEN 'magazzino' THEN (SELECT nome FROM str_magazzini WHERE id = h.orig_id) WHEN 'mezzo' THEN (SELECT COALESCE(NULLIF(targa, ''), codice) FROM mezzi WHERE id = h.orig_id) ELSE '' END orig,
        CASE h.dest_tipo WHEN 'magazzino' THEN (SELECT nome FROM str_magazzini WHERE id = h.dest_id) WHEN 'mezzo' THEN (SELECT COALESCE(NULLIF(targa, ''), codice) FROM mezzi WHERE id = h.dest_id) WHEN 'cantiere' THEN (SELECT codice FROM v_cantieri_strade WHERE id = h.dest_id) ELSE '' END dest
        FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id LEFT JOIN clienti cl ON cl.id = h.cliente_id LEFT JOIN fornitori f ON f.id = h.fornitore_id LEFT JOIN cantieri k ON k.id = h.cantiere_id WHERE $w AND t.genere = 'motore' AND t.codice NOT IN ('LIF', 'CP') ORDER BY h.data DESC, h.id DESC LIMIT 500");
    $st->execute($p);
    $mieiMag = $fac ? [] : md_miei_magazzini($u);
    json_out(['tipi' => array_map(fn($t) => ['id' => (int)$t['id'], 'codice' => $t['codice'], 'nome' => $t['nome'], 'ciclo' => $t['ciclo'], 'intestatario' => $t['intestatario'], 'causali' => array_values(array_filter(explode(',', $t['causali']))),
        'valorizzato' => (int)$t['valorizzato'], 'evadibileDa' => array_values(array_filter(explode(',', $t['evadibile_da']))), 'destinazione' => $t['destinazione'], 'attivo' => (int)$t['attivo'], 'ordine' => (int)$t['ordine'], 'note' => $t['note'],
        'aperti' => (int)$t['aperti'], 'totale' => (int)$t['tot'], 'soloDa' => MD_SOLO_DA[$t['codice']] ?? ''], $tipi),
        'causali' => array_map(fn($c) => ['id' => (int)$c['id'], 'codice' => $c['codice'], 'nome' => $c['nome'], 'daTipo' => $c['da_tipo'], 'aTipo' => $c['a_tipo'], 'attivo' => (int)$c['attivo'], 'note' => $c['note']], db()->query("SELECT * FROM md_causali WHERE azienda_id = $az ORDER BY codice")->fetchAll()),
        'documenti' => array_map(fn($h) => ['id' => (int)$h['id'], 'tipo' => $h['tc'], 'tipoNome' => $h['tn'], 'ciclo' => $h['ciclo'], 'numero' => $h['tc'] . ' ' . $h['anno'] . '/' . $h['numero'], 'data' => $h['data'], 'stato' => $h['stato'],
            'intestatario' => ($h['cli'] ?? '') ?: ($h['forn'] ?? ''), 'cantiere' => $h['kc'] ?? '', 'orig' => $h['orig'] ?? '', 'dest' => $h['dest'] ?? '', 'righe' => (int)$h['nr'], 'totale' => $h['totale'] === null ? null : (float)$h['totale'], 'riferimento' => $h['riferimento'],
            'rdaId' => (int)($h['rda_id'] ?? 0), 'sal' => $h['sal_numero'] !== null ? 'SAL ' . $h['sal_numero'] . ($h['aqc'] ? ' · AQ ' . $h['aqc'] : '') . ($h['attc'] ? ' · Att. ' . $h['attc'] : '') : ''], $st->fetchAll()),
        'stati' => MD_STATI, 'cicli' => MD_CICLI, 'luoghi' => MD_LUOGHI, 'intestatari' => MD_INTEST, 'mieiMagazzini' => $mieiMag,
        'modifica' => md_fac() ? puo($u, 'documenti_cicli', 'M') : (puo($u, 'str_documenti', 'M') || puo($u, 'str_magazzino', 'M')), 'config' => !md_fac() && (puo($u, 'str_doc_config', 'M') || $u['ruolo'] === 'admin'), 'facility' => md_fac() ? 1 : 0, 'pagamenti' => puo($u, md_fac() ? 'documenti_pagamenti' : 'str_pagamenti', 'M') ? 1 : 0]);

case 'md_config':
    // anagrafiche per l'editor: magazzini, mezzi, articoli, fornitori, clienti, cantieri recenti, RdA da evadere
    $u = md_accesso(); $az = AZ();
    json_out(['magazzini' => array_map(fn($m) => ['id' => (int)$m['id'], 'nome' => $m['nome'], 'centrale' => (int)$m['centrale']], db()->query("SELECT id, nome, centrale FROM str_magazzini WHERE azienda_id = $az AND attivo = 1 ORDER BY centrale DESC, nome")->fetchAll()),
        'mezzi' => array_map(fn($m) => ['id' => (int)$m['id'], 'nome' => ($m['targa'] ? $m['targa'] . ' · ' : '') . $m['codice'] . ' · ' . $m['descrizione'] . ($m['capo'] ? ' · ' . $m['capo'] : ''), 'caposquadraId' => (int)($m['caposquadra_id'] ?? 0)],
            db()->query("SELECT m.id, m.codice, m.descrizione, m.targa, m.caposquadra_id, CONCAT(d.cognome, ' ', d.nome) capo FROM mezzi m LEFT JOIN v_dipendenti_strade d ON d.id = m.caposquadra_id WHERE m.azienda_id = $az AND m.attivo = 1 AND m.padre_id IS NULL ORDER BY m.furgone DESC, m.targa")->fetchAll()),
        'articoli' => array_map(fn($x) => ['id' => (int)$x['id'], 'nome' => $x['codice'] . ' · ' . $x['descrizione'], 'um' => $x['um']], db()->query("SELECT id, codice, descrizione, um FROM articoli a WHERE azienda_id = $az AND attivo = 1 AND " . in_div('articoli', 'a') . " ORDER BY codice")->fetchAll()),
        'fornitori' => array_map(fn($x) => ['id' => (int)$x['id'], 'nome' => $x['ragione_sociale']], db()->query("SELECT id, ragione_sociale FROM fornitori f WHERE azienda_id = $az AND attivo = 1 AND " . in_div('fornitori', 'f') . " ORDER BY ragione_sociale")->fetchAll()),
        'clienti' => array_map(fn($x) => ['id' => (int)$x['id'], 'nome' => $x['ragione_sociale']], db()->query("SELECT id, ragione_sociale FROM clienti WHERE azienda_id = $az AND attivo = 1 ORDER BY ragione_sociale")->fetchAll()),
        'capisquadra' => array_map(fn($d) => ['id' => (int)$d['id'], 'nome' => $d['n']], db()->query("SELECT id, CONCAT(cognome, ' ', nome) n FROM v_dipendenti_strade WHERE azienda_id = $az AND stato = 'in_forza' ORDER BY caposquadra DESC, cognome")->fetchAll()),
        'rda' => array_map(fn($r) => ['id' => (int)$r['id'], 'numero' => 'RdA ' . $r['anno'] . '/' . $r['numero'] . ' · ' . $r['oggetto'], 'stato' => STATI_RDA[$r['stato']] ?? $r['stato']],
            db()->query("SELECT id, anno, numero, oggetto, stato FROM v_rda WHERE azienda_id = $az AND stato IN ('disponibile', 'da_acquistare', 'presa_in_carico', 'in_autorizzazione', 'autorizzata') ORDER BY anno DESC, numero DESC LIMIT 200")->fetchAll())]);

case 'md_voci':
    // voci dell'elenco prezzi valido per il cantiere (righe degli ordini cliente)
    $u = md_accesso();
    $k = (int)($_GET['cantiere'] ?? 0); della_azienda('cantieri', $k, 'Cantiere'); $kr = db()->query("SELECT * FROM v_cantieri_strade WHERE id = $k")->fetch();
    $l = str_listino_cantiere($kr); $V = [];
    if ($l) { $st = db()->prepare('SELECT v.id, v.codice, v.descrizione, v.um, r.prezzo FROM listino_righe r JOIN str_voci v ON v.id = r.articolo_id WHERE r.listino_id = ? AND v.attivo = 1 ORDER BY v.codice'); $st->execute([$l['id']]);
        $V = array_map(fn($v) => ['id' => (int)$v['id'], 'nome' => $v['codice'] . ' · ' . $v['descrizione'], 'um' => $v['um'], 'prezzo' => round((float)$v['prezzo'] * (1 - (float)$l['ribasso'] / 100), 4)], $st->fetchAll()); }
    $cli = (int)$kr['committente_id'];
    json_out(['voci' => $V, 'listino' => $l ? $l['codice'] . ' · ' . $l['nome'] . ((float)$l['ribasso'] ? ' (ribasso ' . (float)$l['ribasso'] . '%)' : '') : '', 'committenteId' => $cli, 'importoStimato' => $kr['importo_stimato'] === null ? null : (float)$kr['importo_stimato']]);

case 'md':
    $u = md_accesso();
    $id = (int)($_GET['id'] ?? 0); della_azienda('md_teste', $id, 'Documento'); json_out(['documento' => md_json($id)]);

case 'md_proposta':
    $u = md_accesso('M'); $in = input(); if (!md_fac()) md_inizializza(AZ(), $u['username']);
    $ids = array_map('intval', (array)($in['ids'] ?? [])); foreach ($ids as $i) della_azienda('md_teste', $i, 'Documento');
    json_out(['documento' => md_proposta(AZ(), (string)($in['tipo'] ?? ''), $ids, (int)($in['rdaId'] ?? 0))]);

case 'md_cantieri':
    // v217: cantieri della divisione per i documenti (ricerca per codice o descrizione)
    md_accesso(); $q = '%' . trim((string)($_GET['q'] ?? '')) . '%'; $v = md_fac() ? 'v_cantieri_facility' : 'v_cantieri_strade';
    $st = db()->prepare("SELECT id, COALESCE(NULLIF(codice, ''), '') codice, descrizione FROM $v WHERE azienda_id = ? AND (codice LIKE ? OR descrizione LIKE ? OR codice_project LIKE ?) ORDER BY codice LIMIT 30"); $st->execute([AZ(), $q, $q, $q]);
    json_out(['cantieri' => array_map(fn($k) => ['id' => (int)$k['id'], 'codice' => $k['codice'], 'descrizione' => (string)$k['descrizione']], $st->fetchAll())]);

case 'md_salva':
    // testa e righe (solo in bozza); «conferma» la rende da evadere e movimenta il magazzino
    $u = md_accesso('M');
    $in = input(); $az = AZ(); $id = (int)($in['id'] ?? 0); $t = md_tipo($az, (string)($in['tipo'] ?? ''));
    if ($t['codice'] === 'CON') errore('Il documento Contabilità si genera validando la contabilità del cantiere (Costi e contabilità); le righe si spostano con «Sposta righe».');
    if ($t['codice'] === 'RDA') errore('La richiesta d\'acquisto si compila in Acquisti → Richieste d\'acquisto.');
    if (in_array($t['codice'], ['LIF', 'RP', 'CP'], true)) errore(['LIF' => 'I listini dei fornitori si gestiscono in Acquisti → Listini fornitori.', 'RP' => 'Gli RP si preparano in Costi formazione e visite o Costi mezzi e attrezzature.', 'CP' => 'I contratti passivi si gestiscono in Acquisti → Contratti passivi.'][$t['codice']]);
    if ($id) { della_azienda('md_teste', $id, 'Documento'); $old = db()->query("SELECT * FROM md_teste WHERE id = $id")->fetch(); if ($old['stato'] !== 'bozza') errore('Il documento è confermato: per modificarlo riaprilo.');
        if ((int)db()->query("SELECT COUNT(*) FROM md_evasioni e JOIN md_righe r ON r.id = e.riga_id WHERE r.testa_id = $id")->fetchColumn()) errore('Il documento è stato creato con l\'evasione libera: annullalo e ricrealo.'); }
    $data = data_iso($in['data'] ?? '', 'data') ?: errore('Indica la data.');
    $caus = (int)($in['causaleId'] ?? 0) ?: null;
    if (!$caus && ($cc0 = array_values(array_filter(explode(',', $t['causali']))))) $caus = (int)(md_causale_cod($az, $cc0[0])['id'] ?? 0) ?: null;   // causale proposta dal tipo
    $fac = md_fac(); if ($fac) { if (!in_array($t['codice'], MD_TIPI_FACILITY, true)) errore("Nel Facility non si usano i documenti «{$t['nome']}»."); $caus = null; }   // v217: Facility senza magazzino
    if ($caus) { $c = db()->query("SELECT codice FROM md_causali WHERE id = $caus AND azienda_id = $az")->fetchColumn(); if (!$c) errore('Causale non valida.'); $amm = array_filter(explode(',', $t['causali'])); if ($amm && !in_array($c, $amm, true)) errore("Causale non ammessa per {$t['nome']}."); }
    $cli = (int)($in['clienteId'] ?? 0) ?: null; if ($cli) della_azienda('clienti', $cli, 'Cliente'); $for = (int)($in['fornitoreId'] ?? 0) ?: null; if ($for) della_azienda('fornitori', $for, 'Fornitore');
    if ($t['intestatario'] === 'cliente' && !$cli && $t['ciclo'] !== 'attivo') errore('Scegli il cliente.'); if ($t['intestatario'] === 'fornitore' && !$for && $t['ciclo'] === 'passivo') errore('Scegli il fornitore.');
    $luogo = function ($tp, $lid, $lab) { $tp = (string)$tp; if (!isset(MD_LUOGHI[$tp]) || $tp === 'esterno') return ['', null]; $lid = (int)$lid ?: null;
        if ($lid) della_azienda(['magazzino' => 'str_magazzini', 'mezzo' => 'mezzi', 'cantiere' => 'cantieri'][$tp], $lid, $lab); return [$tp, $lid]; };
    [$ot, $oi] = $fac ? ['', null] : $luogo($in['origTipo'] ?? '', $in['origId'] ?? 0, 'Origine'); [$dt, $di] = $fac ? ['', null] : $luogo($in['destTipo'] ?? '', $in['destId'] ?? 0, 'Destinazione');
    $k = (int)($in['cantiereId'] ?? 0) ?: null; if ($k) della_azienda('cantieri', $k, 'Cantiere'); $cs = (int)($in['caposquadraId'] ?? 0) ?: null; if ($cs) della_azienda('dipendenti', $cs, 'Caposquadra');
    $rda = (int)($in['rdaId'] ?? 0) ?: null; if ($rda) della_azienda('v_rda', $rda, 'RdA'); $sq = (int)($in['squadraId'] ?? 0) ?: null;
    $R = [];
    foreach (array_values((array)($in['righe'] ?? [])) as $i => $r) {
        $a2 = (int)($r['articoloId'] ?? 0) ?: null; if ($a2) della_azienda('articoli', $a2, 'Articolo'); $d = testo($r['descrizione'] ?? '', 255, false, 'Descrizione'); if (!$a2 && $d === '') continue;
        $q = numero_dec_o_null($r['quantita'] ?? null, 'Quantità', 9999999, 3); if ($q === null || $q <= 0) errore('Riga ' . ($i + 1) . ': indica la quantità.');
        $or = (int)($r['origineRigaId'] ?? 0) ?: null; if ($or && !db()->query("SELECT 1 FROM md_righe r JOIN md_teste h ON h.id = r.testa_id WHERE r.id = $or AND h.azienda_id = $az")->fetchColumn()) $or = null;
        $vo = (int)($r['voceId'] ?? 0) ?: null; if ($vo) della_azienda('str_voci', $vo, 'Voce di elenco prezzi');
        $kr = (int)($r['cantiereRigaId'] ?? 0) ?: null; if ($kr && $kr !== $k) della_azienda('cantieri', $kr, 'Cantiere della riga');
        $R[] = ['articolo_id' => $a2, 'descrizione' => $d, 'um' => mb_substr(trim((string)($r['um'] ?? '')), 0, 12), 'quantita' => $q, 'riservata' => empty($r['riservata']) ? 0 : 1, 'voce_id' => $vo, 'prezzo' => (int)$t['valorizzato'] ? numero_dec_o_null($r['prezzo'] ?? null, 'Prezzo', 99999999, 4) : null,
            'sconto' => (int)$t['valorizzato'] ? numero_o_null($r['sconto'] ?? null, 'Sconto', 100) : null, 'iva' => (int)$t['valorizzato'] ? numero_o_null($r['iva'] ?? null, 'IVA', 100) : null, 'cantiere_id' => $kr ?: $k,
            'origine_riga_id' => $or, 'note' => testo($r['note'] ?? '', 255, false, 'Note'),
            'voce_spesa_id' => ($xv = (int)($r['voceSpesaId'] ?? 0)) && db()->query("SELECT 1 FROM voci_spesa WHERE id = $xv AND azienda_id = $az")->fetchColumn() ? $xv : null,   // v215: dati per Project
            'centro_costo_id' => ($xv = (int)($r['centroCostoId'] ?? 0)) && db()->query("SELECT 1 FROM centri_costo WHERE id = $xv AND azienda_id = $az")->fetchColumn() ? $xv : null,
            'pdc_id' => ($xv = (int)($r['pdcId'] ?? 0)) && db()->query("SELECT 1 FROM pdc WHERE id = $xv AND azienda_id = $az")->fetchColumn() ? $xv : null,
            'data_inizio' => data_iso($r['dataInizio'] ?? '', 'inizio del periodo'), 'data_fine' => data_iso($r['dataFine'] ?? '', 'fine del periodo')];
    }
    if (!$R) errore('Aggiungi almeno una riga.');
    if ($t['codice'] === 'OF') md_of_controlla($R, $for, $data, $id);   // v212: l'ordine al fornitore nasce solo dalla RdA autorizzata, con quantità e prezzo controllati
    // ciclo attivo: documenti collegati al cantiere (cliente = committente del cantiere, se non indicato)
    // SAL e fatture da SAL: numero SAL, accordo quadro e attuativo (le righe possono essere di più cantieri)
    $sal = isset($in['salNumero']) && $in['salNumero'] !== '' && $in['salNumero'] !== null ? (int)$in['salNumero'] : null; if ($sal !== null && $sal < 1) errore('Numero SAL non valido.');
    $aq = (int)($in['aqId'] ?? 0) ?: null; if ($aq) della_azienda('str_accordi_quadro', $aq, 'Accordo quadro'); $att = (int)($in['attId'] ?? 0) ?: null; if ($att) della_azienda('str_attuativi', $att, 'Attuativo');
    if ($t['codice'] === 'SAL' && (!$sal || !$aq)) errore('Il SAL deve avere numero SAL e accordo quadro: generalo da un documento Contabilità.');
    if ($t['ciclo'] === 'attivo' && $fac) { if (!$cli) errore('Scegli il cliente.'); }
    elseif ($t['ciclo'] === 'attivo') { if (!$k && !$aq) errore('Indica il cantiere: gli ordini e i documenti al cliente si collegano al cantiere.');
        if (!$cli) $cli = (int)($k ? db()->query("SELECT committente_id FROM v_cantieri_strade WHERE id = $k")->fetchColumn() : db()->query("SELECT committente_id FROM str_accordi_quadro WHERE id = $aq")->fetchColumn()) ?: null; if (!$cli) errore('Scegli il cliente.'); }
    $h = ['data' => $data, 'causale_id' => $caus, 'cliente_id' => $cli, 'fornitore_id' => $for, 'orig_tipo' => $ot, 'orig_id' => $oi, 'dest_tipo' => $dt, 'dest_id' => $di, 'cantiere_id' => $k, 'caposquadra_id' => $cs, 'rda_id' => $rda, 'squadra_id' => $sq,
        'riferimento' => testo($in['riferimento'] ?? '', 80, false, 'Riferimento'), 'data_rif' => data_iso($in['dataRif'] ?? '', 'data del riferimento'), 'data_consegna' => data_iso($in['dataConsegna'] ?? '', 'data di consegna'), 'note' => testo($in['note'] ?? '', 4000, false, 'Note'), 'sal_numero' => $sal, 'aq_id' => $aq, 'att_id' => $att];
    $pdo = db(); $pdo->beginTransaction();
    if ($id) { $sets = implode(', ', array_map(fn($x) => "$x = ?", array_keys($h))); $pdo->prepare("UPDATE md_teste SET $sets, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?")->execute(array_merge(array_values($h), [$u['username'], $id])); md_righe_scrivi($id, $R); md_totale($id); }
    else $id = md_crea($az, $t['codice'], $h, $R, $u['username']);
    if (!empty($in['conferma'])) md_conferma($id, $u['username']);
    $pdo->commit(); registra('md_salva', $t['codice'] . " $id" . (!empty($in['conferma']) ? ' confermato' : '')); json_out(['ok' => true, 'id' => $id, 'documento' => md_json($id)]);

case 'md_pagamento':
    // v215: pagamento della fattura del fornitore: richiesta all'amministrazione (email) e pagata il (chi registra i pagamenti); poi lo restituirà Project
    $u = md_accesso(); $in = input(); $id = (int)($in['id'] ?? 0); della_azienda('md_teste', $id, 'Documento'); $az = AZ();
    $h = db()->query("SELECT h.*, t.codice tc, f.ragione_sociale forn FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id LEFT JOIN fornitori f ON f.id = h.fornitore_id WHERE h.id = $id")->fetch();
    if ($h['tc'] !== 'FF') errore('Il pagamento si registra sulle fatture dei fornitori.');
    if (in_array($h['stato'], ['bozza', 'annullato'], true)) errore('La fattura non è confermata.');
    $az_ = (string)($in['azione'] ?? ''); $num = "FF {$h['anno']}/{$h['numero']}" . ($h['riferimento'] !== '' ? " (n. {$h['riferimento']}" . ($h['data_rif'] ? ' del ' . date('d/m/Y', strtotime($h['data_rif'])) : '') . ')' : '');
    if ($az_ === 'richiedi') {
        if (!puo($u, md_fac() ? 'documenti_cicli' : 'str_documenti', 'M') && !puo($u, 'contratti_passivi', 'M') && !puo($u, 'str_eventi', 'M') && !puo($u, 'str_eventi_mezzi', 'M')) errore('Non hai i permessi.', 403);
        if ($h['pagato_il']) errore('La fattura è già pagata.');
        $to = ev_config($az)['email_amministrazione']; if ($to === '') errore("Manca l'email dell'amministrazione: impostala nel calendario (Impostazioni avvisi).");
        invia_email($to, "Richiesta di pagamento $num · {$h['forn']} · € " . number_format((float)$h['totale'], 2, ',', '.'),
            "Buongiorno,\n" . ($u['nome'] ?? $u['username']) . " chiede il pagamento della fattura del fornitore {$h['forn']}: $num, totale € " . number_format((float)$h['totale'], 2, ',', '.') . ".\n\nQuando hai pagato, segna la fattura come pagata: " . ev_url() . (md_fac() ? '#documentiacq' : "#strdoc/$id") . "\n\n— " . nome_app(),
            [], filter_var($u['email'] ?? '', FILTER_VALIDATE_EMAIL) ? $u['email'] : '');
        db()->prepare('UPDATE md_teste SET pag_richiesto = UTC_TIMESTAMP(), pag_richiesto_da = ? WHERE id = ?')->execute([$u['username'], $id]);
    } elseif ($az_ === 'pagata' || $az_ === 'non_pagata') {
        if (!puo($u, md_fac() ? 'documenti_pagamenti' : 'str_pagamenti', 'M')) errore('Il pagamento lo registra chi ha il permesso dei pagamenti (amministrazione).', 403);
        $d = $az_ === 'pagata' ? (data_iso($in['data'] ?? '', 'data di pagamento') ?: gmdate('Y-m-d')) : null;
        db()->prepare('UPDATE md_teste SET pagato_il = ?, pagato_da = ? WHERE id = ?')->execute([$d, $d ? $u['username'] : '', $id]);
    } else errore('Azione non valida.');
    registra('md_pagamento', "$num $az_"); json_out(['ok' => true]);

case 'md_azione':
    // riapri (torna in bozza se non è evaso da altri), annulla, elimina (bozza), chiudi (righe residue chiuse a mano)
    $u = md_accesso('M');
    $in = input(); $id = (int)($in['id'] ?? 0); della_azienda('md_teste', $id, 'Documento'); $h = db()->query("SELECT * FROM md_teste WHERE id = $id")->fetch(); $az2 = (string)($in['azione'] ?? ''); if (db()->query("SELECT codice FROM md_tipi WHERE id = {$h['tipo_id']}")->fetchColumn() === 'LIF' || in_array(db()->query("SELECT codice FROM md_tipi WHERE id = {$h['tipo_id']}")->fetchColumn(), ['RP', 'CP'], true)) errore('Listini e RP si gestiscono nelle loro pagine (Listini fornitori, Costi formazione e visite, Costi mezzi e attrezzature).');
    $pdo = db(); $pdo->beginTransaction();
    if ($az2 === 'elimina') { if ($h['stato'] !== 'bozza') errore('Si eliminano solo le bozze (gli altri si annullano).'); $pdo->prepare('DELETE FROM md_teste WHERE id = ?')->execute([$id]); }
    elseif (in_array($az2, ['annulla', 'riapri'], true) && db()->query("SELECT t.codice FROM md_tipi t WHERE t.id = {$h['tipo_id']}")->fetchColumn() === 'CON') errore('Il documento Contabilità si toglie riaprendo le contabilità del cantiere (Costi e contabilità) o spostandone le righe.');
    elseif ($az2 === 'riapri' && (int)db()->query("SELECT COUNT(*) FROM md_evasioni e JOIN md_righe r ON r.id = e.riga_id WHERE r.testa_id = $id")->fetchColumn()) errore('Il documento è stato creato con l\'evasione libera: per cambiarlo annullalo e ricrealo.');
    elseif ($az2 === 'annulla') md_annulla($id, $u['username']);
    elseif ($az2 === 'riapri') { md_annulla($id, $u['username']); $pdo->prepare("UPDATE md_teste SET stato = 'bozza', confermato_il = NULL, confermato_da = '' WHERE id = ?")->execute([$id]); }
    elseif ($az2 === 'chiudi') { $pdo->exec("UPDATE md_righe SET chiusa = 1 WHERE testa_id = $id AND qta_evasa < quantita"); $pdo->prepare("UPDATE md_teste SET stato = 'evaso' WHERE id = ? AND stato IN ('confermato', 'parziale')")->execute([$id]); }
    else errore('Azione non valida.');
    $pdo->commit(); registra('md_' . $az2, (string)$id); json_out(['ok' => true]);

case 'md_sal_numero':
    // numero SAL nella testata del documento Contabilità o SAL (modificabile)
    $u = str_richiedi(); if (!puo($u, 'str_documenti', 'M') && !puo($u, 'str_costi', 'M')) errore('Non hai i permessi.', 403);
    $in = input(); $id = (int)($in['id'] ?? 0); della_azienda('md_teste', $id, 'Documento');
    $h = db()->query("SELECT h.stato, t.codice FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id WHERE h.id = $id")->fetch();
    if (!in_array($h['codice'], ['CON', 'SAL', 'FT'], true) || $h['stato'] === 'annullato') errore('Il numero SAL si modifica nei documenti Contabilità, SAL e fattura non annullati.');
    $sal = (int)($in['sal'] ?? 0); if ($sal < 1) errore('Numero SAL non valido.');
    db()->prepare('UPDATE md_teste SET sal_numero = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute([$sal, $u['username'], $id]);
    registra('md_sal_numero', "$id → SAL $sal"); json_out(['ok' => true, 'documento' => md_json($id)]);

case 'md_con_dest':
    // documenti Contabilità aperti con lo stesso accordo quadro e attuativo (destinazioni per lo spostamento delle righe)
    $u = str_richiedi(); if (!puo($u, 'str_documenti') && !puo($u, 'str_costi')) errore('Non hai accesso.', 403);
    $id = (int)($_GET['id'] ?? 0); della_azienda('md_teste', $id, 'Documento'); $h = db()->query("SELECT * FROM md_teste WHERE id = $id")->fetch();
    json_out(['documenti' => array_map(fn($x) => ['id' => (int)$x['id'], 'numero' => 'CON ' . $x['anno'] . '/' . $x['numero'], 'sal' => (int)$x['sal_numero'], 'stato' => $x['stato'], 'totale' => (float)$x['totale']],
        db()->query("SELECT h.* FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id WHERE h.azienda_id = " . AZ() . " AND t.codice = 'CON' AND h.id <> $id AND h.aq_id <=> " . ($h['aq_id'] === null ? 'NULL' : (int)$h['aq_id']) . " AND h.att_id <=> " . ($h['att_id'] === null ? 'NULL' : (int)$h['att_id']) . " AND h.stato IN ('bozza', 'confermato', 'parziale') ORDER BY h.sal_numero, h.id")->fetchAll())]);

case 'md_con_sposta':
    // righe di un documento Contabilità in un altro (stesso AQ e attuativo) o in uno nuovo con un altro numero SAL
    $u = str_richiedi(); if (!puo($u, 'str_documenti', 'M') && !puo($u, 'str_costi', 'M')) errore('Non hai i permessi.', 403);
    $in = input(); $id = (int)($in['id'] ?? 0); della_azienda('md_teste', $id, 'Documento'); $dest = (int)($in['destId'] ?? 0); if ($dest) della_azienda('md_teste', $dest, 'Documento');
    $pdo = db(); $pdo->beginTransaction(); $d = cont_sposta(AZ(), $id, (array)($in['righe'] ?? []), $dest, (int)($in['sal'] ?? 0), $u['username']); $pdo->commit();
    $esiste = (int)db()->query("SELECT COUNT(*) FROM md_teste WHERE id = $id")->fetchColumn();
    registra('md_con_sposta', "$id → $d"); json_out(['ok' => true, 'destId' => $d, 'origineEsiste' => $esiste]);

case 'md_ft_da_sal':
    // fattura dal SAL con evasione libera (una riga di SAL → più righe di fattura, più righe → una); i totali di ogni gruppo devono coincidere
    $u = str_richiedi(); if (!puo($u, 'str_documenti', 'M')) errore('Non hai i permessi.', 403);
    $in = input(); $id = (int)($in['salId'] ?? 0); della_azienda('md_teste', $id, 'SAL');
    $data = data_iso($in['data'] ?? '', 'data') ?: errore('Indica la data della fattura.');
    $pdo = db(); $pdo->beginTransaction(); $f = cont_ft_da_sal(AZ(), $id, $data, testo($in['note'] ?? '', 4000, false, 'Note'), (array)($in['gruppi'] ?? []), $u['username']); $pdo->commit();
    registra('md_ft_da_sal', "SAL $id → FT $f"); json_out(['ok' => true, 'id' => $f, 'documento' => md_json($f)]);

case 'md_stampa':
    $u = md_accesso();
    $id = (int)($_GET['id'] ?? 0); della_azienda('md_teste', $id, 'Documento'); $D = md_json($id); $h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    $f = fn($v) => $v === null ? '' : rtrim(rtrim(number_format((float)$v, 3, ',', '.'), '0'), ',');
    $V = $D['valorizzato']; $LP = $D['tipo'] === 'LP';
    $rows = ''; foreach ($D['righe'] as $r) $rows .= '<tr><td>' . $h($r['articolo'] ?: $r['descrizione']) . ($r['note'] ? '<br><small>' . $h($r['note']) . '</small>' : '') . ($r['cantiereRiga'] && $r['cantiereRigaId'] !== $D['cantiereId'] ? '<br><small>Cantiere ' . $h($r['cantiereRiga']) . '</small>' : '') . '</td><td class="n">' . $f($r['quantita']) . ' ' . $h($r['um']) . '</td>'
        . ($LP ? '<td class="n">' . ($r['giacenza'] !== null ? $f($r['giacenza']) : '') . '</td><td class="box"></td><td class="box"></td>' : '') . ($V ? '<td class="n">' . ($r['prezzo'] !== null ? number_format($r['prezzo'], 2, ',', '.') : '') . '</td><td class="n">' . ($r['sconto'] ? $f($r['sconto']) . '%' : '') . '</td><td class="n">' . ($r['importo'] !== null ? number_format($r['importo'], 2, ',', '.') : '') . '</td>' : '') . '</tr>';
    header('Content-Type: text/html; charset=utf-8'); header('X-Content-Type-Options: nosniff');
    echo '<!DOCTYPE html><html lang="it"><head><meta charset="utf-8"><title>' . $h($D['numero']) . '</title><style>body{font:12px/1.35 Arial,sans-serif;margin:18px}h1{font-size:17px;margin:0}table{width:100%;border-collapse:collapse;margin-top:10px}th,td{border:1px solid #999;padding:5px;text-align:left;vertical-align:top}th{background:#eee}.n{text-align:right;white-space:nowrap}.box{width:70px}.k td{border:0;padding:2px 10px 2px 0}@media print{button{display:none}}</style></head><body><button onclick="print()">Stampa</button>'
        . '<h1>' . $h(nome_azienda(AZ())) . ' · ' . $h($D['tipoNome']) . ' n. ' . $h(preg_replace('/^\S+ /', '', $D['numero'])) . '</h1><table class="k"><tr><td>Data: <b>' . date('d/m/Y', strtotime($D['data'])) . '</b></td><td>Stato: <b>' . $h(MD_STATI[$D['stato']]) . '</b></td>'
        . ($D['cliente'] ? '<td>Cliente: <b>' . $h($D['cliente']) . '</b></td>' : '') . ($D['fornitore'] ? '<td>Fornitore: <b>' . $h($D['fornitore']) . '</b></td>' : '') . '</tr><tr>'
        . ($D['orig'] ? '<td>Da: <b>' . $h($D['orig']) . '</b></td>' : '') . ($D['dest'] ? '<td>A: <b>' . $h($D['dest']) . '</b></td>' : '') . ($D['cantiere'] ? '<td>Cantiere: <b>' . $h($D['cantiere']) . '</b></td>' : '') . ($D['caposquadra'] ? '<td>Caposquadra: <b>' . $h($D['caposquadra']) . '</b></td>' : '') . '</tr>'
        . ($D['salNumero'] || $D['aq'] ? '<tr>' . ($D['salNumero'] ? '<td>SAL n.: <b>' . (int)$D['salNumero'] . '</b></td>' : '') . ($D['aq'] ? '<td>Accordo quadro: <b>' . $h($D['aq']) . '</b></td>' : '') . ($D['att'] ? '<td>Attuativo: <b>' . $h($D['att']) . '</b></td>' : '') . '</tr>' : '')
        . ($D['causale'] || $D['riferimento'] || $D['origini'] ? '<tr><td colspan="4">' . ($D['causale'] ? 'Causale: ' . $h($D['causale']) . ' · ' : '') . ($D['riferimento'] ? 'Rif.: ' . $h($D['riferimento']) . ' · ' : '') . ($D['origini'] ? 'Da: ' . $h(implode(', ', array_column($D['origini'], 'numero'))) : '') . ($D['rda'] ? ' · ' . $h($D['rda']) : '') . '</td></tr>' : '') . '</table>'
        . '<table><tr><th>Articolo</th><th class="n">Quantità</th>' . ($LP ? '<th class="n">Giacenza</th><th>Prelevato</th><th>✓</th>' : '') . ($V ? '<th class="n">Prezzo</th><th class="n">Sconto</th><th class="n">Importo</th>' : '') . '</tr>' . $rows
        . ($V && $D['totale'] !== null ? '<tr><td colspan="' . ($LP ? 7 : 4) . '" class="n"><b>Totale ' . number_format($D['totale'], 2, ',', '.') . ' €</b></td></tr>' : '') . '</table>'
        . ($D['note'] ? '<p>' . nl2br($h($D['note'])) . '</p>' : '') . ($LP ? '<p style="margin-top:30px">Preparato da ____________________ &nbsp;&nbsp; Ritirato da ____________________ &nbsp;&nbsp; Data ________</p>' : '') . '</body></html>';
    exit;

case 'md_tipo_salva':
case 'md_causale_salva':
    $u = str_richiedi(); if (!puo($u, 'str_doc_config', 'M') && $u['ruolo'] !== 'admin') errore('Solo chi configura i documenti.', 403); $in = input(); $az = AZ(); $id = (int)($in['id'] ?? 0);
    if ($a === 'md_causale_salva') {
        $c = ['codice' => strtoupper(testo($in['codice'] ?? '', 20, true, 'Codice')), 'nome' => testo($in['nome'] ?? '', 120, true, 'Nome'), 'da_tipo' => isset(MD_LUOGHI[$in['daTipo'] ?? '']) ? $in['daTipo'] : '', 'a_tipo' => isset(MD_LUOGHI[$in['aTipo'] ?? '']) ? $in['aTipo'] : '',
            'attivo' => empty($in['attivo']) ? 0 : 1, 'note' => testo($in['note'] ?? '', 255, false, 'Note')];
        if (($c['da_tipo'] === '') !== ($c['a_tipo'] === '')) errore('Indica sia da dove esce sia dove va il materiale (o nessuno dei due).');
        $t = 'md_causali';
    } else {
        $codici = db()->query("SELECT codice FROM md_tipi WHERE azienda_id = $az AND genere = 'motore'")->fetchAll(PDO::FETCH_COLUMN); $caus = db()->query("SELECT codice FROM md_causali WHERE azienda_id = $az")->fetchAll(PDO::FETCH_COLUMN);
        $c = ['codice' => strtoupper(testo($in['codice'] ?? '', 10, true, 'Codice')), 'nome' => testo($in['nome'] ?? '', 100, true, 'Nome'), 'ciclo' => isset(MD_CICLI[$in['ciclo'] ?? '']) ? $in['ciclo'] : 'magazzino',
            'intestatario' => isset(MD_INTEST[$in['intestatario'] ?? '']) ? $in['intestatario'] : '', 'causali' => implode(',', array_values(array_intersect(array_map('strval', (array)($in['causali'] ?? [])), $caus))),
            'valorizzato' => empty($in['valorizzato']) ? 0 : 1, 'evadibile_da' => implode(',', array_values(array_intersect(array_map('strval', (array)($in['evadibileDa'] ?? [])), array_merge($codici, ['RDA'])))),
            'destinazione' => isset(MD_LUOGHI[$in['destinazione'] ?? '']) ? $in['destinazione'] : '', 'attivo' => empty($in['attivo']) ? 0 : 1, 'ordine' => (int)($in['ordine'] ?? 0), 'note' => testo($in['note'] ?? '', 255, false, 'Note')];
        $t = 'md_tipi';
    }
    $st = db()->prepare("SELECT id FROM $t WHERE azienda_id = ? AND codice = ? AND id <> ?"); $st->execute([$az, $c['codice'], $id]); if ($st->fetch()) errore('Codice già usato.');
    if ($id) { della_azienda($t, $id, 'Elemento'); if ($t === 'md_tipi' && (int)db()->query("SELECT COUNT(*) FROM md_teste WHERE tipo_id = $id")->fetchColumn() && db()->query("SELECT codice FROM md_tipi WHERE id = $id")->fetchColumn() !== $c['codice']) errore('Il tipo ha già documenti: il codice non si cambia.');
        $sets = implode(', ', array_map(fn($x) => "$x = ?", array_keys($c))); db()->prepare("UPDATE $t SET $sets WHERE id = ?")->execute(array_merge(array_values($c), [$id])); }
    else { db()->prepare("INSERT INTO $t (azienda_id, " . implode(', ', array_keys($c)) . ') VALUES (?' . str_repeat(', ?', count($c)) . ')')->execute(array_merge([$az], array_values($c))); $id = (int)db()->lastInsertId(); }
    registra($a, $c['codice']); json_out(['ok' => true, 'id' => $id]);

/* ================= control room: verifica delle ore (prestazione / timbrature / GPS dei mezzi) ================= */
case 'cr_verifica':
    $u = str_richiedi('str_controlroom', 'L'); $az = AZ(); $data = data_iso($_GET['data'] ?? '', 'data') ?? date('Y-m-d', strtotime(pr_oggi() . ' -1 day')); $cfg = pr_cfg($az);
    [$w, $p] = str_dip_filtro($u);
    // dipendenti del giorno: nei documenti prestazione (personale o operatore), con timbrature, con dati GPS o ore già scelte
    [$da, $al] = pr_giorno_utc($data);
    $st = db()->prepare("SELECT DISTINCT x.dip FROM (SELECT r.dipendente_id dip FROM v_str_prest_righe r JOIN v_str_prestazioni pp ON pp.id = r.prestazione_id WHERE pp.azienda_id = ? AND pp.data = ? AND r.tipo = 'personale'
        UNION SELECT dipendente_id FROM str_timbrature WHERE azienda_id = ? AND quando BETWEEN ? AND ? AND annullata = 0 UNION SELECT dipendente_id FROM str_gps WHERE azienda_id = ? AND data = ? AND dipendente_id IS NOT NULL
        UNION SELECT dipendente_id FROM str_ore_scelte WHERE azienda_id = ? AND data = ?) x JOIN v_dipendenti_strade d ON d.id = x.dip WHERE $w");
    $st->execute(array_merge([$az, $data, $az, $da, $al, $az, $data, $az, $data], $p));
    $ids = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)); $righe = [];
    $nomi = $ids ? db()->query('SELECT id, CONCAT(cognome, \' \', nome) n, codice_project FROM v_dipendenti_strade WHERE id IN (' . implode(',', $ids) . ')')->fetchAll(PDO::FETCH_UNIQUE) : [];
    foreach ($ids as $dip) {
        // ore dei documenti prestazione per cantiere
        $pr = db()->prepare("SELECT pp.cantiere_id, SUM(r.quantita) ore, GROUP_CONCAT(DISTINCT CONCAT('P', pp.anno, '/', LPAD(pp.numero, 4, '0'), ':', pp.id)) docs FROM v_str_prest_righe r JOIN v_str_prestazioni pp ON pp.id = r.prestazione_id WHERE pp.azienda_id = ? AND pp.data = ? AND r.tipo = 'personale' AND r.dipendente_id = ? GROUP BY pp.cantiere_id");
        $pr->execute([$az, $data, $dip]); $P = []; foreach ($pr as $x) $P[(int)$x['cantiere_id']] = ['ore' => (float)$x['ore'], 'docs' => $x['docs']];
        $TB = tb_giorno($dip, $data, $cfg);
        $gp = db()->prepare("SELECT g.*, m.codice FROM str_gps g LEFT JOIN mezzi m ON m.id = g.mezzo_id WHERE g.azienda_id = ? AND g.data = ? AND (g.dipendente_id = ? OR g.mezzo_id IN (SELECT r.mezzo_id FROM v_str_prest_righe r JOIN v_str_prestazioni pp ON pp.id = r.prestazione_id WHERE pp.data = ? AND r.tipo = 'mezzo' AND r.operatore_id = ?)) ORDER BY g.inizio");
        $gp->execute([$az, $data, $dip, $data, $dip]);
        $G = array_map(fn($g) => ['mezzo' => $g['codice'] ?: $g['targa'], 'inizio' => $g['inizio'] ? substr($g['inizio'], 0, 5) : '', 'fine' => $g['fine'] ? substr($g['fine'], 0, 5) : '', 'ore' => $g['ore'] === null ? null : (float)$g['ore'], 'km' => $g['km'] === null ? null : (float)$g['km'], 'autista' => $g['autista']], $gp->fetchAll());
        $oreG = $G ? round(array_sum(array_map(fn($g) => (float)($g['ore'] ?? 0), $G)), 2) : null; [$pG, $nG] = $oreG !== null ? pr_netto($oreG, $cfg) : [0, null];
        $sc = db()->prepare('SELECT * FROM str_ore_scelte WHERE dipendente_id = ? AND data = ?'); $sc->execute([$dip, $data]); $SC = []; foreach ($sc as $x) $SC[(int)($x['cantiere_id'] ?? 0)] = $x;
        $kids = array_unique(array_merge(array_keys($P), array_keys($TB), array_keys($SC))); if (!$kids) $kids = [0];
        foreach ($kids as $k) {
            $t = $TB[$k] ?? null; $s = $SC[$k] ?? null;
            $vals = array_filter([$P[$k]['ore'] ?? null, $t ? $t['nette'] : null, count($kids) === 1 ? $nG : null], fn($v) => $v !== null);
            $coincide = count($vals) >= 2 && max($vals) - min($vals) <= (float)$cfg['tolleranza'];
            $righe[] = ['dipendenteId' => $dip, 'nome' => $nomi[$dip]['n'] ?? '', 'matricola' => $nomi[$dip]['codice_project'] ?? '', 'cantiereId' => $k, 'cantiere' => $k ? (string)db()->query("SELECT CONCAT(codice, ' · ', LEFT(descrizione, 50)) FROM v_cantieri_strade WHERE id = $k")->fetchColumn() : '',
                'prestazione' => isset($P[$k]) ? ['ore' => $P[$k]['ore'], 'documenti' => array_map(fn($x) => ['numero' => explode(':', $x)[0], 'id' => (int)explode(':', $x)[1]], explode(',', $P[$k]['docs']))] : null,
                'timbrature' => $t ? ['inizio' => $t['inizio'], 'fine' => $t['fine'], 'fineGiornoDopo' => $t['fineGiornoDopo'], 'lorde' => $t['lorde'], 'pausa' => $t['pausa'], 'nette' => $t['nette'], 'diurne' => $t['diurne'], 'notturne' => $t['notturne'], 'aperta' => $t['aperta'], 'fuori' => count(array_filter($t['esiti'], fn($e) => $e !== 'ok')), 'dettaglio' => $t['timbrature']] : null,
                'gps' => count($kids) === 1 || $k === array_values($kids)[0] ? ['righe' => $G, 'ore' => $oreG, 'pausa' => $pG, 'nette' => $nG] : null,
                'coincide' => $coincide, 'scelta' => $s ? ['ore' => (float)$s['ore'], 'notturne' => (float)$s['ore_notturne'], 'fonte' => $s['fonte'], 'inizio' => $s['inizio'] ? substr($s['inizio'], 0, 5) : '', 'fine' => $s['fine'] ? substr($s['fine'], 0, 5) : '', 'pausa' => (float)$s['pausa'], 'note' => $s['note'], 'da' => $s['scelto_da'], 'il' => $s['scelto_il']] : null];
        }
    }
    usort($righe, fn($a, $b) => strcmp($a['nome'], $b['nome']) ?: $a['cantiereId'] <=> $b['cantiereId']);
    json_out(['data' => $data, 'righe' => $righe, 'config' => $cfg, 'modifica' => puo($u, 'str_controlroom', 'M') ? 1 : 0]);

case 'cr_scelte_salva':
    // ore scelte dalla control room (una per dipendente, giorno e cantiere): valgono per presenze, paghe e costi del cantiere
    $u = str_richiedi('str_controlroom', 'M'); $in = input(); $az = AZ(); $data = data_iso($in['data'] ?? '', 'data') ?? errore('Data mancante.'); $n = 0;
    $cfg = pr_cfg($az);
    $ins = db()->prepare('INSERT INTO str_ore_scelte (azienda_id, dipendente_id, data, cantiere_id, ore, ore_notturne, inizio, fine, pausa, fonte, note, scelto_il, scelto_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)
        ON DUPLICATE KEY UPDATE ore = VALUES(ore), ore_notturne = VALUES(ore_notturne), inizio = VALUES(inizio), fine = VALUES(fine), pausa = VALUES(pausa), fonte = VALUES(fonte), note = VALUES(note), scelto_il = VALUES(scelto_il), scelto_da = VALUES(scelto_da)');
    $ora = fn($v) => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', trim((string)$v)) ? trim((string)$v) . ':00' : null;
    foreach ((array)($in['righe'] ?? []) as $r) {
        $dip = (int)($r['dipendenteId'] ?? 0); str_dip_visibile($u, $dip); $k = (int)($r['cantiereId'] ?? 0) ?: null; if ($k) della_azienda('cantieri', $k, 'Cantiere');
        if (!empty($r['togli'])) { db()->prepare('DELETE FROM str_ore_scelte WHERE dipendente_id = ? AND data = ? AND cantiere_id <=> ?')->execute([$dip, $data, $k]); $n++; continue; }
        $ore = numero_o_null($r['ore'] ?? null, 'Ore', 24); if ($ore === null || $ore < 0) errore('Ore non valide.');
        $fonte = in_array($r['fonte'] ?? '', ['prestazione', 'timbrature', 'gps', 'manuale'], true) ? $r['fonte'] : 'manuale';
        db()->prepare('DELETE FROM str_ore_scelte WHERE dipendente_id = ? AND data = ? AND cantiere_id IS NULL AND ? IS NULL')->execute([$dip, $data, $k]);
        $pausa = numero_o_null($r['pausa'] ?? 0, 'Pausa', 12) ?? 0; $oi = $ora($r['inizio'] ?? ''); $of = $ora($r['fine'] ?? '');
        // ore notturne: indicate a mano oppure calcolate dall'orario inizio–fine con la fascia notturna e la regola della pausa
        $nt = isset($r['oreNotturne']) && $r['oreNotturne'] !== '' && $r['oreNotturne'] !== null ? min($ore, max(0, (float)numero_o_null($r['oreNotturne'], 'Ore notturne', 24))) : pr_notturne_orario($data, $oi, $of, $ore, (float)$pausa, $cfg);
        $ins->execute([$az, $dip, $data, $k, $ore, $nt, $oi, $of, $pausa, $fonte, testo($r['note'] ?? '', 255, false, 'Note'), $u['username']]); $n++;
    }
    registra('cr_scelte', "$data: $n righe");
    json_out(['ok' => true, 'n' => $n]);

case 'cr_cfg_salva':
    $u = str_richiedi('str_controlroom', 'M'); $in = input(); $c = pr_cfg(AZ());
    $c['raggio'] = max(50, min(5000, (int)($in['raggio'] ?? 300))); $c['sogliaPausa'] = max(0, min(24, (float)str_replace(',', '.', (string)($in['sogliaPausa'] ?? 6.5))));
    $c['pausa'] = max(0, min(4, (float)str_replace(',', '.', (string)($in['pausa'] ?? 1)))); $c['tolleranza'] = max(0, min(4, (float)str_replace(',', '.', (string)($in['tolleranza'] ?? 0.25))));
    $hh = fn($v, $def) => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', trim((string)$v)) ? trim((string)$v) : $def;
    if (isset($in['notteDa'])) { $c['notteDa'] = $hh($in['notteDa'], '22:00'); $c['notteA'] = $hh($in['notteA'] ?? '', '05:00'); }
    if (isset($in['pausaNotte'])) $c['pausaNotte'] = isset(PR_PAUSA_NOTTE[$in['pausaNotte']]) ? $in['pausaNotte'] : 'diurne';
    if (isset($in['gpsPeriodico'])) { $c['gpsPeriodico'] = empty($in['gpsPeriodico']) ? 0 : 1; $c['gpsOre'] = max(0.5, min(8, (float)str_replace(',', '.', (string)($in['gpsOre'] ?? 2)))); $c['gpsGiorni'] = max(7, min(365, (int)($in['gpsGiorni'] ?? 90))); }
    pr_cfg_salva(AZ(), $c); registra('cr_cfg', json_encode($c)); json_out(['ok' => true, 'config' => $c]);

case 'cr_timbratura':
    // timbratura inserita o annullata dalla control room (es. dimenticata), con nota
    $u = str_richiedi('str_controlroom', 'M'); $in = input();
    if (!empty($in['annulla'])) { $t = db()->query('SELECT * FROM str_timbrature WHERE id = ' . (int)$in['annulla'] . ' AND azienda_id = ' . AZ())->fetch(); if (!$t) errore('Timbratura non trovata.', 404);
        db()->prepare('UPDATE str_timbrature SET annullata = 1, note = ? WHERE id = ?')->execute([mb_substr('Annullata da ' . $u['username'] . ': ' . testo($in['nota'] ?? '', 200, false, 'Nota'), 0, 255), $t['id']]); json_out(['ok' => true]); }
    $d = str_dip_visibile($u, (int)($in['dipendenteId'] ?? 0)); $data = data_iso($in['data'] ?? '', 'data') ?? errore('Data mancante.');
    $o = trim((string)($in['ora'] ?? '')); if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $o)) errore('Ora non valida.');
    $q = (new DateTimeImmutable("$data $o:00", new DateTimeZone(PR_TZ)))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    $k = (int)($in['cantiereId'] ?? 0) ?: null; if ($k) della_azienda('cantieri', $k, 'Cantiere');
    db()->prepare("INSERT INTO str_timbrature (azienda_id, dipendente_id, cantiere_id, tipo, quando, esito, origine, note, registrata, registrata_da) VALUES (?, ?, ?, ?, ?, 'manuale', 'manuale', ?, UTC_TIMESTAMP(), ?)")
        ->execute([AZ(), $d['id'], $k, ($in['tipo'] ?? '') === 'fine' ? 'fine' : 'inizio', $q, testo($in['nota'] ?? '', 255, true, 'Motivo'), $u['username']]);
    registra('cr_timbratura', "dipendente {$d['id']} $data $o"); json_out(['ok' => true]);

case 'gps_importa':
    // dati dei mezzi dal GPS (file esportato dal software Record): targa, data, ora inizio e fine, km, autista
    $u = str_richiedi('str_controlroom', 'M'); $in = input();
    $r = gps_salva(AZ(), (array)($in['righe'] ?? []), $u['username']); registra('gps_importa', "{$r['n']} righe"); json_out(['ok' => true] + $r);

/* ================= collegamento al GPS Record (API) ================= */
case 'rec_v2_stato':
case 'rec_v2_aggiorna':
case 'rec_v2_elabora':
    // Record (GPS) v2: mezzi del localizzatore con l'ultima posizione e l'abbinamento ai mezzi, autisti abbinati ai dipendenti, esito dell'elaborazione
    $u = str_richiedi('str_controlroom'); $az = AZ(); $esito = null;
    if (!tabella_esiste('rec_mezzi')) errore('Collegamento non ancora pronto: aggiorna il programma.');
    if ($a !== 'rec_v2_stato') { if (!puo($u, 'str_controlroom', 'M')) errore('Non hai i permessi.', 403); if (!rec_v2_attivo($az)) errore('Il collegamento a Record non è attivo (chiave non impostata).');
        @set_time_limit(120);
        try { $esito = $a === 'rec_v2_aggiorna' ? rec_aggiorna_mezzi($az) : rec_giro($az, 25, false); } catch (Throwable $e) { errore('Record: ' . $e->getMessage()); }
        registra($a, json_encode($esito, JSON_UNESCAPED_UNICODE)); }
    $c = rec_cfg($az);
    $M = db()->query("SELECT r.*, m.codice mc, m.descrizione md FROM rec_mezzi r LEFT JOIN mezzi m ON m.id = r.mezzo_id WHERE r.azienda_id = $az ORDER BY r.mezzo_id IS NULL, r.targa")->fetchAll();
    $AU = db()->query("SELECT x.*, CONCAT(d.cognome, ' ', d.nome) dn FROM rec_autisti x LEFT JOIN dipendenti d ON d.id = x.dipendente_id WHERE x.azienda_id = $az ORDER BY x.dipendente_id IS NULL, x.nome")->fetchAll();
    json_out(['attivo' => rec_v2_attivo($az), 'chiave' => $c['chiave'] !== '', 'raggio' => (int)($c['raggio'] ?? 300), 'mezziIl' => $c['mezziIl'] ?? null, 'mezziEsito' => $c['mezziEsito'] ?? null, 'giro' => $c['giro'] ?? null, 'esito' => $esito,
        'modifica' => puo($u, 'str_controlroom', 'M'),
        'mezzi' => array_map(fn($r) => ['servizio' => (int)$r['servizio_id'], 'targa' => $r['targa'], 'nickname' => $r['nickname'], 'tipologia' => $r['tipologia'], 'modello' => trim($r['marca'] . ' ' . $r['modello']),
            'mezzoId' => (int)($r['mezzo_id'] ?? 0), 'mezzo' => $r['mc'] ? $r['mc'] . ' · ' . $r['md'] : '', 'manuale' => (int)$r['abbinato_manuale'], 'km' => $r['km_totali'] === null ? null : (float)$r['km_totali'], 'ore' => $r['ore_totali'] === null ? null : (int)$r['ore_totali'],
            'lat' => $r['lat'] === null ? null : (float)$r['lat'], 'lon' => $r['lon'] === null ? null : (float)$r['lon'], 'velocita' => $r['velocita'] === null ? null : (int)$r['velocita'], 'acceso' => $r['chiave'] !== '' && $r['chiave'] !== '0',
            'indirizzo' => $r['indirizzo'], 'fix' => $r['fix_gps'], 'messaggio' => $r['messaggio'], 'guasto' => (int)$r['guasto'], 'autista' => $r['autista_nome']], $M),
        'autisti' => array_map(fn($x) => ['id' => (int)$x['id'], 'nome' => $x['nome'], 'tipo' => $x['tipo'], 'dipendenteId' => (int)($x['dipendente_id'] ?? 0), 'dipendente' => $x['dn'] ?? '', 'manuale' => (int)$x['manuale'], 'visto' => $x['visto']], $AU),
        'mezziOpz' => array_map(fn($m) => ['id' => (int)$m['id'], 'nome' => trim($m['codice'] . ' · ' . $m['descrizione'] . ($m['targa'] ? ' (' . $m['targa'] . ')' : ''))], db()->query("SELECT id, codice, descrizione, targa FROM mezzi WHERE azienda_id = $az AND attivo = 1 ORDER BY codice")->fetchAll()),
        'dipendentiOpz' => array_map(fn($d) => ['id' => (int)$d['id'], 'nome' => $d['n']], db()->query("SELECT id, CONCAT(cognome, ' ', nome) n FROM v_dipendenti_strade WHERE azienda_id = $az AND stato = 'in_forza' ORDER BY cognome, nome")->fetchAll())]);

case 'rec_v2_abbina':
    // abbinamento fatto a mano: localizzatore → mezzo, autista di Record → dipendente (non viene più cambiato in automatico)
    $u = str_richiedi('str_controlroom', 'M'); $in = input(); $az = AZ();
    if (isset($in['servizio'])) { $m = (int)($in['mezzoId'] ?? 0) ?: null; if ($m) della_azienda('mezzi', $m, 'Mezzo');
        db()->prepare('UPDATE rec_mezzi SET mezzo_id = ?, abbinato_manuale = 1 WHERE servizio_id = ? AND azienda_id = ?')->execute([$m, (int)$in['servizio'], $az]);
        db()->prepare('UPDATE str_gps SET mezzo_id = ? WHERE rec_servizio_id = ?')->execute([$m, (int)$in['servizio']]); }
    if (isset($in['autista'])) { $d = (int)($in['dipendenteId'] ?? 0) ?: null; if ($d) della_azienda('dipendenti', $d, 'Dipendente');
        db()->prepare('UPDATE rec_autisti SET dipendente_id = ?, manuale = 1 WHERE id = ? AND azienda_id = ?')->execute([$d, (int)$in['autista'], $az]);
        db()->prepare('UPDATE str_gps SET dipendente_id = ? WHERE rec_autista_id = ? AND azienda_id = ?')->execute([$d, (int)$in['autista'], $az]); }
    registra('rec_v2_abbina', json_encode($in)); json_out(['ok' => true]);

case 'rec_v2_cfg':
    $u = str_richiedi('str_controlroom', 'M'); $in = input(); $az = AZ(); $c = rec_cfg($az);
    if (array_key_exists('attivo', $in)) $c['v2'] = empty($in['attivo']) ? 0 : 1;
    if (array_key_exists('raggio', $in)) { $r = (int)$in['raggio']; if ($r < 50 || $r > 5000) errore('Distanza dal cantiere: tra 50 e 5000 metri.'); $c['raggio'] = $r; }
    if (trim((string)($in['chiave'] ?? '')) !== '') { $c['chiave'] = posta_cifra(trim((string)$in['chiave'])); $c['v2'] = 1; }
    rec_cfg_salva($az, $c); registra('rec_v2_cfg', !empty($c['v2']) ? 'attivo' : 'non attivo'); json_out(['ok' => true]);

case 'rec_cfg':
    str_richiedi('str_controlroom', 'M'); json_out(['config' => rec_cfg_pubblica(rec_cfg(AZ())), 'campi' => array_keys(REC_CAMPI)]);

case 'rec_cfg_salva':
    $u = str_richiedi('str_controlroom', 'M'); $in = input(); $az = AZ(); $c = rec_cfg($az);
    $url = trim((string)($in['url'] ?? '')); if ($url !== '' && !preg_match('#^https://#i', $url)) errore('L\'indirizzo delle API deve iniziare con https://');
    $lu = trim((string)($in['loginUrl'] ?? '')); if ($lu !== '' && !preg_match('#^https://#i', $lu)) errore('L\'indirizzo di accesso deve iniziare con https://');
    $c['attivo'] = !empty($in['attivo']) ? 1 : 0; $c['url'] = mb_substr($url, 0, 500); $c['loginUrl'] = mb_substr($lu, 0, 500);
    $c['metodo'] = ($in['metodo'] ?? '') === 'POST' ? 'POST' : 'GET';
    $c['auth'] = in_array($in['auth'] ?? '', ['nessuna', 'header', 'query', 'basic', 'login'], true) ? $in['auth'] : 'header';
    foreach (['headerNome' => 80, 'prefisso' => 30, 'paramNome' => 60, 'utente' => 120, 'campoUtente' => 60, 'campoPassword' => 60, 'campoToken' => 120, 'parametri' => 500, 'formatoData' => 20, 'percorso' => 120] as $k => $l)
        if (array_key_exists($k, $in)) $c[$k] = mb_substr((string)$in[$k], 0, $l);
    if (!in_array($c['formatoData'], ['Y-m-d', 'd/m/Y', 'd-m-Y', 'Ymd', 'U'], true)) $c['formatoData'] = 'Y-m-d';
    $c['giorni'] = max(0, min(7, (int)($in['giorni'] ?? 1)));
    $c['mappa'] = []; foreach (array_keys(REC_CAMPI) as $k) { $v = trim((string)($in['mappa'][$k] ?? '')); if ($v !== '') $c['mappa'][$k] = mb_substr($v, 0, 120); }
    // segreti: si cambiano solo se scritti; «togli» li cancella
    foreach (['chiave', 'password'] as $k) { if (!empty($in[$k . 'Togli'])) $c[$k] = ''; elseif (trim((string)($in[$k] ?? '')) !== '') $c[$k] = posta_cifra(trim((string)$in[$k])); }
    rec_cfg_salva($az, $c); registra('record_cfg', ($c['attivo'] ? 'attivo' : 'non attivo') . ' ' . $c['url']); json_out(['ok' => true, 'config' => rec_cfg_pubblica($c)]);

case 'rec_prova':
    // chiamata di prova: mostra la risposta di Record e le righe riconosciute, senza salvare
    str_richiedi('str_controlroom', 'M'); $in = input(); $c = rec_cfg(AZ());
    $dal = data_iso($in['dal'] ?? '', 'data') ?: date('Y-m-d', strtotime(pr_oggi() . ' -1 day')); $al = data_iso($in['al'] ?? '', 'data') ?: $dal;
    [$code, $ct, $b, $visto] = rec_scarica($c, $dal, $al);
    $R = $code >= 200 && $code < 300 ? rec_righe_grezze($b, (string)$c['percorso']) : []; [$righe, $col] = rec_mappa($R, (array)$c['mappa']);
    json_out(['http' => $code, 'tipo' => $ct, 'url' => $visto, 'anteprima' => mb_substr($b, 0, 3000), 'lunghezza' => strlen($b), 'nGrezze' => count($R),
        'campiTrovati' => $R ? array_keys($R[0]) : [], 'colonne' => (object)$col, 'righe' => array_slice($righe, 0, 15), 'n' => count($righe)]);

case 'rec_sincronizza':
    $u = str_richiedi('str_controlroom', 'M'); $in = input();
    $dal = data_iso($in['dal'] ?? '', 'data'); $al = data_iso($in['al'] ?? '', 'data'); if (!$dal || !$al || $al < $dal) errore('Indica il periodo.');
    if ((strtotime($al) - strtotime($dal)) / 86400 > 31) errore('Al massimo 31 giorni per volta.');
    @set_time_limit(180); $r = rec_sincronizza(AZ(), $dal, $al, $u['username']); if (!$r['ok']) errore($r['errore']); json_out($r);

/* ================= anomalie dei mezzi ================= */
case 'anom_dati':
    $u = str_richiedi('str_anomalie'); $az = AZ();
    $stato = (string)($_GET['stato'] ?? 'aperte'); $w = "a.azienda_id = $az"; $p = [];
    if ($stato === 'aperte') $w .= " AND a.stato <> 'risolta'"; elseif (isset(SQ_STATI_ANOMALIA[$stato])) { $w .= ' AND a.stato = ?'; $p[] = $stato; }
    if (!puo($u, 'str_anomalie', 'M')) { $io = (int)(sq_mio_dip($u)['id'] ?? 0); $w .= " AND (a.segnalato_da = ? OR a.dipendente_id = $io" . ($u['area_id'] !== null ? ' OR m.area_id = ?' : '') . ')'; $p[] = $u['username']; if ($u['area_id'] !== null) $p[] = (int)$u['area_id']; }
    $st = db()->prepare("SELECT a.*, m.codice mc, m.descrizione md, m.targa mt, ar.nome area, k.codice kc, CONCAT(d.cognome, ' ', d.nome) dn, (SELECT COUNT(*) FROM allegati x WHERE x.tipo = 'str_anomalia' AND x.ref_id = a.id) nf,
        (SELECT u.nome FROM utenti u WHERE u.username = a.creato_da) un
        FROM str_anomalie a LEFT JOIN mezzi m ON m.id = a.mezzo_id LEFT JOIN aree ar ON ar.id = m.area_id LEFT JOIN v_cantieri_strade k ON k.id = a.cantiere_id LEFT JOIN v_dipendenti_strade d ON d.id = a.dipendente_id
        WHERE $w ORDER BY a.stato = 'risolta', a.fermo DESC, a.creato DESC LIMIT 500"); $st->execute($p);
    json_out(['anomalie' => array_map(fn($a) => ['id' => (int)$a['id'], 'mezzoId' => (int)($a['mezzo_id'] ?? 0), 'mezzo' => $a['mc'] ? $a['mc'] . ' · ' . $a['md'] : '', 'targa' => $a['targa'] ?: ($a['mt'] ?? ''), 'area' => $a['area'] ?? '',
        'descrizione' => $a['descrizione'], 'fermo' => (int)$a['fermo'], 'cantiere' => $a['kc'] ?? '', 'segnalatoDa' => ($a['dn'] ?? '') ?: $a['segnalato_da'], 'creato' => $a['creato'],
        // utente che ha creato l'anomalia (dalla v195); per quelle di prima: chi risultava come segnalante, o il sistema per quelle del GPS
        'utente' => $a['creato_da'] ?: (($a['fonte'] ?? '') === 'gps' ? 'sistema' : (string)$a['segnalato_da']), 'utenteNome' => $a['un'] ?? '', 'stato' => $a['stato'],
        'gestitoDa' => $a['gestito_da'], 'gestitoIl' => $a['gestito_il'], 'noteGestione' => $a['note_gestione'] ?? '', 'nFoto' => (int)$a['nf'], 'fonte' => $a['fonte'] ?? 'manuale'], $st->fetchAll()),
        'stati' => SQ_STATI_ANOMALIA, 'modifica' => puo($u, 'str_anomalie', 'M')]);

case 'anom_salva':
    // nuova segnalazione (dal cantiere, anche da smartphone) o aggiornamento dello stato da parte di chi gestisce i mezzi
    $u = str_richiedi('str_anomalie'); $in = input(); $id = (int)($in['id'] ?? 0); $az = AZ();
    if ($id) {
        if (!puo($u, 'str_anomalie', 'M')) errore('Non hai i permessi.', 403);
        $a = db()->query("SELECT * FROM str_anomalie WHERE id = $id AND azienda_id = $az")->fetch(); if (!$a) errore('Segnalazione non trovata.', 404);
        $stato = isset(SQ_STATI_ANOMALIA[$in['stato'] ?? '']) ? $in['stato'] : $a['stato'];
        db()->prepare('UPDATE str_anomalie SET stato = ?, fermo = ?, note_gestione = ?, gestito_da = ?, gestito_il = UTC_TIMESTAMP() WHERE id = ?')->execute([$stato, empty($in['fermo']) ? 0 : 1, testo($in['noteGestione'] ?? '', 4000, false, 'Note'), $u['username'], $id]);
        registra('anomalia_stato', "$id $stato"); json_out(['ok' => true, 'id' => $id]);
    }
    $mz = (int)($in['mezzoId'] ?? 0) ?: null; $targa = strtoupper(testo($in['targa'] ?? '', 20, false, 'Targa'));
    if (!$mz && $targa !== '') { $st = db()->prepare("SELECT id FROM mezzi WHERE azienda_id = ? AND REPLACE(REPLACE(UPPER(targa), ' ', ''), '-', '') = ? LIMIT 1"); $st->execute([$az, preg_replace('/[^A-Z0-9]/', '', $targa)]); $mz = (int)$st->fetchColumn() ?: null; }
    if ($mz) { della_azienda('mezzi', $mz, 'Mezzo'); if ($targa === '') $targa = (string)db()->query("SELECT targa FROM mezzi WHERE id = $mz")->fetchColumn(); }
    if (!$mz && $targa === '') errore('Indica la targa o scegli il mezzo.');
    $desc = testo($in['descrizione'] ?? '', 4000, true, 'Descrizione del problema');
    $k = (int)($in['cantiereId'] ?? 0) ?: null; if ($k) della_azienda('cantieri', $k, 'Cantiere');
    $io = sq_mio_dip($u);
    db()->prepare('INSERT INTO str_anomalie (azienda_id, mezzo_id, targa, descrizione, fermo, cantiere_id, dipendente_id, segnalato_da, creato) VALUES (?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())')
        ->execute([$az, $mz, $targa, $desc, empty($in['fermo']) ? 0 : 1, $k, $io['id'] ?? null, $u['username']]);
    $id = (int)db()->lastInsertId(); registra('anomalia_nuova', "$id $targa");
    json_out(['ok' => true, 'id' => $id]);

case 'anom_elimina':
    $u = str_richiedi('str_anomalie', 'M'); $id = (int)(input()['id'] ?? 0);
    if (!db()->query("SELECT 1 FROM str_anomalie WHERE id = $id AND azienda_id = " . AZ())->fetchColumn()) errore('Segnalazione non trovata.', 404);
    elimina_allegati('str_anomalia', $id); db()->prepare('DELETE FROM str_anomalie WHERE id = ?')->execute([$id]); registra('anomalia_elimina', (string)$id); json_out(['ok' => true]);

/* ================= programmazione delle squadre ================= */
case 'prog_dati':
    // squadre del giorno + elenchi da trascinare: dipendenti e mezzi/attrezzature dell'area dell'utente (principale o secondaria)
    $u = str_richiedi('str_programma'); $az = AZ(); personale_inizializza($az);
    $data = data_iso($_GET['data'] ?? '', 'data') ?: pr_oggi();
    [$w, $p] = sq_prog_filtro($u);
    $squadre = sq_squadre_json($az, $data, $w, $p);
    [$wd, $pd] = str_dip_filtro($u);
    $occ = []; foreach (db()->query("SELECT m.dipendente_id, s.numero FROM str_prog_membri m JOIN v_str_prog_squadre s ON s.id = m.squadra_id WHERE s.azienda_id = $az AND s.data = '$data'") as $r) $occ[(int)$r['dipendente_id']][] = (int)$r['numero'];
    $st = db()->prepare("SELECT d.id, d.cognome, d.nome, d.codice_project, d.caposquadra, d.area_id, m.valore mansione FROM v_dipendenti_strade d LEFT JOIN str_tabelle m ON m.id = d.mansione_id WHERE d.azienda_id = ? AND d.stato = 'in_forza' AND $wd ORDER BY d.cognome, d.nome");
    $st->execute(array_merge([$az], $pd));
    $IMP = sq_impegni($az, $data, $data)[$data] ?? [];   // corsi, visite, revisioni… del giorno dal calendario
    $dip = array_map(fn($d) => ['id' => (int)$d['id'], 'nome' => trim($d['cognome'] . ' ' . $d['nome']), 'matricola' => $d['codice_project'] ?? '', 'caposquadra' => (int)$d['caposquadra'], 'mansione' => $d['mansione'] ?? '', 'areaId' => (int)($d['area_id'] ?? 0), 'squadre' => $occ[(int)$d['id']] ?? [], 'impegni' => $IMP['d' . $d['id']] ?? []], $st->fetchAll());
    $occR = []; foreach (db()->query("SELECT r.genere, r.ref_id, s.numero FROM str_prog_risorse r JOIN v_str_prog_squadre s ON s.id = r.squadra_id WHERE s.azienda_id = $az AND s.data = '$data'") as $r) $occR[$r['genere'] . $r['ref_id']][] = (int)$r['numero'];
    $ris = [];
    foreach (['mezzo' => 'mezzi', 'attrezzatura' => 'attrezzature'] as $g => $t) {
        [$wr, $pr] = sq_risorse_filtro($u, $g);
        $st = db()->prepare("SELECT x.id, x.codice, x.descrizione, x.tipo, x.area_id, " . ($g === 'mezzo' ? 'x.targa, x.padre_id, x.furgone' : "'' targa, NULL padre_id, 0 furgone") . " FROM $t x WHERE x.azienda_id = ? AND x.attivo = 1 AND x.stato = 'in_forza' AND " . in_div($t, 'x') . " AND $wr ORDER BY x.codice");
        $st->execute(array_merge([$az], $pr));
        foreach ($st as $x) $ris[] = ['genere' => $g, 'id' => (int)$x['id'], 'codice' => $x['codice'], 'descrizione' => $x['descrizione'], 'tipo' => $x['tipo'], 'targa' => $x['targa'] ?? '', 'padreId' => (int)($x['padre_id'] ?? 0), 'areaId' => (int)($x['area_id'] ?? 0), 'squadre' => $occR[$g . $x['id']] ?? [], 'impegni' => $IMP[($g === 'mezzo' ? 'm' : 'a') . $x['id']] ?? []];
    }
    // cantieri proposti: già programmati di recente, con documenti prestazione recenti o dell'area dell'utente
    [$wk, $pk] = solo_area($u, 'k');
    $chiusi = !empty($_GET['chiusi']);   // cantieri chiusi dal committente (storico contabilità): esclusi, salvo richiesta
    $st = db()->prepare("SELECT k.id, k.codice, k.descrizione, o.codice_committente odl, sc.stati sto FROM v_cantieri_strade k LEFT JOIN str_odl o ON o.id = k.odl_id LEFT JOIN v_sto_cantieri sc ON sc.cantiere_id = k.id
        WHERE k.azienda_id = ? AND k.attivo = 1 AND $wk" . ($chiusi ? '' : ' AND IFNULL(sc.chiuso, 0) = 0') . " AND (
        k.id IN (SELECT s.cantiere_id FROM v_str_prog_squadre s WHERE s.azienda_id = ? AND s.data BETWEEN CAST(? AS DATE) - INTERVAL 30 DAY AND CAST(? AS DATE) + INTERVAL 7 DAY) OR k.id IN (SELECT p.cantiere_id FROM v_str_prestazioni p WHERE p.azienda_id = ? AND p.data > CAST(? AS DATE) - INTERVAL 30 DAY)
        OR (k.eff_fine IS NULL AND k.eff_inizio IS NOT NULL) OR (k.prog_inizio IS NOT NULL AND k.prog_inizio <= CAST(? AS DATE) AND (k.prog_fine IS NULL OR k.prog_fine >= CAST(? AS DATE)))) ORDER BY k.codice LIMIT 300");
    $st->execute(array_merge([$az], $pk, [$az, $data, $data, $az, $data, $data, $data]));
    $aree = array_map(fn($a) => ['id' => (int)$a['id'], 'nome' => $a['nome']], db()->query("SELECT a.id, a.nome FROM aree a JOIN divisioni d ON d.id = a.divisione_id WHERE d.azienda_id = $az AND d.codice = 'strade' AND a.attivo = 1 ORDER BY a.nome")->fetchAll());
    json_out(['data' => $data, 'squadre' => $squadre, 'dipendenti' => $dip, 'risorse' => $ris, 'aree' => $aree, 'areaUtente' => $u['ruolo'] === 'admin' ? 0 : (int)($u['area_id'] ?? 0),
        'cantieri' => array_map(fn($k) => ['id' => (int)$k['id'], 'codice' => $k['codice'], 'descrizione' => mb_substr($k['descrizione'], 0, 120), 'odl' => $k['odl'] ?? ''], $st->fetchAll()),
        'articoli' => array_map(fn($x) => ['id' => (int)$x['id'], 'nome' => $x['codice'] . ' · ' . $x['descrizione'], 'um' => $x['um']], db()->query("SELECT id, codice, descrizione, um FROM articoli a WHERE a.movimenta = 1 AND azienda_id = $az AND attivo = 1 AND " . in_div('articoli', 'a') . " ORDER BY codice")->fetchAll()),
        'squadreTipo' => tabella_esiste('str_squadre_tipo') ? array_map(fn($t) => ['id' => (int)$t['id'], 'nome' => $t['nome'], 'tipoId' => (int)$t['tipo_lavorazione_id'], 'tipo' => $t['tipo'] ?? '', 'areaId' => (int)($t['area_id'] ?? 0), 'n' => (int)$t['n']],
            db()->query("SELECT t.id, t.nome, t.tipo_lavorazione_id, t.area_id, l.nome tipo, (SELECT COUNT(*) FROM str_squadre_tipo_membri m WHERE m.squadra_id = t.id) n FROM str_squadre_tipo t LEFT JOIN str_tipi_lavorazione l ON l.id = t.tipo_lavorazione_id WHERE t.azienda_id = $az AND t.attiva = 1 ORDER BY l.nome, t.nome")->fetchAll()) : [],
        'ruoli' => sq_ruoli($az), 'turni' => SQ_TURNI, 'tipiDoc' => array_map(fn($t) => ['codice' => $t['codice'], 'nome' => $t['nome']], db()->query("SELECT codice, nome FROM str_doc_tipi WHERE azienda_id = $az AND attivo = 1 ORDER BY ordine")->fetchAll()),
        'modifica' => puo($u, 'str_programma', 'M')]);

case 'prog_cantieri':
    $u = str_richiedi('str_programma'); $q = trim((string)($_GET['q'] ?? '')); if (mb_strlen($q) < 2) json_out(['cantieri' => []]);
    [$wk, $pk] = solo_area($u, 'k');
    $chiusi = !empty($_GET['chiusi']);   // cantieri chiusi dal committente (storico contabilità): esclusi, salvo richiesta
    $st = db()->prepare("SELECT k.id, k.codice, k.descrizione, o.codice_committente odl, sc.stati sto FROM v_cantieri_strade k LEFT JOIN str_odl o ON o.id = k.odl_id LEFT JOIN v_sto_cantieri sc ON sc.cantiere_id = k.id
        WHERE k.azienda_id = ? AND k.attivo = 1 AND $wk" . ($chiusi ? '' : ' AND IFNULL(sc.chiuso, 0) = 0') . " AND (k.codice LIKE ? OR k.descrizione LIKE ? OR k.codice_committente LIKE ? OR o.codice_committente LIKE ?) ORDER BY k.codice LIMIT 60");
    $st->execute(array_merge([AZ()], $pk, ["%$q%", "%$q%", "%$q%", "%$q%"]));
    json_out(['cantieri' => array_map(fn($k) => ['id' => (int)$k['id'], 'codice' => $k['codice'], 'descrizione' => mb_substr($k['descrizione'], 0, 120), 'odl' => $k['odl'] ?? '', 'statoCommittente' => $k['sto'] ?? ''], $st->fetchAll())]);

case 'prog_squadra_salva':
    $u = str_richiedi('str_programma', 'M'); $in = input(); $id = (int)($in['id'] ?? 0); $az = AZ();
    $kid = (int)($in['cantiereId'] ?? 0) ?: null; if ($kid) str_cantiere_visibile($u, $kid);
    $c = ['cantiere_id' => $kid, 'descrizione' => testo($in['descrizione'] ?? '', 4000, false, 'Descrizione dei lavori'), 'turno' => isset(SQ_TURNI[$in['turno'] ?? '']) ? $in['turno'] : 'diurno',
        'orario' => testo($in['orario'] ?? '', 40, false, 'Orario'), 'note' => testo($in['note'] ?? '', 4000, false, 'Note')];
    if (array_key_exists('inizioOra', $in)) { $c['inizio_data'] = data_iso($in['inizioData'] ?? '', 'data di inizio') ?: null; $o = trim((string)($in['inizioOra'] ?? ''));
        if ($o !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $o)) errore('Ora di inizio non valida (hh:mm).'); $c['inizio_ora'] = $o === '' ? null : $o . ':00'; }
    if (array_key_exists('fineOra', $in)) {   // fine dei lavori: senza data, il giorno dell'inizio (o il giorno dopo se l'ora è prima dell'inizio: turno notturno)
        $fd = data_iso($in['fineData'] ?? '', 'data di fine') ?: null; $o = trim((string)($in['fineOra'] ?? ''));
        if ($o !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $o)) errore('Ora di fine non valida (hh:mm).');
        $idt = $c['inizio_data'] ?? ($id ? db()->query("SELECT COALESCE(inizio_data, data) FROM v_str_prog_squadre WHERE id = $id")->fetchColumn() : null); $iora = array_key_exists('inizio_ora', $c) ? $c['inizio_ora'] : ($id ? db()->query("SELECT inizio_ora FROM v_str_prog_squadre WHERE id = $id")->fetchColumn() : null);
        if (!$fd && $o !== '' && $idt) $fd = $iora && $o . ':00' <= $iora ? date('Y-m-d', strtotime("$idt +1 day")) : $idt;
        if ($fd && $idt && ($fd . ' ' . ($o !== '' ? $o . ':00' : '23:59:59')) <= ($idt . ' ' . ($iora ?: '00:00:00'))) errore('La fine dei lavori è prima dell\'inizio.');
        $c['fine_data'] = $fd; $c['fine_ora'] = $o === '' ? null : $o . ':00'; }
    if (array_key_exists('autostradaId', $in)) $c = array_merge($c, sg_geo_input($in));
    if (array_key_exists('lat', $in)) { $la = $in['lat']; $lo = $in['lon'] ?? null;
        $c['latitudine'] = $la === null || $la === '' ? null : numero_o_null($la, 'Latitudine', 90); $c['longitudine'] = $lo === null || $lo === '' ? null : numero_o_null($lo, 'Longitudine', 180); }
    $geoDa = function (int $sid, ?int $kid) { if (!$kid) return; $x = db()->query("SELECT autostrada_id, pkm_da, pkm_lavoro FROM v_str_prog_squadre WHERE id = $sid")->fetch(); if ($x['autostrada_id'] || $x['pkm_da'] !== null || $x['pkm_lavoro'] !== null) return;
        db()->prepare('UPDATE str_prog_squadre s JOIN v_cantieri_strade k ON k.id = ? SET ' . implode(', ', array_map(fn($c) => "s.$c = k.$c", geo_colonne())) . ' WHERE s.id = ?')->execute([$kid, $sid]); };
    if ($id) {
        $s = sq_squadra($u, $id);
        if (isset($c['autostrada_id']) || array_key_exists('pkm_da', $c)) { if ((int)$s['autostrada_id'] !== (int)$c['autostrada_id'] || (string)$s['pkm_da'] !== (string)($c['pkm_da'] === null ? null : number_format($c['pkm_da'], 3, '.', '')) || (string)$s['pkm_a'] !== (string)($c['pkm_a'] === null ? null : number_format($c['pkm_a'], 3, '.', '')) || $s['carreggiata'] !== $c['carreggiata']) { $c['verifica'] = null; $c['verifica_il'] = null; if (!array_key_exists('lat', $in)) { $c['latitudine'] = null; $c['longitudine'] = null; } } }
        $sets = implode(', ', array_map(fn($k) => "$k = ?", array_keys($c)));
        prog_scrivi($id, $c); sq_toccata($id, $u['username']); $data = $s['data'];
        if ($kid && (int)$s['cantiere_id'] !== $kid && !array_key_exists('autostradaId', $in)) $geoDa($id, $kid);
    } else {
        $data = data_iso($in['data'] ?? '', 'data'); if (!$data) errore('Indica il giorno.');
        $area = $u['ruolo'] === 'admin' ? null : ($u['area_id'] !== null ? (int)$u['area_id'] : null);
        if ($kid && $area === null) $area = (int)db()->query("SELECT area_id FROM v_cantieri_strade WHERE id = $kid")->fetchColumn() ?: null;
        $num = (int)db()->query("SELECT COALESCE(MAX(numero), 0) + 1 FROM v_str_prog_squadre WHERE azienda_id = $az AND data = " . db()->quote($data))->fetchColumn();
        $id = prog_crea(['azienda_id' => $az, 'data' => $data, 'numero' => $num, 'area_id' => $area, 'cantiere_id' => $kid, 'descrizione' => $c['descrizione'], 'turno' => $c['turno'], 'orario' => $c['orario'], 'note' => $c['note'],
            'inizio_data' => $data, 'stato' => 'bozza'], $u['username']);   // documento PRG (testata) + squadra
        $geoDa($id, $kid);
    }
    json_out(['ok' => true, 'id' => $id]);

case 'prog_materiali_salva':
    // materiale previsto per l'intervento: alla validazione diventa la richiesta al magazzino
    $u = str_richiedi('str_programma', 'M'); $in = input(); $sid = (int)($in['squadraId'] ?? 0); sq_squadra($u, $sid);
    $R = [];
    foreach (array_values((array)($in['righe'] ?? [])) as $i => $r) {
        $a2 = (int)($r['articoloId'] ?? 0) ?: null; $um = mb_substr(trim((string)($r['um'] ?? '')), 0, 12);
        if ($a2) { $ar = db()->query("SELECT descrizione, um FROM articoli WHERE id = $a2 AND azienda_id = " . AZ())->fetch(); if (!$ar) errore('Articolo non valido.'); if ($um === '') $um = (string)$ar['um']; }
        $d = testo($r['descrizione'] ?? '', 255, false, 'Descrizione'); if (!$a2 && $d === '') continue;
        $q = numero_o_null($r['quantita'] ?? null, 'Quantità', 999999); if (!$q || $q <= 0) errore('Riga ' . ($i + 1) . ': indica la quantità.');
        $R[] = [$a2, $d, $um, $q, testo($r['note'] ?? '', 255, false, 'Note'), $i + 1];
    }
    db()->prepare('DELETE FROM str_prog_materiali WHERE squadra_id = ?')->execute([$sid]);
    $ins = db()->prepare('INSERT INTO str_prog_materiali (squadra_id, articolo_id, descrizione, um, quantita, note, ordine) VALUES (?, ?, ?, ?, ?, ?, ?)');
    foreach ($R as $r) $ins->execute(array_merge([$sid], $r));
    sq_toccata($sid, $u['username']); json_out(['ok' => true, 'n' => count($R)]);

case 'prog_squadra_elimina':
    $u = str_richiedi('str_programma', 'M'); $id = (int)(input()['id'] ?? 0); sq_squadra($u, $id);
    prog_elimina($id); registra('prog_squadra_elimina', (string)$id); json_out(['ok' => true]);

case 'prog_membro':
    // aggiungi / togli una persona, ruoli di sicurezza
    $u = str_richiedi('str_programma', 'M'); $in = input(); $sid = (int)($in['squadraId'] ?? 0); $s = sq_squadra($u, $sid); $dip = (int)($in['dipendenteId'] ?? 0);
    str_dip_visibile($u, $dip); $az = AZ();
    if (($in['azione'] ?? '') === 'togli') { db()->prepare('DELETE FROM str_prog_membri WHERE squadra_id = ? AND dipendente_id = ?')->execute([$sid, $dip]); db()->prepare('UPDATE str_prog_risorse SET dipendente_id = NULL WHERE squadra_id = ? AND dipendente_id = ?')->execute([$sid, $dip]); }
    else {
        // v209: impegnato nel calendario in quei giorni (corso, visita…): non si mette nella squadra (i ruoli di chi c'è già si cambiano)
        if (!db()->query("SELECT 1 FROM str_prog_membri WHERE squadra_id = $sid AND dipendente_id = $dip")->fetch() && ($imp = sq_impegno($s, 'd' . $dip)))
            errore(db()->query("SELECT CONCAT(cognome, ' ', nome) FROM v_dipendenti_strade WHERE id = $dip")->fetchColumn() . " è impegnato nel calendario ($imp): non si può mettere nella squadra.");
        // da un'altra squadra dello stesso giorno: si sposta
        if (!empty($in['daSquadraId']) && (int)$in['daSquadraId'] !== $sid) { $da = sq_squadra($u, (int)$in['daSquadraId']); db()->prepare('DELETE FROM str_prog_membri WHERE squadra_id = ? AND dipendente_id = ?')->execute([$da['id'], $dip]); db()->prepare('UPDATE str_prog_risorse SET dipendente_id = NULL WHERE squadra_id = ? AND dipendente_id = ?')->execute([$da['id'], $dip]); sq_toccata((int)$da['id'], $u['username']); }
        $validi = array_column(sq_ruoli($az), 'codice'); $ruoli = isset($in['ruoli']) ? implode(',', array_intersect(array_map('strval', (array)$in['ruoli']), $validi)) : null;
        $ord = (int)db()->query("SELECT COALESCE(MAX(ordine), 0) + 1 FROM str_prog_membri WHERE squadra_id = $sid")->fetchColumn();
        db()->prepare('INSERT INTO str_prog_membri (squadra_id, dipendente_id, ruoli, ordine) VALUES (?, ?, ?, ?)' . ($ruoli === null ? ' ON DUPLICATE KEY UPDATE ordine = ordine' : ' ON DUPLICATE KEY UPDATE ruoli = VALUES(ruoli)'))->execute([$sid, $dip, $ruoli ?? '', $ord]);
        // un solo preposto per squadra: chi lo diventa lo toglie agli altri
        if ($ruoli !== null && in_array('preposto', explode(',', $ruoli), true)) foreach (db()->query("SELECT id, ruoli FROM str_prog_membri WHERE squadra_id = $sid AND dipendente_id <> $dip AND FIND_IN_SET('preposto', ruoli) > 0") as $o)
            db()->prepare('UPDATE str_prog_membri SET ruoli = ? WHERE id = ?')->execute([implode(',', array_diff(explode(',', $o['ruoli']), ['preposto'])), $o['id']]);
    }
    sq_toccata($sid, $u['username']); json_out(['ok' => true]);

case 'prog_risorsa':
    // aggiungi / togli un mezzo o un'attrezzatura, con chi lo guida
    $u = str_richiedi('str_programma', 'M'); $in = input(); $sid = (int)($in['squadraId'] ?? 0); $s = sq_squadra($u, $sid);
    $g = ($in['genere'] ?? '') === 'attrezzatura' ? 'attrezzatura' : 'mezzo'; $ref = (int)($in['refId'] ?? 0); della_azienda($g === 'mezzo' ? 'mezzi' : 'attrezzature', $ref, ucfirst($g));
    // v209: mezzo o attrezzatura impegnato nel calendario (revisione, verifica, manutenzione…) in quei giorni: non si mette nella squadra (se non c'è già)
    if (($in['azione'] ?? '') !== 'togli' && !db()->query("SELECT 1 FROM str_prog_risorse WHERE squadra_id = $sid AND genere = " . db()->quote($g) . " AND ref_id = $ref")->fetch() && ($imp = sq_impegno($s, ($g === 'mezzo' ? 'm' : 'a') . $ref)))
        errore(($g === 'mezzo' ? 'Il mezzo ' : "L'attrezzatura ") . db()->query('SELECT ' . ($g === 'mezzo' ? "COALESCE(NULLIF(targa, ''), codice)" : 'codice') . ' FROM ' . ($g === 'mezzo' ? 'mezzi' : 'attrezzature') . " WHERE id = $ref")->fetchColumn() . ' è ' . ($g === 'mezzo' ? 'impegnato' : 'impegnata') . " nel calendario ($imp): non si può mettere nella squadra.");
    if (($in['azione'] ?? '') === 'togli') db()->prepare('DELETE FROM str_prog_risorse WHERE squadra_id = ? AND genere = ? AND ref_id = ?')->execute([$sid, $g, $ref]);
    else {
        if (!empty($in['daSquadraId']) && (int)$in['daSquadraId'] !== $sid) { $da = sq_squadra($u, (int)$in['daSquadraId']); db()->prepare('DELETE FROM str_prog_risorse WHERE squadra_id = ? AND genere = ? AND ref_id = ?')->execute([$da['id'], $g, $ref]); sq_toccata((int)$da['id'], $u['username']); }
        $dip = array_key_exists('dipendenteId', $in) ? ((int)$in['dipendenteId'] ?: null) : false;
        if ($dip) str_dip_visibile($u, $dip);
        $ord = (int)db()->query("SELECT COALESCE(MAX(ordine), 0) + 1 FROM str_prog_risorse WHERE squadra_id = $sid")->fetchColumn();
        db()->prepare('INSERT INTO str_prog_risorse (squadra_id, genere, ref_id, dipendente_id, ordine) VALUES (?, ?, ?, ?, ?)' . ($dip === false ? ' ON DUPLICATE KEY UPDATE ordine = ordine' : ' ON DUPLICATE KEY UPDATE dipendente_id = VALUES(dipendente_id)'))
            ->execute([$sid, $g, $ref, $dip ?: null, $ord]);
        // la gru montata segue il mezzo (se non è impegnata nel calendario)
        if ($g === 'mezzo') foreach (db()->query("SELECT id FROM mezzi WHERE padre_id = $ref AND attivo = 1")->fetchAll(PDO::FETCH_COLUMN) as $gru) if (!sq_impegno($s, 'm' . $gru))
            db()->prepare("INSERT IGNORE INTO str_prog_risorse (squadra_id, genere, ref_id, dipendente_id, ordine) VALUES (?, 'mezzo', ?, ?, ?)")->execute([$sid, $gru, $dip ?: null, $ord]);
    }
    sq_toccata($sid, $u['username']); json_out(['ok' => true]);

case 'prog_valida':
    // validazione (o ritiro) delle squadre: il preposto le vede dallo smartphone
    $u = str_richiedi('str_programma', 'M'); $in = input(); $n = 0; $avvisiV = []; md_inizializza(AZ(), $u['username']);
    foreach (array_map('intval', (array)($in['ids'] ?? [])) as $sid) {
        $s = sq_squadra($u, $sid);
        if (!empty($in['annulla'])) { prog_scrivi($sid, ['stato' => 'bozza', 'validata_il' => null, 'validata_da' => '', 'presa_il' => null, 'presa_da' => null, 'prov_il' => null, 'prov_da' => '']);
            foreach (db()->query("SELECT h.id FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id WHERE t.codice = 'RM' AND h.squadra_id = $sid AND h.stato = 'confermato' AND NOT EXISTS (SELECT 1 FROM md_righe r JOIN md_righe f ON f.origine_riga_id = r.id JOIN md_teste x ON x.id = f.testa_id WHERE r.testa_id = h.id AND x.stato <> 'annullato')")->fetchAll(PDO::FETCH_COLUMN) as $rm) md_annulla((int)$rm, $u['username']);
            $n++; continue; }
        if (!(int)db()->query("SELECT COUNT(*) FROM str_prog_membri WHERE squadra_id = $sid AND FIND_IN_SET('preposto', ruoli) > 0")->fetchColumn()) errore("Squadra {$s['numero']}: indica il preposto prima di validare.");
        // v209: nessuno impegnato nel calendario in quei giorni
        foreach (db()->query("SELECT CONCAT('d', dipendente_id) k FROM str_prog_membri WHERE squadra_id = $sid UNION ALL SELECT CONCAT(IF(genere = 'mezzo', 'm', 'a'), ref_id) FROM str_prog_risorse WHERE squadra_id = $sid")->fetchAll(PDO::FETCH_COLUMN) as $k)
            if ($imp = sq_impegno($s, $k)) errore("Squadra {$s['numero']}: c'è chi è impegnato nel calendario ($imp). Toglilo dalla squadra prima di validare.");
        // committenti con richiesta SIV: prima la validazione provvisoria (poi si chiede il SIV), la definitiva solo con il numero SIV
        $siv = comm_cfg(sq_committente($sid))['sivRichiesto'];
        if ($siv && $s['stato'] === 'bozza') { prog_scrivi($sid, ['stato' => 'provvisoria', 'prov_il' => gmdate('Y-m-d H:i:s'), 'prov_da' => $u['username']]); $n++; continue; }
        if ($siv && $s['stato'] === 'provvisoria') {
            if (isset($in['siv'])) db()->prepare('UPDATE str_prog_squadre SET siv = ? WHERE id = ?')->execute([testo($in['siv'], 200, false, 'SIV'), $sid]);
            if (trim((string)db()->query("SELECT siv FROM v_str_prog_squadre WHERE id = $sid")->fetchColumn()) === '') errore("Squadra {$s['numero']}: scrivi il numero SIV ricevuto da Autostrade prima della validazione definitiva.");
            $s['stato'] = 'bozza'; }
        if ($s['stato'] === 'bozza') { prog_scrivi($sid, ['stato' => 'validata', 'validata_il' => gmdate('Y-m-d H:i:s'), 'validata_da' => $u['username']]); prog_versione($sid, 'validazione', $u['username']); $n++;
            if ($x = sq_rmag_genera($sid, $u['username'])) $avvisiV[] = $x; }
    }
    registra('prog_valida', ($in['annulla'] ?? 0 ? 'ritiro ' : '') . implode(',', (array)($in['ids'] ?? []))); json_out(['ok' => true, 'n' => $n, 'avvisi' => $avvisiV]);

case 'prog_siv_richiesta':
    // richiesta di apertura SIV ad Autostrade (email al committente) dopo la validazione provvisoria: senza «invia» restituisce l'anteprima
    $u = str_richiedi('str_programma', 'M'); $in = input(); $sid = (int)($in['squadraId'] ?? 0); $s = sq_squadra($u, $sid);
    $cid = sq_committente($sid); $cfg = comm_cfg($cid);
    if (!in_array($s['stato'], ['provvisoria', 'validata', 'presa'], true)) errore('La richiesta SIV si invia dopo la validazione provvisoria.');
    $S = sq_squadre_json(AZ(), $s['data'], 's.id = ?', [$sid], false)[0] ?? null; if (!$S) errore('Squadra non trovata.', 404);
    $g = $S['geo']; $pre = array_values(array_filter($S['membri'], fn($m) => in_array('preposto', $m['ruoli'], true)));
    $righe = [];
    foreach (GEO_PUNTI as $p => [$nome]) { $q = $g['punti'][$p] ?? null; if ($q && $q['km'] !== '') $righe[] = "  - $nome: km {$q['km']}" . ($q['coord'] !== '' ? " ({$q['coord']})" : ''); }
    $ogg = 'Richiesta apertura SIV – ' . nome_azienda(AZ()) . ' – ' . ($S['cantiere']['codice'] ?? '') . ' – ' . date('d/m/Y', strtotime($S['inizioData'] ?: $S['data'])) . ($g['autostrada'] ? ' – ' . $g['autostrada'] : '');
    $testo = "Buongiorno,\n\nchiediamo l'apertura del SIV per il cantiere indicato di seguito.\n\n"
        . 'Impresa: ' . nome_azienda(AZ()) . "\n"
        . 'Cantiere: ' . ($S['cantiere'] ? $S['cantiere']['codice'] . ' – ' . $S['cantiere']['descrizione'] . ($S['cantiere']['odl'] ? ' (ODL ' . $S['cantiere']['odl'] . ')' : '') : '') . "\n"
        . 'Data e ora di inizio: ' . date('d/m/Y', strtotime($S['inizioData'] ?: $S['data'])) . ($S['inizioOra'] ? ' ore ' . $S['inizioOra'] : '') . ($S['fineData'] || $S['fineOra'] ? ' · fine ' . ($S['fineData'] ? date('d/m/Y', strtotime($S['fineData'])) : '') . ($S['fineOra'] ? ' ore ' . $S['fineOra'] : '') : '') . ' · turno ' . (SQ_TURNI[$S['turno']] ?? $S['turno']) . ($S['orario'] ? ' (' . $S['orario'] . ')' : '') . "\n"
        . 'Strada/autostrada: ' . $g['autostrada'] . ($g['carreggiata'] ? ' · ' . sg_carr_nome(sg_dir_strada((int)$g['autostradaId']), $g['carreggiata']) : '') . ($g['corsia'] ? ' · corsia interessata: ' . mb_strtolower(SG_GRUPPI['chiuse'][1][$g['corsia']] ?? $g['corsia']) : '') . "\n"
        . ($righe ? "Posizione:\n" . implode("\n", $righe) . "\n" : '')
        . ($S['segnaletica'] ? 'Schemi segnaletici: ' . implode(', ', array_map(fn($x) => $x['codice'] . ' ' . $x['descrizione'], $S['segnaletica'])) . "\n" : '')
        . 'Lavori: ' . trim($S['descrizione']) . "\n"
        . ($pre ? 'Preposto: ' . $pre[0]['nome'] . "\n" : '')
        . "\nVi preghiamo di rispondere a questa email con il numero SIV.\n\nCordiali saluti\n" . ($u['nome'] ?? $u['username']) . "\n" . nome_azienda(AZ());
    $rispA = (string)db()->query('SELECT email FROM utenti WHERE id = ' . (int)$u['id'])->fetchColumn();
    if (empty($in['invia'])) json_out(['ok' => true, 'a' => $cfg['siv'], 'rispondiA' => $rispA, 'oggetto' => $ogg, 'testo' => $testo, 'giaInviata' => $s['siv_richiesta_il'] ?? null,
        'puoSalvare' => puo($u, 'str_anagrafiche', 'M'), 'committente' => (string)db()->query("SELECT ragione_sociale FROM clienti WHERE id = $cid")->fetchColumn()]);
    // destinatari scelti dall'utente (proposti quelli del committente)
    $dest = array_values(array_filter(array_map('trim', preg_split('/[,;\s]+/', (string)($in['a'] ?? $cfg['siv'])))));
    if (!$dest) errore('Indica l\'email a cui mandare la richiesta SIV.');
    foreach ($dest as $e) if (!filter_var($e, FILTER_VALIDATE_EMAIL)) errore("Email non valida: $e");
    $cfg['siv'] = implode(', ', $dest);
    if (!empty($in['salva']) && puo($u, 'str_anagrafiche', 'M') && $cid)   // da usare anche le prossime volte per questo committente
        db()->prepare('INSERT INTO str_committenti_cfg (cliente_id, siv_richiesto, siv_email, aggiornato, aggiornato_da) VALUES (?, 1, ?, UTC_TIMESTAMP(), ?) ON DUPLICATE KEY UPDATE siv_richiesto = 1, siv_email = VALUES(siv_email), aggiornato = VALUES(aggiornato), aggiornato_da = VALUES(aggiornato_da)')
            ->execute([$cid, mb_substr($cfg['siv'], 0, 300), $u['username']]);
    $ogg = testo($in['oggetto'] ?? $ogg, 300, true, 'Oggetto'); $testo = testo($in['testo'] ?? $testo, 20000, true, 'Testo');
    try { invia_email($cfg['siv'], $ogg, $testo, [], $rispA); } catch (Throwable $e) { errore('Email non inviata: ' . $e->getMessage()); }
    db()->prepare('UPDATE str_prog_squadre SET siv_richiesta_il = UTC_TIMESTAMP(), siv_richiesta_da = ? WHERE id = ?')->execute([$u['username'], $sid]);
    sg_log(AZ(), $sid, null, $u['username'], 'siv', 'A: ' . $cfg['siv'], $sid);
    registra('prog_siv_richiesta', "squadra $sid → {$cfg['siv']}"); json_out(['ok' => true]);

case 'prog_siv_salva':
    $u = str_richiedi('str_programma', 'M'); $in = input(); $sid = (int)($in['squadraId'] ?? 0); sq_squadra($u, $sid);
    db()->prepare('UPDATE str_prog_squadre SET siv = ? WHERE id = ?')->execute([testo($in['siv'] ?? '', 200, false, 'SIV'), $sid]);
    registra('prog_siv_salva', "squadra $sid"); json_out(['ok' => true]);

case 'prog_copia':
    // copia le squadre di un giorno su un altro (in bozza): cantiere, lavori, persone, ruoli, mezzi
    $u = str_richiedi('str_programma', 'M'); $in = input(); $az = AZ();
    $da = data_iso($in['da'] ?? '', 'giorno da copiare'); $a = data_iso($in['a'] ?? '', 'giorno'); if (!$da || !$a || $da === $a) errore('Indica i due giorni.');
    [$w, $p] = sq_prog_filtro($u); $st = db()->prepare("SELECT s.* FROM v_str_prog_squadre s WHERE s.azienda_id = ? AND s.data = ? AND $w ORDER BY s.numero"); $st->execute(array_merge([$az, $da], $p));
    $num = (int)db()->query("SELECT COALESCE(MAX(numero), 0) FROM v_str_prog_squadre WHERE azienda_id = $az AND data = " . db()->quote($a))->fetchColumn(); $n = 0; $saltati = 0;
    $pdo = db(); $pdo->beginTransaction();
    foreach ($st->fetchAll() as $s) {
        $nid = prog_crea(['azienda_id' => $az, 'data' => $a, 'numero' => ++$num, 'area_id' => $s['area_id'], 'cantiere_id' => $s['cantiere_id'], 'descrizione' => $s['descrizione'], 'turno' => $s['turno'], 'orario' => $s['orario'],
            'note' => $s['note'], 'stato' => 'bozza'], $u['username']);
        $pdo->exec("INSERT INTO str_prog_membri (squadra_id, dipendente_id, ruoli, ordine) SELECT $nid, m.dipendente_id, m.ruoli, m.ordine FROM str_prog_membri m JOIN v_dipendenti_strade d ON d.id = m.dipendente_id WHERE m.squadra_id = {$s['id']} AND d.stato = 'in_forza'");
        $pdo->exec("INSERT INTO str_prog_risorse (squadra_id, genere, ref_id, dipendente_id, ordine) SELECT $nid, genere, ref_id, dipendente_id, ordine FROM str_prog_risorse WHERE squadra_id = {$s['id']}");
        // v209: chi è impegnato nel calendario il nuovo giorno non si copia
        $IMPc = sq_impegni($az, $a, $a)[$a] ?? [];
        foreach ($pdo->query("SELECT dipendente_id FROM str_prog_membri WHERE squadra_id = $nid")->fetchAll(PDO::FETCH_COLUMN) as $dd) if (!empty($IMPc['d' . $dd])) { $pdo->exec("DELETE FROM str_prog_membri WHERE squadra_id = $nid AND dipendente_id = $dd"); $pdo->exec("UPDATE str_prog_risorse SET dipendente_id = NULL WHERE squadra_id = $nid AND dipendente_id = $dd"); $saltati++; }
        foreach ($pdo->query("SELECT genere, ref_id FROM str_prog_risorse WHERE squadra_id = $nid")->fetchAll() as $rr) if (!empty($IMPc[($rr['genere'] === 'mezzo' ? 'm' : 'a') . $rr['ref_id']])) { $pdo->prepare('DELETE FROM str_prog_risorse WHERE squadra_id = ? AND genere = ? AND ref_id = ?')->execute([$nid, $rr['genere'], $rr['ref_id']]); $saltati++; }
        $pdo->exec("INSERT INTO str_prog_materiali (squadra_id, articolo_id, descrizione, um, quantita, note, ordine) SELECT $nid, articolo_id, descrizione, um, quantita, note, ordine FROM str_prog_materiali WHERE squadra_id = {$s['id']}");
        $pdo->prepare('UPDATE str_prog_squadre n JOIN v_str_prog_squadre o ON o.id = ? SET n.inizio_data = ' . $pdo->quote($a) . ', n.inizio_ora = o.inizio_ora, n.fine_ora = o.fine_ora, n.fine_data = IF(o.fine_data IS NULL, NULL, DATE_ADD(' . $pdo->quote($a) . ', INTERVAL DATEDIFF(o.fine_data, COALESCE(o.inizio_data, o.data)) DAY)), n.autostrada_id = o.autostrada_id, n.carreggiata = o.carreggiata, n.pkm_da = o.pkm_da, n.pkm_a = o.pkm_a,
            n.latitudine = o.latitudine, n.longitudine = o.longitudine, n.verifica = o.verifica, n.verifica_il = o.verifica_il WHERE n.id = ?')->execute([$s['id'], $nid]);
        $pdo->exec("INSERT INTO str_prog_segn (squadra_id, riga_id, ordine, scelto_da, scelto_il) SELECT $nid, riga_id, ordine, scelto_da, scelto_il FROM str_prog_segn WHERE squadra_id = {$s['id']}");
        $n++;
    }
    $pdo->commit(); registra('prog_copia', "$da → $a: $n squadre"); json_out(['ok' => true, 'n' => $n, 'saltati' => $saltati]);

case 'prog_ruoli_salva':
    $u = str_richiedi('str_programma', 'M'); if (!puo($u, 'str_personale', 'M') && $u['ruolo'] !== 'admin' && !puo($u, 'str_controlroom', 'M')) errore('Solo l\'ufficio personale o l\'amministratore cambia i ruoli.', 403);
    $R = [];
    foreach ((array)(input()['ruoli'] ?? []) as $r) {
        $nome = testo($r['nome'] ?? '', 60, true, 'Nome del ruolo'); $cod = $r['codice'] ?? '' ?: preg_replace('/[^a-z0-9_]/', '_', mb_strtolower($nome));
        $R[] = ['codice' => mb_substr($cod, 0, 30), 'nome' => $nome, 'tipi' => array_values(array_map('strval', (array)($r['tipi'] ?? []))), 'richiesto' => empty($r['richiesto']) ? 0 : 1, 'unico' => $cod === 'preposto' ? 1 : (empty($r['unico']) ? 0 : 1)];
    }
    if (!in_array('preposto', array_column($R, 'codice'), true)) errore('Il ruolo «preposto» serve: è il caposquadra che prende in carico la programmazione.');
    db()->prepare('INSERT INTO impostazioni (chiave, valore) VALUES (?, ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)')->execute(['str_prog_ruoli_' . AZ(), json_encode($R, JSON_UNESCAPED_UNICODE)]);
    registra('prog_ruoli', count($R) . ' ruoli'); json_out(['ok' => true, 'ruoli' => sq_ruoli(AZ())]);

case 'prog_stampa':
    // programma lavori del giorno stampabile (come il foglio «programma lavori»)
    $u = str_richiedi('str_programma'); $az = AZ(); $data = data_iso($_GET['data'] ?? '', 'data') ?: pr_oggi();
    [$w, $p] = sq_prog_filtro($u); $S = sq_squadre_json($az, $data, $w, $p, false); $h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    $ruoliN = []; foreach (sq_ruoli($az) as $r) $ruoliN[$r['codice']] = $r['nome'];
    $gg = ['domenica', 'lunedì', 'martedì', 'mercoledì', 'giovedì', 'venerdì', 'sabato'][(int)date('w', strtotime($data))];
    $o = '';
    foreach ($S as $s) {
        $col = $s['turno'] === 'notturno' ? '#9fc2e7' : ($s['turno'] === 'diurno_notturno' ? '#c9b8e8' : '#ffd77a');
        $mem = ''; foreach ($s['membri'] as $m) { $pp = in_array('preposto', $m['ruoli'], true);
            $altri = array_map(fn($r) => $ruoliN[$r] ?? $r, array_diff($m['ruoli'], ['preposto']));
            $mm = array_values(array_filter($s['risorse'], fn($r) => $r['dipendenteId'] === $m['dipendenteId']));
            $mem .= '<tr><td class="n">' . $h($m['matricola']) . '</td><td' . ($pp ? ' class="pp"' : '') . '>' . $h($m['nome']) . ($pp ? ' <b>(P)</b>' : '') . ($altri ? ' <small>' . $h(implode(', ', $altri)) . '</small>' : '') . '</td><td>' . $h(implode(', ', array_map(fn($r) => trim($r['tipo'] ?: $r['descrizione']), $mm))) . '</td><td>' . $h(implode(', ', array_map(fn($r) => $r['targa'], $mm))) . '</td></tr>'; }
        foreach (array_filter($s['risorse'], fn($r) => !$r['dipendenteId']) as $r) $mem .= '<tr><td></td><td class="note">—</td><td>' . $h(trim($r['tipo'] ?: $r['descrizione'])) . '</td><td>' . $h($r['targa']) . '</td></tr>';
        $extra = trim(($s['inizioOra'] ? 'Inizio ' . ($s['inizioData'] && $s['inizioData'] !== $s['data'] ? date('d/m', strtotime($s['inizioData'])) . ' ' : '') . 'ore ' . $s['inizioOra'] : '')
            . ($s['fineOra'] || $s['fineData'] ? ' · Fine ' . ($s['fineData'] && $s['fineData'] !== ($s['inizioData'] ?: $s['data']) ? date('d/m', strtotime($s['fineData'])) . ' ' : '') . ($s['fineOra'] ? 'ore ' . $s['fineOra'] : '') : '') . ($s['geo']['autostradaId'] ? ' · ' . sg_geo_testo($s['geo']) : '')
            . ($s['segnaletica'] ? ' · Schemi: ' . implode(', ', array_column($s['segnaletica'], 'codice')) : '') . ($s['siv'] !== '' ? ' · SIV ' . $s['siv'] : ($s['stato'] === 'provvisoria' ? ' · SIV da ricevere (validazione provvisoria)' : '')), ' ·');
        $o .= '<table class="sq"><tr><th class="num" rowspan="2">' . $s['numero'] . '</th><th class="k">' . $h($s['cantiere'] ? $s['cantiere']['codice'] . ($s['cantiere']['odl'] ? ' · ' . $s['cantiere']['odl'] : '') : '') . '<br><span>' . $h($s['cantiere']['descrizione'] ?? '') . '</span>' . ($extra ? '<br><span class="ex">' . $h($extra) . '</span>' : '') . '</th>'
            . '<td class="lav" rowspan="2" style="background:' . $col . '33">' . nl2br($h($s['descrizione'])) . '</td><td class="tur" rowspan="2" style="background:' . $col . '">' . $h(SQ_TURNI[$s['turno']] ?? '') . '<br>' . $h($s['orario']) . '</td></tr>'
            . '<tr><td class="mem"><table>' . $mem . '</table></td></tr></table>';
        $P = $s['pos'] ?? []; $P['note'] = array_values(array_filter($P['note'] ?? [], fn($n) => $n['scelta'])); $tp = geo_punti_html($s['geo']) . geo_barriere_html($P['tratto']['barriere'] ?? []);
        if ($tp !== '' || !empty($P['note'])) {
            $o = substr($o, 0, -8) . '<tr><td colspan="4" class="pos"><b>Posizionamento della segnaletica</b>' . ($s['geo']['corsia'] ? ' · corsia interessata: ' . $h(SG_GRUPPI['chiuse'][1][$s['geo']['corsia']] ?? $s['geo']['corsia']) : '') . $tp
                . implode('', array_map(fn($n) => '<br><span class="tg">' . ($n['tipo'] === 'sicurezza' ? 'SICUREZZA' : 'POSIZIONAMENTO') . '</span> ' . ($n['km'] !== '' ? '<b>km ' . $h($n['km']) . '</b> ' : '') . ($n['critico'] ? '<span class="cr">' . $h($n['testo']) . '</span>' : $h($n['testo'])), $P['note'])) . '</td></tr></table>';
        }
    }
    header('Content-Type: text/html; charset=utf-8'); header('X-Content-Type-Options: nosniff');
    echo '<!DOCTYPE html><html lang="it"><head><meta charset="utf-8"><title>Programma lavori ' . $h(date('d/m/Y', strtotime($data))) . '</title><style>body{font:11px/1.3 Arial,sans-serif;margin:14px}h1{font-size:15px;margin:0}.t{display:flex;justify-content:space-between;align-items:end;border-bottom:3px solid #f2c300;padding-bottom:4px;margin-bottom:6px}
      .y{background:#fff59d;padding:2px 4px;font-size:10px}table.sq{width:100%;border-collapse:collapse;margin-bottom:8px;page-break-inside:avoid}table.sq>tbody>tr>*{border:1px solid #999;vertical-align:top;padding:3px}th.num{width:22px;background:#ddd;font-size:13px}th.k{text-align:left;width:46%;background:#eee}th.k span{font-weight:400}.lav{text-align:center;vertical-align:middle!important;font-weight:600}.tur{width:70px;text-align:center;vertical-align:middle!important;font-weight:700;font-size:9px}
      .mem table{width:100%;border-collapse:collapse}.mem td{border-bottom:1px solid #eee;padding:1px 3px}.mem td.n{width:34px;color:#555}.ex{font-weight:700;color:#7a4b00}.pp{background:#fff59d}small{color:#555}td.pos{background:#f3f8ff;font-size:10px}table.punti{border-collapse:collapse;margin:3px 0}table.punti td{border:0;border-bottom:1px solid #dde;padding:1px 6px;vertical-align:middle}.tg{font-size:8px;border:1px solid #889;border-radius:3px;padding:0 3px;color:#445}.cr{color:#b00020;font-weight:700}.note{color:#888}@media print{button{display:none}}</style></head><body><button onclick="print()">Stampa</button>'
        . '<div class="t"><div><h1>' . $h(nome_azienda($az)) . ' · PROGRAMMA LAVORI</h1><span class="y">IN GIALLO IL PREPOSTO (P) — il preposto è responsabile della qualità dei lavori e della sicurezza per la sua squadra</span></div><div style="text-align:right"><b>' . $h($gg . ' ' . date('d/m/Y', strtotime($data))) . '</b><br>settimana ' . (int)date('W', strtotime($data)) . '</div></div>'
        . ($o ?: '<p>Nessuna squadra programmata.</p>') . '</body></html>';
    exit;

/* ---------- smartphone: la mia programmazione (preposto e squadra) ---------- */
case 'prog_mia':
    $u = str_richiedi(); $io = sq_mio_dip($u); if (!$io) json_out(['squadre' => [], 'collegato' => false]);
    $data = data_iso($_GET['data'] ?? '', 'data') ?: pr_oggi();
    $S = sq_squadre_json(AZ(), $data, "s.stato IN ('validata', 'presa') AND s.id IN (SELECT squadra_id FROM str_prog_membri WHERE dipendente_id = ?)", [(int)$io['id']], true);
    foreach ($S as &$s) {
        $s['sonoPreposto'] = (bool)array_filter($s['membri'], fn($m) => $m['dipendenteId'] === (int)$io['id'] && in_array('preposto', $m['ruoli'], true));
        if ($s['sonoPreposto']) $s['documenti'] = sq_documenti_squadra($s['id'], $data);
        $s['allegati'] = array_map(fn($a) => ['id' => (int)$a['id'], 'nome' => $a['nome']], db()->query("SELECT id, nome FROM allegati WHERE tipo = 'str_prog' AND ref_id = {$s['id']} ORDER BY id")->fetchAll());
        $s['daAprire'] = sg_da_aprire($s['id'], $u['username']); $s['geoTesto'] = sg_geo_testo($s['geo']);
        $st = db()->prepare('SELECT id, anno, numero FROM v_str_prestazioni WHERE azienda_id = ? AND data = ? AND cantiere_id = ? AND caposquadra_id = ? ORDER BY id DESC LIMIT 1'); $st->execute([AZ(), $data, $s['cantiereId'], (int)$io['id']]);
        $s['prestazione'] = ($p = $st->fetch()) ? ['id' => (int)$p['id'], 'numero' => $p['anno'] . '/' . $p['numero']] : null;
    } unset($s);
    json_out(['collegato' => true, 'io' => (int)$io['id'], 'data' => $data, 'squadre' => $S, 'mezzi' => array_map(fn($m) => ['id' => (int)$m['id'], 'nome' => $m['codice'] . ' · ' . $m['descrizione'], 'targa' => $m['targa']],
        db()->query('SELECT id, codice, descrizione, targa FROM mezzi WHERE azienda_id = ' . AZ() . " AND attivo = 1 AND padre_id IS NULL AND CHAR_LENGTH(targa) > 2 ORDER BY targa")->fetchAll())]);

case 'prog_presa':
    $u = str_richiedi(); $io = sq_mio_dip($u); if (!$io) errore('Il tuo utente non è collegato a un dipendente.');
    $sid = (int)(input()['id'] ?? 0); $s = db()->query("SELECT * FROM v_str_prog_squadre WHERE id = $sid AND azienda_id = " . AZ())->fetch(); if (!$s) errore('Squadra non trovata.', 404);
    if (!db()->query("SELECT 1 FROM str_prog_membri WHERE squadra_id = $sid AND dipendente_id = {$io['id']} AND FIND_IN_SET('preposto', ruoli) > 0")->fetchColumn()) errore('Solo il preposto della squadra prende in carico la programmazione.', 403);
    if (!in_array($s['stato'], ['validata', 'presa'], true)) errore('La programmazione non è ancora validata.');
    $manca = array_values(array_filter(sg_da_aprire($sid, $u['username']), fn($x) => !$x['aperto']));
    if ($manca) { sg_log(AZ(), $sid, (int)$io['id'], $u['username'], 'rifiuto', 'Da aprire: ' . implode(', ', array_column($manca, 'nome')), null);
        errore('Prima di prendere in carico apri ' . (count($manca) === 1 ? 'il documento' : 'tutti i documenti') . ' della squadra: ' . implode(', ', array_column($manca, 'nome')) . '.'); }
    prog_scrivi($sid, ['stato' => 'presa', 'presa_il' => gmdate('Y-m-d H:i:s'), 'presa_da' => $io['id']]); prog_versione($sid, 'presa', $u['username'], (int)$io['id']);
    sg_log(AZ(), $sid, (int)$io['id'], $u['username'], 'presa', 'Squadra ' . $s['numero'] . ' del ' . date('d/m/Y', strtotime($s['data'])), $sid);
    registra('prog_presa', "squadra $sid"); json_out(['ok' => true]);

/* ================= cantierizzazioni: autostrade, progressive, schemi segnaletici, verifica della testata ================= */
case 'aut_elenco':
    str_richiedi(); $VV = sg_vettori(); $SC = []; if (tabella_esiste('str_strade_committenti')) foreach (db()->query('SELECT strada_id, cliente_id FROM str_strade_committenti') as $x) $SC[(int)$x['strada_id']][] = (int)$x['cliente_id'];
    $CC = []; if (tabella_esiste('str_committenti_cfg')) foreach (db()->query('SELECT g.* FROM str_committenti_cfg g JOIN clienti c ON c.id = g.cliente_id WHERE c.azienda_id = ' . AZ()) as $x) $CC[(int)$x['cliente_id']] = ['age' => (int)$x['portale_age'], 'siv' => $x['siv_email'] !== '' || !empty($x['siv_richiesto']) ? ($x['siv_email'] ?: 'da indicare') : ''];
    json_out(['autostrade' => array_map(fn($a) => ['id' => (int)$a['id'], 'codice' => $a['codice'], 'nome' => $a['nome'], 'gestore' => $a['gestore'], 'kmInizio' => $a['km_inizio'] === null ? null : (float)$a['km_inizio'],
        'kmFine' => $a['km_fine'] === null ? null : (float)$a['km_fine'], 'dir' => $a['dir_crescente'] ?? '', 'versi' => sg_versi_calcola((string)($a['dir_crescente'] ?? ''), $VV[(int)$a['id']] ?? null), 'osmId' => $a['osm_id'] === null ? null : (int)$a['osm_id'], 'cippi' => (int)$a['cippi_n'], 'cippiIl' => $a['cippi_il'], 'cippiEsito' => $a['cippi_esito'], 'attivo' => (int)$a['attivo'], 'committenti' => $SC[(int)$a['id']] ?? []],
        db()->query('SELECT * FROM str_autostrade ORDER BY attivo DESC, CAST(SUBSTRING(codice, 2) AS UNSIGNED), codice')->fetchAll()), 'carreggiate' => SG_CARREGGIATE, 'committentiCfg' => (object)$CC, 'ageAttivo' => age_attivo(),
        'committentiElenco' => array_map(fn($c) => ['id' => (int)$c['id'], 'nome' => $c['ragione_sociale']], db()->query('SELECT c.id, c.ragione_sociale FROM clienti c WHERE c.azienda_id = ' . AZ() . ' AND c.attivo = 1 AND ' . cli_div_sql('c', 'strade') . ' ORDER BY c.ragione_sociale')->fetchAll()), 'corsieChiuse' => SG_GRUPPI['chiuse'][1], 'puntiNomi' => array_map(fn($x) => $x[0], GEO_PUNTI),
        'modifica' => puo(utente_corrente(), 'str_segnaletica', 'M'), 'parametri' => sg_parametri(AZ()), 'parametriBase' => SG_PARAMETRI,
        'parametriDef' => array_map(fn($d) => ['nome' => $d[0], 'min' => $d[1], 'max' => $d[2]], SG_PARAMETRI_DEF)]);

case 'sg_parametri_salva':
    $u = str_richiedi('str_segnaletica', 'M'); $in = (array)(input()['parametri'] ?? []); $o = [];
    foreach (SG_PARAMETRI_DEF as $k => [$n, $min, $max]) { $v = $in[$k] ?? null; if ($v === null || $v === '') { $o[$k] = SG_PARAMETRI[$k]; continue; }
        if (!is_numeric($v) || (int)$v < $min || (int)$v > $max) errore("$n: indica un valore tra $min e $max."); $o[$k] = (int)$v; }
    db()->prepare('INSERT INTO impostazioni (chiave, valore) VALUES (?, ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)')->execute(['sg_parametri_' . AZ(), json_encode($o)]);
    registra('segn_parametri', json_encode($o)); json_out(['ok' => true, 'parametri' => sg_parametri(AZ())]);

case 'aut_salva':
    $u = str_richiedi('str_segnaletica', 'M'); $in = input(); $id = (int)($in['id'] ?? 0);
    $c = ['codice' => strtoupper(preg_replace('/\s+/', '', testo($in['codice'] ?? '', 12, true, 'Codice'))), 'nome' => testo($in['nome'] ?? '', 200, false, 'Nome'), 'gestore' => testo($in['gestore'] ?? '', 150, false, 'Gestore'),
        'km_inizio' => numero_o_null($in['kmInizio'] ?? null, 'Km di inizio', 9999), 'km_fine' => numero_o_null($in['kmFine'] ?? null, 'Km di fine', 9999), 'attivo' => empty($in['attivo']) ? 0 : 1];
    if (isset($in['dir'])) $c['dir_crescente'] = isset(SG_DIR[$in['dir']]) ? $in['dir'] : '';
    $c['codice'] = preg_replace('/DIR$/', 'dir', $c['codice']);
    $st = db()->prepare('SELECT id FROM str_autostrade WHERE codice = ? AND id <> ?'); $st->execute([$c['codice'], $id]); if ($st->fetch()) errore('Esiste già un\'autostrada con questo codice.');
    if ($id) db()->prepare('UPDATE str_autostrade SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($c))) . ', aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute(array_merge(array_values($c), [$u['username'], $id]));
    else { db()->prepare('INSERT INTO str_autostrade (' . implode(', ', array_keys($c)) . ', aggiornato, aggiornato_da) VALUES (' . implode(', ', array_fill(0, count($c), '?')) . ', UTC_TIMESTAMP(), ?)')->execute(array_merge(array_values($c), [$u['username']])); $id = (int)db()->lastInsertId(); }
    if (isset($in['committenti']) && tabella_esiste('str_strade_committenti')) {   // committenti dell'azienda corrente collegati alla strada (quelli delle altre aziende restano)
        db()->prepare('DELETE sc FROM str_strade_committenti sc JOIN clienti c ON c.id = sc.cliente_id WHERE sc.strada_id = ? AND c.azienda_id = ?')->execute([$id, AZ()]);
        $ins = db()->prepare('INSERT IGNORE INTO str_strade_committenti (strada_id, cliente_id) SELECT ?, id FROM clienti WHERE id = ? AND azienda_id = ?');
        foreach (array_map('intval', (array)$in['committenti']) as $cl) $ins->execute([$id, $cl, AZ()]); }
    registra('autostrada_salva', $c['codice']); json_out(['ok' => true, 'id' => $id]);

case 'aut_aggiorna':
    $u = str_richiedi('str_segnaletica', 'M'); @set_time_limit(200);
    $in = input(); if (!isset($in['elementi'])) json_out(['ok' => true, 'fase' => 'dati', 'query' => SG_Q_AUTOSTRADE]);
    json_out(['ok' => true] + sg_autostrade_aggiorna($u['username'], (array)$in['elementi']));

case 'aut_cippi':
    $u = str_richiedi('str_segnaletica', 'M'); @set_time_limit(320);
    $in = input(); $id = (int)($in['id'] ?? 0); if (!isset($in['elementi'])) json_out(['ok' => true, 'fase' => 'dati', 'query' => sg_cippi_query($id)]);
    json_out(['ok' => true] + sg_cippi_scarica($id, $u['username'], (array)$in['elementi']));

case 'sg_pkm':
    // coordinate di una progressiva (per cantiere, programma e prestazione)
    str_richiedi(); $aid = (int)($_GET['aut'] ?? 0); $km = sg_pkm($_GET['km'] ?? '', 'Progressiva'); if (!$aid || $km === null) errore('Indica autostrada e progressiva.');
    if (age_attivo() && (empty($_GET['comm']) || comm_cfg((int)$_GET['comm'])['age'])) {   // committente con il portale Autostrade: dati ufficiali per carreggiata; gli altri: punti noti (OpenStreetMap)
        $cod = (string)db()->query('SELECT codice FROM str_autostrade WHERE id = ' . $aid)->fetchColumn();
        try { $g = age_km_coord($cod, (float)$km, sg_verso($aid, (string)($_GET['carr'] ?? '')));
            if ($g) json_out(['ok' => true, 'lat' => $g['lat'], 'lon' => $g['lon'], 'precisione' => 'dal portale Autostrade' . ($g['carreggiata'] ? ', carreggiata ' . $g['carreggiata'] : ', asse'), 'fonte' => 'autostrade']); }
        catch (Throwable $e) { error_log('age_km_coord: ' . $e->getMessage()); }
    }
    $P = sg_ancore($aid); if (count($P) < 2) errore('Per questa autostrada non ci sono ancora punti noti (cippi chilometrici di OpenStreetMap o inizi di cantieri con progressiva e coordinate): indica le coordinate a mano o dalla mappa.');
    $c = sg_coord($P, $km); if (!$c) errore('Non ci sono punti noti vicino a ' . sg_pkm_testo($km) . ': indica le coordinate a mano o dalla mappa (diventano un punto noto per le prossime volte).');
    json_out(['ok' => true, 'lat' => round($c['lat'], 7), 'lon' => round($c['lon'], 7), 'precisione' => $c['precisione']]);

case 'sg_dati':
    // documenti degli schemi segnaletici (per cliente) e campi di raggruppamento
    $u = str_richiedi(); if (!puo($u, 'str_segnaletica') && !puo($u, 'str_programma')) errore('Non hai accesso.', 403); $az = AZ();
    $D = db()->query("SELECT d.*, c.ragione_sociale cliente, (SELECT COUNT(*) FROM str_segn_righe r WHERE r.doc_id = d.id) nr, (SELECT COUNT(*) FROM allegati a WHERE a.tipo = 'str_segn' AND a.ref_id = d.id) na
        FROM str_segn_doc d LEFT JOIN clienti c ON c.id = d.cliente_id WHERE d.azienda_id = $az ORDER BY d.attivo DESC, c.ragione_sociale, d.titolo")->fetchAll();
    $cli = db()->query("SELECT DISTINCT c.id, c.ragione_sociale FROM clienti c WHERE c.attivo = 1 AND (c.azienda_id = $az OR c.azienda_id IS NULL) AND (" . cli_div_sql('c', 'strade') . " OR c.id IN (SELECT committente_id FROM v_cantieri_strade WHERE azienda_id = $az)) ORDER BY c.ragione_sociale")->fetchAll();
    json_out(['documenti' => array_map(fn($d) => ['id' => (int)$d['id'], 'clienteId' => (int)($d['cliente_id'] ?? 0), 'cliente' => $d['cliente'] ?? '', 'titolo' => $d['titolo'], 'codice' => $d['codice'], 'revisione' => $d['revisione'],
        'dataDoc' => $d['data_doc'] ?? '', 'note' => $d['note'] ?? '', 'attivo' => (int)$d['attivo'], 'nRighe' => (int)$d['nr'], 'nAllegati' => (int)$d['na']], $D),
        'clienti' => array_map(fn($c) => ['id' => (int)$c['id'], 'nome' => $c['ragione_sociale']], $cli), 'gruppi' => SG_GRUPPI, 'modifica' => puo($u, 'str_segnaletica', 'M')]);

case 'sg_doc':
    $u = str_richiedi(); if (!puo($u, 'str_segnaletica') && !puo($u, 'str_programma')) errore('Non hai accesso.', 403);
    $id = (int)($_GET['id'] ?? 0); $d = db()->query("SELECT * FROM str_segn_doc WHERE id = $id AND azienda_id = " . AZ())->fetch(); if (!$d) errore('Documento non trovato.', 404);
    $R = db()->query("SELECT * FROM str_segn_righe WHERE doc_id = $id ORDER BY ordine, id")->fetchAll(); $img = sg_immagini(array_column($R, 'id'));
    json_out(['documento' => ['id' => $id, 'clienteId' => (int)($d['cliente_id'] ?? 0), 'titolo' => $d['titolo'], 'codice' => $d['codice'], 'revisione' => $d['revisione'], 'dataDoc' => $d['data_doc'] ?? '', 'note' => $d['note'] ?? '', 'attivo' => (int)$d['attivo']],
        'righe' => array_map(fn($r) => sg_riga_json($r, $img), $R)]);

case 'sg_righe':
    // schemi di tutti i documenti attivi (per la scelta nella programmazione): filtri e anteprima nel programma
    $u = str_richiedi(); if (!puo($u, 'str_segnaletica') && !puo($u, 'str_programma')) errore('Non hai accesso.', 403); $az = AZ();
    $R = db()->query("SELECT r.*, d.titolo, d.cliente_id FROM str_segn_righe r JOIN str_segn_doc d ON d.id = r.doc_id WHERE d.azienda_id = $az AND d.attivo = 1 AND r.attivo = 1 ORDER BY d.titolo, r.ordine, r.id")->fetchAll();
    $img = sg_immagini(array_column($R, 'id'));
    json_out(['righe' => array_map(fn($r) => sg_riga_json($r, $img) + ['documento' => $r['titolo'], 'clienteId' => (int)($r['cliente_id'] ?? 0)], $R), 'gruppi' => SG_GRUPPI]);

case 'sg_doc_salva':
    $u = str_richiedi('str_segnaletica', 'M'); $in = input(); $id = (int)($in['id'] ?? 0); $az = AZ();
    $cli = (int)($in['clienteId'] ?? 0) ?: null; if ($cli && !db()->query("SELECT 1 FROM clienti WHERE id = $cli")->fetchColumn()) errore('Cliente non valido.');
    $c = ['cliente_id' => $cli, 'titolo' => testo($in['titolo'] ?? '', 200, true, 'Titolo'), 'codice' => testo($in['codice'] ?? '', 80, false, 'Codice'), 'revisione' => testo($in['revisione'] ?? '', 40, false, 'Revisione'),
        'data_doc' => data_iso($in['dataDoc'] ?? '', 'data del documento') ?: null, 'note' => testo($in['note'] ?? '', 4000, false, 'Note'), 'attivo' => empty($in['attivo']) ? 0 : 1];
    if ($id) { della_azienda('str_segn_doc', $id, 'Documento'); db()->prepare('UPDATE str_segn_doc SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($c))) . ', aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute(array_merge(array_values($c), [$u['username'], $id])); }
    else { db()->prepare('INSERT INTO str_segn_doc (azienda_id, ' . implode(', ', array_keys($c)) . ', creato, creato_da) VALUES (?' . str_repeat(', ?', count($c)) . ', UTC_TIMESTAMP(), ?)')->execute(array_merge([$az], array_values($c), [$u['username']])); $id = (int)db()->lastInsertId(); }
    registra('segn_doc_salva', "$id {$c['titolo']}"); json_out(['ok' => true, 'id' => $id]);

case 'sg_doc_elimina':
    $u = str_richiedi('str_segnaletica', 'M'); $id = (int)(input()['id'] ?? 0); della_azienda('str_segn_doc', $id, 'Documento');
    $n = (int)db()->query("SELECT COUNT(*) FROM str_prog_segn p JOIN str_segn_righe r ON r.id = p.riga_id WHERE r.doc_id = $id")->fetchColumn();
    if ($n) errore("Gli schemi di questo documento sono usati in $n programmazioni: disattiva il documento invece di eliminarlo.");
    foreach (db()->query("SELECT id FROM str_segn_righe WHERE doc_id = $id")->fetchAll(PDO::FETCH_COLUMN) as $rid) elimina_allegati('str_segn_img', (int)$rid);
    elimina_allegati('str_segn', $id); db()->prepare('DELETE FROM str_segn_doc WHERE id = ?')->execute([$id]); registra('segn_doc_elimina', (string)$id); json_out(['ok' => true]);

case 'sg_riga_salva':
    $u = str_richiedi('str_segnaletica', 'M'); $in = input(); $did = (int)($in['docId'] ?? 0); della_azienda('str_segn_doc', $did, 'Documento'); $id = (int)($in['id'] ?? 0);
    $c = sg_righe_input($in); $c['ordine'] = (int)($in['ordine'] ?? 0);
    $st = db()->prepare('SELECT id FROM str_segn_righe WHERE doc_id = ? AND codice = ? AND id <> ?'); $st->execute([$did, $c['codice'], $id]); if ($st->fetch()) errore('Nel documento c\'è già uno schema con il codice ' . $c['codice'] . '.');
    if ($id) { $x = db()->query("SELECT doc_id FROM str_segn_righe WHERE id = $id")->fetchColumn(); if ((int)$x !== $did) errore('Riga non trovata.', 404);
        db()->prepare('UPDATE str_segn_righe SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($c))) . ' WHERE id = ?')->execute(array_merge(array_values($c), [$id])); }
    else { if (!$c['ordine']) $c['ordine'] = (int)db()->query("SELECT COALESCE(MAX(ordine), 0) + 1 FROM str_segn_righe WHERE doc_id = $did")->fetchColumn();
        db()->prepare('INSERT INTO str_segn_righe (doc_id, ' . implode(', ', array_keys($c)) . ') VALUES (?' . str_repeat(', ?', count($c)) . ')')->execute(array_merge([$did], array_values($c))); $id = (int)db()->lastInsertId(); }
    json_out(['ok' => true, 'id' => $id]);

case 'sg_riga_elimina':
    $u = str_richiedi('str_segnaletica', 'M'); $id = (int)(input()['id'] ?? 0);
    $r = db()->query("SELECT r.*, d.azienda_id FROM str_segn_righe r JOIN str_segn_doc d ON d.id = r.doc_id WHERE r.id = $id")->fetch(); if (!$r || (int)$r['azienda_id'] !== AZ()) errore('Riga non trovata.', 404);
    if (db()->query("SELECT 1 FROM str_prog_segn WHERE riga_id = $id LIMIT 1")->fetchColumn()) errore('Lo schema è usato nella programmazione: disattivalo invece di eliminarlo.');
    elimina_allegati('str_segn_img', $id); db()->prepare('DELETE FROM str_segn_righe WHERE id = ?')->execute([$id]); json_out(['ok' => true]);

case 'sg_punti':
    // punti del cantiere dal punto di lavoro (portale Autostrade): per le schede cantiere e prestazione; non salva niente
    $u = str_richiedi(); if (!puo($u, 'str_cantieri') && !puo($u, 'str_programma') && !puo($u, 'str_prestazioni')) errore('Non hai accesso.', 403);
    if (!age_attivo()) errore('Il collegamento al portale Autostrade non è impostato.');
    $in = input(); if (!empty($in['committenteId']) && !comm_cfg((int)$in['committenteId'])['age']) errore('Per questo committente il posizionamento è manuale: il portale Autostrade si usa solo per i committenti indicati (Anagrafiche → Committenti).');
    $g = sg_geo_input(['autostradaId' => $in['autostradaId'] ?? 0, 'carreggiata' => $in['carreggiata'] ?? '', 'punti' => ['lavoro' => ['km' => $in['km'] ?? '']]]);
    $cod = $g['autostrada_id'] ? (string)db()->query('SELECT codice FROM str_autostrade WHERE id = ' . (int)$g['autostrada_id'])->fetchColumn() : '';
    if ($cod === '' || $g['pkm_lavoro'] === null) errore('Indica autostrada e km del punto di lavoro.');
    $ver = sg_verso_richiesto((int)$g['autostrada_id'], (string)$g['carreggiata']);
    $dist = ($rid = (int)($in['schemaId'] ?? 0)) ? (int)db()->query("SELECT dist_lavori FROM str_segn_righe WHERE id = $rid")->fetchColumn() : 0;
    try { $R = age_punti($cod, $ver, (float)$g['pkm_lavoro'], $dist ?: null, sg_parametri(AZ())); } catch (Throwable $e) { errore('Portale Autostrade: ' . $e->getMessage()); }
    json_out(['ok' => true, 'punti' => array_map(fn($q) => ['km' => km_testo($q['km']), 'coord' => geo_coord_testo($q['lat'], $q['lon'])], $R['punti']), 'spostamento' => $R['spostamento'],
        'distLavori' => $R['distLavori'], 'distDaSchema' => $R['distDaSchema'], 'note' => array_values(array_filter($R['note'], fn($n) => $n['critico'])), 'tratto' => $R['tratto']]);

case 'prog_posiziona':
    // punti del cantiere della squadra dal punto di lavoro (portale Autostrade), indicazioni con km, criticità e cantieri SIV (le note scritte a mano restano)
    $u = str_richiedi('str_programma', 'M'); $in = input(); $sid = (int)($in['squadraId'] ?? 0); $s = sq_squadra($u, $sid); $az = AZ();
    if (!age_attivo()) errore('Il collegamento al portale Autostrade non è impostato.');
    if (!comm_cfg(sq_committente($sid))['age']) errore('Per il committente di questo cantiere il posizionamento è manuale (il portale Autostrade si usa solo per i committenti indicati).');
    @set_time_limit(240);
    $x = db()->query("SELECT s.carreggiata, s.pkm_lavoro, s.autostrada_id, a.codice FROM v_str_prog_squadre s LEFT JOIN str_autostrade a ON a.id = s.autostrada_id WHERE s.id = $sid")->fetch();
    if (!$x['codice'] || $x['pkm_lavoro'] === null) errore('Indica autostrada e km del punto di lavoro della squadra.');
    $ver = sg_verso_richiesto((int)$x['autostrada_id'], (string)$x['carreggiata'], 'serve per sapere dove vanno testata e cartelli');
    // distanza del «lavori in corso» dagli schemi scelti per la squadra (la più lunga), altrimenti il valore impostato
    $dist = (int)db()->query("SELECT MAX(r.dist_lavori) FROM str_prog_segn p JOIN str_segn_righe r ON r.id = p.riga_id WHERE p.squadra_id = $sid")->fetchColumn();
    try { $P = age_punti($x['codice'], $ver, (float)$x['pkm_lavoro'], $dist ?: null, sg_parametri($az)); } catch (Throwable $e) { errore('Portale Autostrade: ' . $e->getMessage()); }
    $P['tratto']['chiave'] = $x['codice'] . '|' . $ver . '|' . number_format((float)$x['pkm_lavoro'], 3, '.', '');   // per capire se km o carreggiata sono cambiati dopo l'analisi
    $P['tratto'] += ['spostamento' => $P['spostamento'], 'distLavori' => $P['distLavori'], 'distDaSchema' => $P['distDaSchema'], 'barriere' => $P['barriere']];
    $set = []; foreach (GEO_PUNTI as $k => [, $ck, $cla, $clo]) if ($k !== 'lavoro') { $set[$ck] = $P['punti'][$k]['km']; $set[$cla] = $P['punti'][$k]['lat']; $set[$clo] = $P['punti'][$k]['lon']; }
    $set['lat_lavoro'] = $P['punti']['lavoro']['lat']; $set['lon_lavoro'] = $P['punti']['lavoro']['lon'];
    $pdo = db(); $pdo->beginTransaction();
    $pdo->prepare('UPDATE str_prog_squadre SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($set))) . ', pos_primo = ?, pos_testata = ?, pos_tratto = ?, pos_il = UTC_TIMESTAMP(), pos_da = ? WHERE id = ?')
        ->execute(array_merge(array_values($set), [$P['punti']['integrativo']['km'], $P['punti']['testata']['km'], json_encode($P['tratto'], JSON_UNESCAPED_UNICODE), $u['username'], $sid]));
    $prima = []; foreach ($pdo->query("SELECT testo, scelta FROM str_prog_note WHERE squadra_id = $sid AND origine = 'auto'") as $n) $prima[$n['testo']] = (int)$n['scelta'];   // scelte fatte a mano: restano
    $pdo->prepare("DELETE FROM str_prog_note WHERE squadra_id = ? AND origine = 'auto'")->execute([$sid]);
    // nella stampa e nella «mia giornata» vanno le indicazioni critiche e di sicurezza; le altre si scelgono a mano
    $ins = $pdo->prepare("INSERT INTO str_prog_note (squadra_id, km, testo, tipo, origine, critico, scelta, ordine) VALUES (?, ?, ?, ?, 'auto', ?, ?, ?)");
    foreach ($P['note'] as $i => $n) $ins->execute([$sid, $n['km'], mb_substr($n['testo'], 0, 500), $n['tipo'], $n['critico'] ? 1 : 0, $prima[mb_substr($n['testo'], 0, 500)] ?? (($n['critico'] || $n['tipo'] === 'sicurezza') ? 1 : 0), 100 + $i]);
    $pdo->commit();
    registra('prog_posiziona', "squadra $sid: testata " . km_testo($P['punti']['testata']['km']) . ($P['spostamento'] ? " (anticipata di {$P['spostamento']} m)" : '') . ', ' . count($P['note']) . ' note');
    json_out(['ok' => true, 'testata' => km_testo($P['punti']['testata']['km']), 'spostamento' => $P['spostamento'], 'note' => count($P['note'])]);

case 'prog_note_salva':
    // indicazioni della squadra corrette dal capo cantiere: km del primo cartello e della testata, note (km + testo)
    $u = str_richiedi('str_programma', 'M'); $in = input(); $sid = (int)($in['squadraId'] ?? 0); sq_squadra($u, $sid);
    $km = fn($v, $n) => ($v === null || trim((string)$v) === '') ? null : (preg_match('/^\s*(\d+)\s*[+.,]\s*(\d{1,3})\s*$/', (string)$v, $m) ? round((int)$m[1] + (int)str_pad($m[2], 3, '0') / 1000, 3) : (is_numeric($v) ? round((float)$v, 3) : errore("$n: scrivi i km come 13+050.")));
    $pdo = db(); $pdo->beginTransaction();
    if (isset($in['punti'])) { $sq = db()->query("SELECT autostrada_id, carreggiata FROM v_str_prog_squadre WHERE id = $sid")->fetch();
        $g = sg_geo_input(['autostradaId' => $sq['autostrada_id'], 'carreggiata' => $sq['carreggiata'], 'punti' => (array)$in['punti']]); unset($g['autostrada_id'], $g['carreggiata']);
        if ($g) $pdo->prepare('UPDATE str_prog_squadre SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($g))) . ' WHERE id = ?')->execute(array_merge(array_values($g), [$sid])); }
    $pdo->prepare('UPDATE str_prog_squadre SET pos_il = UTC_TIMESTAMP(), pos_da = ? WHERE id = ?')->execute([$u['username'], $sid]);
    $pdo->prepare('DELETE FROM str_prog_note WHERE squadra_id = ?')->execute([$sid]);
    $ins = $pdo->prepare('INSERT INTO str_prog_note (squadra_id, km, testo, tipo, origine, critico, scelta, ordine) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    foreach (array_values((array)($in['note'] ?? [])) as $i => $n) { $t = testo($n['testo'] ?? '', 500, false, 'Nota'); if ($t === '') continue;
        $ins->execute([$sid, $km($n['km'] ?? null, 'Km della nota'), $t, ($n['tipo'] ?? '') === 'sicurezza' ? 'sicurezza' : 'posizionamento', ($n['origine'] ?? '') === 'auto' ? 'auto' : 'manuale', empty($n['critico']) ? 0 : 1, array_key_exists('scelta', $n) && empty($n['scelta']) ? 0 : 1, $i]); }
    $pdo->commit();
    registra('prog_note_salva', "squadra $sid");
    json_out(['ok' => true]);

case 'prog_segn_salva':
    // schemi segnaletici scelti per la squadra (dal capo cantiere, dalla finestra di scelta con filtri e anteprima)
    $u = str_richiedi('str_programma', 'M'); $in = input(); $sid = (int)($in['squadraId'] ?? 0); sq_squadra($u, $sid); $az = AZ();
    $ids = array_values(array_unique(array_filter(array_map('intval', (array)($in['righe'] ?? [])))));
    if ($ids && (int)db()->query('SELECT COUNT(*) FROM str_segn_righe r JOIN str_segn_doc d ON d.id = r.doc_id WHERE d.azienda_id = ' . $az . ' AND r.id IN (' . implode(',', $ids) . ')')->fetchColumn() !== count($ids)) errore('Schema non valido.');
    $prima = db()->query("SELECT riga_id FROM str_prog_segn WHERE squadra_id = $sid ORDER BY ordine")->fetchAll(PDO::FETCH_COLUMN);
    db()->prepare('DELETE FROM str_prog_segn WHERE squadra_id = ?')->execute([$sid]);
    $ins = db()->prepare('INSERT INTO str_prog_segn (squadra_id, riga_id, ordine, scelto_da, scelto_il) VALUES (?, ?, ?, ?, UTC_TIMESTAMP())'); foreach ($ids as $i => $r) $ins->execute([$sid, $r, $i + 1, $u['username']]);
    if (array_map('intval', $prima) !== $ids) sq_toccata($sid, $u['username']);
    registra('prog_segnaletica', "squadra $sid: " . count($ids) . ' schemi'); json_out(['ok' => true, 'n' => count($ids)]);

case 'prog_verifica':
    // verifica della testata in due passi: 1) il programma restituisce la zona da scaricare da OpenStreetMap intorno all'inizio; 2) il browser la scarica e la invia: si analizza
    $u = str_richiedi('str_programma'); $in = input(); $sid = (int)($in['squadraId'] ?? 0); $s = sq_squadra($u, $sid); @set_time_limit(120);
    if (!$s['autostrada_id'] || $s['pkm_da'] === null) errore('Indica autostrada e progressiva di inizio (e di fine) della squadra.');
    $aid = (int)$s['autostrada_id']; $da = (float)$s['pkm_da']; $a = $s['pkm_a'] === null ? $da : (float)$s['pkm_a']; $ver = sg_verso($aid, (string)$s['carreggiata']); $cre = $ver !== 'decrescente'; $I = $cre ? min($da, $a) : max($da, $a);
    $A = sg_ancore($aid); $ca = sg_coord($A, $I);
    if ($s['latitudine'] !== null) { $la = (float)$s['latitudine']; $lo = (float)$s['longitudine']; $fonte = 'indicata'; }
    elseif ($ca) { $la = $ca['lat']; $lo = $ca['lon']; $fonte = 'dalla progressiva (' . $ca['precisione'] . ')'; }
    else errore('Non conosco le coordinate di ' . sg_pkm_testo($I) . ': segna l\'inizio sulla mappa o usa la posizione del telefono (poi il programma le riusa come punto noto per le prossime volte).');
    $cod = (string)db()->query("SELECT codice FROM str_autostrade WHERE id = $aid")->fetchColumn();
    if (!isset($in['elementi'])) json_out(['ok' => true, 'fase' => 'dati', 'query' => sg_verifica_query($la, $lo, abs($a - $da) * 1000, sg_parametri(AZ())), 'lat' => $la, 'lon' => $lo, 'fonte' => $fonte]);
    $V = sg_verifica_elabora((array)$in['elementi'], ['lat' => $la, 'lon' => $lo, 'codice' => $cod, 'carreggiata' => $ver, 'da' => $da, 'a' => $a, 'fonte' => $fonte, 'direzioneCrescente' => $ca['direzione'] ?? null], sg_parametri(AZ()));
    if (!$V['ok']) errore($V['errore']);
    db()->prepare('UPDATE str_prog_squadre SET verifica = ?, verifica_il = UTC_TIMESTAMP(), latitudine = ?, longitudine = ? WHERE id = ?')->execute([json_encode($V, JSON_UNESCAPED_UNICODE), round($la, 7), round($lo, 7), $sid]);
    registra('prog_verifica', "squadra $sid: " . count($V['elementi']) . ' elementi, ' . count($V['proposte']) . ' proposte'); json_out(['ok' => true, 'verifica' => $V]);

case 'prog_apri':
    // apertura di un documento della squadra (allegato o schema segnaletico) dalla «mia giornata»: si registra nel registro delle prese in carico
    $u = str_richiedi(); $sid = (int)($_GET['sid'] ?? 0); $tipo = (string)($_GET['tipo'] ?? ''); $id = (int)($_GET['id'] ?? 0);
    $s = db()->query("SELECT * FROM v_str_prog_squadre WHERE id = $sid AND azienda_id = " . AZ())->fetch(); if (!$s) errore('Squadra non trovata.', 404);
    if (!sq_membro_squadra($u, $sid) && !puo($u, 'str_programma')) errore('Non fai parte di questa squadra.', 403);
    if ($tipo === 'allegato') { $a = sq_allegato_squadra($sid, $id); $ogg = $a['nome'] ?? ''; }
    elseif ($tipo === 'schema') { if (!db()->query("SELECT 1 FROM str_prog_segn WHERE squadra_id = $sid AND riga_id = $id")->fetchColumn()) errore('Schema non previsto per la squadra.', 404);
        $r = db()->query("SELECT codice, descrizione FROM str_segn_righe WHERE id = $id")->fetch(); $ogg = 'Schema ' . $r['codice'] . ' · ' . $r['descrizione'];
        $img = sg_immagini([$id])[$id] ?? 0; $a = $img ? db()->query("SELECT * FROM allegati WHERE id = $img")->fetch() : null;
        if (!$a) { $io = sq_mio_dip($u); sg_log(AZ(), $sid, $io ? (int)$io['id'] : null, $u['username'], 'schema', $ogg, $id);
            header('Content-Type: text/html; charset=utf-8'); echo '<!DOCTYPE html><meta charset="utf-8"><p style="font:16px Arial;padding:20px">' . htmlspecialchars($ogg) . '<br><br>Immagine dello schema non disponibile: consulta il documento del cliente.</p>'; exit; } }
    else errore('Documento non valido.');
    if (!$a) errore('Documento non trovato.', 404);
    $io = sq_mio_dip($u); sg_log(AZ(), $sid, $io ? (int)$io['id'] : null, $u['username'], $tipo, $ogg, $id);
    $path = cartella_allegati() . '/' . $a['file']; if (!is_file($path)) errore('File non trovato sul server.', 404);
    header('Content-Type: ' . $a['mime']); header('Content-Length: ' . filesize($path)); header("Content-Disposition: inline; filename*=UTF-8''" . rawurlencode($a['nome']));
    header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, no-store'); readfile($path); exit;

case 'prog_log':
    // registro delle aperture dei documenti e delle prese in carico dei capisquadra
    $u = str_richiedi('str_programma'); $az = AZ();
    $dal = data_iso($_GET['dal'] ?? '', 'dal') ?: date('Y-m-d', strtotime(pr_oggi() . ' -14 days')); $al = data_iso($_GET['al'] ?? '', 'al') ?: pr_oggi();
    [$w, $p] = sq_prog_filtro($u);
    $st = db()->prepare("SELECT l.*, s.data sdata, s.numero, k.codice kc, k.descrizione kd, CONCAT(d.cognome, ' ', d.nome) dn FROM str_prog_log l LEFT JOIN v_str_prog_squadre s ON s.id = l.squadra_id LEFT JOIN v_cantieri_strade k ON k.id = s.cantiere_id
        LEFT JOIN v_dipendenti_strade d ON d.id = l.dipendente_id WHERE l.azienda_id = ? AND l.quando BETWEEN CAST(? AS DATETIME) - INTERVAL 1 DAY AND CAST(? AS DATETIME) + INTERVAL 2 DAY AND (l.squadra_id IS NULL OR $w) ORDER BY l.quando DESC, l.id DESC LIMIT 3000");
    $st->execute(array_merge([$az, $dal, $al], $p));
    $L = array_values(array_filter($st->fetchAll(), fn($l) => ($q = pr_locale($l['quando'], 'Y-m-d')) >= $dal && $q <= $al));
    json_out(['dal' => $dal, 'al' => $al, 'azioni' => SG_AZIONI_LOG, 'righe' => array_map(fn($l) => ['id' => (int)$l['id'], 'quando' => pr_locale($l['quando'], 'Y-m-d H:i:s'), 'azione' => $l['azione'], 'oggetto' => $l['oggetto'],
        'utente' => $l['utente'], 'persona' => $l['dn'] ?? '', 'squadra' => $l['numero'] ? 'Squadra ' . $l['numero'] . ' del ' . date('d/m/Y', strtotime($l['sdata'])) : '', 'squadraId' => (int)($l['squadra_id'] ?? 0),
        'cantiere' => trim(($l['kc'] ?? '') . ' ' . ($l['kd'] ?? '')), 'ip' => $l['ip'], 'dispositivo' => $l['dispositivo']], $L)]);

/* ================= schede di sicurezza «3 minuti» ================= */
case 'sic_elenco':
    $u = str_richiedi(); if (!puo($u, 'str_sicurezza') && !puo($u, 'str_controlroom')) errore('Non hai accesso.', 403); $az = AZ();
    $dal = data_iso($_GET['dal'] ?? '', 'dal') ?: date('Y-m-d', strtotime(pr_oggi() . ' -30 days')); $al = data_iso($_GET['al'] ?? '', 'al') ?: pr_oggi();
    [$wd, $pd] = str_dip_filtro($u);
    $st = db()->prepare("SELECT s.*, CONCAT(d.cognome, ' ', d.nome) dn, k.codice kc, k.descrizione kd, p.anno pa, p.numero pn, (SELECT COUNT(*) FROM str_sic_risposte r WHERE r.scheda_id = s.id AND r.valore = 'no') nno
        FROM str_sic_schede s JOIN v_dipendenti_strade d ON d.id = s.dipendente_id LEFT JOIN v_cantieri_strade k ON k.id = s.cantiere_id LEFT JOIN v_str_prestazioni p ON p.id = s.prestazione_id
        WHERE s.azienda_id = ? AND s.data BETWEEN ? AND ? AND $wd ORDER BY s.data DESC, s.ora DESC, s.id DESC LIMIT 2000");
    $st->execute(array_merge([$az, $dal, $al], $pd));
    json_out(['dal' => $dal, 'al' => $al, 'schede' => array_map(fn($x) => ['id' => (int)$x['id'], 'modulo' => $x['modulo'], 'titolo' => sic_moduli()[$x['modulo']]['titolo'] ?? $x['modulo'], 'data' => $x['data'], 'ora' => substr($x['ora'], 0, 5),
        'dipendente' => $x['dn'], 'cantiere' => trim(($x['kc'] ?? '') . ' ' . ($x['kd'] ?? '')), 'prestazione' => $x['pa'] ? ['id' => (int)$x['prestazione_id'], 'numero' => $x['pa'] . '/' . $x['pn']] : null,
        'esito' => $x['esito'], 'nNo' => (int)$x['nno'], 'firma' => $x['firma'], 'timbraturaId' => (int)($x['timbratura_id'] ?? 0)], $st->fetchAll())]);

case 'sic_pdf':
    $u = str_richiedi(); if (!puo($u, 'str_sicurezza') && !puo($u, 'str_controlroom') && !puo($u, 'str_prestazioni')) errore('Non hai accesso.', 403);
    $ids = array_slice(array_filter(array_map('intval', explode(',', (string)($_GET['ids'] ?? '')))), 0, 200); if (!$ids) errore('Nessuna scheda.');
    $pdf = sic_pdf($ids, AZ());
    header('Content-Type: application/pdf'); header('Content-Disposition: inline; filename="schede_sicurezza.pdf"'); header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, no-store');
    echo $pdf; exit;

case 'sic_invia':
    $u = str_richiedi('str_sicurezza'); $in = input();
    $ids = array_slice(array_filter(array_map('intval', (array)($in['ids'] ?? []))), 0, 200); if (!$ids) errore('Nessuna scheda.');
    $a = trim((string)($in['email'] ?? '')); foreach (array_filter(array_map('trim', explode(',', $a))) as $e) if (!filter_var($e, FILTER_VALIDATE_EMAIL)) errore("Indirizzo email non valido: $e");
    if ($a === '') errore('Indica a chi inviare.');
    $pdf = sic_pdf($ids, AZ()); $nota = testo($in['messaggio'] ?? '', 2000, false, 'Messaggio');
    $tmp = tempnam(sys_get_temp_dir(), 'sic'); file_put_contents($tmp, $pdf);
    try { invia_email($a, 'Schede di sicurezza «3 minuti» – ' . nome_azienda(AZ()), ($nota !== '' ? "$nota\n\n" : '') . 'In allegato ' . count($ids) . ' schede di sicurezza compilate dai capisquadra (ricostruzione dei moduli).' . "\n\n" . nome_azienda(AZ()), [['nome' => 'schede_sicurezza.pdf', 'mime' => 'application/pdf', 'path' => $tmp]], (string)($u['email'] ?? '')); }
    catch (Throwable $e) { @unlink($tmp); errore('Invio non riuscito: ' . $e->getMessage()); }
    @unlink($tmp);
    registra('sic_invia', count($ids) . " schede a $a"); json_out(['ok' => true]);

/* ================= rilevazione presenze (ore scelte) per mese ================= */
case 'presenze':
    $u = richiedi(); if (!puo($u, 'str_presenze') && !puo($u, 'str_controlroom')) errore('Non hai accesso.', 403); str_richiedi(); $az = AZ();
    $mese = preg_match('/^\d{4}-\d{2}$/', (string)($_GET['mese'] ?? '')) ? $_GET['mese'] : substr(pr_oggi(), 0, 7);
    $dal = "$mese-01"; $al = date('Y-m-t', strtotime($dal));
    [$w, $p] = str_dip_filtro($u);
    $st = db()->prepare("SELECT s.dipendente_id, s.data, SUM(s.ore) ore, SUM(s.ore_notturne) notte, GROUP_CONCAT(DISTINCT s.fonte) fonti FROM str_ore_scelte s JOIN v_dipendenti_strade d ON d.id = s.dipendente_id WHERE s.azienda_id = ? AND s.data BETWEEN ? AND ? AND $w GROUP BY s.dipendente_id, s.data");
    $st->execute(array_merge([$az, $dal, $al], $p)); $O = []; foreach ($st as $r) $O[(int)$r['dipendente_id']][$r['data']] = ['ore' => (float)$r['ore'], 'notte' => (float)$r['notte'], 'fonti' => $r['fonti']];
    // giorni ancora da verificare: ore nei documenti prestazione senza scelta
    $st = db()->prepare("SELECT r.dipendente_id, pp.data, SUM(r.quantita) ore FROM v_str_prest_righe r JOIN v_str_prestazioni pp ON pp.id = r.prestazione_id JOIN v_dipendenti_strade d ON d.id = r.dipendente_id WHERE pp.azienda_id = ? AND pp.data BETWEEN ? AND ? AND r.tipo = 'personale' AND $w GROUP BY r.dipendente_id, pp.data");
    $st->execute(array_merge([$az, $dal, $al], $p)); $D = []; foreach ($st as $r) $D[(int)$r['dipendente_id']][$r['data']] = (float)$r['ore'];
    // giustificativi dalle richieste di ferie e permessi autorizzate: FE (ferie, giornata), RO (permesso, ore)
    $st = db()->prepare("SELECT d.id FROM v_dipendenti_strade d WHERE d.azienda_id = ? AND $w"); $st->execute(array_merge([$az], $p));
    $A = ferie_giustificativi($az, $dal, $al, array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)));
    $ids = array_unique(array_merge(array_keys($O), array_keys($D), array_keys($A)));
    $nomi = $ids ? db()->query('SELECT id, CONCAT(cognome, \' \', nome) n, codice_project, area_id FROM v_dipendenti_strade WHERE id IN (' . implode(',', $ids) . ') ORDER BY cognome, nome')->fetchAll() : [];
    json_out(['mese' => $mese, 'giorni' => (int)date('t', strtotime($dal)), 'righe' => array_map(fn($d) => ['id' => (int)$d['id'], 'nome' => $d['n'], 'matricola' => $d['codice_project'] ?? '', 'areaId' => (int)($d['area_id'] ?? 0),
        'scelte' => $O[(int)$d['id']] ?? (object)[], 'daVerificare' => array_diff_key($D[(int)$d['id']] ?? [], $O[(int)$d['id']] ?? []) ?: (object)[], 'assenze' => $A[(int)$d['id']] ?? (object)[]], $nomi), 'festivi' => []]);

/* ================= selezione e assunzioni ================= */
case 'hr_dati':
    // richieste (Operativo: le proprie e dell'area; ufficio personale: tutte), candidati, proposte e assunzioni con stati, date e utenti
    $u = richiedi(); if (!puo($u, 'str_selezione') && !puo($u, 'str_hr') && !puo($u, 'str_hr_autorizza')) errore('Non hai accesso a questa sezione.', 403);
    str_richiedi(); $az = AZ(); personale_inizializza($az); hr_inizializza($az); ev_url_salva();
    $gest = puo($u, 'str_hr'); $lett = hr_vede_lettere($u);
    $w = "r.azienda_id = $az"; $p = [];
    if (!$gest) { $w .= ' AND (r.richiesto_da = ?' . ($u['area_id'] !== null ? ' OR r.area_id = ?' : '') . ')'; $p[] = $u['username']; if ($u['area_id'] !== null) $p[] = (int)$u['area_id']; }
    $st = db()->prepare("SELECT r.*, a.nome area, ut.nome richiedente FROM str_hr_richieste r LEFT JOIN aree a ON a.id = r.area_id LEFT JOIN utenti ut ON ut.username = r.richiesto_da WHERE $w ORDER BY r.id DESC LIMIT 500"); $st->execute($p);
    $R = $st->fetchAll(); $ids = array_map(fn($r) => (int)$r['id'], $R);
    $C = []; if ($ids) foreach (db()->query('SELECT c.*, d.cognome, d.nome, d.stato dstato, d.telefono, d.email, d.area_id FROM str_hr_candidati c JOIN v_dipendenti_strade d ON d.id = c.dipendente_id WHERE c.richiesta_id IN (' . implode(',', $ids) . ') ORDER BY c.id') as $c)
        $C[(int)$c['richiesta_id']][] = ['id' => (int)$c['id'], 'dipendente' => hr_dip_breve(['id' => $c['dipendente_id'], 'cognome' => $c['cognome'], 'nome' => $c['nome'], 'stato' => $c['dstato'], 'telefono' => $c['telefono'], 'email' => $c['email'], 'area_id' => $c['area_id']]),
            'stato' => $c['stato'], 'dataColloquio' => $c['data_colloquio'] ?? '', 'note' => $c['note'] ?? '', 'aggiunto' => $c['aggiunto'], 'aggiuntoDa' => $c['aggiunto_da'],
            'cvDoc' => (int)db()->query("SELECT x.id FROM v_str_dip_doc x JOIN str_doc_tipi t ON t.id = x.tipo_id AND t.speciale = 'cv' WHERE x.dipendente_id = " . (int)$c['dipendente_id'] . ' ORDER BY x.id DESC LIMIT 1')->fetchColumn()];
    $SR = hr_storico_di('richiesta', $ids);
    $richieste = array_map(fn($r) => ['id' => (int)$r['id'], 'tipo' => $r['tipo'], 'areaId' => (int)($r['area_id'] ?? 0), 'area' => $r['area'] ?? '', 'ruolo' => $r['ruolo'], 'descrizione' => $r['descrizione'] ?? '', 'posti' => (int)$r['posti'],
        'note' => $r['note'] ?? '', 'stato' => $r['stato'], 'dataColloquio' => $r['data_colloquio'] ?? '', 'assegnatoA' => $r['assegnato_a'], 'richiestoDa' => $r['richiesto_da'], 'richiedente' => $r['richiedente'] ?? $r['richiesto_da'],
        'richiestoIl' => $r['richiesto_il'], 'origine' => $r['origine'], 'aggiornato' => $r['aggiornato'], 'aggiornatoDa' => $r['aggiornato_da'], 'candidati' => $C[(int)$r['id']] ?? [], 'storico' => $SR[(int)$r['id']] ?? []], $R);
    $lettere = []; $modelli = []; $ccnl = []; $dip = [];
    if ($lett) {
        $L = db()->query("SELECT * FROM str_hr_lettere WHERE azienda_id = $az ORDER BY id DESC LIMIT 500")->fetchAll(); $SL = hr_storico_di('lettera', array_column($L, 'id'));
        foreach ($L as $x) $lettere[] = hr_lettera_json($x) + ['storico' => $SL[(int)$x['id']] ?? []];
        $modelli = array_map(fn($m) => ['id' => (int)$m['id'], 'genere' => $m['genere'], 'nome' => $m['nome'], 'ccnl' => array_map('intval', array_filter(explode(',', $m['ccnl']))), 'sempre' => (int)$m['sempre'], 'attivo' => (int)$m['attivo'],
            'file' => !empty((json_decode((string)$m['contenuto'], true) ?: [])['file']) || db()->query("SELECT 1 FROM allegati WHERE tipo = 'str_hr_modello' AND ref_id = " . (int)$m['id'])->fetch() ? 1 : 0, 'aggiornato' => $m['aggiornato'], 'aggiornatoDa' => $m['aggiornato_da']],
            db()->query("SELECT * FROM str_hr_modelli WHERE azienda_id = $az ORDER BY genere, ordine, nome")->fetchAll());
    }
    if ($gest || $lett) {
        foreach (db()->query("SELECT c.id, c.nome, c.variante, c.attivo FROM str_ccnl c WHERE c.azienda_id = $az ORDER BY c.nome, c.variante") as $c)
            $ccnl[] = ['id' => (int)$c['id'], 'nome' => $c['nome'] . ($c['variante'] ? ' ' . $c['variante'] : ''), 'attivo' => (int)$c['attivo'], 'livelli' => array_map(fn($l) => ['id' => (int)$l['id'], 'nome' => trim($l['livello'] . ' ' . $l['qualifica'])], db()->query('SELECT * FROM str_ccnl_livelli WHERE ccnl_id = ' . (int)$c['id'] . ' ORDER BY ordine, livello')->fetchAll())];
        $dip = array_map('hr_dip_breve', db()->query("SELECT id, cognome, nome, stato, telefono, email, area_id FROM v_dipendenti_strade WHERE azienda_id = $az ORDER BY stato = 'potenziale' DESC, cognome, nome")->fetchAll());
    }
    $firma = db()->query("SELECT id, nome FROM allegati WHERE tipo = 'str_hr_firma' AND ref_id = " . (int)$u['id'] . ' ORDER BY id DESC LIMIT 1')->fetch();
    json_out(['richieste' => $richieste, 'lettere' => $lettere, 'modelli' => $modelli, 'ccnl' => $ccnl, 'dipendenti' => $dip, 'aree' => aree_divisione((int)(divisione_corrente()['id'] ?? 0)),
        'stati' => ['richiesta' => HR_STATI_RICHIESTA, 'candidato' => HR_STATI_CANDIDATO, 'lettera' => HR_STATI_LETTERA], 'campi' => HR_CAMPI, 'segnaposto' => hr_segnaposto_elenco(),
        'permessi' => ['richiedi' => puo($u, 'str_selezione', 'M') || puo($u, 'str_hr', 'M') ? 1 : 0, 'gestisci' => hr_puo_gestire($u) ? 1 : 0, 'vedeLettere' => $lett ? 1 : 0, 'autorizza' => puo($u, 'str_hr_autorizza', 'M') ? 1 : 0],
        'utente' => ['id' => (int)$u['id'], 'username' => $u['username'], 'areaId' => (int)($u['area_id'] ?? 0), 'firma' => $firma ? ['id' => (int)$firma['id'], 'nome' => $firma['nome']] : null],
        'config' => $gest ? hr_cfg($az) : null]);

case 'hr_richiesta_salva':
    // nuova richiesta: valutazione di un CV (con il candidato, che diventa dipendente «potenziale» col suo CV) o ricerca e selezione
    $u = richiedi(); if (!puo($u, 'str_selezione', 'M') && !hr_puo_gestire($u)) errore('Non puoi fare richieste all\'ufficio personale.', 403); str_richiedi(); $az = AZ();
    $in = input(); $id = (int)($in['id'] ?? 0); $tipo = ($in['tipo'] ?? '') === 'ricerca' ? 'ricerca' : 'cv';
    $area = (int)($in['areaId'] ?? 0) ?: ($u['area_id'] !== null ? (int)$u['area_id'] : null);
    if ($area && !in_array($area, array_column(aree_divisione((int)(divisione_corrente()['id'] ?? 0)), 'id'), true)) errore('Area non valida.');
    $c = ['area_id' => $area, 'ruolo' => testo($in['ruolo'] ?? '', 200, $tipo === 'ricerca', 'Ruolo'), 'descrizione' => testo($in['descrizione'] ?? '', 8000, false, 'Descrizione del ruolo'),
        'posti' => max(1, min(99, (int)($in['posti'] ?? 1))), 'note' => testo($in['note'] ?? '', 4000, false, 'Note')];
    if ($id) { $r = hr_richiesta_visibile($u, $id); if (!hr_puo_gestire($u) && ($r['richiesto_da'] !== $u['username'] || $r['stato'] !== 'inviata')) errore('La richiesta è già in lavorazione: la modifica l\'ufficio personale.');
        $sets = implode(', ', array_map(fn($k) => "$k = ?", array_keys($c))); db()->prepare("UPDATE str_hr_richieste SET $sets, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?")->execute(array_merge(array_values($c), [$u['username'], $id]));
        registra('hr_richiesta_salva', "richiesta $id"); json_out(['ok' => true, 'id' => $id]); }
    $pdo = db(); $pdo->beginTransaction();
    $orig = puo($u, 'str_hr') && !($in['daOperativo'] ?? false) ? 'personale' : 'operativo';
    $pdo->prepare('INSERT INTO str_hr_richieste (azienda_id, tipo, ' . implode(', ', array_keys($c)) . ", stato, richiesto_da, richiesto_il, origine, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, ?, 'inviata', ?, UTC_TIMESTAMP(), ?, UTC_TIMESTAMP(), ?)")
        ->execute(array_merge([$az, $tipo], array_values($c), [$u['username'], $orig, $u['username']]));
    $id = (int)$pdo->lastInsertId(); hr_storico('richiesta', $id, 'inviata', $tipo === 'cv' ? 'Valutazione di un CV' : 'Ricerca e selezione', $u['username']);
    $docId = 0; $dipId = 0;
    if ($tipo === 'cv') {
        $dipId = hr_potenziale((array)($in['candidato'] ?? []), $area, $u['username']);
        $pdo->prepare('INSERT INTO str_hr_candidati (richiesta_id, dipendente_id, stato, aggiunto, aggiunto_da) VALUES (?, ?, ?, UTC_TIMESTAMP(), ?)')->execute([$id, $dipId, 'da_valutare', $u['username']]);
        $docId = hr_doc_cv($dipId, $u['username'], testo($in['tag'] ?? '', 500, false, 'Tag'), 'CV inviato con la richiesta ' . $id);
    }
    $pdo->commit();
    $cfg = hr_cfg($az);
    hr_avvisa($cfg['emailPersonale'], 'Nuova richiesta al personale: ' . ($tipo === 'cv' ? 'valutazione CV' : 'ricerca ' . $c['ruolo']), ($u['nome'] ?? $u['username']) . ' ha inviato una richiesta di ' . ($tipo === 'cv' ? 'valutazione di un CV' : 'ricerca e selezione') . ($c['ruolo'] !== '' ? ' per il ruolo «' . $c['ruolo'] . '»' : '') . ".\nNote: " . ($c['note'] ?: '-') . "\nApri: Personale → Selezione e assunzioni");
    registra('hr_richiesta_nuova', "$tipo $id " . $c['ruolo']);
    json_out(['ok' => true, 'id' => $id, 'docId' => $docId, 'dipendenteId' => $dipId]);

case 'hr_richiesta_stato':
    // stati dell'ufficio personale (presa in carico, colloquio programmato con data, colloquio fatto, preparazione proposta, chiusa); chi ha richiesto può annullare finché non è presa in carico
    $u = richiedi(); str_richiedi(); $in = input(); $r = hr_richiesta_visibile($u, (int)($in['id'] ?? 0)); $stato = (string)($in['stato'] ?? '');
    if (!isset(HR_STATI_RICHIESTA[$stato])) errore('Stato non valido.');
    if (!hr_puo_gestire($u) && !($stato === 'annullata' && $r['richiesto_da'] === $u['username'] && $r['stato'] === 'inviata')) errore('Lo stato lo aggiorna l\'ufficio personale.', 403);
    $dc = null; if ($stato === 'programmato') { $dc = trim((string)($in['dataColloquio'] ?? '')); if (!preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}$/', $dc)) errore('Indica data e ora del colloquio.'); $dc = str_replace('T', ' ', $dc) . ':00'; }
    db()->prepare('UPDATE str_hr_richieste SET stato = ?, data_colloquio = COALESCE(?, data_colloquio), assegnato_a = IF(? = \'presa_in_carico\' AND assegnato_a = \'\', ?, assegnato_a), aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')
        ->execute([$stato, $dc, $stato, $u['username'], $u['username'], $r['id']]);
    $nota = testo($in['nota'] ?? '', 500, false, 'Nota'); if ($dc) $nota = trim('Colloquio ' . date('d/m/Y H:i', strtotime($dc)) . ($nota !== '' ? ' · ' . $nota : ''));
    hr_storico('richiesta', (int)$r['id'], $stato, $nota, $u['username']);
    if ($r['tipo'] === 'cv' && in_array($stato, ['programmato', 'colloquio_fatto', 'proposta'], true))   // la richiesta di un CV ha un solo candidato: segue lo stesso stato
        db()->prepare('UPDATE str_hr_candidati SET stato = ?, data_colloquio = COALESCE(?, data_colloquio) WHERE richiesta_id = ?')->execute([$stato === 'proposta' ? 'idoneo' : $stato, $dc, $r['id']]);
    if ($r['richiesto_da'] !== $u['username']) { $em = db()->prepare('SELECT email FROM utenti WHERE username = ?'); $em->execute([$r['richiesto_da']]);
        hr_avvisa((string)$em->fetchColumn(), 'Richiesta al personale: ' . HR_STATI_RICHIESTA[$stato], 'La tua richiesta n. ' . $r['id'] . ($r['ruolo'] !== '' ? ' (' . $r['ruolo'] . ')' : '') . ' è ora: ' . HR_STATI_RICHIESTA[$stato] . ($nota !== '' ? "\n$nota" : '') . "\nApri: Operativo → Richieste al personale"); }
    registra('hr_richiesta_stato', "richiesta {$r['id']}: $stato");
    json_out(['ok' => true]);

case 'hr_candidato_salva':
    // candidato di una richiesta: dipendente esistente (potenziale o no) oppure nuovo potenziale; stato, data del colloquio, note
    $u = richiedi(); if (!hr_puo_gestire($u)) errore('Non hai i permessi.', 403); str_richiedi(); $in = input();
    $id = (int)($in['id'] ?? 0);
    if ($id) { $c = db()->query("SELECT c.* FROM str_hr_candidati c JOIN str_hr_richieste r ON r.id = c.richiesta_id WHERE c.id = $id AND r.azienda_id = " . AZ())->fetch(); if (!$c) errore('Candidato non trovato.', 404);
        $stato = (string)($in['stato'] ?? $c['stato']); if (!isset(HR_STATI_CANDIDATO[$stato])) errore('Stato non valido.');
        $dc = trim((string)($in['dataColloquio'] ?? '')); $dc = $dc === '' ? null : (preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}/', $dc) ? substr(str_replace('T', ' ', $dc), 0, 16) . ':00' : errore('Data del colloquio non valida.'));
        if ($stato === 'programmato' && !$dc) errore('Indica data e ora del colloquio.');
        db()->prepare('UPDATE str_hr_candidati SET stato = ?, data_colloquio = ?, note = ? WHERE id = ?')->execute([$stato, $dc, testo($in['note'] ?? '', 4000, false, 'Note'), $id]);
        if ($stato !== $c['stato'] || $dc !== $c['data_colloquio']) hr_storico('candidato', $id, $stato, $dc ? 'Colloquio ' . date('d/m/Y H:i', strtotime($dc)) : '', $u['username']);
        json_out(['ok' => true, 'id' => $id]); }
    $r = hr_richiesta_visibile($u, (int)($in['richiestaId'] ?? 0));
    $dip = (int)($in['dipendenteId'] ?? 0);
    if ($dip) str_dip_visibile($u, $dip); else $dip = hr_potenziale((array)($in['candidato'] ?? []), $r['area_id'] ? (int)$r['area_id'] : null, $u['username']);
    db()->prepare('INSERT IGNORE INTO str_hr_candidati (richiesta_id, dipendente_id, stato, aggiunto, aggiunto_da) VALUES (?, ?, ?, UTC_TIMESTAMP(), ?)')->execute([$r['id'], $dip, 'da_valutare', $u['username']]);
    $cid = (int)db()->query("SELECT id FROM str_hr_candidati WHERE richiesta_id = {$r['id']} AND dipendente_id = $dip")->fetchColumn();
    hr_storico('candidato', $cid, 'da_valutare', 'Aggiunto alla richiesta ' . $r['id'], $u['username']);
    $docId = 0; if (!empty($in['conCv'])) $docId = hr_doc_cv($dip, $u['username'], testo($in['tag'] ?? '', 500, false, 'Tag'), 'CV per la richiesta ' . $r['id']);
    json_out(['ok' => true, 'id' => $cid, 'dipendenteId' => $dip, 'docId' => $docId]);

case 'hr_candidato_togli':
    $u = richiedi(); if (!hr_puo_gestire($u)) errore('Non hai i permessi.', 403); str_richiedi(); $id = (int)(input()['id'] ?? 0);
    $c = db()->query("SELECT c.* FROM str_hr_candidati c JOIN str_hr_richieste r ON r.id = c.richiesta_id WHERE c.id = $id AND r.azienda_id = " . AZ())->fetch(); if (!$c) errore('Candidato non trovato.', 404);
    if (db()->query("SELECT 1 FROM str_hr_lettere WHERE candidato_id = $id")->fetch()) errore('Il candidato ha già una proposta: annullala invece di toglierlo.');
    db()->prepare('DELETE FROM str_hr_candidati WHERE id = ?')->execute([$id]);
    json_out(['ok' => true]);

case 'hr_cv_cerca':
    // ricerca nei CV per tag (esperienze, abilità), descrizione e nome
    $u = richiedi(); if (!puo($u, 'str_hr') && !puo($u, 'str_personale')) errore('Non hai accesso.', 403); str_richiedi(); $az = AZ();
    $q = trim((string)($_GET['q'] ?? '')); if (mb_strlen($q) < 2) json_out(['risultati' => []]);
    $parole = array_slice(array_filter(preg_split('/[\s,;]+/', mb_strtolower($q))), 0, 6); $w = []; $p = [$az];
    foreach ($parole as $x) { $w[] = "(LOWER(x.tag) LIKE ? OR LOWER(x.descrizione) LIKE ? OR LOWER(CONCAT(d.cognome, ' ', d.nome)) LIKE ?)"; array_push($p, "%$x%", "%$x%", "%$x%"); }
    [$wd, $pd] = str_dip_filtro($u);
    $st = db()->prepare("SELECT x.id, x.data, x.tag, x.descrizione, x.tipo_id, t.nome tipo, d.id dip, d.cognome, d.nome, d.stato, (SELECT COUNT(*) FROM allegati a WHERE a.tipo = 'str_dipdoc' AND a.ref_id = x.id) n_all
        FROM v_str_dip_doc x JOIN str_doc_tipi t ON t.id = x.tipo_id AND t.sensibile = 0 JOIN v_dipendenti_strade d ON d.id = x.dipendente_id WHERE d.azienda_id = ? AND CHAR_LENGTH(x.tag) > 0 AND " . implode(' AND ', $w) . " AND $wd ORDER BY x.data DESC LIMIT 100");
    $st->execute(array_merge($p, $pd));
    json_out(['risultati' => array_map(fn($r) => ['docId' => (int)$r['id'], 'tipoId' => (int)$r['tipo_id'], 'tipo' => $r['tipo'], 'data' => $r['data'] ?? '', 'tag' => $r['tag'], 'descrizione' => $r['descrizione'] ?? '', 'nAllegati' => (int)$r['n_all'],
        'dipendente' => ['id' => (int)$r['dip'], 'nome' => trim($r['cognome'] . ' ' . $r['nome']), 'stato' => $r['stato']]], $st->fetchAll())]);

case 'hr_lettera':
    $u = richiedi(); if (!hr_vede_lettere($u)) errore('Non hai accesso.', 403); str_richiedi();
    $L = hr_lettera_carica((int)($_GET['id'] ?? 0));
    $mod = array_map(fn($m) => ['id' => (int)$m['id'], 'nome' => $m['nome'], 'file' => hr_modulo_file($m) ? 1 : 0], hr_moduli($L));
    json_out(['lettera' => hr_lettera_json($L, true) + ['storico' => hr_storico_di('lettera', [(int)$L['id']])[(int)$L['id']] ?? [], 'moduliDett' => $mod]]);

case 'hr_lettera_nuova':
    // proposta (da candidato, richiesta o dipendente) o assunzione (dalla proposta accettata): dati iniziali, testo dal modello del CCNL, moduli previsti
    $u = richiedi(); if (!hr_puo_gestire($u)) errore('Non hai i permessi.', 403); str_richiedi(); $az = AZ(); $in = input(); hr_inizializza($az);
    $genere = ($in['genere'] ?? '') === 'assunzione' ? 'assunzione' : 'proposta';
    $prop = null; $cand = (int)($in['candidatoId'] ?? 0) ?: null; $ric = null;
    if ($genere === 'assunzione' && (int)($in['propostaId'] ?? 0)) { $prop = hr_lettera_carica((int)$in['propostaId']); if ($prop['genere'] !== 'proposta') errore('Proposta non valida.');
        if ($prop['stato'] !== 'accettata') errore('La proposta non è ancora accettata.');
        if (db()->query("SELECT 1 FROM str_hr_lettere WHERE proposta_id = {$prop['id']} AND stato <> 'annullata'")->fetch()) errore('Per questa proposta c\'è già una lettera di assunzione.');
        $dip = (int)$prop['dipendente_id']; $cand = $prop['candidato_id'] ? (int)$prop['candidato_id'] : null; $ric = $prop['richiesta_id'] ? (int)$prop['richiesta_id'] : null; }
    elseif ($cand) { $c = db()->query("SELECT c.*, r.azienda_id FROM str_hr_candidati c JOIN str_hr_richieste r ON r.id = c.richiesta_id WHERE c.id = $cand")->fetch(); if (!$c || (int)$c['azienda_id'] !== $az) errore('Candidato non valido.');
        $dip = (int)$c['dipendente_id']; $ric = (int)$c['richiesta_id']; }
    else { $dip = (int)($in['dipendenteId'] ?? 0); str_dip_visibile($u, $dip); }
    $ccnl = (int)($in['ccnlId'] ?? ($prop['ccnl_id'] ?? 0)); if (!$ccnl) errore('Scegli il CCNL.'); della_azienda('str_ccnl', $ccnl, 'CCNL');
    $liv = (int)($in['livelloId'] ?? ($prop['ccnl_livello_id'] ?? 0)) ?: null; if ($liv && !db()->query("SELECT 1 FROM str_ccnl_livelli WHERE id = $liv AND ccnl_id = $ccnl")->fetch()) $liv = null;
    $mid = (int)($in['modelloId'] ?? 0);
    $mod = $mid ? db()->query("SELECT * FROM str_hr_modelli WHERE id = $mid AND azienda_id = $az AND genere = " . db()->quote($genere))->fetch() : null;
    if (!$mod) foreach (db()->query("SELECT * FROM str_hr_modelli WHERE azienda_id = $az AND genere = " . db()->quote($genere) . ' AND attivo = 1 ORDER BY ordine, id')->fetchAll() as $m)
        if (in_array($ccnl, array_map('intval', explode(',', $m['ccnl'])), true)) { $mod = $m; break; }
    if (!$mod) $mod = db()->query("SELECT * FROM str_hr_modelli WHERE azienda_id = $az AND genere = " . db()->quote($genere) . " AND attivo = 1 AND ccnl = '' ORDER BY ordine LIMIT 1")->fetch() ?: null;
    if (!$mod) errore('Non c\'è un modello di ' . ($genere === 'proposta' ? 'proposta' : 'lettera di assunzione') . ' per questo CCNL: crealo in Personale → Modelli di lettere e moduli.');
    $dati = $prop ? (json_decode((string)$prop['dati'], true) ?: []) : hr_dati_iniziali($dip, $liv, $az); $dati['data'] = date('Y-m-d');
    $moduli = [];
    if ($genere === 'assunzione') foreach (db()->query("SELECT * FROM str_hr_modelli WHERE azienda_id = $az AND genere = 'modulo' AND attivo = 1 AND sempre = 1 ORDER BY ordine")->fetchAll() as $m)
        if ($m['ccnl'] === '' || in_array($ccnl, array_map('intval', explode(',', $m['ccnl'])), true)) $moduli[] = (int)$m['id'];
    $pdo = db(); $pdo->beginTransaction(); $anno = (int)date('Y');
    $num = (int)$pdo->query("SELECT COALESCE(MAX(numero), 0) + 1 FROM str_hr_lettere WHERE azienda_id = $az AND genere = " . $pdo->quote($genere) . " AND anno = $anno FOR UPDATE")->fetchColumn();
    $pdo->prepare("INSERT INTO str_hr_lettere (azienda_id, genere, anno, numero, richiesta_id, candidato_id, proposta_id, dipendente_id, ccnl_id, ccnl_livello_id, modello_id, dati, contenuto, moduli, stato, creato, creato_da, aggiornato, aggiornato_da)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'bozza', UTC_TIMESTAMP(), ?, UTC_TIMESTAMP(), ?)")
        ->execute([$az, $genere, $anno, $num, $ric, $cand, $prop['id'] ?? null, $dip, $ccnl, $liv, $mod['id'], json_encode($dati, JSON_UNESCAPED_UNICODE), $mod['contenuto'], json_encode($moduli), $u['username'], $u['username']]);
    $id = (int)$pdo->lastInsertId();
    hr_storico('lettera', $id, 'bozza', 'Creata dal modello «' . $mod['nome'] . '»' . ($prop ? ' dalla proposta ' . hr_numero($prop) : ''), $u['username']);
    if ($ric && $genere === 'proposta') { $pdo->prepare("UPDATE str_hr_richieste SET stato = 'proposta', aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ? AND stato NOT IN ('chiusa','annullata')")->execute([$u['username'], $ric]);
        hr_storico('richiesta', $ric, 'proposta', 'Proposta creata', $u['username']); }
    if ($cand && $genere === 'proposta') $pdo->prepare("UPDATE str_hr_candidati SET stato = 'proposta' WHERE id = ?")->execute([$cand]);
    $pdo->commit();
    registra('hr_lettera_nuova', "$genere $id");
    json_out(['ok' => true, 'id' => $id]);

case 'hr_lettera_salva':
    $u = richiedi(); if (!hr_puo_gestire($u)) errore('Non hai i permessi.', 403); str_richiedi(); $in = input(); $L = hr_lettera_carica((int)($in['id'] ?? 0));
    if ($L['stato'] !== 'bozza') errore('Si modifica solo in bozza: riportala in bozza (servirà una nuova autorizzazione).');
    $ccnl = (int)($in['ccnlId'] ?? $L['ccnl_id']); della_azienda('str_ccnl', $ccnl, 'CCNL');
    $liv = (int)($in['livelloId'] ?? 0) ?: null; if ($liv && !db()->query("SELECT 1 FROM str_ccnl_livelli WHERE id = $liv AND ccnl_id = $ccnl")->fetch()) $liv = null;
    $mid = (int)($in['modelloId'] ?? 0) ?: null; if ($mid) della_azienda('str_hr_modelli', $mid, 'Modello');
    $moduli = array_values(array_unique(array_filter(array_map('intval', (array)($in['moduli'] ?? [])))));
    if ($moduli && (int)db()->query('SELECT COUNT(*) FROM str_hr_modelli WHERE genere = \'modulo\' AND azienda_id = ' . AZ() . ' AND id IN (' . implode(',', $moduli) . ')')->fetchColumn() !== count($moduli)) errore('Moduli non validi.');
    db()->prepare('UPDATE str_hr_lettere SET ccnl_id = ?, ccnl_livello_id = ?, modello_id = ?, dati = ?, contenuto = ?, moduli = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')
        ->execute([$ccnl, $liv, $mid, json_encode(hr_dati_validi($in['dati'] ?? []), JSON_UNESCAPED_UNICODE), json_encode(hr_contenuto_valido($in['contenuto'] ?? []), JSON_UNESCAPED_UNICODE), json_encode($moduli), $u['username'], $L['id']]);
    json_out(['ok' => true]);

case 'hr_lettera_stato':
    // chiedi autorizzazione → autorizza (datore di lavoro, con la sua firma) → inviata → accettata/rifiutata; assunzione: firmata → documento nella scheda e dipendente in forza
    $u = richiedi(); str_richiedi(); $in = input(); $L = hr_lettera_carica((int)($in['id'] ?? 0)); $az = AZ();
    $az_ = (string)($in['azione'] ?? ''); $nota = testo($in['nota'] ?? '', 500, false, 'Nota'); $s = $L['stato'];
    $T = ['chiedi' => [['bozza'], 'da_autorizzare'], 'autorizza' => [['da_autorizzare', 'bozza'], 'autorizzata'], 'respingi' => [['da_autorizzare'], 'bozza'], 'bozza' => [['da_autorizzare', 'autorizzata', 'inviata', 'rifiutata'], 'bozza'],
        'accettata' => [['autorizzata', 'inviata'], 'accettata'], 'rifiutata' => [['autorizzata', 'inviata'], 'rifiutata'], 'firmata' => [['autorizzata', 'inviata'], 'firmata'], 'annulla' => [['bozza', 'da_autorizzare', 'autorizzata', 'inviata', 'rifiutata', 'accettata'], 'annullata']];
    if (!isset($T[$az_])) errore('Azione non valida.');
    if (!in_array($s, $T[$az_][0], true)) errore('Non si può fare da «' . HR_STATI_LETTERA[$s] . '».');
    if (in_array($az_, ['autorizza', 'respingi'], true)) { if (!puo($u, 'str_hr_autorizza', 'M')) errore('Solo il datore di lavoro (permesso «autorizzare proposte e assunzioni») può farlo.', 403); }
    elseif (!hr_puo_gestire($u)) errore('Non hai i permessi.', 403);
    if ($az_ === 'firmata' && $L['genere'] !== 'assunzione') errore('Solo la lettera di assunzione si segna firmata.');
    if (in_array($az_, ['accettata', 'rifiutata'], true) && $L['genere'] !== 'proposta') errore('Solo la proposta si accetta o rifiuta.');
    $nuovo = $T[$az_][1]; $pdo = db(); $pdo->beginTransaction();
    $set = 'stato = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ?'; $par = [$nuovo, $u['username']];
    if ($az_ === 'autorizza') { $set .= ', autorizzata_da = ?, autorizzata_il = UTC_TIMESTAMP()'; $par[] = $u['username']; }
    if (in_array($nuovo, ['bozza'], true)) $set .= ", autorizzata_da = '', autorizzata_il = NULL";
    if (in_array($az_, ['accettata', 'rifiutata', 'firmata'], true)) $set .= ', esito_il = UTC_TIMESTAMP()';
    $pdo->prepare("UPDATE str_hr_lettere SET $set WHERE id = ?")->execute(array_merge($par, [$L['id']]));
    hr_storico('lettera', (int)$L['id'], $nuovo, $nota, $u['username']);
    $L = hr_lettera_carica((int)$L['id']); $D = json_decode((string)$L['dati'], true) ?: [];
    if ($az_ === 'rifiutata' && $L['candidato_id']) $pdo->prepare("UPDATE str_hr_candidati SET stato = 'ritirato' WHERE id = ?")->execute([$L['candidato_id']]);
    if ($az_ === 'firmata') {
        // documento «assunzione» nella scheda del dipendente con la lettera allegata; il potenziale diventa in forza
        $tp = $pdo->query("SELECT id FROM str_doc_tipi WHERE azienda_id = $az AND speciale = 'assunzione' LIMIT 1")->fetchColumn();
        $ccnlNome = (string)$pdo->query('SELECT nome FROM str_ccnl WHERE id = ' . (int)$L['ccnl_id'])->fetchColumn();
        $tc = ($D['durata'] ?? '') === 'indeterminato' ? 'indeterminato' : (stripos($ccnlNome, 'agric') !== false ? 'otd' : 'determinato');
        if ($tp) { $docNuovo = dpers_scrivi(0, ['dipendente_id' => (int)$L['dipendente_id'], 'tipo_id' => (int)$tp, 'data' => ($D['decorrenza'] ?? '') ?: null, 'scadenza' => ($D['scadenza'] ?? '') ?: null, 'tipo_contratto' => $tc,
                'ccnl_livello_id' => $L['ccnl_livello_id'], 'note' => 'Lettera di assunzione ' . hr_numero($L), 'origine' => 'selezione'], $u['username']);
            $doc = $docNuovo; $pdo->prepare('UPDATE str_hr_lettere SET doc_id = ? WHERE id = ?')->execute([$doc, $L['id']]);
            $f = hr_docx(hr_blocchi($L, hr_firma($L), true), hr_intest($L)); hr_allegato_salva('str_dipdoc', $doc, $f, hr_nome_file($L, 'docx'), 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', $u['username']); @unlink($f); }
        $pdo->prepare("UPDATE dipendenti SET stato = 'in_forza', aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ? AND stato <> 'in_forza'")->execute([$u['username'], $L['dipendente_id']]);
        str_dip_stati_aggiorna($az, (int)$L['dipendente_id'], $u['username'] . ' (date del contratto)');   // con la decorrenza futura: assunzione programmata
        if ($L['candidato_id']) $pdo->prepare("UPDATE str_hr_candidati SET stato = 'assunto' WHERE id = ?")->execute([$L['candidato_id']]);
        if ($L['richiesta_id']) { $r = $pdo->query('SELECT * FROM str_hr_richieste WHERE id = ' . (int)$L['richiesta_id'])->fetch();
            $assunti = (int)$pdo->query("SELECT COUNT(*) FROM str_hr_candidati WHERE richiesta_id = {$r['id']} AND stato = 'assunto'")->fetchColumn();
            if ($r && $r['stato'] !== 'chiusa' && ($r['tipo'] === 'cv' || $assunti >= (int)$r['posti'])) { $pdo->prepare("UPDATE str_hr_richieste SET stato = 'chiusa', aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?")->execute([$u['username'], $r['id']]);
                hr_storico('richiesta', (int)$r['id'], 'chiusa', 'Assunto: ' . strtr('{{lavoratore}}', hr_segnaposto($L)), $u['username']); } }
    }
    $pdo->commit();
    $cfg = hr_cfg($az);
    if ($az_ === 'chiedi') hr_avvisa($cfg['emailAutorizzazioni'], 'Da autorizzare: ' . ($L['genere'] === 'proposta' ? 'proposta' : 'lettera') . ' di assunzione ' . hr_numero($L), strtr('{{lavoratore}} · CCNL {{ccnl}} · {{mansione}}', hr_segnaposto($L)) . "\nRichiesta da " . ($u['nome'] ?? $u['username']) . ($nota !== '' ? "\nNota: $nota" : '') . "\nApri: Personale → Selezione e assunzioni");
    registra('hr_lettera_stato', hr_numero($L) . ": $nuovo");
    json_out(['ok' => true, 'stato' => $nuovo]);

case 'hr_lettera_invia':
    // invio al candidato: email con la lettera in Word, oppure WhatsApp con il link al documento (valido 30 giorni)
    $u = richiedi(); if (!hr_puo_gestire($u)) errore('Non hai i permessi.', 403); str_richiedi(); $in = input(); $L = hr_lettera_carica((int)($in['id'] ?? 0)); ev_url_salva();
    if (!in_array($L['stato'], ['autorizzata', 'inviata'], true)) errore('Prima serve l\'autorizzazione del datore di lavoro.');
    $d = db()->query('SELECT * FROM v_dipendenti_strade WHERE id = ' . (int)$L['dipendente_id'])->fetch(); $sp = hr_segnaposto($L); $canale = ($in['canale'] ?? '') === 'whatsapp' ? 'whatsapp' : 'email';
    $tok = $L['token'] && $L['token_scade'] > gmdate('Y-m-d H:i:s') ? $L['token'] : bin2hex(random_bytes(20));
    db()->prepare('UPDATE str_hr_lettere SET token = ?, token_scade = UTC_TIMESTAMP() + INTERVAL 30 DAY WHERE id = ?')->execute([$tok, $L['id']]);
    $link = ev_url() . 'api.php?a=hr_doc&t=' . $tok;
    $cosa = $L['genere'] === 'proposta' ? 'la proposta di assunzione' : 'la lettera di assunzione';
    $testo = "Buongiorno {$sp['{{lavoratore}}']},\nle inviamo $cosa di {$sp['{{azienda}}']}" . ($L['genere'] === 'proposta' && $sp['{{validita}}'] ? ", valida fino al {$sp['{{validita}}']}" : '') . ".\nPuò leggerla e stamparla qui: $link\nPer qualsiasi domanda contatti l'ufficio personale.";
    $dest = '';
    if ($canale === 'email') {
        $dest = trim((string)($in['email'] ?? '')) ?: trim((string)$d['email']); if (!filter_var($dest, FILTER_VALIDATE_EMAIL)) errore('Manca l\'email del candidato (scrivila nell\'anagrafica).');
        $f = hr_docx(hr_blocchi($L, hr_firma($L), $L['genere'] === 'assunzione'), hr_intest($L));
        try { invia_email($dest, ($L['genere'] === 'proposta' ? 'Proposta di assunzione' : 'Lettera di assunzione') . ' - ' . $sp['{{azienda}}'], $testo, [['nome' => hr_nome_file($L, 'docx'), 'path' => $f, 'mime' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document']], filter_var($u['email'] ?? '', FILTER_VALIDATE_EMAIL) ? $u['email'] : ''); }
        finally { @unlink($f); }
    } else { $dest = ev_telefono((string)($in['telefono'] ?? '') ?: (string)$d['telefono']); if ($dest === '') errore('Manca il cellulare del candidato (scrivilo nell\'anagrafica).'); }
    $pdo = db();
    $pdo->prepare("UPDATE str_hr_lettere SET stato = 'inviata', inviata_il = UTC_TIMESTAMP(), inviata_a = ?, inviata_da = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?")->execute([($canale === 'email' ? '' : 'WhatsApp ') . $dest, $u['username'], $u['username'], $L['id']]);
    hr_storico('lettera', (int)$L['id'], 'inviata', ($canale === 'email' ? 'Email a ' : 'WhatsApp a ') . $dest, $u['username']);
    // la proposta inviata va anche tra i documenti del candidato
    if ($L['genere'] === 'proposta' && !$L['doc_id']) { $tp = $pdo->query('SELECT id FROM str_doc_tipi WHERE azienda_id = ' . AZ() . " AND speciale = 'proposta' LIMIT 1")->fetchColumn(); $D = json_decode((string)$L['dati'], true) ?: [];
        if ($tp) { $docNuovo = dpers_scrivi(0, ['dipendente_id' => (int)$L['dipendente_id'], 'tipo_id' => (int)$tp, 'data' => gmdate('Y-m-d'), 'scadenza' => ($D['validita'] ?? '') ?: null, 'ccnl_livello_id' => $L['ccnl_livello_id'],
                'note' => 'Proposta ' . hr_numero($L), 'origine' => 'selezione'], $u['username']);
            $doc = $docNuovo; $pdo->prepare('UPDATE str_hr_lettere SET doc_id = ? WHERE id = ?')->execute([$doc, $L['id']]);
            $f = hr_docx(hr_blocchi($L, hr_firma($L), false), hr_intest($L)); hr_allegato_salva('str_dipdoc', $doc, $f, hr_nome_file($L, 'docx'), 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', $u['username']); @unlink($f); } }
    registra('hr_lettera_invia', hr_numero($L) . " $canale $dest");
    json_out(['ok' => true, 'link' => $link, 'whatsapp' => $canale === 'whatsapp' ? 'https://wa.me/' . $dest . '?text=' . rawurlencode($testo) : '']);

case 'hr_lettera_stampa':
case 'hr_lettera_word':
case 'hr_pacchetto':
    $u = richiedi(); if (!hr_vede_lettere($u)) errore('Non hai accesso.', 403); str_richiedi(); $L = hr_lettera_carica((int)($_GET['id'] ?? 0));
    $B = hr_blocchi($L, hr_firma($L), $L['genere'] === 'assunzione'); $bozza = in_array($L['stato'], ['bozza', 'da_autorizzare'], true);
    if ($a === 'hr_lettera_stampa') { header('Content-Type: text/html; charset=utf-8'); header('X-Content-Type-Options: nosniff'); echo hr_html($L, $B, $bozza); exit; }
    $f = hr_docx($B, hr_intest($L));
    if ($a === 'hr_lettera_word') { header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document'); header('Content-Disposition: attachment; filename="' . hr_nome_file($L, 'docx') . '"');
        header('Content-Length: ' . filesize($f)); readfile($f); @unlink($f); exit; }
    // pacchetto dell'assunzione: lettera con i moduli di testo (Word) + moduli in PDF
    $zf = tempnam(sys_get_temp_dir(), 'hrz'); $z = new ZipArchive(); if ($z->open($zf, ZipArchive::OVERWRITE) !== true) errore('Impossibile creare il pacchetto.', 500);
    $z->addFile($f, hr_nome_file($L, 'docx'));
    foreach (hr_moduli($L) as $i => $m) { $mf = hr_modulo_file($m); if ($mf && is_file($mf['path'])) $z->addFile($mf['path'], sprintf('%02d_', $i + 1) . preg_replace('/[^A-Za-z0-9]+/', '_', $m['nome']) . '.' . (pathinfo($mf['nome'], PATHINFO_EXTENSION) ?: 'pdf')); }
    $z->close(); @unlink($f);
    header('Content-Type: application/zip'); header('Content-Disposition: attachment; filename="' . preg_replace('/\.docx$/', '.zip', hr_nome_file($L, 'docx')) . '"'); header('Content-Length: ' . filesize($zf)); readfile($zf); @unlink($zf); exit;

case 'hr_doc':
    // documento per il candidato (link inviato per email o WhatsApp): pagina stampabile, senza accesso al programma
    $t = (string)($_GET['t'] ?? ''); if (!preg_match('/^[a-f0-9]{40}$/', $t)) { http_response_code(404); exit('Link non valido.'); }
    $st = db()->prepare('SELECT * FROM str_hr_lettere WHERE token = ? AND token_scade > UTC_TIMESTAMP()'); $st->execute([$t]); $L = $st->fetch();
    if (!$L || $L['stato'] === 'annullata') { http_response_code(404); header('Content-Type: text/plain; charset=utf-8'); exit('Link scaduto o non più valido: contatti l\'ufficio personale.'); }
    header('Content-Type: text/html; charset=utf-8'); header('X-Content-Type-Options: nosniff'); header('X-Robots-Tag: noindex');
    echo hr_html($L, hr_blocchi($L, hr_firma($L), $L['genere'] === 'assunzione'), false); exit;

case 'hr_modulo_file':
    $u = richiedi(); if (!puo($u, 'str_hr')) errore('Non hai accesso.', 403); str_richiedi();
    $m = db()->query('SELECT * FROM str_hr_modelli WHERE id = ' . (int)($_GET['id'] ?? 0) . ' AND azienda_id = ' . AZ())->fetch(); if (!$m) errore('Modulo non trovato.', 404);
    $f = hr_modulo_file($m); if (!$f || !is_file($f['path'])) errore('Il modulo non ha un file.', 404);
    header('Content-Type: ' . $f['mime']); header('Content-Disposition: inline; filename="' . preg_replace('/[^A-Za-z0-9._-]+/', '_', $f['nome']) . '"'); header('Content-Length: ' . filesize($f['path'])); readfile($f['path']); exit;

case 'hr_modello':
    $u = richiedi(); if (!puo($u, 'str_hr')) errore('Non hai accesso.', 403); str_richiedi();
    $m = db()->query('SELECT * FROM str_hr_modelli WHERE id = ' . (int)($_GET['id'] ?? 0) . ' AND azienda_id = ' . AZ())->fetch(); if (!$m) errore('Modello non trovato.', 404);
    json_out(['modello' => ['id' => (int)$m['id'], 'genere' => $m['genere'], 'nome' => $m['nome'], 'ccnl' => array_map('intval', array_filter(explode(',', $m['ccnl']))), 'sempre' => (int)$m['sempre'], 'attivo' => (int)$m['attivo'],
        'contenuto' => json_decode((string)$m['contenuto'], true) ?: [], 'fileSistema' => (json_decode((string)$m['contenuto'], true) ?: [])['file'] ?? '', 'aggiornato' => $m['aggiornato'], 'aggiornatoDa' => $m['aggiornato_da']]]);

case 'hr_modello_salva':
    $u = richiedi(); if (!hr_puo_gestire($u)) errore('Non hai i permessi.', 403); str_richiedi(); $in = input(); $id = (int)($in['id'] ?? 0); $az = AZ();
    $gen = in_array($in['genere'] ?? '', ['proposta', 'assunzione', 'modulo'], true) ? $in['genere'] : errore('Tipo di modello non valido.');
    $ccnl = array_values(array_unique(array_filter(array_map('intval', (array)($in['ccnl'] ?? [])))));
    if ($ccnl && (int)db()->query("SELECT COUNT(*) FROM str_ccnl WHERE azienda_id = $az AND id IN (" . implode(',', $ccnl) . ')')->fetchColumn() !== count($ccnl)) errore('CCNL non validi.');
    $c = ['genere' => $gen, 'nome' => testo($in['nome'] ?? '', 150, true, 'Nome'), 'ccnl' => implode(',', $ccnl), 'contenuto' => json_encode(hr_contenuto_valido($in['contenuto'] ?? []), JSON_UNESCAPED_UNICODE),
        'sempre' => empty($in['sempre']) ? 0 : 1, 'ordine' => (int)($in['ordine'] ?? 0), 'attivo' => empty($in['attivo']) ? 0 : 1];
    if ($id) { della_azienda('str_hr_modelli', $id, 'Modello'); $sets = implode(', ', array_map(fn($k) => "$k = ?", array_keys($c))); db()->prepare("UPDATE str_hr_modelli SET $sets, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?")->execute(array_merge(array_values($c), [$u['username'], $id])); }
    else { db()->prepare('INSERT INTO str_hr_modelli (azienda_id, ' . implode(', ', array_keys($c)) . ', aggiornato, aggiornato_da) VALUES (?, ' . str_repeat('?, ', count($c)) . 'UTC_TIMESTAMP(), ?)')->execute(array_merge([$az], array_values($c), [$u['username']])); $id = (int)db()->lastInsertId(); }
    registra('hr_modello_salva', "$gen " . $c['nome']);
    json_out(['ok' => true, 'id' => $id]);

case 'hr_modello_elimina':
    $u = richiedi(); if (!hr_puo_gestire($u)) errore('Non hai i permessi.', 403); str_richiedi(); $id = (int)(input()['id'] ?? 0); della_azienda('str_hr_modelli', $id, 'Modello');
    if (db()->query("SELECT 1 FROM str_hr_lettere WHERE modello_id = $id")->fetch() || db()->query("SELECT 1 FROM str_hr_lettere WHERE moduli LIKE " . db()->quote("%$id%") . " LIMIT 1")->fetch()) { db()->prepare('UPDATE str_hr_modelli SET attivo = 0 WHERE id = ?')->execute([$id]); json_out(['ok' => true, 'disattivato' => 1]); }
    elimina_allegati('str_hr_modello', $id); db()->prepare('DELETE FROM str_hr_modelli WHERE id = ?')->execute([$id]);
    json_out(['ok' => true]);

case 'hr_cfg_salva':
    $u = richiedi(); if (!hr_puo_gestire($u)) errore('Non hai i permessi.', 403); str_richiedi(); $in = input(); $az = AZ(); $c = hr_cfg($az);
    foreach (['aziendaNome' => 120, 'aziendaDati' => 2000, 'rappresentante' => 120, 'luogo' => 80] as $k => $max) $c[$k] = testo($in[$k] ?? '', $max, true, $k);
    foreach (['emailPersonale', 'emailAutorizzazioni'] as $k) { $em = array_filter(array_map('trim', explode(',', (string)($in[$k] ?? '')))); foreach ($em as $x) if (!filter_var($x, FILTER_VALIDATE_EMAIL)) errore("Email non valida: $x"); $c[$k] = implode(', ', $em); }
    $c['validitaGiorni'] = max(1, min(90, (int)($in['validitaGiorni'] ?? 7)));
    hr_cfg_salva($az, $c); registra('hr_cfg', 'impostazioni selezione');
    json_out(['ok' => true, 'config' => $c]);

case 'str_campi_sensibili_salva':
    $u = pers_richiedi('str_personale', 'M');
    if (!puo($u, 'str_dip_sensibili')) errore('Solo chi vede i dati sensibili decide quali campi lo sono.', 403);
    $v = array_values(array_intersect(array_keys(STR_DIP_CAMPI), (array)(input()['campi'] ?? [])));
    db()->prepare('INSERT INTO impostazioni (chiave, valore) VALUES (?, ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)')->execute(['str_campi_sensibili_' . AZ(), json_encode($v)]);
    registra('str_campi_sensibili', implode(', ', $v));
    json_out(['ok' => true]);

case 'str_doctipo_elimina':
    $u = pers_richiedi('str_personale', 'M');
    $id = (int)(input()['id'] ?? 0); della_azienda('str_doc_tipi', $id, 'Tipo');
    verifica_eliminabile('doc_tipi_personale', $id, 'il tipo di documento', 'disattivalo invece di eliminarlo');
    doc_tipo_elimina('personale', $id);
    json_out(['ok' => true]);

case 'str_perstab_salva':
    // valori delle tabelle (mansioni, taglie, cittadinanze, …), alloggi, CCNL con livelli
    $u = pers_richiedi('str_personale', 'M');
    $in = input(); $cosa = (string)($in['cosa'] ?? ''); $id = (int)($in['id'] ?? 0); $az = AZ();
    if ($cosa === 'tabella') {
        $tipo = (string)($in['tipo'] ?? ''); if (!isset(STR_TABELLE_PERS[$tipo])) errore('Tabella non valida.');
        $v = testo($in['valore'] ?? '', 150, true, 'Valore'); $cod = strtoupper(testo($in['codice'] ?? '', 20, false, 'Codice'));
        $st = db()->prepare('SELECT id FROM str_tabelle WHERE azienda_id = ? AND tipo = ? AND valore = ? AND id <> ?'); $st->execute([$az, $tipo, $v, $id]); if ($st->fetch()) errore('Valore già presente.');
        if ($id) { della_azienda('str_tabelle', $id, 'Valore'); db()->prepare('UPDATE str_tabelle SET valore = ?, codice = ?, attivo = ? WHERE id = ?')->execute([$v, $cod, empty($in['attivo']) ? 0 : 1, $id]); }
        else { db()->prepare('INSERT INTO str_tabelle (azienda_id, tipo, valore, codice, ordine) VALUES (?, ?, ?, ?, (SELECT COALESCE(MAX(x.ordine), 0) + 1 FROM str_tabelle x WHERE x.azienda_id = ? AND x.tipo = ?))')->execute([$az, $tipo, $v, $cod, $az, $tipo]); $id = (int)db()->lastInsertId(); }
        // cittadinanza: lingua dell'app (indicata, oppure proposta dal nome per una cittadinanza nuova)
        if ($tipo === 'cittadinanza') { $lg = array_key_exists('lingua', $in) ? (string)$in['lingua'] : (app_lingua_indovina($v) ?? '');
            if ($lg !== '' && !isset(LINGUE[$lg])) errore('Lingua non valida.');
            if ($lg === '') db()->prepare('DELETE FROM cittadinanze_lingue WHERE cittadinanza_id = ?')->execute([$id]);
            else db()->prepare('INSERT INTO cittadinanze_lingue (cittadinanza_id, lingua) VALUES (?, ?) ON DUPLICATE KEY UPDATE lingua = VALUES(lingua)')->execute([$id, $lg]); }
    } elseif ($cosa === 'alloggio') {
        $c = [testo($in['nome'] ?? '', 100, true, 'Nome'), testo($in['indirizzo'] ?? '', 200, false, 'Indirizzo'), ($p = (int)($in['posti'] ?? 0)) > 0 ? $p : null, testo($in['note'] ?? '', 4000, false, 'Note'), empty($in['attivo']) ? 0 : 1];
        if ($id) { della_azienda('str_alloggi', $id, 'Alloggio'); db()->prepare('UPDATE str_alloggi SET nome = ?, indirizzo = ?, posti = ?, note = ?, attivo = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute(array_merge($c, [$u['username'], $id])); }
        else { db()->prepare('INSERT INTO str_alloggi (nome, indirizzo, posti, note, attivo, aggiornato, aggiornato_da, azienda_id) VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?, ?)')->execute(array_merge($c, [$u['username'], $az])); $id = (int)db()->lastInsertId(); }
    } elseif ($cosa === 'ccnl') {
        $c = [testo($in['nome'] ?? '', 100, true, 'Nome'), testo($in['variante'] ?? '', 60, false, 'Variante'), testo($in['note'] ?? '', 4000, false, 'Note'), empty($in['attivo']) ? 0 : 1];
        $pdo = db(); $pdo->beginTransaction();
        if ($id) { della_azienda('str_ccnl', $id, 'CCNL'); $pdo->prepare('UPDATE str_ccnl SET nome = ?, variante = ?, note = ?, attivo = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute(array_merge($c, [$u['username'], $id])); }
        else { $pdo->prepare('INSERT INTO str_ccnl (nome, variante, note, attivo, aggiornato, aggiornato_da, azienda_id) VALUES (?, ?, ?, ?, UTC_TIMESTAMP(), ?, ?)')->execute(array_merge($c, [$u['username'], $az])); $id = (int)$pdo->lastInsertId(); }
        $tenuti = [];
        foreach ((array)($in['livelli'] ?? []) as $i => $l) { $lv = testo($l['livello'] ?? '', 40, false, 'Livello'); $q = testo($l['qualifica'] ?? '', 80, false, 'Qualifica'); if ($lv === '' && $q === '') continue;
            $lid = (int)($l['id'] ?? 0);
            if ($lid) { $pdo->prepare('UPDATE str_ccnl_livelli SET livello = ?, qualifica = ?, descrizione = ?, ordine = ? WHERE id = ? AND ccnl_id = ?')->execute([$lv, $q, testo($l['descrizione'] ?? '', 200, false, 'Descrizione'), $i, $lid, $id]); }
            else { $pdo->prepare('INSERT INTO str_ccnl_livelli (ccnl_id, livello, qualifica, descrizione, ordine) VALUES (?, ?, ?, ?, ?)')->execute([$id, $lv, $q, testo($l['descrizione'] ?? '', 200, false, 'Descrizione'), $i]); $lid = (int)$pdo->lastInsertId(); }
            $tenuti[] = $lid; }
        $via = $pdo->prepare('SELECT l.id FROM str_ccnl_livelli l WHERE l.ccnl_id = ?' . ($tenuti ? ' AND l.id NOT IN (' . implode(',', $tenuti) . ')' : '')); $via->execute([$id]);
        foreach ($via->fetchAll(PDO::FETCH_COLUMN) as $lid) { if ((int)$pdo->query("SELECT COUNT(*) FROM v_str_dip_doc WHERE ccnl_livello_id = $lid")->fetchColumn()) errore('Un livello tolto è usato in alcune assunzioni: non si può togliere.'); $pdo->exec("DELETE FROM str_ccnl_livelli WHERE id = $lid"); }
        $pdo->commit();
    } else errore('Richiesta non valida.');
    registra('str_perstab_salva', "$cosa $id");
    json_out(['ok' => true, 'id' => $id]);

case 'str_perstab_elimina':
    $u = pers_richiedi('str_personale', 'M');
    $in = input(); $id = (int)($in['id'] ?? 0); $t = ['tabella' => 'str_tabelle', 'alloggio' => 'str_alloggi', 'ccnl' => 'str_ccnl'][$in['cosa'] ?? ''] ?? errore('Richiesta non valida.');
    della_azienda($t, $id, 'Elemento');
    if ($t === 'str_tabelle' && (int)db()->query("SELECT COUNT(*) FROM dipendenti WHERE azienda_id = " . AZ() . " AND FIND_IN_SET($id, dettagli_mansione)")->fetchColumn()) errore('Il valore è usato nei dettagli mansione di alcuni dipendenti.');
    verifica_eliminabile($t, $id, 'l\'elemento', 'disattivalo invece di eliminarlo');
    if ($t === 'str_ccnl') elimina_allegati('str_ccnl', $id);
    db()->prepare("DELETE FROM $t WHERE id = ?")->execute([$id]);
    json_out(['ok' => true]);

case 'str_cantiere_elimina':
    $u = str_richiedi('str_cantieri', 'M');
    $k = str_cantiere_visibile($u, (int)(input()['id'] ?? 0));
    verifica_eliminabile('cantieri', (int)$k['id'], 'il cantiere', 'segnalo come non attivo');
    elimina_allegati('str_cantiere', (int)$k['id']);
    db()->prepare('DELETE FROM cantieri WHERE id = ?')->execute([$k['id']]);
    registra('str_cantiere_elimina', $k['codice']);
    json_out(['ok' => true]);


/* ================= acquisti: fornitori e articoli (tutte le divisioni dell'azienda) ================= */
case 'anag_dati':
    $u = richiedi_acq('L');
    $az = AZ();
    $mod = puo($u, acq_funzione(), 'M');
    $prezzi = $mod || puo($u, 'rda_prezzi');
    $cont = [];
    foreach (db()->query("SELECT * FROM contatti WHERE tipo = 'fornitore' ORDER BY ordine, id") as $c)
        $cont[(int)$c['ref_id']][] = ['nome' => $c['nome'], 'ruolo' => $c['ruolo'], 'email' => $c['email'], 'telefono' => $c['telefono'], 'scopi' => array_values(array_filter(explode(',', $c['scopi']))), 'note' => $c['note']];
    $forn = [];
    $st = db()->prepare("SELECT f.*, (SELECT COUNT(*) FROM allegati a WHERE a.tipo = 'str_fornitore' AND a.ref_id = f.id) n_all, (SELECT COUNT(*) FROM articoli_fornitori x WHERE x.fornitore_id = f.id) n_art
        FROM fornitori f WHERE f.azienda_id = ? AND " . in_div('fornitori', 'f') . " ORDER BY f.ragione_sociale"); $st->execute([$az]); $AMMF = amm_json($az, 'fornitore_id'); $DIVF = anag_div_mappa('fornitori');
    foreach ($st as $f) $forn[] = ['id' => (int)$f['id'], 'nome' => $f['ragione_sociale'], 'partitaIva' => $f['partita_iva'], 'codiceFiscale' => $f['codice_fiscale'], 'indirizzo' => $f['indirizzo'],
        'cap' => $f['cap'], 'citta' => $f['citta'], 'provincia' => $f['provincia'], 'email' => $f['email'], 'pec' => $f['pec'], 'telefono' => $f['telefono'], 'iban' => $f['iban'],
        'categorie' => $f['categorie'], 'tipi' => array_map('intval', array_values(array_filter(explode(',', $f['tipi'])))), 'note' => $f['note'] ?? '', 'attivo' => (int)$f['attivo'],
        'nAllegati' => (int)$f['n_all'], 'nArticoli' => (int)$f['n_art'], 'contatti' => $cont[(int)$f['id']] ?? [], 'divisioni' => $DIVF[(int)$f['id']] ?? [], 'amm' => $AMMF[(int)$f['id']] ?? null];
    $af = [];
    $st = db()->prepare('SELECT x.* FROM articoli_fornitori x JOIN articoli a ON a.id = x.articolo_id WHERE a.azienda_id = ? ORDER BY x.preferito DESC, x.id'); $st->execute([$az]);
    foreach ($st as $x) $af[(int)$x['articolo_id']][] = ['fornitoreId' => (int)$x['fornitore_id'], 'codice' => $x['codice'], 'descrizione' => $x['descrizione'], 'preferito' => (int)$x['preferito'], 'note' => $x['note']];
    // prezzi (solo consultazione): listini dei fornitori in vigore oggi e ultimo prezzo d'acquisto da Project
    $PZ = []; $UA = [];
    if ($prezzi) {
        $oggi = gmdate('Y-m-d');
        $st = db()->prepare("SELECT r.articolo_id, h.fornitore_id, r.prezzo, r.um, h.id lid, h.oggetto nome, h.data valido_dal, h.data_fine valido_al FROM md_righe r JOIN md_teste h ON h.id = r.testa_id JOIN md_tipi t ON t.id = h.tipo_id
            WHERE h.azienda_id = ? AND t.codice = 'LIF' AND h.stato = 'autorizzato' AND h.data <= ? AND (h.data_fine IS NULL OR h.data_fine >= ?) ORDER BY h.data DESC, h.id DESC");   // v213: listini LIF autorizzati
        $st->execute([$az, $oggi, $oggi]);
        foreach ($st as $x) { $k = (int)$x['articolo_id']; $f = (int)$x['fornitore_id']; if (isset($PZ[$k][$f])) continue;
            $PZ[$k][$f] = ['fornitoreId' => $f, 'prezzo' => (float)$x['prezzo'], 'um' => $x['um'], 'listinoId' => (int)$x['lid'], 'listino' => $x['nome'], 'dal' => $x['valido_dal'], 'al' => $x['valido_al']]; }
        $st = db()->prepare('SELECT u.* FROM articoli_ultimo_acquisto u JOIN articoli a ON a.id = u.articolo_id WHERE a.azienda_id = ?'); $st->execute([$az]);
        foreach ($st as $x) $UA[(int)$x['articolo_id']][] = ['fornitoreId' => (int)$x['fornitore_id'], 'prezzo' => (float)$x['prezzo'], 'data' => $x['data']];
    }
    $art = [];
    $st = db()->prepare("SELECT a.*, t.categoria, t.codice tcod, (SELECT COUNT(*) FROM allegati x WHERE x.tipo = 'art_tecnica' AND x.ref_id = a.id) n_tec, (SELECT COUNT(*) FROM allegati x WHERE x.tipo = 'art_sicurezza' AND x.ref_id = a.id) n_sic
        FROM articoli a JOIN articoli_tipi t ON t.id = a.tipo_id WHERE a.azienda_id = ? AND " . in_div('articoli', 'a') . " ORDER BY a.codice"); $st->execute([$az]); $AMMA = art_amm_json($az); $DIVA = anag_div_mappa('articoli');
    foreach ($st as $a) $art[] = ['id' => (int)$a['id'], 'codice' => $a['codice'], 'descrizione' => $a['descrizione'], 'um' => $a['um'], 'categoria' => $a['categoria'], 'note' => $a['note'] ?? '',
        'contoId' => (int)($a['conto_id'] ?? 0), 'attivo' => (int)$a['attivo'], 'dpi' => $a['tcod'] === 'DPI' ? 1 : 0, 'tipoId' => (int)$a['tipo_id'], 'movimenta' => (int)$a['movimenta'], 'descrizioneEstesa' => $a['descrizione_estesa'] ?? '', 'nTecnica' => (int)$a['n_tec'], 'nSicurezza' => (int)$a['n_sic'], 'fornitori' => $af[(int)$a['id']] ?? [], 'prezziFornitori' => array_values($PZ[(int)$a['id']] ?? []), 'ultimiAcquisti' => $UA[(int)$a['id']] ?? [], 'divisioni' => $DIVA[(int)$a['id']] ?? [], 'amm' => $AMMA[(int)$a['id']] ?? null];
    $d = divisione_corrente();
    $conti = [];
    if (($d['codice'] ?? '') === 'facility') { $st = db()->prepare('SELECT id, codice, descrizione, tipo, attivo FROM piano_conti WHERE azienda_id = ? ORDER BY codice'); $st->execute([$az]);
        $conti = array_map(fn($c) => ['id' => (int)$c['id'], 'codice' => $c['codice'], 'descrizione' => $c['descrizione'], 'tipo' => $c['tipo'], 'attivo' => (int)$c['attivo']], $st->fetchAll()); }
    json_out(['divisioniAzienda' => divisioni_azienda($az), 'divisioneId' => (int)($d['id'] ?? 0), 'fornitori' => $forn, 'articoli' => $art, 'conti' => $conti, 'categorie' => CATEGORIE_ART,
        'tipiArticolo' => array_values(array_map(fn($t) => ['id' => (int)$t['id'], 'codice' => $t['codice'], 'nome' => $t['nome'], 'movimenta' => (int)$t['movimenta'], 'categoria' => $t['categoria']], art_tipi($az))), 'scopi' => SCOPI_CONTATTO, 'modifica' => $mod, 'prezzi' => $prezzi, 'divisione' => $d['codice'] ?? '',
        'tipiFornitore' => array_map(fn($t) => ['id' => (int)$t['id'], 'nome' => $t['nome'], 'attivo' => (int)$t['attivo']], db()->query('SELECT * FROM tipi_fornitore ORDER BY ordine, nome')->fetchAll())]);

case 'forn_tipi_salva':
    $u = richiedi_acq('M');
    $L = input()['tipi'] ?? [];
    if (!is_array($L)) errore('Dati non validi.');
    $o = 0;
    foreach ($L as $t) {
        $nome = testo($t['nome'] ?? '', 80, false, 'Tipologia'); $id = (int)($t['id'] ?? 0); $o += 10;
        if ($nome === '') continue;
        $st = db()->prepare('SELECT id FROM tipi_fornitore WHERE LOWER(nome) = LOWER(?) AND id <> ?'); $st->execute([$nome, $id]);
        if ($st->fetch()) errore("La tipologia \"$nome\" esiste già.");
        if ($id) db()->prepare('UPDATE tipi_fornitore SET nome = ?, attivo = ?, ordine = ? WHERE id = ?')->execute([$nome, empty($t['attivo']) ? 0 : 1, $o, $id]);
        else db()->prepare('INSERT INTO tipi_fornitore (nome, attivo, ordine) VALUES (?, 1, ?)')->execute([$nome, $o]);
    }
    registra('tipi_fornitore_salva', '');
    json_out(['ok' => true]);

case 'art_salva':
    $u = richiedi_acq('M');
    $in = input();
    $id = (int)($in['id'] ?? 0);
    $c = ['codice' => testo($in['codice'] ?? '', 40, true, 'Codice articolo'), 'descrizione' => testo($in['descrizione'] ?? '', 200, true, 'Descrizione'), 'um' => testo($in['um'] ?? '', 10, false, 'Unità di misura'),
        'note' => testo($in['note'] ?? '', 2000, false, 'Note'), 'attivo' => empty($in['attivo']) ? 0 : 1];
    // tipologia (tabellata) e «genera movimenti di magazzino» (di base quello della tipologia)
    $TA = array_column(art_tipi(AZ()), null, 'id'); $tp = $TA[(int)($in['tipoId'] ?? 0)] ?? null;
    if (!$tp) $tp = art_tipi(AZ())[art_tipo_codice((string)($in['categoria'] ?? 'materiale'), !empty($in['dpi']))];
    $c['tipo_id'] = (int)$tp['id']; $c['movimenta'] = array_key_exists('movimenta', $in) ? (empty($in['movimenta']) ? 0 : 1) : (int)$tp['movimenta'];
    if (array_key_exists('descrizioneEstesa', $in)) $c['descrizione_estesa'] = testo($in['descrizioneEstesa'] ?? '', 8000, false, 'Descrizione estesa') ?: null;
    $c['aggiornato'] = gmdate('Y-m-d H:i:s'); $c['aggiornato_da'] = $u['username'];
    $d = divisione_corrente();
    if (($d['codice'] ?? '') === 'facility' && array_key_exists('contoId', $in)) $c['conto_id'] = id_o_null('piano_conti', $in['contoId'] ?? 0, 'Voce di spesa');   // la voce di spesa è dell'analitica di Facility
    $st = db()->prepare('SELECT id FROM articoli WHERE codice = ? AND id <> ? AND azienda_id = ?'); $st->execute([$c['codice'], $id, AZ()]);
    if ($st->fetch()) errore("Il codice articolo {$c['codice']} esiste già.");
    $prezzi = puo($u, acq_funzione(), 'M') || puo($u, 'rda_prezzi');
    $F = [];
    foreach ((array)($in['fornitori'] ?? []) as $x) {
        if (!is_array($x) || !(int)($x['fornitoreId'] ?? 0)) continue;
        $fid = (int)$x['fornitoreId']; della_azienda('fornitori', $fid, 'Fornitore');
        if (isset($F[$fid])) errore('Lo stesso fornitore è indicato due volte: un fornitore, un codice.');
        $F[$fid] = ['codice' => testo($x['codice'] ?? '', 60, false, 'Codice del fornitore'), 'descrizione' => testo($x['descrizione'] ?? '', 200, false, 'Descrizione del fornitore'),
            'preferito' => empty($x['preferito']) ? 0 : 1, 'note' => testo($x['note'] ?? '', 255, false, 'Note')];   // solo la codifica: i prezzi sono nei listini dei fornitori
    }
    if (count(array_filter($F, fn($x) => $x['preferito'])) > 1) errore('Indica un solo fornitore preferito.');
    $pdo = db(); $pdo->beginTransaction();
    if ($id) {
        della_azienda('articoli', $id, 'Articolo');
        $sets = implode(', ', array_map(fn($k) => "$k = :$k", array_keys($c)));
        $pdo->prepare("UPDATE articoli SET $sets WHERE id = :id")->execute($c + ['id' => $id]);
    } else {
        $cols = implode(', ', array_keys($c)); $vals = implode(', ', array_map(fn($k) => ":$k", array_keys($c)));
        $pdo->prepare("INSERT INTO articoli ($cols, azienda_id) VALUES ($vals, :az)")->execute($c + ['az' => AZ()]);
        $id = (int)$pdo->lastInsertId();
    }
    if (isset($in['divisioni']) || empty($in['id'])) anag_div_salva('articoli', $id, $in['divisioni'] ?? [], AZ());
    $pdo->prepare('DELETE FROM articoli_fornitori WHERE articolo_id = ?')->execute([$id]);
    $ins = $pdo->prepare('INSERT INTO articoli_fornitori (articolo_id, fornitore_id, codice, descrizione, preferito, note) VALUES (?, ?, ?, ?, ?, ?)');
    foreach ($F as $fid => $x) $ins->execute([$id, $fid, $x['codice'], $x['descrizione'], $x['preferito'], $x['note']]);
    $pdo->commit();
    registra('articolo_salva', $c['codice']);
    json_out(['ok' => true, 'id' => $id]);

case 'art_elimina':
    $u = richiedi_acq('M');
    $id = (int)(input()['id'] ?? 0);
    della_azienda('articoli', $id, 'Articolo');
    verifica_eliminabile('articoli', $id, 'l\'articolo', 'disattivalo invece di eliminarlo');
    elimina_allegati('art_tecnica', $id); elimina_allegati('art_sicurezza', $id);
    db()->prepare('DELETE FROM articoli WHERE id = ?')->execute([$id]);
    registra('articolo_elimina', "articolo $id");
    json_out(['ok' => true]);

case 'all_elenco':
    // documenti di fornitori, articoli, elementi della divisione stradale, RdA
    $u = richiedi();
    $tipo = (string)($_GET['tipo'] ?? ''); $ref = (int)($_GET['ref'] ?? 0);
    $l = allegato_extra_liv($u, $tipo, $ref);
    if ($l === null) errore('Tipo di allegato non valido.');
    if ($l === 'N') errore('Non hai accesso a questi documenti.', 403);
    json_out(['allegati' => array_map('allegato_json', allegati_di($tipo, $ref)), 'modifica' => $l === 'M'] + all_tipi($tipo) + app_condivisione($u));

case 'appdoc_letture':
    richiedi_perm('app_condividi', 'L'); json_out(app_doc_letture((int)($_GET['id'] ?? 0)));

case 'all_tipo':
    // tipo di un allegato della programmazione o della prestazione: documento (nessun tipo) o foto dei lavori (prima, dopo, altre)
    $u = richiedi(); $in = input(); $a = db()->query('SELECT * FROM allegati WHERE id = ' . (int)($in['id'] ?? 0))->fetch(); if (!$a || !all_tipi($a['tipo'])) errore('Allegato non trovato.', 404);
    if (allegato_extra_liv($u, $a['tipo'], (int)$a['ref_id']) !== 'M') errore('Non hai i permessi.', 403);
    db()->prepare('UPDATE allegati SET categoria_id = ? WHERE id = ?')->execute([all_tipo_valido($a['tipo'], $in['tipoAllegato'] ?? 0), $a['id']]);
    registra('all_tipo', "allegato {$a['id']}"); json_out(['ok' => true]);

/* ================= richieste d'acquisto (RdA) ================= */
case 'rda_dati':
    $u = richiedi_perm('rda', 'L');
    $d = divisione_corrente(); $F = rda_flusso((int)$d['id']); $prezzi = rda_vede_prezzi($u, $F);
    [$w, $p] = rda_filtro($u);
    $st = db()->prepare("SELECT r.*, u.nome un, u.username uu, (SELECT COUNT(*) FROM md_righe x WHERE x.testa_id = r.testa_id) n_righe, (SELECT COUNT(*) FROM rda_messaggi m WHERE m.rda_id = r.id) n_msg
        FROM v_rda r JOIN utenti u ON u.id = r.richiedente_id WHERE r.azienda_id = ? AND r.divisione_id = ? AND $w ORDER BY r.anno DESC, r.numero DESC");
    $st->execute(array_merge([AZ(), $d['id']], $p));
    $R = $st->fetchAll();
    $date = [];
    if ($R) { $ids = implode(',', array_map(fn($r) => (int)$r['id'], $R));
        foreach (db()->query("SELECT rda_id, a_stato, MAX(ts) ts FROM rda_eventi WHERE rda_id IN ($ids) AND a_stato <> '' GROUP BY rda_id, a_stato") as $e) $date[(int)$e['rda_id']][$e['a_stato']] = $e['ts']; }
    $cl = rda_cantieri_label($R);
    $out = array_map(fn($r) => ['id' => (int)$r['id'], 'numero' => rda_numero($r), 'oggetto' => $r['oggetto'], 'richiedente' => $r['un'] ?: $r['uu'], 'richiedenteId' => (int)$r['richiedente_id'],
        'cantiere' => $cl[(int)$r['cantiere_id']] ?? '', 'cantiereId' => (int)($r['cantiere_id'] ?? 0), 'dataEsecuzione' => $r['data_esecuzione'] ?? '', 'stato' => $r['stato'], 'parziale' => (int)$r['parziale'],
        'dataPronto' => $r['data_pronto'] ?? '', 'creato' => $r['creato'], 'aggiornato' => $r['aggiornato'], 'nRighe' => (int)$r['n_righe'], 'nMsg' => (int)$r['n_msg'], 'date' => $date[(int)$r['id']] ?? (object)[],
        'tocca' => (bool)array_diff(rda_azioni($u, $r, $F), ['salva', 'annulla', 'messaggio', 'conferma_ritiro'])] + ($prezzi ? ['totale' => $r['totale'] === null ? null : (float)$r['totale']] : []), $R);
    // per la compilazione: cantieri, articoli, fornitori
    $cant = [];
    if ($d['codice'] === 'strade') { [$w2, $p2] = solo_area($u, 'k'); $st = db()->prepare("SELECT k.id, k.codice, k.descrizione, k.attivo FROM v_cantieri_strade k WHERE k.azienda_id = ? AND $w2 ORDER BY k.codice"); $st->execute(array_merge([AZ()], $p2));
        foreach ($st as $k) $cant[] = ['id' => (int)$k['id'], 'nome' => $k['codice'] . ' · ' . $k['descrizione'], 'attivo' => (int)$k['attivo']]; }
    else { [$w2, $p2] = filtro_area($u, 'k'); $st = db()->prepare("SELECT k.id, k.nome, k.codice_project, k.fine FROM v_cantieri_facility k WHERE $w2 ORDER BY k.nome"); $st->execute($p2);
        foreach ($st as $k) $cant[] = ['id' => (int)$k['id'], 'nome' => $k['nome'] . ($k['codice_project'] ? ' (' . $k['codice_project'] . ')' : ''), 'attivo' => !$k['fine'] || $k['fine'] >= date('Y-m-d', strtotime('-60 days')) ? 1 : 0]; }
    $st = db()->prepare("SELECT a.id, a.codice, a.descrizione, a.um, t.codice = 'DPI' dpi, a.attivo FROM articoli a JOIN articoli_tipi t ON t.id = a.tipo_id WHERE a.azienda_id = ? AND " . in_div('articoli', 'a') . ' ORDER BY a.codice'); $st->execute([AZ()]);
    $art = array_map(fn($a) => ['id' => (int)$a['id'], 'codice' => $a['codice'], 'descrizione' => $a['descrizione'], 'um' => $a['um'], 'dpi' => (int)$a['dpi'], 'attivo' => (int)$a['attivo']], $st->fetchAll());
    $st = db()->prepare('SELECT id, ragione_sociale, attivo FROM fornitori f WHERE azienda_id = ? AND ' . in_div('fornitori', 'f') . ' ORDER BY ragione_sociale'); $st->execute([AZ()]);
    $forn = array_map(fn($f) => ['id' => (int)$f['id'], 'nome' => $f['ragione_sociale'], 'attivo' => (int)$f['attivo']], $st->fetchAll());
    $RN = ruoli_div((int)$d['id']);
    json_out(['rda' => $out, 'cantieri' => $cant, 'articoli' => $art, 'fornitori' => $forn, 'stati' => STATI_RDA, 'puoCreare' => puo($u, 'rda', 'M'), 'prezzi' => $prezzi, 'utenteId' => (int)$u['id'],
        'flusso' => array_map(fn($x) => ['nome' => $x['nome'] ?? '', 'tipo' => $x['tipo'] ?? '', 'ruoli' => array_map(fn($c) => $RN[$c] ?? $c, $x['ruoli'] ?? []), 'sogliaMin' => $x['sogliaMin'] ?? null, 'sogliaMax' => $x['sogliaMax'] ?? null, 'approvatori' => $x['approvatori'] ?? 'uno'], $F)]);

case 'rda':
    $u = richiedi_perm('rda', 'L');
    $r = rda_visibile($u, (int)($_GET['id'] ?? 0));
    json_out(['rda' => rda_dettaglio($u, $r)]);

case 'rda_salva':
    // testata e righe della richiesta (in bozza, dal richiedente)
    $u = richiedi_perm('rda', 'M');
    $in = input();
    $id = (int)($in['id'] ?? 0);
    $d = divisione_corrente();
    $r = $id ? rda_visibile($u, $id) : null;
    if ($r && !in_array('salva', rda_azioni($u, $r, rda_flusso((int)$d['id'])), true)) errore('La richiesta non è più in bozza: non si modifica (usa la chat per le precisazioni).', 409);
    $cid = (int)($in['cantiereId'] ?? 0) ?: null; $area = $u['area_id'] === null ? null : (int)$u['area_id'];
    if ($cid) {
        if ($d['codice'] === 'strade') $area = str_cantiere_visibile($u, $cid)['area_id'];
        else { [$w, $p] = filtro_area($u, 'k'); $st = db()->prepare("SELECT k.area_id FROM v_cantieri_facility k WHERE k.id = ? AND $w"); $st->execute(array_merge([$cid], $p)); $k = $st->fetch();
            if (!$k) errore('Cantiere non trovato o non visibile.'); $area = $k['area_id']; }
    }
    $fp = (int)($in['fornitorePropId'] ?? 0) ?: null; if ($fp) della_azienda('fornitori', $fp, 'Fornitore');
    $c = ['oggetto' => testo($in['oggetto'] ?? '', 200, true, 'Oggetto'), 'descrizione' => testo($in['descrizione'] ?? '', 8000, false, 'Descrizione'),
        'data_esecuzione' => data_iso($in['dataEsecuzione'] ?? '', 'data di esecuzione'), 'cantiere_id' => $cid, 'area_id' => $area === null ? null : (int)$area,
        'fornitore_prop_id' => $fp, 'fornitore_prop' => $fp ? '' : testo($in['fornitoreProp'] ?? '', 200, false, 'Fornitore proposto')];
    $righe = [];
    foreach ((array)($in['righe'] ?? []) as $x) {
        if (!is_array($x)) continue;
        $aid = (int)($x['articoloId'] ?? 0) ?: null; $desc = testo($x['descrizione'] ?? '', 255, false, 'Descrizione della riga'); $um = testo($x['um'] ?? '', 10, false, 'Unità di misura');
        $q = $x['qta'] ?? ''; if ($desc === '' && !$aid && ($q === '' || $q === null)) continue;
        if ($aid) { $st = db()->prepare('SELECT descrizione, um FROM articoli WHERE id = ? AND azienda_id = ?'); $st->execute([$aid, AZ()]); $a = $st->fetch(); if (!$a) errore('Articolo non trovato.');
            if ($desc === '') $desc = $a['descrizione']; if ($um === '') $um = $a['um']; }
        if ($desc === '') errore('Ogni riga deve avere un articolo o una descrizione.');
        if (!is_numeric($q) || (float)$q <= 0 || (float)$q > 99999999) errore("Quantità non valida nella riga \"$desc\".");
        $righe[] = [$aid, $desc, $um, round((float)$q, 3), testo($x['note'] ?? '', 255, false, 'Note della riga')];
    }
    if (count($righe) > 300) errore('Troppe righe.');
    $pdo = db(); $pdo->beginTransaction();
    if ($id) {
        gen_scrivi('rda', $id, $c + ['aggiornato' => gmdate('Y-m-d H:i:s')], $u['username']);
    } else {
        $anno = (int)gmdate('Y');
        $num = gen_numero(AZ(), 'rda', $anno);
        $id = gen_scrivi('rda', 0, $c + ['azienda_id' => AZ(), 'divisione_id' => (int)$d['id'], 'anno' => $anno, 'numero' => $num, 'richiedente_id' => $u['id'], 'stato' => 'bozza'], $u['username']);
        rda_evento(['id' => $id], $u, 'creata', '', 'bozza');
    }
    md_righe_scrivi(rda_testa($id), array_map(fn($x) => ['articolo_id' => $x[0], 'descrizione' => $x[1], 'um' => $x[2], 'quantita' => $x[3], 'note' => $x[4]], $righe));   // v212: righe del motore dei documenti
    $pdo->commit();
    registra('rda_salva', "RdA $id");
    json_out(['ok' => true, 'id' => $id]);

case 'rda_magazzino_salva':
case 'rda_offerte_salva':
case 'rda_azione':
    $u = richiedi_perm('rda', 'M');
    $in = input();
    $r = rda_visibile($u, (int)($in['id'] ?? 0));
    $d = divisione_corrente(); $F = rda_flusso((int)$d['id']);
    $az = $a === 'rda_magazzino_salva' ? 'salva_magazzino' : ($a === 'rda_offerte_salva' ? 'salva_offerte' : (string)($in['azione'] ?? ''));
    if (!in_array($az, rda_azioni($u, $r, $F), true)) errore('Operazione non consentita in questo stato o per il tuo ruolo.', 403);
    $nota = testo($in['nota'] ?? '', 4000, false, 'Nota');
    $pdo = db(); $pdo->beginTransaction();
    $da = $r['stato']; $a2 = $da; $notif = []; $evId = 0;   // [destinatari, testo]
    $N = rda_numero($r);
    $acq = fn() => rda_utenti_ruoli((int)$r['divisione_id'], rda_ruoli_passo($F, 'preventivi'), $r['area_id']);
    $mag = fn() => rda_utenti_ruoli((int)$r['divisione_id'], rda_ruoli_passo($F, 'verifica'), $r['area_id']);
    $ric = [(int)$r['richiedente_id']];
    switch ($az) {
        case 'inserisci':
            $n = (int)$pdo->query('SELECT COUNT(*) FROM md_righe WHERE testa_id = ' . (int)$r['testa_id'])->fetchColumn();
            if (!$n) errore('Aggiungi almeno una riga.');
            if (!$r['data_esecuzione']) errore('Indica la data di esecuzione della lavorazione.');
            if (rda_ruoli_passo($F, 'verifica')) { $a2 = 'inserita'; $notif[] = [$mag(), "Nuova RdA $N da verificare in magazzino"]; }
            else { $a2 = 'da_acquistare'; $pdo->prepare('UPDATE md_righe SET qta_disp = 0 WHERE testa_id = ?')->execute([$r['testa_id']]); $notif[] = [$acq(), "Nuova RdA $N da acquistare"]; }
            break;
        case 'annulla':
            if ($da !== 'bozza' && $nota === '') errore('Scrivi il motivo dell\'annullamento.');
            $a2 = 'annullata'; $notif[] = [rda_coinvolti($r), "RdA $N annullata"];
            break;
        case 'rimanda_richiedente':
            if ($nota === '') errore('Scrivi cosa deve correggere il richiedente.');
            $a2 = 'bozza'; $notif[] = [$ric, "RdA $N rimandata dal magazzino: va corretta"];
            break;
        case 'salva_magazzino':
        case 'verifica':
            $disp = [];
            foreach ((array)($in['righe'] ?? []) as $x) $disp[(int)($x['id'] ?? 0)] = $x['qtaDisp'] ?? null;
            $st = $pdo->prepare('SELECT id, quantita qta, descrizione FROM md_righe WHERE testa_id = ?'); $st->execute([$r['testa_id']]);
            $tutto = true; $qualcosa = false; $up = $pdo->prepare('UPDATE md_righe SET qta_disp = ? WHERE id = ?');
            foreach ($st->fetchAll() as $x) {
                $v = $disp[(int)$x['id']] ?? null; $v = ($v === '' || $v === null) ? null : $v;
                if ($v !== null && (!is_numeric($v) || (float)$v < 0)) errore("Quantità disponibile non valida (\"{$x['descrizione']}\").");
                if ($v !== null && (float)$v > (float)$x['qta']) $v = $x['qta'];
                if ($az === 'verifica' && $v === null) errore("Indica la quantità disponibile per \"{$x['descrizione']}\" (0 se non c'è).");
                $up->execute([$v === null ? null : round((float)$v, 3), $x['id']]);
                if ($v !== null && (float)$v > 0) $qualcosa = true;
                if ($v === null || (float)$v < (float)$x['qta']) $tutto = false;
            }
            $dp = data_iso($in['dataPronto'] ?? '', 'data di pronto');
            $pdo->prepare('UPDATE rda SET data_pronto = ?, note_magazzino = ? WHERE id = ?')->execute([$dp, testo($in['noteMagazzino'] ?? '', 4000, false, 'Note del magazzino'), $r['id']]);
            if ($az === 'verifica') {
                if ($qualcosa && !$dp) errore('Indica la data in cui il materiale disponibile è pronto.');
                if ($qualcosa && ($d['codice'] ?? '') === 'strade') { md_inizializza((int)$r['azienda_id'], $u['username']);   // lista di prelievo nel magazzino centrale
                    $P = md_proposta((int)$r['azienda_id'], 'LP', [], (int)$r['id'], true);
                    if ($P['righe']) md_crea((int)$r['azienda_id'], 'LP', ['data' => $dp ?: pr_oggi(), 'orig_tipo' => 'magazzino', 'orig_id' => $P['origId'] ?? null, 'dest_tipo' => 'cantiere', 'dest_id' => $r['cantiere_id'], 'cantiere_id' => $r['cantiere_id'], 'rda_id' => $r['id'], 'area_id' => $r['area_id'], 'stato' => 'confermato',
                        'note' => 'Materiale disponibile per la ' . $N], array_map(fn($x) => ['articolo_id' => $x['articoloId'] ?: null, 'descrizione' => $x['descrizione'], 'um' => $x['um'], 'quantita' => $x['quantita'], 'origine_riga_id' => $x['origineRigaId'], 'cantiere_id' => $r['cantiere_id'], 'note' => $x['note']], $P['righe']), $u['username']); }
                if ($tutto) { $a2 = 'disponibile'; $notif[] = [$ric, "RdA $N: materiale disponibile in magazzino dal " . it_data($dp)]; }
                else {
                    $a2 = 'da_acquistare'; $pdo->prepare('UPDATE rda SET parziale = ? WHERE id = ?')->execute([$qualcosa ? 1 : 0, $r['id']]);
                    $notif[] = [$acq(), "RdA $N: " . ($qualcosa ? 'materiale in parte disponibile, il resto' : 'materiale') . ' da acquistare'];
                    $notif[] = [$ric, "RdA $N verificata dal magazzino: " . ($qualcosa ? 'in parte disponibile dal ' . it_data($dp) . ', il resto' : 'il materiale') . " va acquistato"];
                }
            }
            break;
        case 'conferma_ritiro':
            $pdo->prepare('UPDATE rda SET ritirato_il = UTC_TIMESTAMP() WHERE id = ?')->execute([$r['id']]);
            if ($da === 'disponibile') $a2 = 'chiusa';
            $notif[] = [$mag(), "RdA $N: materiale di magazzino ritirato"];
            break;
        case 'prendi_in_carico':
            $a2 = 'presa_in_carico'; $notif[] = [$ric, "RdA $N presa in carico dall'ufficio acquisti"];
            break;
        case 'salva_offerte':
            rda_offerte_salva($r, $in);
            break;
        case 'invia_autorizzazione':
            if (isset($in['fornitori'])) rda_offerte_salva($r, $in);
            $tot = rda_totale((int)$r['id'], true);
            $P = rda_passi_aut($F, $tot);
            $pdo->prepare('UPDATE rda SET totale = ?, passo_aut = 0 WHERE id = ?')->execute([$tot, $r['id']]);
            if (!$P) { $a2 = 'autorizzata'; $nota = trim($nota . "\nAutorizzazione non necessaria per l'importo (" . number_format($tot, 2, ',', '.') . ' €).');
                $notif[] = [array_merge($ric, array_column($acq(), 'id')), "RdA $N autorizzata (sotto soglia)"]; }
            else { $a2 = 'in_autorizzazione'; $notif[] = [rda_utenti_ruoli((int)$r['divisione_id'], $P[0]['ruoli'], $r['area_id']), "RdA $N da autorizzare: " . number_format($tot, 2, ',', '.') . ' €']; }
            break;
        case 'approva':
            $P = rda_passi_aut($F, (float)$r['totale']); $k = (int)$r['passo_aut']; $p = $P[$k];
            $evId = rda_evento($r, $u, 'approva', $da, '', $nota, $k);
            $completo = $p['approvatori'] !== 'tutti' || $u['ruolo'] === 'admin';
            if (!$completo) { $mancano = array_filter(rda_utenti_ruoli((int)$r['divisione_id'], $p['ruoli'], $r['area_id']), fn($x) => !rda_ha_approvato($r, (int)$x['id'], $k)); $completo = !$mancano; }
            if ($completo) {
                if (isset($P[$k + 1])) { $pdo->prepare('UPDATE rda SET passo_aut = ? WHERE id = ?')->execute([$k + 1, $r['id']]);
                    $notif[] = [rda_utenti_ruoli((int)$r['divisione_id'], $P[$k + 1]['ruoli'], $r['area_id']), "RdA $N da autorizzare (" . ($P[$k + 1]['nome'] ?: 'passo ' . ($k + 2)) . ')']; }
                else { $a2 = 'autorizzata'; $notif[] = [rda_coinvolti($r), "RdA $N autorizzata"]; }
            }
            break;
        case 'rimanda_acquisti':
            if ($nota === '') errore('Scrivi cosa deve rivedere l\'ufficio acquisti.');
            $a2 = 'presa_in_carico'; $notif[] = [array_merge(array_column($acq(), 'id'), $ric), "RdA $N rimandata all'ufficio acquisti"];
            break;
        case 'rifiuta':
            if ($nota === '') errore('Scrivi il motivo del rifiuto.');
            $a2 = 'rifiutata'; $notif[] = [rda_coinvolti($r), "RdA $N rifiutata"];
            break;
        default: errore('Azione non valida.');
    }
    gen_scrivi('rda', (int)$r['id'], $a2 !== $da ? ['stato' => $a2] : [], $u['username']);
    if ($evId) { if ($a2 !== $da) $pdo->prepare('UPDATE rda_eventi SET a_stato = ? WHERE id = ?')->execute([$a2, $evId]); }
    elseif (!in_array($az, ['salva_magazzino', 'salva_offerte'], true)) rda_evento($r, $u, $az, $da, $a2 !== $da ? $a2 : '', $nota);
    $pdo->commit();
    foreach ($notif as [$dest, $txt]) rda_notifica($r, $dest, $txt . ($nota !== '' ? "\nNota di " . ($u['nome'] ?: $u['username']) . ": $nota" : ''), (int)$u['id']);
    registra('rda_' . $az, "RdA $N");
    $st = db()->prepare('SELECT * FROM v_rda WHERE id = ?'); $st->execute([$r['id']]);
    json_out(['ok' => true, 'rda' => rda_dettaglio($u, $st->fetch())]);

case 'rda_messaggio':
    $u = richiedi_perm('rda', 'M');
    $in = input();
    $r = rda_visibile($u, (int)($in['id'] ?? 0));
    $t = testo($in['testo'] ?? '', 4000, true, 'Messaggio');
    db()->prepare('INSERT INTO rda_messaggi (rda_id, ts, utente_id, utente, testo) VALUES (?, UTC_TIMESTAMP(), ?, ?, ?)')->execute([$r['id'], $u['id'], $u['nome'] ?: $u['username'], $t]);
    $F = rda_flusso((int)$r['divisione_id']);
    $dest = array_merge(rda_coinvolti($r), array_column(rda_utenti_correnti($r, $F), 'id'));
    rda_notifica($r, $dest, 'Messaggio sulla RdA ' . rda_numero($r) . ' da ' . ($u['nome'] ?: $u['username']) . ":\n" . $t, (int)$u['id']);
    $st = db()->prepare('SELECT * FROM v_rda WHERE id = ?'); $st->execute([$r['id']]);
    json_out(['ok' => true, 'rda' => rda_dettaglio($u, $st->fetch())]);

/* ================= storico contabilità del committente (v120) ================= */
case 'sto_dati':
    // committenti con storico, importazioni, riepilogo dei collegamenti e dei tipi di lavorazione, rapportini filtrati
    $u = str_richiedi('str_contratti', 'L'); $az = AZ();
    $cli = (int)($_GET['committente'] ?? 0);
    $comm = db()->query("SELECT c.id, c.ragione_sociale nome, (SELECT COUNT(*) FROM sto_cont_rapportini r WHERE r.committente_id = c.id) n FROM clienti c WHERE c.azienda_id = $az AND (EXISTS (SELECT 1 FROM sto_cont_rapportini r WHERE r.committente_id = c.id)
        OR EXISTS (SELECT 1 FROM v_cantieri_strade k WHERE k.cliente_id = c.id)) ORDER BY n DESC, (SELECT COUNT(*) FROM v_cantieri_strade k WHERE k.cliente_id = c.id) DESC, c.ragione_sociale")->fetchAll();
    if (!$cli && $comm) $cli = (int)$comm[0]['id'];
    $imp = db()->query("SELECT * FROM sto_cont_importazioni WHERE azienda_id = $az AND committente_id = $cli ORDER BY id DESC LIMIT 20")->fetchAll();
    $rie = db()->query("SELECT IFNULL(collegamento, 'nessuno') c, COUNT(*) n FROM sto_cont_rapportini WHERE committente_id = $cli GROUP BY c")->fetchAll(PDO::FETCH_KEY_PAIR);
    $stati = db()->query("SELECT stato, COUNT(*) n FROM sto_cont_rapportini WHERE committente_id = $cli GROUP BY stato ORDER BY n DESC")->fetchAll(PDO::FETCH_KEY_PAIR);
    $tipi = db()->query("SELECT t.id, t.nome, (SELECT COUNT(*) FROM sto_cont_odl o WHERE o.committente_id = $cli AND o.tipo_lavorazione_id = t.id) odl, (SELECT COUNT(*) FROM cantieri_strade s JOIN cantieri k ON k.id = s.cantiere_id WHERE k.azienda_id = $az AND s.tipo_lavorazione_id = t.id) cantieri
        FROM str_tipi_lavorazione t WHERE t.azienda_id = $az ORDER BY t.ordine, t.nome")->fetchAll();
    $w = ['r.committente_id = ?']; $p = [$cli]; $q = trim((string)($_GET['q'] ?? ''));
    if ($q !== '') { $w[] = '(r.codice LIKE ? OR o.codice LIKE ? OR o.descrizione LIKE ? OR k.codice LIKE ?)'; array_push($p, "%$q%", "%$q%", "%$q%", "%$q%"); }
    if (($_GET['stato'] ?? '') !== '') { $w[] = 'r.stato = ?'; $p[] = (string)$_GET['stato']; }
    $col = (string)($_GET['coll'] ?? ''); if ($col === 'nessuno') $w[] = 'r.collegamento IS NULL'; elseif (in_array($col, ['certo', 'quasi_certo', 'manuale'], true)) { $w[] = 'r.collegamento = ?'; $p[] = $col; }
    if (($_GET['solo'] ?? '') === 'igsa') $w[] = "r.impresa LIKE 'IGSA%'";
    $st = db()->prepare('SELECT r.*, o.codice odl, o.descrizione odl_desc, o.autostrada, o.tipo_lavorazione_id, t.nome tipo, k.codice kcod, k.descrizione kdesc, (SELECT ROUND(SUM(g.prezzo * g.quantita), 2) FROM sto_cont_righe g WHERE g.rapportino_id = r.id) importo,
        (SELECT COUNT(*) FROM sto_cont_righe g WHERE g.rapportino_id = r.id) n FROM sto_cont_rapportini r JOIN sto_cont_odl o ON o.id = r.odl_id LEFT JOIN str_tipi_lavorazione t ON t.id = o.tipo_lavorazione_id
        LEFT JOIN cantieri k ON k.id = r.cantiere_id WHERE ' . implode(' AND ', $w) . ' ORDER BY r.id DESC LIMIT 300');
    $st->execute($p);
    json_out(['committenti' => array_map(fn($c) => ['id' => (int)$c['id'], 'nome' => $c['nome'], 'rapportini' => (int)$c['n']], $comm), 'committenteId' => $cli,
        'importazioni' => $imp, 'collegamenti' => $rie, 'stati' => $stati, 'tipi' => array_map(fn($t) => ['id' => (int)$t['id'], 'nome' => $t['nome'], 'odl' => (int)$t['odl'], 'cantieri' => (int)$t['cantieri']], $tipi),
        'rapportini' => array_map(fn($r) => ['id' => (int)$r['id'], 'codice' => $r['codice'], 'odl' => $r['odl'], 'odlDescrizione' => $r['odl_desc'], 'autostrada' => $r['autostrada'], 'impresa' => $r['impresa'], 'stato' => $r['stato'],
            'tipo' => $r['tipo'] ?? '', 'cantiereId' => (int)($r['cantiere_id'] ?? 0), 'cantiere' => $r['kcod'] ?? '', 'cantiereDescrizione' => $r['kdesc'] ?? '', 'collegamento' => $r['collegamento'] ?? '', 'importo' => (float)$r['importo'], 'righe' => (int)$r['n']], $st->fetchAll()),
        'modifica' => puo($u, 'str_contratti', 'M'), 'importi' => puo($u, 'str_importi')]);
case 'sto_rapportino':
    $u = str_richiedi('str_contratti', 'L'); $id = (int)($_GET['id'] ?? 0);
    $r = db()->query("SELECT r.*, o.codice odl, o.descrizione odl_desc, o.contratto, o.autostrada, o.centro FROM sto_cont_rapportini r JOIN sto_cont_odl o ON o.id = r.odl_id WHERE r.id = $id AND r.azienda_id = " . AZ())->fetch() ?: errore('Rapportino non trovato.', 404);
    $G = db()->query("SELECT g.*, a.codice, a.descrizione, o.codice odl FROM sto_cont_righe g JOIN articoli a ON a.id = g.articolo_id JOIN sto_cont_odl o ON o.id = g.odl_id WHERE g.rapportino_id = $id ORDER BY g.riga")->fetchAll();
    json_out(['rapportino' => ['id' => (int)$r['id'], 'codice' => $r['codice'], 'odl' => $r['odl'], 'odlDescrizione' => $r['odl_desc'], 'contratto' => $r['contratto'], 'autostrada' => $r['autostrada'], 'centro' => $r['centro'],
        'impresa' => $r['impresa'], 'stato' => $r['stato'], 'cantiereId' => (int)($r['cantiere_id'] ?? 0), 'collegamento' => $r['collegamento'] ?? ''],
        'righe' => array_map(fn($g) => ['codice' => $g['codice'], 'descrizione' => $g['descrizione'], 'odl' => $g['odl'], 'um' => $g['um'], 'prezzo' => (float)$g['prezzo'], 'quantita' => (float)$g['quantita'], 'importo' => round((float)$g['prezzo'] * (float)$g['quantita'], 2)], $G)]);
case 'sto_importa_inizio':
    $u = str_richiedi('str_contratti', 'M'); $in = input(); $cli = (int)($in['committenteId'] ?? 0); della_azienda('clienti', $cli, 'Committente');
    json_out(['ok' => true, 'id' => sto_importa_inizio(AZ(), $cli, (string)($in['file'] ?? ''), (string)($in['impronta'] ?? ''), $u['username'])]);
case 'sto_importa_lotto':
    $u = str_richiedi('str_contratti', 'M'); $in = input(); @set_time_limit(300);
    $id = (int)($in['id'] ?? 0); della_azienda('sto_cont_importazioni', $id, 'Importazione');
    json_out(['ok' => true, 'n' => sto_importa_lotto($id, (array)($in['rapportini'] ?? []), $u['username'])]);
case 'sto_importa_chiudi':
    $u = str_richiedi('str_contratti', 'M'); $in = input(); @set_time_limit(300);
    $id = (int)($in['id'] ?? 0); della_azienda('sto_cont_importazioni', $id, 'Importazione');
    $r = sto_importa_chiudi($id); registra('sto_importa', "importazione $id: {$r['importazione']['nuovi']} nuovi, {$r['importazione']['aggiornati']} aggiornati");
    json_out(['ok' => true] + $r);
case 'sto_collega':
    // collegamento manuale di un rapportino a un cantiere (0 = togli il collegamento; torna automatico alla prossima importazione)
    $u = str_richiedi('str_contratti', 'M'); $in = input(); $id = (int)($in['id'] ?? 0); della_azienda('sto_cont_rapportini', $id, 'Rapportino');
    $kid = (int)($in['cantiereId'] ?? 0);
    if (($kc = trim((string)($in['cantiereCodice'] ?? ''))) !== '') { $st = db()->prepare('SELECT id FROM v_cantieri_strade WHERE azienda_id = ? AND (codice = ? OR codice_project = ?)'); $st->execute([AZ(), $kc, $kc]); $kid = (int)$st->fetchColumn() ?: errore("Cantiere $kc non trovato."); }
    if ($kid) str_cantiere_visibile($u, $kid);
    db()->prepare('UPDATE sto_cont_rapportini SET cantiere_id = ?, collegamento = ? WHERE id = ?')->execute([$kid ?: null, $kid ? 'manuale' : null, $id]);
    registra('sto_collega', "rapportino $id → cantiere $kid"); json_out(['ok' => true]);
case 'sto_proposta':
    // articoli più usati nello storico per il tipo di lavorazione del cantiere (prestazione o contabilità del giorno)
    $u = richiedi(); if (!puo($u, 'str_prestazioni') && !puo($u, 'str_costi')) errore('Non hai accesso.', 403); str_richiedi();
    $k = str_cantiere_visibile($u, (int)($_GET['cantiere'] ?? 0));
    json_out(sto_proposta($k, !empty($_GET['aut'])));
case 'sto_proposta_applica':
    // aggiunge alla contabilità del cantiere nel giorno gli articoli scelti dalla proposta (prezzo del listino del cantiere, altrimenti quello dello storico)
    $u = richiedi(); if (!puo($u, 'str_prestazioni', 'M') && !puo($u, 'str_costi', 'M')) errore('Non hai i permessi per modificare la contabilità.', 403); str_richiedi();
    $in = input(); $k = str_cantiere_visibile($u, (int)($in['cantiereId'] ?? 0)); $data = data_iso($in['data'] ?? '', 'data') ?: errore('Indica il giorno.');
    if (cont_validata((int)$k['id'], $data)) errore('La contabilità di questo giorno è validata: per aggiungere voci riaprila.');
    $l = str_listino_cantiere($k); $pz = $l ? db()->prepare('SELECT prezzo FROM listino_righe WHERE listino_id = ? AND articolo_id = ?') : null;
    $o = (int)db()->query("SELECT COALESCE(MAX(ordine), -1) + 1 FROM str_contabilita WHERE cantiere_id = {$k['id']} AND data = " . db()->quote($data))->fetchColumn();
    $ins = db()->prepare("INSERT INTO str_contabilita (azienda_id, cantiere_id, data, voce_id, quantita, prezzo, ribasso, listino_id, note, ordine, origine, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, '', ?, 'storico', UTC_TIMESTAMP(), ?)");
    $n = 0; db()->beginTransaction();
    foreach ((array)($in['righe'] ?? []) as $r) {
        $a = (int)($r['articoloId'] ?? 0); della_azienda('articoli', $a, 'Articolo');
        $q = numero_o_null($r['quantita'] ?? null, 'Quantità', 99999999); if (!$q) continue;
        $prezzo = null; if ($pz) { $pz->execute([$l['id'], $a]); $x = $pz->fetchColumn(); if ($x !== false) $prezzo = (float)$x; }
        $prezzo = $prezzo ?? numero_o_null($r['prezzo'] ?? null, 'Prezzo', 99999999) ?? 0.0;
        $ins->execute([AZ(), $k['id'], $data, $a, $q, $prezzo, $l ? (float)$l['ribasso'] : 0, $l['id'] ?? null, $o++, $u['username']]); $n++;
    }
    db()->commit(); registra('sto_proposta_applica', "cantiere {$k['codice']} $data: $n voci");
    json_out(['ok' => true, 'aggiunte' => $n]);

/* ================= ferie e permessi (v119) ================= */
case 'ferie_dati':
    $u = str_richiedi(); $div = (int)divisione_corrente()['id'];
    $anno = (int)($_GET['anno'] ?? 0) ?: (int)substr(pr_oggi(), 0, 4); if ($anno < 2020 || $anno > 2100) errore('Anno non valido.');
    json_out(ferie_dati(AZ(), $div, (int)$u['id'], puo($u, 'str_ferie'), puo($u, 'str_ferie', 'M'), $anno));
case 'ferie_doc':
    $u = str_richiedi(); $f = ferie_doc((int)($_GET['id'] ?? 0)); if ((int)$f['azienda_id'] !== AZ()) errore('Richiesta non trovata.', 404);
    json_out(ferie_doc_dati((int)$f['id'], (int)$u['id'], puo($u, 'str_ferie'), puo($u, 'str_ferie', 'M')));
case 'ferie_salva':
    // nuova richiesta (per sé; l'ufficio personale anche per un altro dipendente e con giorni passati) o rettifica di una richiesta
    $u = str_richiedi(); $in = input(); $az = AZ(); $div = (int)divisione_corrente()['id']; $gest = puo($u, 'str_ferie', 'M'); $id = (int)($in['id'] ?? 0);
    if ($id) { $f = ferie_doc($id); if ((int)$f['azienda_id'] !== $az) errore('Richiesta non trovata.', 404); if (!$gest && (int)$f['dip_utente'] !== (int)$u['id']) errore('Solo il dipendente o l\'ufficio personale rettificano la richiesta.', 403); $dip = (int)$f['dipendente_id']; }
    elseif ($gest && (int)($in['dipendenteId'] ?? 0)) { $dip = (int)$in['dipendenteId']; if (!db()->query("SELECT 1 FROM v_dipendenti_strade WHERE id = $dip AND azienda_id = $az")->fetchColumn()) errore('Dipendente non valido.'); }
    else { $x = ferie_dip_utente((int)$u['id'], $az); if (!$x) errore('Il tuo utente non è collegato a un dipendente in forza: chiedi all\'ufficio personale.'); $dip = (int)$x['id']; }
    $f = ferie_scrivi($id, $dip, $az, $div, (array)($in['giorni'] ?? []), trim((string)($in['note'] ?? '')), $u['username'], (int)$u['id'], $gest);
    registra($id ? 'ferie_rettifica' : 'ferie_richiesta', ferie_numero($f));
    json_out(['ok' => true, 'id' => (int)$f['id'], 'numero' => ferie_numero($f)]);
case 'ferie_azione':
    $u = str_richiedi(); $in = input(); $f = ferie_doc((int)($in['id'] ?? 0)); if ((int)$f['azienda_id'] !== AZ()) errore('Richiesta non trovata.', 404);
    $az0 = (string)($in['azione'] ?? ''); if (!in_array($az0, ['approva', 'rifiuta', 'annulla'], true)) errore('Azione non valida.');
    $f = ferie_azione((int)$f['id'], $az0, trim((string)($in['note'] ?? '')), $u['username'], (int)$u['id'], puo($u, 'str_ferie', 'M'));
    registra('ferie_' . $az0, ferie_numero($f));
    json_out(['ok' => true, 'stato' => $f['stato']]);
case 'ferie_param_salva':
    $u = str_richiedi('str_ferie', 'M');
    $c = ferie_cfg_salva(AZ(), (int)divisione_corrente()['id'], input()); registra('ferie_parametri', json_encode($c, JSON_UNESCAPED_UNICODE));
    json_out(['ok' => true, 'cfg' => $c]);

case 'notifiche':
    $u = richiedi();
    if (impostazione('str_eventi_giro', '') === '' || strtotime(impostazione('str_eventi_giro', '') . ' UTC') < time() - 3600
        || impostazione('str_record_giro2', '') === '' || strtotime(impostazione('str_record_giro2', '') . ' UTC') < time() - REC_GIRO_OGNI || impostazione('str_dip_stati_giorno', '') !== pr_oggi() || impostazione('org_avvisi_giorno', '') !== gmdate('Y-m-d'))
        register_shutdown_function(function () { if (session_status() === PHP_SESSION_ACTIVE) session_write_close(); if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request(); elseif (function_exists('litespeed_finish_request')) @litespeed_finish_request(); try { str_dip_stati_giro(); } catch (Throwable $e) { error_log('[stati dipendenti] ' . $e->getMessage()); } try { ev_promemoria(); } catch (Throwable $e) { error_log('[eventi] ' . $e->getMessage()); } try { rec_automatico(); } catch (Throwable $e) { error_log('[record] ' . $e->getMessage()); } try { prj_controlli(); } catch (Throwable $e) { error_log('[project] ' . $e->getMessage()); } try { org_avvisi(); } catch (Throwable $e) { error_log('[nomine] ' . $e->getMessage()); } });
    $st = db()->prepare('SELECT n.*, r.anno, r.numero, r.oggetto, a.nome az, d.nome dv FROM notifiche n LEFT JOIN v_rda r ON r.id = n.rda_id LEFT JOIN aziende a ON a.id = n.azienda_id LEFT JOIN divisioni d ON d.id = n.divisione_id
        WHERE n.utente_id = ? ORDER BY n.id DESC LIMIT 40');
    $st->execute([$u['id']]);
    $L = array_map(fn($n) => ['id' => (int)$n['id'], 'ts' => $n['ts'], 'testo' => $n['testo'], 'letta' => (int)$n['letta'], 'rdaId' => (int)($n['rda_id'] ?? 0), 'aziendaId' => (int)($n['azienda_id'] ?? 0),
        'divisioneId' => (int)($n['divisione_id'] ?? 0), 'link' => $n['link'] ?? '', 'dove' => trim(($n['az'] ?? '') . ' · ' . ($n['dv'] ?? ''), ' ·'), 'oggetto' => $n['oggetto'] ?? ''], $st->fetchAll());
    $st = db()->prepare('SELECT COUNT(*) FROM notifiche WHERE utente_id = ? AND letta = 0'); $st->execute([$u['id']]);
    json_out(['notifiche' => $L, 'nonLette' => (int)$st->fetchColumn()]);

case 'notifiche_lette':
    $u = richiedi();
    $in = input();
    if (!empty($in['tutte'])) db()->prepare('UPDATE notifiche SET letta = 1 WHERE utente_id = ?')->execute([$u['id']]);
    else foreach ((array)($in['ids'] ?? []) as $i) db()->prepare('UPDATE notifiche SET letta = 1 WHERE utente_id = ? AND id = ?')->execute([$u['id'], (int)$i]);
    json_out(['ok' => true]);

/* ================= report sintetico dei contratti (budget ore e assunzioni) ================= */
case 'contratti_report':
    $u = richiedi_perm('contratti', 'L');
    $ids = array_slice(array_values(array_filter(array_map('intval', explode(',', (string)($_GET['ids'] ?? ''))))), 0, 60);
    if (!$ids) errore('Scegli almeno un contratto.');
    $pdf = report_contratti_pdf($u, $ids, !empty($_GET['canone']));
    header('Content-Type: application/pdf');
    header('Content-Length: ' . strlen($pdf));
    header("Content-Disposition: inline; filename*=UTF-8''" . rawurlencode(count($ids) === 1 ? 'Report_contratto.pdf' : 'Report_contratti.pdf'));
    header('Cache-Control: private, no-store');
    echo $pdf;
    exit;

case 'contratti_report_dest':
    // indirizzi proposti: email, PEC e contatti dei clienti dei contratti scelti
    $u = richiedi_perm('contratti', 'L');
    $ids = array_values(array_filter(array_map('intval', explode(',', (string)($_GET['ids'] ?? '')))));
    $out = [];
    if ($ids) {
        $in = implode(',', $ids);
        $st = db()->prepare("SELECT DISTINCT k.id, k.ragione_sociale, k.email, k.pec FROM v_contratti c JOIN clienti k ON k.id = c.cliente_id WHERE c.azienda_id = ? AND c.id IN ($in)"); $st->execute([AZ()]);
        foreach ($st->fetchAll() as $k) {
            foreach (['email' => 'email', 'pec' => 'PEC'] as $f => $l) if (filter_var($k[$f], FILTER_VALIDATE_EMAIL)) $out[] = ['email' => $k[$f], 'nome' => "{$k['ragione_sociale']} ($l)"];
            $c = db()->prepare("SELECT nome, ruolo, email FROM contatti WHERE tipo = 'cliente' AND ref_id = ? AND email <> '' ORDER BY ordine"); $c->execute([$k['id']]);
            foreach ($c as $x) $out[] = ['email' => $x['email'], 'nome' => trim("{$x['nome']} {$x['ruolo']}") . " · {$k['ragione_sociale']}"];
        }
    }
    json_out(['destinatari' => $out]);

case 'contratti_report_invia':
    $u = richiedi_perm('contratti', 'L');
    $in = input();
    $ids = array_slice(array_values(array_filter(array_map('intval', (array)($in['ids'] ?? [])))), 0, 60);
    if (!$ids) errore('Scegli almeno un contratto.');
    $dest = array_values(array_unique(array_filter(array_map('trim', preg_split('/[,;\s]+/', (string)($in['a'] ?? '') . ',' . (string)($in['cc'] ?? ''))))));
    if (!$dest) errore('Indica almeno un destinatario.');
    foreach ($dest as $e) if (!filter_var($e, FILTER_VALIDATE_EMAIL)) errore("Indirizzo non valido: $e");
    if (count($dest) > 20) errore('Troppi destinatari (massimo 20).');
    $ogg = testo($in['oggetto'] ?? '', 200, true, 'Oggetto');
    $txt = testo($in['testo'] ?? '', 8000, false, 'Testo');
    $pdf = report_contratti_pdf($u, $ids, !empty($in['canone']));
    $dir = cartella_allegati() . '/tmp'; if (!is_dir($dir)) @mkdir($dir, 0750, true);
    $file = $dir . '/report_' . bin2hex(random_bytes(8)) . '.pdf';
    file_put_contents($file, $pdf);
    try {
        $st = db()->prepare('SELECT email FROM utenti WHERE id = ?'); $st->execute([$u['id']]); $mia = (string)$st->fetchColumn();
        invia_email(implode(',', $dest), $ogg, $txt, [['nome' => count($ids) === 1 ? 'Report_contratto.pdf' : 'Report_contratti.pdf', 'path' => $file, 'mime' => 'application/pdf']], filter_var($mia, FILTER_VALIDATE_EMAIL) ? $mia : '');
    } catch (Throwable $e) { @unlink($file); errore('Invio non riuscito: ' . $e->getMessage()); }
    @unlink($file);
    registra('contratti_report_invia', count($ids) . ' contratti a ' . implode(', ', $dest));
    json_out(['ok' => true, 'inviati' => count($dest)]);

/* ================= richieste extra da email (casella dedicata, per azienda) ================= */
case 'posta_config':
    // casella unica delle richieste da email: la configura l'amministratore generale
    $u = richiedi(); if ($u['ruolo_globale'] !== 'admin') errore('La casella delle richieste da email la configura l\'amministratore generale.', 403);
    $c = posta_config();
    json_out(['indirizzo' => $c['indirizzo'], 'server' => $c['server'], 'porta' => (int)$c['porta'], 'passwordImpostata' => $c['password'] !== '', 'attiva' => (int)$c['attiva'],
        'ultimo' => $c['ultimo'], 'esito' => $c['esito'], 'importate' => (int)$c['importate'],
        'aziende' => array_map(fn($a) => $a['nome'], posta_aziende())]);

case 'posta_config_salva':
    $u = richiedi(); if ($u['ruolo_globale'] !== 'admin') errore('La casella delle richieste da email la configura l\'amministratore generale.', 403);
    $in = input(); $c = posta_config();
    $ind = strtolower(testo($in['indirizzo'] ?? '', 160, false, 'Indirizzo'));
    if ($ind !== '' && !filter_var($ind, FILTER_VALIDATE_EMAIL)) errore('Indirizzo email non valido.');
    $srv = testo($in['server'] ?? 'pop.hostinger.com', 120, true, 'Server');
    if (!preg_match('/^[a-z0-9.-]+$/i', $srv)) errore('Server non valido.');
    $c = array_merge($c, ['indirizzo' => $ind, 'server' => $srv, 'porta' => max(1, min(65535, (int)($in['porta'] ?? 995))), 'attiva' => empty($in['attiva']) ? 0 : 1]);
    if (($pw = (string)($in['password'] ?? '')) !== '') $c['password'] = posta_cifra($pw);
    if ($c['attiva'] && ($c['indirizzo'] === '' || $c['password'] === '')) errore('Per attivare la casella servono indirizzo e password.');
    posta_config_salva($c);
    registra('posta_config', $ind);
    $prova = null;
    if (!empty($in['prova'])) { try { $p = new Pop3($c['server'], (int)$c['porta'], $c['indirizzo'], posta_decifra($c['password'])); $n = count($p->elenco()); $p->chiudi(); $prova = "Collegamento riuscito: $n mail in attesa nella casella."; $c['esito'] = 'collegamento riuscito'; }
        catch (Throwable $e) { $prova = 'Collegamento non riuscito: ' . $e->getMessage(); $c['esito'] = $prova; }
        $c['ultimo'] = gmdate('Y-m-d H:i:s'); posta_config_salva($c); }
    json_out(['ok' => true, 'prova' => $prova]);

case 'posta_controlla':
    // chiamato dalla pagina delle richieste: al massimo ogni 5 minuti (o subito con "forza")
    $u = richiedi_perm('richieste', 'L');
    $forza = !empty(input()['forza']) && puo($u, 'richieste', 'M');
    $r = posta_controlla($forza);
    $r['daSmistare'] = (int)db()->query("SELECT COUNT(*) FROM posta_arrivo WHERE stato = 'da_smistare'")->fetchColumn();
    json_out($r);

case 'posta_arrivo':
    // posta in arrivo (unica per tutte le aziende) da smistare
    $u = richiedi_perm('richieste', 'L');
    $tutte = !empty($_GET['tutte']);
    $rows = db()->query("SELECT p.*, a.nome AS azienda, r.anno, r.numero, sg.anno AS s_anno, sg.numero AS s_numero FROM posta_arrivo p LEFT JOIN aziende a ON a.id = p.azienda_id LEFT JOIN v_richieste_extra r ON r.id = p.richiesta_id LEFT JOIN v_segnalazioni sg ON sg.id = p.segnalazione_id
        WHERE " . ($tutte ? "p.ricevuta >= UTC_TIMESTAMP() - INTERVAL 60 DAY" : "p.stato = 'da_smistare'") . " ORDER BY p.stato = 'da_smistare' DESC, p.id DESC LIMIT 300")->fetchAll();
    $mie = array_values(array_filter(posta_aziende(), fn($a) => $u['ruolo_globale'] === 'admin' || array_filter(divisioni_utente($u, (int)$a['id']), fn($d) => $d['codice'] === 'facility' && !(int)$d['sola_lettura'])));
    $out = [];
    foreach ($rows as $r) {
        $s = json_decode((string)$r['suggerimento'], true) ?: [];
        $out[] = ['id' => (int)$r['id'], 'ricevuta' => $r['ricevuta'], 'mittente' => $r['mittente'], 'nomeMittente' => $r['nome_mittente'], 'inoltrataDa' => $r['inoltrata_da'], 'oggetto' => $r['oggetto'],
            'data' => $r['data_mail'], 'testo' => mb_substr((string)$r['testo'], 0, 3000), 'allegati' => array_map(fn($f) => ['nome' => $f['nome'], 'byte' => (int)$f['byte'], 'email' => (int)!empty($f['email'])], json_decode((string)$r['allegati'], true) ?: []),
            'suggerita' => (int)($s['suggerita'] ?? 0), 'perAzienda' => array_values($s['aziende'] ?? []), 'perAziendaId' => array_map('intval', array_keys($s['aziende'] ?? [])),
            'stato' => $r['stato'], 'azienda' => $r['azienda'], 'richiestaId' => $r['richiesta_id'] ? (int)$r['richiesta_id'] : null, 'richiesta' => $r['anno'] ? sprintf('%d/%03d', $r['anno'], $r['numero']) : '', 'creataCome' => $r['creata_come'] ?: ($r['richiesta_id'] ? 'richiesta' : ''),
            'segnalazioneId' => $r['segnalazione_id'] ? (int)$r['segnalazione_id'] : null, 'segnalazione' => $r['s_anno'] ? sprintf('S%d/%03d', $r['s_anno'], $r['s_numero']) : '',
            'smistataDa' => $r['smistata_da'], 'smistataIl' => $r['smistata_il']];
    }
    json_out(['mail' => $out, 'aziende' => array_map(fn($a) => ['id' => (int)$a['id'], 'nome' => $a['nome']], $mie), 'aziendaCorrente' => AZ(), 'puoSmistare' => puo($u, 'richieste', 'M') && $mie]);

case 'posta_smista':
    $u = richiedi_perm('richieste', 'M');
    $in = input(); $az = (int)($in['aziendaId'] ?? 0); $pid = (int)($in['id'] ?? 0);
    $come = ($in['come'] ?? 'richiesta') === 'segnalazione' ? 'segnalazione' : 'richiesta';
    if ($come === 'segnalazione' && !puo($u, 'segnalazioni', 'M')) errore('Non hai i permessi per creare segnalazioni.', 403);
    if ($u['ruolo_globale'] !== 'admin' && !array_filter(divisioni_utente($u, $az), fn($d) => $d['codice'] === 'facility' && !(int)$d['sola_lettura']))
        errore('Non hai accesso alla divisione Facility di quell\'azienda.', 403);
    [$rid, $num] = posta_smista($pid, $az, $u['username'], $come);
    registra('posta_smistata', "mail $pid → $come $num (" . nome_azienda($az) . ')');
    json_out(['ok' => true, 'come' => $come, 'richiestaId' => $rid, 'id' => $rid, 'numero' => $num, 'aziendaId' => $az, 'azienda' => nome_azienda($az)]);

case 'posta_scarta':
    $u = richiedi_perm('richieste', 'M');
    $in = input(); $pid = (int)($in['id'] ?? 0);
    $st = db()->prepare("UPDATE posta_arrivo SET stato = 'scartata', smistata_da = ?, smistata_il = UTC_TIMESTAMP() WHERE id = ? AND stato = 'da_smistare'"); $st->execute([$u['username'], $pid]);
    if (!$st->rowCount()) errore('Questa mail è già stata smistata o scartata: ricarica la pagina.');
    registra('posta_scartata', "mail $pid");
    json_out(['ok' => true]);

case 'posta_ripristina':
    $u = richiedi_perm('richieste', 'M');
    $st = db()->prepare("UPDATE posta_arrivo SET stato = 'da_smistare', smistata_da = '', smistata_il = NULL WHERE id = ? AND stato = 'scartata'"); $st->execute([(int)(input()['id'] ?? 0)]);
    json_out(['ok' => true]);

case 'posta_eml':
    // scarica la mail originale (.eml) dalla posta in arrivo
    richiedi_perm('richieste', 'L');
    $st = db()->prepare('SELECT allegati, oggetto FROM posta_arrivo WHERE id = ?'); $st->execute([(int)($_GET['id'] ?? 0)]); $r = $st->fetch();
    $f = $r ? (json_decode((string)$r['allegati'], true) ?: [])[(int)($_GET['n'] ?? 0)] ?? null : null;
    if (!$f || str_contains($f['file'], '..')) errore('File non trovato.', 404);
    $path = cartella_allegati() . '/' . $f['file']; if (!is_file($path)) errore('File non trovato.', 404);
    header('Content-Type: ' . $f['mime']); header('Content-Length: ' . filesize($path));
    header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($f['nome'])); header('X-Content-Type-Options: nosniff');
    readfile($path); exit;

/* ================= storico delle modifiche alle anagrafiche ================= */
case 'storico':
    $u = richiedi();
    $glob = (function () use ($u) { $st = db()->prepare('SELECT ruolo FROM utenti WHERE id = ?'); $st->execute([$u['id']]); return $st->fetchColumn() === 'admin'; })();
    $tab = (string)($_GET['tabella'] ?? ''); $rid = (int)($_GET['id'] ?? 0);
    $FUNZ = ['clienti' => 'anagrafiche', 'destinazioni' => 'anagrafiche', 'dipendenti' => 'anagrafiche', 'cantieri' => 'anagrafiche', 'contratti' => 'contratti', 'fornitori' => 'acq_anagrafiche',
        'articoli' => 'acq_anagrafiche', 'piano_conti' => 'analitica', 'servizi' => 'impostazioni', 'frequenze_fatturazione' => 'impostazioni', 'giustificativi' => 'impostazioni', 'utenti' => ''];
    if ((divisione_corrente()['codice'] ?? '') === 'strade') { $FUNZ['cantieri'] = 'str_cantieri'; $FUNZ['dipendenti'] = 'str_personale'; }   // tabelle uniche: il permesso dipende dalla divisione
    if ($tab !== '' && !isset($FUNZ[$tab])) errore('Tabella non valida.');
    if ($rid) {   // storico di un record: chi può vedere quell'anagrafica
        if (!$glob && ($FUNZ[$tab] === '' || !puo($u, $FUNZ[$tab]))) errore('Non hai accesso a questo storico.', 403);
        $st = db()->prepare('SELECT * FROM storico_modifiche WHERE tabella = ? AND record_id = ? ORDER BY id DESC LIMIT 500'); $st->execute([$tab, $rid]);
    } else {      // storico generale: amministratore generale
        if (!$glob) errore('Lo storico generale è riservato all\'amministratore generale.', 403);
        $w = ['1 = 1']; $p = [];
        if ($tab !== '') { $w[] = 'tabella = ?'; $p[] = $tab; }
        if (($x = trim((string)($_GET['q'] ?? ''))) !== '') { $w[] = '(descrizione LIKE ? OR utente LIKE ? OR modifiche LIKE ?)'; array_push($p, "%$x%", "%$x%", "%$x%"); }
        if ($d = data_iso($_GET['dal'] ?? '', 'dal')) { $w[] = 'quando >= ?'; $p[] = $d; }
        if ($d = data_iso($_GET['al'] ?? '', 'al')) { $w[] = 'quando < DATE_ADD(?, INTERVAL 1 DAY)'; $p[] = $d; }
        $st = db()->prepare('SELECT * FROM storico_modifiche WHERE ' . implode(' AND ', $w) . ' ORDER BY id DESC LIMIT 500'); $st->execute($p);
    }
    $R = $st->fetchAll();
    // nomi leggibili al posto dei codici dei collegamenti più comuni
    $NOMI = ['cliente_id' => ['clienti', 'ragione_sociale'], 'cliente_fatt_id' => ['clienti', 'ragione_sociale'], 'destinazione_id' => ['destinazioni', 'nome'], 'area_id' => ['aree', 'nome'],
        'servizio_id' => ['servizi', 'nome'], 'frequenza_id' => ['frequenze_fatturazione', 'nome'], 'conto_ricavo_id' => ['piano_conti', 'descrizione'], 'conto_id' => ['piano_conti', 'descrizione'],
        'azienda_id' => ['aziende', 'nome'], 'committente_id' => ['clienti', 'ragione_sociale'], 'contratto_id' => ['contratti', 'protocollo'],
        'aq_id' => ['str_accordi_quadro', 'codice'], 'att_id' => ['str_attuativi', 'codice'], 'odl_id' => ['str_odl', 'codice']];
    $cache = [];
    $nome = function ($c, $v) use ($NOMI, &$cache) {
        if ($v === null || $v === '' || !isset($NOMI[$c])) return $v;
        [$t, $f] = $NOMI[$c]; $k = "$t|$v";
        if (!array_key_exists($k, $cache)) { $s = db()->prepare("SELECT $f FROM `$t` WHERE id = ?"); $s->execute([(int)$v]); $cache[$k] = $s->fetchColumn(); }
        return $cache[$k] !== false && $cache[$k] !== null ? $cache[$k] . " (#$v)" : "#$v";
    };
    $az = []; foreach (db()->query('SELECT id, nome FROM aziende') as $r) $az[(int)$r['id']] = $r['nome'];
    json_out(['storico' => array_map(function ($r) use ($nome, $az) {
        $m = json_decode((string)$r['modifiche'], true) ?: [];
        $campi = []; foreach ($m as $c => [$a, $b]) $campi[] = ['campo' => $c, 'prima' => $nome($c, $a), 'dopo' => $nome($c, $b)];
        return ['id' => (int)$r['id'], 'quando' => $r['quando'], 'utente' => $r['utente'], 'azienda' => $az[(int)$r['azienda_id']] ?? '', 'tabella' => $r['tabella'], 'recordId' => (int)$r['record_id'],
            'azione' => $r['azione'], 'descrizione' => $r['descrizione'], 'campi' => $campi];
    }, $R)]);

/* ================= controllo integrità dei dati (amministratore generale) ================= */
case 'integrita':
    $u = richiedi();
    $st = db()->prepare('SELECT ruolo FROM utenti WHERE id = ?'); $st->execute([$u['id']]);
    if ($st->fetchColumn() !== 'admin') errore('Il controllo integrità è riservato all\'amministratore generale.', 403);
    json_out(['controlli' => controlli_integrita(true), 'quando' => gmdate('Y-m-d H:i:s')]);

/* ================= aggiornamento remoto dei file (aggiorna.php): chiave segreta, solo admin generale ================= */
case 'deploy_stato':
case 'deploy_chiave':
case 'deploy_disattiva':
    $u = richiedi();
    $st = db()->prepare('SELECT ruolo FROM utenti WHERE id = ?'); $st->execute([$u['id']]);
    if ($st->fetchColumn() !== 'admin') errore('Solo l\'amministratore generale gestisce l\'aggiornamento remoto.', 403);
    $imp = fn($k) => impostazione($k, '');
    $put = fn($k, $v) => db()->prepare('INSERT INTO impostazioni (chiave, valore) VALUES (?, ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)')->execute([$k, $v]);
    $chiave = null;
    if ($a === 'deploy_chiave') {
        $chiave = 'igsa_' . bin2hex(random_bytes(24));
        $put('deploy_hash', password_hash($chiave, PASSWORD_DEFAULT)); $put('deploy_creata', gmdate('Y-m-d H:i:s')); $put('deploy_da', $u['username']); $put('deploy_errori', '[]'); db()->exec("DELETE FROM impostazioni WHERE chiave IN ('deploy_ultimo_uso', 'deploy_avviso')");
        registra('deploy_chiave', 'nuova chiave di aggiornamento remoto');
    }
    if ($a === 'deploy_disattiva') { db()->exec("DELETE FROM impostazioni WHERE chiave = 'deploy_hash'"); registra('deploy_disattiva', 'aggiornamento remoto disattivato'); }
    $ult = db()->query("SELECT ts, dettaglio FROM registro WHERE azione IN ('aggiornamento_file', 'aggiornamento_ripristino') ORDER BY id DESC LIMIT 10")->fetchAll();
    json_out(['attivo' => $imp('deploy_hash') !== '', 'creata' => $imp('deploy_creata'), 'creataDa' => $imp('deploy_da'), 'ultimoUso' => $imp('deploy_ultimo_uso'), 'scade' => ($r = $imp('deploy_ultimo_uso') ?: $imp('deploy_creata')) ? gmdate('Y-m-d H:i:s', strtotime($r . ' UTC') + 14 * 86400) : null, 'ultimi' => $ult, 'chiave' => $chiave]);

case 'registro':
    richiedi($ADMIN);
    json_out(['registro' => db()->query('SELECT ts, utente, azione, dettaglio FROM registro ORDER BY id DESC LIMIT 300')->fetchAll()]);

default:
    errore('Azione sconosciuta.', 404);
}

/* ===================================================================== */


/* ---------- preventivi ---------- */
function preventivo_carica(int $id): array
{
    $st = db()->prepare('SELECT * FROM v_preventivi WHERE id = ? AND azienda_id = ?');
    $st->execute([$id, AZ()]);
    $p = $st->fetch();
    if (!$p) errore('Preventivo non trovato.', 404);
    return $p;
}
function nome_cliente(int $id): string
{
    $st = db()->prepare('SELECT ragione_sociale FROM clienti WHERE id = ?');
    $st->execute([$id]);
    return (string)($st->fetch()['ragione_sociale'] ?? '');
}
/** Se l'azienda non ha ancora versioni del modello, il modello attuale diventa la prima versione, valida da sempre. */
function modelli_preventivo_init(array $u): void
{
    $c = db()->prepare('SELECT COUNT(*) FROM preventivi_modelli WHERE azienda_id = ?'); $c->execute([AZ()]);
    if ((int)$c->fetchColumn() > 0) return;
    db()->prepare("INSERT IGNORE INTO preventivi_modelli (azienda_id, valido_dal, nota, modello, creato, creato_da, aggiornato, aggiornato_da) VALUES (?, '2000-01-01', 'Modello di partenza', ?, UTC_TIMESTAMP(), ?, UTC_TIMESTAMP(), ?)")
        ->execute([AZ(), json_encode(modello_preventivo(), JSON_UNESCAPED_UNICODE), $u['username'], $u['username']]);
}
/** Versione del modello in vigore alla data $d (o quella con id $id): [modello, ['id','dal'] o null]. Prima della prima decorrenza vale la versione più vecchia. */
function modello_preventivo_versione(string $d, int $id = 0): array
{
    if ($id) { $st = db()->prepare('SELECT id, valido_dal, modello FROM preventivi_modelli WHERE id = ? AND azienda_id = ?'); $st->execute([$id, AZ()]); }
    else { $st = db()->prepare('SELECT id, valido_dal, modello FROM preventivi_modelli WHERE azienda_id = ? ORDER BY valido_dal <= ? DESC, IF(valido_dal <= ?, valido_dal, NULL) DESC, valido_dal LIMIT 1'); $st->execute([AZ(), $d, $d]); }
    $r = $st->fetch();
    if (!$r && $id) return modello_preventivo_versione($d);   // versione eliminata: vale quella in vigore alla data
    $m = $r ? json_decode($r['modello'], true) : null;
    if (is_array($m)) return [$m, ['id' => (int)$r['id'], 'dal' => $r['valido_dal']]];
    return [modello_preventivo(), null];
}
function modello_preventivo(): array
{
    $v = impostazione('modello_preventivo_' . AZ(), '');
    $m = $v !== '' ? json_decode($v, true) : null;
    if (is_array($m)) return $m;
    // modello di partenza: dal file lib/modelli/preventivo_modello.json, oppure (se manca sul server) quello incorporato qui
    $f = __DIR__ . '/lib/modelli/preventivo_modello.json';
    $m = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
    return is_array($m) ? $m : json_decode(MODELLO_PREVENTIVO_BASE, true);
}
function preventivo_json(array $p): array
{
    $st = db()->prepare('SELECT stato, nota, quando, utente FROM preventivi_stati WHERE preventivo_id = ? ORDER BY id');
    $st->execute([$p['id']]);
    $stati = array_map(fn($r) => ['stato' => $r['stato'], 'nota' => $r['nota'], 'quando' => $r['quando'], 'utente' => $r['utente']], $st->fetchAll());
    $st = db()->prepare('SELECT id, revisione, stato, data FROM v_preventivi WHERE azienda_id = ? AND anno = ? AND numero = ? ORDER BY revisione');
    $st->execute([AZ(), $p['anno'], $p['numero']]);
    $rev = array_map(fn($r) => ['id' => (int)$r['id'], 'revisione' => (int)$r['revisione'], 'stato' => $r['stato'], 'data' => $r['data']], $st->fetchAll());
    $all = [];
    foreach (['prev_stampa', 'prev_corredo', 'prev_pdf'] as $t) {
        $st = db()->prepare('SELECT id, nome, mime, dimensione, caricato, caricato_da, ordine FROM allegati WHERE tipo = ? AND ref_id = ? ORDER BY ordine, id');
        $st->execute([$t, $p['id']]);
        $all[$t] = array_map(fn($a) => ['id' => (int)$a['id'], 'nome' => $a['nome'], 'mime' => $a['mime'], 'dimensione' => (int)$a['dimensione'], 'caricato' => $a['caricato'], 'caricatoDa' => $a['caricato_da']], $st->fetchAll());
    }
    return ['id' => (int)$p['id'], 'anno' => (int)$p['anno'], 'numero' => (int)$p['numero'], 'revisione' => (int)$p['revisione'], 'protocollo' => $p['numero'] . '/' . $p['revisione'],
        'data' => $p['data'], 'clienteId' => (int)($p['cliente_id'] ?? 0), 'cliente' => nome_cliente((int)$p['cliente_id']), 'destinatario' => $p['destinatario'] ?? '', 'attenzione' => $p['attenzione'],
        'luogo' => $p['luogo'], 'referente' => $p['referente'], 'oggetto' => $p['oggetto'] ?? '', 'sezioni' => json_decode($p['sezioni'] ?? '[]', true) ?: [], 'importo' => $p['importo'] === null ? null : (float)$p['importo'],
        'stato' => $p['stato'], 'note' => $p['note'] ?? '', 'versione' => (int)$p['versione'], 'creato' => $p['creato'], 'creatoDa' => $p['creato_da'], 'aggiornato' => $p['aggiornato'], 'aggiornatoDa' => $p['aggiornato_da'],
        'stati' => $stati, 'revisioni' => $rev, 'stampa' => $all['prev_stampa'], 'corredo' => $all['prev_corredo'], 'pdfOfferta' => $all['prev_pdf'], 'titolo' => modello_preventivo_versione($p['data'], (int)($p['modello_id'] ?? 0))[0]['titolo'] ?? 'OFFERTA TECNICO - ECONOMICA',
        'modelloId' => (int)($p['modello_id'] ?? 0), 'valoreAnnuo' => isset($p['valore_annuo']) ? (float)$p['valore_annuo'] : null,
        'valoreTotale' => isset($p['valore_totale']) ? (float)$p['valore_totale'] : null, 'contrattoId' => (int)($p['contratto_id'] ?? 0), 'contratto' => preventivo_contratto_num((int)($p['contratto_id'] ?? 0)),
        'richiestaId' => (int)($p['richiesta_id'] ?? 0), 'richiesta' => preventivo_richiesta_num((int)($p['richiesta_id'] ?? 0)),
        'richiesteDisponibili' => ($p['stato'] === 'accettato' && empty($p['richiesta_id']) && empty($p['contratto_id'])) ? preventivo_richieste_aperte((int)$p['cliente_id']) : []];
}
/** Sezioni dell'offerta controllate: testo, offerta economica (righe con importo), tariffe (righe voce/importo). */
function preventivo_sezioni_valide($S): array
{
    if (!is_array($S) || count($S) > 60) errore('Sezioni non valide.');
    $out = [];
    foreach (array_values($S) as $i => $s) {
        if (!is_array($s)) continue;
        $tipo = in_array($s['tipo'] ?? '', ['testo', 'offerta', 'tariffe'], true) ? $s['tipo'] : 'testo';
        $x = ['tipo' => $tipo, 'titolo' => testo($s['titolo'] ?? '', 200, false, 'Titolo della sezione ' . ($i + 1)), 'testo' => testo($s['testo'] ?? '', 20000, false, 'Testo della sezione ' . ($i + 1))];
        if ($tipo !== 'testo') {
            $x['dopo'] = testo($s['dopo'] ?? '', 5000, false, 'Testo dopo la tabella');
            $x['righe'] = [];
            foreach (array_slice(is_array($s['righe'] ?? null) ? $s['righe'] : [], 0, 30) as $r) {
                if ($tipo === 'offerta') $x['righe'][] = ['soluzione' => testo($r['soluzione'] ?? '', 300, false, 'Soluzione'), 'importo' => numero_o_null($r['importo'] ?? null, 'Importo', 999999999), 'nota' => testo($r['nota'] ?? '', 100, false, 'Nota')];
                else $x['righe'][] = ['voce' => testo($r['voce'] ?? '', 300, false, 'Voce'), 'importo' => testo($r['importo'] ?? '', 150, false, 'Importo')];
            }
        }
        if (!empty($s['nonum'])) $x['nonum'] = 1;   // sezione senza numero (es. Premesse)
        if ($tipo === 'tariffe' && is_array($s['intest'] ?? null)) $x['intest'] = [testo($s['intest'][0] ?? '', 80, false, 'Intestazione'), testo($s['intest'][1] ?? '', 80, false, 'Intestazione')];
        $out[] = $x;
    }
    return $out;
}
/* ---------- Word del preventivo: il modello (intestazione, logo, piè di pagina, stili) con il corpo generato ---------- */
function dx_t(string $s): string { return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8'); }
/** Testo con **grassetto** -> run di Word. */
function dx_runs(string $s, bool $bold = false, int $sz = 0): string
{
    $out = '';
    foreach (preg_split('/(\*\*.+?\*\*)/u', $s, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) as $pz) {
        $b = $bold; if (preg_match('/^\*\*(.+)\*\*$/su', $pz, $m)) { $pz = $m[1]; $b = true; }
        $out .= '<w:r><w:rPr><w:rFonts w:ascii="Calibri Light" w:hAnsi="Calibri Light" w:cs="Calibri Light"/>' . ($b ? '<w:b/><w:bCs/>' : '') . ($sz ? "<w:sz w:val=\"$sz\"/>" : '') . '</w:rPr><w:t xml:space="preserve">' . dx_t($pz) . '</w:t></w:r>';
    }
    return $out;
}
function dx_p(string $testo, array $o = []): string
{
    $pPr = ($o['stile'] ?? '') ? '<w:pStyle w:val="' . $o['stile'] . '"/>' : '';
    if (!empty($o['elenco'])) $pPr .= '<w:numPr><w:ilvl w:val="0"/><w:numId w:val="12"/></w:numPr>';
    $pPr .= '<w:spacing ' . (isset($o['prima']) ? 'w:before="' . $o['prima'] . '" ' : '') . 'w:after="' . ($o['dopo'] ?? 144) . '" w:line="240" w:lineRule="auto"/>';
    if (!empty($o['rientro'])) $pPr .= '<w:ind w:left="' . $o['rientro'] . '"/>';
    $pPr .= '<w:jc w:val="' . ($o['jc'] ?? 'both') . '"/>';
    return '<w:p><w:pPr>' . $pPr . '</w:pPr>' . dx_runs($testo, !empty($o['b']), (int)($o['sz'] ?? 0)) . '</w:p>';
}
function dx_testo(string $t): string
{
    $x = '';
    foreach (preg_split('/\r?\n/', trim($t)) as $riga) {
        if (trim($riga) === '') continue;
        if (preg_match('/^\s*[-•*]\s+(.*)$/u', $riga, $m) && !preg_match('/^\s*\*\*/', $riga)) $x .= dx_p($m[1], ['elenco' => true, 'stile' => 'Paragrafoelenco']);
        else $x .= dx_p($riga);
    }
    return $x;
}
function dx_tabella(array $intest, array $righe, array $larg): string
{
    $grid = implode('', array_map(fn($w) => "<w:gridCol w:w=\"$w\"/>", $larg));
    $riga = function (array $celle, bool $b) use ($larg) {
        $x = '<w:tr><w:trPr><w:jc w:val="center"/></w:trPr>';
        foreach ($celle as $i => $c) $x .= '<w:tc><w:tcPr><w:tcW w:w="' . $larg[$i] . '" w:type="dxa"/><w:vAlign w:val="center"/></w:tcPr>' . dx_p((string)$c, ['b' => $b, 'dopo' => 60, 'prima' => 60, 'jc' => 'left']) . '</w:tc>';
        return $x . '</w:tr>';
    };
    $x = '<w:tbl><w:tblPr><w:tblStyle w:val="Grigliatabella"/><w:tblW w:w="0" w:type="auto"/><w:jc w:val="center"/><w:tblLook w:val="04A0" w:firstRow="1" w:lastRow="0" w:firstColumn="1" w:lastColumn="0" w:noHBand="0" w:noVBand="1"/></w:tblPr><w:tblGrid>' . $grid . '</w:tblGrid>';
    $x .= $riga($intest, true);
    foreach ($righe as $r) $x .= $riga($r, false);
    return $x . '</w:tbl>' . dx_p('', ['dopo' => 60]);
}
function preventivo_euro(?float $v): string { return $v === null ? '€ ' : '€ ' . number_format($v, (fmod($v, 1.0) == 0.0 ? 0 : 2), ',', '.'); }
function preventivo_docx(array $p): string
{
    if (!class_exists('ZipArchive')) errore('Sul server manca l\'estensione PHP "zip": impossibile creare il Word.', 500);
    $P = preventivo_json($p);
    $it = fn($d) => $d ? date('d/m/Y', strtotime($d)) : '';
    $b = dx_p($P['titolo'], ['b' => true, 'sz' => 48, 'jc' => 'center', 'dopo' => 240]);
    $b .= dx_p("**Prot.**: {$P['protocollo']} del " . $it($P['data']), ['jc' => 'left']);
    $b .= dx_p('Spett.le', ['rientro' => 4395, 'jc' => 'left']);
    foreach (preg_split('/\r?\n/', trim($P['destinatario'])) as $r) if (trim($r) !== '') $b .= dx_p(trim($r), ['rientro' => 4395, 'jc' => 'left']);
    if ($P['attenzione'] !== '') $b .= dx_p($P['attenzione'], ['rientro' => 4395, 'jc' => 'left']);
    $b .= dx_p('', []);
    $b .= dx_p('**' . ($P['luogo'] !== '' ? $P['luogo'] . ', ' : '') . $it($P['data']) . '**');
    if ($P['referente'] !== '') $b .= dx_p("**Referente**: {$P['referente']}");
    $b .= dx_p('**Oggetto:** ' . $P['oggetto']);
    $n = 0;
    foreach ($P['sezioni'] as $s) {
        $n++;
        $b .= dx_p($n . '. ' . $s['titolo'], ['stile' => 'Titolo2', 'prima' => 120]);
        $b .= dx_testo($s['testo']);
        if ($s['tipo'] === 'offerta') $b .= dx_tabella(['Soluzione', 'Valore economico'], array_map(fn($r) => [$r['soluzione'], trim(preventivo_euro($r['importo']) . ' ' . $r['nota'])], $s['righe']), [2905, 2335]);
        if ($s['tipo'] === 'tariffe') $b .= dx_tabella($s['intest'] ?? ['Voce', 'Importo'], array_map(fn($r) => [$r['voce'], $r['importo']], $s['righe']), [4200, 3000]);
        if (($s['dopo'] ?? '') !== '') $b .= dx_testo($s['dopo']);
    }
    $mod = __DIR__ . '/lib/modelli/preventivo.docx';
    if (!is_file($mod)) errore('Manca il modello Word sul server: carica il file preventivo.docx nella cartella public_html/lib/modelli.', 500);
    if (!class_exists('ZipArchive')) errore("Sul server manca l'estensione PHP zip: attivala in hPanel (Avanzate → Configurazione PHP → Estensioni → zip).", 500);
    $tmp = tempnam(sys_get_temp_dir(), 'prev');
    copy($mod, $tmp);
    $z = new ZipArchive();
    if ($z->open($tmp) !== true) errore('Modello Word non leggibile.', 500);
    $doc = $z->getFromName('word/document.xml');
    $z->addFromString('word/document.xml', str_replace('{{CORPO}}', $b, $doc));
    $z->close();
    return $tmp;
}

/* ---------- Dati Project (analitica da Excel) ---------- */
/** Righe dell'analitica valide: solo import completati dell'azienda corrente. */
function pa_ok(string $a): string { return "$a.azienda_id = " . AZ() . " AND $a.import_id IN (SELECT id FROM prj_import_excel WHERE azienda_id = " . AZ() . " AND stato = 'completato')"; }
function pie_import(int $id): array
{
    $st = db()->prepare('SELECT * FROM prj_import_excel WHERE id = ? AND azienda_id = ?');
    $st->execute([$id, AZ()]);
    $r = $st->fetch();
    if (!$r) errore('Import non trovato.', 404);
    return $r;
}
function pie_scrivi(array $campi, array $buf): void
{
    $riga = '(' . implode(', ', array_fill(0, count($campi) + 2, '?')) . ')';
    db()->prepare('INSERT INTO prj_analitica (azienda_id, import_id, ' . implode(', ', $campi) . ') VALUES ' . implode(', ', array_fill(0, count($buf), $riga)))->execute(array_merge(...$buf));
}

/** Copia una riga in un'altra azienda (stesse colonne, nuovo id). */
function copia_riga(string $tab, int $id, int $az, array $cambia): int
{
    $st = db()->prepare("SELECT * FROM $tab WHERE id = ?");
    $st->execute([$id]);
    $r = $st->fetch();
    unset($r['id']);
    $g = db()->prepare("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND EXTRA LIKE '%GENERATED%'"); $g->execute([$tab]);
    foreach ($g->fetchAll(PDO::FETCH_COLUMN) as $c) unset($r[$c]);   // colonne calcolate (es. dipendenti.nominativo)
    $r = array_merge($r, array_intersect_key($cambia, $r), ['azienda_id' => $az]);
    unset($r['creato'], $r['creato_da']);   // la copia è un record nuovo: data e autore li mette il database
    foreach (['aggiornato'] as $c) if (array_key_exists($c, $r)) $r[$c] = gmdate('Y-m-d H:i:s');
    if (array_key_exists('versione', $r)) $r['versione'] = 1;
    $cols = array_keys($r);
    db()->prepare("INSERT INTO $tab (`" . implode('`, `', $cols) . '`) VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')')->execute(array_values($r));
    return (int)db()->lastInsertId();
}

/**
 * Duplica un'anagrafica nell'azienda $az. Se lì esiste già (stesso nome/codice) restituisce quella.
 * Le anagrafiche collegate (cliente del cantiere, destinazione, dipendenti, articoli del listino, voce di spesa...) vengono cercate per nome/codice e, se mancano, copiate.
 * Ritorna [id nella nuova azienda, true se è stato creato].
 */
function duplica_in_azienda(string $tipo, int $id, int $az, string $chi): array
{
    [$tab, $chiave] = DUP_TABELLE[$tipo];
    $st = db()->prepare("SELECT * FROM $tab WHERE id = ?");
    $st->execute([$id]);
    $r = $st->fetch();
    if (!$r) return [0, false];
    $rif = fn(string $t, $v) => $v ? duplica_in_azienda($t, (int)$v, $az, $chi)[0] : null;
    $cambia = ['aggiornato_da' => $chi];
    if ($tipo === 'cantiere') {
        $cambia += ['cliente_id' => $rif('cliente', $r['cliente_id']), 'cliente_fatt_id' => $rif('cliente', $r['cliente_fatt_id']),
            'destinazione_id' => $rif('destinazione', $r['destinazione_id']), 'conto_ricavo_id' => $rif('conto', $r['conto_ricavo_id'])];
        $r['cliente_id'] = $cambia['cliente_id'];
    }
    if ($tipo === 'articolo') $cambia['conto_id'] = $rif('conto', $r['conto_id']);
    if ($tipo === 'listino') {
        $cambia['divisione_id'] = divisione_di($az, 'facility'); $cambia['codice'] = null;   // divisione dell'altra azienda; il codice resta libero
        $cambia['cliente_id'] = $rif('cliente', $r['cliente_id']);
        if ($r['cliente_id'] === null && $r['cantiere_id'] !== null) $cambia['cantiere_id'] = $rif('cantiere', $r['cantiere_id']);
    }
    // esiste già nell'altra azienda?
    if ($tipo !== 'listino') {
        $w = implode(' AND ', array_map(fn($c) => "$c <=> ?", $chiave));
        $st = db()->prepare("SELECT id FROM $tab WHERE azienda_id = ? AND $w LIMIT 1");
        $st->execute(array_merge([$az], array_map(fn($c) => $r[$c], $chiave)));
        if ($e = $st->fetch()) return [(int)$e['id'], false];
        if ($tipo === 'dipendente') foreach (['codice_fiscale', 'codice_project'] as $c) if ($r[$c]) {
            $st = db()->prepare("SELECT nominativo FROM dipendenti WHERE azienda_id = ? AND $c = ?");
            $st->execute([$az, $r[$c]]);
            if ($x = $st->fetch()) errore(($c === 'codice_fiscale' ? 'Codice fiscale' : 'Codice project') . " di {$r['nominativo']} già usato in " . nome_azienda($az) . " da {$x['nominativo']}.");
        }
    }
    if ($tipo === 'cantiere') {
        $cambia['id_riga'] = prossimo_id_riga();
        if ($r['codice_project']) {
            $st = db()->prepare('SELECT nome FROM v_cantieri_facility WHERE azienda_id = ? AND codice_project = ?');
            $st->execute([$az, $r['codice_project']]);
            if ($x = $st->fetch()) errore("Il codice project {$r['codice_project']} in " . nome_azienda($az) . " è già usato dal cantiere \"{$x['nome']}\".");
        }
    }
    if ($tipo === 'cantiere') {
        $c = array_intersect_key($r, array_flip(array_merge(CANT_BASE, CANT_EXT['facility'])));
        foreach ($cambia as $k => $v) if ($k !== 'aggiornato_da') $c[$k] = $v;
        $c['azienda_id'] = $az; $c['area_id'] = null;
        $st = db()->prepare('SELECT 1 FROM v_cantieri_facility WHERE azienda_id = ? AND codice = ?'); $st->execute([$az, $c['codice']]);
        if ($st->fetch() || str_starts_with((string)$c['codice'], 'FM-')) $c['codice'] = 'FM-' . $c['id_riga'];
        $nuovo = cant_scrivi(0, $c, 'facility', $az, $chi);
    } else $nuovo = copia_riga($tab, $id, $az, $cambia);
    if ($tipo === 'dipendente') dip_div_scrivi($nuovo, 'facility', $az);
    if ($tipo === 'cantiere') {   // anche canoni, budget ore e previsti dei dipendenti (con i dipendenti dell'altra azienda)
        $mc = []; $mb = [];
        $st = db()->prepare('SELECT * FROM canoni WHERE cantiere_id = ? ORDER BY id');
        $st->execute([$id]);
        foreach ($st->fetchAll() as $x) {
            db()->prepare('INSERT INTO canoni (cantiere_id, descrizione, importo, frequenza_id, fatturazione, conto_ricavo_id, inizio, fine, note, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$nuovo, $x['descrizione'], $x['importo'], $x['frequenza_id'], $x['fatturazione'], $rif('conto', $x['conto_ricavo_id']), $x['inizio'], $x['fine'], $x['note'], $chi]);
            $mc[(int)$x['id']] = (int)db()->lastInsertId();
        }
        $st = db()->prepare('SELECT * FROM budget_ore WHERE cantiere_id = ? ORDER BY id');
        $st->execute([$id]);
        foreach ($st->fetchAll() as $x) {
            db()->prepare('INSERT INTO budget_ore (cantiere_id, canone_id, descrizione, inizio, fine, ore, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, ?)')
                ->execute([$nuovo, $mc[(int)$x['canone_id']], $x['descrizione'], $x['inizio'], $x['fine'], $x['ore'], $chi]);
            $mb[(int)$x['id']] = (int)db()->lastInsertId();
        }
        $st = db()->prepare('SELECT * FROM v_assunzioni WHERE cantiere_id = ? ORDER BY id');
        $st->execute([$id]);
        $sommA = db()->prepare('SELECT budget_id FROM assunzioni_sommati WHERE assunzione_id = ?');
        foreach ($st->fetchAll() as $a) {
            $did = $a['dipendente_id'] ? duplica_in_azienda('dipendente', (int)$a['dipendente_id'], $az, $chi)[0] : null;
            db()->prepare('INSERT INTO assunzioni (id_riga, cantiere_id, dipendente_id, cantiere_testo, inizio, fine, ore, budget_id, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)')
                ->execute([prossimo_id_riga(), $nuovo, $did, $a['cantiere_testo'], $a['inizio'], $a['fine'], $a['ore'], $mb[(int)$a['budget_id']] ?? null, $chi]);
            $na = (int)db()->lastInsertId(); $sommA->execute([$a['id']]);
            foreach ($sommA->fetchAll(PDO::FETCH_COLUMN) as $sb) if (isset($mb[(int)$sb])) db()->prepare('INSERT IGNORE INTO assunzioni_sommati (assunzione_id, budget_id) VALUES (?, ?)')->execute([$na, $mb[(int)$sb]]);
        }
    }
    if ($tipo === 'listino') {
        $st = db()->prepare('SELECT * FROM listino_righe WHERE listino_id = ?');
        $st->execute([$id]);
        foreach ($st->fetchAll() as $x) db()->prepare('INSERT INTO listino_righe (listino_id, articolo_id, um, prezzo) VALUES (?, ?, ?, ?)')
            ->execute([$nuovo, duplica_in_azienda('articolo', (int)$x['articolo_id'], $az, $chi)[0], $x['um'], $x['prezzo']]);
    }
    return [$nuovo, true];
}

function pubblico(array $u): array
{
    $d = divisione_corrente(); $az = (int)($_SESSION['azienda'] ?? 0);
    $divs = $az ? array_map(fn($x) => ['id' => (int)$x['id'], 'codice' => $x['codice'], 'nome' => $x['nome'], 'ruolo' => $x['ruolo'], 'solaLettura' => (int)$x['sola_lettura'],
        'ruoloNome' => $x['ruolo'] === 'admin' ? 'Amministratore generale' : (ruoli_div((int)$x['id'])[$x['ruolo']] ?? $x['ruolo'])], divisioni_utente($u, $az)) : [];
    $menu = [];   // menu configurato per la divisione: [chiave => [etichetta, padre, ordine, nascosta]]
    if ($d) foreach (db()->query('SELECT chiave, etichetta, padre, ordine, nascosta FROM menu_cfg WHERE divisione_id = ' . (int)$d['id']) as $m) $menu[$m['chiave']] = [$m['etichetta'], $m['padre'], $m['ordine'] === null ? null : (int)$m['ordine'], (int)$m['nascosta']];
    return ['divisioni' => $divs, 'divisioneId' => $d ? (int)$d['id'] : 0, 'divisione' => $d['codice'] ?? '', 'divisioneNome' => $d['nome'] ?? '', 'menu' => (object)$menu,
        'adminAzienda' => $az ? admin_azienda($u, $az) : false, 'puoAmministrare' => (bool)aziende_amministrate($u),
        'id' => (int)$u['id'], 'username' => $u['username'], 'nome' => $u['nome'], 'ruolo' => $u['ruolo'],
        'ruoloNome' => $u['ruolo'] === 'admin' ? 'Amministratore generale' : ($d ? (ruoli_div((int)$d['id'])[$u['ruolo']] ?? $u['ruolo']) : ''),
        'areaId' => $u['area_id'] === null ? 0 : (int)$u['area_id'], 'area' => $u['area'] ?? '', 'cambioPassword' => (int)$u['cambio_password'] === 1,
        'permessi' => array_map(fn($f) => permesso($u, $f), array_combine($fk = array_keys(FUNZIONI + FUNZIONI_STRADE), $fk)),   // v193: dal calcolo del server (funzioni spente nella divisione comprese)
        'flussi' => $d && ($d['codice'] ?? '') === 'strade' ? ['listini' => lf_puo_proporre($u) ? 'proponi' : (array_filter(flusso_doc_passi_aut(lf_flusso(), null), fn($p) => $u['ruolo'] === 'admin' || in_array($u['ruolo'], (array)$p['ruoli'], true)) ? 'autorizza' : ''),
            'contratti_passivi' => cpa_puo_proporre($u) ? 'proponi' : (array_filter(flusso_doc_passi_aut(cpa_flusso(), null), fn($p) => $u['ruolo'] === 'admin' || in_array($u['ruolo'], (array)$p['ruoli'], true)) ? 'autorizza' : '')] : (object)[],   // v213: ruolo nei flussi dei documenti
        'aziende' => array_map(fn($a) => ['id' => (int)$a['id'], 'nome' => $a['nome']], aziende_utente($u)),
        'aziendaId' => (int)($_SESSION['azienda'] ?? 0), 'azienda' => nome_azienda($_SESSION['azienda'] ?? 0),
        'programmi' => array_map(fn($p) => livello_programma($u, $p), array_combine(array_keys(TIPI_DIVISIONE), array_keys(TIPI_DIVISIONE)))];
}

/** Budget ore più recente del cantiere; se non ne ha, crea un canone (senza importo) e un budget vuoto. */
function budget_predefinito(int $cid, string $chi): int
{
    $st = db()->prepare('SELECT b.id FROM budget_ore b JOIN canoni cn ON cn.id = b.canone_id WHERE b.cantiere_id = ? ORDER BY cn.inizio DESC, b.id DESC LIMIT 1');
    $st->execute([$cid]);
    if ($id = $st->fetch()['id'] ?? null) return (int)$id;
    $st = db()->prepare('SELECT inizio, fine FROM v_cantieri_facility WHERE id = ?');
    $st->execute([$cid]);
    $k = $st->fetch();
    db()->prepare('INSERT INTO canoni (cantiere_id, inizio, fine, aggiornato_da) VALUES (?, ?, ?, ?)')->execute([$cid, $k['inizio'] ?? null, $k['fine'] ?? null, $chi]);
    $cn = (int)db()->lastInsertId();
    db()->prepare('INSERT INTO budget_ore (cantiere_id, canone_id, ore, aggiornato_da) VALUES (?, ?, ?, ?)')->execute([$cid, $cn, json_encode(array_fill(0, 28, 0.0)), $chi]);
    return (int)db()->lastInsertId();
}

/** Mese teorico importato da Excel: va sul budget del cantiere se ne ha uno solo (o nessuno: lo crea). False se ne ha più di uno. */
function ore_su_budget(int $cid, string $ore, ?string $inizio, string $chi): bool
{
    $st = db()->prepare('SELECT COUNT(*) n FROM budget_ore WHERE cantiere_id = ?');
    $st->execute([$cid]);
    if ((int)$st->fetch()['n'] > 1) return false;
    db()->prepare('UPDATE budget_ore SET ore = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute([$ore, $chi, budget_predefinito($cid, $chi)]);
    return true;
}

/** Canoni con importo, con i dati del cantiere, nel formato atteso da rate_cantiere(). */
function sql_canoni_rate(): string
{
    return 'SELECT k.*, cn.id AS canone_id, cn.descrizione AS canone_desc, cn.importo AS canone_mensile, cn.inizio, cn.fine, cn.fatturazione, cn.frequenza_id, cn.conto_ricavo_id,
        f.mesi AS freq_mesi, f.nome AS frequenza, c.ragione_sociale AS cliente, COALESCE(cf.ragione_sociale, c.ragione_sociale) AS cliente_fatt,
        COALESCE(k.cliente_fatt_id, k.cliente_id) AS cf_id, d.nome AS destinazione, az.nome AS azienda, ct.id AS contr_id, CONCAT(ct.numero, CHAR(47), ct.anno) AS contr_prot, ct.magg_parziale
        FROM canoni cn JOIN v_cantieri_facility k ON k.id = cn.cantiere_id JOIN clienti c ON c.id = k.cliente_id LEFT JOIN clienti cf ON cf.id = k.cliente_fatt_id
        LEFT JOIN v_contratti ct ON ct.id = cn.contratto_id LEFT JOIN clienti cfc ON cfc.id = ct.cliente_fatt_id
        LEFT JOIN aziende az ON az.id = k.azienda_id LEFT JOIN frequenze_fatturazione f ON f.id = cn.frequenza_id LEFT JOIN destinazioni d ON d.id = k.destinazione_id
        WHERE cn.importo > 0';
}

/** Previsto di un dipendente (assunzione) controllato. */
function assunzione_valida($a): array
{
    if (!is_array($a)) errore('Previsto del dipendente non valido.');
    $nome = testo($a['dipendente'] ?? '', 160, true, 'Dipendente');
    $ai = data_iso($a['inizio'] ?? '', "data inizio di $nome");
    $af = data_iso($a['fine'] ?? '', "data fine di $nome");
    if ($ai && $af && $af < $ai) errore("Date non valide per $nome.");
    $somm = [];
    foreach ((array)($a['sommati'] ?? []) as $x) if (is_array($x) && count($x) === 2) $somm[] = [(int)$x[0], (int)$x[1]];
    return ['id' => (int)($a['id'] ?? 0), 'dipendente' => $nome, 'inizio' => $ai, 'fine' => $af, 'ore' => ore_valide($a['ore'] ?? null), 'sommati' => $somm];
}

/** Come numero_o_null ma con più decimali (prezzi a 4, quantità a 3 decimali nei documenti). */
function numero_dec_o_null($v, string $campo, float $max, int $dec): ?float
{
    if ($v === null || $v === '') return null;
    if (!is_numeric($v)) errore("$campo non valido.");
    $f = round((float)$v, $dec);
    if ($f < 0 || $f > $max) errore("$campo fuori dai limiti.");
    return $f;
}
function numero_o_null($v, string $campo, float $max): ?float
{
    if ($v === null || $v === '') return null;
    if (!is_numeric($v)) errore("$campo non valido.");
    $f = round((float)$v, 2);
    if ($f < 0 || $f > $max) errore("$campo fuori dai limiti.");
    return $f;
}

function richiesta_json(array $r): array
{
    [$pid, $pnum] = array_pad(explode('|', (string)($r['prev_orig'] ?? ''), 2), 2, '');
    return richiesta_json_base($r) + ['preventivoId' => (int)$pid, 'preventivo' => $pnum];
}
function richiesta_json_base(array $r): array
{
    return ['id' => (int)$r['id'], 'numero' => sprintf('%d/%03d', $r['anno'], $r['numero']), 'anno' => (int)$r['anno'], 'data' => $r['data_richiesta'],
        'origine' => $r['origine'] ?? '', 'emailMittente' => $r['email_mittente'] ?? '', 'riconoscimento' => $r['riconoscimento'] ?? '',
        'clienteId' => (int)$r['cliente_id'], 'cliente' => $r['ragione_sociale'], 'clienteFattId' => (int)($r['cliente_fatt_id'] ?? 0), 'clienteFatt' => $r['cliente_fatt'] ?? '', 'destinazioneId' => (int)($r['destinazione_id'] ?? 0), 'destinazione' => $r['destinazione'] ?? '',
        'cantiereId' => (int)($r['cantiere_id'] ?? 0), 'cantiere' => $r['cantiere'] ?? '', 'servizioId' => (int)($r['servizio_id'] ?? 0), 'servizio' => $r['servizio'] ?? '',
        'oggetto' => $r['oggetto'], 'descrizione' => $r['descrizione'] ?? '', 'categoria' => $r['categoria'], 'importo' => $r['importo'] === null ? null : (float)$r['importo'],
        'budgetOre' => $r['budget_ore'] === null ? null : (float)$r['budget_ore'], 'stato' => $r['stato'], 'nAllegati' => (int)$r['n_allegati'],
        'nRapportini' => (int)$r['n_rapportini'], 'totRendiconto' => $r['tot_rendiconto'] === null ? null : (float)$r['tot_rendiconto'], 'oreCollegate' => (float)$r['ore_collegate'], 'aggiornato' => $r['aggiornato'], 'aggiornatoDa' => $r['aggiornato_da'],
        'allegati' => array_map('allegato_json', allegati_di('richiesta', (int)$r['id']))];
}

function allegato_json(array $a): array
{
    return ['id' => (int)$a['id'], 'nome' => $a['nome'], 'mime' => $a['mime'], 'dimensione' => (int)$a['dimensione'], 'caricato' => $a['caricato'], 'caricatoDa' => $a['caricato_da'],
        'tipoAllegatoId' => (int)($a['categoria_id'] ?? 0), 'tipoAllegato' => $a['tipo_nome'] ?? '', 'app' => (int)($a['app_in'] ?? 0), 'appLetture' => (int)($a['app_letture'] ?? 0)];
}

function allegati_di(string $tipo, int $ref): array
{
    static $app = null; $app ??= colonna_esiste('doc_categorie', 'in_app') && tabella_esiste('app_letture');   // categoria «nell'app» (documenti importanti) e conferme di lettura
    $st = db()->prepare('SELECT a.id, a.nome, a.mime, a.dimensione, a.caricato, a.caricato_da, a.categoria_id, t.nome AS tipo_nome, COALESCE(t.in_fatturazione, 0) AS in_fatturazione'
        . ($app ? ', (COALESCE(t.in_app, 0) = 1 OR COALESCE(tp.in_app, 0) = 1 OR COALESCE(tg.in_app, 0) = 1) AS app_in, (SELECT COUNT(*) FROM app_letture l WHERE l.allegato_id = a.id) AS app_letture' : '') . '
        FROM allegati a LEFT JOIN doc_categorie t ON t.id = a.categoria_id' . ($app ? ' LEFT JOIN doc_categorie tp ON tp.id = t.padre_id LEFT JOIN doc_categorie tg ON tg.id = tp.padre_id' : '') . ' WHERE a.tipo = ? AND a.ref_id = ? ORDER BY a.id');
    $st->execute([$tipo, $ref]);
    return $st->fetchAll();
}

function elimina_allegati(string $tipo, int $ref): void
{
    $st = db()->prepare('SELECT id, file FROM allegati WHERE tipo = ? AND ref_id = ?');
    $st->execute([$tipo, $ref]);
    foreach ($st->fetchAll() as $a) @unlink(cartella_allegati() . '/' . $a['file']);
    db()->prepare('DELETE FROM allegati WHERE tipo = ? AND ref_id = ?')->execute([$tipo, $ref]);
}

function documento_cliente(int $id): array
{
    $st = db()->prepare('SELECT d.* FROM v_documenti_cliente d JOIN clienti c ON c.id = d.cliente_id WHERE d.id = ? AND c.azienda_id = ?');
    $st->execute([$id, AZ()]);
    $d = $st->fetch();
    if (!$d) errore('Documento non trovato.', 404);
    return $d;
}

function mese_analitica_aperto(array $in): array
{
    $y = (int)($in['anno'] ?? 0); $m = (int)($in['mese'] ?? 0);
    if ($y < 2000 || $m < 1 || $m > 12) errore('Mese non valido.');
    $st = db()->prepare('SELECT chiuso FROM mesi_analitica WHERE anno = ? AND mese = ? AND azienda_id = ?');
    $st->execute([$y, $m, AZ()]);
    if ((int)($st->fetch()['chiuso'] ?? 0) === 1) errore(sprintf('Il mese %02d/%04d dell\'analitica è chiuso: riaprilo per modificarlo.', $m, $y));
    return [$y, $m];
}

function rendiconto_bloccato(int $qid): bool
{
    $st = db()->prepare("SELECT COUNT(*) n FROM v_rapportini WHERE richiesta_id = ? AND stato IN ('fatturabile','fatturato')");
    $st->execute([$qid]);
    return (int)$st->fetch()['n'] > 0;
}

/** Articoli con prezzo per una richiesta: prima il listino del cantiere, poi quello del cliente di fatturazione, poi gli altri articoli (prezzo a mano). */
function prezzi_disponibili(array $q): array
{
    $data = $q['data_richiesta'] ?: gmdate('Y-m-d');
    $cant = $q['cantiere_id'] !== null ? (int)$q['cantiere_id'] : 0;
    $cli = (int)$q['cliente_id'];
    if ($cant) { $st = db()->prepare('SELECT COALESCE(cliente_fatt_id, cliente_id) c FROM v_cantieri_facility WHERE id = ?'); $st->execute([$cant]); $cli = (int)($st->fetch()['c'] ?? $cli); }
    if (!empty($q['cliente_fatt_id'])) $cli = (int)$q['cliente_fatt_id'];   // il cliente di fatturazione della richiesta individua il listino
    $out = [];
    $visti = [];
    $valido = "l.divisione_id = " . (int)(divisione_corrente()['id'] ?? 0) . ' AND l.attivo = 1 AND (l.valido_dal IS NULL OR l.valido_dal <= ?) AND (l.valido_al IS NULL OR l.valido_al >= ?)';
    foreach ([['cantiere', 'l.cantiere_id = ?', $cant], ['cliente', 'l.cliente_id = ?', $cli]] as [$orig, $w, $ref]) {
        if (!$ref) continue;
        $st = db()->prepare("SELECT r.articolo_id, r.um, r.prezzo, l.id AS listino_id, l.nome AS listino, a.codice, a.descrizione FROM listino_righe r JOIN listini l ON l.id = r.listino_id
            JOIN articoli a ON a.id = r.articolo_id WHERE $w AND $valido ORDER BY l.valido_dal DESC, l.id DESC");
        $st->execute([$ref, $data, $data]);
        foreach ($st as $r) {
            $k = $orig . (int)$r['articolo_id'];
            if (isset($visti[$k])) continue;
            $visti[$k] = 1;
            $visti['any' . (int)$r['articolo_id']] = 1;
            $out[] = ['articoloId' => (int)$r['articolo_id'], 'codice' => $r['codice'], 'descrizione' => $r['descrizione'], 'um' => $r['um'], 'prezzo' => (float)$r['prezzo'],
                'origine' => $orig, 'listinoId' => (int)$r['listino_id'], 'listino' => $r['listino']];
        }
    }
    foreach (db()->query('SELECT * FROM articoli a WHERE attivo = 1 AND azienda_id = ' . AZ() . ' AND ' . in_div('articoli', 'a') . ' ORDER BY codice') as $a)
        if (!isset($visti['any' . (int)$a['id']])) $out[] = ['articoloId' => (int)$a['id'], 'codice' => $a['codice'], 'descrizione' => $a['descrizione'], 'um' => $a['um'], 'prezzo' => null,
            'origine' => 'manuale', 'listinoId' => 0, 'listino' => ''];
    return $out;
}

/** La richiesta vale per il cantiere se lo indica; se non indica il cantiere, se è dello stesso cliente, cliente di fatturazione o destinazione. */
function nome_azienda($id): string
{
    static $n = null;
    if ($n === null) { $n = []; foreach (db()->query('SELECT id, nome FROM aziende') as $a) $n[(int)$a['id']] = $a['nome']; }
    return $id ? ($n[(int)$id] ?? '') : '';
}

function descrizione_giust(string $cod): string
{
    $st = db()->prepare('SELECT descrizione FROM giustificativi WHERE codice = ?');
    $st->execute([$cod]);
    return (string)($st->fetch()['descrizione'] ?? $cod);
}

function richiesta_per_cantiere(array $q, array $k): bool
{
    if ($q['cantiere_id'] !== null) return (int)$q['cantiere_id'] === (int)$k['id'];
    return (int)$q['cliente_id'] === (int)$k['cliente_id'] || (int)$q['cliente_id'] === (int)($k['cliente_fatt_id'] ?? 0)
        || (!empty($q['cliente_fatt_id']) && (int)$q['cliente_fatt_id'] === (int)($k['cliente_fatt_id'] ?: $k['cliente_id']))
        || ($q['destinazione_id'] !== null && (int)$q['destinazione_id'] === (int)($k['destinazione_id'] ?? 0));
}

function richiesta_visibile(array $u, int $id): array
{
    $st = db()->prepare('SELECT * FROM v_richieste_extra WHERE id = ? AND azienda_id = ?');
    $st->execute([$id, AZ()]);
    $q = $st->fetch();
    if (!$q) errore('Richiesta non trovata.', 404);
    if ($u['ruolo'] !== 'admin' && $u['area_id'] !== null) {
        $st = $q['cantiere_id'] !== null ? db()->prepare('SELECT 1 FROM v_cantieri_facility WHERE id = ? AND area_id = ?') : db()->prepare('SELECT 1 FROM v_cantieri_facility WHERE cliente_id = ? AND area_id = ? LIMIT 1');
        $st->execute([$q['cantiere_id'] ?? $q['cliente_id'], (int)$u['area_id']]);
        if (!$st->fetch()) errore('Richiesta non visibile per la tua area.', 404);
    }
    return $q;
}

function rapportino_visibile(array $u, int $id): array
{
    $st = db()->prepare('SELECT * FROM v_rapportini WHERE id = ?');
    $st->execute([$id]);
    $r = $st->fetch();
    if (!$r) errore('Rapportino non trovato.', 404);
    cantiere_visibile($u, (int)$r['cantiere_id']);
    return $r;
}

/** Celle [riga, giorno] del cantiere e mese indicati, controllate. */
function valida_celle($celle, int $cid, int $y, int $m): array
{
    if (!is_array($celle) || !$celle || count($celle) > 400) errore('Seleziona almeno una cella.');
    $nd = giorni_mese($y, $m);
    $out = [];
    foreach ($celle as $c) {
        $riga = (string)($c['riga'] ?? '');
        $g = (int)($c['giorno'] ?? 0);
        if ($g < 1 || $g > $nd) errore('Giorno non valido.');
        nome_riga($cid, $y, $m, $riga);
        $out[$riga . '|' . $g] = [$riga, $g];
    }
    return array_values($out);
}

function blocca_se_fatturate(int $cid, int $y, int $m, array $celle, int $escludi): void
{
    $st = db()->prepare("SELECT r.id FROM collegamenti_extra ce JOIN v_rapportini r ON r.id = ce.rapportino_id
        WHERE ce.cantiere_id = ? AND ce.anno = ? AND ce.mese = ? AND ce.riga = ? AND ce.giorno = ? AND r.stato IN ('fatturabile','fatturato') AND r.id <> ?");
    foreach ($celle as [$riga, $g]) {
        $st->execute([$cid, $y, $m, $riga, $g, $escludi]);
        if ($st->fetch()) errore("Il giorno $g è collegato a un rapportino già in fatturazione: non può essere spostato.");
    }
}

function pulisci_rapportini_vuoti(): void
{
    $vuoti = db()->query("SELECT r.id FROM v_rapportini r WHERE r.stato = 'in_corso' AND r.manuale = 0 AND NOT EXISTS (SELECT 1 FROM collegamenti_extra ce WHERE ce.rapportino_id = r.id)
        AND NOT EXISTS (SELECT 1 FROM allegati a WHERE a.tipo = 'rapportino' AND a.ref_id = r.id)")->fetchAll();
    foreach ($vuoti as $v) db()->prepare('DELETE FROM md_teste WHERE id = (SELECT testa_id FROM rapportini WHERE id = ?)')->execute([$v['id']]);
}

function completa_login(array $u, string $user, string $avviso = ''): void
{
    db()->prepare('DELETE FROM login_tentativi WHERE username = ?')->execute([$user]);
    session_regenerate_id(true);
    unset($_SESSION['otp']);
    $_SESSION['uid'] = (int)$u['id'];
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    // azienda di lavoro: se l'utente ne ha una sola entra direttamente, altrimenti la sceglie dopo l'accesso
    $az = aziende_utente($u);
    $_SESSION['azienda'] = count($az) === 1 ? (int)$az[0]['id'] : 0;
    $_SESSION['divisione'] = 0;
    db()->prepare('UPDATE utenti SET ultimo_accesso = UTC_TIMESTAMP() WHERE id = ?')->execute([$u['id']]);
    registra('login');
    $cu = utente_corrente(true);
    if ($cu) { divisione_corrente(true); $cu = scegli_divisione_unica($cu); }
    json_out(['utente' => pubblico($cu), 'csrf' => $_SESSION['csrf'], 'avviso' => $avviso]);
}

function invia_codice(array $u): string
{
    $codice = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $_SESSION['otp'] = ['uid' => (int)$u['id'], 'username' => $u['username'], 'hash' => hash_hmac('sha256', $codice, $_SESSION['csrf'] . $u['id']),
        'scade' => time() + 600, 'tentativi' => 0, 'inviato' => time()];
    $app = nome_app();
    try {
        invia_email($u['email'], "Codice di accesso $app: $codice",
            "Ciao " . ($u['nome'] ?: $u['username']) . ",\n\nil tuo codice di accesso a $app è:\n\n    $codice\n\nIl codice vale 10 minuti. Se non hai chiesto tu di accedere, ignora questa email e avvisa l'amministratore.\n");
    } catch (Throwable $e) {
        error_log('[previsto] email: ' . $e->getMessage());
        unset($_SESSION['otp']);
        errore('Non riesco a inviare l\'email con il codice. Controlla la configurazione email in config.php o contatta l\'amministratore.', 500);
    }
    return $codice;
}

function dispositivo_fidato(int $uid): bool
{
    $c = (string)($_COOKIE['previsto_disp'] ?? '');
    if (!preg_match('/^([a-f0-9]{24}):([a-f0-9]{64})$/', $c, $m)) return false;
    $st = db()->prepare('SELECT token_hash FROM dispositivi_fidati WHERE selettore = ? AND utente_id = ? AND scadenza > UTC_TIMESTAMP()');
    $st->execute([$m[1], $uid]);
    $h = $st->fetch()['token_hash'] ?? null;
    return $h !== null && hash_equals($h, hash('sha256', $m[2]));
}

function ricorda_dispositivo(int $uid): void
{
    $sel = bin2hex(random_bytes(12));
    $val = bin2hex(random_bytes(32));
    db()->prepare('INSERT INTO dispositivi_fidati (utente_id, selettore, token_hash, scadenza, descrizione) VALUES (?, ?, ?, UTC_TIMESTAMP() + INTERVAL 30 DAY, ?)')
        ->execute([$uid, $sel, hash('sha256', $val), mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 200)]);
    db()->exec('DELETE FROM dispositivi_fidati WHERE scadenza < UTC_TIMESTAMP()');
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    setcookie('previsto_disp', "$sel:$val", ['expires' => time() + 30 * 86400, 'path' => rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/\\') . '/',
        'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
}

function controlla_password(string $p): void
{
    if (mb_strlen($p) < 10) errore('La password deve avere almeno 10 caratteri.');
    if (!preg_match('/[A-Za-z]/', $p) || !preg_match('/\d/', $p)) errore('La password deve contenere lettere e numeri.');
}

function id_o_null(string $tabella, $v, string $campo): ?int
{
    $id = (int)$v;
    if ($id <= 0) return null;
    $az = in_array($tabella, TABELLE_AZIENDA, true);
    $st = db()->prepare("SELECT id FROM $tabella WHERE id = ?" . ($az ? ' AND azienda_id = ' . AZ() : ''));
    $st->execute([$id]);
    if (!$st->fetch()) errore("$campo non trovato" . ($az ? ' in questa azienda' : '') . '.');
    return $id;
}

function stato_cantiere(int $cid, int $y, int $m): string
{
    $st = db()->prepare('SELECT stato FROM stato_mese WHERE cantiere_id = ? AND anno = ? AND mese = ?');
    $st->execute([$cid, $y, $m]);
    return $st->fetch()['stato'] ?? 'da_inserire';
}

/** Cantiere visibile all'utente e ancora modificabile nel mese (stato "da inserire"). */
function cantiere_mese_modificabile(array $u, array $in): array
{
    $c = cantiere_visibile($u, (int)($in['cantiereId'] ?? 0));
    $y = (int)($in['anno'] ?? 0);
    $m = (int)($in['mese'] ?? 0);
    if ($y < 2000 || $y > 2100 || $m < 1 || $m > 12) errore('Mese non valido.');
    $s = stato_cantiere((int)$c['id'], $y, $m);
    if ($s !== 'da_inserire') errore('Il cantiere "' . $c['nome'] . '" è in stato ' . ($s === 'inserito' ? 'Inserito' : 'Controllato') . ' per questo mese: per modificarlo riporta prima lo stato indietro.', 409);
    return [$c, $y, $m];
}

function nome_riga(int $cid, int $y, int $m, string $riga): string
{
    if (preg_match('/^a(\d+)$/', $riga, $mm)) {
        $st = db()->prepare('SELECT dipendente FROM v_assunzioni WHERE id = ? AND cantiere_id = ?');
        $st->execute([(int)$mm[1], $cid]);
    } elseif (preg_match('/^x(\d+)$/', $riga, $mm)) {
        $st = db()->prepare('SELECT dipendente FROM v_righe_mese WHERE id = ? AND cantiere_id = ? AND anno = ? AND mese = ?');
        $st->execute([(int)$mm[1], $cid, $y, $m]);
    } else errore('Riga non valida.');
    $r = $st->fetch();
    if (!$r) errore('Riga non trovata: ricarica la pagina.', 404);
    return $r['dipendente'];
}

/** Interpreta il contenuto di una cella: ore, giustificativo di giornata (ML) o a ore (RO1,5). */
function interpreta_valore(string $v): array
{
    $s = strtoupper(str_replace([' ', ','], ['', '.'], trim($v)));
    if ($s === '') return ['tipo' => 'ore_lavorate', 'valore' => '0'];
    $giust = db()->query('SELECT codice, tipo FROM giustificativi WHERE attivo = 1')->fetchAll();
    foreach ($giust as $g) if ($g['tipo'] === 'giornata' && $s === $g['codice']) return ['tipo' => 'giornata', 'valore' => $g['codice']];
    if (is_numeric($s)) {
        $f = (float)$s;
        if ($f < 0 || $f > 24) errore('Le ore devono essere tra 0 e 24.');
        return ['tipo' => 'ore_lavorate', 'valore' => (string)$f];
    }
    usort($giust, fn($a, $b) => strlen($b['codice']) - strlen($a['codice']));
    foreach ($giust as $g) {
        if ($g['tipo'] === 'lavoro' && str_starts_with($s, $g['codice'])) {
            $n = substr($s, strlen($g['codice']));
            if ($n === '' || !is_numeric($n) || (float)$n <= 0 || (float)$n > 24) errore("Dopo {$g['codice']} indica le ore lavorate, es. {$g['codice']}2 oppure {$g['codice']}1,5.");
            return ['tipo' => 'lavoro', 'valore' => $g['codice'] . (string)(float)$n];
        }
        if ($g['tipo'] === 'ore' && str_starts_with($s, $g['codice'])) {
            $n = substr($s, strlen($g['codice']));
            if ($n === '' || !is_numeric($n) || (float)$n <= 0 || (float)$n > 24) errore("Dopo {$g['codice']} indica le ore di permesso, es. {$g['codice']}1 oppure {$g['codice']}1,5.");
            return ['tipo' => 'ore', 'valore' => $g['codice'] . (string)(float)$n];
        }
    }
    errore("\"$v\" non è un numero di ore né un giustificativo valido.");
    return [];
}

function cantieri_bloccati_dipendente(string $dip, int $y, int $m, int $escludi): array
{
    $st = db()->prepare("SELECT DISTINCT k.nome FROM v_cantieri_facility k JOIN stato_mese s ON s.cantiere_id = k.id AND s.anno = ? AND s.mese = ? AND s.stato <> 'da_inserire'
        WHERE k.id <> ? AND k.azienda_id = " . AZ() . " AND (EXISTS (SELECT 1 FROM v_assunzioni a WHERE a.cantiere_id = k.id AND UPPER(TRIM(a.dipendente)) = ?)
          OR EXISTS (SELECT 1 FROM v_righe_mese r WHERE r.cantiere_id = k.id AND r.anno = ? AND r.mese = ? AND UPPER(TRIM(r.dipendente)) = ?))");
    $st->execute([$y, $m, $escludi, $dip, $y, $m, $dip]);
    return array_column($st->fetchAll(), 'nome');
}

function transizione_consentita(array $u, string $da, string $a): bool
{
    if (!puo($u, 'rilevazione', 'M')) return false;
    if ($da === 'controllato' || $a === 'controllato') return puo($u, 'rilevazione_controllo', 'M');
    return true;
}

/* ---------- segnalazioni ---------- */
function segnalazione_numero(array $s): string { return sprintf('S%d/%03d', $s['anno'], $s['numero']); }
function segnalazione_visibile(array $u, int $id): array
{
    $st = db()->prepare('SELECT * FROM v_segnalazioni WHERE id = ? AND azienda_id = ?');
    $st->execute([$id, AZ()]);
    $s = $st->fetch();
    if (!$s) errore('Segnalazione non trovata.', 404);
    if ($s['cantiere_id'] !== null) cantiere_visibile($u, (int)$s['cantiere_id']);
    return $s;
}
/** Una segnalazione vale per il cantiere se è lo stesso, oppure dello stesso cliente o della stessa destinazione. */
function segnalazione_per_cantiere(array $s, array $k): bool
{
    // le ore di intervento stanno di solito in un cantiere extra dello stesso cliente o della stessa destinazione
    return (int)($s['cantiere_id'] ?? 0) === (int)$k['id'] || (int)$s['cliente_id'] === (int)$k['cliente_id'] || (int)$s['cliente_id'] === (int)($k['cliente_fatt_id'] ?? 0)
        || ($s['destinazione_id'] !== null && (int)$s['destinazione_id'] === (int)($k['destinazione_id'] ?? 0));
}
function segnalazioni_tabelle(): array
{
    $tipi = array_map(fn($r) => ['id' => (int)$r['id'], 'nome' => $r['nome'], 'attivo' => (int)$r['attivo']], db()->query('SELECT * FROM tipi_segnalazione ORDER BY ordine, nome')->fetchAll());
    // responsabili: utenti attivi abilitati all'azienda corrente che possono modificare le segnalazioni
    $ut = [];
    $d = divisione_corrente();
    $st = db()->prepare("SELECT u.id, u.username, u.nome, u.ruolo AS rg, x.ruolo, x.sola_lettura FROM utenti u LEFT JOIN utenti_accessi x ON x.utente_id = u.id AND x.divisione_id = ? WHERE u.attivo = 1 ORDER BY u.nome, u.username");
    $st->execute([$d ? (int)$d['id'] : 0]);
    $P = $d ? permessi_div((int)$d['id']) : [];
    foreach ($st as $x) {
        $ok = $x['rg'] === 'admin' || ($x['ruolo'] !== null && !(int)$x['sola_lettura'] && ($P[$x['ruolo']]['segnalazioni'] ?? 'N') === 'M');
        if ($ok) $ut[] = ['id' => (int)$x['id'], 'nome' => $x['nome'] ?: $x['username']];
    }
    return ['tipi' => $tipi, 'utenti' => $ut, 'canali' => CANALI_SEGNALAZIONE, 'stati' => STATI_SEGNALAZIONE];
}
function segnalazione_json(array $r): array
{
    return ['id' => (int)$r['id'], 'anno' => (int)$r['anno'], 'numero' => segnalazione_numero($r), 'data' => $r['data'], 'segnalatoDa' => $r['segnalato_da'], 'canale' => $r['canale'],
        'clienteId' => (int)$r['cliente_id'], 'cliente' => $r['ragione_sociale'] ?? '', 'destinazioneId' => (int)($r['destinazione_id'] ?? 0), 'destinazione' => $r['destinazione'] ?? '',
        'cantiereId' => (int)($r['cantiere_id'] ?? 0), 'cantiere' => $r['cantiere'] ?? '', 'tipoId' => (int)($r['tipo_id'] ?? 0), 'tipo' => $r['tipo'] ?? '', 'priorita' => $r['priorita'],
        'oggetto' => $r['oggetto'], 'descrizione' => $r['descrizione'] ?? '', 'scadenza' => $r['scadenza'] ?? '', 'responsabileId' => (int)($r['responsabile_id'] ?? 0),
        'responsabile' => $r['resp_nome'] ?: ($r['resp_user'] ?? ''), 'stato' => $r['stato'], 'aCaricoCliente' => (int)$r['a_carico_cliente'], 'richiestaId' => (int)($r['richiesta_id'] ?? 0),
        'richiesta' => !empty($r['qnum']) ? sprintf('%d/%03d', $r['qanno'], $r['qnum']) : '', 'causa' => $r['causa'] ?? '', 'azione' => $r['azione'] ?? '', 'note' => $r['note'] ?? '',
        'risoltaIl' => $r['risolta_il'] ?? '', 'chiusaIl' => $r['chiusa_il'] ?? '', 'creato' => $r['creato'], 'creatoDa' => $r['creato_da'], 'aggiornato' => $r['aggiornato'],
        'aggiornatoDa' => $r['aggiornato_da'], 'versione' => (int)$r['versione'], 'nAllegati' => (int)($r['n_allegati'] ?? 0), 'ore' => round((float)($r['ore'] ?? 0), 2)];
}
function segnalazione_dettaglio(array $s): array
{
    $st = db()->prepare("SELECT s.*, c.ragione_sociale, k.nome AS cantiere, d.nome AS destinazione, t.nome AS tipo, ut.nome AS resp_nome, ut.username AS resp_user, q.anno AS qanno, q.numero AS qnum
        FROM v_segnalazioni s JOIN clienti c ON c.id = s.cliente_id LEFT JOIN v_cantieri_facility k ON k.id = s.cantiere_id LEFT JOIN destinazioni d ON d.id = s.destinazione_id
        LEFT JOIN tipi_segnalazione t ON t.id = s.tipo_id LEFT JOIN utenti ut ON ut.id = s.responsabile_id LEFT JOIN v_richieste_extra q ON q.id = s.richiesta_id WHERE s.id = ?");
    $st->execute([$s['id']]);
    $j = segnalazione_json($st->fetch());
    $st = db()->prepare('SELECT stato, nota, quando, utente FROM segnalazioni_stati WHERE segnalazione_id = ? ORDER BY id');
    $st->execute([$s['id']]);
    $j['stati'] = $st->fetchAll();
    $j['allegati'] = array_map('allegato_json', allegati_di('segnalazione', (int)$s['id']));
    // rapportini con le ore: quelli della segnalazione e (se a carico del cliente) quelli della richiesta extra collegata
    $st = db()->prepare("SELECT r.id, r.stato, r.note, r.cantiere_id, r.richiesta_id, r.segnalazione_id, r.data_chiusura, k.nome AS cantiere,
        (SELECT COALESCE(SUM(" . sql_ore_cella() . "),0) FROM collegamenti_extra ce LEFT JOIN v_celle_manuali cm ON cm.cantiere_id = ce.cantiere_id AND cm.anno = ce.anno AND cm.mese = ce.mese AND cm.riga = ce.riga AND cm.giorno = ce.giorno WHERE ce.rapportino_id = r.id) AS ore,
        (SELECT MIN(DATE(CONCAT(ce.anno,'-',ce.mese,'-',ce.giorno))) FROM collegamenti_extra ce WHERE ce.rapportino_id = r.id) AS dal,
        (SELECT MAX(DATE(CONCAT(ce.anno,'-',ce.mese,'-',ce.giorno))) FROM collegamenti_extra ce WHERE ce.rapportino_id = r.id) AS al
        FROM v_rapportini r JOIN v_cantieri_facility k ON k.id = r.cantiere_id WHERE r.segnalazione_id = ? OR (? > 0 AND r.richiesta_id = ?) ORDER BY r.id");
    $st->execute([$s['id'], (int)$s['richiesta_id'], (int)$s['richiesta_id']]);
    $j['rapportini'] = array_map(fn($r) => ['id' => (int)$r['id'], 'stato' => $r['stato'], 'note' => $r['note'], 'cantiereId' => (int)$r['cantiere_id'], 'cantiere' => $r['cantiere'],
        'fatturabile' => $r['richiesta_id'] !== null, 'ore' => round((float)$r['ore'], 2), 'dal' => $r['dal'] ?? '', 'al' => $r['al'] ?? '', 'dataChiusura' => $r['data_chiusura'] ?? '',
        'allegati' => array_map('allegato_json', allegati_di('rapportino', (int)$r['id']))], $st->fetchAll());
    return $j;
}

/* ---------- contratti ---------- */
/** Cliente di fatturazione del contratto: quello dei suoi cantieri (tutti uguali), null se non ha cantieri. */
/** Tipo di documento (sottocategoria dei documenti dei clienti o degli allegati delle richieste extra), o null. */
function tipo_documento_valido($v, string $ambito): ?int
{
    $id = (int)$v; if (!$id) return null;
    $st = db()->prepare('SELECT COUNT(*) FROM doc_categorie WHERE id = ? AND ambito = ? AND padre_id IS NOT NULL'); $st->execute([$id, $ambito]);
    if (!(int)$st->fetchColumn()) errore('Tipo di documento non valido.');
    return $id;
}
/**
 * Gruppi di dati che si possono azzerare nella divisione corrente dell'azienda corrente.
 * Mai tabelle di configurazione, parametri o tipi (impostazioni, utenti, permessi, tabelle, tipi documento, listini, committenti...).
 * tabelle in ordine di cancellazione: [tabella, condizione con :az / :div, etichetta per il conteggio (vuota = non mostrata)].
 */
function azzera_gruppi(): array
{
    $d = divisione_corrente(); $fac = ($d['codice'] ?? 'facility') === 'facility';
    $K = '(SELECT id FROM v_cantieri_facility WHERE azienda_id = :az)'; $Q = '(SELECT id FROM v_richieste_extra WHERE azienda_id = :az)'; $S = '(SELECT id FROM v_segnalazioni WHERE azienda_id = :az)';
    $G = [];
    if ($fac) {
        $G['previsto'] = ['titolo' => 'Rilevazione ore', 'descrizione' => 'stati dei cantieri (Inserito/Controllato), ore scritte a mano, dipendenti aggiunti nel mese, giustificativi di giornata', 'tabelle' => [
            ['stato_mese', "cantiere_id IN $K", 'mesi con stato'], ['ore_registro', "origine = 'rilevazione' AND cantiere_id IN $K", 'celle scritte a mano'], ['righe_mese', "cantiere_id IN $K", 'dipendenti aggiunti nel mese'],
            ['assenze_giornata', 'azienda_id = :az', 'giustificativi di giornata']]];
        $G['extra'] = ['titolo' => 'Richieste extra', 'descrizione' => 'richieste extra con rendicontazione, rapportini, ore collegate e allegati', 'tabelle' => [
            ['collegamenti_extra', "cantiere_id IN $K", 'giorni collegati a rapportini'],
            ['allegati', "(tipo = 'richiesta' AND ref_id IN $Q) OR (tipo = 'rapportino' AND ref_id IN (SELECT id FROM v_rapportini WHERE richiesta_id IN $Q))", 'allegati'],
            ['md_teste', "id IN (SELECT testa_id FROM (SELECT testa_id FROM v_rapportini WHERE richiesta_id IN $Q) z)", 'rapportini'], ['richiesta_righe', "richiesta_id IN $Q", 'righe di rendicontazione'], ['md_teste', "id IN (SELECT testa_id FROM (SELECT testa_id FROM v_richieste_extra WHERE azienda_id = :az) z)", 'richieste extra']]];
        $G['segnalazioni'] = ['titolo' => 'Segnalazioni', 'descrizione' => 'segnalazioni con storico, rapportini collegati, ore collegate e allegati', 'tabelle' => [
            ['collegamenti_extra', "rapportino_id IN (SELECT id FROM v_rapportini WHERE segnalazione_id IN $S)", ''],
            ['allegati', "(tipo = 'segnalazione' AND ref_id IN $S) OR (tipo = 'rapportino' AND ref_id IN (SELECT id FROM v_rapportini WHERE segnalazione_id IN $S))", 'allegati'],
            ['md_teste', "id IN (SELECT testa_id FROM (SELECT testa_id FROM v_rapportini WHERE segnalazione_id IN $S) z)", 'rapportini'], ['md_teste', "id IN (SELECT testa_id FROM (SELECT testa_id FROM v_segnalazioni WHERE azienda_id = :az) z)", 'segnalazioni']]];
    }
    if (($d['codice'] ?? '') === 'strade') {
        // Strade: solo dati operativi. Mai committenti, listini, voci, mezzi, attrezzature, tabelle, tipi documento, CCNL, alloggi, impostazioni.
        $C = '(SELECT id FROM v_cantieri_strade WHERE azienda_id = :az)'; $P = '(SELECT id FROM v_str_prestazioni WHERE azienda_id = :az)';
        $D = '(SELECT id FROM v_dipendenti_strade WHERE azienda_id = :az)'; $DD = "(SELECT id FROM v_str_dip_doc WHERE dipendente_id IN $D)";
        $A = fn(string $t) => '(SELECT id FROM ' . STR_TABELLE[$t] . ' WHERE azienda_id = :az)';
        $G['str_prestazioni'] = ['titolo' => 'Prestazioni e contabilità', 'descrizione' => 'prestazioni giornaliere con righe e meteo, contabilità dei cantieri', 'tabelle' => [
            ['allegati', "tipo = 'str_prest' AND ref_id IN $P", 'allegati'], ['str_movimenti', "azienda_id = :az AND doc_tipo = 'prestazione'", 'movimenti dei materiali usati'], ['str_prest_righe', "prestazione_id IN $P", 'righe di prestazione'],
            ['md_teste', "id IN (SELECT testa_id FROM (SELECT testa_id FROM v_str_prestazioni WHERE azienda_id = :az) z)", 'prestazioni'], ['str_contabilita', 'azienda_id = :az', 'righe di contabilità']]];
        $EV = '(SELECT id FROM str_eventi WHERE azienda_id = :az)';
        $G['str_eventi'] = ['titolo' => 'Calendario personale e RP', 'descrizione' => 'eventi del calendario (corsi, visite) con partecipanti e avvisi inviati, RP di prefatturazione (i documenti dei dipendenti restano)', 'tabelle' => [
            ['str_evento_avvisi', "evento_id IN $EV", 'avvisi inviati'], ['str_evento_part', "evento_id IN $EV", 'partecipanti'],
            ['md_teste', "id IN (SELECT testa_id FROM (SELECT DISTINCT r.testa_id FROM md_righe r JOIN md_righe_eventi x ON x.riga_id = r.id WHERE x.evento_id IN $EV) z)", 'RP'], ['str_eventi', 'azienda_id = :az', 'eventi']]];
        $G['str_presenze'] = ['titolo' => 'Timbrature, schede di sicurezza, GPS e ore scelte', 'descrizione' => 'timbrature dei dipendenti, schede «3 minuti» e checklist con le risposte, dati GPS dei mezzi importati, ore scelte dalla control room (i parametri restano)', 'tabelle' => [
            ['str_sic_risposte', 'scheda_id IN (SELECT id FROM str_sic_schede WHERE azienda_id = :az)', ''], ['str_sic_schede', 'azienda_id = :az', 'schede di sicurezza'], ['str_timbrature', 'azienda_id = :az', 'timbrature'],
            ['str_gps', 'azienda_id = :az', 'righe GPS'], ['str_ore_scelte', 'azienda_id = :az', 'ore scelte']]];
        $G['str_programma'] = ['titolo' => 'Programmazione delle squadre e anomalie dei mezzi', 'descrizione' => 'squadre programmate con persone, mezzi, documenti allegati, schemi segnaletici scelti e registro delle prese in carico; segnalazioni di anomalie dei mezzi con le foto (anagrafiche e ruoli restano)', 'tabelle' => [
            ['allegati', "tipo = 'str_prog' AND ref_id IN (SELECT id FROM v_str_prog_squadre WHERE azienda_id = :az)", 'allegati della programmazione'], ['str_prog_risorse', 'squadra_id IN (SELECT id FROM v_str_prog_squadre WHERE azienda_id = :az)', ''],
            ['str_prog_membri', 'squadra_id IN (SELECT id FROM v_str_prog_squadre WHERE azienda_id = :az)', ''], ['str_prog_materiali', 'squadra_id IN (SELECT id FROM v_str_prog_squadre WHERE azienda_id = :az)', 'righe di materiale'], ['str_prog_segn', 'squadra_id IN (SELECT id FROM v_str_prog_squadre WHERE azienda_id = :az)', 'schemi segnaletici scelti'],
            ['str_prog_log', 'azienda_id = :az', 'registro delle prese in carico'], ['md_teste', "id IN (SELECT testa_id FROM (SELECT testa_id FROM v_str_prog_squadre WHERE azienda_id = :az) z)", 'squadre programmate (documenti PRG, con le righe collegate)'],
            ['allegati', "tipo = 'str_anomalia' AND ref_id IN (SELECT id FROM str_anomalie WHERE azienda_id = :az)", 'foto delle anomalie'], ['str_anomalie', 'azienda_id = :az', 'anomalie dei mezzi']]];
        $G['str_documenti'] = ['titolo' => 'Documenti: ordini, DDT, fatture, richieste, liste di prelievo e scarichi', 'descrizione' => 'tutti i documenti del motore documenti con le righe e i movimenti di magazzino che hanno generato (tipi di documento, causali e magazzini restano)', 'tabelle' => [
            ['str_movimenti', "azienda_id = :az AND doc_tipo = 'md'", 'movimenti di magazzino'], ['md_righe', 'testa_id IN (SELECT id FROM md_teste WHERE azienda_id = :az)', 'righe'], ['md_teste', "azienda_id = :az AND tipo_id IN (SELECT id FROM md_tipi WHERE genere = 'motore')", 'documenti']]];
        $HR = '(SELECT id FROM str_hr_richieste WHERE azienda_id = :az)';
        $G['str_selezione'] = ['titolo' => 'Selezione e assunzioni', 'descrizione' => 'richieste al personale, candidati, proposte e lettere di assunzione con il loro storico (modelli e moduli restano; i dipendenti potenziali restano nel Personale)', 'tabelle' => [
            ['str_hr_storico', "(oggetto = 'richiesta' AND ref_id IN $HR) OR (oggetto = 'lettera' AND ref_id IN (SELECT id FROM str_hr_lettere WHERE azienda_id = :az)) OR (oggetto = 'candidato' AND ref_id IN (SELECT id FROM str_hr_candidati WHERE richiesta_id IN $HR))", 'righe di storico'],
            ['str_hr_lettere', 'azienda_id = :az', 'proposte e lettere'], ['str_hr_candidati', "richiesta_id IN $HR", 'candidati'], ['str_hr_richieste', 'azienda_id = :az', 'richieste']]];
        $G['str_cantieri'] = ['titolo' => 'Cantieri', 'descrizione' => 'cantieri con i loro allegati (i committenti restano)', 'tabelle' => [
            ['allegati', "tipo = 'str_cantiere' AND ref_id IN $C", 'allegati'], ['cantieri', "id IN (SELECT cantiere_id FROM (SELECT s.cantiere_id FROM cantieri_strade s JOIN cantieri k ON k.id = s.cantiere_id WHERE k.azienda_id = :az) x)", 'cantieri']],
            'blocchi' => [['v_str_prestazioni', 'azienda_id = :az', 'str_prestazioni', 'Ci sono prestazioni sui cantieri: per azzerare i Cantieri azzera anche Prestazioni e contabilità.'],
                          ['str_contabilita', 'azienda_id = :az', 'str_prestazioni', 'C\'è contabilità sui cantieri: per azzerare i Cantieri azzera anche Prestazioni e contabilità.']]];
        $G['str_personale'] = ['titolo' => 'Personale', 'descrizione' => 'dipendenti con aree, documenti e relativi file, costi orari dei dipendenti (tipi documento, tabelle, CCNL e alloggi restano)', 'tabelle' => [
            ['allegati', "tipo = 'str_dipdoc' AND ref_id IN $DD", 'file dei documenti'], ['documenti', "id IN (SELECT documento_id FROM documenti_personale WHERE dipendente_id IN $D)", 'documenti'],
            ['str_dip_aree', "dipendente_id IN $D", ''], ['costi', "azienda_id = :az AND genere = 'dipendente' AND tipo = 'orario'", 'costi orari'],
            ['dipendenti', "id IN (SELECT id FROM (SELECT dd.dipendente_id id FROM dipendenti_divisioni dd JOIN divisioni dv ON dv.id = dd.divisione_id WHERE dv.azienda_id = :az AND dv.codice = 'strade' AND NOT EXISTS (SELECT 1 FROM dipendenti_divisioni o JOIN divisioni ov ON ov.id = o.divisione_id WHERE o.dipendente_id = dd.dipendente_id AND ov.codice <> 'strade')) x)", 'dipendenti'],
            ['dipendenti_divisioni', "divisione_id IN (SELECT id FROM divisioni WHERE azienda_id = :az AND codice = 'strade')", '']],
            'blocchi' => [['str_hr_lettere', 'azienda_id = :az', 'str_selezione', 'Ci sono proposte o lettere di assunzione: per azzerare il Personale azzera anche Selezione e assunzioni.'], ['str_prest_righe', "dipendente_id IN $D OR operatore_id IN $D", 'str_prestazioni', 'Ci sono dipendenti usati nelle prestazioni: per azzerare il Personale azzera anche Prestazioni e contabilità.']]];
        $G['str_contratti'] = ['titolo' => 'Accordi quadro, attuativi e ODL', 'descrizione' => 'AQ, attuativi e ODL con i loro allegati (committenti e listini restano)', 'tabelle' => [
            ['allegati', "(tipo = 'str_odl' AND ref_id IN {$A('odl')}) OR (tipo = 'str_att' AND ref_id IN {$A('att')}) OR (tipo = 'str_aq' AND ref_id IN {$A('aq')})", 'allegati'],
            ['str_odl', 'azienda_id = :az', 'ODL'], ['str_attuativi', 'azienda_id = :az', 'attuativi'], ['str_accordi_quadro', 'azienda_id = :az', 'accordi quadro']],
            'blocchi' => [['v_cantieri_strade', 'azienda_id = :az AND (aq_id IS NOT NULL OR att_id IS NOT NULL OR odl_id IS NOT NULL)', 'str_cantieri', 'Ci sono cantieri collegati ad AQ, attuativi o ODL: per azzerarli azzera anche i Cantieri.'],
                          ['v_str_dip_doc', "dipendente_id IN $D AND (aq_id IS NOT NULL OR att_id IS NOT NULL)", 'str_personale', 'Ci sono documenti del personale (permessi) collegati ad AQ o attuativi: per azzerarli azzera anche il Personale.']]];
    }
    $R = '(SELECT id FROM v_rda WHERE azienda_id = :az AND divisione_id = :div)';
    $G['rda'] = ['titolo' => 'Richieste d\'acquisto', 'descrizione' => 'richieste d\'acquisto della divisione con righe, offerte, passaggi, messaggi, notifiche e allegati', 'tabelle' => [
        ['notifiche', "rda_id IN $R", ''], ['allegati', "tipo = 'rda' AND ref_id IN $R", 'allegati'], ['md_teste', "id IN (SELECT testa_id FROM (SELECT testa_id FROM v_rda WHERE azienda_id = :az AND divisione_id = :div) z)", 'richieste d\'acquisto']]];
    $G['documenti'] = ['titolo' => 'Archivio documenti', 'descrizione' => 'documenti caricati nella gestione documentale della divisione (non i documenti dei clienti, dei contratti o delle richieste)', 'tabelle' => [
        ['allegati', "tipo = 'documento' AND azienda_id = :az AND " . ($fac ? '(divisione_id = :div OR divisione_id IS NULL)' : 'divisione_id = :div'), 'documenti']]];
    return $G;
}
/** Condizione con :az / :div → [condizione con ?, parametri in ordine] (i segnaposto si possono ripetere). */
function azzera_q(string $w): array
{
    $p = [];
    $sql = preg_replace_callback('/:(az|div)\b/', function ($m) use (&$p) { $p[] = $m[1] === 'az' ? AZ() : (int)(divisione_corrente()['id'] ?? 0); return '?'; }, $w);
    return [$sql, $p];
}
function contratto_cliente_fatt(int $cid): ?int
{
    $st = db()->prepare('SELECT DISTINCT COALESCE(k.cliente_fatt_id, k.cliente_id) FROM canoni cn JOIN v_cantieri_facility k ON k.id = cn.cantiere_id WHERE cn.contratto_id = ?'); $st->execute([$cid]);
    $L = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    return count($L) === 1 ? $L[0] : null;
}
/** Allinea il cliente di fatturazione dei contratti a quello dei loro cantieri. */
function contratti_allinea_fatturazione(array $ids): void
{
    foreach (array_unique(array_filter(array_map('intval', $ids))) as $c) {
        $st = db()->prepare('SELECT cliente_id FROM v_contratti WHERE id = ?'); $st->execute([$c]); $cli = (int)$st->fetchColumn();
        $cf = contratto_cliente_fatt($c);
        db()->prepare('UPDATE contratti SET cliente_fatt_id = ? WHERE id = ?')->execute([$cf && $cf !== $cli ? $cf : null, $c]);
    }
}
function contratto_carica(int $id): array
{
    $st = db()->prepare('SELECT * FROM v_contratti WHERE id = ? AND azienda_id = ?');
    $st->execute([$id, AZ()]);
    $c = $st->fetch();
    if (!$c) errore('Contratto non trovato.', 404);
    return $c;
}
/** Allegati scritti nel contratto: lettera, titolo, riga introduttiva, sezioni. */
function contratto_allegati_validi($L): array
{
    $out = [];
    foreach (array_values(is_array($L) ? $L : []) as $i => $a) {
        if (!is_array($a)) continue;
        $out[] = ['lettera' => mb_substr(preg_replace('/[^A-Z]/', '', strtoupper((string)($a['lettera'] ?? ''))), 0, 3) ?: chr(65 + min($i, 25)),
            'titolo' => testo($a['titolo'] ?? '', 200, false, 'Titolo dell\'allegato'), 'intro' => testo($a['intro'] ?? '', 1000, false, 'Introduzione dell\'allegato'),
            'firme' => array_key_exists('firme', $a) ? (empty($a['firme']) ? 0 : 1) : 1, 'sezioni' => preventivo_sezioni_valide($a['sezioni'] ?? [])];
    }
    return $out;
}
function modelli_contratto_init(array $u): void
{
    $c = db()->prepare('SELECT COUNT(*) FROM contratti_modelli WHERE azienda_id = ?'); $c->execute([AZ()]);
    if ((int)$c->fetchColumn() > 0) return;
    $f = __DIR__ . '/lib/modelli/contratto_modello.json';
    $m = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
    if (!is_array($m)) $m = json_decode(MODELLO_CONTRATTO_BASE, true);
    db()->prepare("INSERT IGNORE INTO contratti_modelli (azienda_id, valido_dal, nota, modello, creato, creato_da, aggiornato, aggiornato_da) VALUES (?, '2000-01-01', 'Modello di partenza', ?, UTC_TIMESTAMP(), ?, UTC_TIMESTAMP(), ?)")
        ->execute([AZ(), json_encode($m, JSON_UNESCAPED_UNICODE), $u['username'], $u['username']]);
}
function modello_contratto_versione(string $d, int $id = 0): array
{
    if ($id) { $st = db()->prepare('SELECT id, valido_dal, modello FROM contratti_modelli WHERE id = ? AND azienda_id = ?'); $st->execute([$id, AZ()]); }
    else { $st = db()->prepare('SELECT id, valido_dal, modello FROM contratti_modelli WHERE azienda_id = ? ORDER BY valido_dal <= ? DESC, IF(valido_dal <= ?, valido_dal, NULL) DESC, valido_dal LIMIT 1'); $st->execute([AZ(), $d, $d]); }
    $r = $st->fetch();
    if (!$r && $id) return modello_contratto_versione($d);
    $m = $r ? json_decode($r['modello'], true) : null;
    if (is_array($m)) return [$m, ['id' => (int)$r['id'], 'dal' => $r['valido_dal']]];
    return [json_decode(MODELLO_CONTRATTO_BASE, true), null];
}
/** Dati del committente dall'anagrafica del cliente, nella forma usata nel contratto. */
function contratto_committente(int $cli): string
{
    $st = db()->prepare('SELECT * FROM clienti WHERE id = ?'); $st->execute([$cli]); $k = $st->fetch();
    if (!$k) return '';
    $sede = trim(implode(' ', array_filter([trim($k['citta'] . ($k['provincia'] ? ' (' . $k['provincia'] . ')' : '')), $k['indirizzo'] ? ', ' . $k['indirizzo'] : ''])));
    $fisc = $k['partita_iva'] && $k['codice_fiscale'] && $k['partita_iva'] !== $k['codice_fiscale'] ? "Codice Fiscale {$k['codice_fiscale']} e Partita IVA {$k['partita_iva']}"
        : ($k['partita_iva'] || $k['codice_fiscale'] ? 'Codice Fiscale e Partita IVA ' . ($k['partita_iva'] ?: $k['codice_fiscale']) : '');
    return '**' . mb_strtoupper($k['ragione_sociale']) . '**' . ($sede ? ' con sede in ' . str_replace(' ,', ',', $sede) : '') . ($fisc ? ', ' . $fisc : '') . ($k['pec'] ? ', PEC: ' . $k['pec'] : '')
        . ', in persona del legale rappresentante pro tempore …';
}
/** Crea un contratto (dentro una transazione) con i testi della versione del modello in vigore alla data. */
function contratto_nuovo(PDO $pdo, array $u, array $v, ?int $modelloId = null, bool $daModello = false): int
{
    [$m, $ver] = modello_contratto_versione($v['data'], (int)$modelloId);
    $v += ['magg_parziale' => magg_parziale_azienda()];
    if ($daModello || !array_key_exists('sezioni', $v)) {
        $v += ['titolo' => $m['titolo'] ?? '', 'luogo' => $m['luogo'] ?? '', 'appaltatore_nome' => $m['appaltatoreNome'] ?? '', 'appaltatore' => $m['appaltatore'] ?? '',
            'firmatario' => $m['firmatario'] ?? '', 'intestazione' => $m['intestazione'] ?? '', 'sezioni' => json_encode($m['sezioni'] ?? [], JSON_UNESCAPED_UNICODE),
            'clausole' => $m['clausole'] ?? '', 'allegati_doc' => json_encode($m['allegati'] ?? [], JSON_UNESCAPED_UNICODE)];
        if (($v['oggetto'] ?? '') === '') $v['oggetto'] = $m['oggetto'] ?? '';
    }
    if (empty($v['committente'])) $v['committente'] = contratto_committente((int)$v['cliente_id']);
    $anno = (int)substr($v['data'], 0, 4);
    $st = $pdo->prepare("SELECT COALESCE(MAX(h.numero),0) + 1 FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id WHERE t.genere = 'contratto' AND h.anno = ? FOR UPDATE"); $st->execute([$anno]);
    $v += ['azienda_id' => AZ(), 'anno' => $anno, 'numero' => (int)$st->fetchColumn(), 'stato' => 'bozza', 'modello_id' => $ver['id'] ?? null,
        'creato' => gmdate('Y-m-d H:i:s'), 'creato_da' => $u['username'], 'aggiornato' => gmdate('Y-m-d H:i:s'), 'aggiornato_da' => $u['username']];
    $id = gen_scrivi('contratto', 0, $v, $u['username']);
    $pdo->prepare("INSERT INTO contratti_stati (contratto_id, stato, nota, quando, utente) VALUES (?, 'bozza', 'Contratto creato', ?, ?)")->execute([$id, gmdate('Y-m-d H:i:s'), $u['username']]);
    return $id;
}
function contratto_json(array $c): array
{
    $st = db()->prepare('SELECT stato, nota, quando, utente FROM contratti_stati WHERE contratto_id = ? ORDER BY id'); $st->execute([$c['id']]);
    $stati = $st->fetchAll();
    $all = [];
    foreach (['contr_stampa', 'contr_corredo', 'contr_pdf'] as $t) {
        $st = db()->prepare('SELECT id, nome, mime, dimensione, caricato, caricato_da, ordine, gruppo FROM allegati WHERE tipo = ? AND ref_id = ? ORDER BY ordine, id');
        $st->execute([$t, $c['id']]);
        $all[$t] = array_map(fn($a) => ['id' => (int)$a['id'], 'nome' => $a['nome'], 'mime' => $a['mime'], 'dimensione' => (int)$a['dimensione'], 'caricato' => $a['caricato'], 'caricatoDa' => $a['caricato_da'], 'gruppo' => $a['gruppo'] ?? ''], $st->fetchAll());
    }
    $prev = function (string $where, array $par) {
        $st = db()->prepare("SELECT p.id, p.numero, p.revisione, p.data, p.oggetto, p.stato, p.importo, p.valore_annuo, p.valore_totale, p.contratto_id, k.ragione_sociale FROM v_preventivi p JOIN clienti k ON k.id = p.cliente_id WHERE $where ORDER BY p.anno DESC, p.numero DESC, p.revisione DESC");
        $st->execute($par);
        return array_map(fn($r) => ['id' => (int)$r['id'], 'protocollo' => $r['numero'] . '/' . $r['revisione'], 'data' => $r['data'], 'oggetto' => $r['oggetto'] ?? '', 'cliente' => $r['ragione_sociale'],
            'valoreAnnuo' => $r['valore_annuo'] === null ? null : (float)$r['valore_annuo'], 'valoreTotale' => $r['valore_totale'] === null ? ($r['importo'] === null ? null : (float)$r['importo']) : (float)$r['valore_totale']], $st->fetchAll());
    };
    $az = db()->prepare('SELECT nome FROM aziende WHERE id = ?'); $az->execute([$c['azienda_id']]);
    $st = db()->prepare('SELECT ragione_sociale, indirizzo, cap, citta, provincia FROM clienti WHERE id = ?'); $st->execute([$c['cliente_id']]); $k = $st->fetch() ?: [];
    $sede = trim(($k['indirizzo'] ?? '') . (($k['citta'] ?? '') !== '' ? ', ' . trim(($k['cap'] ?? '') . ' ' . $k['citta'] . (($k['provincia'] ?? '') !== '' ? ' (' . $k['provincia'] . ')' : '')) : ''), ', ');
    return ['id' => (int)$c['id'], 'anno' => (int)$c['anno'], 'numero' => (int)$c['numero'], 'protocollo' => $c['numero'] . '/' . $c['anno'], 'data' => $c['data'],
        'clienteId' => (int)$c['cliente_id'], 'cliente' => $k['ragione_sociale'] ?? '', 'sedeCliente' => $sede, 'clienteFattId' => (int)($c['cliente_fatt_id'] ?? 0), 'maggParziale' => $c['magg_parziale'] === null ? magg_parziale_azienda() : (float)$c['magg_parziale'], 'oggetto' => $c['oggetto'], 'decorrenza' => $c['decorrenza'] ?? '', 'scadenza' => $c['scadenza'] ?? '',
        'preavviso' => (int)$c['preavviso_gg'], 'valoreAnnuo' => $c['valore_annuo'] === null ? null : (float)$c['valore_annuo'], 'valoreTotale' => $c['valore_totale'] === null ? null : (float)$c['valore_totale'],
        'stato' => $c['stato'], 'luogo' => $c['luogo'], 'appaltatoreNome' => $c['appaltatore_nome'], 'appaltatore' => $c['appaltatore'] ?? '', 'committente' => $c['committente'] ?? '',
        'firmatario' => $c['firmatario'], 'titolo' => $c['titolo'], 'intestazione' => $c['intestazione'] ?? '', 'sezioni' => json_decode($c['sezioni'] ?? '[]', true) ?: [],
        'clausole' => $c['clausole'] ?? '', 'allegatiDoc' => json_decode($c['allegati_doc'] ?? '[]', true) ?: [], 'note' => $c['note'] ?? '', 'modelloId' => (int)($c['modello_id'] ?? 0),
        'azienda' => $az->fetchColumn() ?: '', 'versione' => (int)$c['versione'], 'creato' => $c['creato'], 'creatoDa' => $c['creato_da'], 'aggiornato' => $c['aggiornato'], 'aggiornatoDa' => $c['aggiornato_da'],
        'stati' => $stati, 'stampa' => $all['contr_stampa'], 'corredo' => $all['contr_corredo'], 'pdfContratto' => $all['contr_pdf'],
        'preventivi' => $prev('p.contratto_id = ?', [$c['id']]),
        'preventiviDisponibili' => $prev("p.azienda_id = ? AND p.stato = 'accettato' AND p.contratto_id IS NULL AND p.richiesta_id IS NULL", [AZ()])];
}
/** Segnaposto {{...}} nei testi del contratto. */
function contratto_segnaposto(array $C): array
{
    $it = fn($d) => $d ? date('d/m/Y', strtotime($d)) : '…';
    $eu = fn($v) => $v === null ? '€ …' : '€ ' . number_format((float)$v, fmod((float)$v, 1.0) == 0.0 ? 0 : 2, ',', '.');
    return ['{{appaltatore}}' => $C['appaltatore'], '{{committente}}' => $C['committente'], '{{azienda}}' => $C['appaltatoreNome'], '{{cliente}}' => $C['cliente'], '{{sede_cliente}}' => $C['sedeCliente'] ?: '…',
        '{{oggetto}}' => $C['oggetto'], '{{decorrenza}}' => $it($C['decorrenza']), '{{scadenza}}' => $it($C['scadenza']), '{{preavviso}}' => (string)$C['preavviso'],
        '{{valore_annuo}}' => $eu($C['valoreAnnuo']), '{{valore_totale}}' => $eu($C['valoreTotale']), '{{luogo}}' => $C['luogo'], '{{data}}' => $it($C['data']), '{{numero}}' => $C['protocollo'],
        '{{firmatario}}' => $C['firmatario']];
}
/* Word del contratto: Times New Roman 12, interlinea 1,5, come il modello aziendale */
function ct_runs(string $s, bool $bold = false, bool $ital = false): string
{
    $out = '';
    foreach (preg_split('/(\*\*.+?\*\*)/u', $s, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) as $pz) {
        $b = $bold; if (preg_match('/^\*\*(.+)\*\*$/su', $pz, $m)) { $pz = $m[1]; $b = true; }
        $out .= '<w:r><w:rPr><w:rFonts w:ascii="Times New Roman" w:hAnsi="Times New Roman" w:cs="Times New Roman"/><w:color w:val="000000"/>' . ($b ? '<w:b/><w:bCs/>' : '') . ($ital ? '<w:i/>' : '') . '<w:sz w:val="24"/><w:szCs w:val="24"/></w:rPr><w:t xml:space="preserve">' . dx_t($pz) . '</w:t></w:r>';
    }
    return $out;
}
function ct_p(string $t, array $o = []): string
{
    $pPr = ($o['stile'] ?? '') ? '<w:pStyle w:val="' . $o['stile'] . '"/>' : '';
    if (!empty($o['num'])) $pPr .= '<w:numPr><w:ilvl w:val="0"/><w:numId w:val="' . $o['num'] . '"/></w:numPr>';
    if (!empty($o['nuovaPagina'])) $pPr .= '<w:pageBreakBefore/>';
    $pPr .= '<w:spacing w:before="' . ($o['prima'] ?? 0) . '" w:after="' . ($o['dopo'] ?? 0) . '" w:line="360" w:lineRule="auto"/><w:jc w:val="' . ($o['jc'] ?? 'both') . '"/>';
    return '<w:p><w:pPr>' . $pPr . '</w:pPr>' . ct_runs($t, !empty($o['b']), !empty($o['i'])) . '</w:p>';
}
/** Testo: "- " elenco puntato, "+ " elenco A. B. C., ":: " centrato, **grassetto**. */
function ct_testo(string $t): string
{
    $x = '';
    foreach (preg_split('/\r?\n/', trim($t)) as $r) {
        if (trim($r) === '') continue;
        if (preg_match('/^\s*[-•]\s+(.*)$/u', $r, $m)) $x .= ct_p($m[1], ['stile' => 'Puntoelenco']);
        elseif (preg_match('/^\s*\+\s+(.*)$/u', $r, $m)) $x .= ct_p($m[1], ['stile' => 'Paragrafoelenco', 'num' => 10]);
        elseif (preg_match('/^\s*::\s*(.*)$/u', $r, $m)) $x .= ct_p($m[1], ['jc' => 'center']);
        else $x .= ct_p($r);
    }
    return $x;
}
function ct_tabella(array $intest, array $righe): string
{
    $larg = [4700, 3700];
    $riga = function (array $celle, bool $b) use ($larg) {
        $x = '<w:tr>';
        foreach ($celle as $i => $c) $x .= '<w:tc><w:tcPr><w:tcW w:w="' . $larg[$i] . '" w:type="dxa"/><w:vAlign w:val="center"/></w:tcPr>' . ct_p((string)$c, ['b' => $b, 'jc' => 'left', 'prima' => 40, 'dopo' => 40]) . '</w:tc>';
        return $x . '</w:tr>';
    };
    $b = '<w:tblBorders>' . implode('', array_map(fn($l) => "<w:$l w:val=\"single\" w:sz=\"4\" w:space=\"0\" w:color=\"000000\"/>", ['top', 'left', 'bottom', 'right', 'insideH', 'insideV'])) . '</w:tblBorders>';
    $x = '<w:tbl><w:tblPr><w:tblW w:w="0" w:type="auto"/><w:jc w:val="center"/>' . $b . '</w:tblPr><w:tblGrid><w:gridCol w:w="4700"/><w:gridCol w:w="3700"/></w:tblGrid>' . $riga($intest, true);
    foreach ($righe as $r) $x .= $riga($r, false);
    return $x . '</w:tbl>' . ct_p('');
}
function ct_firme(array $C, callable $sp): string
{
    $cella = fn(string $xml) => '<w:tc><w:tcPr><w:tcW w:w="4700" w:type="dxa"/></w:tcPr>' . $xml . '</w:tc>';
    $x = ct_p('', []) . ct_p($sp('{{luogo}}, {{data}}'), ['dopo' => 240]);
    $x .= '<w:tbl><w:tblPr><w:tblW w:w="0" w:type="auto"/><w:tblBorders><w:top w:val="nil"/><w:left w:val="nil"/><w:bottom w:val="nil"/><w:right w:val="nil"/><w:insideH w:val="nil"/><w:insideV w:val="nil"/></w:tblBorders></w:tblPr><w:tblGrid><w:gridCol w:w="4700"/><w:gridCol w:w="4700"/></w:tblGrid><w:tr>';
    $x .= $cella(ct_p('IL COMMITTENTE', ['jc' => 'left'])) . $cella(ct_p("L'APPALTATORE", ['jc' => 'left']) . ct_p('**' . $C['appaltatoreNome'] . '**', ['jc' => 'left']) . ct_p($C['firmatario'], ['jc' => 'left']));
    return $x . '</w:tr></w:tbl>' . ct_p('');
}
function ct_sezioni(array $sezioni, callable $sp, string $pref): string
{
    $x = ''; $n = 0;
    foreach ($sezioni as $s) {
        if (($s['titolo'] ?? '') !== '') {
            $num = empty($s['nonum']) ? sprintf($pref, ++$n) : '';
            $x .= ct_p($num . $sp($s['titolo']), ['stile' => 'Titolo2', 'b' => true, 'prima' => 200, 'jc' => empty($s['nonum']) ? 'both' : 'center']);
        }
        $x .= ct_testo($sp($s['testo'] ?? ''));
        if (($s['tipo'] ?? '') === 'tariffe') $x .= ct_tabella(array_map($sp, $s['intest'] ?? ['Voce', 'Importo']), array_map(fn($r) => [$sp($r['voce'] ?? ''), $sp($r['importo'] ?? '')], $s['righe'] ?? []));
        if (($s['tipo'] ?? '') === 'offerta') $x .= ct_tabella(['Soluzione', 'Valore economico'], array_map(fn($r) => [$sp($r['soluzione'] ?? ''), trim(preventivo_euro($r['importo'] ?? null) . ' ' . ($r['nota'] ?? ''))], $s['righe'] ?? []));
        if (($s['dopo'] ?? '') !== '') $x .= ct_testo($sp($s['dopo']));
    }
    return $x;
}
function contratto_docx(array $c): string
{
    if (!class_exists('ZipArchive')) errore("Sul server manca l'estensione PHP zip: attivala in hPanel (Avanzate → Configurazione PHP → Estensioni → zip).", 500);
    $C = contratto_json($c);
    $map = contratto_segnaposto($C);
    $sp = fn(string $t) => strtr($t, $map);
    $b = ct_p($C['titolo'], ['stile' => 'Titolo1', 'b' => true, 'jc' => 'center', 'dopo' => 120]);
    $b .= ct_testo($sp($C['intestazione']));
    $b .= ct_sezioni($C['sezioni'], $sp, 'ART. %d – ');
    $b .= ct_firme($C, $sp);
    if (trim($C['clausole']) !== '') { $b .= ct_p($sp($C['clausole']), ['i' => true]); $b .= ct_firme($C, $sp); }
    foreach ($C['allegatiDoc'] as $a) {
        $b .= ct_p('ALLEGATO ' . $a['lettera'] . ($a['titolo'] !== '' ? ' – ' . $sp($a['titolo']) : ''), ['stile' => 'Titolo1', 'b' => true, 'jc' => 'center', 'nuovaPagina' => true, 'dopo' => 120]);
        if ($a['intro'] !== '') $b .= ct_p($sp($a['intro']), ['jc' => 'center', 'i' => true, 'dopo' => 120]);
        $b .= ct_sezioni($a['sezioni'], $sp, '%d. ');
        if (!empty($a['firme'])) $b .= ct_firme($C, $sp);
    }
    $mod = __DIR__ . '/lib/modelli/contratto_' . (int)$c['azienda_id'] . '.docx';
    if (!is_file($mod)) $mod = __DIR__ . '/lib/modelli/contratto.docx';
    if (!is_file($mod)) $mod = __DIR__ . '/lib/modelli/preventivo.docx';
    if (!is_file($mod)) errore('Manca il modello Word sul server: carica il file contratto.docx nella cartella public_html/lib/modelli.', 500);
    $tmp = tempnam(sys_get_temp_dir(), 'contr');
    copy($mod, $tmp);
    $z = new ZipArchive();
    if ($z->open($tmp) !== true) errore('Modello Word non leggibile.', 500);
    $z->addFromString('word/document.xml', str_replace('{{CORPO}}', $b, $z->getFromName('word/document.xml')));
    $z->close();
    return $tmp;
}
function preventivo_contratto_num(int $id): string
{
    if (!$id) return '';
    $st = db()->prepare('SELECT numero, anno FROM v_contratti WHERE id = ?'); $st->execute([$id]); $r = $st->fetch();
    return $r ? $r['numero'] . '/' . $r['anno'] : '';
}
function preventivo_richiesta_num(int $id): string
{
    if (!$id) return '';
    $st = db()->prepare('SELECT anno, numero FROM v_richieste_extra WHERE id = ?'); $st->execute([$id]); $r = $st->fetch();
    return $r ? sprintf('%d/%03d', $r['anno'], $r['numero']) : '';
}
/** Richieste extra aperte dell'azienda, prima quelle del cliente del preventivo, non già collegate a un preventivo. */
function preventivo_richieste_aperte(int $cli): array
{
    $st = db()->prepare("SELECT q.id, q.anno, q.numero, q.oggetto, q.cliente_id, c.ragione_sociale FROM v_richieste_extra q JOIN clienti c ON c.id = q.cliente_id
        WHERE q.azienda_id = ? AND q.stato = 'aperta' AND NOT EXISTS (SELECT 1 FROM v_preventivi p WHERE p.richiesta_id = q.id) ORDER BY q.cliente_id = ? DESC, q.anno DESC, q.numero DESC LIMIT 200");
    $st->execute([AZ(), $cli]);
    return array_map(fn($r) => ['id' => (int)$r['id'], 'numero' => sprintf('%d/%03d', $r['anno'], $r['numero']), 'oggetto' => $r['oggetto'], 'cliente' => $r['ragione_sociale'], 'stessoCliente' => (int)$r['cliente_id'] === $cli], $st->fetchAll());
}

/* ---------- gestione documentale ---------- */
/**
 * Elenco unico dei documenti dell'azienda corrente: i file caricati nelle varie schede più quelli della gestione documentale,
 * con i collegamenti (propri e ricavati: rapportino -> richiesta -> cantiere -> cliente ...), la categoria e le date.
 * Si vedono solo i documenti delle sezioni a cui l'utente ha accesso (e dei cantieri della sua area).
 */
function documenti_elenco(array $u): array
{
    if ((divisione_corrente()['codice'] ?? '') === 'strade') return documenti_elenco_strade($u);
    $az = AZ(); $dvId = (int)(divisione_corrente()['id'] ?? 0);
    $q = function (string $sql, array $p = []) { $st = db()->prepare($sql); $st->execute($p); return $st->fetchAll(); };
    $O = array_fill_keys(DOC_OGGETTI, []);   // oggetto => [id => etichetta]
    $info = array_fill_keys(DOC_OGGETTI, []); // oggetto => [id => [relazioni ricavate]]
    foreach ($q('SELECT id, ragione_sociale FROM clienti WHERE azienda_id = ? ORDER BY ragione_sociale', [$az]) as $r) $O['cliente'][(int)$r['id']] = $r['ragione_sociale'];
    foreach ($q('SELECT id, nome FROM destinazioni WHERE azienda_id = ? ORDER BY nome', [$az]) as $r) $O['destinazione'][(int)$r['id']] = $r['nome'];
    foreach ($q('SELECT id, nominativo FROM v_dipendenti_facility WHERE azienda_id = ? ORDER BY nominativo', [$az]) as $r) $O['dipendente'][(int)$r['id']] = $r['nominativo'];
    [$w, $p] = filtro_area($u, 'k');
    $vis = array_flip(array_map('intval', array_column($q("SELECT k.id FROM v_cantieri_facility k WHERE k.azienda_id = ? AND $w", array_merge([$az], $p)), 'id')));
    $conArea = $u['ruolo'] !== 'admin' && $u['area_id'] !== null;
    foreach ($q('SELECT id, nome, cliente_id, destinazione_id FROM v_cantieri_facility WHERE azienda_id = ? ORDER BY nome', [$az]) as $r) {
        $O['cantiere'][(int)$r['id']] = $r['nome'];
        $info['cantiere'][(int)$r['id']] = ['cliente' => (int)$r['cliente_id'], 'destinazione' => (int)($r['destinazione_id'] ?? 0)];
    }
    foreach ($q('SELECT id, anno, numero, oggetto, cliente_id, cantiere_id, destinazione_id FROM v_richieste_extra WHERE azienda_id = ? ORDER BY anno DESC, numero DESC', [$az]) as $r) {
        $O['richiesta'][(int)$r['id']] = sprintf('%d/%03d', $r['anno'], $r['numero']) . ' ' . mb_substr((string)$r['oggetto'], 0, 50);
        $info['richiesta'][(int)$r['id']] = ['cliente' => (int)$r['cliente_id'], 'cantiere' => (int)($r['cantiere_id'] ?? 0), 'destinazione' => (int)($r['destinazione_id'] ?? 0)];
    }
    foreach ($q('SELECT id, anno, numero, oggetto, cliente_id, cantiere_id, destinazione_id FROM v_segnalazioni WHERE azienda_id = ? ORDER BY anno DESC, numero DESC', [$az]) as $r) {
        $O['segnalazione'][(int)$r['id']] = sprintf('S%d/%03d', $r['anno'], $r['numero']) . ' ' . mb_substr((string)$r['oggetto'], 0, 50);
        $info['segnalazione'][(int)$r['id']] = ['cliente' => (int)$r['cliente_id'], 'cantiere' => (int)($r['cantiere_id'] ?? 0), 'destinazione' => (int)($r['destinazione_id'] ?? 0)];
    }
    foreach ($q('SELECT r.id, r.richiesta_id, r.segnalazione_id, r.cantiere_id FROM v_rapportini r JOIN v_cantieri_facility k ON k.id = r.cantiere_id WHERE k.azienda_id = ? ORDER BY r.id DESC', [$az]) as $r) {
        $O['rapportino'][(int)$r['id']] = 'Rapportino ' . $r['id'];
        $info['rapportino'][(int)$r['id']] = ['richiesta' => (int)($r['richiesta_id'] ?? 0), 'segnalazione' => (int)($r['segnalazione_id'] ?? 0), 'cantiere' => (int)$r['cantiere_id']];
    }
    foreach ($q('SELECT id, numero, revisione, oggetto, cliente_id FROM v_preventivi WHERE azienda_id = ? ORDER BY anno DESC, numero DESC, revisione DESC', [$az]) as $r) {
        $O['preventivo'][(int)$r['id']] = $r['numero'] . '/' . $r['revisione'] . ' ' . mb_substr(preg_replace('/\s+/', ' ', (string)$r['oggetto']), 0, 50);
        $info['preventivo'][(int)$r['id']] = ['cliente' => (int)$r['cliente_id']];
    }
    foreach ($q('SELECT id, numero, anno, oggetto, cliente_id FROM v_contratti WHERE azienda_id = ? ORDER BY anno DESC, numero DESC', [$az]) as $r) {
        $O['contratto'][(int)$r['id']] = $r['numero'] . '/' . $r['anno'] . ' ' . mb_substr((string)$r['oggetto'], 0, 50);
        $info['contratto'][(int)$r['id']] = ['cliente' => (int)$r['cliente_id']];
    }
    $dc = [];
    foreach ($q('SELECT d.id, d.cliente_id, d.descrizione, d.data_inizio, d.data_fine, d.data_rinnovo, d.tipo_allegato_id AS tipo_id, t.nome AS tipo FROM v_documenti_cliente d LEFT JOIN doc_categorie t ON t.id = d.tipo_allegato_id') as $r) $dc[(int)$r['id']] = $r;
    // categorie
    $cats = doc_categorie_div();
    $cat = []; $perNome = [];
    foreach ($cats as $c) { $cat[(int)$c['id']] = $c; if (($c['ambito'] ?? 'archivio') === 'archivio') $perNome[mb_strtolower($c['nome'])] = (int)$c['id']; }
    $catDi = fn(string $n) => $perNome[mb_strtolower($n)] ?? ($perNome['altro'] ?? null);
    $links = [];
    foreach ($q('SELECT allegato_id, oggetto, ref_id FROM allegati_link') as $l) $links[(int)$l['allegato_id']][$l['oggetto']][] = (int)$l['ref_id'];
    $puo = ['ric' => puo($u, 'richieste') || puo($u, 'rapportini'), 'ana' => puo($u, 'anagrafiche'), 'prev' => puo($u, 'preventivi'), 'contr' => puo($u, 'contratti'), 'segn' => puo($u, 'segnalazioni')];
    $docs = [];
    foreach ($q('SELECT id, tipo, ref_id, nome, mime, dimensione, caricato, caricato_da, categoria_id, descrizione, data_doc, scadenza, azienda_id, divisione_id FROM allegati WHERE azienda_id = ? AND (divisione_id IS NULL OR divisione_id = ?) ORDER BY id DESC', [$az, $dvId]) as $a) {
        $t = $a['tipo']; $ref = (int)$a['ref_id']; $R = []; $origine = ''; $apri = null; $catDef = 'Altro'; $data = $a['data_doc']; $scad = $a['scadenza']; $descr = $a['descrizione'];
        if ($t === 'documento') { if ((int)$a['azienda_id'] !== $az || ($a['divisione_id'] !== null && (int)$a['divisione_id'] !== $dvId)) continue; $origine = 'Gestione documentale'; }
        elseif ($t === 'richiesta') { if (!$puo['ric'] || !isset($O['richiesta'][$ref])) continue; $R['richiesta'][] = $ref; $origine = 'Richiesta extra'; $apri = ['richiesta', $ref]; $catDef = 'Richiesta extra'; }
        elseif ($t === 'rapportino') { if (!$puo['ric'] || !isset($O['rapportino'][$ref])) continue; $R['rapportino'][] = $ref; $origine = 'Rapportino'; $apri = ['rapportino', $ref]; $catDef = 'Rapportino'; }
        elseif ($t === 'cliente') { $d = $dc[$ref] ?? null; if (!$puo['ana'] || !$d || !isset($O['cliente'][(int)$d['cliente_id']])) continue;
            $R['cliente'][] = (int)$d['cliente_id']; $origine = 'Documenti del cliente'; $apri = ['cliente', (int)$d['cliente_id']]; $catDef = $d['tipo'] ?: 'Altro';
            $data = $data ?: $d['data_inizio']; $scad = $scad ?: ($d['data_fine'] ?: null); if ($descr === '') $descr = (string)$d['descrizione']; }
        elseif (str_starts_with($t, 'prev_')) { if (!$puo['prev'] || !isset($O['preventivo'][$ref])) continue; $R['preventivo'][] = $ref; $origine = 'Preventivo'; $apri = ['preventivo', $ref]; $catDef = $t === 'prev_corredo' ? 'Analisi costi' : 'Preventivo'; }
        elseif (str_starts_with($t, 'contr_')) { if (!$puo['contr'] || !isset($O['contratto'][$ref])) continue; $R['contratto'][] = $ref; $origine = 'Contratto'; $apri = ['contratto', $ref]; $catDef = 'Contratto'; }
        elseif ($t === 'segnalazione') { if (!$puo['segn'] || !isset($O['segnalazione'][$ref])) continue; $R['segnalazione'][] = $ref; $origine = 'Segnalazione'; $apri = ['segnalazione', $ref]; $catDef = 'Segnalazione'; }
        else continue;
        $propri = [];
        foreach ($links[(int)$a['id']] ?? [] as $og => $ids) foreach ($ids as $i) if (isset($O[$og][$i])) { $R[$og][] = $i; $propri[$og][] = $i; }
        // collegamenti ricavati
        foreach ($R['rapportino'] ?? [] as $i) foreach (['richiesta', 'segnalazione', 'cantiere'] as $k) if (!empty($info['rapportino'][$i][$k])) $R[$k][] = $info['rapportino'][$i][$k];
        foreach (['richiesta', 'segnalazione', 'preventivo', 'contratto'] as $og) foreach ($R[$og] ?? [] as $i) foreach ($info[$og][$i] ?? [] as $k => $v) if ($v) $R[$k][] = $v;
        foreach ($R['cantiere'] ?? [] as $i) foreach ($info['cantiere'][$i] ?? [] as $k => $v) if ($v) $R[$k][] = $v;
        foreach ($R as $k => $v) $R[$k] = array_values(array_unique(array_filter($v, fn($i) => isset($O[$k][$i]))));
        if ($conArea && !empty($R['cantiere']) && !array_filter($R['cantiere'], fn($i) => isset($vis[$i]))) continue;
        // categoria: quella scelta; per documenti dei clienti e allegati delle richieste il loro tipo (sottocategoria); altrimenti per nome
        $tipoCat = $t === 'cliente' ? (int)($dc[$ref]['tipo_id'] ?? 0) : (in_array($t, ['richiesta', 'rapportino'], true) ? (int)($a['categoria_id'] ?? 0) : 0);
        $cid = $a['categoria_id'] !== null && isset($cat[(int)$a['categoria_id']]) ? (int)$a['categoria_id'] : ($tipoCat && isset($cat[$tipoCat]) ? $tipoCat : $catDi($catDef));
        $docs[] = ['id' => (int)$a['id'], 'nome' => $a['nome'], 'mime' => $a['mime'], 'dimensione' => (int)$a['dimensione'], 'caricato' => $a['caricato'], 'caricatoDa' => $a['caricato_da'],
            'tipo' => $t, 'origine' => $origine, 'apri' => $apri, 'categoriaId' => $cid, 'categoriaImpostata' => $a['categoria_id'] !== null, 'descrizione' => $descr,
            'dataDoc' => $data ?? '', 'scadenza' => $scad ?? '', 'rel' => (object)$R, 'propri' => (object)$propri];
    }
    $oggetti = [];
    foreach ($O as $k => $m) $oggetti[$k] = array_map(fn($id, $n) => [$id, $n], array_keys($m), array_values($m));
    return ['documenti' => $docs, 'oggetti' => $oggetti, 'tipiOggetto' => array_map(fn($k) => [$k, DOC_ETICHETTE[$k]], DOC_OGGETTI), 'categorie' => array_map('categoria_json', $cats)];
}
/** Sostituisce i collegamenti propri del documento con quelli indicati (solo oggetti dell'azienda corrente). */
function allegati_link_salva(int $id, $link, array $oggetti): void
{
    db()->prepare('DELETE FROM allegati_link WHERE allegato_id = ?')->execute([$id]);
    $ins = db()->prepare('INSERT IGNORE INTO allegati_link (allegato_id, oggetto, ref_id) VALUES (?, ?, ?)');
    foreach (array_keys($oggetti) as $og) {
        $validi = array_flip(array_map(fn($x) => (int)$x[0], $oggetti[$og] ?? []));
        foreach ((array)($link[$og] ?? []) as $rid) if (isset($validi[(int)$rid])) $ins->execute([$id, $og, (int)$rid]);
    }
}
/** Se l'utente ha una sola divisione nell'azienda corrente, ci entra subito. */
function scegli_divisione_unica(array $u): array
{
    $az = (int)($_SESSION['azienda'] ?? 0);
    if (!$az || !empty($_SESSION['divisione']) && divisione_corrente()) return $u;
    $L = divisioni_utente($u, $az);
    $_SESSION['divisione'] = count($L) === 1 ? (int)$L[0]['id'] : 0;
    divisione_corrente(true);
    return utente_corrente(true);
}
/** Divisione che l'utente può amministrare (della sua azienda o, per l'admin generale, qualsiasi). */
function acc_divisione(array $u, int $id): array
{
    $st = db()->prepare('SELECT * FROM divisioni WHERE id = ?'); $st->execute([$id]); $d = $st->fetch();
    if (!$d || !in_array((int)$d['azienda_id'], aziende_amministrate($u), true)) errore('Divisione non trovata o non amministrabile.', 404);
    return $d;
}

/* ================= divisione Strade e autostrade: funzioni di supporto ================= */
/** Utente nella divisione Strade e autostrade (con il permesso sulla funzione, se indicata). */
/** Anagrafica del personale: uguale nelle divisioni Strade e Facility. */
function pers_richiedi(string $f, string $liv = 'L'): array
{
    $u = richiedi_perm($f, $liv); $d = divisione_corrente();
    if (!$d || !in_array($d['codice'], ['strade', 'facility'], true)) errore('Entra in una divisione per usare l\'anagrafica del personale.', 403);
    return $u;
}
function str_richiedi(string $f = '', string $liv = 'L'): array
{
    $u = $f ? richiedi_perm($f, $liv) : richiedi();
    $d = divisione_corrente();
    if (!$d || $d['codice'] !== 'strade') errore('Entra nella divisione Strade e autostrade per usare questa funzione.', 403);
    return $u;
}
function str_committente(int $id): array
{
    $st = db()->prepare("SELECT c.* FROM clienti c WHERE c.id = ? AND c.azienda_id = ? AND " . cli_div_sql('c', 'strade'));
    $st->execute([$id, AZ()]);
    $k = $st->fetch();
    if (!$k) errore('Scegli un committente della divisione Strade e autostrade.');
    return $k;
}
/** Campi comuni di committenti e fornitori. */
function anagrafica_campi(array $in): array
{
    $c = ['ragione_sociale' => testo($in['nome'] ?? '', 200, true, 'Ragione sociale'), 'partita_iva' => strtoupper(str_replace(' ', '', testo($in['partitaIva'] ?? '', 20, false, 'Partita IVA'))),
        'codice_fiscale' => strtoupper(testo($in['codiceFiscale'] ?? '', 20, false, 'Codice fiscale')), 'indirizzo' => testo($in['indirizzo'] ?? '', 200, false, 'Indirizzo'),
        'cap' => testo($in['cap'] ?? '', 10, false, 'CAP'), 'citta' => testo($in['citta'] ?? '', 100, false, 'Città'), 'provincia' => strtoupper(testo($in['provincia'] ?? '', 4, false, 'Provincia')),
        'email' => testo($in['email'] ?? '', 160, false, 'Email'), 'pec' => testo($in['pec'] ?? '', 160, false, 'PEC'), 'telefono' => testo($in['telefono'] ?? '', 40, false, 'Telefono'),
        'note' => testo($in['note'] ?? '', 4000, false, 'Note'), 'attivo' => empty($in['attivo']) ? 0 : 1];
    return $c;   // formato e doppioni: controlla_anagrafica()
}
/** Contatti (nome, ruolo, email, telefono, a cosa servono) di un committente o fornitore: sostituisce l'elenco. */
function contatti_salva(string $tipo, int $ref, $L): void
{
    if (!is_array($L)) $L = [];
    if (count($L) > 60) errore('Troppi contatti.');
    db()->prepare('DELETE FROM contatti WHERE tipo = ? AND ref_id = ?')->execute([$tipo, $ref]);
    $ins = db()->prepare('INSERT INTO contatti (tipo, ref_id, nome, ruolo, email, telefono, scopi, note, ordine) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $o = 0;
    foreach ($L as $c) {
        if (!is_array($c)) continue;
        $x = ['nome' => testo($c['nome'] ?? '', 120, false, 'Nome del contatto'), 'ruolo' => testo($c['ruolo'] ?? '', 80, false, 'Ruolo del contatto'),
            'email' => testo($c['email'] ?? '', 160, false, 'Email del contatto'), 'telefono' => testo($c['telefono'] ?? '', 40, false, 'Telefono del contatto'), 'note' => testo($c['note'] ?? '', 255, false, 'Note del contatto')];
        if ($x['nome'] === '' && $x['email'] === '' && $x['telefono'] === '') continue;
        if ($x['email'] !== '' && !filter_var($x['email'], FILTER_VALIDATE_EMAIL)) errore('Email del contatto non valida: ' . $x['email']);
        $sc = array_values(array_intersect(array_keys(SCOPI_CONTATTO), (array)($c['scopi'] ?? [])));
        if ($sc && $x['email'] === '') errore('Il contatto ' . ($x['nome'] ?: $x['telefono']) . ' riceve comunicazioni (' . implode(', ', array_map(fn($s) => SCOPI_CONTATTO[$s], $sc)) . '): indica la sua email.');
        $ins->execute([$tipo, $ref, $x['nome'], $x['ruolo'], $x['email'], $x['telefono'], implode(',', $sc), $x['note'], $o++]);
    }
}
function str_cantiere_json(array $k, bool $imp): array
{
    $j = ['id' => (int)$k['id'], 'codice' => $k['codice'], 'codiceProject' => $k['codice_project'] ?? '', 'codiceCommittente' => $k['codice_committente'], 'descrizione' => $k['descrizione'],
        'descrizioneLunga' => $k['descrizione_lunga'] ?? '', 'latitudine' => $k['latitudine'] === null ? null : (float)$k['latitudine'], 'longitudine' => $k['longitudine'] === null ? null : (float)$k['longitudine'],
        'committenteId' => (int)$k['committente_id'], 'aqId' => (int)($k['aq_id'] ?? 0), 'attId' => (int)($k['att_id'] ?? 0), 'odlId' => (int)($k['odl_id'] ?? 0), 'tipoLavorazioneId' => (int)($k['tipo_lavorazione_id'] ?? 0), 'areaId' => (int)($k['area_id'] ?? 0), 'area' => $k['area'] ?? '',
        'note' => $k['note'] ?? '', 'attivo' => (int)$k['attivo'], 'nAllegati' => (int)($k['n_all'] ?? 0), 'autostradaId' => (int)($k['autostrada_id'] ?? 0), 'carreggiata' => (string)($k['carreggiata'] ?? ''),
        'pkmDa' => isset($k['pkm_da']) ? (float)$k['pkm_da'] : null, 'pkmA' => isset($k['pkm_a']) ? (float)$k['pkm_a'] : null, 'coordInizio' => geo_coord_testo($k['latitudine'] ?? null, $k['longitudine'] ?? null), 'coordFine' => geo_coord_testo($k['latitudine_fine'] ?? null, $k['longitudine_fine'] ?? null), 'corsia' => (string)($k['corsia'] ?? ''), 'punti' => geo_punti_json($k), 'aggiornato' => $k['aggiornato'], 'aggiornatoDa' => $k['aggiornato_da']];
    foreach (['prev', 'prog', 'eff'] as $p) { $j[$p . 'Inizio'] = $k[$p . '_inizio'] ?? ''; $j[$p . 'Fine'] = $k[$p . '_fine'] ?? ''; }
    if ($imp) $j['importoStimato'] = $k['importo_stimato'] === null ? null : (float)$k['importo_stimato'];
    // stato secondo lo storico contabilità del committente (rapportini collegati in modo certo o manuale)
    if (!empty($k['sto_stati'])) $j['committente'] = ['stati' => $k['sto_stati'], 'rapportini' => $k['sto_codici'], 'chiuso' => (int)$k['sto_chiuso']];
    return $j;
}
/** Cantiere stradale dell'azienda corrente visibile all'utente (se ha un gruppo, solo quelli del gruppo). */
function str_cantiere_visibile(array $u, int $id): array
{
    [$w, $p] = solo_area($u, 'k');
    $st = db()->prepare("SELECT k.* FROM v_cantieri_strade k WHERE k.id = ? AND k.azienda_id = ? AND $w");
    $st->execute(array_merge([$id, AZ()], $p));
    $k = $st->fetch();
    if (!$k) errore('Cantiere non trovato o non visibile per il tuo gruppo.', 404);
    return $k;
}

/** Accesso all'app del dipendente per la scheda (utente, ruolo, telefono collegato): si gestisce in Amministrazione › Utenti dell'app. */
function str_dip_app(array $d): ?array
{
    if (empty($d['id']) || !tabella_esiste('app_letture')) return null;
    $u = null;
    if (!empty($d['utente_id'])) { $st = db()->prepare('SELECT username, attivo FROM utenti WHERE id = ?'); $st->execute([$d['utente_id']]); $u = $st->fetch() ?: null; }
    return ['utente' => $u['username'] ?? '', 'attivo' => (int)($u['attivo'] ?? 0), 'ruolo' => $u && !empty($d['divisione_id']) ? app_profilo($d) : '', 'funzioni' => $u ? app_funzioni($d) : [], 'telefono' => app_telefono((int)$d['id'])];
}
function str_dip_json(array $d, array $nascosti = []): array
{
    $j = ['id' => (int)$d['id'], 'codiceProject' => $d['codice_project'] ?? '', 'cognome' => $d['cognome'], 'nome' => $d['nome'], 'sesso' => $d['sesso'], 'codiceFiscale' => $d['codice_fiscale'], 'dataNascita' => $d['data_nascita'] ?? '',
        'luogoNascitaId' => (int)($d['luogo_nascita_id'] ?? 0), 'cittadinanzaId' => (int)($d['cittadinanza_id'] ?? 0), 'email' => $d['email'], 'telefono' => $d['telefono'], 'mansioneId' => (int)($d['mansione_id'] ?? 0),
        'dettagli' => array_values(array_filter(array_map('intval', explode(',', (string)$d['dettagli_mansione'])))), 'alloggioId' => (int)($d['alloggio_id'] ?? 0), 'areaId' => (int)($d['area_id'] ?? 0),
        'aree' => array_values(array_filter(array_map('intval', explode(',', (string)($d['aree'] ?? ''))))), 'tagliaScarpeId' => (int)($d['taglia_scarpe_id'] ?? 0), 'tagliaGiubbottoId' => (int)($d['taglia_giubbotto_id'] ?? 0),
        'tagliaMagliaId' => (int)($d['taglia_maglia_id'] ?? 0), 'tagliaPantaloniId' => (int)($d['taglia_pantaloni_id'] ?? 0), 'stato' => $d['stato'], 'note' => $d['note'] ?? '', 'versione' => (int)$d['versione'],
        'aggiornato' => $d['aggiornato'], 'aggiornatoDa' => $d['aggiornato_da'],
        'indirizzo' => $d['indirizzo'] ?? '', 'cap' => $d['cap'] ?? '', 'comune' => $d['comune'] ?? '', 'provincia' => $d['provincia'] ?? '',
        'utenteId' => (int)($d['utente_id'] ?? 0), 'caposquadra' => (int)($d['caposquadra'] ?? 0), 'app' => str_dip_app($d), 'timbraFisso' => (int)($d['timbra_fisso'] ?? 0), 'timbraLuogo' => $d['timbra_luogo'] ?? '',
        'timbraLat' => isset($d['timbra_lat']) ? (float)$d['timbra_lat'] : null, 'timbraLon' => isset($d['timbra_lon']) ? (float)$d['timbra_lon'] : null, 'linkTimbra' => false ? 1 : 0];
    // campi sensibili: tolti per chi non ha il permesso
    $vuoti = ['codice_fiscale' => ['codiceFiscale' => ''], 'sesso' => ['sesso' => ''], 'data_nascita' => ['dataNascita' => ''], 'luogo_nascita' => ['luogoNascitaId' => 0], 'cittadinanza' => ['cittadinanzaId' => 0],
        'email' => ['email' => ''], 'telefono' => ['telefono' => ''], 'residenza' => ['indirizzo' => '', 'cap' => '', 'comune' => '', 'provincia' => ''], 'alloggio' => ['alloggioId' => 0],
        'mansione' => ['mansioneId' => 0, 'dettagli' => []], 'taglie' => ['tagliaScarpeId' => 0, 'tagliaGiubbottoId' => 0, 'tagliaMagliaId' => 0, 'tagliaPantaloniId' => 0], 'note' => ['note' => '']];
    foreach ($nascosti as $k) $j = array_merge($j, $vuoti[$k] ?? []);
    return $j;
}
/** Dipendente dal link personale di timbratura. */
/** Squadre validate di oggi del dipendente (per il link personale): cantiere, lavori, preposto, mezzi, documenti allegati. */
function tb_squadre(int $dip, ?string $data = null): array
{
    $st = db()->prepare("SELECT s.*, k.codice kc, k.descrizione kd FROM v_str_prog_squadre s JOIN str_prog_membri m ON m.squadra_id = s.id LEFT JOIN v_cantieri_strade k ON k.id = s.cantiere_id
        WHERE m.dipendente_id = ? AND s.data = ? AND s.stato IN ('validata', 'presa') ORDER BY s.numero"); $st->execute([$dip, $data ?? pr_oggi()]);
    $out = [];
    foreach ($st->fetchAll() as $s) {
        $sid = (int)$s['id'];
        $pre = db()->query("SELECT CONCAT(d.cognome, ' ', d.nome) FROM str_prog_membri m JOIN v_dipendenti_strade d ON d.id = m.dipendente_id WHERE m.squadra_id = $sid AND FIND_IN_SET('preposto', m.ruoli) > 0 LIMIT 1")->fetchColumn();
        $col = db()->query("SELECT CONCAT(d.cognome, ' ', d.nome) FROM str_prog_membri m JOIN v_dipendenti_strade d ON d.id = m.dipendente_id WHERE m.squadra_id = $sid ORDER BY m.ordine, m.id")->fetchAll(PDO::FETCH_COLUMN);
        $mz = db()->query("SELECT COALESCE(NULLIF(x.targa, ''), x.codice) t, x.tipo FROM str_prog_risorse r JOIN mezzi x ON x.id = r.ref_id WHERE r.squadra_id = $sid AND r.genere = 'mezzo' AND x.padre_id IS NULL")->fetchAll();
        $out[] = ['id' => $sid, 'numero' => (int)$s['numero'], 'cantiereId' => (int)($s['cantiere_id'] ?? 0), 'cantiere' => trim(($s['kc'] ?? '') . ' ' . ($s['kd'] ?? '')), 'descrizione' => (string)($s['descrizione'] ?? ''),
            'turno' => SQ_TURNI[$s['turno']] ?? $s['turno'], 'orario' => $s['orario'], 'preposto' => (string)$pre, 'squadra' => $col, 'mezzi' => array_map(fn($m) => ['targa' => $m['t'], 'tipo' => $m['tipo']], $mz),
            'allegati' => array_map(fn($a) => ['id' => (int)$a['id'], 'nome' => $a['nome']], db()->query("SELECT id, nome FROM allegati WHERE tipo = 'str_prog' AND ref_id = $sid ORDER BY id")->fetchAll())];
    }
    return $out;
}
function tb_dipendente(string $t): array
{
    errore('Il link di timbratura non è più attivo: per timbrare usa l\'app IGSA lavoro.', 410);
}
/** Salva una scheda di sicurezza con le risposte. */
function sic_salva(array $d, ?int $k, int $tb, string $mod, array $r, string $firma, ?string $quando = null): int
{
    $M = sic_moduli()[$mod] ?? null; if (!$M) errore('Scheda non valida.');
    $no = 0; foreach ($M['sezioni'] as $s) foreach ($s['domande'] as $c => $q) { $v = (string)($r['risposte'][$c] ?? ''); if (!isset($s['risposte'][$v])) errore('Scheda «' . $M['titolo'] . '»: manca la risposta a «' . mb_substr($q, 0, 60) . '».'); if ($v === 'no') $no++; }
    db()->prepare('INSERT INTO str_sic_schede (azienda_id, modulo, dipendente_id, cantiere_id, data, ora, timbratura_id, firma, esito, creato) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())')
        ->execute([$d['azienda_id'], $mod, $d['id'], $k, $quando ? pr_locale($quando, 'Y-m-d') : pr_oggi(), $quando ? pr_locale($quando, 'H:i:s') : (new DateTimeImmutable('now', new DateTimeZone(PR_TZ)))->format('H:i:s'), $tb, mb_substr($firma, 0, 150), $mod === 'checklist' && $no ? 'con_no' : 'ok']);
    $id = (int)db()->lastInsertId(); $ins = db()->prepare('INSERT INTO str_sic_risposte (scheda_id, codice, domanda, valore, testo) VALUES (?, ?, ?, ?, ?)');
    foreach ($M['intestazione'] as $c => $l) $ins->execute([$id, "i_$c", mb_substr($l, 0, 400), '', mb_substr((string)($r['intestazione'][$c] ?? ''), 0, 2000)]);
    foreach ($M['sezioni'] as $s) foreach ($s['domande'] as $c => $q) $ins->execute([$id, $c, mb_substr($q, 0, 400), (string)$r['risposte'][$c], mb_substr((string)($r['note'][$c] ?? ''), 0, 2000)]);
    foreach ($M['testi'] as $c => $l) $ins->execute([$id, "t_$c", mb_substr($l, 0, 400), '', mb_substr((string)($r['testi'][$c] ?? ''), 0, 4000)]);
    return $id;
}
/* ================= selezione e assunzioni: funzioni di supporto ================= */
function hr_puo_gestire(array $u): bool { return puo($u, 'str_hr', 'M'); }
function hr_vede_lettere(array $u): bool { return puo($u, 'str_hr') || puo($u, 'str_hr_autorizza', 'M'); }
/** Richiesta visibile: ufficio personale tutte; chi le fa (Operativo) le proprie e quelle della propria area. */
function hr_richiesta_visibile(array $u, int $id): array
{
    $st = db()->prepare('SELECT * FROM str_hr_richieste WHERE id = ? AND azienda_id = ?'); $st->execute([$id, AZ()]); $r = $st->fetch();
    if (!$r) errore('Richiesta non trovata.', 404);
    if (puo($u, 'str_hr')) return $r;
    if (puo($u, 'str_selezione') && ($r['richiesto_da'] === $u['username'] || ($u['area_id'] !== null && (int)$r['area_id'] === (int)$u['area_id']))) return $r;
    errore('Richiesta non visibile.', 403);
}
function hr_lettera_carica(int $id): array
{
    $st = db()->prepare('SELECT * FROM str_hr_lettere WHERE id = ? AND azienda_id = ?'); $st->execute([$id, AZ()]); $L = $st->fetch();
    if (!$L) errore('Lettera non trovata.', 404);
    return $L;
}
function hr_numero(array $L): string { return ($L['genere'] === 'proposta' ? 'P' : 'A') . '-' . $L['anno'] . '-' . str_pad((string)$L['numero'], 3, '0', STR_PAD_LEFT); }
/** Salva un file generato come allegato. */
function hr_allegato_salva(string $tipo, int $ref, string $path, string $nome, string $mime, string $chi): int
{
    $dir = cartella_allegati() . '/' . gmdate('Y'); if (!is_dir($dir)) @mkdir($dir, 0750, true);
    $file = gmdate('Y') . '/' . bin2hex(random_bytes(16)) . '.dat';
    if (!copy($path, cartella_allegati() . '/' . $file)) errore('Impossibile salvare il file sul server.', 500);
    db()->prepare('INSERT INTO allegati (tipo, ref_id, nome, file, mime, dimensione, caricato_da, ordine, azienda_id, divisione_id) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, ?)')->execute(array_merge([$tipo, $ref, mb_substr($nome, 0, 200), $file, $mime, (int)filesize($path), $chi], all_ctx($tipo)));
    return (int)db()->lastInsertId();
}
/** Dipendente in forma breve per le liste della selezione. */
function hr_dip_breve(array $d): array
{
    return ['id' => (int)$d['id'], 'nome' => trim($d['cognome'] . ' ' . $d['nome']), 'stato' => $d['stato'], 'telefono' => $d['telefono'] ?? '', 'email' => $d['email'] ?? '', 'areaId' => (int)($d['area_id'] ?? 0)];
}
/** Crea (o ritrova per nome e telefono/email) un dipendente potenziale. */
function hr_potenziale(array $c, ?int $area, string $chi): int
{
    $cog = maiusc_nome(testo($c['cognome'] ?? '', 80, true, 'Cognome del candidato')); $nom = maiusc_nome(testo($c['nome'] ?? '', 80, false, 'Nome del candidato'));
    $tel = testo($c['telefono'] ?? '', 40, false, 'Telefono'); $mail = testo($c['email'] ?? '', 160, false, 'Email');
    if ($mail !== '' && !filter_var($mail, FILTER_VALIDATE_EMAIL)) errore('Email del candidato non valida.');
    $st = db()->prepare("SELECT id FROM v_dipendenti_strade WHERE azienda_id = ? AND cognome = ? AND nome = ? AND ((CHAR_LENGTH(telefono) > 4 AND telefono = ?) OR (CHAR_LENGTH(email) > 4 AND email = ?)) LIMIT 1");
    $st->execute([AZ(), $cog, $nom, $tel, $mail]); $id = (int)$st->fetchColumn();
    if ($id) return $id;
    $id = dip_scrivi(0, ['cognome' => $cog, 'nome' => $nom, 'telefono' => $tel, 'email' => $mail, 'area_id' => $area, 'stato' => 'potenziale', 'note' => 'Candidato inserito dalla selezione'], 'strade', AZ(), $chi);
    if ($area) db()->prepare('INSERT IGNORE INTO str_dip_aree (dipendente_id, area_id) VALUES (?, ?)')->execute([$id, $area]);
    return $id;
}
/** Documento CV del candidato (il più recente o nuovo). */
function hr_doc_cv(int $dip, string $chi, string $tag = '', string $desc = ''): int
{
    $t = (int)db()->query("SELECT id FROM str_doc_tipi WHERE azienda_id = " . AZ() . " AND speciale = 'cv' LIMIT 1")->fetchColumn();
    if (!$t) { hr_inizializza(AZ()); $t = (int)db()->query("SELECT id FROM str_doc_tipi WHERE azienda_id = " . AZ() . " AND speciale = 'cv' LIMIT 1")->fetchColumn(); }
    return dpers_scrivi(0, ['dipendente_id' => (int)$dip, 'tipo_id' => (int)$t, 'data' => gmdate('Y-m-d'), 'tag' => mb_substr($tag, 0, 500), 'descrizione' => $desc, 'origine' => 'selezione'], $chi);
}
function hr_lettera_json(array $L, bool $completa = false): array
{
    $d = db()->query('SELECT id, cognome, nome, stato, telefono, email, area_id FROM v_dipendenti_strade WHERE id = ' . (int)$L['dipendente_id'])->fetch() ?: ['id' => 0, 'cognome' => '', 'nome' => '', 'stato' => ''];
    $c = $L['ccnl_id'] ? db()->query('SELECT nome, variante FROM str_ccnl WHERE id = ' . (int)$L['ccnl_id'])->fetch() : null;
    $j = ['id' => (int)$L['id'], 'genere' => $L['genere'], 'numero' => hr_numero($L), 'stato' => $L['stato'], 'richiestaId' => (int)($L['richiesta_id'] ?? 0), 'candidatoId' => (int)($L['candidato_id'] ?? 0),
        'propostaId' => (int)($L['proposta_id'] ?? 0), 'dipendente' => hr_dip_breve($d), 'ccnlId' => (int)($L['ccnl_id'] ?? 0), 'ccnl' => $c ? $c['nome'] . ($c['variante'] ? ' ' . $c['variante'] : '') : '',
        'livelloId' => (int)($L['ccnl_livello_id'] ?? 0), 'modelloId' => (int)($L['modello_id'] ?? 0), 'autorizzataDa' => $L['autorizzata_da'], 'autorizzataIl' => $L['autorizzata_il'] ?? '',
        'inviataIl' => $L['inviata_il'] ?? '', 'inviataA' => $L['inviata_a'], 'inviataDa' => $L['inviata_da'], 'esitoIl' => $L['esito_il'] ?? '', 'docId' => (int)($L['doc_id'] ?? 0),
        'creato' => $L['creato'], 'creatoDa' => $L['creato_da'], 'aggiornato' => $L['aggiornato'], 'aggiornatoDa' => $L['aggiornato_da'],
        'dati' => json_decode((string)$L['dati'], true) ?: []];
    if ($completa) { $j['contenuto'] = json_decode((string)$L['contenuto'], true) ?: []; $j['moduli'] = array_map('intval', json_decode((string)($L['moduli'] ?? ''), true) ?: []);
        $sp = hr_segnaposto($L); $j['valori'] = []; foreach (hr_segnaposto_elenco() as $k) $j['valori'][$k] = $sp['{{' . $k . '}}'] ?? '';
        $j['mancanti'] = array_values(array_filter(['data di nascita' => 'data_nascita', 'comune o stato di nascita' => 'nato_a', 'sesso' => 'sesso', 'residenza' => 'residenza', 'codice fiscale' => 'codice_fiscale'], fn($k) => trim($j['valori'][$k]) === '') ? array_keys(array_filter(['data di nascita' => 'data_nascita', 'comune o stato di nascita' => 'nato_a', 'sesso' => 'sesso', 'residenza' => 'residenza', 'codice fiscale' => 'codice_fiscale'], fn($k) => trim($j['valori'][$k]) === '')) : []); }
    return $j;
}
/** Dati iniziali della lettera dal livello del CCNL, dall'anagrafica e dalla configurazione. */
function hr_dati_iniziali(int $dip, ?int $liv, int $az): array
{
    $cfg = hr_cfg($az);
    $lv = $liv ? db()->query("SELECT * FROM str_ccnl_livelli WHERE id = $liv")->fetch() : null;
    $m = db()->query("SELECT t.valore FROM v_dipendenti_strade d JOIN str_tabelle t ON t.id = d.mansione_id WHERE d.id = $dip")->fetchColumn();
    return ['tempo' => 'pieno', 'durata' => 'determinato', 'decorrenza' => '', 'decorrenza_libera' => '', 'scadenza' => '', 'durata_mesi' => '', 'validita' => date('Y-m-d', strtotime('+' . (int)$cfg['validitaGiorni'] . ' days')),
        'luogo_lavoro' => '', 'categoria' => '', 'qualifica' => $lv['qualifica'] ?? '', 'livello' => $lv['livello'] ?? '', 'mansione' => $m ?: '', 'retribuzione' => '', 'ore_settimanali' => '40', 'giornate' => '',
        'prova' => '', 'esigenze' => 'stagionale', 'luogo' => $cfg['luogo'], 'data' => date('Y-m-d'), 'pagine' => '3', 'note' => ''];
}
function hr_dati_validi($D): array
{
    $D = is_array($D) ? $D : []; $o = [];
    foreach (HR_CAMPI as $k => $lab) {
        $v = $D[$k] ?? '';
        if (in_array($k, ['decorrenza', 'scadenza', 'validita', 'data'], true)) $o[$k] = data_iso($v, $lab) ?? '';
        elseif ($k === 'tempo') $o[$k] = $v === 'parziale' ? 'parziale' : 'pieno';
        elseif ($k === 'durata') $o[$k] = $v === 'indeterminato' ? 'indeterminato' : 'determinato';
        else $o[$k] = testo($v, in_array($k, ['retribuzione', 'note'], true) ? 2000 : 300, false, $lab);
    }
    return $o;
}
function hr_contenuto_valido($C): array
{
    $C = is_array($C) ? $C : []; $o = ['titolo' => testo($C['titolo'] ?? '', 600, false, 'Titolo'), 'intestazione' => testo($C['intestazione'] ?? '', 8000, false, 'Intestazione'), 'sezioni' => []];
    foreach (array_slice(array_values(is_array($C['sezioni'] ?? null) ? $C['sezioni'] : []), 0, 80) as $i => $s) $o['sezioni'][] = ['titolo' => testo($s['titolo'] ?? '', 300, false, 'Titolo della sezione ' . ($i + 1)),
        'testo' => testo($s['testo'] ?? '', 20000, false, 'Testo della sezione ' . ($i + 1)), 'nonum' => empty($s['nonum']) ? 0 : 1];
    foreach (['chiusura' => 2000, 'accettazione' => 8000, 'ricevuta' => 4000, 'dopoFirme' => 4000] as $k => $max) $o[$k] = testo($C[$k] ?? '', $max, false, $k);
    $o['firme'] = in_array($C['firme'] ?? '', ['lavoratore', 'entrambi', 'ricevuta', 'nessuna'], true) ? $C['firme'] : 'lavoratore';
    if (!empty($C['file']) && preg_match('/^[A-Za-z0-9_.-]+$/', (string)$C['file'])) $o['file'] = $C['file'];
    return $o;
}
/** Email semplice all'ufficio personale / a chi autorizza (se impostata). */
function hr_avvisa(string $a, string $oggetto, string $testo): void
{
    if (trim($a) === '') return;
    try { invia_email($a, $oggetto, $testo . "\n\n" . ev_url()); } catch (Throwable $e) { registra('email_errore', 'selezione: ' . mb_substr($e->getMessage(), 0, 200)); }
}
/** Eventi del calendario personale (filtro SQL su alias e), con partecipanti, documenti e avvisi; i tipi sensibili solo a chi può vederli. */
function ev_elenco(array $u, string $where, bool $tutti = false): array
{
    $sens = $tutti || puo($u, 'str_dip_sensibili');
    $q = db()->query("SELECT e.*, f.ragione_sociale fornitore, COALESCE(t.nome, mt.nome) tipo_nome, t.sensibile tipo_sens, mt.costi mz_costi, z.rp rp_id, z.imp importo, rh.anno rp_anno, rh.numero rp_num, rh.stato rp_stato FROM str_eventi e LEFT JOIN fornitori f ON f.id = e.fornitore_id
        LEFT JOIN str_doc_tipi t ON t.id = e.tipo_id LEFT JOIN mezzi_doc_tipi mt ON mt.id = e.mz_tipo_id LEFT JOIN (SELECT x.evento_id, MIN(q.testa_id) rp, SUM(q.importo) imp FROM md_righe_eventi x JOIN md_righe q ON q.id = x.riga_id GROUP BY x.evento_id) z ON z.evento_id = e.id LEFT JOIN md_teste rh ON rh.id = z.rp WHERE $where" . ($sens ? '' : ' AND COALESCE(t.sensibile, 0) = 0') . ($tutti ? '' : ' AND ' . ev_ambiti_sql($u)) . ' ORDER BY e.data, e.ora_inizio, e.id');
    $E = []; foreach ($q as $e) $E[(int)$e['id']] = $e;
    if (!$E) return [];
    $ids = implode(',', array_keys($E)); $P = []; $A = [];
    foreach (db()->query("SELECT p.*, d.cognome, d.nome, d.codice_project, x.data doc_data, x.scadenza doc_scad, x.prevista doc_prev FROM str_evento_part p JOIN v_dipendenti_strade d ON d.id = p.dipendente_id
        LEFT JOIN v_str_dip_doc x ON x.id = p.doc_id WHERE p.evento_id IN ($ids) ORDER BY d.cognome, d.nome") as $p) $P[(int)$p['evento_id']][] = $p;
    $MZ = []; foreach (db()->query("SELECT p.*, COALESCE(m.codice, a.codice) codice, COALESCE(m.targa, a.matricola) targa, COALESCE(m.descrizione, a.descrizione) descrizione, x.data doc_data, x.scadenza doc_scad, x.prevista doc_prev FROM str_evento_mezzi p
        LEFT JOIN mezzi m ON m.id = p.mezzo_id LEFT JOIN attrezzature a ON a.id = p.attrezzatura_id LEFT JOIN v_mz_doc x ON x.id = p.doc_id WHERE p.evento_id IN ($ids) ORDER BY p.attrezzatura_id IS NOT NULL, codice") as $p)
        $MZ[(int)$p['evento_id']][] = ['id' => $p['attrezzatura_id'] ? 'a' . $p['attrezzatura_id'] : 'm' . $p['mezzo_id'], 'nome' => trim($p['codice'] . ' · ' . ($p['targa'] ? $p['targa'] . ' · ' : '') . $p['descrizione']), 'esito' => $p['esito'], 'docId' => (int)($p['doc_id'] ?? 0), 'docData' => $p['doc_data'] ?? '', 'docScadenza' => $p['doc_scad'] ?? '', 'docPrevista' => $p['doc_prev'] ?? ''];
    foreach (db()->query("SELECT * FROM str_evento_avvisi WHERE evento_id IN ($ids) ORDER BY id") as $a) $A[(int)$a['evento_id']][(int)$a['dipendente_id']][] = ['momento' => $a['momento'], 'canale' => $a['canale'], 'esito' => $a['esito'], 'dettaglio' => $a['dettaglio'], 'inviato' => $a['inviato']];
    $out = []; $PG = ev_pagamenti(array_keys($E));   // v215: pagamento dalle fatture del fornitore
    foreach ($E as $id => $e) {
        $part = array_map(fn($p) => ['id' => (int)$p['dipendente_id'], 'nome' => trim($p['cognome'] . ' ' . $p['nome']), 'matricola' => $p['codice_project'] ?? '', 'esito' => $p['esito'], 'docId' => (int)($p['doc_id'] ?? 0),
            'docData' => $p['doc_data'] ?? '', 'docScadenza' => $p['doc_scad'] ?? '', 'docPrevista' => $p['doc_prev'] ?? '', 'avvisi' => $A[$id][(int)$p['dipendente_id']] ?? []], $P[$id] ?? []);
        if ($e['ambito'] === 'mezzi') $part = $MZ[$id] ?? [];
        $out[] = ['id' => $id, 'ambito' => $e['ambito'], 'mzTipoId' => (int)($e['mz_tipo_id'] ?? 0), 'conCosti' => $e['ambito'] === 'mezzi' ? (int)($e['mz_costi'] ?? 0) : 1, 'titolo' => $e['titolo'], 'tipoId' => (int)($e['tipo_id'] ?? 0), 'tipoNome' => $e['tipo_nome'] ?? '', 'data' => $e['data'], 'oraInizio' => $e['ora_inizio'] ? substr($e['ora_inizio'], 0, 5) : '',
            'oraFine' => $e['ora_fine'] ? substr($e['ora_fine'], 0, 5) : '', 'fornitoreId' => (int)($e['fornitore_id'] ?? 0), 'fornitore' => $e['fornitore'] ?? '', 'luogo' => $e['luogo'], 'occorrente' => $e['occorrente'] ?? '',
            'note' => $e['note'] ?? '', 'stato' => $e['stato'], 'svoltoIl' => $e['svolto_il'] ?? '', 'importo' => $e['importo'] === null ? null : (float)$e['importo'], 'pagamento' => $PG[$id]['pagamento'] ?? 'da_pagare',
            'pagRichiesto' => $PG[$id]['pagRichiesto'] ?? '', 'pagatoIl' => $PG[$id]['pagatoIl'] ?? '', 'fattura' => $PG[$id]['fattura'] ?? '', 'inFattura' => $PG[$id]['inFattura'] ?? 0, 'rpId' => (int)($e['rp_id'] ?? 0),
            'rpNumero' => $e['rp_id'] ? 'RP ' . $e['rp_anno'] . '/' . $e['rp_num'] : '', 'rpStato' => $e['rp_stato'] ?? '', 'partecipanti' => $part,
            'nPresenti' => count(array_filter($part, fn($p) => $p['esito'] !== 'assente')), 'aggiornato' => $e['aggiornato'], 'aggiornatoDa' => $e['aggiornato_da']];
    }
    return $out;
}
/** Evento dell'azienda corrente visibile all'utente. */
function ev_mio(array $u, int $id, string $liv = 'L'): array
{
    $e = db()->query("SELECT e.*, COALESCE(t.sensibile, 0) sens FROM str_eventi e LEFT JOIN str_doc_tipi t ON t.id = e.tipo_id WHERE e.id = $id AND e.azienda_id = " . AZ())->fetch();
    if (!$e) errore('Evento non trovato.', 404);
    $A = ev_ambiti($u); if (!isset($A[$e['ambito']]) || ($liv === 'M' && $A[$e['ambito']] !== 'M')) errore('Non hai i permessi per questo evento.', 403);
    if ((int)$e['sens'] && !puo($u, 'str_dip_sensibili')) errore('Non hai i permessi.', 403);
    return $e;
}
/** v208: Costi e pagamenti di un ambito (personale o mezzi): chi vede gli eventi di quell'ambito o chi registra i pagamenti. */
function cp_richiedi(string $amb, string $liv = 'L'): array
{
    $u = richiedi(); if (!puo($u, $amb === 'mezzi' ? 'str_eventi_mezzi' : 'str_eventi', $liv) && !puo($u, 'str_pagamenti', $liv)) errore($liv === 'M' ? 'Non hai i permessi per modificare i costi e gli RP.' : 'Non hai accesso a questa sezione.', 403); str_richiedi();
    return $u;
}
/** v214: RP dell'azienda (documento RP), altrimenti errore. */
function rp_mio(int $id): array
{
    $st = db()->prepare("SELECT h.* FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id WHERE h.id = ? AND h.azienda_id = ? AND t.codice = 'RP'"); $st->execute([$id, AZ()]); $h = $st->fetch();
    if (!$h) errore('RP non trovato.', 404); return $h;
}
/** Ambito dell'RP (dagli eventi delle sue righe). */
function rp_ambito(int $id): string { return (string)db()->query("SELECT e.ambito FROM md_righe r JOIN md_righe_eventi x ON x.riga_id = r.id JOIN str_eventi e ON e.id = x.evento_id WHERE r.testa_id = $id LIMIT 1")->fetchColumn() ?: 'personale'; }
/** RP in cui è l'evento (o null): id, numero, stato. */
function ev_rp(int $eid): ?array
{
    $x = db()->query("SELECT h.id, h.anno, h.numero, h.stato FROM md_righe_eventi x JOIN md_righe r ON r.id = x.riga_id JOIN md_teste h ON h.id = r.testa_id WHERE x.evento_id = $eid LIMIT 1")->fetch();
    return $x ?: null;
}
/** RP per il browser: testata, eventi (con partecipanti) e righe; $tutti: anche i tipi sensibili (stampa). */
function rp_json(array $u, ?array $h, array $ids, string $amb, bool $tutti = false): array
{
    $az = AZ(); $E = $ids ? ev_elenco($u, "e.azienda_id = $az AND e.id IN (" . implode(',', $ids) . ')', $tutti) : [];
    $R = [];
    if ($h) foreach (db()->query("SELECT r.*, x.evento_id, x.part_id, x.mzpart_id, a.codice, p.dipendente_id, q.mezzo_id, q.attrezzatura_id, h2.oggetto listino FROM md_righe r JOIN md_righe_eventi x ON x.riga_id = r.id
        LEFT JOIN articoli a ON a.id = r.articolo_id LEFT JOIN str_evento_part p ON p.id = x.part_id LEFT JOIN str_evento_mezzi q ON q.id = x.mzpart_id LEFT JOIN md_righe o ON o.id = r.origine_riga_id LEFT JOIN md_teste h2 ON h2.id = o.testa_id
        WHERE r.testa_id = {$h['id']} ORDER BY r.ordine") as $r) {
        $k = $r['dipendente_id'] ? 'd' . $r['dipendente_id'] : ($r['attrezzatura_id'] ? 'a' . $r['attrezzatura_id'] : ($r['mezzo_id'] ? 'm' . $r['mezzo_id'] : ''));
        $ev = array_values(array_filter($E, fn($e) => $e['id'] === (int)$r['evento_id']))[0] ?? null;
        $pn = ''; if ($ev) foreach ($ev['partecipanti'] as $p) if ((is_string($p['id']) ? $p['id'] : 'd' . $p['id']) === $k) $pn = $p['nome'];
        $R[] = ['eventoId' => (int)$r['evento_id'], 'part' => $k, 'partNome' => $pn ?: ($k ? '(non più nell\'evento)' : 'a corpo'), 'voceId' => (int)($r['articolo_id'] ?? 0), 'codice' => $r['codice'] ?? '', 'descrizione' => $r['descrizione'],
            'um' => $r['um'], 'quantita' => (float)$r['quantita'], 'prezzo' => (float)$r['prezzo'], 'importo' => (float)$r['importo'], 'listino' => $r['listino'] ?? ''];
    }
    $f = $h ? (int)$h['fornitore_id'] : (int)($E[0]['fornitoreId'] ?? 0);
    return ['id' => $h ? (int)$h['id'] : 0, 'numero' => $h ? 'RP ' . $h['anno'] . '/' . $h['numero'] : '', 'stato' => $h['stato'] ?? 'bozza', 'data' => $h['data'] ?? gmdate('Y-m-d'), 'note' => $h['note'] ?? '', 'totale' => $h ? (float)$h['totale'] : 0,
        'fornitoreId' => $f, 'fornitore' => $f ? (string)db()->query("SELECT ragione_sociale FROM fornitori WHERE id = $f")->fetchColumn() : '', 'ambito' => $amb, 'eventi' => $E, 'righe' => $R,
        'creatoDa' => $h['creato_da'] ?? '', 'confermatoIl' => $h['confermato_il'] ?? null, 'confermatoDa' => $h['confermato_da'] ?? '', 'modifica' => puo($u, $amb === 'mezzi' ? 'str_eventi_mezzi' : 'str_eventi', 'M') || puo($u, 'str_pagamenti', 'M') ? 1 : 0];
}
/** Evento con costi modificabile dall'utente: dei mezzi solo se il tipo di documento genera costi. */
function cp_evento(array $u, int $id): array
{
    $e = ev_mio($u, $id, 'M');
    if ($e['ambito'] === 'mezzi' && !(int)db()->query('SELECT COALESCE(MAX(costi), 0) FROM mezzi_doc_tipi WHERE id = ' . (int)$e['mz_tipo_id'])->fetchColumn()) errore('Il tipo di documento di questo evento non genera costi.');
    return $e;
}
/** Togliere un partecipante con voci di costo da un evento pagato o in un RP non si può (le voci si cancellerebbero con lui). */
/**
 * v212: righe dell'ordine al fornitore: ognuna evade una riga di una RdA autorizzata, senza superare la quantità da acquistare
 * (richiesta meno disponibile in magazzino meno gli altri ordini); il prezzo è quello dell'offerta scelta nella RdA o del listino autorizzato del fornitore alla data.
 */
function md_of_controlla(array $R, ?int $for, string $data, int $id): void
{
    foreach ($R as $i => $r) {
        $n = 'Riga ' . ($i + 1) . ($r['descrizione'] !== '' ? ' («' . mb_substr($r['descrizione'], 0, 40) . '»)' : '');
        $o = $r['origine_riga_id'] ? db()->query("SELECT x.*, q.stato, q.anno, q.numero FROM md_righe x JOIN v_rda q ON q.testa_id = x.testa_id WHERE x.id = " . (int)$r['origine_riga_id'])->fetch() : null;
        if (!$o) errore("$n: l'ordine al fornitore si genera da una richiesta d'acquisto autorizzata (Acquisti → Richieste d'acquisto → Genera ordine).");
        if ($o['stato'] !== 'autorizzata') errore("$n: la RdA {$o['anno']}/{$o['numero']} non è autorizzata.");
        $gia = (float)db()->query("SELECT COALESCE(SUM(r.quantita), 0) FROM md_righe r JOIN md_teste h ON h.id = r.testa_id JOIN md_tipi t ON t.id = h.tipo_id WHERE r.origine_riga_id = {$o['id']} AND t.codice = 'OF' AND h.stato <> 'annullato' AND h.id <> $id")->fetchColumn();
        $max = round((float)$o['quantita'] - (float)($o['qta_disp'] ?? 0) - $gia, 3);
        if ($r['quantita'] > $max + 0.0005) errore("$n: si ordinano al massimo " . str_replace('.', ',', (string)max(0, $max)) . ' (richiesto nella RdA meno disponibile in magazzino e già ordinato).');
        if ($r['prezzo'] === null) errore("$n: manca il prezzo.");
        $ok = [];
        if ($for) { $st = db()->prepare('SELECT prezzo FROM rda_offerte WHERE riga_id = ? AND fornitore_id = ? AND scelta = 1'); $st->execute([$o['id'], $for]); if (($p = $st->fetchColumn()) !== false) $ok[] = (float)$p;
            if ($r['articolo_id'] && ($lp = listino_fornitore_prezzo((int)$r['articolo_id'], $for, $data))) $ok[] = (float)$lp['prezzo']; }
        if (!array_filter($ok, fn($p) => abs($p - (float)$r['prezzo']) < 0.00005))
            errore("$n: il prezzo deve essere quello dell'offerta scelta nella RdA per questo fornitore o del suo listino autorizzato" . ($ok ? ' (' . implode(' o ', array_map(fn($p) => number_format($p, 4, ',', '.'), array_unique($ok))) . ' €)' : ': non ce ne sono') . '.');
    }
}
/** v217: documenti del motore nello stradale (documenti o magazzino) e nel Facility (permesso «documenti_cicli»). */
function md_fac(): bool { return (divisione_corrente()['codice'] ?? '') === 'facility'; }
function md_accesso(string $liv = 'L'): array
{
    $u = richiedi(); $d = divisione_corrente(); if (!$d) errore('Scegli prima la divisione.', 428);
    if ($d['codice'] === 'facility') { if (!puo($u, 'documenti_cicli', $liv)) errore($liv === 'M' ? 'Non hai i permessi per modificare i documenti.' : 'Non hai accesso ai documenti.', 403); return $u; }
    str_richiedi(); if (!puo($u, 'str_documenti', $liv) && !puo($u, 'str_magazzino', $liv)) errore($liv === 'M' ? 'Non hai i permessi.' : 'Non hai accesso ai documenti.', 403);
    return $u;
}
/** Documenti della divisione: nel Facility quelli della sua divisione; nello stradale quelli senza divisione o della sua. */
function md_div_sql(string $a): string { $d = divisione_corrente(); return ($d['codice'] ?? '') === 'facility' ? "$a.divisione_id = " . (int)$d['id'] : "($a.divisione_id IS NULL OR $a.divisione_id = " . (int)($d['id'] ?? 0) . ')'; }
/** v215: contratti passivi (solo Strade): flusso «contratti_passivi», chi propone, chi vede, documento CP dell'azienda. */
function cpa_flusso(): array { $d = divisione_corrente(); return ($d['codice'] ?? '') === 'strade' ? flusso_doc((int)$d['id'], 'contratti_passivi') : []; }
function cpa_puo_proporre(array $u): bool { $F = cpa_flusso(); return $F && (puo($u, 'contratti_passivi', 'M') || flusso_doc_puo_proporre($u, $F)); }
function cpa_richiedi(bool $modifica = false): array
{
    $u = richiedi(); $F = cpa_flusso(); if (!$F) errore('I contratti passivi sono della divisione Strade e autostrade.', 403);
    $vede = puo($u, 'contratti_passivi') || cpa_puo_proporre($u) || array_filter(flusso_doc_passi_aut($F, null), fn($p) => $u['ruolo'] === 'admin' || in_array($u['ruolo'], (array)$p['ruoli'], true));
    if ($modifica ? !cpa_puo_proporre($u) : !$vede) errore($modifica ? 'Non puoi proporre o modificare i contratti passivi.' : 'Non hai accesso ai contratti passivi.', 403);
    return $u;
}
function cpa_mio(int $id): array
{
    $st = db()->prepare("SELECT h.* FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id WHERE h.id = ? AND h.azienda_id = ? AND t.codice = 'CP'"); $st->execute([$id, AZ()]); $h = $st->fetch();
    if (!$h) errore('Contratto non trovato.', 404); return $h;
}
/** v213: flusso «listini» della divisione (solo Strade; nel Facility i listini sono autorizzati da subito: []). */
function lf_flusso(): array { $d = divisione_corrente(); return ($d['codice'] ?? '') === 'strade' ? flusso_doc((int)$d['id'], 'listini') : []; }
/** Propone o modifica i listini: gestisce i listini dei fornitori o è nel primo passo del flusso. */
function lf_puo_proporre(array $u): bool { $F = lf_flusso(); return puo($u, 'listini_fornitori', 'M') || ($F && flusso_doc_puo_proporre($u, $F)); }
function lf_richiedi(bool $modifica = false): array
{
    $u = richiedi(); $F = lf_flusso();
    $vede = puo($u, 'listini_fornitori') || lf_puo_proporre($u) || ($F && array_filter(flusso_doc_passi_aut($F, null), fn($p) => $u['ruolo'] === 'admin' || in_array($u['ruolo'], (array)$p['ruoli'], true)));
    if ($modifica ? !lf_puo_proporre($u) : !$vede) errore($modifica ? 'Non puoi proporre o modificare i listini dei fornitori.' : 'Non hai accesso ai listini dei fornitori.', 403);
    return $u;
}
/** Documento LIF dell'azienda (altrimenti errore). */
function lif_mio(int $id): array
{
    $st = db()->prepare("SELECT h.* FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id WHERE h.id = ? AND h.azienda_id = ? AND t.codice = 'LIF'"); $st->execute([$id, AZ()]); $h = $st->fetch();
    if (!$h) errore('Listino non trovato.', 404); return $h;
}
/** Articoli del listino che hanno già un prezzo autorizzato nello stesso periodo in un altro listino del fornitore. */
function lif_sovrapposti(array $h): array
{
    $st = db()->prepare("SELECT DISTINCT a.codice, x.oggetto nome FROM md_righe r JOIN md_righe q ON q.articolo_id = r.articolo_id JOIN md_teste x ON x.id = q.testa_id JOIN articoli a ON a.id = r.articolo_id
        WHERE r.testa_id = ? AND x.tipo_id = ? AND x.id <> ? AND x.stato = 'autorizzato' AND x.fornitore_id = ? AND (x.data_fine IS NULL OR x.data_fine >= ?) AND (? IS NULL OR x.data <= ?) ORDER BY a.codice LIMIT 6");
    $st->execute([$h['id'], $h['tipo_id'], $h['id'], $h['fornitore_id'], $h['data'], $h['data_fine'], $h['data_fine']]); return $st->fetchAll();
}
/** Listino per il browser (stessi nomi di prima): approvazione proposto | autorizzato | rifiutato, chi può decidere sul passo corrente. */
function lf_json(array $h, array $sg, array $u, array $F, array $PS, ?float $valore = null): array
{
    $ap = ['in_autorizzazione' => 'proposto', 'rifiutato' => 'rifiutato', 'bozza' => 'proposto'][$h['stato']] ?? 'autorizzato';
    $att = $h['stato'] !== 'chiuso'; $p = $sg['proposta'] ?? null; $dc = $sg['decisione'] ?? null;
    return ['id' => (int)$h['id'], 'numero' => 'LIF ' . $h['anno'] . '/' . $h['numero'], 'codice' => $h['riferimento'], 'nome' => $h['oggetto'], 'fornitoreId' => (int)$h['fornitore_id'], 'fornitore' => $h['fornitore'] ?? '',
        'validoDal' => $h['data'], 'validoAl' => $h['data_fine'] ?? '', 'note' => $h['note'] ?? '', 'attivo' => $att ? 1 : 0, 'nRighe' => (int)($h['n'] ?? 0), 'usi' => (int)($h['usi'] ?? 0),
        'stato' => listino_stato(['attivo' => $att ? 1 : 0, 'valido_dal' => $h['data'], 'valido_al' => $h['data_fine']]),
        'approvazione' => $ap, 'passo' => $h['stato'] === 'in_autorizzazione' ? ($PS[(int)$h['passo_aut']]['nome'] ?? '') : '',
        'propostoIl' => $p['quando'] ?? null, 'propostoDa' => $p['utente'] ?? '', 'approvatoIl' => $dc['quando'] ?? null, 'approvatoDa' => $dc['utente'] ?? '', 'approvazioneNote' => $dc['nota'] ?? '',
        'puoDecidere' => $F && flusso_doc_puo_decidere($u, $h, $F, $valore) ? 1 : 0,
        'aggiornato' => $h['aggiornato'], 'aggiornatoDa' => $h['aggiornato_da'], 'creato' => $h['creato'], 'creatoDa' => $h['creato_da']];
}
function cp_togli_partecipante(?array $ev, string $col, int $pid): void
{
    if (!$ev) return;
    if ($x = db()->query("SELECT h.anno, h.numero FROM md_righe_eventi x JOIN md_righe r ON r.id = x.riga_id JOIN md_teste h ON h.id = r.testa_id WHERE x.$col = $pid LIMIT 1")->fetch()) errore("Ha righe nell'RP {$x['anno']}/{$x['numero']}: non si toglie dall'evento (togli prima le sue righe dall'RP).");
}
/** Gli eventi scelti sono tutti dello stesso ambito (e visibili con il livello chiesto, se indicato): restituisce l'ambito. */
function cp_ambito_unico(array $u, array $ids, string $liv): string
{
    $A = array_unique(db()->query('SELECT ambito FROM str_eventi WHERE azienda_id = ' . AZ() . ' AND id IN (' . implode(',', array_map('intval', $ids)) . ')')->fetchAll(PDO::FETCH_COLUMN));
    if (count($A) !== 1) errore('Seleziona eventi solo del personale o solo dei mezzi.');
    if ($liv === 'M' && (ev_ambiti($u)[$A[0]] ?? '') !== 'M') errore('Non hai i permessi per questi eventi.', 403);
    return $A[0];
}
/** Indirizzo del programma per i link nelle email (salvato dalle richieste web, usato anche da cron.php). */
function ev_url_salva(): void { if (!empty($_SERVER['HTTP_HOST']) && impostazione('url_pubblico', '') !== url_app()) db()->prepare("INSERT INTO impostazioni (chiave, valore) VALUES ('url_pubblico', ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)")->execute([url_app()]); }
function ev_url(): string { return !empty($_SERVER['HTTP_HOST']) ? url_app() : impostazione('url_pubblico', 'https://igsait.com/'); }
function str_dipdoc_json(array $x): array
{
    return ['id' => (int)$x['id'], 'tipoId' => (int)$x['tipo_id'], 'padreId' => (int)($x['padre_id'] ?? 0), 'data' => $x['data'] ?? '', 'scadenza' => $x['scadenza'] ?? '', 'prevista' => $x['prevista'] ?? '', 'stato' => $x['stato'],
        'numero' => $x['numero'], 'ore' => $x['ore'] === null ? null : (float)$x['ore'], 'livello' => $x['livello'], 'rischio' => $x['rischio'], 'tronco' => $x['tronco'], 'aqId' => (int)($x['aq_id'] ?? 0), 'attId' => (int)($x['att_id'] ?? 0),
        'contratto' => $x['contratto_cliente'], 'ccnlLivelloId' => (int)($x['ccnl_livello_id'] ?? 0), 'tipoContratto' => $x['tipo_contratto'], 'categorie' => json_decode((string)($x['categorie'] ?? ''), true) ?: [],
        'giudizio' => $x['giudizio'], 'tag' => $x['tag'] ?? '', 'limitazioni' => $x['limitazioni'] ?? '', 'descrizione' => $x['descrizione'] ?? '', 'note' => $x['note'] ?? '', 'nAllegati' => (int)($x['n_all'] ?? 0)];
}
/** Documento prestazione visibile (tramite il suo cantiere). */
/** Salvataggio del documento prestazione (dal gestionale e dall'app del caposquadra). */
function str_prestazione_scrivi(array $u, array $in): array
{
    $id = (int)($in['id'] ?? 0);
    $k = str_cantiere_visibile($u, (int)($in['cantiereId'] ?? 0));
    $data = data_iso($in['data'] ?? '', 'data di esecuzione'); if (!$data) errore('Indica la data di esecuzione.');
    $desc = testo($in['descrizione'] ?? '', 255, false, 'Descrizione'); $note = testo($in['note'] ?? '', 8000, false, 'Note');
    $capo = (int)($in['caposquadraId'] ?? 0) ?: null; if ($capo) della_azienda('dipendenti', $capo, 'Caposquadra');
    $furg = (int)($in['furgoneId'] ?? 0) ?: null; if ($furg) della_azienda('mezzi', $furg, 'Furgone');
    $TIPI = ['personale' => ['dipendente_id', 'dipendenti'], 'mezzo' => ['mezzo_id', 'mezzi'], 'attrezzatura' => ['attrezzatura_id', 'attrezzature'], 'materiale' => [null, null], 'noleggio' => [null, null]];
    $righe = [];
    foreach ((array)($in['righe'] ?? []) as $i => $r) {
        $tp = (string)($r['tipo'] ?? ''); if (!isset($TIPI[$tp])) continue;
        $q = numero_o_null($r['quantita'] ?? null, 'Quantità', 999999) ?? 0;
        $x = ['tipo' => $tp, 'dipendente_id' => null, 'mezzo_id' => null, 'attrezzatura_id' => null, 'operatore_id' => null, 'avvisi' => '', 'articolo_id' => null, 'fornitore_id' => null, 'origine' => '', 'descrizione' => testo($r['descrizione'] ?? '', 255, false, 'Descrizione'),
            'quantita' => $q, 'um' => strtoupper(testo($r['um'] ?? '', 12, false, 'U.M.')), 'costo_unitario' => null, 'documento' => testo($r['documento'] ?? '', 80, false, 'Documento'), 'note' => testo($r['note'] ?? '', 255, false, 'Note'), 'ordine' => $i];
        if (colonna_esiste('str_prest_righe', 'km')) { $x['km'] = null; $x['km_gps'] = 0; }
        [$col, $tab] = $TIPI[$tp];
        if ($col) {
            $rid = (int)($r[['personale' => 'dipendenteId', 'mezzo' => 'mezzoId', 'attrezzatura' => 'attrezzaturaId'][$tp]] ?? 0);
            if (!$rid) errore('Riga di ' . $tp . ': scegli ' . ['personale' => 'il dipendente', 'mezzo' => 'il mezzo', 'attrezzatura' => "l'attrezzatura"][$tp] . '.');
            della_azienda($tab, $rid, ucfirst($tp)); $x[$col] = $rid; $x['um'] = 'H';
            // verifica dei documenti: abilitazioni dell'operatore per mezzi e attrezzature, idoneità della persona
            $x['ore_da_dip'] = 0;
            if ($tp !== 'personale' && ($op = (int)($r['operatoreId'] ?? 0))) { della_azienda('dipendenti', $op, 'Operatore'); $x['operatore_id'] = $op; $x['ore_da_dip'] = empty($r['oreDaDip']) ? 0 : 1;
                $x['avvisi'] = mb_substr(implode('; ', str_verifica_abilitazioni($op, $tp, $rid, $data)), 0, 500); }
            if ($tp === 'personale') $x['avvisi'] = mb_substr(implode('; ', str_verifica_persona($rid, $data)), 0, 500);
            if ($q <= 0 || $q > 24) errore('Le ore di ogni riga devono essere tra 0 e 24.');
            // km del mezzo per questa prestazione (costo del gasolio): scritti a mano, altrimenti dal GPS di Record
            if ($tp === 'mezzo' && array_key_exists('km', $x)) { $x['km'] = numero_o_null($r['km'] ?? null, 'Km', 99999);
                if ($x['km'] === null && function_exists('rec_km_prestazione') && tabella_esiste('rec_mezzi')) { $x['km'] = rec_km_prestazione($rid, $data, (float)$q, $id); $x['km_gps'] = $x['km'] !== null ? 1 : 0; }
                elseif (!empty($r['kmGps']) && $x['km'] !== null) $x['km_gps'] = 1; }
        } else {
            $x['origine'] = in_array($r['origine'] ?? '', ['magazzino', 'mezzo', 'ordine', 'ddt', 'noleggio'], true) ? $r['origine'] : ($tp === 'noleggio' ? 'noleggio' : 'magazzino');
            if ($a = (int)($r['articoloId'] ?? 0)) { della_azienda('articoli', $a, 'Articolo'); $x['articolo_id'] = $a; }
            if ($f = (int)($r['fornitoreId'] ?? 0)) { della_azienda('fornitori', $f, 'Fornitore'); $x['fornitore_id'] = $f; }
            if ($x['origine'] === 'mezzo' && ($m = (int)($r['mezzoId'] ?? 0))) { della_azienda('mezzi', $m, 'Mezzo'); $x['mezzo_id'] = $m; }
            if (!$x['articolo_id'] && $x['descrizione'] === '') errore('Riga di ' . $tp . ': indica l\'articolo o la descrizione.');
            if ($q <= 0) errore('Riga di ' . $tp . ': indica la quantità.');
            $x['costo_unitario'] = numero_o_null($r['costoUnitario'] ?? null, 'Costo unitario', 99999999);
        }
        if (!isset($x['ore_da_dip'])) $x['ore_da_dip'] = 0;
        $righe[] = $x;
    }
    // mezzi e attrezzature collegati a un dipendente: prendono le sue ore
    $oreDip = []; foreach ($righe as $x) if ($x['tipo'] === 'personale') $oreDip[(int)$x['dipendente_id']] = ($oreDip[(int)$x['dipendente_id']] ?? 0) + (float)$x['quantita'];
    foreach ($righe as &$x) if ($x['ore_da_dip']) { if (!isset($oreDip[(int)$x['operatore_id']])) errore('Un mezzo è collegato a un dipendente che non è più nel documento: scollegalo o rimetti il dipendente.'); $x['quantita'] = min(24, $oreDip[(int)$x['operatore_id']]); } unset($x);
    $pdo = db(); $pdo->beginTransaction();
    $meteo = false;
    if ($id) {
        $old = str_prestazione_visibile($u, $id);
        $st = $pdo->prepare('UPDATE str_prestazioni SET versione = versione + 1 WHERE id = ? AND versione = ?');
        $st->execute([$id, (int)($in['versione'] ?? 0)]);
        if (!$st->rowCount()) errore('Il documento è stato modificato da un altro utente: ricarica e riprova.', 409);
        gen_scrivi('prestazione', $id, ['cantiere_id' => $k['id'], 'data' => $data, 'descrizione' => $desc, 'note' => $note, 'caposquadra_id' => $capo, 'furgone_id' => $furg], $u['username']);
        $meteo = $old['data'] !== $data || (int)$old['cantiere_id'] !== (int)$k['id'] || !$old['meteo_il'] || (int)($old['caposquadra_id'] ?? 0) !== (int)$capo || ($old['meteo_fonte'] ?? '') !== 'timbratura';
        $pdo->prepare('DELETE FROM str_prest_righe WHERE prestazione_id = ?')->execute([$id]);
    } else {
        $anno = (int)substr($data, 0, 4);
        $id = gen_scrivi('prestazione', 0, ['azienda_id' => AZ(), 'anno' => $anno, 'cantiere_id' => $k['id'], 'data' => $data, 'descrizione' => $desc, 'note' => $note, 'caposquadra_id' => $capo, 'furgone_id' => $furg], $u['username']);
        $meteo = true;
    }
    // autostrada e progressive: indicate nel documento, altrimenti (documento nuovo) dalla squadra programmata del giorno o dal cantiere
    if (array_key_exists('autostradaId', $in)) { $g = sg_geo_input($in); $pdo->prepare('UPDATE str_prestazioni SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($g))) . ' WHERE id = ?')->execute(array_merge(array_values($g), [$id])); }
    elseif (empty($in['id'])) {
        $st = $pdo->prepare('SELECT s.siv, ' . implode(', ', array_map(fn($c) => "s.$c", geo_colonne())) . ' FROM v_str_prog_squadre s WHERE s.azienda_id = ? AND s.data = ? AND s.cantiere_id = ? AND s.autostrada_id IS NOT NULL ORDER BY (s.id IN (SELECT squadra_id FROM str_prog_membri WHERE dipendente_id = ?)) DESC, s.siv <> \'\' DESC, s.id DESC LIMIT 1');
        $st->execute([AZ(), $data, $k['id'], (int)$capo]); $g = $st->fetch() ?: (($k['autostrada_id'] ?? null) ? $k : null);
        if ($g) $pdo->prepare('UPDATE str_prestazioni SET ' . implode(', ', array_map(fn($c) => "$c = ?", geo_colonne())) . ' WHERE id = ?')
            ->execute(array_merge(array_map(fn($c) => $g[$c] ?? null, geo_colonne()), [$id]));
        if ($g && !empty($g['siv'])) $pdo->prepare('UPDATE str_prestazioni SET siv = ? WHERE id = ?')->execute([$g['siv'], $id]); }
    if (array_key_exists('siv', $in)) $pdo->prepare('UPDATE str_prestazioni SET siv = ? WHERE id = ?')->execute([testo($in['siv'], 200, false, 'SIV'), $id]);
    if ($righe) { $cols = array_keys($righe[0]);
        $ins = $pdo->prepare('INSERT INTO str_prest_righe (prestazione_id, ' . implode(', ', $cols) . ') VALUES (?' . str_repeat(', ?', count($cols)) . ')');
        foreach ($righe as $x) $ins->execute(array_merge([$id], array_values($x)));
        ore_prestazione_scrivi($id, $u['username']); }   // le ore del personale vanno nel registro unico
    // materiali: scarico del furgone al cantiere per quanto usato; lista di rientro al magazzino per quanto resta sul furgone
    md_inizializza(AZ(), $u['username']);
    $avvMag = md_prestazione_documenti(AZ(), $id, $u['username']);
    $pdo->commit();
    $err = $meteo ? str_prestazione_meteo($id, $u['username']) : '';
    $avvisi = array_values(array_filter(array_column($righe, 'avvisi')));
    registra('str_prestazione_salva', "prestazione $id cantiere {$k['codice']} $data");
    return ['ok' => true, 'id' => $id, 'meteoErrore' => $err, 'avvisi' => $avvisi, 'avvisiMagazzino' => $avvMag, 'documentiMag' => md_prestazione_elenco($id)];
}
function str_prestazione_visibile(array $u, int $id): array
{
    $st = db()->prepare('SELECT * FROM v_str_prestazioni WHERE id = ? AND azienda_id = ?'); $st->execute([$id, AZ()]); $p = $st->fetch();
    if (!$p) errore('Documento prestazione non trovato.', 404);
    str_cantiere_visibile($u, (int)$p['cantiere_id']);
    return $p;
}
function str_prest_numero(array $p): string { return sprintf('P%d/%04d', $p['anno'], $p['numero']); }
/** Scarica e salva il meteo del giorno della prestazione (con la scheda SVG tra i documenti). Restituisce l'errore o ''. */
function str_prestazione_meteo(int $id, string $chi): string
{
    $p = db()->query('SELECT p.*, k.latitudine, k.longitudine, k.codice kcod, k.descrizione kdesc FROM v_str_prestazioni p JOIN v_cantieri_strade k ON k.id = p.cantiere_id WHERE p.id = ' . $id)->fetch();
    // posizione: la timbratura di inizio del caposquadra su quel cantiere quel giorno; altrimenti le coordinate del cantiere
    $lat = $p['latitudine']; $lon = $p['longitudine']; $fonte = 'cantiere';
    if ($p['caposquadra_id']) { [$da, $a] = pr_giorno_utc($p['data']);
        $st = db()->prepare("SELECT lat, lon FROM str_timbrature WHERE dipendente_id = ? AND cantiere_id = ? AND tipo = 'inizio' AND annullata = 0 AND lat IS NOT NULL AND quando BETWEEN ? AND ? ORDER BY quando LIMIT 1");
        $st->execute([$p['caposquadra_id'], $p['cantiere_id'], $da, $a]); if ($t = $st->fetch()) { $lat = $t['lat']; $lon = $t['lon']; $fonte = 'timbratura'; } }
    if ($lat === null || $lon === null) { $e = 'nessuna posizione: manca la timbratura del caposquadra e il cantiere non ha latitudine e longitudine'; db()->prepare('UPDATE str_prestazioni SET meteo_errore = ? WHERE id = ?')->execute([$e, $id]); return $e; }
    db()->prepare('UPDATE str_prestazioni SET meteo_lat = ?, meteo_lon = ?, meteo_fonte = ? WHERE id = ?')->execute([$lat, $lon, $fonte, $id]);
    $m = str_meteo((float)$lat, (float)$lon, $p['data']);
    if (!empty($m['errore'])) { db()->prepare('UPDATE str_prestazioni SET meteo_errore = ? WHERE id = ?')->execute([mb_substr($m['errore'], 0, 255), $id]); return $m['errore']; }
    db()->prepare("UPDATE str_prestazioni SET meteo_tmin = ?, meteo_tmax = ?, meteo_codice = ?, meteo_descr = ?, meteo_pioggia = ?, meteo_vento = ?, meteo_link = ?, meteo_dati = ?, meteo_il = UTC_TIMESTAMP(), meteo_errore = '' WHERE id = ?")
        ->execute([$m['tmin'], $m['tmax'], $m['codice'], $m['descr'], $m['pioggia'], $m['vento'], mb_substr($m['link'], 0, 600), json_encode(['ore' => $m['ore'], 'fonte' => $m['fonte']]), $id]);
    // scheda meteo tra i documenti (sostituisce la precedente)
    foreach (db()->query("SELECT id, file FROM allegati WHERE tipo = 'str_prest' AND ref_id = $id AND nome LIKE 'Meteo\\_%.svg'") as $a) { @unlink(cartella_allegati() . '/' . $a['file']); db()->prepare('DELETE FROM allegati WHERE id = ?')->execute([$a['id']]); }
    $svg = str_meteo_svg($m, 'Meteo ' . date('d/m/Y', strtotime($p['data'])) . ' · cantiere ' . $p['kcod'] . ' · ' . mb_substr($p['kdesc'], 0, 60));
    $dir = cartella_allegati() . '/' . gmdate('Y'); if (!is_dir($dir)) @mkdir($dir, 0750, true);
    $file = gmdate('Y') . '/' . bin2hex(random_bytes(16)) . '.dat';
    if (file_put_contents(cartella_allegati() . '/' . $file, $svg) !== false)
        db()->prepare("INSERT INTO allegati (tipo, ref_id, nome, file, mime, dimensione, caricato_da, ordine, azienda_id, divisione_id) VALUES ('str_prest', ?, ?, ?, 'image/svg+xml', ?, ?, 0, ?, ?)")->execute(array_merge([$id, 'Meteo_' . $p['data'] . '.svg', $file, strlen($svg), $chi], all_ctx('str_prest', (int)$p['azienda_id'])));
    return '';
}
function str_prestazione_json(array $p, bool $righe = false): array
{
    $j = ['id' => (int)$p['id'], 'numero' => str_prest_numero($p), 'cantiereId' => (int)$p['cantiere_id'], 'committenteId' => $righe ? (int)db()->query('SELECT cliente_id FROM cantieri WHERE id = ' . (int)$p['cantiere_id'])->fetchColumn() : 0, 'data' => $p['data'], 'descrizione' => $p['descrizione'], 'note' => $p['note'] ?? '',
        'meteo' => $p['meteo_il'] ? ['tmin' => $p['meteo_tmin'] === null ? null : (float)$p['meteo_tmin'], 'tmax' => $p['meteo_tmax'] === null ? null : (float)$p['meteo_tmax'], 'codice' => $p['meteo_codice'] === null ? null : (int)$p['meteo_codice'],
            'descr' => $p['meteo_descr'], 'pioggia' => $p['meteo_pioggia'] === null ? null : (float)$p['meteo_pioggia'], 'vento' => $p['meteo_vento'] === null ? null : (float)$p['meteo_vento'], 'link' => $p['meteo_link'], 'il' => $p['meteo_il']] : null,
        'meteoErrore' => $p['meteo_errore'], 'meteoFonte' => $p['meteo_fonte'] ?? '', 'autostradaId' => (int)($p['autostrada_id'] ?? 0), 'carreggiata' => (string)($p['carreggiata'] ?? ''),
        'pkmDa' => isset($p['pkm_da']) ? (float)$p['pkm_da'] : null, 'pkmA' => isset($p['pkm_a']) ? (float)$p['pkm_a'] : null, 'coordInizio' => geo_coord_testo($p['latitudine'] ?? null, $p['longitudine'] ?? null), 'coordFine' => geo_coord_testo($p['latitudine_fine'] ?? null, $p['longitudine_fine'] ?? null), 'corsia' => (string)($p['corsia'] ?? ''), 'punti' => geo_punti_json($p), 'siv' => (string)($p['siv'] ?? ''), 'caposquadraId' => (int)($p['caposquadra_id'] ?? 0), 'furgoneId' => (int)($p['furgone_id'] ?? 0), 'versione' => (int)$p['versione'], 'creato' => $p['creato'], 'creatoDa' => $p['creato_da'], 'aggiornato' => $p['aggiornato'], 'aggiornatoDa' => $p['aggiornato_da']];
    foreach (['k_codice' => 'cantiere', 'k_desc' => 'cantiereDesc', 'ore_personale' => 'orePersonale', 'ore_mezzi' => 'oreMezzi', 'ore_attr' => 'oreAttrezzature', 'n_mat' => 'nMateriali'] as $c => $k)
        if (array_key_exists($c, $p)) $j[$k] = in_array($c, ['k_codice', 'k_desc'], true) ? $p[$c] : (float)$p[$c];
    if ($righe) {
        $j['documentiMag'] = md_prestazione_elenco((int)$p['id']);
        $j['ore'] = json_decode((string)($p['meteo_dati'] ?? ''), true)['ore'] ?? [];
        $j['schede'] = array_map(fn($x) => ['id' => (int)$x['id'], 'modulo' => $x['modulo'], 'titolo' => sic_moduli()[$x['modulo']]['titolo'] ?? $x['modulo'], 'dipendente' => $x['dn'], 'ora' => substr($x['ora'], 0, 5), 'esito' => $x['esito']],
            db()->query("SELECT s.*, CONCAT(d.cognome, ' ', d.nome) dn FROM str_sic_schede s JOIN v_dipendenti_strade d ON d.id = s.dipendente_id WHERE s.cantiere_id = " . (int)$p['cantiere_id'] . " AND s.data = '" . $p['data'] . "' ORDER BY s.ora")->fetchAll());
        $st = db()->prepare('SELECT * FROM v_str_prest_righe WHERE prestazione_id = ? ORDER BY FIELD(tipo, \'personale\', \'mezzo\', \'attrezzatura\', \'materiale\', \'noleggio\'), ordine, id'); $st->execute([$p['id']]);
        $j['righe'] = array_map(fn($r) => ['id' => (int)$r['id'], 'tipo' => $r['tipo'], 'dipendenteId' => (int)($r['dipendente_id'] ?? 0), 'mezzoId' => (int)($r['mezzo_id'] ?? 0), 'attrezzaturaId' => (int)($r['attrezzatura_id'] ?? 0),
            'articoloId' => (int)($r['articolo_id'] ?? 0), 'fornitoreId' => (int)($r['fornitore_id'] ?? 0), 'origine' => $r['origine'], 'descrizione' => $r['descrizione'], 'quantita' => (float)$r['quantita'], 'um' => $r['um'],
            'costoUnitario' => $r['costo_unitario'] === null ? null : (float)$r['costo_unitario'], 'documento' => $r['documento'], 'note' => $r['note'], 'operatoreId' => (int)($r['operatore_id'] ?? 0), 'oreDaDip' => (int)($r['ore_da_dip'] ?? 0), 'avvisi' => $r['avvisi'] ?? '',
            'km' => isset($r['km']) && $r['km'] !== null ? (float)$r['km'] : null, 'kmGps' => (int)($r['km_gps'] ?? 0),
            'kmProposta' => $r['tipo'] === 'mezzo' && $r['mezzo_id'] && ($r['km'] ?? null) === null && function_exists('rec_km_prestazione') && tabella_esiste('rec_mezzi') ? rec_km_prestazione((int)$r['mezzo_id'], $p['data'], (float)$r['quantita'], (int)$p['id']) : null], $st->fetchAll());
    }
    return $j;
}

/* ================= acquisti: funzioni di supporto ================= */
/** Funzione dei permessi su fornitori e articoli nella divisione corrente. */
function acq_funzione(): string { $d = divisione_corrente(); return ($d['codice'] ?? '') === 'strade' ? 'str_anagrafiche' : 'acq_anagrafiche'; }
function richiedi_acq(string $liv = 'L'): array
{
    if (!divisione_corrente()) errore('Entra prima in una divisione.', 403);
    return richiedi_perm(acq_funzione(), $liv);
}
/** Livello sui documenti di fornitori, articoli, elementi stradali e RdA (null = tipo non gestito qui). Verifica anche che l'oggetto esista e sia visibile. */
function allegato_extra_liv(array $u, string $tipo, int $ref): ?string
{
    if ($tipo === 'nomina') { della_azienda('nomine', $ref, 'Nomina'); return permesso($u, 'organigramma'); }   // documento della nomina (in tutte le divisioni)
    if (isset(STR_ALLEGATI[$tipo])) {
        $d = divisione_corrente(); if (!$d || ($d['codice'] !== 'strade' && !($d['codice'] === 'facility' && in_array($tipo, ['str_dipdoc', 'str_ccnl'], true)))) return 'N';
        if ($tipo === 'str_dipdoc') { $x = db()->query('SELECT d.dipendente_id, t.sensibile, t.speciale FROM v_str_dip_doc d JOIN str_doc_tipi t ON t.id = d.tipo_id WHERE d.id = ' . $ref)->fetch();
            if (!$x) errore('Documento non trovato.', 404); str_dip_visibile($u, (int)$x['dipendente_id']);
            if ((int)$x['sensibile'] && !puo($u, 'str_dip_sensibili')) return 'N';
            $l = permesso($u, 'str_personale');
            if ($l === 'N' && !(int)$x['sensibile'] && sq_vede_collega($u, (int)$x['dipendente_id'])) return 'L';   // il preposto vede i documenti dei colleghi di squadra
            if (in_array($x['speciale'], ['cv', 'proposta', 'assunzione'], true) && $l !== 'M' && puo($u, 'str_hr')) $l = permesso($u, 'str_hr');   // l'ufficio selezione lavora sui CV e sulle lettere
            if ($x['speciale'] === 'cv' && $l !== 'M' && puo($u, 'str_selezione', 'M')) {   // il CV del candidato della propria richiesta
                $st = db()->prepare('SELECT 1 FROM str_hr_candidati c JOIN str_hr_richieste r ON r.id = c.richiesta_id WHERE c.dipendente_id = ? AND r.richiesto_da = ? LIMIT 1'); $st->execute([$x['dipendente_id'], $u['username']]);
                if ($st->fetch()) $l = 'M'; }
            return $l; }
        if ($tipo === 'str_hr_rich') { $r = hr_richiesta_visibile($u, $ref); return hr_puo_gestire($u) || ($r['richiesto_da'] === $u['username'] && puo($u, 'str_selezione', 'M')) ? 'M' : 'L'; }
        if ($tipo === 'str_hr_modello') { della_azienda('str_hr_modelli', $ref, 'Modello'); return permesso($u, 'str_hr'); }
        if ($tipo === 'str_hr_lettera') { della_azienda('str_hr_lettere', $ref, 'Lettera'); return permesso($u, 'str_hr'); }
        if ($tipo === 'str_hr_firma') { if ($ref !== (int)$u['id'] && $u['ruolo'] !== 'admin') return 'N'; return puo($u, 'str_hr_autorizza', 'M') || $u['ruolo'] === 'admin' ? 'M' : 'N'; }
        if ($tipo === 'str_ccnl') { della_azienda('str_ccnl', $ref, 'CCNL'); return permesso($u, 'str_personale'); }
        if ($tipo === 'str_prog') { if (puo($u, 'str_programma')) { sq_squadra($u, $ref); return permesso($u, 'str_programma'); } return sq_membro_squadra($u, $ref) ? 'L' : 'N'; }
        if ($tipo === 'str_anomalia') { $an = db()->query('SELECT * FROM str_anomalie WHERE id = ' . $ref . ' AND azienda_id = ' . AZ())->fetch(); if (!$an) errore('Segnalazione non trovata.', 404);
            if (puo($u, 'str_anomalie', 'M')) return 'M'; return $an['segnalato_da'] === $u['username'] ? ($an['stato'] === 'aperta' ? 'M' : 'L') : (puo($u, 'str_anomalie') ? 'L' : 'N'); }
        if ($tipo === 'str_segn') { della_azienda('str_segn_doc', $ref, 'Documento'); return puo($u, 'str_segnaletica') ? permesso($u, 'str_segnaletica') : (puo($u, 'str_programma') ? 'L' : 'N'); }
        if ($tipo === 'str_segn_img') { $d = db()->query("SELECT d.azienda_id FROM str_segn_righe r JOIN str_segn_doc d ON d.id = r.doc_id WHERE r.id = $ref")->fetchColumn(); if ((int)$d !== AZ()) errore('Schema non trovato.', 404);
            if (puo($u, 'str_segnaletica')) return permesso($u, 'str_segnaletica'); if (puo($u, 'str_programma')) return 'L';
            $io = sq_mio_dip($u); return $io && db()->query("SELECT 1 FROM str_prog_segn p JOIN str_prog_membri m ON m.squadra_id = p.squadra_id WHERE p.riga_id = $ref AND m.dipendente_id = " . (int)$io['id'] . ' LIMIT 1')->fetchColumn() ? 'L' : 'N'; }
        if ($tipo === 'str_mezzodoc') { if (!db()->query("SELECT 1 FROM v_mz_doc WHERE id = $ref AND azienda_id = " . AZ())->fetch()) errore('Documento non trovato.', 404); return permesso($u, 'str_mezzi_doc'); }
        if ($tipo === 'mz_modello') { della_azienda('mezzi_modelli', $ref, 'Modello'); return permesso($u, 'str_mezzi_doc'); }
        if ($tipo === 'str_mezzo') { della_azienda('mezzi', $ref, 'Mezzo'); return puo($u, 'str_anagrafiche') ? permesso($u, 'str_anagrafiche') : (puo($u, 'str_programma') ? 'L' : 'N'); }
        if ($tipo === 'str_cantiere') str_cantiere_visibile($u, $ref); elseif ($tipo === 'str_prest') str_prestazione_visibile($u, $ref); else della_azienda(STR_TABELLE[substr($tipo, 4)], $ref, 'Elemento');
        return permesso($u, STR_ALLEGATI[$tipo]);
    }
    if (isset(ACQ_ALLEGATI[$tipo])) {
        if (!divisione_corrente()) return 'N';
        della_azienda($tipo === 'str_fornitore' ? 'fornitori' : 'articoli', $ref, 'Elemento');
        return permesso($u, acq_funzione());
    }
    if ($tipo === 'rda') {
        $r = rda_visibile($u, $ref);
        return in_array($r['stato'], ['rifiutata', 'annullata', 'chiusa'], true) || !puo($u, 'rda', 'M') ? 'L' : 'M';
    }
    return null;
}
function allegato_extra_richiedi(array $u, string $tipo, int $ref, string $liv): bool
{
    $l = allegato_extra_liv($u, $tipo, $ref);
    if ($l === null) return false;
    if ($l === 'N' || ($liv === 'M' && $l !== 'M')) errore($liv === 'M' ? 'Non puoi modificare questi documenti.' : 'Non hai accesso a questi documenti.', 403);
    return true;
}
function it_data(?string $d): string { return $d ? date('d/m/Y', strtotime($d)) : ''; }
function url_app(): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $dir . '/';
}

/* ---------- RdA ---------- */
function rda_numero(array $r): string { return sprintf('%d/%03d', $r['anno'], $r['numero']); }
/** Passi del flusso acquisti della divisione. */
function rda_flusso(int $div): array
{
    $st = db()->prepare("SELECT passi FROM flussi WHERE divisione_id = ? AND tipo = 'acquisti'"); $st->execute([$div]);
    $p = json_decode((string)$st->fetchColumn(), true);
    return is_array($p) ? array_values($p) : [];
}
/** Ruoli del primo passo di un tipo (verifica = magazzino, preventivi = acquisti). */
function rda_ruoli_passo(array $F, string $tipo): array { foreach ($F as $p) if (($p['tipo'] ?? '') === $tipo) return (array)($p['ruoli'] ?? []); return []; }
/** Passi di autorizzazione che si applicano a un importo (soglie). */
function rda_passi_aut(array $F, float $tot): array
{
    return array_values(array_filter($F, fn($p) => ($p['tipo'] ?? '') === 'autorizzazione' && ($p['sogliaMin'] === null || $tot >= (float)$p['sogliaMin'] - 0.004) && ($p['sogliaMax'] === null || $tot <= (float)$p['sogliaMax'] + 0.004)));
}
function rda_ha_ruolo(array $u, array $ruoli): bool { return $u['ruolo'] === 'admin' || ($u['ruolo'] !== '' && in_array($u['ruolo'], $ruoli, true) && empty($u['sola_lettura'])); }
/** Utenti attivi con quei ruoli nella divisione (se hanno un gruppo, solo per le RdA del loro gruppo). */
function rda_utenti_ruoli(int $div, array $ruoli, $area): array
{
    if (!$ruoli) return [];
    $in = implode(',', array_fill(0, count($ruoli), '?'));
    $st = db()->prepare("SELECT u.id, u.nome, u.username, u.email FROM utenti_accessi x JOIN utenti u ON u.id = x.utente_id WHERE x.divisione_id = ? AND x.ruolo IN ($in) AND x.sola_lettura = 0 AND u.attivo = 1
        AND (x.area_id IS NULL OR ? IS NULL OR x.area_id = ?)");
    $st->execute(array_merge([$div], $ruoli, [$area, $area]));
    return $st->fetchAll();
}
/** Chi ha già lavorato sulla RdA: richiedente, chi ha fatto passaggi, chi ha scritto in chat. */
function rda_coinvolti(array $r): array
{
    $st = db()->prepare('SELECT utente_id FROM rda_eventi WHERE rda_id = ? AND utente_id IS NOT NULL UNION SELECT utente_id FROM rda_messaggi WHERE rda_id = ? AND utente_id IS NOT NULL');
    $st->execute([$r['id'], $r['id']]);
    return array_values(array_unique(array_merge([(int)$r['richiedente_id']], array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)))));
}
/** Chi deve agire adesso sulla RdA. */
function rda_utenti_correnti(array $r, array $F): array
{
    $div = (int)$r['divisione_id'];
    switch ($r['stato']) {
        case 'inserita': return rda_utenti_ruoli($div, rda_ruoli_passo($F, 'verifica'), $r['area_id']);
        case 'da_acquistare': case 'presa_in_carico': return rda_utenti_ruoli($div, rda_ruoli_passo($F, 'preventivi'), $r['area_id']);
        case 'in_autorizzazione': $P = rda_passi_aut($F, (float)$r['totale']); $p = $P[(int)$r['passo_aut']] ?? null; return $p ? rda_utenti_ruoli($div, $p['ruoli'], $r['area_id']) : [];
    }
    return [];
}
function rda_ultimo_invio(int $id): int
{
    $st = db()->prepare("SELECT COALESCE(MAX(id), 0) FROM rda_eventi WHERE rda_id = ? AND azione = 'invia_autorizzazione'"); $st->execute([$id]);
    return (int)$st->fetchColumn();
}
function rda_ha_approvato(array $r, int $uid, int $passo): bool
{
    $st = db()->prepare("SELECT 1 FROM rda_eventi WHERE rda_id = ? AND azione = 'approva' AND utente_id = ? AND passo = ? AND id > ?"); $st->execute([$r['id'], $uid, $passo, rda_ultimo_invio((int)$r['id'])]);
    return (bool)$st->fetch();
}
function rda_evento(array $r, array $u, string $azione, string $da, string $a, string $nota = '', ?int $passo = null): int
{
    db()->prepare('INSERT INTO rda_eventi (rda_id, ts, utente_id, utente, azione, da_stato, a_stato, nota, passo) VALUES (?, UTC_TIMESTAMP(), ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$r['id'], $u['id'], $u['nome'] ?: $u['username'], $azione, $da, $a, $nota, $passo]);
    return (int)db()->lastInsertId();
}
/** Notifica nel programma ed email (chi agisce non la riceve). $dest: id utente o righe utente. */
function rda_notifica(array $r, array $dest, string $testo, int $escludi = 0): void
{
    $ids = array_values(array_unique(array_filter(array_map(fn($x) => (int)(is_array($x) ? $x['id'] : $x), $dest), fn($i) => $i && $i !== $escludi)));
    if (!$ids) return;
    $ins = db()->prepare('INSERT INTO notifiche (utente_id, ts, azienda_id, divisione_id, rda_id, testo) VALUES (?, UTC_TIMESTAMP(), ?, ?, ?, ?)');
    foreach ($ids as $i) $ins->execute([$i, $r['azienda_id'], $r['divisione_id'], $r['id'], mb_substr($testo, 0, 500)]);
    $st = db()->prepare('SELECT email FROM utenti WHERE attivo = 1 AND email <> \'\' AND id IN (' . implode(',', $ids) . ')'); $st->execute();
    $em = array_filter($st->fetchAll(PDO::FETCH_COLUMN), fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL));
    if (!$em) return;
    $prima = strtok($testo, "\n");
    $corpo = $testo . "\n\nRichiesta d'acquisto " . rda_numero($r) . ': ' . $r['oggetto'] . "\nAzienda: " . nome_azienda($r['azienda_id']) . "\n\nApri la richiesta: " . url_app() . '#rda/' . $r['id']
        . "\n\n— " . nome_app() . ' (messaggio automatico)';
    try { invia_email(implode(',', $em), $prima, $corpo); } catch (Throwable $e) { registra('email_errore', 'RdA ' . rda_numero($r) . ': ' . mb_substr($e->getMessage(), 0, 200)); }
}
/** Condizione sulle RdA visibili: dell'utente o, se ha un gruppo, del suo gruppo. */
function rda_filtro(array $u): array
{
    if ($u['ruolo'] === 'admin' || $u['area_id'] === null) return ['1=1', []];
    return ['(r.area_id = ? OR r.area_id IS NULL OR r.richiedente_id = ?)', [(int)$u['area_id'], (int)$u['id']]];
}
function rda_visibile(array $u, int $id): array
{
    if (!puo($u, 'rda')) errore('Non hai accesso alle richieste d\'acquisto.', 403);
    $d = divisione_corrente();
    [$w, $p] = rda_filtro($u);
    $st = db()->prepare("SELECT r.* FROM v_rda r WHERE r.id = ? AND r.azienda_id = ? AND r.divisione_id = ? AND $w");
    $st->execute(array_merge([$id, AZ(), (int)($d['id'] ?? 0)], $p));
    $r = $st->fetch();
    if (!$r) errore('Richiesta d\'acquisto non trovata in questa azienda e divisione (o non visibile per il tuo gruppo).', 404);
    return $r;
}
function rda_vede_prezzi(array $u, array $F): bool
{
    if (puo($u, 'rda_prezzi')) return true;
    foreach ($F as $p) if (in_array($p['tipo'] ?? '', ['preventivi', 'autorizzazione'], true) && rda_ha_ruolo($u, (array)($p['ruoli'] ?? []))) return true;
    return false;
}
/** Azioni che l'utente può fare ora sulla RdA. */
function rda_azioni(array $u, array $r, array $F): array
{
    if (!puo($u, 'rda', 'M')) return [];
    $s = $r['stato']; $mio = (int)$r['richiedente_id'] === (int)$u['id']; $adm = $u['ruolo'] === 'admin';
    $rv = rda_ruoli_passo($F, 'verifica'); $rp = rda_ruoli_passo($F, 'preventivi');
    $A = ['messaggio'];
    if ($s === 'bozza' && ($mio || $adm)) array_push($A, 'salva', 'inserisci', 'annulla');
    if (in_array($s, ['inserita', 'disponibile', 'da_acquistare'], true) && ($mio || $adm)) $A[] = 'annulla';
    if ($s === 'inserita' && rda_ha_ruolo($u, $rv)) array_push($A, 'salva_magazzino', 'verifica', 'rimanda_richiedente');
    if ($r['data_pronto'] && !$r['ritirato_il'] && in_array($s, ['disponibile', 'da_acquistare', 'presa_in_carico', 'in_autorizzazione', 'autorizzata'], true) && ($mio || $adm || rda_ha_ruolo($u, $rv))) $A[] = 'conferma_ritiro';
    if ($s === 'da_acquistare' && rda_ha_ruolo($u, $rp)) $A[] = 'prendi_in_carico';
    if ($s === 'presa_in_carico' && rda_ha_ruolo($u, $rp)) array_push($A, 'salva_offerte', 'invia_autorizzazione');
    if ($s === 'in_autorizzazione') {
        $P = rda_passi_aut($F, (float)$r['totale']); $k = (int)$r['passo_aut']; $p = $P[$k] ?? null;
        if ($p && rda_ha_ruolo($u, (array)$p['ruoli']) && ($adm || !rda_ha_approvato($r, (int)$u['id'], $k))) array_push($A, 'approva', 'rimanda_acquisti', 'rifiuta');
    }
    return $A;
}
/** Etichette dei cantieri (Facility o stradali) delle RdA. */
function rda_cantieri_label(array $R): array
{
    $ids = array_values(array_unique(array_filter(array_map(fn($r) => (int)($r['cantiere_id'] ?? 0), $R))));
    if (!$ids) return [];
    $d = divisione_corrente(); $in = implode(',', $ids); $out = [];
    if (($d['codice'] ?? '') === 'strade') foreach (db()->query("SELECT id, codice, descrizione FROM v_cantieri_strade WHERE id IN ($in)") as $k) $out[(int)$k['id']] = $k['codice'] . ' · ' . $k['descrizione'];
    else foreach (db()->query("SELECT id, nome, codice_project FROM v_cantieri_facility WHERE id IN ($in)") as $k) $out[(int)$k['id']] = $k['nome'] . ($k['codice_project'] ? ' (' . $k['codice_project'] . ')' : '');
    return $out;
}
/** v212: testata (md_teste) della RdA, dove stanno le sue righe. */
function rda_testa(int $id): int { $t = (int)db()->query('SELECT testa_id FROM rda WHERE id = ' . $id)->fetchColumn(); if (!$t) errore('RdA non trovata.', 404); return $t; }
/** Totale della RdA con le offerte scelte (quantità da acquistare × prezzo). */
function rda_totale(int $id, bool $controlla = false): float
{
    $st = db()->prepare('SELECT r.id, r.descrizione, r.quantita - COALESCE(r.qta_disp, 0) q, o.prezzo FROM md_righe r LEFT JOIN rda_offerte o ON o.riga_id = r.id AND o.scelta = 1 WHERE r.testa_id = ?'); $st->execute([rda_testa($id)]);
    $t = 0.0;
    foreach ($st as $x) { if ((float)$x['q'] <= 0) continue;
        if ($x['prezzo'] === null) { if ($controlla) errore("Scegli l'offerta per \"{$x['descrizione']}\"."); continue; }
        $t += round((float)$x['q'] * (float)$x['prezzo'], 2); }
    return round($t, 2);
}
/** Offerte dei fornitori (confronto): fornitori interpellati, prezzi per riga, scelta per riga. */
function rda_offerte_salva(array $r, array $in): void
{
    $pdo = db();
    $F = [];
    foreach ((array)($in['fornitori'] ?? []) as $i => $f) { $fid = (int)($f['fornitoreId'] ?? 0); if (!$fid) continue; della_azienda('fornitori', $fid, 'Fornitore');
        $F[$fid] = [data_iso($f['consegna'] ?? '', 'data di consegna'), testo($f['note'] ?? '', 255, false, 'Note del fornitore'), $i]; }
    $st = $pdo->prepare('SELECT id FROM md_righe WHERE testa_id = ?'); $st->execute([$r['testa_id']]); $righe = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    $pdo->prepare('DELETE o FROM rda_offerte o JOIN md_righe x ON x.id = o.riga_id WHERE x.testa_id = ?')->execute([$r['testa_id']]);
    $pdo->prepare('DELETE FROM rda_fornitori WHERE rda_id = ?')->execute([$r['id']]);
    $ins = $pdo->prepare('INSERT INTO rda_fornitori (rda_id, fornitore_id, consegna, note, ordine) VALUES (?, ?, ?, ?, ?)');
    foreach ($F as $fid => [$c, $n, $o]) $ins->execute([$r['id'], $fid, $c, $n, $o]);
    $scelte = (array)($in['scelte'] ?? []);
    $ins = $pdo->prepare('INSERT INTO rda_offerte (riga_id, fornitore_id, prezzo, scelta) VALUES (?, ?, ?, ?)');
    foreach ((array)($in['offerte'] ?? []) as $o) {
        $rid = (int)($o['rigaId'] ?? 0); $fid = (int)($o['fornitoreId'] ?? 0); $p = $o['prezzo'] ?? '';
        if (!in_array($rid, $righe, true) || !isset($F[$fid]) || $p === '' || $p === null) continue;
        $ins->execute([$rid, $fid, numero_o_null($p, 'Prezzo', 99999999), (int)($scelte[$rid] ?? 0) === $fid ? 1 : 0]);
    }
    $pdo->prepare('UPDATE rda SET totale = ? WHERE id = ?')->execute([rda_totale((int)$r['id']), $r['id']]);
}
function rda_dettaglio(array $u, array $r): array
{
    $F = rda_flusso((int)$r['divisione_id']); $prezzi = rda_vede_prezzi($u, $F);
    $st = db()->prepare('SELECT x.*, x.quantita qta, a.codice acod, t.codice = \'DPI\' dpi FROM md_righe x LEFT JOIN articoli a ON a.id = x.articolo_id LEFT JOIN articoli_tipi t ON t.id = a.tipo_id WHERE x.testa_id = ? ORDER BY x.ordine, x.id'); $st->execute([$r['testa_id']]);
    $righe = $st->fetchAll();
    $off = []; $codF = [];
    if ($prezzi && $righe) {
        $ids = implode(',', array_map(fn($x) => (int)$x['id'], $righe));
        foreach (db()->query("SELECT * FROM rda_offerte WHERE riga_id IN ($ids)") as $o) $off[(int)$o['riga_id']][] = ['fornitoreId' => (int)$o['fornitore_id'], 'prezzo' => (float)$o['prezzo'], 'scelta' => (int)$o['scelta']];
        $aids = array_filter(array_map(fn($x) => (int)$x['articolo_id'], $righe));
        if ($aids) foreach (db()->query('SELECT * FROM articoli_fornitori WHERE articolo_id IN (' . implode(',', $aids) . ')') as $x) {
            $lp = listino_fornitore_prezzo((int)$x['articolo_id'], (int)$x['fornitore_id']);   // prezzo del listino del fornitore in vigore oggi
            $codF[(int)$x['articolo_id']][(int)$x['fornitore_id']] = ['codice' => $x['codice'], 'prezzo' => $lp['prezzo'] ?? null, 'listino' => $lp['listino'] ?? ''];
        }
    }
    $forn = [];
    if ($prezzi) { $st = db()->prepare('SELECT x.*, f.ragione_sociale FROM rda_fornitori x JOIN fornitori f ON f.id = x.fornitore_id WHERE x.rda_id = ? ORDER BY x.ordine'); $st->execute([$r['id']]);
        $forn = array_map(fn($f) => ['fornitoreId' => (int)$f['fornitore_id'], 'nome' => $f['ragione_sociale'], 'consegna' => $f['consegna'] ?? '', 'note' => $f['note']], $st->fetchAll()); }
    $st = db()->prepare('SELECT ts, utente, azione, da_stato, a_stato, nota, passo FROM rda_eventi WHERE rda_id = ? ORDER BY id'); $st->execute([$r['id']]);
    $ev = array_map(fn($e) => ['ts' => $e['ts'], 'utente' => $e['utente'], 'azione' => $e['azione'], 'da' => $e['da_stato'], 'a' => $e['a_stato'], 'nota' => $e['nota'] ?? '', 'passo' => $e['passo'] === null ? null : (int)$e['passo']], $st->fetchAll());
    $st = db()->prepare('SELECT id, ts, utente_id, utente, testo FROM rda_messaggi WHERE rda_id = ? ORDER BY id'); $st->execute([$r['id']]);
    $msg = array_map(fn($m) => ['id' => (int)$m['id'], 'ts' => $m['ts'], 'utenteId' => (int)$m['utente_id'], 'utente' => $m['utente'], 'testo' => $m['testo']], $st->fetchAll());
    $st = db()->prepare("SELECT a.id, a.nome, a.mime, a.dimensione, a.caricato, a.caricato_da, a.gruppo FROM allegati a WHERE a.tipo = 'rda' AND a.ref_id = ? ORDER BY a.id"); $st->execute([$r['id']]);
    $all = array_map(fn($a) => allegato_json($a) + ['fase' => $a['gruppo']], $st->fetchAll());
    $st = db()->prepare('SELECT nome, username FROM utenti WHERE id = ?'); $st->execute([$r['richiedente_id']]); $ri = $st->fetch() ?: [];
    $fp = '';
    if ($r['fornitore_prop_id']) { $st = db()->prepare('SELECT ragione_sociale FROM fornitori WHERE id = ?'); $st->execute([$r['fornitore_prop_id']]); $fp = (string)$st->fetchColumn(); }
    $aut = null;
    if (in_array($r['stato'], ['in_autorizzazione'], true)) {
        $P = rda_passi_aut($F, (float)$r['totale']); $k = (int)$r['passo_aut']; $p = $P[$k] ?? null;
        if ($p) { $RN = ruoli_div((int)$r['divisione_id']); $inv = rda_ultimo_invio((int)$r['id']);
            $st = db()->prepare("SELECT utente FROM rda_eventi WHERE rda_id = ? AND azione = 'approva' AND passo = ? AND id > ?"); $st->execute([$r['id'], $k, $inv]);
            $aut = ['passo' => $k + 1, 'passi' => count($P), 'nome' => $p['nome'] ?? '', 'ruoli' => array_map(fn($c) => $RN[$c] ?? $c, (array)$p['ruoli']), 'approvatori' => $p['approvatori'] ?? 'uno',
                'approvatoDa' => $st->fetchAll(PDO::FETCH_COLUMN), 'daApprovare' => array_values(array_map(fn($x) => $x['nome'] ?: $x['username'], array_filter(rda_utenti_ruoli((int)$r['divisione_id'], (array)$p['ruoli'], $r['area_id']), fn($x) => !rda_ha_approvato($r, (int)$x['id'], $k))))]; }
    }
    $cl = rda_cantieri_label([$r]);
    $GC = []; $docs = []; $strade = (divisione_corrente()['codice'] ?? '') === 'strade';
    if ($strade) { $cen = (int)db()->query('SELECT id FROM str_magazzini WHERE azienda_id = ' . (int)$r['azienda_id'] . ' AND centrale = 1 ORDER BY id LIMIT 1')->fetchColumn();
        if ($cen) { $GC = mag_giacenze((int)$r['azienda_id'], 'magazzino', $cen); foreach (md_riservate((int)$r['azienda_id'], $cen) as $a3 => $K3) foreach ($K3 as $k3 => $q3) if ($k3 !== (int)($r['cantiere_id'] ?? 0)) $GC[$a3] = round(($GC[$a3] ?? 0) - $q3, 3); }   // libera: meno la merce riservata ad altri cantieri
    }
    foreach (db()->query("SELECT h.id, t.codice, t.nome, h.anno, h.numero, h.stato FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id WHERE h.rda_id = " . (int)$r['id'] . " AND h.stato <> 'annullato' ORDER BY h.id") as $h)
        $docs[] = ['id' => (int)$h['id'], 'numero' => $h['codice'] . ' ' . $h['anno'] . '/' . $h['numero'], 'tipo' => $h['nome'], 'stato' => MD_STATI[$h['stato']] ?? $h['stato']];   // v217: anche nel Facility
    return ['id' => (int)$r['id'], 'numero' => rda_numero($r), 'documenti' => $docs, 'strade' => $strade ? 1 : 0, 'oggetto' => $r['oggetto'], 'descrizione' => $r['descrizione'] ?? '', 'dataEsecuzione' => $r['data_esecuzione'] ?? '',
        'cantiereId' => (int)($r['cantiere_id'] ?? 0), 'cantiere' => $cl[(int)$r['cantiere_id']] ?? '', 'fornitorePropId' => (int)($r['fornitore_prop_id'] ?? 0), 'fornitoreProp' => $fp ?: $r['fornitore_prop'],
        'richiedenteId' => (int)$r['richiedente_id'], 'richiedente' => ($ri['nome'] ?? '') ?: ($ri['username'] ?? ''), 'stato' => $r['stato'], 'parziale' => (int)$r['parziale'],
        'dataPronto' => $r['data_pronto'] ?? '', 'ritiratoIl' => $r['ritirato_il'] ?? '', 'noteMagazzino' => $r['note_magazzino'] ?? '', 'creato' => $r['creato'], 'aggiornato' => $r['aggiornato'],
        'righe' => array_map(fn($x) => ['id' => (int)$x['id'], 'articoloId' => (int)($x['articolo_id'] ?? 0), 'articolo' => $x['acod'] ?? '', 'dpi' => (int)($x['dpi'] ?? 0), 'descrizione' => $x['descrizione'], 'um' => $x['um'],
            'qta' => (float)$x['qta'], 'qtaDisp' => $x['qta_disp'] === null ? null : (float)$x['qta_disp'], 'note' => $x['note'], 'evasa' => (float)($x['qta_evasa'] ?? 0),
            'giacenzaCentrale' => $strade && $x['articolo_id'] ? ($GC[(int)$x['articolo_id']] ?? 0) : null]
            + ($prezzi ? ['offerte' => $off[(int)$x['id']] ?? [], 'codiciFornitore' => (object)($codF[(int)$x['articolo_id']] ?? [])] : []), $righe),
        'fornitori' => $forn, 'eventi' => $ev, 'messaggi' => $msg, 'allegati' => $all, 'azioni' => rda_azioni($u, $r, $F), 'prezzi' => $prezzi, 'autorizzazione' => $aut]
        + ($prezzi ? ['totale' => $r['totale'] === null ? null : (float)$r['totale']] : []);
}

/* ---------- aree (gruppi di visibilità) per azienda e divisione ---------- */
function aree_divisione(int $div): array
{
    $st = db()->prepare('SELECT id, nome, attivo FROM aree WHERE divisione_id = ? ORDER BY nome'); $st->execute([$div]);
    return array_map(fn($r) => ['id' => (int)$r['id'], 'nome' => $r['nome'] . ((int)$r['attivo'] ? '' : ' (non attiva)'), 'attivo' => (int)$r['attivo']], $st->fetchAll());
}
/** Area valida per la divisione (0/vuoto = nessuna). */
function area_della_divisione($v, int $div): ?int
{
    $id = (int)$v;
    if ($id <= 0) return null;
    $st = db()->prepare('SELECT id FROM aree WHERE id = ? AND divisione_id = ?'); $st->execute([$id, $div]);
    if (!$st->fetch()) errore('Area non valida per questa azienda e divisione.');
    return $id;
}
/** Area per nome nella divisione (importazioni): se manca la crea. */
function area_per_nome(string $nome, int $div): ?int
{
    if ($nome === '' || !$div) return null;
    $st = db()->prepare('SELECT id FROM aree WHERE divisione_id = ? AND LOWER(nome) = LOWER(?)'); $st->execute([$div, $nome]);
    if ($id = (int)$st->fetchColumn()) return $id;
    db()->prepare('INSERT INTO aree (nome, divisione_id) VALUES (?, ?)')->execute([$nome, $div]);
    return (int)db()->lastInsertId();
}

/* ---------- report contratti in PDF ---------- */
function rep_maxd(array $a): ?string { $a = array_filter($a); return $a ? max($a) : null; }
function rep_mind(array $a): ?string { $a = array_filter($a); return $a ? min($a) : null; }
function rep_ore(?float $v): string { return $v ? rtrim(rtrim(number_format($v, 2, ',', '.'), '0'), ',') : ''; }
function rep_data(?string $d): string { return $d ? date('d/m/Y', strtotime($d)) : ''; }
function rep_periodo(?string $i, ?string $f): string { return $i || $f ? ($i ? 'dal ' . rep_data($i) : "dall'inizio") . ($f ? ' al ' . rep_data($f) : ' · senza scadenza') : 'sempre valido'; }
/** Righe della griglia settimanale (28 giorni): una sola riga se le 4 settimane sono uguali. */
function rep_settimane(array $o, string $et = 'Ogni settimana'): array
{
    $o = array_map('floatval', array_pad($o, 28, 0)); $W = array_chunk($o, 7);
    $uguali = $W[1] == $W[0] && $W[2] == $W[0] && $W[3] == $W[0];
    $R = [];
    foreach ($uguali ? [$W[0]] : $W as $i => $w) $R[] = array_merge([$uguali ? $et : 'Settimana ' . ($i + 1)], array_map('rep_ore', $w), [(rep_ore(array_sum($w)) ?: '0') . ' h']);
    return $R;
}
/** Dati economici nei report dei contratti: serve il permesso sugli importi dei canoni e il gestore non li vede mai. */
function vede_economici_report(array $u): bool { return puo($u, 'canoni_importi') && ($u['ruolo'] ?? '') !== 'gestore'; }
function report_contratti_pdf(array $u, array $ids, bool $conCanone = false): string
{
    require_once __DIR__ . '/lib/pdf.php';
    $imp = vede_economici_report($u);
    if ($conCanone && !$imp) errore('Non puoi vedere i dati economici dei canoni: stampa il report senza canone.', 403);
    $eur = fn($v) => '€ ' . number_format((float)$v, 2, ',', '.');
    $freq = []; foreach (db()->query('SELECT id, nome FROM frequenze_fatturazione') as $f) $freq[(int)$f['id']] = $f['nome'];
    $P = new PdfSemplice();
    $P->piede = nome_azienda(AZ()) . ' · report contratti del ' . date('d/m/Y');
    $logo = __DIR__ . '/assets/logo_documenti.jpg';
    $GG = ['Lun', 'Mar', 'Mer', 'Gio', 'Ven', 'Sab', 'Dom'];
    $BLU = [24, 52, 70]; $GRIGIO = [96, 110, 120];
    [$w, $par] = filtro_area($u, 'kt');
    $oggi = date('Y-m-d');
    foreach ($ids as $cid) {
        $st = db()->prepare('SELECT c.*, k.ragione_sociale FROM v_contratti c JOIN clienti k ON k.id = c.cliente_id WHERE c.id = ? AND c.azienda_id = ?'); $st->execute([$cid, AZ()]);
        $c = $st->fetch(); if (!$c) continue;
        $P->nuovaPagina();
        // intestazione
        $hl = is_file($logo) ? $P->jpeg($logo, $P->m, $P->y, 120) : 0;
        $P->testo(300, $P->y + 2, $conCanone ? 'REPORT CONTRATTO · ORE E CANONE' : 'REPORT CONTRATTO · ORE', 9, true, $GRIGIO, 'R', 261.28);
        $P->testo(300, $P->y + 14, nome_azienda(AZ()), 9, false, $GRIGIO, 'R', 261.28);
        $P->testo(300, $P->y + 26, 'stampato il ' . date('d/m/Y'), 8, false, $GRIGIO, 'R', 261.28);
        $P->y += max($hl, 36) + 10;
        $P->rett($P->m, $P->y, PdfSemplice::W - 2 * $P->m, 64, [240, 244, 247]);
        $P->testo($P->m + 12, $P->y + 9, 'Contratto ' . $c['numero'] . '/' . $c['anno'] . ' · ' . $c['ragione_sociale'], 15, true, $BLU);
        $P->testo($P->m + 12, $P->y + 30, mb_strimwidth((string)$c['oggetto'], 0, 120, '…'), 9.5);
        $stati = STATI_CONTRATTO;
        $P->testo($P->m + 12, $P->y + 46, 'Durata: ' . rep_periodo($c['decorrenza'], $c['scadenza']) . '   ·   Stato: ' . ($stati[$c['stato']] ?? $c['stato']), 9, false, $GRIGIO);   // dati economici solo nella versione con canone
        $P->y += 76;
        if ($conCanone) {
            $cf = ''; if ($c['cliente_fatt_id']) { $q = db()->prepare('SELECT ragione_sociale FROM clienti WHERE id = ?'); $q->execute([$c['cliente_fatt_id']]); $cf = (string)$q->fetchColumn(); }
            $v = array_filter(['Valore annuo' => $c['valore_annuo'] !== null ? $eur($c['valore_annuo']) : '', 'Valore complessivo' => $c['valore_totale'] !== null ? $eur($c['valore_totale']) : '',
                'Cliente di fatturazione' => $cf, 'Maggiorazione rate non piene' => $c['magg_parziale'] !== null ? fmt_ore((float)$c['magg_parziale']) . '%' : '']);
            if ($v) { $P->paragrafo(implode('   ·   ', array_map(fn($k, $x) => "$k: $x", array_keys($v), $v)), 9, false, $BLU); $P->y += 4; }
        }
        $st = db()->prepare("SELECT cn.*, kt.nome AS cant, kt.inizio AS kini, kt.fine AS kfin, d.nome AS dest, d.indirizzo, d.citta FROM canoni cn JOIN v_cantieri_facility kt ON kt.id = cn.cantiere_id
            LEFT JOIN destinazioni d ON d.id = kt.destinazione_id WHERE cn.contratto_id = ? AND $w ORDER BY kt.nome, cn.inizio, cn.id");
        $st->execute(array_merge([$cid], $par));
        $C = $st->fetchAll();
        $attivi = array_filter($C, fn($x) => !$x['fine'] || $x['fine'] >= $oggi);
        if ($attivi) $C = array_values($attivi);
        if (!$C) { $P->paragrafo('Nessun cantiere, budget ore o assunzione collegati a questo contratto.', 9.5, false, $GRIGIO); continue; }
        $cantCorr = null;
        foreach ($C as $cn) {
            if ($cn['cantiere_id'] !== $cantCorr) {
                $cantCorr = $cn['cantiere_id'];
                $P->spazio(60);
                $P->rett($P->m, $P->y, PdfSemplice::W - 2 * $P->m, 20, $BLU);
                $P->testo($P->m + 8, $P->y + 5, 'Cantiere: ' . $cn['cant'], 10.5, true, [255, 255, 255]);
                $P->y += 22;
                $luogo = trim(implode(' · ', array_filter([$cn['dest'], trim(($cn['indirizzo'] ?? '') . ' ' . ($cn['citta'] ?? ''))])));
                if ($luogo !== '') { $P->testo($P->m + 2, $P->y, $luogo, 8.5, false, $GRIGIO); $P->y += 13; }
            }
            $P->spazio(40);
            $P->testo($P->m, $P->y + 2, 'Periodo di servizio' . ($cn['descrizione'] ? ': ' . $cn['descrizione'] : '') . '  ·  ' . rep_periodo($cn['inizio'], $cn['fine']), 9.5, true, $BLU);
            $P->y += 16;
            $sb = db()->prepare('SELECT * FROM budget_ore WHERE canone_id = ? ORDER BY id'); $sb->execute([$cn['id']]);
            $B = $sb->fetchAll();
            if ($conCanone) {
                $oreM = 0.0; foreach ($B as $b) $oreM += array_sum(json_decode($b['ore'], true) ?: []) * ORE_MESE_DA_28;
                $resa = $cn['importo'] !== null && $oreM > 0 ? '  ·  ore budget medie/mese ' . rep_ore(round($oreM, 2)) . ' h  ·  resa oraria ' . $eur((float)$cn['importo'] / $oreM) . '/h' : '';
                $P->testo($P->m, $P->y, 'Canone mensile: ' . ($cn['importo'] !== null ? $eur($cn['importo']) : 'non indicato') . $resa . ($cn['frequenza_id'] && isset($freq[(int)$cn['frequenza_id']]) ? '  ·  fatturazione ' . mb_strtolower($freq[(int)$cn['frequenza_id']]) . ' ' . $cn['fatturazione'] : ''), 9, true);
                $P->y += 14;
            }
            if (!$B) { $P->paragrafo('Nessun budget ore.', 8.5, false, $GRIGIO); continue; }
            foreach ($B as $j => $b) {
                $ini = rep_maxd([$cn['kini'], $cn['inizio'], $b['inizio']]); $fin = rep_mind([$cn['kfin'], $cn['fine'], $b['fine']]);
                $ore = json_decode($b['ore'], true) ?: [];
                $P->spazio(70);
                $P->testo($P->m, $P->y, 'Budget ore' . ($b['descrizione'] ? ' · ' . $b['descrizione'] : (count($B) > 1 ? ' ' . ($j + 1) : '')) . '  ·  ' . rep_periodo($ini, $fin)
                    . '  ·  ' . (rep_ore(array_sum($ore)) ?: '0') . ' h ogni 28 giorni', 9, true);
                $P->y += 13;
                $P->tabella(array_merge([['Budget', 113, 'L']], array_map(fn($g) => [$g, 46, 'C'], $GG), [['Totale', 92, 'R']]), rep_settimane($ore));
                // assunzioni: del budget e sommate da altri budget
                $sa = db()->prepare("SELECT a.*, 0 AS somm FROM v_assunzioni a WHERE a.budget_id = ? UNION ALL SELECT a.*, 1 AS somm FROM v_assunzioni a JOIN assunzioni_sommati s ON s.assunzione_id = a.id WHERE s.budget_id = ? ORDER BY somm, dipendente");
                $sa->execute([$b['id'], $b['id']]);
                $A = array_values(array_filter($sa->fetchAll(), fn($a) => !$a['fine'] || $a['fine'] >= $oggi));
                $nomeB = function (int $bid): string { $q = db()->prepare('SELECT id, descrizione, canone_id FROM budget_ore WHERE id = ?'); $q->execute([$bid]); $x = $q->fetch(); if (!$x) return 'altro budget';
                    if ($x['descrizione'] !== '') return $x['descrizione']; $q = db()->prepare('SELECT id FROM budget_ore WHERE canone_id = ? ORDER BY id'); $q->execute([$x['canone_id']]); $L = $q->fetchAll(PDO::FETCH_COLUMN);
                    return count($L) > 1 ? 'Budget ' . (array_search($x['id'], $L) + 1) : 'budget ore'; };
                $sm = db()->prepare('SELECT budget_id FROM assunzioni_sommati WHERE assunzione_id = ?');
                if ($A) {
                    $R = []; $totA = 0;
                    foreach ($A as $a) {
                        $oa = json_decode($a['ore'], true) ?: []; $totA += $a['somm'] ? 0 : array_sum($oa);
                        $note = '';
                        if ($a['somm']) $note = ' (dal budget ' . ($a['budget_id'] ? $nomeB((int)$a['budget_id']) : '') . ', sommato qui)';
                        else { $sm->execute([$a['id']]); $L = array_map(fn($x) => $nomeB((int)$x), $sm->fetchAll(PDO::FETCH_COLUMN)); if ($L) $note = ' (sommato anche a ' . implode(', ', $L) . ')'; }
                        foreach (rep_settimane($oa, '') as $k => $r) {
                            $r[0] = $k === 0 ? $a['dipendente'] . $note . ($r[0] !== '' ? ' · ' . $r[0] : '') : $r[0];
                            array_splice($r, 1, 0, [$k === 0 ? rep_periodo(rep_maxd([$ini, $a['inizio']]), rep_mind([$fin, $a['fine']])) : '']);
                            $R[] = $k === 0 ? $r + ['_b0' => 1] : $r;
                        }
                    }
                    $diff = array_sum($ore) - $totA;
                    $R[] = ['_tipo' => 'tot', '_span' => 1, 'celle' => ['Copertura su 28 giorni:   budget ' . (rep_ore(array_sum($ore)) ?: '0') . ' h   ·   assunzioni ' . (rep_ore($totA) ?: '0') . ' h   ·   differenza '
                        . ($diff < -0.004 ? '−' : '') . (rep_ore(abs($diff)) ?: '0') . ' h' . ($diff < -0.004 ? ' (assunzioni oltre il budget)' : '')]];
                    $P->tabella(array_merge([['Dipendente', 113, 'L'], ['Periodo', 80, 'L']], array_map(fn($g) => [$g, 37, 'C'], $GG), [['Sett.', 75, 'R']]), $R, 8);
                    $P->y += 4;
                } else { $P->paragrafo('Nessuna assunzione su questo budget.', 8.5, false, $GRIGIO); $P->y += 4; }
            }
        }
    }
    if (!$P->pagine()) { $P->nuovaPagina(); $P->paragrafo('Nessun contratto da mostrare.', 11); }
    return $P->output();
}

/** Categorie della gestione documentale della divisione (Facility: quelle storiche comuni; altre divisioni: le proprie, create al primo uso). */
function categoria_json(array $c): array
{
    return ['id' => (int)$c['id'], 'nome' => $c['nome'], 'padreId' => (int)($c['padre_id'] ?? 0), 'attivo' => (int)$c['attivo'], 'ambito' => $c['ambito'] ?? 'archivio',
        'inFatturazione' => (int)($c['in_fatturazione'] ?? 0), 'campiContratto' => (int)($c['campi_contratto'] ?? 0), 'inApp' => (int)($c['in_app'] ?? 0)];
}
function doc_categorie_div(): array
{
    $d = divisione_corrente();
    $app = colonna_esiste('doc_categorie', 'in_app') ? ', in_app' : '';
    if (($d['codice'] ?? '') === 'facility' || !$d) return db()->query("SELECT id, nome, padre_id, ordine, attivo, ambito, in_fatturazione, campi_contratto$app FROM doc_categorie WHERE divisione_id IS NULL ORDER BY padre_id IS NOT NULL, ordine, nome")->fetchAll();
    $st = db()->prepare('SELECT COUNT(*) FROM doc_categorie WHERE divisione_id = ?'); $st->execute([$d['id']]);
    if (!(int)$st->fetchColumn()) {
        $o = 0; $ins = db()->prepare('INSERT INTO doc_categorie (nome, padre_id, ordine, divisione_id) VALUES (?, ?, ?, ?)');
        foreach (DOC_CATEGORIE_STRADE as $nome => $figli) { $ins->execute([$nome, null, ++$o, $d['id']]); $pid = (int)db()->lastInsertId(); foreach ($figli as $j => $f) $ins->execute([$f, $pid, $j + 1, $d['id']]); }
    }
    $st = db()->prepare("SELECT id, nome, padre_id, ordine, attivo, ambito, in_fatturazione, campi_contratto$app FROM doc_categorie WHERE divisione_id = ? ORDER BY padre_id IS NOT NULL, ordine, nome"); $st->execute([$d['id']]);
    return $st->fetchAll();
}
/** Gestione documentale della divisione Strade e autostrade. */
function documenti_elenco_strade(array $u): array
{
    $az = AZ(); $dv = divisione_corrente();
    $q = function (string $sql, array $p = []) { $st = db()->prepare($sql); $st->execute($p); return $st->fetchAll(); };
    $O = array_fill_keys(DOC_OGGETTI_STRADE, []); $info = array_fill_keys(DOC_OGGETTI_STRADE, []);
    $puo = ['ana' => puo($u, 'str_anagrafiche'), 'contr' => puo($u, 'str_contratti'), 'cant' => puo($u, 'str_cantieri'), 'rda' => puo($u, 'rda')];
    foreach ($q("SELECT c.id, c.ragione_sociale FROM clienti c WHERE c.azienda_id = ? AND " . cli_div_sql('c', 'strade') . " ORDER BY c.ragione_sociale", [$az]) as $r) $O['cliente'][(int)$r['id']] = $r['ragione_sociale'];
    [$w, $p] = solo_area($u, 'k');
    foreach ($q("SELECT k.id, k.codice, k.descrizione, k.committente_id, k.aq_id, k.att_id, k.odl_id FROM v_cantieri_strade k WHERE k.azienda_id = ? AND $w ORDER BY k.codice", array_merge([$az], $p)) as $r) {
        $O['str_cantiere'][(int)$r['id']] = $r['codice'] . ' · ' . mb_substr((string)$r['descrizione'], 0, 60);
        $info['str_cantiere'][(int)$r['id']] = ['cliente' => (int)$r['committente_id'], 'str_aq' => (int)($r['aq_id'] ?? 0), 'str_att' => (int)($r['att_id'] ?? 0), 'str_odl' => (int)($r['odl_id'] ?? 0)];
    }
    $sig = ['aq' => 'AQ', 'att' => 'ATT', 'odl' => 'ODL'];
    foreach (STR_TABELLE as $tp => $tab) foreach ($q("SELECT id, codice, descrizione, committente_id FROM $tab WHERE azienda_id = ? ORDER BY codice", [$az]) as $r) {
        $O["str_$tp"][(int)$r['id']] = $sig[$tp] . ' ' . $r['codice'] . ' · ' . mb_substr((string)$r['descrizione'], 0, 50);
        $info["str_$tp"][(int)$r['id']] = ['cliente' => (int)$r['committente_id']];
    }
    foreach ($q('SELECT id, ragione_sociale FROM fornitori f WHERE azienda_id = ? AND ' . in_div('fornitori', 'f') . ' ORDER BY ragione_sociale', [$az]) as $r) $O['fornitore'][(int)$r['id']] = $r['ragione_sociale'];
    foreach ($q('SELECT id, codice, descrizione FROM articoli a WHERE azienda_id = ? AND ' . in_div('articoli', 'a') . ' ORDER BY codice', [$az]) as $r) $O['articolo'][(int)$r['id']] = $r['codice'] . ' · ' . mb_substr((string)$r['descrizione'], 0, 50);
    if ($puo['rda']) { [$wr, $pr] = rda_filtro($u);
        foreach ($q("SELECT r.id, r.anno, r.numero, r.oggetto, r.cantiere_id, r.fornitore_prop_id FROM v_rda r WHERE r.azienda_id = ? AND r.divisione_id = ? AND $wr ORDER BY r.anno DESC, r.numero DESC", array_merge([$az, $dv['id']], $pr)) as $r) {
            $O['rda'][(int)$r['id']] = sprintf('RdA %d/%03d', $r['anno'], $r['numero']) . ' · ' . mb_substr((string)$r['oggetto'], 0, 50);
            $info['rda'][(int)$r['id']] = ['str_cantiere' => (int)($r['cantiere_id'] ?? 0), 'fornitore' => (int)($r['fornitore_prop_id'] ?? 0)];
        } }
    // personale: dipendenti visibili e documenti (i tipi sensibili solo con il permesso)
    $puo['pers'] = puo($u, 'str_personale'); $sens = puo($u, 'str_dip_sensibili'); $dipDoc = []; $catTipo = [];
    if ($puo['pers']) {
        [$wd, $pd] = str_dip_filtro($u);
        foreach ($q("SELECT d.id, d.cognome, d.nome, d.codice_project FROM v_dipendenti_strade d WHERE d.azienda_id = ? AND $wd ORDER BY d.cognome, d.nome", array_merge([$az], $pd)) as $r) $O['str_dipendente'][(int)$r['id']] = trim($r['cognome'] . ' ' . $r['nome']) . ($r['codice_project'] ? ' (' . $r['codice_project'] . ')' : '');
        $catTipo = personale_categorie_doc((int)$dv['id'], $az);
        foreach ($q("SELECT x.id, x.dipendente_id, x.tipo_id, x.data, x.scadenza, t.nome, t.sensibile FROM v_str_dip_doc x JOIN str_doc_tipi t ON t.id = x.tipo_id WHERE t.azienda_id = ?", [$az]) as $r) $dipDoc[(int)$r['id']] = $r;
    }
    // mezzi: documenti dei mezzi e delle attrezzature (categoria dal tipo di documento)
    $mzDoc = [];
    if (puo($u, 'str_mezzi_doc')) foreach ($q("SELECT x.id, x.data, x.scadenza, t.nome, t.categoria_id, COALESCE(m.codice, a.codice) cod, COALESCE(m.targa, a.matricola) tg FROM v_mz_doc x JOIN mezzi_doc_tipi t ON t.id = x.tipo_id
        LEFT JOIN mezzi m ON m.id = x.mezzo_id LEFT JOIN attrezzature a ON a.id = x.attrezzatura_id WHERE x.azienda_id = ?", [$az]) as $r) $mzDoc[(int)$r['id']] = $r;
    $cats = doc_categorie_div();
    $cat = []; $perNome = [];
    foreach ($cats as $c) { $cat[(int)$c['id']] = $c; if (($c['ambito'] ?? 'archivio') === 'archivio') $perNome[mb_strtolower($c['nome'])] = (int)$c['id']; }
    $catDi = fn(string $n) => $perNome[mb_strtolower($n)] ?? ($perNome['altro'] ?? null);
    $links = [];
    foreach ($q('SELECT allegato_id, oggetto, ref_id FROM allegati_link') as $l) $links[(int)$l['allegato_id']][$l['oggetto']][] = (int)$l['ref_id'];
    $conArea = $u['ruolo'] !== 'admin' && $u['area_id'] !== null;
    $inApp = function (?int $id) use ($cat): int { for ($i = 0; $id && $i < 3; $i++) { if ((int)($cat[$id]['in_app'] ?? 0)) return 1; $id = (int)($cat[$id]['padre_id'] ?? 0); } return 0; };   // vale anche per i figli
    $letture = tabella_esiste('app_letture') ? array_map('intval', array_column($q('SELECT allegato_id, COUNT(*) n FROM app_letture GROUP BY allegato_id'), 'n', 'allegato_id')) : [];
    $docs = [];
    foreach ($q("SELECT * FROM allegati WHERE azienda_id = ? AND ((tipo = 'documento' AND divisione_id = ?) OR tipo IN ('str_cantiere', 'str_aq', 'str_att', 'str_odl', 'str_fornitore', 'rda', 'art_tecnica', 'art_sicurezza', 'str_dipdoc', 'str_ccnl', 'str_mezzodoc', 'mz_modello')) ORDER BY id DESC", [$az, $dv['id']]) as $a) {
        $t = $a['tipo']; $ref = (int)$a['ref_id']; $R = []; $apri = null; $catDef = 'Altro'; $catFissa = null; $dd = null;
        if ($t === 'documento') $origine = 'Gestione documentale';
        elseif ($t === 'str_dipdoc') { $dd = $dipDoc[$ref] ?? null; if (!$dd || ((int)$dd['sensibile'] && !$sens) || !isset($O['str_dipendente'][(int)$dd['dipendente_id']])) continue;
            $R['str_dipendente'][] = (int)$dd['dipendente_id']; $origine = 'Personale · ' . $dd['nome']; $apri = ['str_dipendente', (int)$dd['dipendente_id']]; $catFissa = $catTipo[(int)$dd['tipo_id']] ?? null; }
        elseif ($t === 'str_mezzodoc') { $dd = $mzDoc[$ref] ?? null; if (!$dd) continue; $origine = 'Mezzi · ' . $dd['nome'] . ' · ' . trim($dd['cod'] . ' ' . ($dd['tg'] ?? '')); $catFissa = $dd['categoria_id'] ? (int)$dd['categoria_id'] : null; }
        elseif ($t === 'str_ccnl') { if (!$puo['pers']) continue; $origine = 'CCNL'; }
        elseif ($t === 'mz_modello') { if (!puo($u, 'str_mezzi_doc')) continue; $modelli ??= array_column($q('SELECT id, nome FROM mezzi_modelli WHERE azienda_id = ?', [$az]), 'nome', 'id'); $origine = 'Modello · ' . ($modelli[$ref] ?? ''); }
        elseif ($t === 'str_cantiere') { if (!$puo['cant'] || !isset($O['str_cantiere'][$ref])) continue; $R['str_cantiere'][] = $ref; $origine = 'Cantiere'; $apri = ['str_cantiere', $ref]; $catDef = 'Cantiere'; }
        elseif (isset(STR_TABELLE[substr($t, 4)]) && str_starts_with($t, 'str_')) { if (!$puo['contr'] || !isset($O[$t][$ref])) continue; $R[$t][] = $ref; $origine = LIVELLI_STR[substr($t, 4)]; $apri = [$t, $ref]; $catDef = 'Contratti e ordini'; }
        elseif ($t === 'str_fornitore') { if (!$puo['ana'] || !isset($O['fornitore'][$ref])) continue; $R['fornitore'][] = $ref; $origine = 'Fornitore'; $apri = ['fornitore', $ref]; $catDef = 'Fornitori'; }
        elseif ($t === 'rda') { if (!isset($O['rda'][$ref])) continue; $R['rda'][] = $ref; $origine = "Richiesta d'acquisto"; $apri = ['rda', $ref]; }
        else { if (!$puo['ana'] || !isset($O['articolo'][$ref])) continue; $R['articolo'][] = $ref; $origine = $t === 'art_tecnica' ? 'Scheda tecnica' : 'Scheda di sicurezza'; $apri = ['articolo', $ref]; $catDef = $t === 'art_sicurezza' ? 'Sicurezza' : 'Altro'; }
        $propri = [];
        foreach ($links[(int)$a['id']] ?? [] as $og => $ids) foreach ($ids as $i) if (isset($O[$og][$i])) { $R[$og][] = $i; $propri[$og][] = $i; }
        foreach (['rda', 'str_cantiere', 'str_aq', 'str_att', 'str_odl'] as $og) foreach ($R[$og] ?? [] as $i) foreach ($info[$og][$i] ?? [] as $k => $v) if ($v) $R[$k][] = $v;
        foreach (['str_aq', 'str_att', 'str_odl'] as $og) foreach ($R[$og] ?? [] as $i) foreach ($info[$og][$i] ?? [] as $k => $v) if ($v) $R[$k][] = $v;
        foreach ($R as $k => $v) $R[$k] = array_values(array_unique(array_filter($v, fn($i) => isset($O[$k][$i]))));
        if ($conArea && $t !== 'documento' && empty($R['str_cantiere']) && in_array($t, ['str_cantiere', 'rda'], true)) continue;
        $cid = $a['categoria_id'] !== null && isset($cat[(int)$a['categoria_id']]) ? (int)$a['categoria_id'] : ($catFissa ?: $catDi($catDef));
        $docs[] = ['id' => (int)$a['id'], 'nome' => $a['nome'], 'mime' => $a['mime'], 'dimensione' => (int)$a['dimensione'], 'caricato' => $a['caricato'], 'caricatoDa' => $a['caricato_da'],
            'tipo' => $t, 'origine' => $origine, 'apri' => $apri, 'categoriaId' => $cid, 'categoriaImpostata' => $a['categoria_id'] !== null && isset($cat[(int)$a['categoria_id']]), 'descrizione' => $a['descrizione'] ?? '',
            'dataDoc' => ($a['data_doc'] ?? '') ?: ($dd['data'] ?? ''), 'scadenza' => ($a['scadenza'] ?? '') ?: ($dd['scadenza'] ?? ''), 'rel' => (object)$R, 'propri' => (object)$propri,
            'app' => $inApp($cid), 'appLetture' => $letture[(int)$a['id']] ?? 0];
    }
    $oggetti = [];
    foreach ($O as $k => $m) $oggetti[$k] = array_map(fn($id, $n) => [$id, $n], array_keys($m), array_values($m));
    return ['documenti' => $docs, 'oggetti' => $oggetti, 'tipiOggetto' => array_map(fn($k) => [$k, $k === 'cliente' ? 'Committente' : DOC_ETICHETTE[$k]], DOC_OGGETTI_STRADE),
        'categorie' => array_map('categoria_json', $cats)] + app_condivisione($u);
}

/** v169: dati amministrativi di clienti (`clienti_amm`) o fornitori (`fornitori_amm`) da Project, con le descrizioni di pagamento, IVA e conto, per la scheda (sola lettura). */
function amm_json(int $az, string $col): array
{
    $o = []; $at = $col === 'cliente_id' ? 'clienti_amm' : 'fornitori_amm';
    if (!tabella_esiste($at)) return $o;
    foreach (db()->query("SELECT a.*, p.descrizione pag, i.descrizione iva, c.codice pdc_cod, c.descrizione pdc FROM $at a LEFT JOIN pagamenti p ON p.id = a.pagamento_id LEFT JOIN aliquote_iva i ON i.id = a.aliquota_iva_id
        LEFT JOIN pdc c ON c.id = a.pdc_id WHERE a.azienda_id = $az") as $r)
        $o[(int)$r[$col]] = ['codice' => $r['codice_project'], 'nazione' => $r['nazione'], 'personaFisica' => (int)$r['persona_fisica'], 'pa' => (int)($r['pa'] ?? 0), 'regime' => $r['regime_fiscale'] ?? '', 'ritenuta' => (int)($r['ritenuta'] ?? 0),
            'pagamento' => $r['pag'], 'iva' => $r['iva'], 'conto' => $r['pdc_id'] ? $r['pdc_cod'] . ' ' . $r['pdc'] : null, 'banca' => $r['banca_appoggio'], 'iban' => $r['iban'] ?? '', 'rea' => $r['rea'] ?? '', 'aggiornato' => $r['aggiornato']];
    return $o;
}
/** v169: dati aggiuntivi degli articoli da Project (classe, sottoclasse, tipologia, voce di spesa, marca). */
function art_amm_json(int $az): array
{
    $o = [];
    if (!tabella_esiste('articoli_amm')) return $o;
    foreach (db()->query("SELECT m.*, c.descrizione cl, s.descrizione scl, t.descrizione tip, v.codice vcod, v.descrizione vds FROM articoli_amm m JOIN articoli a ON a.id = m.articolo_id
        LEFT JOIN articoli_classi c ON c.id = m.classe_id LEFT JOIN articoli_classi s ON s.id = m.sottoclasse_id LEFT JOIN articoli_classi t ON t.id = m.tipologia_id LEFT JOIN voci_spesa v ON v.id = m.voce_spesa_id WHERE a.azienda_id = $az") as $r)
        $o[(int)$r['articolo_id']] = ['classe' => $r['cl'], 'sottoclasse' => $r['scl'], 'tipologia' => $r['tip'], 'voceSpesa' => $r['voce_spesa_id'] ? $r['vcod'] . ' ' . $r['vds'] : null, 'marca' => $r['marca'], 'aggiornato' => $r['aggiornato']];
    return $o;
}

/** Fine del periodo dei costi: vuota o uguale all'inizio = un solo giorno; altrimenti dopo l'inizio e nello stesso mese e anno. */
function str_costi_al(?string $dal, $al): ?string
{
    $al = data_iso($al ?? '', 'al'); if (!$dal || !$al || $al === $dal) return null;
    if ($al < $dal) errore('La fine del periodo è prima dell\'inizio.');
    if (substr($al, 0, 7) !== substr($dal, 0, 7)) errore('Il periodo deve stare nello stesso mese e anno.');
    return $al;
}
