<?php
/**
 * v349: secondo fattore con codice da app di autenticazione (TOTP, RFC 6238: Google Authenticator, Microsoft Authenticator…) per gli utenti del gestionale.
 * Non riguarda l'app del telefono «IGSA lavoro» (il telefono attivato è già legato alla persona).
 * - Impostazione totp_obbligo: 'no' (resta il codice via email), 'admin' (amministratori generali e di azienda), 'tutti'.
 * - Chi deve usarlo e non l'ha ancora: entra con il codice via email e subito dopo abbina l'app (codice QR), poi riceve 10 codici di emergenza.
 * - Chi l'ha: dopo la password il codice dell'app (o un codice di emergenza, usabile una volta); niente email. «Ricorda questo dispositivo» resta (30 giorni).
 * - Segreto cifrato nel database (posta_cifra), mai mostrato di nuovo dopo l'abbinamento; un codice già usato non vale una seconda volta.
 * - L'amministratore può azzerare l'abbinamento (telefono perso o cambiato): al prossimo accesso si riabbina dopo il codice via email.
 */
if (!defined('PREVISTO')) exit;

const TOTP_PASSO = 30;
const TOTP_EMERGENZA_N = 10;
const TOTP_OBBLIGHI = ['no' => 'Nessuno (codice via email)', 'admin' => 'Amministratori', 'tutti' => 'Tutti gli utenti del gestionale'];

/** Schema 209. */
function totp_tabelle(PDO $pdo, string $T): void
{
    if (!colonna_esiste('utenti', 'totp_segreto')) $pdo->exec('ALTER TABLE utenti ADD COLUMN totp_segreto VARCHAR(255) NULL, ADD COLUMN totp_attivo_dal DATETIME NULL, ADD COLUMN totp_passo BIGINT NULL');
    $pdo->exec("CREATE TABLE IF NOT EXISTS utenti_codici_emergenza (id INT AUTO_INCREMENT PRIMARY KEY, utente_id INT NOT NULL, codice_hash CHAR(64) NOT NULL, creato DATETIME NOT NULL, usato_il DATETIME NULL,
        UNIQUE KEY uk_uce (utente_id, codice_hash), CONSTRAINT fk_uce_u FOREIGN KEY (utente_id) REFERENCES utenti(id) ON DELETE CASCADE) $T");
}

function totp_b32_enc(string $b): string
{
    $a = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $bits = ''; foreach (str_split($b) as $c) $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    $o = ''; foreach (str_split($bits, 5) as $g) $o .= $a[bindec(str_pad($g, 5, '0'))]; return $o;
}
function totp_b32_dec(string $s): string
{
    $a = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $bits = ''; foreach (str_split(strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $s))) as $c) $bits .= str_pad(decbin(strpos($a, $c)), 5, '0', STR_PAD_LEFT);
    $o = ''; foreach (str_split($bits, 8) as $g) if (strlen($g) === 8) $o .= chr(bindec($g)); return $o;
}
/** Codice a 6 cifre per il passo $t (RFC 6238, HMAC-SHA1). */
function totp_codice(string $seg, int $t): string
{
    $h = hash_hmac('sha1', pack('N2', 0, $t), totp_b32_dec($seg), true); $o = ord($h[19]) & 15;
    $n = ((ord($h[$o]) & 127) << 24) | (ord($h[$o + 1]) << 16) | (ord($h[$o + 2]) << 8) | ord($h[$o + 3]);
    return str_pad((string)($n % 1000000), 6, '0', STR_PAD_LEFT);
}
/** Passo valido (±1 passo per l'orologio del telefono) o null. */
function totp_verifica(string $seg, string $cod, ?int $ultimo = null): ?int
{
    $cod = preg_replace('/\D/', '', $cod); if (strlen($cod) !== 6) return null; $t = intdiv(time(), TOTP_PASSO);
    foreach ([0, -1, 1] as $d) { $p = $t + $d; if ($ultimo !== null && $p <= $ultimo) continue; if (hash_equals(totp_codice($seg, $p), $cod)) return $p; }
    return null;
}
function totp_obbligo(): string { $o = impostazione('totp_obbligo', 'no'); return isset(TOTP_OBBLIGHI[$o]) ? $o : 'no'; }
/** L'utente deve usare il codice da app? (amministratore generale o di almeno un'azienda per «admin») */
function totp_richiesto(array $u): bool
{
    $o = totp_obbligo(); if ($o === 'tutti') return true; if ($o !== 'admin') return false;
    if (($u['ruolo'] ?? '') === 'admin') return true;
    $st = db()->prepare('SELECT 1 FROM utenti_aziende WHERE utente_id = ? AND admin = 1 LIMIT 1'); $st->execute([(int)$u['id']]); return (bool)$st->fetchColumn();
}
function totp_attivo(array $u): bool { return !empty($u['totp_segreto']) && !empty($u['totp_attivo_dal']); }
/** Inizio dell'abbinamento (dopo password e codice via email): segreto in sessione finché il primo codice non è giusto. */
function totp_iscrizione_avvia(array $u): array
{
    $seg = totp_b32_enc(random_bytes(20));
    $_SESSION['totp_iscr'] = ['uid' => (int)$u['id'], 'username' => $u['username'], 'seg' => $seg, 'scade' => time() + 900, 'tentativi' => 0];
    $emit = nome_app(); $lab = rawurlencode($emit . ':' . $u['username']);
    return ['iscrizione' => true, 'segreto' => trim(chunk_split($seg, 4, ' ')), 'uri' => "otpauth://totp/$lab?secret=$seg&issuer=" . rawurlencode($emit) . '&algorithm=SHA1&digits=6&period=' . TOTP_PASSO];
}
/** Conferma dell'abbinamento con il primo codice: salva il segreto cifrato e crea i codici di emergenza (mostrati una volta sola). */
function totp_iscrizione_conferma(string $cod): array
{
    $p = $_SESSION['totp_iscr'] ?? null; if (!$p || time() > $p['scade']) { unset($_SESSION['totp_iscr']); errore('Abbinamento scaduto: rifai l\'accesso.', 401); }
    $passo = totp_verifica($p['seg'], $cod);
    if ($passo === null) { $_SESSION['totp_iscr']['tentativi'] = ++$p['tentativi']; if ($p['tentativi'] >= 5) { unset($_SESSION['totp_iscr']); errore('Troppi codici errati: rifai l\'accesso.', 401); }
        errore('Codice non corretto: controlla che l\'ora del telefono sia giusta e inserisci il codice che vedi adesso nell\'app.'); }
    $uid = (int)$p['uid'];
    db()->prepare('UPDATE utenti SET totp_segreto = ?, totp_attivo_dal = UTC_TIMESTAMP(), totp_passo = ? WHERE id = ?')->execute([posta_cifra($p['seg']), $passo, $uid]);
    $codici = totp_emergenza_nuovi($uid); unset($_SESSION['totp_iscr']);
    registra('totp_attivato', $p['username']);
    return $codici;
}
function totp_emergenza_nuovi(int $uid): array
{
    db()->prepare('DELETE FROM utenti_codici_emergenza WHERE utente_id = ?')->execute([$uid]);
    $ins = db()->prepare('INSERT INTO utenti_codici_emergenza (utente_id, codice_hash, creato) VALUES (?, ?, UTC_TIMESTAMP())'); $O = [];
    for ($i = 0; $i < TOTP_EMERGENZA_N; $i++) { $c = strtoupper(bin2hex(random_bytes(5))); $O[] = substr($c, 0, 5) . '-' . substr($c, 5); $ins->execute([$uid, hash('sha256', $c)]); }
    return $O;
}
/** Verifica all'accesso: codice dell'app (una volta sola per passo) o codice di emergenza (una volta sola). */
function totp_accesso(array $u, string $cod): bool
{
    $c = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $cod));
    if (strlen($c) === 10) {
        $st = db()->prepare('SELECT id FROM utenti_codici_emergenza WHERE utente_id = ? AND codice_hash = ? AND usato_il IS NULL'); $st->execute([(int)$u['id'], hash('sha256', $c)]); $id = (int)$st->fetchColumn();
        if (!$id) return false;
        db()->prepare('UPDATE utenti_codici_emergenza SET usato_il = UTC_TIMESTAMP() WHERE id = ?')->execute([$id]); registra('totp_emergenza', $u['username']); return true;
    }
    $seg = posta_decifra((string)$u['totp_segreto']); if ($seg === '') return false;
    $p = totp_verifica($seg, $c, $u['totp_passo'] !== null ? (int)$u['totp_passo'] : null); if ($p === null) return false;
    db()->prepare('UPDATE utenti SET totp_passo = ? WHERE id = ?')->execute([$p, (int)$u['id']]); return true;
}
function totp_emergenza_rimasti(int $uid): int
{
    $st = db()->prepare('SELECT COUNT(*) FROM utenti_codici_emergenza WHERE utente_id = ? AND usato_il IS NULL'); $st->execute([$uid]); return (int)$st->fetchColumn();
}
