<?php
declare(strict_types=1);
define('PREVISTO', 1);
require __DIR__ . '/lib/core.php';

header('Content-Type: text/html; charset=utf-8');
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$msg = '';
$ok = false;
$fatto = is_file(__DIR__ . '/installato.lock');

function pagina(string $corpo): void
{
    echo '<!DOCTYPE html><html lang="it"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Installazione · Previsto Cantieri</title>
<style>body{font-family:system-ui,"Segoe UI",sans-serif;background:#f3f5f6;color:#16232b;margin:0;padding:40px 16px}main{max-width:520px;margin:auto;background:#fff;border:1px solid #d9e0e4;border-radius:10px;padding:28px}
h1{font-size:20px;margin:0 0 6px}p{line-height:1.5}label{display:flex;flex-direction:column;gap:4px;font-size:13px;color:#5d6b73;margin-bottom:12px}input{padding:9px;border:1px solid #d9e0e4;border-radius:6px;font-size:15px}
button{background:#0f4c5c;color:#fff;border:0;border-radius:6px;padding:10px 16px;font-size:15px;cursor:pointer}.err{background:#fde3e1;color:#b3261e;padding:10px 12px;border-radius:6px}.ok{background:#dff1e6;color:#1d6b3f;padding:10px 12px;border-radius:6px}code{background:#eef2f4;padding:1px 5px;border-radius:4px}</style></head><body><main>' . $corpo . '</main></body></html>';
    exit;
}

if ($fatto) {
    pagina('<h1>Installazione già completata</h1><p>Per sicurezza <b>elimina il file <code>install.php</code></b> dal server. Poi apri l\'<a href="./">applicazione</a>.</p>');
}

try {
    db();
} catch (Throwable $e) {
    pagina('<h1>Installazione · Previsto Cantieri</h1><p class="err">' . $h($e instanceof RuntimeException ? $e->getMessage() : 'Connessione al database non riuscita: controlla host, nome database, utente e password in config.php.') . '</p>
    <p>Dettaglio tecnico: ' . $h($e->getMessage()) . '</p>');
}

if (PHP_VERSION_ID < 80000) pagina('<h1>Versione PHP troppo vecchia</h1><p class="err">Serve PHP 8.0 o superiore (ora: ' . $h(PHP_VERSION) . '). Cambia la versione PHP dal pannello dell\'hosting.</p>');

$utenti = 0;
try { $utenti = (int)db()->query('SELECT COUNT(*) n FROM utenti')->fetch()['n']; } catch (Throwable $e) { /* tabelle non ancora create */ }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = trim((string)($_POST['username'] ?? ''));
    $nome = trim((string)($_POST['nome'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $p1 = (string)($_POST['password'] ?? '');
    $p2 = (string)($_POST['password2'] ?? '');
    if (!preg_match('/^[A-Za-z0-9._@-]{3,60}$/', $user)) $msg = 'Nome utente non valido (lettere, numeri e . _ - @, almeno 3 caratteri).';
    elseif (mb_strlen($p1) < 10 || !preg_match('/[A-Za-z]/', $p1) || !preg_match('/\d/', $p1)) $msg = 'La password deve avere almeno 10 caratteri, con lettere e numeri.';
    elseif ($p1 !== $p2) $msg = 'Le due password non coincidono.';
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $msg = 'Inserisci un indirizzo email valido: serve per ricevere il codice di accesso.';
    elseif ($utenti > 0) $msg = 'Esiste già almeno un utente: installazione già eseguita.';
    else {
        $sql = file_get_contents(__DIR__ . '/lib/schema.sql');
        $sql = preg_replace('/^--.*$/m', '', $sql);
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) db()->exec($stmt);
        aggiorna_schema();
        db()->prepare("INSERT INTO utenti (username, nome, email, password_hash, ruolo, attivo) VALUES (?, ?, ?, ?, 'admin', 1)")
            ->execute([$user, $nome, $email, password_hash($p1, PASSWORD_DEFAULT)]);
        db()->prepare("INSERT INTO registro (utente, azione, dettaglio) VALUES (?, 'installazione', 'Creato amministratore')")->execute([$user]);
        if (@file_put_contents(__DIR__ . '/installato.lock', date('c')) === false) {
            pagina('<h1>Quasi fatto</h1><p class="ok">Database e amministratore creati.</p><p class="err">Non riesco a scrivere il file <code>installato.lock</code>: crealo tu (vuoto) nella cartella dell\'applicazione via FTP, poi elimina <code>install.php</code>.</p>');
        }
        pagina('<h1>Installazione completata</h1><p class="ok">Database creato e amministratore <b>' . $h($user) . '</b> registrato.</p>
        <p><b>Ora elimina il file <code>install.php</code></b> dal server (via FTP o file manager dell\'hosting).</p><p><a href="./">Apri l\'applicazione e accedi</a></p>');
    }
}

pagina('<h1>Installazione · Previsto Cantieri</h1><p>Connessione al database riuscita. Crea le tabelle e il primo utente <b>amministratore</b>.</p>'
    . ($msg ? '<p class="err">' . $h($msg) . '</p>' : '') .
    '<form method="post" autocomplete="off">
    <label>Nome utente amministratore<input name="username" required value="' . $h($_POST['username'] ?? 'admin') . '"></label>
    <label>Nome e cognome<input name="nome" value="' . $h($_POST['nome'] ?? '') . '"></label>
    <label>Email (riceverai qui il codice di accesso)<input type="email" name="email" required value="' . $h($_POST['email'] ?? '') . '"></label>
    <label>Password (min. 10 caratteri, lettere e numeri)<input type="password" name="password" required></label>
    <label>Ripeti password<input type="password" name="password2" required></label>
    <button type="submit">Crea database e amministratore</button></form>');
