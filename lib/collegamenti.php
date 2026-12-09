<?php
/**
 * v251: avvisi dei collegamenti esterni (Project, Titano, portale Autostrade, intelligenza artificiale, GPS Record, Odoo).
 * Quando cambia qualcosa nel funzionamento o nella base dati di un programma collegato (struttura di una tabella di Project, tracciato dei file
 * di Titano, pompe nuove, accesso al portale non più riuscito, risposte dell'IA o di Record con errori, agente fermo…) si avvisano gli
 * amministratori con una notifica e un'email. Ogni avviso ha una chiave: lo stesso fatto non si ripete; le email dello stesso tipo
 * partono al massimo una volta ogni 12 ore (le notifiche sempre). Registro in coll_avvisi.
 */
if (!defined('PREVISTO')) exit;

const COLL_NOMI = ['project' => 'Project', 'titano' => 'Titano (prelievo carburanti)', 'age' => 'Portale Autostrade (AGE)', 'ia' => 'Intelligenza artificiale', 'record' => 'GPS Record', 'odoo' => 'Odoo', 'archivio' => 'Cartella 150_Cantieri'];
const COLL_LINK = ['project' => '#prjsync', 'titano' => '#strgasolio', 'age' => '#strcommittenti', 'ia' => '#ammia', 'record' => '#strcontrol', 'odoo' => '#odoo', 'archivio' => '#strarchivio'];

function coll_tabella(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS coll_avvisi (id INT AUTO_INCREMENT PRIMARY KEY, quando DATETIME NOT NULL, collegamento VARCHAR(20) NOT NULL, titolo VARCHAR(160) NOT NULL,
        messaggio VARCHAR(2000) NOT NULL DEFAULT '', chiave VARCHAR(190) NOT NULL, email TINYINT(1) NOT NULL DEFAULT 0, UNIQUE KEY u_cav (chiave), KEY k_cav (collegamento, quando)) $T");
}

/** Avvisa gli amministratori (notifica + email). Ritorna true se l'avviso è nuovo. Non interrompe mai il lavoro in corso. */
function coll_avviso(string $coll, string $titolo, string $msg, string $chiave, ?int $az = null): bool
{
    try {
        if (!tabella_esiste('coll_avvisi')) return false;
        $pdo = db(); $nome = COLL_NOMI[$coll] ?? $coll; $chiave = mb_substr($coll . ':' . $chiave, 0, 190);
        $st = $pdo->prepare('INSERT IGNORE INTO coll_avvisi (quando, collegamento, titolo, messaggio, chiave) VALUES (UTC_TIMESTAMP(), ?, ?, ?, ?)');
        $st->execute([$coll, mb_substr($titolo, 0, 160), mb_substr($msg, 0, 2000), $chiave]); if (!$st->rowCount()) return false;
        $id = (int)$pdo->lastInsertId(); $testo = "Collegamento $nome: $titolo — $msg";
        $div = $az && function_exists('divisione_di') ? (divisione_di($az, 'strade') ?: null) : null;
        $adm = $pdo->query("SELECT id, email FROM utenti WHERE ruolo = 'admin' AND attivo = 1")->fetchAll();
        $n = $pdo->prepare('INSERT INTO notifiche (utente_id, ts, azienda_id, divisione_id, link, testo) VALUES (?, UTC_TIMESTAMP(), ?, ?, ?, ?)');
        foreach ($adm as $u) $n->execute([(int)$u['id'], $div ? $az : null, $div, COLL_LINK[$coll] ?? '', mb_substr($testo, 0, 500)]);
        $q = $pdo->prepare('SELECT COUNT(*) FROM coll_avvisi WHERE collegamento = ? AND titolo = ? AND email = 1 AND quando > UTC_TIMESTAMP() - INTERVAL 12 HOUR'); $q->execute([$coll, mb_substr($titolo, 0, 160)]);
        $em = array_values(array_filter(array_column($adm, 'email'), fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL)));
        if ($em && !(int)$q->fetchColumn()) {
            $url = function_exists('url_app') ? url_app() : 'https://igsait.com/';
            invia_email(implode(',', $em), "Collegamento $nome: $titolo", "$msg\n\nCosa fare e come funziona il collegamento: riquadro «ⓘ Come funziona» nella sezione del collegamento.\nApri: " . $url . (COLL_LINK[$coll] ?? '') . "\n\n— " . nome_app() . ' (messaggio automatico)');
            $pdo->prepare('UPDATE coll_avvisi SET email = 1 WHERE id = ?')->execute([$id]);
        }
        return true;
    } catch (Throwable $e) { error_log('[collegamenti] ' . $e->getMessage()); return false; }
}

/** Ultimi avvisi di un collegamento (per la sua pagina). */
function coll_avvisi(string $coll, int $n = 10): array
{
    if (!tabella_esiste('coll_avvisi')) return [];
    $st = db()->prepare('SELECT quando, titolo, messaggio, email FROM coll_avvisi WHERE collegamento = ? ORDER BY id DESC LIMIT ' . max(1, min(50, $n))); $st->execute([$coll]);
    return array_map(fn($r) => ['quando' => $r['quando'], 'titolo' => $r['titolo'], 'messaggio' => $r['messaggio'], 'email' => (int)$r['email']], $st->fetchAll());
}

/** Controlli periodici (cron e richieste al programma): Titano fermo. */
function coll_controlli(): void
{
    try {
        if (!tabella_esiste('gas_titano')) return;
        $L = json_decode(impostazione('titano_stato', '[]'), true) ?: []; if (!$L) return;   // collegamento mai attivato
        $u = db()->query('SELECT MAX(ricevuto) FROM gas_titano')->fetchColumn();
        if ($u && strtotime($u . ' UTC') < time() - 4 * 86400)
            coll_avviso('titano', 'Nessuna riga nuova da 4 giorni', 'L\'ultima riga di Titano è arrivata il ' . gmdate('d/m/Y', strtotime($u . ' UTC')) . ' (UTC). Può essere normale se le pompe non sono state usate; altrimenti controlla che il PC GSABANB003 sia acceso e in rete, che Titano scriva ancora i file Scarico nella sua cartella e premi «Riallinea adesso».', 'fermo' . substr($u, 0, 10), gas_tit_azienda());
    } catch (Throwable $e) { error_log('[collegamenti] ' . $e->getMessage()); }
}
