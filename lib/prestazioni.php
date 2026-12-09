<?php
/* ================= documento prestazione: stampa completa con foto (v293) ================= */
defined('PREVISTO') or exit;

/** Foto e documenti della prestazione: i suoi allegati e le foto «prima dei lavori» della squadra programmata collegata. */
function pr_allegati(array $p): array
{
    $sid = (int)db()->query('SELECT squadra_id FROM md_teste WHERE id = ' . (int)$p['testa_id'])->fetchColumn();
    $w = "(a.tipo = 'str_prest' AND a.ref_id = " . (int)$p['id'] . ')' . ($sid ? " OR (a.tipo = 'str_prog' AND a.ref_id = $sid AND a.categoria_id = " . (int)(prg_foto_tipo((int)$p['azienda_id'], 'pre') ?? 0) . ')' : '');
    return db()->query("SELECT a.id, a.tipo, a.nome, a.mime, a.caricato_da, a.caricato, a.categoria_id FROM allegati a WHERE $w ORDER BY a.id")->fetchAll();
}

/** Una foto della prestazione (anche quelle «prima» della squadra): chi vede la prestazione vede le sue foto. */
function pr_foto(array $u, int $pid, int $fid): void
{
    $p = str_prestazione_visibile($u, $pid);
    $a = null; foreach (pr_allegati($p) as $x) if ((int)$x['id'] === $fid) $a = $x;
    if (!$a) errore('Foto non trovata.', 404);
    $f = db()->query('SELECT file, mime, nome FROM allegati WHERE id = ' . $fid)->fetch(); $path = cartella_allegati() . '/' . $f['file'];
    if (!is_file($path)) errore('File non trovato sul server.', 404);
    header('Content-Type: ' . $f['mime']); header('Content-Length: ' . filesize($path)); header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, max-age=600');
    header("Content-Disposition: inline; filename*=UTF-8''" . rawurlencode($f['nome'])); readfile($path); exit;
}

/** Pagina stampabile: testata, posizione, meteo, persone, mezzi, attrezzature, materiali, lavorazioni eseguite, schede, documenti e foto in sequenza. */
function pr_stampa(array $u, int $id, bool $costi): void
{
    $p = str_prestazione_visibile($u, $id); $pdo = db();
    $h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    $n = fn($v, int $d = 2) => rtrim(rtrim(number_format((float)$v, $d, ',', '.'), '0'), ',');
    $eur = fn($v) => '€ ' . number_format((float)$v, 2, ',', '.');
    $k = $pdo->query('SELECT k.codice, k.descrizione, c.ragione_sociale cliente FROM v_cantieri_strade k LEFT JOIN clienti c ON c.id = COALESCE(k.committente_id, k.cliente_id) WHERE k.id = ' . (int)$p['cantiere_id'])->fetch() ?: [];
    $capo = $p['caposquadra_id'] ? $pdo->query("SELECT CONCAT(cognome, ' ', nome) FROM dipendenti WHERE id = " . (int)$p['caposquadra_id'])->fetchColumn() : '';
    $furg = $p['furgone_id'] ? $pdo->query("SELECT CONCAT_WS(' · ', codice, descrizione, targa) FROM mezzi WHERE id = " . (int)$p['furgone_id'])->fetchColumn() : '';
    $pos = '';
    if (!empty($p['autostrada_id'])) {
        $as = $pdo->query('SELECT CONCAT_WS(\' \', codice, nome) FROM str_autostrade WHERE id = ' . (int)$p['autostrada_id'])->fetchColumn();
        $pos = trim($as . ($p['pkm_da'] !== null ? ' da ' . sg_pkm_testo((float)$p['pkm_da']) : '') . ($p['pkm_a'] !== null ? ' a ' . sg_pkm_testo((float)$p['pkm_a']) : '')
            . ($p['carreggiata'] ? ' · ' . sg_carr_nome(sg_dir_strada((int)$p['autostrada_id']), $p['carreggiata']) : ''));
    }
    $st = $pdo->prepare("SELECT r.*, CONCAT(d.cognome, ' ', d.nome) dn, CONCAT_WS(' · ', m.codice, m.descrizione, m.targa) mn, CONCAT_WS(' · ', t.codice, t.descrizione) tn,
        CONCAT(o.cognome, ' ', o.nome) opn, CONCAT_WS(' ', ar.codice, ar.descrizione) an, f.ragione_sociale fn
        FROM v_str_prest_righe r LEFT JOIN dipendenti d ON d.id = r.dipendente_id LEFT JOIN mezzi m ON m.id = r.mezzo_id LEFT JOIN attrezzature t ON t.id = r.attrezzatura_id
        LEFT JOIN dipendenti o ON o.id = r.operatore_id LEFT JOIN articoli ar ON ar.id = r.articolo_id LEFT JOIN fornitori f ON f.id = r.fornitore_id
        WHERE r.prestazione_id = ? ORDER BY r.ordine, r.id"); $st->execute([$id]); $R = $st->fetchAll();
    $per = fn(string $t) => array_values(array_filter($R, fn($r) => $r['tipo'] === $t));
    $LAV = ob_lavorazioni($id)['righe'] ?? [];
    $SCH = $pdo->query("SELECT s.modulo, s.ora, s.esito, CONCAT(d.cognome, ' ', d.nome) dn FROM str_sic_schede s JOIN dipendenti d ON d.id = s.dipendente_id WHERE s.cantiere_id = " . (int)$p['cantiere_id'] . " AND s.data = " . $pdo->quote($p['data']) . ' ORDER BY s.ora')->fetchAll();
    $MAG = md_prestazione_elenco($id);
    $ALL = pr_allegati($p); $cat = array_flip(array_filter(['pre' => prg_foto_tipo((int)$p['azienda_id'], 'pre'), 'post' => prg_foto_tipo((int)$p['azienda_id'], 'post'), 'altre' => prg_foto_tipo((int)$p['azienda_id'], 'altre')]));
    $meteoSvg = null; $foto = ['pre' => [], 'post' => [], 'altre' => []]; $docs = []; $noView = [];
    foreach ($ALL as $a) {
        if ($a['tipo'] === 'str_prest' && preg_match('/^Meteo_.*\.svg$/', $a['nome'])) { $meteoSvg = $a; continue; }
        $img = in_array($a['mime'], ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true);
        $c = $a['tipo'] === 'str_prog' ? 'pre' : ($cat[(int)$a['categoria_id']] ?? ($img ? 'altre' : null));
        if ($c && $img) $foto[$c][] = $a; elseif ($c && str_starts_with((string)$a['mime'], 'image/')) $noView[] = $a; else $docs[] = $a;
    }
    $GG = ['domenica', 'lunedì', 'martedì', 'mercoledì', 'giovedì', 'venerdì', 'sabato'];
    $num = str_prest_numero($p); $data = $GG[(int)date('w', strtotime($p['data']))] . ' ' . date('d/m/Y', strtotime($p['data']));
    $src = fn($a) => 'api.php?a=str_prest_foto&id=' . $id . '&f=' . (int)$a['id'];
    $tab = function (array $th, array $rows, array $num = []) use ($h) {
        if (!$rows) return '';
        $o = '<table><thead><tr>' . implode('', array_map(fn($t, $i) => '<th' . (in_array($i, $num, true) ? ' class="n"' : '') . '>' . $h($t) . '</th>', $th, array_keys($th))) . '</tr></thead>';
        foreach ($rows as $r) $o .= '<tr>' . implode('', array_map(fn($v, $i) => '<td' . (in_array($i, $num, true) ? ' class="n"' : '') . '>' . $v . '</td>', $r, array_keys($r))) . '</tr>';
        return $o . '</table>';
    };
    $sez = fn(string $t, string $c) => $c === '' ? '' : '<section><h2>' . $h($t) . '</h2>' . $c . '</section>';
    $avv = fn($r) => $r['avvisi'] ? '<div class="avv">⚠ ' . $h($r['avvisi']) . '</div>' : '';
    $tot = fn(array $rr) => array_sum(array_map(fn($r) => (float)$r['quantita'], $rr));

    header('Content-Type: text/html; charset=utf-8'); header('X-Content-Type-Options: nosniff');
    echo '<!DOCTYPE html><html lang="it"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . $h($num) . ' · ' . $h($k['codice'] ?? '') . '</title><style>'
        . 'body{font:15px/1.5 Arial,Helvetica,sans-serif;color:#111;margin:24px auto;max-width:960px;padding:0 18px}h1{font-size:24px;margin:0 0 2px}h2{font-size:17px;margin:22px 0 6px;padding-bottom:3px;border-bottom:2px solid #1f4e79;color:#1f4e79}'
        . '.sub{font-size:15px;color:#333}.grid{display:grid;grid-template-columns:170px 1fr;gap:4px 14px;margin-top:12px}.grid b{color:#444;font-weight:normal}.grid span{font-weight:bold}'
        . 'table{border-collapse:collapse;width:100%}td,th{border:1px solid #9aa;padding:5px 8px;text-align:left;vertical-align:top}th{background:#e8eef5}.n{text-align:right;white-space:nowrap}tr{break-inside:avoid;page-break-inside:avoid}tr.tot td{font-weight:bold;background:#f4f6f8}'
        . '.avv{color:#8a4b00;font-size:13px}.note{white-space:pre-wrap;border:1px solid #ccd;padding:8px 10px;background:#fafbfc}.ft{display:grid;grid-template-columns:1fr 1fr;gap:14px}'
        . 'figure{margin:0;break-inside:avoid;page-break-inside:avoid;border:1px solid #ccd;padding:6px}figure img{width:100%;max-height:420px;object-fit:contain;display:block;background:#f2f2f2}figcaption{font-size:13px;margin-top:4px;color:#333}'
        . '.bar{display:flex;gap:10px;align-items:center;margin-bottom:14px}.bar a,.bar button{font:14px Arial;padding:6px 12px;border:1px solid #1f4e79;border-radius:6px;background:#fff;color:#1f4e79;text-decoration:none;cursor:pointer}'
        . '.meteo img{max-width:100%;border:1px solid #ccd}section{break-inside:auto}h2{break-after:avoid;page-break-after:avoid}'
        . '@media print{body{margin:0;max-width:none;font-size:13.5px}.bar{display:none}@page{size:A4;margin:14mm 12mm}figure img{max-height:95mm}}'
        . '</style></head><body><div class="bar"><button onclick="print()">🖨 Stampa</button>'
        . '<a href="api.php?a=str_prest_stampa&id=' . $id . ($costi ? '' : '&costi=1') . '">' . ($costi ? 'Senza costi' : 'Con i costi') . '</a></div>'
        . '<h1>Documento prestazione ' . $h($num) . '</h1><div class="sub">' . $h(nome_azienda((int)$p['azienda_id'])) . ' · ' . $h($data) . '</div>'
        . '<div class="grid"><b>Cantiere</b><span>' . $h(trim(($k['codice'] ?? '') . ' · ' . ($k['descrizione'] ?? ''), ' ·')) . '</span>'
        . (!empty($k['cliente']) ? '<b>Committente</b><span>' . $h($k['cliente']) . '</span>' : '')
        . ($p['descrizione'] ? '<b>Lavoro eseguito</b><span>' . $h($p['descrizione']) . '</span>' : '')
        . ($capo ? '<b>Caposquadra</b><span>' . $h($capo) . '</span>' : '') . ($furg ? '<b>Furgone</b><span>' . $h($furg) . '</span>' : '')
        . ($pos ? '<b>Posizione</b><span>' . $h($pos) . '</span>' : '') . (!empty($p['siv']) ? '<b>SIV</b><span>' . $h($p['siv']) . '</span>' : '')
        . '</div>';
    // meteo
    $m = '';
    if ($p['meteo_il']) $m = '<p>' . $h(trim(($p['meteo_descr'] ?? '') . ($p['meteo_tmin'] !== null ? ' · min ' . $n($p['meteo_tmin'], 1) . ' °C' : '') . ($p['meteo_tmax'] !== null ? ' · max ' . $n($p['meteo_tmax'], 1) . ' °C' : '')
        . ($p['meteo_pioggia'] !== null ? ' · pioggia ' . $n($p['meteo_pioggia'], 1) . ' mm' : '') . ($p['meteo_vento'] !== null ? ' · vento ' . $n($p['meteo_vento'], 0) . ' km/h' : ''), ' ·')) . '</p>';
    if ($meteoSvg) $m .= '<div class="meteo"><img src="' . $src($meteoSvg) . '" alt="Meteo del giorno"></div>';
    echo $sez('Meteo', $m);
    // persone e mezzi
    $P = $per('personale');
    echo $sez('Personale', $P ? $tab(['Dipendente', 'Ore', 'Note'], array_merge(array_map(fn($r) => [$h($r['dn']) . $avv($r), $n($r['quantita']), $h($r['note'])], $P), [['<b>Totale</b>', '<b>' . $n($tot($P)) . '</b>', '']]), [1]) : '');
    $M = $per('mezzo');
    echo $sez('Mezzi', $M ? $tab(['Mezzo', 'Operatore', 'Ore', 'Km', 'Note'], array_map(fn($r) => [$h($r['mn']) . $avv($r), $h($r['opn'] ?? ''), $n($r['quantita']), $r['km'] !== null ? $n($r['km'], 0) . ($r['km_gps'] ? ' (GPS)' : '') : '', $h($r['note'])], $M), [2, 3]) : '');
    $A = $per('attrezzatura');
    echo $sez('Attrezzature', $A ? $tab(['Attrezzatura', 'Operatore', 'Ore', 'Note'], array_map(fn($r) => [$h($r['tn']) . $avv($r), $h($r['opn'] ?? ''), $n($r['quantita']), $h($r['note'])], $A), [2]) : '');
    foreach (['materiale' => 'Materiali', 'noleggio' => 'Noleggi'] as $t => $tit) {
        $X = $per($t); if (!$X) continue;
        $th = ['Articolo', 'Provenienza', 'Q.tà', 'U.M.', 'Documento']; if ($costi) array_push($th, 'Prezzo', 'Importo');
        $rows = array_map(function ($r) use ($h, $n, $eur, $costi) { $o = [$h($r['an'] ?: $r['descrizione']) . ($r['fn'] ? '<div class="avv" style="color:#444">' . $h($r['fn']) . '</div>' : ''),
            $h($r['origine']), $n($r['quantita'], 3), $h($r['um']), $h($r['documento'])];
            if ($costi) array_push($o, $r['costo_unitario'] === null ? '' : $eur($r['costo_unitario']), $r['costo_unitario'] === null ? '' : $eur((float)$r['costo_unitario'] * (float)$r['quantita'])); return $o; }, $X);
        echo $sez($tit, $tab($th, $rows, $costi ? [2, 5, 6] : [2]));
    }
    // lavorazioni eseguite
    $L = array_values(array_filter($LAV, fn($r) => $r['quantita'] !== null || $r['motivo'] || $r['nota']));
    echo $sez('Lavorazioni eseguite', $L ? $tab(['Voce', 'U.M.', 'Eseguita', 'Prevista', 'Note'], array_map(fn($r) => ['<b>' . $h($r['codice']) . '</b> ' . $h($r['descrizione']), $h($r['um']), $r['quantita'] === null ? '—' : $n($r['quantita'], 3),
        $r['obiettivo'] === null ? '' : $n($r['obiettivo'], 3), $h(trim(($r['motivo'] ? (OB_MOTIVI[$r['motivo']] ?? $r['motivo']) : '') . ($r['nota'] ? ' · ' . $r['nota'] : ''), ' ·'))], $L), [2, 3]) : '');
    echo $sez('Note', $p['note'] ? '<div class="note">' . $h($p['note']) . '</div>' : '');
    echo $sez('Schede di sicurezza del giorno', $SCH ? $tab(['Scheda', 'Compilata da', 'Ora', 'Esito'], array_map(fn($s) => [$h(sic_moduli()[$s['modulo']]['titolo'] ?? $s['modulo']), $h($s['dn']), substr((string)$s['ora'], 0, 5), $s['esito'] === 'con_no' ? '<span class="avv">⚠ con risposte «no»</span>' : 'regolare'], $SCH)) : '');
    echo $sez('Documenti di magazzino', $MAG ? $tab(['Documento', 'Tipo', 'Stato'], array_map(fn($d) => [$h($d['numero']), $h($d['tipo']), $h($d['statoNome'])], $MAG)) : '');
    echo $sez('Altri documenti allegati', ($docs || $noView) ? '<ul>' . implode('', array_map(fn($a) => '<li>' . $h($a['nome']) . (in_array($a, $noView, true) ? ' <span class="avv">(formato foto non visualizzabile nella stampa)</span>' : '') . '</li>', array_merge($docs, $noView))) . '</ul>' : '');
    // foto in sequenza
    $nf = 0;
    foreach (['pre' => 'Foto prima dei lavori', 'post' => 'Foto dopo i lavori', 'altre' => 'Altre foto'] as $c => $tit) {
        if (!$foto[$c]) continue;
        usort($foto[$c], fn($a, $b) => strcmp($a['caricato'] . sprintf('%012d', $a['id']), $b['caricato'] . sprintf('%012d', $b['id'])));
        echo $sez($tit . ' (' . count($foto[$c]) . ')', '<div class="ft">' . implode('', array_map(function ($a) use ($h, $src, &$nf) { $nf++;
            return '<figure><img src="' . $src($a) . '" alt="" loading="eager"><figcaption><b>' . $nf . '.</b> ' . $h(preg_replace('/\.(jpe?g|png|webp|gif)$/i', '', $a['nome'])) . ($a['caricato_da'] ? ' · ' . $h(preg_replace('/^app:/', '', $a['caricato_da'])) : '') . '</figcaption></figure>'; }, $foto[$c])) . '</div>');
    }
    if (!$nf) echo $sez('Foto', '<p>Nessuna foto per questa prestazione.</p>');
    echo '<p class="sub" style="margin-top:24px;font-size:12px">Stampato il ' . date('d/m/Y H:i') . ' da ' . $h($u['nome'] ?? $u['username']) . '</p></body></html>';
    exit;
}
