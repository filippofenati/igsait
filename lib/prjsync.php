<?php
/**
 * Collegamento continuo con Project (archivio Visual FoxPro in J:\Ditte\IGSA).
 * Un agente sul PC/server dell'ufficio legge i file .dbf in sola lettura e manda al programma solo le differenze
 * (record nuovi, cambiati, eliminati) con un codice dedicato. Qui c'è la copia fedele di Project (prj_rec, un record per riga, dati in JSON):
 * da questa copia le «corse» di importazione alimentano anagrafiche e documenti del programma.
 */
declare(strict_types=1);

const PRJ_AGENTE_VERSIONE = '1.2';
const PRJ_ATTESA_RISERVA = 30;   // minuti: un agente di riserva parte solo se il principale non ha fatto il giro entro questo tempo
const PRJ_ORARI = '06:30,13:30';   // giri di base: due volte al giorno (si cambiano dalla pagina), più quelli chiesti a mano
/** Tabelle attive di base anche se grandi (anagrafiche e cantieri); le altre grandi (movimenti, documenti) si attivano dalla pagina. */
const PRJ_SEMPRE = ['anagrafe', 'destinaz', 'conti', 'canvds', 'cdcedili', 'magart', 'mezzi', 'dipendenti', 'costi', 'pagament', 'aliquote', 'banclist', 'banche'];
/** Chiavi note (le altre le sceglie l'agente: ID o CODICE se unici). */
const PRJ_CHIAVI = ['destinaz' => 'CODICECF,CODICEDES'];
const PRJ_LIMITE_AUTO = 5000000;   // byte: sotto questa dimensione una tabella nuova è attiva da sola

function prj_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS prj_sync_tab (tabella VARCHAR(60) NOT NULL PRIMARY KEY, file VARCHAR(80) NOT NULL DEFAULT '', attiva TINYINT(1) NOT NULL DEFAULT 0, chiave VARCHAR(200) NOT NULL DEFAULT '',
        chiave_usata VARCHAR(200) NOT NULL DEFAULT '', dimensione BIGINT NOT NULL DEFAULT 0, modificato DATETIME NULL, righe_project INT NOT NULL DEFAULT 0, righe INT NOT NULL DEFAULT 0, campi TEXT NULL,
        visto DATETIME NULL, sincronizzato DATETIME NULL, errore VARCHAR(500) NOT NULL DEFAULT '', note VARCHAR(255) NOT NULL DEFAULT '') $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS prj_rec (tabella VARCHAR(60) NOT NULL, chiave VARCHAR(190) NOT NULL, hash CHAR(40) NOT NULL, dati MEDIUMTEXT NOT NULL, creato DATETIME NOT NULL, aggiornato DATETIME NOT NULL,
        eliminato DATETIME NULL, PRIMARY KEY (tabella, chiave), KEY k_prj_agg (tabella, aggiornato)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS prj_sync_log (id INT AUTO_INCREMENT PRIMARY KEY, inizio DATETIME NOT NULL, fine DATETIME NULL, agente VARCHAR(80) NOT NULL DEFAULT '', versione VARCHAR(20) NOT NULL DEFAULT '',
        ip VARCHAR(45) NOT NULL DEFAULT '', tabelle INT NOT NULL DEFAULT 0, nuovi INT NOT NULL DEFAULT 0, cambiati INT NOT NULL DEFAULT 0, eliminati INT NOT NULL DEFAULT 0, esito VARCHAR(20) NOT NULL DEFAULT 'in corso', messaggio TEXT NULL, KEY k_prjl (inizio)) $T");
}
/** Codice dell'agente: impronta per il controllo e copia cifrata (per rimetterlo nel pacchetto da scaricare). Mai nel codice o su GitHub. */
function prj_token_nuovo(): string
{
    $t = bin2hex(random_bytes(24));
    foreach (['prj_sync_token' => hash('sha256', $t), 'prj_sync_token_c' => posta_cifra($t)] as $k => $v)
        db()->prepare('INSERT INTO impostazioni (chiave, valore) VALUES (?, ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)')->execute([$k, $v]);
    return $t;
}
function prj_token(): string { $c = impostazione('prj_sync_token_c', ''); return $c !== '' ? posta_decifra($c) : prj_token_nuovo(); }
/** Pacchetto dell'agente (zip): agente, libreria dbfread, installazione e impostazioni con il codice. */
function prj_pacchetto(): string
{
    $M = __DIR__ . '/modelli'; $f = tempnam(sys_get_temp_dir(), 'prj'); $z = new ZipArchive();
    if ($z->open($f, ZipArchive::OVERWRITE) !== true) errore('Impossibile creare il pacchetto.', 500);
    $z->addFile("$M/prj_agente.py", 'prj_agente.py'); $z->addFile("$M/prj_installa.ps1", 'prj_installa.ps1');
    $d = new ZipArchive(); if ($d->open("$M/prj_dbfread.zip") === true) { for ($i = 0; $i < $d->numFiles; $i++) $z->addFromString($d->getNameIndex($i), $d->getFromIndex($i)); $d->close(); }
    $z->addFromString('prj_agente.ini', "[agente]\r\nurl = " . url_app() . "api.php?a=prjc_sync\r\ncodice = " . prj_token() . "\r\ncartella = " . impostazione('prj_cartella', 'J:\\Ditte\\IGSA') . "\r\n");
    $z->addFromString('LEGGIMI.txt', "Agente del collegamento Project -> programma IGSA\r\n\r\n1. Estrai questa cartella sul PC o server dell'ufficio che resta acceso e vede la cartella di Project.\r\n2. Tasto destro su prj_installa.ps1 -> Esegui con PowerShell.\r\n3. Lo stato si vede nel programma: Amministrazione -> Collegamento Project.\r\n\r\nprj_agente.ini contiene il codice di accesso: non inviarlo per email e non copiarlo altrove.\r\n");
    $z->close();
    return $f;
}
/** v102: indirizzo da cui arriva l'agente nei giri. */
function prj_tabelle_2(PDO $pdo): void { if (!colonna_esiste('prj_sync_log', 'ip')) $pdo->exec("ALTER TABLE prj_sync_log ADD ip VARCHAR(45) NOT NULL DEFAULT '' AFTER versione"); }
/** Indirizzi da cui l'agente può collegarsi (vuoto = qualsiasi, con il solo codice). */
function prj_ip_ok(): bool { $L = array_filter(array_map('trim', explode(',', impostazione('prj_ip', '')))); return !$L || in_array(ip_client(), $L, true); }
/** L'agente controlla ogni 15 minuti se deve fare il giro: agli orari stabiliti (ora italiana) o quando lo si chiede dalla pagina. Risposta minima. */
function prj_ordine(string $agente = ''): array
{
    $tz = new DateTimeZone('Europe/Rome'); $ora = new DateTimeImmutable('now', $tz); $utc = new DateTimeZone('UTC');
    // un giro alla volta: se un altro agente sta lavorando (iniziato da meno di 3 ore e non finito) si aspetta
    if ((int)db()->query("SELECT COUNT(*) FROM prj_sync_log WHERE fine IS NULL AND inizio > UTC_TIMESTAMP() - INTERVAL 3 HOUR")->fetchColumn()) return ['esegui' => false, 'motivo' => 'giro in corso'];
    $princ = impostazione('prj_principale', ''); $riserva = $princ !== '' && $agente !== '' && strcasecmp($princ, $agente) !== 0;
    $attesa = fn(DateTimeImmutable $da) => !$riserva || $ora->getTimestamp() - $da->getTimestamp() >= PRJ_ATTESA_RISERVA * 60;   // la riserva lascia tempo al principale
    $ult = db()->query("SELECT MAX(inizio) FROM prj_sync_log")->fetchColumn(); $ult = $ult ? new DateTimeImmutable($ult, $utc) : null;
    $rich = impostazione('prj_richiesta', '');
    if ($rich !== '' && (!$ult || ($r = new DateTimeImmutable($rich, $utc)) > $ult)) return ['esegui' => $attesa($r ?? new DateTimeImmutable($rich, $utc)), 'motivo' => 'richiesto dalla pagina'];
    $slot = null;   // ultimo orario passato (oggi o ieri)
    foreach ([0, 1] as $g) { foreach (array_filter(array_map('trim', explode(',', impostazione('prj_orari', PRJ_ORARI)))) as $o) {
        if (!preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $o, $m)) continue;
        $x = $ora->modify("-$g day")->setTime((int)$m[1], (int)$m[2]); if ($x <= $ora && (!$slot || $x > $slot)) $slot = $x; } if ($slot) break; }
    return ['esegui' => $slot && (!$ult || $ult < $slot) && $attesa($slot), 'motivo' => $slot ? 'giro delle ' . $slot->format('H:i') . ($riserva ? ' (agente di riserva)' : '') : ''];
}
function prj_token_ok(string $t): bool { $h = impostazione('prj_sync_token', ''); return $t !== '' && $h !== '' && hash_equals($h, hash('sha256', $t)); }
function prj_nome(string $f): string { return strtolower(preg_replace('/\.dbf$/i', '', basename($f))); }

/** Inventario mandato dall'agente: aggiorna l'elenco delle tabelle e risponde con quelle da sincronizzare. */
function prj_inventario(array $in): array
{
    $pdo = db(); $ora = gmdate('Y-m-d H:i:s');
    $pdo->prepare('INSERT INTO prj_sync_log (inizio, agente, versione, ip) VALUES (UTC_TIMESTAMP(), ?, ?, ?)')->execute([mb_substr((string)($in['agente'] ?? ''), 0, 80), mb_substr((string)($in['versione'] ?? ''), 0, 20), ip_client()]);
    $run = (int)$pdo->lastInsertId();
    $ins = $pdo->prepare('INSERT INTO prj_sync_tab (tabella, file, attiva, dimensione, modificato, righe_project, campi, visto, chiave) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE file = VALUES(file), dimensione = VALUES(dimensione), modificato = VALUES(modificato), righe_project = VALUES(righe_project), campi = VALUES(campi), visto = VALUES(visto)');
    foreach ((array)($in['tabelle'] ?? []) as $t) {
        $n = prj_nome((string)($t['file'] ?? '')); if ($n === '' || str_contains($n, '_dup')) continue;
        $dim = (int)($t['dimensione'] ?? 0);
        $ins->execute([$n, mb_substr((string)$t['file'], 0, 80), in_array($n, PRJ_SEMPRE, true) || $dim < PRJ_LIMITE_AUTO ? 1 : 0, $dim, !empty($t['modificato']) ? gmdate('Y-m-d H:i:s', (int)$t['modificato']) : null,
            (int)($t['righe'] ?? 0), json_encode($t['campi'] ?? [], JSON_UNESCAPED_UNICODE), $ora, PRJ_CHIAVI[$n] ?? '']);
    }
    $out = [];
    $q = $pdo->prepare('SELECT tabella, file, chiave, righe FROM prj_sync_tab WHERE attiva = 1 AND visto = ? ORDER BY dimensione'); $q->execute([$ora]);   // solo i file presenti in questo inventario
    foreach ($q as $r) $out[] = ['tabella' => $r['tabella'], 'file' => $r['file'], 'chiave' => $r['chiave'], 'righeServer' => (int)$r['righe']];
    return ['ok' => true, 'run' => $run, 'tabelle' => $out];
}
/** Lotto di differenze di una tabella: [chiave, hash, dati] da inserire o aggiornare, chiavi da eliminare. */
function prj_lotto(array $in): array
{
    $pdo = db(); $tab = prj_nome((string)($in['tabella'] ?? ''));
    if (!$pdo->query('SELECT attiva FROM prj_sync_tab WHERE tabella = ' . $pdo->quote($tab))->fetchColumn()) errore('Tabella non attiva.', 409);
    $n = ['nuovi' => 0, 'cambiati' => 0, 'eliminati' => 0];
    $pdo->beginTransaction();
    $up = $pdo->prepare('INSERT INTO prj_rec (tabella, chiave, hash, dati, creato, aggiornato, eliminato) VALUES (?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP(), NULL)
        ON DUPLICATE KEY UPDATE dati = IF(hash = VALUES(hash) AND eliminato IS NULL, dati, VALUES(dati)), aggiornato = IF(hash = VALUES(hash) AND eliminato IS NULL, aggiornato, UTC_TIMESTAMP()), eliminato = NULL, hash = VALUES(hash)');
    foreach ((array)($in['upsert'] ?? []) as $r) {
        $k = mb_substr((string)$r[0], 0, 190); $h = substr((string)$r[1], 0, 40); $d = json_encode($r[2], JSON_UNESCAPED_UNICODE);
        $up->execute([$tab, $k, $h, $d]); $c = $up->rowCount(); if ($c === 1) $n['nuovi']++; elseif ($c === 2) $n['cambiati']++;
    }
    $del = $pdo->prepare('UPDATE prj_rec SET eliminato = UTC_TIMESTAMP() WHERE tabella = ? AND chiave = ? AND eliminato IS NULL');
    foreach ((array)($in['elimina'] ?? []) as $k) { $del->execute([$tab, mb_substr((string)$k, 0, 190)]); $n['eliminati'] += $del->rowCount(); }
    if (!empty($in['fine'])) {   // fine della tabella: conteggio e chiave usata
        $righe = (int)$pdo->query('SELECT COUNT(*) FROM prj_rec WHERE tabella = ' . $pdo->quote($tab) . ' AND eliminato IS NULL')->fetchColumn();
        $pdo->prepare("UPDATE prj_sync_tab SET righe = ?, chiave_usata = ?, sincronizzato = UTC_TIMESTAMP(), errore = '' WHERE tabella = ?")->execute([$righe, mb_substr((string)($in['chiaveUsata'] ?? ''), 0, 200), $tab]);
        $n['righe'] = $righe;
    }
    if ($run = (int)($in['run'] ?? 0)) $pdo->prepare('UPDATE prj_sync_log SET nuovi = nuovi + ?, cambiati = cambiati + ?, eliminati = eliminati + ?, tabelle = tabelle + ? WHERE id = ?')
        ->execute([$n['nuovi'], $n['cambiati'], $n['eliminati'], empty($in['fine']) ? 0 : 1, $run]);
    $pdo->commit();
    return ['ok' => true] + $n;
}
/** Chiavi e impronte di una tabella (per riallineare l'agente se ha perso il suo stato). */
function prj_chiavi(string $tab, int $da, int $quanti): array
{
    $st = db()->prepare('SELECT chiave, hash FROM prj_rec WHERE tabella = ? AND eliminato IS NULL ORDER BY chiave LIMIT ' . max(1, min(50000, $quanti)) . ' OFFSET ' . max(0, $da)); $st->execute([prj_nome($tab)]);
    return array_map(fn($r) => [$r['chiave'], $r['hash']], $st->fetchAll());
}
function prj_fine(array $in): array
{
    $run = (int)($in['run'] ?? 0);
    db()->prepare('UPDATE prj_sync_log SET fine = UTC_TIMESTAMP(), esito = ?, messaggio = ? WHERE id = ?')->execute([empty($in['errori']) ? 'ok' : 'con errori', mb_substr(implode("\n", (array)($in['errori'] ?? [])), 0, 4000), $run]);
    foreach ((array)($in['erroriTabelle'] ?? []) as $t => $e) db()->prepare('UPDATE prj_sync_tab SET errore = ? WHERE tabella = ?')->execute([mb_substr((string)$e, 0, 500), prj_nome((string)$t)]);
    db()->exec("DELETE FROM prj_sync_log WHERE inizio < UTC_TIMESTAMP() - INTERVAL 60 DAY");
    return ['ok' => true];
}
/** Stato per la pagina di amministrazione. */
function prj_stato(): array
{
    $pdo = db();
    $T = array_map(fn($r) => ['tabella' => $r['tabella'], 'file' => $r['file'], 'attiva' => (int)$r['attiva'], 'chiave' => $r['chiave'], 'chiaveUsata' => $r['chiave_usata'], 'dimensione' => (int)$r['dimensione'],
        'modificato' => $r['modificato'] ?? '', 'righeProject' => (int)$r['righe_project'], 'righe' => (int)$r['righe'], 'campi' => json_decode($r['campi'] ?? '[]', true) ?: [], 'sincronizzato' => $r['sincronizzato'] ?? '', 'errore' => $r['errore'], 'note' => $r['note']],
        $pdo->query('SELECT * FROM prj_sync_tab ORDER BY tabella')->fetchAll());
    $L = array_map(fn($r) => ['inizio' => $r['inizio'], 'fine' => $r['fine'] ?? '', 'agente' => $r['agente'], 'versione' => $r['versione'], 'tabelle' => (int)$r['tabelle'], 'nuovi' => (int)$r['nuovi'], 'cambiati' => (int)$r['cambiati'],
        'eliminati' => (int)$r['eliminati'], 'esito' => $r['esito'], 'messaggio' => $r['messaggio'] ?? '', 'ip' => $r['ip'] ?? ''], $pdo->query('SELECT * FROM prj_sync_log ORDER BY id DESC LIMIT 30')->fetchAll());
    return ['tabelle' => $T, 'corse' => $L, 'codice' => impostazione('prj_sync_token', '') !== '', 'versioneAgente' => PRJ_AGENTE_VERSIONE,
        'orari' => impostazione('prj_orari', PRJ_ORARI), 'principale' => impostazione('prj_principale', ''), 'agenti' => $pdo->query("SELECT agente, MAX(inizio) u FROM prj_sync_log WHERE agente <> '' GROUP BY agente ORDER BY u DESC")->fetchAll(PDO::FETCH_COLUMN), 'ip' => impostazione('prj_ip', ''), 'richiesta' => impostazione('prj_richiesta', ''),
        'totale' => (int)$pdo->query('SELECT COUNT(*) FROM prj_rec WHERE eliminato IS NULL')->fetchColumn()];
}
