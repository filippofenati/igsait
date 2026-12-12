<?php
/**
 * v371: gestione documentale a pagine. Prima la pagina riceveva tutti i documenti (27.000, circa 12 MB) e filtrava nel browser; ora il server
 * calcola l'elenco con le stesse regole di visibilità (documenti_elenco), applica filtri, ricerca e ordinamento e manda una pagina alla volta,
 * con i conteggi e le opzioni dei filtri. L'elenco degli oggetti collegabili (per la finestra «Modifica») si carica solo quando serve.
 */
const DOCP_PER_PAGINA = 200;
/** v371: campi dell'articolo che servono solo nella scheda (non nell'elenco). */
const AN_ART_SOLO_SCHEDA = ['amm' => 1, 'ultimiAcquisti' => 1, 'prezziFornitori' => 1, 'divisioni' => 1, 'barriera' => 1, 'descrizioneEstesa' => 1];


/** Categoria principale e sottocategoria di un documento. */
function docp_cat(array $d, array $C): array
{
    $c = $C[(int)$d['categoriaId']] ?? null; if (!$c) return ['cat' => '', 'sub' => '', 'catId' => 0];
    if (!empty($c['padreId'])) { $p = $C[(int)$c['padreId']] ?? null; return ['cat' => $p['nome'] ?? '', 'sub' => $c['nome'], 'catId' => (int)$c['padreId']]; }
    return ['cat' => $c['nome'], 'sub' => '', 'catId' => (int)$c['id']];
}

/** Una pagina dell'elenco con filtri (q, cat, sub, ori, scad, og[k] = id), ordinamento (sort, dir) e pagina; tutti = 1 per l'esportazione. */
function docp_pagina(array $u, array $in): array
{
    $E = documenti_elenco($u); $T = $E['documenti']; $C = []; foreach ($E['categorie'] as $c) $C[(int)$c['id']] = $c;
    $LAB = []; foreach ($E['oggetti'] as $k => $L) foreach ($L as [$id, $n]) $LAB[$k][(int)$id] = $n;
    $oggi = gmdate('Y-m-d'); $tra30 = gmdate('Y-m-d', strtotime('+30 days'));
    $scaduto = fn($d) => $d['scadenza'] !== '' && $d['scadenza'] < $oggi;
    $inScad = fn($d) => $d['scadenza'] !== '' && $d['scadenza'] >= $oggi && $d['scadenza'] <= $tra30;
    $q = mb_strtolower(trim((string)($in['q'] ?? ''))); $fc = (int)($in['cat'] ?? 0); $fs = (int)($in['sub'] ?? 0); $fo = (string)($in['ori'] ?? ''); $fz = (string)($in['scad'] ?? '');
    $og = []; foreach ((array)($in['og'] ?? []) as $k => $v) if ((int)$v) $og[(string)$k] = (int)$v;
    $L = array_values(array_filter($T, function ($d) use ($C, $LAB, $q, $fc, $fs, $fo, $fz, $og, $scaduto, $inScad) {
        $c = docp_cat($d, $C); $rel = (array)$d['rel'];
        if ($fc && $c['catId'] !== $fc) return false; if ($fs && (int)$d['categoriaId'] !== $fs) return false; if ($fo !== '' && $d['origine'] !== $fo) return false;
        if (($fz === 'scaduti' && !$scaduto($d)) || ($fz === '30' && !$inScad($d)) || ($fz === 'con' && $d['scadenza'] === '') || ($fz === 'senza' && $d['scadenza'] !== '')) return false;
        foreach ($og as $k => $v) if (!in_array($v, $rel[$k] ?? [], true)) return false;
        if ($q !== '') { $t = [$d['nome'], $d['descrizione'], $d['origine'], $c['cat'], $c['sub']]; foreach ($rel as $k => $ids) foreach ($ids as $i) $t[] = $LAB[$k][$i] ?? '';
            if (!str_contains(mb_strtolower(implode(' ', $t)), $q)) return false; }
        return true; }));
    $sk = (string)($in['sort'] ?? 'caricato'); $dir = (int)($in['dir'] ?? -1) < 0 ? -1 : 1;
    $chiave = function ($d) use ($sk, $C) { $c = docp_cat($d, $C);
        return match ($sk) { 'nome' => mb_strtolower($d['nome']), 'categoria' => mb_strtolower($c['cat'] . ' ' . $c['sub']), 'dataDoc' => $d['dataDoc'], 'scadenza' => $d['scadenza'] ?: '9999', 'origine' => $d['origine'], default => (string)$d['caricato'] }; };
    usort($L, fn($a, $b) => (($x = $chiave($a)) === ($y = $chiave($b)) ? 0 : ($x < $y ? -1 : 1)) * $dir ?: $b['id'] <=> $a['id']);
    $n = count($L); $pag = max(1, (int)($in['pagina'] ?? 1)); $tutti = !empty($in['tutti']);
    $R = $tutti ? $L : array_slice($L, ($pag - 1) * DOCP_PER_PAGINA, DOCP_PER_PAGINA);
    // etichette: degli oggetti nelle righe mandate e delle opzioni dei filtri (solo gli oggetti che hanno documenti)
    $pres = []; foreach ($T as $d) foreach ((array)$d['rel'] as $k => $ids) foreach ($ids as $i) $pres[$k][$i] = 1;
    $lab = []; foreach ($R as $d) foreach ((array)$d['rel'] as $k => $ids) foreach ($ids as $i) $lab[$k][$i] = $LAB[$k][$i] ?? '';
    $opz = []; foreach ($pres as $k => $ids) { $o = []; foreach (array_keys($ids) as $i) $o[] = [$i, $LAB[$k][$i] ?? '#' . $i]; usort($o, fn($a, $b) => strcoll((string)$a[1], (string)$b[1])); $opz[$k] = $o; }
    $ori = array_values(array_unique(array_map(fn($d) => $d['origine'], $T))); sort($ori);
    return ['documenti' => $R, 'n' => $n, 'tot' => count($T), 'pagina' => $tutti ? 1 : $pag, 'perPagina' => DOCP_PER_PAGINA,
        'scaduti' => count(array_filter($T, $scaduto)), 'inScadenza' => count(array_filter($T, $inScad)), 'senzaCategoria' => count(array_filter($T, fn($d) => !$d['categoriaImpostata'])),
        'origini' => $ori, 'opzioniOggetti' => $opz, 'colonne' => array_keys($pres),
        'etichette' => array_map(fn($m) => array_map(fn($i, $n) => [$i, $n], array_keys($m), array_values($m)), $lab),
        'categorie' => $E['categorie'], 'tipiOggetto' => $E['tipiOggetto'], 'vedeLetture' => $E['vedeLetture'] ?? 0];
}
