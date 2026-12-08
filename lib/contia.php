<?php
/* v247: «🤖 Proponi con l'IA» nella contabilità del giorno (punto IA cont_voci) e report produzioni attese / lavorazioni eseguite.
   L'IA propone le voci del listino del cantiere con la quantità SOLO se si ricava dai dati del giorno (calcolo con numeri presenti nei dati,
   ricontrollato dal programma), altrimenti «quantità da misurare». Niente si salva senza il clic dell'utente. */

/** Dati del giorno per l'IA (senza nomi di persone e senza costi): risorse, prestazioni, lavorazioni eseguite, produzioni attese, storico simile. */
function cont_ia_dati(array $k, string $data, array $L): array
{
    $kid = (int)$k['id']; $C = str_costi_cantiere($kid, $data)['costi'];
    $h = fn($x) => rtrim(rtrim(number_format((float)$x, 2, '.', ''), '0'), '.');
    $pers = $C['personale']['righe'] ?? []; $righe = [];
    $righe[] = 'PERSONE: ' . count($pers) . ', ore ' . implode(' + ', array_map(fn($r) => $h($r['quantita']), $pers)) . ' = ' . $h(array_sum(array_column($pers, 'quantita')));
    foreach (['mezzo' => 'MEZZI', 'attrezzatura' => 'ATTREZZATURE'] as $t => $n)
        $righe[] = "$n: " . (implode('; ', array_map(fn($r) => preg_replace('/\s+/', ' ', $r['nome']) . ' ' . $h($r['quantita']) . ' h', $C[$t]['righe'] ?? [])) ?: 'nessuno');
    $righe[] = 'MATERIALI: ' . (implode('; ', array_map(fn($r) => preg_replace('/\s+/', ' ', $r['nome']) . ' ' . $h($r['quantita']) . ' ' . $r['um'], array_merge($C['materiale']['righe'] ?? [], $C['noleggio']['righe'] ?? []))) ?: 'nessuno');
    $st = db()->prepare("SELECT p.id, p.descrizione, p.note FROM v_str_prestazioni p WHERE p.cantiere_id = ? AND p.data = ?"); $st->execute([$kid, $data]); $P = $st->fetchAll();
    foreach ($P as $p) $righe[] = 'LAVORI DESCRITTI NELLA PRESTAZIONE: ' . trim(preg_replace('/\s+/', ' ', $p['descrizione'] . ' ' . $p['note']));
    if ($P) { $ids = implode(',', array_map(fn($p) => (int)$p['id'], $P));
        $X = db()->query("SELECT a.codice, x.quantita, x.motivo, x.nota FROM str_prest_lavorazioni x JOIN articoli a ON a.id = x.voce_id WHERE x.prestazione_id IN ($ids) ORDER BY x.ordine")->fetchAll();
        if ($X) $righe[] = 'LAVORAZIONI ESEGUITE DICHIARATE DAL CAPOSQUADRA: ' . implode('; ', array_map(fn($x) => $x['codice'] . ' ' . $h($x['quantita']) . ($x['motivo'] ? ' (sotto obiettivo: ' . (OB_MOTIVI[$x['motivo']] ?? $x['motivo']) . ($x['nota'] ? ', ' . $x['nota'] : '') . ')' : ''), $X)); }
    $O = db()->query("SELECT a.codice, o.quantita FROM str_prog_obiettivi o JOIN v_str_prog_squadre s ON s.id = o.squadra_id JOIN articoli a ON a.id = o.voce_id WHERE s.cantiere_id = $kid AND s.data = " . db()->quote($data))->fetchAll();
    if ($O) $righe[] = 'PRODUZIONI ATTESE (OBIETTIVO DELLA PROGRAMMAZIONE): ' . implode('; ', array_map(fn($x) => $x['codice'] . ' ' . $h($x['quantita']), $O));
    // storico: giornate simili e corrispondenze con le ore di oggi
    $sp = stg_proposta($k, stg_profilo_giorno($k, $data), 6); $G = stg_giornate((int)$k['azienda_id']); $cod = []; $gs = [];
    foreach ($sp['simili'] as $s) { $g = current(array_filter($G, fn($g) => $g['codice'] === $s['codice'] && $g['data'] === $s['data'])); if (!$g) continue;
        $vv = []; foreach ($g['voci'] as [$a, $q]) { $cod[$a] ??= (string)db()->query('SELECT codice FROM articoli WHERE id = ' . (int)$a)->fetchColumn(); $vv[] = $cod[$a] . ' ' . $h($q); }
        $gs[] = "- {$g['codice']}" . ($g['data'] ? ' del ' . date('d/m/Y', strtotime($g['data'])) : '') . ": {$g['np']} persone, ore persone " . $h($g['ore']) . ' → ' . implode('; ', $vv); }
    if ($gs) $righe[] = "GIORNATE STORICHE SIMILI (voci contabilizzate quel giorno):\n" . implode("\n", $gs);
    $cor = array_filter($sp['articoli'], fn($a) => $a['daOre']);
    if ($cor) $righe[] = "CORRISPONDENZE DELLO STORICO CON LE ORE DI OGGI:\n" . implode("\n", array_map(fn($a) => "- {$a['codice']}: {$a['motivo']}", $cor));
    $tipo = (string)(db()->query('SELECT nome FROM str_tipi_lavorazione WHERE id = ' . (int)($k['tipo_lavorazione_id'] ?? 0))->fetchColumn() ?: 'non indicato');
    $el = implode("\n", array_map(fn($v) => "{$v['id']} | {$v['codice']} | " . mb_substr($v['estesa'] ?: $v['descrizione'], 0, 200) . " | {$v['um']}", array_slice($L['voci'], 0, 300, true)));
    $testo = "CANTIERE: {$k['codice']} – " . (($k['descrizione_lunga'] ?? '') ?: $k['descrizione']) . "\nTIPO DI LAVORAZIONE: $tipo\nGIORNO: " . date('d/m/Y', strtotime($data)) . "\n\n" . implode("\n", $righe)
        . "\n\nVOCI DEL LISTINO {$L['listino']['codice']} (id | codice | descrizione | unità):\n$el";
    return ['testo' => $testo, 'vuoto' => !$pers && !($C['mezzo']['righe'] ?? []) && !$P];
}

/** Valuta un calcolo semplice (numeri, + - * / e parentesi); null se non è un calcolo valido. */
function cont_calcola(string $c): ?float
{
    $c = str_replace([',', '×', 'x', 'X', ':'], ['.', '*', '*', '*', '/'], trim($c));
    if ($c === '' || !preg_match('/^[\d.\s+\-*\/()]+$/', $c) || strlen($c) > 200) return null;
    $tok = preg_split('/\s*([+\-*\/()])\s*|\s+/', $c, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY); $i = 0;
    $prim = $term = $espr = null;
    $prim = function () use (&$tok, &$i, &$prim, &$espr) { $t = $tok[$i++] ?? null;
        if ($t === '(') { $v = $espr(); if (($tok[$i++] ?? null) !== ')') throw new Exception(); return $v; }
        if ($t === '-') return -$prim(); if ($t === null || !is_numeric($t)) throw new Exception(); return (float)$t; };
    $term = function () use (&$tok, &$i, &$prim) { $v = $prim(); while (in_array($tok[$i] ?? null, ['*', '/'], true)) { $o = $tok[$i++]; $w = $prim(); if ($o === '/' && $w == 0) throw new Exception(); $v = $o === '*' ? $v * $w : $v / $w; } return $v; };
    $espr = function () use (&$tok, &$i, &$term) { $v = $term(); while (in_array($tok[$i] ?? null, ['+', '-'], true)) { $o = $tok[$i++]; $w = $term(); $v = $o === '+' ? $v + $w : $v - $w; } return $v; };
    try { $v = $espr(); return $i === count($tok) ? $v : null; } catch (Throwable $e) { return null; }
}

/** «🤖 Proponi con l'IA» nella contabilità del giorno. */
function cont_ia_voci(array $u, array $k, string $data): array
{
    $L = ob_listino((int)$k['id']); if (!$L['listino']) errore('Il cantiere non ha un listino collegato: collegalo prima in Elenco prezzi e listini.');
    $D = cont_ia_dati($k, $data, $L); if ($D['vuoto']) errore('Nel giorno non ci sono persone, mezzi né prestazioni: l\'IA non ha dati su cui lavorare.');
    $sys = "Sei un tecnico di contabilità dei lavori stradali e autostradali. Devi proporre la contabilità del giorno usando SOLO le voci del listino elencate (usa l'id). "
        . "Per ogni voce dai la quantità SOLO se si ricava dai dati del giorno (ore di mezzi o persone, quantità dichiarate dal caposquadra, materiali): in quel caso scrivi il calcolo con i soli numeri presi dai dati (es. \"8 + 8\"). "
        . "Se la quantità non si ricava dai dati (metri, metri quadrati, pezzi non scritti), metti quantita null: sarà «da misurare». Non stimare e non inventare numeri. Usa lo storico e le giornate simili solo come indizio su quali voci usare. "
        . "Rispondi SOLO con JSON: {\"voci\": [{\"id\": numero, \"quantita\": numero o null, \"calcolo\": \"calcolo con numeri dei dati o vuoto\", \"motivo\": \"perché, citando i dati (lavori descritti, mezzo, lavorazione dichiarata, giornata simile)\"}] (al massimo 15), \"nota\": \"cosa manca per completare la contabilità\"}.";
    $r = ia_chiama($u, AZ(), 'cont_voci', 'contabilità ' . $k['codice'] . ' ' . $data, $sys, [['type' => 'text', 'text' => $D['testo']]], false, 2500);
    $o = ia_json($r['testo']); if (!$o) errore('L\'intelligenza artificiale non ha risposto in modo leggibile: riprova o usa «Proponi da storico».');
    return cont_ia_verifica($o, $L, $D['testo']) + ['chiamataId' => (int)$r['uso']['id'], 'costo' => $r['uso']['costo']];
}
/** Controlli del programma sulla risposta dell'IA: voci del listino, calcolo rifatto con i soli numeri dei dati, motivi senza dati inventati. */
function cont_ia_verifica(array $o, array $L, string $dati): array
{
    $out = []; $tolte = 0; $corr = 0;
    foreach (array_slice((array)($o['voci'] ?? []), 0, 15) as $x) {
        $id = (int)($x['id'] ?? 0); if (!isset($L['voci'][$id]) || isset($out[$id])) { $tolte++; continue; }   // solo voci vere del listino
        $v = $L['voci'][$id]; $q = $x['quantita'] ?? null; $calc = mb_substr(trim((string)($x['calcolo'] ?? '')), 0, 200); $nota = '';
        if ($q !== null) {
            $val = cont_calcola($calc);
            if (!is_numeric($q) || $val === null || abs($val - (float)$q) > 0.01 || ia_non_nei_dati($calc, $dati, [])) { $q = null; $corr++; $nota = 'Quantità tolta: il calcolo non tornava o usava numeri che non sono nei dati del giorno.'; }
            else $q = round((float)$q, 3);
        }
        $mot = mb_substr((string)($x['motivo'] ?? ''), 0, 400); if (ia_non_nei_dati($mot, $dati, [])) $mot = 'Motivo non mostrato: citava dati che non sono nel giorno né nello storico.';
        $out[$id] = ['articoloId' => $id, 'codice' => $v['codice'], 'descrizione' => $v['estesa'] ?: $v['descrizione'], 'um' => $v['um'], 'prezzoListino' => $v['prezzo'], 'prezzoStorico' => null,
            'quantita' => $q, 'calcolo' => $q === null ? '' : $calc, 'daMisurare' => $q === null ? 1 : 0, 'motivo' => $mot, 'controllo' => $nota];
    }
    return ['voci' => array_values($out), 'tolte' => $tolte, 'quantitaTolte' => $corr, 'nota' => mb_substr((string)($o['nota'] ?? ''), 0, 400)];
}

/** Report: produzioni attese della programmazione e lavorazioni eseguite dichiarate nelle prestazioni, per squadra e caposquadra. */
function cont_report_obiettivi(array $u, string $dal, string $al, int $kid = 0, int $capo = 0): array
{
    $az = AZ(); $w = "s.azienda_id = $az AND s.data BETWEEN " . db()->quote($dal) . ' AND ' . db()->quote($al) . ($kid ? " AND s.cantiere_id = $kid" : '');
    [$aw, $ap] = filtro_area($u, 'k'); $st = db()->prepare("SELECT s.id, s.data, s.numero, s.cantiere_id, ps.obiettivo_motivo, ps.obiettivo_ok_il, k.codice kc, k.descrizione kd
        FROM v_str_prog_squadre s JOIN str_prog_squadre ps ON ps.id = s.id JOIN v_cantieri_strade k ON k.id = s.cantiere_id WHERE $w AND $aw AND (EXISTS (SELECT 1 FROM str_prog_obiettivi o WHERE o.squadra_id = s.id) OR ps.obiettivo_motivo <> '') ORDER BY s.data, k.codice, s.numero");
    $st->execute($ap); $S = $st->fetchAll(); if (!$S) return ['squadre' => [], 'capi' => [], 'motivi' => []];
    $ids = implode(',', array_map(fn($s) => (int)$s['id'], $S));
    $OB = []; foreach (db()->query("SELECT o.squadra_id, o.voce_id, o.quantita, a.codice, a.descrizione, a.um FROM str_prog_obiettivi o JOIN articoli a ON a.id = o.voce_id WHERE o.squadra_id IN ($ids) ORDER BY o.ordine") as $o) $OB[(int)$o['squadra_id']][(int)$o['voce_id']] = $o;
    // prestazioni collegate alla squadra (con il loro caposquadra) e lavorazioni dichiarate
    $PR = []; foreach (db()->query("SELECT p.id, h.squadra_id, p.caposquadra_id, CONCAT(d.cognome, ' ', d.nome) capo FROM v_str_prestazioni p JOIN md_teste h ON h.id = p.testa_id LEFT JOIN dipendenti d ON d.id = p.caposquadra_id WHERE h.squadra_id IN ($ids)") as $p) $PR[(int)$p['squadra_id']][] = $p;
    $pids = []; foreach ($PR as $L) foreach ($L as $p) $pids[] = (int)$p['id'];
    $LV = []; if ($pids) foreach (db()->query('SELECT x.prestazione_id, x.voce_id, x.quantita, x.motivo, x.nota, a.codice, a.descrizione, a.um FROM str_prest_lavorazioni x JOIN articoli a ON a.id = x.voce_id WHERE x.prestazione_id IN (' . implode(',', $pids) . ')') as $x) $LV[(int)$x['prestazione_id']][] = $x;
    $out = []; $capi = []; $mot = [];
    foreach ($S as $s) {
        $sid = (int)$s['id']; $P = $PR[$sid] ?? []; $capoId = (int)($P[0]['caposquadra_id'] ?? 0); $capoN = (string)($P[0]['capo'] ?? '');
        if ($capo && $capoId !== $capo) continue;
        $E = []; foreach ($P as $p) foreach ($LV[(int)$p['id']] ?? [] as $x) { $v = (int)$x['voce_id']; $E[$v] ??= ['q' => 0.0, 'motivi' => [], 'x' => $x]; $E[$v]['q'] += (float)$x['quantita']; if ($x['motivo']) $E[$v]['motivi'][] = (OB_MOTIVI[$x['motivo']] ?? $x['motivo']) . ($x['nota'] ? ': ' . $x['nota'] : ''); if ($x['motivo']) $mot[$x['motivo']] = ($mot[$x['motivo']] ?? 0) + 1; }
        $V = [];
        foreach (($OB[$sid] ?? []) + array_map(fn($e) => $e['x'] + ['quantita' => 0], array_diff_key($E, $OB[$sid] ?? [])) as $vid => $o) {
            $ob = isset($OB[$sid][$vid]) ? (float)$OB[$sid][$vid]['quantita'] : null; $es = isset($E[$vid]) ? round($E[$vid]['q'], 3) : null;
            $V[] = ['codice' => $o['codice'], 'descrizione' => $o['descrizione'], 'um' => $o['um'], 'obiettivo' => $ob, 'eseguito' => $es, 'percentuale' => $ob && $es !== null ? round(100 * $es / $ob, 1) : null, 'motivi' => array_values(array_unique($E[$vid]['motivi'] ?? []))];
        }
        $conV = array_filter($V, fn($v) => $v['obiettivo'] && $v['eseguito'] !== null);
        $perc = $conV ? round(array_sum(array_map(fn($v) => min(100, $v['percentuale']), $conV)) / count($conV), 1) : null;
        $out[] = ['id' => $sid, 'data' => $s['data'], 'numero' => (int)$s['numero'], 'cantiere' => $s['kc'], 'cantiereDescrizione' => $s['kd'], 'caposquadra' => $capoN, 'compreso' => $s['obiettivo_ok_il'] ? 1 : 0,
            'motivoSenzaVoci' => $s['obiettivo_motivo'], 'prestazione' => $P ? 1 : 0, 'rendicontata' => $E ? 1 : 0, 'voci' => $V, 'raggiungimento' => $perc];
        if ($capoN !== '') { $c = &$capi[$capoN]; $c ??= ['caposquadra' => $capoN, 'squadre' => 0, 'rendicontate' => 0, 'somma' => 0.0, 'conPerc' => 0, 'sotto' => 0]; $c['squadre']++; if ($E) $c['rendicontate']++;
            if ($perc !== null) { $c['somma'] += $perc; $c['conPerc']++; if ($perc < 100) $c['sotto']++; } unset($c); }
    }
    $capi = array_values(array_map(fn($c) => ['caposquadra' => $c['caposquadra'], 'squadre' => $c['squadre'], 'rendicontate' => $c['rendicontate'], 'sottoObiettivo' => $c['sotto'],
        'raggiungimento' => $c['conPerc'] ? round($c['somma'] / $c['conPerc'], 1) : null], $capi));
    arsort($mot);
    return ['squadre' => $out, 'capi' => $capi, 'motivi' => array_map(fn($k, $n) => ['motivo' => OB_MOTIVI[$k] ?? $k, 'volte' => $n], array_keys($mot), $mot)];
}

/** Menu personalizzati: «Produzioni: obiettivo ed eseguito» dopo «Programmazione squadre». */
function cont_menu(PDO $pdo): void
{
    foreach ($pdo->query('SELECT DISTINCT azienda_id, divisione_id FROM menu_cfg')->fetchAll() as $x) {
        $a = (int)$x['azienda_id']; $dv = (int)$x['divisione_id'];
        $C = $pdo->query("SELECT chiave, padre, ordine FROM menu_cfg WHERE azienda_id = $a AND divisione_id = $dv")->fetchAll(PDO::FETCH_UNIQUE);
        if (isset($C['strobiettivi']) || !isset($C['strprog'])) continue;
        $pdo->prepare("INSERT INTO menu_cfg (azienda_id, divisione_id, chiave, etichetta, padre, ordine, nascosta, aggiornato, aggiornato_da) VALUES (?, ?, 'strobiettivi', '', ?, ?, 0, UTC_TIMESTAMP(), 'sistema')")
            ->execute([$a, $dv, $C['strprog']['padre'], (int)$C['strprog']['ordine'] + 1]);
    }
}

function cont_ia_api(string $a): void
{
    switch ($a) {
        case 'cont_ia_voci':
            $u = richiedi(); if (!puo($u, 'str_costi', 'M') && !puo($u, 'str_prestazioni', 'M')) errore('Non hai i permessi per modificare la contabilità.', 403); str_richiedi();
            $in = input(); $k = str_cantiere_visibile($u, (int)($in['cantiereId'] ?? 0)); $d = data_iso($in['data'] ?? '', 'data') ?: errore('Indica il giorno.');
            json_out(['ok' => true] + cont_ia_voci($u, $k, $d));
        case 'cont_report_obiettivi':
            $u = str_richiedi('str_programma', 'L');
            $dal = data_iso($_GET['dal'] ?? '', 'dal') ?: date('Y-m-01'); $al = data_iso($_GET['al'] ?? '', 'al') ?: date('Y-m-d');
            if ($al < $dal) errore('La data finale è prima di quella iniziale.'); if ((strtotime($al) - strtotime($dal)) / 86400 > 366) errore('Scegli al massimo un anno.');
            $kid = (int)($_GET['cantiere'] ?? 0); if ($kid) str_cantiere_visibile($u, $kid);
            json_out(cont_report_obiettivi($u, $dal, $al, $kid, (int)($_GET['capo'] ?? 0)) + ['dal' => $dal, 'al' => $al]);
    }
}
