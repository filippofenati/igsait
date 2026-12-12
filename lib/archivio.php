<?php
/**
 * v263: indice della cartella 150_Cantieri (server dell'ufficio). I file restano sul server: qui ci sono solo cartelle, nomi, date e impronte.
 * L'agente già installato (dalla 1.6.0) percorre la cartella in sola lettura, calcola l'impronta (SHA-256) dei file nuovi o cambiati e manda
 * al gestionale solo le differenze; il gestionale non entra mai nella rete dell'ufficio.
 * Senza ridondanze: ogni cartella una volta sola (albero), ogni file una volta sola (impronta), le posizioni collegano cartella, nome e file;
 * il collegamento all'accordo quadro o all'attuativo sta sulla cartella e vale per tutto quello che c'è sotto; sezioni (A_Gara, D_Contratto…)
 * e documenti mancanti si calcolano dai nomi delle cartelle, non si salvano.
 */
if (!defined('PREVISTO')) exit;

const ARC_ORARIO = '20:30,23:30,02:30';   // scansioni della sera e della notte (ora italiana): 2 ore e mezza ciascuna, finite prima del giro di Project delle 06:30
const ARC_ORE_SERA = 2.5;        // ore massime di lettura della scansione serale (l'operazione pianificata di Windows ferma l'agente dopo 3 ore)
const ARC_ORE_RICHIESTA = 1.0;   // ore massime di una scansione chiesta dalla pagina (per non ritardare i giri di Project)
const ARC_VOCI_ZIP = 2000;       // voci di uno zip tenute nell'indice (il totale resta sul file)
/** Sezioni trovate nello scheletro delle cartelle (00 Scheletro Cantiere e cartelle dei contratti): lettera => [nome, attesa sull'accordo quadro, attesa sull'attuativo]. Le attese si cambiano dalla pagina. */
const ARC_SEZIONI = ['A' => ['Gara', 1, 0], 'B' => ['Aggiudicazione', 1, 0], 'C' => ['Sicurezza', 0, 0], 'D' => ['Contratto', 1, 1], 'E' => ['Corrispondenza', 0, 0], 'F' => ['Contabilità', 0, 1],
    'G' => ['Procure e deleghe', 0, 0], 'H' => ['Subappalto', 0, 0], 'I' => ['Servizio', 0, 0], 'L' => ['Verbali-Certificati', 0, 1], 'M' => ['Ordini di servizio', 0, 0], 'O' => ['Notifiche preliminari', 0, 0], 'P' => ['Passaggio IGSA', 0, 0]];
const ARC_SALTA = ['thumbs.db', '.ds_store', 'desktop.ini'];   // file di sistema che l'agente non manda (anche i temporanei di Office «~$…»)

function arc_tabelle(PDO $pdo, string $T): void
{
    $B = 'CHARACTER SET utf8mb4 COLLATE utf8mb4_bin';   // nomi esatti: «caffè.pdf» e «caffe.pdf» sono due file diversi
    $pdo->exec("CREATE TABLE IF NOT EXISTS arc_cartelle (id INT AUTO_INCREMENT PRIMARY KEY, padre_id INT NOT NULL DEFAULT 0, nome VARCHAR(255) $B NOT NULL, aq_id INT NULL, att_id INT NULL,
        manuale TINYINT(1) NOT NULL DEFAULT 0, UNIQUE KEY u_arcc (padre_id, nome), KEY k_arcc_aq (aq_id), KEY k_arcc_att (att_id),
        CONSTRAINT fk_arcc_aq FOREIGN KEY (aq_id) REFERENCES str_accordi_quadro(id) ON DELETE SET NULL, CONSTRAINT fk_arcc_att FOREIGN KEY (att_id) REFERENCES str_attuativi(id) ON DELETE SET NULL) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS arc_file (id INT AUTO_INCREMENT PRIMARY KEY, impronta BINARY(32) NOT NULL, dimensione BIGINT NOT NULL, voci_zip INT NULL, UNIQUE KEY u_arcf (impronta)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS arc_posizioni (id INT AUTO_INCREMENT PRIMARY KEY, cartella_id INT NOT NULL, nome VARCHAR(255) $B NOT NULL, file_id INT NOT NULL, modificato DATETIME NOT NULL,
        giro INT NOT NULL DEFAULT 0, UNIQUE KEY u_arcp (cartella_id, nome), KEY k_arcp_file (file_id), KEY k_arcp_mod (modificato),
        CONSTRAINT fk_arcp_c FOREIGN KEY (cartella_id) REFERENCES arc_cartelle(id) ON DELETE CASCADE, CONSTRAINT fk_arcp_f FOREIGN KEY (file_id) REFERENCES arc_file(id)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS arc_zip (id INT AUTO_INCREMENT PRIMARY KEY, file_id INT NOT NULL, percorso VARCHAR(700) NOT NULL, dimensione BIGINT NOT NULL DEFAULT 0, KEY k_arcz (file_id),
        CONSTRAINT fk_arcz_f FOREIGN KEY (file_id) REFERENCES arc_file(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS arc_sezioni (lettera CHAR(1) NOT NULL PRIMARY KEY, nome VARCHAR(60) NOT NULL, attesa_aq TINYINT(1) NOT NULL DEFAULT 0, attesa_att TINYINT(1) NOT NULL DEFAULT 0) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS arc_giri (id INT AUTO_INCREMENT PRIMARY KEY, inizio DATETIME NOT NULL, fine DATETIME NULL, agente VARCHAR(80) NOT NULL DEFAULT '', versione VARCHAR(20) NOT NULL DEFAULT '',
        origine VARCHAR(20) NOT NULL DEFAULT '', tutto TINYINT(1) NOT NULL DEFAULT 0, ricevuti INT NOT NULL DEFAULT 0, eliminati INT NOT NULL DEFAULT 0, file INT NOT NULL DEFAULT 0, da_leggere INT NOT NULL DEFAULT 0,
        byte_letti BIGINT NOT NULL DEFAULT 0, esito VARCHAR(20) NOT NULL DEFAULT 'in corso', messaggio TEXT NULL, KEY k_arcg (inizio)) $T");
    $st = $pdo->prepare('INSERT IGNORE INTO arc_sezioni (lettera, nome, attesa_aq, attesa_att) VALUES (?, ?, ?, ?)');
    foreach (ARC_SEZIONI as $l => [$n, $a, $b]) $st->execute([$l, $n, $a, $b]);
    // voce di menu «Archivio cartella 150» subito dopo «Accordi quadro, attuativi e ODL» nei menu personalizzati
    if (tabella_esiste('menu_cfg')) $pdo->exec("INSERT IGNORE INTO menu_cfg (azienda_id, divisione_id, chiave, etichetta, padre, ordine, nascosta, aggiornato, aggiornato_da) SELECT azienda_id, divisione_id, 'strarchivio', '', padre, COALESCE(ordine, 0) + 5, 0, UTC_TIMESTAMP(), 'aggiornamento' FROM menu_cfg WHERE chiave = 'strcontratti'");
}
function arc_attivo(): bool { return tabella_esiste('arc_giri'); }
function arc_set(string $k, string $v): void { db()->prepare('INSERT INTO impostazioni (chiave, valore) VALUES (?, ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)')->execute([$k, $v]); }

/* ---------------- agente ---------------- */

/** Risposta all'agente (dentro l'ordine dei 15 minuti): se fare la scansione, se rimandare tutto, quante ore leggere al massimo.
 *  v265: un agente dedicato alla sola cartella (voce «project = no», per esempio sul PC della control room) diventa quello che fa le scansioni;
 *  gli altri agenti non le fanno più. Finché la prima lettura non è finita, l'agente dedicato fa una scansione dopo l'altra, anche di giorno. */
function arc_ordine(string $agente = '', bool $solo = false): array
{
    if (!arc_attivo()) return ['esegui' => false, 'attivo' => false];
    $pdo = db();
    if ($solo && $agente !== '' && impostazione('arc_agente', '') !== $agente) arc_set('arc_agente', $agente);
    if (!$solo && impostazione('arc_agente', '') !== '') return ['esegui' => false, 'tutto' => false, 'oreMax' => ARC_ORE_RICHIESTA, 'motivo' => 'la scansione la fa ' . impostazione('arc_agente', '')];
    foreach ($pdo->query("SELECT id, inizio FROM arc_giri WHERE fine IS NULL AND inizio < UTC_TIMESTAMP() - INTERVAL 4 HOUR")->fetchAll() as $g) {
        $pdo->prepare("UPDATE arc_giri SET fine = UTC_TIMESTAMP(), esito = 'interrotto' WHERE id = ?")->execute([$g['id']]);
        coll_avviso('archivio', 'Scansione interrotta', 'La scansione ' . $g['id'] . ' iniziata il ' . $g['inizio'] . ' UTC non si è conclusa (PC spento o rete caduta). Riprende da sola alla scansione successiva.', 'int' . $g['id']); }
    $tutto = impostazione('arc_riallinea', '') === '1'; $no = ['esegui' => false, 'tutto' => $tutto, 'oreMax' => ARC_ORE_RICHIESTA];   // «no» vale anche per la scansione lanciata a mano
    if ((int)$pdo->query("SELECT COUNT(*) FROM arc_giri WHERE fine IS NULL")->fetchColumn()) return $no;
    $ult = (string)$pdo->query("SELECT MAX(inizio) FROM arc_giri")->fetchColumn();
    $rich = impostazione('arc_richiesta', '');
    if ($rich !== '' && ($ult === '' || $rich > $ult)) return ['esegui' => true, 'origine' => 'richiesta', 'tutto' => $tutto, 'oreMax' => $solo ? ARC_ORE_SERA : ARC_ORE_RICHIESTA];
    if ($solo) {   // agente dedicato: prima lettura (o cambio di PC, o elenco completo) di continuo
        $g = $pdo->query('SELECT agente, da_leggere FROM arc_giri ORDER BY id DESC LIMIT 1')->fetch();
        if (!$g || $g['agente'] !== $agente || (int)$g['da_leggere'] > 0 || $tutto) return ['esegui' => true, 'origine' => 'continua', 'tutto' => $tutto, 'oreMax' => ARC_ORE_SERA]; }
    $tz = new DateTimeZone('Europe/Rome'); $ora = new DateTimeImmutable('now', $tz); $slot = null;
    foreach (explode(',', impostazione('arc_orario', ARC_ORARIO)) as $o) { if (!preg_match('/^(\d\d):(\d\d)$/', trim($o), $m)) continue;   // l'orario passato più vicino
        $x = $ora->setTime((int)$m[1], (int)$m[2]); if ($x > $ora) $x = $x->modify('-1 day'); if (!$slot || $x > $slot) $slot = $x; }
    if (!$slot) return $no;
    if ($ora->getTimestamp() - $slot->getTimestamp() > 6 * 3600) return $no;   // la scansione serale si fa entro 6 ore dall'orario, non di giorno
    $su = $slot->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    return ['esegui' => $ult === '' || $ult < $su, 'origine' => 'orario', 'tutto' => $tutto, 'oreMax' => ARC_ORE_SERA];
}
/** Inizio della scansione: un giro alla volta. */
function arc_inizio(array $in): array
{
    $pdo = db(); $ag = mb_substr((string)($in['agente'] ?? ''), 0, 80); $ded = impostazione('arc_agente', '');
    if ($ded !== '' && $ded !== $ag) errore("La scansione della cartella 150 la fa l'agente di $ded.", 409);
    // lo stesso PC non fa due scansioni insieme (blocco dell'agente): una sua scansione rimasta aperta si è interrotta
    $pdo->prepare("UPDATE arc_giri SET fine = UTC_TIMESTAMP(), esito = 'interrotto' WHERE fine IS NULL AND agente = ?")->execute([$ag]);
    if ((int)$pdo->query("SELECT COUNT(*) FROM arc_giri WHERE fine IS NULL")->fetchColumn()) errore('Un\'altra scansione è in corso.', 409);
    if (!empty($in['errore'])) {   // l'agente non vede la cartella (non impostata o non raggiungibile)
        $pdo->prepare("INSERT INTO arc_giri (inizio, fine, agente, versione, origine, esito, messaggio) VALUES (UTC_TIMESTAMP(), UTC_TIMESTAMP(), ?, ?, ?, 'errore', ?)")
            ->execute([mb_substr((string)($in['agente'] ?? ''), 0, 80), mb_substr((string)($in['versione'] ?? ''), 0, 20), mb_substr((string)($in['origine'] ?? ''), 0, 20), mb_substr((string)$in['errore'], 0, 2000)]);
        coll_avviso('archivio', 'Cartella 150 non letta', mb_substr((string)$in['errore'], 0, 600), 'err' . md5((string)$in['errore']) . gmdate('Ymd'));
        return ['ok' => true, 'run' => 0]; }
    $pdo->prepare('INSERT INTO arc_giri (inizio, agente, versione, origine, tutto) VALUES (UTC_TIMESTAMP(), ?, ?, ?, ?)')
        ->execute([mb_substr((string)($in['agente'] ?? ''), 0, 80), mb_substr((string)($in['versione'] ?? ''), 0, 20), mb_substr((string)($in['origine'] ?? ''), 0, 20), empty($in['tutto']) ? 0 : 1]);
    $run = (int)$pdo->lastInsertId();
    if (!empty($in['cartella'])) arc_set('arc_radice', mb_substr(rtrim((string)$in['cartella'], '\\/'), 0, 255));
    return ['ok' => true, 'run' => $run, 'salta' => ARC_SALTA];
}
/** Percorso relativo («A\B\file.pdf») → [cartelle, nome del file]. */
function arc_parti(string $p): array
{
    $p = trim(str_replace('/', '\\', $p), '\\'); $x = explode('\\', $p); $n = array_pop($x);
    return [array_values(array_filter($x, fn($s) => $s !== '')), $n];
}
/** Id della cartella (la crea se serve, con $crea); i file direttamente nella cartella 150_Cantieri stanno nella cartella con il nome vuoto; null = non esiste. Cache per richiesta. */
function arc_cartella(array $parti, bool $crea): ?int
{
    static $C = []; $pdo = db(); $id = 0; $k = '';
    if (!$parti) $parti = [''];
    static $sel = null, $ins = null;   // v370: la cartella principale ha il padre vuoto (padre_id NULL)
    $sel ??= $pdo->prepare('SELECT id FROM arc_cartelle WHERE padre_id <=> ? AND nome = ?'); $ins ??= $pdo->prepare('INSERT INTO arc_cartelle (padre_id, nome) VALUES (?, ?)');
    foreach ($parti as $n) {
        $n = mb_substr($n, 0, 255); $k .= "\\" . $n;
        if (isset($C[$k])) { $id = $C[$k]; continue; }
        $sel->execute([$id ?: null, $n]); $x = $sel->fetchColumn();
        if ($x === false) { if (!$crea) return null; $ins->execute([$id ?: null, $n]); $x = $pdo->lastInsertId(); }
        $id = $C[$k] = (int)$x;
    }
    return $id;
}
/** Lotto dell'agente: voci [percorso, byte, data (epoch), impronta sha256 esadecimale, zip|null] e percorsi da togliere. */
function arc_lotto(array $in): array
{
    $pdo = db(); $run = (int)($in['run'] ?? 0);
    if (!$run || $pdo->query("SELECT fine FROM arc_giri WHERE id = $run")->fetchColumn() !== null) errore('Scansione non aperta.', 409);
    $n = ['ricevuti' => 0, 'eliminati' => 0];
    $pdo->beginTransaction();
    $fi = $pdo->prepare('INSERT INTO arc_file (impronta, dimensione) VALUES (UNHEX(?), ?) ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)');
    $vz = $pdo->prepare('SELECT voci_zip FROM arc_file WHERE id = ?');
    $zi = $pdo->prepare('INSERT INTO arc_zip (file_id, percorso, dimensione) VALUES (?, ?, ?)');
    $zn = $pdo->prepare('UPDATE arc_file SET voci_zip = ? WHERE id = ?');
    $po = $pdo->prepare('INSERT INTO arc_posizioni (cartella_id, nome, file_id, modificato, giro) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE file_id = VALUES(file_id), modificato = VALUES(modificato), giro = VALUES(giro)');
    foreach ((array)($in['voci'] ?? []) as $v) {
        if (!is_array($v) || count($v) < 4 || !preg_match('/^[0-9a-f]{64}$/i', (string)$v[3])) continue;
        [$parti, $nome] = arc_parti((string)$v[0]); if ($nome === '') continue;
        $c = arc_cartella($parti, true);
        $fi->execute([strtolower((string)$v[3]), max(0, (int)$v[1])]); $fid = (int)$pdo->lastInsertId();
        if (is_array($v[4] ?? null)) { $vz->execute([$fid]);
            if ($vz->fetchColumn() === null) { $k = 0; foreach ((array)($v[4]['voci'] ?? []) as $z) { if (++$k > ARC_VOCI_ZIP) break; $zi->execute([$fid, mb_substr((string)($z[0] ?? ''), 0, 700), max(0, (int)($z[1] ?? 0))]); }
                $zn->execute([max($k, (int)($v[4]['n'] ?? 0)), $fid]); } }
        $po->execute([$c, mb_substr($nome, 0, 255), $fid, gmdate('Y-m-d H:i:s', max(0, (int)$v[2])), $run]); $n['ricevuti']++;
    }
    $del = $pdo->prepare('DELETE FROM arc_posizioni WHERE cartella_id = ? AND nome = ?');
    foreach ((array)($in['elimina'] ?? []) as $p) { [$parti, $nome] = arc_parti((string)$p); $c = arc_cartella($parti, false); if ($c === null) continue;
        $del->execute([$c, mb_substr($nome, 0, 255)]); $n['eliminati'] += $del->rowCount(); }
    $pdo->prepare('UPDATE arc_giri SET ricevuti = ricevuti + ?, eliminati = eliminati + ? WHERE id = ?')->execute([$n['ricevuti'], $n['eliminati'], $run]);
    $pdo->commit();
    return ['ok' => true] + $n;
}
/** Fine della scansione: pulizia, controllo del conteggio, collegamenti alle cartelle, avvisi. */
function arc_fine(array $in): array
{
    $pdo = db(); $run = (int)($in['run'] ?? 0); $g = $pdo->query("SELECT * FROM arc_giri WHERE id = $run")->fetch();
    if (!$g || $g['fine'] !== null) errore('Scansione non aperta.', 409);
    $err = array_slice(array_map(fn($e) => mb_substr((string)$e, 0, 400), (array)($in['errori'] ?? [])), 0, 50);
    if ($g['tutto'] && !empty($in['completo']) && !$err) { $n = $pdo->exec("DELETE FROM arc_posizioni WHERE giro <> $run"); if ($n) $pdo->exec("UPDATE arc_giri SET eliminati = eliminati + $n WHERE id = $run"); }
    $pdo->exec('DELETE f FROM arc_file f LEFT JOIN arc_posizioni p ON p.file_id = f.id WHERE p.id IS NULL');   // file non più in nessuna cartella
    for ($i = 0; $i < 40; $i++) {   // cartelle rimaste vuote (le collegate a mano restano)
        $V = $pdo->query('SELECT c.id FROM arc_cartelle c LEFT JOIN arc_posizioni p ON p.cartella_id = c.id LEFT JOIN arc_cartelle f ON f.padre_id = c.id WHERE p.id IS NULL AND f.id IS NULL AND c.manuale = 0')->fetchAll(PDO::FETCH_COLUMN);
        if (!$V) break; $pdo->exec('DELETE FROM arc_cartelle WHERE id IN (' . implode(',', array_map('intval', $V)) . ')'); }
    $tot = (int)$pdo->query('SELECT COUNT(*) FROM arc_posizioni')->fetchColumn(); $att = (int)($in['totale'] ?? -1); $msg = $err;
    if ($att >= 0 && $att !== $tot && !($g['tutto'] && empty($in['completo']))) { arc_set('arc_riallinea', '1');   // durante un elenco completo non finito i conti non tornano per forza $msg[] = "l'agente ha $att file già mandati, nell'indice ce ne sono $tot: alla prossima scansione rimanda l'elenco completo (senza rileggere i file)";
        coll_avviso('archivio', 'Indice diverso dalla cartella', "L'agente ha $att file già mandati, nell'indice ce ne sono $tot. Alla prossima scansione l'agente rimanda l'elenco completo (senza rileggere i file).", 'cnt' . $run); }
    elseif ($g['tutto'] && !empty($in['completo'])) arc_set('arc_riallinea', '');
    if ($err) coll_avviso('archivio', 'Errori nella lettura della cartella 150', count($err) . ' cartelle o file non letti, per esempio: ' . implode('; ', array_slice($err, 0, 3)) . '. Quello che non si è letto resta com\'era nell\'indice.', 'err' . $run);
    $col = arc_regole();
    $pdo->prepare("UPDATE arc_giri SET fine = UTC_TIMESTAMP(), file = ?, da_leggere = ?, byte_letti = ?, esito = ?, messaggio = ? WHERE id = ?")->execute([$tot, max(0, (int)($in['daLeggere'] ?? 0)), max(0, (int)($in['byte'] ?? 0)),
        $err ? 'con errori' : ($att >= 0 && $att !== $tot && !($g['tutto'] && empty($in['completo'])) ? 'da riallineare' : 'ok'), mb_substr(implode("\n", $msg), 0, 8000) ?: null, $run]);
    return ['ok' => true, 'file' => $tot, 'collegate' => $col];
}

/* ---------------- collegamenti delle cartelle ---------------- */

/** Regola certa: la cartella che comincia con il codice «NNN.MMM» (es. 063.001_…) è l'attuativo 063001000000; «NNN.000» è l'accordo quadro 063000000000.
 *  Si collega solo se il codice esiste una volta sola; le cartelle collegate a mano non si toccano. Ritorna le cartelle collegate o cambiate. */
function arc_regole(): int
{
    $pdo = db(); $AQ = []; $AT = [];
    foreach ($pdo->query('SELECT id, codice FROM str_accordi_quadro') as $r) $AQ[$r['codice']][] = (int)$r['id'];
    foreach ($pdo->query('SELECT id, codice FROM str_attuativi') as $r) $AT[$r['codice']][] = (int)$r['id'];
    $up = $pdo->prepare('UPDATE arc_cartelle SET aq_id = ?, att_id = ? WHERE id = ?'); $n = 0;
    foreach ($pdo->query('SELECT id, nome, aq_id, att_id FROM arc_cartelle WHERE manuale = 0')->fetchAll() as $c) {
        $aq = $at = null;
        if (preg_match('/^(\d{3})\.(\d{3})(?!\d)/', $c['nome'], $m)) { $cod = $m[1] . $m[2] . '000000';
            if ($m[2] === '000') { if (count($AQ[$cod] ?? []) === 1) $aq = $AQ[$cod][0]; } elseif (count($AT[$cod] ?? []) === 1) $at = $AT[$cod][0]; }
        if ($aq !== ($c['aq_id'] === null ? null : (int)$c['aq_id']) || $at !== ($c['att_id'] === null ? null : (int)$c['att_id'])) { $up->execute([$aq, $at, $c['id']]); $n++; }
    }
    return $n;
}
/** Albero delle cartelle in memoria: id => [padre, nome, aq, att, manuale]. */
function arc_albero(): array
{
    static $A = null; if ($A !== null) return $A; $A = [];
    foreach (db()->query('SELECT id, padre_id, nome, aq_id, att_id, manuale FROM arc_cartelle', PDO::FETCH_NUM) as $r) $A[(int)$r[0]] = [(int)$r[1], $r[2], $r[3] === null ? 0 : (int)$r[3], $r[4] === null ? 0 : (int)$r[4], (int)$r[5]];
    return $A;
}
function arc_percorso(int $id): string
{
    static $P = []; if (isset($P[$id])) return $P[$id]; $A = arc_albero();
    if (!isset($A[$id])) return ''; $s = $A[$id][0] ? arc_percorso($A[$id][0]) . '\\' . $A[$id][1] : $A[$id][1];   // la cartella con il nome vuoto è la radice
    return $P[$id] = $s;
}
/** Collegamento valido per la cartella (suo o della cartella sopra più vicina): ['aq', id] / ['att', id] / null. */
function arc_coll(int $id): ?array
{
    static $M = []; if (array_key_exists($id, $M)) return $M[$id]; $A = arc_albero();
    if (!isset($A[$id])) return $M[$id] = null; [$p, , $aq, $att] = $A[$id];
    return $M[$id] = $att ? ['att', $att] : ($aq ? ['aq', $aq] : ($p ? arc_coll($p) : null));
}
/** Sezione della cartella: lettera della cartella «X_…» più vicina, sotto il contratto collegato. */
function arc_sez(int $id): string
{
    static $M = [], $L = null; $L ??= db()->query('SELECT lettera FROM arc_sezioni')->fetchAll(PDO::FETCH_COLUMN);
    if (isset($M[$id])) return $M[$id]; $A = arc_albero(); if (!isset($A[$id])) return '';
    [$p, $nome, $aq, $att] = $A[$id];
    if (preg_match('/^([A-Z])_/', $nome, $m) && in_array($m[1], $L, true)) return $M[$id] = $m[1];
    return $M[$id] = ($aq || $att || !$p) ? '' : arc_sez($p);
}
/** Cartelle sotto quelle date (comprese). */
function arc_sotto(array $ids): array
{
    $F = []; foreach (arc_albero() as $id => $c) $F[$c[0]][] = $id;
    $out = []; $st = $ids; while ($st) { $x = array_pop($st); if (isset($out[$x])) continue; $out[$x] = 1; foreach ($F[$x] ?? [] as $y) $st[] = $y; }
    return array_keys($out);
}
/** Riepilogo per contratto: sezioni trovate (file e byte) e cartelle collegate. Chiave «aq:12» / «att:34». */
function arc_per_contratto(): array
{
    $R = [];
    foreach (db()->query('SELECT p.cartella_id c, COUNT(*) n, SUM(f.dimensione) b FROM arc_posizioni p JOIN arc_file f ON f.id = p.file_id GROUP BY p.cartella_id', PDO::FETCH_NUM) as [$c, $n, $b]) {
        $k = arc_coll((int)$c); if (!$k) continue; $key = $k[0] . ':' . $k[1]; $s = arc_sez((int)$c) ?: '-';
        $R[$key]['sez'][$s][0] = ($R[$key]['sez'][$s][0] ?? 0) + (int)$n; $R[$key]['sez'][$s][1] = ($R[$key]['sez'][$s][1] ?? 0) + (int)$b; }
    foreach (arc_albero() as $id => [$p, , $aq, $att]) if ($aq || $att) $R[($att ? 'att:' . $att : 'aq:' . $aq)]['cartelle'][] = $id;
    return $R;
}

/* ---------------- pagina ---------------- */

function arc_dati(array $u): array
{
    $pdo = db(); $adm = ($u['ruolo'] ?? '') === 'admin';
    $G = array_map(fn($r) => ['id' => (int)$r['id'], 'inizio' => $r['inizio'], 'fine' => $r['fine'] ?? '', 'agente' => $r['agente'], 'versione' => $r['versione'], 'origine' => $r['origine'], 'tutto' => (int)$r['tutto'],
        'ricevuti' => (int)$r['ricevuti'], 'eliminati' => (int)$r['eliminati'], 'file' => (int)$r['file'], 'daLeggere' => (int)$r['da_leggere'], 'byte' => (int)$r['byte_letti'], 'esito' => $r['esito'], 'messaggio' => $r['messaggio'] ?? ''],
        $pdo->query('SELECT * FROM arc_giri ORDER BY id DESC LIMIT ' . ($adm ? 30 : 1))->fetchAll());
    $t = $pdo->query('SELECT COUNT(*) n, COALESCE(SUM(f.dimensione), 0) b, COUNT(DISTINCT p.file_id) u FROM arc_posizioni p JOIN arc_file f ON f.id = p.file_id')->fetch();
    $d = $pdo->query('SELECT COALESCE(SUM((x.n - 1) * f.dimensione), 0) b, COUNT(*) g FROM (SELECT file_id, COUNT(*) n FROM arc_posizioni GROUP BY file_id HAVING n > 1) x JOIN arc_file f ON f.id = x.file_id')->fetch();
    return ['giri' => $G, 'file' => (int)$t['n'], 'byte' => (int)$t['b'], 'unici' => (int)$t['u'], 'cartelle' => (int)$pdo->query('SELECT COUNT(*) FROM arc_cartelle')->fetchColumn(),
        'doppioniByte' => (int)$d['b'], 'doppioniGruppi' => (int)$d['g'], 'radice' => impostazione('arc_radice', ''), 'orario' => impostazione('arc_orario', ARC_ORARIO), 'richiesta' => impostazione('arc_richiesta', ''),
        'riallinea' => impostazione('arc_riallinea', '') === '1', 'sezioni' => array_map(fn($r) => ['lettera' => $r['lettera'], 'nome' => $r['nome'], 'aq' => (int)$r['attesa_aq'], 'att' => (int)$r['attesa_att']], $pdo->query('SELECT * FROM arc_sezioni ORDER BY lettera')->fetchAll()),
        'admin' => $adm, 'versioneAgente' => PRJ_AGENTE_VERSIONE, 'agente' => impostazione('arc_agente', ''), 'contratti' => arc_contratti_collegati()];
}
/** Ricerca: parole nel nome del file o nelle cartelle del percorso, sezione, contratto, tipo di file, periodo. */
function arc_cerca(array $q): array
{
    $pdo = db(); $W = []; $P = [];
    $Fall = null; $limita = function (array $ids) use (&$Fall) { $Fall = $Fall === null ? $ids : array_values(array_intersect($Fall, $ids)); };
    foreach (array_slice(preg_split('/\s+/u', trim((string)($q['q'] ?? '')), -1, PREG_SPLIT_NO_EMPTY), 0, 6) as $w) {
        $lk = '%' . addcslashes($w, '%_\\') . '%';
        $st = $pdo->prepare('SELECT id FROM arc_cartelle WHERE nome COLLATE utf8mb4_unicode_ci LIKE ?'); $st->execute([$lk]); $C = arc_sotto(array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)));
        $W[] = '(p.nome COLLATE utf8mb4_unicode_ci LIKE ?' . ($C ? ' OR p.cartella_id IN (' . implode(',', $C) . ')' : '') . ')'; $P[] = $lk; }
    if (!empty($q['contratto']) && preg_match('/^(aq|att):(\d+)$/', (string)$q['contratto'], $m)) {
        $ids = []; foreach (arc_albero() as $id => [$p, , $aq, $att]) if (($m[1] === 'aq' ? $aq : $att) === (int)$m[2]) $ids[] = $id;
        $limita(arc_sotto($ids)); }   // per l'accordo quadro anche le cartelle dei suoi attuativi che stanno sotto
    if (!empty($q['sezione']) && preg_match('/^[A-Z]$/', (string)$q['sezione'])) $limita(array_values(array_filter(array_keys(arc_albero()), fn($c) => arc_sez($c) === $q['sezione'])));
    if ($Fall !== null) { if (!$Fall) return ['righe' => [], 'altre' => false]; $W[] = 'p.cartella_id IN (' . implode(',', $Fall) . ')'; }
    if (!empty($q['tipo']) && preg_match('/^[a-z0-9]{1,8}$/i', (string)$q['tipo'])) { $W[] = 'p.nome LIKE ?'; $P[] = '%.' . $q['tipo']; }
    if (!empty($q['dal']) && preg_match('/^\d{4}-\d\d-\d\d$/', (string)$q['dal'])) { $W[] = 'p.modificato >= ?'; $P[] = $q['dal']; }
    if (!empty($q['al']) && preg_match('/^\d{4}-\d\d-\d\d$/', (string)$q['al'])) { $W[] = 'p.modificato < ? + INTERVAL 1 DAY'; $P[] = $q['al']; }
    if (!$W) return ['righe' => [], 'altre' => false];
    $st = $pdo->prepare('SELECT p.cartella_id, p.nome, p.modificato, f.dimensione, f.voci_zip, f.id fid, (SELECT COUNT(*) FROM arc_posizioni x WHERE x.file_id = p.file_id) copie FROM arc_posizioni p JOIN arc_file f ON f.id = p.file_id WHERE '
        . implode(' AND ', $W) . ' ORDER BY p.modificato DESC LIMIT 501'); $st->execute($P); $R = $st->fetchAll();
    $nomi = arc_nomi_contratti();
    return ['righe' => array_map(fn($r) => ['cartella' => arc_percorso((int)$r['cartella_id']), 'nome' => $r['nome'], 'modificato' => $r['modificato'], 'byte' => (int)$r['dimensione'], 'copie' => (int)$r['copie'],
        'zip' => $r['voci_zip'] === null ? null : (int)$r['voci_zip'], 'fileId' => (int)$r['fid'], 'sezione' => arc_sez((int)$r['cartella_id']), 'contratto' => ($k = arc_coll((int)$r['cartella_id'])) ? ($nomi[$k[0] . ':' . $k[1]] ?? '') : ''], array_slice($R, 0, 500)),
        'altre' => count($R) > 500];
}
/** Contratti dell'azienda con almeno una cartella collegata (per il filtro della ricerca). */
function arc_contratti_collegati(): array
{
    $N = arc_nomi_contratti(); $K = []; foreach (arc_albero() as [, , $aq, $att]) if ($aq || $att) $K[$att ? 'att:' . $att : 'aq:' . $aq] = 1;
    $az = AZ(); $mie = [];
    foreach (db()->query("SELECT CONCAT('aq:', id) FROM str_accordi_quadro WHERE azienda_id = $az UNION ALL SELECT CONCAT('att:', id) FROM str_attuativi WHERE azienda_id = $az")->fetchAll(PDO::FETCH_COLUMN) as $k) $mie[$k] = 1;
    $out = []; foreach (array_keys($K) as $k) if (isset($mie[$k])) $out[] = ['chiave' => $k, 'testo' => ($k[1] === 't' ? 'Att. ' : 'AQ ') . ($N[$k] ?? $k)];
    usort($out, fn($a, $b) => strcmp($a['testo'], $b['testo'])); return $out;
}
/** Codici e descrizioni dei contratti (tutte le aziende: l'archivio è uno solo). */
function arc_nomi_contratti(): array
{
    static $N = null; if ($N !== null) return $N; $N = [];
    foreach (db()->query("SELECT 'aq' t, id, codice, descrizione FROM str_accordi_quadro UNION ALL SELECT 'att', id, codice, descrizione FROM str_attuativi") as $r) $N[$r['t'] . ':' . $r['id']] = $r['codice'] . ' · ' . $r['descrizione'];
    return $N;
}
/** Contenuto di uno zip (voci tenute nell'indice). */
function arc_zip_voci(int $fid): array
{
    $st = db()->prepare('SELECT percorso, dimensione FROM arc_zip WHERE file_id = ? ORDER BY id'); $st->execute([$fid]);
    return ['voci' => array_map(fn($r) => [$r['percorso'], (int)$r['dimensione']], $st->fetchAll()), 'totale' => (int)db()->query('SELECT COALESCE(voci_zip, 0) FROM arc_file WHERE id = ' . $fid)->fetchColumn()];
}
/** Sezioni attese, trovate e mancanti per ogni contratto dell'azienda; contratti senza cartella. */
function arc_mancanti(int $az): array
{
    $pdo = db(); $S = $pdo->query('SELECT * FROM arc_sezioni ORDER BY lettera')->fetchAll(); $R = arc_per_contratto(); $out = []; $senza = [];
    foreach ($pdo->query("SELECT 'aq' t, a.id, a.codice, a.descrizione, a.stato, c.ragione_sociale comm FROM str_accordi_quadro a LEFT JOIN clienti c ON c.id = a.committente_id WHERE a.azienda_id = $az
        UNION ALL SELECT 'att', a.id, a.codice, a.descrizione, a.stato, c.ragione_sociale FROM str_attuativi a LEFT JOIN clienti c ON c.id = a.committente_id WHERE a.azienda_id = $az ORDER BY codice") as $c) {
        $k = $c['t'] . ':' . $c['id']; $x = $R[$k] ?? null; $base = ['chiave' => $k, 'tipo' => $c['t'], 'id' => (int)$c['id'], 'codice' => $c['codice'], 'descrizione' => $c['descrizione'], 'stato' => $c['stato'], 'committente' => $c['comm'] ?? ''];
        if (!$x || empty($x['cartelle'])) { $senza[] = $base; continue; }
        $att = array_values(array_filter(array_map(fn($s) => (int)$s[$c['t'] === 'aq' ? 'attesa_aq' : 'attesa_att'] ? $s['lettera'] : null, $S)));
        $tro = array_values(array_filter(array_keys($x['sez'] ?? []), fn($l) => $l !== '-'));
        $out[] = $base + ['cartelle' => array_map('arc_percorso', $x['cartelle']), 'trovate' => $x['sez'] ?? (object)[], 'mancanti' => array_values(array_diff($att, $tro))];
    }
    return ['contratti' => $out, 'senzaCartella' => $senza, 'sezioni' => array_map(fn($s) => ['lettera' => $s['lettera'], 'nome' => $s['nome']], $S)];
}
/** Sezioni di un contratto (scheda dell'accordo quadro o dell'attuativo). */
function arc_contratto(string $t, int $id): array
{
    $x = arc_per_contratto()[$t . ':' . $id] ?? []; $S = db()->query('SELECT * FROM arc_sezioni ORDER BY lettera')->fetchAll();
    return ['cartelle' => array_map('arc_percorso', $x['cartelle'] ?? []), 'radice' => impostazione('arc_radice', ''), 'sezioni' => array_map(fn($s) => ['lettera' => $s['lettera'], 'nome' => $s['nome'],
        'attesa' => (int)$s[$t === 'aq' ? 'attesa_aq' : 'attesa_att'], 'file' => $x['sez'][$s['lettera']][0] ?? 0, 'byte' => $x['sez'][$s['lettera']][1] ?? 0], $S), 'altri' => $x['sez']['-'][0] ?? 0];
}
/** Cartelle di contratto non collegate: contengono cartelle di sezione («D_Contratto»…) ma né loro né quelle sopra sono collegate.
 *  Proposte senza intelligenza artificiale: il CIG o il codice del committente di un contratto scritto nel nome della cartella o di quelle sopra. */
function arc_da_collegare(int $az): array
{
    $A = arc_albero(); $L = db()->query('SELECT lettera FROM arc_sezioni')->fetchAll(PDO::FETCH_COLUMN); $cand = [];
    $escl = function (int $id) use ($A): bool { while ($id) { if ($A[$id][4] ?? 0) return true; $id = $A[$id][0] ?? 0; } return false; };   // «nessun contratto» scelto a mano (es. 00 Scheletro Cantiere)
    foreach ($A as $id => [$p, $nome]) if ($p && preg_match('/^([A-Z])_/', $nome, $m) && in_array($m[1], $L, true) && !arc_coll($p) && !$escl($p)) $cand[$p] = 1;
    $C = db()->query("SELECT 'aq' t, id, codice, descrizione, cig, codice_committente FROM str_accordi_quadro WHERE azienda_id = $az UNION ALL SELECT 'att', id, codice, descrizione, cig, codice_committente FROM str_attuativi WHERE azienda_id = $az")->fetchAll();
    $nf = db()->query('SELECT cartella_id, COUNT(*) FROM arc_posizioni GROUP BY cartella_id')->fetchAll(PDO::FETCH_KEY_PAIR); $conta = [];
    foreach (array_keys($cand) as $id) { $n = 0; foreach (arc_sotto([$id]) as $s) $n += (int)($nf[$s] ?? 0); $conta[$id] = $n; }
    $out = [];
    foreach (array_keys($cand) as $id) { $pp = mb_strtoupper(arc_percorso($id)); $pr = [];
        foreach ($C as $c) foreach (['cig' => 'CIG', 'codice_committente' => 'codice del committente'] as $f => $lab) { $v = mb_strtoupper(trim((string)$c[$f]));
            if (mb_strlen($v) >= 6 && !in_array($v, ['IN DEFINIZIONE', 'NO CIG'], true) && preg_match('/(^|[^A-Z0-9])' . preg_quote($v, '/') . '([^A-Z0-9]|$)/u', $pp)) $pr[$c['t'] . ':' . $c['id']] = ['chiave' => $c['t'] . ':' . $c['id'], 'testo' => ($c['t'] === 'aq' ? 'AQ ' : 'Att. ') . $c['codice'] . ' · ' . $c['descrizione'], 'perche' => "$lab $v nel percorso"]; }
        $out[] = ['id' => $id, 'percorso' => arc_percorso($id), 'file' => $conta[$id], 'proposte' => array_values($pr)]; }
    usort($out, fn($a, $b) => strcmp($a['percorso'], $b['percorso']));
    $man = []; foreach ($A as $id => [$p, , $aq, $att, $mn]) if ($mn) $man[] = ['id' => $id, 'percorso' => arc_percorso($id), 'contratto' => ($aq || $att) ? (arc_nomi_contratti()[($att ? 'att:' . $att : 'aq:' . $aq)] ?? '') : ''];
    usort($man, fn($a, $b) => strcmp($a['percorso'], $b['percorso']));
    return ['cartelle' => $out, 'manuali' => $man];
}
function arc_collega(int $cartella, string $chiave, string $chi): void
{
    $pdo = db(); if (!$pdo->query("SELECT 1 FROM arc_cartelle WHERE id = $cartella")->fetchColumn()) errore('Cartella non trovata.', 404);
    if ($chiave === '') { $pdo->prepare('UPDATE arc_cartelle SET aq_id = NULL, att_id = NULL, manuale = 0 WHERE id = ?')->execute([$cartella]); arc_regole(); registra('arc_collega', "cartella $cartella: collegamento tolto ($chi)"); return; }
    if ($chiave === 'nessuno') { $pdo->prepare('UPDATE arc_cartelle SET aq_id = NULL, att_id = NULL, manuale = 1 WHERE id = ?')->execute([$cartella]); registra('arc_collega', "cartella $cartella: nessun contratto"); return; }
    if (!preg_match('/^(aq|att):(\d+)$/', $chiave, $m)) errore('Contratto non valido.');
    $tab = $m[1] === 'aq' ? 'str_accordi_quadro' : 'str_attuativi'; della_azienda($tab, (int)$m[2], $m[1] === 'aq' ? 'Accordo quadro' : 'Attuativo');
    $pdo->prepare('UPDATE arc_cartelle SET aq_id = ?, att_id = ?, manuale = 1 WHERE id = ?')->execute([$m[1] === 'aq' ? (int)$m[2] : null, $m[1] === 'att' ? (int)$m[2] : null, $cartella]);
    registra('arc_collega', 'cartella ' . arc_percorso($cartella) . " → $chiave");
}
/** File presenti in più cartelle (stessa impronta): i gruppi che occupano più spazio. */
function arc_doppioni(): array
{
    $pdo = db(); $G = $pdo->query('SELECT x.file_id, x.n, f.dimensione FROM (SELECT file_id, COUNT(*) n FROM arc_posizioni GROUP BY file_id HAVING n > 1) x JOIN arc_file f ON f.id = x.file_id ORDER BY (x.n - 1) * f.dimensione DESC LIMIT 300')->fetchAll();
    if (!$G) return ['gruppi' => []];
    $P = []; foreach ($pdo->query('SELECT file_id, cartella_id, nome, modificato FROM arc_posizioni WHERE file_id IN (' . implode(',', array_map(fn($g) => (int)$g['file_id'], $G)) . ') ORDER BY modificato') as $r)
        $P[(int)$r['file_id']][] = ['percorso' => ltrim(arc_percorso((int)$r['cartella_id']) . '\\' . $r['nome'], '\\'), 'modificato' => $r['modificato']];
    return ['gruppi' => array_map(fn($g) => ['copie' => (int)$g['n'], 'byte' => (int)$g['dimensione'], 'posizioni' => $P[(int)$g['file_id']] ?? []], $G)];
}
function arc_impostazioni(array $in, string $chi): void
{
    if (array_key_exists('orario', $in)) { $O = [];
        foreach (preg_split('/[\s,;]+/', trim((string)$in['orario']), -1, PREG_SPLIT_NO_EMPTY) as $o) { if (!preg_match('/^([01]?\d|2[0-3])[:.]([0-5]\d)$/', $o, $m)) errore("Orario non valido: $o (es. 20:30)."); $O[] = sprintf('%02d:%02d', $m[1], $m[2]); }
        if (!$O) errore('Indica almeno un orario.'); arc_set('arc_orario', implode(',', array_unique($O))); }
    if (!empty($in['subito'])) arc_set('arc_richiesta', gmdate('Y-m-d H:i:s'));
    if (!empty($in['riallinea'])) arc_set('arc_riallinea', '1');
    if (!empty($in['liberaAgente'])) arc_set('arc_agente', '');   // il PC dedicato non c'è più: la scansione torna agli agenti con la cartella nel .ini
    if (isset($in['sezioni']) && is_array($in['sezioni'])) { $st = db()->prepare('UPDATE arc_sezioni SET attesa_aq = ?, attesa_att = ? WHERE lettera = ?');
        foreach ($in['sezioni'] as $s) $st->execute([empty($s['aq']) ? 0 : 1, empty($s['att']) ? 0 : 1, substr((string)($s['lettera'] ?? ''), 0, 1)]); }
    registra('arc_impostazioni', $chi . ' ' . json_encode(array_intersect_key($in, ['orario' => 1, 'subito' => 1, 'riallinea' => 1, 'sezioni' => 1, 'liberaAgente' => 1]), JSON_UNESCAPED_UNICODE));
}
