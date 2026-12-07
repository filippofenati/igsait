<?php
/**
 * Ferie e permessi (v119), divisione Strade e autostrade.
 * - La richiesta è un documento (motore documenti, tipo FER): testata in md_teste (stato, note, revisione = numero di rettifiche),
 *   dati propri in pers_ferie (dipendente, passo del flusso), giorni in pers_ferie_giorni (ferie a giornata, permessi a ore), storico in pers_ferie_eventi.
 * - Flusso autorizzativo parametrizzabile (Amministrazione › Flussi autorizzativi, tipo «ferie»): passi con i ruoli che autorizzano
 *   (di base: direzione, poi ufficio personale). Una rettifica cambia i giorni dello stesso documento e fa ripartire il flusso.
 * - Notifiche (campanella del gestionale e app) a chi autorizza, all'ufficio personale e al dipendente.
 * - I giorni autorizzati sono i giustificativi della rilevazione presenze: FE (ferie, giornata) e RO (permesso a ore).
 * - Scadenze (parametrizzabili): chi ha uno dei ruoli indicati (operai, capisquadra) deve chiedere le ferie di agosto entro il 15 luglio
 *   e di dicembre entro il 15 novembre; dopo la scadenza, finché non le chiede, non può timbrare l'inizio del lavoro.
 */
if (!defined('PREVISTO')) exit;

const FERIE_STATI = ['richiesta' => 'In autorizzazione', 'autorizzata' => 'Autorizzata', 'rifiutata' => 'Rifiutata', 'annullata' => 'Annullata'];
const FERIE_GIUST = ['ferie' => 'FE', 'permesso' => 'RO'];   // codici dei giustificativi nella rilevazione
const FERIE_CFG_BASE = ['attivo' => 0,   // le scadenze si attivano dalla pagina Ferie e permessi › Scadenze (attive subito bloccherebbero chi non ha ancora chiesto le ferie di dicembre)
     'ruoli' => ['operaio', 'caposquadra'], 'regole' => [['mese' => 8, 'entro' => '07-15'], ['mese' => 12, 'entro' => '11-15']]];
const MESI_IT = ['', 'gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre'];

/** v119: documento FER, giorni, storico; collegamento delle notifiche; funzioni e permessi. */
function ferie_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS pers_ferie (id INT AUTO_INCREMENT PRIMARY KEY, testa_id INT NOT NULL, dipendente_id INT NOT NULL, passo TINYINT NOT NULL DEFAULT 1,
        UNIQUE KEY uk_pers_ferie_testa (testa_id), KEY k_pf_dip (dipendente_id),
        CONSTRAINT fk_pers_ferie_testa FOREIGN KEY (testa_id) REFERENCES md_teste(id) ON DELETE CASCADE, CONSTRAINT fk_pf_dip FOREIGN KEY (dipendente_id) REFERENCES dipendenti(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS pers_ferie_giorni (ferie_id INT NOT NULL, data DATE NOT NULL, tipo ENUM('ferie','permesso') NOT NULL, ore DECIMAL(4,2) NULL,
        PRIMARY KEY (ferie_id, data, tipo), KEY k_pfg_data (data), CONSTRAINT fk_pfg_f FOREIGN KEY (ferie_id) REFERENCES pers_ferie(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS pers_ferie_eventi (id INT AUTO_INCREMENT PRIMARY KEY, ferie_id INT NOT NULL, quando DATETIME NOT NULL, utente VARCHAR(60) NOT NULL,
        azione ENUM('richiesta','rettifica','approva','rifiuta','annulla') NOT NULL, passo TINYINT NOT NULL DEFAULT 0, note VARCHAR(500) NOT NULL DEFAULT '', giorni MEDIUMTEXT NULL,
        KEY k_pfe_f (ferie_id), CONSTRAINT fk_pfe_f FOREIGN KEY (ferie_id) REFERENCES pers_ferie(id) ON DELETE CASCADE) $T");
    riorg_vista_genere($pdo, 'ferie');
    // ferie e permessi: chi gestisce il personale (permesso già personalizzato) gestisce anche le richieste
    $pdo->exec("INSERT IGNORE INTO permessi_div (divisione_id, ruolo, funzione, livello) SELECT p.divisione_id, p.ruolo, 'str_ferie', p.livello FROM permessi_div p JOIN divisioni d ON d.id = p.divisione_id
        WHERE d.codice = 'strade' AND p.funzione = 'str_personale' AND p.livello <> 'N'");
    if (!colonna_esiste('notifiche', 'link')) $pdo->exec("ALTER TABLE notifiche ADD link VARCHAR(80) NOT NULL DEFAULT '' AFTER rda_id");   // apre l'elemento (es. #ferie/12)
}

/* ---------------- parametri e flusso ---------------- */
function ferie_cfg(int $az): array
{
    $c = json_decode((string)impostazione("ferie_cfg_$az", ''), true);
    return is_array($c) ? $c + FERIE_CFG_BASE : FERIE_CFG_BASE;
}
/** Flusso della divisione (passi con i ruoli); se non è stato impostato: direzione, poi ufficio personale. */
function ferie_flusso(int $div): array
{
    static $C = []; if (isset($C[$div])) return $C[$div];   // v227: una sola lettura per richiesta (gli elenchi la chiedevano per ogni riga)
    return $C[$div] = ferie_flusso_leggi($div);
}
function ferie_flusso_leggi(int $div): array
{
    $st = db()->prepare("SELECT passi FROM flussi WHERE divisione_id = ? AND tipo = 'ferie'"); $st->execute([$div]);
    $p = json_decode((string)$st->fetchColumn(), true); if (is_array($p) && $p) return array_values($p);
    return ferie_flusso_proposta($div);
}
function ferie_flusso_proposta(int $div): array
{
    $R = ruoli_div($div); $P = permessi_div($div);
    // direzione: il ruolo «direzione» se c'è, altrimenti titolari e direttori; ufficio personale: il ruolo «personale» se c'è, altrimenti chi gestisce il personale
    $dir = isset($R['direzione']) ? ['direzione'] : (array_values(array_intersect(['titolare', 'direttore', 'direttore_tecnic'], array_keys($R))) ?: array_slice(array_keys($R), 0, 1));
    $pers = isset($R['personale']) ? ['personale'] : (array_values(array_filter(array_keys($R), fn($r) => ($P[$r]['str_personale'] ?? 'N') === 'M')) ?: $dir);
    return [['nome' => 'Autorizzazione della direzione', 'tipo' => 'autorizzazione', 'ruoli' => $dir, 'approvatori' => 'uno', 'sogliaMin' => null, 'sogliaMax' => null, 'saltabile' => 0, 'seSalta' => '', 'azioni' => ['approva', 'rifiuta'], 'note' => ''],
        ['nome' => 'Ufficio personale', 'tipo' => 'autorizzazione', 'ruoli' => $pers, 'approvatori' => 'uno', 'sogliaMin' => null, 'sogliaMax' => null, 'saltabile' => 0, 'seSalta' => '', 'azioni' => ['approva', 'rifiuta'], 'note' => '']];
}
/** Utenti attivi con uno di quei ruoli nella divisione. */
function ferie_utenti_ruoli(int $div, array $ruoli): array
{
    if (!$ruoli) return [];
    $st = db()->prepare('SELECT u.id FROM utenti u JOIN utenti_accessi a ON a.utente_id = u.id WHERE u.attivo = 1 AND a.divisione_id = ? AND a.ruolo IN (' . implode(',', array_fill(0, count($ruoli), '?')) . ')');
    $st->execute(array_merge([$div], $ruoli)); return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
}
/** Utenti dell'ufficio personale della divisione (permesso ferie o personale in modifica). */
function ferie_utenti_personale(int $div): array
{
    $P = permessi_div($div); $R = array_keys(array_filter($P, fn($f) => ($f['str_ferie'] ?? 'N') === 'M' || ($f['str_personale'] ?? 'N') === 'M'));
    return ferie_utenti_ruoli($div, $R);
}
/** Ruolo dell'utente nella divisione ('admin' per l'amministratore generale). */
function ferie_ruolo_utente(int $uid, int $div): string
{
    static $C = []; $k = "$uid|$div"; if (isset($C[$k])) return $C[$k];
    return $C[$k] = ferie_ruolo_leggi($uid, $div);
}
function ferie_ruolo_leggi(int $uid, int $div): string
{
    $st = db()->prepare('SELECT u.ruolo g, a.ruolo FROM utenti u LEFT JOIN utenti_accessi a ON a.utente_id = u.id AND a.divisione_id = ? WHERE u.id = ?'); $st->execute([$div, $uid]); $x = $st->fetch();
    return $x ? ($x['g'] === 'admin' ? 'admin' : (string)($x['ruolo'] ?? '')) : '';
}
/** L'utente può autorizzare questo passo (non la propria richiesta, salvo l'amministratore generale). */
function ferie_puo_autorizzare(array $f, int $uid): bool
{
    if ($f['stato'] !== 'richiesta' || !$uid) return false;
    $F = ferie_flusso((int)$f['divisione_id']); $p = $F[(int)$f['passo'] - 1] ?? null; if (!$p) return false;
    $r = ferie_ruolo_utente($uid, (int)$f['divisione_id']);
    $du = array_key_exists('dip_utente', $f) ? (int)$f['dip_utente'] : (int)db()->query('SELECT utente_id FROM dipendenti WHERE id = ' . (int)$f['dipendente_id'])->fetchColumn();
    if ($r !== 'admin' && $du === $uid) return false;
    return $r === 'admin' || in_array($r, (array)$p['ruoli'], true);
}
/** Passi (1, 2, …) che l'utente autorizza nella divisione. */
function ferie_passi_utente(int $div, int $uid): array
{
    $r = ferie_ruolo_utente($uid, $div); $o = [];
    foreach (ferie_flusso($div) as $i => $p) if ($r === 'admin' || in_array($r, (array)$p['ruoli'], true)) $o[] = $i + 1;
    return $o;
}

/* ---------------- documento ---------------- */
function ferie_numero(array $f): string { return 'FER ' . $f['anno'] . '/' . $f['numero'] . ((int)($f['revisione'] ?? 0) ? ' rett. ' . (int)$f['revisione'] : ''); }
function ferie_doc(int $id): array
{
    $f = db()->query("SELECT f.*, d.cognome, d.nome dnome, d.utente_id dip_utente, d.mansione_id FROM v_pers_ferie f JOIN dipendenti d ON d.id = f.dipendente_id WHERE f.id = $id")->fetch();
    if (!$f) errore('Richiesta non trovata.', 404);
    return $f;
}
/** v227: giorni di più richieste in una sola lettura (elenchi e colleghi), poi ferie_giorni li prende da qui. */
function ferie_giorni_carica(array $ids): void
{
    $ids = array_values(array_diff(array_unique(array_map('intval', $ids)), array_keys($GLOBALS['FERIE_GIORNI'] ?? []))); if (!$ids) return;
    foreach ($ids as $i) $GLOBALS['FERIE_GIORNI'][$i] = [];
    foreach (array_chunk($ids, 500) as $ch) foreach (db()->query('SELECT ferie_id, data, tipo, ore FROM pers_ferie_giorni WHERE ferie_id IN (' . implode(',', $ch) . ') ORDER BY data, tipo') as $g)
        $GLOBALS['FERIE_GIORNI'][(int)$g['ferie_id']][] = ['data' => $g['data'], 'tipo' => $g['tipo'], 'ore' => $g['ore'] === null ? null : (float)$g['ore']];
}
function ferie_giorni(int $id): array
{
    if (isset($GLOBALS['FERIE_GIORNI'][$id])) return $GLOBALS['FERIE_GIORNI'][$id];
    return array_map(fn($g) => ['data' => $g['data'], 'tipo' => $g['tipo'], 'ore' => $g['ore'] === null ? null : (float)$g['ore']],
        db()->query("SELECT data, tipo, ore FROM pers_ferie_giorni WHERE ferie_id = $id ORDER BY data, tipo")->fetchAll());
}
/** Testo breve dei giorni: «3-7 ago (5 giorni di ferie) · 12 ago permesso 2 h». */
function ferie_testo_giorni(array $G): string
{
    $o = []; $fe = array_values(array_filter($G, fn($g) => $g['tipo'] === 'ferie'));
    $blocchi = []; foreach ($fe as $g) { $u = end($blocchi); if ($u && date('Y-m-d', strtotime($u[1] . ' +1 day')) === $g['data']) $blocchi[key($blocchi)][1] = $g['data']; else $blocchi[] = [$g['data'], $g['data']]; }
    $d = fn($x) => (int)substr($x, 8) . ' ' . substr(MESI_IT[(int)substr($x, 5, 2)], 0, 3);
    foreach ($blocchi as [$a, $b]) $o[] = $a === $b ? $d($a) : $d($a) . '–' . $d($b);
    $s = $fe ? implode(', ', $o) . ' (' . count($fe) . (count($fe) === 1 ? ' giorno' : ' giorni') . ' di ferie)' : '';
    foreach ($G as $g) if ($g['tipo'] === 'permesso') $s .= ($s ? ' · ' : '') . $d($g['data']) . ' permesso ' . str_replace('.', ',', rtrim(rtrim(number_format((float)$g['ore'], 2, '.', ''), '0'), '.')) . ' h';
    return $s;
}
function ferie_json(array $f, int $uid = 0): array
{
    $G = ferie_giorni((int)$f['id']); $F = ferie_flusso((int)$f['divisione_id']);
    return ['id' => (int)$f['id'], 'numero' => ferie_numero($f), 'data' => $f['data'], 'dipendenteId' => (int)$f['dipendente_id'], 'dipendente' => trim($f['cognome'] . ' ' . $f['dnome']),
        'stato' => $f['stato'], 'statoNome' => $f['stato'] === 'richiesta' ? 'In attesa: ' . ($F[(int)$f['passo'] - 1]['nome'] ?? 'autorizzazione') : (FERIE_STATI[$f['stato']] ?? $f['stato']),
        'passo' => (int)$f['passo'], 'passi' => count($F), 'revisione' => (int)($f['revisione'] ?? 0), 'note' => $f['note'] ?? '', 'giorni' => $G, 'testo' => ferie_testo_giorni($G),
        'nFerie' => count(array_filter($G, fn($g) => $g['tipo'] === 'ferie')), 'orePermesso' => array_sum(array_map(fn($g) => $g['tipo'] === 'permesso' ? (float)$g['ore'] : 0, $G)),
        'creato' => $f['creato'], 'creatoDa' => $f['creato_da'], 'puoAutorizzare' => $uid ? ferie_puo_autorizzare($f, $uid) : false];
}
/** Storico del documento e richieste dei colleghi con lo stesso ruolo (stesso ruolo dell'utente o, senza utente, stessa mansione) negli stessi mesi. */
function ferie_dettaglio(array $f): array
{
    $E = array_map(fn($e) => ['quando' => $e['quando'], 'utente' => $e['utente'], 'azione' => $e['azione'], 'passo' => (int)$e['passo'], 'note' => $e['note'], 'giorni' => $e['giorni'] ? ferie_testo_giorni(json_decode($e['giorni'], true) ?: []) : ''],
        db()->query('SELECT * FROM pers_ferie_eventi WHERE ferie_id = ' . (int)$f['id'] . ' ORDER BY id')->fetchAll());
    $G = ferie_giorni((int)$f['id']); $div = (int)$f['divisione_id']; $ruolo = ''; $ruoloNome = '';
    if ($f['dip_utente']) { $ruolo = ferie_ruolo_utente((int)$f['dip_utente'], $div); $ruoloNome = ruoli_div($div)[$ruolo] ?? $ruolo; }
    $stessi = [];
    if ($G) {
        $dal = substr($G[0]['data'], 0, 7) . '-01'; $al = date('Y-m-t', strtotime(substr(end($G)['data'], 0, 7) . '-01'));
        if ($ruolo !== '' && $ruolo !== 'admin') $w = "d.utente_id IN (SELECT utente_id FROM utenti_accessi WHERE divisione_id = $div AND ruolo = " . db()->quote($ruolo) . ')';
        elseif ($f['mansione_id']) { $w = 'd.mansione_id = ' . (int)$f['mansione_id']; $ruoloNome = (string)db()->query('SELECT valore FROM str_tabelle WHERE id = ' . (int)$f['mansione_id'])->fetchColumn(); }
        else $w = '0';
        $X = db()->query("SELECT f.id, f.stato, f.dipendente_id, CONCAT(d.cognome, ' ', d.nome) n FROM v_pers_ferie f JOIN dipendenti d ON d.id = f.dipendente_id
            WHERE f.azienda_id = " . (int)$f['azienda_id'] . " AND f.stato IN ('richiesta', 'autorizzata') AND f.id <> " . (int)$f['id'] . " AND $w
            AND EXISTS (SELECT 1 FROM pers_ferie_giorni g WHERE g.ferie_id = f.id AND g.data BETWEEN '$dal' AND '$al') ORDER BY d.cognome, d.nome")->fetchAll();
        ferie_giorni_carica(array_column($X, 'id'));
        foreach ($X as $x) {
            $GG = array_values(array_filter(ferie_giorni((int)$x['id']), fn($g) => $g['data'] >= $dal && $g['data'] <= $al));
            $sov = count(array_intersect(array_column($GG, 'data'), array_column($G, 'data')));
            $stessi[] = ['id' => (int)$x['id'], 'dipendente' => $x['n'], 'stato' => $x['stato'], 'giorni' => $GG, 'testo' => ferie_testo_giorni($GG), 'sovrapposti' => $sov];
        }
    }
    return ['eventi' => $E, 'ruolo' => $ruoloNome, 'stessoRuolo' => $stessi, 'flusso' => array_map(fn($p) => ['nome' => $p['nome']], ferie_flusso($div))];
}
/** Giorni validi della richiesta: date, tipo, ore del permesso; nessun giorno già in un'altra richiesta attiva del dipendente. */
function ferie_giorni_validi(int $dip, array $in, int $escludi, bool $passato): array
{
    $G = []; $oggi = pr_oggi();
    foreach ($in as $g) {
        $d = data_iso($g['data'] ?? '', 'giorno'); if (!$d) continue; $t = ($g['tipo'] ?? '') === 'permesso' ? 'permesso' : 'ferie';
        if (!$passato && $d < $oggi) errore('Il ' . date('d/m/Y', strtotime($d)) . ' è già passato: per i giorni passati rivolgiti all\'ufficio personale.');
        $ore = null; if ($t === 'permesso') { $ore = round((float)str_replace(',', '.', (string)($g['ore'] ?? 0)) * 4) / 4; if ($ore <= 0 || $ore > 12) errore('Permesso del ' . date('d/m/Y', strtotime($d)) . ': indica le ore (da 0,25 a 12).'); }
        $G["$d|$t"] = ['data' => $d, 'tipo' => $t, 'ore' => $ore];
    }
    if (!$G) errore('Scegli almeno un giorno.');
    foreach ($G as $g) if ($g['tipo'] === 'ferie' && isset($G[$g['data'] . '|permesso'])) errore('Il ' . date('d/m/Y', strtotime($g['data'])) . ' hai indicato sia le ferie sia un permesso: scegline uno.');
    ksort($G);
    $date = array_unique(array_column($G, 'data'));
    $st = db()->prepare("SELECT g.data, h.anno, h.numero FROM pers_ferie_giorni g JOIN pers_ferie f ON f.id = g.ferie_id JOIN md_teste h ON h.id = f.testa_id
        WHERE f.dipendente_id = ? AND f.id <> ? AND h.stato IN ('richiesta', 'autorizzata') AND g.data IN (" . implode(',', array_fill(0, count($date), '?')) . ') LIMIT 1');
    $st->execute(array_merge([$dip, $escludi], $date));
    if ($x = $st->fetch()) errore('Il ' . date('d/m/Y', strtotime($x['data'])) . ' è già nella richiesta FER ' . $x['anno'] . '/' . $x['numero'] . ': rettifica quella.');
    return array_values($G);
}
/**
 * Nuova richiesta ($id = 0) o rettifica di una richiesta (cambia i giorni dello stesso documento, revisione + 1, il flusso riparte dal primo passo).
 * $chi: utente che scrive; $uid: suo id (per le notifiche); $passato: si possono indicare giorni già passati (ufficio personale).
 */
function ferie_scrivi(int $id, int $dip, int $az, int $div, array $giorni, string $note, string $chi, int $uid, bool $passato): array
{
    $pdo = db(); $pdo->beginTransaction(); $GLOBALS['FERIE_GIORNI'] = [];
    if ($id) { $f = ferie_doc($id); if ($f['stato'] === 'annullata') errore('La richiesta è annullata: fanne una nuova.'); $dip = (int)$f['dipendente_id']; }
    $G = ferie_giorni_validi($dip, $giorni, $id, $passato);
    if ($id) {
        gen_scrivi('ferie', $id, ['stato' => 'richiesta', 'note' => mb_substr($note, 0, 2000), 'revisione' => (int)$f['revisione'] + 1, 'passo' => 1], $chi);
        $pdo->prepare('DELETE FROM pers_ferie_giorni WHERE ferie_id = ?')->execute([$id]); $azione = 'rettifica';
    } else {
        $id = gen_scrivi('ferie', 0, ['azienda_id' => $az, 'divisione_id' => $div, 'data' => pr_oggi(), 'stato' => 'richiesta', 'note' => mb_substr($note, 0, 2000), 'revisione' => 0, 'dipendente_id' => $dip, 'passo' => 1], $chi);
        $azione = 'richiesta';
    }
    $ins = $pdo->prepare('INSERT INTO pers_ferie_giorni (ferie_id, data, tipo, ore) VALUES (?, ?, ?, ?)');
    foreach ($G as $g) $ins->execute([$id, $g['data'], $g['tipo'], $g['ore']]);
    ferie_evento($id, $chi, $azione, 0, $note, $G);
    $pdo->commit();
    $f = ferie_doc($id);
    ferie_notifica($f, array_merge(ferie_utenti_ruoli($div, (array)(ferie_flusso($div)[0]['ruoli'] ?? [])), ferie_utenti_personale($div)),
        ($azione === 'rettifica' ? 'Rettifica della richiesta di ferie' : 'Richiesta di ferie e permessi') . ': ' . trim($f['cognome'] . ' ' . $f['dnome']) . "\n" . ferie_testo_giorni($G), $uid);
    return $f;
}
function ferie_evento(int $id, string $chi, string $azione, int $passo, string $note, ?array $G = null): void
{
    db()->prepare('INSERT INTO pers_ferie_eventi (ferie_id, quando, utente, azione, passo, note, giorni) VALUES (?, UTC_TIMESTAMP(), ?, ?, ?, ?, ?)')
        ->execute([$id, mb_substr($chi, 0, 60), $azione, $passo, mb_substr($note, 0, 500), $G === null ? null : json_encode($G)]);
}
/** Autorizza (passo corrente; all'ultimo la richiesta è autorizzata), rifiuta o annulla. */
function ferie_azione(int $id, string $azione, string $note, string $chi, int $uid, bool $gestore): array
{
    $f = ferie_doc($id); $div = (int)$f['divisione_id']; $F = ferie_flusso($div); $dipU = (int)$f['dip_utente'];
    $nome = trim($f['cognome'] . ' ' . $f['dnome']); $txt = ferie_testo_giorni(ferie_giorni($id));
    if ($azione === 'annulla') {
        if (!in_array($f['stato'], ['richiesta', 'autorizzata'], true)) errore('La richiesta non è più attiva.');
        if (!$gestore && $dipU !== $uid) errore('Solo il dipendente o l\'ufficio personale annullano la richiesta.', 403);
        gen_scrivi('ferie', $id, ['stato' => 'annullata', 'passo' => 0], $chi); ferie_evento($id, $chi, 'annulla', 0, $note);
        ferie_notifica($f, array_merge(ferie_utenti_personale($div), [$dipU]), "Richiesta di ferie annullata: $nome\n$txt", $uid);
        return ferie_doc($id);
    }
    if (!ferie_puo_autorizzare($f, $uid)) errore('Non puoi autorizzare questo passo della richiesta.', 403);
    $passo = (int)$f['passo'];
    if ($azione === 'rifiuta') {
        if (trim($note) === '') errore('Scrivi il motivo del rifiuto.');
        gen_scrivi('ferie', $id, ['stato' => 'rifiutata', 'passo' => 0], $chi); ferie_evento($id, $chi, 'rifiuta', $passo, $note);
        ferie_notifica($f, array_merge([$dipU], ferie_utenti_personale($div)), "Ferie NON autorizzate: $nome\n$txt\nMotivo: $note", $uid);
        return ferie_doc($id);
    }
    // v227: chi autorizza anche i passi successivi (es. l'amministratore, o un ruolo presente in più passi) li autorizza tutti in una volta: non deve autorizzare di nuovo la stessa richiesta
    $r = ferie_ruolo_utente($uid, $div);
    $finito = false;
    for (;;) {
        ferie_evento($id, $chi, 'approva', $passo, $passo === (int)$f['passo'] ? $note : 'stesso autorizzatore del passo precedente');
        if ($passo >= count($F)) { $finito = true; break; }
        $passo++;
        if (!($r === 'admin' || in_array($r, (array)($F[$passo - 1]['ruoli'] ?? []), true))) break;
    }
    if (!$finito) {
        gen_scrivi('ferie', $id, ['passo' => $passo], $chi);
        ferie_notifica($f, ferie_utenti_ruoli($div, (array)($F[$passo - 1]['ruoli'] ?? [])), "Ferie da autorizzare ({$F[$passo - 1]['nome']}): $nome\n$txt", $uid);
    } else {
        gen_scrivi('ferie', $id, ['stato' => 'autorizzata', 'passo' => 0], $chi);
        ferie_notifica($f, array_merge([$dipU], ferie_utenti_personale($div)), "Ferie autorizzate: $nome\n$txt", $uid);
    }
    return ferie_doc($id);
}
/** Notifica (campanella e app) con il collegamento al documento; email a chi ce l'ha. */
function ferie_notifica(array $f, array $dest, string $testo, int $escludi = 0): void
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $dest), fn($i) => $i && $i !== $escludi))); if (!$ids) return;
    $ins = db()->prepare('INSERT INTO notifiche (utente_id, ts, azienda_id, divisione_id, link, testo) VALUES (?, UTC_TIMESTAMP(), ?, ?, ?, ?)');
    foreach ($ids as $i) $ins->execute([$i, $f['azienda_id'], $f['divisione_id'], '#ferie/' . $f['id'], mb_substr($testo, 0, 500)]);
    $em = array_filter(db()->query('SELECT email FROM utenti WHERE attivo = 1 AND email <> \'\' AND id IN (' . implode(',', $ids) . ')')->fetchAll(PDO::FETCH_COLUMN), fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL));
    if (!$em) return;
    try { invia_email(implode(',', $em), strtok($testo, "\n") . ' · ' . ferie_numero($f), $testo . "\n\nApri la richiesta: " . (function_exists('ev_url') ? ev_url() : url_app()) . '#ferie/' . $f['id'] . "\n\n— " . nome_app() . ' (messaggio automatico)'); }
    catch (Throwable $e) { registra('email_errore', 'ferie ' . $f['id'] . ': ' . mb_substr($e->getMessage(), 0, 200)); }
}

/* ---------------- presenze e scadenze ---------------- */
/** Giorni autorizzati (giustificativi) nel periodo: dipendente => data => ['codice' => FE|RO, 'ore' => …, 'doc' => numero]. */
function ferie_giustificativi(int $az, string $dal, string $al, ?array $dip = null): array
{
    $o = [];
    foreach (db()->query("SELECT f.dipendente_id, g.data, g.tipo, g.ore, h.anno, h.numero FROM pers_ferie_giorni g JOIN pers_ferie f ON f.id = g.ferie_id JOIN md_teste h ON h.id = f.testa_id
        WHERE h.azienda_id = $az AND h.stato = 'autorizzata' AND g.data BETWEEN " . db()->quote($dal) . ' AND ' . db()->quote($al) . ($dip !== null ? ' AND f.dipendente_id IN (' . (implode(',', array_map('intval', $dip)) ?: '0') . ')' : '')) as $r)
        $o[(int)$r['dipendente_id']][$r['data']] = ['codice' => FERIE_GIUST[$r['tipo']], 'ore' => $r['ore'] === null ? null : (float)$r['ore'], 'doc' => 'FER ' . $r['anno'] . '/' . $r['numero']];
    return $o;
}
/** Scadenze del dipendente (solo per i ruoli indicati nei parametri): mese, entro, se l'ha già chiesto, se è bloccato. */
function ferie_scadenze(array $d, ?string $oggi = null): array
{
    $az = (int)$d['azienda_id']; $cfg = ferie_cfg($az); $oggi = $oggi ?? pr_oggi(); if (empty($cfg['attivo']) || empty($d['utente_id'])) return [];
    $div = divisione_di($az, 'strade'); if (!$div || !in_array(ferie_ruolo_utente((int)$d['utente_id'], $div), (array)$cfg['ruoli'], true)) return [];
    $o = []; $y = (int)substr($oggi, 0, 4);
    foreach ((array)$cfg['regole'] as $r) {
        $m = (int)($r['mese'] ?? 0); if ($m < 1 || $m > 12 || !preg_match('/^\d{2}-\d{2}$/', (string)($r['entro'] ?? ''))) continue;
        $entro = "$y-{$r['entro']}"; $ini = sprintf('%04d-%02d-01', $y, $m); $fine = date('Y-m-t', strtotime($ini));
        if ($entro > $ini) { $ini = date('Y-m-d', strtotime("$ini +1 year")); $fine = date('Y-m-t', strtotime($ini)); }   // scadenza dopo l'inizio del mese: vale per l'anno dopo
        if ($oggi > $fine) continue;
        $fatto = (bool)db()->query("SELECT 1 FROM pers_ferie f JOIN md_teste h ON h.id = f.testa_id JOIN pers_ferie_giorni g ON g.ferie_id = f.id WHERE f.dipendente_id = " . (int)$d['id']
            . " AND h.stato IN ('richiesta', 'autorizzata') AND g.tipo = 'ferie' AND g.data BETWEEN '$ini' AND '$fine' LIMIT 1")->fetchColumn();
        $o[] = ['mese' => $m, 'meseNome' => MESI_IT[$m], 'anno' => (int)substr($ini, 0, 4), 'entro' => $entro, 'fatto' => $fatto, 'bloccato' => !$fatto && $oggi > $entro && $oggi <= $fine,
            'giorniMancanti' => (int)floor((strtotime($entro) - strtotime($oggi)) / 86400)];
    }
    return $o;
}
/** Messaggio di blocco della timbratura di inizio (null se può timbrare). */
function ferie_blocco(array $d, ?string $oggi = null): ?string
{
    foreach (ferie_scadenze($d, $oggi) as $s) if ($s['bloccato'])
        return 'Non hai chiesto le ferie di ' . $s['meseNome'] . ' entro il ' . date('d/m', strtotime($s['entro'])) . ': finché non le chiedi non puoi timbrare l\'inizio del lavoro. Chiedile da «Ferie e permessi».';
    return null;
}

/* ---------------- dati per il gestionale e per l'app ---------------- */
/** Dipendente in forza collegato all'utente nell'azienda (null se non c'è). */
function ferie_dip_utente(int $uid, int $az): ?array
{
    if (!$uid) return null;
    $st = db()->prepare("SELECT * FROM v_dipendenti_strade WHERE utente_id = ? AND azienda_id = ? AND stato = 'in_forza' ORDER BY id LIMIT 1"); $st->execute([$uid, $az]);
    return $st->fetch() ?: null;
}
/** Elenco delle richieste (json) con il filtro indicato, le più recenti prima. */
function ferie_elenco(string $w, array $p, int $uid, int $max = 300): array
{
    $st = db()->prepare("SELECT f.*, d.cognome, d.nome dnome, d.utente_id dip_utente, d.mansione_id FROM v_pers_ferie f JOIN dipendenti d ON d.id = f.dipendente_id WHERE $w ORDER BY f.id DESC LIMIT $max"); $st->execute($p);
    $R = $st->fetchAll(); ferie_giorni_carica(array_column($R, 'id'));
    return array_map(fn($f) => ferie_json($f, $uid), $R);
}
/** Può vedere la richiesta: il dipendente, chi l'ha scritta, chi autorizza un passo del flusso, chi vede tutte le richieste. */
function ferie_vede(array $f, int $uid, bool $tutte): bool
{
    return $tutte || ($uid && ((int)$f['dip_utente'] === $uid || ferie_passi_utente((int)$f['divisione_id'], $uid)));
}
/**
 * Dati della pagina: le mie richieste, quelle da autorizzare (passo corrente che l'utente autorizza), tutte (se le vede), scadenze.
 * $tutte: vede le richieste di tutti; $gestisce: ufficio personale (richieste per altri, giorni passati, parametri).
 */
function ferie_dati(int $az, int $div, int $uid, bool $tutte, bool $gestisce, int $anno): array
{
    $dip = ferie_dip_utente($uid, $az); $dal = "$anno-01-01"; $al = "$anno-12-31";
    $inAnno = "EXISTS (SELECT 1 FROM pers_ferie_giorni g WHERE g.ferie_id = f.id AND g.data BETWEEN '$dal' AND '$al')";
    $miei = $dip ? ferie_elenco("f.dipendente_id = ? AND ($inAnno OR f.stato = 'richiesta')", [(int)$dip['id']], $uid) : [];
    $da = [];
    $passi = ferie_passi_utente($div, $uid);
    if ($passi) $da = array_values(array_filter(ferie_elenco("f.azienda_id = ? AND f.stato = 'richiesta' AND f.passo IN (" . implode(',', $passi) . ')', [$az], $uid), fn($x) => $x['puoAutorizzare']));
    $tutti = $tutte ? ferie_elenco("f.azienda_id = ? AND ($inAnno OR f.stato = 'richiesta')", [$az], $uid, 2000) : [];
    $o = ['anno' => $anno, 'oggi' => pr_oggi(), 'dipendente' => $dip ? ['id' => (int)$dip['id'], 'nome' => trim($dip['cognome'] . ' ' . $dip['nome'])] : null,
        'miei' => $miei, 'daAutorizzare' => $da, 'tutte' => $tutti, 'scadenze' => $dip ? ferie_scadenze($dip) : [], 'stati' => FERIE_STATI,
        'flusso' => array_map(fn($p) => ['nome' => $p['nome']], ferie_flusso($div)), 'autorizza' => $passi ? 1 : 0, 'vedeTutte' => $tutte ? 1 : 0, 'gestisce' => $gestisce ? 1 : 0];
    if ($gestisce) {
        $o['dipendenti'] = array_map(fn($d) => ['id' => (int)$d['id'], 'nome' => $d['n']], db()->query("SELECT id, CONCAT(cognome, ' ', nome) n FROM v_dipendenti_strade WHERE azienda_id = $az AND stato = 'in_forza' ORDER BY cognome, nome")->fetchAll());
        $o['cfg'] = ferie_cfg($az); $o['ruoli'] = ruoli_div($div);
    }
    return $o;
}
/** Dettaglio di una richiesta (con lo storico e le ferie dei colleghi con lo stesso ruolo). */
function ferie_doc_dati(int $id, int $uid, bool $tutte, bool $gestisce): array
{
    $f = ferie_doc($id); if (!ferie_vede($f, $uid, $tutte)) errore('Non puoi vedere questa richiesta.', 403);
    $j = ferie_json($f, $uid);
    $mio = $uid && (int)$f['dip_utente'] === $uid;
    $j['puoRettificare'] = in_array($f['stato'], ['richiesta', 'autorizzata', 'rifiutata'], true) && ($mio || $gestisce) ? 1 : 0;
    $j['puoAnnullare'] = in_array($f['stato'], ['richiesta', 'autorizzata'], true) && ($mio || $gestisce) ? 1 : 0;
    return $j + ferie_dettaglio($f);
}
/** Salva i parametri delle scadenze (ufficio personale). */
function ferie_cfg_salva(int $az, int $div, array $in): array
{
    $R = ruoli_div($div); $reg = [];
    foreach ((array)($in['regole'] ?? []) as $r) {
        $m = (int)($r['mese'] ?? 0); $e = (string)($r['entro'] ?? '');
        if (preg_match('/^(\d{4}-)?(\d{2})-(\d{2})$/', $e, $x)) $e = "$x[2]-$x[3]";
        if ($m < 1 || $m > 12) continue;
        if (!preg_match('/^(\d{2})-(\d{2})$/', $e, $x) || !checkdate((int)$x[1], (int)$x[2], 2024)) errore('Scadenza per ' . MESI_IT[$m] . ': indica giorno e mese.');
        $reg[] = ['mese' => $m, 'entro' => $e];
    }
    $c = ['attivo' => empty($in['attivo']) ? 0 : 1, 'ruoli' => array_values(array_filter((array)($in['ruoli'] ?? []), fn($r) => isset($R[$r]))), 'regole' => $reg];
    db()->prepare('INSERT INTO impostazioni (chiave, valore) VALUES (?, ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)')->execute(["ferie_cfg_$az", json_encode($c, JSON_UNESCAPED_UNICODE)]);
    return $c;
}

/** v227 (migrazione): le richieste ferme a un passo che chi ha autorizzato il passo precedente può autorizzare (es. l'amministratore) si completano con la sua autorizzazione. */
function ferie_completa_stesso_autorizzatore(): int
{
    $n = 0;
    foreach (db()->query("SELECT f.id, f.passo, f.divisione_id FROM v_pers_ferie f WHERE f.stato = 'richiesta' AND f.passo > 1")->fetchAll() as $f) {
        $id = (int)$f['id'];
        $e = db()->query("SELECT e.utente, u.id uid FROM pers_ferie_eventi e JOIN utenti u ON u.username = e.utente WHERE e.ferie_id = $id AND e.azione = 'approva' AND e.passo = " . ((int)$f['passo'] - 1)
            . " AND e.id > COALESCE((SELECT MAX(id) FROM pers_ferie_eventi WHERE ferie_id = $id AND azione IN ('richiesta', 'rettifica')), 0) ORDER BY e.id DESC LIMIT 1")->fetch();
        if (!$e || !ferie_puo_autorizzare(ferie_doc($id), (int)$e['uid'])) continue;
        ferie_azione($id, 'approva', 'stesso autorizzatore del passo precedente', $e['utente'], (int)$e['uid'], false); $n++;
    }
    return $n;
}
