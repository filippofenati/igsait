<?php
/**
 * Contabilità del cantiere (divisione stradale):
 * - le righe di costo (manodopera, mezzi, attrezzature del giorno; materiali e noleggi riga per riga) si «contabilizzano»
 *   in tutto o in parte nella contabilità di un giorno (str_cont_costi: chiave della riga di costo e quantità), così il capo cantiere
 *   vede cosa è già stato remunerato;
 * - la contabilità validata (str_cont_giorni: numero SAL, accordo quadro, attuativo coerenti con il cantiere) finisce nel documento
 *   «Contabilità» (CON) del ciclo attivo con quel SAL, AQ e attuativo; se quel documento è già tutto evaso da un SAL se ne crea uno nuovo;
 * - il SAL evade le righe della Contabilità (evasione normale); la fattura si genera dal SAL anche con l'evasione libera (md_evasioni):
 *   una riga di SAL → più righe di fattura, più righe di SAL → una riga, con il controllo che i totali coincidano.
 */
declare(strict_types=1);

/** Contabilità del giorno validata (o null). */
function cont_validata(int $kid, string $data): ?array
{
    $st = db()->prepare('SELECT g.*, aq.codice aqc, att.codice attc FROM str_cont_giorni g LEFT JOIN str_accordi_quadro aq ON aq.id = g.aq_id LEFT JOIN str_attuativi att ON att.id = g.att_id WHERE g.cantiere_id = ? AND g.data = ?');
    $st->execute([$kid, $data]); $g = $st->fetch(); if (!$g) return null;
    $D = array_map(fn($h) => ['id' => (int)$h['id'], 'numero' => 'CON ' . $h['anno'] . '/' . $h['numero'], 'stato' => $h['stato'], 'salNumero' => (int)$h['sal_numero']],
        db()->query("SELECT DISTINCT h.id, h.anno, h.numero, h.stato, h.sal_numero FROM str_contabilita c JOIN md_righe r ON r.id = c.md_riga_id JOIN md_teste h ON h.id = r.testa_id WHERE c.cantiere_id = $kid AND c.data = " . db()->quote($data))->fetchAll());
    $ev = (float)db()->query("SELECT COALESCE(SUM(r.qta_evasa), 0) FROM str_contabilita c JOIN md_righe r ON r.id = c.md_riga_id WHERE c.cantiere_id = $kid AND c.data = " . db()->quote($data))->fetchColumn();
    return ['salNumero' => (int)$g['sal_numero'], 'aq' => $g['aqc'] ?? '', 'att' => $g['attc'] ?? '', 'il' => $g['validata_il'], 'da' => $g['validata_da'], 'documenti' => $D, 'inSal' => $ev > 0.0005 ? 1 : 0];
}

/** Quantità contabilizzate per chiave della riga di costo: [chiave => [cont_data => quantità]]. */
function cont_mappa(int $kid): array
{
    $M = []; foreach (db()->query("SELECT chiave, cont_data, quantita FROM str_cont_costi WHERE cantiere_id = $kid") as $x) $M[$x['chiave']][$x['cont_data']] = (float)$x['quantita'];
    return $M;
}
/** Annota le righe di costo (sezioni di str_costi_cantiere) con quanto è contabilizzato in questa contabilità e nelle altre. */
function cont_annota(array &$C, array $M, string $contData): void
{
    foreach ($C as &$X) foreach ($X['righe'] as &$r) {
        $k = $r['chiave'] ?? null; if (!$k) continue;
        $E = $M[$k] ?? []; $qui = (float)($E[$contData] ?? 0); unset($E[$contData]);
        $r['evasaQui'] = round($qui, 3); $r['evasaAltre'] = round(array_sum($E), 3); $r['contAltre'] = array_keys($E);
        $r['residuo'] = round((float)$r['quantita'] - $r['evasaAltre'], 3);
    }
    unset($X, $r);
}
/** Righe di costo dei giorni precedenti (ultimi 120) non ancora contabilizzate del tutto, o contabilizzate in questa contabilità. */
function cont_precedenti(int $kid, string $contData, array $M): array
{
    $st = db()->prepare("SELECT DISTINCT data FROM v_str_prestazioni WHERE cantiere_id = ? AND data < ? AND data >= DATE_SUB(?, INTERVAL 120 DAY) UNION SELECT DISTINCT data FROM str_ore_scelte WHERE cantiere_id = ? AND data < ? AND data >= DATE_SUB(?, INTERVAL 120 DAY) ORDER BY data DESC");
    $st->execute([$kid, $contData, $contData, $kid, $contData, $contData]);
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $d) {
        $c = str_costi_cantiere($kid, $d)['costi']; cont_annota($c, $M, $contData);
        foreach ($c as $tp => $X) foreach ($X['righe'] as $r) {
            if (empty($r['chiave']) || ((float)$r['quantita'] - $r['evasaAltre'] <= 0.0005 && $r['evasaQui'] <= 0)) continue;
            $r['sezione'] = $tp; $r['data'] = $d; $out[] = $r;
        }
    }
    return $out;
}

/** Accordo quadro / attuativo dal codice digitato (codice interno o del committente): id se coincide con quello del cantiere, altrimenti errore. */
function cont_codice_coerente(int $az, string $tab, string $cod, ?int $atteso, string $cosa): int
{
    $cod = trim($cod); if ($cod === '') errore("Indica il codice dell'$cosa.");
    $ex = $atteso ? db()->query("SELECT codice, codice_committente FROM $tab WHERE id = $atteso")->fetch() : null;
    $st = db()->prepare("SELECT id FROM $tab WHERE azienda_id = ? AND (codice = ? OR (codice_committente <> '' AND codice_committente = ?))"); $st->execute([$az, $cod, $cod]);
    $ids = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    if (!$ex) errore("Il cantiere non ha l'$cosa collegato in anagrafica: non si può verificare il codice «{$cod}».");
    if (!in_array((int)$atteso, $ids, true)) errore(($ids ? "L'$cosa «{$cod}» non è quello collegato al cantiere" : "L'$cosa «{$cod}» non esiste") . " (sul cantiere: {$ex['codice']}" . ($ex['codice_committente'] ? " / {$ex['codice_committente']}" : '') . '). Contabilità non validata.');
    return (int)$atteso;
}

/** Documento Contabilità aperto con quel SAL, AQ e attuativo (lo crea se manca o se quello esistente è già tutto evaso). [id, nuovo, numero del documento evaso trovato] */
function cont_documento(int $az, int $sal, int $aq, ?int $att, int $cli, string $chi): array
{
    $st = db()->prepare("SELECT h.id, h.stato, CONCAT('CON ', h.anno, '/', h.numero) n FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id WHERE h.azienda_id = ? AND t.codice = 'CON' AND h.sal_numero = ? AND h.aq_id = ? AND h.att_id <=> ? AND h.stato <> 'annullato' ORDER BY h.id DESC");
    $st->execute([$az, $sal, $aq, $att]); $evaso = '';
    foreach ($st->fetchAll() as $h) { if (in_array($h['stato'], ['bozza', 'confermato', 'parziale'], true)) return [(int)$h['id'], false, '']; if (!$evaso) $evaso = $h['n']; }
    $id = md_crea($az, 'CON', ['data' => pr_oggi(), 'cliente_id' => $cli, 'sal_numero' => $sal, 'aq_id' => $aq, 'att_id' => $att, 'stato' => 'bozza', 'note' => ''], [], $chi);
    return [$id, true, $evaso];
}
/** Aggiunge righe in coda al documento (senza riscrivere le esistenti). Ritorna gli id delle righe. */
function cont_righe_accoda(int $id, array $R): array
{
    $o = (int)db()->query("SELECT COALESCE(MAX(ordine), 0) FROM md_righe WHERE testa_id = $id")->fetchColumn(); $ids = [];
    $ins = db()->prepare('INSERT INTO md_righe (testa_id, ordine, descrizione, um, quantita, prezzo, importo, cantiere_id, note, voce_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    foreach ($R as $r) { $ins->execute([$id, ++$o, mb_substr($r['descrizione'], 0, 255), mb_substr($r['um'], 0, 12), $r['quantita'], $r['prezzo'], round($r['quantita'] * $r['prezzo'], 2), $r['cantiere_id'], mb_substr($r['note'], 0, 255), $r['voce_id']]); $ids[] = (int)db()->lastInsertId(); }
    return $ids;
}
/** Dopo aver aggiunto o tolto righe: totale, stato (bozza → da evadere), testa vuota eliminata. */
function cont_doc_sistema(int $id, string $chi): void
{
    if (!(int)db()->query("SELECT COUNT(*) FROM md_righe WHERE testa_id = $id")->fetchColumn()) { db()->exec("DELETE FROM md_teste WHERE id = $id"); return; }
    md_totale($id);
    if (db()->query("SELECT stato FROM md_teste WHERE id = $id")->fetchColumn() === 'bozza') md_conferma($id, $chi, true); else md_ricalcola($id);
    db()->prepare('UPDATE md_teste SET aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute([$chi, $id]);
}

/** Valida la contabilità del cantiere nel giorno: controlla SAL, AQ e attuativo e la riporta nel documento Contabilità. */
function cont_valida(array $k, string $data, int $sal, string $aqCod, string $attCod, string $chi): array
{
    $az = AZ(); $kid = (int)$k['id'];
    if ($sal < 1) errore('Indica il numero del SAL.');
    if (cont_validata($kid, $data)) errore('La contabilità di questo giorno è già validata.');
    $st = db()->prepare('SELECT c.*, v.codice, v.descrizione, v.um FROM str_contabilita c JOIN str_voci v ON v.id = c.voce_id WHERE c.cantiere_id = ? AND c.data = ? ORDER BY c.ordine, c.id'); $st->execute([$kid, $data]); $C = $st->fetchAll();
    if (!$C) errore('La contabilità del giorno non ha righe: salvala prima di validarla.');
    $aq = cont_codice_coerente($az, 'str_accordi_quadro', $aqCod, $k['aq_id'] ? (int)$k['aq_id'] : null, 'accordo quadro');
    $att = cont_codice_coerente($az, 'str_attuativi', $attCod, $k['att_id'] ? (int)$k['att_id'] : null, 'attuativo');
    md_inizializza($az, $chi);
    [$id, $nuovo, $evaso] = cont_documento($az, $sal, $aq, $att, (int)$k['committente_id'], $chi);
    $it = substr($data, 8, 2) . '/' . substr($data, 5, 2) . '/' . substr($data, 0, 4);
    $R = array_map(fn($c) => ['descrizione' => $c['codice'] . ' · ' . $c['descrizione'], 'um' => (string)$c['um'], 'quantita' => (float)$c['quantita'], 'prezzo' => round((float)$c['prezzo'] * (1 - (float)$c['ribasso'] / 100), 4),
        'cantiere_id' => $kid, 'voce_id' => (int)$c['voce_id'], 'note' => "Contabilità $it · {$k['codice']}" . ((float)$c['ribasso'] ? ' · prezzo ' . str_replace('.', ',', (string)(float)$c['prezzo']) . ' ribasso ' . str_replace('.', ',', (string)(float)$c['ribasso']) . '%' : '') . ($c['note'] !== '' ? ' · ' . $c['note'] : '')], $C);
    $ids = cont_righe_accoda($id, $R);
    $up = db()->prepare('UPDATE str_contabilita SET md_riga_id = ? WHERE id = ?'); foreach ($C as $i => $c) $up->execute([$ids[$i], $c['id']]);
    db()->prepare('INSERT INTO str_cont_giorni (azienda_id, cantiere_id, data, sal_numero, aq_id, att_id, validata_il, validata_da) VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)')->execute([$az, $kid, $data, $sal, $aq, $att, $chi]);
    cont_doc_sistema($id, $chi);
    $n = db()->query("SELECT CONCAT('CON ', anno, '/', numero) FROM md_teste WHERE id = $id")->fetchColumn();
    return ['id' => $id, 'numero' => $n, 'nuovo' => $nuovo, 'evaso' => $evaso];
}
/** Riapre la contabilità validata: toglie le righe dal documento Contabilità (se non sono già in un SAL). */
function cont_riapri(int $kid, string $data, string $chi): void
{
    if (!cont_validata($kid, $data)) errore('La contabilità di questo giorno non è validata.');
    $q = db()->quote($data);
    $R = db()->query("SELECT r.id, r.testa_id, r.qta_evasa FROM str_contabilita c JOIN md_righe r ON r.id = c.md_riga_id WHERE c.cantiere_id = $kid AND c.data = $q")->fetchAll();
    foreach ($R as $r) if ((float)$r['qta_evasa'] > 0.0005) errore('La contabilità è già (anche in parte) in un SAL: annulla prima il SAL.');
    $T = array_unique(array_map(fn($r) => (int)$r['testa_id'], $R));
    if ($R) db()->exec('DELETE FROM md_righe WHERE id IN (' . implode(',', array_map(fn($r) => (int)$r['id'], $R)) . ')');
    foreach ($T as $t) cont_doc_sistema($t, $chi);
    db()->exec("DELETE FROM str_cont_giorni WHERE cantiere_id = $kid AND data = $q");
}

/** Sposta righe (non ancora in un SAL) di un documento Contabilità in un altro con lo stesso accordo quadro e attuativo, o in uno nuovo con il SAL indicato. */
function cont_sposta(int $az, int $da, array $righe, int $dest, int $salNuovo, string $chi): int
{
    $h = db()->query("SELECT h.*, t.codice tc FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id WHERE h.id = $da AND h.azienda_id = $az")->fetch();
    if (!$h || $h['tc'] !== 'CON') errore('Documento Contabilità non trovato.', 404);
    $righe = array_values(array_unique(array_filter(array_map('intval', $righe)))); if (!$righe) errore('Scegli le righe da spostare.');
    $R = db()->query("SELECT id, qta_evasa FROM md_righe WHERE testa_id = $da AND id IN (" . implode(',', $righe) . ')')->fetchAll();
    if (count($R) !== count($righe)) errore('Righe non valide.');
    foreach ($R as $r) if ((float)$r['qta_evasa'] > 0.0005) errore('Alcune righe sono già in un SAL: non si spostano.');
    if ($dest) {
        $d = db()->query("SELECT h.*, t.codice tc FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id WHERE h.id = $dest AND h.azienda_id = $az")->fetch();
        if (!$d || $d['tc'] !== 'CON') errore('Documento di destinazione non trovato.', 404);
        if ($dest === $da) errore('Scegli un altro documento.');
        if ((int)$d['aq_id'] !== (int)$h['aq_id'] || (int)$d['att_id'] !== (int)$h['att_id']) errore('Il documento di destinazione ha accordo quadro o attuativo diversi.');
        if (!in_array($d['stato'], ['bozza', 'confermato', 'parziale'], true)) errore('Il documento di destinazione è già tutto evaso (o annullato): scegline un altro o creane uno nuovo.');
    } else {
        if ($salNuovo < 1) errore('Indica il numero del SAL del nuovo documento.');
        [$dest] = cont_documento($az, $salNuovo, (int)$h['aq_id'], $h['att_id'] ? (int)$h['att_id'] : null, (int)$h['cliente_id'], $chi);
        if ($dest === $da) errore("Il documento è già quello del SAL $salNuovo.");
    }
    $o = (int)db()->query("SELECT COALESCE(MAX(ordine), 0) FROM md_righe WHERE testa_id = $dest")->fetchColumn();
    $up = db()->prepare('UPDATE md_righe SET testa_id = ?, ordine = ? WHERE id = ?'); foreach ($righe as $r) $up->execute([$dest, ++$o, $r]);
    cont_doc_sistema($dest, $chi); cont_doc_sistema($da, $chi);
    return $dest;
}

/**
 * Fattura dal SAL con evasione libera. $G: gruppi [origini => [[rigaId, quantita]], righe => [righe di fattura]]: in ogni gruppo l'importo delle righe di fattura
 * deve essere uguale a quello delle quote di SAL evase. I collegamenti riga di fattura ↔ riga di SAL (md_evasioni) ripartiscono quantità e importo in proporzione.
 */
function cont_ft_da_sal(int $az, int $salId, string $data, string $note, array $G, string $chi, string $tipoDest = ''): int
{
    $S = md_json($salId);
    $tipoDest = $tipoDest !== '' ? $tipoDest : md_tipo_fattura($az, 'FT'); $TD = md_tipo($az, $tipoDest);   // v329: evasione libera come parametro del tipo di destinazione
    if (!(int)$TD['attivo'] || !in_array($S['tipo'], array_filter(explode(',', (string)($TD['evasione_libera'] ?? ''))), true)) errore("Il tipo {$TD['codice']} non si genera con l'evasione libera da {$S['tipoNome']} (parametro del tipo documento).");
    if (!in_array($S['stato'], ['confermato', 'parziale'], true)) errore('Si fattura solo un SAL confermato e non ancora tutto evaso.');
    $RS = []; foreach ($S['righe'] as $r) $RS[$r['id']] = $r;
    // importo già evaso di ogni riga del SAL (evasione normale + libera)
    $EI = []; foreach (db()->query("SELECT o.id, COALESCE(SUM(f.importo), 0) i FROM md_righe o JOIN md_righe f ON f.origine_riga_id = o.id JOIN md_teste h ON h.id = f.testa_id WHERE o.testa_id = $salId AND h.stato NOT IN ('bozza', 'annullato') GROUP BY o.id
        UNION ALL SELECT o.id, COALESCE(SUM(e.importo), 0) FROM md_righe o JOIN md_evasioni e ON e.origine_riga_id = o.id JOIN md_righe f ON f.id = e.riga_id JOIN md_teste h ON h.id = f.testa_id WHERE o.testa_id = $salId AND h.stato NOT IN ('bozza', 'annullato') GROUP BY o.id") as $x) $EI[(int)$x['id']] = ($EI[(int)$x['id']] ?? 0) + (float)$x['i'];
    $usata = []; $usI = []; $FT = []; $LINK = []; $gi = 0;
    if (!$G) errore('Aggiungi almeno un gruppo di righe.');
    foreach (array_values($G) as $g) {
        $gi++; $O = []; $impO = 0.0;
        foreach ((array)($g['origini'] ?? []) as $o) {
            $rid = (int)($o['rigaId'] ?? 0); $q = round((float)($o['quantita'] ?? 0), 3); if (!$rid || $q <= 0) continue;
            if (!isset($RS[$rid])) errore("Gruppo $gi: riga del SAL non valida.");
            $r = $RS[$rid]; $res = round($r['quantita'] - $r['evasa'] - ($usata[$rid] ?? 0), 3);
            if ($r['chiusa'] || $q > $res + 0.0005) errore("Gruppo $gi: la riga {$rid} del SAL ha un residuo di " . str_replace('.', ',', (string)$res) . ' (' . $r['um'] . ').');
            $usata[$rid] = ($usata[$rid] ?? 0) + $q;
            // a saldo della riga: l'importo che resta (niente differenze di arrotondamento); altrimenti quantità × prezzo netto
            $fine = abs($usata[$rid] - round($r['quantita'] - $r['evasa'], 3)) < 0.0005;
            $imp = $fine ? round((float)$r['importo'] - ($EI[$rid] ?? 0) - ($usI[$rid] ?? 0), 2) : round($q * (float)$r['prezzo'] * (1 - (float)($r['sconto'] ?? 0) / 100), 2);
            $usI[$rid] = ($usI[$rid] ?? 0) + $imp;
            $O[] = ['id' => $rid, 'q' => $q, 'imp' => $imp]; $impO += $imp;
        }
        if (!$O) errore("Gruppo $gi: scegli almeno una riga del SAL.");
        $F = [];
        foreach ((array)($g['righe'] ?? []) as $f) {
            $a2 = (int)($f['articoloId'] ?? 0) ?: null; if ($a2) della_azienda('articoli', $a2, 'Articolo');
            $vo = (int)($f['voceId'] ?? 0) ?: null; if ($vo) della_azienda('str_voci', $vo, 'Voce');
            $d = testo($f['descrizione'] ?? '', 255, false, 'Descrizione'); if (!$a2 && $d === '') continue;
            $q = numero_dec_o_null($f['quantita'] ?? null, 'Quantità', 9999999, 3); if ($q === null || $q <= 0) errore("Gruppo $gi: indica la quantità delle righe di fattura.");
            $p = numero_dec_o_null($f['prezzo'] ?? null, 'Prezzo', 99999999, 4); if ($p === null) errore("Gruppo $gi: indica il prezzo delle righe di fattura.");
            $sc = numero_o_null($f['sconto'] ?? null, 'Sconto', 100);
            $F[] = ['articolo_id' => $a2, 'voce_id' => $vo, 'descrizione' => $d, 'um' => mb_substr(trim((string)($f['um'] ?? '')), 0, 12), 'quantita' => $q, 'prezzo' => $p, 'sconto' => $sc,
                'iva' => numero_o_null($f['iva'] ?? null, 'IVA', 100), 'note' => testo($f['note'] ?? '', 255, false, 'Note'), 'cantiere_id' => (int)($f['cantiereId'] ?? 0) ?: ($RS[$O[0]['id']]['cantiereRigaId'] ?: null),
                'imp' => round($q * $p * (1 - (float)($sc ?? 0) / 100), 2)];
        }
        if (!$F) errore("Gruppo $gi: aggiungi almeno una riga di fattura.");
        $impF = round(array_sum(array_column($F, 'imp')), 2);
        if (abs($impF - round($impO, 2)) > 0.005) errore("Gruppo $gi: il totale delle righe di fattura (" . number_format($impF, 2, ',', '.') . ' €) è diverso da quello delle righe del SAL evase (' . number_format($impO, 2, ',', '.') . ' €).');
        // ripartizione proporzionale all'importo delle righe di fattura (l'ultima prende il resto)
        foreach ($O as $o) { $qa = 0.0; $ia = 0.0; $n = count($F);
            foreach ($F as $j => $f) { $w = $impF > 0 ? $f['imp'] / $impF : 1 / $n; $last = $j === $n - 1;
                $qq = $last ? round($o['q'] - $qa, 3) : round($o['q'] * $w, 3); $ii = $last ? round($o['imp'] - $ia, 2) : round($o['imp'] * $w, 2); $qa += $qq; $ia += $ii;
                $LINK[] = ['f' => count($FT) + $j, 'o' => $o['id'], 'q' => $qq, 'i' => $ii, 'g' => $gi]; } }
        foreach ($F as $f) { unset($f['imp']); $FT[] = $f; }
    }
    $cli = $S['clienteId'] ?: null;
    $id = md_crea($az, $tipoDest, ['data' => $data, 'cliente_id' => $cli, 'fornitore_id' => $S['fornitoreId'] ?: null, 'cantiere_id' => $S['cantiereId'] ?: null, 'sal_numero' => $S['salNumero'], 'aq_id' => $S['aqId'] ?: null, 'att_id' => $S['attId'] ?: null,
        'riferimento' => mb_substr($S['numero'], 0, 80), 'note' => $note, 'stato' => 'bozza'], $FT, $chi);
    $rid = db()->query("SELECT id FROM md_righe WHERE testa_id = $id ORDER BY ordine, id")->fetchAll(PDO::FETCH_COLUMN);
    $ins = db()->prepare('INSERT INTO md_evasioni (riga_id, origine_riga_id, gruppo, quantita, importo) VALUES (?, ?, ?, ?, ?)');
    foreach ($LINK as $l) $ins->execute([(int)$rid[$l['f']], $l['o'], $l['g'], $l['q'], $l['i']]);
    md_conferma($id, $chi, true);
    return $id;
}
