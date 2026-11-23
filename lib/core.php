<?php
declare(strict_types=1);

if (!defined('PREVISTO')) { http_response_code(403); exit; }

const RUOLI = ['lettura' => 1, 'operatore' => 2, 'admin' => 3];
const REGOLE = ['Previsto', 'No previsto', 'Recupero giorno precedente', 'Recupero giorno successivo'];

function config(): array
{
    static $cfg = null;
    if ($cfg === null) {
        $file = __DIR__ . '/../config.php';
        if (!is_file($file)) {
            throw new RuntimeException('config.php mancante: copia config.sample.php come config.php e inserisci i dati del database.');
        }
        $cfg = require $file;
    }
    return $cfg;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $c = config();
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['db_host'], (int)($c['db_port'] ?? 3306), $c['db_name']);
        $pdo = new PDO($dsn, $c['db_user'], $c['db_pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec("SET time_zone = '+00:00'");
    }
    return $pdo;
}

function avvia_sessione(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_name('previsto_sess');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/\\') . '/',
        'secure' => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    session_start();
    $max = 60 * (int)(config()['sessione_minuti'] ?? 240);
    if (isset($_SESSION['uid'], $_SESSION['ultimo']) && time() - $_SESSION['ultimo'] > $max) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['ultimo'] = time();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

function json_out($data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    exit;
}

function errore(string $msg, int $status = 400): void
{
    json_out(['errore' => $msg], $status);
}

function input(): array
{
    static $in = null;
    if ($in === null) {
        $raw = file_get_contents('php://input') ?: '';
        $in = $raw === '' ? [] : json_decode($raw, true);
        if (!is_array($in)) errore('Richiesta non valida.');
    }
    return $in;
}

function utente_corrente(): ?array
{
    static $u = false;
    if ($u !== false) return $u;
    $u = null;
    if (!empty($_SESSION['uid'])) {
        $st = db()->prepare('SELECT id, username, nome, email, ruolo, attivo, cambio_password FROM utenti WHERE id = ?');
        $st->execute([$_SESSION['uid']]);
        $row = $st->fetch();
        if ($row && (int)$row['attivo'] === 1) $u = $row;
        else unset($_SESSION['uid']);
    }
    return $u;
}

function richiedi(string $ruolo): array
{
    $u = utente_corrente();
    if (!$u) errore('Sessione scaduta: accedi di nuovo.', 401);
    if (RUOLI[$u['ruolo']] < RUOLI[$ruolo]) errore('Non hai i permessi per questa operazione.', 403);
    return $u;
}

function verifica_csrf(): void
{
    $t = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($t) || !hash_equals($_SESSION['csrf'] ?? '', $t)) errore('Sessione non valida: ricarica la pagina.', 419);
}

function registra(string $azione, string $dettaglio = ''): void
{
    $u = utente_corrente();
    $st = db()->prepare('INSERT INTO registro (utente, azione, dettaglio) VALUES (?, ?, ?)');
    $st->execute([$u['username'] ?? '', $azione, mb_substr($dettaglio, 0, 255)]);
}

function ip_client(): string
{
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

/* ---------- validazione ---------- */
function testo($v, int $max, bool $obbl = false, string $campo = 'campo'): string
{
    $s = trim((string)($v ?? ''));
    if ($obbl && $s === '') errore("Il campo $campo è obbligatorio.");
    if (mb_strlen($s) > $max) errore("Il campo $campo supera $max caratteri.");
    return $s;
}

function data_iso($v, string $campo): ?string
{
    $s = trim((string)($v ?? ''));
    if ($s === '') return null;
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $s, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) errore("Data non valida in $campo.");
    return $s;
}

function ore_valide($v): string
{
    if (!is_array($v) || count($v) !== 28) errore('Le ore devono essere 28 valori (mese teorico).');
    $out = [];
    foreach ($v as $x) {
        if (!is_int($x) && !is_float($x) && !(is_string($x) && is_numeric($x))) errore('Valore di ore non numerico.');
        $f = (float)$x;
        if ($f < 0 || $f > 24) errore('Le ore giornaliere devono essere tra 0 e 24.');
        $out[] = $f;
    }
    return json_encode($out, JSON_PRESERVE_ZERO_FRACTION);
}

function regola_valida($v): string
{
    $s = mb_strtolower(trim((string)$v));
    if (str_contains($s, 'preced')) return REGOLE[2];
    if (str_contains($s, 'succes')) return REGOLE[3];
    if (str_starts_with($s, 'no')) return REGOLE[1];
    return REGOLE[0];
}

function prossimo_id_riga(): int
{
    $r = db()->query('SELECT GREATEST(COALESCE((SELECT MAX(id_riga) FROM cantieri),0), COALESCE((SELECT MAX(id_riga) FROM assunzioni),0)) AS m')->fetch();
    return (int)$r['m'] + 1;
}

/* aggiornamento automatico dello schema per installazioni già esistenti */
const SCHEMA_VERSIONE = 2;
function aggiorna_schema(): void
{
    if (($_SESSION['schema'] ?? 0) >= SCHEMA_VERSIONE) return;
    db()->exec("CREATE TABLE IF NOT EXISTS attivita_extra (
      id INT AUTO_INCREMENT PRIMARY KEY,
      anno SMALLINT NOT NULL,
      mese TINYINT NOT NULL,
      cliente_id INT NULL,
      cantiere VARCHAR(200) NOT NULL DEFAULT '',
      dipendente VARCHAR(160) NOT NULL,
      ore TEXT NOT NULL,
      note VARCHAR(255) NOT NULL DEFAULT '',
      aggiornato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
      KEY k_periodo (anno, mese),
      CONSTRAINT fk_extra_cliente FOREIGN KEY (cliente_id) REFERENCES clienti(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $_SESSION['schema'] = SCHEMA_VERSIONE;
}

function ore_mese_valide($v, int $giorni): string
{
    if (!is_array($v) || count($v) !== $giorni) errore("Le ore devono essere $giorni valori, uno per giorno del mese.");
    $out = [];
    foreach ($v as $x) {
        if (!is_int($x) && !is_float($x) && !(is_string($x) && is_numeric($x))) errore('Valore di ore non numerico.');
        $f = (float)$x;
        if ($f < 0 || $f > 24) errore('Le ore giornaliere devono essere tra 0 e 24.');
        $out[] = $f;
    }
    return json_encode($out, JSON_PRESERVE_ZERO_FRACTION);
}
