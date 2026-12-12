<?php
/**
 * v256: listini ricostruiti dei fornitori e storico dei prezzi d'acquisto.
 * - Listino ufficiale: documenti LIF (lib/listini.php), autorizzati e con la validità.
 * - Listino ricostruito: per fornitore, gli articoli che non sono nel suo listino ufficiale in vigore, con l'ultimo prezzo trovato nei documenti
 *   (ordini OF, DDT DF, fatture FF e carichi di magazzino CM del gestionale, non in bozza né annullati) e negli ultimi acquisti di Project.
 * - Storico: la vista v_forn_prezzi unisce le righe dei documenti (nessun dato copiato) e forn_prezzi_project, che conserva ogni ultimo prezzo
 *   d'acquisto letto da Project con la sua data (in articoli_ultimo_acquisto resta solo l'ultimo).
 * Prezzo proposto (richiesta d'acquisto e documenti): listino ufficiale in vigore, altrimenti l'ultimo prezzo del listino ricostruito, con data e documento.
 * v257: storico completo degli acquisti di Project (righe dei documenti dei fornitori di docrig, solo i campi che servono: agente 1.5.0) in forn_prezzi_project
 *   con documento, quantità e unità di misura; avviso forte nella richiesta d'acquisto e nell'ordine quando un altro fornitore vende lo stesso articolo a meno
 *   (listino ufficiale in vigore o ultimo prezzo degli ultimi FP_MESI mesi, stessa unità di misura), con «cambia fornitore», «spacchetta» o motivo obbligatorio.
 */
if (!defined('PREVISTO')) exit;

const FP_FONTI = ['OF' => 'Ordine', 'DF' => 'DDT', 'FF' => 'Fattura', 'CM' => 'Carico di magazzino', 'PRJ' => 'Project', 'POR' => 'Portale del fornitore'];   // v359: POR
const FP_MESI = 24;   // prezzi ricostruiti più vecchi non entrano nel confronto tra fornitori (impostazione fp_mesi_confronto)
/** Campi di docrig mandati dall'agente (1.5.0) e righe tenute: solo i documenti dei fornitori (codice F…) con l'articolo. */
const FP_DOCRIG = ['campi' => ['ID', 'ESERCIZIO', 'TIPODOC', 'NUMERODOC', 'DATADOC', 'CODICECF', 'CODICEARTI', 'UNMISURA', 'QUANTITA', 'SCONTI', 'PREZZOUN', 'VALUTA'],
    'filtro' => [['CODICECF', 'inizia', 'F'], ['CODICEARTI', 'pieno', '']]];

function fp_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS forn_prezzi_project (articolo_id INT NOT NULL, fornitore_id INT NOT NULL, data DATE NOT NULL, prezzo DECIMAL(12,4) NOT NULL,
        prj_id BIGINT NULL, rif VARCHAR(40) NULL, um VARCHAR(12) NULL, quantita DECIMAL(14,3) NULL,
        letto DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (articolo_id, fornitore_id, data, prezzo), KEY k_fpp_forn (fornitore_id, articolo_id), KEY k_fpp_prj (prj_id),
        CONSTRAINT fk_fpp_art FOREIGN KEY (articolo_id) REFERENCES articoli(id) ON DELETE CASCADE, CONSTRAINT fk_fpp_forn FOREIGN KEY (fornitore_id) REFERENCES fornitori(id) ON DELETE CASCADE) $T");
    if (tabella_esiste('articoli_ultimo_acquisto'))
        $pdo->exec("INSERT IGNORE INTO forn_prezzi_project (articolo_id, fornitore_id, data, prezzo) SELECT articolo_id, fornitore_id, COALESCE(data, DATE(aggiornato)), prezzo FROM articoli_ultimo_acquisto WHERE prezzo > 0");
    fp_vista($pdo);
}
function fp_vista(PDO $pdo): void
{
    $pdo->exec("CREATE OR REPLACE VIEW v_forn_prezzi AS
        SELECT h.azienda_id, h.fornitore_id, r.articolo_id, h.data, ROUND(r.prezzo * (1 - COALESCE(r.sconto, 0) / 100), 4) prezzo, r.um, r.quantita, " . (colonna_esiste('md_tipi', 'fiscale') ? "IF(t.fiscale <> '', 'FF', t.codice)" : 't.codice') . " fonte, h.id testa_id, r.id riga_id,
            CONCAT(t.codice, ' ', h.anno, '/', h.numero) rif
        FROM md_righe r JOIN md_teste h ON h.id = r.testa_id JOIN md_tipi t ON t.id = h.tipo_id
        WHERE (t.codice IN ('OF', 'DF', 'FF', 'CM')" . (colonna_esiste('md_tipi', 'fiscale') ? " OR (t.fiscale = 'fattura' AND t.ciclo = 'passivo')" : '') . ") AND h.stato NOT IN ('bozza', 'annullato', 'rifiutato') AND h.fornitore_id IS NOT NULL AND r.articolo_id IS NOT NULL AND r.prezzo > 0
        UNION ALL
        SELECT a.azienda_id, p.fornitore_id, p.articolo_id, p.data, p.prezzo, COALESCE(p.um, a.um), p.quantita, 'PRJ', NULL, NULL, COALESCE(p.rif, 'Project')
        FROM forn_prezzi_project p JOIN articoli a ON a.id = p.articolo_id" . (tabella_esiste('forn_prezzi_portale') ? "
        UNION ALL
        SELECT a.azienda_id, p.fornitore_id, p.articolo_id, p.data, p.prezzo, COALESCE(p.um, a.um), NULL, 'POR', NULL, NULL, CONCAT('Portale ', p.codice)
        FROM forn_prezzi_portale p JOIN articoli a ON a.id = p.articolo_id" : ''));   // v359: prezzi netti letti dal portale del fornitore (articoli abbinati)
}
/** v257 (schema 165): documento, quantità e unità di misura delle righe di Project; docrig nella copia di Project (solo i campi e le righe che servono). */
function fp_165(PDO $pdo): void
{
    if (!colonna_esiste('forn_prezzi_project', 'prj_id')) $pdo->exec("ALTER TABLE forn_prezzi_project ADD prj_id BIGINT NULL AFTER prezzo, ADD rif VARCHAR(40) NULL AFTER prj_id, ADD um VARCHAR(12) NULL AFTER rif,
        ADD quantita DECIMAL(14,3) NULL AFTER um, ADD KEY k_fpp_prj (prj_id)");
    fp_vista($pdo);
    $pdo->exec("UPDATE prj_sync_tab SET attiva = 1, chiave = 'ID' WHERE tabella = 'docrig'");
}
/** Prezzo netto di una riga di Project: prezzo unitario meno gli sconti in cascata («10+5»); null se in valuta estera o senza prezzo. */
function fp_prj_netto(array $d): ?float
{
    $v = strtoupper(trim((string)($d['VALUTA'] ?? ''))); if ($v !== '' && $v !== 'EUR' && $v !== 'EU' && $v !== 'E') return null;
    $p = (float)($d['PREZZOUN'] ?? 0); if ($p <= 0) return null;
    foreach (preg_split('/[+\s]+/', str_replace(',', '.', (string)($d['SCONTI'] ?? ''))) as $x) if (is_numeric($x) && (float)$x > 0 && (float)$x < 100) $p *= 1 - (float)$x / 100;
    return round($p, 4);
}
/**
 * Righe dei documenti dei fornitori di Project (docrig) nello storico: quelle nuove o cambiate dall'ultima volta, per ogni azienda che ha i codici Project dei fornitori.
 * Chiamata a fine tabella dal giro dell'agente; le righe eliminate in Project escono dallo storico.
 */
function fp_da_docrig(bool $tutto = false): array
{
    $pdo = db(); if (!tabella_esiste('forn_prezzi_project') || !colonna_esiste('forn_prezzi_project', 'prj_id')) return [];
    $dal = $tutto ? '1900-01-01 00:00:00' : impostazione('fp_docrig_fatto', '1900-01-01 00:00:00'); $ora = $pdo->query('SELECT UTC_TIMESTAMP()')->fetchColumn();
    $n = ['lette' => 0, 'nello_storico' => 0, 'senza_articolo' => 0, 'senza_fornitore' => 0, 'senza_prezzo' => 0, 'tolte' => 0];
    $AZ = $pdo->query("SELECT DISTINCT azienda_id FROM fornitori_amm WHERE codice_project IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN);
    $FO = []; $AR = [];
    foreach ($pdo->query("SELECT azienda_id, fornitore_id, codice_project FROM fornitori_amm WHERE codice_project IS NOT NULL") as $r) $FO[(int)$r['azienda_id']][ltrim($r['codice_project'], "'")] = (int)$r['fornitore_id'];
    foreach ($AZ as $az) foreach ($pdo->query('SELECT id, codice FROM articoli WHERE azienda_id = ' . (int)$az) as $r) $AR[(int)$az][$r['codice']] = (int)$r['id'];
    $del = $pdo->prepare('DELETE FROM forn_prezzi_project WHERE prj_id = ?');
    $primo = !$pdo->query('SELECT 1 FROM forn_prezzi_project WHERE prj_id IS NOT NULL LIMIT 1')->fetchColumn();   // prima volta: niente da riscrivere
    $buf = [];
    $flush = function () use (&$buf, $pdo) { if (!$buf) return;
        $pdo->prepare('INSERT INTO forn_prezzi_project (articolo_id, fornitore_id, data, prezzo, prj_id, rif, um, quantita) VALUES ' . implode(', ', array_fill(0, count($buf), '(?, ?, ?, ?, ?, ?, ?, ?)'))
            . ' ON DUPLICATE KEY UPDATE prj_id = COALESCE(prj_id, VALUES(prj_id)), rif = COALESCE(rif, VALUES(rif)), um = COALESCE(um, VALUES(um)), quantita = COALESCE(quantita, VALUES(quantita))')
            ->execute(array_merge(...$buf)); $buf = []; };
    $st = $pdo->prepare("SELECT dati, eliminato FROM prj_rec WHERE tabella = 'docrig' AND aggiornato >= ?"); $st->execute([$dal]);
    foreach ($st as $r) {
        $d = json_decode($r['dati'], true) ?: []; $id = (int)($d['ID'] ?? 0); $n['lette']++;
        if ($id && !$primo) { $del->execute([$id]); if ($r['eliminato'] !== null) { $n['tolte'] += $del->rowCount(); continue; } }   // riga cambiata: si riscrive
        if ($r['eliminato'] !== null) continue;
        $p = fp_prj_netto($d); if ($p === null) { $n['senza_prezzo']++; continue; }
        $data = substr((string)($d['DATADOC'] ?? ''), 0, 10); if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data) || $data < '1990-01-01') { $n['senza_prezzo']++; continue; }
        $cf = trim((string)($d['CODICECF'] ?? '')); $ca = trim((string)($d['CODICEARTI'] ?? '')); $trovato = false;
        foreach ($AZ as $az) { $f = $FO[(int)$az][$cf] ?? 0; $a = $AR[(int)$az][$ca] ?? 0; if (!$f) continue; if (!$a) { $n['senza_articolo']++; $trovato = true; continue; }
            $q = isset($d['QUANTITA']) ? round((float)$d['QUANTITA'], 3) : null;
            $buf[] = [$a, $f, $data, $p, $id ?: null, mb_substr(trim('Project ' . ($d['TIPODOC'] ?? '') . ' ' . ltrim((string)($d['NUMERODOC'] ?? ''), '0') . (($d['ESERCIZIO'] ?? '') !== '' ? '/' . $d['ESERCIZIO'] : '')), 0, 40),
                mb_substr(trim((string)($d['UNMISURA'] ?? '')), 0, 12) ?: null, $q !== null && abs($q) < 1e11 ? $q : null];
            $n['nello_storico']++; $trovato = true; if (count($buf) >= 500) $flush(); }
        if (!$trovato) $n['senza_fornitore']++;
    }
    $flush();
    $pdo->prepare("INSERT INTO impostazioni (chiave, valore) VALUES ('fp_docrig_fatto', ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)")->execute([$ora]);
    return $n;
}
/** Mesi entro cui un prezzo ricostruito entra nel confronto tra fornitori. */
function fp_mesi(): int { $m = (int)impostazione('fp_mesi_confronto', (string)FP_MESI); return $m > 0 ? min(240, $m) : FP_MESI; }
/**
 * Prezzi noti oggi per gli articoli presso tutti i fornitori attivi: listino ufficiale in vigore, altrimenti l'ultimo prezzo ricostruito degli ultimi fp_mesi() mesi.
 * [articolo][fornitore] => fornitoreId, nome, prezzo, um, origine (listino | ricostruito), listino, data, rif, fonteNome.
 */
function fp_noti(int $az, array $articoli): array
{
    $articoli = array_values(array_unique(array_filter(array_map('intval', $articoli)))); if (!$articoli) return [];
    $SM = function_exists('as_mappa') ? as_mappa($az) : [];   // v367: listini degli articoli sostituiti letti sul nuovo
    $in = implode(',', $SM ? as_espandi($az, $articoli) : $articoli); $oggi = gmdate('Y-m-d'); $lim = gmdate('Y-m-d', strtotime('-' . fp_mesi() . ' months'));
    $NO = []; foreach (db()->query("SELECT id, ragione_sociale FROM fornitori WHERE azienda_id = $az AND attivo = 1") as $r) $NO[(int)$r['id']] = $r['ragione_sociale'];
    $O = [];
    $st = db()->prepare("SELECT h.fornitore_id, r.articolo_id, r.prezzo, r.um, h.oggetto, h.data FROM md_righe r JOIN md_teste h ON h.id = r.testa_id JOIN md_tipi t ON t.id = h.tipo_id
        WHERE t.codice = 'LIF' AND h.stato = 'autorizzato' AND h.azienda_id = ? AND r.articolo_id IN ($in) AND h.data <= ? AND (h.data_fine IS NULL OR h.data_fine >= ?) AND r.prezzo IS NOT NULL ORDER BY h.data DESC, h.id DESC");
    $st->execute([$az, $oggi, $oggi]);
    foreach ($st as $r) { $a = (int)$r['articolo_id']; $a = $SM[$a] ?? $a; $f = (int)$r['fornitore_id']; if (!isset($NO[$f]) || isset($O[$a][$f])) continue;
        $O[$a][$f] = ['fornitoreId' => $f, 'nome' => $NO[$f], 'prezzo' => (float)$r['prezzo'], 'um' => (string)$r['um'], 'origine' => 'listino', 'listino' => $r['oggetto'], 'data' => $r['data'], 'rif' => '', 'fonteNome' => 'Listino ufficiale']; }
    foreach (fp_ultimi($az, $articoli) as $a => $FF) foreach ($FF as $f => $u) {
        if (isset($O[$a][$f]) || !isset($NO[$f]) || $u['data'] < $lim) continue;
        $O[$a][$f] = ['fornitoreId' => $f, 'nome' => $NO[$f], 'prezzo' => $u['prezzo'], 'um' => $u['um'], 'origine' => 'ricostruito', 'listino' => '', 'data' => $u['data'], 'rif' => $u['rif'], 'fonteNome' => $u['fonteNome']]; }
    return $O;
}
/** Stessa unità di misura (o una delle due non indicata). */
function fp_um_ok(string $a, string $b): bool { $a = mb_strtolower(trim($a)); $b = mb_strtolower(trim($b)); return $a === '' || $b === '' || $a === $b; }
/**
 * Fornitori che vendono a meno: per ogni riga [chiave, articolo, fornitore scelto, prezzo netto, um, altri prezzi (es. offerte della RdA)] l'elenco dei prezzi più bassi
 * di altri fornitori, dal più conveniente. Ritorna [chiave => [..]] solo per le righe con alternative.
 */
function fp_piu_bassi(int $az, array $righe, ?array $noti = null): array
{
    $noti ??= fp_noti($az, array_column($righe, 1)); $O = [];
    foreach ($righe as [$k, $a, $f, $p, $um, $altri]) {
        if (!$a || $p === null || $p <= 0) continue; $C = [];
        foreach (array_merge(array_values($noti[$a] ?? []), (array)$altri) as $c) { $cf = (int)$c['fornitoreId'];
            if ($cf === (int)$f || !fp_um_ok((string)($c['um'] ?? ''), (string)$um) || (float)$c['prezzo'] >= $p - 0.00005) continue;
            if (!isset($C[$cf]) || (float)$c['prezzo'] < $C[$cf]['prezzo']) $C[$cf] = $c + ['risparmio' => round($p - (float)$c['prezzo'], 4), 'perc' => round(100 * ($p - (float)$c['prezzo']) / $p, 1)]; }
        if ($C) { usort($C, fn($x, $y) => $x['prezzo'] <=> $y['prezzo']); $O[$k] = array_values($C); }
    }
    return $O;
}
/** Testo dell'avviso per il registro (righe e fornitori più convenienti). */
function fp_avviso_testo(array $alt, array $nomi): string
{
    $t = []; foreach ($alt as $k => $L) { $b = $L[0]; $t[] = ($nomi[$k] ?? "riga $k") . ': ' . $b['nome'] . ' ' . number_format((float)$b['prezzo'], 4, ',', '.') . ' € (' . ($b['origine'] === 'listino' ? 'listino ' . $b['listino'] : ($b['origine'] === 'offerta' ? 'offerta nella RdA' : trim($b['rif'] . ' del ' . date('d/m/Y', strtotime($b['data']))))) . ', −' . $b['perc'] . '%)'; }
    return implode("\n", $t);
}
/** Da Project: un ultimo prezzo d'acquisto nuovo o cambiato entra nello storico (chiamata dall'importazione degli articoli). */
function fp_da_project(int $articolo, int $fornitore, float $prezzo, ?string $data): void
{
    if ($prezzo <= 0 || !tabella_esiste('forn_prezzi_project')) return;
    db()->prepare('INSERT IGNORE INTO forn_prezzi_project (articolo_id, fornitore_id, data, prezzo) VALUES (?, ?, ?, ?)')->execute([$articolo, $fornitore, $data ?: gmdate('Y-m-d'), round($prezzo, 4)]);
}
function fp_riga(array $r): array
{
    return ['data' => $r['data'], 'prezzo' => (float)$r['prezzo'], 'um' => (string)($r['um'] ?? ''), 'quantita' => $r['quantita'] !== null ? (float)$r['quantita'] : null,
        'fonte' => $r['fonte'], 'fonteNome' => FP_FONTI[$r['fonte']] ?? $r['fonte'], 'rif' => $r['rif'], 'testaId' => $r['testa_id'] ? (int)$r['testa_id'] : null];
}
/** Storico dei prezzi di un articolo presso un fornitore (dal più recente). */
function fp_storico(int $az, int $forn, int $art): array
{
    $ids = function_exists('as_espandi') ? as_espandi($az, [$art]) : [$art];   // v367: anche lo storico degli articoli che ha sostituito
    $st = db()->prepare('SELECT * FROM v_forn_prezzi WHERE azienda_id = ? AND fornitore_id = ? AND articolo_id IN (' . implode(',', array_map('intval', $ids)) . ') ORDER BY data DESC, riga_id DESC LIMIT 200'); $st->execute([$az, $forn]);
    return array_map('fp_riga', $st->fetchAll());
}
/** Ultimo prezzo trovato per ogni coppia articolo-fornitore richiesta (fornitori: tutti quelli con prezzi se vuoto). [articolo][fornitore] => riga + n. */
function fp_ultimi(int $az, array $articoli, array $fornitori = []): array
{
    $articoli = array_values(array_filter(array_map('intval', $articoli))); if (!$articoli) return [];
    $SM = function_exists('as_mappa') ? as_mappa($az) : []; if ($SM) $articoli = as_espandi($az, $articoli);   // v367: lo storico degli articoli sostituiti vale per il nuovo
    $w = 'azienda_id = ' . $az . ' AND articolo_id IN (' . implode(',', $articoli) . ')' . ($fornitori ? ' AND fornitore_id IN (' . implode(',', array_map('intval', $fornitori)) . ')' : '');
    $O = [];
    foreach (db()->query("SELECT * FROM v_forn_prezzi WHERE $w ORDER BY data DESC, riga_id DESC") as $r) {
        $a = (int)$r['articolo_id']; $a = $SM[$a] ?? $a; $f = (int)$r['fornitore_id'];
        if (!isset($O[$a][$f])) $O[$a][$f] = fp_riga($r) + ['n' => 0];
        $O[$a][$f]['n']++;
    }
    return $O;
}
/**
 * Listino ricostruito di un fornitore: articoli con prezzi trovati, l'ultimo prezzo, quanti prezzi, minimo e massimo, se l'articolo è nel listino ufficiale in vigore
 * (e a che prezzo). $tutti = false: solo gli articoli fuori dal listino ufficiale (il listino ricostruito vero e proprio).
 */
function fp_ricostruito(int $az, int $forn, bool $tutti): array
{
    $uff = lif_voci($forn, gmdate('Y-m-d'));
    $st = db()->prepare('SELECT p.*, a.codice, a.descrizione FROM v_forn_prezzi p JOIN articoli a ON a.id = p.articolo_id WHERE p.azienda_id = ? AND p.fornitore_id = ? ORDER BY a.codice, p.data DESC, p.riga_id DESC');
    $st->execute([$az, $forn]); $O = []; $SM = function_exists('as_mappa') ? as_mappa($az) : []; $NOMI = [];
    foreach ($st as $r) {
        $a = (int)$r['articolo_id'];
        if (isset($SM[$a])) { $a = $SM[$a]; $NOMI[$a] ??= db()->query("SELECT codice, descrizione FROM articoli WHERE id = $a")->fetch(); $r['codice'] = $NOMI[$a]['codice']; $r['descrizione'] = $NOMI[$a]['descrizione']; }   // v367
        if (!isset($O[$a])) $O[$a] = ['articoloId' => $a, 'codice' => $r['codice'], 'descrizione' => $r['descrizione'], 'ultimo' => fp_riga($r), 'n' => 0, 'min' => null, 'max' => null,
            'ufficiale' => isset($uff[$a]) ? ['prezzo' => (float)$uff[$a]['prezzo'], 'listino' => $uff[$a]['listino']] : null];
        elseif ($SM && (string)$r['data'] > (string)$O[$a]['ultimo']['data']) $O[$a]['ultimo'] = fp_riga($r);   // v367: righe di articoli diversi riunite
        $p = (float)$r['prezzo']; $O[$a]['n']++; $O[$a]['min'] = $O[$a]['min'] === null ? $p : min($O[$a]['min'], $p); $O[$a]['max'] = $O[$a]['max'] === null ? $p : max($O[$a]['max'], $p);
    }
    return array_values(array_filter($O, fn($x) => $tutti || !$x['ufficiale']));
}
/** Prezzo da proporre: listino ufficiale in vigore, altrimenti l'ultimo del listino ricostruito. */
function fp_prezzo(int $az, int $art, int $forn, ?string $data = null): ?array
{
    if ($lp = listino_fornitore_prezzo($art, $forn, $data)) return ['prezzo' => $lp['prezzo'], 'origine' => 'listino', 'listino' => $lp['listino']];
    $u = fp_ultimi($az, [$art], [$forn])[$art][$forn] ?? null;
    return $u ? ['prezzo' => $u['prezzo'], 'origine' => 'ricostruito', 'data' => $u['data'], 'rif' => $u['rif'], 'fonteNome' => $u['fonteNome']] : null;
}
/** Fornitori con listini ricostruiti (prezzi trovati), con il numero di articoli. */
function fp_fornitori(int $az): array
{
    return array_map(fn($r) => ['id' => (int)$r['fornitore_id'], 'nome' => $r['ragione_sociale'], 'articoli' => (int)$r['n'], 'ultimo' => $r['u']],
        db()->query("SELECT p.fornitore_id, f.ragione_sociale, COUNT(DISTINCT p.articolo_id) n, MAX(p.data) u FROM v_forn_prezzi p JOIN fornitori f ON f.id = p.fornitore_id WHERE p.azienda_id = $az GROUP BY p.fornitore_id, f.ragione_sociale ORDER BY f.ragione_sociale")->fetchAll());
}
