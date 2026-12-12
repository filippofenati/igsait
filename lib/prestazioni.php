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
    $f = db()->query('SELECT file, mime, nome FROM allegati WHERE id = ' . $fid)->fetch(); $path = allegato_file($f['file']);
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

/* ================= spostamento dei costi tra prestazioni (v294) =================
 * Righe di costo (ore di persone, mezzi, attrezzature; materiali e noleggi) spostate in tutto o in parte su un'altra prestazione, anche di un altro giorno
 * o cantiere. Storico in str_prest_spostamenti con la fotografia delle righe delle due prestazioni prima dello spostamento: l'annullamento la ripristina
 * (stessi id di riga), solo se nessuna delle due prestazioni è cambiata dopo (versione). Dopo spostamento e annullamento si rifanno i documenti di
 * magazzino (scarichi dal mezzo al cantiere → analitica) e i ribalti già eseguiti nei mesi interessati (driver ore e km).
 * Bloccato se il mese di analitica è chiuso, se la contabilità del giorno è validata (SAL, fattura) o se resterebbe contabilizzato più di quanto c'è. */
function pr_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_prest_spostamenti (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, da_id INT NULL, a_id INT NULL,
        creato DATETIME NOT NULL, creato_da VARCHAR(60) NOT NULL DEFAULT '', nota VARCHAR(255) NOT NULL DEFAULT '', righe TEXT NOT NULL, prima MEDIUMTEXT NOT NULL,
        da_versione INT NOT NULL, a_versione INT NOT NULL, annullato_il DATETIME NULL, annullato_da VARCHAR(60) NOT NULL DEFAULT '',
        KEY k_psp_da (da_id), KEY k_psp_a (a_id), KEY k_psp_az (azienda_id, creato),
        CONSTRAINT fk_psp_az FOREIGN KEY (azienda_id) REFERENCES aziende(id),
        CONSTRAINT fk_psp_da FOREIGN KEY (da_id) REFERENCES str_prestazioni(id) ON DELETE SET NULL,
        CONSTRAINT fk_psp_a FOREIGN KEY (a_id) REFERENCES str_prestazioni(id) ON DELETE SET NULL) $T");
}
const PR_TIPI_REF = ['personale' => 'dipendente_id', 'mezzo' => 'mezzo_id', 'attrezzatura' => 'attrezzatura_id'];

/** Si può toccare la prestazione? Mese di analitica aperto e contabilità del giorno non validata. */
function pr_sposta_ammessa(array $p): void
{
    ap_prest_bloccata((int)$p['id']);   // v334
    $n = str_prest_numero($p); $ym = (int)substr($p['data'], 0, 4) * 12 + (int)substr($p['data'], 5, 2) - 1;
    if ($p['divisione_id'] && $ym <= an_chiuso_fino((int)$p['divisione_id'])) errore("$n: il mese " . substr($p['data'], 5, 2) . '/' . substr($p['data'], 0, 4) . ' è chiuso in analitica.');
    $st = db()->prepare('SELECT sal_numero FROM str_cont_giorni WHERE cantiere_id = ? AND data = ?'); $st->execute([$p['cantiere_id'], $p['data']]);
    if (($s = $st->fetchColumn()) !== false) errore("$n: la contabilità del " . date('d/m/Y', strtotime($p['data'])) . " su questo cantiere è validata (SAL $s): i costi non si spostano più.");
}
/** Contabilizzato non superiore a quanto resta, per cantiere e giorno (chiavi delle righe di costo come in str_costi_cantiere). */
function pr_cont_coerente(int $kid, string $data): void
{
    $C = db()->prepare('SELECT chiave, SUM(quantita) q FROM str_cont_costi WHERE cantiere_id = ? AND costo_data = ? GROUP BY chiave'); $C->execute([$kid, $data]); $C = $C->fetchAll(PDO::FETCH_KEY_PAIR);
    if (!$C) return;
    $Q = []; $st = db()->prepare("SELECT r.id, r.tipo, r.dipendente_id, r.mezzo_id, r.attrezzatura_id, r.quantita FROM v_str_prest_righe r JOIN v_str_prestazioni p ON p.id = r.prestazione_id WHERE p.cantiere_id = ? AND p.data = ?");
    $st->execute([$kid, $data]);
    foreach ($st as $r) { $k = isset(PR_TIPI_REF[$r['tipo']]) ? $r['tipo'] . '|' . (int)$r[PR_TIPI_REF[$r['tipo']]] . '|' . $data : 'riga|' . $r['id']; $Q[$k] = ($Q[$k] ?? 0) + (float)$r['quantita']; }
    $sc = db()->prepare('SELECT dipendente_id, SUM(ore) FROM str_ore_scelte WHERE cantiere_id = ? AND data = ? GROUP BY dipendente_id'); $sc->execute([$kid, $data]);
    foreach ($sc->fetchAll(PDO::FETCH_KEY_PAIR) as $d => $o) $Q["personale|$d|$data"] = (float)$o;
    foreach ($C as $k => $q) if ((float)$q > ($Q[$k] ?? 0) + 0.0005)
        errore('Resterebbe contabilizzato più di quanto c\'è (' . rtrim(rtrim(number_format((float)$q, 3, ',', '.'), '0'), ',') . ' su ' . rtrim(rtrim(number_format($Q[$k] ?? 0, 3, ',', '.'), '0'), ',')
            . ' il ' . date('d/m/Y', strtotime($data)) . '): togli prima la riga dalla contabilità.');
}
/** Righe delle prestazioni con le ore del registro (fotografia per l'annullamento). */
function pr_fotografia(array $pids): array
{
    $in = implode(',', array_map('intval', $pids));
    return ['righe' => db()->query("SELECT * FROM str_prest_righe WHERE prestazione_id IN ($in) ORDER BY id")->fetchAll(),
        'ore' => db()->query("SELECT o.* FROM ore_registro o JOIN str_prest_righe r ON r.id = o.prest_riga_id WHERE r.prestazione_id IN ($in) ORDER BY o.id")->fetchAll()];
}
/** Testo della riga per lo storico e il dialogo. */
function pr_riga_nome(array $r): string
{
    $q = fn($sql) => (string)db()->query($sql)->fetchColumn();
    return match ($r['tipo']) {
        'personale' => $q("SELECT CONCAT(cognome, ' ', nome) FROM dipendenti WHERE id = " . (int)$r['dipendente_id']),
        'mezzo' => $q("SELECT CONCAT_WS(' · ', codice, descrizione, NULLIF(targa, '')) FROM mezzi WHERE id = " . (int)$r['mezzo_id']),
        'attrezzatura' => $q("SELECT CONCAT_WS(' · ', codice, descrizione) FROM attrezzature WHERE id = " . (int)$r['attrezzatura_id']),
        default => $r['articolo_id'] ? $q("SELECT CONCAT(codice, ' · ', descrizione) FROM articoli WHERE id = " . (int)$r['articolo_id']) : (string)$r['descrizione'],
    };
}
/** Imposta la quantità della riga: per il personale le ore stanno nel registro unico. */
function pr_quantita(array $r, float $q, array $p, string $chi): void
{
    if ($r['tipo'] === 'personale') {
        $o = db()->query('SELECT id FROM ore_registro WHERE prest_riga_id = ' . (int)$r['id'])->fetchColumn();
        if ($o) db()->prepare('UPDATE ore_registro SET ore = ?, cantiere_id = ?, data = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute([$q, $p['cantiere_id'], $p['data'], $chi, $o]);
        else db()->prepare("INSERT INTO ore_registro (azienda_id, divisione_id, dipendente_id, cantiere_id, data, ore, origine, prest_riga_id, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, 'prestazione', ?, UTC_TIMESTAMP(), ?)")
            ->execute([$p['azienda_id'], $p['divisione_id'], $r['dipendente_id'], $p['cantiere_id'], $p['data'], $q, $r['id'], $chi]);
        db()->exec('UPDATE str_prest_righe SET quantita = NULL WHERE id = ' . (int)$r['id']);
    } else db()->prepare('UPDATE str_prest_righe SET quantita = ? WHERE id = ?')->execute([$q, $r['id']]);
}
/** Mezzi e attrezzature che prendono le ore di un dipendente: ricalcolate; scollegate se il dipendente non c'è più. */
function pr_ore_da_dip(array $p): array
{
    $pid = (int)$p['id']; $avv = [];
    foreach (db()->query("SELECT * FROM str_prest_righe WHERE prestazione_id = $pid AND ore_da_dip = 1")->fetchAll() as $r) {
        $o = db()->query("SELECT SUM(quantita) FROM v_str_prest_righe WHERE prestazione_id = $pid AND tipo = 'personale' AND dipendente_id = " . (int)$r['operatore_id'])->fetchColumn();
        if ($o === null || $o === false) db()->exec('UPDATE str_prest_righe SET ore_da_dip = 0 WHERE id = ' . (int)$r['id']);
        elseif (abs(min(24, (float)$o) - (float)$r['quantita']) > 0.0005) { db()->prepare('UPDATE str_prest_righe SET quantita = ? WHERE id = ?')->execute([min(24, (float)$o), $r['id']]);
            $avv[] = str_prest_numero($p) . ': ' . pr_riga_nome($r) . ' segue le ore del dipendente collegato, ora ' . rtrim(rtrim(number_format(min(24, (float)$o), 2, ',', ''), '0'), ',') . ' h.'; }
    }
    return $avv;
}
/** Dopo lo spostamento o l'annullamento: documenti di magazzino, ribalti già eseguiti dei mesi, controllo della contabilità. */
function pr_dopo(array $P, string $chi): array
{
    $avv = []; md_inizializza(AZ(), $chi);
    foreach ($P as $p) { $avv = array_merge($avv, pr_ore_da_dip($p)); db()->exec('UPDATE str_prestazioni SET versione = versione + 1 WHERE id = ' . (int)$p['id']);
        $avv = array_merge($avv, md_prestazione_documenti(AZ(), (int)$p['id'], $chi)); }
    foreach ($P as $p) pr_cont_coerente((int)$p['cantiere_id'], $p['data']);
    $M = []; foreach ($P as $p) if ($p['divisione_id']) $M[(int)$p['divisione_id'] . '|' . substr($p['data'], 0, 7)] = [(int)$p['divisione_id'], (int)substr($p['data'], 0, 4), (int)substr($p['data'], 5, 2)];
    foreach ($M as [$div, $an, $me]) foreach (db()->query("SELECT t.* FROM an_cdc_tipi t WHERE t.divisione_id = $div AND t.gestione = 'ribalto' AND EXISTS (SELECT 1 FROM an_teste x WHERE x.divisione_id = $div AND x.tipo = 'ribalto' AND x.anno = $an AND x.mese = $me AND x.cdc_tipo_id = t.id) ORDER BY t.ordine")->fetchAll() as $t) {
        an_ribalto_esegui(AZ(), $div, $t, $an, $me, $chi); $avv[] = sprintf('Ribalto «%s» di %02d/%d rifatto con le nuove ore.', $t['nome'], $me, $an); }
    return $avv;
}

/** Dati per il dialogo: righe spostabili della prestazione e storico degli spostamenti. */
function pr_sposta_dati(array $u, int $id): array
{
    $p = str_prestazione_visibile($u, $id);
    $R = db()->query("SELECT * FROM v_str_prest_righe WHERE prestazione_id = $id ORDER BY FIELD(tipo, 'personale', 'mezzo', 'attrezzatura', 'materiale', 'noleggio'), ordine, id")->fetchAll();
    $H = db()->query("SELECT s.*, (SELECT versione FROM str_prestazioni WHERE id = s.da_id) vda, (SELECT versione FROM str_prestazioni WHERE id = s.a_id) va FROM str_prest_spostamenti s WHERE s.azienda_id = " . AZ() . " AND (s.da_id = $id OR s.a_id = $id) ORDER BY s.id DESC LIMIT 50")->fetchAll();
    $num = function ($pid) { if (!$pid) return '(eliminata)'; $x = db()->query("SELECT p.anno, p.numero, p.data, k.codice FROM v_str_prestazioni p JOIN v_cantieri_strade k ON k.id = p.cantiere_id WHERE p.id = " . (int)$pid)->fetch();
        return $x ? str_prest_numero($x) . ' · ' . date('d/m/Y', strtotime($x['data'])) . ' · ' . $x['codice'] : '(eliminata)'; };
    return ['id' => $id, 'numero' => str_prest_numero($p), 'versione' => (int)$p['versione'], 'data' => $p['data'], 'cantiereId' => (int)$p['cantiere_id'],
        'righe' => array_map(fn($r) => ['id' => (int)$r['id'], 'tipo' => $r['tipo'], 'nome' => pr_riga_nome($r), 'quantita' => (float)$r['quantita'], 'um' => $r['um'] ?: ($r['tipo'] === 'personale' ? 'H' : ''),
            'origine' => $r['origine'], 'km' => isset($r['km']) && $r['km'] !== null ? (float)$r['km'] : null], $R),
        'storico' => array_map(fn($s) => ['id' => (int)$s['id'], 'il' => $s['creato'], 'da' => $s['creato_da'], 'verso' => (int)$s['da_id'] === $id ? 'uscita' : 'entrata', 'altra' => $num((int)$s['da_id'] === $id ? $s['a_id'] : $s['da_id']),
            'nota' => $s['nota'], 'righe' => json_decode($s['righe'], true) ?: [], 'annullato' => $s['annullato_il'] ? ['il' => $s['annullato_il'], 'da' => $s['annullato_da']] : null,
            'annullabile' => !$s['annullato_il'] && $s['da_id'] && $s['a_id'] && (int)$s['vda'] === (int)$s['da_versione'] && (int)$s['va'] === (int)$s['a_versione'] ? 1 : 0], $H)];
}
/** Prestazioni di destinazione: stesso cantiere per primo, poi per testo (cantiere, numero) e giorno. */
function pr_sposta_dest(array $u, int $id, string $q, ?string $data): array
{
    $p = str_prestazione_visibile($u, $id); [$w, $par] = solo_area($u, 'k');
    $W = ['p.azienda_id = ?', 'p.id <> ?', $w, "p.genere = 'strada'"]; $P = array_merge([AZ(), $id], $par);
    if ($data) { $W[] = 'p.data = ?'; $P[] = $data; }
    if ($q !== '') { $W[] = "(k.codice LIKE ? OR k.descrizione LIKE ? OR CONCAT('P', p.anno, '/', LPAD(p.numero, 4, '0')) LIKE ?)"; array_push($P, "%$q%", "%$q%", "%$q%"); }
    elseif (!$data) { $W[] = 'p.cantiere_id = ?'; $P[] = $p['cantiere_id']; }
    $st = db()->prepare('SELECT p.id, p.anno, p.numero, p.data, p.descrizione, p.versione, k.codice, k.descrizione kd FROM v_str_prestazioni p JOIN v_cantieri_strade k ON k.id = p.cantiere_id WHERE ' . implode(' AND ', $W)
        . ' ORDER BY p.cantiere_id = ' . (int)$p['cantiere_id'] . ' DESC, ABS(DATEDIFF(p.data, ' . db()->quote($p['data']) . ')), p.id DESC LIMIT 40'); $st->execute($P);
    return array_map(fn($x) => ['id' => (int)$x['id'], 'numero' => str_prest_numero($x), 'data' => $x['data'], 'cantiere' => $x['codice'] . ' · ' . mb_substr((string)$x['kd'], 0, 70), 'descrizione' => $x['descrizione'], 'versione' => (int)$x['versione']], $st->fetchAll());
}
/** Sposta le righe indicate (id => quantità) dalla prestazione $in['da'] alla $in['a']. */
function pr_sposta(array $u, array $in): array
{
    $da = (int)($in['da'] ?? 0); $a = (int)($in['a'] ?? 0); if (!$da || !$a || $da === $a) errore('Scegli la prestazione di destinazione.');
    $pa = str_prestazione_visibile($u, $da); $pb = str_prestazione_visibile($u, $a);
    if ((int)$pa['versione'] !== (int)($in['versioneDa'] ?? -1) || (int)$pb['versione'] !== (int)($in['versioneA'] ?? -1)) errore('Una delle due prestazioni è stata modificata nel frattempo: ricarica e riprova.', 409);
    pr_sposta_ammessa($pa); pr_sposta_ammessa($pb);
    $SEL = []; foreach ((array)($in['righe'] ?? []) as $x) { $q = numero_o_null($x['quantita'] ?? null, 'Quantità', 999999); if ($q !== null && $q > 0) $SEL[(int)($x['id'] ?? 0)] = $q; }
    if (!$SEL) errore('Scegli almeno una riga e la quantità da spostare.');
    $nota = testo($in['nota'] ?? '', 255, false, 'Motivo'); $chi = $u['username'];
    $pdo = db(); $pdo->beginTransaction();
    try {
        $pdo->query("SELECT id FROM str_prestazioni WHERE id IN ($da, $a) FOR UPDATE")->fetchAll();
        $foto = pr_fotografia([$da, $a]); $SUM = [];
        foreach ($SEL as $rid => $q) {
            $r = $pdo->query("SELECT * FROM v_str_prest_righe WHERE id = $rid AND prestazione_id = $da")->fetch(); if (!$r) errore('Una riga non è più nella prestazione: ricarica.', 409);
            $tot = (float)$r['quantita']; $q = round($q, 3); if ($q > $tot + 0.0005) errore('Non puoi spostare più di quanto c\'è (' . pr_riga_nome($r) . ').'); $tutto = abs($q - $tot) < 0.0005; if ($tutto) $q = $tot;
            if ($r['tipo'] === 'personale') {
                $sc = $pdo->prepare('SELECT 1 FROM str_ore_scelte WHERE dipendente_id = ? AND ((data = ? AND cantiere_id = ?) OR (data = ? AND cantiere_id = ?)) LIMIT 1');
                $sc->execute([$r['dipendente_id'], $pa['data'], $pa['cantiere_id'], $pb['data'], $pb['cantiere_id']]);
                if ($sc->fetchColumn()) errore(pr_riga_nome($r) . ': le ore di quel giorno sono state scelte dalla control room, che prevale sui documenti prestazione. Correggi lì.'); }
            if (in_array($r['tipo'], ['materiale', 'noleggio'], true) && in_array($r['origine'], ['ordine', 'ddt'], true) && (int)$pa['cantiere_id'] !== (int)$pb['cantiere_id'])
                errore(pr_riga_nome($r) . ': il costo viene da un documento d\'acquisto (' . $r['origine'] . ') intestato al cantiere; spostalo solo su una prestazione dello stesso cantiere o cambia il centro di costo nel documento.');
            // riga di destinazione: la stessa persona, lo stesso mezzo o attrezzatura, lo stesso articolo alle stesse condizioni; altrimenti una riga nuova
            if (isset(PR_TIPI_REF[$r['tipo']])) { $c = PR_TIPI_REF[$r['tipo']]; $t = $pdo->query("SELECT * FROM v_str_prest_righe WHERE prestazione_id = $a AND tipo = '{$r['tipo']}' AND $c = " . (int)$r[$c] . ' ORDER BY id LIMIT 1')->fetch(); }
            else { $t = $pdo->prepare('SELECT * FROM v_str_prest_righe WHERE prestazione_id = ? AND tipo = ? AND articolo_id <=> ? AND origine = ? AND mezzo_id <=> ? AND fornitore_id <=> ? AND costo_unitario <=> ? AND um = ? AND descrizione = ? ORDER BY id LIMIT 1');
                $t->execute([$a, $r['tipo'], $r['articolo_id'], $r['origine'], $r['mezzo_id'], $r['fornitore_id'], $r['costo_unitario'], $r['um'], $r['descrizione']]); $t = $t->fetch(); }
            $kmQ = isset($r['km']) && $r['km'] !== null && $tot > 0 ? round((float)$r['km'] * $q / $tot, 1) : null;
            if ($t) { $nq = (float)$t['quantita'] + $q; if (isset(PR_TIPI_REF[$r['tipo']]) && $nq > 24.0005) errore(pr_riga_nome($r) . ': nella prestazione di destinazione supererebbe 24 ore.');
                pr_quantita($t, $nq, $pb, $chi);
                if ($kmQ !== null) $pdo->prepare('UPDATE str_prest_righe SET km = COALESCE(km, 0) + ?, km_gps = km_gps AND ? WHERE id = ?')->execute([$kmQ, (int)$r['km_gps'], $t['id']]);
                if ($t['ore_da_dip'] ?? 0) $pdo->exec('UPDATE str_prest_righe SET ore_da_dip = 0 WHERE id = ' . (int)$t['id']); }
            else { $x = $pdo->query("SELECT * FROM str_prest_righe WHERE id = $rid")->fetch(); unset($x['id']); $x['prestazione_id'] = $a; $x['ore_da_dip'] = 0; $x['quantita'] = $r['tipo'] === 'personale' ? null : $q;
                $x['ordine'] = (int)$pdo->query("SELECT COALESCE(MAX(ordine), 0) + 1 FROM str_prest_righe WHERE prestazione_id = $a")->fetchColumn(); if (array_key_exists('km', $x)) $x['km'] = $kmQ;
                if ($r['tipo'] === 'personale') $x['avvisi'] = mb_substr(implode('; ', str_verifica_persona((int)$r['dipendente_id'], $pb['data'])), 0, 500);
                elseif (isset(PR_TIPI_REF[$r['tipo']]) && $x['operatore_id']) $x['avvisi'] = mb_substr(implode('; ', str_verifica_abilitazioni((int)$x['operatore_id'], $r['tipo'], (int)$r[PR_TIPI_REF[$r['tipo']]], $pb['data'])), 0, 500);
                $pdo->prepare('INSERT INTO str_prest_righe (' . implode(', ', array_keys($x)) . ') VALUES (' . implode(', ', array_fill(0, count($x), '?')) . ')')->execute(array_values($x));
                $nid = (int)$pdo->lastInsertId(); if ($r['tipo'] === 'personale') pr_quantita(['id' => $nid, 'tipo' => 'personale', 'dipendente_id' => $r['dipendente_id']], $q, $pb, $chi); }
            if ($tutto) $pdo->exec("DELETE FROM str_prest_righe WHERE id = $rid");
            else { pr_quantita($r, round($tot - $q, 3), $pa, $chi); if ($kmQ !== null) $pdo->prepare('UPDATE str_prest_righe SET km = GREATEST(0, km - ?) WHERE id = ?')->execute([$kmQ, $rid]); }
            $SUM[] = ['tipo' => $r['tipo'], 'nome' => pr_riga_nome($r), 'quantita' => $q, 'um' => $r['um'] ?: 'H', 'tutto' => $tutto ? 1 : 0];
        }
        $avv = pr_dopo([$pa, $pb], $chi);
        $v = $pdo->query("SELECT id, versione FROM str_prestazioni WHERE id IN ($da, $a)")->fetchAll(PDO::FETCH_KEY_PAIR);
        $pdo->prepare('INSERT INTO str_prest_spostamenti (azienda_id, da_id, a_id, creato, creato_da, nota, righe, prima, da_versione, a_versione) VALUES (?, ?, ?, UTC_TIMESTAMP(), ?, ?, ?, ?, ?, ?)')
            ->execute([AZ(), $da, $a, $chi, $nota, json_encode($SUM, JSON_UNESCAPED_UNICODE), json_encode($foto, JSON_UNESCAPED_UNICODE), $v[$da], $v[$a]]);
        $sid = (int)$pdo->lastInsertId();
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    registra('pr_sposta', "spostamento $sid: " . str_prest_numero($pa) . ' → ' . str_prest_numero($pb) . ' (' . count($SUM) . ' righe)');
    return ['ok' => true, 'id' => $sid, 'avvisi' => $avv];
}
/** Annulla lo spostamento: le righe delle due prestazioni tornano come prima (stessi id), se nessuna delle due è cambiata dopo. */
function pr_sposta_annulla(array $u, int $sid): array
{
    $pdo = db(); $pdo->beginTransaction();
    try {
        $s = $pdo->query("SELECT * FROM str_prest_spostamenti WHERE id = $sid AND azienda_id = " . AZ() . ' FOR UPDATE')->fetch(); if (!$s) errore('Spostamento non trovato.', 404);
        if ($s['annullato_il']) errore('Lo spostamento è già stato annullato.');
        if (!$s['da_id'] || !$s['a_id']) errore('Una delle due prestazioni è stata eliminata: lo spostamento non si può annullare.');
        $pa = str_prestazione_visibile($u, (int)$s['da_id']); $pb = str_prestazione_visibile($u, (int)$s['a_id']);
        if ((int)$pa['versione'] !== (int)$s['da_versione'] || (int)$pb['versione'] !== (int)$s['a_versione'])
            errore('Dopo lo spostamento una delle due prestazioni è stata modificata (o sono state fatte altre operazioni): l\'annullamento automatico non è più sicuro. Correggi a mano o fai uno spostamento inverso.');
        pr_sposta_ammessa($pa); pr_sposta_ammessa($pb);
        $F = json_decode($s['prima'], true); if (!is_array($F) || !isset($F['righe'], $F['ore'])) errore('Fotografia dello spostamento non leggibile.', 500);
        $pdo->exec("DELETE FROM str_prest_righe WHERE prestazione_id IN ({$s['da_id']}, {$s['a_id']})");   // le ore del registro collegate vanno via con le righe
        foreach ($F['righe'] as $x) $pdo->prepare('INSERT INTO str_prest_righe (' . implode(', ', array_keys($x)) . ') VALUES (' . implode(', ', array_fill(0, count($x), '?')) . ')')->execute(array_values($x));
        foreach ($F['ore'] as $x) { $pdo->prepare('INSERT INTO ore_registro (' . implode(', ', array_keys($x)) . ') VALUES (' . implode(', ', array_fill(0, count($x), '?')) . ')')->execute(array_values($x)); }
        $avv = pr_dopo([$pa, $pb], $u['username']);
        $pdo->prepare('UPDATE str_prest_spostamenti SET annullato_il = UTC_TIMESTAMP(), annullato_da = ? WHERE id = ?')->execute([$u['username'], $sid]);
        // le due prestazioni sono tornate com'erano prima di questo spostamento: gli spostamenti precedenti che le avevano lasciate così tornano annullabili
        $V = $pdo->query("SELECT id, versione FROM str_prestazioni WHERE id IN ({$s['da_id']}, {$s['a_id']})")->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach ([(int)$s['da_id'] => (int)$s['da_versione'] - 1, (int)$s['a_id'] => (int)$s['a_versione'] - 1] as $pid => $pre) foreach (['da', 'a'] as $c)
            $pdo->prepare("UPDATE str_prest_spostamenti SET {$c}_versione = ? WHERE azienda_id = ? AND id < ? AND annullato_il IS NULL AND {$c}_id = ? AND {$c}_versione = ?")->execute([$V[$pid], AZ(), $sid, $pid, $pre]);
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    registra('pr_sposta_annulla', "spostamento $sid annullato");
    return ['ok' => true, 'avvisi' => $avv];
}

/**
 * v352 (schema 212): la prestazione diventa comune a stradale e officina. In str_prestazioni restano i dati di ogni prestazione
 * (testata, descrizione, versione) e il genere («strada» o «officina»); i dati propri dello stradale (autostrada e progressive, punti, meteo, SIV, furgone)
 * passano in str_prest_strade, una riga per prestazione stradale. Le righe (persone, mezzi, materiali) restano agganciate alla prestazione: servono a entrambe.
 * Le colonne si spostano con la loro definizione (presa dalla struttura), i dati si copiano e i conteggi si verificano prima di togliere le colonne.
 */
function pr_352(PDO $pdo, string $T): void
{
    if (!tabella_esiste('str_prest_strade')) {
        $tieni = ['id', 'testa_id', 'descrizione', 'versione', 'genere'];
        $crea = $pdo->query('SHOW CREATE TABLE str_prestazioni')->fetchColumn(1);
        $sposta = []; $def = [];
        foreach (explode("\n", $crea) as $l) if (preg_match('/^\s+`(\w+)`\s+(.+?),?$/', $l, $m) && !in_array($m[1], $tieni, true)) { $sposta[] = $m[1]; $def[] = "`{$m[1]}` {$m[2]}"; }
        if ($sposta) {
            $fk = []; foreach ($pdo->query("SELECT k.CONSTRAINT_NAME n, k.COLUMN_NAME c, k.REFERENCED_TABLE_NAME t, k.REFERENCED_COLUMN_NAME rc, r.DELETE_RULE d FROM information_schema.KEY_COLUMN_USAGE k
                JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA = k.TABLE_SCHEMA AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME AND r.TABLE_NAME = k.TABLE_NAME
                WHERE k.TABLE_SCHEMA = DATABASE() AND k.TABLE_NAME = 'str_prestazioni' AND k.REFERENCED_TABLE_NAME IS NOT NULL") as $r) if (in_array($r['c'], $sposta, true)) $fk[] = $r;
            $ck = []; foreach ($pdo->query("SELECT CONSTRAINT_NAME n, CHECK_CLAUSE c FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'str_prestazioni'") as $r)
                foreach ($sposta as $c) if (preg_match('/`?\b' . $c . '\b`?/', $r['c'])) { $ck[$r['n']] = $r['c']; break; }
            $pdo->exec('CREATE TABLE str_prest_strade (prestazione_id INT NOT NULL PRIMARY KEY, ' . implode(', ', $def)
                . implode('', array_map(fn($r) => ", CONSTRAINT fk_pst_{$r['c']} FOREIGN KEY ({$r['c']}) REFERENCES {$r['t']}({$r['rc']}) ON DELETE " . ($r['d'] === 'SET NULL' ? 'SET NULL' : ($r['d'] === 'CASCADE' ? 'CASCADE' : 'RESTRICT')), $fk))
                . implode('', array_map(fn($n, $c) => ", CONSTRAINT {$n}_pst CHECK ($c)", array_keys($ck), $ck))
                . ", CONSTRAINT fk_pst_prest FOREIGN KEY (prestazione_id) REFERENCES str_prestazioni(id) ON DELETE CASCADE) $T");
            $cs = implode(', ', array_map(fn($c) => "`$c`", $sposta));
            $pdo->exec("INSERT INTO str_prest_strade (prestazione_id, $cs) SELECT id, $cs FROM str_prestazioni");
            $a = (int)$pdo->query('SELECT COUNT(*) FROM str_prestazioni')->fetchColumn(); $b = (int)$pdo->query('SELECT COUNT(*) FROM str_prest_strade')->fetchColumn();
            if ($a !== $b) throw new RuntimeException("Prestazioni: copiate $b righe su $a, le colonne non si tolgono.");
            foreach ($sposta as $c) {   // controllo colonna per colonna: stessi valori
                $d = (int)$pdo->query("SELECT COUNT(*) FROM str_prestazioni p JOIN str_prest_strade s ON s.prestazione_id = p.id WHERE NOT (p.`$c` <=> s.`$c`)")->fetchColumn();
                if ($d) throw new RuntimeException("Prestazioni: $d valori diversi nella colonna $c dopo la copia.");
            }
            foreach ($fk as $r) $pdo->exec("ALTER TABLE str_prestazioni DROP FOREIGN KEY `{$r['n']}`");
            foreach (array_keys($ck) as $n) $pdo->exec("ALTER TABLE str_prestazioni DROP CONSTRAINT `$n`");
            foreach ($pdo->query("SELECT DISTINCT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'str_prestazioni' AND COLUMN_NAME IN ('" . implode("','", $sposta) . "') AND INDEX_NAME <> 'PRIMARY'")->fetchAll(PDO::FETCH_COLUMN) as $k)
                $pdo->exec("ALTER TABLE str_prestazioni DROP INDEX `$k`");
            $pdo->exec('ALTER TABLE str_prestazioni DROP COLUMN ' . implode(', DROP COLUMN ', array_map(fn($c) => "`$c`", $sposta)));
        }
    }
    if (!colonna_esiste('str_prestazioni', 'genere'))
        $pdo->exec("ALTER TABLE str_prestazioni ADD COLUMN genere VARCHAR(10) NOT NULL DEFAULT 'strada' AFTER testa_id, ADD CONSTRAINT ck_prest_genere CHECK (genere IN ('strada', 'officina'))");
    riorg_vista_genere($pdo, 'prestazione');
}
/** Scrive i dati propri dello stradale di una prestazione (crea la riga se manca). */
function pr_strada(int $id, array $kv): void { if ($kv) gen_est_scrivi(DOC_GENERI['prestazione']['est'], $id, $kv); }
