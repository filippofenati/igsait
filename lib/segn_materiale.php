<?php
/* ================= segnaletica nel materiale della squadra (v296) =================
 * - articoli.segnaletica: l'articolo è un cartello o un dispositivo di cantiere (si separa nel materiale e nella lista di prelievo).
 * - str_segn_distinta: cartelli e dispositivi di ogni schema (riga del documento Segnaletica), modificabile; si può proporre dalla catena dello
 *   schema con gli abbinamenti elemento → articolo (str_segn_elem_art: elemento, valore, schema facoltativo: si aggiunge ai generali, articolo, quantità).
 * - str_prog_segn_var: correzioni della singola squadra (differenza rispetto agli schemi scelti), non una copia.
 * - Alla validazione entrano nella richiesta al magazzino (RM) con la nota «Segnaletica»; il magazziniere può segnare «già sul furgone»
 *   (riga chiusa). Non c'è scarico al cantiere né costo (scelta A): restano sul furgone e non vanno nella lista di rientro.
 */
defined('PREVISTO') or exit;
const SGM_NOTA = 'Segnaletica';
const SGM_FURGONE = 'Già sul furgone';

function sgm_tabelle(PDO $pdo, string $T): void
{
    if (!colonna_esiste('articoli', 'segnaletica')) $pdo->exec('ALTER TABLE articoli ADD segnaletica TINYINT(1) NOT NULL DEFAULT 0');
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_segn_distinta (id INT AUTO_INCREMENT PRIMARY KEY, riga_id INT NOT NULL, articolo_id INT NOT NULL, quantita DECIMAL(10,2) NOT NULL, ordine SMALLINT NOT NULL DEFAULT 0,
        UNIQUE KEY uk_sgd (riga_id, articolo_id), KEY k_sgd_a (articolo_id), CONSTRAINT fk_sgd_r FOREIGN KEY (riga_id) REFERENCES str_segn_righe(id) ON DELETE CASCADE,
        CONSTRAINT fk_sgd_a FOREIGN KEY (articolo_id) REFERENCES articoli(id), CONSTRAINT ck_sgd_q CHECK (quantita > 0)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_segn_elem_art (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, elemento VARCHAR(20) NOT NULL, valore VARCHAR(20) NOT NULL DEFAULT '',
        schema_codice VARCHAR(20) NOT NULL DEFAULT '', articolo_id INT NOT NULL, quantita DECIMAL(10,2) NOT NULL DEFAULT 1,
        UNIQUE KEY uk_sgea (azienda_id, elemento, valore, schema_codice, articolo_id), KEY k_sgea_a (articolo_id), CONSTRAINT fk_sgea_az FOREIGN KEY (azienda_id) REFERENCES aziende(id),
        CONSTRAINT fk_sgea_a FOREIGN KEY (articolo_id) REFERENCES articoli(id) ON DELETE CASCADE, CONSTRAINT ck_sgea_q CHECK (quantita > 0)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_prog_segn_var (squadra_id INT NOT NULL, articolo_id INT NOT NULL, delta DECIMAL(10,2) NOT NULL, PRIMARY KEY (squadra_id, articolo_id),
        KEY k_psv_a (articolo_id), CONSTRAINT fk_psv_s FOREIGN KEY (squadra_id) REFERENCES str_prog_squadre(id) ON DELETE CASCADE, CONSTRAINT fk_psv_a FOREIGN KEY (articolo_id) REFERENCES articoli(id)) $T");
}
function sgm_attivo(): bool { static $x = null; return $x ??= colonna_esiste('articoli', 'segnaletica') && tabella_esiste('str_segn_distinta'); }

/** Articoli della segnaletica dell'azienda. */
function sgm_articoli(int $az): array
{
    return array_map(fn($a) => ['id' => (int)$a['id'], 'codice' => $a['codice'], 'descrizione' => $a['descrizione'], 'um' => $a['um'], 'foto' => (int)$a['foto']],
        db()->query("SELECT a.id, a.codice, a.descrizione, a.um, (SELECT MIN(x.id) FROM allegati x WHERE x.tipo = 'art_tecnica' AND x.ref_id = a.id AND x.mime LIKE 'image/%') foto
            FROM articoli a WHERE a.azienda_id = $az AND a.segnaletica = 1 AND a.attivo = 1 ORDER BY a.codice")->fetchAll());
}
/** Proposta di distinta dalla catena dello schema: per ogni elemento (× 2 se a destra e sinistra) gli articoli abbinati. [articolo_id => quantità] */
function sgm_proposta(int $az, array $riga): array
{
    $C = json_decode((string)($riga['catena'] ?? ''), true); if (!is_array($C) || !$C) return [];
    $M = []; foreach (db()->query("SELECT elemento, valore, schema_codice, articolo_id, quantita FROM str_segn_elem_art WHERE azienda_id = $az") as $m) $M[$m['elemento']][$m['valore']][$m['schema_codice']][] = $m;
    $cod = (string)$riga['codice']; $out = [];
    foreach ($C as $x) {
        $e = (string)($x['e'] ?? ''); $v = trim((string)($x['v'] ?? '')); $n = ($x['lato'] ?? '') === 'ent' ? 2 : 1;
        foreach (array_unique([$v, '']) as $vv) { $L = array_merge($M[$e][$vv][$cod] ?? [], $M[$e][$vv][''] ?? []); /* quelli dello schema si aggiungono ai generali */ foreach ($L as $m) $out[(int)$m['articolo_id']] = ($out[(int)$m['articolo_id']] ?? 0) + $n * (float)$m['quantita']; }
    }
    return $out;
}
/** Distinta degli schemi. [riga_id => [articolo_id => quantità]] */
function sgm_distinte(array $righe): array
{
    $righe = array_values(array_filter(array_map('intval', $righe))); if (!$righe) return [];
    $o = []; foreach (db()->query('SELECT riga_id, articolo_id, quantita FROM str_segn_distinta WHERE riga_id IN (' . implode(',', $righe) . ') ORDER BY ordine, id') as $x) $o[(int)$x['riga_id']][(int)$x['articolo_id']] = (float)$x['quantita'];
    return $o;
}
/** Segnaletica delle squadre: dagli schemi scelti più le correzioni della squadra. [sid => [[articoloId, codice, descrizione, um, quantita, schemi, delta]]] */
function sgm_squadre(array $sids): array
{
    if (!sgm_attivo()) return [];
    $sids = array_values(array_filter(array_map('intval', $sids))); if (!$sids) return [];
    $in = implode(',', $sids); $Q = []; $base = [];
    foreach (db()->query("SELECT p.squadra_id sid, d.articolo_id a, SUM(d.quantita) q FROM str_prog_segn p JOIN str_segn_distinta d ON d.riga_id = p.riga_id WHERE p.squadra_id IN ($in) GROUP BY p.squadra_id, d.articolo_id") as $x) {
        $Q[(int)$x['sid']][(int)$x['a']] = (float)$x['q']; $base[(int)$x['sid']][(int)$x['a']] = (float)$x['q']; }
    $D = []; foreach (db()->query("SELECT squadra_id sid, articolo_id a, delta FROM str_prog_segn_var WHERE squadra_id IN ($in)") as $x) { $D[(int)$x['sid']][(int)$x['a']] = (float)$x['delta']; $Q[(int)$x['sid']][(int)$x['a']] = ($Q[(int)$x['sid']][(int)$x['a']] ?? 0) + (float)$x['delta']; }
    $ids = []; foreach ($Q as $L) $ids += $L; if (!$ids) return [];
    $A = []; foreach (db()->query('SELECT id, codice, descrizione, um FROM articoli WHERE id IN (' . implode(',', array_map('intval', array_keys($ids))) . ')') as $a) $A[(int)$a['id']] = $a;
    $o = [];
    foreach ($Q as $sid => $L) foreach ($L as $a => $q) { if (!isset($A[$a])) continue;
        $o[$sid][] = ['articoloId' => $a, 'codice' => $A[$a]['codice'], 'descrizione' => $A[$a]['descrizione'], 'um' => $A[$a]['um'], 'quantita' => max(0, round($q, 2)), 'base' => $base[$sid][$a] ?? 0, 'delta' => $D[$sid][$a] ?? 0]; }
    foreach ($o as &$L) usort($L, fn($x, $y) => strcmp($x['codice'], $y['codice'])); unset($L);
    return $o;
}
/** Righe di segnaletica per la richiesta al magazzino (quantità > 0). */
function sgm_righe_rm(int $sid, ?int $kid): array
{
    $o = []; foreach (sgm_squadre([$sid])[$sid] ?? [] as $x) if ($x['quantita'] > 0)
        $o[] = ['articolo_id' => $x['articoloId'], 'descrizione' => '', 'um' => $x['um'], 'quantita' => $x['quantita'], 'cantiere_id' => $kid, 'note' => SGM_NOTA];
    return $o;
}

function sgm_api(string $a): void
{
    $az = AZ();
    switch ($a) {
        case 'sgm_dati':   // anagrafica: articoli, abbinamenti, distinta di uno schema (riga)
            $u = str_richiedi(); if (!puo($u, 'str_segnaletica') && !puo($u, 'str_programma')) errore('Non hai accesso.', 403);
            $out = ['articoli' => sgm_articoli($az), 'elementi' => array_map(fn($k, $v) => ['codice' => $k, 'nome' => $v[0]], array_keys(SG_ELEMENTI), SG_ELEMENTI),
                'abbinamenti' => array_map(fn($m) => ['id' => (int)$m['id'], 'elemento' => $m['elemento'], 'valore' => $m['valore'], 'schema' => $m['schema_codice'], 'articoloId' => (int)$m['articolo_id'], 'quantita' => (float)$m['quantita']],
                    db()->query("SELECT * FROM str_segn_elem_art WHERE azienda_id = $az ORDER BY elemento, valore, schema_codice, id")->fetchAll()),
                'modifica' => puo($u, 'str_segnaletica', 'M') ? 1 : 0];
            if ($rid = (int)($_GET['riga'] ?? 0)) { $r = sgm_riga($rid);
                $out['riga'] = ['id' => $rid, 'codice' => $r['codice'], 'descrizione' => $r['descrizione'], 'haCatena' => $r['catena'] ? 1 : 0,
                    'distinta' => array_map(fn($a2, $q) => ['articoloId' => $a2, 'quantita' => $q], array_keys(sgm_distinte([$rid])[$rid] ?? []), sgm_distinte([$rid])[$rid] ?? []),
                    'proposta' => array_map(fn($a2, $q) => ['articoloId' => $a2, 'quantita' => $q], array_keys($p = sgm_proposta($az, $r)), $p)]; }
            json_out($out);
        case 'sgm_distinta_salva':
            $u = str_richiedi('str_segnaletica', 'M'); $in = input(); $r = sgm_riga((int)($in['rigaId'] ?? 0)); $rid = (int)$r['id'];
            $L = sgm_righe_input($az, (array)($in['righe'] ?? []), false);
            $pdo = db(); $pdo->beginTransaction(); $pdo->exec("DELETE FROM str_segn_distinta WHERE riga_id = $rid");
            $ins = $pdo->prepare('INSERT INTO str_segn_distinta (riga_id, articolo_id, quantita, ordine) VALUES (?, ?, ?, ?)'); $i = 0; foreach ($L as $aid => $q) $ins->execute([$rid, $aid, $q, $i++]);
            $pdo->commit(); registra('sgm_distinta_salva', "schema {$r['codice']}: " . count($L) . ' articoli'); json_out(['ok' => true]);
        case 'sgm_abbinamenti_salva':
            $u = str_richiedi('str_segnaletica', 'M'); $in = input(); $pdo = db(); $pdo->beginTransaction(); $pdo->exec("DELETE FROM str_segn_elem_art WHERE azienda_id = $az");
            $ins = $pdo->prepare('INSERT INTO str_segn_elem_art (azienda_id, elemento, valore, schema_codice, articolo_id, quantita) VALUES (?, ?, ?, ?, ?, ?)'); $vis = []; $n = 0;
            foreach ((array)($in['abbinamenti'] ?? []) as $m) {
                $e = (string)($m['elemento'] ?? ''); if (!isset(SG_ELEMENTI[$e])) continue; $aid = (int)($m['articoloId'] ?? 0); if (!$aid) continue; sgm_articolo_seg($az, $aid);
                $v = testo($m['valore'] ?? '', 20, false, 'Valore'); $s = strtoupper(testo($m['schema'] ?? '', 20, false, 'Schema')); $q = numero_o_null($m['quantita'] ?? 1, 'Quantità', 9999) ?? 1; if ($q <= 0) continue;
                $k = "$e|$v|$s|$aid"; if (isset($vis[$k])) errore("Abbinamento ripetuto: {$e} {$v} {$s}."); $vis[$k] = 1; $ins->execute([$az, $e, $v, $s, $aid, $q]); $n++; }
            $pdo->commit(); registra('sgm_abbinamenti_salva', "$n abbinamenti"); json_out(['ok' => true]);
        case 'prog_segn_var_salva':   // quantità della squadra: si salva solo la differenza rispetto agli schemi
            $u = str_richiedi('str_programma', 'M'); $in = input(); $sid = (int)($in['squadraId'] ?? 0); $s = sq_squadra($u, $sid);
            $base = []; foreach (sgm_squadre([$sid])[$sid] ?? [] as $x) $base[$x['articoloId']] = $x['base'];
            $L = sgm_righe_input($az, (array)($in['righe'] ?? []), true);
            $pdo = db(); $pdo->beginTransaction(); $pdo->exec("DELETE FROM str_prog_segn_var WHERE squadra_id = $sid");
            $ins = $pdo->prepare('INSERT INTO str_prog_segn_var (squadra_id, articolo_id, delta) VALUES (?, ?, ?)');
            foreach ($base + $L as $aid => $_) { $d = round(($L[$aid] ?? 0) - ($base[$aid] ?? 0), 2); if (abs($d) >= 0.005) $ins->execute([$sid, $aid, $d]); }
            if (in_array($s['stato'], ['provvisoria', 'validata'], true)) $avv = sq_rmag_genera($sid, $u['username']);
            $pdo->commit(); sq_toccata($sid, $u['username']); registra('prog_segn_var_salva', "squadra $sid"); json_out(['ok' => true, 'avviso' => $avv ?? '']);
        case 'md_riga_furgone':   // il magazziniere: la segnaletica è già sul furgone, non si prepara
            $u = md_accesso('M'); $in = input(); $rid = (int)($in['rigaId'] ?? 0);
            $r = db()->query("SELECT r.*, h.azienda_id, t.codice tc, h.stato, a.segnaletica FROM md_righe r JOIN md_teste h ON h.id = r.testa_id JOIN md_tipi t ON t.id = h.tipo_id LEFT JOIN articoli a ON a.id = r.articolo_id WHERE r.id = $rid")->fetch();
            if (!$r || (int)$r['azienda_id'] !== $az) errore('Riga non trovata.', 404);
            if (!in_array($r['tc'], ['RM', 'LP'], true) || !(int)$r['segnaletica']) errore('Solo per la segnaletica nelle richieste al magazzino e nelle liste di prelievo.');
            if (!in_array($r['stato'], ['bozza', 'confermato', 'parziale'], true)) errore('Il documento è già evaso o annullato.');
            $su = empty($in['annulla']);
            db()->prepare('UPDATE md_righe SET chiusa = ?, note = ? WHERE id = ?')->execute([$su ? 1 : 0, $su ? SGM_FURGONE : SGM_NOTA, $rid]);
            md_ricalcola((int)$r['testa_id']); registra('md_riga_furgone', "riga $rid " . ($su ? 'già sul furgone' : 'da preparare')); json_out(['ok' => true]);
    }
}
function sgm_riga(int $rid): array
{
    $r = db()->query("SELECT r.* FROM str_segn_righe r JOIN str_segn_doc d ON d.id = r.doc_id WHERE r.id = $rid AND d.azienda_id = " . AZ())->fetch(); if (!$r) errore('Schema non trovato.', 404); return $r;
}
function sgm_articolo_seg(int $az, int $aid): void
{
    if (!db()->query("SELECT 1 FROM articoli WHERE id = $aid AND azienda_id = $az AND segnaletica = 1")->fetchColumn()) errore('L\'articolo non è segnato come segnaletica (anagrafica articoli).');
}
/** Righe [articoloId, quantita] → [articolo_id => quantità]; $zero: ammesse le quantità a zero (squadra che non porta un cartello). */
function sgm_righe_input(int $az, array $R, bool $zero): array
{
    $L = [];
    foreach ($R as $x) { $aid = (int)($x['articoloId'] ?? 0); if (!$aid) continue; sgm_articolo_seg($az, $aid);
        $q = numero_o_null($x['quantita'] ?? null, 'Quantità', 9999); if ($q === null || $q < 0 || (!$zero && $q == 0)) continue; $L[$aid] = ($L[$aid] ?? 0) + $q; }
    return $L;
}

/* ================= voci di sicurezza (apprestamenti) degli schemi (v299) =================
 * Per ogni schema e listino, le voci che il committente paga per l'installazione (scelte a mano dall'elenco prezzi, l'IA non c'entra):
 * quantità per installazione oppure per ora di lavoro della squadra. Nella prestazione «🚧 Voci segnaletica» le propone fra le lavorazioni
 * eseguite, solo se sono nel listino del cantiere. */
function sgv_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_segn_voci (id INT AUTO_INCREMENT PRIMARY KEY, riga_id INT NOT NULL, listino_id INT NOT NULL, articolo_id INT NOT NULL, quantita DECIMAL(10,3) NOT NULL DEFAULT 1,
        per_ore TINYINT(1) NOT NULL DEFAULT 0, ordine SMALLINT NOT NULL DEFAULT 0, UNIQUE KEY uk_sgv (riga_id, listino_id, articolo_id), KEY k_sgv_l (listino_id), KEY k_sgv_a (articolo_id),
        CONSTRAINT fk_sgv_r FOREIGN KEY (riga_id) REFERENCES str_segn_righe(id) ON DELETE CASCADE, CONSTRAINT fk_sgv_l FOREIGN KEY (listino_id) REFERENCES listini(id) ON DELETE CASCADE,
        CONSTRAINT fk_sgv_a FOREIGN KEY (articolo_id) REFERENCES articoli(id), CONSTRAINT ck_sgv_q CHECK (quantita > 0)) $T");
}
function sgv_api(string $a): void
{
    $az = AZ();
    switch ($a) {
        case 'sgv_dati':   // schema: listini, voci scelte per il listino, voci del listino
            $u = str_richiedi(); if (!puo($u, 'str_segnaletica')) errore('Non hai accesso.', 403); $r = sgm_riga((int)($_GET['riga'] ?? 0)); $rid = (int)$r['id'];
            $L = db()->query("SELECT l.id, l.codice, l.nome, (SELECT COUNT(*) FROM str_segn_voci v WHERE v.listino_id = l.id AND v.riga_id = $rid) n FROM listini l WHERE l.azienda_id = $az AND l.attivo = 1
                AND EXISTS (SELECT 1 FROM listino_righe x WHERE x.listino_id = l.id) ORDER BY l.codice IS NULL, l.codice")->fetchAll();
            $lid = (int)($_GET['listino'] ?? 0); if (!$lid) foreach ($L as $l) if ((int)$l['n']) { $lid = (int)$l['id']; break; }
            $out = ['riga' => ['id' => $rid, 'codice' => $r['codice'], 'descrizione' => $r['descrizione']], 'listini' => array_map(fn($l) => ['id' => (int)$l['id'], 'nome' => trim(($l['codice'] ?? '') . ' · ' . $l['nome'], ' ·'), 'n' => (int)$l['n']], $L),
                'listinoId' => $lid, 'scelte' => [], 'voci' => [], 'modifica' => puo($u, 'str_segnaletica', 'M') ? 1 : 0];
            if ($lid) {
                $out['scelte'] = array_map(fn($v) => ['articoloId' => (int)$v['articolo_id'], 'quantita' => (float)$v['quantita'], 'perOre' => (int)$v['per_ore']],
                    db()->query("SELECT * FROM str_segn_voci WHERE riga_id = $rid AND listino_id = $lid ORDER BY ordine, id")->fetchAll());
                $out['voci'] = array_map(fn($v) => ['id' => (int)$v['id'], 'codice' => $v['codice'], 'descrizione' => $v['descrizione'], 'um' => $v['um'], 'prezzo' => (float)$v['prezzo']],
                    db()->query("SELECT a.id, a.codice, a.descrizione, COALESCE(NULLIF(x.um, ''), a.um) um, x.prezzo FROM listino_righe x JOIN articoli a ON a.id = x.articolo_id WHERE x.listino_id = $lid ORDER BY a.codice")->fetchAll());
            }
            json_out($out);
        case 'sgv_salva':
            $u = str_richiedi('str_segnaletica', 'M'); $in = input(); $r = sgm_riga((int)($in['rigaId'] ?? 0)); $rid = (int)$r['id']; $lid = (int)($in['listinoId'] ?? 0); della_azienda('listini', $lid, 'Listino');
            $ok = db()->prepare('SELECT 1 FROM listino_righe WHERE listino_id = ? AND articolo_id = ?'); $R = [];
            foreach ((array)($in['righe'] ?? []) as $x) { $aid = (int)($x['articoloId'] ?? 0); if (!$aid) continue; $ok->execute([$lid, $aid]); if (!$ok->fetchColumn()) errore('Una voce non è nel listino scelto.');
                $q = numero_o_null($x['quantita'] ?? 1, 'Quantità', 99999) ?? 1; if ($q <= 0) errore('Indica una quantità maggiore di zero.'); $R[$aid] = [$q, empty($x['perOre']) ? 0 : 1]; }
            $pdo = db(); $pdo->beginTransaction(); $pdo->exec("DELETE FROM str_segn_voci WHERE riga_id = $rid AND listino_id = $lid");
            $ins = $pdo->prepare('INSERT INTO str_segn_voci (riga_id, listino_id, articolo_id, quantita, per_ore, ordine) VALUES (?, ?, ?, ?, ?, ?)'); $i = 0;
            foreach ($R as $aid => [$q, $o]) $ins->execute([$rid, $lid, $aid, $q, $o, $i++]);
            $pdo->commit(); registra('sgv_salva', "schema {$r['codice']} listino $lid: " . count($R) . ' voci'); json_out(['ok' => true]);
        case 'prest_voci_segn':   // proposta per le lavorazioni eseguite della prestazione: voci degli schemi della squadra nel listino del cantiere
            $u = str_richiedi('str_prestazioni'); $p = str_prestazione_visibile($u, (int)($_GET['id'] ?? 0));
            $h = db()->query('SELECT h.squadra_id FROM str_prestazioni p JOIN md_teste h ON h.id = p.testa_id WHERE p.id = ' . (int)$p['id'])->fetch(); $sid = (int)($h['squadra_id'] ?? 0);
            if (!$sid) errore('La prestazione non è collegata a una squadra della programmazione: non ci sono schemi da cui partire.');
            $LI = ob_listino((int)$p['cantiere_id']); if (!$LI['listino']) errore('Il cantiere non ha un listino (accordo quadro, attuativo o ODL).');
            $lid = (int)$LI['listino']['id']; $s = db()->query("SELECT * FROM v_str_prog_squadre WHERE id = $sid")->fetch(); [$ore, $oreNota] = ob_ore($s);
            $S = db()->query("SELECT r.id, r.codice FROM str_prog_segn g JOIN str_segn_righe r ON r.id = g.riga_id WHERE g.squadra_id = $sid ORDER BY g.ordine")->fetchAll();
            if (!$S) errore('La squadra non ha schemi di segnaletica.');
            $Q = []; $senza = [];
            foreach ($S as $r) { $V = db()->query("SELECT * FROM str_segn_voci WHERE riga_id = {$r['id']} AND listino_id = $lid ORDER BY ordine")->fetchAll(); if (!$V) { $senza[] = $r['codice']; continue; }
                foreach ($V as $v) if (isset($LI['voci'][(int)$v['articolo_id']])) $Q[(int)$v['articolo_id']] = ($Q[(int)$v['articolo_id']] ?? 0) + (float)$v['quantita'] * ((int)$v['per_ore'] ? $ore : 1); }
            json_out(['voci' => array_map(fn($aid, $q) => ['voceId' => $aid, 'codice' => $LI['voci'][$aid]['codice'], 'descrizione' => $LI['voci'][$aid]['descrizione'], 'um' => $LI['voci'][$aid]['um'], 'quantita' => round($q, 3)], array_keys($Q), $Q),
                'schemi' => array_column($S, 'codice'), 'senzaVoci' => $senza, 'listino' => $LI['listino']['codice'] ?: $LI['listino']['nome'], 'ore' => $ore, 'oreNota' => $oreNota]);
    }
}
