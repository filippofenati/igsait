<?php
/**
 * Ciclo passivo (v215, Strade): contratti passivi (documento CP) con il flusso autorizzativo «contratti_passivi», rate calcolate dalle righe
 * (nessuna tabella delle rate), fatture dei fornitori (FF) generate dalle rate o dagli RP, pagamento sulla fattura.
 * - Riga del contratto (md_righe): descrizione, VdS e centro di costo di Project (voce_spesa_id, centro_costo_id), conto (pdc_id), periodo
 *   (data_inizio, data_fine; senza fine = in corso), canone del periodo (prezzo), frequenza in mesi (1, 2, 3, 4, 6, 12; 0 = una tantum), anticipata o posticipata.
 * - Rata: periodo di «frequenza» mesi dall'inizio della riga; si fattura nel primo mese del periodo (anticipata) o nell'ultimo (posticipata);
 *   l'ultimo periodo tagliato dalla fine della riga è in proporzione ai giorni. È fatturata se una riga di FF non annullata evade la riga del contratto
 *   con lo stesso inizio di periodo (data_inizio).
 * - Pagamento (md_teste): pag_richiesto / pag_richiesto_da (email all'amministrazione), pagato_il / pagato_da. Gli eventi del calendario sono pagati
 *   quando sono pagate le fatture che evadono le loro righe di RP (calcolato).
 */
declare(strict_types=1);

const CP_FREQUENZE = [1 => 'mensile', 2 => 'bimestrale', 3 => 'trimestrale', 4 => 'quadrimestrale', 6 => 'semestrale', 12 => 'annuale', 0 => 'una tantum'];

/** v215 (schema 136): campi delle righe per contratti e fatture (VdS, centro di costo, conto, periodo, frequenza), pagamento sulla testata, tipi CP e FF da RP; pagamenti degli eventi spostati sulle fatture. */
function passivo_tabelle(PDO $pdo, string $T): void
{
    if (!colonna_esiste('md_righe', 'voce_spesa_id')) $pdo->exec('ALTER TABLE md_righe ADD voce_spesa_id INT NULL, ADD centro_costo_id INT NULL, ADD pdc_id INT NULL, ADD data_inizio DATE NULL, ADD data_fine DATE NULL,
        ADD frequenza TINYINT NULL, ADD anticipata TINYINT(1) NULL, ADD KEY k_mdr_vds (voce_spesa_id), ADD KEY k_mdr_cdc (centro_costo_id), ADD KEY k_mdr_per (origine_riga_id, data_inizio),
        ADD CONSTRAINT fk_mdr_vds FOREIGN KEY (voce_spesa_id) REFERENCES voci_spesa(id), ADD CONSTRAINT fk_mdr_cdc FOREIGN KEY (centro_costo_id) REFERENCES centri_costo(id), ADD CONSTRAINT fk_mdr_pdc FOREIGN KEY (pdc_id) REFERENCES pdc(id),
        ADD CONSTRAINT ck_mdr_per CHECK (data_fine IS NULL OR data_inizio IS NULL OR data_fine >= data_inizio), ADD CONSTRAINT ck_mdr_freq CHECK (frequenza IS NULL OR frequenza IN (0, 1, 2, 3, 4, 6, 12))');
    if (!colonna_esiste('md_teste', 'pagato_il')) $pdo->exec("ALTER TABLE md_teste ADD pag_richiesto DATETIME NULL, ADD pag_richiesto_da VARCHAR(60) NOT NULL DEFAULT '', ADD pagato_il DATE NULL, ADD pagato_da VARCHAR(60) NOT NULL DEFAULT ''");
    foreach ($pdo->query("SELECT DISTINCT azienda_id FROM md_tipi")->fetchAll(PDO::FETCH_COLUMN) as $az) cp_tipo((int)$az);
    // la fattura del fornitore evade anche RP e contratti passivi
    $pdo->exec("UPDATE md_tipi SET evadibile_da = CONCAT(evadibile_da, IF(evadibile_da = '', '', ','), 'RP') WHERE codice = 'FF' AND FIND_IN_SET('RP', evadibile_da) = 0");
    $pdo->exec("UPDATE md_tipi SET evadibile_da = CONCAT(evadibile_da, ',CP') WHERE codice = 'FF' AND FIND_IN_SET('CP', evadibile_da) = 0");
    // pagamenti degli eventi → fatture del fornitore (una per RP con gli eventi pagati), poi via le colonne degli eventi
    if (colonna_esiste('str_eventi', 'pagamento')) {
        $pag = $pdo->query("SELECT e.id, e.pagato_il, e.pagato_da, r.testa_id FROM str_eventi e JOIN md_righe_eventi x ON x.evento_id = e.id JOIN md_righe r ON r.id = x.riga_id WHERE e.pagamento = 'pagato' GROUP BY e.id, r.testa_id")->fetchAll();
        $G = []; foreach ($pag as $p) $G[(int)$p['testa_id']][] = $p;
        foreach ($G as $rp => $E) {
            $h = $pdo->query("SELECT * FROM md_teste WHERE id = $rp")->fetch(); $az = (int)$h['azienda_id'];
            if ($h['stato'] === 'bozza') $pdo->exec("UPDATE md_teste SET stato = 'confermato', confermato_il = UTC_TIMESTAMP(), confermato_da = 'aggiornamento' WHERE id = $rp");
            $t = (int)$pdo->query("SELECT id FROM md_tipi WHERE azienda_id = $az AND codice = 'FF'")->fetchColumn(); if (!$t) continue;
            $anno = (int)gmdate('Y'); $num = (int)$pdo->query("SELECT COALESCE(MAX(numero), 0) + 1 FROM md_teste WHERE azienda_id = $az AND tipo_id = $t AND anno = $anno")->fetchColumn();
            $quando = max(array_map(fn($p) => (string)$p['pagato_il'], $E)) ?: gmdate('Y-m-d'); $chi = (string)($E[0]['pagato_da'] ?: 'aggiornamento');
            $pdo->prepare("INSERT INTO md_teste (azienda_id, tipo_id, anno, numero, data, stato, fornitore_id, riferimento, note, pagato_il, pagato_da, confermato_il, confermato_da, creato, creato_da, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, 'evaso', ?, '', ?, ?, ?, UTC_TIMESTAMP(), 'aggiornamento', UTC_TIMESTAMP(), 'aggiornamento', UTC_TIMESTAMP(), 'aggiornamento')")
                ->execute([$az, $t, $anno, $num, $quando, $h['fornitore_id'], "Pagamento registrato sugli eventi prima della v215 (RP {$h['anno']}/{$h['numero']}): completa numero e data della fattura del fornitore.", $quando, $chi]);
            $ff = (int)$pdo->lastInsertId(); $ids = implode(',', array_map(fn($p) => (int)$p['id'], $E));
            $pdo->exec("INSERT INTO md_righe (testa_id, ordine, articolo_id, descrizione, um, quantita, prezzo, importo, origine_riga_id, note)
                SELECT $ff, r.ordine, r.articolo_id, r.descrizione, r.um, r.quantita, r.prezzo, r.importo, r.id, '' FROM md_righe r JOIN md_righe_eventi x ON x.riga_id = r.id WHERE r.testa_id = $rp AND x.evento_id IN ($ids) ORDER BY r.ordine");
            $pdo->exec("UPDATE md_teste SET totale = (SELECT SUM(importo) FROM md_righe WHERE testa_id = $ff) WHERE id = $ff");
            md_ricalcola($rp);
        }
        $pdo->exec('ALTER TABLE str_eventi DROP COLUMN pagamento, DROP COLUMN pag_richiesto, DROP COLUMN pag_richiesto_da, DROP COLUMN pagato_il, DROP COLUMN pagato_da');
    }
}
/** Tipo CP dell'azienda (creato se manca). */
function cp_tipo(int $az): array
{
    db()->prepare("INSERT IGNORE INTO md_tipi (azienda_id, codice, nome, ciclo, intestatario, causali, valorizzato, evadibile_da, ordine, destinazione) VALUES (?, 'CP', 'Contratto passivo', 'passivo', 'fornitore', '', 1, '', 38, '')")->execute([$az]);
    return md_tipo($az, 'CP');
}
/** Valore del contratto per le soglie del flusso: righe a termine per tutti i periodi, in corso per un anno. */
function cp_valore(array $R): float
{
    $t = 0.0;
    foreach ($R as $r) { $f = (int)$r['frequenza']; $c = (float)$r['prezzo'];
        if ($f === 0) { $t += $c; continue; }
        $fine = $r['data_fine'] ?: date('Y-m-d', strtotime($r['data_inizio'] . ' +12 months -1 day'));
        foreach (cp_periodi($r['data_inizio'], $fine, $f) as $p) $t += $c * $p[2]; }
    return round($t, 2);
}
/** Periodi della riga: [inizio, fine, quota] dall'inizio alla fine (quota < 1 per l'ultimo periodo tagliato, in proporzione ai giorni). */
function cp_periodi(string $dal, string $al, int $f): array
{
    $o = []; $d = new DateTimeImmutable($dal); $fine = new DateTimeImmutable($al);
    for ($i = 0; $i < 600 && $d <= $fine; $i++) {
        $p1 = $d->modify("+$f months")->modify('-1 day'); $q = 1.0;
        if ($p1 > $fine) { $q = round(($fine->diff($d)->days + 1) / ($p1->diff($d)->days + 1), 6); $p1 = $fine; }
        $o[] = [$d->format('Y-m-d'), $p1->format('Y-m-d'), $q]; $d = $d->modify("+$f months");
    }
    return $o;
}
/**
 * Rate dei contratti passivi autorizzati da fatturare entro il mese (anticipata: mese di inizio del periodo; posticipata: mese di fine) e già fatturate nel mese.
 * $arretrate: anche quelle dei mesi prima non ancora fatturate.
 */
function cp_rate(int $az, int $anno, int $mese, bool $arretrate = true): array
{
    $t = (int)cp_tipo($az)['id']; $m0 = sprintf('%04d-%02d-01', $anno, $mese); $m1 = date('Y-m-t', strtotime($m0)); $out = [];
    $R = db()->query("SELECT r.*, h.id hid, h.anno, h.numero, h.riferimento, h.oggetto, h.fornitore_id, f.ragione_sociale fornitore, v.codice vds, v.descrizione vds_d, c.codice cdc, c.descrizione cdc_d
        FROM md_righe r JOIN md_teste h ON h.id = r.testa_id JOIN fornitori f ON f.id = h.fornitore_id LEFT JOIN voci_spesa v ON v.id = r.voce_spesa_id LEFT JOIN centri_costo c ON c.id = r.centro_costo_id
        WHERE h.azienda_id = $az AND h.tipo_id = $t AND h.stato = 'autorizzato' AND r.data_inizio <= '$m1' ORDER BY f.ragione_sociale, h.anno, h.numero, r.ordine")->fetchAll();
    if (!$R) return [];
    $F = []; foreach (db()->query("SELECT f.origine_riga_id o, f.data_inizio d, f.importo, h.id, h.anno, h.numero, h.riferimento, h.data_rif FROM md_righe f JOIN md_teste h ON h.id = f.testa_id
        WHERE h.stato <> 'annullato' AND f.origine_riga_id IN (" . implode(',', array_column($R, 'id')) . ')') as $x) $F[(int)$x['o'] . '|' . $x['d']] = $x;
    foreach ($R as $r) {
        $f = (int)$r['frequenza'];
        $P = $f === 0 ? [[$r['data_inizio'], $r['data_inizio'], 1.0]] : cp_periodi($r['data_inizio'], $r['data_fine'] ?: $m1, $f);
        foreach ($P as [$p0, $p1, $q]) {
            $mf = substr((int)$r['anticipata'] || $f === 0 ? $p0 : $p1, 0, 7); $k = (int)$r['id'] . '|' . $p0; $ff = $F[$k] ?? null;
            if ($mf > substr($m0, 0, 7)) continue;
            if ($mf < substr($m0, 0, 7) && ($ff || !$arretrate)) continue;   // mesi prima: solo le arretrate non fatturate
            $out[] = ['rigaId' => (int)$r['id'], 'contrattoId' => (int)$r['hid'], 'contratto' => 'CP ' . $r['anno'] . '/' . $r['numero'] . ($r['riferimento'] !== '' ? ' (' . $r['riferimento'] . ')' : ''), 'oggetto' => (string)$r['oggetto'],
                'fornitoreId' => (int)$r['fornitore_id'], 'fornitore' => $r['fornitore'], 'descrizione' => $r['descrizione'], 'vds' => trim(($r['vds'] ?? '') . ' ' . ($r['vds_d'] ?? '')), 'cdc' => trim(($r['cdc'] ?? '') . ' ' . ($r['cdc_d'] ?? '')),
                'dal' => $p0, 'al' => $p1, 'frequenza' => CP_FREQUENZE[$f] ?? '', 'anticipata' => (int)$r['anticipata'], 'canone' => (float)$r['prezzo'], 'quota' => $q, 'importo' => round((float)$r['prezzo'] * $q, 2),
                'arretrata' => $mf < substr($m0, 0, 7) ? 1 : 0, 'fatturaId' => $ff ? (int)$ff['id'] : 0, 'fattura' => $ff ? 'FF ' . $ff['anno'] . '/' . $ff['numero'] . ($ff['riferimento'] !== '' ? ' · n. ' . $ff['riferimento'] : '') : '', 'importoFatturato' => $ff ? (float)$ff['importo'] : null];
        }
    }
    return $out;
}
/** Righe di RP dell'evento e loro fatture: pagato se tutte le righe sono in fatture pagate; [stato, fattura, pagato il, richiesto]. */
function ev_pagamenti(array $ids): array
{
    $o = []; if (!$ids) return $o;
    foreach (db()->query("SELECT y.e, COUNT(*) n, SUM(y.pag) pag, MAX(y.il) il, MAX(y.rich) rich, GROUP_CONCAT(DISTINCT y.ff SEPARATOR ', ') ff, SUM(y.ff IS NOT NULL) inff FROM
        (SELECT x.evento_id e, r.id, COALESCE(MAX(h.pagato_il IS NOT NULL), 0) pag, MAX(h.pagato_il) il, MAX(h.pag_richiesto) rich, MIN(IF(h.id IS NULL, NULL, CONCAT('FF ', h.anno, '/', h.numero))) ff
         FROM md_righe_eventi x JOIN md_righe r ON r.id = x.riga_id LEFT JOIN md_righe f ON f.origine_riga_id = r.id LEFT JOIN md_teste h ON h.id = f.testa_id AND h.stato <> 'annullato'
         WHERE x.evento_id IN (" . implode(',', array_map('intval', $ids)) . ') GROUP BY x.evento_id, r.id) y GROUP BY y.e') as $x)
        $o[(int)$x['e']] = ['pagamento' => (int)$x['n'] && (int)$x['pag'] === (int)$x['n'] ? 'pagato' : 'da_pagare', 'pagatoIl' => $x['il'] ?? '', 'pagRichiesto' => $x['rich'] ?? '', 'fattura' => $x['ff'] ?? '', 'inFattura' => (int)$x['inff'] > 0 ? 1 : 0];
    return $o;
}
