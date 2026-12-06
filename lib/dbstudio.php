<?php
/**
 * Database (v200, schema 126): Amministrazione → Database, solo per l'amministratore generale.
 * - Query SQL in sola lettura: una sola istruzione SELECT / WITH / EXPLAIN / SHOW / DESCRIBE, eseguita su una connessione a parte dentro una
 *   transazione READ ONLY con un tempo massimo; niente tabelle e colonne con segreti (password, token, impostazioni), niente file né blocchi.
 * - Struttura e relazioni: tabelle, campi, indici, chiavi esterne (in uscita e in entrata), controlli; dalle informazioni del database.
 * - Tabelle personalizzate: solo tabelle con il prefisso «cx_» (il programma non le usa), con campi, proprietà, indici e collegamenti
 *   alle altre tabelle. Le tabelle del programma si vedono ma non si modificano. Ogni modifica è nel registro con l'istruzione eseguita;
 *   prima di togliere un campo o una tabella con dati, i dati si archiviano cifrati in allegati/archivio.
 */
declare(strict_types=1);

const DBS_PREFISSO = 'cx_';
const DBS_MAX_RIGHE = 5000;
const DBS_SECONDI = 20;
/** Tabelle e colonne con segreti: non si leggono da qui. */
const DBS_VIETATE_TAB = ['impostazioni', 'dispositivi_fidati', 'login_tentativi'];
const DBS_VIETATE_COL = ['password_hash', 'token_hash', 'deploy_hash', 'token_timbra', 'otp', 'segreto'];
/** Tipi dei campi delle tabelle personalizzate: chiave => [etichetta, con lunghezza, con decimali]. */
const DBS_TIPI = ['testo' => ['Testo', true, false], 'testo_lungo' => ['Testo lungo', false, false], 'intero' => ['Numero intero', false, false],
    'decimale' => ['Numero con decimali', true, true], 'data' => ['Data', false, false], 'data_ora' => ['Data e ora', false, false], 'si_no' => ['Sì / No', false, false],
    'elenco' => ['Elenco di valori', false, false], 'collegamento' => ['Collegamento a un\'altra tabella', false, false]];

/** v126: query salvate e descrizioni delle tabelle personalizzate. */
function dbs_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS dbs_query (id INT AUTO_INCREMENT PRIMARY KEY, nome VARCHAR(120) NOT NULL, testo TEXT NOT NULL, note VARCHAR(500) NOT NULL DEFAULT '',
        creato DATETIME NULL DEFAULT CURRENT_TIMESTAMP, creato_da VARCHAR(60) NOT NULL DEFAULT '', aggiornato DATETIME NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '', UNIQUE KEY uk_dbsq (nome)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS dbs_tabelle (nome VARCHAR(64) PRIMARY KEY, etichetta VARCHAR(120) NOT NULL DEFAULT '', descrizione VARCHAR(1000) NOT NULL DEFAULT '',
        creato DATETIME NULL DEFAULT CURRENT_TIMESTAMP, creato_da VARCHAR(60) NOT NULL DEFAULT '', aggiornato DATETIME NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
        CONSTRAINT ck_dbst_nome CHECK (nome LIKE 'cx\\_%')) $T");
}

/** Solo l'amministratore generale. */
function dbs_richiedi(): array
{
    $u = richiedi();
    $st = db()->prepare('SELECT ruolo FROM utenti WHERE id = ?'); $st->execute([$u['id']]);
    if ($st->fetchColumn() !== 'admin') errore('Solo l\'amministratore generale usa la sezione Database.', 403);
    return $u;
}
/** Connessione a parte per le query (non tocca quella del programma). */
function dbs_pdo(): PDO
{
    $c = config();
    $pdo = new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['db_host'], (int)($c['db_port'] ?? 3306), $c['db_name']), $c['db_user'], $c['db_pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_NUM, PDO::ATTR_EMULATE_PREPARES => true]);
    $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, time_zone = '+00:00'");
    return $pdo;
}
/** Testo della query senza commenti e senza il contenuto delle stringhe (per i controlli). */
function dbs_scheletro(string $q): string
{
    $o = ''; $n = strlen($q); $str = null;
    for ($i = 0; $i < $n; $i++) {
        $c = $q[$i]; $d = $q[$i + 1] ?? '';
        if ($str !== null) { if ($c === '\\') { $i++; continue; } if ($c === $str) { if ($d === $str) { $i++; continue; } $str = null; $o .= $c; } continue; }
        if ($c === '`') { $e = strpos($q, '`', $i + 1); if ($e === false) errore('Un nome tra apici inversi non è chiuso.'); $o .= ' ' . substr($q, $i + 1, $e - $i - 1) . ' '; $i = $e; continue; }   // i nomi tra apici inversi restano (si controllano)
        if ($c === "'" || $c === '"') { $str = $c; $o .= $c; continue; }
        if ($c === '-' && $d === '-') { while ($i < $n && $q[$i] !== "\n") $i++; $o .= ' '; continue; }
        if ($c === '#') { while ($i < $n && $q[$i] !== "\n") $i++; $o .= ' '; continue; }
        if ($c === '/' && $d === '*') { $e = strpos($q, '*/', $i + 2); if ($e === false) errore('Commento non chiuso.'); $i = $e + 1; $o .= ' '; continue; }
        $o .= $c;
    }
    if ($str !== null) errore('Una stringa non è chiusa.');
    return $o;
}
/** Controlla che la query sia una sola istruzione di lettura e non tocchi segreti; restituisce la query pulita (senza «;» finale). */
function dbs_controlla(string $q): string
{
    $q = trim($q); if ($q === '') errore('Scrivi la query.');
    if (mb_strlen($q) > 20000) errore('Query troppo lunga.');
    $s = dbs_scheletro($q);
    $s = rtrim(trim($s), "; \n\r\t"); $q = rtrim($q, "; \n\r\t");
    if (str_contains($s, ';')) errore('Una query per volta: togli il «;» in mezzo.');
    $low = strtolower(preg_replace('/\s+/', ' ', $s));
    if (!preg_match('/^(select|with|explain|show|describe|desc)\b/', ltrim($low, ' ('))) errore('Qui si eseguono solo query di lettura: SELECT, WITH, EXPLAIN, SHOW, DESCRIBE.');
    foreach (['into outfile', 'into dumpfile', 'load_file', 'for update', 'lock in share mode', 'get_lock', 'release_lock', 'sleep(', 'benchmark(', 'sys_exec', 'show grants'] as $x)
        if (str_contains(str_replace(' (', '(', $low), $x)) errore("Nella query non è ammesso «{$x}».");
    if (preg_match('/\binto\s+@/', $low)) errore('Nella query non si assegnano variabili.');
    if (preg_match('/\b(mysql|performance_schema|sys)\s*\./', $low)) errore('Gli schemi di sistema del database non si leggono da qui.');
    foreach (DBS_VIETATE_TAB as $t) if (preg_match('/[`\s,.(]' . $t . '[`\s,)]|[`\s,.(]' . $t . '$/', " $low ")) errore("La tabella $t contiene impostazioni e segreti: non si legge da qui.");
    foreach (DBS_VIETATE_COL as $c) if (preg_match('/\b' . $c . '\b/', $low)) errore("La colonna $c contiene segreti: non si legge da qui.");
    if (preg_match('/select\s+(distinct\s+)?\*|\.\*/', $low)) {   // con l'asterisco: le tabelle con colonne segrete vanno scritte colonna per colonna
        foreach (['utenti', 'app_dispositivi', 'dipendenti'] as $t) if (preg_match('/\b(from|join)\s+`?' . $t . '`?\b/', $low)) {
            $sec = db()->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$t' AND COLUMN_NAME IN ('" . implode("','", DBS_VIETATE_COL) . "')")->fetchColumn();
            if ((int)$sec) errore("La tabella $t ha colonne con segreti: invece di * scrivi le colonne che ti servono.");
        }
    }
    return $q;
}
/** Esegue la query in sola lettura: colonne, righe (al massimo DBS_MAX_RIGHE), tempo. */
function dbs_esegui(string $q): array
{
    $q = dbs_controlla($q);
    $pdo = dbs_pdo(); $t0 = microtime(true);
    try {
        $pdo->exec('SET SESSION TRANSACTION READ ONLY'); $pdo->exec('START TRANSACTION READ ONLY');
        $st = $pdo->query('SET STATEMENT max_statement_time = ' . DBS_SECONDI . ' FOR ' . $q);
        $col = []; for ($i = 0; $i < $st->columnCount(); $i++) { $m = $st->getColumnMeta($i); $col[] = ['nome' => $m['name'], 'tabella' => $m['table'] ?? '', 'tipo' => $m['native_type'] ?? ''];
            if (in_array(strtolower((string)$m['name']), DBS_VIETATE_COL, true)) errore("La colonna {$m['name']} contiene segreti: non si legge da qui."); }
        $righe = []; $troppe = false;
        while (($r = $st->fetch()) !== false) { if (count($righe) >= DBS_MAX_RIGHE) { $troppe = true; break; } $righe[] = $r; }
        $st->closeCursor(); $pdo->exec('ROLLBACK');
    } catch (PDOException $e) {
        $m = $e->getMessage();
        if (str_contains($m, '1969') || str_contains($m, 'max_statement_time')) errore('La query ha superato il tempo massimo di ' . DBS_SECONDI . ' secondi: restringila (WHERE, LIMIT).');
        if (str_contains($m, '1792')) errore('Qui si eseguono solo query di lettura.');
        errore('Errore SQL: ' . preg_replace('/^SQLSTATE\[\w+\]: [^:]+: \d+ /', '', $m));
    }
    return ['colonne' => $col, 'righe' => $righe, 'troppe' => $troppe, 'ms' => (int)round((microtime(true) - $t0) * 1000), 'max' => DBS_MAX_RIGHE];
}

/** Struttura del database: tabelle, campi, indici, chiavi esterne, controlli. */
function dbs_struttura(): array
{
    $pdo = db(); $S = "TABLE_SCHEMA = DATABASE()";
    $T = []; foreach ($pdo->query("SELECT TABLE_NAME, TABLE_TYPE, TABLE_ROWS, TABLE_COMMENT, DATA_LENGTH + INDEX_LENGTH dim FROM information_schema.TABLES WHERE $S ORDER BY TABLE_NAME") as $r)
        $T[$r['TABLE_NAME']] = ['nome' => $r['TABLE_NAME'], 'vista' => $r['TABLE_TYPE'] === 'VIEW' ? 1 : 0, 'righe' => (int)$r['TABLE_ROWS'], 'commento' => $r['TABLE_COMMENT'], 'byte' => (int)$r['dim'],
            'personalizzata' => str_starts_with($r['TABLE_NAME'], DBS_PREFISSO) ? 1 : 0, 'campi' => [], 'indici' => [], 'fk' => [], 'controlli' => []];
    foreach ($pdo->query("SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, COLUMN_KEY, EXTRA, COLUMN_COMMENT, GENERATION_EXPRESSION FROM information_schema.COLUMNS WHERE $S ORDER BY TABLE_NAME, ORDINAL_POSITION") as $r)
        if (isset($T[$r['TABLE_NAME']])) $T[$r['TABLE_NAME']]['campi'][] = ['nome' => $r['COLUMN_NAME'], 'tipo' => $r['COLUMN_TYPE'], 'null' => $r['IS_NULLABLE'] === 'YES' ? 1 : 0, 'default' => $r['COLUMN_DEFAULT'] === 'NULL' ? null : $r['COLUMN_DEFAULT'],
            'chiave' => $r['COLUMN_KEY'], 'extra' => $r['EXTRA'], 'commento' => $r['COLUMN_COMMENT'], 'calcolato' => $r['GENERATION_EXPRESSION'] ?: '', 'segreto' => in_array($r['COLUMN_NAME'], DBS_VIETATE_COL, true) ? 1 : 0];
    foreach ($pdo->query("SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) c FROM information_schema.STATISTICS WHERE $S GROUP BY TABLE_NAME, INDEX_NAME, NON_UNIQUE ORDER BY TABLE_NAME, INDEX_NAME = 'PRIMARY' DESC, INDEX_NAME") as $r)
        if (isset($T[$r['TABLE_NAME']])) $T[$r['TABLE_NAME']]['indici'][] = ['nome' => $r['INDEX_NAME'], 'unico' => (int)$r['NON_UNIQUE'] ? 0 : 1, 'campi' => explode(',', $r['c'])];
    foreach ($pdo->query("SELECT k.TABLE_NAME, k.CONSTRAINT_NAME, k.COLUMN_NAME, k.REFERENCED_TABLE_NAME, k.REFERENCED_COLUMN_NAME, r.DELETE_RULE, r.UPDATE_RULE FROM information_schema.KEY_COLUMN_USAGE k
        JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME AND r.TABLE_NAME = k.TABLE_NAME
        WHERE k.$S AND k.REFERENCED_TABLE_NAME IS NOT NULL ORDER BY k.TABLE_NAME, k.CONSTRAINT_NAME, k.ORDINAL_POSITION") as $r)
        if (isset($T[$r['TABLE_NAME']])) $T[$r['TABLE_NAME']]['fk'][] = ['nome' => $r['CONSTRAINT_NAME'], 'campo' => $r['COLUMN_NAME'], 'tabella' => $r['REFERENCED_TABLE_NAME'], 'rif' => $r['REFERENCED_COLUMN_NAME'],
            'cancella' => $r['DELETE_RULE'], 'aggiorna' => $r['UPDATE_RULE']];
    foreach ($pdo->query("SELECT TABLE_NAME, CONSTRAINT_NAME, CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() ORDER BY TABLE_NAME, CONSTRAINT_NAME") as $r)
        if (isset($T[$r['TABLE_NAME']])) $T[$r['TABLE_NAME']]['controlli'][] = ['nome' => $r['CONSTRAINT_NAME'], 'regola' => $r['CHECK_CLAUSE']];
    $D = []; foreach ($pdo->query('SELECT * FROM dbs_tabelle') as $r) $D[$r['nome']] = $r;
    foreach ($T as $n => &$t) if (isset($D[$n])) { $t['etichetta'] = $D[$n]['etichetta']; $t['descrizione'] = $D[$n]['descrizione']; } unset($t);
    return array_values($T);
}

/* ---------------- tabelle personalizzate ---------------- */
function dbs_nome(string $n, string $cosa): string
{
    $n = strtolower(trim($n));
    if (!preg_match('/^[a-z][a-z0-9_]{0,59}$/', $n)) errore("$cosa: solo lettere minuscole, numeri e «_», iniziando con una lettera (al massimo 60 caratteri).");
    if (in_array($n, ['select', 'from', 'where', 'table', 'order', 'group', 'key', 'index', 'default', 'check', 'values', 'primary', 'references', 'constraint'], true)) errore("$cosa: «{$n}» è una parola riservata.");
    return $n;
}
function dbs_tab_cx(string $t): string
{
    $t = dbs_nome($t, 'Tabella');
    if (!str_starts_with($t, DBS_PREFISSO)) errore('Si modificano solo le tabelle personalizzate (con il prefisso ' . DBS_PREFISSO . ').');
    if (!tabella_esiste($t)) errore("La tabella $t non esiste.");
    return $t;
}
/** Definizione SQL di un campo dalla descrizione: tipo, lunghezza, decimali, obbligatorio, valore predefinito, elenco, etichetta. */
function dbs_def_campo(array $c, PDO $pdo): array
{
    $tipo = (string)($c['tipo'] ?? ''); if (!isset(DBS_TIPI[$tipo])) errore('Tipo del campo non valido.');
    $nn = !empty($c['obbligatorio']); $def = $c['predefinito'] ?? ''; $def = $def === null ? '' : (string)$def; $chk = null;
    switch ($tipo) {
        case 'testo': $l = (int)($c['lunghezza'] ?? 100); if ($l < 1 || $l > 2000) errore('Lunghezza del testo tra 1 e 2000.'); $sql = "VARCHAR($l)"; break;
        case 'testo_lungo': $sql = 'TEXT'; $def = ''; break;
        case 'intero': $sql = 'INT'; if ($def !== '' && !preg_match('/^-?\d+$/', $def)) errore('Valore predefinito: un numero intero.'); break;
        case 'decimale': $p = (int)($c['lunghezza'] ?? 12); $s = (int)($c['decimali'] ?? 2); if ($p < 1 || $p > 30 || $s < 0 || $s > 10 || $s > $p) errore('Cifre totali tra 1 e 30, decimali tra 0 e 10.');
            $sql = "DECIMAL($p,$s)"; if ($def !== '' && !is_numeric(str_replace(',', '.', $def))) errore('Valore predefinito: un numero.'); $def = str_replace(',', '.', $def); break;
        case 'data': $sql = 'DATE'; if ($def !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $def)) errore('Valore predefinito: data AAAA-MM-GG.'); break;
        case 'data_ora': $sql = 'DATETIME'; if ($def !== '' && strtoupper($def) !== 'CURRENT_TIMESTAMP' && !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $def)) errore('Valore predefinito: data e ora o CURRENT_TIMESTAMP.'); break;
        case 'si_no': $sql = 'TINYINT(1)'; $nn = true; $def = $def === '1' ? '1' : '0'; $chk = 'IN (0, 1)'; break;
        case 'elenco': $V = array_values(array_unique(array_filter(array_map(fn($v) => trim((string)$v), (array)($c['valori'] ?? [])), fn($v) => $v !== '')));
            if (!$V) errore('Indica i valori dell\'elenco.'); foreach ($V as $v) if (mb_strlen($v) > 60) errore('Ogni valore dell\'elenco al massimo 60 caratteri.');
            $sql = 'ENUM(' . implode(', ', array_map(fn($v) => $pdo->quote($v), $V)) . ')'; if ($def !== '' && !in_array($def, $V, true)) errore('Il valore predefinito deve essere uno dei valori dell\'elenco.'); break;
        case 'collegamento': $sql = 'INT'; $def = ''; break;
    }
    $sql .= $nn ? ' NOT NULL' : ' NULL';
    if ($def !== '') $sql .= ' DEFAULT ' . ($tipo === 'data_ora' && strtoupper($def) === 'CURRENT_TIMESTAMP' ? 'CURRENT_TIMESTAMP' : (in_array($tipo, ['intero', 'decimale', 'si_no'], true) ? $def : $pdo->quote($def)));
    $et = mb_substr(trim((string)($c['etichetta'] ?? '')), 0, 200); if ($et !== '') $sql .= ' COMMENT ' . $pdo->quote($et);
    if (in_array($tipo, ['intero', 'decimale'], true)) {   // minimo e massimo come controllo del database
        $mn = trim((string)($c['minimo'] ?? '')); $mx = trim((string)($c['massimo'] ?? ''));
        foreach ([$mn, $mx] as $v) if ($v !== '' && !is_numeric(str_replace(',', '.', $v))) errore('Minimo e massimo: numeri.');
        $mn = str_replace(',', '.', $mn); $mx = str_replace(',', '.', $mx);
        if ($mn !== '' && $mx !== '') $chk = "BETWEEN $mn AND $mx"; elseif ($mn !== '') $chk = ">= $mn"; elseif ($mx !== '') $chk = "<= $mx";
    }
    return [$sql, $chk];
}
/** Esegue una serie di istruzioni di struttura (o le restituisce soltanto per l'anteprima) e le scrive nel registro. */
function dbs_ddl(array $sql, bool $esegui, string $cosa): array
{
    if (!$esegui) return ['anteprima' => $sql];
    foreach ($sql as $q) { db()->exec($q); registra('dbs_struttura', mb_substr($cosa . ': ' . $q, 0, 255)); }
    return ['ok' => true, 'eseguite' => $sql];
}
/** Archivia (cifrati) i dati di una tabella o di un campo prima di toglierli. */
function dbs_archivia(string $t, ?string $campo = null): ?string
{
    $n = (int)db()->query("SELECT COUNT(*) FROM `$t`" . ($campo ? " WHERE `$campo` IS NOT NULL" : ''))->fetchColumn(); if (!$n) return null;
    $R = db()->query('SELECT ' . ($campo ? "id, `$campo`" : '*') . " FROM `$t`")->fetchAll();
    $dir = cartella_allegati() . '/archivio'; @mkdir($dir, 0750, true); if (!is_file("$dir/.htaccess")) @file_put_contents("$dir/.htaccess", "Require all denied\n");
    $f = "$dir/{$t}" . ($campo ? "_$campo" : '') . '_' . gmdate('Ymd_His') . '.json';
    if (file_put_contents($f, json_encode($R, JSON_UNESCAPED_UNICODE)) === false) errore('Copia dei dati non riuscita: nulla è stato tolto.');
    require_once __DIR__ . '/backup_cifra.php'; try { $f = backup_cifra_file($f); } catch (Throwable $e) { }
    return basename($f) . " ($n righe)";
}

const DBS_CAMPI_FISSI = ['id', 'azienda_id', 'creato', 'creato_da', 'aggiornato', 'aggiornato_da'];
/** Nome di un vincolo entro 64 caratteri. */
function dbs_vincolo(string $pre, string $t, string $c): string { $n = "{$pre}_{$t}_{$c}"; return strlen($n) <= 64 ? $n : substr($n, 0, 55) . '_' . substr(sha1($n), 0, 8); }
/** Istruzioni per la chiave esterna di un campo collegamento. */
function dbs_fk_sql(string $t, string $c, array $x, bool $nullabile): string
{
    $rt = dbs_nome((string)($x['tabella'] ?? ''), 'Tabella collegata');
    $tt = db()->query("SELECT TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = " . db()->quote($rt))->fetchColumn();
    if ($tt !== 'BASE TABLE') errore("La tabella collegata $rt non esiste (o è una vista).");
    if (!db()->query("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = " . db()->quote($rt) . " AND COLUMN_NAME = 'id' AND COLUMN_KEY = 'PRI'")->fetchColumn())
        errore("La tabella $rt non ha la chiave «id»: non si può collegare.");
    $reg = strtoupper((string)($x['cancella'] ?? 'RESTRICT')); if (!in_array($reg, ['RESTRICT', 'SET NULL', 'CASCADE'], true)) $reg = 'RESTRICT';
    if ($reg === 'SET NULL' && !$nullabile) errore('«Svuota il campo» alla cancellazione vale solo per un campo non obbligatorio.');
    return 'ADD CONSTRAINT `' . dbs_vincolo('fk', $t, $c) . "` FOREIGN KEY (`$c`) REFERENCES `$rt`(id) ON DELETE $reg";
}
/** Chiave esterna e controllo esistenti di un campo. */
function dbs_vincoli_campo(string $t, string $c): array
{
    $fk = db()->query("SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = " . db()->quote($t) . " AND COLUMN_NAME = " . db()->quote($c) . " AND REFERENCED_TABLE_NAME IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN);
    $ck = db()->query("SELECT CONSTRAINT_NAME FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = " . db()->quote($t) . " AND CONSTRAINT_NAME = " . db()->quote(dbs_vincolo('ck', $t, $c)))->fetchAll(PDO::FETCH_COLUMN);
    return [$fk, $ck];
}
