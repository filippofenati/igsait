<?php
/**
 * Note spese (v221), Strade e Facility.
 * - ns_categorie: tipologie di spesa per divisione (pranzo, cena, alloggio, carburante…) con limite (per spesa, giorno, persona, notte o mese),
 *   campi richiesti, ricevuta del POS obbligatoria, tariffa €/km (auto propria), conto e VdS di Project, voce dell'analitica.
 * - Nota spese = documento NS del motore (md_teste, dipendente_id, divisione_id): una per persona e mese (se quella del mese è già inviata se ne apre un'altra).
 *   Ogni spesa è una riga (md_righe: quantità 1, prezzo = costo approvato; voce e centro dell'analitica: la voce della categoria, il centro la persona)
 *   con il dettaglio in ns_righe (1:1): data e ora della spesa, metodo di pagamento elettronico, documento, esercente, campi della categoria, posizione e ora
 *   della registrazione con l'esito del confronto con il mezzo (Record) o il cantiere, limite ed eccedenza, avvisi dei controlli, esito della verifica.
 * - Foto: allegati di tipo «ns_spesa» (documento e ricevuta del pagamento).
 * - Stati: bozza (si aggiungono spese) → in_autorizzazione (inviata all'amministrazione) → confermato (approvata; scrive l'analitica) → pagato_il = rimborso in busta.
 * - Le spese con fattura intestata all'azienda diventano fatture del fornitore (FF) che evadono la riga della nota (la fattura elettronica si abbina in Project).
 */
declare(strict_types=1);

const NS_METODI = ['carta_personale' => 'Carta personale', 'carta_aziendale' => 'Carta aziendale', 'carta_carburante' => 'Carta carburante aziendale', 'telepass' => 'Telepass aziendale'];
const NS_DOCUMENTI = ['scontrino' => 'Scontrino', 'fattura' => 'Fattura intestata all\'azienda', 'ricevuta' => 'Ricevuta / biglietto'];
const NS_LIMITE_PER = ['spesa' => 'per spesa', 'persona' => 'per persona (commensali)', 'notte' => 'per notte', 'giorno' => 'al giorno', 'mese' => 'al mese'];
const NS_CAMPI = ['commensali' => 'Numero di persone', 'ospiti' => 'Ospiti esterni', 'notti' => 'Notti', 'mezzo' => 'Mezzo (targa)', 'litri' => 'Litri', 'km_mezzo' => 'Km del contachilometri', 'km_percorsi' => 'Km percorsi'];
const NS_ESITI = ['da_verificare' => 'Da verificare', 'ok' => 'Approvata', 'chiarimento' => 'Chiarimento chiesto', 'rifiutata' => 'Rifiutata'];
const NS_DISTANZA_KM = 2.0;   // oltre questa distanza dal mezzo o dal cantiere la posizione è «distante»
/** Categorie iniziali: codice, nome, icona, limite, per, campi, ricevuta POS, tariffa €/km, nome della voce dell'analitica. I limiti sono da sistemare nei parametri. */
const NS_CATEGORIE_BASE = [
    ['COL', 'Colazione', '☕', 10, 'persona', 'commensali,ospiti', 1, null, 'Vitto'], ['PRA', 'Pranzo', '🍝', 30, 'persona', 'commensali,ospiti', 1, null, 'Vitto'],
    ['CEN', 'Cena', '🍽️', 35, 'persona', 'commensali,ospiti', 1, null, 'Vitto'], ['ALL', 'Alloggio', '🛏️', 100, 'notte', 'notti', 1, null, 'Alberghi'],
    ['CAR', 'Carburante', '⛽', null, 'spesa', 'mezzo,litri,km_mezzo', 1, null, 'Gasolio'], ['PED', 'Pedaggio', '🛣️', null, 'spesa', 'mezzo', 0, null, 'Telepass'],
    ['PAR', 'Parcheggio', '🅿️', 30, 'giorno', 'mezzo', 1, null, null], ['TAX', 'Taxi / NCC', '🚕', 80, 'spesa', '', 1, null, null],
    ['TRE', 'Treno, aereo, bus', '🚆', null, 'spesa', '', 0, null, null], ['NOL', 'Noleggio auto', '🚗', null, 'spesa', '', 1, null, null],
    ['LAV', 'Lavaggio mezzo', '🧽', 40, 'spesa', 'mezzo', 1, null, null], ['MAT', 'Materiale urgente', '🔩', 150, 'spesa', '', 1, null, null],
    ['MAN', 'Piccola manutenzione mezzo', '🔧', 150, 'spesa', 'mezzo', 1, null, 'Manutenzioni esterne automezzi'], ['KM', 'Auto propria (km)', '🚙', null, 'spesa', 'km_percorsi', 0, 0.4, null],
    ['ALT', 'Altro', '🧾', 50, 'spesa', '', 1, null, null],
];

/** v221 (schema 141): categorie, dettaglio delle righe, tipo NS, intestatario della nota (dipendente), foto «ns_spesa», FF evadibile dalle NS. */
function notespese_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS ns_categorie (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, divisione_id INT NOT NULL, codice VARCHAR(10) NOT NULL, nome VARCHAR(80) NOT NULL, icona VARCHAR(8) NOT NULL DEFAULT '',
        limite DECIMAL(10,2) NULL, limite_per ENUM('spesa','persona','notte','giorno','mese') NOT NULL DEFAULT 'spesa', campi SET('commensali','ospiti','notti','mezzo','litri','km_mezzo','km_percorsi') NOT NULL DEFAULT '',
        foto_pagamento TINYINT(1) NOT NULL DEFAULT 1, tariffa_km DECIMAL(6,4) NULL, pdc_id INT NULL, voce_spesa_id INT NULL, an_vds_id INT NULL, note VARCHAR(500) NOT NULL DEFAULT '', ordine INT NOT NULL DEFAULT 0, attivo TINYINT(1) NOT NULL DEFAULT 1,
        creato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, creato_da VARCHAR(60) NOT NULL DEFAULT '', aggiornato DATETIME NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
        UNIQUE KEY uk_nsc (divisione_id, codice), KEY k_nsc_az (azienda_id),
        CONSTRAINT fk_nsc_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_nsc_div FOREIGN KEY (divisione_id) REFERENCES divisioni(id) ON DELETE CASCADE,
        CONSTRAINT fk_nsc_pdc FOREIGN KEY (pdc_id) REFERENCES pdc(id) ON DELETE SET NULL, CONSTRAINT fk_nsc_vds FOREIGN KEY (voce_spesa_id) REFERENCES voci_spesa(id) ON DELETE SET NULL,
        CONSTRAINT fk_nsc_anv FOREIGN KEY (an_vds_id) REFERENCES an_vds(id) ON DELETE SET NULL, CONSTRAINT ck_nsc_lim CHECK (limite IS NULL OR limite > 0), CONSTRAINT ck_nsc_att CHECK (attivo IN (0, 1))) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS ns_righe (md_riga_id INT PRIMARY KEY, categoria_id INT NOT NULL, data_spesa DATETIME NOT NULL, registrata_il DATETIME NOT NULL, origine ENUM('app','gestionale') NOT NULL DEFAULT 'app',
        metodo ENUM('carta_personale','carta_aziendale','carta_carburante','telepass') NOT NULL, documento ENUM('scontrino','fattura','ricevuta') NOT NULL DEFAULT 'scontrino',
        esercente VARCHAR(120) NOT NULL DEFAULT '', piva VARCHAR(16) NOT NULL DEFAULT '', numero_doc VARCHAR(40) NOT NULL DEFAULT '', importo DECIMAL(10,2) NOT NULL,
        commensali SMALLINT NULL, ospiti VARCHAR(255) NOT NULL DEFAULT '', notti SMALLINT NULL, mezzo_id INT NULL, litri DECIMAL(8,2) NULL, km_mezzo INT NULL, km_percorsi DECIMAL(8,1) NULL,
        lat DECIMAL(10,7) NULL, lon DECIMAL(10,7) NULL, precisione INT NULL, pos_esito ENUM('','coerente','distante','non_verificabile') NOT NULL DEFAULT '', pos_nota VARCHAR(255) NOT NULL DEFAULT '',
        limite DECIMAL(10,2) NULL, eccedenza DECIMAL(10,2) NOT NULL DEFAULT 0, eccedenza_ok TINYINT(1) NOT NULL DEFAULT 0, avvisi VARCHAR(1000) NOT NULL DEFAULT '',
        esito ENUM('da_verificare','ok','chiarimento','rifiutata') NOT NULL DEFAULT 'da_verificare', esito_nota VARCHAR(500) NOT NULL DEFAULT '', esito_il DATETIME NULL, esito_da VARCHAR(60) NOT NULL DEFAULT '',
        risposta VARCHAR(500) NOT NULL DEFAULT '', imponibile TINYINT(1) NOT NULL DEFAULT 0, originale_il DATETIME NULL, originale_da VARCHAR(60) NOT NULL DEFAULT '', uuid CHAR(36) NULL,
        UNIQUE KEY uk_nsr_uuid (uuid), KEY k_nsr_cat (categoria_id), KEY k_nsr_mz (mezzo_id), KEY k_nsr_es (esito),
        CONSTRAINT fk_nsr_riga FOREIGN KEY (md_riga_id) REFERENCES md_righe(id) ON DELETE CASCADE, CONSTRAINT fk_nsr_cat FOREIGN KEY (categoria_id) REFERENCES ns_categorie(id),
        CONSTRAINT fk_nsr_mz FOREIGN KEY (mezzo_id) REFERENCES mezzi(id) ON DELETE SET NULL, CONSTRAINT ck_nsr_imp CHECK (importo > 0), CONSTRAINT ck_nsr_ecc CHECK (eccedenza >= 0)) $T");
    if (!colonna_esiste('md_teste', 'dipendente_id')) $pdo->exec('ALTER TABLE md_teste ADD dipendente_id INT NULL, ADD KEY fk_mdh_dip (dipendente_id), ADD CONSTRAINT fk_mdh_dip FOREIGN KEY (dipendente_id) REFERENCES dipendenti(id)');
    $tipi = (string)$pdo->query("SELECT column_type FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'allegati' AND column_name = 'tipo'")->fetchColumn();
    if ($tipi && !str_contains($tipi, "'ns_spesa'")) $pdo->exec('ALTER TABLE allegati MODIFY tipo ' . substr($tipi, 0, -1) . ",'ns_spesa') NOT NULL");
    foreach ($pdo->query('SELECT DISTINCT azienda_id FROM md_tipi')->fetchAll(PDO::FETCH_COLUMN) as $az) ns_tipo((int)$az);
    $pdo->exec("UPDATE md_tipi SET evadibile_da = CONCAT(evadibile_da, IF(evadibile_da = '', '', ','), 'NS') WHERE codice = 'FF' AND FIND_IN_SET('NS', evadibile_da) = 0");
    foreach ($pdo->query("SELECT id, azienda_id FROM divisioni")->fetchAll() as $d) ns_categorie_base((int)$d['azienda_id'], (int)$d['id'], 'aggiornamento');
}
function ns_tipo(int $az): array
{
    db()->prepare("INSERT IGNORE INTO md_tipi (azienda_id, codice, nome, ciclo, intestatario, causali, valorizzato, evadibile_da, ordine, destinazione) VALUES (?, 'NS', 'Nota spese', 'passivo', '', '', 1, '', 39, '')")->execute([$az]);
    return md_tipo($az, 'NS');
}
/** Categorie iniziali della divisione (se non ne ha), con la voce dell'analitica che si chiama come indicato (se c'è). */
function ns_categorie_base(int $az, int $div, string $chi): void
{
    if ((int)db()->query("SELECT COUNT(*) FROM ns_categorie WHERE divisione_id = $div")->fetchColumn()) return;
    $ins = db()->prepare('INSERT INTO ns_categorie (azienda_id, divisione_id, codice, nome, icona, limite, limite_per, campi, foto_pagamento, tariffa_km, an_vds_id, ordine, creato_da, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)');
    $V = tabella_esiste('an_vds') ? db()->query("SELECT nome, id FROM an_vds WHERE divisione_id = $div AND padre_id IS NOT NULL")->fetchAll(PDO::FETCH_KEY_PAIR) : [];
    foreach (NS_CATEGORIE_BASE as $i => [$c, $n, $ic, $lim, $per, $campi, $pos, $tar, $vds]) $ins->execute([$az, $div, $c, $n, $ic, $lim, $per, $campi, $pos, $tar, $vds ? ($V[$vds] ?? null) : null, ($i + 1) * 10, $chi, $chi]);
}

/** Nota spese aperta (bozza) della persona per il mese della spesa nella divisione: quella esistente o una nuova. */
function ns_doc_mese(int $az, int $div, int $dip, string $data, string $chi): int
{
    $t = ns_tipo($az); $d1 = substr($data, 0, 7) . '-01';
    $st = db()->prepare("SELECT id FROM md_teste WHERE tipo_id = ? AND dipendente_id = ? AND divisione_id = ? AND data = ? AND stato = 'bozza' ORDER BY id LIMIT 1"); $st->execute([$t['id'], $dip, $div, $d1]);
    if ($id = (int)$st->fetchColumn()) return $id;
    $anno = (int)substr($d1, 0, 4); $num = md_numero_nuovo($az, (int)$t['id'], $anno);
    db()->prepare("INSERT INTO md_teste (azienda_id, divisione_id, tipo_id, anno, numero, data, data_fine, stato, dipendente_id, creato_da, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, LAST_DAY(?), 'bozza', ?, ?, UTC_TIMESTAMP(), ?)")
        ->execute([$az, $div, $t['id'], $anno, $num, $d1, $d1, $dip, $chi, $chi]);
    return (int)db()->lastInsertId();
}
function ns_categoria(int $div, int $id): array
{
    $c = db()->query("SELECT * FROM ns_categorie WHERE id = $id AND divisione_id = $div")->fetch(); if (!$c) errore('Tipologia di spesa non valida.');
    return $c;
}
function ns_num($v, string $lab, float $max, int $dec = 2): ?float { if ($v === null || $v === '') return null; $x = str_replace(',', '.', (string)$v); if (!is_numeric($x) || (float)$x < 0 || (float)$x > $max) errore("$lab non valido."); return round((float)$x, $dec); }

/**
 * Registra una spesa (dall'app o dal gestionale). $in: categoriaId, dataSpesa (Y-m-d H:i, ora italiana), metodo, documento, importo, esercente, piva, numeroDoc,
 * descrizione, note, commensali, ospiti, notti, targa|mezzoId, litri, kmMezzo, kmPercorsi, cantiereId, lat, lon, precisione, registrataIl (UTC), uuid. $foto: ['doc' => [file], 'pag' => [file]].
 */
function ns_spesa_salva(int $az, int $div, int $dip, array $in, array $foto, string $chi, string $origine): array
{
    $uuid = strtolower((string)($in['uuid'] ?? '')) ?: null; if ($uuid !== null && !preg_match('/^[0-9a-f-]{36}$/', $uuid)) errore('Spesa non valida.');
    if ($uuid && ($x = db()->query('SELECT md_riga_id FROM ns_righe WHERE uuid = ' . db()->quote($uuid))->fetchColumn())) return ['id' => (int)$x, 'doppia' => true];
    $c = ns_categoria($div, (int)($in['categoriaId'] ?? 0)); if (!(int)$c['attivo']) errore("La tipologia «{$c['nome']}» non è più attiva.");
    $campi = array_filter(explode(',', (string)$c['campi']));
    $ds = trim((string)($in['dataSpesa'] ?? '')); if (!preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}/', $ds) || strtotime($ds) === false) errore('Indica data e ora della spesa.');
    $ds = date('Y-m-d H:i:00', strtotime($ds)); if (strtotime($ds) > time() + 3600 * 3) errore('La data della spesa è nel futuro.');
    if (strtotime($ds) < time() - 120 * 86400) errore('La spesa è di più di 4 mesi fa: chiedi all\'amministrazione.');
    $met = (string)($in['metodo'] ?? ''); if (!isset(NS_METODI[$met])) errore('Scegli come hai pagato (solo pagamenti elettronici).');
    $doc = (string)($in['documento'] ?? 'scontrino'); if (!isset(NS_DOCUMENTI[$doc])) errore('Tipo di documento non valido.');
    $R = ['commensali' => null, 'ospiti' => '', 'notti' => null, 'mezzo_id' => null, 'litri' => null, 'km_mezzo' => null, 'km_percorsi' => null];
    if (in_array('commensali', $campi, true)) { $R['commensali'] = (int)($in['commensali'] ?? 1) ?: 1; if ($R['commensali'] < 1 || $R['commensali'] > 50) errore('Numero di persone non valido.'); }
    if (in_array('ospiti', $campi, true)) $R['ospiti'] = testo($in['ospiti'] ?? '', 255, false, 'Ospiti');
    if (in_array('notti', $campi, true)) { $R['notti'] = (int)($in['notti'] ?? 0); if ($R['notti'] < 1 || $R['notti'] > 60) errore('Indica le notti.'); }
    if (in_array('mezzo', $campi, true)) { $mz = (int)($in['mezzoId'] ?? 0); $tg = strtoupper(preg_replace('/\s+/', '', (string)($in['targa'] ?? '')));
        if (!$mz && $tg !== '') { $st = db()->prepare("SELECT id FROM mezzi WHERE azienda_id = ? AND (REPLACE(UPPER(targa), ' ', '') = ? OR UPPER(codice) = ?) ORDER BY attivo DESC LIMIT 1"); $st->execute([$az, $tg, $tg]); $mz = (int)$st->fetchColumn(); if (!$mz) errore("Targa $tg non trovata tra i mezzi."); }
        if ($mz) { della_azienda('mezzi', $mz, 'Mezzo'); $R['mezzo_id'] = $mz; } elseif ($c['codice'] === 'CAR') errore('Indica la targa del mezzo.'); }
    if (in_array('litri', $campi, true)) $R['litri'] = ns_num($in['litri'] ?? null, 'Litri', 2000);
    if (in_array('km_mezzo', $campi, true)) { $k = ns_num($in['kmMezzo'] ?? null, 'Km del contachilometri', 9999999, 0); $R['km_mezzo'] = $k === null ? null : (int)$k; }
    if (in_array('km_percorsi', $campi, true)) { $R['km_percorsi'] = ns_num($in['kmPercorsi'] ?? null, 'Km percorsi', 5000, 1); if (!$R['km_percorsi']) errore('Indica i km percorsi.'); }
    $imp = $c['tariffa_km'] !== null && $R['km_percorsi'] ? round($R['km_percorsi'] * (float)$c['tariffa_km'], 2) : ns_num($in['importo'] ?? null, 'Importo', 50000);
    if (!$imp) errore('Indica l\'importo.');
    $nf = count($foto['doc'] ?? []); $np = count($foto['pag'] ?? []);
    if ($c['tariffa_km'] === null && !$nf) errore('Fotografa lo scontrino, la fattura o la ricevuta.');
    if ((int)$c['foto_pagamento'] && !$np && $doc !== 'ricevuta') errore('Fotografa anche la ricevuta del pagamento con la carta (POS).');
    $k = (int)($in['cantiereId'] ?? 0) ?: null; if ($k) della_azienda('cantieri', $k, 'Cantiere');
    $lat = app_num($in['lat'] ?? null); $lon = app_num($in['lon'] ?? null); $prec = isset($in['precisione']) && is_numeric($in['precisione']) ? (int)$in['precisione'] : null;
    $reg = trim((string)($in['registrataIl'] ?? '')); $reg = $reg !== '' && strtotime($reg) && strtotime($reg) <= time() + 300 && strtotime($reg) > time() - 30 * 86400 ? gmdate('Y-m-d H:i:s', strtotime($reg)) : gmdate('Y-m-d H:i:s');
    $desc = testo($in['descrizione'] ?? '', 200, false, 'Descrizione'); $es = testo($in['esercente'] ?? '', 120, false, 'Esercente');
    $testa = ns_doc_mese($az, $div, $dip, substr($ds, 0, 10), $chi);
    $vdsP = $c['voce_spesa_id'] ? (int)$c['voce_spesa_id'] : null; $pdc = $c['pdc_id'] ? (int)$c['pdc_id'] : null;
    $adiv = an_div_doc($az, $div); $anv = $adiv ? ($c['an_vds_id'] ? (int)$c['an_vds_id'] : null) : null; $anc = $adiv ? an_cdc_fonte($az, $adiv, 'dipendente', $dip, $chi) : null;
    $ord = (int)db()->query("SELECT COALESCE(MAX(ordine), 0) + 1 FROM md_righe WHERE testa_id = $testa")->fetchColumn();
    db()->prepare('INSERT INTO md_righe (testa_id, ordine, descrizione, um, quantita, prezzo, importo, cantiere_id, note, voce_spesa_id, pdc_id, an_vds_id, an_cdc_id) VALUES (?, ?, ?, ?, 1, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$testa, $ord, mb_substr($c['nome'] . ($es ? ' · ' . $es : '') . ($desc ? ' · ' . $desc : ''), 0, 255), 'spesa', $imp, $imp, $k, testo($in['note'] ?? '', 255, false, 'Note'), $vdsP, $pdc, $anv, $anc]);
    $rid = (int)db()->lastInsertId();
    db()->prepare('INSERT INTO ns_righe (md_riga_id, categoria_id, data_spesa, registrata_il, origine, metodo, documento, esercente, piva, numero_doc, importo, commensali, ospiti, notti, mezzo_id, litri, km_mezzo, km_percorsi, lat, lon, precisione, uuid)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$rid, $c['id'], $ds, $reg, $origine, $met, $doc, $es, mb_substr(preg_replace('/\D/', '', (string)($in['piva'] ?? '')), 0, 16), testo($in['numeroDoc'] ?? '', 40, false, 'Numero del documento'), $imp,
            $R['commensali'], $R['ospiti'], $R['notti'], $R['mezzo_id'], $R['litri'], $R['km_mezzo'], $R['km_percorsi'], $lat, $lon, $prec, $uuid]);
    foreach (['doc' => 'Documento', 'pag' => 'Pagamento'] as $g => $nome) foreach ($foto[$g] ?? [] as $i => $f) ns_foto_salva($az, $div, $rid, $f, $nome . ' ' . ($i + 1), $chi);
    ns_controlla($rid); md_totale($testa);
    return ['id' => $rid, 'testaId' => $testa];
}
/** Foto o PDF della spesa (allegato «ns_spesa»). $f: elemento di $_FILES. */
function ns_foto_salva(int $az, int $div, int $rid, array $f, string $nome, string $chi): void
{
    if (($f['error'] ?? 1) !== UPLOAD_ERR_OK || $f['size'] > 15 * 1024 * 1024) errore('Foto non ricevuta o troppo grande.');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']) ?: ''; $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/heic' => 'heic', 'image/heif' => 'heif', 'application/pdf' => 'pdf'][$mime] ?? null;
    if (!$ext) errore('Il file non è una foto o un PDF.');
    $file = gmdate('Y') . '/' . bin2hex(random_bytes(16)) . '.dat'; @mkdir(cartella_allegati() . '/' . gmdate('Y'), 0775, true);
    if (!(is_uploaded_file($f['tmp_name']) ? move_uploaded_file($f['tmp_name'], cartella_allegati() . '/' . $file) : rename($f['tmp_name'], cartella_allegati() . '/' . $file))) errore('Foto non salvata.', 500);
    db()->prepare("INSERT INTO allegati (tipo, ref_id, nome, file, mime, dimensione, caricato_da, descrizione, azienda_id, divisione_id, creato_da) VALUES ('ns_spesa', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
        ->execute([$rid, "$nome.$ext", $file, $mime, (int)$f['size'], mb_substr($chi, 0, 60), sha1_file(cartella_allegati() . '/' . $file), $az, $div, mb_substr($chi, 0, 60)]);
}
/** Distanza in km tra due punti. */
function ns_km(float $a, float $b, float $c, float $d): float
{
    $r = 6371.0; $x = deg2rad($c - $a); $y = deg2rad($d - $b);
    $h = sin($x / 2) ** 2 + cos(deg2rad($a)) * cos(deg2rad($c)) * sin($y / 2) ** 2;
    return 2 * $r * asin(min(1.0, sqrt($h)));
}
/** Posizione del mezzo all'istante (UTC) dai viaggi di Record: fermo = fine dell'ultimo viaggio prima o inizio del successivo; in viaggio = il punto più vicino tra inizio e fine. */
function ns_pos_mezzo(int $mz, string $utc): ?array
{
    $d = substr($utc, 0, 10); $V = db()->query("SELECT * FROM str_gps WHERE mezzo_id = $mz AND inizio_ts IS NOT NULL AND data BETWEEN DATE_SUB('$d', INTERVAL 1 DAY) AND DATE_ADD('$d', INTERVAL 1 DAY) AND lat_inizio IS NOT NULL ORDER BY inizio_ts")->fetchAll();
    $prima = null; $dopo = null;
    foreach ($V as $v) { if ($v['inizio_ts'] <= $utc && $v['fine_ts'] >= $utc) return ['viaggio' => 1, 'p' => [[(float)$v['lat_inizio'], (float)$v['lon_inizio']], [(float)$v['lat_fine'], (float)$v['lon_fine']]], 'ora' => $v['inizio_ts'], 'targa' => $v['targa']];
        if ($v['fine_ts'] < $utc) $prima = $v; elseif (!$dopo) $dopo = $v; }
    if ($prima && strtotime($utc) - strtotime($prima['fine_ts']) < 12 * 3600) return ['viaggio' => 0, 'p' => [[(float)$prima['lat_fine'], (float)$prima['lon_fine']]], 'ora' => $prima['fine_ts'], 'targa' => $prima['targa']];
    if ($dopo && strtotime($dopo['inizio_ts']) - strtotime($utc) < 12 * 3600) return ['viaggio' => 0, 'p' => [[(float)$dopo['lat_inizio'], (float)$dopo['lon_inizio']]], 'ora' => $dopo['inizio_ts'], 'targa' => $dopo['targa']];
    return null;
}
/** Controlli automatici della spesa: limite ed eccedenza, posizione (mezzo da Record o cantiere), duplicati, ferie, carburante, ritardo nella registrazione. */
function ns_controlla(int $rid): void
{
    $r = db()->query("SELECT n.*, m.testa_id, m.cantiere_id, h.dipendente_id, h.divisione_id, h.azienda_id, c.nome cn, c.limite cl, c.limite_per, c.codice cc FROM ns_righe n JOIN md_righe m ON m.id = n.md_riga_id JOIN md_teste h ON h.id = m.testa_id JOIN ns_categorie c ON c.id = n.categoria_id WHERE n.md_riga_id = $rid")->fetch();
    if (!$r) return;
    $dip = (int)$r['dipendente_id']; $g = substr($r['data_spesa'], 0, 10); $A = []; $f2 = fn($v) => number_format((float)$v, 2, ',', '.');
    // limite
    $lim = null; $ecc = 0.0;
    if ($r['cl'] !== null) { $l = (float)$r['cl'];
        $simili = function (string $w) use ($r, $dip) { return (float)db()->query("SELECT COALESCE(SUM(n.importo), 0) FROM ns_righe n JOIN md_righe m ON m.id = n.md_riga_id JOIN md_teste h ON h.id = m.testa_id
            WHERE h.dipendente_id = $dip AND h.stato <> 'annullato' AND n.categoria_id = {$r['categoria_id']} AND n.md_riga_id < {$r['md_riga_id']} AND n.esito <> 'rifiutata' AND $w")->fetchColumn(); };
        switch ($r['limite_per']) {
            case 'persona': $lim = $l * max(1, (int)$r['commensali']); break;
            case 'notte': $lim = $l * max(1, (int)$r['notti']); break;
            case 'giorno': $lim = max(0, $l - $simili("DATE(n.data_spesa) = '$g'")); break;
            case 'mese': $lim = max(0, $l - $simili("DATE_FORMAT(n.data_spesa, '%Y-%m') = '" . substr($g, 0, 7) . "'")); break;
            default: $lim = $l; }
        $ecc = max(0, round((float)$r['importo'] - $lim, 2));
        if ($ecc > 0) $A[] = "Oltre il limite di {$r['cn']} (" . $f2($l) . ' € ' . NS_LIMITE_PER[$r['limite_per']] . "): eccedenza " . $f2($ecc) . ' €'; }
    // posizione al momento della registrazione
    $pe = ''; $pn = '';
    if ($r['lat'] !== null && $r['lon'] !== null) {
        $mz = $r['mezzo_id'] ? (int)$r['mezzo_id'] : (int)db()->query("SELECT mezzo_id FROM str_gps WHERE dipendente_id = $dip AND data = '" . substr($r['registrata_il'], 0, 10) . "' AND mezzo_id IS NOT NULL ORDER BY ABS(TIMESTAMPDIFF(MINUTE, inizio_ts, '{$r['registrata_il']}')) LIMIT 1")->fetchColumn();
        $P = $mz ? ns_pos_mezzo($mz, $r['registrata_il']) : null;
        if ($P) { $d = min(array_map(fn($p) => ns_km((float)$r['lat'], (float)$r['lon'], $p[0], $p[1]), $P['p']));
            $pe = $d <= NS_DISTANZA_KM ? 'coerente' : 'distante'; $pn = sprintf('A %s km dal mezzo %s (Record, %s%s)', number_format($d, 1, ',', '.'), $P['targa'], $P['viaggio'] ? 'in viaggio alle ' : 'fermo alle ', pr_locale($P['ora'], 'H:i')); }
        else { $K = $r['cantiere_id'] ? [(int)$r['cantiere_id']] : array_column(function_exists('sq_cantieri_programmati') ? sq_cantieri_programmati($dip, substr($r['registrata_il'], 0, 10)) : [], 'id'); $best = null;
            foreach ($K as $k) { $x = db()->query("SELECT codice, latitudine, longitudine FROM cantieri WHERE id = $k AND latitudine IS NOT NULL")->fetch(); if (!$x) continue;
                $d = ns_km((float)$r['lat'], (float)$r['lon'], (float)$x['latitudine'], (float)$x['longitudine']); if (!$best || $d < $best[0]) $best = [$d, $x['codice']]; }
            if ($best) { $pe = $best[0] <= NS_DISTANZA_KM * 5 ? 'coerente' : 'distante'; $pn = sprintf('A %s km dal cantiere %s (nessun viaggio del mezzo in Record)', number_format($best[0], 1, ',', '.'), $best[1]); }
            else { $pe = 'non_verificabile'; $pn = 'Nessun mezzo con viaggi in Record né cantiere con coordinate'; } }
        if ($pe === 'distante') $A[] = 'Posizione distante: ' . $pn;
    } elseif ($r['origine'] === 'app') { $pe = 'non_verificabile'; $pn = 'Posizione non disponibile sul telefono'; }
    // duplicati: stessa foto o stesso importo e giorno dallo stesso esercente o numero
    $dup = db()->query("SELECT COUNT(*) FROM ns_righe n JOIN md_righe m ON m.id = n.md_riga_id JOIN md_teste h ON h.id = m.testa_id WHERE n.md_riga_id <> $rid AND h.stato <> 'annullato' AND n.esito <> 'rifiutata'
        AND ((n.importo = {$r['importo']} AND DATE(n.data_spesa) = '$g' AND (h.dipendente_id = $dip OR (n.piva <> '' AND n.piva = " . db()->quote($r['piva']) . ") OR (n.numero_doc <> '' AND n.numero_doc = " . db()->quote($r['numero_doc']) . ")))
        OR EXISTS (SELECT 1 FROM allegati a JOIN allegati b ON b.descrizione = a.descrizione AND b.descrizione <> '' WHERE a.tipo = 'ns_spesa' AND a.ref_id = n.md_riga_id AND b.tipo = 'ns_spesa' AND b.ref_id = $rid))")->fetchColumn();
    if ($dup) $A[] = 'Possibile doppione: c\'è un\'altra spesa con lo stesso importo e giorno o la stessa foto';
    // ferie
    if (db()->query("SELECT 1 FROM v_pers_ferie f JOIN pers_ferie_giorni d ON d.ferie_id = f.id WHERE f.dipendente_id = $dip AND f.stato = 'autorizzata' AND d.tipo = 'ferie' AND d.data = '$g' LIMIT 1")->fetchColumn()) $A[] = 'Il giorno della spesa la persona è in ferie';
    // carburante: rifornimento dalla cisterna lo stesso giorno, km del contachilometri lontani da Record
    if ($r['mezzo_id'] && $r['cc'] === 'CAR') {
        if (db()->query("SELECT 1 FROM gas_movimenti WHERE mezzo_id = {$r['mezzo_id']} AND tipo = 'erogazione' AND data = '$g' LIMIT 1")->fetchColumn()) $A[] = 'Lo stesso giorno il mezzo ha fatto gasolio da una cisterna aziendale';
        if ($r['km_mezzo'] !== null && ($kr = db()->query("SELECT km_fine FROM str_gps WHERE mezzo_id = {$r['mezzo_id']} AND km_fine IS NOT NULL AND data <= '$g' ORDER BY data DESC, fine_ts DESC LIMIT 1")->fetchColumn()) && abs((float)$kr - (int)$r['km_mezzo']) > 100)
            $A[] = 'Km del contachilometri lontani da Record (' . number_format((float)$kr, 0, ',', '.') . ' km)'; }
    // registrata tardi
    $rit = (strtotime($r['registrata_il'] . ' UTC') - strtotime($r['data_spesa'])) / 86400; if ($rit > 2) $A[] = sprintf('Registrata %d giorni dopo la spesa', (int)$rit);
    if ($r['documento'] === 'fattura') $A[] = 'Fattura intestata all\'azienda: da registrare come fattura del fornitore';
    db()->prepare('UPDATE ns_righe SET limite = ?, eccedenza = ?, avvisi = ?, pos_esito = ?, pos_nota = ? WHERE md_riga_id = ?')->execute([$lim, $ecc, mb_substr(implode('|', $A), 0, 1000), $pe, mb_substr($pn, 0, 255), $rid]);
    ns_costo($rid);
}
/** Costo e rimborso della riga dopo la verifica: costo = importo (rifiutata 0; carta personale senza eccedenza approvata: importo − eccedenza). */
function ns_costo(int $rid): void
{
    $n = db()->query("SELECT * FROM ns_righe WHERE md_riga_id = $rid")->fetch(); if (!$n) return;
    $c = $n['esito'] === 'rifiutata' ? 0.0 : ((float)$n['importo'] - ((int)$n['eccedenza_ok'] ? 0.0 : (float)$n['eccedenza']));
    db()->prepare('UPDATE md_righe SET prezzo = ?, importo = ? WHERE id = ?')->execute([$c, $c, $rid]);
}
/** Rimborso in busta della riga: solo le spese con la carta personale, approvate, al netto dell'eccedenza non approvata. */
function ns_rimborso(array $n): float { return $n['metodo'] === 'carta_personale' && $n['esito'] === 'ok' ? round((float)$n['importo'] - ((int)$n['eccedenza_ok'] ? 0.0 : (float)$n['eccedenza']), 2) : 0.0; }
/** Utenti che gestiscono le note spese nella divisione (permesso note_spese M), per le notifiche. */
function ns_amministrazione(int $div): array
{
    $P = permessi_div($div); $o = [];
    foreach (db()->query("SELECT a.utente_id, a.ruolo FROM utenti_accessi a JOIN utenti u ON u.id = a.utente_id WHERE a.divisione_id = $div AND u.attivo = 1") as $x) if (($P[$x['ruolo']]['note_spese'] ?? 'N') === 'M') $o[] = (int)$x['utente_id'];
    return array_values(array_unique($o));
}
function ns_notifica(array $utenti, int $az, int $div, string $link, string $testo): void
{
    $ins = db()->prepare('INSERT INTO notifiche (utente_id, ts, azienda_id, divisione_id, link, testo) VALUES (?, UTC_TIMESTAMP(), ?, ?, ?, ?)');
    foreach (array_unique(array_filter($utenti)) as $u) $ins->execute([$u, $az, $div, $link, mb_substr($testo, 0, 500)]);
}
/** Righe della nota spese per il browser e per l'app. */
function ns_righe_json(int $testa, bool $foto = true): array
{
    $R = db()->query("SELECT n.*, m.cantiere_id, m.descrizione mdesc, m.note mnote, m.importo costo, m.an_cdc_id, m.qta_evasa, c.nome cn, c.icona ci, c.codice cc, mz.targa, k.codice kc,
        (SELECT GROUP_CONCAT(CONCAT(f.id, ':', f.nome) ORDER BY f.id SEPARATOR '|') FROM allegati f WHERE f.tipo = 'ns_spesa' AND f.ref_id = n.md_riga_id) foto,
        (SELECT CONCAT(th.codice, ' ', h2.anno, '/', h2.numero, '|', h2.id) FROM md_righe f2 JOIN md_teste h2 ON h2.id = f2.testa_id JOIN md_tipi th ON th.id = h2.tipo_id WHERE f2.origine_riga_id = n.md_riga_id AND h2.stato <> 'annullato' LIMIT 1) ff
        FROM ns_righe n JOIN md_righe m ON m.id = n.md_riga_id JOIN ns_categorie c ON c.id = n.categoria_id LEFT JOIN mezzi mz ON mz.id = n.mezzo_id LEFT JOIN cantieri k ON k.id = m.cantiere_id WHERE m.testa_id = $testa ORDER BY n.data_spesa, n.md_riga_id")->fetchAll();
    return array_map(function ($n) use ($foto) { $F = []; foreach (array_filter(explode('|', (string)$n['foto'])) as $x) { [$i, $nm] = explode(':', $x, 2); $F[] = ['id' => (int)$i, 'nome' => $nm]; }
        $ff = $n['ff'] ? explode('|', $n['ff']) : null;
        return ['id' => (int)$n['md_riga_id'], 'categoriaId' => (int)$n['categoria_id'], 'categoria' => $n['cn'], 'icona' => $n['ci'], 'codiceCat' => $n['cc'], 'dataSpesa' => $n['data_spesa'], 'registrataIl' => $n['registrata_il'], 'origine' => $n['origine'],
            'metodo' => $n['metodo'], 'documento' => $n['documento'], 'esercente' => $n['esercente'], 'piva' => $n['piva'], 'numeroDoc' => $n['numero_doc'], 'importo' => (float)$n['importo'], 'costo' => (float)$n['costo'],
            'rimborso' => ns_rimborso($n), 'descrizione' => $n['mdesc'], 'note' => $n['mnote'], 'commensali' => $n['commensali'] === null ? null : (int)$n['commensali'], 'ospiti' => $n['ospiti'], 'notti' => $n['notti'] === null ? null : (int)$n['notti'],
            'mezzoId' => (int)($n['mezzo_id'] ?? 0), 'targa' => $n['targa'] ?? '', 'litri' => $n['litri'] === null ? null : (float)$n['litri'], 'kmMezzo' => $n['km_mezzo'] === null ? null : (int)$n['km_mezzo'], 'kmPercorsi' => $n['km_percorsi'] === null ? null : (float)$n['km_percorsi'],
            'cantiereId' => (int)($n['cantiere_id'] ?? 0), 'cantiere' => $n['kc'] ?? '', 'cdc' => $n['an_cdc_id'] ? an_cdc_etichetta((int)$n['an_cdc_id']) : '', 'cdcCantiere' => $n['an_cdc_id'] && db()->query('SELECT t.fonte FROM an_cdc c JOIN an_cdc_tipi t ON t.id = c.tipo_id WHERE c.id = ' . (int)$n['an_cdc_id'])->fetchColumn() === 'cantiere' ? 1 : 0,
            'lat' => $n['lat'] === null ? null : (float)$n['lat'], 'lon' => $n['lon'] === null ? null : (float)$n['lon'], 'precisione' => $n['precisione'] === null ? null : (int)$n['precisione'], 'posEsito' => $n['pos_esito'], 'posNota' => $n['pos_nota'],
            'limite' => $n['limite'] === null ? null : (float)$n['limite'], 'eccedenza' => (float)$n['eccedenza'], 'eccedenzaOk' => (int)$n['eccedenza_ok'], 'avvisi' => array_values(array_filter(explode('|', (string)$n['avvisi']))),
            'esito' => $n['esito'], 'esitoNota' => $n['esito_nota'], 'esitoIl' => $n['esito_il'], 'esitoDa' => $n['esito_da'], 'risposta' => $n['risposta'], 'imponibile' => (int)$n['imponibile'],
            'originaleIl' => $n['originale_il'], 'originaleDa' => $n['originale_da'], 'fattura' => $ff ? ['numero' => $ff[0], 'id' => (int)$ff[1]] : null, 'foto' => $foto ? $F : count($F)]; }, $R);
}
/** Categorie della divisione per il browser e l'app. */
function ns_categorie_json(int $div): array
{
    return array_map(fn($c) => ['id' => (int)$c['id'], 'codice' => $c['codice'], 'nome' => $c['nome'], 'icona' => $c['icona'], 'limite' => $c['limite'] === null ? null : (float)$c['limite'], 'limitePer' => $c['limite_per'],
        'campi' => array_values(array_filter(explode(',', (string)$c['campi']))), 'fotoPagamento' => (int)$c['foto_pagamento'], 'tariffaKm' => $c['tariffa_km'] === null ? null : (float)$c['tariffa_km'],
        'pdcId' => (int)($c['pdc_id'] ?? 0), 'voceSpesaId' => (int)($c['voce_spesa_id'] ?? 0), 'anVdsId' => (int)($c['an_vds_id'] ?? 0), 'note' => $c['note'], 'ordine' => (int)$c['ordine'], 'attivo' => (int)$c['attivo']],
        db()->query("SELECT * FROM ns_categorie WHERE divisione_id = $div ORDER BY ordine, nome")->fetchAll());
}
function ns_mese_txt(string $d): string { $M = ['', 'gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre']; return $M[(int)substr($d, 5, 2)] . ' ' . substr($d, 0, 4); }
function ns_doc_rimborso(int $id): float
{
    $t = 0.0; foreach (db()->query("SELECT n.* FROM ns_righe n JOIN md_righe m ON m.id = n.md_riga_id WHERE m.testa_id = $id") as $n) $t += ns_rimborso($n); return round($t, 2);
}
/** Invio all'amministrazione: la nota passa «in autorizzazione» (si possono ancora verificare le spese); notifica a chi gestisce le note spese. */
function ns_invia(array $h, string $chi): void
{
    if ($h['stato'] !== 'bozza') errore('La nota spese è già inviata.');
    if (!(int)db()->query("SELECT COUNT(*) FROM md_righe WHERE testa_id = {$h['id']}")->fetchColumn()) errore('La nota spese non ha spese.');
    db()->prepare("UPDATE md_teste SET stato = 'in_autorizzazione', aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?")->execute([$chi, $h['id']]);
    $nome = $h['dn'] ?? (string)db()->query("SELECT CONCAT(cognome, ' ', nome) FROM dipendenti WHERE id = " . (int)$h['dipendente_id'])->fetchColumn();
    ns_notifica(ns_amministrazione((int)$h['divisione_id']), (int)$h['azienda_id'], (int)$h['divisione_id'], '#notespese/' . $h['id'], "Nota spese di $nome (" . ns_mese_txt($h['data']) . ') inviata: ' . number_format((float)$h['totale'], 2, ',', '.') . ' €.');
}
