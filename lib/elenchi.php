<?php
/**
 * v283: elenchi prezzi sugli accordi quadro e sugli attuativi (anticipo della fase 6 di gare e contratti).
 *
 * - Il riconoscimento delle voci è uno solo (ep_analizza): righe a celle, da un Excel caricato dalla pagina o dal testo che l'agente della cartella 150 legge
 *   (Excel: celle separate da tabulazioni; PDF: colonne separate da più spazi). Una voce = codice + descrizione + unità di misura + prezzo; le righe senza prezzo
 *   con un codice sono «capitoli» la cui descrizione si premette alle sottovoci (EB.005 → EB.005.01); le righe senza codice né prezzo continuano la descrizione.
 * - I file della cartella del contratto che dal nome sembrano elenchi prezzi (ep_file) si leggono per primi.
 * - L'importazione crea (o aggiorna) il listino del contratto con str_importa_listino e lo collega al contratto. Le voci esistenti con lo stesso codice
 *   mantengono la loro descrizione (lo stesso codice in elenchi di committenti diversi non sovrascrive): cambia solo il prezzo nel listino.
 * Niente si importa senza conferma: prima l'anteprima, poi «Importa».
 */
declare(strict_types=1);

const EP_NOME = '/elenco[\s_\-.]*prezzi|elenco[\s_\-.]*p\.?\s*u|\bE\.?P\.?U?\b|prezzi[\s_\-.]*unitari|listino|prezzario|prezziario|tariffa/i';
const EP_UM = ['H', 'ORE', 'ORA', 'MQ', 'M2', 'M²', 'ML', 'M', 'KM', 'KG', 'T', 'TON', 'Q', 'QL', 'CAD', 'CADAUNO', 'N', 'NR', 'N.', 'NUM', 'MC', 'M3', 'M³', 'L', 'LT', 'GG', 'GIORNO', 'GIORNI', 'MESE', 'ANNO',
    'A CORPO', 'CORPO', 'AC', '%', 'PZ', 'CF', 'CP', 'MQXCM', 'MQ/CM', 'KW', 'SETT', 'ORE/UOMO', 'H/UOMO', 'INT', 'VIAGGIO', 'VOL', 'COPPIA', 'KMQ'];

function ep_num($v): ?float
{
    if (is_int($v) || is_float($v)) return (float)$v;
    $s = trim(str_replace(['€', 'EUR', 'euro', "\u{00A0}", ' '], '', (string)$v)); if ($s === '' || !preg_match('/^-?[\d.,\']+$/', $s)) return null;
    if (preg_match('/,\d{1,6}$/', $s)) $s = str_replace(['.', "'", ','], ['', '', '.'], $s);   // 1.234,56
    elseif (preg_match('/\.\d+$/', $s) && substr_count($s, '.') === 1 && !preg_match('/^\d{1,3}\.\d{3}$/', $s)) $s = str_replace([',', "'"], '', $s);   // 1234.56 (anche i valori di Excel con molti decimali)
    else $s = str_replace(['.', ',', "'"], '', $s);
    return is_numeric($s) ? (float)$s : null;
}
function ep_codice(string $c): bool
{
    $c = trim($c); if (mb_strlen($c) < 3 || mb_strlen($c) > 30 || preg_match('/\s{2,}/', $c)) return false;
    return (bool)preg_match('/^(?=.*\d)(?=.*[A-Za-z])[A-Za-z0-9]+([.\-_\/ ][A-Za-z0-9]+){1,6}$/', $c) || (bool)preg_match('/^[A-Z]{1,4}\d{2,6}[A-Z]?$/', $c);
}
function ep_um(string $u): ?string { $x = strtoupper(trim(preg_replace('/\s+/', ' ', $u), " .")); if ($x === 'N') return 'N'; foreach (EP_UM as $m) if ($x === rtrim($m, '.')) return $x; return null; }
/** Voci da righe a celle. Ritorna voci (codice, descrizione, um, prezzo), scartate e righe lette. */
function ep_analizza(array $righe): array
{
    $V = []; $cap = []; $ult = null; $scarti = 0; $lette = 0; $senzaUm = 0;
    foreach ($righe as $r) {
        $c = array_values(array_filter(array_map(fn($x) => is_string($x) ? trim(preg_replace('/\s+/u', ' ', $x)) : $x, (array)$r), fn($x) => $x !== null && $x !== '')); if (!$c) continue; $lette++;
        $iCod = null; foreach ($c as $i => $x) if (is_string($x) && ep_codice($x)) { $iCod = $i; break; }
        $iPr = null; for ($i = count($c) - 1; $i >= 0; $i--) { if ($i === $iCod) continue; $n = ep_num($c[$i]); if ($n !== null && $n > 0 && (is_float($c[$i]) || is_int($c[$i]) || preg_match('/[,.]\d|€/', (string)$c[$i]))) { $iPr = $i; break; } }
        $iUm = null; foreach ($c as $i => $x) if ($i !== $iCod && $i !== $iPr && is_string($x) && ep_um($x) !== null) { $iUm = $i; break; }
        $desc = ''; foreach ($c as $i => $x) if (!in_array($i, [$iCod, $iPr, $iUm], true) && is_string($x) && mb_strlen($x) > mb_strlen($desc) && ep_num($x) === null) $desc = $x;
        if ($iCod === null) {   // continua la descrizione della voce o del capitolo precedente
            if ($ult !== null && $iPr === null && $desc !== '' && mb_strlen($desc) > 2) { if (isset($V[$ult])) $V[$ult]['descrizione'] .= ' ' . $desc; elseif (isset($cap[$ult])) $cap[$ult] .= ' ' . $desc; }
            continue; }
        $cod = strtoupper(preg_replace('/\s+/', '', (string)$c[$iCod]));
        if ($iPr === null) { $cap[$cod] = $desc; $ult = $cod; continue; }   // capitolo (voce senza prezzo)
        $padre = ''; foreach ($cap as $k => $d) if ($k !== $cod && str_starts_with($cod, $k) && mb_strlen($k) > mb_strlen($padre)) $padre = $k;
        if ($padre !== '' && ($desc === '' || preg_match('/^[-–a-zà-ù]/u', $desc))) $desc = trim($cap[$padre] . ' ' . $desc);
        if ($desc === '') { $scarti++; continue; }
        $um = $iUm !== null ? ep_um((string)$c[$iUm]) : ''; if ($um === '') $senzaUm++;
        if (!isset($V[$cod])) $V[$cod] = ['codice' => mb_substr($cod, 0, 40), 'descrizione' => mb_substr($desc, 0, 8000), 'um' => $um, 'prezzo' => round((float)ep_num($c[$iPr]), 4)];
        $ult = $cod;
    }
    return ['voci' => array_values($V), 'lette' => $lette, 'scartate' => $scarti, 'senzaUm' => $senzaUm, 'capitoli' => count($cap)];
}
/** Righe a celle dal testo letto dall'agente: Excel (tabulazioni) o PDF (due o più spazi). */
function ep_righe_testo(string $t): array
{
    $R = []; foreach (preg_split('/\n/', $t) as $l) { if (str_starts_with($l, '=== ')) continue; $R[] = str_contains($l, "\t") ? explode("\t", $l) : preg_split('/\s{2,}|\t/', trim($l)); }
    return $R;
}

/** Elenchi prezzi della cartella del contratto (dal nome), con lo stato della lettura e, se il testo c'è, il numero di voci riconosciute. */
function ep_file(string $t, int $id): array
{
    $ids = []; foreach (arc_albero() as $cid => [, , $aq, $att]) if (($t === 'aq' ? $aq : $att) === $id) $ids[] = (int)$cid; if (!$ids) return [];
    $C = arc_sotto($ids); $out = []; $visti = [];
    $st = db()->query('SELECT p.id, p.file_id, p.cartella_id, p.nome, p.modificato, f.dimensione, x.stato, x.testo FROM arc_posizioni p JOIN arc_file f ON f.id = p.file_id LEFT JOIN arc_testi x ON x.file_id = p.file_id
        WHERE p.cartella_id IN (' . implode(',', $C) . ") AND p.nome REGEXP '\\\\.(pdf|p7m|xlsx|xlsm|xls|docx)$' ORDER BY p.modificato DESC");
    foreach ($st as $p) { if (!preg_match(EP_NOME, $p['nome'] . ' ' . (arc_albero()[(int)$p['cartella_id']][1] ?? '')) || isset($visti[$p['file_id']])) continue; $visti[$p['file_id']] = 1;
        $n = null; if ($p['testo'] !== null) { $a = ep_analizza(ep_righe_testo(gzuncompress($p['testo']))); $n = count($a['voci']); }
        $out[] = ['fileId' => (int)$p['file_id'], 'arcId' => (int)$p['id'], 'nome' => $p['nome'], 'file' => ltrim(arc_percorso((int)$p['cartella_id']) . '\\' . $p['nome'], '\\'), 'modificato' => $p['modificato'],
            'byte' => (int)$p['dimensione'], 'stato' => $p['stato'], 'voci' => $n];
        if (count($out) >= 200) break; }
    return $out;
}
/** Id dei file di elenchi prezzi ancora da leggere (per la lettura dell'agente: vengono prima degli altri). */
function ep_da_leggere(int $max): array
{
    if (!tabella_esiste('arc_testi')) return []; $C = []; foreach (arc_albero() as $cid => $x) if (txt_contratto_cartella((int)$cid)) $C[] = (int)$cid; if (!$C) return [];
    $out = []; foreach (db()->query('SELECT p.file_id, MIN(p.id) pid, MIN(p.nome) nome FROM arc_posizioni p JOIN arc_file f ON f.id = p.file_id LEFT JOIN arc_testi t ON t.file_id = p.file_id
        WHERE t.file_id IS NULL AND f.dimensione BETWEEN 1 AND 60000000 AND p.cartella_id IN (' . implode(',', $C) . ") AND p.nome REGEXP '\\\\.(pdf|p7m|xlsx|xlsm|xls|docx)$' AND p.nome REGEXP '(?i)prezz|listino|tariffa|(^|[^a-z])e[._ -]?p[._ -]?u?([^a-z]|$)' GROUP BY p.file_id") as $r)
        if (preg_match(EP_NOME, $r['nome'])) { $out[] = [(int)$r['file_id'], (int)$r['pid']]; if (count($out) >= $max) break; }
    return $out;
}
/** Riquadro della scheda: listino collegato e file trovati. */
function ep_contratto(string $t, int $id): array
{
    $pdo = db(); $tab = $t === 'aq' ? 'str_accordi_quadro' : 'str_attuativi'; $k = $pdo->query("SELECT codice, descrizione, listino_id, " . ($t === 'att' ? 'aq_id' : 'NULL aq_id') . " FROM $tab x WHERE id = $id")->fetch() ?: [];
    $L = null; if (!empty($k['listino_id'])) { $l = $pdo->query('SELECT id, codice, nome, ribasso, (SELECT COUNT(*) FROM listino_righe r WHERE r.listino_id = l.id) n FROM listini l WHERE id = ' . (int)$k['listino_id'])->fetch(); if ($l) $L = ['id' => (int)$l['id'], 'codice' => $l['codice'], 'nome' => $l['nome'], 'ribasso' => (float)$l['ribasso'], 'voci' => (int)$l['n']]; }
    $eredita = null; if ($t === 'att' && !$L && !empty($k['aq_id'])) { $l = $pdo->query('SELECT l.codice, l.nome FROM str_accordi_quadro a JOIN listini l ON l.id = a.listino_id WHERE a.id = ' . (int)$k['aq_id'])->fetch(); if ($l) $eredita = $l['codice'] . ' · ' . $l['nome']; }
    return ['listino' => $L, 'eredita' => $eredita, 'file' => arc_attivo() ? ep_file($t, $id) : [], 'codiceProposto' => 'EP-' . ($k['codice'] ?? $id), 'nomeProposto' => 'Elenco prezzi ' . ($k['descrizione'] ?? '')];
}
/** Anteprima: da righe (Excel caricato) o da un file della cartella già letto. */
function ep_anteprima(array $in): array
{
    if (!empty($in['fileId'])) { $x = db()->query('SELECT testo FROM arc_testi WHERE file_id = ' . (int)$in['fileId'])->fetch(); if (!$x || $x['testo'] === null) errore('Il testo di questo file non è disponibile: l\'agente non l\'ha ancora letto.');
        $a = ep_analizza(ep_righe_testo(gzuncompress($x['testo']))); }
    else $a = ep_analizza(array_slice((array)($in['righe'] ?? []), 0, 30000));
    return $a;
}
function ep_importa(int $az, array $in, string $chi): array
{
    $t = (string)($in['tipo'] ?? ''); if (!in_array($t, ['aq', 'att'], true)) errore('Tipo non valido.'); $id = (int)($in['contrattoId'] ?? 0); della_azienda($t === 'aq' ? 'str_accordi_quadro' : 'str_attuativi', $id);
    $a = ep_anteprima($in); if (!$a['voci']) errore('Nessuna voce riconosciuta nel file.');
    $rib = numero_o_null($in['ribasso'] ?? 0, 'Ribasso', 100) ?? 0; $comm = (int)db()->query('SELECT committente_id FROM ' . ($t === 'aq' ? 'str_accordi_quadro' : 'str_attuativi') . " WHERE id = $id")->fetchColumn();
    $r = str_importa_listino($az, ['codice' => (string)($in['codice'] ?? ''), 'nome' => (string)($in['nome'] ?? ''), 'committenteId' => $comm, 'ribasso' => $rib, 'note' => mb_substr('Importato dall\'elenco prezzi ' . (string)($in['origine'] ?? ''), 0, 4000),
        'righe' => array_map(fn($v) => [$v['codice'], $v['descrizione'], $v['um'], $v['prezzo']], $a['voci']), 'collega' => [['tipo' => $t, 'id' => $id]], 'mantieniDescrizioni' => 1], $chi);
    registra('ep_importa', "$chi: $t $id, listino " . (string)($in['codice'] ?? '') . ': ' . $r['prezzi'] . ' prezzi, ' . $r['voci_nuove'] . ' voci nuove');
    return $r + ['voci' => count($a['voci'])];
}
