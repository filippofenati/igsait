<?php
declare(strict_types=1);
define('PREVISTO', 1);
require __DIR__ . '/lib/core.php';

set_exception_handler(function (Throwable $e) {
    error_log('[previsto] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    $msg = 'Errore interno del server.';
    if ($e instanceof RuntimeException && str_contains($e->getMessage(), 'config.php')) $msg = $e->getMessage();
    if ($e instanceof PDOException && $e->getCode() === '23000') $msg = 'Dato duplicato o collegato ad altri record: operazione non eseguita.';
    json_out(['errore' => $msg], 500);
});

if (is_file(__DIR__ . '/install.php') && !is_file(__DIR__ . '/installato.lock')) {
    errore('Installazione non completata: apri install.php.', 503);
}

avvia_sessione();
$a = (string)($_GET['a'] ?? '');
if (utente_corrente()) aggiorna_schema();
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($metodo === 'POST') verifica_csrf();
elseif ($metodo !== 'GET') errore('Metodo non consentito.', 405);

$POST_ONLY = ['login', 'logout', 'cambia_password', 'cliente_salva', 'cliente_elimina', 'cantiere_salva', 'cantiere_elimina',
    'festivo_aggiungi', 'festivo_elimina', 'extra_salva', 'extra_elimina', 'importa', 'utente_salva', 'utente_elimina'];
if (in_array($a, $POST_ONLY, true) && $metodo !== 'POST') errore('Metodo non consentito.', 405);

switch ($a) {

/* ================= autenticazione ================= */
case 'me':
    $u = utente_corrente();
    json_out(['utente' => $u ? pubblico($u) : null, 'csrf' => $_SESSION['csrf'], 'nomeApp' => config()['nome_app'] ?? 'Previsto Cantieri']);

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
    db()->prepare('DELETE FROM login_tentativi WHERE username = ?')->execute([$user]);
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$u['id'];
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    db()->prepare('UPDATE utenti SET ultimo_accesso = UTC_TIMESTAMP() WHERE id = ?')->execute([$u['id']]);
    registra('login');
    json_out(['utente' => pubblico($u), 'csrf' => $_SESSION['csrf']]);

case 'logout':
    if (utente_corrente()) registra('logout');
    $_SESSION = [];
    session_regenerate_id(true);
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    json_out(['ok' => true, 'csrf' => $_SESSION['csrf']]);

case 'cambia_password':
    $u = richiedi('lettura');
    $in = input();
    $st = db()->prepare('SELECT password_hash FROM utenti WHERE id = ?');
    $st->execute([$u['id']]);
    if (!password_verify((string)($in['attuale'] ?? ''), $st->fetch()['password_hash'])) errore('La password attuale non è corretta.');
    $nuova = (string)($in['nuova'] ?? '');
    controlla_password($nuova);
    db()->prepare('UPDATE utenti SET password_hash = ?, cambio_password = 0 WHERE id = ?')->execute([password_hash($nuova, PASSWORD_DEFAULT), $u['id']]);
    registra('cambio_password');
    json_out(['ok' => true]);

/* ================= lettura dati ================= */
case 'dati':
    richiedi('lettura');
    $clienti = db()->query('SELECT c.*, (SELECT COUNT(*) FROM cantieri k WHERE k.cliente_id = c.id) AS n_cantieri FROM clienti c ORDER BY ragione_sociale')->fetchAll();
    foreach ($clienti as &$c) { $c['id'] = (int)$c['id']; $c['attivo'] = (int)$c['attivo']; $c['versione'] = (int)$c['versione']; $c['n_cantieri'] = (int)$c['n_cantieri']; $c['note'] = $c['note'] ?? ''; }
    unset($c);
    $cant = [];
    foreach (db()->query('SELECT k.*, c.ragione_sociale FROM cantieri k JOIN clienti c ON c.id = k.cliente_id ORDER BY c.ragione_sociale, k.id_riga') as $r) {
        $cant[] = ['id' => (int)$r['id'], 'idRiga' => (int)$r['id_riga'], 'clienteId' => (int)$r['cliente_id'], 'cliente' => $r['ragione_sociale'],
            'cantiere' => $r['nome'], 'inizio' => $r['inizio'] ?? '', 'fine' => $r['fine'] ?? '', 'gestione' => $r['gestione_festivi'],
            'ore' => json_decode($r['ore'], true), 'versione' => (int)$r['versione'], 'aggiornato' => $r['aggiornato'], 'aggiornatoDa' => $r['aggiornato_da']];
    }
    $ass = [];
    foreach (db()->query('SELECT a.*, k.id_riga AS padre FROM assunzioni a JOIN cantieri k ON k.id = a.cantiere_id ORDER BY a.id_riga') as $r) {
        $ass[] = ['id' => (int)$r['id'], 'idRiga' => (int)$r['id_riga'], 'idPadre' => (int)$r['padre'], 'cantiereId' => (int)$r['cantiere_id'],
            'dipendente' => $r['dipendente'], 'cantiereTesto' => $r['cantiere_testo'], 'inizio' => $r['inizio'] ?? '', 'fine' => $r['fine'] ?? '',
            'ore' => json_decode($r['ore'], true)];
    }
    $fest = db()->query("SELECT id, DATE_FORMAT(data,'%Y-%m-%d') AS data, descrizione, chiave_cantiere AS cantiere FROM festivi ORDER BY data")->fetchAll();
    foreach ($fest as &$f) $f['id'] = (int)$f['id'];
    unset($f);
    $extra = [];
    foreach (db()->query('SELECT e.*, c.ragione_sociale FROM attivita_extra e LEFT JOIN clienti c ON c.id = e.cliente_id ORDER BY e.anno, e.mese, e.id') as $r) {
        $extra[] = ['id' => (int)$r['id'], 'anno' => (int)$r['anno'], 'mese' => (int)$r['mese'], 'clienteId' => $r['cliente_id'] === null ? 0 : (int)$r['cliente_id'],
            'cliente' => $r['ragione_sociale'] ?? '', 'cantiere' => $r['cantiere'], 'dipendente' => $r['dipendente'], 'ore' => json_decode($r['ore'], true), 'note' => $r['note']];
    }
    json_out(['clienti' => $clienti, 'cantieri' => $cant, 'assunzioni' => $ass, 'festivi' => $fest, 'extra' => $extra]);

/* ================= clienti ================= */
case 'cliente_salva':
    $u = richiedi('operatore');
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
    if ($campi['partita_iva'] !== '' && !preg_match('/^(IT)?\d{11}$/i', str_replace(' ', '', $campi['partita_iva']))) errore('La partita IVA deve avere 11 cifre.');
    foreach (['email', 'pec'] as $k) if ($campi[$k] !== '' && !filter_var($campi[$k], FILTER_VALIDATE_EMAIL)) errore("Indirizzo $k non valido.");
    $id = (int)($in['id'] ?? 0);
    if ($id) {
        $sets = implode(', ', array_map(fn($k) => "$k = :$k", array_keys($campi)));
        $st = db()->prepare("UPDATE clienti SET $sets, versione = versione + 1, aggiornato = UTC_TIMESTAMP(), aggiornato_da = :u WHERE id = :id AND versione = :v");
        $st->execute($campi + ['u' => $u['username'], 'id' => $id, 'v' => (int)($in['versione'] ?? 0)]);
        if ($st->rowCount() === 0) errore('Il cliente è stato modificato da un altro utente: ricarica e riprova.', 409);
        registra('cliente_modifica', $campi['ragione_sociale']);
    } else {
        $cols = implode(', ', array_keys($campi));
        $vals = implode(', ', array_map(fn($k) => ":$k", array_keys($campi)));
        db()->prepare("INSERT INTO clienti ($cols, aggiornato, aggiornato_da) VALUES ($vals, UTC_TIMESTAMP(), :u)")->execute($campi + ['u' => $u['username']]);
        $id = (int)db()->lastInsertId();
        registra('cliente_nuovo', $campi['ragione_sociale']);
    }
    json_out(['ok' => true, 'id' => $id]);

case 'cliente_elimina':
    richiedi('operatore');
    $id = (int)(input()['id'] ?? 0);
    $st = db()->prepare('SELECT COUNT(*) n FROM cantieri WHERE cliente_id = ?');
    $st->execute([$id]);
    if ((int)$st->fetch()['n'] > 0) errore('Il cliente ha dei cantieri: elimina o sposta prima i cantieri, oppure segnalo come non attivo.');
    $st = db()->prepare('SELECT ragione_sociale FROM clienti WHERE id = ?');
    $st->execute([$id]);
    $nome = $st->fetch()['ragione_sociale'] ?? '';
    db()->prepare('DELETE FROM clienti WHERE id = ?')->execute([$id]);
    registra('cliente_elimina', $nome);
    json_out(['ok' => true]);

/* ================= cantieri + assunzioni ================= */
case 'cantiere_salva':
    $u = richiedi('operatore');
    $in = input();
    $c = $in['cantiere'] ?? null;
    if (!is_array($c)) errore('Dati del cantiere mancanti.');
    $nome = testo($c['cantiere'] ?? '', 200, true, 'Cantiere');
    $clienteId = (int)($c['clienteId'] ?? 0);
    $st = db()->prepare('SELECT id FROM clienti WHERE id = ?');
    $st->execute([$clienteId]);
    if (!$st->fetch()) errore('Scegli un cliente dall\'anagrafica.');
    $ini = data_iso($c['inizio'] ?? '', 'data inizio cantiere');
    $fin = data_iso($c['fine'] ?? '', 'data fine cantiere');
    if ($ini && $fin && $fin < $ini) errore('La data fine del cantiere è precedente alla data inizio.');
    $ore = ore_valide($c['ore'] ?? null);
    $regola = regola_valida($c['gestione'] ?? '');
    $ass = $in['assunzioni'] ?? [];
    $elim = array_map('intval', is_array($in['eliminate'] ?? null) ? $in['eliminate'] : []);
    if (!is_array($ass)) errore('Elenco assunzioni non valido.');
    $pdo = db();
    $pdo->beginTransaction();
    $id = (int)($c['id'] ?? 0);
    if ($id) {
        $st = $pdo->prepare('UPDATE cantieri SET cliente_id = ?, nome = ?, inizio = ?, fine = ?, gestione_festivi = ?, ore = ?, versione = versione + 1, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ? AND versione = ?');
        $st->execute([$clienteId, $nome, $ini, $fin, $regola, $ore, $u['username'], $id, (int)($c['versione'] ?? 0)]);
        if ($st->rowCount() === 0) { $pdo->rollBack(); errore('Il cantiere è stato modificato da un altro utente: ricarica e riprova.', 409); }
    } else {
        $idRiga = prossimo_id_riga();
        $pdo->prepare('INSERT INTO cantieri (id_riga, cliente_id, nome, inizio, fine, gestione_festivi, ore, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)')
            ->execute([$idRiga, $clienteId, $nome, $ini, $fin, $regola, $ore, $u['username']]);
        $id = (int)$pdo->lastInsertId();
    }
    if ($elim) {
        $ph = implode(',', array_fill(0, count($elim), '?'));
        $pdo->prepare("DELETE FROM assunzioni WHERE cantiere_id = ? AND id IN ($ph)")->execute(array_merge([$id], $elim));
    }
    foreach ($ass as $a) {
        if (!is_array($a)) continue;
        $dip = testo($a['dipendente'] ?? '', 160, true, 'Dipendente');
        $ai = data_iso($a['inizio'] ?? '', "data inizio di $dip");
        $af = data_iso($a['fine'] ?? '', "data fine di $dip");
        if ($ai && $af && $af < $ai) { $pdo->rollBack(); errore("Date non valide per $dip."); }
        $ao = ore_valide($a['ore'] ?? null);
        $aid = (int)($a['id'] ?? 0);
        if ($aid) {
            $pdo->prepare('UPDATE assunzioni SET dipendente = ?, inizio = ?, fine = ?, ore = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ? AND cantiere_id = ?')
                ->execute([$dip, $ai, $af, $ao, $u['username'], $aid, $id]);
        } else {
            $pdo->prepare('INSERT INTO assunzioni (id_riga, cantiere_id, dipendente, cantiere_testo, inizio, fine, ore, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)')
                ->execute([prossimo_id_riga(), $id, $dip, '', $ai, $af, $ao, $u['username']]);
        }
    }
    $pdo->commit();
    registra('cantiere_salva', $nome);
    json_out(['ok' => true, 'id' => $id]);

case 'cantiere_elimina':
    richiedi('operatore');
    $id = (int)(input()['id'] ?? 0);
    $st = db()->prepare('SELECT nome FROM cantieri WHERE id = ?');
    $st->execute([$id]);
    $nome = $st->fetch()['nome'] ?? '';
    db()->prepare('DELETE FROM cantieri WHERE id = ?')->execute([$id]);
    registra('cantiere_elimina', $nome);
    json_out(['ok' => true]);

/* ================= festivi ================= */
case 'festivo_aggiungi':
    richiedi('operatore');
    $in = input();
    $d = data_iso($in['data'] ?? '', 'data festività');
    if (!$d) errore('Indica la data della festività.');
    db()->prepare('INSERT INTO festivi (data, descrizione, chiave_cantiere) VALUES (?, ?, ?)')
        ->execute([$d, testo($in['descrizione'] ?? '', 160), testo($in['cantiere'] ?? '', 120)]);
    registra('festivo_aggiungi', $d);
    json_out(['ok' => true]);

case 'festivo_elimina':
    richiedi('operatore');
    db()->prepare('DELETE FROM festivi WHERE id = ?')->execute([(int)(input()['id'] ?? 0)]);
    registra('festivo_elimina');
    json_out(['ok' => true]);

/* ================= attività extra (senza previsto) ================= */
case 'extra_salva':
    $u = richiedi('operatore');
    $in = input();
    $anno = (int)($in['anno'] ?? 0);
    $mese = (int)($in['mese'] ?? 0);
    if ($anno < 2000 || $anno > 2100 || $mese < 1 || $mese > 12) errore('Mese non valido.');
    $giorni = cal_days_in_month_safe($anno, $mese);
    $dip = testo($in['dipendente'] ?? '', 160, true, 'Dipendente');
    $cant = testo($in['cantiere'] ?? '', 200, true, 'Cantiere');
    $note = testo($in['note'] ?? '', 255, false, 'Note');
    $cli = (int)($in['clienteId'] ?? 0);
    if ($cli) {
        $st = db()->prepare('SELECT id FROM clienti WHERE id = ?');
        $st->execute([$cli]);
        if (!$st->fetch()) errore('Cliente non trovato.');
    }
    $ore = ore_mese_valide($in['ore'] ?? null, $giorni);
    $id = (int)($in['id'] ?? 0);
    if ($id) {
        $st = db()->prepare('UPDATE attivita_extra SET cliente_id = ?, cantiere = ?, dipendente = ?, ore = ?, note = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ? AND anno = ? AND mese = ?');
        $st->execute([$cli ?: null, $cant, $dip, $ore, $note, $u['username'], $id, $anno, $mese]);
    } else {
        db()->prepare('INSERT INTO attivita_extra (anno, mese, cliente_id, cantiere, dipendente, ore, note, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)')
            ->execute([$anno, $mese, $cli ?: null, $cant, $dip, $ore, $note, $u['username']]);
        $id = (int)db()->lastInsertId();
        registra('extra_nuova', "$dip - $cant ($mese/$anno)");
    }
    json_out(['ok' => true, 'id' => $id]);

case 'extra_elimina':
    richiedi('operatore');
    $id = (int)(input()['id'] ?? 0);
    $st = db()->prepare('SELECT dipendente, cantiere, mese, anno FROM attivita_extra WHERE id = ?');
    $st->execute([$id]);
    $r = $st->fetch();
    db()->prepare('DELETE FROM attivita_extra WHERE id = ?')->execute([$id]);
    if ($r) registra('extra_elimina', "{$r['dipendente']} - {$r['cantiere']} ({$r['mese']}/{$r['anno']})");
    json_out(['ok' => true]);

/* ================= import da Excel (già letto dal browser) ================= */
case 'importa':
    $in = input();
    $modo = ($in['modo'] ?? '') === 'sostituisci' ? 'sostituisci' : 'aggiorna';
    $u = richiedi($modo === 'sostituisci' ? 'admin' : 'operatore');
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
        $pdo->exec('DELETE FROM assunzioni' . ($idsA ? ' WHERE id_riga NOT IN (' . implode(',', $idsA) . ')' : ''));
        $pdo->exec('DELETE FROM cantieri' . ($idsP ? ' WHERE id_riga NOT IN (' . implode(',', $idsP) . ')' : ''));
    }
    $trovaCliente = $pdo->prepare('SELECT id FROM clienti WHERE LOWER(ragione_sociale) = LOWER(?) LIMIT 1');
    $nuovoCliente = $pdo->prepare('INSERT INTO clienti (ragione_sociale, aggiornato, aggiornato_da) VALUES (?, UTC_TIMESTAMP(), ?)');
    $upP = $pdo->prepare('INSERT INTO cantieri (id_riga, cliente_id, nome, inizio, fine, gestione_festivi, ore, aggiornato, aggiornato_da)
        VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)
        ON DUPLICATE KEY UPDATE cliente_id = VALUES(cliente_id), nome = VALUES(nome), inizio = VALUES(inizio), fine = VALUES(fine),
        gestione_festivi = VALUES(gestione_festivi), ore = VALUES(ore), versione = versione + 1, aggiornato = UTC_TIMESTAMP(), aggiornato_da = VALUES(aggiornato_da)');
    foreach ($P as $p) {
        $idr = (int)($p['idRiga'] ?? 0);
        if ($idr <= 0) continue;
        $cli = testo($p['cliente'] ?? '', 200) ?: 'Cliente senza nome';
        $trovaCliente->execute([$cli]);
        $cid = $trovaCliente->fetch()['id'] ?? null;
        if (!$cid) { $nuovoCliente->execute([$cli, $u['username']]); $cid = (int)$pdo->lastInsertId(); $nuoviClienti++; }
        $upP->execute([$idr, $cid, testo($p['cantiere'] ?? '', 200) ?: "Cantiere $idr", data_iso($p['inizio'] ?? '', "riga $idr"), data_iso($p['fine'] ?? '', "riga $idr"),
            regola_valida($p['gestione'] ?? ''), ore_valide($p['ore'] ?? null), $u['username']]);
    }
    $trovaCant = $pdo->prepare('SELECT id FROM cantieri WHERE id_riga = ?');
    $upA = $pdo->prepare('INSERT INTO assunzioni (id_riga, cantiere_id, dipendente, cantiere_testo, inizio, fine, ore, aggiornato, aggiornato_da)
        VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)
        ON DUPLICATE KEY UPDATE cantiere_id = VALUES(cantiere_id), dipendente = VALUES(dipendente), cantiere_testo = VALUES(cantiere_testo),
        inizio = VALUES(inizio), fine = VALUES(fine), ore = VALUES(ore), aggiornato = UTC_TIMESTAMP(), aggiornato_da = VALUES(aggiornato_da)');
    $nA = 0;
    foreach ($A as $a) {
        $idr = (int)($a['idRiga'] ?? 0);
        if ($idr <= 0) continue;
        $trovaCant->execute([(int)($a['idPadre'] ?? 0)]);
        $kid = $trovaCant->fetch()['id'] ?? null;
        if (!$kid) { $avvisi[] = 'Assunzione ' . ($a['dipendente'] ?? $idr) . ': Id padre ' . (int)($a['idPadre'] ?? 0) . ' non trovato, non importata.'; continue; }
        $upA->execute([$idr, $kid, testo($a['dipendente'] ?? '', 160) ?: "Dipendente $idr", testo($a['cantiereTesto'] ?? '', 200),
            data_iso($a['inizio'] ?? '', "riga $idr"), data_iso($a['fine'] ?? '', "riga $idr"), ore_valide($a['ore'] ?? null), $u['username']]);
        $nA++;
    }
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

/* ================= utenti (solo admin) ================= */
case 'utenti':
    richiedi('admin');
    $rows = db()->query('SELECT id, username, nome, email, ruolo, attivo, cambio_password, creato, ultimo_accesso FROM utenti ORDER BY username')->fetchAll();
    foreach ($rows as &$r) { $r['id'] = (int)$r['id']; $r['attivo'] = (int)$r['attivo']; $r['cambio_password'] = (int)$r['cambio_password']; }
    json_out(['utenti' => $rows]);

case 'utente_salva':
    $me = richiedi('admin');
    $in = input();
    $id = (int)($in['id'] ?? 0);
    $username = testo($in['username'] ?? '', 60, true, 'Nome utente');
    if (!preg_match('/^[A-Za-z0-9._@-]{3,60}$/', $username)) errore('Il nome utente può contenere lettere, numeri e . _ - @ (minimo 3 caratteri).');
    $ruolo = (string)($in['ruolo'] ?? 'lettura');
    if (!isset(RUOLI[$ruolo])) errore('Ruolo non valido.');
    $attivo = empty($in['attivo']) ? 0 : 1;
    $nome = testo($in['nome'] ?? '', 120, false, 'Nome');
    $email = testo($in['email'] ?? '', 160, false, 'Email');
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) errore('Email non valida.');
    $pass = (string)($in['password'] ?? '');
    if ($id === (int)$me['id'] && ($ruolo !== 'admin' || !$attivo)) errore('Non puoi togliere a te stesso il ruolo di amministratore o disattivarti.');
    if ($id) {
        db()->prepare('UPDATE utenti SET username = ?, nome = ?, email = ?, ruolo = ?, attivo = ? WHERE id = ?')->execute([$username, $nome, $email, $ruolo, $attivo, $id]);
        if ($pass !== '') {
            controlla_password($pass);
            db()->prepare('UPDATE utenti SET password_hash = ?, cambio_password = 1 WHERE id = ?')->execute([password_hash($pass, PASSWORD_DEFAULT), $id]);
        }
        registra('utente_modifica', $username);
    } else {
        controlla_password($pass);
        db()->prepare('INSERT INTO utenti (username, nome, email, ruolo, attivo, password_hash, cambio_password) VALUES (?, ?, ?, ?, ?, ?, 1)')
            ->execute([$username, $nome, $email, $ruolo, $attivo, password_hash($pass, PASSWORD_DEFAULT)]);
        registra('utente_nuovo', $username);
    }
    json_out(['ok' => true]);

case 'utente_elimina':
    $me = richiedi('admin');
    $id = (int)(input()['id'] ?? 0);
    if ($id === (int)$me['id']) errore('Non puoi eliminare il tuo utente.');
    $st = db()->prepare('SELECT username FROM utenti WHERE id = ?');
    $st->execute([$id]);
    $un = $st->fetch()['username'] ?? '';
    db()->prepare('DELETE FROM utenti WHERE id = ?')->execute([$id]);
    registra('utente_elimina', $un);
    json_out(['ok' => true]);

case 'registro':
    richiedi('admin');
    json_out(['registro' => db()->query('SELECT ts, utente, azione, dettaglio FROM registro ORDER BY id DESC LIMIT 300')->fetchAll()]);

default:
    errore('Azione sconosciuta.', 404);
}

function pubblico(array $u): array
{
    return ['id' => (int)$u['id'], 'username' => $u['username'], 'nome' => $u['nome'], 'ruolo' => $u['ruolo'], 'cambioPassword' => (int)$u['cambio_password'] === 1];
}

function cal_days_in_month_safe(int $y, int $m): int
{
    return (int)(new DateTime(sprintf('%04d-%02d-01', $y, $m)))->format('t');
}

function controlla_password(string $p): void
{
    if (mb_strlen($p) < 10) errore('La password deve avere almeno 10 caratteri.');
    if (!preg_match('/[A-Za-z]/', $p) || !preg_match('/\d/', $p)) errore('La password deve contenere lettere e numeri.');
}
