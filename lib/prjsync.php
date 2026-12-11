<?php
/**
 * Collegamento continuo con Project (archivio Visual FoxPro in J:\Ditte\IGSA).
 * Un agente sul PC/server dell'ufficio legge i file .dbf in sola lettura e manda al programma solo le differenze
 * (record nuovi, cambiati, eliminati) con un codice dedicato. Qui c'è la copia fedele di Project (prj_rec, un record per riga, dati in JSON):
 * da questa copia le «corse» di importazione alimentano anagrafiche e documenti del programma.
 */
declare(strict_types=1);

const PRJ_AGENTE_VERSIONE = '1.8.1';   // v337: lettura di tutto l'archivio anche con un byte 0x1A a metà
const PRJ_ATTESA_RISERVA = 30;   // minuti: un agente di riserva parte solo se il principale non ha fatto il giro entro questo tempo
const PRJ_ORARI = '06:30,13:30';   // giri di base: due volte al giorno (si cambiano dalla pagina), più quelli chiesti a mano
/** Tabelle attive di base anche se grandi (anagrafiche e cantieri); le altre grandi (movimenti, documenti) si attivano dalla pagina. */
const PRJ_SEMPRE = ['anagrafe', 'destinaz', 'conti', 'canvds', 'cdcedili', 'magart', 'mezzi', 'dipendenti', 'costi', 'pagament', 'aliquote', 'banclist', 'banche'];
/** Chiavi note (le altre le sceglie l'agente: ID o CODICE se unici). */
const PRJ_CHIAVI = ['destinaz' => 'CODICECF,CODICEDES', 'docrig' => 'ID', 'teste' => 'ID', 'righe' => 'ID', 'scadenze' => 'ID', 'canteste' => 'ID', 'canrighe' => 'ID', 'manmov' => 'ID', 'mezmov' => 'ID', 'cell_manmov' => 'ID', 'cell_mezmov' => 'ID', 'canpn' => 'ID'];
/** v257: tabelle grandi di cui l'agente (dalla 1.5.0) manda solo alcuni campi e alcune righe; gli agenti più vecchi le saltano. */
function prj_proiezioni(): array { return ['docrig' => FP_DOCRIG + ['min' => '1.5.0']] + OM_PRJ + AP_PRJ; }   // v331: analitica e ore di Project dal 2025   // v258: prima nota e scadenze per la migrazione a Odoo (dalla 1.5.1)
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
function prj_pacchetto(bool $soloArchivio = false): string
{
    $M = __DIR__ . '/modelli'; $f = tempnam(sys_get_temp_dir(), 'prj'); $z = new ZipArchive();
    if ($z->open($f, ZipArchive::OVERWRITE) !== true) errore('Impossibile creare il pacchetto.', 500);
    $z->addFile("$M/prj_agente.py", 'prj_agente.py');
    $inst = (string)file_get_contents("$M/prj_installa.ps1");
    if ($soloArchivio) $inst = str_replace(['[string]$Destinazione = "C:\\IGSA\\AgenteProject"', '[string]$Nome = "IGSA Agente Project"'], ['[string]$Destinazione = "C:\\IGSA\\AgenteArchivio150"', '[string]$Nome = "IGSA Agente Archivio 150"'], $inst);
    $z->addFromString('prj_installa.ps1', $inst);
    $d = new ZipArchive(); if ($d->open("$M/prj_dbfread.zip") === true) { for ($i = 0; $i < $d->numFiles; $i++) $z->addFromString($d->getNameIndex($i), $d->getFromIndex($i)); $d->close(); }
    if ($soloArchivio) { $d = new ZipArchive(); if ($d->open("$M/prj_pypdf.zip") === true) { for ($i = 0; $i < $d->numFiles; $i++) $z->addFromString($d->getNameIndex($i), $d->getFromIndex($i)); $d->close(); }   // v277: lettura dei PDF (pypdf, licenza BSD)
        $z->addFile("$M/prj_ocr.ps1", 'prj_ocr.ps1');
        $d = new ZipArchive(); if ($d->open("$M/prj_librerie.zip") === true) { for ($i = 0; $i < $d->numFiles; $i++) $z->addFromString($d->getNameIndex($i), $d->getFromIndex($i)); $d->close(); } }   // v318 (agente 1.8.0): firme .p7m, Word/Excel 97-2003, PDF protetti   // v277: riconoscimento del testo con il motore di Windows
    $arc = impostazione('arc_radice', '\\\\10.70.1.3\\igsa\\150_Cantieri');
    if ($soloArchivio) $z->addFromString('prj_agente.ini', "[agente]\r\nurl = " . url_app() . "api.php?a=prjc_sync\r\ncodice = " . prj_token() . "\r\n"
        . "; v265: agente della sola cartella 150_Cantieri: non legge Project né Titano\r\nproject = no\r\ncartella =\r\ntitano =\r\narchivio = $arc\r\n");
    else $z->addFromString('prj_agente.ini', "[agente]\r\nurl = " . url_app() . "api.php?a=prjc_sync\r\ncodice = " . prj_token() . "\r\ncartella = " . impostazione('prj_cartella', 'J:\\Ditte\\IGSA') . "\r\n"
        . "; v248: cartella di Titano (Prelievo carburanti), letta in sola lettura; vuoto = non si legge\r\ntitano = " . impostazione('titano_cartella', '\\\\gsarasrvapp\\Titano') . "\r\n"
        . "; v263: cartella 150_Cantieri, letta in sola lettura per l'indice dei documenti; vuoto = non si legge\r\narchivio = $arc\r\n");
    $z->addFromString('LEGGIMI.txt', $soloArchivio
        ? "Agente IGSA per l'indice della cartella 150_Cantieri\r\n\r\n1. Estrai questa cartella sul PC dell'ufficio che resta sempre acceso e vede la cartella $arc.\r\n2. Tasto destro su prj_installa.ps1 -> Esegui con PowerShell (si installa in C:\\IGSA\\AgenteArchivio150; un agente di Project eventualmente gia' presente non viene toccato).\r\n3. Quando lo chiede, inserisci utente e password di Windows di chi vede la cartella 150_Cantieri.\r\n4. Lo stato si vede nel programma: Strade e autostrade -> Archivio cartella 150 -> Scansione.\r\n\r\nprj_agente.ini contiene il codice di accesso: non inviarlo per email e non copiarlo altrove.\r\n"
        : "Agente del collegamento Project -> programma IGSA\r\n\r\n1. Estrai questa cartella sul PC o server dell'ufficio che resta acceso e vede la cartella di Project.\r\n2. Tasto destro su prj_installa.ps1 -> Esegui con PowerShell.\r\n3. Lo stato si vede nel programma: Amministrazione -> Collegamento Project.\r\n\r\nprj_agente.ini contiene il codice di accesso: non inviarlo per email e non copiarlo altrove.\r\n");
    $z->close();
    return $f;
}
/** v102: indirizzo da cui arriva l'agente nei giri. */
function prj_tabelle_2(PDO $pdo): void { if (!colonna_esiste('prj_sync_log', 'ip')) $pdo->exec("ALTER TABLE prj_sync_log ADD ip VARCHAR(45) NOT NULL DEFAULT '' AFTER versione"); }
/** v103: registro dettagliato (una riga per tabella e giro) e anomalie, archiviati senza scadenza. */
function prj_tabelle_3(PDO $pdo, string $T): void
{
    foreach (["origine VARCHAR(20) NOT NULL DEFAULT ''", "richiesto_da VARCHAR(60) NOT NULL DEFAULT ''", "letti INT NOT NULL DEFAULT 0", "anomalie INT NOT NULL DEFAULT 0", "registro TEXT NULL"] as $c) {
        $n = strtok($c, ' '); if (!colonna_esiste('prj_sync_log', $n)) $pdo->exec("ALTER TABLE prj_sync_log ADD $c"); }
    $pdo->exec("CREATE TABLE IF NOT EXISTS prj_sync_det (id INT AUTO_INCREMENT PRIMARY KEY, run_id INT NOT NULL, tabella VARCHAR(60) NOT NULL, letti INT NOT NULL DEFAULT 0, nuovi INT NOT NULL DEFAULT 0, cambiati INT NOT NULL DEFAULT 0,
        eliminati INT NOT NULL DEFAULT 0, righe_copia INT NOT NULL DEFAULT 0, durata DECIMAL(9,1) NULL, esito VARCHAR(12) NOT NULL DEFAULT 'ok', messaggio VARCHAR(1000) NOT NULL DEFAULT '', creato DATETIME NOT NULL,
        KEY k_prjd_run (run_id), KEY k_prjd_tab (tabella, creato), CONSTRAINT fk_prjd_run FOREIGN KEY (run_id) REFERENCES prj_sync_log(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS prj_sync_anomalie (id INT AUTO_INCREMENT PRIMARY KEY, quando DATETIME NOT NULL, tipo VARCHAR(30) NOT NULL, livello VARCHAR(10) NOT NULL DEFAULT 'avviso', run_id INT NULL,
        agente VARCHAR(80) NOT NULL DEFAULT '', tabella VARCHAR(60) NOT NULL DEFAULT '', messaggio VARCHAR(1000) NOT NULL DEFAULT '', chiave VARCHAR(120) NULL, vista_da VARCHAR(60) NOT NULL DEFAULT '', vista_il DATETIME NULL,
        UNIQUE KEY u_prja (chiave), KEY k_prja (quando)) $T");
}
const PRJ_ANOMALIE = ['errore' => 'Errore in una tabella', 'giro_mancato' => 'Giro non eseguito all\'orario', 'giro_interrotto' => 'Giro interrotto', 'richiesta_non_eseguita' => 'Richiesta non eseguita',
    'agente_assente' => 'Agente non raggiungibile', 'conteggio' => 'Righe della copia diverse da quelle lette', 'eliminazioni' => 'Molte righe eliminate in un giro', 'accesso_negato' => 'Accesso rifiutato (codice o indirizzo)',
    'tabella_sparita' => 'Tabella non più presente in Project', 'richiesta' => 'Giro richiesto a mano', 'struttura' => 'Struttura di una tabella cambiata in Project', 'tabella_nuova' => 'Nuova tabella in Project'];
/** v251: anomalie che sono cambiamenti di Project (avviso con notifica ed email anche se non sono errori). */
const PRJ_CAMBI = ['struttura', 'tabella_nuova', 'accesso_negato'];   // le tabelle sparite si avvisano tutte insieme, una volta per giro (prj_inventario)
/** Registra un'anomalia (o un evento): con $chiave non si ripete la stessa; per gli errori avvisa gli amministratori nelle notifiche. */
function prj_anomalia(string $tipo, string $msg, string $livello = 'avviso', array $x = []): void
{
    $st = db()->prepare('INSERT IGNORE INTO prj_sync_anomalie (quando, tipo, livello, run_id, agente, tabella, messaggio, chiave) VALUES (UTC_TIMESTAMP(), ?, ?, ?, ?, ?, ?, ?)');
    $st->execute([$tipo, $livello, $x['run'] ?? null, mb_substr((string)($x['agente'] ?? ''), 0, 80), mb_substr((string)($x['tabella'] ?? ''), 0, 60), mb_substr($msg, 0, 1000), $x['chiave'] ?? null]);
    if ($st->rowCount() && ($livello === 'errore' || in_array($tipo, PRJ_CAMBI, true)))   // v251: notifica ed email agli amministratori
        coll_avviso('project', PRJ_ANOMALIE[$tipo] ?? $tipo, $msg, (string)($x['chiave'] ?? md5($tipo . $msg)));
}
/** Controlli periodici (cron, richieste al programma, contatti dell'agente): giri mancati o interrotti, richieste non eseguite, agente assente. */
function prj_controlli(): array
{
    coll_controlli();   // v251: controlli degli altri collegamenti (Titano fermo)
    if (!tabella_esiste('prj_sync_anomalie') || impostazione('prj_sync_token', '') === '') return [];
    $pdo = db(); $tz = new DateTimeZone('Europe/Rome'); $utc = new DateTimeZone('UTC'); $ora = new DateTimeImmutable('now', $tz); $n = 0;
    foreach ($pdo->query("SELECT id, agente, inizio FROM prj_sync_log WHERE fine IS NULL AND inizio < UTC_TIMESTAMP() - INTERVAL 3 HOUR")->fetchAll() as $g) {
        $pdo->prepare("UPDATE prj_sync_log SET fine = UTC_TIMESTAMP(), esito = 'interrotto' WHERE id = ?")->execute([$g['id']]);
        prj_anomalia('giro_interrotto', 'Il giro ' . $g['id'] . ' iniziato il ' . $g['inizio'] . ' UTC non si è concluso (agente spento o rete caduta durante il giro).', 'errore', ['run' => (int)$g['id'], 'agente' => $g['agente'], 'chiave' => 'int' . $g['id']]); $n++; }
    $primo = $pdo->query('SELECT MIN(inizio) FROM prj_sync_log')->fetchColumn();
    if (!$primo) {   // nessun agente ha mai fatto un giro: si segnala solo la richiesta rimasta in attesa
        $rich = impostazione('prj_richiesta', '');
        if ($rich !== '' && strtotime($rich . ' UTC') < time() - 1800 && !(json_decode(impostazione('prj_contatti', '{}'), true) ?: [])) {
            prj_anomalia('richiesta_non_eseguita', 'Il giro chiesto il ' . $rich . ' UTC non è partito: nessun agente si è mai collegato al programma (agente non installato, o installato ma senza accesso a internet verso igsait.com).', 'errore', ['chiave' => 'rich' . $rich]); $n++; }
        return ['controlli' => $n]; }
    foreach ([0, 1] as $g) foreach (array_filter(array_map('trim', explode(',', impostazione('prj_orari', PRJ_ORARI)))) as $o) {
        if (!preg_match('/^(\d\d):(\d\d)$/', $o, $m)) continue; $slot = $ora->modify("-$g day")->setTime((int)$m[1], (int)$m[2]);
        if ($ora->getTimestamp() - $slot->getTimestamp() < 90 * 60 || $ora->getTimestamp() - $slot->getTimestamp() > 36 * 3600 || $slot->getTimestamp() < strtotime($primo . ' UTC')) continue;
        $su = $slot->setTimezone($utc)->format('Y-m-d H:i:s');
        if (!$pdo->query("SELECT COUNT(*) FROM prj_sync_log WHERE inizio >= '$su' AND inizio < '$su' + INTERVAL 6 HOUR")->fetchColumn()) {
            prj_anomalia('giro_mancato', 'Nessun giro dopo l\'orario delle ' . $slot->format('H:i') . ' del ' . $slot->format('d/m/Y') . '.', 'errore', ['chiave' => 'slot' . $slot->format('YmdHi')]); $n++; } }
    $rich = impostazione('prj_richiesta', '');
    if ($rich !== '' && strtotime($rich . ' UTC') < time() - 3600 && !$pdo->query("SELECT COUNT(*) FROM prj_sync_log WHERE inizio >= " . $pdo->quote($rich))->fetchColumn()) {
        prj_anomalia('richiesta_non_eseguita', 'Il giro chiesto il ' . $rich . ' UTC non è partito entro un\'ora.', 'errore', ['chiave' => 'rich' . $rich]); $n++; }
    $C = json_decode(impostazione('prj_contatti', '{}'), true) ?: [];
    foreach ($C as $ag => $t) if ($t < time() - 2 * 3600 && $t > time() - 7 * 86400) { prj_anomalia('agente_assente', "L'agente $ag non si collega dal " . gmdate('d/m/Y H:i', $t) . ' UTC (PC spento, rete o operazione pianificata ferma).', strcasecmp($ag, impostazione('prj_principale', '')) === 0 ? 'errore' : 'avviso', ['agente' => $ag, 'chiave' => 'ass' . $ag . gmdate('Ymd', $t)]); $n++; }
    return ['controlli' => $n];
}
/** Ultimo contatto di ogni agente (per riconoscere un agente fermo). */
function prj_contatto(string $agente): void
{
    if ($agente === '') return; $C = json_decode(impostazione('prj_contatti', '{}'), true) ?: []; $C[$agente] = time();
    db()->prepare("INSERT INTO impostazioni (chiave, valore) VALUES ('prj_contatti', ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)")->execute([json_encode($C)]);
}
/** Indirizzi da cui l'agente può collegarsi (vuoto = qualsiasi, con il solo codice). */
function prj_ip_ok(): bool { $L = array_filter(array_map('trim', explode(',', impostazione('prj_ip', '')))); return !$L || in_array(ip_client(), $L, true); }
/** L'agente controlla ogni 15 minuti se deve fare il giro: agli orari stabiliti (ora italiana) o quando lo si chiede dalla pagina. Risposta minima. */
function prj_ordine(string $agente = '', bool $soloArchivio = false): array
{
    if ($soloArchivio) { prj_contatto($agente); return ['esegui' => false, 'archivio' => arc_ordine($agente, true), 'testi' => ['esegui' => function_exists('txt_attivo') && txt_attivo() && impostazione('txt_attivo', '1') === '1' && txt_da_leggere() > 0, 'ocr' => impostazione('txt_ocr', '1') === '1']]; }   // v277: lettura dei testi   // v265: agente della sola cartella 150_Cantieri
    $o = prj_ordine_giro($agente); $o['titanoDal'] = gas_tit_dal(); $o['titanoForza'] = impostazione('titano_richiesta', ''); $o['archivio'] = arc_ordine($agente, false);   // v263: scansione della cartella 150_Cantieri (agente 1.6.0)   // v248: da che giorno mandare le righe di Titano (se l'agente ha la cartella di Titano)
    return $o;
}
function prj_ordine_giro(string $agente): array
{
    prj_contatto($agente); try { prj_controlli(); } catch (Throwable $e) { error_log('[project] ' . $e->getMessage()); }
    $tz = new DateTimeZone('Europe/Rome'); $ora = new DateTimeImmutable('now', $tz); $utc = new DateTimeZone('UTC');
    // un giro alla volta: se un altro agente sta lavorando (iniziato da meno di 3 ore e non finito) si aspetta
    if ((int)db()->query("SELECT COUNT(*) FROM prj_sync_log WHERE fine IS NULL AND inizio > UTC_TIMESTAMP() - INTERVAL 3 HOUR")->fetchColumn()) return ['esegui' => false, 'motivo' => 'giro in corso'];
    $princ = impostazione('prj_principale', ''); $riserva = $princ !== '' && $agente !== '' && strcasecmp($princ, $agente) !== 0;
    $attesa = fn(DateTimeImmutable $da) => !$riserva || $ora->getTimestamp() - $da->getTimestamp() >= PRJ_ATTESA_RISERVA * 60;   // la riserva lascia tempo al principale
    $ult = db()->query("SELECT MAX(inizio) FROM prj_sync_log")->fetchColumn(); $ult = $ult ? new DateTimeImmutable($ult, $utc) : null;
    $rich = impostazione('prj_richiesta', '');
    if ($rich !== '' && (!$ult || ($r = new DateTimeImmutable($rich, $utc)) > $ult)) return ['esegui' => $attesa($r ?? new DateTimeImmutable($rich, $utc)), 'motivo' => 'richiesto dalla pagina', 'origine' => 'richiesta'];
    $slot = null;   // ultimo orario passato (oggi o ieri)
    foreach ([0, 1] as $g) { foreach (array_filter(array_map('trim', explode(',', impostazione('prj_orari', PRJ_ORARI)))) as $o) {
        if (!preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $o, $m)) continue;
        $x = $ora->modify("-$g day")->setTime((int)$m[1], (int)$m[2]); if ($x <= $ora && (!$slot || $x > $slot)) $slot = $x; } if ($slot) break; }
    return ['esegui' => $slot && (!$ult || $ult < $slot) && $attesa($slot), 'motivo' => $slot ? 'giro delle ' . $slot->format('H:i') . ($riserva ? ' (agente di riserva)' : '') : '', 'origine' => $riserva ? 'riserva' : 'orario'];
}
function prj_token_ok(string $t): bool { $h = impostazione('prj_sync_token', ''); return $t !== '' && $h !== '' && hash_equals($h, hash('sha256', $t)); }
function prj_nome(string $f): string { return strtolower(preg_replace('/\.dbf$/i', '', basename($f))); }

/** Inventario mandato dall'agente: aggiorna l'elenco delle tabelle e risponde con quelle da sincronizzare. */
function prj_inventario(array $in): array
{
    $pdo = db(); $ora = gmdate('Y-m-d H:i:s');
    $orig = in_array($in['origine'] ?? '', ['orario', 'richiesta', 'manuale', 'riserva'], true) ? $in['origine'] : 'manuale';
    $chi = $orig === 'richiesta' ? impostazione('prj_richiesta_da', '') : '';
    $pdo->prepare('INSERT INTO prj_sync_log (inizio, agente, versione, ip, origine, richiesto_da) VALUES (UTC_TIMESTAMP(), ?, ?, ?, ?, ?)')->execute([mb_substr((string)($in['agente'] ?? ''), 0, 80), mb_substr((string)($in['versione'] ?? ''), 0, 20), ip_client(), $orig, $chi]);
    $run = (int)$pdo->lastInsertId(); prj_contatto((string)($in['agente'] ?? ''));
    $ins = $pdo->prepare('INSERT INTO prj_sync_tab (tabella, file, attiva, dimensione, modificato, righe_project, campi, visto, chiave) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE file = VALUES(file), dimensione = VALUES(dimensione), modificato = VALUES(modificato), righe_project = VALUES(righe_project), campi = VALUES(campi), visto = VALUES(visto)');
    foreach ((array)($in['tabelle'] ?? []) as $t) {
        $n = prj_nome((string)($t['file'] ?? '')); if ($n === '' || str_contains($n, '_dup')) continue;
        if (!empty($t['errore'])) {   // file presente ma illeggibile: resta nell'elenco con l'errore, la copia non cambia
            $pdo->prepare('UPDATE prj_sync_tab SET visto = ?, errore = ? WHERE tabella = ?')->execute([$ora, mb_substr('file illeggibile: ' . $t['errore'], 0, 500), $n]);
            prj_anomalia('errore', "Tabella $n: il file non si riesce a leggere (" . mb_substr((string)$t['errore'], 0, 300) . '). La copia resta com\'era.', 'errore', ['run' => $run, 'tabella' => $n, 'chiave' => "inv$run$n"]); continue; }
        $dim = (int)($t['dimensione'] ?? 0);
        // v251: struttura cambiata (campi aggiunti, tolti o di tipo/lunghezza diversa) o tabella nuova: avviso agli amministratori
        $prec = $pdo->prepare('SELECT campi FROM prj_sync_tab WHERE tabella = ?'); $prec->execute([$n]); $vec = $prec->fetchColumn(); $nuovi = (array)($t['campi'] ?? []);
        if ($vec === false) { if ($pdo->query('SELECT COUNT(*) FROM prj_sync_tab')->fetchColumn()) prj_anomalia('tabella_nuova', "In Project è comparsa la tabella $n (" . count($nuovi) . ' campi, ' . (int)($t['righe'] ?? 0) . ' righe). Resta fuori dalle importazioni finché non la si usa.', 'avviso', ['run' => $run, 'tabella' => $n, 'chiave' => 'nuova' . $n]); }
        elseif (($V = json_decode((string)$vec, true)) && $nuovi && json_encode($V) !== json_encode($nuovi)) {
            $a = []; foreach ($V as $c) $a[$c[0]] = implode(' ', array_slice($c, 1)); $b = []; foreach ($nuovi as $c) $b[$c[0]] = implode(' ', array_slice($c, 1));
            $agg = array_keys(array_diff_key($b, $a)); $tol = array_keys(array_diff_key($a, $b)); $cam = array_keys(array_filter(array_intersect_key($b, $a), fn($v, $k) => $a[$k] !== $v, ARRAY_FILTER_USE_BOTH));
            if ($agg || $tol || $cam) prj_anomalia('struttura', "Tabella $n: " . implode('; ', array_filter([$agg ? 'campi aggiunti ' . implode(', ', $agg) : '', $tol ? 'campi tolti ' . implode(', ', $tol) : '', $cam ? 'campi cambiati ' . implode(', ', array_map(fn($k) => "$k ({$a[$k]} → {$b[$k]})", $cam)) : ''])) . '. La copia segue Project; se un campo usato dalle importazioni è tolto o cambiato, le importazioni vanno controllate.', 'avviso', ['run' => $run, 'tabella' => $n, 'chiave' => 'str' . $n . md5(json_encode($nuovi))]);
        }
        $ins->execute([$n, mb_substr((string)$t['file'], 0, 80), in_array($n, PRJ_SEMPRE, true) || $dim < PRJ_LIMITE_AUTO ? 1 : 0, $dim, !empty($t['modificato']) ? gmdate('Y-m-d H:i:s', (int)$t['modificato']) : null,
            (int)($t['righe'] ?? 0), json_encode($t['campi'] ?? [], JSON_UNESCAPED_UNICODE), $ora, PRJ_CHIAVI[$n] ?? '']);
    }
    $out = [];
    $sparite = [];
    if (!empty($in['tabelle'])) foreach ($pdo->query("SELECT tabella FROM prj_sync_tab WHERE attiva = 1 AND righe > 0 AND (visto IS NULL OR visto < " . $pdo->quote($ora) . ")")->fetchAll(PDO::FETCH_COLUMN) as $t) {   // con l'inventario vuoto (cartella non raggiungibile) l'errore è già del giro
        prj_anomalia('tabella_sparita', "La tabella $t non c'è più nella cartella di Project: la copia resta com'era.", 'avviso', ['run' => $run, 'tabella' => $t, 'chiave' => 'spar' . $t]); $sparite[] = $t; }
    if ($sparite) coll_avviso('project', 'Tabelle non più presenti in Project', count($sparite) . ' tabelle non ci sono più nella cartella di Project (' . implode(', ', array_slice($sparite, 0, 15)) . (count($sparite) > 15 ? '…' : '') . '): la copia resta com\'era. Se sono tante insieme, di solito l\'agente non ha visto tutta la cartella (rete o permessi).', 'spar' . md5(implode(',', $sparite)));
    $q = $pdo->prepare("SELECT tabella, file, chiave, righe FROM prj_sync_tab WHERE attiva = 1 AND visto = ? AND errore NOT LIKE 'file illeggibile%' ORDER BY dimensione"); $q->execute([$ora]);   // solo i file presenti in questo inventario
    $PJ = prj_proiezioni(); $ver = (string)($in['versione'] ?? '0');
    foreach ($q as $r) { $p = $PJ[$r['tabella']] ?? null; if ($p && version_compare($ver, $p['min'], '<')) continue;   // l'agente vecchio manderebbe tutta la tabella
        $out[] = ['tabella' => $r['tabella'], 'file' => $r['file'], 'chiave' => $r['chiave'], 'righeServer' => (int)$r['righe']] + ($p ? ['campi' => $p['campi'], 'filtro' => $p['filtro']] : []); }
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
    $run = (int)($in['run'] ?? 0);
    if ($run) {   // registro della tabella nel giro (una riga, sommata lotto per lotto)
        $d = $pdo->query("SELECT id FROM prj_sync_det WHERE run_id = $run AND tabella = " . $pdo->quote($tab))->fetchColumn();
        if (!$d) { $pdo->prepare('INSERT INTO prj_sync_det (run_id, tabella, creato) VALUES (?, ?, UTC_TIMESTAMP())')->execute([$run, $tab]); $d = (int)$pdo->lastInsertId(); }
        $pdo->prepare('UPDATE prj_sync_det SET nuovi = nuovi + ?, cambiati = cambiati + ?, eliminati = eliminati + ? WHERE id = ?')->execute([$n['nuovi'], $n['cambiati'], $n['eliminati'], $d]);
    }
    if (!empty($in['fine'])) {   // fine della tabella: conteggio, controlli e chiave usata
        $righe = (int)$pdo->query('SELECT COUNT(*) FROM prj_rec WHERE tabella = ' . $pdo->quote($tab) . ' AND eliminato IS NULL')->fetchColumn();
        $pdo->prepare("UPDATE prj_sync_tab SET righe = ?, chiave_usata = ?, sincronizzato = UTC_TIMESTAMP(), errore = '' WHERE tabella = ?")->execute([$righe, mb_substr((string)($in['chiaveUsata'] ?? ''), 0, 200), $tab]);
        $n['righe'] = $righe; $letti = (int)($in['letti'] ?? -1); $msg = []; $esito = 'ok';
        if ($letti >= 0 && $letti !== $righe) { $esito = 'anomalia'; $msg[] = "lette $letti righe, nella copia $righe";
            prj_anomalia('conteggio', "Tabella $tab: lette $letti righe in Project, nella copia ce ne sono $righe.", 'errore', ['run' => $run, 'tabella' => $tab, 'chiave' => "cnt$run$tab"]); }
        if ($run) { $el = (int)$pdo->query("SELECT eliminati FROM prj_sync_det WHERE run_id = $run AND tabella = " . $pdo->quote($tab))->fetchColumn();
            if ($el > 50 && $el > 0.2 * ($righe + $el)) { $esito = 'anomalia'; $msg[] = "$el righe eliminate";
                prj_anomalia('eliminazioni', "Tabella $tab: $el righe risultano eliminate in Project in un solo giro (" . round(100 * $el / ($righe + $el)) . '%). Le righe restano nella copia segnate come eliminate.', 'errore', ['run' => $run, 'tabella' => $tab, 'chiave' => "el$run$tab"]); }
            $pdo->prepare('UPDATE prj_sync_det SET letti = ?, righe_copia = ?, durata = ?, esito = ?, messaggio = ? WHERE run_id = ? AND tabella = ?')->execute([max(0, $letti), $righe, isset($in['durata']) ? round((float)$in['durata'], 1) : null, $esito, implode('; ', $msg), $run, $tab]);
            if ($esito !== 'ok') $pdo->prepare('UPDATE prj_sync_log SET anomalie = anomalie + 1 WHERE id = ?')->execute([$run]); }
    }
    if ($run) $pdo->prepare('UPDATE prj_sync_log SET nuovi = nuovi + ?, cambiati = cambiati + ?, eliminati = eliminati + ?, tabelle = tabelle + ?, letti = letti + ? WHERE id = ?')
        ->execute([$n['nuovi'], $n['cambiati'], $n['eliminati'], empty($in['fine']) ? 0 : 1, empty($in['fine']) ? 0 : max(0, (int)($in['letti'] ?? 0)), $run]);
    $pdo->commit();
    if (!empty($in['fine']) && $tab === 'docrig') { try { $n['storicoPrezzi'] = fp_da_docrig(); } catch (Throwable $e) { error_log('[fp] ' . $e->getMessage());
        prj_anomalia('errore', 'Storico dei prezzi d\'acquisto da docrig non aggiornato: ' . mb_substr($e->getMessage(), 0, 300), 'errore', ['run' => $run, 'tabella' => $tab, 'chiave' => "fp$run"]); } }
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
    $pdo = db(); $run = (int)($in['run'] ?? 0); $ag = (string)$pdo->query("SELECT agente FROM prj_sync_log WHERE id = $run")->fetchColumn();
    foreach ((array)($in['erroriTabelle'] ?? []) as $t => $e) { $t = prj_nome((string)$t); $e = mb_substr((string)$e, 0, 500);
        $pdo->prepare('UPDATE prj_sync_tab SET errore = ? WHERE tabella = ?')->execute([$e, $t]);
        $d = $pdo->query("SELECT id FROM prj_sync_det WHERE run_id = $run AND tabella = " . $pdo->quote($t))->fetchColumn();
        if ($d) $pdo->prepare("UPDATE prj_sync_det SET esito = 'errore', messaggio = ? WHERE id = ?")->execute([$e, $d]);
        else $pdo->prepare("INSERT INTO prj_sync_det (run_id, tabella, esito, messaggio, creato) VALUES (?, ?, 'errore', ?, UTC_TIMESTAMP())")->execute([$run, $t, $e]);
        prj_anomalia('errore', "Tabella $t: $e", 'errore', ['run' => $run, 'agente' => $ag, 'tabella' => $t, 'chiave' => "err$run$t"]); }
    $altri = array_filter((array)($in['errori'] ?? []), fn($e) => !preg_match('/^(\\S+): /', (string)$e, $m) || !isset(($in['erroriTabelle'] ?? [])[$m[1]]));
    foreach ($altri as $e) prj_anomalia('errore', mb_substr((string)$e, 0, 900), 'errore', ['run' => $run, 'agente' => $ag, 'chiave' => "gen$run" . md5((string)$e)]);
    $an = (int)$pdo->query("SELECT COUNT(*) FROM prj_sync_det WHERE run_id = $run AND esito <> 'ok'")->fetchColumn();
    $pdo->prepare('UPDATE prj_sync_log SET fine = UTC_TIMESTAMP(), esito = ?, messaggio = ?, anomalie = ?, registro = ? WHERE id = ?')->execute([empty($in['errori']) ? ($an ? 'con anomalie' : 'ok') : 'con errori',
        mb_substr(implode("\n", (array)($in['errori'] ?? [])), 0, 4000), $an, mb_substr((string)($in['registro'] ?? ''), -20000), $run]);
    return ['ok' => true];   // il registro resta archiviato (nessuna cancellazione automatica)
}
/** Stato per la pagina di amministrazione. */
function prj_stato(): array
{
    $pdo = db();
    $T = array_map(fn($r) => ['tabella' => $r['tabella'], 'file' => $r['file'], 'attiva' => (int)$r['attiva'], 'chiave' => $r['chiave'], 'chiaveUsata' => $r['chiave_usata'], 'dimensione' => (int)$r['dimensione'],
        'modificato' => $r['modificato'] ?? '', 'righeProject' => (int)$r['righe_project'], 'righe' => (int)$r['righe'], 'campi' => json_decode($r['campi'] ?? '[]', true) ?: [], 'sincronizzato' => $r['sincronizzato'] ?? '', 'errore' => $r['errore'], 'note' => $r['note']],
        $pdo->query('SELECT * FROM prj_sync_tab ORDER BY tabella')->fetchAll());
    $L = array_map(fn($r) => ['inizio' => $r['inizio'], 'fine' => $r['fine'] ?? '', 'agente' => $r['agente'], 'versione' => $r['versione'], 'tabelle' => (int)$r['tabelle'], 'nuovi' => (int)$r['nuovi'], 'cambiati' => (int)$r['cambiati'],
        'eliminati' => (int)$r['eliminati'], 'esito' => $r['esito'], 'messaggio' => $r['messaggio'] ?? '', 'ip' => $r['ip'] ?? '', 'id' => (int)$r['id'], 'origine' => $r['origine'] ?? '', 'richiestoDa' => $r['richiesto_da'] ?? '',
        'letti' => (int)($r['letti'] ?? 0), 'anomalie' => (int)($r['anomalie'] ?? 0)],
        $pdo->query('SELECT * FROM prj_sync_log ORDER BY id DESC LIMIT 30')->fetchAll());
    $A = tabella_esiste('prj_sync_anomalie') ? array_map('prj_anomalia_json', $pdo->query("SELECT * FROM prj_sync_anomalie WHERE vista_il IS NULL AND tipo <> 'richiesta' ORDER BY id DESC LIMIT 200")->fetchAll()) : [];
    return ['cartella' => impostazione('prj_cartella', ''), 'tabelle' => $T, 'corse' => $L, 'anomalie' => $A, 'tipiAnomalia' => PRJ_ANOMALIE, 'codice' => impostazione('prj_sync_token', '') !== '', 'versioneAgente' => PRJ_AGENTE_VERSIONE,
        'orari' => impostazione('prj_orari', PRJ_ORARI), 'contatti' => (object)(json_decode(impostazione('prj_contatti', '{}'), true) ?: []), 'principale' => impostazione('prj_principale', ''), 'agenti' => $pdo->query("SELECT agente, MAX(inizio) u FROM prj_sync_log WHERE agente <> '' GROUP BY agente ORDER BY u DESC")->fetchAll(PDO::FETCH_COLUMN), 'ip' => impostazione('prj_ip', ''), 'richiesta' => impostazione('prj_richiesta', ''),
        'totale' => (int)$pdo->query('SELECT COUNT(*) FROM prj_rec WHERE eliminato IS NULL')->fetchColumn()];
}
function prj_anomalia_json(array $r): array
{
    return ['id' => (int)$r['id'], 'quando' => $r['quando'], 'tipo' => $r['tipo'], 'livello' => $r['livello'], 'runId' => (int)($r['run_id'] ?? 0), 'agente' => $r['agente'], 'tabella' => $r['tabella'], 'messaggio' => $r['messaggio'],
        'vistaDa' => $r['vista_da'], 'vistaIl' => $r['vista_il'] ?? ''];
}
/** Registro archiviato con filtri: giri (con il dettaglio per tabella) e anomalie/eventi del periodo. */
function prj_registro(string $dal, string $al, string $tabella, bool $soloAnomalie): array
{
    $pdo = db(); $p = [$dal . ' 00:00:00', $al . ' 23:59:59'];
    $G = $pdo->prepare('SELECT * FROM prj_sync_log WHERE inizio BETWEEN ? AND ?' . ($soloAnomalie ? " AND esito <> 'ok'" : '') . ($tabella !== '' ? ' AND id IN (SELECT run_id FROM prj_sync_det WHERE tabella = ?)' : '') . ' ORDER BY id DESC LIMIT 500');
    $G->execute($tabella !== '' ? array_merge($p, [$tabella]) : $p); $G = $G->fetchAll();
    $D = [];
    if ($G) { $q = $pdo->query('SELECT * FROM prj_sync_det WHERE run_id IN (' . implode(',', array_map(fn($g) => (int)$g['id'], $G)) . ')' . ($tabella !== '' ? ' AND tabella = ' . $pdo->quote($tabella) : '') . ' ORDER BY id');
        foreach ($q as $d) if (!$soloAnomalie || $d['esito'] !== 'ok' || $tabella !== '') $D[(int)$d['run_id']][] = ['tabella' => $d['tabella'], 'letti' => (int)$d['letti'], 'nuovi' => (int)$d['nuovi'], 'cambiati' => (int)$d['cambiati'], 'eliminati' => (int)$d['eliminati'],
            'righeCopia' => (int)$d['righe_copia'], 'durata' => $d['durata'] === null ? null : (float)$d['durata'], 'esito' => $d['esito'], 'messaggio' => $d['messaggio']]; }
    $A = $pdo->prepare('SELECT * FROM prj_sync_anomalie WHERE quando BETWEEN ? AND ?' . ($tabella !== '' ? ' AND tabella = ?' : '') . ' ORDER BY id DESC LIMIT 1000'); $A->execute($tabella !== '' ? array_merge($p, [$tabella]) : $p);
    return ['giri' => array_map(fn($g) => ['id' => (int)$g['id'], 'inizio' => $g['inizio'], 'fine' => $g['fine'] ?? '', 'agente' => $g['agente'], 'versione' => $g['versione'], 'ip' => $g['ip'] ?? '', 'origine' => $g['origine'] ?? '',
        'richiestoDa' => $g['richiesto_da'] ?? '', 'tabelle' => (int)$g['tabelle'], 'letti' => (int)($g['letti'] ?? 0), 'nuovi' => (int)$g['nuovi'], 'cambiati' => (int)$g['cambiati'], 'eliminati' => (int)$g['eliminati'], 'anomalie' => (int)($g['anomalie'] ?? 0),
        'esito' => $g['esito'], 'messaggio' => $g['messaggio'] ?? '', 'registro' => $g['registro'] ?? '', 'dettaglio' => $D[(int)$g['id']] ?? []], $G), 'anomalie' => array_map('prj_anomalia_json', $A->fetchAll())];
}
