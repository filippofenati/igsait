<?php
/**
 * v342: manutenzione del programma e utenti connessi.
 * - L'amministratore generale programma un blocco (subito, tra N minuti o a un orario) con un messaggio: da «avviso_dal» tutti vedono un avviso
 *   molto grande con il conto alla rovescia; all'ora di inizio chi non è amministratore ha 10 secondi e viene disconnesso. Durante il blocco
 *   entrano solo gli amministratori generali. L'app del telefono continua a lavorare senza rete: i dati restano in coda e partono alla riapertura.
 * - Alla riapertura arriva un'email a chi era connesso al momento del blocco e a chi ha provato a entrare durante la manutenzione (man_coinvolti).
 * - Utenti connessi: sessioni del gestionale (sessioni_web, aggiornate al massimo una volta al minuto) e telefoni (app_dispositivi.ultimo_accesso).
 * Nulla si cancella: le finestre restano nello storico (chiusa / annullata); le sessioni web sono solo uno stato di servizio.
 */
if (!defined('PREVISTO')) exit;

const MAN_CONNESSO_MIN = 15;   // «connesso» = attività negli ultimi 15 minuti
const MAN_ESENTI = ['me', 'logout', 'login', 'verifica_otp', 'reinvia_otp', 'verifica_totp', 'totp_attiva', 'man_stato'];

/** Tabelle presenti (schema 208): una sola lettura per richiesta. */
function man_schema_ok(): bool { static $ok = null; return $ok ??= versione_schema() >= 208; }
/** Schema 208. */
function man_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS man_finestre (id INT AUTO_INCREMENT PRIMARY KEY, avviso_dal DATETIME NOT NULL, inizio DATETIME NOT NULL, fine_prevista DATETIME NULL,
        messaggio VARCHAR(500) NOT NULL DEFAULT '', stato VARCHAR(12) NOT NULL DEFAULT 'programmata', creata_da VARCHAR(60) NOT NULL, creata_il DATETIME NOT NULL,
        chiusa_da VARCHAR(60) NULL, chiusa_il DATETIME NULL, email_inviate INT NOT NULL DEFAULT 0, KEY k_man_stato (stato),
        CONSTRAINT ck_man_stato CHECK (stato IN ('programmata', 'chiusa', 'annullata')), CONSTRAINT ck_man_tempi CHECK (avviso_dal <= inizio AND (fine_prevista IS NULL OR fine_prevista > inizio))) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS man_coinvolti (finestra_id INT NOT NULL, utente_id INT NOT NULL, motivo VARCHAR(10) NOT NULL, quando DATETIME NOT NULL, email_il DATETIME NULL,
        PRIMARY KEY (finestra_id, utente_id), CONSTRAINT fk_manc_f FOREIGN KEY (finestra_id) REFERENCES man_finestre(id), CONSTRAINT fk_manc_u FOREIGN KEY (utente_id) REFERENCES utenti(id),
        CONSTRAINT ck_manc_m CHECK (motivo IN ('connesso', 'tentativo'))) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS sessioni_web (id CHAR(32) NOT NULL PRIMARY KEY, utente_id INT NOT NULL, ip VARCHAR(45) NOT NULL DEFAULT '', agente VARCHAR(200) NOT NULL DEFAULT '',
        inizio DATETIME NOT NULL, ultimo DATETIME NOT NULL, KEY k_sw_ultimo (ultimo), KEY k_sw_u (utente_id),
        CONSTRAINT fk_sw_u FOREIGN KEY (utente_id) REFERENCES utenti(id) ON DELETE CASCADE) $T");
}

/** Finestra aperta (programmata, non ancora chiusa né annullata), una sola per volta. Letta una volta per richiesta. */
function man_aperta(bool $ricarica = false): ?array
{
    static $F = false; if ($ricarica) $F = false; if ($F !== false) return $F;
    if (!man_schema_ok()) return $F = null;   // prima dell'aggiornamento dello schema (niente letture di information_schema a ogni richiesta)
    $F = db()->query("SELECT * FROM man_finestre WHERE stato = 'programmata' ORDER BY id DESC LIMIT 1")->fetch() ?: null;
    return $F;
}
function man_in_corso(): bool { $F = man_aperta(); return $F && strtotime($F['inizio'] . ' UTC') <= time(); }
/** Dati per l'avviso (null se non c'è niente da mostrare adesso). */
function man_pubblico(): ?array
{
    $F = man_aperta(); if (!$F || strtotime($F['avviso_dal'] . ' UTC') > time()) return null;
    $iso = fn($d) => $d ? gmdate('Y-m-d\TH:i:s\Z', strtotime($d . ' UTC')) : null;
    return ['id' => (int)$F['id'], 'inizio' => $iso($F['inizio']), 'finePrevista' => $iso($F['fine_prevista']), 'messaggio' => $F['messaggio'], 'inCorso' => man_in_corso(), 'ora' => gmdate('Y-m-d\TH:i:s\Z')];
}
function man_admin(?array $u): bool { return $u && ($u['ruolo_globale'] ?? $u['ruolo']) === 'admin'; }
/** L'utente vero della sessione (anche in «Agisci come» conta chi è entrato) è amministratore generale? */
function man_sessione_admin(): bool
{
    $uid = (int)($_SESSION['uid'] ?? 0); if (!$uid) return false;
    $st = db()->prepare('SELECT ruolo FROM utenti WHERE id = ?'); $st->execute([$uid]); return $st->fetchColumn() === 'admin';
}
function man_coinvolto(int $uid, string $motivo): void
{
    $F = man_aperta(); if (!$F || !$uid) return;
    db()->prepare('INSERT IGNORE INTO man_coinvolti (finestra_id, utente_id, motivo, quando) VALUES (?, ?, ?, UTC_TIMESTAMP())')->execute([(int)$F['id'], $uid, $motivo]);
}
/** Risposta «programma in manutenzione» (503): l'app la tratta come assenza di rete e tiene i dati in coda. */
function man_rifiuta(): void
{
    json_out(['errore' => 'Il programma è in manutenzione. Riceverai un\'email quando potrai rientrare.', 'manutenzione' => man_pubblico()], 503);
}
/** Controllo a ogni richiesta del gestionale: intestazione per l'avviso e, durante il blocco, disconnessione di chi non è amministratore. */
function man_controlla(string $a): void
{
    $P = man_pubblico(); if (!$P) return;
    header('X-Manutenzione: ' . rawurlencode(json_encode($P, JSON_UNESCAPED_UNICODE)));
    if (!$P['inCorso'] || in_array($a, MAN_ESENTI, true)) return;
    $uid = (int)($_SESSION['uid'] ?? 0); if (!$uid || man_sessione_admin()) return;
    man_coinvolto($uid, 'connesso'); man_esci(); man_rifiuta();
}
/** Disconnessione (anche dalla tabella delle sessioni). */
function man_esci(): void
{
    sessione_web_togli();
    $_SESSION = []; session_regenerate_id(true); $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

/* ---------- sessioni del gestionale (per «utenti connessi») ---------- */
function sessione_web_tocca(): void
{
    $uid = (int)($_SESSION['uid'] ?? 0); if (!$uid || !man_schema_ok()) return;
    if (!empty($_SESSION['att_t']) && time() - (int)$_SESSION['att_t'] < 60 && ($_SESSION['att_u'] ?? 0) === $uid) return;   // al massimo una scrittura al minuto
    if (empty($_SESSION['att_id'])) $_SESSION['att_id'] = bin2hex(random_bytes(16));
    db()->prepare('INSERT INTO sessioni_web (id, utente_id, ip, agente, inizio, ultimo) VALUES (?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())
        ON DUPLICATE KEY UPDATE utente_id = VALUES(utente_id), ip = VALUES(ip), agente = VALUES(agente), ultimo = VALUES(ultimo)')
        ->execute([$_SESSION['att_id'], $uid, ip_client(), mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 200)]);
    $_SESSION['att_t'] = time(); $_SESSION['att_u'] = $uid;
}
function sessione_web_togli(): void
{
    if (!empty($_SESSION['uid']) && man_in_corso() && !man_sessione_admin()) man_coinvolto((int)$_SESSION['uid'], 'connesso');   // disconnesso dal conto alla rovescia: riceverà l'email
    if (!empty($_SESSION['att_id']) && man_schema_ok()) db()->prepare('DELETE FROM sessioni_web WHERE id = ?')->execute([$_SESSION['att_id']]);
}
/** Utenti connessi: gestionale e app, con attività negli ultimi $min minuti. */
function man_connessi(int $min = MAN_CONNESSO_MIN): array
{
    db()->exec('DELETE FROM sessioni_web WHERE ultimo < UTC_TIMESTAMP() - INTERVAL 2 DAY');   // stato di servizio: le sessioni vecchie non servono
    $O = [];
    $st = db()->prepare('SELECT s.ultimo, s.inizio, s.ip, s.agente, u.id, u.username, u.nome, u.ruolo FROM sessioni_web s JOIN utenti u ON u.id = s.utente_id
        WHERE s.ultimo >= UTC_TIMESTAMP() - INTERVAL ? MINUTE ORDER BY s.ultimo DESC'); $st->execute([$min]);
    foreach ($st as $r) $O[] = ['canale' => 'gestionale', 'utenteId' => (int)$r['id'], 'utente' => $r['username'], 'nome' => $r['nome'], 'admin' => $r['ruolo'] === 'admin' ? 1 : 0,
        'ultimo' => $r['ultimo'] . 'Z', 'dal' => $r['inizio'] . 'Z', 'ip' => $r['ip'], 'dispositivo' => man_agente($r['agente'])];
    $st = db()->prepare("SELECT a.ultimo_accesso, a.nome AS tel, a.piattaforma, a.versione, u.id, u.username, u.nome FROM app_dispositivi a JOIN utenti u ON u.id = a.utente_id
        WHERE a.revocato IS NULL AND a.ultimo_accesso >= UTC_TIMESTAMP() - INTERVAL ? MINUTE ORDER BY a.ultimo_accesso DESC"); $st->execute([max($min, 10)]);   // l'app aggiorna l'ora ogni 5 minuti
    foreach ($st as $r) $O[] = ['canale' => 'app', 'utenteId' => (int)$r['id'], 'utente' => $r['username'], 'nome' => $r['nome'], 'admin' => 0,
        'ultimo' => $r['ultimo_accesso'] . 'Z', 'dal' => null, 'ip' => '', 'dispositivo' => trim($r['tel'] . ' · ' . $r['piattaforma'] . ' ' . $r['versione'], ' ·')];
    $U = []; foreach ($O as $r) { $k = $r['canale'] . '|' . $r['utenteId'];   // una riga per utente e canale (la più recente), con il numero di finestre o telefoni
        if (!isset($U[$k])) $U[$k] = $r + ['sessioni' => 0]; $U[$k]['sessioni']++; }
    return array_values($U);
}
function man_agente(string $a): string
{
    $b = preg_match('/Edg\//', $a) ? 'Edge' : (preg_match('/Chrome\//', $a) ? 'Chrome' : (preg_match('/Firefox\//', $a) ? 'Firefox' : (preg_match('/Safari\//', $a) ? 'Safari' : 'browser')));
    $s = preg_match('/Windows/', $a) ? 'Windows' : (preg_match('/Android/', $a) ? 'Android' : (preg_match('/iPhone|iPad/', $a) ? 'iPhone/iPad' : (preg_match('/Mac OS/', $a) ? 'Mac' : (preg_match('/Linux/', $a) ? 'Linux' : ''))));
    return trim("$b $s");
}

/* ---------- amministrazione ---------- */
function man_dati(): array
{
    $F = man_aperta(true); $st = [];
    foreach (db()->query('SELECT f.*, (SELECT COUNT(*) FROM man_coinvolti c WHERE c.finestra_id = f.id) AS coinvolti FROM man_finestre f ORDER BY f.id DESC LIMIT 20') as $r) $st[] = $r;
    $n = 0; if ($F) { $q = db()->prepare('SELECT COUNT(*) FROM man_coinvolti WHERE finestra_id = ?'); $q->execute([(int)$F['id']]); $n = (int)$q->fetchColumn(); }
    return ['aperta' => $F ? array_merge(man_pubblico_admin($F), ['coinvolti' => $n]) : null, 'storico' => array_map('man_pubblico_admin', $st), 'connessi' => man_connessi(), 'ora' => gmdate('Y-m-d\TH:i:s\Z')];
}
function man_pubblico_admin(array $F): array
{
    $iso = fn($d) => $d ? gmdate('Y-m-d\TH:i:s\Z', strtotime($d . ' UTC')) : null;
    return ['id' => (int)$F['id'], 'avvisoDal' => $iso($F['avviso_dal']), 'inizio' => $iso($F['inizio']), 'finePrevista' => $iso($F['fine_prevista']), 'messaggio' => $F['messaggio'],
        'stato' => $F['stato'], 'inCorso' => $F['stato'] === 'programmata' && strtotime($F['inizio'] . ' UTC') <= time(), 'creataDa' => $F['creata_da'], 'creataIl' => $iso($F['creata_il']),
        'chiusaDa' => $F['chiusa_da'], 'chiusaIl' => $iso($F['chiusa_il']), 'emailInviate' => (int)$F['email_inviate'], 'coinvolti' => isset($F['coinvolti']) ? (int)$F['coinvolti'] : null];
}
/** Nuova finestra: $tra minuti da adesso oppure all'orario $alle (UTC, ISO); l'avviso compare subito se mancano meno di $prima minuti, altrimenti $prima minuti prima. */
function man_avvia(array $in, string $chi): array
{
    $pdo = db(); $pdo->beginTransaction();
    try {
        if ($pdo->query("SELECT id FROM man_finestre WHERE stato = 'programmata' FOR UPDATE")->fetch()) throw new RuntimeException('C\'è già una manutenzione programmata o in corso: chiudila o annullala prima.');
        $ora = time();
        if (($in['modo'] ?? '') === 'alle') { $t = strtotime((string)($in['alle'] ?? '')); if (!$t || $t <= $ora + 60) throw new RuntimeException('Indica un orario futuro (almeno tra un minuto).'); }
        else { $m = (int)($in['tra'] ?? 0); if ($m < 1 || $m > 1440) throw new RuntimeException('Il preavviso va da 1 a 1440 minuti.'); $t = $ora + 60 * $m; }
        if ($t > $ora + 30 * 86400) throw new RuntimeException('Si programma al massimo 30 giorni prima.');
        $prima = max(1, min(1440, (int)($in['prima'] ?? 30))); $avv = max($ora, $t - 60 * $prima);
        $fine = null; if (!empty($in['fine'])) { $f = strtotime((string)$in['fine']); if (!$f || $f <= $t) throw new RuntimeException('La fine prevista deve essere dopo l\'inizio.'); $fine = gmdate('Y-m-d H:i:s', $f); }
        $msg = mb_substr(trim((string)($in['messaggio'] ?? '')), 0, 500);
        $pdo->prepare("INSERT INTO man_finestre (avviso_dal, inizio, fine_prevista, messaggio, stato, creata_da, creata_il) VALUES (?, ?, ?, ?, 'programmata', ?, UTC_TIMESTAMP())")
            ->execute([gmdate('Y-m-d H:i:s', $avv), gmdate('Y-m-d H:i:s', $t), $fine, $msg, $chi]);
        $id = (int)$pdo->lastInsertId(); $pdo->commit();
    } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
    registra('man_avvia', "manutenzione n. $id dalle " . gmdate('Y-m-d H:i', $t) . ' UTC');
    return man_dati();
}
/** Riapertura (o annullamento prima dell'inizio): email a chi era connesso al blocco e a chi ha provato a entrare. */
function man_chiudi(string $chi): array
{
    $F = man_aperta(true); if (!$F) throw new RuntimeException('Nessuna manutenzione aperta.');
    $iniziata = strtotime($F['inizio'] . ' UTC') <= time(); $id = (int)$F['id'];
    if ($iniziata)   // anche chi aveva il programma aperto ma inattivo al momento del blocco (sessione vista nei 15 minuti prima)
        db()->prepare("INSERT IGNORE INTO man_coinvolti (finestra_id, utente_id, motivo, quando) SELECT ?, s.utente_id, 'connesso', UTC_TIMESTAMP() FROM sessioni_web s JOIN utenti u ON u.id = s.utente_id
            WHERE u.ruolo <> 'admin' AND s.ultimo BETWEEN ? - INTERVAL " . MAN_CONNESSO_MIN . " MINUTE AND ? GROUP BY s.utente_id")->execute([$id, $F['inizio'], $F['inizio']]);
    db()->prepare("UPDATE man_finestre SET stato = ?, chiusa_da = ?, chiusa_il = UTC_TIMESTAMP() WHERE id = ? AND stato = 'programmata'")->execute([$iniziata ? 'chiusa' : 'annullata', $chi, $id]);
    $n = 0; $err = [];
    if ($iniziata) {
        $st = db()->prepare("SELECT c.utente_id, u.email, u.nome FROM man_coinvolti c JOIN utenti u ON u.id = c.utente_id WHERE c.finestra_id = ? AND c.email_il IS NULL AND u.attivo = 1 AND u.email <> ''");
        $st->execute([$id]); $ok = db()->prepare('UPDATE man_coinvolti SET email_il = UTC_TIMESTAMP() WHERE finestra_id = ? AND utente_id = ?');
        foreach ($st->fetchAll() as $r) {
            try { invia_email((string)$r['email'], nome_app() . ': il programma è di nuovo disponibile',
                    "Ciao " . trim((string)$r['nome']) . ",\n\nla manutenzione è terminata: puoi rientrare nel programma.\n\n" . nome_app());
                $ok->execute([$id, (int)$r['utente_id']]); $n++; }
            catch (Throwable $e) { $err[] = $r['email'] . ': ' . mb_substr($e->getMessage(), 0, 120); }
        }
        db()->prepare('UPDATE man_finestre SET email_inviate = ? WHERE id = ?')->execute([$n, $id]);
    }
    registra('man_chiudi', "manutenzione n. $id " . ($iniziata ? "chiusa, $n email" : 'annullata prima dell\'inizio'));
    man_aperta(true);
    return man_dati() + ['emailInviate' => $n, 'emailErrori' => $err];
}
function man_api(string $a): void
{
    if ($a === 'man_stato') {   // leggero: lo chiede ogni pagina aperta ogni 30 secondi
        $P = man_pubblico();
        if ($P && !empty($_SESSION['uid'])) { $P['admin'] = man_sessione_admin() ? 1 : 0;
            if ($P['inCorso'] && !$P['admin']) { man_coinvolto((int)$_SESSION['uid'], 'connesso'); man_esci(); } }
        json_out(['manutenzione' => $P, 'csrf' => $_SESSION['csrf'] ?? '']);
    }
    $u = richiedi(['admin']);
    try {
        if ($a === 'man_dati') json_out(man_dati());
        if ($a === 'man_avvia') json_out(man_avvia(input(), $u['username']));
        if ($a === 'man_chiudi') json_out(man_chiudi($u['username']));
    } catch (RuntimeException $e) { errore($e->getMessage()); }
    errore('Azione non prevista.');
}
