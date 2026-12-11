<?php
/**
 * v331 (schema 201): analitica e ore di Project per l'avvio (gennaio–ottobre 2026, Strade).
 * Fase 1: copia dalla cartella di Project dei movimenti di analitica (canteste, canrighe) e delle ore di persone e mezzi
 * (manmov, mezmov, registrazioni dell'app cell_manmov, cell_mezmov), solo i campi che servono e solo le registrazioni dal 2025
 * (una riga registrata nel 2025 può avere competenza 2026; il 2025 servirà anche per i confronti con l'anno prima).
 * L'importazione nel gestionale (tabelle di frontiera, mensilizzazione, prestazioni) arriva dopo aver visto i dati copiati.
 */
if (!defined('PREVISTO')) exit;

const AP_DAL = '2025-01-01';
const AP_PRJ = [
    'canteste' => ['min' => '1.5.1', 'campi' => ['ID', 'ID_PNOTA', 'ID_DOC', 'ID_RATEO', 'CODCAU', 'DATAREG', 'SEGNO', 'IMPORTOTOT', 'MOVTYPE', 'ID_MAN', 'ID_MEZ', 'TIPOANA', 'ID_PNOTAR', 'ID_DOCR'],
        'filtro' => [['DATAREG', 'da', AP_DAL]]],
    // v337: serve l'agente 1.8.1, che legge tutto l'archivio (un byte 0x1A rimasto a metà di canrighe fermava la lettura a luglio 2025); gli agenti vecchi la saltano
    'canrighe' => ['min' => '1.8.1', 'campi' => ['ID', 'ID_TESTA', 'CODCAU', 'CODVDS', 'CODCDC', 'CODCOM', 'CODMAG', 'DATAREG', 'DATACOMP', 'DATACOMF', 'SEGNO', 'IMPORTO', 'QUANTITA',
        'IDPARENT', 'CDCFROM', 'CODART', 'ID_RIGADOC', 'ID_CANPN', 'U_DATACOMF', 'U_QUANTITA'], 'filtro' => [['DATAREG', 'da', AP_DAL]]],
    'canpn' => ['min' => '1.5.1', 'campi' => [], 'filtro' => [['DATAREG', 'da', AP_DAL]]],   // v337: analitica della prima nota (fatture) con la competenza
    'manmov' => ['min' => '1.5.1', 'campi' => ['ID', 'DATAREG', 'CODCDC', 'CODVDS', 'DIPENDENTE', 'COSTO', 'ORE', 'COSTORARIO', 'IMPORTO', 'SEGNO', 'QUALIFICA', 'CAUANA', 'ID_MEZ', 'MEZZO',
        'TIPOLAV', 'CORMEZ', 'IMPMEZ', 'OREMEZ'], 'filtro' => [['DATAREG', 'da', AP_DAL]]],
    'mezmov' => ['min' => '1.5.1', 'campi' => ['ID', 'DATAREG', 'CODCDC', 'CODVDS', 'MEZZO', 'TIPO', 'QUANTITA', 'COSTORARIO', 'IMPORTO', 'SEGNO', 'CAUANA', 'DATACOMP', 'DATACOMF', 'ORE', 'KM',
        'ID_DOC', 'CANTPROV', 'ID_PN', 'ID_MAN'], 'filtro' => [['DATAREG', 'da', AP_DAL]]],
    'cell_manmov' => ['min' => '1.5.1', 'campi' => ['ID', 'DATAREG', 'CODCDC', 'DIPENDENTE', 'COSTO', 'ORE', 'MEZZO', 'TIPOLAV', 'OREMEZ', 'ID_MANMOV', 'ID_MEZMOV', 'ID_MANMOV2', 'APPROVATO', 'KM',
        'INIZIOH', 'INIZIOM', 'FINEH', 'FINEM', 'U_IDMEZ2'], 'filtro' => [['DATAREG', 'da', AP_DAL]]],
    'cell_mezmov' => ['min' => '1.5.1', 'campi' => ['ID', 'DATAREG', 'CODCDC', 'MEZZO', 'TIPO', 'QUANTITA', 'ORE', 'KM', 'DIPENDENTE', 'COSTODIP', 'OREDIP', 'ID_MANMOV', 'ID_MEZMOV', 'APPROVATO', 'U_IDMEZ2'],
        'filtro' => [['DATAREG', 'da', AP_DAL]]],
];

/** Schema 201 (e 206 per canpn): le tabelle sopra entrano nella copia di Project (chiave ID). */
function ap_201(PDO $pdo): void
{
    $pdo->exec("UPDATE prj_sync_tab SET attiva = 1, chiave = 'ID', note = 'v331: analitica e ore di Project per l\\'avvio (registrazioni dal 2025)' WHERE tabella IN ('" . implode("', '", array_keys(AP_PRJ)) . "')");
}

/* ---------- Fase 2 (schema 202): tabelle di frontiera, movimenti di Project mensilizzati, analitica «project» ---------- */
const AP_STATI_OK = ['sicura', 'confermata'];   // solo queste conversioni scrivono l'analitica
const AP_STATI = "ENUM('sicura', 'proposta', 'confermata', 'nessuna', 'esclusa')";

function ap_202(PDO $pdo, string $T): void
{
    foreach (['vds' => ['an_vds', 'vds_id', 11], 'cdc' => ['an_cdc', 'cdc_id', 12]] as $k => [$tab, $col, $len]) {
        // frontiera: un codice Project → una voce (o un centro) del gestionale per divisione; più codici possono andare sulla stessa voce
        $pdo->exec("CREATE TABLE IF NOT EXISTS an_prj_$k (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, divisione_id INT NOT NULL, codice VARCHAR($len) NOT NULL, descrizione VARCHAR(120) NOT NULL DEFAULT '',
            $col INT NULL, stato " . AP_STATI . " NOT NULL, nota VARCHAR(255) NOT NULL DEFAULT '', aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
            UNIQUE KEY u_ap{$k}_cod (azienda_id, divisione_id, codice), KEY k_ap{$k}_g ($col),
            CONSTRAINT fk_ap{$k}_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_ap{$k}_div FOREIGN KEY (divisione_id) REFERENCES divisioni(id),
            CONSTRAINT fk_ap{$k}_g FOREIGN KEY ($col) REFERENCES $tab(id) ON DELETE RESTRICT,
            CONSTRAINT ck_ap{$k}_st CHECK ((stato IN ('sicura', 'proposta', 'confermata') AND $col IS NOT NULL) OR (stato IN ('nessuna', 'esclusa') AND $col IS NULL))) $T");
    }
    // righe di analitica di Project (canrighe) del periodo importato, una per riga di Project: esito e motivo per l'elenco da confermare
    $pdo->exec("CREATE TABLE IF NOT EXISTS an_prj_mov (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, divisione_id INT NULL, prj_id BIGINT NOT NULL, prj_testa BIGINT NULL,
        causale VARCHAR(3) NOT NULL DEFAULT '', data_reg DATE NOT NULL, comp_ini DATE NOT NULL, comp_fin DATE NOT NULL, codvds VARCHAR(11) NOT NULL DEFAULT '', codcdc VARCHAR(12) NOT NULL DEFAULT '',
        natura ENUM('costo', 'ricavo') NULL, importo DECIMAL(14,2) NOT NULL, quantita DECIMAL(14,3) NULL, esito ENUM('importata', 'da_confermare', 'fuori') NOT NULL, motivo VARCHAR(255) NOT NULL DEFAULT '',
        aggiornato DATETIME NOT NULL, UNIQUE KEY u_apm_prj (azienda_id, prj_id), KEY k_apm_es (azienda_id, esito), KEY k_apm_v (codvds), KEY k_apm_c (codcdc),
        CONSTRAINT fk_apm_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_apm_div FOREIGN KEY (divisione_id) REFERENCES divisioni(id),
        CONSTRAINT ck_apm_comp CHECK (comp_fin >= comp_ini)) $T");
    if (!colonna_esiste('an_righe', 'prj_mov_id')) $pdo->exec('ALTER TABLE an_righe ADD prj_mov_id INT NULL, ADD KEY k_anr_prj (prj_mov_id), ADD CONSTRAINT fk_anr_prj FOREIGN KEY (prj_mov_id) REFERENCES an_prj_mov(id) ON DELETE RESTRICT');
    $pdo->exec("ALTER TABLE an_teste MODIFY tipo ENUM('documento','manuale','ribalto','import','odoo','project') NOT NULL DEFAULT 'documento'");
}

/** Mesi (anno*12+mese-1) fino ai quali vale solo Project nella divisione: l'analitica dei documenti del gestionale resta ma non entra nei report. -1 = nessuno. */
function ap_fino(int $div): int { $x = impostazione("an_prj_fino_$div", ''); return preg_match('/^(\d{4})-(\d{2})$/', $x, $m) ? (int)$m[1] * 12 + (int)$m[2] - 1 : -1; }
/** Condizione SQL (alias t = an_teste, r = an_righe) che toglie dai report l'analitica del gestionale nei mesi coperti da Project. */
function ap_escludi_sql(int $div): string { $f = ap_fino($div); return $f < 0 ? '' : " AND NOT (t.tipo IN ('documento', 'odoo', 'import') AND r.anno * 12 + r.mese - 1 <= $f)"; }

/** Centro di costo del gestionale per i codici di Project: cantieri collegati per codice Project (sicuri); il resto come da frontiera. */
function ap_cdc_proponi(int $az, int $div, array $codici, string $chi): void
{
    $pdo = db(); $DESC = [];
    foreach ($pdo->query("SELECT chiave, dati FROM prj_rec WHERE tabella = 'cdcedili' AND eliminato IS NULL") as $r) { $d = json_decode($r['dati'], true); $DESC[(string)($d['CODICE'] ?? $r['chiave'])] = (string)($d['DESCRIZION'] ?? ''); }
    $ins = $pdo->prepare('INSERT INTO an_prj_cdc (azienda_id, divisione_id, codice, descrizione, cdc_id, stato, nota, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)');
    $ce = $pdo->prepare('SELECT 1 FROM an_prj_cdc WHERE azienda_id = ? AND divisione_id = ? AND codice = ?');
    $ca = $pdo->prepare('SELECT id, divisione_id FROM cantieri WHERE azienda_id = ? AND codice_project = ?');
    foreach (array_unique($codici) as $c) { if ($c === '') continue; $ce->execute([$az, $div, $c]); if ($ce->fetchColumn()) continue;
        $ca->execute([$az, $c]); $k = $ca->fetch(); $cdc = null; $st = 'nessuna'; $nota = '';
        if ($k && (int)$k['divisione_id'] === $div) { $cdc = an_cdc_cantiere($az, $div, (int)$k['id'], $chi); if ($cdc) { $st = 'sicura'; $nota = 'cantiere con lo stesso codice Project'; } }
        elseif ($k) { $st = 'esclusa'; $nota = 'cantiere di un\'altra divisione'; }
        else $nota = 'nessun cantiere del gestionale con questo codice';
        $ins->execute([$az, $div, $c, mb_substr($DESC[$c] ?? '', 0, 120), $cdc, $st, $nota, $chi]); }
}

/** Legge dalla copia di Project le righe di analitica con competenza nel periodo [da, a] (date). */
function ap_righe_project(string $da, string $a): array
{
    $pdo = db(); $o = [];
    $VT = []; foreach ($pdo->query("SELECT dati FROM prj_rec WHERE tabella = 'canvds' AND eliminato IS NULL") as $r) { $d = json_decode($r['dati'], true); $VT[(string)($d['CODICE'] ?? '')] = (int)($d['TIPO'] ?? 0); }
    $TD = []; foreach ($pdo->query("SELECT dati FROM prj_rec WHERE tabella = 'canteste' AND eliminato IS NULL", PDO::FETCH_NUM) as [$j]) { $d = json_decode($j, true); if (isset($d['ID'], $d['DATAREG'])) $TD[(int)$d['ID']] = substr((string)$d['DATAREG'], 0, 10); }
    $st = $pdo->query("SELECT chiave, dati FROM prj_rec WHERE tabella = 'canrighe' AND eliminato IS NULL", PDO::FETCH_ASSOC);
    foreach ($st as $r) { $d = json_decode($r['dati'], true);   // v333: la data di registrazione delle righe recenti è solo nella testata
        $dr = substr((string)($d['DATAREG'] ?? ''), 0, 10) ?: ($TD[(int)($d['ID_TESTA'] ?? 0)] ?? '') ?: substr((string)($d['DATACOMP'] ?? ''), 0, 10); if ($dr === '') continue;
        $ci = substr((string)($d['DATACOMP'] ?? ''), 0, 10) ?: $dr; $cf = substr((string)($d['DATACOMF'] ?? ''), 0, 10) ?: $ci; if ($cf < $ci) $cf = $ci;
        if ($cf < $da || $ci > $a) continue;
        $v = trim((string)($d['CODVDS'] ?? '')); $t = $VT[$v] ?? 0;
        $o[] = ['prj_id' => (int)$d['ID'], 'testa' => isset($d['ID_TESTA']) ? (int)$d['ID_TESTA'] : null, 'causale' => (string)($d['CODCAU'] ?? ''), 'data_reg' => $dr, 'ci' => $ci, 'cf' => $cf,
            'vds' => $v, 'cdc' => trim((string)($d['CODCDC'] ?? '')), 'natura' => $t === 1 ? 'costo' : ($t === 2 ? 'ricavo' : null),
            // in Project SEGNO -1 è il verso normale dei costi e +1 quello dei ricavi: importo positivo = costo o ricavo, negativo = storno
            'importo' => round((float)($d['IMPORTO'] ?? 0) * (((int)($d['SEGNO'] ?? 0) < 0) === ($t !== 2) ? 1 : -1), 2), 'quantita' => isset($d['QUANTITA']) ? (float)$d['QUANTITA'] : null]; }
    return $o;
}

/** Conversione delle voci: aggiunge i codici di Project che mancano nella frontiera con la proposta indicata [codice => [codice voce gestionale|null, grado|null]]. Non tocca quelli già presenti. */
function ap_vds_semina(int $az, int $div, array $P, string $chi): int
{
    $pdo = db(); $V = $pdo->query("SELECT codice, id FROM an_vds WHERE azienda_id = $az AND divisione_id = $div AND padre_id IS NOT NULL")->fetchAll(PDO::FETCH_KEY_PAIR);
    $D = []; $TP = []; foreach ($pdo->query("SELECT dati FROM prj_rec WHERE tabella = 'canvds' AND eliminato IS NULL") as $r) { $d = json_decode($r['dati'], true); $D[(string)($d['CODICE'] ?? '')] = (string)($d['DESCRIZION'] ?? ''); $TP[(string)($d['CODICE'] ?? '')] = (int)($d['TIPO'] ?? 0); }
    $ins = $pdo->prepare('INSERT IGNORE INTO an_prj_vds (azienda_id, divisione_id, codice, descrizione, vds_id, stato, nota, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)'); $n = 0;
    foreach ($D as $c => $desc) { if ($c === '' || strlen($c) < 7) continue;   // solo le voci di dettaglio (livello 3)
        [$g, $grado] = $P[$c] ?? [null, null]; $id = $g !== null ? ($V[$g] ?? null) : null;
        $pat = ($TP[substr($c, 0, 2)] ?? 1) === 0;   // gruppo patrimoniale (01, 02, 04: «Padre di…» senza tipo)
        $st = $pat ? 'esclusa' : ($id ? $grado : 'nessuna'); $nota = $pat ? 'voce patrimoniale: non va in analitica' : ($id ? 'proposta automatica' : 'nessuna voce adatta nel piano della divisione');
        $ins->execute([$az, $div, $c, mb_substr($desc, 0, 120), $st === 'esclusa' || $st === 'nessuna' ? null : $id, $st, $nota, $chi]); $n += $ins->rowCount(); }
    return $n;
}

/**
 * Importa (o rifà) l'analitica di Project della divisione nei mesi [da, a] ('AAAA-MM'): righe con competenza nel periodo, mensilizzate per giorni (an_ripartisci),
 * solo con centro e voce convertiti con certezza ($tipi: anche la voce ammessa per il tipo di centro, come nei documenti); le altre restano in an_prj_mov «da confermare» con il motivo. Con $prova non scrive l'analitica.
 */
function ap_importa(int $az, int $div, string $da, string $a, bool $prova, string $chi, bool $tipi = true): array
{
    if (!preg_match('/^\d{4}-\d{2}$/', $da) || !preg_match('/^\d{4}-\d{2}$/', $a) || $a < $da) errore('Periodo non valido.');
    $d1 = "$da-01"; $d2 = date('Y-m-t', strtotime("$a-01")); $m1 = (int)substr($da, 0, 4) * 12 + (int)substr($da, 5) - 1; $m2 = (int)substr($a, 0, 4) * 12 + (int)substr($a, 5) - 1;
    if ($m1 <= an_chiuso_fino($div)) errore('Nel periodo ci sono mesi di analitica chiusi.');
    $pdo = db(); $R = ap_righe_project($d1, $d2);
    if (!$R) errore('Nella copia di Project non ci sono righe di analitica nel periodo.');
    ap_cdc_proponi($az, $div, array_column($R, 'cdc'), $chi);
    $FC = []; foreach ($pdo->query("SELECT f.codice, f.cdc_id, f.stato, c.tipo_id FROM an_prj_cdc f LEFT JOIN an_cdc c ON c.id = f.cdc_id WHERE f.azienda_id = $az AND f.divisione_id = $div") as $x) $FC[$x['codice']] = $x;
    $FV = []; foreach ($pdo->query("SELECT f.codice, f.vds_id, f.stato, v.natura FROM an_prj_vds f LEFT JOIN an_vds v ON v.id = f.vds_id WHERE f.azienda_id = $az AND f.divisione_id = $div") as $x) $FV[$x['codice']] = $x;
    $VT = []; foreach ($pdo->query("SELECT vds_id, tipo_id FROM an_vds_tipi") as $x) $VT[(int)$x['vds_id']][] = (int)$x['tipo_id'];
    $S = ['righe' => count($R), 'importate' => 0, 'daConfermare' => 0, 'fuori' => 0, 'totali' => [], 'motivi' => []];
    $esiti = [];
    foreach ($R as $i => $r) {
        $c = $FC[$r['cdc']] ?? null; $v = $FV[$r['vds']] ?? null; $es = 'importata'; $mot = '';
        if ($r['natura'] === null || ($v && $v['stato'] === 'esclusa')) { $es = 'fuori'; $mot = 'voce non di costo o ricavo (patrimoniale)'; }
        elseif ($c && $c['stato'] === 'esclusa') { $es = 'fuori'; $mot = 'centro di un\'altra divisione'; }
        elseif ($r['cdc'] === '') { $es = 'da_confermare'; $mot = 'riga senza centro di costo'; }
        elseif (!$c || !in_array($c['stato'], AP_STATI_OK, true)) { $es = 'da_confermare'; $mot = 'centro ' . $r['cdc'] . ' non convertito'; }
        elseif (!$v || !in_array($v['stato'], AP_STATI_OK, true)) { $es = 'da_confermare'; $mot = 'voce ' . $r['vds'] . ' non convertita'; }
        elseif ($v['natura'] !== $r['natura']) { $es = 'da_confermare'; $mot = 'voce ' . $r['vds'] . ': natura diversa (' . $r['natura'] . ' in Project)'; }
        elseif ($tipi && !empty($VT[(int)$v['vds_id']]) && !in_array((int)$c['tipo_id'], $VT[(int)$v['vds_id']], true)) { $es = 'da_confermare'; $mot = 'voce non ammessa per il tipo di centro'; }
        $esiti[$i] = [$es, $mot];
        $S[$es === 'importata' ? 'importate' : ($es === 'fuori' ? 'fuori' : 'daConfermare')]++;
        if ($es === 'da_confermare') { $k = preg_replace('/ \d+$/', '', $mot); $S['motivi'][$mot] = ($S['motivi'][$mot] ?? 0) + abs($r['importo']); }
    }
    arsort($S['motivi']); $S['motivi'] = array_slice($S['motivi'], 0, 60, true);
    if ($prova) { $S['prova'] = true; return $S; }
    $pdo->beginTransaction();
    try {
        // le testate «project» dei mesi si rifanno (le righe vanno con la testata); poi si aggiornano i movimenti
        $pdo->exec("DELETE FROM an_teste WHERE divisione_id = $div AND tipo = 'project' AND anno * 12 + mese - 1 BETWEEN $m1 AND $m2");
        $up = $pdo->prepare("INSERT INTO an_prj_mov (azienda_id, divisione_id, prj_id, prj_testa, causale, data_reg, comp_ini, comp_fin, codvds, codcdc, natura, importo, quantita, esito, motivo, aggiornato)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id), divisione_id = VALUES(divisione_id), prj_testa = VALUES(prj_testa), causale = VALUES(causale),
            data_reg = VALUES(data_reg), comp_ini = VALUES(comp_ini), comp_fin = VALUES(comp_fin), codvds = VALUES(codvds), codcdc = VALUES(codcdc), natura = VALUES(natura), importo = VALUES(importo),
            quantita = VALUES(quantita), esito = VALUES(esito), motivo = VALUES(motivo), aggiornato = UTC_TIMESTAMP()");
        $T = []; $insT = $pdo->prepare("INSERT INTO an_teste (azienda_id, divisione_id, tipo, anno, mese, data_reg, descrizione, creato_da, aggiornato, aggiornato_da) VALUES (?, ?, 'project', ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)");
        $insR = $pdo->prepare("INSERT INTO an_righe (testa_id, data_reg, anno, mese, livello, natura, vds_id, cdc_id, quantita, importo, giorni, descrizione, creato_da, prj_mov_id) VALUES (?, ?, ?, ?, 'definitivo', ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        foreach ($R as $i => $r) { [$es, $mot] = $esiti[$i];
            $up->execute([$az, $es === 'fuori' && $mot === 'centro di un\'altra divisione' ? null : $div, $r['prj_id'], $r['testa'], $r['causale'], $r['data_reg'], $r['ci'], $r['cf'], $r['vds'], $r['cdc'], $r['natura'], $r['importo'], $r['quantita'], $es, $mot]);
            $mid = (int)$pdo->lastInsertId(); if ($es !== 'importata') continue;
            foreach (an_ripartisci($r['ci'], $r['cf'], $r['importo'], $r['quantita']) as $m) { $ym = $m['anno'] * 12 + $m['mese'] - 1; if ($ym < $m1 || $ym > $m2 || abs($m['importo']) < 0.005) continue;
                if (!isset($T[$ym])) { $fine = date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $m['anno'], $m['mese'])));
                    $insT->execute([$az, $div, $m['anno'], $m['mese'], $fine, sprintf('Analitica di Project %02d/%d', $m['mese'], $m['anno']), $chi, $chi]); $T[$ym] = (int)$pdo->lastInsertId(); }
                $insR->execute([$T[$ym], $r['data_reg'], $m['anno'], $m['mese'], $r['natura'], (int)$FV[$r['vds']]['vds_id'], (int)$FC[$r['cdc']]['cdc_id'], $m['quantita'], $m['importo'], $m['giorni'],
                    mb_substr('Project ' . $r['causale'] . ' reg. ' . date('d/m/Y', strtotime($r['data_reg'])) . ' · riga ' . $r['prj_id'], 0, 255), $chi, $mid]);
                $S['totali'][sprintf('%04d-%02d', $m['anno'], $m['mese'])][$r['natura']] = round(($S['totali'][sprintf('%04d-%02d', $m['anno'], $m['mese'])][$r['natura']] ?? 0) + $m['importo'], 2); } }
        $pdo->prepare('INSERT INTO impostazioni (chiave, valore) VALUES (?, ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)')->execute(["an_prj_fino_$div", $a]);
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    ksort($S['totali']); return $S;
}

/* ---------- Prestazioni dalle ore di Project (schema 203): una prestazione per cantiere e giorno, righe con l'ID della riga di Project ---------- */
function ap_203(PDO $pdo, string $T): void
{
    // legame riga di prestazione ↔ riga di Project: rende l'importazione ripetibile (si aggiunge solo ciò che manca) e blocca le modifiche
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_prest_prj (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, prest_riga_id INT NOT NULL, tabella ENUM('manmov', 'mezmov') NOT NULL, prj_id BIGINT NOT NULL,
        creato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY u_spp (azienda_id, tabella, prj_id), UNIQUE KEY u_spp_r (prest_riga_id),
        CONSTRAINT fk_spp_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_spp_r FOREIGN KEY (prest_riga_id) REFERENCES str_prest_righe(id) ON DELETE RESTRICT) $T");
}
/** La prestazione è stata importata da Project: non si modifica, non si elimina, non si spostano i costi. */
function ap_prest_bloccata(int $pid): void
{
    if (tabella_esiste('str_prest_prj') && db()->query("SELECT 1 FROM str_prest_prj x JOIN str_prest_righe r ON r.id = x.prest_riga_id WHERE r.prestazione_id = $pid LIMIT 1")->fetchColumn())
        errore('Questa prestazione è stata importata da Project (storico gennaio–ottobre 2026): non si modifica.');
}
/**
 * Prestazioni dalle ore di Project nei mesi [da, a]: persone da manmov (ore), mezzi e attrezzature da mezmov (quantità in ore, 0–24), solo sui cantieri della divisione
 * con dipendente, mezzo o attrezzatura collegati per codice Project. Non scrive il registro ore, il meteo né documenti di magazzino. Le righe già importate si saltano.
 */
function ap_prest_importa(int $az, int $div, string $da, string $a, bool $prova, string $chi): array
{
    if (!preg_match('/^\d{4}-\d{2}$/', $da) || !preg_match('/^\d{4}-\d{2}$/', $a) || $a < $da) errore('Periodo non valido.');
    $d1 = "$da-01"; $d2 = date('Y-m-t', strtotime("$a-01")); $pdo = db();
    $K = []; foreach ($pdo->query("SELECT codice_project, id, divisione_id FROM cantieri WHERE azienda_id = $az AND codice_project IS NOT NULL") as $x) $K[$x['codice_project']] = [(int)$x['id'], (int)$x['divisione_id']];
    $DP = []; foreach ($pdo->query("SELECT codice_project, id FROM dipendenti WHERE azienda_id = $az AND codice_project IS NOT NULL AND codice_project <> ''") as $x) $DP[ltrim((string)$x['codice_project'], '0')] = (int)$x['id'];
    $MZ = $pdo->query("SELECT codice_project, id FROM mezzi WHERE azienda_id = $az AND codice_project IS NOT NULL AND codice_project <> ''")->fetchAll(PDO::FETCH_KEY_PAIR);
    $AT = $pdo->query("SELECT codice_project, id FROM attrezzature WHERE azienda_id = $az AND codice_project IS NOT NULL AND codice_project <> ''")->fetchAll(PDO::FETCH_KEY_PAIR);
    $FATTI = []; foreach ($pdo->query("SELECT tabella, prj_id FROM str_prest_prj WHERE azienda_id = $az") as $x) $FATTI[$x['tabella'] . '|' . $x['prj_id']] = 1;
    $G = []; $S = ['righe' => 0, 'giaImportate' => 0, 'scarti' => [], 'prestazioniNuove' => 0, 'righeNuove' => 0, 'ore' => ['personale' => 0.0, 'mezzo' => 0.0, 'attrezzatura' => 0.0]];
    $sc = function (string $m, float $q) use (&$S) { $S['scarti'][$m] ??= ['righe' => 0, 'quantita' => 0.0]; $S['scarti'][$m]['righe']++; $S['scarti'][$m]['quantita'] += $q; };
    foreach (['manmov', 'mezmov'] as $tab) foreach ($pdo->query("SELECT dati FROM prj_rec WHERE tabella = '$tab' AND eliminato IS NULL", PDO::FETCH_NUM) as [$j]) {
        $d = json_decode($j, true); $dt = substr((string)($d['DATAREG'] ?? ''), 0, 10); if ($dt < $d1 || $dt > $d2) continue; $S['righe']++;
        $q = round((float)($tab === 'manmov' ? ($d['ORE'] ?? 0) : ($d['QUANTITA'] ?? 0)), 3); $id = (int)$d['ID'];
        if (isset($FATTI["$tab|$id"])) { $S['giaImportate']++; continue; }
        $k = $K[(string)($d['CODCDC'] ?? '')] ?? null; $chi_ = $tab === 'manmov' ? 'persone' : 'mezzi';
        if (!$k) { $sc("$chi_: centro di Project che non è un cantiere (ferie, malattia, officina, magazzino…)", $q); continue; }
        if ($k[1] !== $div) { $sc("$chi_: cantiere di un'altra divisione", $q); continue; }
        if ($tab === 'manmov') { $r = $DP[ltrim((string)($d['DIPENDENTE'] ?? ''), '0')] ?? null; if (!$r) { $sc('persone: dipendente ' . ($d['DIPENDENTE'] ?? '?') . ' non collegato', $q); continue; } $tp = 'personale'; }
        else { $m = (string)($d['MEZZO'] ?? ''); $r = $MZ[$m] ?? null; $tp = 'mezzo'; if (!$r && ($r = $AT[$m] ?? null)) $tp = 'attrezzatura';
            if (!$r) { $sc("mezzi: codice $m non collegato a un mezzo o un'attrezzatura", $q); continue; } }
        if ($q <= 0 || $q > 24) { $sc("$chi_: quantità fuori da 0–24 ore (unità da capire)", $q); continue; }
        $G[$k[0] . '|' . $dt][] = ['tab' => $tab, 'prj' => $id, 'tipo' => $tp, 'ref' => (int)$r, 'q' => $q];
    }
    foreach ($S['scarti'] as &$x) $x['quantita'] = round($x['quantita'], 2); unset($x); uasort($S['scarti'], fn($x, $y) => $y['righe'] <=> $x['righe']);
    $S['scarti'] = array_slice($S['scarti'], 0, 80, true); $S['cantieriGiorni'] = count($G);
    if ($prova) { foreach ($G as $R) foreach ($R as $x) $S['ore'][$x['tipo']] += $x['q']; $S['prova'] = true; return $S; }
    uksort($G, fn($x, $y) =>   // per data: i numeri delle prestazioni crescono con la data
        [substr($x, strpos($x, '|') + 1), (int)$x] <=> [substr($y, strpos($y, '|') + 1), (int)$y]);
    $cerca = $pdo->prepare("SELECT DISTINCT r.prestazione_id FROM str_prest_prj x JOIN str_prest_righe r ON r.id = x.prest_riga_id JOIN v_str_prestazioni p ON p.id = r.prestazione_id WHERE p.cantiere_id = ? AND p.data = ? LIMIT 1");
    $insR = $pdo->prepare("INSERT INTO str_prest_righe (prestazione_id, tipo, dipendente_id, mezzo_id, attrezzatura_id, origine, descrizione, quantita, um, ordine) VALUES (?, ?, ?, ?, ?, 'project', '', ?, 'H', ?)");
    $insX = $pdo->prepare('INSERT INTO str_prest_prj (azienda_id, prest_riga_id, tabella, prj_id) VALUES (?, ?, ?, ?)');
    foreach (array_chunk($G, 300, true) as $blocco) {   // a blocchi: transazioni brevi
        $pdo->beginTransaction();
        try {
            foreach ($blocco as $kd => $R) { [$kid, $dt] = explode('|', $kd);
                $cerca->execute([(int)$kid, $dt]); $pid = (int)$cerca->fetchColumn();
                if (!$pid) { $pid = gen_scrivi('prestazione', 0, ['azienda_id' => $az, 'anno' => (int)substr($dt, 0, 4), 'cantiere_id' => (int)$kid, 'data' => $dt, 'descrizione' => 'Ore da Project',
                    'note' => 'Importata da Project (ore di persone e mezzi): storico per i report, non modificabile.', 'caposquadra_id' => null], $chi); $S['prestazioniNuove']++; }
                $o = (int)$pdo->query("SELECT COALESCE(MAX(ordine), -1) + 1 FROM str_prest_righe WHERE prestazione_id = $pid")->fetchColumn();
                foreach ($R as $x) { $insR->execute([$pid, $x['tipo'], $x['tipo'] === 'personale' ? $x['ref'] : null, $x['tipo'] === 'mezzo' ? $x['ref'] : null, $x['tipo'] === 'attrezzatura' ? $x['ref'] : null, $x['q'], $o++]);
                    $insX->execute([$az, (int)$pdo->lastInsertId(), $x['tab'], $x['prj']]); $S['righeNuove']++; $S['ore'][$x['tipo']] += $x['q']; } }
            $pdo->commit();
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }
    foreach ($S['ore'] as &$x) $x = round($x, 2); unset($x);
    return $S;
}
