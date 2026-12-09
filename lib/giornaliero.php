<?php
/* ================= programma giornaliero per i referenti dei centri di esercizio (v295) =================
 * Excel come il foglio «Programma giornaliero» usato con i centri: tabella blu con le attività programmate del giorno della
 * programmazione, tabella verde con le attività eseguite del giorno lavorativo precedente (squadre validate dell'area di chi invia).
 * Modello: lib/modelli/programma_giornaliero.xlsx (stili, tabelle «Programmate» ed «Eseguite», elenchi a tendina, totali, dichiarazione).
 * Una email per referente (contatti dei centri, scopo «programmazione»), con le righe dei suoi centri.
 * Tipologia LAVORI / SERVIZI e N° contratto SAP: dall'attuativo (tipologia, codice del committente); valgono per ODL e rapportini.
 */
defined('PREVISTO') or exit;

function pgg_tabelle(PDO $pdo): void
{
    if (!colonna_esiste('str_attuativi', 'tipologia')) $pdo->exec("ALTER TABLE str_attuativi ADD tipologia ENUM('lavori','servizi') NULL AFTER codice_committente");
}
const PGG_STATI = "('provvisoria','validata','presa')";

/** Righe delle squadre del giorno (validate, area di chi invia). $eseguite: con eseguito, terminato, note e operai dalla prestazione. */
function pgg_righe(array $u, string $data, bool $eseguite): array
{
    $az = AZ(); [$w, $p] = sq_prog_filtro($u);
    $S = sq_squadre_json($az, $data, "$w AND s.stato IN " . PGG_STATI, $p, false); if (!$S) return [];
    $kids = implode(',', array_unique(array_map(fn($s) => (int)$s['cantiereId'], $S)));
    $K = []; foreach (db()->query("SELECT k.id, k.codice_committente rapp, k.descrizione, k.descrizione_lunga, o.codice_committente odl, a.codice_committente sap, a.tipologia, ce.codice ce, tl.nome tipo_lav
        FROM v_cantieri_strade k LEFT JOIN str_odl o ON o.id = k.odl_id LEFT JOIN str_attuativi a ON a.id = COALESCE(k.att_id, o.att_id) LEFT JOIN str_centri ce ON ce.id = k.centro_id
        LEFT JOIN str_tipi_lavorazione tl ON tl.id = k.tipo_lavorazione_id WHERE k.id IN ($kids)") as $x) $K[(int)$x['id']] = $x;
    $PR = [];
    if ($eseguite) { $sids = implode(',', array_map(fn($s) => (int)$s['id'], $S));
        foreach (db()->query("SELECT h.squadra_id sid, p.id pid, (SELECT COUNT(DISTINCT r.dipendente_id) FROM str_prest_righe r WHERE r.prestazione_id = p.id AND r.tipo = 'personale') np
            FROM str_prestazioni p JOIN md_teste h ON h.id = p.testa_id WHERE h.squadra_id IN ($sids) ORDER BY p.id") as $x) $PR[(int)$x['sid']][] = $x; }
    $num = fn($v) => preg_match('/^\d{1,14}$/', (string)$v) ? (int)$v : (string)$v;
    $out = [];
    foreach ($S as $s) {
        $k = $K[(int)$s['cantiereId']] ?? []; $g = $s['geo'];
        $dir = $g['autostradaId'] ? sg_dir_strada((int)$g['autostradaId']) : '';
        $carr = $g['carreggiata'] === 'entrambe' && $dir ? SG_DIR[$dir === 'N' || $dir === 'S' ? 'N' : 'O'] . '-' . SG_DIR[$dir === 'N' || $dir === 'S' ? 'S' : 'E']
            : ($g['carreggiata'] ? preg_replace('/^carreggiata /', '', sg_carr_nome($dir, (string)$g['carreggiata'])) : '');
        $km = fn($v) => $v === null ? '' : str_replace('km ', '', sg_pkm_testo((float)$v));
        $lav = $g['punti']['lavoro']['km'] ?? '';
        $ubi = $lav !== '' ? "Km $lav" : ($g['pkmDa'] !== null ? 'Km ' . $km($g['pkmDa']) . ($g['pkmA'] !== null && $g['pkmA'] != $g['pkmDa'] ? ' - ' . $km($g['pkmA']) : '') : '');
        $pre = array_values(array_filter($s['membri'], fn($m) => in_array('preposto', $m['ruoli'], true)))[0] ?? null;
        $mezzi = array_values(array_filter($s['risorse'], fn($r) => $r['genere'] === 'mezzo'));
        $tipoC = $s['senzaSiv'] ? '-' : implode(' + ', array_map(fn($x) => trim($x['codice'] . ' ' . $x['descrizione']), $s['segnaletica']));
        if (!$s['senzaSiv'] && $tipoC === '' && !empty($g['corsia'])) $tipoC = 'Chiusura corsia ' . mb_strtolower(SG_GRUPPI['chiuse'][1][$g['corsia']] ?? $g['corsia']);
        $r = ['sid' => (int)$s['id'], 'centro' => preg_match('/(\d+)$/', (string)($k['ce'] ?? ''), $m) ? 'CE' . (int)$m[1] : '', 'centroCodice' => (string)($k['ce'] ?? ''),
            'tipologia' => ($k['tipologia'] ?? '') ? strtoupper($k['tipologia']) : '', 'sap' => $num($k['sap'] ?? ''), 'odl' => $num($k['odl'] ?? ($s['cantiere']['odl'] ?? '')), 'rapportino' => $num($k['rapp'] ?? ''),
            'descrizione' => mb_strtoupper(trim((string)($s['descrizione'] ?: ($k['tipo_lav'] ?? '') ?: ($k['descrizione'] ?? '')))), 'autostrada' => $g['autostrada'] ?? '', 'carreggiata' => $carr, 'ubicazione' => $ubi,
            'turno' => ($s['turno'] ?? '') === 'notturno' ? 'Notturno' : 'Diurno', 'necessita' => $s['senzaSiv'] ? 'No' : 'Sì', 'cantierizzazione' => $tipoC, 'siv' => $s['senzaSiv'] ? '-' : (string)$s['siv'],
            'preposto' => $pre ? mb_strtoupper($pre['nome']) : '', 'telefono' => $pre['telefono'] ?? '',
            'targhe' => implode(' + ', array_map(fn($x) => trim(($x['targa'] ?: $x['codice']) . ((float)$x['portata'] > 0 ? ' (' . round((float)$x['portata'] / 100) . ' QL)' : '')), $mezzi)),
            'operai' => count($s['membri'])];
        if ($eseguite) {
            $P = $PR[(int)$s['id']] ?? [];
            $note = [];
            foreach ($P as $x) foreach (ob_lavorazioni((int)$x['pid'])['righe'] ?? [] as $l) if ($l['motivo'] || $l['nota'])
                $note[] = trim(($l['motivo'] ? (OB_MOTIVI[$l['motivo']] ?? $l['motivo']) : '') . ($l['nota'] ? ($l['motivo'] ? ': ' : '') . $l['nota'] : ''));
            $r['eseguito'] = $P || $s['presaIl'] ? 'Sì' : 'No'; $r['terminato'] = $P ? 'Sì' : 'No';
            $r['note'] = implode('; ', array_unique($note)); if ($P) $r['operai'] = max(array_map(fn($x) => (int)$x['np'], $P)) ?: $r['operai'];
        }
        $out[] = $r;
    }
    usort($out, fn($a, $b) => strnatcmp($a['centro'] ?: 'ZZ', $b['centro'] ?: 'ZZ') ?: $a['sid'] <=> $b['sid']);
    return $out;
}
/** Giorno precedente con squadre validate nell'area. */
function pgg_giorno_prima(array $u, string $data): ?string
{
    [$w, $p] = sq_prog_filtro($u);
    $st = db()->prepare("SELECT MAX(s.data) FROM v_str_prog_squadre s WHERE s.azienda_id = ? AND s.data < ? AND s.stato IN " . PGG_STATI . " AND $w"); $st->execute(array_merge([AZ(), $data], $p));
    return $st->fetchColumn() ?: null;
}
/** Referenti: contatti dei centri presenti (scopo «programmazione» se indicato), uno per email, con i suoi centri. */
function pgg_referenti(array $codici): array
{
    if (!$codici) return [];
    $st = db()->prepare('SELECT c.id, c.codice FROM str_centri c WHERE c.azienda_id = ? AND c.codice IN (' . implode(',', array_fill(0, count($codici), '?')) . ')'); $st->execute(array_merge([AZ()], $codici));
    $R = [];
    foreach ($st->fetchAll() as $ce) {
        $L = db()->query("SELECT nome, email, scopi FROM contatti WHERE tipo = 'centro' AND ref_id = {$ce['id']} AND email <> ''")->fetchAll();
        $P = array_filter($L, fn($c) => in_array('programmazione', explode(',', (string)$c['scopi']), true));
        foreach ($P ?: $L as $c) { $e = mb_strtolower(trim($c['email'])); $R[$e] ??= ['email' => $e, 'nome' => $c['nome'], 'centri' => []]; $R[$e]['centri'][] = $ce['codice']; }
    }
    return array_values($R);
}

/** Excel dal modello: righe programmate ($P, giorno $dp) ed eseguite ($E, giorno $de). Restituisce il percorso del file temporaneo. */
function pgg_xlsx(array $P, string $dp, array $E, ?string $de): string
{
    $mod = __DIR__ . '/modelli/programma_giornaliero.xlsx';
    $tmp = tempnam(sys_get_temp_dir(), 'pgg'); copy($mod, $tmp);
    $z = new ZipArchive(); if ($z->open($tmp) !== true) errore('Modello Excel non leggibile.', 500);
    $xml = $z->getFromName('xl/worksheets/sheet1.xml');
    $i = strpos($xml, '<sheetData>'); $j = strpos($xml, '</sheetData>');
    $testa = substr($xml, 0, $i); $coda = substr($xml, $j + 12);
    preg_match_all('#<row r="(\d+)"([^>]*?)(?:/>|>(.*?)</row>)#s', substr($xml, $i, $j - $i), $M, PREG_SET_ORDER);
    $ROW = []; foreach ($M as $m) { $c = []; preg_match_all('#<c r="([A-Z]+)\d+"(.*?)(?:/>|>(.*?)</c>)#s', $m[3] ?? '', $C, PREG_SET_ORDER);
        foreach ($C as $x) $c[$x[1]] = ['a' => preg_replace('/\s+t="[^"]*"/', '', $x[2]), 'in' => $x[3] ?? '']; $ROW[(int)$m[1]] = ['a' => $m[2], 'c' => $c]; }
    $esc = fn($v) => htmlspecialchars((string)$v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $cella = function (string $col, int $r, array $t, $v) use ($esc): string {
        $a = $t['a'];
        if ($v === null || $v === '') return "<c r=\"$col$r\"$a/>";
        if (is_int($v) || is_float($v)) return "<c r=\"$col$r\"$a><v>$v</v></c>";
        return "<c r=\"$col$r\"$a t=\"inlineStr\"><is><t xml:space=\"preserve\">" . $esc($v) . '</t></is></c>';
    };
    $fisso = function (int $old, int $new, array $val = []) use ($ROW, $cella): string {   // riga del modello spostata, con eventuali valori
        $R = $ROW[$old] ?? null; if (!$R) return '';
        $o = "<row r=\"$new\"{$R['a']}>";
        foreach ($R['c'] as $col => $t) {
            if (array_key_exists($col, $val)) { $o .= $cella($col, $new, $t, $val[$col]); continue; }
            if ($t['in'] === '') { $o .= "<c r=\"$col$new\"{$t['a']}/>"; continue; }
            $tt = str_contains($t['in'], '<is>') ? ' t="inlineStr"' : ''; $o .= "<c r=\"$col$new\"{$t['a']}$tt>{$t['in']}</c>";
        }
        return $o . '</row>';
    };
    $COL = range('A', 'Q');
    $dati = function (int $tpl, int $r, array $v) use ($ROW, $cella, $COL): string {
        $R = $ROW[$tpl]; $o = "<row r=\"$r\"{$R['a']}>"; foreach ($COL as $i => $c) $o .= $cella($c, $r, $R['c'][$c] ?? ['a' => '', 'in' => ''], $v[$i] ?? null); return $o . '</row>';
    };
    $giorno = fn(string $d) => (int)round((strtotime($d . ' 00:00:00 UTC') / 86400) + 25569);
    $base = fn($x) => [$x['centro'], $x['tipologia'], $x['sap'], $x['odl'], $x['rapportino'], $x['descrizione'], $x['autostrada'], $x['carreggiata'], $x['ubicazione'], $x['turno'], $x['necessita'], $x['cantierizzazione'], $x['siv']];
    $nP = max(1, count($P)); $nE = max(1, count($E));
    $imp = 'IMPRESA: ' . nome_azienda(AZ());
    $o = $fisso(1, 1, ['A' => $imp, 'P' => $giorno($dp)]) . $fisso(2, 2) . $fisso(3, 3);
    for ($k = 0; $k < $nP; $k++) { $x = $P[$k] ?? null; $o .= $dati(4, 4 + $k, $x ? array_merge($base($x), [$x['preposto'], $x['telefono'], $x['targhe'], $x['operai']]) : []); }
    $r = 4 + $nP; $totP = $r;
    $o .= $fisso(27, $r, ['Q' => null]); $Q1 = array_sum(array_column($P, 'operai'));
    $o = preg_replace('#(<c r="Q' . $r . '"[^>]*)/>#', '$1><f>SUM(Programmate[N° operai])</f><v>' . $Q1 . '</v></c>', $o);
    $o .= $fisso(28, $r + 1); $h2 = $r + 2;
    $o .= $fisso(29, $h2, ['A' => $imp, 'P' => $de ? $giorno($de) : null]) . $fisso(30, $h2 + 1) . $fisso(31, $h2 + 2);
    $d0 = $h2 + 3;
    for ($k = 0; $k < $nE; $k++) { $x = $E[$k] ?? null; $o .= $dati(32, $d0 + $k, $x ? array_merge($base($x), [$x['eseguito'], $x['terminato'], $x['note'], $x['operai']]) : []); }
    $r = $d0 + $nE; $totE = $r; $Q2 = array_sum(array_column($E, 'operai'));
    $o .= $fisso(56, $r, ['Q' => null]);
    $o = preg_replace('#(<c r="Q' . $r . '"[^>]*)/>#', '$1><f>SUBTOTAL(109,Eseguite[N° operai])</f><v>' . $Q2 . '</v></c>', $o);
    $o .= $fisso(57, $r + 1, ['E' => $de ? $giorno($de) : null]) . $fisso(58, $r + 2);
    // celle unite, elenchi a tendina, dimensione: righe del modello → nuove righe
    $mappa = function (int $old) use ($nP, $nE, $totP, $h2, $totE): int {
        if ($old <= 3) return $old; if ($old <= 26) return 4 + min($old - 4, $nP - 1);
        if ($old <= 28) return $totP + ($old - 27); if ($old <= 31) return $h2 + ($old - 29); if ($old <= 55) return $h2 + 3 + min($old - 32, $nE - 1); return $totE + ($old - 56);
    };
    $coda = preg_replace_callback('#<mergeCell ref="([A-Z]+)(\d+):([A-Z]+)(\d+)"/>#', fn($m) => '<mergeCell ref="' . $m[1] . $mappa((int)$m[2]) . ':' . $m[3] . $mappa((int)$m[4]) . '"/>', $coda);
    $coda = preg_replace_callback('#sqref="([^"]+)"#', fn($m) => 'sqref="' . preg_replace_callback('#([A-Z]+)(\d+):([A-Z]+)(\d+)#', fn($q) => $q[1] . $mappa((int)$q[2]) . ':' . $q[3] . $mappa((int)$q[4]), $m[1]) . '"', $coda);
    $testa = preg_replace('#<dimension ref="[^"]*"/>#', '<dimension ref="A1:Q' . ($totE + 2) . '"/>', $testa);
    $testa = preg_replace('#<selection [^>]*/>#', '<selection activeCell="A4" sqref="A4"/>', $testa);
    $z->addFromString('xl/worksheets/sheet1.xml', $testa . '<sheetData>' . $o . '</sheetData>' . $coda);
    foreach ([1 => 'A3:Q' . (3 + $nP), 2 => 'A' . ($h2 + 2) . ':Q' . ($h2 + 2 + $nE)] as $t => $ref) {
        $x = $z->getFromName("xl/tables/table$t.xml"); $x = preg_replace('#ref="[A-Z]+\d+:[A-Z]+\d+"#', 'ref="' . $ref . '"', $x); $z->addFromString("xl/tables/table$t.xml", $x); }
    $z->close();
    return $tmp;
}
function pgg_nome_file(string $data): string { return 'Programma_giornaliero_' . nome_azienda(AZ()) . '_' . date('d-m-Y', strtotime($data)) . '.xlsx'; }

/** Note per DL corrette nell'anteprima (non si salvano): sid => testo. */
function pgg_applica_note(array &$E, $note): void
{
    if (!is_array($note)) return;
    foreach ($E as &$x) if (array_key_exists((string)$x['sid'], $note)) $x['note'] = mb_substr(trim((string)$note[(string)$x['sid']]), 0, 500);
    unset($x);
}
function pgg_api(string $a): void
{
    $u = str_richiedi('str_programma', 'M'); $in = $a === 'prog_giornaliero' ? $_GET : input();
    $dp = data_iso($in['data'] ?? '', 'data') ?: pr_oggi(); $de = pgg_giorno_prima($u, $dp);
    $P = pgg_righe($u, $dp, false); $E = $de ? pgg_righe($u, $de, true) : [];
    switch ($a) {
        case 'prog_giornaliero':   // anteprima
            $C = array_values(array_unique(array_filter(array_merge(array_column($P, 'centroCodice'), array_column($E, 'centroCodice')))));
            $ref = pgg_referenti($C);
            $senza = array_values(array_diff($C, array_merge([], ...array_column($ref, 'centri'))));
            json_out(['data' => $dp, 'dataEseguite' => $de, 'programmate' => $P, 'eseguite' => $E, 'referenti' => $ref, 'centriSenzaReferenti' => $senza,
                'righeSenzaCentro' => count(array_filter(array_merge($P, $E), fn($x) => $x['centroCodice'] === '')),
                'oggetto' => 'Programma giornaliero ' . nome_azienda(AZ()) . ' – attività del ' . date('d/m/Y', strtotime($dp)) . ($de ? ' ed eseguite del ' . date('d/m/Y', strtotime($de)) : ''),
                'testo' => "Buongiorno,\n\nin allegato il programma giornaliero con le attività programmate per il " . date('d/m/Y', strtotime($dp)) . ($de ? ' e quelle eseguite il ' . date('d/m/Y', strtotime($de)) : '') . ".\n\nCordiali saluti\n" . ($u['nome'] ?? $u['username']) . "\n" . nome_azienda(AZ())]);
        case 'prog_giornaliero_xlsx':   // scarico: tutte le righe dell'area
            pgg_applica_note($E, $in['note'] ?? null);
            $f = pgg_xlsx($P, $dp, $E, $de);
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'); header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode(pgg_nome_file($dp)));
            header('Content-Length: ' . filesize($f)); header('X-Content-Type-Options: nosniff'); readfile($f); @unlink($f); registra('prog_giornaliero_xlsx', $dp); exit;
        case 'prog_giornaliero_invia':   // una email per referente, con le righe dei suoi centri
            pgg_applica_note($E, $in['note'] ?? null);
            $ref = []; foreach (pgg_referenti(array_values(array_unique(array_filter(array_merge(array_column($P, 'centroCodice'), array_column($E, 'centroCodice')))))) as $r) $ref[$r['email']] = $r;
            $ogg = testo($in['oggetto'] ?? '', 300, true, 'Oggetto'); $tx = testo($in['testo'] ?? '', 20000, true, 'Testo');
            $rispA = (string)db()->query('SELECT email FROM utenti WHERE id = ' . (int)$u['id'])->fetchColumn(); $n = 0; $err = [];
            foreach ((array)($in['referenti'] ?? []) as $e) {
                $r = $ref[mb_strtolower(trim((string)$e))] ?? null; if (!$r) continue;
                $p = array_values(array_filter($P, fn($x) => in_array($x['centroCodice'], $r['centri'], true))); $q = array_values(array_filter($E, fn($x) => in_array($x['centroCodice'], $r['centri'], true)));
                if (!$p && !$q) continue;
                $f = pgg_xlsx($p, $dp, $q, $de);
                try { invia_email($r['email'], $ogg, $tx, [['nome' => pgg_nome_file($dp), 'path' => $f, 'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']], filter_var($rispA, FILTER_VALIDATE_EMAIL) ? $rispA : ''); $n++; }
                catch (Throwable $ex) { $err[] = $r['email'] . ': ' . $ex->getMessage(); }
                @unlink($f);
            }
            registra('prog_giornaliero_invia', "$dp: $n email" . ($err ? ' · ' . implode('; ', $err) : ''));
            json_out(['ok' => true, 'inviate' => $n, 'errori' => $err]);
    }
}
