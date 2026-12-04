<?php
/**
 * App degli operai (Strade): applicazione per smartphone che funziona anche senza rete.
 * - Il telefono si attiva con un codice monouso creato dal gestionale (scheda del dipendente); riceve un token personale (sul server solo l'impronta SHA-256).
 * - Le azioni fatte senza rete (timbrature, posizioni, anomalie) restano in coda sul telefono e si inviano dopo, una volta sola (uuid).
 * - Posizione: alla timbratura di inizio e fine; ogni gpsOre ore solo mentre la timbratura è aperta (se attivo), conservata gpsGiorni giorni.
 * - Le chiamate dell'app (a=app_*) non usano la sessione del gestionale: autenticazione con l'intestazione X-App-Token.
 */
if (!defined('PREVISTO')) exit;

const APP_ORIGINI = ['capacitor://localhost', 'ionic://localhost', 'https://localhost', 'http://localhost'];
const APP_CODICE_ALFABETO = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

/** v112: dispositivi, codici di attivazione, posizioni periodiche; uuid delle timbrature e anomalie dall'app; ore notturne scelte. */
function app_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS app_dispositivi (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, dipendente_id INT NOT NULL, token_hash CHAR(64) NOT NULL,
        nome VARCHAR(120) NOT NULL DEFAULT '', piattaforma VARCHAR(20) NOT NULL DEFAULT '', versione VARCHAR(20) NOT NULL DEFAULT '', creato DATETIME NOT NULL, creato_ip VARCHAR(45) NOT NULL DEFAULT '',
        ultimo_accesso DATETIME NULL, revocato DATETIME NULL, revocato_da VARCHAR(60) NOT NULL DEFAULT '', UNIQUE KEY u_appd_tok (token_hash), KEY k_appd_dip (dipendente_id),
        CONSTRAINT fk_appd_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_appd_dip FOREIGN KEY (dipendente_id) REFERENCES dipendenti(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS app_attivazioni (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, dipendente_id INT NOT NULL, codice_hash CHAR(64) NOT NULL, scade DATETIME NOT NULL,
        usato DATETIME NULL, dispositivo_id INT NULL, creato DATETIME NOT NULL, creato_da VARCHAR(60) NOT NULL DEFAULT '', UNIQUE KEY u_appa_cod (codice_hash), KEY k_appa_dip (dipendente_id),
        CONSTRAINT fk_appa_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_appa_dip FOREIGN KEY (dipendente_id) REFERENCES dipendenti(id) ON DELETE CASCADE,
        CONSTRAINT fk_appa_disp FOREIGN KEY (dispositivo_id) REFERENCES app_dispositivi(id) ON DELETE SET NULL) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS app_posizioni (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, dipendente_id INT NOT NULL, dispositivo_id INT NULL, timbratura_id INT NULL,
        uuid CHAR(36) NOT NULL, quando DATETIME NOT NULL, lat DECIMAL(9,6) NOT NULL, lon DECIMAL(9,6) NOT NULL, precisione INT NULL, ricevuta DATETIME NOT NULL,
        UNIQUE KEY u_apppos_uuid (uuid), KEY k_apppos_dip (dipendente_id, quando), KEY k_apppos_q (azienda_id, quando),
        CONSTRAINT fk_apppos_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_apppos_dip FOREIGN KEY (dipendente_id) REFERENCES dipendenti(id) ON DELETE CASCADE,
        CONSTRAINT fk_apppos_disp FOREIGN KEY (dispositivo_id) REFERENCES app_dispositivi(id) ON DELETE SET NULL, CONSTRAINT fk_apppos_tb FOREIGN KEY (timbratura_id) REFERENCES str_timbrature(id) ON DELETE SET NULL) $T");
    if (!colonna_esiste('str_timbrature', 'uuid')) $pdo->exec('ALTER TABLE str_timbrature ADD uuid CHAR(36) NULL, ADD dispositivo_id INT NULL, ADD quando_dispositivo DATETIME NULL, ADD UNIQUE KEY u_tb_uuid (uuid),
        ADD CONSTRAINT fk_tb_disp FOREIGN KEY (dispositivo_id) REFERENCES app_dispositivi(id) ON DELETE SET NULL');
    if (!colonna_esiste('str_anomalie', 'uuid')) $pdo->exec('ALTER TABLE str_anomalie ADD uuid CHAR(36) NULL, ADD UNIQUE KEY u_an_uuid (uuid)');
    if (!colonna_esiste('str_ore_scelte', 'ore_notturne')) $pdo->exec('ALTER TABLE str_ore_scelte ADD ore_notturne DECIMAL(5,2) NOT NULL DEFAULT 0 AFTER ore');
}

/* ---------------- gestionale: codici di attivazione e dispositivi ---------------- */
function app_codice_norm(string $c): string { return preg_replace('/[^A-Z0-9]/', '', strtoupper($c)); }
/** Nuovo codice di attivazione (8 caratteri, valido 48 ore, una sola volta): sostituisce quelli non usati del dipendente. */
function app_codice_nuovo(array $d, string $chi): array
{
    $c = ''; for ($i = 0; $i < 8; $i++) $c .= APP_CODICE_ALFABETO[random_int(0, strlen(APP_CODICE_ALFABETO) - 1)];
    db()->prepare('DELETE FROM app_attivazioni WHERE dipendente_id = ? AND usato IS NULL')->execute([$d['id']]);
    db()->prepare('INSERT INTO app_attivazioni (azienda_id, dipendente_id, codice_hash, scade, creato, creato_da) VALUES (?, ?, ?, UTC_TIMESTAMP() + INTERVAL 48 HOUR, UTC_TIMESTAMP(), ?)')
        ->execute([$d['azienda_id'], $d['id'], hash('sha256', $c), $chi]);
    return ['codice' => substr($c, 0, 4) . '-' . substr($c, 4), 'scade' => pr_locale(gmdate('Y-m-d H:i:s', time() + 48 * 3600), 'd/m/Y H:i')];
}
function app_dispositivi_json(int $dip): array
{
    $st = db()->prepare('SELECT * FROM app_dispositivi WHERE dipendente_id = ? ORDER BY revocato IS NULL DESC, creato DESC LIMIT 20'); $st->execute([$dip]);
    $att = db()->prepare('SELECT scade FROM app_attivazioni WHERE dipendente_id = ? AND usato IS NULL AND scade > UTC_TIMESTAMP() ORDER BY id DESC LIMIT 1'); $att->execute([$dip]); $sc = $att->fetchColumn();
    return ['dispositivi' => array_map(fn($x) => ['id' => (int)$x['id'], 'nome' => $x['nome'], 'piattaforma' => $x['piattaforma'], 'versione' => $x['versione'], 'creato' => $x['creato'],
        'ultimo' => $x['ultimo_accesso'], 'revocato' => $x['revocato'], 'revocatoDa' => $x['revocato_da']], $st->fetchAll()), 'codiceInAttesa' => $sc ? pr_locale($sc, 'd/m/Y H:i') : null];
}

/* ---------------- API dell'app ---------------- */
function app_cors(): void
{
    $o = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
    if (in_array($o, APP_ORIGINI, true)) {
        header("Access-Control-Allow-Origin: $o"); header('Vary: Origin'); header('Access-Control-Allow-Headers: Content-Type, X-App-Token, X-App-Versione');
        header('Access-Control-Allow-Methods: GET, POST, OPTIONS'); header('Access-Control-Max-Age: 86400');
    }
}
/** Dispositivo e dipendente dal token dell'app (401 se revocato, dipendente non in forza o token sconosciuto). */
function app_dispositivo(): array
{
    $t = (string)($_SERVER['HTTP_X_APP_TOKEN'] ?? '');
    if (!preg_match('/^[a-f0-9]{64}$/', $t)) errore('Telefono non attivato.', 401);
    $st = db()->prepare('SELECT * FROM app_dispositivi WHERE token_hash = ? AND revocato IS NULL'); $st->execute([hash('sha256', $t)]); $x = $st->fetch();
    if (!$x) errore('Questo telefono è stato disattivato: chiedi un nuovo codice all\'ufficio.', 401);
    $st = db()->prepare("SELECT * FROM v_dipendenti_strade WHERE id = ? AND stato = 'in_forza'"); $st->execute([$x['dipendente_id']]); $d = $st->fetch();
    if (!$d) errore('Il tuo profilo non è attivo: rivolgiti all\'ufficio personale.', 401);
    $v = mb_substr(preg_replace('/[^\w.\-]/', '', (string)($_SERVER['HTTP_X_APP_VERSIONE'] ?? '')), 0, 20);
    if (!$x['ultimo_accesso'] || strtotime($x['ultimo_accesso'] . ' UTC') < time() - 300 || ($v && $v !== $x['versione']))
        db()->prepare('UPDATE app_dispositivi SET ultimo_accesso = UTC_TIMESTAMP(), versione = IF(? = \'\', versione, ?) WHERE id = ?')->execute([$v, $v, $x['id']]);
    return [$x, $d];
}
/** Profilo dell'app: caposquadra o operaio (tecnico: da progettare). */
function app_profilo(array $d): string { return (int)$d['caposquadra'] ? 'caposquadra' : 'operaio'; }
/** Istante UTC di un evento: l'ora del telefono se plausibile (non nel futuro, non più vecchia di 72 ore), altrimenti l'ora del server. */
function app_quando($v): array
{
    $now = time(); $ts = is_string($v) && $v !== '' ? strtotime($v) : false;
    if ($ts === false || $ts > $now + 300 || $ts < $now - 72 * 3600) return [gmdate('Y-m-d H:i:s', $now), $ts === false ? null : gmdate('Y-m-d H:i:s', $ts), $ts !== false];
    return [gmdate('Y-m-d H:i:s', min($ts, $now)), gmdate('Y-m-d H:i:s', $ts), false];
}
function app_num($v): ?float { return isset($v) && is_numeric($v) ? (float)$v : null; }

function app_api(string $a): void
{
    app_cors();
    $m = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($m === 'OPTIONS') { http_response_code(204); exit; }
    $post = ['app_attiva', 'app_sync', 'app_anomalia', 'app_esci'];
    if (in_array($a, $post, true) !== ($m === 'POST')) errore('Metodo non consentito.', 405);
    if ($a === 'app_attiva') app_attiva();
    [$disp, $d] = app_dispositivo(); $dip = (int)$d['id']; $az = (int)$d['azienda_id'];
    switch ($a) {
        case 'app_stato': json_out(app_stato($d, $disp));
        case 'app_cantieri':
            $q = trim((string)($_GET['q'] ?? '')); if (mb_strlen($q) < 2) json_out(['cantieri' => []]);
            $prog = sq_cantieri_programmati($dip, pr_oggi());
            if ($prog) json_out(['cantieri' => array_values(array_filter($prog, fn($k) => mb_stripos($k['codice'] . ' ' . $k['descrizione'], $q) !== false))]);
            $st = db()->prepare("SELECT k.id, k.codice, k.descrizione FROM v_cantieri_strade k LEFT JOIN str_odl o ON o.id = k.odl_id WHERE k.azienda_id = ? AND k.attivo = 1 AND (k.codice LIKE ? OR k.descrizione LIKE ? OR k.codice_committente LIKE ? OR o.codice_committente LIKE ?) ORDER BY k.codice LIMIT 25");
            $st->execute([$az, "%$q%", "%$q%", "%$q%", "%$q%"]);
            json_out(['cantieri' => array_map(fn($k) => ['id' => (int)$k['id'], 'codice' => $k['codice'], 'descrizione' => mb_substr($k['descrizione'], 0, 80)], $st->fetchAll())]);
        case 'app_sync': json_out(app_sync($d, $disp));
        case 'app_anomalia':
            $uuid = (string)($_POST['uuid'] ?? ''); if (!preg_match('/^[0-9a-f-]{36}$/', $uuid)) errore('Segnalazione non valida.');
            json_out(['ok' => true] + tb_anomalia_salva($d, $_POST, $_FILES['file'] ?? null, 'app:' . trim($d['cognome'] . ' ' . $d['nome']), $uuid));
        case 'app_storico': json_out(app_storico($d));
        case 'app_allegato':
            $id = (int)($_GET['id'] ?? 0);
            $x = db()->query("SELECT * FROM allegati WHERE id = $id AND tipo = 'str_prog'")->fetch(); if (!$x) errore('Documento non trovato.', 404);
            $sq = array_merge(tb_squadre($dip), tb_squadre($dip, date('Y-m-d', strtotime(pr_oggi() . ' +1 day'))));
            if (!in_array((int)$x['ref_id'], array_column($sq, 'id'), true)) errore('Documento non disponibile.', 403);
            $path = cartella_allegati() . '/' . $x['file']; if (!is_file($path)) errore('File non trovato sul server.', 404);
            header('Content-Type: ' . $x['mime']); header('Content-Length: ' . filesize($path)); header("Content-Disposition: inline; filename*=UTF-8''" . rawurlencode($x['nome']));
            header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, no-store'); readfile($path); exit;
        case 'app_esci':
            db()->prepare("UPDATE app_dispositivi SET revocato = UTC_TIMESTAMP(), revocato_da = 'dal telefono' WHERE id = ?")->execute([$disp['id']]);
            json_out(['ok' => true]);
    }
    errore('Azione non valida.', 404);
}

/** Attivazione del telefono con il codice monouso: crea il dispositivo (gli altri del dipendente si disattivano) e restituisce il token. */
function app_attiva(): void
{
    $ip = ip_client(); $chiave = 'app:' . $ip;
    // tentativi sbagliati contati a parte (username «app:ip», ip vuoto): non bloccano l'accesso al gestionale dallo stesso indirizzo
    $st = db()->prepare("SELECT COUNT(*) FROM login_tentativi WHERE ip = '' AND username = ? AND ts > (UTC_TIMESTAMP() - INTERVAL 15 MINUTE)"); $st->execute([$chiave]);
    if ((int)$st->fetchColumn() >= 10) errore('Troppi tentativi: riprova tra 15 minuti.', 429);
    $in = input(); $c = app_codice_norm((string)($in['codice'] ?? ''));
    $st = db()->prepare('SELECT * FROM app_attivazioni WHERE codice_hash = ? AND usato IS NULL AND scade > UTC_TIMESTAMP()'); $st->execute([hash('sha256', $c)]); $x = $st->fetch();
    if (strlen($c) !== 8 || !$x) {
        db()->prepare("INSERT INTO login_tentativi (ip, username, ts) VALUES ('', ?, UTC_TIMESTAMP())")->execute([$chiave]);
        errore('Codice non valido o scaduto: controlla di averlo scritto bene o chiedine uno nuovo all\'ufficio.');
    }
    $st = db()->prepare("SELECT * FROM v_dipendenti_strade WHERE id = ? AND stato = 'in_forza'"); $st->execute([$x['dipendente_id']]); $d = $st->fetch();
    if (!$d) errore('Il tuo profilo non è attivo: rivolgiti all\'ufficio personale.');
    $tok = bin2hex(random_bytes(32)); $pdo = db(); $pdo->beginTransaction();
    $pdo->prepare("UPDATE app_dispositivi SET revocato = UTC_TIMESTAMP(), revocato_da = 'nuovo telefono attivato' WHERE dipendente_id = ? AND revocato IS NULL")->execute([$d['id']]);
    $pdo->prepare('INSERT INTO app_dispositivi (azienda_id, dipendente_id, token_hash, nome, piattaforma, versione, creato, creato_ip, ultimo_accesso) VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?, UTC_TIMESTAMP())')
        ->execute([$d['azienda_id'], $d['id'], hash('sha256', $tok), mb_substr(strip_tags((string)($in['nome'] ?? '')), 0, 120), mb_substr(preg_replace('/[^\w]/', '', (string)($in['piattaforma'] ?? '')), 0, 20),
            mb_substr(preg_replace('/[^\w.\-]/', '', (string)($in['versione'] ?? '')), 0, 20), $ip]);
    $did = (int)$pdo->lastInsertId();
    $pdo->prepare('UPDATE app_attivazioni SET usato = UTC_TIMESTAMP(), dispositivo_id = ? WHERE id = ?')->execute([$did, $x['id']]);
    $pdo->prepare("INSERT INTO registro (utente, azione, dettaglio) VALUES (?, 'app_attiva', ?)")->execute(['app:' . $d['id'], mb_substr("dispositivo $did di " . $d['cognome'] . ' ' . $d['nome'], 0, 255)]);
    $pdo->commit();
    json_out(['ok' => true, 'token' => $tok, 'nome' => trim($d['cognome'] . ' ' . $d['nome']), 'azienda' => nome_azienda((int)$d['azienda_id'])]);
}

/** Tutto quello che serve all'app (anche per lavorare senza rete): profilo, timbratura aperta, oggi, squadre e documenti, cantieri, schede di sicurezza, parametri. */
function app_stato(array $d, array $disp): array
{
    $dip = (int)$d['id']; $az = (int)$d['azienda_id']; $cfg = pr_cfg($az); $oggi = pr_oggi();
    $prog = sq_cantieri_programmati($dip, $oggi); $rec = tb_recenti($dip);
    $ap = tb_aperta($dip);
    [$da, $al] = pr_giorno_utc($oggi);
    $st = db()->prepare('SELECT t.*, k.codice FROM str_timbrature t LEFT JOIN v_cantieri_strade k ON k.id = t.cantiere_id WHERE t.dipendente_id = ? AND t.annullata = 0 AND t.quando BETWEEN ? AND ? ORDER BY t.quando, t.id');
    $st->execute([$dip, $da, $al]);
    $mesi = ['', 'gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre'];
    $domani = date('Y-m-d', strtotime("$oggi +1 day"));
    return ['ok' => true, 'ora' => gmdate('c'), 'oggi' => $oggi, 'oggiTesto' => (int)substr($oggi, 8) . ' ' . $mesi[(int)substr($oggi, 5, 2)],
        'dipendente' => ['id' => $dip, 'nome' => trim($d['cognome'] . ' ' . $d['nome']), 'nomeBreve' => $d['nome'], 'caposquadra' => (int)$d['caposquadra'], 'fisso' => (int)$d['timbra_fisso'], 'luogo' => $d['timbra_luogo'],
            'azienda' => nome_azienda($az)],
        'profilo' => app_profilo($d),
        'aperta' => $ap ? ['ora' => pr_locale($ap['quando'], 'H:i'), 'giorno' => pr_locale($ap['quando'], 'Y-m-d'), 'quando' => gmdate('c', strtotime($ap['quando'] . ' UTC')), 'cantiereId' => (int)($ap['cantiere_id'] ?? 0), 'cantiere' => $ap['codice'] ?? ''] : null,
        'timbratureOggi' => array_map(fn($t) => ['tipo' => $t['tipo'], 'ora' => pr_locale($t['quando'], 'H:i'), 'cantiere' => $t['codice'] ?? '', 'esito' => $t['esito'], 'distanza' => $t['distanza'] === null ? null : (int)$t['distanza']], $st->fetchAll()),
        'squadre' => tb_squadre($dip), 'squadreDomani' => tb_squadre($dip, $domani),
        'cantieri' => $prog ?: $rec, 'programmati' => $prog ? 1 : 0, 'recenti' => $rec,
        'moduli' => (int)$d['caposquadra'] ? sic_moduli() : null,
        'precompila' => ['3minuti' => ['societa' => nome_azienda($az), 'esecutrice' => nome_azienda($az), 'ruolo' => 'Caposquadra / preposto'], 'checklist' => ['impresa' => nome_azienda($az), 'ruolo' => 'Caposquadra / preposto']],
        'gps' => ['periodico' => (int)$cfg['gpsPeriodico'], 'ore' => (float)$cfg['gpsOre']], 'notte' => ['da' => $cfg['notteDa'], 'a' => $cfg['notteA']]];
}

/** Invio degli eventi registrati sul telefono (anche senza rete), in ordine di tempo; ogni evento ha il suo esito; un evento già ricevuto (uuid) non si ripete. */
function app_sync(array $d, array $disp): array
{
    $in = input(); $ev = array_slice((array)($in['eventi'] ?? []), 0, 200); $dip = (int)$d['id']; $cfg = pr_cfg((int)$d['azienda_id']);
    usort($ev, fn($x, $y) => strcmp((string)($x['quando'] ?? ''), (string)($y['quando'] ?? '')));
    $out = []; $GLOBALS['ERRORE_ECCEZIONE'] = true; $chi = 'app:' . $dip;
    foreach ($ev as $e) {
        $uuid = strtolower((string)($e['uuid'] ?? '')); $tipo = (string)($e['tipo'] ?? '');
        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $uuid)) { $out[] = ['uuid' => $uuid, 'ok' => false, 'errore' => 'Evento non valido.']; continue; }
        try {
            if ($tipo === 'posizione') {
                [$q] = app_quando($e['quando'] ?? null); $lat = app_num($e['lat'] ?? null); $lon = app_num($e['lon'] ?? null);
                $ap = tb_aperta($dip, $q);
                // solo mentre la timbratura è aperta e se le posizioni periodiche sono attive: altrimenti la posizione non si conserva
                if (!(int)$cfg['gpsPeriodico'] || !$ap || $lat === null || $lon === null || abs($lat) > 90 || abs($lon) > 180) { $out[] = ['uuid' => $uuid, 'ok' => true, 'scartata' => true]; continue; }
                db()->prepare('INSERT IGNORE INTO app_posizioni (azienda_id, dipendente_id, dispositivo_id, timbratura_id, uuid, quando, lat, lon, precisione, ricevuta) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())')
                    ->execute([$d['azienda_id'], $dip, $disp['id'], $ap['id'], $uuid, $q, round($lat, 6), round($lon, 6), isset($e['prec']) && is_numeric($e['prec']) ? (int)$e['prec'] : null]);
                $out[] = ['uuid' => $uuid, 'ok' => true]; continue;
            }
            if ($tipo !== 'timbratura') { $out[] = ['uuid' => $uuid, 'ok' => false, 'errore' => 'Tipo di evento sconosciuto.']; continue; }
            $st = db()->prepare('SELECT * FROM str_timbrature WHERE uuid = ?'); $st->execute([$uuid]);
            if ($t = $st->fetch()) { $out[] = ['uuid' => $uuid, 'ok' => true, 'doppia' => true, 'id' => (int)$t['id'], 'ora' => pr_locale($t['quando'], 'H:i'), 'esito' => $t['esito']]; continue; }
            [$q, $qd, $corretta] = app_quando($e['quando'] ?? null);
            $tt = ($e['tbTipo'] ?? '') === 'fine' ? 'fine' : 'inizio'; $ap = tb_aperta($dip, $q);
            if ($tt === 'inizio' && $ap) errore('Avevi già timbrato l\'inizio alle ' . pr_locale($ap['quando'], 'H:i') . ': timbra prima la fine.');
            if ($tt === 'fine' && !$ap) errore('Non c\'è un inizio da chiudere.');
            $kid = $tt === 'fine' ? ((int)($ap['cantiere_id'] ?? 0) ?: null) : ((int)($e['cantiereId'] ?? 0) ?: null);
            $prog = sq_cantieri_programmati($dip, pr_locale($q, 'Y-m-d'));
            if ($tt === 'inizio' && $prog && $kid && !in_array($kid, array_column($prog, 'id'), true)) errore('Quel giorno eri programmato su: ' . implode(', ', array_column($prog, 'codice')) . '.');
            $sch = (array)($e['schede'] ?? []);
            if ($tt === 'inizio' && (int)$d['caposquadra'] && (empty($sch['3minuti']) || empty($sch['checklist']))) errore('Il caposquadra deve compilare le schede «3 minuti per la sicurezza» e la checklist prima di iniziare.');
            $lat = app_num($e['lat'] ?? null); $lon = app_num($e['lon'] ?? null);
            $nota = $corretta ? 'ora del telefono non attendibile: usata l\'ora di ricezione' : (strtotime($q . ' UTC') < time() - 600 ? 'inviata dopo, senza rete al momento' : '');
            $pdo = db(); $pdo->beginTransaction();
            $t = tb_registra($d, $kid, $tt, $lat, $lon, isset($e['prec']) && is_numeric($e['prec']) ? (int)$e['prec'] : null, 'app', $chi, $nota, $q, $uuid, (int)$disp['id'], $qd);
            if ($tt === 'inizio' && (int)$d['caposquadra']) foreach (['3minuti', 'checklist'] as $mod) sic_salva($d, $kid, (int)$t['id'], $mod, (array)$sch[$mod], (string)($sch['firma'] ?? ''), $q);
            if ($tt === 'fine' && (int)$d['caposquadra'] && !empty($e['fase3']) && empty($e['fase3']['salta'])) sic_salva($d, $kid, (int)$t['id'], 'checklist3', (array)$e['fase3'], trim($d['cognome'] . ' ' . $d['nome']), $q);
            $pdo->commit();
            if ($tt === 'inizio' && (int)$d['caposquadra'] && $kid && $lat !== null && function_exists('str_prestazione_meteo'))
                foreach (db()->query('SELECT id FROM v_str_prestazioni WHERE cantiere_id = ' . $kid . " AND data = '" . pr_locale($q, 'Y-m-d') . "' AND caposquadra_id = " . $dip)->fetchAll(PDO::FETCH_COLUMN) as $pid) { try { str_prestazione_meteo((int)$pid, 'timbratura'); } catch (Throwable $x) {} }
            $msg = ['ok' => '', 'fuori' => 'eri a ' . $t['distanza'] . ' m dal luogo previsto (' . $t['rif_luogo'] . '): la timbratura è registrata ma segnalata all\'ufficio.', 'senza_gps' => 'posizione non disponibile: la timbratura è registrata ma segnalata. Attiva la localizzazione del telefono.', 'senza_rif' => ''][$t['esito']] ?? '';
            $out[] = ['uuid' => $uuid, 'ok' => true, 'id' => (int)$t['id'], 'ora' => pr_locale($t['quando'], 'H:i'), 'esito' => $t['esito'], 'messaggio' => $msg];
        } catch (ErroreApp $x) {
            if (db_in_transazione()) db()->rollBack();
            $out[] = ['uuid' => $uuid, 'ok' => false, 'errore' => $x->getMessage()];
        }
    }
    $GLOBALS['ERRORE_ECCEZIONE'] = false;
    // posizioni periodiche: si conservano solo per il periodo stabilito
    if (random_int(1, 50) === 1) db()->prepare('DELETE FROM app_posizioni WHERE azienda_id = ? AND quando < UTC_TIMESTAMP() - INTERVAL ? DAY')->execute([$d['azienda_id'], (int)$cfg['gpsGiorni']]);
    return ['ok' => true, 'esiti' => $out];
}

/** Storico delle timbrature del dipendente: per giorno e cantiere, ore lorde, pausa, diurne e notturne, e le ore confermate dall'ufficio. */
function app_storico(array $d): array
{
    $dip = (int)$d['id']; $cfg = pr_cfg((int)$d['azienda_id']); $g = max(7, min(92, (int)($_GET['giorni'] ?? 45)));
    $dal = date('Y-m-d', strtotime(pr_oggi() . " -$g day")); [$u0] = pr_giorno_utc($dal);
    $st = db()->prepare('SELECT quando FROM str_timbrature WHERE dipendente_id = ? AND annullata = 0 AND quando >= ? ORDER BY quando'); $st->execute([$dip, $u0]);
    $giorni = []; foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $q) $giorni[pr_locale($q, 'Y-m-d')] = 1;
    $sc = db()->prepare('SELECT s.data, s.cantiere_id, s.ore, s.ore_notturne, k.codice FROM str_ore_scelte s LEFT JOIN v_cantieri_strade k ON k.id = s.cantiere_id WHERE s.dipendente_id = ? AND s.data >= ?'); $sc->execute([$dip, $dal]);
    $C = []; foreach ($sc as $x) { $C[$x['data']][] = ['cantiere' => $x['codice'] ?? '', 'ore' => (float)$x['ore'], 'notturne' => (float)$x['ore_notturne']]; $giorni[$x['data']] = 1; }
    krsort($giorni); $K = []; $out = [];
    foreach (array_keys($giorni) as $g1) {
        if ($g1 < $dal) continue;
        $righe = [];
        foreach (tb_giorno($dip, $g1, $cfg) as $k => $x) {
            if ($k && !isset($K[$k])) $K[$k] = (string)db()->query("SELECT codice FROM v_cantieri_strade WHERE id = $k")->fetchColumn();
            $righe[] = ['cantiere' => $k ? $K[$k] : '', 'inizio' => $x['inizio'], 'fine' => $x['fine'], 'fineGiornoDopo' => $x['fineGiornoDopo'], 'aperta' => $x['aperta'], 'lorde' => $x['lorde'], 'pausa' => $x['pausa'],
                'nette' => $x['nette'], 'diurne' => $x['diurne'], 'notturne' => $x['notturne'], 'segnalate' => count(array_filter($x['esiti'], fn($e) => $e !== 'ok'))];
        }
        if ($righe || isset($C[$g1])) $out[] = ['data' => $g1, 'righe' => $righe, 'confermate' => $C[$g1] ?? []];
    }
    return ['giorni' => $out, 'notte' => ['da' => $cfg['notteDa'], 'a' => $cfg['notteA']]];
}
