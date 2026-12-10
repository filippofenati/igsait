<?php
/* ================= Ambiente di prova e «Vedi come / Agisci come» (v308) =================
 * Ambiente di prova: una copia del programma con cartella e database propri; il suo config.php ha 'ambiente' => 'prova'.
 * - La copia la fa la produzione (Amministrazione › 🧪 Ambiente di prova), a passi guidati dal browser: codice, tabelle, viste,
 *   pulizia finale e, se si vuole, gli allegati. Il database di prova non è mai quello di produzione (controllo con una sonda).
 * - In prova nulla esce: email, PEC, SMS e WhatsApp si registrano in «📬 Posta di prova» (tabella posta_prova, solo nel database di prova);
 *   i collegamenti esterni (Odoo, portale autostrade, Record, caselle di posta in arrivo) sono spenti. Parte solo il codice di accesso via email.
 * - I segreti cifrati della produzione in prova non si decifrano (la chiave dipende dal database): solo la chiave dell'IA viene ricifrata.
 * «Vedi come / Agisci come» (solo amministratore generale, mai come un altro amministratore):
 * - il programma si comporta come per l'utente scelto (ruoli, permessi, divisioni, area, sola lettura);
 * - in produzione è «Vedi come»: la connessione al database è in sola lettura (nessuna scrittura possibile) e non parte niente;
 * - in prova è «Agisci come»: si lavora davvero come quell'utente; i record nascono a suo nome, il registro scrive «amministratore>utente».
 */
defined('PREVISTO') or exit;

const COME_ORE = 4;   // durata massima di un «come», poi si torna sé stessi
const PROVA_MB_STRUTTURA = 150;   // tabelle più grandi: di base si copia solo la struttura (si può chiedere tutto)

function amb_prova(): bool { return (config()['ambiente'] ?? '') === 'prova'; }
function come_attivo(): ?array { return (!empty($_SESSION['come']) && empty($GLOBALS['APP_CTX'])) ? $_SESSION['come'] : null; }
function come_sola_visione(): bool { $c = come_attivo(); return $c !== null && empty($c['scrive']); }
/** Chi scrive nel registro: l'utente, oppure «amministratore>utente» durante un «come». */
function chi_scrive(): string
{
    $u = utente_corrente(); if (!$u) return '';
    return mb_substr(isset($u['come']) ? $u['come']['da'] . '>' . $u['username'] : (string)$u['username'], 0, 60);
}

/* ---------- uscite verso l'esterno ---------- */
function posta_prova_tabella(): void
{
    static $ok = false; if ($ok) return;
    db()->exec("CREATE TABLE IF NOT EXISTS posta_prova (id INT AUTO_INCREMENT PRIMARY KEY, canale VARCHAR(12) NOT NULL, destinatari VARCHAR(1000) NOT NULL DEFAULT '', oggetto VARCHAR(300) NOT NULL DEFAULT '',
        testo MEDIUMTEXT NULL, allegati VARCHAR(1000) NOT NULL DEFAULT '', utente VARCHAR(60) NOT NULL DEFAULT '', creato DATETIME NOT NULL, KEY k_pp (creato)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $ok = true;
}
/** Un messaggio che uscirebbe (email, PEC, SMS, WhatsApp). true = non va inviato (in prova resta in «Posta di prova»). In «Vedi come» non parte e si avvisa. */
function uscita_trattieni(string $canale, string $a, string $oggetto, string $testo, array $allegati = []): bool
{
    if (come_sola_visione()) throw new RuntimeException('Stai guardando il programma come un altro utente: in sola visione non parte nessun messaggio.');
    if (!amb_prova()) return false;
    posta_prova_tabella();
    $nomi = array_filter(array_map(fn($x) => is_array($x) ? (string)($x['nome'] ?? $x[0] ?? '') : (string)$x, $allegati));
    db()->prepare('INSERT INTO posta_prova (canale, destinatari, oggetto, testo, allegati, utente, creato) VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())')
        ->execute([$canale, mb_substr($a, 0, 1000), mb_substr($oggetto, 0, 300), mb_substr($testo, 0, 200000), mb_substr(implode(', ', $nomi), 0, 1000), chi_scrive()]);
    return true;
}
/** PEC: il messaggio completo (MIME) diventa oggetto, testo leggibile e nomi degli allegati. */
function uscita_trattieni_mime(string $canale, array $dest, string $raw): bool
{
    if (!amb_prova() && !come_sola_visione()) return false;
    [$h, $b] = array_pad(preg_split("/\r?\n\r?\n/", $raw, 2), 2, '');
    $ogg = preg_match('/^Subject:\s*(.+(?:\r?\n[ \t].+)*)/mi', $h, $m) ? iconv_mime_decode(preg_replace('/\r?\n[ \t]/', ' ', $m[1]), ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8') : '';
    $testo = '';
    foreach (preg_split('/\r?\n--[^\r\n]+/', $raw) as $parte) {
        if (!preg_match('/Content-Type:\s*text\/plain/i', $parte)) continue;
        [$ph, $pb] = array_pad(preg_split("/\r?\n\r?\n/", $parte, 2), 2, '');
        $testo = preg_match('/Content-Transfer-Encoding:\s*base64/i', $ph) ? (string)base64_decode(preg_replace('/\s+/', '', $pb)) : (preg_match('/quoted-printable/i', $ph) ? quoted_printable_decode($pb) : $pb);
        break;
    }
    if ($testo === '' && !preg_match('/multipart/i', $h)) $testo = $b;
    preg_match_all("/filename\*=UTF-8''([^\r\n;]+)|filename=\"([^\"]+)\"/i", $raw, $mm, PREG_SET_ORDER);
    $all = array_map(fn($x) => rawurldecode($x[1] !== '' ? $x[1] : ($x[2] ?? '')), $mm);
    return uscita_trattieni($canale, implode(', ', $dest), $ogg, $testo, $all);
}
/** Collegamenti con servizi esterni (scritture o letture con le credenziali): spenti in prova e in «Vedi come». */
function uscita_esterna(string $servizio): void
{
    if (amb_prova()) throw new RuntimeException("Ambiente di prova: il collegamento con $servizio è spento (i dati restano solo qui).");
    if (come_sola_visione()) throw new RuntimeException("Stai guardando il programma come un altro utente: in sola visione il collegamento con $servizio non si usa.");
}

/* ---------- «Vedi come / Agisci come» ---------- */
/** L'utente che ha fatto davvero l'accesso (non quello «come»): deve essere amministratore generale. */
function come_vero_admin(): array
{
    $id = (int)($_SESSION['uid'] ?? 0); if (!$id) errore('Sessione scaduta.', 401);
    $st = db()->prepare('SELECT id, username, nome, ruolo, attivo FROM utenti WHERE id = ?'); $st->execute([$id]); $r = $st->fetch();
    if (!$r || (int)$r['attivo'] !== 1 || $r['ruolo'] !== 'admin') errore('Solo l\'amministratore generale può guardare o lavorare come un altro utente.', 403);
    return $r;
}
/** Descrizione breve degli accessi di un utente: «Azienda · Divisione: ruolo» (con «sola lettura»). */
function come_accessi(int $uid): array
{
    $st = db()->prepare('SELECT x.divisione_id, x.ruolo, x.sola_lettura, d.nome dnome, az.nome aznome FROM utenti_accessi x JOIN divisioni d ON d.id = x.divisione_id JOIN aziende az ON az.id = d.azienda_id
        WHERE x.utente_id = ? AND d.attivo = 1 ORDER BY az.nome, d.ordine, d.nome');
    $st->execute([$uid]); $o = [];
    foreach ($st as $x) $o[] = $x['aznome'] . ' · ' . $x['dnome'] . ': ' . (ruoli_div((int)$x['divisione_id'])[$x['ruolo']] ?? $x['ruolo']) . ((int)$x['sola_lettura'] ? ' (sola lettura)' : '');
    return $o;
}
function come_api(string $a): void
{
    switch ($a) {
        case 'come_utenti':
            come_vero_admin(); $o = [];
            foreach (db()->query("SELECT * FROM utenti WHERE attivo = 1 AND ruolo <> 'admin' ORDER BY nome, username")->fetchAll() as $r) {
                $acc = utente_solo_app($r) ? [] : come_accessi((int)$r['id']);
                $app = amb_prova() ? come_app_dip((int)$r['id']) : null;   // l'app «come» solo in prova
                if (!$acc && !$app) continue;
                $o[] = ['id' => (int)$r['id'], 'nome' => $r['nome'] ?: $r['username'], 'username' => $r['username'], 'accessi' => $acc, 'app' => $app ? array_values(array_map(fn($f) => (string)$f, array_keys(app_funzioni($app)))) : null];
            }
            json_out(['utenti' => $o, 'scrive' => amb_prova(), 'attuale' => (int)(come_attivo()['uid'] ?? 0)]);
        case 'come_app_ticket':   // v308: in prova, l'app del telefono aperta come un dipendente senza la sua password (biglietto monouso, 2 minuti)
            $v = come_vero_admin(); if (!amb_prova()) errore('L\'app «come» si usa solo nell\'ambiente di prova.', 403);
            $id = (int)(input()['utenteId'] ?? 0); $st = db()->prepare("SELECT * FROM utenti WHERE id = ? AND attivo = 1 AND ruolo <> 'admin'"); $st->execute([$id]); $t = $st->fetch();
            if (!$t || !come_app_dip($id)) errore('Questo utente non ha l\'app (serve un dipendente in forza con un ruolo che prevede l\'app).');
            $b = bin2hex(random_bytes(24));
            prova_imposta('come_app_biglietto', json_encode(['h' => hash('sha256', $b), 'uid' => $id, 'da' => $v['username'], 'scade' => time() + 120]));
            registra('come_app', ($t['nome'] ?: $t['username']) . ' (' . $t['username'] . ')');
            json_out(['url' => 'app/?come=' . $b]);
        case 'come_inizia':
            $v = come_vero_admin(); $id = (int)(input()['utenteId'] ?? 0);
            $st = db()->prepare('SELECT * FROM utenti WHERE id = ? AND attivo = 1'); $st->execute([$id]); $t = $st->fetch();
            if (!$t) errore('Utente non trovato o non attivo.');
            if ($t['ruolo'] === 'admin') errore('Non si può lavorare come un altro amministratore generale.', 403);
            if (utente_solo_app($t)) errore('Questo utente usa solo l\'app: dal gestionale non si può guardare come lui.');
            $prima = come_attivo();
            if ($prima) { db()->exec('SET SESSION TRANSACTION READ WRITE'); $_SESSION['azienda'] = $prima['az']; $_SESSION['divisione'] = $prima['div']; unset($_SESSION['come']); }
            utente_corrente(true);
            registra(amb_prova() ? 'come_agisci' : 'come_vedi', ($t['nome'] ?: $t['username']) . ' (' . $t['username'] . ')');
            $_SESSION['come'] = ['uid' => (int)$t['id'], 'da' => (int)$v['id'], 'daUser' => $v['username'], 'daNome' => $v['nome'] ?: $v['username'], 'scrive' => amb_prova(), 'dal' => time(),
                'az' => (int)($_SESSION['azienda'] ?? 0), 'div' => (int)($_SESSION['divisione'] ?? 0)];
            $_SESSION['azienda'] = 0; $_SESSION['divisione'] = 0;
            json_out(['ok' => true]);
        case 'come_fine':
            $c = come_attivo(); if (!$c) json_out(['ok' => true]);
            db()->exec('SET SESSION TRANSACTION READ WRITE');
            unset($_SESSION['come']); $_SESSION['azienda'] = $c['az']; $_SESSION['divisione'] = $c['div'];
            utente_corrente(true); divisione_corrente(true);
            registra('come_fine', 'durata ' . max(1, (int)round((time() - (int)$c['dal']) / 60)) . ' min');
            json_out(['ok' => true]);
    }
}
/** Dipendente in forza collegato all'utente, con almeno una funzione dell'app (null se l'app non gli spetta). */
function come_app_dip(int $uid): ?array
{
    $st = db()->prepare("SELECT * FROM v_dipendenti_strade WHERE utente_id = ? AND stato = 'in_forza' ORDER BY id LIMIT 1"); $st->execute([$uid]); $d = $st->fetch();
    return $d && app_funzioni($d) ? $d : null;
}
/** Biglietto dell'app «come» (solo in prova): utente e amministratore, se valido; si usa una volta sola. */
function come_app_biglietto(string $b): ?array
{
    if (!amb_prova() || $b === '') return null;
    $x = json_decode(impostazione('come_app_biglietto', ''), true);
    if (!$x || !hash_equals((string)$x['h'], hash('sha256', $b)) || time() > (int)$x['scade']) return null;
    db()->exec("DELETE FROM impostazioni WHERE chiave = 'come_app_biglietto'");
    return $x;
}
/** Dati del «come» per l'interfaccia (null se non attivo). */
function come_pubblico(?array $u): ?array
{
    if (!$u || empty($u['come'])) return null;
    return ['nome' => $u['nome'] ?: $u['username'], 'username' => $u['username'], 'daNome' => $u['come']['daNome'], 'scrive' => (bool)$u['come']['scrive'],
        'accessi' => come_accessi((int)$u['id'])];
}
/** Può usare «Vedi / Agisci come» (l'amministratore generale vero, anche mentre è «come»). */
function come_puo(): bool
{
    $id = (int)($_SESSION['uid'] ?? 0); if (!$id) return false;
    $st = db()->prepare("SELECT 1 FROM utenti WHERE id = ? AND attivo = 1 AND ruolo = 'admin'"); $st->execute([$id]); return (bool)$st->fetchColumn();
}

/* ---------- Posta di prova (solo nell'ambiente di prova) ---------- */
function posta_prova_api(string $a): void
{
    if (!amb_prova()) errore('La posta di prova esiste solo nell\'ambiente di prova.');
    come_vero_admin(); posta_prova_tabella();
    switch ($a) {
        case 'posta_prova_elenco':
            $q = trim((string)($_GET['q'] ?? '')); $w = ''; $p = [];
            if ($q !== '') { $w = 'WHERE destinatari LIKE ? OR oggetto LIKE ? OR utente LIKE ?'; $p = array_fill(0, 3, '%' . $q . '%'); }
            $st = db()->prepare("SELECT id, canale, destinatari, oggetto, LEFT(testo, 20000) testo, allegati, utente, creato FROM posta_prova $w ORDER BY id DESC LIMIT 300"); $st->execute($p);
            json_out(['messaggi' => $st->fetchAll(), 'totale' => (int)db()->query('SELECT COUNT(*) FROM posta_prova')->fetchColumn()]);
        case 'posta_prova_svuota':
            db()->exec('DELETE FROM posta_prova'); json_out(['ok' => true]);
    }
}

/* ---------- Copia della produzione nell'ambiente di prova (dalla produzione) ---------- */
function prova_cfg(): array
{
    $c = json_decode(impostazione('prova_cfg', ''), true) ?: [];
    return $c + ['cartella' => dirname(__DIR__) . '/prova', 'url' => '', 'db_host' => 'localhost', 'db_porta' => 3306, 'db_nome' => '', 'db_utente' => ''];
}
function prova_imposta(string $k, string $v): void { db()->prepare('INSERT INTO impostazioni (chiave, valore) VALUES (?, ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)')->execute([$k, $v]); }
function prova_db(): PDO
{
    static $p = null; if ($p) return $p;
    $c = prova_cfg(); $pw = posta_decifra(impostazione('prova_db_pass_c', ''));
    if ($c['db_nome'] === '' || $c['db_utente'] === '') errore('Imposta prima il database dell\'ambiente di prova.');
    $C = config();
    if (strtolower($c['db_nome']) === strtolower((string)$C['db_name']) && in_array(strtolower($c['db_host']), [strtolower((string)$C['db_host']), 'localhost', '127.0.0.1'], true))
        errore('Il database di prova deve essere diverso da quello di produzione.');
    try {
        $p = new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['db_host'], (int)$c['db_porta'], $c['db_nome']), $c['db_utente'], $pw,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
    } catch (Throwable $e) { errore('Database di prova non raggiungibile: ' . mb_substr($e->getMessage(), 0, 200)); }
    $p->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, time_zone = '+00:00', FOREIGN_KEY_CHECKS = 0, UNIQUE_CHECKS = 0, sql_mode = 'NO_AUTO_VALUE_ON_ZERO'");
    // sonda: un valore scritto ora in produzione non deve vedersi dal database di prova (stesso database con un altro nome o utente)
    $s = bin2hex(random_bytes(12)); prova_imposta('prova_sonda', $s);
    try { $v = $p->query("SELECT valore FROM impostazioni WHERE chiave = 'prova_sonda'")->fetchColumn(); } catch (Throwable $e) { $v = false; }
    if ($v === $s) { $p = null; errore('Il database indicato per la prova è quello di produzione: copia fermata.'); }
    return $p;
}
/** v313: database della prova per le sole letture della produzione (segnalazioni ed esiti del collaudo): null se non configurato o non raggiungibile. */
function prova_db_lettura(): ?PDO
{
    static $p = false; if ($p !== false) return $p; $p = null;
    if (amb_prova()) return null; $c = prova_cfg(); if ($c['db_nome'] === '' || impostazione('prova_db_pass_c', '') === '') return null;
    $C = config(); if (strtolower($c['db_nome']) === strtolower((string)$C['db_name'])) return null;
    try { $p = new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['db_host'], (int)$c['db_porta'], $c['db_nome']), $c['db_utente'], posta_decifra(impostazione('prova_db_pass_c', '')),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_TIMEOUT => 5]); $p->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, time_zone = '+00:00'"); }
    catch (Throwable $e) { $p = null; }
    return $p;
}
/** Cartella della prova: esistente o da creare, mai la cartella della produzione né una che la contiene. */
function prova_cartella(): string
{
    $d = rtrim(prova_cfg()['cartella'], '/'); $root = realpath(dirname(__DIR__));
    if ($d === '' || $d[0] !== '/') errore('La cartella della prova deve essere un percorso completo.');
    if (!is_dir($d) && !@mkdir($d, 0755, true)) errore('Non riesco a creare la cartella della prova: ' . $d);
    $r = realpath($d);
    if ($r === $root || str_starts_with($root . '/', $r . '/')) errore('La cartella della prova non può essere quella della produzione o una che la contiene.');
    return $r;
}
/** File del programma da copiare (come aggiorna.php: senza config.php, installato.lock, .htaccess, allegati, aggiorna.php e install.php). */
function prova_file_codice(): array
{
    $R = dirname(__DIR__); $L = ['index.html', 'api.php'];
    foreach (['assets/*', 'lib/*.php', 'lib/modelli/*', 'app/*', 'app/lingue/*'] as $g) foreach (glob("$R/$g") ?: [] as $f) if (is_file($f)) $L[] = substr($f, strlen($R) + 1);
    return array_values(array_filter($L, fn($p) => preg_match('#^(index\.html|api\.php|assets/[A-Za-z0-9_.-]+\.(js|css|jpg|jpeg|png|svg|ico|webp|woff2?)|lib/[A-Za-z0-9_-]+\.php|lib/modelli/[A-Za-z0-9_.-]+|app/(lingue/)?[A-Za-z0-9_-]+\.(html|js|css|json|png))$#', $p)));
}
function prova_copia_codice(string $dir): int
{
    $R = dirname(__DIR__); $n = 0;
    foreach (prova_file_codice() as $p) {
        $da = "$R/$p"; $a = "$dir/$p";
        if (is_file($a) && filesize($a) === filesize($da) && sha1_file($a) === sha1_file($da)) continue;
        if (!is_dir(dirname($a))) @mkdir(dirname($a), 0755, true);
        if (!@copy($da, "$a.tmp") || !@rename("$a.tmp", $a)) errore("Copia non riuscita: $p");
        $n++;
    }
    return $n;
}
function prova_scrivi_config(string $dir): void
{
    $c = prova_cfg(); $C = config();
    $cfg = ['db_host' => $c['db_host'], 'db_port' => (int)$c['db_porta'], 'db_name' => $c['db_nome'], 'db_user' => $c['db_utente'], 'db_pass' => posta_decifra(impostazione('prova_db_pass_c', '')),
        'sessione_minuti' => (int)($C['sessione_minuti'] ?? 240), 'nome_app' => (string)($C['nome_app'] ?? 'IgsaFacility'), 'due_fattori' => (bool)($C['due_fattori'] ?? true),
        'email' => $C['email'] ?? [], 'mostra_codice_test' => false, 'ambiente' => 'prova', 'allegati_produzione' => cartella_allegati()];   // v310: allegati letti dalla produzione quando servono
    $ou = rtrim(impostazione('odoo_prova_url', ''), '/');   // v318: database Odoo dimostrativo per il collegamento operativo della prova (mai quello vero)
    if ($ou !== '' && $ou !== rtrim(impostazione('odoo_url', ''), '/') && preg_match('#^https://([a-z0-9\-]+)\.odoo\.com$#i', $ou, $m)) $cfg['odoo_demo'] = ['url' => $ou, 'db' => strtolower($m[1]), 'rif_db' => impostazione('odoo_mig_db', ''), 'chiave' => posta_decifra(impostazione('odoo_prova_chiave', ''))];   // chiave creata nel database dimostrativo
    $t = "<?php\n// Ambiente di prova: scritto dalla produzione (Amministrazione › Ambiente di prova) a ogni copia. Non modificare a mano.\nreturn " . var_export($cfg, true) . ";\n";
    if (@file_put_contents("$dir/config.php.tmp", $t) === false || !@rename("$dir/config.php.tmp", "$dir/config.php")) errore('Non riesco a scrivere la configurazione della prova.');
    @chmod("$dir/config.php", 0640);
}
/** Dimensione di una cartella (byte e file), con un tempo massimo. */
function prova_dim(string $d, float $fino = 0): array
{
    $b = 0; $n = 0; if (!is_dir($d)) return ['byte' => 0, 'file' => 0];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS)) as $f) { if ($f->isFile()) { $b += $f->getSize(); $n++; } if ($fino && microtime(true) > $fino) return ['byte' => $b, 'file' => $n, 'parziale' => 1]; }
    return ['byte' => $b, 'file' => $n];
}
/** Spazio occupato: prova (programma, allegati propri, database) e produzione (database, allegati per cartella). */
function prova_spazio(): array
{
    @set_time_limit(120); $fino = microtime(true) + 60; $R = [];
    $A = cartella_allegati(); $sub = [];
    foreach (scandir($A) ?: [] as $x) { if ($x === '.' || $x === '..') continue; $p = "$A/$x"; $sub[$x] = is_dir($p) ? prova_dim($p, $fino) : ['byte' => (int)@filesize($p), 'file' => 1]; }
    uasort($sub, fn($a, $b) => $b['byte'] <=> $a['byte']);
    $R['produzione'] = ['db' => (int)db()->query('SELECT SUM(data_length + index_length) FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchColumn(), 'allegati' => $sub];
    $c = prova_cfg();
    if ($c['db_nome'] !== '') {
        try { $dir = prova_cartella(); $all = prova_dim("$dir/allegati", $fino); $tot = prova_dim($dir, $fino);
            $R['prova'] = ['allegati' => $all, 'programma' => ['byte' => $tot['byte'] - $all['byte'], 'file' => $tot['file'] - $all['file']],
                'db' => (int)prova_db()->query('SELECT SUM(data_length + index_length) FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchColumn()];
        } catch (Throwable $e) { $R['prova'] = ['errore' => $e->getMessage()]; }
    }
    return $R;
}
/** Toglie la copia degli allegati dalla prova (restano .htaccess e index.html), a passi di $sec secondi. */
function prova_allegati_svuota(int $sec): array
{
    $dir = prova_cartella() . '/allegati'; $fino = microtime(true) + $sec; $n = 0;
    if (!is_dir($dir)) return ['finito' => true, 'tolti' => 0];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        $r = substr($f->getPathname(), strlen($dir) + 1);
        if (in_array($r, ['.htaccess', 'index.html'], true)) continue;
        if ($f->isDir()) @rmdir($f->getPathname()); else { @unlink($f->getPathname()); $n++; }
        if (microtime(true) > $fino) return ['finito' => false, 'tolti' => $n];
    }
    return ['finito' => true, 'tolti' => $n];
}
/** Tabelle e viste della produzione, con dimensione e righe. */
function prova_tabelle(): array
{
    $st = db()->query("SELECT table_name n, table_type t, COALESCE(data_length + index_length, 0) b, COALESCE(table_rows, 0) r FROM information_schema.tables WHERE table_schema = DATABASE() ORDER BY table_name");
    return $st->fetchAll();
}
function prova_api(string $a): void
{
    if (amb_prova()) errore('Questa funzione si usa dalla produzione.');
    if (come_attivo()) errore('Torna prima al tuo utente.');
    come_vero_admin();
    switch ($a) {
        case 'prova_stato':
            $c = prova_cfg(); $T = prova_tabelle(); $piano = json_decode(impostazione('prova_piano', ''), true) ?: null;
            json_out(['cfg' => $c, 'password' => impostazione('prova_db_pass_c', '') !== '', 'copiata' => impostazione('prova_copiata_il', ''), 'piano' => $piano,
                'tabelle' => array_map(fn($x) => ['nome' => $x['n'], 'vista' => $x['t'] === 'VIEW', 'mb' => round((int)$x['b'] / 1048576, 1), 'righe' => (int)$x['r']], $T),
                'soglia' => PROVA_MB_STRUTTURA, 'allegati' => cartella_allegati()]);
        case 'prova_cfg_salva':
            $in = input(); $c = prova_cfg();
            foreach (['cartella', 'url', 'db_host', 'db_nome', 'db_utente'] as $k) if (isset($in[$k])) $c[$k] = trim((string)$in[$k]);
            if (isset($in['db_porta'])) $c['db_porta'] = max(1, (int)$in['db_porta']);
            if ($c['url'] !== '' && !preg_match('#^https://[a-z0-9.-]+(/[A-Za-z0-9_/-]*)?$#i', $c['url'])) errore('Indirizzo della prova non valido (https://…).');
            prova_imposta('prova_cfg', json_encode($c, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            if (($in['db_pass'] ?? '') !== '') prova_imposta('prova_db_pass_c', posta_cifra((string)$in['db_pass']));
            registra('prova_cfg', $c['db_nome'] . ' · ' . $c['cartella']); json_out(['ok' => true]);
        case 'prova_verifica':
            $p = prova_db(); $dir = prova_cartella();
            json_out(['ok' => true, 'db' => (string)$p->query('SELECT DATABASE()')->fetchColumn(), 'tabelle' => (int)$p->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchColumn(),
                'cartella' => $dir, 'scrivibile' => is_writable($dir)]);
        case 'prova_passo':
            @set_time_limit(120); $in = input(); $passo = (string)($in['passo'] ?? '');
            if ($passo === 'inizio') {
                $p = prova_db(); $dir = prova_cartella(); $tutto = !empty($in['tutto']);
                $T = prova_tabelle(); $tab = []; $str = []; $viste = [];
                foreach ($T as $x) { if ($x['t'] === 'VIEW') { $viste[] = $x['n']; continue; } $tab[] = $x['n']; if (!$tutto && (int)$x['b'] > PROVA_MB_STRUTTURA * 1048576) $str[] = $x['n']; }
                $imp = ['segnalazioni' => 0, 'esiti' => 0]; if (function_exists('col_importa_da_prova') && tabella_esiste('col_segnalazioni')) $imp = col_importa_da_prova();   // v313: prima si salvano segnalazioni ed esiti della prova
                $nf = prova_copia_codice($dir); prova_scrivi_config($dir);
                $piano = ['tabelle' => $tab, 'struttura' => $str, 'viste' => $viste, 'i' => 0, 'ultimo' => null, 'righe' => 0, 'inizio' => gmdate('Y-m-d H:i:s'), 'allegati' => false, 'fase' => 'tabelle', 'file' => $nf];
                prova_imposta('prova_piano', json_encode($piano)); registra('prova_copia', 'inizio · ' . count($tab) . ' tabelle · dalla prova: ' . $imp['segnalazioni'] . ' segnalazioni, ' . $imp['esiti'] . ' esiti del collaudo');
                json_out(['piano' => $piano]);
            }
            $piano = json_decode(impostazione('prova_piano', ''), true) ?: errore('Ricomincia la copia.');
            $p = prova_db(); $fine = microtime(true) + 15;
            if ($passo === 'tabelle') {
                while ($piano['i'] < count($piano['tabelle']) && microtime(true) < $fine) {
                    $t = $piano['tabelle'][$piano['i']]; $q = '`' . str_replace('`', '``', $t) . '`';
                    if ($piano['ultimo'] === null) {
                        $cr = db()->query("SHOW CREATE TABLE $q")->fetch(PDO::FETCH_NUM)[1];
                        $p->exec("DROP VIEW IF EXISTS $q"); $p->exec("DROP TABLE IF EXISTS $q"); $p->exec($cr);
                        $piano['ultimo'] = in_array($t, $piano['struttura'], true) ? 'fatto' : 0;
                    }
                    if ($piano['ultimo'] !== 'fatto') {
                        $col = array_column(db()->query("SELECT column_name c FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = " . db()->quote($t) . " AND extra NOT LIKE '%GENERATED%' ORDER BY ordinal_position")->fetchAll(), 'c');
                        $pk = array_column(db()->query("SELECT column_name c FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = " . db()->quote($t) . " AND constraint_name = 'PRIMARY' ORDER BY ordinal_position")->fetchAll(), 'c');
                        $cols = implode(', ', array_map(fn($c) => '`' . str_replace('`', '``', $c) . '`', $col));
                        $num = count($pk) === 1 && (int)db()->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = " . db()->quote($t) . " AND column_name = " . db()->quote($pk[0]) . " AND data_type IN ('int','bigint','smallint','mediumint','tinyint')")->fetchColumn() > 0;
                        $lim = (int)db()->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = " . db()->quote($t) . " AND data_type IN ('mediumblob','longblob','mediumtext','longtext')")->fetchColumn() ? 25 : 500;   // righe grandi: lotti piccoli
                        while (microtime(true) < $fine) {
                            if ($num) { $k = '`' . $pk[0] . '`'; $R = db()->query("SELECT $cols FROM $q WHERE $k > " . (int)$piano['ultimo'] . " ORDER BY $k LIMIT $lim")->fetchAll(PDO::FETCH_NUM); }
                            else $R = db()->query("SELECT $cols FROM $q" . ($pk ? ' ORDER BY ' . implode(', ', array_map(fn($c) => "`$c`", $pk)) : '') . ' LIMIT ' . $lim . ' OFFSET ' . (int)$piano['ultimo'])->fetchAll(PDO::FETCH_NUM);
                            if (!$R) { $piano['ultimo'] = 'fatto'; break; }
                            $lotto = []; $peso = 0;
                            $scrivi = function () use (&$lotto, &$peso, $p, $q, $cols, $col) {
                                if (!$lotto) return; $ph = '(' . implode(', ', array_fill(0, count($col), '?')) . ')';
                                $p->prepare("INSERT INTO $q ($cols) VALUES " . implode(', ', array_fill(0, count($lotto), $ph)))->execute(array_merge(...$lotto)); $lotto = []; $peso = 0;
                            };
                            foreach ($R as $r) { $lotto[] = $r; foreach ($r as $v) $peso += is_string($v) ? strlen($v) : 8; if ($peso > 2000000 || count($lotto) >= 200) $scrivi(); }
                            $scrivi();
                            $piano['righe'] += count($R);
                            $piano['ultimo'] = $num ? (int)end($R)[array_search($pk[0], $col, true)] : (int)$piano['ultimo'] + count($R);
                            if (count($R) < $lim) { $piano['ultimo'] = 'fatto'; break; }
                        }
                    }
                    if ($piano['ultimo'] === 'fatto') { $piano['i']++; $piano['ultimo'] = null; }
                }
                if ($piano['i'] >= count($piano['tabelle'])) $piano['fase'] = 'viste';
                prova_imposta('prova_piano', json_encode($piano)); json_out(['piano' => $piano]);
            }
            if ($passo === 'viste') {
                $resta = $piano['viste']; $err = '';
                for ($giro = 0; $resta && $giro < 6; $giro++) {
                    $ancora = [];
                    foreach ($resta as $v) {
                        $q = '`' . str_replace('`', '``', $v) . '`';
                        $cr = db()->query("SHOW CREATE VIEW $q")->fetch(PDO::FETCH_NUM)[1];
                        $cr = preg_replace('/\sDEFINER=`[^`]*`@`[^`]*`/', '', $cr); $cr = preg_replace('/SQL SECURITY DEFINER/', 'SQL SECURITY INVOKER', $cr);
                        try { $p->exec("DROP TABLE IF EXISTS $q"); $p->exec("DROP VIEW IF EXISTS $q"); $p->exec($cr); } catch (Throwable $e) { $ancora[] = $v; $err = $e->getMessage(); }
                    }
                    $resta = $ancora;
                }
                if ($resta) errore('Viste non create: ' . implode(', ', $resta) . ' (' . mb_substr($err, 0, 200) . ')');
                $piano['fase'] = 'fine'; prova_imposta('prova_piano', json_encode($piano)); json_out(['piano' => $piano]);
            }
            if ($passo === 'fine') {
                $c = prova_cfg(); $pw = posta_decifra(impostazione('prova_db_pass_c', ''));
                $p->exec("DELETE FROM impostazioni WHERE chiave LIKE 'deploy\\_%' OR chiave LIKE 'prova\\_%'");
                // la chiave dell'IA si ricifra con la chiave della prova (gli altri segreti in prova restano illeggibili)
                $k = posta_decifra(impostazione('ia_chiave', ''));
                if ($k !== '') { $iv = random_bytes(12); $tag = ''; $kp = hash('sha256', 'igsa-posta|' . $pw . '|' . $c['db_nome'], true);
                    $x = openssl_encrypt($k, 'aes-256-gcm', $kp, OPENSSL_RAW_DATA, $iv, $tag);
                    $p->prepare("UPDATE impostazioni SET valore = ? WHERE chiave = 'ia_chiave'")->execute([base64_encode($iv . $tag . $x)]); }
                $p->prepare("INSERT INTO impostazioni (chiave, valore) VALUES ('ambiente_copiato_il', ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)")->execute([gmdate('Y-m-d H:i:s')]);
                $dir = prova_cartella(); foreach (glob("$dir/lib/sessioni/sess_*") ?: [] as $f) @unlink($f);   // tutti escono dalla prova: i dati sono cambiati
                $piano['fase'] = $piano['allegati'] ? 'allegati' : 'finita'; $piano['fine'] = gmdate('Y-m-d H:i:s');
                prova_imposta('prova_piano', json_encode($piano)); prova_imposta('prova_copiata_il', $piano['fine']);
                registra('prova_copia', 'fine · ' . $piano['righe'] . ' righe' . ($piano['struttura'] ? ' · solo struttura: ' . implode(', ', $piano['struttura']) : ''));
                json_out(['piano' => $piano]);
            }
            if ($passo === 'allegati') {
                $da = cartella_allegati(); $dir = prova_cartella() . '/allegati'; if (!is_dir($dir)) @mkdir($dir, 0750, true);
                $elenco = "$dir/.copia_elenco.json";
                if (!is_file($elenco)) { $L = [];
                    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($da, FilesystemIterator::SKIP_DOTS));
                    foreach ($it as $f) { $r = substr($f->getPathname(), strlen($da) + 1); if ($f->isFile() && !str_starts_with($r, 'backup_') && !str_starts_with(basename($r), '.') && !str_ends_with($r, '.lock')) $L[] = $r; }
                    file_put_contents($elenco, json_encode(['L' => $L, 'i' => 0])); }
                $E = json_decode((string)file_get_contents($elenco), true);
                while ($E['i'] < count($E['L']) && microtime(true) < $fine) {
                    $r = $E['L'][$E['i']++]; $s = "$da/$r"; $t = "$dir/$r";
                    if (is_file($s) && (!is_file($t) || filesize($t) !== filesize($s))) { if (!is_dir(dirname($t))) @mkdir(dirname($t), 0750, true); @copy($s, $t); }
                }
                $piano['allegatiFatti'] = $E['i']; $piano['allegatiTot'] = count($E['L']);
                if ($E['i'] >= count($E['L'])) { @unlink($elenco); $piano['fase'] = 'finita'; registra('prova_copia', 'allegati · ' . count($E['L']) . ' file'); }
                else file_put_contents($elenco, json_encode($E));
                prova_imposta('prova_piano', json_encode($piano)); json_out(['piano' => $piano]);
            }
            errore('Passo sconosciuto.');
        case 'prova_codice':   // dopo un rilascio: solo il codice (e la configurazione), senza toccare i dati della prova
            $dir = prova_cartella(); $n = prova_copia_codice($dir); prova_scrivi_config($dir); registra('prova_codice', "$n file"); json_out(['ok' => true, 'file' => $n]);
        case 'prova_spazio':
            json_out(prova_spazio());
        case 'prova_allegati_svuota':   // v310: la prova non tiene più la copia degli allegati: li prende dalla produzione quando servono
            $r = prova_allegati_svuota(15); if ($r['finito']) registra('prova_allegati_svuota', $r['tolti'] . ' file'); json_out($r);
    }
}

/* ================= v316: banco di prova a più riquadri =================
   Solo in prova e solo per l'amministratore generale vero: nella stessa pagina più riquadri del gestionale,
   ognuno con un utente diverso. Ogni riquadro manda l'intestazione X-Come-Pannello; per quella richiesta la
   sessione diventa «Agisci come» l'utente del riquadro (con la sua azienda e divisione), poi torna com'era. */
const BANCO_MAX = 6;
function banco_applica(): void
{
    $t = (string)($_SERVER['HTTP_X_COME_PANNELLO'] ?? '');
    if ($t === '') return;
    $p = $_SESSION['pannelli'][$t] ?? null;
    if (!amb_prova() || !$p || empty($_SESSION['uid']) || time() - (int)$p['creato'] > COME_ORE * 3600) { $GLOBALS['BANCO_NEGATO'] = true; return; }
    $GLOBALS['BANCO'] = ['t' => $t, 'az' => $_SESSION['azienda'] ?? 0, 'div' => $_SESSION['divisione'] ?? 0, 'come' => $_SESSION['come'] ?? null];
    $_SESSION['azienda'] = (int)$p['az']; $_SESSION['divisione'] = (int)$p['div'];
    $_SESSION['come'] = ['uid' => (int)$p['uid'], 'da' => (int)$_SESSION['uid'], 'daUser' => (string)$p['daUser'], 'daNome' => (string)$p['daNome'], 'scrive' => true, 'dal' => (int)$p['creato'], 'az' => 0, 'div' => 0];
    register_shutdown_function('banco_ripristina');
}
/** A fine richiesta: la scelta di azienda/divisione resta al riquadro, la sessione torna quella vera. */
function banco_ripristina(): void
{
    $b = $GLOBALS['BANCO'] ?? null; if (!$b || session_status() !== PHP_SESSION_ACTIVE) return;
    if (isset($_SESSION['pannelli'][$b['t']])) { $_SESSION['pannelli'][$b['t']]['az'] = (int)($_SESSION['azienda'] ?? 0); $_SESSION['pannelli'][$b['t']]['div'] = (int)($_SESSION['divisione'] ?? 0); }
    $_SESSION['azienda'] = $b['az']; $_SESSION['divisione'] = $b['div'];
    if ($b['come']) $_SESSION['come'] = $b['come']; else unset($_SESSION['come']);
    $GLOBALS['BANCO'] = null;
}
function banco_controlla(string $a): void
{
    if (!empty($GLOBALS['BANCO_NEGATO'])) errore('Riquadro del banco di prova scaduto: chiudilo e riaprilo dal banco.', 401);
    if (!empty($GLOBALS['BANCO']) && in_array($a, ['login', 'verifica_otp', 'reinvia_otp', 'logout', 'come_inizia', 'come_fine', 'come_app_ticket', 'banco_apri', 'banco_chiudi', 'banco_elenco'], true))
        errore('Dal riquadro del banco di prova non si può: usa la pagina principale.', 403);
}
function banco_api(string $a): void
{
    $v = come_vero_admin(); if (!amb_prova()) errore('Il banco di prova si usa solo nell\'ambiente di prova.', 403);
    $pan = $_SESSION['pannelli'] ?? [];
    foreach ($pan as $t => $p) if (time() - (int)$p['creato'] > COME_ORE * 3600) unset($pan[$t]);
    switch ($a) {
        case 'banco_apri':
            $id = (int)(input()['utenteId'] ?? 0);
            $st = db()->prepare("SELECT * FROM utenti WHERE id = ? AND attivo = 1 AND ruolo <> 'admin'"); $st->execute([$id]); $t = $st->fetch();
            if (!$t) errore('Utente non trovato, non attivo o amministratore generale.');
            if (utente_solo_app($t)) errore('Questo utente usa solo l\'app: aprilo nel riquadro dell\'app.');
            if (count($pan) >= BANCO_MAX) errore('Al massimo ' . BANCO_MAX . ' riquadri aperti: chiudine uno.');
            $tok = bin2hex(random_bytes(16));
            $pan[$tok] = ['uid' => $id, 'az' => 0, 'div' => 0, 'creato' => time(), 'daUser' => $v['username'], 'daNome' => $v['nome'] ?: $v['username']];
            $_SESSION['pannelli'] = $pan;
            registra('banco_apri', ($t['nome'] ?: $t['username']) . ' (' . $t['username'] . ')');
            json_out(['token' => $tok, 'nome' => $t['nome'] ?: $t['username'], 'username' => $t['username']]);
        case 'banco_chiudi':
            unset($pan[(string)(input()['token'] ?? '')]); $_SESSION['pannelli'] = $pan; json_out(['ok' => true]);
        case 'banco_elenco':
            $o = [];
            foreach ($pan as $t => $p) { $st = db()->prepare('SELECT nome, username FROM utenti WHERE id = ?'); $st->execute([(int)$p['uid']]); $r = $st->fetch() ?: ['nome' => '', 'username' => '?']; $o[] = ['token' => $t, 'uid' => (int)$p['uid'], 'nome' => $r['nome'] ?: $r['username'], 'username' => $r['username']]; }
            $_SESSION['pannelli'] = $pan; json_out(['pannelli' => $o, 'max' => BANCO_MAX]);
    }
}
