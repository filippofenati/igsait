<?php
/**
 * Aggiornamento dei file del programma da remoto (usato da Claude per pubblicare le nuove versioni).
 * Protetto da una chiave segreta generata in Amministrazione → Aziende e divisioni (solo admin generale),
 * che si può disattivare in qualsiasi momento. Non tocca mai config.php, installato.lock, .htaccess e allegati.
 * Prima di sostituire un file ne salva una copia in allegati/backup_aggiornamenti/<data_ora>/.
 * Azione backup_db: copia completa del database in allegati/backup_db (ultime 10), da usare prima di ogni cambio dello schema.
 * v311: delle copie dei file sostituiti restano quelle degli ultimi AGG_BK_TENERE rilasci; azione pulisci_backup per applicare subito i due limiti.
 */
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

const AGG_BK_TENERE = 20;
/** v311: tiene solo le copie dei file degli ultimi $n rilasci (cartelle data_ora_xxxx in ordine di nome). */
function agg_pulisci_bk(string $BK, int $n): int
{
    $L = array_values(array_filter(glob("$BK/*", GLOB_ONLYDIR) ?: [], fn($d) => preg_match('/^\d{8}_\d{6}_[0-9a-f]{4}$/', basename($d)))); sort($L); $tolte = 0;
    foreach (array_slice($L, 0, max(0, count($L) - $n)) as $d) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        if (@rmdir($d)) $tolte++;
    }
    return $tolte;
}
function esci(array $d, int $code = 200): void { http_response_code($code); echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit; }
function agg_errore(string $m, int $code = 400): void { esci(['errore' => $m], $code); }

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') agg_errore('Usa POST.', 405);
if (!is_file(__DIR__ . '/config.php')) agg_errore('Programma non installato.', 503);
$cfg = require __DIR__ . '/config.php';
try {
    $pdo = new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $cfg['db_host'], (int)($cfg['db_port'] ?? 3306), $cfg['db_name']), $cfg['db_user'], $cfg['db_pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
} catch (Throwable $e) { agg_errore('Database non raggiungibile.', 503); }
$imp = function (string $k) use ($pdo): ?string { $st = $pdo->prepare('SELECT valore FROM impostazioni WHERE chiave = ?'); $st->execute([$k]); $v = $st->fetchColumn(); return $v === false ? null : (string)$v; };
$set = function (string $k, string $v) use ($pdo): void { $pdo->prepare('INSERT INTO impostazioni (chiave, valore) VALUES (?, ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)')->execute([$k, $v]); };
$log = function (string $az, string $det) use ($pdo): void { try { $pdo->prepare('INSERT INTO registro (utente, azione, dettaglio) VALUES (?, ?, ?)')->execute(['aggiornamento remoto', $az, mb_substr($det, 0, 255)]); } catch (Throwable $e) {} };

// blocco dopo 10 tentativi con chiave errata in un'ora
$err = array_values(array_filter(json_decode($imp('deploy_errori') ?? '[]', true) ?: [], fn($t) => $t > time() - 3600));
if (count($err) >= 10) agg_errore('Troppi tentativi con chiave errata: riprova tra un\'ora.', 429);
$raw = file_get_contents('php://input') ?: '';
$in = json_decode($raw, true);
if (!is_array($in)) agg_errore('Richiesta non valida (JSON).');
$chiave = (string)($_SERVER['HTTP_X_CHIAVE'] ?? ($in['chiave'] ?? ''));
$hash = $imp('deploy_hash');
if (!$hash || $chiave === '' || !password_verify($chiave, $hash)) {
    $err[] = time(); $set('deploy_errori', json_encode($err));
    agg_errore($hash ? 'Chiave non valida.' : 'Aggiornamento remoto non attivo: genera la chiave in Amministrazione → Aziende e divisioni.', 403);
}
// la chiave scade dopo 14 giorni senza uso: va rigenerata da Amministrazione
$rif = $imp('deploy_ultimo_uso') ?: ($imp('deploy_creata') ?: '');
if ($rif !== '' && strtotime($rif . ' UTC') < time() - 14 * 86400) {
    $pdo->exec("DELETE FROM impostazioni WHERE chiave = 'deploy_hash'");
    $log('deploy_scaduta', 'chiave di aggiornamento remoto scaduta (14 giorni senza uso): disattivata');
    agg_errore('Chiave scaduta (più di 14 giorni senza uso): generane una nuova in Amministrazione → Aziende e divisioni.', 403);
}
$set('deploy_ultimo_uso', gmdate('Y-m-d H:i:s'));
// avviso email agli amministratori generali, al massimo una volta l'ora
$avv = $imp('deploy_avviso') ?: '';
if ($avv === '' || strtotime($avv . ' UTC') < time() - 3600) {
    $set('deploy_avviso', gmdate('Y-m-d H:i:s'));
    try {
        if (!defined('PREVISTO')) define('PREVISTO', 1);
        require_once __DIR__ . '/lib/core.php';
        $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
        $testo = "La chiave di aggiornamento remoto del programma è stata usata ora (azione: " . (string)($in['azione'] ?? 'stato') . ", indirizzo $ip).\n\n"
            . "Se non è un aggiornamento che hai chiesto, disattiva subito la chiave in Amministrazione → Aziende e divisioni → Aggiornamento remoto.\n"
            . "Questo avviso arriva al massimo una volta l'ora.";
        foreach ($pdo->query("SELECT email FROM utenti WHERE ruolo = 'admin' AND attivo = 1 AND email <> ''")->fetchAll(PDO::FETCH_COLUMN) as $em)
            try { invia_email((string)$em, 'Aggiornamento remoto del programma in uso', $testo); } catch (Throwable $e) { $log('deploy_avviso_errore', $e->getMessage()); }
    } catch (Throwable $e) { $log('deploy_avviso_errore', $e->getMessage()); }
}

$ROOT = __DIR__;
$BK = rtrim((string)($cfg['cartella_allegati'] ?? ($ROOT . '/allegati')), '/') . '/backup_aggiornamenti';
/** Solo i file del programma: pagina, API, aggiornatore, risorse grafiche e librerie PHP. */
function percorso_ok(string $p): bool
{
    if (str_contains($p, '..') || str_starts_with($p, '/')) return false;
    if (in_array($p, ['config.php', 'config.sample.php', 'installato.lock', '.htaccess', 'lib/.htaccess'], true)) return false;
    return (bool)preg_match('#^(index\.html|api\.php|aggiorna\.php|install\.php|assets/[A-Za-z0-9_.-]+\.(js|css|jpg|jpeg|png|svg|ico|webp|woff2?)|lib/[A-Za-z0-9_-]+\.php|lib/modelli/[A-Za-z0-9_.-]+|app/(lingue/)?[A-Za-z0-9_-]+\.(html|js|css|json|png))$#', $p);
}
function elenco(string $root): array
{
    $L = ['index.html', 'api.php', 'aggiorna.php', 'install.php'];
    foreach (['assets', 'lib', 'lib/modelli', 'app', 'app/lingue'] as $d) foreach (glob("$root/$d/*") ?: [] as $f) if (is_file($f)) $L[] = $d . '/' . basename($f);
    $out = [];
    foreach ($L as $p) if (percorso_ok($p) && is_file("$root/$p")) $out[$p] = ['sha1' => sha1_file("$root/$p"), 'byte' => filesize("$root/$p"), 'modificato' => gmdate('Y-m-d H:i:s', filemtime("$root/$p"))];
    return $out;
}

$az = (string)($in['azione'] ?? 'stato');
switch ($az) {
case 'stato':
    esci(['ok' => true, 'php' => PHP_VERSION, 'schema' => $imp('schema'), 'db' => $pdo->query("SELECT VERSION() v, @@collation_connection cc, @@collation_server cs, @@collation_database cd")->fetch(), 'cifratura' => function_exists('openssl_cms_encrypt'), 'file' => elenco($ROOT)]);

case 'prova_codice':   // v308: dopo un rilascio, il programma dell'ambiente di prova si allinea (solo il codice, mai i dati della prova)
    if (!defined('PREVISTO')) define('PREVISTO', 1);
    require_once __DIR__ . '/lib/core.php';
    if (impostazione('prova_cfg', '') === '') esci(['ok' => true, 'file' => 0, 'nota' => 'ambiente di prova non configurato']);
    $dir = prova_cartella(); $n = prova_copia_codice($dir); prova_scrivi_config($dir); $log('prova_codice', "$n file"); esci(['ok' => true, 'file' => $n]);

case 'prova_errori':   // v338: ultimi errori registrati nell'ambiente di prova e schema (sola lettura del database di prova)
    if (!defined('PREVISTO')) define('PREVISTO', 1); require_once __DIR__ . '/lib/core.php';
    $P = prova_db_lettura(); if (!$P) esci(['ok' => false, 'nota' => 'database della prova non raggiungibile']);
    esci(['ok' => true, 'schema' => $P->query("SELECT valore FROM impostazioni WHERE chiave = 'schema_versione'")->fetchColumn(),
        'errori' => $P->query("SELECT ts, utente, dettaglio FROM registro WHERE azione = 'errore' ORDER BY id DESC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC)]);

case 'app_rilascio_carica':   // v312: pacchetto delle pagine dell'app (firmato fuori dal server) o APK, a pezzi
    if (!defined('PREVISTO')) define('PREVISTO', 1);
    require_once __DIR__ . '/lib/core.php';
    try { $r = appagg_carica($in); } catch (Throwable $e) { agg_errore($e->getMessage()); }
    if (!empty($r['pubblicato'])) $log('app_rilascio', ($in['tipo'] ?? '') . ' ' . ($in['versione'] ?? ''));
    esci($r);

case 'app_rilascio_stato':
    if (!defined('PREVISTO')) define('PREVISTO', 1);
    require_once __DIR__ . '/lib/core.php';
    esci(['stato' => appagg_stato(), 'info' => appagg_info()]);

case 'manuale_carica':   // v315: manuale illustrato (HTML con immagini), a pezzi
    if (!defined('PREVISTO')) define('PREVISTO', 1);
    require_once __DIR__ . '/lib/core.php';
    try { esci(man_carica($in)); } catch (Throwable $e) { agg_errore($e->getMessage()); }

case 'col_sincronizza':   // v315: assegnazioni del collaudo uguali in produzione e in prova
    if (!defined('PREVISTO')) define('PREVISTO', 1);
    require_once __DIR__ . '/lib/core.php'; aggiorna_schema();
    esci(col_sincronizza_assegnazioni());

case 'col_segnalazioni':   // v313: segnalazioni sul programma (produzione e prova) per chi fa i rilasci; con aggiorna = {uuid, db, stato, risposta, risoltaIn} le aggiorna
    if (!defined('PREVISTO')) define('PREVISTO', 1);
    require_once __DIR__ . '/lib/core.php'; aggiorna_schema();
    if (!empty($in['aggiorna'])) { $GLOBALS['APP_CTX'] = ['az' => 1, 'u' => ['username' => 'aggiornamento']]; col_aggiorna((array)$in['aggiorna'], (string)($in['chi'] ?? 'Claude (rilasci)')); esci(['ok' => true]); }
    $R = col_elenco(['stato' => (string)($in['stato'] ?? ''), 'aperte' => !empty($in['aperte']), 'conProva' => true]);
    esci(['ok' => true] + $R);

case 'pulisci_backup':   // v311: applica subito i limiti (database: ultime 10 copie; file: ultimi 20 rilasci)
    require_once __DIR__ . '/lib/backup_db.php';
    $dirDb = dirname($BK) . '/backup_db'; $L = glob("$dirDb/db_*.sql.gz*") ?: []; sort($L); $tolti = 0;
    foreach (array_slice($L, 0, max(0, count($L) - BACKUP_DB_TENERE)) as $v) if (@unlink($v)) $tolti++;
    $tb = agg_pulisci_bk($BK, AGG_BK_TENERE); $log('pulisci_backup', "database $tolti, rilasci $tb");
    esci(['ok' => true, 'databaseTolti' => $tolti, 'rilasciTolti' => $tb, 'databaseRestano' => count(glob("$dirDb/db_*.sql.gz*") ?: []), 'rilasciRestano' => count(glob("$BK/*", GLOB_ONLYDIR) ?: [])]);

case 'prova_spazio':   // v310: spazio occupato da prova e produzione (solo numeri)
    if (!defined('PREVISTO')) define('PREVISTO', 1);
    require_once __DIR__ . '/lib/core.php';
    esci(prova_spazio());

case 'prova_allegati_svuota':   // v310: toglie dalla prova la copia degli allegati (solo nella cartella della prova)
    if (!defined('PREVISTO')) define('PREVISTO', 1);
    require_once __DIR__ . '/lib/core.php';
    if (impostazione('prova_cfg', '') === '') agg_errore('Ambiente di prova non configurato.');
    $r = prova_allegati_svuota(20); if ($r['finito']) $log('prova_allegati_svuota', 'fine'); esci($r);

case 'leggi':
    $p = (string)($in['percorso'] ?? '');
    if (!percorso_ok($p) || !is_file("$ROOT/$p")) agg_errore("File non leggibile: $p");
    esci(['ok' => true, 'percorso' => $p, 'sha1' => sha1_file("$ROOT/$p"), 'base64' => base64_encode((string)file_get_contents("$ROOT/$p"))]);

case 'scrivi':
    $F = $in['file'] ?? null;
    if (!is_array($F) || !$F) agg_errore('Nessun file.');
    $dati = [];
    foreach ($F as $p => $b64) {
        $p = (string)$p;
        if (!percorso_ok($p)) agg_errore("Percorso non consentito: $p");
        $c = base64_decode((string)$b64, true);
        if ($c === false || $c === '') agg_errore("Contenuto non valido: $p");
        if (isset($in['sha1'][$p]) && sha1($c) !== $in['sha1'][$p]) agg_errore("File arrivato incompleto: $p");
        $dati[$p] = $c;
    }
    $ts = gmdate('Ymd_His') . '_' . bin2hex(random_bytes(2));
    $dir = "$BK/$ts";
    if (!is_dir($dir) && !@mkdir($dir, 0750, true)) agg_errore('Impossibile creare la cartella di backup.', 500);
    if (!is_file("$BK/.htaccess")) @file_put_contents("$BK/.htaccess", "Require all denied\n");
    $nuovi = [];
    foreach ($dati as $p => $c) {   // copia di sicurezza di tutti i file prima di sostituirne anche uno
        if (is_file("$ROOT/$p")) { @mkdir(dirname("$dir/$p"), 0750, true); if (!@copy("$ROOT/$p", "$dir/$p")) agg_errore("Backup non riuscito: $p", 500); }
        else $nuovi[] = $p;
    }
    file_put_contents("$dir/_nuovi.json", json_encode($nuovi));
    agg_pulisci_bk($BK, AGG_BK_TENERE);   // v311: solo gli ultimi rilasci
    $scritti = [];
    foreach ($dati as $p => $c) {
        @mkdir(dirname("$ROOT/$p"), 0755, true);
        $tmp = "$ROOT/$p.tmp_" . bin2hex(random_bytes(3));
        if (@file_put_contents($tmp, $c) !== strlen($c) || !@rename($tmp, "$ROOT/$p")) { @unlink($tmp); agg_errore("Scrittura non riuscita: $p (file già scritti: " . implode(', ', $scritti) . "; backup $ts)", 500); }
        @chmod("$ROOT/$p", 0644);
        $scritti[] = $p;
    }
    if (function_exists('opcache_reset')) @opcache_reset();
    $log('aggiornamento_file', "backup $ts: " . implode(', ', $scritti));
    esci(['ok' => true, 'backup' => $ts, 'scritti' => $scritti]);

case 'backup_db':
    // copia completa del database (struttura e dati) compressa, in allegati/backup_db; restano le ultime 30
    require_once __DIR__ . '/lib/backup_db.php';
    try { $r = backup_db_esegui($pdo, dirname($BK) . '/backup_db', (string)($imp('schema') ?? ''), (string)($in['nota'] ?? '')); }
    catch (Throwable $e) { agg_errore($e->getMessage(), 500); }
    $log('backup_database', "{$r['file']}: {$r['tabelle']} tabelle, {$r['righe']} righe");
    esci(['ok' => true] + $r);

case 'por_abbina_certi':   // v361: abbinamenti certi tra articoli e codici del portale del fornitore (prima l'elenco, poi applica = 1)
    define('PREVISTO', 1);
    require_once __DIR__ . '/lib/core.php';
    esci(['ok' => true] + por_abbina_certi((int)($in['portale'] ?? 0), !empty($in['applica']), !empty($in['tutti'])));

case 'integrita':
    // controllo integrità: solo conteggi e numeri identificativi (nessun dato personale)
    define('PREVISTO', 1);
    require_once __DIR__ . '/lib/core.php';
    $R = controlli_integrita(false);
    esci(['ok' => true, 'controlli' => $R, 'totale' => array_sum(array_column($R, 'n'))]);

case 'app_diagnosi':
    // app degli operai: telefoni attivati (senza token), timbrature dall'app, ultimi errori del server sulle chiamate app_
    esci(['ok' => true, 'dispositivi' => $pdo->query("SELECT id, dipendente_id, piattaforma, versione, creato, ultimo_accesso, revocato, revocato_da FROM app_dispositivi ORDER BY id DESC LIMIT 20")->fetchAll(),
        'timbrature' => $pdo->query("SELECT id, dipendente_id, cantiere_id, tipo, quando, esito, registrata FROM str_timbrature WHERE origine = 'app' ORDER BY id DESC LIMIT 20")->fetchAll(),
        'errori' => $pdo->query("SELECT ts, utente, LEFT(dettaglio, 300) d FROM registro WHERE azione = 'errore' AND (dettaglio LIKE 'app\\_%' OR ts > UTC_TIMESTAMP() - INTERVAL 1 DAY) ORDER BY id DESC LIMIT 20")->fetchAll(),
        'registro' => $pdo->query("SELECT ts, utente, azione, LEFT(dettaglio, 120) d FROM registro WHERE azione LIKE 'app\\_%' OR azione LIKE 'anomalia%' ORDER BY id DESC LIMIT 15")->fetchAll(),
        'cittadinanze' => $pdo->query("SELECT t.id, t.azienda_id, t.valore, COUNT(d.id) n FROM str_tabelle t LEFT JOIN dipendenti d ON d.cittadinanza_id = t.id AND d.stato = 'in_forza' WHERE t.tipo = 'cittadinanza' GROUP BY t.id ORDER BY n DESC")->fetchAll(),
        'conteggi' => $pdo->query("SELECT (SELECT COUNT(*) FROM dipendenti WHERE utente_id IS NOT NULL) dip_utente, (SELECT COUNT(*) FROM dipendenti WHERE stato = 'in_forza') in_forza,
            (SELECT GROUP_CONCAT(CONCAT(ruolo, ':', n)) FROM (SELECT ruolo, COUNT(*) n FROM utenti_accessi GROUP BY ruolo) x) ruoli, (SELECT COUNT(*) FROM dipendenti WHERE email <> '') con_email")->fetch(),
        'utentiApp' => $pdo->query("SELECT u.username, u.attivo, u.ultimo_accesso, a.ruolo, (SELECT GROUP_CONCAT(x.ruolo) FROM utenti_accessi x WHERE x.utente_id = u.id) tutti FROM utenti u JOIN utenti_accessi a ON a.utente_id = u.id WHERE a.ruolo IN ('caposquadra', 'operaio')")->fetchAll(),
        'squadre' => $pdo->query("SELECT s.id, s.data, s.stato, m.dipendente_id, m.ruoli FROM v_str_prog_squadre s JOIN str_prog_membri m ON m.squadra_id = s.id WHERE m.dipendente_id IN (SELECT dipendente_id FROM app_dispositivi) AND s.data >= CURDATE() - INTERVAL 3 DAY ORDER BY s.data")->fetchAll()]);

case 'cpv_importa':
    // v265: vocabolario CPV 2008 (dati pubblici del regolamento CE 213/2008), righe [codice, descrizione in italiano]; aggiunge o aggiorna, non cancella
    $st = $pdo->prepare('INSERT INTO cpv (codice, descrizione) VALUES (?, ?) ON DUPLICATE KEY UPDATE descrizione = VALUES(descrizione)'); $n = 0;
    $pdo->beginTransaction(); foreach ((array)($in['righe'] ?? []) as $r) { $c = trim((string)($r[0] ?? '')); $d = trim((string)($r[1] ?? '')); if (!preg_match('/^\d{8}-\d$/', $c) || $d === '') continue; $st->execute([$c, mb_substr($d, 0, 400)]); $n++; } $pdo->commit();
    $log('cpv_importa', "$n codici"); esci(['ok' => true, 'caricati' => $n, 'totale' => (int)$pdo->query('SELECT COUNT(*) FROM cpv')->fetchColumn()]);

case 'archivio_stato':
    // v263: stato dell'indice della cartella 150_Cantieri (solo conteggi e registro delle scansioni, nessun nome di file)
    if (!$pdo->query("SHOW TABLES LIKE 'arc_giri'")->fetchColumn()) esci(['ok' => true, 'attivo' => false]);
    esci(['ok' => true, 'giri' => $pdo->query('SELECT id, inizio, fine, agente, versione, origine, tutto, ricevuti, eliminati, file, da_leggere, byte_letti, esito, LEFT(messaggio, 600) messaggio FROM arc_giri ORDER BY id DESC LIMIT 10')->fetchAll(),
        'file' => (int)$pdo->query('SELECT COUNT(*) FROM arc_posizioni')->fetchColumn(), 'impronte' => (int)$pdo->query('SELECT COUNT(*) FROM arc_file')->fetchColumn(),
        'cartelle' => (int)$pdo->query('SELECT COUNT(*) FROM arc_cartelle')->fetchColumn(), 'collegate' => (int)$pdo->query('SELECT COUNT(*) FROM arc_cartelle WHERE aq_id IS NOT NULL OR att_id IS NOT NULL')->fetchColumn(),
        'byte' => (int)$pdo->query('SELECT COALESCE(SUM(f.dimensione), 0) FROM arc_posizioni p JOIN arc_file f ON f.id = p.file_id')->fetchColumn(),
        'impostazioni' => $pdo->query("SELECT chiave, valore FROM impostazioni WHERE chiave LIKE 'arc\\_%'")->fetchAll(PDO::FETCH_KEY_PAIR),
        'contatti' => json_decode((string)$pdo->query("SELECT valore FROM impostazioni WHERE chiave = 'prj_contatti'")->fetchColumn(), true)]);

case 'ep_elenco':
    // v284: file della cartella 150 che sembrano elenchi prezzi, per accordo quadro e attuativo collegati (solo nomi, percorsi e dimensioni)
    if (!defined('PREVISTO')) define('PREVISTO', 1); require_once __DIR__ . '/lib/core.php'; aggiorna_schema();
    $az = (int)($in['azienda'] ?? 1); $out = [];
    foreach (['aq' => 'str_accordi_quadro', 'att' => 'str_attuativi'] as $t => $tab) foreach ($pdo->query("SELECT id, codice, codice_committente, descrizione, stato, listino_id" . ($t === 'att' ? ', aq_id' : ', NULL aq_id') . " FROM $tab WHERE azienda_id = $az")->fetchAll() as $k) {
        $F = ep_file($t, (int)$k['id']); if (!$F) continue; $out[] = ['tipo' => $t, 'id' => (int)$k['id'], 'codice' => $k['codice'], 'cc' => $k['codice_committente'], 'descrizione' => $k['descrizione'], 'stato' => $k['stato'], 'listino' => (int)$k['listino_id'], 'aq' => (int)$k['aq_id'],
            'file' => array_map(fn($f) => ['fileId' => $f['fileId'], 'file' => $f['file'], 'byte' => $f['byte'], 'modificato' => $f['modificato']], $F)]; }
    esci(['ok' => true, 'radice' => impostazione('arc_radice', ''), 'contratti' => $out]);
case 'ce_storico':
    // v292: centri di esercizio dallo storico contabilità (sigla per direzione di tronco) e assegnazione ai cantieri senza centro; chiesto da Filippo il 09/12/2026
    if (!defined('PREVISTO')) define('PREVISTO', 1); require_once __DIR__ . '/lib/core.php'; aggiorna_schema();
    try { esci(['ok' => true] + ce_storico_esegui((int)($in['azienda'] ?? 1), (array)($in['sigle'] ?? []), (string)($in['chi'] ?? 'aggiornamento'))); } catch (Throwable $e) { agg_errore($e->getMessage()); }
case 'txt_rileggi':
    // v318: rimette in coda i file in errore o non leggibili che l'agente 1.8.0 sa leggere (firme .p7m, Word/Excel 97-2003, PDF protetti, archivi).
    // Solo se l'agente che legge i testi è già alla 1.8.0; restano fuori i download incompleti e i file che bloccavano la lettura.
    $ag = explode('|', (string)($imp('txt_agente') ?? '')); $ver = $ag[1] ?? '';
    if (version_compare($ver ?: '0', '1.8.0', '<')) agg_errore("L'agente che legge i testi è alla versione " . ($ver ?: 'sconosciuta') . ': installa prima la 1.8.0.');
    $w = "stato IN ('errore', 'non_leggibile') AND errore NOT LIKE '%crdownload%' AND errore NOT LIKE '%bloccat%'";
    $n = (int)$pdo->query("SELECT COUNT(*) FROM arc_testi WHERE $w")->fetchColumn();
    if (!empty($in['esegui'])) { $pdo->exec("DELETE FROM arc_testi WHERE $w"); $set('txt_consegne', '{}'); $log('txt_rileggi', "$n file rimessi in coda (agente {$ag[0]} $ver)"); }
    esci(['ok' => true, 'agente' => $ag[0] ?? '', 'versione' => $ver, 'file' => $n, 'eseguito' => !empty($in['esegui'])]);

case 'txt_estratti':
    // v323: riepilogo delle informazioni estratte dai testi (solo conteggi per tipo, stato e campo; nessun testo)
    esci(['ok' => true, 'tipi' => $pdo->query("SELECT tipo, stato, COUNT(*) n, COUNT(DISTINCT COALESCE(att_id, aq_id)) contratti FROM arc_estratti GROUP BY tipo, stato ORDER BY tipo, stato")->fetchAll(),
        'campi' => $pdo->query("SELECT JSON_UNQUOTE(JSON_EXTRACT(dati, '$.campo')) campo, COUNT(*) n FROM arc_estratti WHERE tipo = 'campo' GROUP BY campo")->fetchAll(),
        'eventi' => $pdo->query("SELECT JSON_UNQUOTE(JSON_EXTRACT(dati, '$.evento')) evento, COUNT(*) n FROM arc_estratti WHERE tipo = 'evento' GROUP BY evento")->fetchAll(),
        'origini' => $pdo->query("SELECT origine, COUNT(*) n FROM arc_estratti GROUP BY origine")->fetchAll()]);

case 'txt_errori':
    // v318: file in errore nella lettura dei testi, raggruppati per causa ed estensione (solo lettura, con 3 esempi di percorso per gruppo)
    if (!defined('PREVISTO')) define('PREVISTO', 1); require_once __DIR__ . '/lib/core.php';
    $G = [];
    foreach ($pdo->query("SELECT t.file_id, t.errore, t.letto, f.dimensione, (SELECT p.nome FROM arc_posizioni p WHERE p.file_id = t.file_id ORDER BY p.id LIMIT 1) nome,
        (SELECT p.cartella_id FROM arc_posizioni p WHERE p.file_id = t.file_id ORDER BY p.id LIMIT 1) cart FROM arc_testi t JOIN arc_file f ON f.id = t.file_id WHERE t.stato IN ('errore', 'non_leggibile')") as $r) {
        $ext = strtolower(pathinfo((string)$r['nome'], PATHINFO_EXTENSION));
        $causa = preg_replace('/\d{2,}/', 'N', mb_substr(trim((string)$r['errore']), 0, 140)); $k = $causa . ' | ' . $ext;
        $G[$k] = $G[$k] ?? ['causa' => $causa, 'ext' => $ext, 'n' => 0, 'byte' => 0, 'esempi' => []];
        $G[$k]['n']++; $G[$k]['byte'] += (int)$r['dimensione'];
        if (count($G[$k]['esempi']) < 3) $G[$k]['esempi'][] = ['percorso' => arc_percorso((int)$r['cart']) . '\\' . $r['nome'], 'byte' => (int)$r['dimensione'], 'letto' => $r['letto']];
    }
    usort($G, fn($a, $b) => $b['n'] <=> $a['n']);
    esci(['ok' => true, 'gruppi' => array_values($G)]);

case 'txt_stato':
    // v300: avanzamento della lettura dei testi (anche OCR) dell'archivio, per controllo
    if (!defined('PREVISTO')) define('PREVISTO', 1); require_once __DIR__ . '/lib/core.php';
    esci(['ok' => true, 'stati' => $pdo->query('SELECT stato, metodo, COUNT(*) n, SUM(pagine) pagine, SUM(caratteri) caratteri FROM arc_testi GROUP BY stato, metodo ORDER BY stato, metodo')->fetchAll(),
        'da_leggere' => function_exists('txt_da_leggere') ? txt_da_leggere() : null, 'ultimi' => $pdo->query('SELECT stato, metodo, letto FROM arc_testi ORDER BY letto DESC LIMIT 3')->fetchAll(),
        'per_giorno' => $pdo->query('SELECT DATE(letto) g, COUNT(*) n FROM arc_testi GROUP BY DATE(letto) ORDER BY g DESC LIMIT 5')->fetchAll(), 'estratti' => (int)$pdo->query('SELECT COUNT(*) FROM arc_estratti')->fetchColumn(),
        'ordine' => !empty($in['ordine']) ? array_map(function ($x) use ($pdo) { $f = $pdo->query('SELECT dimensione FROM arc_file WHERE id = ' . (int)$x['id'])->fetchColumn(); return $x + ['byte' => (int)$f]; }, array_slice(txt_ordine(60)['file'], 0, 15)) : null,
        'anomalie' => tabella_esiste('prj_sync_anomalie') ? $pdo->query('SELECT quando, tipo, livello, agente, messaggio FROM prj_sync_anomalie ORDER BY id DESC LIMIT 12')->fetchAll() : [],
        'impostazioni' => $pdo->query("SELECT chiave, valore FROM impostazioni WHERE chiave IN ('txt_attivo', 'txt_ocr', 'txt_sezioni', 'txt_ultimo_ordine', 'txt_ultimo_lotto', 'txt_consegne')")->fetchAll(PDO::FETCH_KEY_PAIR)]);
case 'segn_doc_leggi':
    // v296: documento del Disciplinare segnaletica (allegati str_segn, solo questi) per ricavare le figure dei cartelli
    if (!defined('PREVISTO')) define('PREVISTO', 1); require_once __DIR__ . '/lib/core.php';
    $st = $pdo->prepare("SELECT nome, file FROM allegati WHERE id = ? AND tipo = 'str_segn'"); $st->execute([(int)($in['id'] ?? 0)]); $x = $st->fetch();
    if (!$x) { $L = $pdo->query("SELECT id, ref_id, nome, dimensione FROM allegati WHERE tipo = 'str_segn' ORDER BY id")->fetchAll(); esci(['ok' => true, 'elenco' => $L]); }
    $f = cartella_allegati() . '/' . $x['file']; if (!is_file($f)) agg_errore('File non trovato.');
    esci(['ok' => true, 'nome' => $x['nome'], 'base64' => base64_encode((string)file_get_contents($f))]);
case 'fornitori_crea':
    // v301: fornitori delle barriere mancanti in anagrafica (dati letti dai loro DDT nell'archivio della tracciabilità); OK di Filippo del 10/12/2026. Mai doppioni: si salta chi ha la stessa partita IVA
    if (!defined('PREVISTO')) define('PREVISTO', 1); require_once __DIR__ . '/lib/core.php'; aggiorna_schema();
    try {
        $az = (int)($in['azienda'] ?? 1); $chi = (string)($in['chi'] ?? 'aggiornamento'); $GLOBALS['APP_CTX'] = ['az' => $az, 'u' => ['username' => $chi]]; $pdo = db();
        $ref = (int)($in['divisioniCome'] ?? 0); $div = array_map('intval', $pdo->query('SELECT divisione_id FROM fornitori_divisioni WHERE fornitore_id = ' . $ref)->fetchAll(PDO::FETCH_COLUMN));
        $pdo->beginTransaction(); $o = [];
        foreach ((array)($in['fornitori'] ?? []) as $f) {
            $pi = preg_replace('/\D/', '', (string)($f['partita_iva'] ?? '')); if (strlen($pi) !== 11) agg_errore('Partita IVA non valida: ' . ($f['ragione_sociale'] ?? ''));
            $st = $pdo->prepare('SELECT id, ragione_sociale FROM fornitori WHERE azienda_id = ? AND (partita_iva = ? OR codice_fiscale = ?)'); $st->execute([$az, $pi, $pi]);
            if ($x = $st->fetch()) { $o[] = ['esiste' => (int)$x['id'], 'nome' => $x['ragione_sociale']]; continue; }
            $c = ['azienda_id' => $az, 'ragione_sociale' => (string)$f['ragione_sociale'], 'partita_iva' => $pi, 'codice_fiscale' => (string)($f['codice_fiscale'] ?? ''), 'indirizzo' => (string)($f['indirizzo'] ?? ''), 'cap' => (string)($f['cap'] ?? ''),
                'citta' => (string)($f['citta'] ?? ''), 'provincia' => (string)($f['provincia'] ?? ''), 'email' => (string)($f['email'] ?? ''), 'pec' => '', 'telefono' => (string)($f['telefono'] ?? ''), 'iban' => '', 'categorie' => (string)($f['categorie'] ?? ''),
                'note' => (string)($f['note'] ?? ''), 'attivo' => 1, 'aggiornato' => gmdate('Y-m-d H:i:s'), 'aggiornato_da' => $chi, 'tipi' => '', 'creato_da' => $chi];
            $pdo->prepare('INSERT INTO fornitori (' . implode(', ', array_keys($c)) . ', creato) VALUES (' . str_repeat('?, ', count($c)) . 'UTC_TIMESTAMP())')->execute(array_values($c));
            $id = (int)$pdo->lastInsertId(); foreach ($div as $d) $pdo->prepare('INSERT IGNORE INTO fornitori_divisioni (fornitore_id, divisione_id) VALUES (?, ?)')->execute([$id, $d]);
            $o[] = ['creato' => $id, 'nome' => $c['ragione_sociale']];
        }
        $pdo->commit(); esci(['ok' => true, 'fornitori' => $o]);
    } catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); agg_errore($e->getMessage()); }

case 'segn_articoli_crea':
    // v297: articoli della segnaletica (immagini dalle tavole del Disciplinare ASPI), abbinamenti e distinte degli schemi base; controllati da Filippo il 10/12/2026
    if (!defined('PREVISTO')) define('PREVISTO', 1); require_once __DIR__ . '/lib/core.php'; aggiorna_schema();
    try {
        $az = (int)($in['azienda'] ?? 1); $chi = (string)($in['chi'] ?? 'aggiornamento'); $GLOBALS['APP_CTX'] = ['az' => $az, 'u' => ['username' => $chi]]; $pdo = db();   // stessa connessione delle funzioni del programma
        $ref = $pdo->prepare('SELECT * FROM articoli WHERE azienda_id = ? AND codice = ?'); $ref->execute([$az, (string)($in['riferimento'] ?? '')]); $R = $ref->fetch(); if (!$R) agg_errore('Articolo di riferimento non trovato.');
        $div = array_map('intval', $pdo->query('SELECT divisione_id FROM articoli_divisioni WHERE articolo_id = ' . (int)$R['id'])->fetchAll(PDO::FETCH_COLUMN));
        $num = (int)$pdo->query("SELECT MAX(CAST(SUBSTRING(codice, 7) AS UNSIGNED)) FROM articoli WHERE azienda_id = $az AND codice REGEXP '^10\\.32\\.[0-9]{5}$'")->fetchColumn();
        $pdo->beginTransaction(); $ID = []; $creati = []; $esist = [];
        foreach ((array)($in['articoli'] ?? []) as $a) {
            $k = (string)$a['chiave'];
            if (!empty($a['codice'])) { $st = $pdo->prepare('SELECT id FROM articoli WHERE azienda_id = ? AND codice = ?'); $st->execute([$az, $a['codice']]); $id = (int)$st->fetchColumn(); if (!$id) agg_errore("Articolo {$a['codice']} non trovato.");
                $pdo->prepare('UPDATE articoli SET segnaletica = 1 WHERE id = ?')->execute([$id]); $ID[$k] = $id; $esist[] = $a['codice']; continue; }
            $st = $pdo->prepare('SELECT id, codice FROM articoli WHERE azienda_id = ? AND descrizione = ? AND segnaletica = 1'); $st->execute([$az, $a['descrizione']]);
            if ($x = $st->fetch()) { $ID[$k] = (int)$x['id']; $esist[] = $x['codice']; continue; }
            $cod = sprintf('10.32.%05d', ++$num);
            $pdo->prepare('INSERT INTO articoli (azienda_id, codice, descrizione, um, note, attivo, tipo_id, movimenta, segnaletica, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, 1, ?, ?, 1, UTC_TIMESTAMP(), ?)')
                ->execute([$az, $cod, $a['descrizione'], $a['um'] ?? 'n', (string)($a['note'] ?? ''), $R['tipo_id'], $R['movimenta'], $chi]);
            $id = (int)$pdo->lastInsertId(); $ID[$k] = $id; $creati[] = "$cod {$a['descrizione']}";
            foreach ($div as $d) $pdo->prepare('INSERT IGNORE INTO articoli_divisioni (articolo_id, divisione_id) VALUES (?, ?)')->execute([$id, $d]);
            if (!empty($a['png'])) { $bin = base64_decode((string)$a['png'], true); if ($bin === false || substr($bin, 0, 8) !== "\x89PNG\r\n\x1a\n") agg_errore("Immagine non valida: $k");
                $f = gmdate('Y') . '/' . bin2hex(random_bytes(16)) . '.dat'; @mkdir(cartella_allegati() . '/' . gmdate('Y'), 0750, true); file_put_contents(cartella_allegati() . '/' . $f, $bin);
                $pdo->prepare("INSERT INTO allegati (tipo, ref_id, nome, file, mime, dimensione, caricato_da, ordine, azienda_id, divisione_id) VALUES ('art_tecnica', ?, ?, ?, 'image/png', ?, ?, 0, ?, ?)")
                    ->execute(array_merge([$id, $cod . ' - figura dal Disciplinare ASPI rev. 03-2025.png', $f, strlen($bin), $chi], all_ctx('art_tecnica', $az))); }
        }
        $ins = $pdo->prepare('INSERT IGNORE INTO str_segn_elem_art (azienda_id, elemento, valore, schema_codice, articolo_id, quantita) VALUES (?, ?, ?, ?, ?, ?)'); $nab = 0;
        foreach ((array)($in['abbinamenti'] ?? []) as $m) { $aid = $ID[$m['articolo']] ?? 0; if (!$aid) agg_errore('Abbinamento senza articolo: ' . $m['articolo']);
            $ins->execute([$az, $m['elemento'], $m['valore'] ?? '', $m['schema'] ?? '', $aid, $m['quantita'] ?? 1]); $nab += $ins->rowCount(); }
        $D = [];
        foreach ($pdo->query("SELECT r.* FROM str_segn_righe r JOIN str_segn_doc d ON d.id = r.doc_id WHERE d.azienda_id = $az AND r.catena IS NOT NULL AND NOT EXISTS (SELECT 1 FROM str_segn_distinta x WHERE x.riga_id = r.id)")->fetchAll() as $r) {
            $P = sgm_proposta($az, $r); if (!$P) continue; $o = 0;
            foreach ($P as $aid => $q) $pdo->prepare('INSERT INTO str_segn_distinta (riga_id, articolo_id, quantita, ordine) VALUES (?, ?, ?, ?)')->execute([$r['id'], $aid, $q, $o++]);
            $D[] = $r['codice'] . ' (' . count($P) . ' articoli)'; }
        $pdo->commit();
        esci(['ok' => true, 'creati' => $creati, 'esistenti' => $esist, 'abbinamenti' => $nab, 'distinte' => $D]);
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); agg_errore($e->getMessage()); }
case 'ep_carica':
    // v284: listino di un contratto dalle voci lette dagli elenchi prezzi della cartella 150 (stessa funzione dell'importazione dalla scheda); chiesto da Filippo il 09/12/2026
    if (!defined('PREVISTO')) define('PREVISTO', 1); require_once __DIR__ . '/lib/core.php'; aggiorna_schema();
    try { $az = (int)($in['azienda'] ?? 1); $t = (string)($in['tipo'] ?? ''); $id = (int)($in['id'] ?? 0); if (!isset(STR_TABELLE[$t])) agg_errore('Tipo non valido.');
        $k = $pdo->query('SELECT id, committente_id FROM ' . STR_TABELLE[$t] . " WHERE id = $id AND azienda_id = $az")->fetch(); if (!$k) agg_errore('Contratto non trovato.');
        $r = str_importa_listino($az, ['codice' => (string)$in['codice'], 'nome' => (string)$in['nome'], 'committenteId' => (int)$k['committente_id'], 'ribasso' => (float)($in['ribasso'] ?? 0), 'note' => mb_substr((string)($in['note'] ?? ''), 0, 4000),
            'righe' => (array)($in['righe'] ?? []), 'collega' => [['tipo' => $t, 'id' => $id]], 'mantieniDescrizioni' => 1], (string)($in['chi'] ?? 'aggiornamento'));
        $pdo->prepare('INSERT INTO registro (utente, azione, dettaglio) VALUES (?, ?, ?)')->execute([(string)($in['chi'] ?? 'aggiornamento'), 'ep_importa', mb_substr("$t $id, listino {$in['codice']}: {$r['prezzi']} prezzi, {$r['voci_nuove']} voci nuove", 0, 255)]);
        esci(['ok' => true] + $r); } catch (Throwable $e) { agg_errore($e->getMessage()); }
case 'prestazioni':
    // v283: diagnosi delle prestazioni (senza dati personali): carico del server, query in corso, tempi, tabelle più grandi, richieste recenti più lente
    $R = ['ora' => gmdate('c'), 'load' => function_exists('sys_getloadavg') ? sys_getloadavg() : null, 'php' => PHP_VERSION, 'memoria' => memory_get_usage(true)];
    $t = microtime(true); $pdo->query('SELECT 1')->fetchColumn(); $R['sql_ms'] = round((microtime(true) - $t) * 1000, 1);
    try { $R['processi'] = array_map(fn($r) => ['id' => $r['Id'], 'cmd' => $r['Command'], 'tempo' => (int)$r['Time'], 'stato' => $r['State'], 'sql' => mb_substr(preg_replace('/\s+/', ' ', (string)$r['Info']), 0, 220)],
        array_values(array_filter($pdo->query('SHOW FULL PROCESSLIST')->fetchAll(), fn($r) => $r['Command'] !== 'Sleep'))); } catch (Throwable $e) { $R['processi'] = $e->getMessage(); }
    try { $R['tabelle'] = $pdo->query("SELECT table_name t, table_rows r, ROUND((data_length + index_length) / 1048576, 1) mb FROM information_schema.tables WHERE table_schema = DATABASE() ORDER BY data_length + index_length DESC LIMIT 15")->fetchAll(); } catch (Throwable $e) {}
    try { foreach (['Threads_connected', 'Threads_running', 'Slow_queries', 'Questions', 'Uptime', 'Innodb_row_lock_waits', 'Innodb_row_lock_time_avg', 'Created_tmp_disk_tables'] as $v) { $x = $pdo->query("SHOW GLOBAL STATUS LIKE '$v'")->fetch(); $R['stato'][$v] = $x['Value'] ?? null; } } catch (Throwable $e) {}
    try { $R['marcatori'] = $pdo->query("SELECT chiave, valore FROM impostazioni WHERE chiave IN ('str_eventi_giro', 'str_record_giro2', 'str_dip_stati_giorno', 'org_avvisi_giorno', 'sol_avvisi_giorno', 'cd_avvisi_giorno', 'flu_promemoria_giorno', 'arc_agente', 'prj_contatti')")->fetchAll(PDO::FETCH_KEY_PAIR);
        $R['registro_ora'] = $pdo->query("SELECT azione, COUNT(*) n FROM registro WHERE ts > UTC_TIMESTAMP() - INTERVAL 1 HOUR GROUP BY azione ORDER BY n DESC LIMIT 15")->fetchAll();
        $R['arc_ultima_ora'] = $pdo->query("SELECT COUNT(*) FROM arc_posizioni WHERE id > (SELECT MAX(id) - 100000 FROM arc_posizioni)")->fetchColumn(); } catch (Throwable $e) { $R['errDiag'] = $e->getMessage(); }
    $t = microtime(true); $x = 0; for ($i = 0; $i < 2000000; $i++) $x += $i % 7; $R['bench_ms'] = round((microtime(true) - $t) * 1000);   // prova di velocità della CPU (2 milioni di operazioni)
    $t = microtime(true); $j = json_encode(array_fill(0, 20000, ['a' => 'testo di prova', 'b' => 123.45, 'c' => null])); $R['json_ms'] = round((microtime(true) - $t) * 1000);
    $t = microtime(true); $pdo->query('SELECT COUNT(*) FROM arc_posizioni')->fetchColumn(); $R['sql_count_ms'] = round((microtime(true) - $t) * 1000);
    try { $R['cpu'] = @file_get_contents('/proc/loadavg') ?: null; $R['nproc'] = (int)@shell_exec('nproc 2>/dev/null') ?: null; } catch (Throwable $e) {}
    esci(['ok' => true] + $R);
case 'ia_diagnosi':
    // v279: diagnosi dell'IA senza segreti: ultime chiamate con l'errore, modelli impostati e modelli che la chiave può usare (elenco gratuito /v1/models)
    if (!defined('PREVISTO')) define('PREVISTO', 1); require_once __DIR__ . '/lib/core.php'; aggiorna_schema();
    $R = ['chiave' => impostazione('ia_chiave', '') !== '', 'workspace' => impostazione('ia_workspace', ''), 'config' => array_diff_key(ia_cfg(), ['chiave' => 1]), 'ultime' => $pdo->query('SELECT creato, punto, modello, esito, errore, durata_ms FROM ia_chiamate ORDER BY id DESC LIMIT 10')->fetchAll()];
    if ($R['chiave']) { $ch = curl_init('https://api.anthropic.com/v1/models?limit=100'); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_HTTPHEADER => ia_intestazioni(posta_decifra(impostazione('ia_chiave', '')))]);   // v332: con l'ID del workspace, se impostato
        $r = curl_exec($ch); $R['modelliHttp'] = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $R['modelliErrore'] = curl_error($ch); curl_close($ch); $j = is_string($r) ? json_decode($r, true) : null;
        $R['modelli'] = is_array($j['data'] ?? null) ? array_column($j['data'], 'id') : mb_substr((string)$r, 0, 300); }
    esci(['ok' => true] + $R);
case 'accesso_stato':   // v349: stato dell'accesso a due fattori, senza segreti né dati personali oltre al nome utente
    $R = [];
    // v349: stato dell'accesso a due fattori (senza segreti): obbligo, utenti con l'app abbinata, ultime azioni di accesso
    try { $R['accesso'] = ['due_fattori' => !empty($cfg['due_fattori']), 'totp_obbligo' => $imp('totp_obbligo') ?? 'no',
        'totp_abbinati' => (int)$pdo->query('SELECT COUNT(*) FROM utenti WHERE totp_attivo_dal IS NOT NULL')->fetchColumn(),
        'registro' => $pdo->query("SELECT ts, azione, utente FROM registro WHERE azione IN ('login', 'totp_obbligo', 'totp_attivato', 'totp_azzerato', 'totp_emergenza') ORDER BY id DESC LIMIT 8")->fetchAll()]; } catch (Throwable $e) { $R['accesso'] = ['errore' => $e->getMessage()]; }
    esci(['ok' => true] + $R);

case 'diagnosi':
    // stato di funzioni del programma, senza dati personali né segreti
    $R = [];
    foreach ($pdo->query("SELECT chiave, valore FROM impostazioni WHERE chiave LIKE 'posta\\_in%'")->fetchAll() as $r) {
        $j = json_decode($r['valore'], true) ?: [];
        $R['posta'][$r['chiave']] = ['indirizzo' => $j['indirizzo'] ?? '', 'server' => $j['server'] ?? '', 'porta' => $j['porta'] ?? '', 'attiva' => $j['attiva'] ?? 0, 'password' => !empty($j['password']),
            'ultimo' => $j['ultimo'] ?? '', 'esito' => $j['esito'] ?? '', 'importate' => $j['importate'] ?? 0];
    }
    try { $R['posta_arrivo'] = $pdo->query("SELECT stato, azienda_id, COUNT(*) n FROM posta_arrivo GROUP BY stato, azienda_id")->fetchAll(); } catch (Throwable $e) { $R['posta_arrivo'] = 'tabella non presente'; }
    $R['aziende'] = $pdo->query("SELECT a.id, a.nome, GROUP_CONCAT(d.codice) divisioni FROM aziende a LEFT JOIN divisioni d ON d.azienda_id = a.id AND d.attivo = 1 GROUP BY a.id")->fetchAll();
    foreach (['str_accordi_quadro', 'str_attuativi', 'str_odl', 'str_cantieri', 'str_listini', 'str_voci'] as $t) { try { $R['conteggi'][$t] = $pdo->query("SELECT azienda_id, COUNT(*) n FROM $t GROUP BY azienda_id")->fetchAll(); } catch (Throwable $e) {} }
    if (!empty($in['meteo'])) { if (!defined('PREVISTO')) define('PREVISTO', 1); require_once __DIR__ . '/lib/core.php'; $m = str_meteo(44.49, 11.34, gmdate('Y-m-d', time() - 86400 * 3)); unset($m['ore']); $R['meteo_prova'] = $m; }
    $R['richieste_email'] = $pdo->query("SELECT azienda_id, stato, COUNT(*) n FROM richieste_extra WHERE origine = 'email' GROUP BY azienda_id, stato")->fetchAll();
    $R['registro'] = $pdo->query("SELECT ts, azione, LEFT(dettaglio, 200) d FROM registro WHERE azione LIKE 'posta%' OR (azione = 'errore' AND dettaglio LIKE 'posta%') ORDER BY id DESC LIMIT 15")->fetchAll();
    esci(['ok' => true] + $R);

case 'storico_cont':
    // storico contabilità del committente: importazione a lotti dello stesso file che si carica dal gestionale (inizio, lotto, chiudi)
    if (!defined('PREVISTO')) define('PREVISTO', 1);
    require_once __DIR__ . '/lib/core.php';
    @set_time_limit(300);
    try {
        $f = (string)($in['fase'] ?? '');
        if ($f === 'inizio') esci(['ok' => true, 'id' => sto_importa_inizio((int)$in['azienda_id'], (int)$in['committente_id'], (string)($in['file'] ?? ''), (string)($in['impronta'] ?? ''), 'aggiornamento')]);
        if ($f === 'lotto') esci(['ok' => true, 'n' => sto_importa_lotto((int)$in['id'], (array)($in['rapportini'] ?? []), 'aggiornamento')]);
        if ($f === 'chiudi') esci(['ok' => true] + sto_importa_chiudi((int)$in['id']));
        esci(['ok' => false, 'errore' => 'fase non valida'], 400);
    } catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); esci(['ok' => false, 'errore' => mb_substr($e->getMessage(), 0, 400) . ' @' . basename($e->getFile()) . ':' . $e->getLine()], 500); }

case 'storico_giornate':
    // v245: giornate storiche provvisorie a lotti (fase lotto: rapportini con le giornate; fase svuota: cancella tutto)
    if (!defined('PREVISTO')) define('PREVISTO', 1);
    require_once __DIR__ . '/lib/core.php'; aggiorna_schema();
    @set_time_limit(300);
    try {
        $f = (string)($in['fase'] ?? ''); $az = (int)($in['azienda_id'] ?? 1);
        if ($f === 'lotto') { $r = stg_carica($az, (array)($in['rapportini'] ?? [])); $log('storico_giornate', $r['giornate'] . ' giornate'); esci(['ok' => true] + $r); }
        if ($f === 'svuota') esci(['ok' => true, 'cancellate' => stg_svuota($az)]);
        esci(['ok' => false, 'errore' => 'fase non valida'], 400);
    } catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); esci(['ok' => false, 'errore' => mb_substr($e->getMessage(), 0, 400) . ' @' . basename($e->getFile()) . ':' . $e->getLine()], 500); }

case 'importa_strade':
    // importazione dati della divisione Strade (elenco cantieri del gestionale o listino): stessa logica dell'importazione dal programma
    if (!defined('PREVISTO')) define('PREVISTO', 1);
    require_once __DIR__ . '/lib/core.php';
    $az = (int)($in['azienda_id'] ?? 0);
    $st = $pdo->prepare("SELECT 1 FROM divisioni WHERE azienda_id = ? AND codice = 'strade' AND attivo = 1"); $st->execute([$az]);
    if (!$st->fetch()) esci(['ok' => false, 'errore' => 'azienda senza divisione Strade'], 400);
    @set_time_limit(300);
    if (isset($in['risorse'])) { try { esci(['ok' => true, 'risultato' => sq_risorse_importa($az, (array)$in['risorse'], 'importazione elenco mezzi')]); }
        catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); esci(['ok' => false, 'errore' => mb_substr($e->getMessage(), 0, 400) . ' @' . basename($e->getFile()) . ':' . $e->getLine()], 500); } }
    if (isset($in['autostrade'])) { @set_time_limit(400); try { if ($in['autostrade'] === 'prova') { $R = [];
                foreach (array_merge(empty($in['solo']) ? SG_OVERPASS : [], (array)($in['altri'] ?? [])) as $u) { $t = microtime(true); $ch = curl_init(str_contains($u, '?') || !str_contains($u, 'interpreter') ? $u : $u . '?data=' . rawurlencode('[out:json][timeout:10];node(1);out;')); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => (int)($in['secondi'] ?? 8), CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_USERAGENT => 'IgsaFacility/1.0', CURLOPT_IPRESOLVE => !empty($in['ipv4']) ? CURL_IPRESOLVE_V4 : CURL_IPRESOLVE_WHATEVER]);
                    $x = curl_exec($ch); $R[$u] = ['http' => curl_getinfo($ch, CURLINFO_HTTP_CODE), 'errore' => curl_error($ch), 'byte' => is_string($x) ? strlen($x) : 0, 'inizio' => is_string($x) ? substr($x, 0, (int)($in['mostra'] ?? 80)) : '', 'secondi' => round(microtime(true) - $t, 1)]; curl_close($ch); }
                esci(['ok' => true, 'prove' => $R]); }
            $r = ['aggiorna' => $in['autostrade'] === 'aggiorna' ? sg_autostrade_aggiorna('aggiornamento') : null, 'cippi' => []];
            foreach ((array)($in['cippi'] ?? []) as $c) { $st = db()->prepare('SELECT id FROM str_autostrade WHERE codice = ?'); $st->execute([$c]); if ($id = (int)$st->fetchColumn()) $r['cippi'][$c] = sg_cippi_scarica($id, 'aggiornamento'); }
            esci(['ok' => true, 'risultato' => $r]); }
        catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); esci(['ok' => false, 'errore' => mb_substr($e->getMessage(), 0, 600)], 500); } }
    if (isset($in['segnaletica'])) { try { esci(['ok' => true, 'risultato' => sg_importa($az, (array)$in['segnaletica'], 'importazione schemi segnaletici')]); }
        catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); esci(['ok' => false, 'errore' => mb_substr($e->getMessage(), 0, 400) . ' @' . basename($e->getFile()) . ':' . $e->getLine()], 500); } }
    if (isset($in['formazione'])) { try { $F = (array)$in['formazione']; $cli = array_map('intval', (array)($F['committenti'] ?? []));   // v206: documenti della formazione interna (originali e traduzioni)
            esci(['ok' => true, 'risultato' => ['originali' => fi_originali_importa($az, $cli, (array)($F['originali'] ?? []), 'pubblicazione formazione'), 'generati' => empty($F['genera']) ? null : fi_genera($az, $cli, (array)($F['lingue'] ?? []), 'pubblicazione formazione')]]); }
        catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); esci(['ok' => false, 'errore' => mb_substr($e->getMessage(), 0, 400) . ' @' . basename($e->getFile()) . ':' . $e->getLine()], 500); } }
    if (isset($in['personale'])) { try { esci(['ok' => true, 'risultato' => str_personale_importa($az, (array)$in['personale'], 'aggiornamento')]); }
        catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); esci(['ok' => false, 'errore' => mb_substr($e->getMessage(), 0, 400) . ' @' . basename($e->getFile()) . ':' . $e->getLine()], 500); } }
    $r = isset($in['listino']) ? str_importa_listino($az, (array)$in['listino'], 'aggiornamento') : str_importa_righe($az, (array)($in['righe'] ?? []), 'aggiornamento');
    esci(['ok' => true, 'risultato' => $r]);

case 'analisi_unificazione':
    // sola lettura: dati per preparare l'unificazione delle anagrafiche (dipendenti da abbinare, sedi e clienti, codici dei cantieri)
    $R = [];
    $R['dip_fm'] = $pdo->query('SELECT id, azienda_id, nominativo, codice_fiscale, codice_project, attivo FROM v_dipendenti_facility')->fetchAll();
    $R['dip_str'] = $pdo->query('SELECT id, azienda_id, cognome, nome, codice_fiscale, codice_project, stato FROM v_dipendenti_strade')->fetchAll();
    $R['dest'] = $pdo->query('SELECT d.id, d.azienda_id, d.nome, d.citta, d.attivo, GROUP_CONCAT(DISTINCT k.cliente_id) clienti, COUNT(k.id) n_cant FROM destinazioni d LEFT JOIN cantieri k ON k.destinazione_id = d.id GROUP BY d.id')->fetchAll();
    $R['clienti'] = $pdo->query('SELECT id, azienda_id, ragione_sociale FROM clienti')->fetchAll();
    $R['cant_fm'] = $pdo->query('SELECT id, azienda_id, id_riga, nome, codice_project, cliente_id, destinazione_id FROM v_cantieri_facility')->fetchAll();
    $R['cant_str'] = $pdo->query('SELECT id, azienda_id, codice, codice_project FROM v_cantieri_strade')->fetchAll();
    $R['conteggi'] = [];
    foreach (['ruoli', 'permessi', 'utenti_programmi', 'tipi_allegato', 'attivita_extra', 'str_bt', 'str_bt_righe', 'str_rmag', 'str_rmag_righe', 'fornitori', 'articoli', 'mezzi', 'attrezzature', 'allegati', 'allegati_link', 'str_dip_doc', 'documenti_cliente', 'md_teste', 'contratti', 'preventivi', 'richieste_extra', 'rapportini', 'rda', 'str_prestazioni', 'segnalazioni', 'celle_manuali', 'str_timbrature', 'str_prest_righe', 'str_ore_scelte', 'costi_orari', 'costi_mensili', 'str_costi_orari'] as $t)
        { try { $R['conteggi'][$t] = (int)$pdo->query("SELECT COUNT(*) FROM $t")->fetchColumn(); } catch (Throwable $e) { $R['conteggi'][$t] = null; } }
    esci(['ok' => true] + $R);

case 'clienti_unisci':
    // unione di clienti doppi della stessa azienda: coppie [resta, da unire]; prima un backup del database
    if (!defined('PREVISTO')) define('PREVISTO', 1); require_once __DIR__ . '/lib/core.php';
    require_once __DIR__ . '/lib/backup_db.php';
    try { $bk = backup_db_esegui($pdo, dirname($BK) . '/backup_db', (string)($imp('schema') ?? ''), 'prima-unione-clienti'); } catch (Throwable $e) { agg_errore('Backup non riuscito: ' . $e->getMessage(), 500); }
    $out = [];
    foreach ((array)($in['ripara'] ?? []) as $c) $out[] = ['resta' => (int)$c[0], 'unito' => (int)$c[1], 'riparati' => clienti_rimappa_senza_vincolo($pdo, (int)$c[0], (int)$c[1])];
    foreach ((array)($in['coppie'] ?? []) as $c) { try { $out[] = ['resta' => (int)$c[0], 'unito' => (int)$c[1], 'spostati' => clienti_unisci($pdo, (int)$c[0], (int)$c[1], 'aggiornamento')]; } catch (Throwable $e) { $out[] = ['resta' => (int)$c[0], 'unito' => (int)$c[1], 'errore' => $e->getMessage()]; } }
    $log('clienti_unisci', json_encode($out));
    esci(['ok' => true, 'backup' => $bk['file'] ?? '', 'risultato' => $out]);

case 'age_credenziali':
    // credenziali del portale Autostrade (AGE): password cifrata nelle impostazioni, mai restituita
    if (!defined('PREVISTO')) define('PREVISTO', 1); require_once __DIR__ . '/lib/core.php'; require_once __DIR__ . '/lib/posta.php';
    age_credenziali_salva(trim((string)($in['utente'] ?? '')), (string)($in['password'] ?? ''));
    $log('age_credenziali', 'salvate'); esci(['ok' => true, 'utente' => impostazione('age_utente', '') !== '' ? 'impostato' : '', 'password' => impostazione('age_password', '') !== '' ? 'impostata' : '']);

case 'age_test':
    // prova dei servizi del portale usati dal programma (coordinate da km, oggetti vicini, cantieri SIV)
    if (!defined('PREVISTO')) define('PREVISTO', 1); require_once __DIR__ . '/lib/core.php';
    $R = [];
    try {
        foreach ((array)($in['km'] ?? []) as $k) $R['km'][] = [$k, age_km_coord((string)$k[0], (float)$k[1], (string)($k[2] ?? ''))];
        if (isset($in['vicino'])) $R['vicino'] = array_slice(age_vicino((float)$in['vicino'][0], (float)$in['vicino'][1], (int)($in['vicino'][2] ?? 300)), 0, 60);
        if (isset($in['siv'])) $R['siv'] = age_siv(...array_map('floatval', $in['siv']));
        if (isset($in['grezzo'])) $R['grezzo'] = age_json((string)$in['grezzo'][0], (array)$in['grezzo'][1], !empty($in['grezzo'][2]));
        if (isset($in['punti'])) $R['punti'] = age_punti((string)$in['punti'][0], (string)$in['punti'][1], (float)$in['punti'][2], isset($in['punti'][3]) ? (int)$in['punti'][3] : null, sg_parametri((int)($in['punti'][4] ?? 1)));
    } catch (Throwable $e) { $R['errore'] = $e->getMessage(); }
    esci(['ok' => true] + $R);

case 'personale_doc':
    // documenti del personale dalla cartella di rete: spazio sul server, blocchi del piano, codice temporaneo per il caricamento dal PC, avanzamento
    if (!defined('PREVISTO')) define('PREVISTO', 1); require_once __DIR__ . '/lib/core.php'; @set_time_limit(300); aggiorna_schema();
    $az = (int)($in['azienda'] ?? 1); $R = [];
    if (!empty($in['spazio'])) { $d = cartella_allegati(); $R['spazio'] = ['libero_gb' => round((float)@disk_free_space($d) / 1e9, 2), 'totale_gb' => round((float)@disk_total_space($d) / 1e9, 2),
        'post_max_size' => ini_get('post_max_size'), 'upload_max_filesize' => ini_get('upload_max_filesize'), 'allegati_mb' => round((float)db()->query('SELECT COALESCE(SUM(dimensione), 0) FROM allegati')->fetchColumn() / 1e6)]; }
    if (isset($in['piano'])) $R['piano'] = dip_doc_import_piano($az, (array)$in['piano'], 'importazione cartella personale');
    if (!empty($in['token'])) { $R['token'] = dip_doc_import_token((int)($in['giorni'] ?? 7)); $log('import_doc_token', "azienda $az"); }
    if (!empty($in['stato'])) $R['stato'] = db()->query('SELECT COUNT(*) file, SUM(caricato IS NOT NULL) caricati, COALESCE(SUM(dimensione), 0) byte, COALESCE(SUM(IF(caricato IS NULL, 0, dimensione)), 0) byte_caricati FROM import_file')->fetch();
    if (isset($in['mezzi'])) $R['mezzi'] = mz_import_piano($az, (array)$in['mezzi'], 'importazione cartella mezzi');
    if (!empty($in['stato_mezzi'])) $R['stato_mezzi'] = db()->query("SELECT COUNT(*) file, SUM(f.caricato IS NOT NULL) caricati, COALESCE(SUM(f.dimensione), 0) byte FROM import_file f LEFT JOIN documenti d ON d.id = f.doc_id WHERE f.all_tipo IS NOT NULL OR d.genere = 'mezzo'")->fetch();
    if (isset($in['personale'])) $R['personale'] = str_personale_importa($az, (array)$in['personale'], 'importazione da Project');
    esci(['ok' => true] + $R);

case 'project_stato':
    // collegamento Project: stato, ultimi giri con il registro, anomalie, contatti degli agenti (nessun codice)
    if (!defined('PREVISTO')) define('PREVISTO', 1); require_once __DIR__ . '/lib/core.php'; aggiorna_schema();
    $R = prj_stato(); $R['tabelle'] = array_values(array_filter($R['tabelle'], fn($t) => $t['attiva'] || $t['errore'])); foreach ($R['tabelle'] as &$t) unset($t['campi']); unset($t);
    $R['ultimi'] = db()->query('SELECT id, inizio, fine, agente, ip, origine, esito, tabelle, letti, nuovi, messaggio, RIGHT(COALESCE(registro, ""), 3000) registro FROM prj_sync_log ORDER BY id DESC LIMIT 5')->fetchAll(PDO::FETCH_ASSOC);
    $R['importazioni'] = tabella_esiste('prj_corse') ? db()->query('SELECT id, archivio, tipo, creato, creato_da, durata, riepilogo, esito, messaggio FROM prj_corse ORDER BY id DESC LIMIT 10')->fetchAll(PDO::FETCH_ASSOC) : [];
    $R['conteggi'] = ['aq' => (int)db()->query('SELECT COUNT(*) FROM str_accordi_quadro')->fetchColumn(), 'odl' => (int)db()->query('SELECT COUNT(*) FROM str_odl')->fetchColumn(), 'cantieri_prj' => (int)db()->query('SELECT COUNT(*) FROM cantieri WHERE codice_project IS NOT NULL')->fetchColumn(), 'cantieri_non_attivi' => (int)db()->query('SELECT COUNT(*) FROM v_cantieri_strade WHERE attivo = 0')->fetchColumn(), 'centri' => tabella_esiste('centri_costo') ? (int)db()->query('SELECT COUNT(*) FROM centri_costo')->fetchColumn() : 0];
    $R['contatti'] = json_decode(impostazione('prj_contatti', '{}'), true); $R['richiestaDa'] = impostazione('prj_richiesta_da', ''); $R['oraServer'] = gmdate('c');
    esci(['ok' => true] + $R);

case 'project_giro':
    // v331: chiede all'agente di Project un giro appena possibile (come «Giro adesso» nella pagina; l'agente controlla ogni 15 minuti)
    if (!defined('PREVISTO')) define('PREVISTO', 1); require_once __DIR__ . '/lib/core.php';
    // un giro rimasto aperto da un agente che non si collega più da 30 minuti (PC spento a metà giro) si chiude come interrotto, altrimenti blocca i giri per 3 ore
    $C = json_decode(impostazione('prj_contatti', '{}'), true) ?: []; $chiusi = 0;
    foreach (db()->query('SELECT id, agente FROM prj_sync_log WHERE fine IS NULL')->fetchAll() as $g) if (($C[$g['agente']] ?? 0) < time() - 1800) {
        db()->prepare("UPDATE prj_sync_log SET fine = UTC_TIMESTAMP(), esito = 'interrotto', messaggio = 'agente non più collegato durante il giro' WHERE id = ?")->execute([$g['id']]); $chiusi++; }
    $t = gmdate('Y-m-d H:i:s'); foreach (['prj_richiesta' => $t, 'prj_richiesta_da' => 'aggiornamento'] as $k => $v) db()->prepare('INSERT INTO impostazioni (chiave, valore) VALUES (?, ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)')->execute([$k, $v]);
    $log('project_giro', 'giro richiesto' . ($chiusi ? ", $chiusi giri interrotti chiusi" : '')); esci(['ok' => true, 'richiesta' => $t, 'chiusi' => $chiusi]);

case 'an_project':
    // v332: analitica di Project per l'avvio: proposta delle conversioni, prova, importazione, elenco da confermare (passo)
    if (!defined('PREVISTO')) define('PREVISTO', 1); require_once __DIR__ . '/lib/core.php'; aggiorna_schema(); @set_time_limit(600); @ini_set('memory_limit', '1536M');
    $az = (int)($in['azienda'] ?? 1); $div = (int)($in['divisione'] ?? 2); $p = (string)($in['passo'] ?? 'elenco'); $chi = 'aggiornamento (import Project)';
    $GLOBALS['ERRORE_ECCEZIONE'] = true;
    try {
        if ($p === 'vds_semina') { $n = ap_vds_semina($az, $div, (array)($in['proposta'] ?? []), $chi); $log('an_project', "voci proposte: $n"); esci(['ok' => true, 'aggiunte' => $n]); }
        if ($p === 'prova' || $p === 'importa') { $r = ap_importa($az, $div, (string)($in['da'] ?? ''), (string)($in['a'] ?? ''), $p === 'prova', $chi, ($in['tipi'] ?? true) !== false);
            $log('an_project', "$p {$in['da']}–{$in['a']}: {$r['importate']} importate, {$r['daConfermare']} da confermare"); esci(['ok' => true] + $r); }
        if ($p === 'prest_prova' || $p === 'prest_importa') { $r = ap_prest_importa($az, $div, (string)($in['da'] ?? ''), (string)($in['a'] ?? ''), $p === 'prest_prova', $chi);
            $log('an_project', "$p {$in['da']}–{$in['a']}: {$r['prestazioniNuove']} prestazioni, {$r['righeNuove']} righe"); esci(['ok' => true] + $r); }
        if ($p === 'frontiera') { $k = ($in['tipo'] ?? '') === 'cdc' ? 'cdc' : 'vds';
            esci(['ok' => true, 'righe' => db()->query("SELECT codice, descrizione, " . ($k === 'cdc' ? 'cdc_id' : 'vds_id') . " gid, stato, nota FROM an_prj_$k WHERE azienda_id = $az AND divisione_id = $div ORDER BY codice")->fetchAll(PDO::FETCH_ASSOC)]); }
        if ($p === 'elenco') esci(['ok' => true, 'gruppi' => db()->query("SELECT esito, motivo, COUNT(*) n, SUM(importo) imp FROM an_prj_mov WHERE azienda_id = $az AND (divisione_id = $div OR divisione_id IS NULL) GROUP BY esito, motivo ORDER BY ABS(SUM(importo)) DESC LIMIT 400")->fetchAll(PDO::FETCH_ASSOC)]);
        agg_errore('Passo sconosciuto.');
    } catch (ErroreApp $e) { agg_errore($e->getMessage()); }

case 'project_dati':
    // copia di Project: righe di una tabella per l'analisi delle importazioni (sola lettura)
    if (!defined('PREVISTO')) define('PREVISTO', 1); require_once __DIR__ . '/lib/core.php';
    $t = prj_nome((string)($in['tabella'] ?? '')); $da = max(0, (int)($in['da'] ?? 0)); $n = max(1, min(50000, (int)($in['quanti'] ?? 5000)));
    $st = db()->prepare("SELECT chiave, dati FROM prj_rec WHERE tabella = ? AND eliminato IS NULL ORDER BY chiave LIMIT $n OFFSET $da"); $st->execute([$t]);
    esci(['ok' => true, 'righe' => array_map(fn($r) => [$r['chiave'], json_decode($r['dati'], true)], $st->fetchAll())]);

case 'project_corsa':
    // importazione dalla copia di Project nelle anagrafiche: prova (rapporto) o definitiva; rapporto riga per riga in prj_corse_righe
    if (!defined('PREVISTO')) define('PREVISTO', 1); require_once __DIR__ . '/lib/core.php'; aggiorna_schema();
    $r = prji_corsa((int)($in['azienda'] ?? 1), (string)($in['archivio'] ?? ''), !empty($in['definitiva']), (string)($in['chi'] ?? 'aggiornamento') . ' (Project)');
    $q = db()->prepare('SELECT oggetto, azione, COUNT(*) n FROM prj_corse_righe WHERE corsa_id = ? GROUP BY oggetto, azione'); $q->execute([$r['id']]);
    $e = db()->prepare("SELECT oggetto, codice, descrizione, azione, dettaglio, motivo FROM prj_corse_righe WHERE corsa_id = ? AND (azione = 'scarto' OR id % 400 = 0) LIMIT 200"); $e->execute([$r['id']]);
    esci(['ok' => true, 'corsa' => $r, 'conteggi' => $q->fetchAll(PDO::FETCH_ASSOC), 'esempi' => $e->fetchAll(PDO::FETCH_ASSOC)]);

case 'project_corsa_rapporto':
    // rapporto di una corsa già fatta (sola lettura): conteggi per motivo e righe con un motivo
    if (!defined('PREVISTO')) define('PREVISTO', 1); require_once __DIR__ . '/lib/core.php';
    $id = (int)($in['id'] ?? 0);
    $q = db()->prepare('SELECT oggetto, azione, LEFT(motivo, 60) m, COUNT(*) n FROM prj_corse_righe WHERE corsa_id = ? GROUP BY oggetto, azione, m ORDER BY n DESC'); $q->execute([$id]);
    $e = db()->prepare("SELECT oggetto, codice, descrizione, azione, LEFT(dettaglio, 400) dettaglio, motivo FROM prj_corse_righe WHERE corsa_id = ? AND motivo <> '' AND motivo NOT LIKE 'collegato per codice.' LIMIT 500"); $e->execute([$id]);
    esci(['ok' => true, 'gruppi' => $q->fetchAll(PDO::FETCH_ASSOC), 'righe' => $e->fetchAll(PDO::FETCH_ASSOC)]);

case 'gas_importa':
    // registro gasolio dall'Excel del software delle pompe (stesse regole della pagina Gasolio → Importa): prova o scrittura, poi i controlli
    if (!defined('PREVISTO')) define('PREVISTO', 1); require_once __DIR__ . '/lib/core.php'; aggiorna_schema(); @set_time_limit(600);
    $az = (int)($in['azienda'] ?? 1); $R = (array)($in['righe'] ?? []); $r = gas_importa($az, $R, !empty($in['scrivi']), (string)($in['chi'] ?? 'aggiornamento'));
    if (!empty($in['scrivi']) && $r['nuovi']) { $d = array_filter(array_map(fn($x) => substr((string)($x['data'] ?? ''), 0, 10), $R)); $r['controlli'] = gas_controlla($az, min($d), max($d)); }
    $log('gas_importa', $r['nuovi'] . ' movimenti'); esci(['ok' => true] + $r);

case 'age_info_prova':
    // v252: prova della lettura dei dati del portale su un tratto (sola lettura, non salva nulla): autostrada, carreggiata, km, livelli
    if (!defined('PREVISTO')) define('PREVISTO', 1); require_once __DIR__ . '/lib/core.php'; aggiorna_schema();
    $s = ['aut' => (string)($in['autostrada'] ?? ''), 'autostrada_id' => (int)($in['autostradaId'] ?? 0), 'carreggiata' => (string)($in['carreggiata'] ?? ''), 'pkm_da' => $in['da'] ?? null, 'pkm_lavoro' => null, 'pkm_a' => $in['a'] ?? null,
        'latitudine' => null, 'longitudine' => null, 'lat_lavoro' => null, 'lon_lavoro' => null, 'latitudine_fine' => null, 'longitudine_fine' => null];
    if (!empty($in['doc'])) { $t0 = microtime(true); try { [$m, $c] = agei_doc_scarica((string)($in['cat'] ?? ''), (string)$in['doc'], !empty($in['pdf'])); } catch (Throwable $e) { esci(['ok' => false, 'errore' => $e->getMessage()]); }
        esci(['ok' => true, 'mime' => $m, 'byte' => strlen($c), 'inizio' => base64_encode(substr($c, 0, 8)), 'secondi' => round(microtime(true) - $t0, 1)]); }
    $liv = array_values(array_intersect(array_keys(AGEI_LIVELLI), (array)($in['livelli'] ?? array_keys(AGEI_LIVELLI)))); $t0 = microtime(true);
    try { $r = agei_leggi(agei_tratto($s, $liv), $liv); } catch (Throwable $e) { esci(['ok' => false, 'errore' => $e->getMessage()]); }
    esci(['ok' => true, 'secondi' => round(microtime(true) - $t0, 1), 'dati' => $r]);

case 'titano_stato':
    // v248: collegamento con Titano (sola lettura): ultimi invii dell'agente e righe della tabella provvisoria per stato
    if (!defined('PREVISTO')) define('PREVISTO', 1); require_once __DIR__ . '/lib/core.php'; aggiorna_schema();
    $az = gas_tit_azienda();
    if (!empty($in['campione'])) { $st = db()->prepare("SELECT id, punto, data, ora, tipo, operatore, mezzo, km, litri, stato, movimento_id, file FROM gas_titano WHERE punto = ? AND stato = ? AND data BETWEEN ? AND ? ORDER BY data, ora LIMIT 200");
        $st->execute([(string)($in['punto'] ?? '04'), (string)($in['stato'] ?? 'nuova'), (string)($in['dal'] ?? '2026-01-01'), (string)($in['al'] ?? '2026-12-31')]); $R['campione'] = $st->fetchAll(PDO::FETCH_ASSOC); }
    if (!empty($in['movimenti'])) { $st = db()->prepare("SELECT m.id, m.data, m.ora, m.tipo, m.litri, m.km, c.codice cis, m.origine, m.destinatario FROM gas_movimenti m JOIN gas_cisterne c ON c.id = m.cisterna_id WHERE m.data = ? ORDER BY c.codice, m.litri");
        $st->execute([(string)$in['movimenti']]); $R['movimenti'] = $st->fetchAll(PDO::FETCH_ASSOC); }
    esci(['ok' => true] + ($R ?? []) + ['collegamento' => gas_tit_stato($az), 'stati' => db()->query("SELECT stato, punto, COUNT(*) n, MIN(data) dal, MAX(data) al FROM gas_titano GROUP BY stato, punto")->fetchAll(PDO::FETCH_ASSOC)]);

case 'rec_chiave':
    // chiave segreta delle API di Record Italia (GPS) salvata cifrata nelle impostazioni dell'azienda: non torna mai indietro
    if (!defined('PREVISTO')) define('PREVISTO', 1); require_once __DIR__ . '/lib/core.php'; require_once __DIR__ . '/lib/posta.php'; require_once __DIR__ . '/lib/record.php';
    $az = (int)($in['azienda'] ?? 1); $k = trim((string)($in['chiave'] ?? '')); if ($k === '') agg_errore('Chiave vuota.');
    $c = rec_cfg($az); $c['chiave'] = posta_cifra($k); rec_cfg_salva($az, $c); $log('record_chiave', "azienda $az");
    esci(['ok' => true, 'config' => rec_cfg_pubblica($c)]);

case 'rec_giro':
    // prova dal server del collegamento Record v2: posizioni dei mezzi, viaggi e presenze (al massimo 40 secondi)
    if (!defined('PREVISTO')) define('PREVISTO', 1); require_once __DIR__ . '/lib/core.php'; require_once __DIR__ . '/lib/posta.php';
    @set_time_limit(120); $az = (int)($in['azienda'] ?? 1);
    if (!empty($in['diagnosi'])) esci(['ok' => true, 'ini' => ['max_execution_time' => ini_get('max_execution_time'), 'memory_limit' => ini_get('memory_limit')], 'errore' => impostazione('rec_errore', ''), 'in_corso' => impostazione('rec_in_corso', '')]);
    register_shutdown_function(function () { $e = error_get_last(); if ($e && in_array($e['type'], [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR], true))
        db()->prepare("INSERT INTO impostazioni (chiave, valore) VALUES ('rec_errore', ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)")->execute([gmdate('c') . ' ' . $e['message'] . ' @' . basename($e['file']) . ':' . $e['line']]); });
    try { $r = rec_giro($az, (int)($in['budget'] ?? 25), !isset($in['mezzi']) || !empty($in['mezzi'])); } catch (Throwable $e) { $r = ['errore' => $e->getMessage()]; }
    rec_db_viva(); $q = fn($x) => db()->query($x)->fetchAll(PDO::FETCH_ASSOC);   // la connessione di aggiorna può essere scaduta durante il giro
    esci(['ok' => true, 'esito' => $r, 'mezzi' => $q("SELECT COUNT(*) n, SUM(mezzo_id IS NOT NULL) abbinati, SUM(elaborato_fino IS NOT NULL) elaborati FROM rec_mezzi WHERE azienda_id = $az"),
        'autisti' => $q("SELECT COUNT(*) n, SUM(dipendente_id IS NOT NULL) abbinati FROM rec_autisti WHERE azienda_id = $az"), 'viaggi' => $q("SELECT data, COUNT(*) n, ROUND(SUM(km)) km FROM str_gps WHERE azienda_id = $az AND fonte = 'record' GROUP BY data"),
        'presenze' => $q("SELECT COUNT(*) n FROM rec_presenze"), 'anomalie' => $q("SELECT rif, COUNT(*) n FROM str_anomalie WHERE fonte = 'gps' GROUP BY rif")]);

case 'rec_esplora':
    // esplorazione delle API di Record Italia dal server: solo *.recorditalia.net; {CHIAVE} si sostituisce con la chiave salvata (mai restituita)
    if (!defined('PREVISTO')) define('PREVISTO', 1); require_once __DIR__ . '/lib/core.php'; require_once __DIR__ . '/lib/posta.php'; require_once __DIR__ . '/lib/record.php';
    $az = (int)($in['azienda'] ?? 1); $c = rec_cfg($az); $K = $c['chiave'] !== '' ? posta_decifra($c['chiave']) : ''; $out = [];
    foreach ((array)($in['passi'] ?? []) as $p) {
        $url = str_replace('{CHIAVE}', rawurlencode($K), (string)$p['url']); $h = parse_url($url, PHP_URL_HOST) ?: '';
        if (!preg_match('/(^|\.)recorditalia\.(net|it|com)$/i', $h)) { $out[] = ['url' => $p['url'], 'errore' => 'dominio non consentito']; continue; }
        $H = array_map(fn($x) => str_replace('{CHIAVE}', $K, (string)$x), (array)($p['intestazioni'] ?? []));
        $body = isset($p['corpo']) ? str_replace('{CHIAVE}', $K, is_string($p['corpo']) ? $p['corpo'] : json_encode($p['corpo'])) : null;
        if ($body !== null && isset($p['tipo'])) $H[] = 'Content-Type: ' . $p['tipo'];
        [$code, $ct, $b] = rec_http($url, $body !== null ? 'POST' : (string)($p['metodo'] ?? 'GET'), $H, $body);
        if ($K !== '') $b = str_replace([$K, rawurlencode($K)], '***', $b);
        $out[] = ['url' => $p['url'], 'codice' => $code, 'tipo' => $ct, 'byte' => strlen($b), 'corpo' => substr($b, (int)($p['da'] ?? 0), min(200000, (int)($p['max'] ?? 6000)))];
    }
    esci(['ok' => true, 'passi' => $out]);

case 'age_esplora':
    // esplorazione del portale per preparare il collegamento: passi GET/POST con la sessione del server; {UTENTE} e {PASSWORD} si sostituiscono qui
    if (!defined('PREVISTO')) define('PREVISTO', 1); require_once __DIR__ . '/lib/core.php'; require_once __DIR__ . '/lib/posta.php';
    if (!empty($in['nuova'])) @unlink(age_cookie_file());
    $cr = age_credenziali(); $out = [];
    foreach ((array)($in['passi'] ?? []) as $p) {
        $post = isset($p['post']) ? array_map(fn($v) => strtr((string)$v, ['{UTENTE}' => $cr['utente'], '{PASSWORD}' => $cr['password']]), (array)$p['post']) : null;
        try { $r = age_http((string)$p['url'], $post, (array)($p['intestazioni'] ?? [])); } catch (Throwable $e) { $out[] = ['url' => $p['url'], 'errore' => $e->getMessage()]; continue; }
        $x = age_riassunto($r, (int)($p['testo'] ?? 3000));
        if (!empty($p['b64'])) $x['b64'] = base64_encode(substr($r['corpo'], 0, 2000000));   // v253: file binari (PDF) per la prova
        if (!empty($p['grezzo'])) $x['grezzo'] = str_replace([$cr['password'], htmlspecialchars($cr['password'])], '***', substr($r['corpo'], (int)($p['da'] ?? 0), min(200000, (int)$p['grezzo'])));
        $out[] = $x;
    }
    esci(['ok' => true, 'passi' => $out]);

case 'odoo_prova_url':
    // v318: database Odoo dimostrativo dell'ambiente di prova (stesso controllo della pagina Collegamento Odoo)
    $pu = rtrim(trim((string)($in['url'] ?? '')), '/');
    if ($pu !== '' && !preg_match('#^https://[a-z0-9\-]+\.odoo\.com$#i', $pu)) agg_errore('Indirizzo non valido.');
    if ($pu !== '' && $pu === rtrim((string)$imp('odoo_url'), '/')) agg_errore('Il database dimostrativo non può essere quello vero.');
    $set('odoo_prova_url', $pu); $log('odoo_prova_url', $pu); esci(['ok' => true, 'url' => $pu]);

case 'ol_prova':
    // v318: collegamento operativo con Odoo eseguito nell'ambiente di prova (database della prova + Odoo dimostrativo), per preparare e provare la demo.
    // La scrittura su Odoo passa sempre da ol_target(): solo il database dimostrativo, mai quello vero.
    $pc = json_decode((string)($imp('prova_cfg') ?? ''), true) ?: []; $pdir = rtrim((string)($pc['cartella'] ?? (__DIR__ . '/prova')), '/');
    if (!is_file("$pdir/config.php")) agg_errore('Ambiente di prova non configurato.');
    if (function_exists('config')) agg_errore('Riprova tra un attimo (il programma di produzione è già caricato in questa richiesta).', 409);
    $GLOBALS['CONFIG_FORZATA'] = require "$pdir/config.php";
    if (($GLOBALS['CONFIG_FORZATA']['ambiente'] ?? '') !== 'prova') agg_errore('La cartella indicata non è l\'ambiente di prova.');
    if (!defined('PREVISTO')) define('PREVISTO', 1); require_once __DIR__ . '/lib/core.php';
    try {
        aggiorna_schema(); $c = (string)($in['comando'] ?? '');
        if ($c === 'prepara') esci(ol_prepara());
        if ($c === 'invia') esci(ol_invia((int)($in['testa'] ?? 0), 'aggiornamento remoto'));
        if ($c === 'aggiorna') esci(ol_sincronizza('aggiornamento remoto'));
        if ($c === 'stato') esci(ol_stato_doc((int)($in['testa'] ?? 0)));
        if ($c === 'quadrature') esci(ol_quadrature((int)($in['azienda'] ?? 1)));
        if ($c === 'documenti') {   // FT e FF della prova (per scegliere cosa mandare)
            $st = db()->prepare("SELECT t.id, t.azienda_id, t.divisione_id, y.codice, t.anno, t.numero, t.data, t.stato, t.totale, t.cliente_id, t.fornitore_id, (SELECT COUNT(*) FROM md_righe r WHERE r.testa_id = t.id) righe
                FROM md_teste t JOIN md_tipi y ON y.id = t.tipo_id WHERE y.fiscale <> '' ORDER BY t.id DESC LIMIT 200"); $st->execute(); esci(['ok' => true, 'documenti' => $st->fetchAll()]);
        }
        if ($c === 'rate_aperte') {   // rate dei canoni non ancora fatturate fino al mese indicato, per cliente di fatturazione
            $az = (int)($in['azienda'] ?? 1); [$y, $m] = array_map('intval', explode('-', (string)($in['mese'] ?? gmdate('Y-m')))); $ym = $y * 12 + $m - 1; $o = [];
            $fatte = []; foreach (db()->query('SELECT canone_id, periodo_dal FROM rate_fatturazione WHERE azienda_id = ' . $az) as $r) $fatte[$r['canone_id'] . '|' . $r['periodo_dal']] = 1;
            foreach (db()->query(sql_canoni_rate() . ' AND k.azienda_id = ' . $az) as $k) foreach (rate_cantiere($k, $ym - 2, $ym, true) as $r) if (!isset($fatte[$k['canone_id'] . '|' . $r['dal']]))
                $o[] = ['canoneId' => (int)$k['canone_id'], 'dal' => $r['dal'], 'al' => $r['al'], 'importo' => $r['importo'], 'cantiere' => $k['nome'], 'clienteFattId' => (int)$k['cf_id'], 'clienteFatt' => $k['cliente_fatt']];
            esci(['ok' => true, 'rate' => $o]);
        }
        if ($c === 'genera_ft') esci(rate_genera_fattura((int)($in['azienda'] ?? 1), (array)($in['rate'] ?? []), (string)($in['data'] ?? gmdate('Y-m-d')), 'aggiornamento remoto'));   // come «Genera la fattura» delle rate
        if ($c === 'genera_ff') {   // fattura di fornitore confermata (come dopo il DDT), per provare il ciclo passivo
            $az = (int)($in['azienda'] ?? 1); $R = [];
            foreach ((array)($in['righe'] ?? []) as $r) $R[] = ['descrizione' => mb_substr((string)$r['descrizione'], 0, 255), 'um' => (string)($r['um'] ?? ''), 'quantita' => (float)$r['quantita'], 'prezzo' => (float)$r['prezzo'],
                'iva' => isset($r['iva']) ? (float)$r['iva'] : null, 'cantiere_id' => !empty($r['cantiere_id']) ? (int)$r['cantiere_id'] : null, 'note' => ''];
            if (!$R) agg_errore('Servono le righe.');
            $id = md_crea($az, 'FF', ['data' => (string)($in['data'] ?? gmdate('Y-m-d')), 'fornitore_id' => (int)$in['fornitore'], 'riferimento' => (string)($in['riferimento'] ?? ''), 'note' => 'Prova del ciclo passivo con Odoo', 'stato' => 'bozza'], $R, 'aggiornamento remoto');
            if (!empty($in['divisione'])) db()->prepare('UPDATE md_teste SET divisione_id = ? WHERE id = ?')->execute([(int)$in['divisione'], $id]);
            md_conferma($id, 'aggiornamento remoto', true); esci(['ok' => true, 'id' => $id]);
        }
        if ($c === 'odoo') {   // chiamate a Odoo dimostrativo per la demo (anche in scrittura: solo il database della prova)
            ol_target(); $out = [];
            foreach ((array)($in['passi'] ?? []) as $p) { try { $out[] = ['ok' => 1, 'r' => ol_x((string)$p['modello'], (string)$p['metodo'], (array)($p['args'] ?? []), (array)($p['kw'] ?? []))]; }
                catch (Throwable $e) { $out[] = ['ok' => 0, 'errore' => $e->getMessage()]; } }
            esci(['ok' => true, 'db' => ol_target()['db'], 'passi' => $out]);
        }
        agg_errore('Comando non previsto.');
    } catch (Throwable $e) { agg_errore($e->getMessage()); }

case 'odoo_esplora':
    // v258: lettura di Odoo dal server per preparare la migrazione (solo metodi di lettura); url/db facoltativi per il database di prova *.odoo.com
    if (!defined('PREVISTO')) define('PREVISTO', 1); require_once __DIR__ . '/lib/core.php'; require_once __DIR__ . '/lib/posta.php'; require_once __DIR__ . '/lib/odoo.php';
    if (!empty($in['mig'])) { require_once __DIR__ . '/lib/odoomig.php'; try { om_odoo(); } catch (Throwable $e) { agg_errore($e->getMessage()); } }   // v341: database della migrazione (utente e chiave propri), sempre solo lettura
    elseif (!empty($in['url'])) { $u0 = rtrim((string)$in['url'], '/'); if (!preg_match('#^https://[a-z0-9\-]+\.odoo\.com$#i', $u0)) agg_errore('Indirizzo di Odoo non ammesso.');
        $GLOBALS['ODOO_ALT'] = ['url' => $u0, 'db' => (string)($in['db'] ?? '') ?: strtolower(preg_replace('#^https://([a-z0-9\-]+)\..*$#i', '$1', $u0))]; }
    $LET = ['search_read', 'search_count', 'read', 'fields_get', 'read_group', 'name_search', 'check_access_rights', 'search'];
    $out = [];
    foreach ((array)($in['passi'] ?? []) as $p) { try {
        if (($p['metodo'] ?? '') === 'version') { $out[] = ['ok' => 1, 'r' => odoo_rpc('common', 'version', [])]; continue; }
        if (!in_array($p['metodo'] ?? '', $LET, true)) { $out[] = ['ok' => 0, 'errore' => 'metodo non di sola lettura']; continue; }
        $out[] = ['ok' => 1, 'r' => odoo_exec((string)$p['modello'], (string)$p['metodo'], (array)($p['args'] ?? []), (array)($p['kw'] ?? []))];
    } catch (Throwable $e) { $out[] = ['ok' => 0, 'errore' => $e->getMessage()]; } }
    esci(['ok' => true, 'db' => odoo_cfg()['db'], 'passi' => $out]);

case 'anac_carica':
    // v268: righe dei nostri CIG estratte dai file pubblici di ANAC (stesso caricamento della pagina Dati ANAC dei contratti)
    if (!defined('PREVISTO')) define('PREVISTO', 1); require_once __DIR__ . '/lib/core.php'; aggiorna_schema();
    try { esci(['ok' => true] + anac_carica((string)($in['tipo'] ?? ''), (string)($in['nome'] ?? ''), (array)($in['righe'] ?? []), (int)($in['lette'] ?? 0), (string)($in['chi'] ?? 'aggiornamento'))); } catch (Throwable $e) { agg_errore($e->getMessage()); }
case 'soa_carica':
    // v276: attestazioni SOA lette dai PDF inviati da Filippo (stessa funzione della pagina Qualificazione SOA)
    if (!defined('PREVISTO')) define('PREVISTO', 1); require_once __DIR__ . '/lib/core.php'; aggiorna_schema();
    try { $ids = []; foreach ((array)($in['attestazioni'] ?? []) as $a) { $x = db()->prepare('SELECT id FROM soa_attestazioni WHERE azienda_id = ? AND numero = ?'); $x->execute([(int)($in['azienda'] ?? 1), (string)($a['numero'] ?? '')]);
            $ids[] = qua_attestazione_salva((int)($in['azienda'] ?? 1), ['id' => (int)$x->fetchColumn()] + $a, (string)($in['chi'] ?? 'aggiornamento')); }
        esci(['ok' => true, 'id' => $ids, 'dati' => qua_attestazioni((int)($in['azienda'] ?? 1))]); } catch (Throwable $e) { agg_errore($e->getMessage()); }
case 'anac_stato':
    if (!defined('PREVISTO')) define('PREVISTO', 1); require_once __DIR__ . '/lib/core.php'; aggiorna_schema();
    $D = anac_dati((int)($in['azienda'] ?? 1)); $c = []; foreach ($D['contratti'] as $x) { $c['esito'][$x['esito']] = ($c['esito'][$x['esito']] ?? 0) + 1; if ($x['esito'] === 'dati') { $c['soa'][$x['statoSoa']] = ($c['soa'][$x['statoSoa']] ?? 0) + 1; $c['cpv'][$x['statoCpv']] = ($c['cpv'][$x['statoCpv']] ?? 0) + 1; } }
    esci(['ok' => true, 'conteggi' => $D['conteggi'], 'riepilogo' => $c, 'file' => $D['file']]);

case 'anac_applica':   // v312: applica le proposte SOA e CPV dei dati ANAC (solo dove il contratto non ha righe proprie: quelle scritte a mano non si toccano); con prova = 1 solo l'elenco
    if (!defined('PREVISTO')) define('PREVISTO', 1); require_once __DIR__ . '/lib/core.php'; aggiorna_schema();
    $az = (int)($in['azienda'] ?? 1); $D = anac_dati($az)['contratti']; $tipi = array_values(array_intersect((array)($in['tipi'] ?? ['soa', 'cpv']), ['soa', 'cpv']));
    $da = array_values(array_filter($D, fn($x) => $x['esito'] === 'dati' && ((in_array('soa', $tipi, true) && in_array($x['statoSoa'], ['da_applicare', 'diverso_aq'], true)) || (in_array('cpv', $tipi, true) && in_array($x['statoCpv'], ['da_applicare', 'diverso_aq'], true)))));
    if (!empty($in['prova'])) esci(['ok' => true, 'contratti' => count($da), 'esempi' => array_map(fn($x) => ['codice' => $x['codice'], 'cig' => $x['cig'], 'soa' => $x['statoSoa'] . ' ' . implode(', ', array_map(fn($y) => $y[0] . '/' . $y[1], $x['soa'])), 'cpv' => $x['statoCpv'] . ' ' . implode(', ', array_map(fn($y) => $y[0], $x['cpv']))], array_slice($da, 0, (int)($in['quanti'] ?? 15)))]);
    try { esci(['ok' => true, 'applicate' => anac_applica(array_column($da, 'chiave'), $tipi, $az, (string)($in['chi'] ?? 'aggiornamento'))]); } catch (Throwable $e) { agg_errore($e->getMessage()); }

case 'om_esegui':
    // v260: fasi della migrazione a Odoo (solo nel database di prova della migrazione) e riepilogo delle decisioni
    if (!defined('PREVISTO')) define('PREVISTO', 1); require_once __DIR__ . '/lib/core.php'; aggiorna_schema();
    $az = (int)($in['azienda'] ?? 1); $f = (string)($in['fase'] ?? ''); if (!empty($in['max'])) $GLOBALS['OM_MAX'] = max(10, min(500, (int)$in['max']));
    if ($f === 'quadra') { $Q = om_quadrature(); esci(['ok' => true, 'odoo' => $Q['odoo'], 'totali' => $Q['totali'], 'diversi' => array_values(array_filter($Q['conti'], fn($c) => abs($c['diff'] ?? 0) > 0.005))]); }
    if ($f === 'riepilogo') esci(['ok' => true, 'riepilogo' => om_riepilogo($az), 'db' => impostazione('odoo_mig_db', '')]);
    if ($f === 'salva') { try { esci(['ok' => true, 'salvate' => om_salva($az, (string)($in['tipo'] ?? ''), (array)($in['righe'] ?? []), (string)($in['chi'] ?? 'aggiornamento remoto'))]); } catch (Throwable $e) { agg_errore($e->getMessage()); } }   // v345: decisioni salvate su richiesta di Filippo
    if ($f === 'decisioni') esci(['ok' => true, 'righe' => array_map(fn($r) => ['codice' => $r['codice'], 'stato' => $r['stato'], 'decisione' => $r['decisione']], om_elenco($az, (string)($in['tipo'] ?? '')))]);   // v345: sola lettura
    if ($f === 'rif_creato') { foreach ((array)($in['righe'] ?? []) as $x) om_rif_salva(impostazione('odoo_mig_db', ''), (string)$x['tipo'] . '_creato', (string)$x['codice'], (int)$x['id']); esci(['ok' => true]); }   // v345: giornali creati dalla migrazione prima della v345
    try { esci(['ok' => true, 'esito' => om_esegui($az, $f, !empty($in['proposte']))]); } catch (Throwable $e) { agg_errore($e->getMessage()); }

case 'struttura':
    // solo la struttura delle tabelle (nessun dato): per la documentazione del database
    $T = [];
    foreach ($pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM) as [$t]) $T[$t] = $pdo->query("SHOW CREATE TABLE `$t`")->fetch(PDO::FETCH_NUM)[1];
    esci(['ok' => true, 'schema' => $imp('schema'), 'tabelle' => $T]);

case 'backup_db_scarica':
    // copia del backup del database (per provare le migrazioni su una copia fedele); solo con la chiave di aggiornamento
    $dirDb = dirname($BK) . '/backup_db'; $f = basename((string)($in['file'] ?? ''));
    if (!preg_match('/^db_[0-9_]+_schema\d+(_[A-Za-z0-9-]+)?\.sql\.gz(\.p7m)?$/', $f) || !is_file("$dirDb/$f")) agg_errore('Backup non trovato.', 404);
    $log('backup_scaricato', $f); esci(['ok' => true, 'file' => $f, 'contenuto' => base64_encode((string)file_get_contents("$dirDb/$f"))]);

case 'backup_db_elenco':
    $dirDb = dirname($BK) . '/backup_db'; $L = [];
    foreach (glob("$dirDb/db_*.sql.gz*") ?: [] as $f) $L[] = ['file' => basename($f), 'byte' => filesize($f), 'creato' => gmdate('Y-m-d H:i:s', filemtime($f)), 'cifrato' => str_ends_with($f, '.p7m')];
    usort($L, fn($a, $b) => strcmp($b['file'], $a['file']));
    esci(['ok' => true, 'backup' => $L]);

case 'backup':
    $L = [];
    foreach (glob("$BK/*", GLOB_ONLYDIR) ?: [] as $d) $L[] = basename($d);
    rsort($L);
    esci(['ok' => true, 'backup' => array_slice($L, 0, 50)]);

case 'ripristina':
    $ts = (string)($in['backup'] ?? '');
    if (!preg_match('/^\d{8}_\d{6}_[0-9a-f]{4}$/', $ts) || !is_dir("$BK/$ts")) agg_errore('Backup non trovato.');
    $rip = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$BK/$ts", FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        $p = substr($f->getPathname(), strlen("$BK/$ts/"));
        if (!percorso_ok($p)) continue;
        if (!@copy($f->getPathname(), "$ROOT/$p")) agg_errore("Ripristino non riuscito: $p", 500);
        $rip[] = $p;
    }
    foreach (json_decode((string)@file_get_contents("$BK/$ts/_nuovi.json"), true) ?: [] as $p) if (percorso_ok($p) && is_file("$ROOT/$p")) { @unlink("$ROOT/$p"); $rip[] = "$p (rimosso)"; }
    if (function_exists('opcache_reset')) @opcache_reset();
    $log('aggiornamento_ripristino', "backup $ts: " . implode(', ', $rip));
    esci(['ok' => true, 'ripristinati' => $rip]);

default:
    agg_errore('Azione non valida.');
}
