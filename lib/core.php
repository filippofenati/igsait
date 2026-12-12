<?php
declare(strict_types=1);

if (!defined('PREVISTO')) { http_response_code(403); exit; }

const RUOLI = ['admin' => 'Admin', 'direttore' => 'Direttore', 'gestore' => 'Gestore', 'amministrazione' => 'Amministrazione', 'lettura' => 'Lettura'];
const RUOLI_RAPPORTINI = ['admin', 'direttore', 'gestore', 'amministrazione'];   // vedono i rapportini
const RUOLI_FATTURA = ['admin', 'amministrazione'];                            // da Fatturabile a Fatturato
const RUOLI_PREVISTO = ['admin', 'direttore', 'gestore'];          // possono modificare il previsto del mese
const REGOLE = ['Previsto', 'No previsto', 'Recupero giorno precedente', 'Recupero giorno successivo'];
const TIPOLOGIE = ['ordinario', 'extra', 'periodico', 'generale'];
const STATI = ['da_inserire', 'inserito', 'controllato'];
const SCHEMA_VERSIONE = 224;
/** Versione delle pagine (deve coincidere con ?v= di app.js in index.html): le pagine più vecchie aperte nei browser si ricaricano da sole. */
const VERSIONE_WEB = 'v367';
const ORE_MESE_DA_28 = 365.25 / 12 / 28;   // ore medie del mese = ore del mese teorico di 28 giorni × 1,087
const MAGG_PARZIALE_BASE = 15;   // % aggiunta alla quota parte dei mesi non pieni (costi non frazionabili)
const VERSIONE_APP = '31';   // numero della versione installata (visibile nel menu utente)
const STATI_RAP_BLOCCATI = ['fatturabile', 'fatturato'];   // ore non più modificabili
const RUOLI_EXTRA = ['admin', 'direttore'];   // gestiscono richieste extra e fatturazione
const CATEGORIE_ART = ['materiale' => 'Materiale', 'attrezzatura' => 'Attrezzatura', 'servizio' => 'Servizio / prestazione', 'altro' => 'Altro'];

function config(): array
{
    static $cfg = null;
    if ($cfg === null && !empty($GLOBALS['CONFIG_FORZATA'])) $cfg = $GLOBALS['CONFIG_FORZATA'];   // v318: aggiorna.php lavora sull'ambiente di prova (azione ol_prova)
    if ($cfg === null) {
        $file = __DIR__ . '/../config.php';
        if (!is_file($file)) {
            throw new RuntimeException('config.php mancante: copia config.sample.php come config.php e inserisci i dati del database.');
        }
        $cfg = require $file;
    }
    return $cfg;
}

/** PDO del programma: alle INSERT sulle tabelle con creato_da aggiunge l'autore (sql_creato_da, dalla v123). */
class IgsaPDO extends PDO
{
    public bool $creatoDa = false;
    public function prepare(string $query, array $options = []): PDOStatement|false { return parent::prepare($this->creatoDa ? sql_creato_da($query) : $query, $options); }
    public function exec(string $statement): int|false { return parent::exec($this->creatoDa ? sql_creato_da($statement) : $statement); }
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        $query = $this->creatoDa ? sql_creato_da($query) : $query;
        return $fetchMode === null ? parent::query($query) : parent::query($query, $fetchMode, ...$fetchModeArgs);
    }
}
function db(bool $nuova = false): PDO
{
    static $pdo = null;
    if ($pdo === null || $nuova) {
        $c = config();
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['db_host'], (int)($c['db_port'] ?? 3306), $c['db_name']);
        $pdo = new IgsaPDO($dsn, $c['db_user'], $c['db_pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        // stessa collation delle tabelle: i confronti tra testi non dipendono dalle impostazioni del server
        $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, time_zone = '+00:00', @igsa_utente = 'sistema'");   // @igsa_utente: chi crea i record (creato_da), poi l'utente collegato
        // l'autore si aggiunge solo quando le colonne ci sono (schema 123): durante la migrazione no
        try { $pdo->creatoDa = (int)$pdo->query("SELECT valore FROM impostazioni WHERE chiave = 'schema'")->fetchColumn() >= 123; } catch (Throwable $e) { $pdo->creatoDa = false; }
    }
    return $pdo;
}

function avvia_sessione(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_name((config()['ambiente'] ?? '') === 'prova' ? 'prova_sess' : 'previsto_sess');   // v308: la prova ha la sua sessione
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/\\') . '/',
        'secure' => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    ini_set('display_errors', '0');   // sul server gli errori vanno solo nel log, mai a video
    // sessioni in una cartella propria (protetta da .htaccess): sugli hosting condivisi la pulizia
    // automatica di PHP chiuderebbe le sessioni dopo pochi minuti di inattività, ignorando 'sessione_minuti'
    $max = 60 * (int)(config()['sessione_minuti'] ?? 240);
    $dir = __DIR__ . '/sessioni';
    if ((is_dir($dir) || @mkdir($dir, 0700, true)) && is_writable($dir)) {
        if (!is_file("$dir/.htaccess")) @file_put_contents("$dir/.htaccess", "Require all denied\n");
        session_save_path($dir);
    }
    ini_set('session.gc_maxlifetime', (string)($max + 600));
    session_start();
    if (isset($_SESSION['uid'], $_SESSION['ultimo']) && time() - $_SESSION['ultimo'] > $max) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['ultimo'] = time();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

function json_out($data, int $status = 200): void
{
    if ($status < 400 && !empty($GLOBALS['STORICO']) && function_exists('storico_chiudi')) storico_chiudi($data);   // storico delle modifiche alle anagrafiche
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Versione-Web: ' . VERSIONE_WEB);
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') header('Strict-Transport-Security: max-age=31536000');   // il browser usa sempre HTTPS per questo sito
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

/** Errore «di lavoro»: con $GLOBALS['ERRORE_ECCEZIONE'] (sincronizzazione dell'app, un evento alla volta) diventa un'eccezione da gestire, altrimenti è la risposta JSON. */
class ErroreApp extends RuntimeException {}
function errore(string $msg, int $status = 400): void
{
    if (!empty($GLOBALS['ERRORE_ECCEZIONE'])) throw new ErroreApp($msg, $status);
    if (db_in_transazione()) db()->rollBack();
    json_out(['errore' => $msg], $status);
}

function db_in_transazione(): bool
{
    try { return db()->inTransaction(); } catch (Throwable $e) { return false; }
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

function utente_corrente(bool $ricarica = false): ?array
{
    if (!empty($GLOBALS['APP_CTX'])) return $GLOBALS['APP_CTX']['u'];
    static $u = false;
    if ($ricarica) $u = false;
    if ($u !== false) return $u;
    $u = null;
    if (!empty($_SESSION['uid'])) {
        // v308: «Vedi come / Agisci come»: l'amministratore generale lavora come un altro utente (scadenza COME_ORE)
        $uid = (int)$_SESSION['uid']; $come = $_SESSION['come'] ?? null;
        if ($come && ((int)$come['da'] !== $uid || time() - (int)$come['dal'] > COME_ORE * 3600)) { if ((int)$come['da'] === $uid) { $_SESSION['azienda'] = $come['az']; $_SESSION['divisione'] = $come['div']; } unset($_SESSION['come']); $come = null; }
        $st = db()->prepare('SELECT u.id, u.username, u.nome, u.email, u.ruolo, u.attivo, u.cambio_password, u.area_id, a.nome AS area
            FROM utenti u LEFT JOIN aree a ON a.id = u.area_id WHERE u.id = ?');
        $st->execute([$come ? (int)$come['uid'] : $uid]);
        $row = $st->fetch();
        if ($come && (!$row || (int)$row['attivo'] !== 1 || $row['ruolo'] === 'admin')) { $_SESSION['azienda'] = $come['az']; $_SESSION['divisione'] = $come['div']; unset($_SESSION['come']); $come = null; $st->execute([$uid]); $row = $st->fetch(); }
        if ($row && (int)$row['attivo'] === 1) {
            $u = contesto_utente($row);
            if ($come) { $u['come'] = ['da' => (string)$come['daUser'], 'daNome' => (string)$come['daNome'], 'scrive' => !empty($come['scrive'])]; $u['cambio_password'] = 0; }
            db()->prepare('SET @igsa_utente = ?')->execute([mb_substr((string)$row['username'], 0, 60)]);
            if ($come && empty($come['scrive'])) db()->exec('SET SESSION TRANSACTION READ ONLY');   // «Vedi come»: il database non accetta scritture
        }
        else unset($_SESSION['uid']);
    }
    return $u;
}
/**
 * Ruolo, area e sola lettura dipendono dall'azienda e dalla divisione su cui si lavora (tabella utenti_accessi).
 * L'amministratore generale (ruolo 'admin' in utenti) resta admin ovunque.
 */
function contesto_utente(array $u): array
{
    $u['ruolo_globale'] = $u['ruolo'];
    $u['sola_lettura'] = 0;
    if ($u['ruolo'] === 'admin' || !tabella_esiste('utenti_accessi')) return $u;
    $u['ruolo'] = ''; $u['area_id'] = null; $u['area'] = '';
    $div = (int)($_SESSION['divisione'] ?? 0); $az = (int)($_SESSION['azienda'] ?? 0);
    if (!$div || !$az) return $u;
    $st = db()->prepare('SELECT x.ruolo, x.area_id, x.sola_lettura, a.nome AS area FROM utenti_accessi x JOIN divisioni d ON d.id = x.divisione_id LEFT JOIN aree a ON a.id = x.area_id
        WHERE x.utente_id = ? AND x.divisione_id = ? AND d.azienda_id = ? AND d.attivo = 1');
    $st->execute([$u['id'], $div, $az]);
    if ($x = $st->fetch()) { $u['ruolo'] = $x['ruolo']; $u['area_id'] = $x['area_id']; $u['area'] = $x['area'] ?? ''; $u['sola_lettura'] = (int)$x['sola_lettura']; }
    return $u;
}
/** Divisione su cui si sta lavorando (dalla sessione), se valida per l'utente; null se non scelta. */
function divisione_corrente(bool $ricarica = false): ?array
{
    if (!empty($GLOBALS['APP_CTX'])) return $GLOBALS['APP_CTX']['div'];
    static $d = false;
    if ($ricarica) $d = false;
    if ($d !== false) return $d;
    $d = null;
    $id = (int)($_SESSION['divisione'] ?? 0); $az = (int)($_SESSION['azienda'] ?? 0); $u = utente_corrente();
    if (!$id || !$az || !$u || !tabella_esiste('divisioni')) return $d;
    foreach (divisioni_utente($u, $az) as $x) if ((int)$x['id'] === $id) return $d = $x;
    return $d;
}
/** Divisioni attive di un'azienda in cui l'utente può entrare (admin generale: tutte). */
function divisioni_utente(array $u, int $az): array
{
    if (!tabella_esiste('divisioni')) return [];
    if (($u['ruolo_globale'] ?? $u['ruolo']) === 'admin') {
        $st = db()->prepare("SELECT d.*, 'admin' AS ruolo, 0 AS sola_lettura FROM divisioni d WHERE d.azienda_id = ? AND d.attivo = 1 ORDER BY d.ordine, d.nome");
        $st->execute([$az]);
    } else {
        $st = db()->prepare('SELECT d.*, x.ruolo, x.sola_lettura FROM divisioni d JOIN utenti_accessi x ON x.divisione_id = d.id AND x.utente_id = ? WHERE d.azienda_id = ? AND d.attivo = 1 ORDER BY d.ordine, d.nome');
        $st->execute([$u['id'], $az]);
    }
    return $st->fetchAll();
}
/** Amministratore dell'azienda (gestisce utenti, ruoli e flussi di quell'azienda); l'admin generale lo è di tutte. */
function admin_azienda(array $u, int $az): bool
{
    if (($u['ruolo_globale'] ?? $u['ruolo']) === 'admin') return true;
    $st = db()->prepare('SELECT admin FROM utenti_aziende WHERE utente_id = ? AND azienda_id = ?');
    $st->execute([$u['id'], $az]);
    return (int)($st->fetchColumn() ?: 0) === 1;
}
/** Aziende che l'utente può amministrare. */
function aziende_amministrate(array $u): array
{
    if (($u['ruolo_globale'] ?? $u['ruolo']) === 'admin') return array_map('intval', db()->query('SELECT id FROM aziende')->fetchAll(PDO::FETCH_COLUMN));
    $st = db()->prepare('SELECT azienda_id FROM utenti_aziende WHERE utente_id = ? AND admin = 1');
    $st->execute([$u['id']]);
    return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
}
/** Utente che può amministrare almeno un'azienda; altrimenti 403. */
function richiedi_amministratore(): array
{
    $u = richiedi();
    if (!aziende_amministrate($u)) errore('Non hai i permessi per amministrare utenti e accessi.', 403);
    return $u;
}
/** Ruoli di una divisione (codice => nome). */
function ruoli_div(int $div): array
{
    $st = db()->prepare('SELECT codice, nome FROM ruoli_div WHERE divisione_id = ? ORDER BY ordine, nome');
    $st->execute([$div]);
    return array_column($st->fetchAll(), 'nome', 'codice');
}
/** Permessi di una divisione: ruolo => funzione => N/L/M (predefiniti per i ruoli storici + personalizzazioni). */
function permessi_div(int $div): array
{
    static $c = [];
    if (isset($c[$div])) return $c[$div];
    $p = [];
    $st = db()->prepare('SELECT codice FROM divisioni WHERE id = ?'); $st->execute([$div]);
    $cod = (string)$st->fetchColumn();
    $DEF = $cod === 'strade' ? PERMESSI_DEFAULT_STRADE : PERMESSI_DEFAULT;
    foreach (array_keys(ruoli_div($div)) as $r) foreach (funzioni_div($cod) as $f => $x) $p[$r][$f] = $DEF[$r][$f] ?? ($f === 'canoni_importi' ? 'M' : 'N');
    // Facility: l'anagrafica del personale (come nello stradale) parte con il livello delle anagrafiche; i dati sensibili al ruolo «personale»
    if ($cod === 'facility') foreach ($p as $r => $x) { if (!isset($DEF[$r]['str_personale'])) $p[$r]['str_personale'] = $r === 'personale' ? 'M' : ($x['anagrafiche'] ?? 'N'); if (!isset($DEF[$r]['str_dip_sensibili'])) $p[$r]['str_dip_sensibili'] = $r === 'personale' ? 'M' : 'N'; }
    // listini dei fornitori (v124): di base come le anagrafiche degli acquisti, ma solo per chi vede i prezzi dei fornitori
    // organigramma (v125): tutti lo vedono, lo modifica chi gestisce il personale; nell'app lo vedono tutti
    foreach ($p as $r => $x) { if (!isset($DEF[$r]['organigramma'])) $p[$r]['organigramma'] = ($x['str_personale'] ?? 'N') === 'M' ? 'M' : 'L';
        if ($cod === 'strade' && !isset($DEF[$r]['app_organigramma'])) $p[$r]['app_organigramma'] = 'M'; }
    foreach ($p as $r => $x) if (!isset($DEF[$r]['listini_fornitori'])) $p[$r]['listini_fornitori'] = ($x['rda_prezzi'] ?? 'N') === 'N' ? 'N' : ($x[$cod === 'strade' ? 'str_anagrafiche' : 'acq_anagrafiche'] ?? 'N');
    // v217 (Facility): documenti come le RdA e le rate (il più alto dei due); pagamenti a chi gestisce le rate
    if ($cod === 'facility') foreach ($p as $r => $x) { $lv = ['N' => 0, 'L' => 1, 'M' => 2]; $m = max($lv[$x['rda'] ?? 'N'] ?? 0, $lv[$x['rate'] ?? 'N'] ?? 0);
        if (!isset($DEF[$r]['documenti_cicli'])) $p[$r]['documenti_cicli'] = ['N', 'L', 'M'][$m];
        if (!isset($DEF[$r]['documenti_pagamenti'])) $p[$r]['documenti_pagamenti'] = ($x['rate'] ?? 'N') === 'M' ? 'M' : 'N'; }
    if ($cod === 'strade') foreach ($p as $r => $x) if (!isset($DEF[$r]['contratti_passivi'])) $p[$r]['contratti_passivi'] = $x['listini_fornitori'] ?? 'N';   // v215: di base come i listini dei fornitori
    // v210 (solo Strade): propone i listini dei fornitori chi li gestisce o gestisce i costi di formazione, visite e mezzi; li autorizza la direzione (o il titolare se il ruolo direzione non c'è)
    $st = db()->prepare('SELECT ruolo, funzione, livello FROM permessi_div WHERE divisione_id = ?');
    $st->execute([$div]);
    $pers = [];   // permessi personalizzati (ruolo|funzione)
    foreach ($st as $x) if (isset($p[$x['ruolo']][$x['funzione']]) && in_array($x['livello'], ['N', 'L', 'M'], true)) { $p[$x['ruolo']][$x['funzione']] = $x['livello']; $pers[$x['ruolo'] . '|' . $x['funzione']] = 1; }
    foreach ($p as $r => $x) { if (isset($x['note_spese']) && !isset($pers[$r . '|note_spese']) && !isset($DEF[$r]['note_spese'])) $p[$r]['note_spese'] = $r === 'amministrazione' ? 'M' : (in_array($r, ['titolare', 'direzione', 'direttore'], true) ? 'L' : 'N');   // v221
        if (isset($x['alloggi']) && !isset($pers[$r . '|alloggi']) && !isset($DEF[$r]['alloggi'])) $p[$r]['alloggi'] = in_array($r, ['controlroom', 'direzione', 'titolare'], true) ? 'M' : (in_array($r, ['capo_cantiere', 'amministrazione', 'personale'], true) ? 'L' : 'N');   // v223
        if (isset($x['pec']) && !isset($pers[$r . '|pec']) && !isset($DEF[$r]['pec'])) $p[$r]['pec'] = $r === 'amministrazione' ? 'M' : (in_array($r, ['titolare', 'direzione', 'direttore'], true) ? 'L' : 'N');
        if (isset($x['str_sollevamento']) && !isset($pers[$r . '|str_sollevamento']) && !isset($DEF[$r]['str_sollevamento'])) $p[$r]['str_sollevamento'] = in_array($r, ['sicurezza', 'magazzino', 'titolare', 'direzione'], true) ? 'M' : (in_array($r, ['capo_cantiere', 'controlroom'], true) ? 'L' : 'N');   // v231
        if (isset($x['str_visite']) && !isset($pers[$r . '|str_visite']) && !isset($DEF[$r]['str_visite'])) $p[$r]['str_visite'] = in_array($r, ['sicurezza', 'titolare', 'direzione'], true) ? 'M' : (in_array($r, ['capo_cantiere', 'controlroom'], true) ? 'L' : 'N');   // v235
        foreach (['str_disciplinari' => ['personale' => 'M', 'direzione' => 'L', 'titolare' => 'L'], 'str_disciplinari_richiesta' => ['capo_cantiere' => 'M', 'controlroom' => 'M', 'sicurezza' => 'M', 'direzione' => 'M', 'titolare' => 'M', 'personale' => 'M'],
            'str_disciplinari_approva' => ['direzione' => 'M'], 'str_disciplinari_paghe' => ['amministrazione' => 'M']] as $f => $lv)   // v236
            if (isset($x[$f]) && !isset($pers[$r . '|' . $f]) && !isset($DEF[$r][$f])) $p[$r][$f] = $lv[$r] ?? 'N';
        if (isset($x['app_rda']) && !isset($pers[$r . '|app_rda']) && !isset($DEF[$r]['app_rda'])) $p[$r]['app_rda'] = ($x['rda'] ?? 'N') === 'M' ? 'M' : 'N';   // v237: chi fa le RdA le fa anche dall'app
        if (isset($x['app_visite']) && !isset($pers[$r . '|app_visite']) && !isset($DEF[$r]['app_visite'])) $p[$r]['app_visite'] = $r === 'sicurezza' ? 'M' : 'N';
        if (isset($x['app_sollevamento']) && !isset($pers[$r . '|app_sollevamento']) && !isset($DEF[$r]['app_sollevamento'])) $p[$r]['app_sollevamento'] = in_array($r, ['sicurezza', 'magazzino'], true) ? 'M' : 'N';
        if (isset($x['app_pernotti']) && !isset($pers[$r . '|app_pernotti']) && !isset($DEF[$r]['app_pernotti'])) $p[$r]['app_pernotti'] = in_array($r, ['capo_cantiere', 'titolare', 'direzione', 'controlroom'], true) ? 'M' : 'N';
        if (isset($x['app_note_spese']) && !isset($pers[$r . '|app_note_spese']) && !isset($DEF[$r]['app_note_spese'])) $p[$r]['app_note_spese'] = in_array($r, ['capo_cantiere', 'titolare', 'direzione'], true) ? 'M' : 'N'; }
    if ($cod === 'strade') foreach ($p as $r => $x) if (!isset($pers[$r . '|str_analitica']) && !isset($DEF[$r]['str_analitica'])) $p[$r]['str_analitica'] = $x['str_tariffe'] ?? 'N';   // v218: di base come i costi orari (anche personalizzati)
    // v336: creare articoli e abbinare gli indizi: di base come oggi (crea chi modifica l'anagrafica degli acquisti; abbina chi valida)
    foreach ($p as $r => $x) { if (isset($x['art_crea']) && !isset($pers[$r . '|art_crea']) && !isset($DEF[$r]['art_crea'])) $p[$r]['art_crea'] = ($x[$cod === 'strade' ? 'str_anagrafiche' : 'acq_anagrafiche'] ?? 'N') === 'M' ? 'M' : 'N';
        if (isset($x['art_indizi_abbina']) && !isset($pers[$r . '|art_indizi_abbina']) && !isset($DEF[$r]['art_indizi_abbina'])) $p[$r]['art_indizi_abbina'] = $p[$r]['art_indizi'] ?? 'N'; }
    return $c[$div] = $p;
}

/** Richiede che l'utente abbia uno dei ruoli indicati (vuoto = qualsiasi utente collegato). */
function richiedi(array $ruoli = []): array
{
    $u = utente_corrente();
    if (!$u) errore('Sessione scaduta: accedi di nuovo.', 401);
    if ($ruoli && !in_array($u['ruolo'], $ruoli, true)) errore('Non hai i permessi per questa operazione.', 403);
    return $u;
}

/* ================= permessi per funzione =================
   'sezione': N = non la vede, L = la vede in sola lettura, M = la vede e la modifica.
   'azione' : N = non può, M = può. L'amministratore (admin) ha sempre tutto. */
const FUNZIONI = [
    'rilevazione'           => ['Rilevazione ore e Ore dipendenti', 'sezione'],
    'rilevazione_controllo' => ['Rilevazione ore: segnare i cantieri Controllato', 'azione'],
    'richieste'             => ['Richieste extra, rendicontazione, Ore extra per cantiere', 'sezione'],
    'rapportini'            => ['Rapportini (PDF, lavoro eseguito)', 'sezione'],
    'rap_fatturabile'       => ['Rapportini: rendere Fatturabile', 'azione'],
    'rap_fatturato'         => ['Rapportini: generare le fatture degli extra (dai rapportini fatturabili) e annullarle', 'azione'],
    'anagrafiche'           => ['Anagrafiche: cantieri, clienti, destinazioni, dipendenti, articoli, budget', 'sezione'],
    'listini'               => ['Contabilità: listini', 'sezione'],
    'rate'                  => ['Contabilità: rate da fatturare', 'sezione'],
    'analitica'             => ['Contabilità: analitica', 'sezione'],
    'impostazioni'          => ['Impostazioni: festivi, importazioni, tabelle e parametri', 'sezione'],
    'paghe'                 => ['Personale: Ore paghe (prepara ed esporta per le paghe)', 'sezione'],
    'prj_analitica'         => ['Analitica Project: import mensile, centri di costo, conversione VdS, preventivo/consuntivo', 'sezione'],
    'preventivi'            => ['Commerciale: preventivi e modello del preventivo', 'sezione'],
    'segnalazioni'          => ['Segnalazioni (reclami, non conformità, guasti) e loro risoluzione', 'sezione'],
    'contratti'             => ['Commerciale: contratti e modello del contratto', 'sezione'],
    'documenti'             => ['Gestione documentale: elenco dei documenti, categorie, scadenze, collegamenti', 'sezione'],
    'pec'                   => ['Registro PEC: Modifica = smistatore (smista, risponde, configura la casella); Sola lettura = vede tutte le PEC. Chi non ha accesso vede solo le PEC che gli sono state assegnate', 'sezione'],
    'canoni_importi'        => ['Anagrafica cantieri: vedere i dati economici dei canoni (importo, fatturazione, conto)', 'azione'],
    'acq_anagrafiche'       => ['Acquisti: fornitori e articoli (codici fornitore, schede tecniche e di sicurezza, DPI)', 'sezione'],
    'art_crea'              => ['Articoli: creare articoli nuovi nell\'anagrafica', 'azione'],   // v336
    'rda'                   => ["Acquisti: richieste d'acquisto (RdA)", 'sezione'],
    'rda_prezzi'            => ['RdA: vedere prezzi e offerte dei fornitori', 'azione'],
    'listini_fornitori'     => ['Acquisti: listini dei fornitori (prezzi per articolo con validità)', 'sezione'],
    'documenti_cicli'       => ['Acquisti e fatture: ordini ai fornitori (da RdA autorizzata), DDT e fatture dei fornitori, fatture ai clienti', 'sezione'],
    'documenti_pagamenti'   => ['Fatture dei fornitori: registrare i pagamenti (amministrazione)', 'azione'],
    'organigramma'          => ['Personale: organigramma aziendale e della sicurezza, nomine (RSPP, medico competente, RLS…)', 'sezione'],
    'str_personale'         => ['Personale: anagrafica dei dipendenti, documenti, formazione e abilitazioni', 'sezione'],
    'str_dip_sensibili'     => ['Personale: vedere i dati sensibili (visite mediche, categorie protette e altri documenti segnati come sensibili)', 'azione'],
    'note_spese'            => ['Personale: note spese (verifica delle spese con foto e controlli, approvazione, fatture dei fornitori, rimborso in busta; categorie e limiti)', 'sezione'],
];
const PERMESSI_DEFAULT = [
    'direttore'       => ['rilevazione' => 'M', 'rilevazione_controllo' => 'M', 'richieste' => 'M', 'rapportini' => 'M', 'rap_fatturabile' => 'M', 'rap_fatturato' => 'N',
                          'anagrafiche' => 'L', 'listini' => 'L', 'rate' => 'L', 'analitica' => 'L', 'impostazioni' => 'L', 'prj_analitica' => 'L', 'preventivi' => 'M', 'canoni_importi' => 'M', 'segnalazioni' => 'M', 'contratti' => 'M', 'documenti' => 'M', 'acq_anagrafiche' => 'L', 'rda' => 'M', 'rda_prezzi' => 'M'],
    'gestore'         => ['rilevazione' => 'M', 'rilevazione_controllo' => 'N', 'richieste' => 'L', 'rapportini' => 'M', 'rap_fatturabile' => 'N', 'rap_fatturato' => 'N',
                          'anagrafiche' => 'L', 'listini' => 'L', 'rate' => 'L', 'analitica' => 'L', 'impostazioni' => 'L', 'canoni_importi' => 'N', 'segnalazioni' => 'M', 'documenti' => 'L', 'acq_anagrafiche' => 'L', 'rda' => 'M', 'rda_prezzi' => 'N'],
    'amministrazione' => ['rilevazione' => 'L', 'rilevazione_controllo' => 'N', 'richieste' => 'L', 'rapportini' => 'L', 'rap_fatturabile' => 'N', 'rap_fatturato' => 'M',
                          'anagrafiche' => 'L', 'listini' => 'M', 'rate' => 'M', 'analitica' => 'M', 'impostazioni' => 'L', 'prj_analitica' => 'M', 'preventivi' => 'M', 'canoni_importi' => 'M', 'segnalazioni' => 'L', 'contratti' => 'M', 'documenti' => 'M', 'acq_anagrafiche' => 'L', 'rda' => 'L', 'rda_prezzi' => 'M'],
    'personale'       => ['rilevazione' => 'L', 'rilevazione_controllo' => 'N', 'richieste' => 'N', 'rapportini' => 'N', 'rap_fatturabile' => 'N', 'rap_fatturato' => 'N',
                          'anagrafiche' => 'L', 'listini' => 'N', 'rate' => 'N', 'analitica' => 'N', 'impostazioni' => 'N', 'paghe' => 'M', 'canoni_importi' => 'M', 'documenti' => 'L', 'acq_anagrafiche' => 'L', 'rda' => 'N', 'rda_prezzi' => 'N'],
    'lettura'         => ['rilevazione' => 'L', 'rilevazione_controllo' => 'N', 'richieste' => 'L', 'rapportini' => 'L', 'rap_fatturabile' => 'N', 'rap_fatturato' => 'N',
                          'anagrafiche' => 'L', 'listini' => 'L', 'rate' => 'L', 'analitica' => 'L', 'impostazioni' => 'L', 'canoni_importi' => 'M', 'segnalazioni' => 'L', 'documenti' => 'L', 'acq_anagrafiche' => 'L', 'rda' => 'L', 'rda_prezzi' => 'N'],
    'magazzino'       => ['anagrafiche' => 'L', 'acq_anagrafiche' => 'L', 'rda' => 'M', 'rda_prezzi' => 'N', 'canoni_importi' => 'N'],
    'acquisti'        => ['anagrafiche' => 'L', 'acq_anagrafiche' => 'M', 'rda' => 'M', 'rda_prezzi' => 'M', 'canoni_importi' => 'N'],
    'titolare'        => ['anagrafiche' => 'L', 'acq_anagrafiche' => 'M', 'rda' => 'M', 'rda_prezzi' => 'M', 'canoni_importi' => 'N'],
];

/* funzioni della divisione Strade e autostrade */
const FUNZIONI_STRADE = [
    'str_anagrafiche' => ['Anagrafiche: committenti, fornitori e articoli (con contatti e documenti)', 'sezione'],
    'str_contratti'   => ['Accordi quadro, attuativi e ODL', 'sezione'],
    'str_riserve'     => ['Riserve dei contratti (fatti, iscrizioni, importi, esiti, termini)', 'sezione'],
    'str_cantieri'    => ['Cantieri stradali', 'sezione'],
    'str_prestazioni' => ['Documenti prestazione dei cantieri (personale, mezzi, attrezzature, materiali, meteo)', 'sezione'],
    'str_costi'       => ['Costi e contabilità dei cantieri (vista del capo cantiere: costi per giorno, voci di elenco prezzi, costi/ricavi)', 'sezione'],
    'str_tariffe'     => ['Costi orari per mese di dipendenti, mezzi e attrezzature', 'sezione'],
    'alloggi'         => ['Alloggi e pernotti: alloggi aziendali e assegnazioni, richieste di pernotto, prenotazioni (control room), occupazione, fatture degli alberghi', 'sezione'],
    'note_spese'      => ['Personale: note spese (verifica delle spese con foto e controlli, approvazione, fatture dei fornitori, rimborso in busta; categorie e limiti)', 'sezione'],
    'str_analitica'   => ['Contabilità analitica: piano delle voci di spesa, tipi e centri di costo (cantieri, mezzi, persone…), voce di spesa degli articoli', 'sezione'],
    'str_personale'   => ['Personale: anagrafica dei dipendenti, documenti, formazione e abilitazioni', 'sezione'],
    'str_ferie'       => ['Ferie e permessi: vedere le richieste di tutti (L) e gestirle come ufficio personale, con i parametri delle scadenze (M); ognuno chiede le proprie anche senza questo permesso. Chi autorizza si imposta nei flussi autorizzativi', 'sezione'],
    'str_dip_sensibili' => ['Personale: vedere i dati sensibili (visite mediche, categorie protette e altri documenti segnati come sensibili)', 'azione'],
    'str_mezzi_doc'   => ['Mezzi e attrezzature: documenti (libretto, bollo, revisione, assicurazione…), scadenze, modelli e manuali nella scheda', 'sezione'],
    'str_officina'    => ['Officina: officine interne ed esterne (posizione e raggio), proprietario dei mezzi dal titolo di possesso, garanzie, letture di km e ore', 'sezione'],
    'str_gasolio'     => ['Gasolio: registro delle cisterne, rifornimenti, controllo dei consumi, accise, consuntivi Dogane e comunicazioni', 'sezione'],
    'str_eventi_mezzi' => ['Calendario: vedere e programmare gli eventi dei mezzi (revisioni, verifiche, manutenzioni)', 'sezione'],
    'str_eventi'      => ['Personale: calendario di corsi, visite ed eventi, avvisi ai dipendenti, costi di formazione e visite e richiesta di pagamento', 'sezione'],
    'str_pagamenti'   => ['Costi formazione e visite e Costi mezzi e attrezzature: dichiarare pagati gli eventi (amministrazione) e preparare gli RP di prefatturazione', 'azione'],
    'str_formazione'  => ['Formazione interna (area sicurezza): materiale formativo per committente e lingua, test mensili, azioni correttive e refresh formativi', 'sezione'],
    'str_selezione'   => ['Operativo: richieste all\'ufficio personale (valutazione di un CV, ricerca e selezione)', 'sezione'],
    'str_hr'          => ['Personale: selezione e assunzioni (richieste, candidati, proposte, lettere di assunzione, modelli e moduli)', 'sezione'],
    'str_hr_autorizza' => ['Personale: autorizzare proposte e assunzioni come datore di lavoro (con la propria firma)', 'azione'],
    'str_magazzino'   => ['Magazzini: BT (magazzino → mezzo), carichi, resi e giacenze', 'sezione'],
    'art_indizi'      => ['Articoli: validare (conferma finale) le foto, le descrizioni e i codici segnalati per riconoscere gli articoli, anche i pezzi da riconoscere dell\'inventario', 'sezione'],
    'art_indizi_abbina' => ['Articoli: abbinare all\'articolo le foto, le descrizioni e i codici segnalati (poi li valida chi ha «validare»)', 'azione'],
    'art_crea'        => ['Articoli: creare articoli nuovi nell\'anagrafica (chi non può crearli li segnala da riconoscere)', 'azione'],
    'acq_ricevimento' => ['Acquisti: anomalie del ricevimento merce e non conformità dei fornitori (caso della P05, PEC, misure, chiusura) e qualifica dei fornitori', 'azione'],
    'mag_chiusura' => ['Amministrazione: registro di magazzino e chiusura dell\'anno di magazzino (dopo la chiusura i documenti dell\'anno non si cambiano)', 'azione'],
    'sgi_nc' => ['Qualità (SGI): avvisi sulle non conformità dei fornitori contestate e valutazione dei fornitori', 'azione'],
    'amm_nc' => ['Amministrazione: avvisi sulle non conformità dei fornitori (DDT e fatture da accettare o da respingere)', 'azione'],
    'acq_tracciabilita' => ['Acquisti: richieste di tracciabilità ai fornitori (avviso quando ai codici punzonati arrivati manca il documento; caricamento del documento)', 'azione'],
    'str_controlroom' => ['Control room: verifica delle ore (prestazioni, timbrature, GPS dei mezzi) e ore scelte', 'sezione'],
    'str_presenze'    => ['Rilevazione presenze (ore scelte) per le paghe', 'sezione'],
    'str_programma'   => ['Operativo: programmazione delle squadre (cantiere, persone, mezzi, ruoli di sicurezza) e verifica dei documenti', 'sezione'],
    'str_anomalie'    => ['Operativo: segnalazioni di anomalie dei mezzi e delle attrezzature (con foto) e loro gestione', 'sezione'],
    'str_sicurezza'   => ['Schede di sicurezza «3 minuti» e checklist dei capisquadra: elenco, stampa e invio', 'sezione'],
    'str_visite'      => ['Sicurezza: visite in cantiere degli addetti alla sicurezza (verbale di sopralluogo collegato alla programmazione, checklist del cantiere e dei mezzi, foto, firme, azioni correttive) e impostazioni', 'sezione'],
    'str_disciplinari' => ['Personale: contestazioni disciplinari (richieste, chat della pratica, lettere di contestazione e provvedimento, termini del CCNL, verifica in busta paga, archivio); con «modifica» è l\'ufficio del personale', 'sezione'],
    'str_disciplinari_richiesta' => ['Personale: chiedere una contestazione disciplinare per un fatto visto in cantiere (i responsabili dell\'organigramma aziendale possono sempre)', 'azione'],
    'str_disciplinari_approva' => ['Personale: approvare e firmare le lettere di contestazione e di provvedimento (legale rappresentante)', 'azione'],
    'str_disciplinari_paghe' => ['Personale: confermare in quale busta paga è stata applicata la multa o la sospensione', 'azione'],
    'str_sollevamento' => ['Sicurezza: accessori di sollevamento (funi, catene, brache, ganci, grilli): anagrafica, controlli periodici, azioni correttive, targhette e impostazioni', 'sezione'],
    'str_documenti'   => ['Documenti di magazzino, acquisti e vendite (ordini, DDT, fatture, liste di prelievo, scarichi) con evasione', 'sezione'],
    'str_doc_config'  => ['Configurare tipi di documento e causali di magazzino', 'azione'],
    'str_segnaletica' => ['Cantierizzazioni: schemi segnaletici dei clienti e anagrafica delle autostrade', 'sezione'],
    'str_importi'     => ['Vedere importi e residui (accordi, attuativi, ODL, cantieri)', 'azione'],
    'rda'             => ["Acquisti: richieste d'acquisto (RdA)", 'sezione'],
    'rda_prezzi'      => ['RdA: vedere prezzi e offerte dei fornitori', 'azione'],
    'listini_fornitori' => ['Acquisti: listini dei fornitori (prezzi per articolo con validità)', 'sezione'],
    'contratti_passivi' => ['Acquisti: contratti passivi con i fornitori (canoni con VdS e centro di costo di Project), rate da fatturare e fatture del fornitore', 'sezione'],
    'organigramma'    => ['Personale: organigramma aziendale e della sicurezza, nomine (RSPP, medico competente, RLS…)', 'sezione'],
    'documenti'       => ['Gestione documentale della divisione', 'sezione'],
    'pec'             => ['Registro PEC: Modifica = smistatore (smista, risponde, configura la casella); Sola lettura = vede tutte le PEC. Chi non ha accesso vede solo le PEC che gli sono state assegnate', 'sezione'],
    'app_condividi'   => ['App degli operai: vedere chi ha letto i documenti importanti (vanno nell\'app i documenti delle categorie segnate «nell\'app»)', 'azione'],
    // funzioni dell'app «IGSA lavoro» sul telefono (tipo «app»: Sì/No); chi ne ha almeno una entra nell'app con utente e password
    'app_timbratura'     => ['App IGSA lavoro: timbrare inizio e fine lavoro e vedere le proprie timbrature', 'app'],
    'app_programmazione' => ['App IGSA lavoro: la mia programmazione (documenti, squadra e mezzi, foto prima dei lavori; presa in carico se preposto)', 'app'],
    'app_prestazione'    => ['App IGSA lavoro: caposquadra, fa la prestazione dalla programmazione anche se non è il preposto (con i materiali del furgone)', 'app'],
    'app_sicurezza'      => ['App IGSA lavoro: schede «3 minuti per la sicurezza» e checklist a inizio e fine lavoro', 'app'],
    'app_anomalie'       => ['App IGSA lavoro: segnalare un problema a un mezzo o a un\'attrezzatura', 'app'],
    'app_magazzino'      => ['App IGSA lavoro: magazzino (liste di prelievo e carico del furgone, liste di rientro e scarico del furgone, mancanze, lettura dei codici)', 'app'],
    'app_articoli'       => ['App IGSA lavoro: «📷 Segnala un articolo» (foto del pezzo e dell\'etichetta, descrizione, codice letto) per aiutare a riconoscere gli articoli; li valida l\'ufficio tecnico', 'app'],
    'app_inventario'     => ['App IGSA lavoro: conteggi degli inventari di magazzino aperti (ricerca dell\'articolo, quantità, codice punzonato)', 'app'],
    'app_rda'            => ['App IGSA lavoro: richieste d\'acquisto dal telefono, con la ricerca degli articoli (anche con la foto dell\'etichetta); serve anche il permesso «Richieste d\'acquisto» in modifica', 'app'],
    'app_visite'         => ['App IGSA lavoro: visite di sicurezza in cantiere (squadre del giorno, checklist del cantiere e dei mezzi, foto per voce, firme del preposto e dell\'ispettore)', 'app'],
    'app_sollevamento'   => ['App IGSA lavoro: controllo degli accessori di sollevamento (QR o codice, checklist con le misure, foto)', 'app'],
    'app_documenti'      => ['App IGSA lavoro: documenti importanti (manuali, ordini di servizio, circolari…) con conferma di lettura', 'app'],
    'app_mezzi'          => ['App IGSA lavoro: mezzi e attrezzature, con i manuali d\'uso e manutenzione e i documenti', 'app'],
    'app_off_consegne'   => ['App IGSA lavoro: consegna e ritiro dei mezzi alle officine esterne (foto guidate, dotazioni, km, firma dell\'autista, posizione)', 'app'],   // v357
    'app_officina'       => ['App IGSA lavoro: officina, ordini di lavoro della propria sede e registrazione degli interventi (ore, lavorazioni, ricambi, km, foto)', 'app'],
    'app_ferie'          => ['App IGSA lavoro: chiedere ferie e permessi (e autorizzarli, se il ruolo è nel flusso autorizzativo delle ferie)', 'app'],
    'app_pernotti'       => ['App IGSA lavoro: chiedere i pernotti per le persone (e autorizzarli, se il ruolo è nel flusso «Richieste di pernotto»)', 'app'],
    'app_note_spese'     => ['App IGSA lavoro: note spese (registrare le spese con la foto dello scontrino e del pagamento, posizione, chiarimenti)', 'app'],
    'app_organigramma'   => ['App IGSA lavoro: organigramma aziendale, organigrammi della sicurezza delle proprie aree e nomine', 'app'],
    'app_formazione'     => ['App IGSA lavoro: test mensile sulla sicurezza e materiale di formazione interna del committente (nella propria lingua)', 'app'],
    'app_formazione_docente' => ['App IGSA lavoro: docente dei refresh formativi (verbale, foto, esito di ciascuno, materiale)', 'app'],
];
/** Funzioni dell'app per i ruoli che entrano solo dall'app (v116). */
const APP_PERMESSI_BASE = ['caposquadra' => ['app_timbratura', 'app_programmazione', 'app_prestazione', 'app_sicurezza', 'app_anomalie', 'app_documenti', 'app_ferie', 'app_formazione'],
    'operaio' => ['app_timbratura', 'app_programmazione', 'app_anomalie', 'app_documenti', 'app_ferie', 'app_formazione']];
const PERMESSI_DEFAULT_STRADE = [
    'titolare'      => ['str_officina' => 'M', 'mag_chiusura' => 'M', 'app_magazzino' => 'M', 'app_inventario' => 'M', 'sgi_nc' => 'M', 'amm_nc' => 'M', 'acq_ricevimento' => 'M', 'acq_tracciabilita' => 'M', 'str_riserve' => 'M', 'str_gasolio' => 'M', 'str_mezzi_doc' => 'M', 'str_eventi_mezzi' => 'M', 'str_segnaletica' => 'M', 'str_documenti' => 'M', 'str_doc_config' => 'M', 'str_programma' => 'M', 'str_anomalie' => 'M', 'str_sicurezza' => 'M', 'str_personale' => 'M', 'str_dip_sensibili' => 'M', 'str_eventi' => 'M', 'str_formazione' => 'M', 'str_pagamenti' => 'M', 'str_selezione' => 'M', 'str_hr' => 'M', 'str_hr_autorizza' => 'M', 'str_magazzino' => 'M', 'str_controlroom' => 'M', 'str_presenze' => 'M', 'str_costi' => 'M', 'str_tariffe' => 'M', 'str_prestazioni' => 'M', 'str_anagrafiche' => 'M', 'str_contratti' => 'M', 'str_cantieri' => 'M', 'str_importi' => 'M', 'rda' => 'M', 'rda_prezzi' => 'M', 'documenti' => 'M', 'app_condividi' => 'M', 'str_ferie' => 'M', 'app_ferie' => 'M'],
    'acquisti'      => ['str_officina' => 'L', 'acq_ricevimento' => 'M', 'acq_tracciabilita' => 'M', 'str_gasolio' => 'L', 'str_mezzi_doc' => 'M', 'str_documenti' => 'M', 'str_costi' => 'L', 'str_tariffe' => 'L', 'str_prestazioni' => 'L', 'str_anagrafiche' => 'M', 'str_contratti' => 'L', 'str_cantieri' => 'L', 'str_importi' => 'M', 'rda' => 'M', 'rda_prezzi' => 'M', 'documenti' => 'M'],
    'capo_cantiere' => ['str_officina' => 'L', 'str_gasolio' => 'L', 'str_mezzi_doc' => 'L', 'str_eventi_mezzi' => 'L', 'str_segnaletica' => 'L', 'str_documenti' => 'L', 'str_programma' => 'M', 'str_anomalie' => 'M', 'str_sicurezza' => 'L', 'str_selezione' => 'M', 'str_magazzino' => 'L', 'str_personale' => 'L', 'str_costi' => 'M', 'str_tariffe' => 'L', 'str_prestazioni' => 'M', 'str_anagrafiche' => 'L', 'str_contratti' => 'L', 'str_cantieri' => 'L', 'str_importi' => 'N', 'rda' => 'M', 'rda_prezzi' => 'N', 'documenti' => 'L'],
    // caposquadra: dal telefono vede la programmazione della sua squadra, timbra, compila il documento prestazione, vede i documenti allegati e segnala anomalie dei mezzi
    'caposquadra'   => ['str_prestazioni' => 'M', 'str_anomalie' => 'L', 'app_timbratura' => 'M', 'app_programmazione' => 'M', 'app_prestazione' => 'M', 'app_sicurezza' => 'M', 'app_anomalie' => 'M', 'app_documenti' => 'M', 'app_mezzi' => 'M', 'app_ferie' => 'M', 'app_formazione' => 'M'],
    // operaio: timbra, vede la squadra del giorno e i documenti allegati, segnala anomalie dei mezzi
    'operaio'       => ['str_anomalie' => 'L', 'app_timbratura' => 'M', 'app_programmazione' => 'M', 'app_anomalie' => 'M', 'app_documenti' => 'M', 'app_mezzi' => 'M', 'app_ferie' => 'M', 'app_formazione' => 'M'],
    'sicurezza'     => ['sgi_nc' => 'M'],   // v304: lo SGI riceve gli avvisi delle NC contestate
    'amministrazione' => ['amm_nc' => 'M', 'mag_chiusura' => 'M'],
    'magazzino'     => ['str_officina' => 'L', 'app_magazzino' => 'M', 'app_inventario' => 'M', 'acq_tracciabilita' => 'L', 'str_gasolio' => 'M', 'str_mezzi_doc' => 'M', 'str_eventi_mezzi' => 'M', 'str_documenti' => 'M', 'str_anomalie' => 'M', 'str_magazzino' => 'M', 'str_prestazioni' => 'M', 'str_anagrafiche' => 'L', 'str_contratti' => 'N', 'str_cantieri' => 'L', 'str_importi' => 'N', 'rda' => 'M', 'rda_prezzi' => 'N', 'documenti' => 'L'],
    // v350: officina (il meccanico entra dall'app come l'operaio; le funzioni dell'app per l'officina arrivano con la fase 2)
    'capo_officina' => ['app_off_consegne' => 'M', 'app_officina' => 'M', 'str_officina' => 'M', 'rda' => 'M', 'str_mezzi_doc' => 'L', 'str_eventi_mezzi' => 'M', 'str_anomalie' => 'M', 'str_gasolio' => 'L', 'str_magazzino' => 'L'],
    'meccanico'     => ['app_off_consegne' => 'M', 'app_officina' => 'M', 'str_officina' => 'L', 'str_anomalie' => 'L', 'app_timbratura' => 'M', 'app_anomalie' => 'M', 'app_documenti' => 'M', 'app_mezzi' => 'M'],
];
/** Funzioni (con i permessi) di un tipo di divisione. */
function funzioni_div(string $codice): array { return $codice === 'strade' ? FUNZIONI_STRADE : ($codice === 'facility' ? FUNZIONI : []); }
/** Clienti usati in Facility Management (alias c): segnati per Facility o con cantieri Facility. */
const CLI_FACILITY = "(EXISTS (SELECT 1 FROM clienti_divisioni xcd JOIN divisioni xdd ON xdd.id = xcd.divisione_id WHERE xcd.cliente_id = c.id AND xdd.codice = 'facility') OR EXISTS (SELECT 1 FROM v_cantieri_facility kx WHERE kx.cliente_id = c.id))";
const STR_ALLEGATI = ['mag_arrivo' => 'str_magazzino', 'mag_lotto' => 'str_magazzino', 'soa_att' => 'str_contratti', 'str_aq' => 'str_contratti', 'str_att' => 'str_contratti', 'str_odl' => 'str_contratti', 'str_cantiere' => 'str_cantieri', 'str_prest' => 'str_prestazioni', 'str_dipdoc' => 'str_personale', 'str_ccnl' => 'str_personale', 'str_hr_rich' => 'str_selezione', 'str_hr_modello' => 'str_hr', 'str_hr_firma' => 'str_hr_autorizza', 'str_hr_lettera' => 'str_hr', 'str_prog' => 'str_programma', 'str_anomalia' => 'str_anomalie', 'sol_controllo' => 'str_sollevamento', 'vs_visita' => 'str_visite', 'vs_foto' => 'str_visite', 'vs_firma' => 'str_visite', 'off_pass' => 'str_officina', 'off_firma' => 'str_officina', 'aw_doc' => 'art_indizi', 'cd_richiesta' => 'str_disciplinari', 'cd_pratica' => 'str_disciplinari', 'sol_doc' => 'str_sollevamento', 'str_mezzo' => 'str_anagrafiche', 'str_mezzodoc' => 'str_mezzi_doc', 'str_segn' => 'str_segnaletica', 'str_segn_img' => 'str_segnaletica', 'mz_modello' => 'str_mezzi_doc'];   // allegati della divisione stradale => funzione
/** Accordi quadro, attuativi e ODL: tre tabelle separate, collegate al cantiere con tre campi (aq_id, att_id, odl_id). */
const STR_TABELLE = ['aq' => 'str_accordi_quadro', 'att' => 'str_attuativi', 'odl' => 'str_odl'];
const ACQ_ALLEGATI = ['str_fornitore' => 'fornitori', 'art_tecnica' => 'articoli', 'art_sicurezza' => 'articoli', 'artf_tecnica' => 'articoli_fornitori', 'artf_sicurezza' => 'articoli_fornitori'];   // v364: anche sul codice del fornitore   // documenti di fornitori e articoli (tutte le divisioni)
const STATI_RDA = ['bozza' => 'Bozza', 'inserita' => 'Inserita', 'disponibile' => 'Materiale disponibile', 'da_acquistare' => 'Da acquistare', 'presa_in_carico' => 'Presa in carico',
    'in_autorizzazione' => 'In autorizzazione', 'autorizzata' => 'Autorizzata', 'rifiutata' => 'Rifiutata', 'annullata' => 'Annullata', 'chiusa' => 'Chiusa'];
const TIPI_FORNITORE_BASE = ['Subappaltatore', 'Fornitore di materiali', 'Fornitore di servizi', 'Noleggio mezzi e attrezzature', 'Trasportatore', 'Professionista / consulente'];   // allegati della divisione stradale => funzione
const LIVELLI_STR = ['aq' => 'Accordo quadro', 'att' => 'Attuativo', 'odl' => 'ODL'];
const STATI_STR_CONTRATTO = ['attivo' => 'Attivo', 'sospeso' => 'Sospeso', 'concluso' => 'Concluso'];
const SCOPI_CONTATTO = ['ordini' => 'Ordini', 'preventivi' => 'Preventivi / offerte', 'amministrazione' => 'Amministrazione', 'alert' => 'Avvisi (alert)', 'pec' => 'PEC', 'tecnico' => 'Tecnico / cantiere', 'programmazione' => 'Programmazione e SIV'];


/* ================= programmi (Facility Management, Dati Project, ...) =================
   Per ogni utente e programma: N nessun accesso, L consultazione, M gestione. L'admin ha sempre tutto. */
/* Dati Project */
/* Preventivi */
/** Modello di partenza del preventivo, usato se sul server manca lib/modelli/preventivo_modello.json. */
const MODELLO_PREVENTIVO_BASE = <<<'JSON'
{"titolo":"OFFERTA TECNICO - ECONOMICA","luogo":"Ravenna","referente":"","oggetto":"Offerta Tecnico economica per il servizio di pulizie civili presso ","sezioni":[{"tipo":"testo","titolo":"Introduzione","testo":"A seguito dei colloqui intercorsi e del sopralluogo effettuato siamo lieti di presentarVi la nostra migliore offerta per l'affidamento in appalto del servizio di pulizia civile presso il sito in oggetto. In particolare il servizio è richiesto per le aree come da voi fornite che si allegano alla presente offerta. La proposta è stata sviluppata con l'obiettivo di garantire elevati standard qualitativi, continuità del servizio, sicurezza, flessibilità operativa e piena soddisfazione del Committente."},{"tipo":"testo","titolo":"Il valore di IGSA","testo":"IGSA rappresenta un partner specializzato nei servizi integrati di Facility Management. L'organizzazione aziendale, il personale qualificato, le procedure operative, il controllo qualità e l'impiego di prodotti ed attrezzature professionali consentono di assicurare servizi affidabili, efficienti e costantemente monitorati."},{"tipo":"testo","titolo":"Obiettivi del servizio","testo":"Garantire ambienti di lavoro puliti, igienicamente sicuri, decorosi e conformi agli standard richiesti dal Cliente, assicurando la continuità delle attività produttive."},{"tipo":"testo","titolo":"Organizzazione dedicata","testo":"- **Direttore Tecnico:** responsabile del contratto, supervisione tecnica e miglioramento continuo\n- **Capo area:** coordinamento operativo, pianificazione del servizio, verifiche qualitative e interfaccia con il Cliente.\n- **Capo Cantiere:** Controllo delle attività, organizzazione dei turni e gestione delle eventuali criticità.\n- **Responsabile del contratto:** figura tecnico commerciale, che rappresenta l’azienda nella relazione con il committente\nLa disponibilità di queste figure è prevista H24, 7/7, 365 giorni l’anno. All’avvio dell’appalto verranno condivisi contatti telefonici e e-mail.\nAddetti e capi squadra rispondono al capo area, figura dedicata alla gestione dell’appalto in ogni suo aspetto operativo e tecnico, che dovrà frequentemente essere presente nei luoghi d’appalto per supervisionare e controllare l’operato degli addetti. A sua volta il capo area fa riferimento al direttore tecnico, responsabile generale di tutte le attività tecniche, che dovrà sempre monitorare l’andamento dell’appalto e la soddisfazione del cliente. Affianco a questa figura produttiva sarà infine presente il responsabile del contratto, figura tecnico commerciale, che rappresenta l’azienda nella relazione con il committente."},{"tipo":"testo","titolo":"Metodo operativo","testo":"Programmazione delle attività, utilizzo di check-list operative, verifiche periodiche, registrazione delle anomalie e miglioramento continuo delle prestazioni."},{"tipo":"testo","titolo":"Qualità, sicurezza e sostenibilità","testo":"Il personale sarà formato ai sensi della normativa vigente, dotato dei necessari DPI e opererà mediante prodotti professionali corredati da schede tecniche e di sicurezza. Verranno adottate procedure volte alla riduzione degli sprechi e all'utilizzo razionale dei prodotti detergenti."},{"tipo":"offerta","titolo":"Offerta economica","testo":"","righe":[{"soluzione":"Canone annuo","importo":null,"nota":"(iva esclusa)","quantita":null,"um":""}],"dopo":""},{"tipo":"testo","titolo":"Il canone comprende","testo":"Il canone è da intendersi omnicomprensivo e comprende tutte le attività previste dal Capitolato Tecnico, la manodopera, il coordinamento tecnico e operativo, Direttore Tecnico, Referente di Area, Capo Cantiere, prodotti detergenti e sanificanti, attrezzature, macchinari, materiali d'uso, DPI, sostituzioni del personale, organizzazione del servizio, controlli qualitativi e ogni altro onere necessario alla perfetta esecuzione delle prestazioni."},{"tipo":"tariffe","titolo":"Tariffe per attività straordinarie","testo":"Eventuali attività non previste nel canone potranno essere richieste dal cliente e fatturate a consuntivo secondo le seguenti tariffe orarie:","righe":[{"voce":"Tariffa oraria ordinaria (dalle 06:00 alle 22:00)","importo":21,"um":"","nota":"(iva esclusa)"},{"voce":"Lavoro notturno","importo":null,"um":"","nota":"Maggiorazione del 30%"},{"voce":"Lavoro festivo","importo":null,"um":"","nota":"Maggiorazione del 50%"}],"dopo":"In alternativa è sempre possibile concordare un sopralluogo e ricevere una quotazione mirata per specifiche lavorazioni"},{"tipo":"testo","titolo":"Esclusioni","testo":"Restano esclusi IVA e oneri fiscali di legge, interventi straordinari non previsti nel Capitolato, servizi aggiuntivi richiesti successivamente dal Committente e ogni prestazione non espressamente prevista."},{"tipo":"testo","titolo":"Validità","testo":"La presente offerta ha validità di 30 giorni."}]}
JSON;
const STATI_SEGNALAZIONE = ['aperta' => 'Aperta', 'presa_in_carico' => 'Presa in carico', 'in_lavorazione' => 'In lavorazione', 'risolta' => 'Risolta', 'chiusa' => 'Chiusa', 'annullata' => 'Annullata'];
const CANALI_SEGNALAZIONE = ['telefono' => 'Telefono', 'email' => 'Email', 'pec' => 'PEC', 'whatsapp' => 'WhatsApp', 'sopralluogo' => 'Sopralluogo', 'verbale' => 'Verbale / ispezione', 'interna' => 'Segnalazione interna', 'altro' => 'Altro'];
/** Modello di partenza del contratto (dai documenti di IGSA Facility Management), usato se sul server manca lib/modelli/contratto_modello.json. */
const MODELLO_CONTRATTO_BASE = <<<'JSON'
{"titolo":"CONTRATTO DI APPALTO DI SERVIZI","luogo":"Ravenna","appaltatoreNome":"IGSA FACILITY MANAGEMENT S.R.L.","firmatario":"Filippo Fenati","appaltatore":"IGSA FACILITY MANAGEMENT S.R.L., con sede legale in Alfonsine (RA) Via Giuseppe Mazzini n. 2 int. 5 C.F.-P.I. IVA 02732790395, iscritta al Registro delle Imprese di Ferrara e Ravenna al n. REA RA – 227076, domicilio digitale/PEC: igsafacility@pec.it, in persona del legale rappresentante pro tempore Sig. Filippo Fenati, nato a Rimini (RN) il 27/01/1987 C.F. FNTFPP87A27H294J","oggetto":"Servizio di pulizia ordinaria","intestazione":"::**Tra**\n{{appaltatore}} (di seguito, per brevità, l'«Appaltatore» o «IGSA»)\n::**E**\n{{committente}} (di seguito, per brevità, il «Committente»)\n(L'Appaltatore e il Committente sono di seguito congiuntamente definiti le «Parti» e singolarmente la «Parte»)","sezioni":[{"tipo":"testo","titolo":"Premesso che","testo":"+ IGSA Facility Management S.r.l. è un’impresa autorizzata all'esercizio dell'attività di pulizia e disinfezione ai sensi del D.M. 274/1997, lett. a) e b), con requisiti morali e tecnico-professionali accertati dalla Camera di Commercio di Ferrara e Ravenna, ed esercita professionalmente servizi integrati di facility management, pulizia civile e industriale, sanificazione, disinfezione e servizi complementari.\n+ Il Committente intende affidare a IGSA l'esecuzione dei servizi descritti nel presente Contratto e nei relativi Allegati, che ne costituiscono parte integrante e sostanziale.\n+ IGSA, con organizzazione dei mezzi necessari e con gestione a proprio rischio ai sensi dell'art. 1655 c.c., si è dichiarata disponibile ad assumere l'esecuzione dei servizi richiesti alle condizioni di seguito pattuite.\nTutto ciò premesso, le Parti\n::**Convengono e stipulano**\nquanto segue.","nonum":1},{"tipo":"testo","titolo":"OGGETTO DEL CONTRATTO E ALLEGATI","testo":"1.1 Il Committente affida all'Appaltatore, che accetta, l'esecuzione dei servizi di pulizia e servizi complementari descritti nell'Allegato B – Capitolato Tecnico, con le modalità, frequenze e specifiche ivi indicate, nei locali e nelle aree descritti nell'Allegato A – Luoghi Oggetto del Servizio.\n1.2 Costituiscono parte integrante e sostanziale del presente Contratto i seguenti allegati:\n- Allegato A – Luoghi oggetto del servizio;\n- Allegato B – Capitolato Tecnico (prestazioni, modalità, frequenze);\n- Allegato C – Offerta economica (canone, tariffe extra, esclusioni).\n1.3 In caso di contrasto tra il testo del Contratto e gli Allegati, prevale il testo del Contratto. Tra gli Allegati, hanno prevalenza i documenti nel seguente ordine: contratto, Allegato C, Allegato B, Allegato A.","nonum":0},{"tipo":"testo","titolo":"DURATA","testo":"2.1 Il presente Contratto decorre dal {{decorrenza}} e scade il {{scadenza}}.\n2.2 Alla prima scadenza il Contratto si intenderà risolto di diritto senza necessità di disdetta, salvo rinnovo espresso concordato per iscritto tra le Parti almeno {{preavviso}} giorni prima della scadenza.","nonum":0},{"tipo":"testo","titolo":"CORRISPETTIVO E PAGAMENTI","testo":"3.1 Il corrispettivo per i servizi oggetto del presente Contratto è costituito dal canone mensile omnicomprensivo indicato nell'Allegato C, che include tutti gli oneri specificati nel Capitolato Tecnico: manodopera, coordinamento tecnico e operativo, prodotti detergenti e sanificanti, attrezzature, macchinari, materiali d'uso, DPI, sostituzioni del personale, organizzazione del servizio, controlli qualitativi e ogni altro onere necessario alla perfetta esecuzione delle prestazioni.\n3.2 Il canone è fisso e invariabile per l'intera durata contrattuale, fatta salva la revisione periodica secondo gli indici ISTAT FOI.\n3.3 L'Appaltatore emetterà fattura mensile posticipata. Il Committente provvederà al pagamento entro 30 giorni dal ricevimento della fattura, mediante bonifico bancario sul conto corrente che sarà indicato in fattura;\n3.4 Ai sensi e per gli effetti del D.Lgs. 231/2002, in caso di ritardo nel pagamento saranno dovuti gli interessi moratori al tasso previsto dalla normativa vigente, fatta salva diversa pattuizione espressa tra le Parti.","nonum":0},{"tipo":"testo","titolo":"OBBLIGHI DELL'APPALTATORE","testo":"4.1 L'Appaltatore assume, con organizzazione dei mezzi necessari e con gestione a proprio rischio, l'obbligo di eseguire i servizi oggetto del Contratto secondo le modalità, frequenze e standard qualitativi previsti nel Capitolato Tecnico, nel rispetto delle normative vigenti in materia di sicurezza, igiene e ambiente.\n4.2 L'Appaltatore garantisce che tutto il personale impiegato nell'esecuzione del servizio è regolarmente assunto, retribuito e coperto da assicurazione obbligatoria, e si impegna ad applicare integralmente i contratti collettivi nazionali e territoriali di settore.\n4.3 L'Appaltatore si obbliga a fornire al Committente, a richiesta dello stesso, il Documento Unico di Regolarità Contributiva (DURC) e ogni altra certificazione attestante la regolarità degli adempimenti retributivi, contributivi e fiscali.\n4.4 L'Appaltatore è tenuto a comunicare tempestivamente al Committente ogni variazione nella propria struttura organizzativa che possa incidere sull'esecuzione del servizio.\n4.5 Tutti i prodotti, le attrezzature e i macchinari impiegati devono essere conformi alla normativa vigente e corredati da schede tecniche e di sicurezza. Le attrezzature devono essere mantenute in perfetta efficienza.","nonum":0},{"tipo":"testo","titolo":"OBBLIGHI DEL COMMITTENTE","testo":"5.1 Il Committente si obbliga a consentire all'Appaltatore l'accesso ai locali oggetto del servizio negli orari concordati e a mettere a disposizione, ove necessario, locali per il deposito delle attrezzature e dei materiali.\n5.2 Il Committente si obbliga a comunicare tempestivamente all'Appaltatore ogni circostanza che possa influire sulla regolare esecuzione del servizio.\n5.3 Il Committente è tenuto al pagamento del corrispettivo nei termini e con le modalità di cui all'Art. 3.","nonum":0},{"tipo":"testo","titolo":"SUBAPPALTO","testo":"6.1 Ai sensi dell'art. 1656 c.c., l'Appaltatore potrà cedere in subappalto l'esecuzione del servizio senza la preventiva autorizzazione scritta del Committente.\n6.2 In caso di subappalto, l'Appaltatore rimane l'unico responsabile nei confronti del Committente per l'esecuzione del servizio e risponde in via diretta dell'operato del subappaltatore.","nonum":0},{"tipo":"testo","titolo":"CONTROLLO E VERIFICA DEL SERVIZIO","testo":"7.1 Il Committente ha diritto di verificare in ogni momento la regolare esecuzione del servizio, ai sensi dell'art. 1662 c.c., anche mediante propri incaricati, e di contestare per iscritto all'Appaltatore eventuali difformità o carenze riscontrate.\n7.2 Le Parti potranno concordare la tenuta di report giornalieri o settimanali attestanti le prestazioni rese, sottoscritti da entrambi i referenti designati, che costituiranno prova dell'esecuzione delle prestazioni ivi indicate, salvo riserve espresse.","nonum":0},{"tipo":"testo","titolo":"GARANZIA PER VIZI E DIFFORMITÀ","testo":"8.1 In considerazione della natura continuativa e periodica dei servizi oggetto del presente Contratto, che si eseguono con cadenza giornaliera e i cui eventuali difetti o difformità sono immediatamente percepibili dal Committente, e ai sensi dell'art. 1677 c.c. in combinato disposto con l'art. 2226 c.c., le Parti convengono espressamente di derogare al termine di decadenza di cui all'art. 1667, comma 2, c.c., in quanto materia disponibile ex art. 2968 c.c.\n8.2 Il Committente decade dal diritto alla garanzia per difformità e vizi del servizio se non li denuncia all'Appaltatore, a pena di decadenza, entro due (due) giorni lavorativi dalla data di esecuzione della prestazione cui il vizio o la difformità si riferisce. La denuncia deve essere formulata, entro detto termine per iscritto (anche a mezzo PEC o email), deve essere specifica e contenere l'indicazione puntuale della difformità o del vizio contestato, della data e del luogo in cui è stato riscontrato, e deve essere trasmessa al referente designato dall'Appaltatore ai sensi dell'Art. 15.\n8.3 La sottoscrizione senza riserve del report giornaliero o settimanale di cui all'art. 7.2 da parte del referente del Committente costituisce accettazione delle prestazioni ivi descritte e preclude ogni successiva contestazione relativa alle prestazioni oggetto del report medesimo. La mancata sottoscrizione del report non esonera il Committente dall'onere di denuncia nel termine di cui al comma 8.2.\n8.4 L'Appaltatore garantisce l'eliminazione dei vizi e delle difformità tempestivamente e specificamente denunciati ai sensi dei commi precedenti, mediante esecuzione delle prestazioni non conformi, senza oneri per il Committente.\n8.5 Le Parti prendono atto che il termine di decadenza convenzionalmente stabilito risponde all'esigenza – essenziale per l'Appaltatore – di consentire l'immediato intervento correttivo sulle prestazioni contestate, in un contesto contrattuale in cui il servizio viene reso con frequenza quotidiana e qualsiasi difetto è oggettivamente percepibile al momento dell'esecuzione o, al più tardi, entro il giorno successivo. Le Parti dichiarano espressamente che tale termine non è vessatorio, in quanto proporzionato alla natura delle prestazioni e alla frequenza del servizio, e che la relativa clausola è stata oggetto di specifica trattativa.\n8.6 Resta fermo il divieto di esonero da responsabilità per dolo o colpa grave ai sensi dell'art. 1229 c.c., norma di ordine pubblico alla quale le Parti non intendono derogare.","nonum":0},{"tipo":"testo","titolo":"RESPONSABILITÀ E ASSICURAZIONE","testo":"9.1 L'Appaltatore è responsabile dei danni a persone o cose derivanti dall'esecuzione del servizio, salvo che provi che il danno si è verificato per causa a lui non imputabile.\n9.2 L'Appaltatore si obbliga a stipulare e mantenere in vigore, per tutta la durata del Contratto, adeguata polizza assicurativa RCT/RCO a copertura dei rischi derivanti dall'esecuzione del servizio, e a consegnare copia della polizza al Committente prima dell'inizio del servizio e/o su semplice richiesta del committente.","nonum":0},{"tipo":"testo","titolo":"RECESSO","testo":"10.1 Il Committente può recedere dal Contratto in qualsiasi momento, anche se è stata iniziata l'esecuzione del servizio, ai sensi dell'art. 1671 c.c., purché tenga indenne l'Appaltatore delle spese sostenute, dei servizi già eseguiti e del mancato guadagno.\n10.2 L'Appaltatore, ai sensi dell'art. 1671 c.c., ha diritto, in caso di recesso del Committente, al pagamento del corrispettivo per i servizi già prestati, al rimborso delle spese sostenute, fatta salva la prova del maggior danno.\n10.3 Il recesso deve essere comunicato mediante PEC o raccomandata A/R con preavviso di almeno 90 giorni solari.","nonum":0},{"tipo":"testo","titolo":"RISOLUZIONE","testo":"11.1 Il Committente può risolvere il Contratto ai sensi dell'art. 1453 c.c. in caso di grave inadempimento dell'Appaltatore, e in particolare nei seguenti casi:\n+ interruzione non giustificata del servizio per un periodo superiore a 10 giorni lavorativi;\n+ impiego di personale non regolarmente assunto o per il quale non siano stati assolti gli obblighi retributivi e contributivi;\n+ ripetute e documentate violazioni degli standard qualitativi previsti nel Capitolato Tecnico, non sanate nonostante formale contestazione scritta;\n+ mancata costituzione o mancato rinnovo della polizza assicurativa di cui all'Art. 10;\n+ subappalto non autorizzato ai sensi dell'Art. 6.\n11.2 L'Appaltatore potrà risolvere il Contratto in caso di mancato pagamento del corrispettivo anche di una sola scadenza, previa diffida ad adempiere ai sensi dell'art. 1454 c.c..","nonum":0},{"tipo":"testo","titolo":"FORZA MAGGIORE","testo":"12.1 Nessuna delle Parti sarà responsabile per ritardi o inadempimenti dovuti a cause di forza maggiore, intendendosi per tali eventi imprevedibili, inevitabili e al di fuori del controllo della Parte interessata, ivi inclusi, a titolo esemplificativo, calamità naturali, guerre, pandemie, provvedimenti delle pubbliche autorità, scioperi generali.\n12.2 La Parte che intenda invocare la forza maggiore dovrà comunicarlo tempestivamente all'altra Parte, specificando la natura e la prevedibile durata dell'evento.","nonum":0},{"tipo":"testo","titolo":"MODIFICHE CONTRATTUALI","testo":"13.1 Il Committente potrà richiedere, nel corso del rapporto, modifiche o integrazioni ai servizi oggetto del Contratto, anche in termini di estensione delle aree o variazione delle frequenze.\n13.2 Le modifiche saranno efficacemente operative solo dopo accordo scritto tra le Parti, con indicazione degli eventuali nuovi corrispettivi.","nonum":0},{"tipo":"testo","titolo":"REFERENTI DELLE PARTI","testo":"14.1 Ai fini dell'esecuzione del Contratto, le Parti designano i seguenti referenti:\n- per l'Appaltatore: Giuseppe Saiz\n- per il Committente: Giuseppe Lazzari\n14.2 Ogni comunicazione relativa all'esecuzione del Contratto dovrà essere indirizzata ai referenti sopra indicati e, per le comunicazioni formali (contestazioni, penali, recesso, risoluzione), trasmessa anche ai domicili digitali/PEC delle Parti.","nonum":0},{"tipo":"testo","titolo":"RISERVATEZZA E PRIVACY","testo":"15.1 Le Parti si impegnano a mantenere riservate tutte le informazioni tecniche, commerciali e organizzative di cui venissero a conoscenza in esecuzione del presente Contratto.\n15.2 Le Parti si impegnano a trattare i dati personali di cui venissero a conoscenza nell'esecuzione del Contratto nel rispetto del Regolamento UE 2016/679 (GDPR) e del D.Lgs. 196/2003 e successive modifiche, e a designare reciprocamente quali Responsabili del trattamento ai sensi dell'art. 28 GDPR, con separato atto.","nonum":0},{"tipo":"testo","titolo":"FORO COMPETENTE","testo":"16.1 Per ogni controversia derivante dal presente Contratto o ad esso collegata, che non sia possibile risolvere in via bonaria, sarà esclusivamente competente il Foro di Ravenna, con esclusione di ogni altro foro concorrente.","nonum":0},{"tipo":"testo","titolo":"RINVIO","testo":"17.1 Per quanto non espressamente previsto nel presente Contratto e nei suoi Allegati, si applicano le norme del codice civile in materia di appalto (artt. 1655 e seguenti) e, in quanto compatibili, le norme generali in materia di obbligazioni e contratti.","nonum":0},{"tipo":"testo","titolo":"IMPOSTA DI BOLLO E REGISTRAZIONE","testo":"18.1 Il presente Contratto è soggetto a imposta di bollo sin dall'origine. L'imposta di bollo è assolta dall'Appaltatore.\n18.2 Il presente Contratto sarà registrato solo in caso d'uso ai sensi dell'art. 5 del D.P.R. 131/1986.","nonum":0}],"clausole":"Ai sensi e per gli effetti degli artt. 1341 e 1342 c.c., le Parti dichiarano di approvare specificamente le seguenti clausole: Art. 1 (Oggetto del contratto e allegati), Art. 2 (Durata), Art. 3 (Corrispettivo e pagamenti), Art. 6 (Subappalto), Art. 8 (Garanzia per vizi e difformità), Art. 19 (Responsabilità e assicurazione), Art. 10 (Recesso), Art. 11 (Risoluzione), Art. 16 (Foro competente).","allegati":[{"lettera":"A","titolo":"LUOGHI OGGETTO DEL SERVIZIO","intro":"Allegato al Contratto di Appalto di Servizi tra {{cliente}} e {{azienda}}","sezioni":[{"tipo":"testo","titolo":"","nonum":1,"testo":"L'area oggetto del servizio è quella individuata nella planimetria sotto riportata, corrispondente allo stabilimento del Committente sito in {{sede_cliente}}.\nI locali e le superfici interessate dal servizio di pulizia ordinaria sono quelli evidenziati dalla colorazione viola nella planimetria allegata."},{"tipo":"testo","titolo":"Planimetria","testo":"Le Parti dichiarano che le aree sopra descritte e rappresentate in planimetria corrispondono esattamente ai locali oggetto del servizio affidato a {{azienda}}.\nEventuali modifiche all'estensione delle aree dovranno essere concordate per iscritto tra le Parti, con adeguamento del corrispettivo ai sensi dell'Art. 14 del Contratto.","nonum":1}]},{"lettera":"B","titolo":"CAPITOLATO TECNICO","intro":"Allegato al Contratto di Appalto di Servizi tra {{cliente}} e {{azienda}}","sezioni":[{"tipo":"testo","titolo":"OGGETTO DEL SERVIZIO","testo":"Servizio di pulizia ordinaria dei locali dello stabilimento del Committente sito in {{sede_cliente}}, come individuati nell'Allegato A.","nonum":0},{"tipo":"testo","titolo":"AREE INTERESSATE","testo":"Come da Allegato A.","nonum":0},{"tipo":"testo","titolo":"FREQUENZA","testo":"Il servizio di pulizia ordinaria sarà eseguito con la seguente frequenza:\n- Dal lunedì al sabato, esclusi i giorni festivi infrasettimanali, salvo diverso accordo tra le Parti.","nonum":0},{"tipo":"testo","titolo":"FASCIA ORARIA","testo":"La fascia oraria di esecuzione del servizio sarà definita concordemente tra le Parti prima dell'avvio dell'esecuzione. Di norma, le prestazioni saranno svolte in orario da definire, nel rispetto delle esigenze organizzative e produttive del Committente.","nonum":0},{"tipo":"testo","titolo":"PRESTAZIONI COMPRESE","testo":"**5.1 Pulizie giornaliere (dal lunedì al venerdì)**\n- Svuotamento cestini e sostituzione sacchetti;\n- Spolveratura di scrivanie, banchi di lavoro e superfici libere;\n- Scopatura a umido e lavaggio pavimenti;\n- Pulizia e sanificazione dei servizi igienici;\n- Rifornimento di carta igienica, sapone e asciugamani (materiali di consumo a carico dell'Appaltatore);\n- Pulizia di maniglie, interruttori e punti di contatto frequente;\n- Rimozione impronte da porte in vetro.\n**5.2 Pulizie settimanali (nella giornata del sabato)**\n- Spolveratura approfondita di arredi e superfici;\n- Pulizia vetri interni e divisori;\n- Lavaggio accurato di porte e battiscopa;\n- Lavaggio meccanico pavimentazione;\n- Spolveratura esterna armadietti spogliatoi;\n- Pulizia approfondita dei sanitari e delle piastrelle dei servizi igienici.","nonum":0},{"tipo":"testo","titolo":"PRODOTTI E ATTREZZATURE","testo":"6.1 Saranno impiegati esclusivamente prodotti professionali conformi alla normativa vigente, corredati da schede tecniche e di sicurezza, che l'Appaltatore metterà a disposizione del Committente.\n6.2 Le attrezzature saranno idonee alle superfici trattate e mantenute in perfetta efficienza. L'Appaltatore provvederà alla manutenzione ordinaria e straordinaria delle stesse.\n6.3 Sono a carico dell'Appaltatore tutti i prodotti detergenti, sanificanti, disinfettanti, i materiali d'uso (sacchetti, carta igienica, sapone, asciugamani) e i DPI del personale.","nonum":0},{"tipo":"testo","titolo":"PERSONALE","testo":"7.1 L'Appaltatore impiegherà personale professionalmente qualificato e adeguatamente formato, in numero sufficiente a garantire la perfetta esecuzione delle prestazioni oggetto del Capitolato.\n7.2 L'Appaltatore designerà un Referente di Area/ Capo Cantiere quale responsabile operativo del servizio e referente per il Committente.\n7.3 In caso di assenza del personale (ferie, malattia, infortunio), l'Appaltatore garantirà la tempestiva sostituzione senza oneri aggiuntivi per il Committente, assicurando la continuità e il mantenimento degli standard qualitativi del servizio.\n7.4 Tutto il personale impiegato sarà munito di tesserino di riconoscimento e indosserà la divisa fornita dall'Appaltatore.","nonum":0},{"tipo":"testo","titolo":"CONTROLLI QUALITATIVI","testo":"8.1 L'Appaltatore effettuerà controlli periodici sulla qualità del servizio, anche a campione, documentandone gli esiti e mettendoli a disposizione del Committente su richiesta.\n8.2 Le Parti potranno concordare l'adozione di un sistema di reportistica periodica e di schede di controllo qualità.","nonum":0},{"tipo":"testo","titolo":"INTERVENTI STRAORDINARI","testo":"9.1 Eventuali attività non previste nel presente Capitolato e non comprese nel canone contrattuale (quali, a titolo esemplificativo: pulizie straordinarie, sanificazioni approfondite, pulizia di vetrate esterne, lavaggio tende, interventi post-cantiere, pulizie a seguito di eventi o manifestazioni) saranno oggetto di specifico accordo scritto tra le Parti.","nonum":0},{"tipo":"testo","titolo":"OBBLIGHI IN MATERIA DI SICUREZZA","testo":"10.1 L'Appaltatore si impegna a rispettare integralmente la normativa in materia di salute e sicurezza nei luoghi di lavoro (D.Lgs. 81/2008 e s.m.i.), con particolare riferimento ai rischi specifici dei locali del Committente.\n10.2 Prima dell'inizio del servizio, le Parti provvederanno all'elaborazione del Documento Unico di Valutazione dei Rischi da Interferenza (DUVRI), ove necessario, e al relativo coordinamento.","nonum":0}]},{"lettera":"C","titolo":"OFFERTA ECONOMICA","intro":"Allegato al Contratto di Appalto di Servizi tra {{cliente}} e {{azienda}}","sezioni":[{"tipo":"offerta","titolo":"CANONE MENSILE","testo":"Il canone mensile è da intendersi omnicomprensivo e comprende tutte le attività previste dal Capitolato Tecnico, la manodopera, il coordinamento tecnico e operativo, il Direttore Tecnico, il Referente di Area, il Capo Cantiere, i prodotti detergenti e sanificanti, le attrezzature, i macchinari, i materiali d'uso, i DPI, le sostituzioni del personale, l'organizzazione del servizio, i controlli qualitativi e ogni altro onere necessario alla perfetta esecuzione delle prestazioni.","intest":["Voce"],"righe":[{"soluzione":"Canone mensile (validità {{decorrenza}} – {{scadenza}})","quantita":null,"um":"","importo":null,"nota":"(IVA esclusa)"}],"dopo":"Il canone è fisso e invariabile per l'intera durata contrattuale, salvo quanto previsto dall'Art. 3.2 del Contratto in merito all'eventuale revisione ISTAT.","nonum":0},{"tipo":"testo","titolo":"FATTURAZIONE","testo":"La fatturazione avverrà con cadenza mensile posticipata. Il pagamento dovrà essere effettuato entro 30 giorni dal ricevimento della fattura, mediante bonifico bancario.","nonum":0},{"tipo":"testo","titolo":"TARIFFE PER ATTIVITÀ STRAORDINARIE","testo":"Eventuali attività non previste nel canone e non comprese nel Capitolato Tecnico potranno essere richieste dal Committente e saranno oggetto di apposito preventivo.","nonum":0},{"tipo":"testo","titolo":"ESCLUSIONI","testo":"Restano esclusi dal canone e saranno oggetto di fatturazione separata:\n- IVA e oneri fiscali di legge;\n- interventi straordinari non previsti nel Capitolato Tecnico;\n- servizi aggiuntivi richiesti successivamente dal Committente e non concordati nell'offerta;\n- ogni prestazione non espressamente prevista nel Capitolato Tecnico e nel presente Allegato.","nonum":0},{"tipo":"testo","titolo":"ADEGUAMENTO ISTAT","testo":"Le Parti potranno concordare l'adeguamento annuale del canone sulla base della variazione dell'indice ISTAT FOI (indice dei prezzi al consumo per le famiglie di operai e impiegati) rilevata nei dodici mesi precedenti, con decorrenza dal primo mese successivo alla comunicazione scritta della Parte interessata.","nonum":0}]}]}
JSON;
const DOC_OGGETTI = ['cliente', 'cantiere', 'destinazione', 'contratto', 'preventivo', 'richiesta', 'rapportino', 'segnalazione', 'dipendente'];
const DOC_OGGETTI_STRADE = ['cliente', 'str_cantiere', 'str_aq', 'str_att', 'str_odl', 'str_dipendente', 'fornitore', 'articolo', 'rda'];   // documentale della divisione Strade e autostrade
const DOC_ETICHETTE = ['cliente' => 'Cliente', 'cantiere' => 'Cantiere', 'destinazione' => 'Destinazione', 'contratto' => 'Contratto', 'preventivo' => 'Preventivo', 'richiesta' => 'Richiesta extra',
    'rapportino' => 'Rapportino', 'segnalazione' => 'Segnalazione', 'dipendente' => 'Dipendente', 'str_cantiere' => 'Cantiere', 'str_aq' => 'Accordo quadro', 'str_att' => 'Attuativo', 'str_odl' => 'ODL', 'str_dipendente' => 'Dipendente', 'fornitore' => 'Fornitore',
    'articolo' => 'Articolo', 'rda' => "Richiesta d'acquisto"];
const DOC_CATEGORIE_STRADE = ['Contratti e ordini' => ['Accordo quadro', 'Attuativo', 'Ordine di lavoro'], 'Sicurezza' => ['POS', 'PSC', 'DUVRI', 'Schede di sicurezza'],
    'Cantiere' => ['Foto', 'Verbali', 'Planimetrie e rilievi'], 'Fornitori' => ['DURC', 'Visura', 'Certificazioni', 'Offerte'], 'Comunicazioni al personale' => ['Manuali', 'Ordini di servizio', 'Circolari', 'Altre comunicazioni'], 'Altro' => []];   // Personale e Mezzi e attrezzature: radici con ambito proprio (doc_radice)
const STATI_CONTRATTO = ['bozza' => 'Bozza', 'inviato' => 'Inviato', 'firmato' => 'Firmato (in vigore)', 'scaduto' => 'Scaduto', 'disdetto' => 'Disdetto', 'annullato' => 'Annullato'];
const STATI_PREVENTIVO = ['richiesto' => 'Richiesto', 'fatto' => 'Fatto', 'inviato' => 'Inviato', 'accettato' => 'Accettato', 'non_accettato' => 'Non accettato', 'standby' => 'Standby'];
const PROGRAMMI = ['facility' => 'Facility Management'];
const TIPI_DIVISIONE = ['facility' => 'Facility Management', 'strade' => 'Strade e autostrade'];   // l'analitica di Project è dentro Facility Management (funzione prj_analitica)
function livello_programma(array $u, string $prog): string
{
    // il "programma" è la divisione su cui si lavora: Facility Management o Strade e autostrade
    $d = divisione_corrente();
    if (!$d || $d['codice'] !== $prog) return 'N';
    if ($u['ruolo'] === 'admin') return 'M';
    if ($u['ruolo'] === '') return 'N';
    return !empty($u['sola_lettura']) ? 'L' : 'M';
}
function richiedi_programma(string $prog, string $liv = 'L'): array
{
    $u = richiedi();
    $l = livello_programma($u, $prog);
    if ($l === 'N' || ($liv === 'M' && $l !== 'M')) errore($l === 'N' ? 'Non hai accesso a ' . (PROGRAMMI[$prog] ?? $prog) . '.' : 'Hai accesso a ' . (PROGRAMMI[$prog] ?? $prog) . ' in sola consultazione.', 403);
    return $u;
}
/** Permesso su una funzione di Facility Management: ruolo, limitato dal livello di accesso al programma. */
function permesso(array $u, string $f): string
{
    $d = divisione_corrente();
    if ($d && funzione_spenta((int)$d['id'], $d['codice'], $f)) return 'N';   // funzione spenta nella divisione (vale anche per l'amministratore)
    if ($u['ruolo'] === 'admin') return 'M';
    if (!$d || $u['ruolo'] === '') return 'N';
    $F = funzioni_div($d['codice']);
    if (!isset($F[$f])) return 'N';   // ogni funzione appartiene a un tipo di divisione
    $p = permessi_div((int)$d['id'])[$u['ruolo']][$f] ?? 'N';
    $lp = livello_programma($u, $d['codice']);
    return $lp === 'N' ? 'N' : ($lp === 'L' && $p === 'M' ? ($F[$f][1] !== 'sezione' ? 'N' : 'L') : $p);
}
function puo(array $u, string $f, string $liv = 'L'): bool { $p = permesso($u, $f); return $liv === 'M' ? $p === 'M' : $p !== 'N'; }
/** Utente collegato con almeno il livello richiesto sulla funzione; altrimenti errore 403. */
function richiedi_perm(string $f, string $liv = 'L'): array
{
    $u = richiedi();
    if (!puo($u, $f, $liv)) errore($liv === 'M' ? 'Hai accesso in sola lettura: non puoi modificare (' . ((FUNZIONI + FUNZIONI_STRADE)[$f][0] ?? $f) . ').' : 'Non hai accesso a questa sezione (' . ((FUNZIONI + FUNZIONI_STRADE)[$f][0] ?? $f) . ').', 403);
    return $u;
}

/* ================= azienda di lavoro (scelta al login) ================= */
/** Tabelle con i dati separati per azienda (colonna azienda_id). */
const TABELLE_AZIENDA = ['clienti', 'destinazioni', 'cantieri', 'dipendenti', 'articoli', 'piano_conti', 'listini', 'md_teste', 'documenti', 'rate_fatturazione', 'movimenti_analitici', 'fornitori', 'str_accordi_quadro', 'str_attuativi', 'str_odl', 'str_voci', 'str_listini', 'mezzi', 'attrezzature', 'str_alloggi', 'str_ccnl', 'str_doc_tipi', 'str_tabelle'];

/** tipo => [tabella, colonne che identificano lo stesso elemento in un'altra azienda] */
const DUP_TABELLE = [
    'cliente' => ['clienti', ['ragione_sociale']], 'destinazione' => ['destinazioni', ['nome']], 'dipendente' => ['dipendenti', ['nominativo_norm']],
    'articolo' => ['articoli', ['codice']], 'conto' => ['piano_conti', ['codice']], 'cantiere' => ['v_cantieri_facility', ['nome', 'cliente_id']], 'listino' => ['listini', ['nome']],
];

/** Nome del programma: IgsaFacility (i vecchi nomi "Previsto..." eventualmente rimasti in config.php vengono ignorati). */
function nome_app(): string
{
    $n = trim((string)(config()['nome_app'] ?? ''));
    return $n === '' || stripos($n, 'previsto') !== false ? 'IgsaFacility' : $n;
}

/** Elenco normalizzato di centri di costo di Project ("221001001001, 221001001002" -> array). */
function lista_cdc($s): array
{
    $L = array_values(array_unique(array_filter(array_map(fn($x) => preg_replace('/[^0-9A-Za-z]/', '', $x), preg_split('/[,;\s]+/', (string)$s)))));
    return array_slice($L, 0, 20);
}

/** Aziende a cui l'utente può accedere (admin: tutte). */
function aziende_utente(array $u): array
{
    if (($u['ruolo_globale'] ?? $u['ruolo']) === 'admin' || !tabella_esiste('utenti_aziende')) return db()->query('SELECT id, nome FROM aziende ORDER BY nome')->fetchAll();
    if (tabella_esiste('utenti_accessi')) {   // aziende in cui ha accesso ad almeno una divisione, o che amministra
        $st = db()->prepare('SELECT a.id, a.nome FROM aziende a WHERE EXISTS (SELECT 1 FROM utenti_accessi x JOIN divisioni d ON d.id = x.divisione_id WHERE x.utente_id = ? AND d.azienda_id = a.id AND d.attivo = 1)
            OR EXISTS (SELECT 1 FROM utenti_aziende ua WHERE ua.utente_id = ? AND ua.azienda_id = a.id AND ua.admin = 1) ORDER BY a.nome');
        $st->execute([$u['id'], $u['id']]);
        return $st->fetchAll();
    }
    $st = db()->prepare('SELECT a.id, a.nome FROM aziende a JOIN utenti_aziende ua ON ua.azienda_id = a.id WHERE ua.utente_id = ? ORDER BY a.nome');
    $st->execute([$u['id']]);
    return $st->fetchAll();
}

/** Azienda su cui si sta lavorando: obbligatoria per tutti i dati operativi. */
function AZ(): int
{
    if (!empty($GLOBALS['APP_CTX'])) return (int)$GLOBALS['APP_CTX']['az'];   // chiamata dall'app degli operai: azienda del dipendente
    static $az = null;
    if ($az !== null) return $az;
    $id = (int)($_SESSION['azienda'] ?? 0);
    $u = utente_corrente();
    if (!$id || !$u || !in_array($id, array_map(fn($a) => (int)$a['id'], aziende_utente($u)), true)) errore('Scegli l\'azienda su cui lavorare.', 428);
    return $az = $id;
}

/** Verifica che il record appartenga all'azienda corrente. */
function della_azienda(string $tab, int $id, string $cosa = 'Elemento'): void
{
    $st = db()->prepare("SELECT 1 FROM $tab WHERE id = ? AND azienda_id = ?");
    $st->execute([$id, AZ()]);
    if (!$st->fetch()) errore("$cosa non trovato in questa azienda.", 404);
}

/** Condizione SQL sui cantieri visibili all'utente: azienda corrente e, se ha un'area, solo quella. */
function filtro_area(array $u, string $alias = 'k'): array
{
    [$w, $p] = solo_area($u, $alias);
    return ["$alias.azienda_id = ? AND $w", array_merge([AZ()], $p)];
}
function solo_area(array $u, string $alias = 'k'): array
{
    if ($u['ruolo'] === 'admin' || $u['area_id'] === null) return ['1=1', []];
    return ["($alias.area_id = ? OR $alias.area_id IS NULL)", [(int)$u['area_id']]];   // v321: un cantiere senza area è di tutti (nelle Strade i cantieri non hanno ancora l'area: chi aveva un'area non ne vedeva nessuno)
}

function cantiere_visibile(array $u, int $cantiereId): array
{
    [$w, $p] = filtro_area($u, 'k');
    $st = db()->prepare("SELECT k.* FROM v_cantieri_facility k WHERE k.id = ? AND $w");
    $st->execute(array_merge([$cantiereId], $p));
    $c = $st->fetch();
    if (!$c) errore('Cantiere non trovato o non assegnato alla tua area.', 404);
    return $c;
}

function verifica_csrf(): void
{
    $t = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($t) || !hash_equals($_SESSION['csrf'] ?? '', $t)) errore('Sessione non valida: ricarica la pagina.', 419);
}

function registra(string $azione, string $dettaglio = ''): void
{
    if (come_sola_visione()) return;   // v308: in «Vedi come» non si scrive niente
    $st = db()->prepare('INSERT INTO registro (utente, azione, dettaglio) VALUES (?, ?, ?)');
    $st->execute([chi_scrive(), $azione, mb_substr($dettaglio, 0, 255)]);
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

function ore_valide($v, float $max = 24): string
{
    if (!is_array($v) || count($v) !== 28) errore('Le ore devono essere 28 valori (mese teorico).');
    $out = [];
    foreach ($v as $x) {
        if (!is_int($x) && !is_float($x) && !(is_string($x) && is_numeric($x))) errore('Valore di ore non numerico.');
        $f = (float)$x;
        if ($f < 0 || $f > $max) errore($max <= 24 ? 'Le ore giornaliere devono essere tra 0 e 24.' : 'Ore non valide (massimo ' . (int)$max . ' al giorno).');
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

/* ---- stile IGSA: niente tutto maiuscolo (docs/STILE_IGSA.md) ---- */
const MAIUSC_MINORI = ['di', 'del', 'della', 'dello', 'dei', 'degli', 'delle', 'da', 'dal', 'dalla', 'dai', 'dalle', 'in', 'nel', 'nella', 'nei', 'nelle', 'con', 'per', 'su', 'sul', 'sulla', 'tra', 'fra', 'a', 'ad', 'al', 'alla', 'ai', 'alle', 'e', 'ed', 'o', 'il', 'lo', 'la', 'i', 'gli', 'le', 'un', 'uno', 'una'];
const MAIUSC_SIGLE = ['ANAS', 'IGSA', 'ENEL', 'SNAM', 'ASPI', 'EFCO', 'SPA', 'SRL', 'SNC', 'SAS', 'SPA'];   // sigle di 4 lettere che restano maiuscole
const MAIUSC_PAROLE = ['san', 'sud', 'est', 'de', 'bar', 'tre', 'due', 'sei', 'tir', 'gas', 'eco', 'bio', 'geo', 'oro', 'mar', 'sol', 'vie', 'avv', 'soc', 'max', 'res'];   // parole brevi che non sono sigle
function maiusc_tutto(string $s): bool { return !preg_match('/\p{Ll}/u', $s) && preg_match_all('/\p{Lu}/u', $s) >= 2; }
function maiusc_cap(string $w): string { return preg_replace_callback("/(^[^\p{L}]*|['\-])(\p{L})/u", fn($m) => $m[1] . mb_strtoupper($m[2]), mb_strtolower($w)); }
/** Testo libero: maiuscola solo all'inizio (e dopo il punto); restano parole con cifre e sigle di 2-3 lettere. Solo se è tutto maiuscolo. */
function maiusc_frase(?string $s): ?string
{
    if ($s === null || !maiusc_tutto($s) || preg_match_all('/\p{Lu}/u', $s) < 6) return $s;
    $primo = true;
    return preg_replace_callback('/\S+/u', function ($m) use (&$primo) { $w = $m[0]; $L = preg_replace('/[^\p{L}]/u', '', $w);
        if (preg_match('/\d/', $w) || (mb_strlen($L) > 1 && mb_strlen($L) <= 3 && !in_array(mb_strtolower($L), MAIUSC_MINORI, true))) $r = $w;
        else { $r = mb_strtolower($w); if ($primo) $r = preg_replace_callback('/\p{L}/u', fn($c) => mb_strtoupper($c[0]), $r, 1); }
        if ($L !== '') $primo = (bool)preg_match('/[.!?]$/', $w); return $r; }, $s);
}
/** Nomi di persona: iniziale maiuscola per ogni parola (anche dopo l'apostrofo: D'Angelo). */
function maiusc_nome(?string $s): ?string { return $s === null || !maiusc_tutto($s) ? $s : preg_replace_callback('/\S+/u', fn($m) => maiusc_cap($m[0]), $s); }
/** Ragioni sociali e nomi di prodotti: iniziale maiuscola per parola; restano sigle fino a 3 lettere, quelle note di 4 (ANAS, IGSA…) e parole con cifre. */
function maiusc_ragione(?string $s): ?string
{
    if ($s === null || !maiusc_tutto($s)) return $s; $i = 0;
    return preg_replace_callback('/[^\s\-]+/u', function ($m) use (&$i) { $w = $m[0]; $L = preg_replace('/[^\p{L}]/u', '', $w); $k = $i++;
        if (preg_match('/\d/', $w) || (mb_strlen($L) <= 3 && !in_array(mb_strtolower($L), MAIUSC_PAROLE, true) || in_array($L, MAIUSC_SIGLE, true)) && !in_array(mb_strtolower($L), MAIUSC_MINORI, true)) return $w;
        if ($k && in_array(mb_strtolower($L), MAIUSC_MINORI, true)) return mb_strtolower($w);
        $r = maiusc_cap($w); return $k ? preg_replace_callback("/^(\p{Lu}{1,4})'/u", fn($x) => mb_strtolower($x[1]) . "'", $r) : $r; }, $s);
}
/** Indirizzi e località: parole con l'iniziale maiuscola, preposizioni minuscole, sigle stradali (SS, SP, SR) maiuscole; se solo il toponimo è in maiuscolo (VIA Roma) si sistema quello. */
function maiusc_luogo(?string $s): ?string
{
    if ($s === null || $s === '') return $s;
    if (!maiusc_tutto($s)) return preg_replace_callback('/^(\p{Lu}{2,})(?=\s)/u', fn($m) => maiusc_cap($m[1]), $s);
    $i = 0;
    return preg_replace_callback("/\p{L}+('?)/u", function ($m) use (&$i) { $w = $m[0]; $L = rtrim($w, "'"); $k = $i++;
        if (preg_match('/^(SS|SP|SR|SC|SNC|SPA|SRL)$/u', $L)) return $w;
        if ($k && ($m[1] !== '' && mb_strlen($L) <= 4 || in_array(mb_strtolower($L), MAIUSC_MINORI, true))) return mb_strtolower($w);
        return maiusc_cap($L) . $m[1]; }, $s);
}
/** v100: conversione dei testi già salvati tutti in maiuscolo, con i valori di prima in conv_maiuscole (si possono ripristinare). */
function migra_maiuscole(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS conv_maiuscole (id INT AUTO_INCREMENT PRIMARY KEY, tabella VARCHAR(40) NOT NULL, ref_id INT NOT NULL, campo VARCHAR(40) NOT NULL, prima TEXT NULL, dopo TEXT NULL, quando DATETIME NOT NULL, KEY k_cm (tabella, ref_id)) $T");
    $log = $pdo->prepare('INSERT INTO conv_maiuscole (tabella, ref_id, campo, prima, dopo, quando) VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP())');
    foreach ([['dipendenti', 'cognome', 'maiusc_nome'], ['dipendenti', 'nome', 'maiusc_nome'], ['clienti', 'ragione_sociale', 'maiusc_ragione'], ['fornitori', 'ragione_sociale', 'maiusc_ragione'],
              ['mezzi', 'descrizione', 'maiusc_ragione'], ['attrezzature', 'descrizione', 'maiusc_ragione']] as [$t, $c, $f]) {
        if (!colonna_esiste($t, $c)) continue;
        $up = $pdo->prepare("UPDATE $t SET $c = ? WHERE id = ?");
        foreach ($pdo->query("SELECT id, $c v FROM $t WHERE $c IS NOT NULL AND $c <> ''")->fetchAll() as $r) {
            $n = $f($r['v']); if ($n === $r['v']) continue;
            $log->execute([$t, $r['id'], $c, $r['v'], $n]); $up->execute([$n, $r['id']]);
        }
    }
}
function norm_nome(string $s): string
{
    return mb_strtoupper(preg_replace('/\s+/', ' ', trim($s)));
}

function giorni_mese(int $y, int $m): int
{
    return (int)(new DateTime(sprintf('%04d-%02d-01', $y, $m)))->format('t');
}

function prossimo_id_riga(): int
{
    $t = tabella_esiste('cantieri_facility') ? 'cantieri_facility' : 'cantieri';
    $r = db()->query('SELECT GREATEST(COALESCE((SELECT MAX(id_riga) FROM ' . $t . '),0), COALESCE((SELECT MAX(id_riga) FROM assunzioni),0)) AS m')->fetch();
    return (int)$r['m'] + 1;
}

/* =====================================================================
   Aggiornamento automatico dello schema (installazioni esistenti)
   ===================================================================== */
function tabella_esiste(string $t): bool
{
    $st = db()->prepare('SELECT COUNT(*) n FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
    $st->execute([$t]);
    return (int)$st->fetch()['n'] > 0;
}

function colonna_esiste(string $t, string $c): bool
{
    $st = db()->prepare('SELECT COUNT(*) n FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?');
    $st->execute([$t, $c]);
    return (int)$st->fetch()['n'] > 0;
}

function versione_schema(): int
{
    if (!tabella_esiste('impostazioni')) return tabella_esiste('attivita_extra') ? 2 : (tabella_esiste('utenti') ? 1 : 0);
    $r = db()->query("SELECT valore FROM impostazioni WHERE chiave = 'schema'")->fetch();
    return $r ? (int)$r['valore'] : 1;
}

function aggiorna_schema(): void
{
    static $fatto = false;
    if ($fatto) return;
    $fatto = true;
    $v = versione_schema();   // versione di partenza: le modifiche non ripetibili si applicano solo se servono
    if ($v >= SCHEMA_VERSIONE) return;
    $pdo = db();
    // una sola migrazione alla volta: chi arriva mentre un'altra è in corso aspetta e poi riparte dalla versione aggiornata
    // (il blocco si libera da solo a fine richiesta, quando si chiude la connessione)
    if ($v >= 2) { $pdo->query("SELECT GET_LOCK('igsa_aggiorna_schema', 900)")->fetchColumn(); $v = versione_schema(); if ($v >= SCHEMA_VERSIONE) return; }
    $T = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    riorg_rinomine($pdo);   // v72: tabelle rinominate (prima di tutto, così i passi successivi trovano i nomi nuovi)

    $pdo->exec("CREATE TABLE IF NOT EXISTS impostazioni (chiave VARCHAR(40) PRIMARY KEY, valore VARCHAR(255) NOT NULL DEFAULT '') $T");
    // dalla v72 la catena storica qui sotto non si ripete: i passi successivi sono in migra_dopo_72() (lib/riorganizza.php)
    if ($v >= 72) { migra_dopo_72($pdo, $T, $v); $pdo->exec("INSERT INTO impostazioni (chiave, valore) VALUES ('schema', '" . SCHEMA_VERSIONE . "') ON DUPLICATE KEY UPDATE valore = VALUES(valore)"); return; }

    // v2: attività extra (sostituita in v3, serve solo per la conversione)
    $pdo->exec("CREATE TABLE IF NOT EXISTS attivita_extra (
      id INT AUTO_INCREMENT PRIMARY KEY, anno SMALLINT NOT NULL, mese TINYINT NOT NULL, cliente_id INT NULL,
      cantiere VARCHAR(200) NOT NULL DEFAULT '', dipendente VARCHAR(160) NOT NULL, ore TEXT NOT NULL,
      note VARCHAR(255) NOT NULL DEFAULT '', aggiornato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      aggiornato_da VARCHAR(60) NOT NULL DEFAULT '', KEY k_periodo (anno, mese)) $T");

    // v3: tabelle di supporto
    $pdo->exec("CREATE TABLE IF NOT EXISTS aree (id INT AUTO_INCREMENT PRIMARY KEY, nome VARCHAR(100) NOT NULL, UNIQUE KEY uk_area (nome)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS servizi (id INT AUTO_INCREMENT PRIMARY KEY, nome VARCHAR(100) NOT NULL, UNIQUE KEY uk_serv (nome)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS giustificativi (
      id INT AUTO_INCREMENT PRIMARY KEY, codice VARCHAR(8) NOT NULL, descrizione VARCHAR(100) NOT NULL DEFAULT '',
      tipo ENUM('giornata','ore') NOT NULL DEFAULT 'giornata', attivo TINYINT(1) NOT NULL DEFAULT 1, UNIQUE KEY uk_cod (codice)) $T");
    if ((int)$pdo->query('SELECT COUNT(*) n FROM giustificativi')->fetch()['n'] === 0) {
        $pdo->exec("INSERT INTO giustificativi (codice, descrizione, tipo) VALUES
          ('ML','Malattia','giornata'),('FE','Ferie','giornata'),('104','Permesso legge 104','giornata'),('RO','Permesso a ore','ore')");
    }
    if ((int)$pdo->query('SELECT COUNT(*) n FROM servizi')->fetch()['n'] === 0) {
        $pdo->exec("INSERT INTO servizi (nome) VALUES ('Pulizie'),('Facchinaggio'),('Verde')");
    }

    // ruoli: operatore -> gestore
    $pdo->exec("ALTER TABLE utenti MODIFY ruolo VARCHAR(20) NOT NULL DEFAULT 'lettura'");
    $pdo->exec("UPDATE utenti SET ruolo = 'gestore' WHERE ruolo = 'operatore'");
    if (!colonna_esiste('utenti', 'area_id')) {
        $pdo->exec('ALTER TABLE utenti ADD area_id INT NULL, ADD CONSTRAINT fk_ut_area FOREIGN KEY (area_id) REFERENCES aree(id) ON DELETE SET NULL');
    }
    if (!colonna_esiste('cantieri', 'area_id')) {
        $pdo->exec('ALTER TABLE cantieri ADD area_id INT NULL, ADD CONSTRAINT fk_cant_area FOREIGN KEY (area_id) REFERENCES aree(id) ON DELETE SET NULL');
    }
    if (!colonna_esiste('cantieri', 'tipologia')) {
        $pdo->exec("ALTER TABLE cantieri ADD tipologia ENUM('ordinario','extra','periodico') NOT NULL DEFAULT 'ordinario'");
    }
    if (!colonna_esiste('cantieri', 'servizio_id')) {
        $pdo->exec('ALTER TABLE cantieri ADD servizio_id INT NULL, ADD CONSTRAINT fk_cant_serv FOREIGN KEY (servizio_id) REFERENCES servizi(id) ON DELETE SET NULL');
    }

    // previsto mensile salvato
    $pdo->exec("CREATE TABLE IF NOT EXISTS stato_mese (
      id INT AUTO_INCREMENT PRIMARY KEY, cantiere_id INT NOT NULL, anno SMALLINT NOT NULL, mese TINYINT NOT NULL,
      stato ENUM('da_inserire','inserito','controllato') NOT NULL DEFAULT 'da_inserire', snapshot MEDIUMTEXT NULL,
      aggiornato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
      UNIQUE KEY uk_stato (cantiere_id, anno, mese),
      CONSTRAINT fk_stato_cant FOREIGN KEY (cantiere_id) REFERENCES cantieri(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS righe_mese (
      id INT AUTO_INCREMENT PRIMARY KEY, cantiere_id INT NOT NULL, anno SMALLINT NOT NULL, mese TINYINT NOT NULL,
      dipendente VARCHAR(160) NOT NULL, note VARCHAR(255) NOT NULL DEFAULT '',
      aggiornato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
      KEY k_rm (cantiere_id, anno, mese),
      CONSTRAINT fk_rm_cant FOREIGN KEY (cantiere_id) REFERENCES cantieri(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS celle_manuali (
      id INT AUTO_INCREMENT PRIMARY KEY, cantiere_id INT NOT NULL, anno SMALLINT NOT NULL, mese TINYINT NOT NULL,
      riga VARCHAR(20) NOT NULL, giorno TINYINT NOT NULL, valore VARCHAR(16) NOT NULL, dipendente VARCHAR(160) NOT NULL DEFAULT '',
      aggiornato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
      UNIQUE KEY uk_cella (cantiere_id, anno, mese, riga, giorno), KEY k_cdip (dipendente, anno, mese),
      CONSTRAINT fk_cm_cant FOREIGN KEY (cantiere_id) REFERENCES cantieri(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS assenze_giornata (
      id INT AUTO_INCREMENT PRIMARY KEY, dipendente VARCHAR(160) NOT NULL, data DATE NOT NULL, codice VARCHAR(8) NOT NULL,
      aggiornato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
      UNIQUE KEY uk_ass (dipendente, data)) $T");

    // conversione delle vecchie "righe extra" in cantieri di tipo extra
    $vecchie = $pdo->query('SELECT * FROM attivita_extra ORDER BY id')->fetchAll();
    if ($vecchie) {
        $pdo->beginTransaction();
        $cliDef = null;
        foreach ($vecchie as $e) {
            $cli = $e['cliente_id'] !== null ? (int)$e['cliente_id'] : null;
            if ($cli !== null) {
                $st = $pdo->prepare('SELECT id FROM clienti WHERE id = ?');
                $st->execute([$cli]);
                if (!$st->fetch()) $cli = null;
            }
            if ($cli === null) {
                if ($cliDef === null) {
                    $r = $pdo->query("SELECT id FROM clienti WHERE ragione_sociale = 'Cliente da definire'")->fetch();
                    if ($r) $cliDef = (int)$r['id'];
                    else { $pdo->exec("INSERT INTO clienti (ragione_sociale, aggiornato_da) VALUES ('Cliente da definire', 'sistema')"); $cliDef = (int)$pdo->lastInsertId(); }
                }
                $cli = $cliDef;
            }
            $nome = trim($e['cantiere']) !== '' ? trim($e['cantiere']) : 'Attività extra';
            $st = $pdo->prepare("SELECT id FROM cantieri WHERE cliente_id = ? AND nome = ? AND tipologia = 'extra'");
            $st->execute([$cli, $nome]);
            $kid = $st->fetch()['id'] ?? null;
            if (!$kid) {
                $pdo->prepare("INSERT INTO cantieri (id_riga, cliente_id, nome, gestione_festivi, ore, tipologia, aggiornato_da) VALUES (?, ?, ?, 'Previsto', ?, 'extra', 'sistema')")
                    ->execute([prossimo_id_riga(), $cli, $nome, json_encode(array_fill(0, 28, 0.0), JSON_PRESERVE_ZERO_FRACTION)]);
                $kid = (int)$pdo->lastInsertId();
            }
            $pdo->prepare('INSERT INTO righe_mese (cantiere_id, anno, mese, dipendente, note, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([$kid, $e['anno'], $e['mese'], $e['dipendente'], $e['note'], $e['aggiornato_da']]);
            $rid = 'x' . $pdo->lastInsertId();
            $ins = $pdo->prepare('INSERT INTO celle_manuali (cantiere_id, anno, mese, riga, giorno, valore, dipendente, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            foreach (json_decode($e['ore'], true) ?: [] as $i => $h) {
                if ((float)$h > 0) $ins->execute([$kid, $e['anno'], $e['mese'], $rid, $i + 1, (string)(float)$h, norm_nome($e['dipendente']), 'sistema']);
            }
        }
        $pdo->exec('DELETE FROM attivita_extra');
        $pdo->commit();
    }

    // ---------------- v4 ----------------
    $pdo->exec("CREATE TABLE IF NOT EXISTS destinazioni (
      id INT AUTO_INCREMENT PRIMARY KEY, nome VARCHAR(200) NOT NULL, indirizzo VARCHAR(200) NOT NULL DEFAULT '',
      cap VARCHAR(10) NOT NULL DEFAULT '', citta VARCHAR(100) NOT NULL DEFAULT '', provincia VARCHAR(4) NOT NULL DEFAULT '',
      note TEXT NULL, attivo TINYINT(1) NOT NULL DEFAULT 1,
      aggiornato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
      UNIQUE KEY uk_dest (nome)) $T");
    if (!colonna_esiste('cantieri', 'destinazione_id')) {
        $pdo->exec('ALTER TABLE cantieri ADD destinazione_id INT NULL, ADD CONSTRAINT fk_cant_dest FOREIGN KEY (destinazione_id) REFERENCES destinazioni(id) ON DELETE SET NULL');
    }
    if (!colonna_esiste('cantieri', 'codice_project')) {
        $pdo->exec('ALTER TABLE cantieri ADD codice_project VARCHAR(50) NULL, ADD UNIQUE KEY uk_project (codice_project)');
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS dipendenti (
      id INT AUTO_INCREMENT PRIMARY KEY, nominativo VARCHAR(160) NOT NULL, nominativo_norm VARCHAR(160) NOT NULL,
      codice_fiscale VARCHAR(16) NULL, attivo TINYINT(1) NOT NULL DEFAULT 1, note TEXT NULL,
      aggiornato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
      UNIQUE KEY uk_dip_nome (nominativo_norm), UNIQUE KEY uk_dip_cf (codice_fiscale)) $T");
    foreach (['assunzioni', 'righe_mese'] as $tab) {
        if (!colonna_esiste($tab, 'dipendente_id')) {
            $pdo->exec("ALTER TABLE $tab ADD dipendente_id INT NULL, ADD CONSTRAINT fk_{$tab}_dip FOREIGN KEY (dipendente_id) REFERENCES dipendenti(id) ON DELETE RESTRICT");
        }
        foreach ($pdo->query("SELECT id, dipendente FROM $tab WHERE dipendente_id IS NULL")->fetchAll() as $r) {
            $did = dipendente_id_da_nome($r['dipendente'], 'sistema');
            $pdo->prepare("UPDATE $tab SET dipendente_id = ? WHERE id = ?")->execute([$did, $r['id']]);
        }
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS articoli (
      id INT AUTO_INCREMENT PRIMARY KEY, codice VARCHAR(40) NOT NULL, descrizione VARCHAR(200) NOT NULL DEFAULT '',
      um VARCHAR(10) NOT NULL DEFAULT '', categoria ENUM('materiale','attrezzatura','altro') NOT NULL DEFAULT 'materiale',
      attivo TINYINT(1) NOT NULL DEFAULT 1, UNIQUE KEY uk_art (codice)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS budget_mat (
      id INT AUTO_INCREMENT PRIMARY KEY, cantiere_id INT NOT NULL, articolo_id INT NOT NULL, anno SMALLINT NOT NULL,
      mesi TEXT NOT NULL, note VARCHAR(255) NOT NULL DEFAULT '',
      aggiornato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
      UNIQUE KEY uk_budget (cantiere_id, articolo_id, anno),
      CONSTRAINT fk_bud_cant FOREIGN KEY (cantiere_id) REFERENCES cantieri(id) ON DELETE CASCADE,
      CONSTRAINT fk_bud_art FOREIGN KEY (articolo_id) REFERENCES articoli(id) ON DELETE RESTRICT) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS dispositivi_fidati (
      id INT AUTO_INCREMENT PRIMARY KEY, utente_id INT NOT NULL, selettore CHAR(24) NOT NULL, token_hash CHAR(64) NOT NULL,
      scadenza DATETIME NOT NULL, creato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, descrizione VARCHAR(200) NOT NULL DEFAULT '',
      UNIQUE KEY uk_sel (selettore),
      CONSTRAINT fk_disp_ut FOREIGN KEY (utente_id) REFERENCES utenti(id) ON DELETE CASCADE) $T");

    // ---------------- v5: richieste extra, rapportini, allegati ----------------
    $pdo->exec("CREATE TABLE IF NOT EXISTS richieste_extra (
      id INT AUTO_INCREMENT PRIMARY KEY, anno SMALLINT NOT NULL, numero INT NOT NULL, data_richiesta DATE NOT NULL,
      cliente_id INT NOT NULL, destinazione_id INT NULL, cantiere_id INT NULL, servizio_id INT NULL,
      oggetto VARCHAR(200) NOT NULL, descrizione TEXT NULL, categoria ENUM('preventivo','consuntivo') NOT NULL DEFAULT 'preventivo',
      importo DECIMAL(12,2) NULL, budget_ore DECIMAL(8,2) NULL, stato ENUM('aperta','chiusa') NOT NULL DEFAULT 'aperta',
      aggiornato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
      UNIQUE KEY uk_num (anno, numero),
      CONSTRAINT fk_re_cli FOREIGN KEY (cliente_id) REFERENCES clienti(id) ON DELETE RESTRICT,
      CONSTRAINT fk_re_dest FOREIGN KEY (destinazione_id) REFERENCES destinazioni(id) ON DELETE SET NULL,
      CONSTRAINT fk_re_cant FOREIGN KEY (cantiere_id) REFERENCES cantieri(id) ON DELETE SET NULL,
      CONSTRAINT fk_re_serv FOREIGN KEY (servizio_id) REFERENCES servizi(id) ON DELETE SET NULL) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS rapportini (
      id INT AUTO_INCREMENT PRIMARY KEY, richiesta_id INT NOT NULL, cantiere_id INT NOT NULL,
      stato ENUM('in_corso','eseguito','fatturato') NOT NULL DEFAULT 'in_corso', note VARCHAR(255) NOT NULL DEFAULT '',
      riferimento_fattura VARCHAR(80) NOT NULL DEFAULT '', eseguito_il DATETIME NULL, eseguito_da VARCHAR(60) NOT NULL DEFAULT '',
      fatturato_il DATETIME NULL, fatturato_da VARCHAR(60) NOT NULL DEFAULT '',
      creato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, creato_da VARCHAR(60) NOT NULL DEFAULT '',
      CONSTRAINT fk_rap_ric FOREIGN KEY (richiesta_id) REFERENCES richieste_extra(id) ON DELETE RESTRICT,
      CONSTRAINT fk_rap_cant FOREIGN KEY (cantiere_id) REFERENCES cantieri(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS collegamenti_extra (
      id INT AUTO_INCREMENT PRIMARY KEY, rapportino_id INT NOT NULL, cantiere_id INT NOT NULL, anno SMALLINT NOT NULL, mese TINYINT NOT NULL,
      riga VARCHAR(20) NOT NULL, giorno TINYINT NOT NULL,
      UNIQUE KEY uk_coll (cantiere_id, anno, mese, riga, giorno), KEY k_rap (rapportino_id),
      CONSTRAINT fk_coll_rap FOREIGN KEY (rapportino_id) REFERENCES rapportini(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS allegati (
      id INT AUTO_INCREMENT PRIMARY KEY, tipo ENUM('richiesta','rapportino') NOT NULL, ref_id INT NOT NULL,
      nome VARCHAR(200) NOT NULL, file VARCHAR(120) NOT NULL, mime VARCHAR(80) NOT NULL, dimensione INT NOT NULL,
      caricato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, caricato_da VARCHAR(60) NOT NULL DEFAULT '',
      KEY k_ref (tipo, ref_id)) $T");
    cartella_allegati();

    // ---------------- v6: tipi allegato, fatturazione richiesta, note cantiere ----------------
    $pdo->exec("CREATE TABLE IF NOT EXISTS tipi_allegato (
      id INT AUTO_INCREMENT PRIMARY KEY, nome VARCHAR(60) NOT NULL, in_fatturazione TINYINT(1) NOT NULL DEFAULT 1, attivo TINYINT(1) NOT NULL DEFAULT 1,
      UNIQUE KEY uk_tipo_all (nome)) $T");
    if ((int)$pdo->query('SELECT COUNT(*) n FROM tipi_allegato')->fetch()['n'] === 0) {
        $pdo->exec("INSERT INTO tipi_allegato (nome, in_fatturazione) VALUES ('Rapportino', 1), ('Preventivo', 1)");
    }
    if (!colonna_esiste('allegati', 'tipo_allegato_id')) {
        $pdo->exec('ALTER TABLE allegati ADD tipo_allegato_id INT NULL, ADD CONSTRAINT fk_all_tipo FOREIGN KEY (tipo_allegato_id) REFERENCES tipi_allegato(id) ON DELETE SET NULL');
        $pdo->exec("UPDATE allegati SET tipo_allegato_id = (SELECT id FROM tipi_allegato WHERE nome = 'Rapportino') WHERE tipo = 'rapportino'");
    }
    if ($v < 15) $pdo->exec("ALTER TABLE rapportini MODIFY stato ENUM('in_corso','eseguito','fatturazione_richiesta','fatturato') NOT NULL DEFAULT 'in_corso'");
    if (!colonna_esiste('rapportini', 'fatt_richiesta_il')) {
        $pdo->exec("ALTER TABLE rapportini ADD fatt_richiesta_il DATETIME NULL, ADD fatt_richiesta_da VARCHAR(60) NOT NULL DEFAULT '', ADD fatt_richiesta_a VARCHAR(255) NOT NULL DEFAULT '', ADD data_fattura DATE NULL");
    }
    if (!colonna_esiste('cantieri', 'note')) $pdo->exec('ALTER TABLE cantieri ADD note TEXT NULL');
    $pdo->exec("INSERT IGNORE INTO impostazioni (chiave, valore) VALUES ('email_fatturazione', 'amministrazione@igsasrl.it')");

    // ---------------- v7: documenti del cliente (contratti, capitolati) ----------------
    if (!colonna_esiste('tipi_allegato', 'ambito')) {
        $pdo->exec("ALTER TABLE tipi_allegato ADD ambito ENUM('richiesta','cliente') NOT NULL DEFAULT 'richiesta', ADD campi_contratto TINYINT(1) NOT NULL DEFAULT 0");
        $pdo->exec("INSERT IGNORE INTO tipi_allegato (nome, in_fatturazione, attivo, ambito, campi_contratto) VALUES ('Contratto', 0, 1, 'cliente', 1), ('Capitolato', 0, 1, 'cliente', 0)");
    }
    $pdo->exec("ALTER TABLE allegati MODIFY tipo ENUM('richiesta','rapportino','cliente','prev_stampa','prev_corredo','prev_pdf','segnalazione','contr_stampa','contr_corredo','contr_pdf','documento','str_nodo','str_aq','str_att','str_odl','str_prest','str_dipdoc','str_ccnl','str_cantiere','str_fornitore','art_tecnica','art_sicurezza','rda','str_hr_rich','str_hr_modello','str_hr_firma','str_hr_lettera','str_prog','str_anomalia','str_mezzo','str_segn','str_segn_img') NOT NULL");   // prev_*: allegati dei preventivi; segnalazione: allegati delle segnalazioni
    $pdo->exec("CREATE TABLE IF NOT EXISTS documenti_cliente (
      id INT AUTO_INCREMENT PRIMARY KEY, cliente_id INT NOT NULL, tipo_allegato_id INT NULL, descrizione VARCHAR(200) NOT NULL DEFAULT '',
      data_inizio DATE NULL, data_fine DATE NULL, data_rinnovo DATE NULL, istat TINYINT(1) NOT NULL DEFAULT 0, note TEXT NULL,
      aggiornato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
      KEY k_doc_cli (cliente_id),
      CONSTRAINT fk_doc_cli FOREIGN KEY (cliente_id) REFERENCES clienti(id) ON DELETE CASCADE,
      CONSTRAINT fk_doc_tipo FOREIGN KEY (tipo_allegato_id) REFERENCES tipi_allegato(id) ON DELETE SET NULL) $T");

    // ---------------- v8: listini, rendicontazione, canoni, rate, analitica ----------------
    if (!colonna_esiste('articoli', 'note')) $pdo->exec("ALTER TABLE articoli ADD note TEXT NULL");
    $pdo->exec("ALTER TABLE articoli MODIFY categoria ENUM('materiale','attrezzatura','servizio','altro') NOT NULL DEFAULT 'materiale'");
    $pdo->exec("CREATE TABLE IF NOT EXISTS frequenze_fatturazione (id INT AUTO_INCREMENT PRIMARY KEY, nome VARCHAR(60) NOT NULL, mesi TINYINT NOT NULL, UNIQUE KEY uk_freq (nome)) $T");
    if ((int)$pdo->query('SELECT COUNT(*) n FROM frequenze_fatturazione')->fetch()['n'] === 0)
        $pdo->exec("INSERT INTO frequenze_fatturazione (nome, mesi) VALUES ('Mensile',1),('Bimestrale',2),('Trimestrale',3),('Semestrale',6),('Annuale',12)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS piano_conti (id INT AUTO_INCREMENT PRIMARY KEY, codice VARCHAR(20) NOT NULL, descrizione VARCHAR(150) NOT NULL,
      tipo ENUM('ricavo','costo') NOT NULL, attivo TINYINT(1) NOT NULL DEFAULT 1, UNIQUE KEY uk_conto (codice)) $T");
    if ((int)$pdo->query('SELECT COUNT(*) n FROM piano_conti')->fetch()['n'] === 0)
        $pdo->exec("INSERT INTO piano_conti (codice, descrizione, tipo) VALUES ('R01','Ricavi da canoni','ricavo'),('R02','Ricavi da lavori extra','ricavo'),
          ('C01','Costo del personale','costo'),('C02','Materiali di consumo','costo'),('C03','Attrezzature e noleggi','costo'),('C04','Subappalti','costo'),('C05','Altri costi','costo')");
    if (!colonna_esiste('cantieri', 'cliente_fatt_id')) {
        $pdo->exec("ALTER TABLE cantieri ADD cliente_fatt_id INT NULL, ADD canone_mensile DECIMAL(12,2) NULL, ADD frequenza_id INT NULL,
            ADD fatturazione ENUM('anticipata','posticipata') NOT NULL DEFAULT 'posticipata', ADD conto_ricavo_id INT NULL,
            ADD CONSTRAINT fk_cant_clifatt FOREIGN KEY (cliente_fatt_id) REFERENCES clienti(id) ON DELETE SET NULL,
            ADD CONSTRAINT fk_cant_freq FOREIGN KEY (frequenza_id) REFERENCES frequenze_fatturazione(id) ON DELETE SET NULL,
            ADD CONSTRAINT fk_cant_conto FOREIGN KEY (conto_ricavo_id) REFERENCES piano_conti(id) ON DELETE SET NULL");
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS listini (id INT AUTO_INCREMENT PRIMARY KEY, nome VARCHAR(150) NOT NULL, cliente_id INT NULL, cantiere_id INT NULL,
      valido_dal DATE NULL, valido_al DATE NULL, note TEXT NULL, attivo TINYINT(1) NOT NULL DEFAULT 1,
      aggiornato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
      CONSTRAINT fk_lis_cli FOREIGN KEY (cliente_id) REFERENCES clienti(id) ON DELETE CASCADE,
      CONSTRAINT fk_lis_cant FOREIGN KEY (cantiere_id) REFERENCES cantieri(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS listino_righe (id INT AUTO_INCREMENT PRIMARY KEY, listino_id INT NOT NULL, articolo_id INT NOT NULL,
      um VARCHAR(10) NOT NULL DEFAULT '', prezzo DECIMAL(12,4) NOT NULL DEFAULT 0, UNIQUE KEY uk_lr (listino_id, articolo_id),
      CONSTRAINT fk_lr_lis FOREIGN KEY (listino_id) REFERENCES listini(id) ON DELETE CASCADE,
      CONSTRAINT fk_lr_art FOREIGN KEY (articolo_id) REFERENCES articoli(id) ON DELETE RESTRICT) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS richiesta_righe (id INT AUTO_INCREMENT PRIMARY KEY, richiesta_id INT NOT NULL, ordine SMALLINT NOT NULL DEFAULT 0,
      articolo_id INT NULL, listino_id INT NULL, origine ENUM('cantiere','cliente','manuale','libera') NOT NULL DEFAULT 'libera',
      codice VARCHAR(40) NOT NULL DEFAULT '', descrizione VARCHAR(255) NOT NULL DEFAULT '', um VARCHAR(10) NOT NULL DEFAULT '',
      quantita DECIMAL(12,3) NOT NULL DEFAULT 0, prezzo DECIMAL(12,4) NOT NULL DEFAULT 0,
      KEY k_rr (richiesta_id),
      CONSTRAINT fk_rr_ric FOREIGN KEY (richiesta_id) REFERENCES richieste_extra(id) ON DELETE CASCADE,
      CONSTRAINT fk_rr_art FOREIGN KEY (articolo_id) REFERENCES articoli(id) ON DELETE SET NULL,
      CONSTRAINT fk_rr_lis FOREIGN KEY (listino_id) REFERENCES listini(id) ON DELETE SET NULL) $T");
    if (!colonna_esiste('rapportini', 'manuale')) $pdo->exec("ALTER TABLE rapportini ADD manuale TINYINT(1) NOT NULL DEFAULT 0");
    $pdo->exec("CREATE TABLE IF NOT EXISTS rate_fatturazione (id INT AUTO_INCREMENT PRIMARY KEY, cantiere_id INT NOT NULL, periodo_dal DATE NOT NULL, periodo_al DATE NOT NULL,
      anno SMALLINT NOT NULL, mese TINYINT NOT NULL, mesi TINYINT NOT NULL, canone DECIMAL(12,2) NOT NULL, importo DECIMAL(12,2) NOT NULL,
      cliente_fatt_id INT NULL, numero_fattura VARCHAR(80) NOT NULL DEFAULT '', data_fattura DATE NULL, note VARCHAR(255) NOT NULL DEFAULT '',
      creato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, creato_da VARCHAR(60) NOT NULL DEFAULT '',
      UNIQUE KEY uk_rata (cantiere_id, periodo_dal),
      CONSTRAINT fk_rata_cant FOREIGN KEY (cantiere_id) REFERENCES cantieri(id) ON DELETE RESTRICT) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS movimenti_analitici (id INT AUTO_INCREMENT PRIMARY KEY, anno SMALLINT NOT NULL, mese TINYINT NOT NULL,
      cantiere_id INT NULL, conto_id INT NOT NULL, importo DECIMAL(12,2) NOT NULL, descrizione VARCHAR(255) NOT NULL DEFAULT '',
      origine ENUM('canone','extra','manuale') NOT NULL DEFAULT 'manuale', rif VARCHAR(80) NOT NULL DEFAULT '',
      cliente_id INT NULL, cliente_fatt_id INT NULL, destinazione_id INT NULL, servizio_id INT NULL, area_id INT NULL, tipologia VARCHAR(20) NOT NULL DEFAULT '',
      creato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, creato_da VARCHAR(60) NOT NULL DEFAULT '',
      KEY k_ma (anno, mese), KEY k_ma_c (cantiere_id),
      CONSTRAINT fk_ma_cant FOREIGN KEY (cantiere_id) REFERENCES cantieri(id) ON DELETE RESTRICT,
      CONSTRAINT fk_ma_conto FOREIGN KEY (conto_id) REFERENCES piano_conti(id) ON DELETE RESTRICT) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS mesi_analitica (anno SMALLINT NOT NULL, mese TINYINT NOT NULL, chiuso TINYINT(1) NOT NULL DEFAULT 0,
      generato DATETIME NULL, generato_da VARCHAR(60) NOT NULL DEFAULT '', chiuso_il DATETIME NULL, chiuso_da VARCHAR(60) NOT NULL DEFAULT '', PRIMARY KEY (anno, mese)) $T");

    // ---------------- v9: costi orari e costo del personale in analitica ----------------
    $pdo->exec("CREATE TABLE IF NOT EXISTS costi_orari (id INT AUTO_INCREMENT PRIMARY KEY, dipendente_id INT NOT NULL, anno SMALLINT NOT NULL, mese TINYINT NOT NULL,
      costo DECIMAL(10,4) NOT NULL, aggiornato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
      UNIQUE KEY uk_costo (dipendente_id, anno, mese),
      CONSTRAINT fk_costo_dip FOREIGN KEY (dipendente_id) REFERENCES dipendenti(id) ON DELETE CASCADE) $T");
    if (!colonna_esiste('piano_conti', 'uso')) {
        $pdo->exec("ALTER TABLE piano_conti ADD uso ENUM('','canoni','personale') NOT NULL DEFAULT ''");
        $pdo->exec("UPDATE piano_conti SET uso = 'canoni' WHERE codice = 'R01' AND tipo = 'ricavo'");
        $pdo->exec("UPDATE piano_conti SET uso = 'personale', descrizione = IF(descrizione = 'Costo del personale', 'Costo manodopera', descrizione) WHERE codice = 'C01' AND tipo = 'costo'");
    }
    if (!colonna_esiste('movimenti_analitici', 'dipendente_id')) {
        $pdo->exec("ALTER TABLE movimenti_analitici MODIFY origine ENUM('canone','extra','manuale','personale') NOT NULL DEFAULT 'manuale',
            ADD dipendente_id INT NULL, ADD ore DECIMAL(10,2) NULL,
            ADD CONSTRAINT fk_ma_dip FOREIGN KEY (dipendente_id) REFERENCES dipendenti(id) ON DELETE SET NULL");
    }

    // ---------------- v10: voce di spesa sull'articolo ----------------
    if (!colonna_esiste('articoli', 'conto_id'))
        $pdo->exec("ALTER TABLE articoli ADD conto_id INT NULL, ADD CONSTRAINT fk_art_conto FOREIGN KEY (conto_id) REFERENCES piano_conti(id) ON DELETE SET NULL");

    // ---------------- v11: data esecuzione e note sulle righe di rendicontazione ----------------
    if (!colonna_esiste('richiesta_righe', 'data_esecuzione'))
        $pdo->exec("ALTER TABLE richiesta_righe ADD data_esecuzione DATE NULL, ADD note VARCHAR(500) NOT NULL DEFAULT ''");

    // ---------------- v12: ore lavorate con codice (es. N2 = 2 ore notturne) ----------------
    $pdo->exec("ALTER TABLE giustificativi MODIFY tipo ENUM('giornata','ore','lavoro') NOT NULL DEFAULT 'giornata'");
    if ((int)$pdo->query("SELECT COUNT(*) n FROM giustificativi WHERE tipo = 'lavoro'")->fetch()['n'] === 0)
        $pdo->exec("INSERT IGNORE INTO giustificativi (codice, descrizione, tipo) VALUES ('N', 'Ore lavorate notturne', 'lavoro')");

    // ---------------- v13: cliente di fatturazione sulla richiesta extra ----------------
    if (!colonna_esiste('richieste_extra', 'cliente_fatt_id')) {
        $pdo->exec("ALTER TABLE richieste_extra ADD cliente_fatt_id INT NULL, ADD CONSTRAINT fk_ric_clifatt FOREIGN KEY (cliente_fatt_id) REFERENCES clienti(id) ON DELETE SET NULL");
        // richieste esistenti: cliente di fatturazione del cantiere, se indicato
        $pdo->exec("UPDATE richieste_extra q JOIN cantieri k ON k.id = q.cantiere_id SET q.cliente_fatt_id = COALESCE(k.cliente_fatt_id, k.cliente_id)");
    }

    // ---------------- v14: azienda che eroga il servizio (IGSA / IGSA FM) ----------------
    $pdo->exec("CREATE TABLE IF NOT EXISTS aziende (id INT AUTO_INCREMENT PRIMARY KEY, nome VARCHAR(100) NOT NULL, UNIQUE KEY uk_az (nome)) $T");
    if ((int)$pdo->query('SELECT COUNT(*) n FROM aziende')->fetch()['n'] === 0) $pdo->exec("INSERT INTO aziende (nome) VALUES ('IGSA'), ('IGSA FM')");
    if (!colonna_esiste('cantieri', 'azienda_id'))
        $pdo->exec("ALTER TABLE cantieri ADD azienda_id INT NULL, ADD CONSTRAINT fk_cant_az FOREIGN KEY (azienda_id) REFERENCES aziende(id) ON DELETE RESTRICT");
    if (!colonna_esiste('rate_fatturazione', 'azienda_id'))
        $pdo->exec("ALTER TABLE rate_fatturazione ADD azienda_id INT NULL, ADD CONSTRAINT fk_rata_az FOREIGN KEY (azienda_id) REFERENCES aziende(id) ON DELETE RESTRICT");
    if (!colonna_esiste('movimenti_analitici', 'azienda_id'))
        $pdo->exec("ALTER TABLE movimenti_analitici ADD azienda_id INT NULL, ADD CONSTRAINT fk_ma_az FOREIGN KEY (azienda_id) REFERENCES aziende(id) ON DELETE RESTRICT");

    // ---------------- v15: stato "Fatturabile" al posto della richiesta di fatturazione via email; ruolo Amministrazione ----------------
    $pdo->exec("ALTER TABLE rapportini MODIFY stato ENUM('in_corso','eseguito','fatturazione_richiesta','fatturabile','fatturato') NOT NULL DEFAULT 'in_corso'");
    $pdo->exec("UPDATE rapportini SET stato = 'fatturabile' WHERE stato = 'fatturazione_richiesta'");
    $pdo->exec("ALTER TABLE rapportini MODIFY stato ENUM('in_corso','eseguito','fatturabile','fatturato') NOT NULL DEFAULT 'in_corso'");
    $pdo->exec("ALTER TABLE utenti MODIFY ruolo VARCHAR(20) NOT NULL DEFAULT 'lettura'");

    // ---------------- v16: permessi per ruolo e funzione (N nessuno, L lettura, M modifica) ----------------
    $pdo->exec("CREATE TABLE IF NOT EXISTS permessi (ruolo VARCHAR(20) NOT NULL, funzione VARCHAR(40) NOT NULL, livello CHAR(1) NOT NULL, PRIMARY KEY (ruolo, funzione)) $T");

    // ---------------- v17: tabella dei ruoli (+ ruolo Personale) ----------------
    $pdo->exec("CREATE TABLE IF NOT EXISTS ruoli (codice VARCHAR(20) NOT NULL PRIMARY KEY, nome VARCHAR(60) NOT NULL, ordine SMALLINT NOT NULL DEFAULT 50) $T");
    $ins = $pdo->prepare('INSERT IGNORE INTO ruoli (codice, nome, ordine) VALUES (?, ?, ?)');
    $o = 0;
    foreach (RUOLI + ['personale' => 'Personale'] as $c => $n) $ins->execute([$c, $n, $o += 10]);

    // ---------------- v18: Ore paghe (conversione giustificativi, codice filiale, versione preparata) ----------------
    if (!colonna_esiste('giustificativi', 'codice_paghe')) {
        $pdo->exec("ALTER TABLE giustificativi ADD codice_paghe VARCHAR(4) NOT NULL DEFAULT ''");
        $pdo->exec("UPDATE giustificativi SET codice_paghe = 'M' WHERE codice = 'ML'");
        $pdo->exec("UPDATE giustificativi SET codice_paghe = 'L' WHERE codice = '104'");
        $pdo->exec("UPDATE giustificativi SET codice_paghe = 'N' WHERE codice = 'N'");
    }
    if (!colonna_esiste('aziende', 'codice_paghe')) $pdo->exec("ALTER TABLE aziende ADD codice_paghe VARCHAR(20) NOT NULL DEFAULT ''");
    $pdo->exec("CREATE TABLE IF NOT EXISTS paghe_mese (anno SMALLINT NOT NULL, mese TINYINT NOT NULL, azienda_id INT NOT NULL, dati MEDIUMTEXT NOT NULL,
      preparato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, preparato_da VARCHAR(60) NOT NULL DEFAULT '', PRIMARY KEY (anno, mese, azienda_id),
      CONSTRAINT fk_paghe_az FOREIGN KEY (azienda_id) REFERENCES aziende(id) ON DELETE CASCADE) $T");

    // ---------------- v19: codice project del dipendente (codice di costo per le paghe) ----------------
    if (!colonna_esiste('dipendenti', 'codice_project')) $pdo->exec("ALTER TABLE dipendenti ADD codice_project VARCHAR(20) NULL, ADD UNIQUE KEY uk_dip_proj (codice_project)");

    // ---------------- v20: data di chiusura del rapportino ----------------
    if (!colonna_esiste('rapportini', 'data_chiusura')) $pdo->exec("ALTER TABLE rapportini ADD data_chiusura DATE NULL, ADD KEY k_rap_chius (data_chiusura)");

    // ---------------- v21: tolta la funzione Costi orari dipendenti (i dati restano nella tabella costi_orari) ----------------
    $pdo->exec("DELETE FROM permessi WHERE funzione = 'costi'");

    // ---------------- v22: gestioni separate per azienda ----------------
    if (!colonna_esiste('clienti', 'azienda_id')) separa_per_azienda($pdo, $T);

    // ---------------- v23: canoni, budget ore e previsti dei dipendenti separati ma collegati ----------------
    if (!tabella_esiste('canoni')) separa_canoni_budget($pdo, $T);

    // ---------------- v24: programmi e accessi per utente; dati importati da Project ----------------
    if (!tabella_esiste('utenti_programmi')) {
        $pdo->exec("CREATE TABLE utenti_programmi (utente_id INT NOT NULL, programma VARCHAR(20) NOT NULL, livello ENUM('L','M') NOT NULL DEFAULT 'M', PRIMARY KEY (utente_id, programma),
          CONSTRAINT fk_up_ut FOREIGN KEY (utente_id) REFERENCES utenti(id) ON DELETE CASCADE) $T");
        $pdo->exec("INSERT IGNORE INTO utenti_programmi (utente_id, programma, livello) SELECT id, 'facility', 'M' FROM utenti WHERE ruolo <> 'admin'");   // chi c'era continua a usare Facility Management
    }
    // ---------------- v25: analitica di Project importata da Excel (al posto dei file .dbf) ----------------
    foreach (['prj_import', 'prj_tabelle', 'prj_canteste', 'prj_canrighe', 'prj_cdcedili', 'prj_canvds'] as $t) $pdo->exec("DROP TABLE IF EXISTS `$t`");
    $pdo->exec("CREATE TABLE IF NOT EXISTS prj_import_excel (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, file VARCHAR(200) NOT NULL DEFAULT '', stato ENUM('in_corso','completato','annullato') NOT NULL DEFAULT 'in_corso',
      dal DATE NULL, al DATE NULL, rami VARCHAR(200) NOT NULL DEFAULT '', righe INT NOT NULL DEFAULT 0, sostituite INT NOT NULL DEFAULT 0, ricavi DECIMAL(14,2) NOT NULL DEFAULT 0, costi DECIMAL(14,2) NOT NULL DEFAULT 0,
      creato DATETIME NOT NULL, creato_da VARCHAR(60) NOT NULL DEFAULT '', KEY k_pie_az (azienda_id)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS prj_analitica (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, import_id INT NOT NULL,
      data_reg DATE NULL, comp_ini DATE NULL, comp_fin DATE NULL, cdc VARCHAR(20) NOT NULL DEFAULT '', cdc_desc VARCHAR(200) NOT NULL DEFAULT '',
      cdc_l1 VARCHAR(200) NOT NULL DEFAULT '', cdc_l2 VARCHAR(200) NOT NULL DEFAULT '', cdc_l3 VARCHAR(200) NOT NULL DEFAULT '',
      vds_l1 VARCHAR(150) NOT NULL DEFAULT '', vds_l2 VARCHAR(150) NOT NULL DEFAULT '', vds VARCHAR(150) NOT NULL DEFAULT '', tipo VARCHAR(10) NOT NULL DEFAULT '',
      nr_doc VARCHAR(60) NOT NULL DEFAULT '', protocollo VARCHAR(40) NOT NULL DEFAULT '', cli_for VARCHAR(200) NOT NULL DEFAULT '', descrizione VARCHAR(250) NOT NULL DEFAULT '',
      risorsa VARCHAR(120) NOT NULL DEFAULT '', um VARCHAR(10) NOT NULL DEFAULT '', quantita DECIMAL(14,4) NULL, prezzo DECIMAL(14,4) NULL,
      ricavi DECIMAL(14,2) NOT NULL DEFAULT 0, costi DECIMAL(14,2) NOT NULL DEFAULT 0, altro TEXT NULL,
      KEY k_pa_cdc (azienda_id, cdc, comp_ini), KEY k_pa_vds (azienda_id, vds), KEY k_pa_imp (import_id)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS prj_vds_map (azienda_id INT NOT NULL, vds VARCHAR(150) NOT NULL, conto_id INT NULL, aggiornato DATETIME NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
      PRIMARY KEY (azienda_id, vds)) $T");
    // v26: mese e anno di competenza dell'importo (colonne "Mese" e "Anno" dell'export di Project)
    if (!colonna_esiste('prj_analitica', 'anno')) {
        $pdo->exec('ALTER TABLE prj_analitica ADD anno SMALLINT NULL, ADD mese TINYINT NULL, ADD KEY k_pa_mese (azienda_id, anno, mese)');
        $pdo->exec('UPDATE prj_analitica SET anno = YEAR(comp_ini), mese = MONTH(comp_ini) WHERE comp_ini IS NOT NULL');
    }
    // v27: cantieri "generali" (raccolgono i costi comuni dei centri di costo di livello superiore di Project)
    if ($v < 27) $pdo->exec("ALTER TABLE cantieri MODIFY tipologia ENUM('ordinario','extra','periodico','generale') NOT NULL DEFAULT 'ordinario'");
    // v29: preventivi (offerte tecnico-economiche) con revisioni, stati e allegati
    $pdo->exec("CREATE TABLE IF NOT EXISTS preventivi (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, anno SMALLINT NOT NULL, numero INT NOT NULL, revisione INT NOT NULL DEFAULT 1,
      data DATE NOT NULL, cliente_id INT NULL, destinatario TEXT NULL, attenzione VARCHAR(200) NOT NULL DEFAULT '', luogo VARCHAR(100) NOT NULL DEFAULT '', referente VARCHAR(150) NOT NULL DEFAULT '',
      oggetto TEXT NULL, sezioni MEDIUMTEXT NULL, importo DECIMAL(14,2) NULL, stato ENUM('richiesto','fatto','inviato','accettato','non_accettato','standby') NOT NULL DEFAULT 'richiesto',
      note TEXT NULL, creato DATETIME NOT NULL, creato_da VARCHAR(60) NOT NULL DEFAULT '', aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '', versione INT NOT NULL DEFAULT 1,
      UNIQUE KEY uk_prev (azienda_id, anno, numero, revisione), KEY k_prev_cli (cliente_id)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS preventivi_stati (id INT AUTO_INCREMENT PRIMARY KEY, preventivo_id INT NOT NULL, stato VARCHAR(20) NOT NULL, nota VARCHAR(500) NOT NULL DEFAULT '',
      quando DATETIME NOT NULL, utente VARCHAR(60) NOT NULL DEFAULT '', KEY k_ps (preventivo_id),
      CONSTRAINT fk_ps_prev FOREIGN KEY (preventivo_id) REFERENCES preventivi(id) ON DELETE CASCADE) $T");
    if (!colonna_esiste('allegati', 'ordine')) $pdo->exec('ALTER TABLE allegati ADD ordine INT NOT NULL DEFAULT 0');
    // v33: contratti (con modello a versioni, allegati scritti e file, stati) e collegamento ai preventivi accettati
    $pdo->exec("CREATE TABLE IF NOT EXISTS contratti (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, anno SMALLINT NOT NULL, numero INT NOT NULL, data DATE NOT NULL,
      cliente_id INT NOT NULL, oggetto VARCHAR(500) NOT NULL DEFAULT '', decorrenza DATE NULL, scadenza DATE NULL, preavviso_gg SMALLINT NOT NULL DEFAULT 60,
      valore_annuo DECIMAL(14,2) NULL, valore_totale DECIMAL(14,2) NULL,
      stato ENUM('bozza','inviato','firmato','scaduto','disdetto','annullato') NOT NULL DEFAULT 'bozza',
      luogo VARCHAR(100) NOT NULL DEFAULT '', appaltatore_nome VARCHAR(200) NOT NULL DEFAULT '', appaltatore TEXT NULL, committente TEXT NULL, firmatario VARCHAR(150) NOT NULL DEFAULT '',
      titolo VARCHAR(200) NOT NULL DEFAULT '', intestazione TEXT NULL, sezioni MEDIUMTEXT NULL, clausole TEXT NULL, allegati_doc MEDIUMTEXT NULL, modello_id INT NULL, note TEXT NULL,
      creato DATETIME NOT NULL, creato_da VARCHAR(60) NOT NULL DEFAULT '', aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '', versione INT NOT NULL DEFAULT 1,
      UNIQUE KEY uk_contr (anno, numero), KEY k_contr_az (azienda_id), KEY k_contr_cli (cliente_id),
      CONSTRAINT fk_contr_cli FOREIGN KEY (cliente_id) REFERENCES clienti(id) ON DELETE RESTRICT) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS contratti_stati (id INT AUTO_INCREMENT PRIMARY KEY, contratto_id INT NOT NULL, stato VARCHAR(20) NOT NULL, nota VARCHAR(500) NOT NULL DEFAULT '',
      quando DATETIME NOT NULL, utente VARCHAR(60) NOT NULL DEFAULT '', KEY k_cs (contratto_id),
      CONSTRAINT fk_cs_contr FOREIGN KEY (contratto_id) REFERENCES contratti(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS contratti_modelli (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, valido_dal DATE NOT NULL, nota VARCHAR(200) NOT NULL DEFAULT '',
      modello MEDIUMTEXT NOT NULL, creato DATETIME NOT NULL, creato_da VARCHAR(60) NOT NULL DEFAULT '', aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
      UNIQUE KEY uk_cm (azienda_id, valido_dal)) $T");
    if (!colonna_esiste('preventivi', 'contratto_id')) $pdo->exec('ALTER TABLE preventivi ADD contratto_id INT NULL, ADD valore_annuo DECIMAL(14,2) NULL, ADD valore_totale DECIMAL(14,2) NULL, ADD KEY k_prev_contr (contratto_id)');
    if (!colonna_esiste('allegati', 'gruppo')) $pdo->exec("ALTER TABLE allegati ADD gruppo VARCHAR(5) NOT NULL DEFAULT ''");
    // v36: aziende -> divisioni (Facility Management, Strade e autostrade); ruoli, permessi e accessi per azienda e divisione; flussi autorizzativi
    $pdo->exec("CREATE TABLE IF NOT EXISTS divisioni (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, codice VARCHAR(20) NOT NULL, nome VARCHAR(100) NOT NULL,
      ordine INT NOT NULL DEFAULT 0, attivo TINYINT(1) NOT NULL DEFAULT 1, UNIQUE KEY uk_div (azienda_id, codice),
      CONSTRAINT fk_div_az FOREIGN KEY (azienda_id) REFERENCES aziende(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS ruoli_div (id INT AUTO_INCREMENT PRIMARY KEY, divisione_id INT NOT NULL, codice VARCHAR(20) NOT NULL, nome VARCHAR(60) NOT NULL, ordine SMALLINT NOT NULL DEFAULT 50,
      UNIQUE KEY uk_rd (divisione_id, codice), CONSTRAINT fk_rd_div FOREIGN KEY (divisione_id) REFERENCES divisioni(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS permessi_div (divisione_id INT NOT NULL, ruolo VARCHAR(20) NOT NULL, funzione VARCHAR(40) NOT NULL, livello CHAR(1) NOT NULL,
      PRIMARY KEY (divisione_id, ruolo, funzione), CONSTRAINT fk_pd_div FOREIGN KEY (divisione_id) REFERENCES divisioni(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS utenti_accessi (utente_id INT NOT NULL, divisione_id INT NOT NULL, ruolo VARCHAR(20) NOT NULL, area_id INT NULL, sola_lettura TINYINT(1) NOT NULL DEFAULT 0,
      PRIMARY KEY (utente_id, divisione_id), KEY k_ux_div (divisione_id),
      CONSTRAINT fk_ux_ut FOREIGN KEY (utente_id) REFERENCES utenti(id) ON DELETE CASCADE, CONSTRAINT fk_ux_div FOREIGN KEY (divisione_id) REFERENCES divisioni(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS flussi (divisione_id INT NOT NULL, tipo VARCHAR(20) NOT NULL, passi MEDIUMTEXT NOT NULL, aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
      PRIMARY KEY (divisione_id, tipo), CONSTRAINT fk_fl_div FOREIGN KEY (divisione_id) REFERENCES divisioni(id) ON DELETE CASCADE) $T");
    if (!colonna_esiste('utenti_aziende', 'admin')) $pdo->exec('ALTER TABLE utenti_aziende ADD admin TINYINT(1) NOT NULL DEFAULT 0');
    if ((int)$pdo->query('SELECT COUNT(*) FROM divisioni')->fetchColumn() === 0) migra_divisioni($pdo);
    // v35: gestione documentale (categorie a due livelli, date e scadenze, collegamenti a più oggetti)
    $pdo->exec("CREATE TABLE IF NOT EXISTS doc_categorie (id INT AUTO_INCREMENT PRIMARY KEY, nome VARCHAR(80) NOT NULL, padre_id INT NULL, ordine INT NOT NULL DEFAULT 0, attivo TINYINT(1) NOT NULL DEFAULT 1,
      KEY k_dc_padre (padre_id), CONSTRAINT fk_dc_padre FOREIGN KEY (padre_id) REFERENCES doc_categorie(id) ON DELETE CASCADE) $T");
    if ((int)$pdo->query('SELECT COUNT(*) FROM doc_categorie')->fetchColumn() === 0) {
        $cat = ['Sicurezza' => ['DUVRI', 'POS', 'DVR', 'Formazione', 'Idoneità sanitaria', 'Schede di sicurezza', 'Nomine'],
            'Amministrativi' => ['DURC', 'Polizza assicurativa', 'Visura camerale', 'Fattura', 'Certificazioni'],
            'Commerciale' => ['Preventivo', 'Contratto', 'Capitolato', 'Offerta economica', 'Analisi costi'],
            'Operativi' => ['Rapportino', 'Richiesta extra', 'Segnalazione', 'Planimetria', 'Verbale', 'Foto'],
            'Corrispondenza' => ['Email / PEC', 'Lettera'], 'Altro' => []];
        $o = 0;
        foreach ($cat as $c => $subs) {
            $pdo->prepare('INSERT INTO doc_categorie (nome, ordine) VALUES (?, ?)')->execute([$c, ++$o]);
            $pid = (int)$pdo->lastInsertId();
            foreach ($subs as $i => $sc) $pdo->prepare('INSERT INTO doc_categorie (nome, padre_id, ordine) VALUES (?, ?, ?)')->execute([$sc, $pid, $i + 1]);
        }
    }
    if (!colonna_esiste('allegati', 'categoria_id'))
        $pdo->exec("ALTER TABLE allegati ADD categoria_id INT NULL, ADD descrizione VARCHAR(255) NOT NULL DEFAULT '', ADD data_doc DATE NULL, ADD scadenza DATE NULL, ADD azienda_id INT NULL, ADD KEY k_all_scad (scadenza), ADD KEY k_all_cat (categoria_id)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS documenti_link (id INT AUTO_INCREMENT PRIMARY KEY, allegato_id INT NOT NULL,
      oggetto ENUM('cliente','cantiere','destinazione','contratto','preventivo','richiesta','rapportino','segnalazione','dipendente') NOT NULL, ref_id INT NOT NULL,
      UNIQUE KEY uk_dl (allegato_id, oggetto, ref_id), KEY k_dl_ogg (oggetto, ref_id),
      CONSTRAINT fk_dl_all FOREIGN KEY (allegato_id) REFERENCES allegati(id) ON DELETE CASCADE) $T");
    // v34: un preventivo accettato si evade con un contratto oppure con una richiesta extra
    if (!colonna_esiste('preventivi', 'richiesta_id')) $pdo->exec('ALTER TABLE preventivi ADD richiesta_id INT NULL, ADD KEY k_prev_ric (richiesta_id)');
    // v32: segnalazioni (reclami, non conformità, guasti...) con stati, tipi, allegati e ore collegate tramite rapportino
    $pdo->exec("CREATE TABLE IF NOT EXISTS tipi_segnalazione (id INT AUTO_INCREMENT PRIMARY KEY, nome VARCHAR(80) NOT NULL, ordine INT NOT NULL DEFAULT 0, attivo TINYINT(1) NOT NULL DEFAULT 1, UNIQUE KEY uk_ts (nome)) $T");
    if ((int)$pdo->query('SELECT COUNT(*) FROM tipi_segnalazione')->fetchColumn() === 0)
        $pdo->exec("INSERT INTO tipi_segnalazione (nome, ordine) VALUES ('Reclamo cliente', 1), ('Non conformità del servizio', 2), ('Guasto / danno', 3), ('Sicurezza', 4), ('Richiesta di intervento', 5), ('Altro', 9)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS segnalazioni (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, anno SMALLINT NOT NULL, numero INT NOT NULL,
      data DATETIME NOT NULL, segnalato_da VARCHAR(150) NOT NULL DEFAULT '', canale VARCHAR(30) NOT NULL DEFAULT '',
      cliente_id INT NOT NULL, destinazione_id INT NULL, cantiere_id INT NULL, tipo_id INT NULL, priorita ENUM('bassa','media','alta','urgente') NOT NULL DEFAULT 'media',
      oggetto VARCHAR(200) NOT NULL, descrizione TEXT NULL, scadenza DATE NULL, responsabile_id INT NULL,
      stato ENUM('aperta','presa_in_carico','in_lavorazione','risolta','chiusa','annullata') NOT NULL DEFAULT 'aperta',
      a_carico_cliente TINYINT(1) NOT NULL DEFAULT 0, richiesta_id INT NULL, causa TEXT NULL, azione TEXT NULL, note TEXT NULL,
      risolta_il DATETIME NULL, chiusa_il DATETIME NULL,
      creato DATETIME NOT NULL, creato_da VARCHAR(60) NOT NULL DEFAULT '', aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '', versione INT NOT NULL DEFAULT 1,
      UNIQUE KEY uk_segn (azienda_id, anno, numero), KEY k_segn_stato (azienda_id, stato), KEY k_segn_cant (cantiere_id),
      CONSTRAINT fk_segn_cli FOREIGN KEY (cliente_id) REFERENCES clienti(id) ON DELETE RESTRICT,
      CONSTRAINT fk_segn_dest FOREIGN KEY (destinazione_id) REFERENCES destinazioni(id) ON DELETE SET NULL,
      CONSTRAINT fk_segn_cant FOREIGN KEY (cantiere_id) REFERENCES cantieri(id) ON DELETE SET NULL,
      CONSTRAINT fk_segn_tipo FOREIGN KEY (tipo_id) REFERENCES tipi_segnalazione(id) ON DELETE SET NULL,
      CONSTRAINT fk_segn_ric FOREIGN KEY (richiesta_id) REFERENCES richieste_extra(id) ON DELETE SET NULL) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS segnalazioni_stati (id INT AUTO_INCREMENT PRIMARY KEY, segnalazione_id INT NOT NULL, stato VARCHAR(20) NOT NULL, nota VARCHAR(500) NOT NULL DEFAULT '',
      quando DATETIME NOT NULL, utente VARCHAR(60) NOT NULL DEFAULT '', KEY k_ss (segnalazione_id),
      CONSTRAINT fk_ss_segn FOREIGN KEY (segnalazione_id) REFERENCES segnalazioni(id) ON DELETE CASCADE) $T");
    // un rapportino appartiene a una richiesta extra oppure a una segnalazione
    if (!colonna_esiste('rapportini', 'segnalazione_id')) {
        $pdo->exec('ALTER TABLE rapportini MODIFY richiesta_id INT NULL');
        $pdo->exec('ALTER TABLE rapportini ADD segnalazione_id INT NULL, ADD CONSTRAINT fk_rap_segn FOREIGN KEY (segnalazione_id) REFERENCES segnalazioni(id) ON DELETE RESTRICT');
    }
    // v30: versioni del modello del preventivo, ognuna valida da una data (decorrenza)
    $pdo->exec("CREATE TABLE IF NOT EXISTS preventivi_modelli (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, valido_dal DATE NOT NULL, nota VARCHAR(200) NOT NULL DEFAULT '',
      modello MEDIUMTEXT NOT NULL, creato DATETIME NOT NULL, creato_da VARCHAR(60) NOT NULL DEFAULT '', aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
      UNIQUE KEY uk_pm (azienda_id, valido_dal)) $T");
    if (!colonna_esiste('preventivi', 'modello_id')) $pdo->exec('ALTER TABLE preventivi ADD modello_id INT NULL');
    // v31: progressivo unico per tutte le aziende (i preventivi si possono spostare tra aziende): numero/revisione unici nell'anno, se i dati lo permettono
    $dup = (int)$pdo->query('SELECT COUNT(*) FROM (SELECT 1 FROM preventivi GROUP BY anno, numero, revisione HAVING COUNT(*) > 1) x')->fetchColumn();
    $ix = $pdo->query("SHOW INDEX FROM preventivi WHERE Key_name = 'uk_prev'")->fetchAll();
    if (!$dup && count($ix) === 4) $pdo->exec('ALTER TABLE preventivi DROP INDEX uk_prev, ADD UNIQUE KEY uk_prev (anno, numero, revisione), ADD KEY k_prev_az (azienda_id)');
    // il modello salvato prima delle versioni diventa la prima versione (valida da sempre)
    foreach ($pdo->query("SELECT chiave, valore FROM impostazioni WHERE chiave LIKE 'modello\\_preventivo\\_%'")->fetchAll() as $r) {
        $az = (int)substr($r['chiave'], strlen('modello_preventivo_'));
        if (!$az) continue;
        $c = $pdo->prepare('SELECT COUNT(*) FROM preventivi_modelli WHERE azienda_id = ?'); $c->execute([$az]);
        if ((int)$c->fetchColumn() === 0) $pdo->prepare("INSERT INTO preventivi_modelli (azienda_id, valido_dal, nota, modello, creato, creato_da, aggiornato, aggiornato_da) VALUES (?, '2000-01-01', 'Prima versione', ?, UTC_TIMESTAMP(), 'sistema', UTC_TIMESTAMP(), 'sistema')")->execute([$az, $r['valore']]);
    }
    if (!colonna_esiste('prj_import_excel', 'mesi')) $pdo->exec("ALTER TABLE prj_import_excel ADD mesi VARCHAR(500) NOT NULL DEFAULT ''");
    if (!colonna_esiste('cantieri', 'cdc_project')) $pdo->exec('ALTER TABLE cantieri ADD cdc_project VARCHAR(255) NULL, ADD KEY k_cant_cdc (cdc_project)');
    // v28: un cantiere può essere collegato a più centri di costo di Project (elenco separato da virgole)
    if ($v < 28) $pdo->exec('ALTER TABLE cantieri MODIFY cdc_project VARCHAR(255) NULL');
    $pdo->exec("CREATE TABLE IF NOT EXISTS costi_mensili (dipendente_id INT NOT NULL, anno SMALLINT NOT NULL, mese TINYINT NOT NULL, costo DECIMAL(12,2) NOT NULL,
      aggiornato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '', PRIMARY KEY (dipendente_id, anno, mese),
      CONSTRAINT fk_cm_dip FOREIGN KEY (dipendente_id) REFERENCES dipendenti(id) ON DELETE CASCADE) $T");
    if (is_dir(cartella_allegati() . '/project_tmp')) { foreach (glob(cartella_allegati() . '/project_tmp/*') ?: [] as $f) @unlink($f); @rmdir(cartella_allegati() . '/project_tmp'); }
    // v37: divisione Strade e autostrade: committenti (clienti dell'azienda con le divisioni in cui si usano), fornitori, contatti, accordi quadro / attuativi / ODL, cantieri stradali
    // (v37 aggiungeva clienti.divisioni: dalla v71 le divisioni del cliente sono nella tabella clienti_divisioni)
    $pdo->exec("CREATE TABLE IF NOT EXISTS fornitori (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, ragione_sociale VARCHAR(200) NOT NULL, partita_iva VARCHAR(20) NOT NULL DEFAULT '',
      codice_fiscale VARCHAR(20) NOT NULL DEFAULT '', indirizzo VARCHAR(200) NOT NULL DEFAULT '', cap VARCHAR(10) NOT NULL DEFAULT '', citta VARCHAR(100) NOT NULL DEFAULT '', provincia VARCHAR(4) NOT NULL DEFAULT '',
      email VARCHAR(160) NOT NULL DEFAULT '', pec VARCHAR(160) NOT NULL DEFAULT '', telefono VARCHAR(40) NOT NULL DEFAULT '', iban VARCHAR(34) NOT NULL DEFAULT '', categorie VARCHAR(255) NOT NULL DEFAULT '',
      note TEXT NULL, attivo TINYINT(1) NOT NULL DEFAULT 1, aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '', KEY k_forn_az (azienda_id),
      CONSTRAINT fk_forn_az FOREIGN KEY (azienda_id) REFERENCES aziende(id)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS contatti (id INT AUTO_INCREMENT PRIMARY KEY, tipo VARCHAR(12) NOT NULL, ref_id INT NOT NULL, nome VARCHAR(120) NOT NULL DEFAULT '', ruolo VARCHAR(80) NOT NULL DEFAULT '',
      email VARCHAR(160) NOT NULL DEFAULT '', telefono VARCHAR(40) NOT NULL DEFAULT '', scopi VARCHAR(120) NOT NULL DEFAULT '', note VARCHAR(255) NOT NULL DEFAULT '', ordine SMALLINT NOT NULL DEFAULT 0,
      KEY k_cont (tipo, ref_id)) $T");
    // str_contratti: sostituita in v50 dalle tre tabelle str_accordi_quadro, str_attuativi, str_odl
    if ($v < 50) $pdo->exec("CREATE TABLE IF NOT EXISTS str_contratti (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, committente_id INT NOT NULL, tipo VARCHAR(4) NOT NULL, padre_id INT NULL,
      codice VARCHAR(60) NOT NULL, codice_committente VARCHAR(80) NOT NULL DEFAULT '', descrizione VARCHAR(255) NOT NULL, cig VARCHAR(20) NOT NULL DEFAULT '', cup VARCHAR(20) NOT NULL DEFAULT '',
      importo DECIMAL(14,2) NULL, data_stipula DATE NULL, data_inizio DATE NULL, data_scadenza DATE NULL, stato VARCHAR(12) NOT NULL DEFAULT 'attivo', note TEXT NULL,
      aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '', KEY k_sc_az (azienda_id, committente_id), KEY k_sc_padre (padre_id),
      CONSTRAINT fk_sc_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_sc_cli FOREIGN KEY (committente_id) REFERENCES clienti(id),
      CONSTRAINT fk_sc_padre FOREIGN KEY (padre_id) REFERENCES str_contratti(id)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_cantieri (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, codice VARCHAR(40) NOT NULL, codice_project VARCHAR(40) NULL,
      codice_committente VARCHAR(80) NOT NULL DEFAULT '', descrizione VARCHAR(255) NOT NULL, descrizione_lunga TEXT NULL, latitudine DECIMAL(10,7) NULL, longitudine DECIMAL(10,7) NULL,
      committente_id INT NOT NULL, contratto_id INT NULL, area_id INT NULL, importo_stimato DECIMAL(14,2) NULL,
      prev_inizio DATE NULL, prev_fine DATE NULL, prog_inizio DATE NULL, prog_fine DATE NULL, eff_inizio DATE NULL, eff_fine DATE NULL,
      note TEXT NULL, attivo TINYINT(1) NOT NULL DEFAULT 1, aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
      UNIQUE KEY uk_scant_cod (azienda_id, codice), UNIQUE KEY uk_scant_prj (azienda_id, codice_project), KEY k_scant_contr (contratto_id),
      CONSTRAINT fk_scant_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_scant_cli FOREIGN KEY (committente_id) REFERENCES clienti(id),
      CONSTRAINT fk_scant_contr FOREIGN KEY (contratto_id) REFERENCES str_contratti(id), CONSTRAINT fk_scant_area FOREIGN KEY (area_id) REFERENCES aree(id) ON DELETE SET NULL) $T");
    // v38: acquisti: tipologie dei fornitori, articoli con codici fornitore / schede / DPI, richieste d'acquisto (RdA) con offerte, eventi, chat e notifiche
    if (!colonna_esiste('fornitori', 'tipi')) $pdo->exec("ALTER TABLE fornitori ADD tipi VARCHAR(255) NOT NULL DEFAULT ''");
    $pdo->exec("CREATE TABLE IF NOT EXISTS tipi_fornitore (id INT AUTO_INCREMENT PRIMARY KEY, nome VARCHAR(80) NOT NULL, ordine INT NOT NULL DEFAULT 0, attivo TINYINT(1) NOT NULL DEFAULT 1, UNIQUE KEY uk_tf (nome)) $T");
    if ((int)$pdo->query('SELECT COUNT(*) FROM tipi_fornitore')->fetchColumn() === 0) { $i = $pdo->prepare('INSERT INTO tipi_fornitore (nome, ordine) VALUES (?, ?)'); foreach (TIPI_FORNITORE_BASE as $k => $n) $i->execute([$n, ($k + 1) * 10]); }
    if (!colonna_esiste('articoli', 'dpi')) $pdo->exec('ALTER TABLE articoli ADD dpi TINYINT(1) NOT NULL DEFAULT 0');
    $pdo->exec("CREATE TABLE IF NOT EXISTS articoli_fornitori (id INT AUTO_INCREMENT PRIMARY KEY, articolo_id INT NOT NULL, fornitore_id INT NOT NULL, codice VARCHAR(60) NOT NULL DEFAULT '',
      descrizione VARCHAR(200) NOT NULL DEFAULT '', prezzo DECIMAL(12,4) NULL, preferito TINYINT(1) NOT NULL DEFAULT 0, note VARCHAR(255) NOT NULL DEFAULT '', UNIQUE KEY uk_af (articolo_id, fornitore_id),
      CONSTRAINT fk_af_art FOREIGN KEY (articolo_id) REFERENCES articoli(id) ON DELETE CASCADE, CONSTRAINT fk_af_forn FOREIGN KEY (fornitore_id) REFERENCES fornitori(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS rda (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, divisione_id INT NOT NULL, anno SMALLINT NOT NULL, numero INT NOT NULL,
      richiedente_id INT NOT NULL, cantiere_id INT NULL, oggetto VARCHAR(200) NOT NULL, descrizione TEXT NULL, data_esecuzione DATE NULL, fornitore_prop_id INT NULL, fornitore_prop VARCHAR(200) NOT NULL DEFAULT '',
      area_id INT NULL, stato VARCHAR(20) NOT NULL DEFAULT 'bozza', parziale TINYINT(1) NOT NULL DEFAULT 0, data_pronto DATE NULL, ritirato_il DATETIME NULL, note_magazzino TEXT NULL,
      passo_aut TINYINT NOT NULL DEFAULT 0, totale DECIMAL(14,2) NULL, creato DATETIME NOT NULL, aggiornato DATETIME NOT NULL,
      UNIQUE KEY uk_rda_num (azienda_id, anno, numero), KEY k_rda_div (divisione_id, stato), CONSTRAINT fk_rda_az FOREIGN KEY (azienda_id) REFERENCES aziende(id),
      CONSTRAINT fk_rda_div FOREIGN KEY (divisione_id) REFERENCES divisioni(id), CONSTRAINT fk_rda_ut FOREIGN KEY (richiedente_id) REFERENCES utenti(id),
      CONSTRAINT fk_rda_forn FOREIGN KEY (fornitore_prop_id) REFERENCES fornitori(id) ON DELETE SET NULL) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS rda_fornitori (rda_id INT NOT NULL, fornitore_id INT NOT NULL, consegna DATE NULL, note VARCHAR(255) NOT NULL DEFAULT '', ordine SMALLINT NOT NULL DEFAULT 0,
      PRIMARY KEY (rda_id, fornitore_id), CONSTRAINT fk_rdaf_rda FOREIGN KEY (rda_id) REFERENCES rda(id) ON DELETE CASCADE, CONSTRAINT fk_rdaf_forn FOREIGN KEY (fornitore_id) REFERENCES fornitori(id)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS rda_offerte (riga_id INT NOT NULL, fornitore_id INT NOT NULL, prezzo DECIMAL(12,4) NOT NULL, scelta TINYINT(1) NOT NULL DEFAULT 0,
      PRIMARY KEY (riga_id, fornitore_id), CONSTRAINT fk_rdao_forn FOREIGN KEY (fornitore_id) REFERENCES fornitori(id)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS rda_eventi (id INT AUTO_INCREMENT PRIMARY KEY, rda_id INT NOT NULL, ts DATETIME NOT NULL, utente_id INT NULL, utente VARCHAR(120) NOT NULL DEFAULT '',
      azione VARCHAR(30) NOT NULL, da_stato VARCHAR(20) NOT NULL DEFAULT '', a_stato VARCHAR(20) NOT NULL DEFAULT '', nota TEXT NULL, passo TINYINT NULL, KEY k_re (rda_id),
      CONSTRAINT fk_rdae_rda FOREIGN KEY (rda_id) REFERENCES rda(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS rda_messaggi (id INT AUTO_INCREMENT PRIMARY KEY, rda_id INT NOT NULL, ts DATETIME NOT NULL, utente_id INT NULL, utente VARCHAR(120) NOT NULL DEFAULT '', testo TEXT NOT NULL,
      KEY k_rm (rda_id), CONSTRAINT fk_rdam_rda FOREIGN KEY (rda_id) REFERENCES rda(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS notifiche (id INT AUTO_INCREMENT PRIMARY KEY, utente_id INT NOT NULL, ts DATETIME NOT NULL, azienda_id INT NULL, divisione_id INT NULL, rda_id INT NULL,
      testo VARCHAR(500) NOT NULL, letta TINYINT(1) NOT NULL DEFAULT 0, KEY k_nt (utente_id, letta, id), CONSTRAINT fk_notif_ut FOREIGN KEY (utente_id) REFERENCES utenti(id) ON DELETE CASCADE) $T");
    if ($v < 38) {
        // Facility: fornitori e articoli d'acquisto con lo stesso livello delle anagrafiche; ruoli Magazzino, Ufficio acquisti, Titolare e flusso acquisti proposto
        $pdo->exec("INSERT IGNORE INTO permessi_div (divisione_id, ruolo, funzione, livello) SELECT p.divisione_id, p.ruolo, 'acq_anagrafiche', p.livello FROM permessi_div p JOIN divisioni d ON d.id = p.divisione_id WHERE d.codice = 'facility' AND p.funzione = 'anagrafiche'");
        $insR = $pdo->prepare('INSERT IGNORE INTO ruoli_div (divisione_id, codice, nome, ordine) VALUES (?, ?, ?, ?)');
        $insF = $pdo->prepare("INSERT IGNORE INTO flussi (divisione_id, tipo, passi, aggiornato, aggiornato_da) VALUES (?, 'acquisti', ?, UTC_TIMESTAMP(), 'sistema')");
        foreach ($pdo->query("SELECT id FROM divisioni WHERE codice = 'facility'")->fetchAll() as $d) {
            foreach ([['magazzino', 'Magazzino', 60], ['acquisti', 'Ufficio acquisti', 70], ['titolare', 'Titolare', 80]] as [$c, $n, $o]) $insR->execute([$d['id'], $c, $n, $o]);
            $insF->execute([$d['id'], json_encode(flusso_acquisti_proposto('facility'), JSON_UNESCAPED_UNICODE)]);
        }
        $pdo->prepare("INSERT IGNORE INTO flussi (divisione_id, tipo, passi, aggiornato, aggiornato_da) SELECT id, 'acquisti', ?, UTC_TIMESTAMP(), 'sistema' FROM divisioni WHERE codice = 'strade'")->execute([json_encode(FLUSSO_ACQUISTI_BASE, JSON_UNESCAPED_UNICODE)]);
    }
    // v39: aree (gruppi di visibilità) di ogni azienda e divisione, gestite in Amministrazione
    if (!colonna_esiste('aree', 'divisione_id')) $pdo->exec('ALTER TABLE aree ADD divisione_id INT NULL, ADD attivo TINYINT(1) NOT NULL DEFAULT 1, ADD KEY k_aree_div (divisione_id)');
    if ($v < 39) migra_aree($pdo);
    // v40: un previsto (assunzione) può essere sommato ad altri budget ore oltre al suo (gruppi di budget sommati)
    // v41: canoni (con budget e assunzioni) sotto la testata di un contratto
    if (!colonna_esiste('canoni', 'contratto_id')) $pdo->exec('ALTER TABLE canoni ADD contratto_id INT NULL, ADD KEY k_can_contr (contratto_id)');
    if ($v < 41) migra_contratti_canoni($pdo);
    // v42: gestione documentale in ogni divisione (archivio e categorie della divisione)
    if (!colonna_esiste('allegati', 'divisione_id')) $pdo->exec('ALTER TABLE allegati ADD divisione_id INT NULL');
    if (!colonna_esiste('doc_categorie', 'divisione_id')) $pdo->exec('ALTER TABLE doc_categorie ADD divisione_id INT NULL, ADD KEY k_dc_div (divisione_id)');
    $pdo->exec("ALTER TABLE documenti_link MODIFY oggetto ENUM('cliente','cantiere','destinazione','contratto','preventivo','richiesta','rapportino','segnalazione','dipendente','str_cantiere','str_contratto','str_aq','str_att','str_odl','str_dipendente','fornitore','articolo','rda') NOT NULL");
    if ($v < 42) $pdo->exec("UPDATE allegati a JOIN divisioni d ON d.azienda_id = a.azienda_id AND d.codice = 'facility' SET a.divisione_id = d.id WHERE a.tipo = 'documento' AND a.divisione_id IS NULL");
    $pdo->exec("CREATE TABLE IF NOT EXISTS assunzioni_sommati (assunzione_id INT NOT NULL, budget_id INT NOT NULL, PRIMARY KEY (assunzione_id, budget_id), KEY k_asom_bud (budget_id),
      CONSTRAINT fk_asom_ass FOREIGN KEY (assunzione_id) REFERENCES assunzioni(id) ON DELETE CASCADE, CONSTRAINT fk_asom_bud FOREIGN KEY (budget_id) REFERENCES budget_ore(id) ON DELETE CASCADE) $T");

    // v43: cliente di fatturazione sul contratto; rate con calcolo della quota parte (mesi parziali) e contratto
    if (!colonna_esiste('contratti', 'cliente_fatt_id')) $pdo->exec('ALTER TABLE contratti ADD cliente_fatt_id INT NULL');
    if (!colonna_esiste('rate_fatturazione', 'calcolo')) $pdo->exec('ALTER TABLE rate_fatturazione ADD calcolo TEXT NULL, ADD contratto_id INT NULL');
    if ($v < 43) { migra_unisci_contratti($pdo, 'ALIMENTA', false); migra_unisci_contratti($pdo, 'SOGEGROS', true); }
    // v44: maggiorazione % sulle rate non piene (costi non frazionabili): parametro dell'azienda, riproposto e modificabile sul contratto
    if (!colonna_esiste('contratti', 'magg_parziale')) $pdo->exec('ALTER TABLE contratti ADD magg_parziale DECIMAL(5,2) NULL');
    if ($v < 44) $pdo->exec('UPDATE contratti SET magg_parziale = ' . MAGG_PARZIALE_BASE . ' WHERE magg_parziale IS NULL');
    // v45: budget ore "insieme" a un altro budget dello stesso cantiere: in rilevazione una sola riga col totale (espandibile)
    if (!colonna_esiste('budget_ore', 'insieme_a')) $pdo->exec('ALTER TABLE budget_ore ADD insieme_a INT NULL');
    // v46: dipendente aggiunto nel mese collegato a una riga di budget (budget separati)
    if (!colonna_esiste('righe_mese', 'budget_id')) $pdo->exec('ALTER TABLE righe_mese ADD budget_id INT NULL');
    // v47: storico delle modifiche alle anagrafiche
    storico_tabella_crea($pdo, $T);
    // v47: un'unica gestione per categorie e sottocategorie dei documenti; i tipi dei documenti dei clienti e degli allegati delle richieste extra diventano sottocategorie
    if (!colonna_esiste('doc_categorie', 'ambito')) $pdo->exec("ALTER TABLE doc_categorie ADD ambito VARCHAR(20) NOT NULL DEFAULT 'archivio', ADD in_fatturazione TINYINT(1) NOT NULL DEFAULT 0, ADD campi_contratto TINYINT(1) NOT NULL DEFAULT 0, ADD tipo_vecchio_id INT NULL");
    if ($v < 47) migra_tipi_allegato($pdo);
    // v48: richieste extra create dalle email (stato "da controllare", mittente, riconoscimento); impostazioni con valori lunghi
    $pdo->exec("ALTER TABLE impostazioni MODIFY valore TEXT NOT NULL");
    $pdo->exec("ALTER TABLE richieste_extra MODIFY stato ENUM('da_controllare','aperta','chiusa') NOT NULL DEFAULT 'aperta'");
    if (!colonna_esiste('richieste_extra', 'origine')) $pdo->exec("ALTER TABLE richieste_extra ADD origine VARCHAR(20) NOT NULL DEFAULT '', ADD email_mittente VARCHAR(200) NOT NULL DEFAULT '', ADD email_id VARCHAR(250) NULL, ADD riconoscimento TEXT NULL, ADD KEY k_req_email (email_id)");
    // v50: divisione Strade: niente più albero accordo quadro → attuativo → ODL; tre tabelle separate e tre campi sul cantiere, più il SAL (SAL1…SAL20)
    foreach (STR_TABELLE as $tp => $tab) $pdo->exec("CREATE TABLE IF NOT EXISTS $tab (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, committente_id INT NOT NULL,
      codice VARCHAR(60) NOT NULL, codice_committente VARCHAR(80) NOT NULL DEFAULT '', descrizione VARCHAR(255) NOT NULL, cig VARCHAR(20) NOT NULL DEFAULT '', cup VARCHAR(20) NOT NULL DEFAULT '',
      importo DECIMAL(14,2) NULL, data_stipula DATE NULL, data_inizio DATE NULL, data_scadenza DATE NULL, stato VARCHAR(12) NOT NULL DEFAULT 'attivo', note TEXT NULL,
      aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '', UNIQUE KEY uk_{$tp}_cod (azienda_id, committente_id, codice), KEY k_{$tp}_comm (committente_id),
      CONSTRAINT fk_{$tp}_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_{$tp}_cli FOREIGN KEY (committente_id) REFERENCES clienti(id)) $T");
    if (!colonna_esiste('str_cantieri', 'aq_id')) $pdo->exec("ALTER TABLE str_cantieri ADD aq_id INT NULL AFTER committente_id, ADD att_id INT NULL AFTER aq_id, ADD odl_id INT NULL AFTER att_id,
      ADD CONSTRAINT fk_scant_aq FOREIGN KEY (aq_id) REFERENCES str_accordi_quadro(id), ADD CONSTRAINT fk_scant_att FOREIGN KEY (att_id) REFERENCES str_attuativi(id), ADD CONSTRAINT fk_scant_odl FOREIGN KEY (odl_id) REFERENCES str_odl(id)");
    if ($v < 50 && tabella_esiste('str_contratti')) migra_str_contratti($pdo);
    // v51: tolto il campo SAL dal cantiere stradale
    if (colonna_esiste('str_cantieri', 'sal')) $pdo->exec('ALTER TABLE str_cantieri DROP COLUMN sal');
    // v52: l'attuativo richiama l'accordo quadro, l'ODL richiama l'attuativo; elenco prezzi (voci distinte dagli articoli di magazzino) e listini con ribasso, collegati ad AQ / attuativo / ODL
    if (!colonna_esiste('str_attuativi', 'aq_id')) $pdo->exec('ALTER TABLE str_attuativi ADD aq_id INT NULL AFTER committente_id, ADD CONSTRAINT fk_att_aq FOREIGN KEY (aq_id) REFERENCES str_accordi_quadro(id)');
    if (!colonna_esiste('str_odl', 'att_id')) $pdo->exec('ALTER TABLE str_odl ADD att_id INT NULL AFTER committente_id, ADD CONSTRAINT fk_odl_att FOREIGN KEY (att_id) REFERENCES str_attuativi(id)');
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_voci (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, codice VARCHAR(40) NOT NULL, descrizione TEXT NOT NULL, um VARCHAR(12) NOT NULL DEFAULT '',
      note TEXT NULL, attivo TINYINT(1) NOT NULL DEFAULT 1, aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '', UNIQUE KEY uk_voce (azienda_id, codice),
      CONSTRAINT fk_voce_az FOREIGN KEY (azienda_id) REFERENCES aziende(id)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_listini (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, codice VARCHAR(40) NOT NULL, nome VARCHAR(200) NOT NULL, committente_id INT NULL,
      ribasso DECIMAL(7,4) NOT NULL DEFAULT 0, note TEXT NULL, attivo TINYINT(1) NOT NULL DEFAULT 1, aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
      UNIQUE KEY uk_slist (azienda_id, codice), CONSTRAINT fk_slist_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_slist_cli FOREIGN KEY (committente_id) REFERENCES clienti(id)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_listino_righe (id INT AUTO_INCREMENT PRIMARY KEY, listino_id INT NOT NULL, voce_id INT NOT NULL, prezzo DECIMAL(14,4) NOT NULL,
      UNIQUE KEY uk_slr (listino_id, voce_id), CONSTRAINT fk_slr_l FOREIGN KEY (listino_id) REFERENCES str_listini(id) ON DELETE CASCADE, CONSTRAINT fk_slr_v FOREIGN KEY (voce_id) REFERENCES str_voci(id)) $T");
    // v53: documenti prestazione del cantiere (uno o più per giorno) con personale, mezzi, attrezzature, materiali e noleggi; anagrafiche di mezzi e attrezzature; meteo del giorno
    $pdo->exec("CREATE TABLE IF NOT EXISTS mezzi (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, codice VARCHAR(40) NOT NULL, descrizione VARCHAR(200) NOT NULL, targa VARCHAR(20) NOT NULL DEFAULT '',
      tipo VARCHAR(80) NOT NULL DEFAULT '', note TEXT NULL, attivo TINYINT(1) NOT NULL DEFAULT 1, aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
      UNIQUE KEY uk_mezzo (azienda_id, codice), CONSTRAINT fk_mezzo_az FOREIGN KEY (azienda_id) REFERENCES aziende(id)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS attrezzature (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, codice VARCHAR(40) NOT NULL, descrizione VARCHAR(200) NOT NULL, matricola VARCHAR(60) NOT NULL DEFAULT '',
      tipo VARCHAR(80) NOT NULL DEFAULT '', note TEXT NULL, attivo TINYINT(1) NOT NULL DEFAULT 1, aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
      UNIQUE KEY uk_attr (azienda_id, codice), CONSTRAINT fk_attr_az FOREIGN KEY (azienda_id) REFERENCES aziende(id)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_prestazioni (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, cantiere_id INT NOT NULL, anno SMALLINT NOT NULL, numero INT NOT NULL, data DATE NOT NULL,
      descrizione VARCHAR(255) NOT NULL DEFAULT '', note TEXT NULL, meteo_tmin DECIMAL(4,1) NULL, meteo_tmax DECIMAL(4,1) NULL, meteo_codice SMALLINT NULL, meteo_descr VARCHAR(120) NOT NULL DEFAULT '',
      meteo_pioggia DECIMAL(6,1) NULL, meteo_vento DECIMAL(5,1) NULL, meteo_link VARCHAR(600) NOT NULL DEFAULT '', meteo_dati MEDIUMTEXT NULL, meteo_il DATETIME NULL, meteo_errore VARCHAR(255) NOT NULL DEFAULT '',
      creato DATETIME NOT NULL, creato_da VARCHAR(60) NOT NULL DEFAULT '', aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '', versione INT NOT NULL DEFAULT 1,
      UNIQUE KEY uk_prest (azienda_id, anno, numero), KEY k_prest_cant (cantiere_id, data), KEY k_prest_data (azienda_id, data),
      CONSTRAINT fk_prest_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_prest_cant FOREIGN KEY (cantiere_id) REFERENCES str_cantieri(id)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_prest_righe (id INT AUTO_INCREMENT PRIMARY KEY, prestazione_id INT NOT NULL, tipo ENUM('personale','mezzo','attrezzatura','materiale','noleggio') NOT NULL,
      dipendente_id INT NULL, mezzo_id INT NULL, attrezzatura_id INT NULL, articolo_id INT NULL, fornitore_id INT NULL, origine VARCHAR(12) NOT NULL DEFAULT '',
      descrizione VARCHAR(255) NOT NULL DEFAULT '', quantita DECIMAL(12,3) NOT NULL DEFAULT 0, um VARCHAR(12) NOT NULL DEFAULT '', costo_unitario DECIMAL(14,4) NULL, documento VARCHAR(80) NOT NULL DEFAULT '',
      note VARCHAR(255) NOT NULL DEFAULT '', ordine SMALLINT NOT NULL DEFAULT 0, KEY k_pr_prest (prestazione_id), KEY k_pr_dip (dipendente_id), KEY k_pr_mezzo (mezzo_id),
      CONSTRAINT fk_pr_prest FOREIGN KEY (prestazione_id) REFERENCES str_prestazioni(id) ON DELETE CASCADE, CONSTRAINT fk_pr_dip FOREIGN KEY (dipendente_id) REFERENCES dipendenti(id),
      CONSTRAINT fk_pr_mezzo FOREIGN KEY (mezzo_id) REFERENCES mezzi(id), CONSTRAINT fk_pr_attr FOREIGN KEY (attrezzatura_id) REFERENCES attrezzature(id),
      CONSTRAINT fk_pr_art FOREIGN KEY (articolo_id) REFERENCES articoli(id), CONSTRAINT fk_pr_forn FOREIGN KEY (fornitore_id) REFERENCES fornitori(id)) $T");
    // v54: costi orari per mese (dipendenti, mezzi, attrezzature) e contabilità del cantiere sulle voci di elenco prezzi (per giorno)
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_costi_orari (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, genere ENUM('dipendente','mezzo','attrezzatura') NOT NULL, ref_id INT NOT NULL,
      anno SMALLINT NOT NULL, mese TINYINT NOT NULL, costo DECIMAL(10,4) NOT NULL, aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
      UNIQUE KEY uk_costo (azienda_id, genere, ref_id, anno, mese), CONSTRAINT fk_costo_az FOREIGN KEY (azienda_id) REFERENCES aziende(id)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_contabilita (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, cantiere_id INT NOT NULL, data DATE NOT NULL, voce_id INT NOT NULL,
      quantita DECIMAL(14,3) NOT NULL, prezzo DECIMAL(14,4) NOT NULL, ribasso DECIMAL(7,4) NOT NULL DEFAULT 0, listino_id INT NULL, note VARCHAR(255) NOT NULL DEFAULT '', ordine SMALLINT NOT NULL DEFAULT 0,
      origine VARCHAR(12) NOT NULL DEFAULT 'manuale', aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '', KEY k_cont_cant (cantiere_id, data),
      CONSTRAINT fk_cont_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_cont_cant FOREIGN KEY (cantiere_id) REFERENCES str_cantieri(id),
      CONSTRAINT fk_cont_voce FOREIGN KEY (voce_id) REFERENCES str_voci(id), CONSTRAINT fk_cont_list FOREIGN KEY (listino_id) REFERENCES str_listini(id) ON DELETE SET NULL) $T");
    // v55: personale della divisione Strade (anagrafica separata dalla Facility), tabelle, alloggi, CCNL con livelli, tipi di documento configurabili, documenti dei dipendenti,
    //      abilitazioni richieste da mezzi e attrezzature; BAW e convalidatore su accordi quadro e attuativi
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_tabelle (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, tipo VARCHAR(30) NOT NULL, valore VARCHAR(150) NOT NULL, codice VARCHAR(20) NOT NULL DEFAULT '',
      ordine INT NOT NULL DEFAULT 0, attivo TINYINT(1) NOT NULL DEFAULT 1, UNIQUE KEY uk_stab (azienda_id, tipo, valore), CONSTRAINT fk_stab_az FOREIGN KEY (azienda_id) REFERENCES aziende(id)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_alloggi (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, nome VARCHAR(100) NOT NULL, indirizzo VARCHAR(200) NOT NULL DEFAULT '', posti SMALLINT NULL,
      note TEXT NULL, attivo TINYINT(1) NOT NULL DEFAULT 1, aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '', UNIQUE KEY uk_allog (azienda_id, nome),
      CONSTRAINT fk_allog_az FOREIGN KEY (azienda_id) REFERENCES aziende(id)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_ccnl (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, nome VARCHAR(100) NOT NULL, variante VARCHAR(60) NOT NULL DEFAULT '', note TEXT NULL,
      attivo TINYINT(1) NOT NULL DEFAULT 1, aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '', UNIQUE KEY uk_ccnl (azienda_id, nome, variante),
      CONSTRAINT fk_ccnl_az FOREIGN KEY (azienda_id) REFERENCES aziende(id)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_ccnl_livelli (id INT AUTO_INCREMENT PRIMARY KEY, ccnl_id INT NOT NULL, livello VARCHAR(40) NOT NULL, qualifica VARCHAR(80) NOT NULL DEFAULT '',
      descrizione VARCHAR(200) NOT NULL DEFAULT '', ordine INT NOT NULL DEFAULT 0, UNIQUE KEY uk_ccl (ccnl_id, livello, qualifica), CONSTRAINT fk_ccl_ccnl FOREIGN KEY (ccnl_id) REFERENCES str_ccnl(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_dipendenti (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, codice_project VARCHAR(20) NULL, cognome VARCHAR(80) NOT NULL, nome VARCHAR(80) NOT NULL DEFAULT '',
      sesso CHAR(1) NOT NULL DEFAULT '', codice_fiscale VARCHAR(16) NOT NULL DEFAULT '', data_nascita DATE NULL, luogo_nascita_id INT NULL, cittadinanza_id INT NULL, email VARCHAR(160) NOT NULL DEFAULT '',
      telefono VARCHAR(40) NOT NULL DEFAULT '', mansione_id INT NULL, dettagli_mansione VARCHAR(255) NOT NULL DEFAULT '', alloggio_id INT NULL, area_id INT NULL,
      taglia_scarpe_id INT NULL, taglia_giubbotto_id INT NULL, taglia_maglia_id INT NULL, taglia_pantaloni_id INT NULL, stato ENUM('in_forza','cessato') NOT NULL DEFAULT 'in_forza',
      note TEXT NULL, aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '', versione INT NOT NULL DEFAULT 1,
      UNIQUE KEY uk_sdip_prj (azienda_id, codice_project), KEY k_sdip_cf (codice_fiscale), KEY k_sdip_nome (cognome, nome),
      CONSTRAINT fk_sdip_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_sdip_luogo FOREIGN KEY (luogo_nascita_id) REFERENCES str_tabelle(id),
      CONSTRAINT fk_sdip_citt FOREIGN KEY (cittadinanza_id) REFERENCES str_tabelle(id), CONSTRAINT fk_sdip_mans FOREIGN KEY (mansione_id) REFERENCES str_tabelle(id),
      CONSTRAINT fk_sdip_allog FOREIGN KEY (alloggio_id) REFERENCES str_alloggi(id), CONSTRAINT fk_sdip_area FOREIGN KEY (area_id) REFERENCES aree(id) ON DELETE SET NULL) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_dip_aree (dipendente_id INT NOT NULL, area_id INT NOT NULL, PRIMARY KEY (dipendente_id, area_id),
      CONSTRAINT fk_sda_dip FOREIGN KEY (dipendente_id) REFERENCES str_dipendenti(id) ON DELETE CASCADE, CONSTRAINT fk_sda_area FOREIGN KEY (area_id) REFERENCES aree(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_doc_tipi (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, codice VARCHAR(30) NOT NULL, nome VARCHAR(120) NOT NULL, gruppo VARCHAR(40) NOT NULL DEFAULT 'Formazione',
      speciale VARCHAR(20) NOT NULL DEFAULT '', campi VARCHAR(255) NOT NULL DEFAULT 'scadenza,prevista', validita_mesi SMALLINT NULL, sensibile TINYINT(1) NOT NULL DEFAULT 0, in_riepilogo TINYINT(1) NOT NULL DEFAULT 1,
      ordine INT NOT NULL DEFAULT 0, attivo TINYINT(1) NOT NULL DEFAULT 1, UNIQUE KEY uk_sdt (azienda_id, codice), CONSTRAINT fk_sdt_az FOREIGN KEY (azienda_id) REFERENCES aziende(id)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_dip_doc (id INT AUTO_INCREMENT PRIMARY KEY, dipendente_id INT NOT NULL, tipo_id INT NOT NULL, padre_id INT NULL, data DATE NULL, scadenza DATE NULL, prevista DATE NULL,
      stato VARCHAR(30) NOT NULL DEFAULT '', numero VARCHAR(60) NOT NULL DEFAULT '', ore DECIMAL(6,1) NULL, livello VARCHAR(40) NOT NULL DEFAULT '', rischio VARCHAR(20) NOT NULL DEFAULT '', tronco VARCHAR(20) NOT NULL DEFAULT '',
      aq_id INT NULL, att_id INT NULL, contratto_cliente VARCHAR(60) NOT NULL DEFAULT '', ccnl_livello_id INT NULL, tipo_contratto VARCHAR(30) NOT NULL DEFAULT '', categorie TEXT NULL,
      giudizio VARCHAR(60) NOT NULL DEFAULT '', limitazioni TEXT NULL, descrizione TEXT NULL, note TEXT NULL, origine VARCHAR(12) NOT NULL DEFAULT '',
      creato DATETIME NOT NULL, aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '', KEY k_sdd_dip (dipendente_id, tipo_id), KEY k_sdd_scad (scadenza),
      CONSTRAINT fk_sdd_dip FOREIGN KEY (dipendente_id) REFERENCES str_dipendenti(id) ON DELETE CASCADE, CONSTRAINT fk_sdd_tipo FOREIGN KEY (tipo_id) REFERENCES str_doc_tipi(id),
      CONSTRAINT fk_sdd_padre FOREIGN KEY (padre_id) REFERENCES str_dip_doc(id) ON DELETE CASCADE, CONSTRAINT fk_sdd_aq FOREIGN KEY (aq_id) REFERENCES str_accordi_quadro(id),
      CONSTRAINT fk_sdd_att FOREIGN KEY (att_id) REFERENCES str_attuativi(id), CONSTRAINT fk_sdd_ccl FOREIGN KEY (ccnl_livello_id) REFERENCES str_ccnl_livelli(id)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_risorsa_abilitazioni (id INT AUTO_INCREMENT PRIMARY KEY, genere ENUM('mezzo','attrezzatura') NOT NULL, ref_id INT NOT NULL, tipo_id INT NOT NULL,
      categoria VARCHAR(10) NOT NULL DEFAULT '', UNIQUE KEY uk_sra (genere, ref_id, tipo_id, categoria), CONSTRAINT fk_sra_tipo FOREIGN KEY (tipo_id) REFERENCES str_doc_tipi(id) ON DELETE CASCADE) $T");
    foreach (['str_accordi_quadro', 'str_attuativi'] as $tab) if (!colonna_esiste($tab, 'baw_cantiere'))
        $pdo->exec("ALTER TABLE $tab ADD convalidatore VARCHAR(100) NOT NULL DEFAULT '', ADD baw_cantiere VARCHAR(40) NOT NULL DEFAULT '', ADD baw_cantiere_scad DATE NULL, ADD baw_mezzi VARCHAR(40) NOT NULL DEFAULT '', ADD baw_mezzi_scad DATE NULL");
    if (!colonna_esiste('str_prest_righe', 'operatore_id')) $pdo->exec('ALTER TABLE str_prest_righe ADD operatore_id INT NULL AFTER attrezzatura_id, ADD avvisi VARCHAR(500) NOT NULL DEFAULT \'\'');
    if ($v < 55) migra_dipendenti_strade($pdo);
    // v56: ogni tipo di documento del personale è una sottocategoria della gestione documentale
    // v57: indirizzo di residenza del dipendente (campo che si può rendere sensibile)
    if (!colonna_esiste('str_dipendenti', 'indirizzo')) $pdo->exec("ALTER TABLE str_dipendenti ADD indirizzo VARCHAR(200) NOT NULL DEFAULT '' AFTER telefono, ADD cap VARCHAR(10) NOT NULL DEFAULT '' AFTER indirizzo, ADD comune VARCHAR(100) NOT NULL DEFAULT '' AFTER cap, ADD provincia VARCHAR(4) NOT NULL DEFAULT '' AFTER comune");
    if (!colonna_esiste('str_doc_tipi', 'categoria_id')) $pdo->exec('ALTER TABLE str_doc_tipi ADD categoria_id INT NULL, ADD CONSTRAINT fk_sdt_cat FOREIGN KEY (categoria_id) REFERENCES doc_categorie(id) ON DELETE SET NULL');
    foreach (STR_TABELLE as $tp => $tab) if (!colonna_esiste($tab, 'listino_id')) $pdo->exec("ALTER TABLE $tab ADD listino_id INT NULL, ADD CONSTRAINT fk_{$tp}_list FOREIGN KEY (listino_id) REFERENCES str_listini(id)");
    // v58: rinnovo dei documenti del personale: «nuovo» = alla scadenza si aggiunge un documento (es. visita medica),
    //      «aggiorna» = si aggiornano date e allegati dello stesso documento (es. formazione sicurezza), con lo storico delle date
    if (!colonna_esiste('str_doc_tipi', 'rinnovo')) { $pdo->exec("ALTER TABLE str_doc_tipi ADD rinnovo VARCHAR(10) NOT NULL DEFAULT 'nuovo' AFTER validita_mesi"); str_doctipi_rinnovo_base($pdo); }
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_dip_doc_rinnovi (id INT AUTO_INCREMENT PRIMARY KEY, doc_id INT NOT NULL, data DATE NULL, scadenza DATE NULL, prevista DATE NULL, numero VARCHAR(60) NOT NULL DEFAULT '', ore DECIMAL(6,1) NULL,
      livello VARCHAR(40) NOT NULL DEFAULT '', stato VARCHAR(30) NOT NULL DEFAULT '', registrato DATETIME NOT NULL, registrato_da VARCHAR(60) NOT NULL DEFAULT '', KEY k_sdr_doc (doc_id),
      CONSTRAINT fk_sdr_doc FOREIGN KEY (doc_id) REFERENCES str_dip_doc(id) ON DELETE CASCADE) $T");
    // v59: calendario degli eventi dell'ufficio personale (corsi, visite), avvisi ai dipendenti, pagamenti e RP
    ev_tabelle_crea($pdo, $T);
    // v60: listino dei fornitori sotto i costi dei corsi; selezione e assunzioni (richieste, candidati potenziali, proposte, assunzioni, modelli per CCNL, moduli)
    ev_costi_tabelle_crea($pdo, $T);
    hr_tabelle_crea($pdo, $T);
    // v61: magazzini e BT, timbrature geolocalizzate, schede di sicurezza, GPS dei mezzi, ore scelte dalla control room
    pr_tabelle_crea($pdo, $T);
    // v62: anagrafica completa di mezzi (gru collegate) e attrezzature con aree, programmazione delle squadre, anomalie dei mezzi
    sq_tabelle_crea($pdo, $T);
    // v66: motore dei documenti (tipi configurabili, testa/righe, evasione, causali di magazzino); magazzini con aree, centrale e magazzinieri; migrazione di BT e richieste al magazzino
    md_tabelle_crea($pdo, $T);
    foreach ($pdo->query("SELECT DISTINCT azienda_id FROM divisioni WHERE codice = 'strade'")->fetchAll(PDO::FETCH_COLUMN) as $azm) md_inizializza((int)$azm, 'aggiornamento');
    // v69: autostrade e progressive (cantiere, programma, prestazione), data e ora di inizio nel programma, schemi segnaletici dei clienti, registro delle prese in carico
    sg_tabelle_crea($pdo, $T);
    // v70: i committenti non hanno più i «livelli usati» (accordo quadro, attuativo, ODL sono campi indipendenti e facoltativi del cantiere)
    if (colonna_esiste('clienti', 'livelli_str')) $pdo->exec('ALTER TABLE clienti DROP COLUMN livelli_str');
    // v71: riorganizzazione fase 1A: clienti, fornitori e articoli abbinati alle divisioni (tabelle di collegamento); destinazioni sedi del cliente
    riorg_1a($pdo, $T);
    // v72: fase 1B: mezzi e attrezzature comuni all'azienda (prima str_mezzi, str_attrezzature) con l'abbinamento alle divisioni
    riorg_1b($pdo, $T);
    // v63: ruoli «Caposquadra» e «Operaio» nella divisione stradale (permessi di base in PERMESSI_DEFAULT_STRADE)
    foreach ($pdo->query("SELECT id FROM divisioni WHERE codice = 'strade'")->fetchAll(PDO::FETCH_COLUMN) as $ds)
        foreach ([['caposquadra', 'Caposquadra', 6], ['operaio', 'Operaio', 7]] as [$c, $n, $o]) $pdo->prepare('INSERT IGNORE INTO ruoli_div (divisione_id, codice, nome, ordine) VALUES (?, ?, ?, ?)')->execute([$ds, $c, $n, $o]);
    // v49: casella delle richieste da email unica (fuori dalle aziende) con posta in arrivo da smistare nell'azienda scelta
    posta_tabella_crea($pdo, $T);
    if ($v < 49 && !impostazione('posta_in', '')) {
        $mig = null;
        foreach ($pdo->query("SELECT valore FROM impostazioni WHERE chiave LIKE 'posta\\_in\\_%' ORDER BY chiave")->fetchAll(PDO::FETCH_COLUMN) as $j) {
            $c = json_decode((string)$j, true) ?: [];
            if (!$mig || (empty($mig['password']) && !empty($c['password'])) || (empty($mig['indirizzo']) && !empty($c['indirizzo']))) $mig = $c;
        }
        if ($mig) { unset($mig['ultimo'], $mig['esito'], $mig['importate']); posta_config_salva($mig); }
    }
    migra_dopo_72($pdo, $T, $v);

    $pdo->exec("INSERT INTO impostazioni (chiave, valore) VALUES ('schema', '" . SCHEMA_VERSIONE . "') ON DUPLICATE KEY UPDATE valore = VALUES(valore)");
}

/** v50: dall'albero str_contratti alle tre tabelle (stessi id), cantieri collegati ai tre livelli risalendo l'albero, documenti spostati; poi str_contratti viene eliminata. */
function migra_str_contratti(PDO $pdo): void
{
    $nodi = [];
    foreach ($pdo->query('SELECT * FROM str_contratti') as $r) $nodi[(int)$r['id']] = $r;
    $col = 'id, azienda_id, committente_id, codice, codice_committente, descrizione, cig, cup, importo, data_stipula, data_inizio, data_scadenza, stato, note, aggiornato, aggiornato_da';
    foreach (STR_TABELLE as $tp => $tab) {
        // codici doppi (prima erano unici solo sotto lo stesso livello superiore): si aggiunge l'id
        $pdo->exec("INSERT IGNORE INTO $tab ($col) SELECT x.id, x.azienda_id, x.committente_id, IF((SELECT COUNT(*) FROM str_contratti y WHERE y.tipo = x.tipo AND y.azienda_id = x.azienda_id AND y.committente_id = x.committente_id AND LOWER(y.codice) = LOWER(x.codice)) > 1, CONCAT(x.codice, ' #', x.id), x.codice),
            x.codice_committente, x.descrizione, x.cig, x.cup, x.importo, x.data_stipula, x.data_inizio, x.data_scadenza, x.stato, x.note, x.aggiornato, x.aggiornato_da FROM str_contratti x WHERE x.tipo = " . $pdo->quote($tp));
    }
    $up = $pdo->prepare('UPDATE str_cantieri SET aq_id = ?, att_id = ?, odl_id = ? WHERE id = ?');
    foreach ($pdo->query('SELECT id, contratto_id FROM v_cantieri_strade WHERE contratto_id IS NOT NULL')->fetchAll() as $k) {
        $L = ['aq' => null, 'att' => null, 'odl' => null]; $n = (int)$k['contratto_id']; $g = 0;
        while ($n && isset($nodi[$n]) && $g++ < 5) { if (array_key_exists($nodi[$n]['tipo'], $L) && !$L[$nodi[$n]['tipo']]) $L[$nodi[$n]['tipo']] = $n; $n = (int)$nodi[$n]['padre_id']; }
        $up->execute([$L['aq'], $L['att'], $L['odl'], $k['id']]);
    }
    foreach ($nodi as $id => $r) if (isset(STR_TABELLE[$r['tipo']])) {
        $pdo->prepare("UPDATE allegati SET tipo = ? WHERE tipo = 'str_nodo' AND ref_id = ?")->execute(['str_' . $r['tipo'], $id]);
        $pdo->prepare("UPDATE documenti_link SET oggetto = ? WHERE oggetto = 'str_contratto' AND ref_id = ?")->execute(['str_' . $r['tipo'], $id]);
    }
    try { $pdo->exec('ALTER TABLE str_cantieri DROP FOREIGN KEY fk_scant_contr'); } catch (Throwable $e) {}
    if (colonna_esiste('str_cantieri', 'contratto_id')) $pdo->exec('ALTER TABLE str_cantieri DROP COLUMN contratto_id');
    $pdo->exec('DROP TABLE str_contratti');
}

/** v55: le righe dei documenti prestazione e i costi orari passano dai dipendenti della Facility all'anagrafica del personale Strade (si copiano le persone già usate). */
function migra_dipendenti_strade(PDO $pdo): void
{
    $map = [];
    foreach ($pdo->query("SELECT DISTINCT d.* FROM dipendenti d WHERE d.id IN (SELECT dipendente_id FROM str_prest_righe WHERE dipendente_id IS NOT NULL) OR d.id IN (SELECT ref_id FROM str_costi_orari WHERE genere = 'dipendente')") as $d) {
        $p = explode(' ', trim($d['nominativo']), 2);
        $pdo->prepare("INSERT INTO str_dipendenti (azienda_id, codice_project, cognome, nome, codice_fiscale, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP(), 'aggiornamento')")
            ->execute([$d['azienda_id'], $d['codice_project'] ?: null, $p[0], $p[1] ?? '', (string)($d['codice_fiscale'] ?? '')]);
        $map[(int)$d['id']] = (int)$pdo->lastInsertId();
    }
    try { $pdo->exec('ALTER TABLE str_prest_righe DROP FOREIGN KEY fk_pr_dip'); } catch (Throwable $e) {}
    foreach ($map as $old => $new) {
        $pdo->prepare('UPDATE str_prest_righe SET dipendente_id = ? WHERE dipendente_id = ?')->execute([$new, $old]);
        $pdo->prepare("UPDATE str_costi_orari SET ref_id = ? WHERE genere = 'dipendente' AND ref_id = ?")->execute([$new, $old]);
    }
    $pdo->exec('ALTER TABLE str_prest_righe ADD CONSTRAINT fk_pr_dip FOREIGN KEY (dipendente_id) REFERENCES str_dipendenti(id), ADD CONSTRAINT fk_pr_oper FOREIGN KEY (operatore_id) REFERENCES str_dipendenti(id)');
}

/* ---------- dipendenti (anagrafica) ---------- */
function dipendente_id_da_nome(string $nome, string $utente): int
{
    $nome = preg_replace('/\s+/', ' ', trim($nome));
    if ($nome === '') errore('Indica il nome del dipendente.');
    $n = norm_nome($nome);
    $st = db()->prepare('SELECT id FROM dipendenti WHERE nominativo_norm = ? AND azienda_id = ? ORDER BY id LIMIT 1');   // anche se è già nel personale di un'altra divisione: si abbina alla Facility
    $st->execute([$n, AZ()]);
    $id = $st->fetch()['id'] ?? null;
    if ($id) { dip_div_scrivi((int)$id, 'facility', AZ()); return (int)$id; }
    return dip_scrivi(0, ['nominativo' => $nome], 'facility', AZ(), $utente);
}

function nome_dipendente(int $id): string
{
    $st = db()->prepare('SELECT nominativo FROM dipendenti WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch()['nominativo'] ?? '';
}

/* ---------- invio email (codice di accesso, richieste di fatturazione) ---------- */
/**
 * $a: uno o più indirizzi separati da virgola. $allegati: [['nome'=>..., 'path'=>..., 'mime'=>...], ...]
 */
function invia_email(string $a, string $oggetto, string $testo, array $allegati = [], string $rispondiA = ''): void
{
    if (empty($GLOBALS['EMAIL_REALE']) && uscita_trattieni('email', $a, $oggetto, $testo, $allegati)) return;   // v308: in prova resta nella posta di prova (parte solo il codice di accesso)
    $cfg = config()['email'] ?? [];
    $modo = $cfg['modo'] ?? 'php';
    $mitt = $cfg['mittente'] ?? ('noreply@' . ($_SERVER['HTTP_HOST'] ?? 'localhost'));
    $nomeMitt = $cfg['nome_mittente'] ?? 'IgsaFacility';
    if (stripos($nomeMitt, 'previsto') !== false) $nomeMitt = 'IgsaFacility';
    $dest = array_values(array_filter(array_map('trim', explode(',', $a))));
    if (!$dest) throw new RuntimeException('Nessun destinatario.');
    $enc = fn($t) => '=?UTF-8?B?' . base64_encode($t) . '?=';
    $sogg = $enc($oggetto);
    $from = $enc($nomeMitt) . ' <' . $mitt . '>';
    $testo = str_replace(["\r\n", "\r"], "\n", $testo);
    if ($modo === 'file') {
        $nomi = array_map(fn($x) => $x['nome'] . ' (' . filesize($x['path']) . ' byte)', $allegati);
        file_put_contents(__DIR__ . '/email_inviate.log', date('c') . " A: $a\nOggetto: $oggetto\n" . ($rispondiA ? "Rispondi a: $rispondiA\n" : '') . $testo . "\n"
            . ($nomi ? 'Allegati: ' . implode(', ', $nomi) . "\n" : '') . "-----\n", FILE_APPEND);
        return;
    }
    // corpo MIME
    $intest = "MIME-Version: 1.0";
    if ($allegati) {
        $conf = 'b_' . bin2hex(random_bytes(12));
        $intest .= "\r\nContent-Type: multipart/mixed; boundary=\"$conf\"";
        $corpo = "--$conf\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . rtrim(chunk_split(base64_encode($testo), 76, "\r\n")) . "\r\n";
        foreach ($allegati as $x) {
            $nome = str_replace(['"', "\r", "\n"], '', $x['nome']);
            $corpo .= "--$conf\r\nContent-Type: {$x['mime']}; name=\"" . $enc($nome) . "\"\r\nContent-Transfer-Encoding: base64\r\n"
                . "Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($nome) . "\r\n\r\n" . rtrim(chunk_split(base64_encode(file_get_contents($x['path'])), 76, "\r\n")) . "\r\n";
        }
        $corpo .= "--$conf--";
    } else {
        $intest .= "\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64";
        $corpo = rtrim(chunk_split(base64_encode($testo), 76, "\r\n"));
    }
    $replyTo = $rispondiA !== '' ? "\r\nReply-To: <$rispondiA>" : '';
    if ($modo === 'php') {
        if (!@mail(implode(', ', $dest), $sogg, $corpo, "From: $from$replyTo\r\n" . $intest)) throw new RuntimeException('la funzione mail() di PHP non è configurata su questo server (succede sempre con XAMPP): in config.php imposta \'email\' => [\'modo\' => \'smtp\', ...] con i dati della casella, oppure [\'modo\' => \'file\'] per le prove');
        return;
    }
    // SMTP con autenticazione
    $host = $cfg['host'] ?? '';
    $porta = (int)($cfg['porta'] ?? 465);
    $sic = $cfg['sicurezza'] ?? ($porta === 465 ? 'ssl' : 'tls');
    $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
    $fp = @stream_socket_client(($sic === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $porta, $en, $es, 15, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) throw new RuntimeException("Connessione SMTP non riuscita: $es");
    stream_set_timeout($fp, 30);
    $leggi = function () use ($fp) { $r = ''; while (($l = fgets($fp, 515)) !== false) { $r .= $l; if (strlen($l) < 4 || $l[3] === ' ') break; } return $r; };
    $cmd = function (string $c, array $ok) use ($fp, $leggi) {
        if ($c !== '') fwrite($fp, $c . "\r\n");
        $r = $leggi();
        if (!in_array((int)substr($r, 0, 3), $ok, true)) throw new RuntimeException('SMTP: ' . trim($r));
        return $r;
    };
    $nomeHost = gethostname() ?: 'localhost';
    $cmd('', [220]);
    $cmd("EHLO $nomeHost", [250]);
    if ($sic === 'tls') {
        $cmd('STARTTLS', [220]);
        if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new RuntimeException('SMTP: STARTTLS non riuscito');
        $cmd("EHLO $nomeHost", [250]);
    }
    if (!empty($cfg['utente'])) {
        $cmd('AUTH LOGIN', [334]);
        $cmd(base64_encode($cfg['utente']), [334]);
        $cmd(base64_encode($cfg['password'] ?? ''), [235]);
    }
    $cmd("MAIL FROM:<$mitt>", [250]);
    foreach ($dest as $d) $cmd("RCPT TO:<$d>", [250, 251]);
    $cmd('DATA', [354]);
    $msg = "From: $from\r\nTo: " . implode(', ', array_map(fn($d) => "<$d>", $dest)) . "$replyTo\r\nSubject: $sogg\r\nDate: " . date('r')
        . "\r\nMessage-ID: <" . bin2hex(random_bytes(12)) . "@" . substr(strrchr($mitt, '@') ?: '@localhost', 1) . ">\r\n" . $intest . "\r\n\r\n" . $corpo . "\r\n.";
    $cmd($msg, [250]);
    $cmd('QUIT', [221]);
    fclose($fp);
}

function impostazione(string $k, string $default = ''): string
{
    $st = db()->prepare('SELECT valore FROM impostazioni WHERE chiave = ?');
    $st->execute([$k]);
    $r = $st->fetch();
    return $r ? (string)$r['valore'] : $default;
}

function due_fattori_attivo(): bool
{
    return !empty(config()['due_fattori']);
}

function maschera_email(string $e): string
{
    [$u, $d] = array_pad(explode('@', $e, 2), 2, '');
    return mb_substr($u, 0, 1) . str_repeat('•', max(2, mb_strlen($u) - 1)) . '@' . $d;
}

/* ---------- allegati: cartella protetta ---------- */
function cartella_allegati(): string
{
    $dir = config()['cartella_allegati'] ?? (__DIR__ . '/../allegati');
    if (!is_dir($dir) && !@mkdir($dir, 0750, true)) throw new RuntimeException('Impossibile creare la cartella degli allegati: ' . $dir);
    $ht = $dir . '/.htaccess';
    if (!is_file($ht)) @file_put_contents($ht, "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n");
    if (!is_file($dir . '/index.html')) @file_put_contents($dir . '/index.html', '');
    return rtrim($dir, '/');
}

/**
 * v310: percorso di un allegato (nome come in allegati.file). In produzione è la cartella degli allegati.
 * Nell'ambiente di prova gli allegati non si copiano: un file che la prova non ha ancora viene copiato dalla cartella della produzione
 * ('allegati_produzione' nel config della prova) la prima volta che serve, e da lì in poi si usa la copia. La produzione si legge e basta:
 * ogni scrittura, sovrascrittura o cancellazione in prova tocca solo la cartella della prova.
 */
function allegato_file(string $rel): string
{
    $p = cartella_allegati() . '/' . $rel;
    $q = (string)(config()['allegati_produzione'] ?? '');
    if ($q === '' || (config()['ambiente'] ?? '') !== 'prova' || $rel === '' || str_contains($rel, '..') || is_file($p)) return $p;
    $s = rtrim($q, '/') . '/' . $rel;
    if (is_file($s)) { if (!is_dir(dirname($p))) @mkdir(dirname($p), 0750, true); @copy($s, "$p.tmp") && @rename("$p.tmp", $p); }
    return $p;
}

/** Ore numeriche di una cella (per i cantieri extra le ore sono quelle scritte a mano). */
const SQL_ORE_CELLA = "CASE WHEN cm.valore REGEXP '^[0-9]+([.][0-9]+)?$' THEN CAST(cm.valore AS DECIMAL(8,2)) ELSE 0 END";

/** Ore lavorate di una cella in SQL: numeri e codici di "ore lavorate" (es. N2 = 2 ore notturne). */
function sql_ore_cella(): string
{
    static $sql = null;
    if ($sql !== null) return $sql;
    $w = "WHEN cm.valore REGEXP '^[0-9]+([.][0-9]+)?$' THEN CAST(cm.valore AS DECIMAL(8,2)) ";
    foreach (codici_lavoro() as $c) {
        $n = strlen($c) + 1;
        $w .= "WHEN cm.valore LIKE '$c%' AND SUBSTRING(cm.valore, $n) REGEXP '^[0-9]+([.][0-9]+)?$' THEN CAST(SUBSTRING(cm.valore, $n) AS DECIMAL(8,2)) ";
    }
    return $sql = "CASE $w ELSE 0 END";
}

/** Codici dei giustificativi di tipo "ore lavorate" (es. N), dal più lungo. Solo lettere e numeri: sicuri da usare in SQL. */
function codici_lavoro(): array
{
    static $c = null;
    if ($c === null) {
        $c = array_values(array_filter(array_column(db()->query("SELECT codice FROM giustificativi WHERE tipo = 'lavoro'")->fetchAll(), 'codice'), fn($x) => preg_match('/^[A-Z0-9]{1,8}$/', $x)));
        usort($c, fn($a, $b) => strlen($b) - strlen($a));
    }
    return $c;
}

/** Ore lavorate di un valore di cella: "4" → 4, "N2" → 2 (codice di ore lavorate), giustificativi → 0. Restituisce [ore, codice|null]. */
function ore_valore_cella(?string $v): array
{
    $v = (string)$v;
    if (is_numeric($v)) return [(float)$v, null];
    foreach (codici_lavoro() as $c) if (str_starts_with($v, $c) && is_numeric(substr($v, strlen($c)))) return [(float)substr($v, strlen($c)), $c];
    return [0.0, null];
}

/** Nome della destinazione ricavato dal nome del cantiere: tutto ciò che precede il primo "_". */
function nome_destinazione_da_cantiere(string $nome): string
{
    $p = strpos($nome, '_');
    return trim(preg_replace('/\s+/', ' ', $p === false ? $nome : substr($nome, 0, $p)));
}

/**
 * Rate di canone di un cantiere. I periodi partono dal mese di inizio del cantiere e durano "mesi" mesi.
 * Anticipata: la rata si fattura nel primo mese del periodo; posticipata: nell'ultimo mese del periodo
 * (o nell'ultimo mese di attività se il cantiere finisce prima). L'importo è canone × mesi attivi del periodo.
 * Restituisce le rate con mese di fatturazione compreso tra $daYm e $aYm (interi AAAA*12+MM-1).
 */
function rate_cantiere(array $k, int $daYm, int $aYm, bool $quote = false): array
{
    $canone = (float)($k['canone_mensile'] ?? 0);
    $n = max(1, (int)($k['freq_mesi'] ?? 0));
    if ($canone <= 0 || empty($k['inizio']) || empty($k['freq_mesi'])) return [];
    $ini = (int)substr($k['inizio'], 0, 4) * 12 + (int)substr($k['inizio'], 5, 2) - 1;
    $fin = empty($k['fine']) ? PHP_INT_MAX : (int)substr($k['fine'], 0, 4) * 12 + (int)substr($k['fine'], 5, 2) - 1;
    $out = [];
    for ($p = $ini; $p <= $fin && $p <= $aYm + 12; $p += $n) {
        $ultimo = min($p + $n - 1, $fin);
        $mf = ($k['fatturazione'] ?? 'posticipata') === 'anticipata' ? $p : $ultimo;
        if ($mf < $daYm) continue;
        if ($mf > $aYm) break;
        $mesi = $ultimo - $p + 1;
        $imp = round($canone * $mesi, 2);
        $calc = [];
        // canone sempre mensile: il primo e l'ultimo mese del canone possono essere parziali (quota parte sulle ore di budget)
        if ($quote) foreach (array_unique([$p, $ultimo]) as $q) if ($q === $ini || $q === $fin) {
            $x = quota_canone_mese($k, intdiv($q, 12), $q % 12 + 1);
            if (!$x['pieno']) { $imp = round($imp - $canone + $x['importo'], 2); $calc[] = $x; }
        }
        $out[] = ['dal' => sprintf('%04d-%02d-01', intdiv($p, 12), $p % 12 + 1), 'al' => date('Y-m-t', strtotime(sprintf('%04d-%02d-01', intdiv($ultimo, 12), $ultimo % 12 + 1))),
            'dalEff' => max(sprintf('%04d-%02d-01', intdiv($p, 12), $p % 12 + 1), (string)$k['inizio']),
            'alEff' => empty($k['fine']) ? date('Y-m-t', strtotime(sprintf('%04d-%02d-01', intdiv($ultimo, 12), $ultimo % 12 + 1))) : min(date('Y-m-t', strtotime(sprintf('%04d-%02d-01', intdiv($ultimo, 12), $ultimo % 12 + 1))), (string)$k['fine']),
            'anno' => intdiv($mf, 12), 'mese' => $mf % 12 + 1, 'mesi' => $mesi, 'canone' => $canone, 'importo' => $imp, 'calcolo' => $calc];
    }
    return $out;
}

/* ---------- quota parte del canone nei mesi parziali ---------- */
function giorno_n(string $iso): int { return intdiv(gmmktime(0, 0, 0, (int)substr($iso, 5, 2), (int)substr($iso, 8, 2), (int)substr($iso, 0, 4)), 86400); }
function giorno_iso(int $n): string { return gmdate('Y-m-d', $n * 86400); }
function giorno_sett(int $n): int { return ((int)gmdate('N', $n * 86400)) - 1; }   // 0 = lunedì
/** Giorno teorico 1-28 del budget (settimana del mese, ciclica su 4): stessa regola della rilevazione. */
function giorno_teorico(int $n): int
{
    $iso = giorno_iso($n); $d = (int)substr($iso, 8, 2);
    $off = giorno_sett(giorno_n(substr($iso, 0, 8) . '01'));
    return (intdiv($d - 1 + $off, 7) % 4) * 7 + giorno_sett($n) + 1;
}
function festivi_nazionali(int $y): array
{
    static $c = [];
    if (isset($c[$y])) return $c[$y];
    $a = $y % 19; $b = intdiv($y, 100); $cc = $y % 100; $d = intdiv($b, 4); $e = $b % 4; $f = intdiv($b + 8, 25); $g = intdiv($b - $f + 1, 3);
    $h = (19 * $a + $b - $d - $g + 15) % 30; $i = intdiv($cc, 4); $k = $cc % 4; $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7; $m = intdiv($a + 11 * $h + 22 * $l, 451);
    $x = $h + $l - 7 * $m + 114;
    $pasqua = giorno_n(sprintf('%04d-%02d-%02d', $y, intdiv($x, 31), $x % 31 + 1));
    $L = [$pasqua, $pasqua + 1];
    foreach (['01-01', '01-06', '04-25', '05-01', '06-02', '08-15', '11-01', '12-08', '12-25', '12-26'] as $md) $L[] = giorno_n("$y-$md");
    if ($y >= 2026) $L[] = giorno_n("$y-10-04");
    return $c[$y] = array_flip($L);
}
/** Funzione "è festivo?" per un cantiere: nazionali + festivi in Impostazioni (generali o con la chiave contenuta nel nome del cantiere). */
function festivo_cantiere(string $nome): callable
{
    static $T = null;
    if ($T === null) { $T = []; try { $T = db()->query("SELECT DATE_FORMAT(data,'%Y-%m-%d') AS d, chiave_cantiere AS c FROM festivi")->fetchAll(); } catch (Throwable $e) {} }
    $up = mb_strtoupper($nome); $extra = [];
    foreach ($T as $f) { $kc = mb_strtoupper(trim((string)$f['c'])); if ($kc === '' || str_contains($up, $kc)) $extra[giorno_n($f['d'])] = 1; }
    return fn(int $n) => isset(festivi_nazionali((int)gmdate('Y', $n * 86400))[$n]) || isset($extra[$n]);
}
/** Ore teoriche di un budget (mese teorico di 28 giorni) giorno per giorno nel mese, con la regola festivi del cantiere (come calcRiga in rilevazione). */
function ore_budget_mese(array $ore, int $y, int $m, string $regola, callable $fest): array
{
    $s = mb_strtolower($regola);
    $rc = str_contains($s, 'preced') ? 3 : (str_contains($s, 'succes') ? 4 : (str_starts_with($s, 'no') ? 2 : 1));
    $first = giorno_n(sprintf('%04d-%02d-01', $y, $m)); $nd = (int)gmdate('t', $first * 86400); $M = 12;
    $res = array_fill(0, $nd + 2 * $M, 0.0);
    $lav = fn($t) => giorno_sett($t) !== 6 && !$fest($t);
    for ($k = -$M; $k < $nd + $M; $k++) {
        $d = $first + $k;
        $h = (float)($ore[giorno_teorico($d) - 1] ?? 0);
        if (!$h) continue;
        $t = $d;
        if ($rc !== 1 && $fest($d)) {
            if ($rc === 2) continue;
            if ($rc === 3) { $t = $d - 1; while (!$lav($t)) $t--; } else { $t = $d + 1; while (!$lav($t)) $t++; }
        }
        $i = $t - $first + $M;
        if ($i >= 0 && $i < count($res)) $res[$i] += $h;
    }
    return array_slice($res, $M, $nd);
}
/** % di maggiorazione delle rate non piene impostata per l'azienda (Impostazioni → Tabelle e parametri). */
function magg_parziale_azienda(?int $az = null): float
{
    $v = impostazione('magg_parziale_' . ($az ?? AZ()), '');
    return $v === '' ? (float)MAGG_PARZIALE_BASE : (float)$v;
}
function fmt_it(float $v, int $dec = 2): string { return number_format($v, $dec, ',', '.'); }
function fmt_ore(float $v): string { $s = rtrim(rtrim(number_format($v, 2, ',', '.'), '0'), ','); return $s === '' ? '0' : $s; }
/**
 * Quota del canone (sempre mensile) per un mese: se il canone copre solo parte del mese,
 * quota = canone ÷ ore di budget previste nel mese intero × ore di budget previste nei giorni del canone.
 * Senza budget ore (o con budget a zero) la quota si calcola sui giorni di calendario.
 */
function quota_canone_mese(array $k, int $y, int $m): array
{
    static $budget = [];
    $canone = (float)$k['canone_mensile'];
    $primo = sprintf('%04d-%02d-01', $y, $m); $ultimo = date('Y-m-t', strtotime($primo));
    $dal = max($primo, (string)($k['inizio'] ?: $primo)); $al = min($ultimo, (string)($k['fine'] ?: $ultimo));
    $base = ['anno' => $y, 'mese' => $m, 'dal' => $dal, 'al' => $al, 'canone' => $canone];
    if ($dal === $primo && $al === $ultimo) return $base + ['pieno' => true, 'importo' => $canone];
    if ($dal > $al) return $base + ['pieno' => false, 'metodo' => 'giorni', 'giorniMese' => (int)substr($ultimo, 8, 2), 'giorni' => 0, 'importo' => 0.0, 'testo' => 'nessun giorno di canone nel mese'];
    $cid = (int)$k['canone_id'];
    if (!isset($budget[$cid])) { $st = db()->prepare('SELECT ore, inizio, fine FROM budget_ore WHERE canone_id = ?'); $st->execute([$cid]); $budget[$cid] = $st->fetchAll(); }
    $fest = festivo_cantiere((string)($k['nome'] ?? ''));
    $gg = array_fill(0, (int)substr($ultimo, 8, 2), 0.0);
    foreach ($budget[$cid] as $b) {
        if (($b['inizio'] && $b['inizio'] > $ultimo) || ($b['fine'] && $b['fine'] < $primo)) continue;   // budget non in vigore nel mese
        $o = json_decode((string)$b['ore'], true);
        if (!is_array($o)) continue;
        foreach (ore_budget_mese($o, $y, $m, (string)($k['gestione_festivi'] ?? ''), $fest) as $i => $h) $gg[$i] += $h;
    }
    $i0 = (int)substr($dal, 8, 2) - 1; $i1 = (int)substr($al, 8, 2) - 1;
    $oreMese = round(array_sum($gg), 2); $orePer = round(array_sum(array_slice($gg, $i0, $i1 - $i0 + 1)), 2);
    $per = date('d/m', strtotime($dal)) . '–' . date('d/m', strtotime($al));
    // maggiorazione per i costi non frazionabili (% del contratto, altrimenti dell'azienda); la rata non supera mai il canone mensile
    $pc = isset($k['magg_parziale']) && $k['magg_parziale'] !== null ? (float)$k['magg_parziale'] : magg_parziale_azienda(isset($k['azienda_id']) ? (int)$k['azienda_id'] : null);
    $magg = function (float $q) use ($pc, $canone): array {
        $tot = min($canone, round($q * (1 + $pc / 100), 2));
        $txt = $pc > 0 ? sprintf(' + %s%% costi non frazionabili = %s €%s', fmt_ore($pc), fmt_it($tot), $tot >= $canone ? ' (non oltre il canone mensile)' : '') : '';
        return [$tot, $txt];
    };
    if ($oreMese > 0) {
        $q = round($canone / $oreMese * $orePer, 2); [$imp, $t] = $magg($q);
        return $base + ['pieno' => false, 'metodo' => 'ore', 'oreMese' => $oreMese, 'orePeriodo' => $orePer, 'quota' => $q, 'magg' => $pc, 'importo' => $imp,
            'testo' => sprintf('%02d/%04d, canone dal %s: %s € ÷ %s h (budget del mese) × %s h (budget %s) = %s €', $m, $y, $per, fmt_it($canone), fmt_ore($oreMese), fmt_ore($orePer), $per, fmt_it($q)) . $t];
    }
    $nd = count($gg); $g = $i1 - $i0 + 1;
    $q = round($canone / $nd * $g, 2); [$imp, $t] = $magg($q);
    return $base + ['pieno' => false, 'metodo' => 'giorni', 'giorniMese' => $nd, 'giorni' => $g, 'quota' => $q, 'magg' => $pc, 'importo' => $imp,
        'testo' => sprintf('%02d/%04d, canone dal %s: %s € ÷ %d giorni × %d giorni = %s €', $m, $y, $per, fmt_it($canone), $nd, $g, fmt_it($q)) . $t . ' (nessun budget ore: calcolo sui giorni di calendario)'];
}

/**
 * Migrazione v43: unisce i contratti creati automaticamente (uno per cantiere) dello stesso cliente
 * in un unico contratto per cliente di fatturazione. $soloFatt: unisce solo i cantieri con un cliente di fatturazione diverso dal cliente.
 */
function migra_unisci_contratti(PDO $pdo, string $nomeCliente, bool $soloFatt): void
{
    $Q = $pdo->prepare("SELECT ct.id, ct.azienda_id, ct.cliente_id, ct.anno, ct.numero, ct.decorrenza, ct.scadenza, cl.ragione_sociale,
        (SELECT MIN(COALESCE(k.cliente_fatt_id, k.cliente_id)) FROM canoni cn JOIN cantieri k ON k.id = cn.cantiere_id WHERE cn.contratto_id = ct.id) AS fatt,
        (SELECT GROUP_CONCAT(DISTINCT k.nome ORDER BY k.nome SEPARATOR ', ') FROM canoni cn JOIN cantieri k ON k.id = cn.cantiere_id WHERE cn.contratto_id = ct.id) AS cantieri
        FROM contratti ct JOIN clienti cl ON cl.id = ct.cliente_id WHERE ct.creato_da = 'sistema' AND UPPER(cl.ragione_sociale) LIKE ? ORDER BY ct.anno, ct.numero");
    $Q->execute(['%' . $nomeCliente . '%']);
    $G = [];
    foreach ($Q->fetchAll() as $c) {
        if (!$c['fatt']) continue;
        if ($soloFatt && (int)$c['fatt'] === (int)$c['cliente_id']) continue;
        $G[$c['azienda_id'] . '|' . $c['cliente_id'] . '|' . $c['fatt']][] = $c;
    }
    foreach ($G as $L) {
        $t = $L[0]; $ids = array_map(fn($c) => (int)$c['id'], $L);
        $fatt = (int)$t['fatt'] !== (int)$t['cliente_id'] ? (int)$t['fatt'] : null;
        if (count($L) > 1) contratti_unisci_dati($pdo, (int)$t['id'], array_slice($ids, 1), 'sistema');
        $nf = $pdo->prepare('SELECT ragione_sociale FROM clienti WHERE id = ?'); $nf->execute([(int)$t['fatt']]); $nfatt = (string)$nf->fetchColumn();
        $cant = $pdo->prepare('SELECT GROUP_CONCAT(DISTINCT k.nome ORDER BY k.nome SEPARATOR \', \') FROM canoni cn JOIN cantieri k ON k.id = cn.cantiere_id WHERE cn.contratto_id = ?'); $cant->execute([$t['id']]);
        $ogg = mb_substr('Servizi presso ' . $cant->fetchColumn() . ($fatt ? " (fatturazione $nfatt)" : ''), 0, 500);
        $pdo->prepare('UPDATE contratti SET cliente_fatt_id = ?, oggetto = ? WHERE id = ?')->execute([$fatt, $ogg, $t['id']]);
    }
}
/** Sposta nel contratto $dest canoni, preventivi, file e documenti dei contratti $da, poi li elimina. Decorrenza/scadenza: la più ampia. */
function contratti_unisci_dati(PDO $pdo, int $dest, array $da, string $chi): void
{
    if (!$da) return;
    $in = implode(',', array_map('intval', $da));
    $testa = colonna_esiste('contratti', 'testa_id'); $C = $testa ? 'v_contratti' : 'contratti';   // dalla v81 la testata è nel motore documenti
    $prot = $pdo->query("SELECT GROUP_CONCAT(CONCAT(numero, '/', anno) ORDER BY anno, numero SEPARATOR ', ') FROM $C WHERE id IN ($in)")->fetchColumn();
    $r = $pdo->query("SELECT MIN(decorrenza) dec_, MAX(scadenza) sca, SUM(scadenza IS NULL) aperti, MAX(cliente_fatt_id) cf FROM $C WHERE id IN ($in, $dest)")->fetch();
    $pdo->exec("UPDATE canoni SET contratto_id = $dest WHERE contratto_id IN ($in)");
    $pdo->exec("UPDATE preventivi SET contratto_id = $dest WHERE contratto_id IN ($in)");
    $pdo->exec("UPDATE rate_fatturazione SET contratto_id = $dest WHERE contratto_id IN ($in)");
    $pdo->exec("UPDATE allegati SET tipo = 'contr_corredo' WHERE tipo = 'contr_pdf' AND ref_id IN ($in)");   // il PDF firmato di un contratto unito resta tra i documenti a corredo
    $pdo->exec("UPDATE allegati SET ref_id = $dest WHERE tipo IN ('contr_stampa', 'contr_corredo', 'contr_pdf') AND ref_id IN ($in)");
    $lk = tabella_esiste('allegati_link') ? 'allegati_link' : 'documenti_link';   // nome dalla v78
    $pdo->exec("UPDATE IGNORE $lk SET ref_id = $dest WHERE oggetto = 'contratto' AND ref_id IN ($in)");
    $pdo->exec("DELETE FROM $lk WHERE oggetto = 'contratto' AND ref_id IN ($in)");
    if ($testa) {
        $pdo->prepare('UPDATE contratti SET decorrenza = ?, scadenza = ?, cliente_fatt_id = COALESCE(cliente_fatt_id, ?), versione = versione + 1 WHERE id = ?')->execute([$r['dec_'], (int)$r['aperti'] ? null : $r['sca'], $r['cf'], $dest]);
        $pdo->prepare('UPDATE md_teste SET aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = (SELECT testa_id FROM contratti WHERE id = ?)')->execute([$chi, $dest]);
    } else $pdo->prepare('UPDATE contratti SET decorrenza = ?, scadenza = ?, cliente_fatt_id = COALESCE(cliente_fatt_id, ?), aggiornato = UTC_TIMESTAMP(), aggiornato_da = ?, versione = versione + 1 WHERE id = ?')
        ->execute([$r['dec_'], (int)$r['aperti'] ? null : $r['sca'], $r['cf'], $chi, $dest]);
    $pdo->prepare("INSERT INTO contratti_stati (contratto_id, stato, nota, quando, utente) SELECT id, stato, ?, UTC_TIMESTAMP(), ? FROM $C WHERE id = ?")
        ->execute([mb_substr("Uniti in questo contratto i contratti $prot", 0, 500), $chi, $dest]);
    $pdo->exec($testa ? "DELETE FROM md_teste WHERE id IN (SELECT testa_id FROM contratti WHERE id IN ($in))" : "DELETE FROM contratti WHERE id IN ($in)");
}


/**
 * Migrazione v22: divide i dati esistenti tra le aziende.
 * Ogni cantiere resta nell'azienda indicata sulla sua scheda (senza azienda: la prima); richieste, rapportini, rate e analitica seguono il cantiere.
 * Clienti, destinazioni e dipendenti usati da più aziende vengono copiati in ciascuna; articoli e piano dei conti vengono copiati in tutte.
 * Prima di modificare viene salvata una copia completa dei dati in allegati/backup_azzeramenti.
 */
function separa_per_azienda(PDO $pdo, string $T): void
{
    // copia di sicurezza
    $dir = cartella_allegati() . '/backup_azzeramenti';
    if (!is_dir($dir)) @mkdir($dir, 0750, true);
    $copia = [];
    foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) $copia[$t] = $pdo->query("SELECT * FROM `$t`")->fetchAll();
    if (@file_put_contents("$dir/prima_divisione_aziende_" . gmdate('Ymd_His') . '.json', json_encode($copia, JSON_UNESCAPED_UNICODE)) === false)
        throw new RuntimeException('Impossibile salvare la copia di sicurezza prima di dividere i dati per azienda: aggiornamento annullato.');

    if ((int)$pdo->query('SELECT COUNT(*) n FROM aziende')->fetch()['n'] === 0) $pdo->exec("INSERT INTO aziende (nome) VALUES ('IGSA')");
    $AZ = array_map('intval', $pdo->query('SELECT id FROM aziende ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
    $A1 = $AZ[0];

    // colonne e chiavi
    foreach (['clienti', 'destinazioni', 'dipendenti', 'articoli', 'piano_conti', 'listini', 'richieste_extra', 'assenze_giornata'] as $t)
        if (!colonna_esiste($t, 'azienda_id')) $pdo->exec("ALTER TABLE $t ADD azienda_id INT NULL, ADD KEY k_{$t}_az (azienda_id)");
    $drop = function (string $t, string $k) use ($pdo) { try { $pdo->exec("ALTER TABLE $t DROP INDEX $k"); } catch (Throwable $e) {} };
    $drop('dipendenti', 'uk_dip_nome'); $drop('dipendenti', 'uk_dip_cf'); $drop('dipendenti', 'uk_dip_proj');
    $drop('articoli', 'uk_art'); $drop('piano_conti', 'uk_conto'); $drop('destinazioni', 'uk_dest'); $drop('cantieri', 'uk_project');
    $drop('richieste_extra', 'uk_num'); $drop('assenze_giornata', 'uk_ass');
    $pdo->exec("CREATE TABLE IF NOT EXISTS utenti_aziende (utente_id INT NOT NULL, azienda_id INT NOT NULL, PRIMARY KEY (utente_id, azienda_id),
      CONSTRAINT fk_ua_ut FOREIGN KEY (utente_id) REFERENCES utenti(id) ON DELETE CASCADE, CONSTRAINT fk_ua_az FOREIGN KEY (azienda_id) REFERENCES aziende(id) ON DELETE CASCADE) $T");
    $pdo->exec('INSERT IGNORE INTO utenti_aziende (utente_id, azienda_id) SELECT u.id, a.id FROM utenti u CROSS JOIN aziende a');   // nessuno resta senza accesso

    // 1) cantieri e dati che li seguono
    $pdo->exec("UPDATE cantieri SET azienda_id = $A1 WHERE azienda_id IS NULL");
    $pdo->exec('UPDATE richieste_extra q JOIN cantieri k ON k.id = q.cantiere_id SET q.azienda_id = k.azienda_id');
    $pdo->exec('UPDATE richieste_extra q JOIN (SELECT r.richiesta_id, MIN(k.azienda_id) az FROM rapportini r JOIN cantieri k ON k.id = r.cantiere_id GROUP BY r.richiesta_id) x
        ON x.richiesta_id = q.id SET q.azienda_id = x.az WHERE q.azienda_id IS NULL');
    $pdo->exec('UPDATE richieste_extra q JOIN (SELECT cliente_id, MIN(azienda_id) az FROM cantieri GROUP BY cliente_id) x ON x.cliente_id = q.cliente_id SET q.azienda_id = x.az WHERE q.azienda_id IS NULL');
    $pdo->exec("UPDATE richieste_extra SET azienda_id = $A1 WHERE azienda_id IS NULL");
    $pdo->exec('UPDATE rate_fatturazione r JOIN cantieri k ON k.id = r.cantiere_id SET r.azienda_id = k.azienda_id');
    $pdo->exec('UPDATE movimenti_analitici m LEFT JOIN cantieri k ON k.id = m.cantiere_id SET m.azienda_id = COALESCE(k.azienda_id, m.azienda_id, ' . $A1 . ')');
    $pdo->exec('UPDATE listini l JOIN cantieri k ON k.id = l.cantiere_id SET l.azienda_id = k.azienda_id');

    // copia di una riga in un'altra azienda (stesse colonne, nuovo id)
    $cols = fn(string $t) => array_values(array_filter($pdo->query("SHOW COLUMNS FROM $t")->fetchAll(PDO::FETCH_COLUMN), fn($c) => $c !== 'id'));
    $copia1 = function (string $t, int $id, int $az, array $cambia = []) use ($pdo, $cols): int {
        $c = $cols($t);
        $sel = implode(', ', array_map(fn($x) => $x === 'azienda_id' ? (string)$az : (array_key_exists($x, $cambia) ? $pdo->quote((string)$cambia[$x]) : "`$x`"), $c));
        $pdo->exec("INSERT INTO $t (`" . implode('`, `', $c) . "`) SELECT $sel FROM $t WHERE id = $id");
        return (int)$pdo->lastInsertId();
    };
    // dove viene usato un'anagrafica e con quale azienda: [tabella, colonna, espressione azienda]
    $usi = [
        'clienti' => [['cantieri', 'cliente_id', 't.azienda_id'], ['cantieri', 'cliente_fatt_id', 't.azienda_id'], ['richieste_extra', 'cliente_id', 't.azienda_id'],
                      ['richieste_extra', 'cliente_fatt_id', 't.azienda_id'], ['rate_fatturazione', 'cliente_fatt_id', 't.azienda_id'],
                      ['movimenti_analitici', 'cliente_id', 't.azienda_id'], ['movimenti_analitici', 'cliente_fatt_id', 't.azienda_id']],
        'destinazioni' => [['cantieri', 'destinazione_id', 't.azienda_id'], ['richieste_extra', 'destinazione_id', 't.azienda_id'], ['movimenti_analitici', 'destinazione_id', 't.azienda_id']],
        'dipendenti' => [['assunzioni', 'dipendente_id', '(SELECT azienda_id FROM cantieri WHERE id = t.cantiere_id)'],
                         ['righe_mese', 'dipendente_id', '(SELECT azienda_id FROM cantieri WHERE id = t.cantiere_id)'], ['movimenti_analitici', 'dipendente_id', 't.azienda_id']],
    ];
    $mappa = [];   // [tabella][id originale][azienda] = id nella nuova azienda
    foreach ($usi as $tab => $refs) {
        foreach ($pdo->query("SELECT id FROM $tab")->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $id = (int)$id; $az = [];
            foreach ($refs as [$rt, $rc, $expr]) foreach ($pdo->query("SELECT DISTINCT $expr AS a FROM $rt t WHERE t.$rc = $id")->fetchAll(PDO::FETCH_COLUMN) as $a) if ($a) $az[(int)$a] = 1;
            $az = array_keys($az) ?: [$A1];
            sort($az);
            $pdo->exec("UPDATE $tab SET azienda_id = {$az[0]} WHERE id = $id");
            $mappa[$tab][$id][$az[0]] = $id;
            foreach (array_slice($az, 1) as $a) {
                $nuovo = $copia1($tab, $id, $a);
                $mappa[$tab][$id][$a] = $nuovo;
                foreach ($refs as [$rt, $rc, $expr]) $pdo->exec("UPDATE $rt t SET t.$rc = $nuovo WHERE t.$rc = $id AND $expr = $a");
            }
        }
    }
    // listini del cliente: seguono il cliente; se il cliente è in più aziende, il listino viene copiato
    foreach ($pdo->query('SELECT id, cliente_id FROM listini WHERE azienda_id IS NULL AND cliente_id IS NOT NULL')->fetchAll() as $l) {
        foreach ($mappa['clienti'][(int)$l['cliente_id']] ?? [$A1 => (int)$l['cliente_id']] as $a => $cid) {
            if ($cid === (int)$l['cliente_id']) { $pdo->exec("UPDATE listini SET azienda_id = $a WHERE id = {$l['id']}"); continue; }
            $nl = $copia1('listini', (int)$l['id'], $a, ['cliente_id' => $cid]);
            $pdo->exec("INSERT INTO listino_righe (listino_id, articolo_id, um, prezzo) SELECT $nl, articolo_id, um, prezzo FROM listino_righe WHERE listino_id = {$l['id']}");
        }
    }
    $pdo->exec("UPDATE listini SET azienda_id = $A1 WHERE azienda_id IS NULL");
    // assenze di giornata: seguono il dipendente (per nome) in ogni azienda in cui compare
    foreach ($pdo->query('SELECT * FROM assenze_giornata')->fetchAll() as $x) {
        $az = array_map('intval', $pdo->query('SELECT DISTINCT azienda_id FROM dipendenti WHERE nominativo_norm = ' . $pdo->quote($x['dipendente']))->fetchAll(PDO::FETCH_COLUMN)) ?: [$A1];
        sort($az);
        $pdo->prepare('UPDATE assenze_giornata SET azienda_id = ? WHERE dipendente = ? AND data = ?')->execute([$az[0], $x['dipendente'], $x['data']]);
        foreach (array_slice($az, 1) as $a) $pdo->prepare('INSERT INTO assenze_giornata (dipendente, data, codice, aggiornato, aggiornato_da, azienda_id) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$x['dipendente'], $x['data'], $x['codice'], $x['aggiornato'], $x['aggiornato_da'], $a]);
    }
    // ore paghe preparate: chiavi "dipendente|cantiere" con gli id del dipendente nella sua azienda
    foreach ($pdo->query('SELECT * FROM paghe_mese')->fetchAll() as $pm) {
        $d = json_decode($pm['dati'], true) ?: []; $n = [];
        foreach ($d as $k => $v) { [$dip, $c] = array_pad(explode('|', $k, 2), 2, ''); $nd = $mappa['dipendenti'][(int)$dip][(int)$pm['azienda_id']] ?? $dip; $n["$nd|$c"] = $v; }
        $pdo->prepare('UPDATE paghe_mese SET dati = ? WHERE anno = ? AND mese = ? AND azienda_id = ?')->execute([json_encode($n), $pm['anno'], $pm['mese'], $pm['azienda_id']]);
    }
    // piano dei conti e articoli: copiati in tutte le aziende
    $copiaTutte = function (string $tab, array $refs) use ($pdo, $AZ, $A1, $copia1): array {
        $m = [];
        foreach ($pdo->query("SELECT id FROM $tab")->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $id = (int)$id;
            $pdo->exec("UPDATE $tab SET azienda_id = $A1 WHERE id = $id");
            $m[$id][$A1] = $id;
            foreach (array_slice($AZ, 1) as $a) {
                $nuovo = $copia1($tab, $id, $a);
                $m[$id][$a] = $nuovo;
                foreach ($refs as [$rt, $rc, $expr]) $pdo->exec("UPDATE $rt t SET t.$rc = $nuovo WHERE t.$rc = $id AND $expr = $a");
            }
        }
        return $m;
    };
    $copiaTutte('piano_conti', [['cantieri', 'conto_ricavo_id', 't.azienda_id'], ['movimenti_analitici', 'conto_id', 't.azienda_id']]);
    $copiaTutte('articoli', [['budget_mat', 'articolo_id', '(SELECT azienda_id FROM cantieri WHERE id = t.cantiere_id)'],
        ['listino_righe', 'articolo_id', '(SELECT azienda_id FROM listini WHERE id = t.listino_id)'],
        ['richiesta_righe', 'articolo_id', '(SELECT azienda_id FROM richieste_extra WHERE id = t.richiesta_id)']]);
    // voce di spesa degli articoli copiati: il conto con lo stesso codice nella stessa azienda
    $pdo->exec('UPDATE articoli a JOIN piano_conti c0 ON c0.id = a.conto_id JOIN piano_conti c1 ON c1.codice = c0.codice AND c1.azienda_id = a.azienda_id SET a.conto_id = c1.id');
    // mesi dell'analitica: per azienda
    if (!colonna_esiste('mesi_analitica', 'azienda_id')) {
        $pdo->exec("ALTER TABLE mesi_analitica ADD azienda_id INT NOT NULL DEFAULT $A1, DROP PRIMARY KEY, ADD PRIMARY KEY (azienda_id, anno, mese)");
        foreach (array_slice($AZ, 1) as $a) $pdo->exec("INSERT IGNORE INTO mesi_analitica (azienda_id, anno, mese, chiuso, generato, generato_da, chiuso_il, chiuso_da)
            SELECT $a, anno, mese, chiuso, generato, generato_da, chiuso_il, chiuso_da FROM mesi_analitica WHERE azienda_id = $A1");
    }
    // chiavi univoche per azienda
    $pdo->exec('ALTER TABLE dipendenti ADD UNIQUE KEY uk_dip_nome (azienda_id, nominativo_norm), ADD UNIQUE KEY uk_dip_cf (azienda_id, codice_fiscale), ADD UNIQUE KEY uk_dip_proj (azienda_id, codice_project)');
    $pdo->exec('ALTER TABLE articoli ADD UNIQUE KEY uk_art (azienda_id, codice)');
    $pdo->exec('ALTER TABLE piano_conti ADD UNIQUE KEY uk_conto (azienda_id, codice)');
    $pdo->exec('ALTER TABLE destinazioni ADD UNIQUE KEY uk_dest (azienda_id, nome)');
    $pdo->exec('ALTER TABLE cantieri ADD UNIQUE KEY uk_project (azienda_id, codice_project)');
    $pdo->exec('ALTER TABLE richieste_extra ADD UNIQUE KEY uk_num (azienda_id, anno, numero)');
    $pdo->exec('ALTER TABLE assenze_giornata ADD UNIQUE KEY uk_ass (azienda_id, dipendente, data)');
}


/**
 * Migrazione v23: dal cantiere "tutto in uno" a Canone -> Budget ore -> Previsti dei dipendenti.
 * Per ogni cantiere: un canone (importo, frequenza, fatturazione, conto e date del cantiere) e, se non è di tipo extra,
 * un budget ore con il mese teorico del cantiere; le assunzioni attuali vengono collegate a quel budget. Le rate già fatturate vengono collegate al canone.
 */
function separa_canoni_budget(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS canoni (id INT AUTO_INCREMENT PRIMARY KEY, cantiere_id INT NOT NULL, descrizione VARCHAR(150) NOT NULL DEFAULT '',
      importo DECIMAL(12,2) NULL, frequenza_id INT NULL, fatturazione ENUM('anticipata','posticipata') NOT NULL DEFAULT 'posticipata', conto_ricavo_id INT NULL,
      inizio DATE NULL, fine DATE NULL, note VARCHAR(500) NOT NULL DEFAULT '',
      aggiornato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '', KEY k_can_cant (cantiere_id),
      CONSTRAINT fk_can_cant FOREIGN KEY (cantiere_id) REFERENCES cantieri(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS budget_ore (id INT AUTO_INCREMENT PRIMARY KEY, cantiere_id INT NOT NULL, canone_id INT NOT NULL, descrizione VARCHAR(150) NOT NULL DEFAULT '',
      inizio DATE NULL, fine DATE NULL, ore TEXT NOT NULL,
      aggiornato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '', KEY k_bo_cant (cantiere_id), KEY k_bo_can (canone_id),
      CONSTRAINT fk_bo_cant FOREIGN KEY (cantiere_id) REFERENCES cantieri(id) ON DELETE CASCADE,
      CONSTRAINT fk_bo_can FOREIGN KEY (canone_id) REFERENCES canoni(id) ON DELETE CASCADE) $T");
    if (!colonna_esiste('assunzioni', 'budget_id')) $pdo->exec('ALTER TABLE assunzioni ADD budget_id INT NULL, ADD KEY k_ass_bud (budget_id)');
    if (!colonna_esiste('rate_fatturazione', 'canone_id')) $pdo->exec('ALTER TABLE rate_fatturazione ADD canone_id INT NULL, ADD KEY k_rata_can (canone_id)');
    if (!colonna_esiste('movimenti_analitici', 'canone_id')) $pdo->exec('ALTER TABLE movimenti_analitici ADD canone_id INT NULL');

    $insC = $pdo->prepare('INSERT INTO canoni (cantiere_id, importo, frequenza_id, fatturazione, conto_ricavo_id, inizio, fine, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    $insB = $pdo->prepare('INSERT INTO budget_ore (cantiere_id, canone_id, ore, aggiornato_da) VALUES (?, ?, ?, ?)');
    foreach ($pdo->query('SELECT * FROM cantieri')->fetchAll() as $k) {
        $extra = $k['tipologia'] === 'extra';
        if ($extra && !((float)$k['canone_mensile'] > 0)) continue;   // i cantieri extra non hanno budget P
        $insC->execute([$k['id'], $k['canone_mensile'], $k['frequenza_id'], $k['fatturazione'] ?: 'posticipata', $k['conto_ricavo_id'], $k['inizio'], $k['fine'], 'conversione']);
        $cid = (int)$pdo->lastInsertId();
        $pdo->prepare('UPDATE rate_fatturazione SET canone_id = ? WHERE cantiere_id = ?')->execute([$cid, $k['id']]);
        if ($extra) continue;
        $insB->execute([$k['id'], $cid, $k['ore'] ?: json_encode(array_fill(0, 28, 0.0)), 'conversione']);
        $pdo->prepare('UPDATE assunzioni SET budget_id = ? WHERE cantiere_id = ?')->execute([(int)$pdo->lastInsertId(), $k['id']]);
    }
    // una rata è unica per canone e periodo (sullo stesso cantiere possono esserci più canoni)
    $pdo->exec('ALTER TABLE rate_fatturazione ADD KEY k_rata_cant (cantiere_id)');
    $pdo->exec('ALTER TABLE rate_fatturazione DROP INDEX uk_rata');
    $pdo->exec('ALTER TABLE rate_fatturazione ADD UNIQUE KEY uk_rata_can (canone_id, periodo_dal)');
}

/** v36: ogni azienda ottiene la divisione Facility Management (con i ruoli e permessi attuali e gli accessi degli utenti); IGSA anche Strade e autostrade. */
function migra_divisioni(PDO $pdo): void
{
    $ruoli = tabella_esiste('ruoli') ? $pdo->query("SELECT codice, nome, ordine FROM ruoli WHERE codice <> 'admin'")->fetchAll() : [];
    if (!$ruoli) foreach (RUOLI as $c => $n) if ($c !== 'admin') $ruoli[] = ['codice' => $c, 'nome' => $n, 'ordine' => 50];
    $perm = tabella_esiste('permessi') ? $pdo->query("SELECT ruolo, funzione, livello FROM permessi WHERE ruolo <> 'admin'")->fetchAll() : [];
    $prog = [];
    if (tabella_esiste('utenti_programmi')) foreach ($pdo->query("SELECT utente_id, livello FROM utenti_programmi WHERE programma = 'facility'") as $r) $prog[(int)$r['utente_id']] = $r['livello'];
    $utenti = $pdo->query("SELECT id, ruolo, area_id FROM utenti WHERE ruolo <> 'admin'")->fetchAll();
    $ua = [];
    foreach ($pdo->query('SELECT utente_id, azienda_id FROM utenti_aziende') as $r) $ua[(int)$r['azienda_id']][] = (int)$r['utente_id'];
    $insD = $pdo->prepare('INSERT INTO divisioni (azienda_id, codice, nome, ordine) VALUES (?, ?, ?, ?)');
    $insR = $pdo->prepare('INSERT IGNORE INTO ruoli_div (divisione_id, codice, nome, ordine) VALUES (?, ?, ?, ?)');
    $insP = $pdo->prepare('INSERT IGNORE INTO permessi_div (divisione_id, ruolo, funzione, livello) VALUES (?, ?, ?, ?)');
    $insA = $pdo->prepare('INSERT IGNORE INTO utenti_accessi (utente_id, divisione_id, ruolo, area_id, sola_lettura) VALUES (?, ?, ?, ?, ?)');
    $aziende = $pdo->query('SELECT id, nome FROM aziende ORDER BY id')->fetchAll();
    $igsa = null;
    foreach ($aziende as $a) if (mb_strtoupper(trim($a['nome'])) === 'IGSA') $igsa = (int)$a['id'];
    foreach ($aziende as $a) {
        $insD->execute([$a['id'], 'facility', 'Facility Management', 1]);
        $div = (int)$pdo->lastInsertId();
        foreach ($ruoli as $r) $insR->execute([$div, $r['codice'], $r['nome'], (int)$r['ordine']]);
        foreach ($perm as $x) $insP->execute([$div, $x['ruolo'], $x['funzione'], $x['livello']]);
        foreach ($utenti as $u) {
            $lv = $prog[(int)$u['id']] ?? null;
            if (!$lv || !in_array((int)$u['id'], $ua[(int)$a['id']] ?? [], true)) continue;   // senza accesso a Facility Management o a questa azienda
            $insA->execute([$u['id'], $div, $u['ruolo'], $u['area_id'], $lv === 'L' ? 1 : 0]);
        }
        if ((int)$a['id'] === $igsa) {
            $insD->execute([$a['id'], 'strade', 'Strade e autostrade', 2]);
            $ds = (int)$pdo->lastInsertId();
            foreach ([['capo_cantiere', 'Capo cantiere', 10], ['caposquadra', 'Caposquadra', 12], ['operaio', 'Operaio', 14], ['magazzino', 'Magazzino', 20], ['acquisti', 'Ufficio acquisti', 30], ['titolare', 'Titolare', 40]] as [$c, $n, $o]) $insR->execute([$ds, $c, $n, $o]);
            $pdo->prepare("INSERT IGNORE INTO flussi (divisione_id, tipo, passi, aggiornato, aggiornato_da) VALUES (?, 'acquisti', ?, UTC_TIMESTAMP(), 'sistema')")->execute([$ds, json_encode(FLUSSO_ACQUISTI_BASE, JSON_UNESCAPED_UNICODE)]);
        }
    }
}
/** Flusso autorizzativo degli acquisti proposto per la divisione stradale. */
const FLUSSO_ACQUISTI_BASE = [
    ['nome' => "Richiesta d'acquisto", 'tipo' => 'richiesta', 'ruoli' => ['capo_cantiere'], 'approvatori' => 'uno', 'sogliaMin' => null, 'sogliaMax' => null, 'saltabile' => 0, 'seSalta' => '', 'azioni' => ['invia'], 'note' => 'Il capo cantiere compila la richiesta (RdA).'],
    ['nome' => 'Verifica disponibilità', 'tipo' => 'verifica', 'ruoli' => ['magazzino'], 'approvatori' => 'uno', 'sogliaMin' => null, 'sogliaMax' => null, 'saltabile' => 1, 'seSalta' => 'chiudi', 'azioni' => ['approva', 'rimanda'], 'note' => 'Se il materiale è disponibile in magazzino la richiesta si chiude qui.'],
    ['nome' => 'Preventivi fornitori', 'tipo' => 'preventivi', 'ruoli' => ['acquisti'], 'approvatori' => 'uno', 'sogliaMin' => null, 'sogliaMax' => null, 'saltabile' => 0, 'seSalta' => '', 'azioni' => ['approva', 'rimanda', 'rifiuta'], 'note' => "L'ufficio acquisti raccoglie e confronta i preventivi."],
    ['nome' => 'Autorizzazione', 'tipo' => 'autorizzazione', 'ruoli' => ['titolare'], 'approvatori' => 'uno', 'sogliaMin' => null, 'sogliaMax' => null, 'saltabile' => 0, 'seSalta' => '', 'azioni' => ['approva', 'rimanda', 'rifiuta'], 'note' => "I titolari autorizzano l'ordine."],
];
/** Flusso proposto per le divisioni Facility Management: la richiesta la fanno direttori e gestori. */
function flusso_acquisti_proposto(string $tipoDiv): array
{
    $f = FLUSSO_ACQUISTI_BASE;
    if ($tipoDiv === 'facility') $f[0]['ruoli'] = ['direttore', 'gestore'];
    return $f;
}
/** Ruoli e flusso di una divisione appena creata: copiati da un'altra divisione dello stesso tipo, altrimenti quelli proposti. */
function prepara_divisione(int $id, string $cod, string $chi): void
{
    $pdo = db();
    $st = $pdo->prepare('SELECT id FROM divisioni WHERE codice = ? AND id <> ? ORDER BY id LIMIT 1'); $st->execute([$cod, $id]);
    $insR = $pdo->prepare('INSERT IGNORE INTO ruoli_div (divisione_id, codice, nome, ordine) VALUES (?, ?, ?, ?)');
    if ($da = (int)$st->fetchColumn()) {
        $o = 10; foreach (ruoli_div($da) as $c => $n) { $insR->execute([$id, $c, $n, $o]); $o += 10; }
        $ins = $pdo->prepare('INSERT IGNORE INTO permessi_div (divisione_id, ruolo, funzione, livello) VALUES (?, ?, ?, ?)');
        foreach (permessi_div($da) as $r => $fs) foreach ($fs as $f => $l) $ins->execute([$id, $r, $f, $l]);
        $pdo->prepare("INSERT IGNORE INTO flussi (divisione_id, tipo, passi, aggiornato, aggiornato_da) SELECT ?, tipo, passi, UTC_TIMESTAMP(), ? FROM flussi WHERE divisione_id = ?")->execute([$id, $chi, $da]);
        return;
    }
    $R = $cod === 'strade' ? [['capo_cantiere', 'Capo cantiere'], ['magazzino', 'Magazzino'], ['acquisti', 'Ufficio acquisti'], ['titolare', 'Titolare']]
        : [['direttore', 'Direttore'], ['gestore', 'Gestore'], ['amministrazione', 'Amministrazione'], ['personale', 'Personale'], ['lettura', 'Lettura'], ['magazzino', 'Magazzino'], ['acquisti', 'Ufficio acquisti'], ['titolare', 'Titolare']];
    foreach ($R as $i => [$c, $n]) $insR->execute([$id, $c, $n, ($i + 1) * 10]);
    $pdo->prepare("INSERT IGNORE INTO flussi (divisione_id, tipo, passi, aggiornato, aggiornato_da) VALUES (?, 'acquisti', ?, UTC_TIMESTAMP(), ?)")->execute([$id, json_encode(flusso_acquisti_proposto($cod), JSON_UNESCAPED_UNICODE), $chi]);
}

/** v39: ogni area comune diventa dell'azienda e divisione in cui è usata; se è usata in più divisioni viene copiata e i collegamenti passano alla copia. */
function migra_aree(PDO $pdo): void
{
    try { $pdo->exec('ALTER TABLE aree DROP INDEX uk_area'); } catch (PDOException $e) { }
    $uso = [];
    $leggi = function (string $sql) use ($pdo, &$uso) { foreach ($pdo->query($sql) as $r) $uso[(int)$r['a']][(int)$r['d']] = true; };
    $leggi("SELECT DISTINCT k.area_id a, d.id d FROM cantieri k JOIN divisioni d ON d.azienda_id = k.azienda_id AND d.codice = 'facility' WHERE k.area_id IS NOT NULL");
    $leggi("SELECT DISTINCT m.area_id a, d.id d FROM movimenti_analitici m JOIN divisioni d ON d.azienda_id = m.azienda_id AND d.codice = 'facility' WHERE m.area_id IS NOT NULL");
    $leggi("SELECT DISTINCT k.area_id a, d.id d FROM str_cantieri k JOIN divisioni d ON d.azienda_id = k.azienda_id AND d.codice = 'strade' WHERE k.area_id IS NOT NULL");
    $leggi('SELECT DISTINCT area_id a, divisione_id d FROM utenti_accessi WHERE area_id IS NOT NULL');
    $leggi('SELECT DISTINCT area_id a, divisione_id d FROM rda WHERE area_id IS NOT NULL');
    $primo = (int)$pdo->query("SELECT id FROM divisioni ORDER BY azienda_id, codice <> 'facility', id LIMIT 1")->fetchColumn();
    $div = []; foreach ($pdo->query('SELECT id, azienda_id, codice FROM divisioni') as $d) $div[(int)$d['id']] = $d;
    foreach ($pdo->query('SELECT id, nome FROM aree WHERE divisione_id IS NULL ORDER BY id')->fetchAll() as $a) {
        $old = (int)$a['id'];
        $dv = array_keys($uso[$old] ?? []); sort($dv);
        if (!$dv) { if (!$primo) continue; $dv = [$primo]; }
        $pdo->prepare('UPDATE aree SET divisione_id = ? WHERE id = ?')->execute([$dv[0], $old]);
        foreach (array_slice($dv, 1) as $d) {
            $pdo->prepare('INSERT INTO aree (nome, divisione_id) VALUES (?, ?)')->execute([$a['nome'], $d]);
            $n = (int)$pdo->lastInsertId(); $az = (int)$div[$d]['azienda_id'];
            if ($div[$d]['codice'] === 'facility') {
                $pdo->prepare('UPDATE cantieri SET area_id = ? WHERE area_id = ? AND azienda_id = ?')->execute([$n, $old, $az]);
                $pdo->prepare('UPDATE movimenti_analitici SET area_id = ? WHERE area_id = ? AND azienda_id = ?')->execute([$n, $old, $az]);
            } elseif ($div[$d]['codice'] === 'strade') $pdo->prepare('UPDATE str_cantieri SET area_id = ? WHERE area_id = ? AND azienda_id = ?')->execute([$n, $old, $az]);
            $pdo->prepare('UPDATE utenti_accessi SET area_id = ? WHERE area_id = ? AND divisione_id = ?')->execute([$n, $old, $d]);
            $pdo->prepare('UPDATE rda SET area_id = ? WHERE area_id = ? AND divisione_id = ?')->execute([$n, $old, $d]);
        }
    }
    try { $pdo->exec('ALTER TABLE aree ADD UNIQUE KEY uk_area_div (divisione_id, nome)'); } catch (PDOException $e) { }
}

/** v41: ogni cantiere con canoni non ancora collegati riceve un contratto (in vigore) che li raccoglie. */
function migra_contratti_canoni(PDO $pdo): void
{
    $oggi = gmdate('Y-m-d');
    $Q = $pdo->query("SELECT k.id, k.nome, k.cliente_id, k.azienda_id, MIN(cn.inizio) ini, MAX(cn.fine) fin, SUM(cn.fine IS NULL) aperti
        FROM cantieri k JOIN canoni cn ON cn.cantiere_id = k.id WHERE cn.contratto_id IS NULL AND k.azienda_id IS NOT NULL GROUP BY k.id ORDER BY MIN(cn.inizio), k.id")->fetchAll();
    foreach ($Q as $k) {
        $data = $k['ini'] ?: $oggi; $anno = (int)substr($data, 0, 4);
        $sca = (int)$k['aperti'] ? null : $k['fin'];
        $st = $pdo->prepare('SELECT modello FROM contratti_modelli WHERE azienda_id = ? AND valido_dal <= ? ORDER BY valido_dal DESC LIMIT 1'); $st->execute([$k['azienda_id'], $data]);
        $m = json_decode((string)($st->fetchColumn() ?: MODELLO_CONTRATTO_BASE), true) ?: [];
        $cli = $pdo->prepare('SELECT ragione_sociale FROM clienti WHERE id = ?'); $cli->execute([$k['cliente_id']]);
        $num = (int)$pdo->query('SELECT COALESCE(MAX(numero),0) + 1 FROM contratti WHERE anno = ' . $anno)->fetchColumn();
        $pdo->prepare("INSERT INTO contratti (azienda_id, anno, numero, data, cliente_id, oggetto, decorrenza, scadenza, stato, titolo, luogo, appaltatore_nome, appaltatore, firmatario, intestazione, sezioni, clausole, allegati_doc,
            committente, note, creato, creato_da, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), 'sistema', UTC_TIMESTAMP(), 'sistema')")
            ->execute([$k['azienda_id'], $anno, $num, $data, $k['cliente_id'], 'Servizio presso ' . $k['nome'], $k['ini'], $sca, $sca && $sca < $oggi ? 'scaduto' : 'firmato',
                $m['titolo'] ?? '', $m['luogo'] ?? '', $m['appaltatoreNome'] ?? '', $m['appaltatore'] ?? '', $m['firmatario'] ?? '', $m['intestazione'] ?? '',
                json_encode($m['sezioni'] ?? [], JSON_UNESCAPED_UNICODE), $m['clausole'] ?? '', json_encode($m['allegati'] ?? [], JSON_UNESCAPED_UNICODE),
                '**' . mb_strtoupper((string)$cli->fetchColumn()) . '**', 'Creato automaticamente per raccogliere canoni, budget ore e assunzioni del cantiere.']);
        $id = (int)$pdo->lastInsertId();
        $pdo->prepare("INSERT INTO contratti_stati (contratto_id, stato, nota, quando, utente) VALUES (?, 'firmato', 'Creato automaticamente dai canoni esistenti', UTC_TIMESTAMP(), 'sistema')")->execute([$id]);
        $pdo->prepare('UPDATE canoni SET contratto_id = ? WHERE cantiere_id = ? AND contratto_id IS NULL')->execute([$id, $k['id']]);
    }
}

/** Migrazione v47: tipi_allegato (clienti, richieste extra) → sottocategorie di doc_categorie; allegati e documenti dei clienti puntano alle nuove voci. */
function migra_tipi_allegato(PDO $pdo): void
{
    $T = $pdo->query('SELECT * FROM tipi_allegato ORDER BY ambito, nome')->fetchAll();
    $radici = ['cliente' => 'Documenti dei clienti', 'richiesta' => 'Allegati delle richieste extra'];
    $ins = $pdo->prepare('INSERT INTO doc_categorie (nome, padre_id, ordine, attivo, divisione_id, ambito, in_fatturazione, campi_contratto, tipo_vecchio_id) VALUES (?, ?, ?, ?, NULL, ?, ?, ?, ?)');
    $rid = [];
    foreach ($radici as $amb => $nome) {
        $st = $pdo->prepare('SELECT id FROM doc_categorie WHERE divisione_id IS NULL AND padre_id IS NULL AND ambito = ?'); $st->execute([$amb]);
        if (!($rid[$amb] = (int)$st->fetchColumn())) { $ins->execute([$nome, null, $amb === 'cliente' ? 900 : 901, 1, $amb, 0, 0, null]); $rid[$amb] = (int)$pdo->lastInsertId(); }
    }
    $o = 0;
    foreach ($T as $t) {
        $st = $pdo->prepare('SELECT COUNT(*) FROM doc_categorie WHERE tipo_vecchio_id = ?'); $st->execute([$t['id']]);
        if ((int)$st->fetchColumn()) continue;
        $amb = $t['ambito'] === 'cliente' ? 'cliente' : 'richiesta';
        $ins->execute([$t['nome'], $rid[$amb], ++$o, (int)$t['attivo'], $amb, (int)$t['in_fatturazione'], (int)$t['campi_contratto'], (int)$t['id']]);
    }
    foreach ([['allegati', 'fk_all_tipo', 'fk_all_cattipo'], ['documenti_cliente', 'fk_doc_tipo', 'fk_doc_cattipo']] as [$tab, $vecchio, $nuovo]) {
        try { $pdo->exec("ALTER TABLE $tab DROP FOREIGN KEY $vecchio"); } catch (Throwable $e) {}
        $pdo->exec("UPDATE $tab x JOIN doc_categorie d ON d.tipo_vecchio_id = x.tipo_allegato_id SET x.tipo_allegato_id = d.id");
        try { $pdo->exec("ALTER TABLE $tab ADD CONSTRAINT $nuovo FOREIGN KEY (tipo_allegato_id) REFERENCES doc_categorie(id) ON DELETE SET NULL"); } catch (Throwable $e) {}
    }
}

require_once __DIR__ . '/integrita.php';
require_once __DIR__ . '/storico.php';
require_once __DIR__ . '/posta.php';
require_once __DIR__ . '/strade.php';
require_once __DIR__ . '/personale.php';
require_once __DIR__ . '/eventi.php';
require_once __DIR__ . '/mezzidoc.php';
require_once __DIR__ . '/doctipi.php';
require_once __DIR__ . '/ferie.php';
require_once __DIR__ . '/articoli.php';
require_once __DIR__ . '/stocont.php';
require_once __DIR__ . '/vincoli.php';
require_once __DIR__ . '/funzdiv.php';
require_once __DIR__ . '/listini.php';
require_once __DIR__ . '/flussi.php';
require_once __DIR__ . '/passivo.php';
require_once __DIR__ . '/fatture.php';
require_once __DIR__ . '/analitica.php';
require_once __DIR__ . '/notespese.php';
require_once __DIR__ . '/alloggi.php';
require_once __DIR__ . '/pec.php';
require_once __DIR__ . '/sollevamento.php';
require_once __DIR__ . '/visite.php';
require_once __DIR__ . '/ia.php';
require_once __DIR__ . '/ia_articoli.php';
require_once __DIR__ . '/ia_pernotti.php';
require_once __DIR__ . '/obiettivi.php';
require_once __DIR__ . '/rda_modifiche.php';
require_once __DIR__ . '/odoo.php';
require_once __DIR__ . '/appalto.php';   // v264
require_once __DIR__ . '/anac.php';
require_once __DIR__ . '/riserve.php';   // v274: riserve dei contratti (fase 4)
require_once __DIR__ . '/qualifica.php';   // v276: attestazione SOA, CEL, riepilogo per categoria (fase 5)
require_once __DIR__ . '/testi.php';
require_once __DIR__ . '/centri.php';
require_once __DIR__ . '/prestazioni.php';
require_once __DIR__ . '/giornaliero.php';
require_once __DIR__ . '/segn_materiale.php';
require_once __DIR__ . '/parametri.php';
require_once __DIR__ . '/barriere.php';
require_once __DIR__ . '/ricevimento.php';
require_once __DIR__ . '/nc.php';
require_once __DIR__ . '/registro.php';
require_once __DIR__ . '/magapp.php';
require_once __DIR__ . '/dafare.php';
require_once __DIR__ . '/prova.php';
require_once __DIR__ . '/appagg.php';
require_once __DIR__ . '/collaudo.php';
require_once __DIR__ . '/assistenza.php';   // v314: assistenza da remoto dentro l'app   // v313: 🐞 segnalazioni e piano di collaudo   // v312: aggiornamenti dell'app dall'app stessa   // v308: ambiente di prova, posta di prova, «Vedi come / Agisci come»   // v307: «Da fare» generale in Amministrazione   // v306: magazzino dal telefono, codici letti, etichette QR, mancanze   // v305: registro di magazzino, costo medio ponderato, inventario e chiusura dell'anno   // v304: non conformità dei fornitori e valutazione   // v303: ricevimento della merce (DDT volante, controlli P05, registrazione)   // v301: barriere, codici punzonati e tracciabilità
require_once __DIR__ . '/viste.php';   // v300: viste personalizzate e catalogo delle viste   // v298: parametri generali, timbratura vicino al cantiere, soste dei mezzi   // v296: segnaletica nel materiale della squadra   // v295: programma giornaliero per i referenti dei centri   // v293: stampa della prestazione e spostamento dei costi   // v291: centri di esercizio e invio della programmazione per centro
require_once __DIR__ . '/elenchi.php';   // v283: elenchi prezzi sugli accordi quadro e sugli attuativi   // v277: lettura dei documenti della cartella 150 (testo, OCR, proposte)
require_once __DIR__ . '/flusso.php';   // v269: flusso esecutivo dei contratti (eventi, scadenze, solleciti, modelli di lettera)   // v266: dati aperti di ANAC per i CIG dei contratti (file caricati a mano)   // v264: dati del contratto d'appalto, SOA e CPV su accordo quadro e attuativo
require_once __DIR__ . '/archivio.php';   // v263: indice della cartella 150_Cantieri (file sul server dell'ufficio)
require_once __DIR__ . '/odoolink.php';   // v318: collegamento operativo con Odoo (pro forma, scadenze, pagamenti, quadrature)
require_once __DIR__ . '/manutenzione.php';
require_once __DIR__ . '/totp.php';
require_once __DIR__ . '/officina.php';   // v350: modulo officine (fase 1: officine, proprietari, garanzie, letture km e ore)
   // v349: secondo fattore con app di autenticazione   // v342: manutenzione del programma e utenti connessi
require_once __DIR__ . '/odoomig.php';   // v258: migrazione della contabilità a Odoo (prova)
require_once __DIR__ . '/stogiornate.php';
require_once __DIR__ . '/contia.php';
require_once __DIR__ . '/disciplinari.php';
require_once __DIR__ . '/organigramma.php';
require_once __DIR__ . '/dbstudio.php';
require_once __DIR__ . '/prjsync.php';
require_once __DIR__ . '/docaz.php';
require_once __DIR__ . '/prjimporta.php';
require_once __DIR__ . '/anprj.php';
require_once __DIR__ . '/artindizi.php';
require_once __DIR__ . '/artweb.php';
require_once __DIR__ . '/artsimili.php';   // v367: articoli simili e sostituzioni
//   // v362: ricerca in rete degli articoli (marca, codice del produttore, foto)   // v335: indizi per riconoscere gli articoli   // v331: analitica e ore di Project per l'avvio
require_once __DIR__ . '/olprimanota.php';   // v330: prima nota verso Odoo (note spese)
require_once __DIR__ . '/olmovimenti.php';   // v328: registrazioni da Odoo da attribuire all'analitica
require_once __DIR__ . '/conversioni.php';   // v325: tabelle di conversione (Project, Odoo) e verifica della migrazione
require_once __DIR__ . '/gasolio.php';
require_once __DIR__ . '/gastitano.php';
require_once __DIR__ . '/collegamenti.php';
require_once __DIR__ . '/ageinfo.php';
require_once __DIR__ . '/fornprezzi.php';
require_once __DIR__ . '/portali.php';   // v359: portali dei fornitori (Maurelli), sola lettura
require_once __DIR__ . '/squadretipo.php';
require_once __DIR__ . '/app.php';
require_once __DIR__ . '/hr.php';
require_once __DIR__ . '/presenze.php';
require_once __DIR__ . '/record.php';
require_once __DIR__ . '/contabilita.php';
require_once __DIR__ . '/squadre.php';
require_once __DIR__ . '/motore_doc.php';
require_once __DIR__ . '/segnaletica.php';
require_once __DIR__ . '/riorganizza.php';
require_once __DIR__ . '/age.php';
require_once __DIR__ . '/formazione.php';
