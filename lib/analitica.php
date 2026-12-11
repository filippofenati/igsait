<?php
/**
 * Contabilità analitica del gestionale (v218), per azienda e divisione (per ora Strade). Parallela e distinta da VdS, centri di costo
 * e conti importati da Project, che restano solo per passare i documenti a Project.
 * - an_vds: piano delle voci di spesa a due livelli (gruppo → voce); si imputa solo sulle voci; natura costo o ricavo.
 * - an_cdc_tipi: tipi di centro di costo (cantiere, mezzo, persona, cisterna…) con gestione (diretto, ribaltato sui cantieri,
 *   generale = bilancio d'area), driver del ribalto e anagrafica di origine (fonte).
 * - an_cdc: centri di costo. Quelli con fonte puntano all'anagrafica (ref_id) e si creano da soli la prima volta che si usano;
 *   quelli senza fonte (sedi, generale, gare) hanno codice e nome propri. area_id = area di bilancio (per quelli con fonte,
 *   se vuota vale l'area dell'anagrafica).
 * - an_vds_tipi: tipi di centro di costo ammessi per la voce (nessuno = tutti; uno solo = proposto).
 * - Default: articoli_divisioni.an_vds_id (voce dell'articolo nella divisione); sulle righe dei documenti md_righe.an_vds_id e an_cdc_id
 *   (proposti dall'articolo e dal cantiere della riga).
 */
declare(strict_types=1);

const AN_GESTIONI = ['diretto' => 'Diretto', 'ribalto' => 'Ribaltato sui cantieri', 'generale' => 'Generale (bilancio d\'area)'];
const AN_DRIVER = ['' => '—', 'km' => 'Km', 'ore' => 'Ore', 'manuale' => 'Percentuali indicate a mano'];
const AN_FONTI = ['' => 'Nessuna: centri con codice e nome propri', 'cantiere' => 'Cantieri', 'mezzo' => 'Mezzi', 'attrezzatura' => 'Attrezzature',
    'dipendente' => 'Dipendenti', 'cisterna' => 'Cisterne del gasolio', 'alloggio' => 'Alloggi'];
const AN_NATURE = ['costo' => 'Costo', 'ricavo' => 'Ricavo'];

/** v218 (schema 138): tabelle dell'analitica, voce di spesa sull'articolo per divisione, VdS e centro di costo sulle righe; piano iniziale dello stradale. */
function analitica_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS an_cdc_tipi (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, divisione_id INT NOT NULL, codice VARCHAR(10) NOT NULL, nome VARCHAR(100) NOT NULL,
        gestione ENUM('diretto','ribalto','generale') NOT NULL DEFAULT 'diretto', driver ENUM('','km','ore','manuale') NOT NULL DEFAULT '', fonte ENUM('','cantiere','mezzo','attrezzatura','dipendente','cisterna','alloggio') NOT NULL DEFAULT '',
        note VARCHAR(500) NOT NULL DEFAULT '', ordine INT NOT NULL DEFAULT 0, attivo TINYINT(1) NOT NULL DEFAULT 1,
        creato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, creato_da VARCHAR(60) NOT NULL DEFAULT '', aggiornato DATETIME NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
        UNIQUE KEY uk_anct (azienda_id, divisione_id, codice), KEY k_anct_div (divisione_id),
        CONSTRAINT fk_anct_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_anct_div FOREIGN KEY (divisione_id) REFERENCES divisioni(id) ON DELETE CASCADE,
        CONSTRAINT ck_anct_att CHECK (attivo IN (0, 1))) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS an_vds (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, divisione_id INT NOT NULL, padre_id INT NULL, codice VARCHAR(20) NOT NULL, nome VARCHAR(200) NOT NULL,
        natura ENUM('costo','ricavo') NOT NULL, note VARCHAR(500) NOT NULL DEFAULT '', ordine INT NOT NULL DEFAULT 0, attivo TINYINT(1) NOT NULL DEFAULT 1,
        creato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, creato_da VARCHAR(60) NOT NULL DEFAULT '', aggiornato DATETIME NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
        UNIQUE KEY uk_anv (azienda_id, divisione_id, codice), KEY k_anv_p (padre_id), KEY k_anv_div (divisione_id),
        CONSTRAINT fk_anv_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_anv_div FOREIGN KEY (divisione_id) REFERENCES divisioni(id) ON DELETE CASCADE,
        CONSTRAINT fk_anv_p FOREIGN KEY (padre_id) REFERENCES an_vds(id), CONSTRAINT ck_anv_att CHECK (attivo IN (0, 1))) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS an_vds_tipi (vds_id INT NOT NULL, tipo_id INT NOT NULL, PRIMARY KEY (vds_id, tipo_id), KEY k_anvt_t (tipo_id),
        CONSTRAINT fk_anvt_v FOREIGN KEY (vds_id) REFERENCES an_vds(id) ON DELETE CASCADE, CONSTRAINT fk_anvt_t FOREIGN KEY (tipo_id) REFERENCES an_cdc_tipi(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS an_cdc (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, divisione_id INT NOT NULL, tipo_id INT NOT NULL, ref_id INT NULL,
        codice VARCHAR(40) NULL, nome VARCHAR(200) NULL, area_id INT NULL, note VARCHAR(500) NOT NULL DEFAULT '', attivo TINYINT(1) NOT NULL DEFAULT 1,
        creato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, creato_da VARCHAR(60) NOT NULL DEFAULT '', aggiornato DATETIME NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
        UNIQUE KEY uk_ancr (tipo_id, ref_id), UNIQUE KEY uk_ancc (azienda_id, divisione_id, codice), KEY k_anc_area (area_id), KEY k_anc_div (divisione_id),
        CONSTRAINT fk_anc_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_anc_div FOREIGN KEY (divisione_id) REFERENCES divisioni(id) ON DELETE CASCADE,
        CONSTRAINT fk_anc_t FOREIGN KEY (tipo_id) REFERENCES an_cdc_tipi(id), CONSTRAINT fk_anc_area FOREIGN KEY (area_id) REFERENCES aree(id) ON DELETE SET NULL,
        CONSTRAINT ck_anc_att CHECK (attivo IN (0, 1)), CONSTRAINT ck_anc_rif CHECK ((ref_id IS NULL) = (codice IS NOT NULL AND nome IS NOT NULL))) $T");
    if (!colonna_esiste('articoli_divisioni', 'an_vds_id')) $pdo->exec('ALTER TABLE articoli_divisioni ADD an_vds_id INT NULL, ADD KEY k_ard_vds (an_vds_id), ADD CONSTRAINT fk_ard_vds FOREIGN KEY (an_vds_id) REFERENCES an_vds(id) ON DELETE SET NULL');
    if (!colonna_esiste('md_righe', 'an_vds_id')) $pdo->exec('ALTER TABLE md_righe ADD an_vds_id INT NULL, ADD an_cdc_id INT NULL, ADD KEY k_mdr_anv (an_vds_id), ADD KEY k_mdr_anc (an_cdc_id),
        ADD CONSTRAINT fk_mdr_anv FOREIGN KEY (an_vds_id) REFERENCES an_vds(id), ADD CONSTRAINT fk_mdr_anc FOREIGN KEY (an_cdc_id) REFERENCES an_cdc(id)');
    // menu personalizzato: la nuova voce va accanto ai costi orari, dove l'amministratore li ha spostati
    $pdo->exec("INSERT IGNORE INTO menu_cfg (azienda_id, divisione_id, chiave, etichetta, padre, ordine, nascosta, aggiornato, aggiornato_da) SELECT azienda_id, divisione_id, 'stranalitica', '', padre, COALESCE(ordine, 0) + 5, 0, UTC_TIMESTAMP(), 'aggiornamento' FROM menu_cfg WHERE chiave = 'strtariffe' AND padre IS NOT NULL AND padre <> 'g:costi'");
    foreach ($pdo->query("SELECT id, azienda_id FROM divisioni WHERE codice = 'strade'")->fetchAll() as $d) an_piano_base($pdo, (int)$d['azienda_id'], (int)$d['id'], 'aggiornamento');
}

/** Piano iniziale (lib/modelli/analitica_strade.json, dal file di Filippo) se la divisione non ha ancora voci né tipi. */
function an_piano_base(PDO $pdo, int $az, int $div, string $chi): void
{
    if ((int)$pdo->query("SELECT COUNT(*) FROM an_vds WHERE divisione_id = $div")->fetchColumn() || (int)$pdo->query("SELECT COUNT(*) FROM an_cdc_tipi WHERE divisione_id = $div")->fetchColumn()) return;
    $B = json_decode((string)file_get_contents(__DIR__ . '/modelli/analitica_strade.json'), true); if (!$B) return;
    $T = [];
    $insT = $pdo->prepare('INSERT INTO an_cdc_tipi (azienda_id, divisione_id, codice, nome, gestione, driver, fonte, note, ordine, creato_da, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)');
    foreach ($B['tipi'] as $t) { $insT->execute([$az, $div, $t['codice'], $t['nome'], $t['gestione'], $t['driver'], $t['fonte'], mb_substr($t['note'], 0, 500), $t['ordine'], $chi, $chi]); $T[$t['codice']] = (int)$pdo->lastInsertId(); }
    $insV = $pdo->prepare('INSERT INTO an_vds (azienda_id, divisione_id, padre_id, codice, nome, natura, note, ordine, creato_da, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)');
    $insVT = $pdo->prepare('INSERT INTO an_vds_tipi (vds_id, tipo_id) VALUES (?, ?)');
    foreach (array_values($B['vds']) as $gi => $g) {
        $gc = sprintf('%02d', $gi + 1); $insV->execute([$az, $div, null, $gc, $g['nome'], $g['natura'], '', $gi + 1, $chi, $chi]); $gid = (int)$pdo->lastInsertId();
        foreach (array_values($g['voci']) as $vi => $v) { $insV->execute([$az, $div, $gid, $gc . '.' . sprintf('%02d', $vi + 1), $v['nome'], $g['natura'], mb_substr($v['note'], 0, 500), $vi + 1, $chi, $chi]); $vid = (int)$pdo->lastInsertId();
            foreach ($v['tipi'] as $tc) if (isset($T[$tc])) $insVT->execute([$vid, $T[$tc]]); }
    }
    $insC = $pdo->prepare('INSERT INTO an_cdc (azienda_id, divisione_id, tipo_id, codice, nome, creato_da, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)');
    foreach ($B['cdc'] as $c) if (isset($T[$c['tipo']])) $insC->execute([$az, $div, $T[$c['tipo']], $c['codice'], $c['nome'], $chi, $chi]);
}

/** Divisione dell'analitica di un documento: la sua divisione, o (documenti senza divisione = stradale) la divisione Strade dell'azienda; null = nessuna analitica (Facility, per ora). */
function an_div_doc(int $az, ?int $divisione): ?int
{
    static $c = [];
    $k = $az . '|' . (int)$divisione; if (array_key_exists($k, $c)) return $c[$k];
    $d = $divisione ? db()->query("SELECT id, codice FROM divisioni WHERE id = $divisione")->fetch() : db()->query("SELECT id, codice FROM divisioni WHERE azienda_id = $az AND codice = 'strade'")->fetch();
    return $c[$k] = $d && $d['codice'] === 'strade' ? (int)$d['id'] : null;
}
/** Divisione corrente se ha l'analitica (Strade), altrimenti null. */
function an_div(): ?int { $d = divisione_corrente(); return $d && $d['codice'] === 'strade' ? (int)$d['id'] : null; }

/** Nome del centro di costo (alias c del centro, t del tipo): dall'anagrafica di origine o il proprio. */
function an_cdc_nome_sql(string $c = 'c', string $t = 't'): string
{
    return "CASE $t.fonte WHEN 'cantiere' THEN (SELECT CONCAT(x.codice, ' · ', x.descrizione) FROM cantieri x WHERE x.id = $c.ref_id)
        WHEN 'mezzo' THEN (SELECT CONCAT(COALESCE(NULLIF(x.targa, ''), x.codice), ' · ', x.descrizione) FROM mezzi x WHERE x.id = $c.ref_id)
        WHEN 'attrezzatura' THEN (SELECT CONCAT(x.codice, ' · ', x.descrizione) FROM attrezzature x WHERE x.id = $c.ref_id)
        WHEN 'dipendente' THEN (SELECT CONCAT(x.cognome, ' ', x.nome) FROM dipendenti x WHERE x.id = $c.ref_id)
        WHEN 'cisterna' THEN (SELECT CONCAT(x.codice, ' · ', x.nome) FROM gas_cisterne x WHERE x.id = $c.ref_id)
        WHEN 'alloggio' THEN (SELECT x.nome FROM str_alloggi x WHERE x.id = $c.ref_id) ELSE CONCAT($c.codice, ' · ', $c.nome) END";
}
/** Area di bilancio del centro: la propria o quella dell'anagrafica. */
function an_cdc_area_sql(string $c = 'c', string $t = 't'): string
{
    return "COALESCE($c.area_id, CASE $t.fonte WHEN 'cantiere' THEN (SELECT x.area_id FROM cantieri x WHERE x.id = $c.ref_id) WHEN 'mezzo' THEN (SELECT x.area_id FROM mezzi x WHERE x.id = $c.ref_id)
        WHEN 'attrezzatura' THEN (SELECT x.area_id FROM attrezzature x WHERE x.id = $c.ref_id) WHEN 'dipendente' THEN (SELECT x.area_id FROM v_dipendenti_strade x WHERE x.id = $c.ref_id LIMIT 1) END)";
}

/** Anagrafiche candidate per un tipo con fonte (id, etichetta, attivo), cercate per testo. */
function an_fonte_cerca(int $az, int $div, string $fonte, string $q, int $lim = 15): array
{
    $like = '%' . $q . '%'; $W = $q === '' ? '1=1' : null;
    switch ($fonte) {
        case 'cantiere': $sql = "SELECT id, CONCAT(codice, ' · ', descrizione) n, attivo a FROM cantieri WHERE azienda_id = $az AND divisione_id = $div AND " . ($W ?? '(codice LIKE ? OR descrizione LIKE ? OR codice_committente LIKE ?)') . ' ORDER BY attivo DESC, codice DESC'; break;
        case 'mezzo': $sql = "SELECT id, CONCAT(COALESCE(NULLIF(targa, ''), codice), ' · ', descrizione) n, attivo a FROM mezzi m WHERE azienda_id = $az AND " . in_div('mezzi', 'm', $div) . ' AND ' . ($W ?? '(codice LIKE ? OR targa LIKE ? OR descrizione LIKE ?)') . ' ORDER BY attivo DESC, targa'; break;
        case 'attrezzatura': $sql = "SELECT id, CONCAT(codice, ' · ', descrizione) n, attivo a FROM attrezzature m WHERE azienda_id = $az AND " . in_div('attrezzature', 'm', $div) . ' AND ' . ($W ?? '(codice LIKE ? OR descrizione LIKE ? OR matricola LIKE ?)') . ' ORDER BY attivo DESC, codice'; break;
        case 'dipendente': $sql = "SELECT id, CONCAT(cognome, ' ', nome) n, stato = 'in_forza' a FROM v_dipendenti_strade WHERE azienda_id = $az AND " . ($W ?? "(CONCAT(cognome, ' ', nome) LIKE ? OR codice_fiscale LIKE ?)") . ' ORDER BY a DESC, cognome, nome'; break;
        case 'cisterna': $sql = "SELECT id, CONCAT(codice, ' · ', nome) n, attiva a FROM gas_cisterne WHERE azienda_id = $az AND " . ($W ?? '(codice LIKE ? OR nome LIKE ?)') . ' ORDER BY attiva DESC, codice'; break;
        case 'alloggio': $sql = "SELECT id, nome n, attivo a FROM str_alloggi WHERE azienda_id = $az AND " . ($W ?? '(nome LIKE ? OR indirizzo LIKE ?)') . ' ORDER BY attivo DESC, nome'; break;
        default: return [];
    }
    $st = db()->prepare($sql . " LIMIT $lim"); $st->execute($W ? [] : array_fill(0, substr_count($sql, '?'), $like));
    return $st->fetchAll();
}
/** Esiste l'anagrafica $ref della fonte nell'azienda? */
function an_fonte_esiste(int $az, string $fonte, int $ref): bool
{
    $tab = ['cantiere' => 'cantieri', 'mezzo' => 'mezzi', 'attrezzatura' => 'attrezzature', 'dipendente' => 'dipendenti', 'cisterna' => 'gas_cisterne', 'alloggio' => 'str_alloggi'][$fonte] ?? null;
    return $tab && (bool)db()->query("SELECT 1 FROM $tab WHERE id = $ref AND azienda_id = $az")->fetchColumn();
}

/** Centro di costo di un'anagrafica (creato la prima volta). */
function an_cdc_di(int $az, int $div, int $tipo, int $ref, string $chi): int
{
    $t = db()->query("SELECT * FROM an_cdc_tipi WHERE id = $tipo AND azienda_id = $az AND divisione_id = $div")->fetch();
    if (!$t || $t['fonte'] === '') errore('Tipo di centro di costo non valido.');
    if (!an_fonte_esiste($az, $t['fonte'], $ref)) errore('Anagrafica del centro di costo non trovata.');
    $id = db()->query("SELECT id FROM an_cdc WHERE tipo_id = $tipo AND ref_id = $ref")->fetchColumn(); if ($id) return (int)$id;
    db()->prepare('INSERT IGNORE INTO an_cdc (azienda_id, divisione_id, tipo_id, ref_id, creato_da, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)')->execute([$az, $div, $tipo, $ref, $chi, $chi]);
    return (int)db()->query("SELECT id FROM an_cdc WHERE tipo_id = $tipo AND ref_id = $ref")->fetchColumn();
}
/** Centro di costo del cantiere (tipo con fonte «cantiere» della divisione), creato se serve; null se la divisione non ha quel tipo. */
function an_cdc_cantiere(int $az, int $div, int $k, string $chi): ?int
{
    $t = (int)db()->query("SELECT id FROM an_cdc_tipi WHERE azienda_id = $az AND divisione_id = $div AND fonte = 'cantiere' AND attivo = 1 ORDER BY ordine LIMIT 1")->fetchColumn();
    return $t && db()->query("SELECT 1 FROM cantieri WHERE id = $k AND azienda_id = $az AND divisione_id = $div")->fetchColumn() ? an_cdc_di($az, $div, $t, $k, $chi) : null;
}
/** Centro di costo di un'anagrafica cercando il tipo attivo con quella fonte (dipendente, mezzo…); null se la divisione non ha il tipo. */
function an_cdc_fonte(int $az, int $div, string $fonte, int $ref, string $chi): ?int
{
    $t = (int)db()->query("SELECT id FROM an_cdc_tipi WHERE azienda_id = $az AND divisione_id = $div AND fonte = " . db()->quote($fonte) . " AND attivo = 1 ORDER BY ordine LIMIT 1")->fetchColumn();
    return $t && $ref && an_fonte_esiste($az, $fonte, $ref) ? an_cdc_di($az, $div, $t, $ref, $chi) : null;
}
/** Tipi ammessi dalla voce (vuoto = tutti). */
function an_vds_tipi(int $vds): array { return array_map('intval', db()->query("SELECT tipo_id FROM an_vds_tipi WHERE vds_id = $vds")->fetchAll(PDO::FETCH_COLUMN)); }

/**
 * Controlla e completa VdS e centro di costo analitici delle righe di un documento (prima della scrittura):
 * voce = quella indicata o quella dell'articolo nella divisione; centro = quello indicato o, se la voce ammette i cantieri, il cantiere della riga.
 * Errore se la voce non è della divisione, è un gruppo, non è attiva, ha la natura sbagliata per il ciclo, o se il centro non è di un tipo ammesso.
 */
function an_righe_completa(int $az, ?int $divDoc, string $ciclo, array &$R, string $chi, bool $controlla = true): void
{
    $div = an_div_doc($az, $divDoc);
    if (!$div) { foreach ($R as &$r) { $r['an_vds_id'] = null; $r['an_cdc_id'] = null; } unset($r); return; }
    $nat = $ciclo === 'attivo' ? 'ricavo' : ($ciclo === 'passivo' ? 'costo' : null);
    foreach ($R as $i => &$r) {
        $n = 'Riga ' . ($i + 1);
        $v = (int)($r['an_vds_id'] ?? 0) ?: null;
        if (!$v && !empty($r['articolo_id'])) $v = (int)db()->query('SELECT an_vds_id FROM articoli_divisioni WHERE articolo_id = ' . (int)$r['articolo_id'] . " AND divisione_id = $div")->fetchColumn() ?: null;
        if ($v) { $x = db()->query("SELECT * FROM an_vds WHERE id = $v AND azienda_id = $az AND divisione_id = $div")->fetch();
            if (!$x) { if ($controlla) errore("$n: voce di spesa analitica non valida."); $v = null; }
            elseif ($controlla && $x['padre_id'] === null) errore("$n: «{$x['nome']}» è un gruppo, scegli una voce.");
            elseif ($controlla && $nat && $x['natura'] !== $nat) errore("$n: la voce «{$x['nome']}» è di " . AN_NATURE[$x['natura']] . " ma il documento è del ciclo $ciclo.");
        }
        $c = (int)($r['an_cdc_id'] ?? 0) ?: null; $amm = $v ? an_vds_tipi($v) : [];
        if ($c) { $x = db()->query("SELECT c.tipo_id, t.nome FROM an_cdc c JOIN an_cdc_tipi t ON t.id = c.tipo_id WHERE c.id = $c AND c.azienda_id = $az AND c.divisione_id = $div")->fetch();
            if (!$x) { if ($controlla) errore("$n: centro di costo analitico non valido."); $c = null; }
            elseif ($amm && !in_array((int)$x['tipo_id'], $amm, true)) { if ($controlla) errore("$n: la voce di spesa non ammette centri di tipo «{$x['nome']}»."); $c = null; }
        }
        if (!$c && !empty($r['cantiere_id'])) { $kc = an_cdc_cantiere($az, $div, (int)$r['cantiere_id'], $chi);
            if ($kc && (!$amm || in_array((int)db()->query("SELECT tipo_id FROM an_cdc WHERE id = $kc")->fetchColumn(), $amm, true))) $c = $kc; }
        $r['an_vds_id'] = $v; $r['an_cdc_id'] = $c;
    }
    unset($r);
}
/** Etichetta del centro di costo: «Tipo: nome». */
function an_cdc_etichetta(int $id): string
{
    if (!$id) return '';
    return (string)db()->query("SELECT CONCAT(t.nome, ': ', " . an_cdc_nome_sql() . ") FROM an_cdc c JOIN an_cdc_tipi t ON t.id = c.tipo_id WHERE c.id = $id")->fetchColumn();
}
/** Etichetta della voce: «codice nome». */
function an_vds_etichetta(int $id): string { return $id ? (string)db()->query("SELECT CONCAT(codice, ' ', nome) FROM an_vds WHERE id = $id")->fetchColumn() : ''; }
/** Voci della divisione corrente per le scelte (solo voci, non i gruppi): id, etichetta, gruppo, natura, tipi ammessi, attivo. */
function an_vds_elenco(): array
{
    $div = an_div(); if (!$div) return [];
    return array_map(fn($v) => ['id' => (int)$v['id'], 'nome' => $v['codice'] . ' ' . $v['nome'], 'gruppo' => $v['g'], 'natura' => $v['natura'], 'attivo' => (int)($v['attivo'] && $v['ga']),
        'tipi' => array_map('intval', array_filter(explode(',', (string)$v['tp'])))],
        db()->query("SELECT v.id, v.codice, v.nome, v.natura, v.attivo, g.nome g, g.attivo ga, (SELECT GROUP_CONCAT(tipo_id) FROM an_vds_tipi x WHERE x.vds_id = v.id) tp FROM an_vds v JOIN an_vds g ON g.id = v.padre_id WHERE v.divisione_id = $div ORDER BY v.codice")->fetchAll());
}

/* ======================= v219: registrazioni di analitica scritte dai documenti ======================= */
/*
 * an_teste: una testata per documento (tipo «documento», md_testa_id) o per registrazione manuale/ribalto (in seguito).
 * an_righe: righe con competenza mese/anno, livello (impegno → provvisorio → definitivo; v220: i SAL sono provvisori), natura, voce, centro di costo, quantità, importo,
 *   giorni di competenza nel mese, md_riga_id (riga del documento di origine). rett_anno/rett_mese: rettifica di un mese chiuso, scritta nel primo mese aperto.
 * an_mesi: mesi chiusi della divisione (in ordine: si chiude il mese dopo l'ultimo chiuso, si riapre l'ultimo chiuso).
 * Le righe di un documento sono una funzione del documento: an_doc() le riscrive (mesi aperti) ogni volta che il documento o la sua evasione cambia.
 * Ogni riga di documento scrive solo la quantità non ancora evasa da un documento successivo: l'evasione «converte» il livello (DDT provvisorio → fattura definitiva).
 * Merce a magazzino: l'acquisto non è un costo; il costo nasce allo scarico al cantiere (o vendita), al costo medio ponderato.
 */
const AN_LIVELLI = ['impegno' => 'Impegnato', 'provvisorio' => 'Provvisorio', 'definitivo' => 'Definitivo'];
const AN_DOC_LIVELLO = ['OF' => 'impegno', 'DF' => 'provvisorio', 'RP' => 'provvisorio', 'FF' => 'definitivo', 'OC' => 'impegno', 'CON' => 'provvisorio', 'DDT' => 'provvisorio', 'SAL' => 'provvisorio', 'FT' => 'definitivo', 'NS' => 'definitivo', 'PRN' => 'impegno'];
const AN_STATI_DOC = ['confermato', 'parziale', 'evaso', 'chiuso'];

/** v219 (schema 139): testate, righe e mesi chiusi dell'analitica; prima scrittura dai documenti già confermati. */
function analitica_registrazioni(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS an_teste (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, divisione_id INT NOT NULL, tipo ENUM('documento','manuale','ribalto') NOT NULL DEFAULT 'documento',
        md_testa_id INT NULL, data_reg DATE NOT NULL, descrizione VARCHAR(255) NOT NULL DEFAULT '',
        creato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, creato_da VARCHAR(60) NOT NULL DEFAULT '', aggiornato DATETIME NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
        UNIQUE KEY uk_ant_doc (md_testa_id), KEY k_ant_div (divisione_id, data_reg),
        CONSTRAINT fk_ant_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_ant_div FOREIGN KEY (divisione_id) REFERENCES divisioni(id) ON DELETE CASCADE,
        CONSTRAINT fk_ant_doc FOREIGN KEY (md_testa_id) REFERENCES md_teste(id) ON DELETE SET NULL) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS an_righe (id INT AUTO_INCREMENT PRIMARY KEY, testa_id INT NOT NULL, md_riga_id INT NULL, data_reg DATE NOT NULL, anno SMALLINT NOT NULL, mese TINYINT NOT NULL,
        livello ENUM('impegno','provvisorio','definitivo') NOT NULL, natura ENUM('costo','ricavo') NOT NULL, vds_id INT NULL, cdc_id INT NULL,
        quantita DECIMAL(14,3) NULL, um VARCHAR(12) NOT NULL DEFAULT '', importo DECIMAL(14,2) NOT NULL, giorni SMALLINT NULL, rett_anno SMALLINT NULL, rett_mese TINYINT NULL,
        descrizione VARCHAR(255) NOT NULL DEFAULT '', creato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, creato_da VARCHAR(60) NOT NULL DEFAULT '',
        KEY k_anr_t (testa_id), KEY k_anr_m (anno, mese), KEY k_anr_cdc (cdc_id, anno, mese), KEY k_anr_vds (vds_id), KEY k_anr_riga (md_riga_id),
        CONSTRAINT fk_anr_t FOREIGN KEY (testa_id) REFERENCES an_teste(id) ON DELETE CASCADE, CONSTRAINT fk_anr_riga FOREIGN KEY (md_riga_id) REFERENCES md_righe(id) ON DELETE SET NULL,
        CONSTRAINT fk_anr_vds FOREIGN KEY (vds_id) REFERENCES an_vds(id), CONSTRAINT fk_anr_cdc FOREIGN KEY (cdc_id) REFERENCES an_cdc(id),
        CONSTRAINT ck_anr_mese CHECK (mese BETWEEN 1 AND 12), CONSTRAINT ck_anr_rett CHECK ((rett_anno IS NULL) = (rett_mese IS NULL))) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS an_mesi (divisione_id INT NOT NULL, anno SMALLINT NOT NULL, mese TINYINT NOT NULL, chiuso_il DATETIME NOT NULL, chiuso_da VARCHAR(60) NOT NULL DEFAULT '',
        PRIMARY KEY (divisione_id, anno, mese), CONSTRAINT fk_anm_div FOREIGN KEY (divisione_id) REFERENCES divisioni(id) ON DELETE CASCADE, CONSTRAINT ck_anm_mese CHECK (mese BETWEEN 1 AND 12)) $T");
    foreach ($pdo->query("SELECT id, azienda_id FROM divisioni WHERE codice = 'strade'")->fetchAll() as $d) an_ricostruisci((int)$d['azienda_id'], (int)$d['id'], 'aggiornamento');
}

/** Ultimo mese chiuso della divisione come numero di mesi (anno*12 + mese - 1); -1 se nessuno. */
function an_chiuso_fino(int $div): int
{
    $x = db()->query("SELECT MAX(anno * 12 + mese - 1) FROM an_mesi WHERE divisione_id = $div")->fetchColumn();
    return $x === null || $x === false ? -1 : (int)$x;
}

/** Riscrive l'analitica di tutti i documenti della divisione (mesi aperti; nei mesi chiusi solo rettifiche). */
function an_ricostruisci(int $az, int $div, string $chi): int
{
    $n = 0; $ids = db()->query("SELECT h.id FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id WHERE h.azienda_id = $az AND (h.divisione_id IS NULL OR h.divisione_id = $div) AND t.genere = 'motore'
        UNION SELECT md_testa_id FROM an_teste WHERE divisione_id = $div AND md_testa_id IS NOT NULL ORDER BY 1")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($ids as $id) { an_doc((int)$id, $chi, false); $n++; }
    return $n;
}

/** Il documento scrive in analitica? Livello del tipo o scarico di magazzino (causale verso il cantiere o vendita). */
function an_doc_livello(array $h): ?string
{
    if (isset(AN_DOC_LIVELLO[$h['tc']])) return AN_DOC_LIVELLO[$h['tc']];
    if ($h['ciclo'] === 'magazzino' && in_array($h['da_tipo'] ?? '', ['magazzino', 'mezzo'], true) && (($h['a_tipo'] ?? '') === 'cantiere' || ($h['cc'] ?? '') === 'VEND_CLI')) return 'scarico';
    return null;
}
/** Testata di documento con tipo, ciclo e causale. */
function an_testa_doc(int $id): ?array
{
    $fis = colonna_esiste('md_tipi', 'fiscale');   // v326: tc = famiglia (FT per le fatture e note a cliente, FF per quelle dei fornitori), tcod = codice del tipo
    $h = db()->query("SELECT h.*, " . ($fis ? MD_FAM_SQL : 't.codice') . " tc, t.codice tcod, " . ($fis ? 't.fiscale' : "''") . " fiscale, t.ciclo, c.codice cc, c.da_tipo, c.a_tipo FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id LEFT JOIN md_causali c ON c.id = h.causale_id WHERE h.id = $id")->fetch();
    return $h ?: null;
}
/** La riga è merce che entra a magazzino (non è un costo: lo diventa allo scarico)? Articolo che movimenta e destinazione magazzino o furgone. */
function an_riga_stock(array $r, array $h, int $prof = 0): bool
{
    if (empty($r['articolo_id']) || $prof > 4) return false;
    static $mov = []; $a = (int)$r['articolo_id']; $mov[$a] ??= (int)db()->query("SELECT movimenta FROM articoli WHERE id = $a")->fetchColumn();
    if (!$mov[$a]) return false;
    if ($h['tc'] === 'DF' || $h['tc'] === 'CM') return in_array($h['a_tipo'] ?? '', ['magazzino', 'mezzo'], true);
    if ($h['tc'] === 'OF') return in_array($h['dest_tipo'], ['magazzino', 'mezzo'], true);
    if ($h['tc'] === 'FF' && !empty($r['origine_riga_id'])) { $o = db()->query('SELECT * FROM md_righe WHERE id = ' . (int)$r['origine_riga_id'])->fetch(); $oh = $o ? an_testa_doc((int)$o['testa_id']) : null;
        return $o && $oh && an_riga_stock($o, $oh, $prof + 1); }
    return false;
}
/** Periodo di competenza della riga: il suo periodo; per la Contabilità il giorno del lavoro; per ordini la consegna; altrimenti risale ai documenti di origine non d'impegno (es. fattura → DDT). */
function an_riga_periodo(array $r, array $h, int $prof = 0): array
{
    if (!empty($r['data_inizio']) && $h['tc'] === 'PRN') return [$r['data_inizio'], date('Y-m-d', strtotime(($r['data_fine'] ?: $r['data_inizio']) . ' -1 day')) ?: $r['data_inizio']];   // v223: le notti (la partenza non conta)
    if (!empty($r['data_inizio'])) return [$r['data_inizio'], $r['data_fine'] ?: $r['data_inizio']];
    if ($h['tc'] === 'CON' && ($d = db()->query('SELECT data FROM str_contabilita WHERE md_riga_id = ' . (int)$r['id'] . ' LIMIT 1')->fetchColumn())) return [$d, $d];
    if (in_array($h['tc'], ['OF', 'OC'], true)) { $d = $h['data_consegna'] ?: $h['data']; return [$d, $d]; }
    if ($prof < 5 && !empty($r['origine_riga_id'])) { $o = db()->query('SELECT * FROM md_righe WHERE id = ' . (int)$r['origine_riga_id'])->fetch(); $oh = $o ? an_testa_doc((int)$o['testa_id']) : null;
        if ($o && $oh && (AN_DOC_LIVELLO[$oh['tc']] ?? '') === 'provvisorio') return an_riga_periodo($o, $oh, $prof + 1); }
    return [$h['data'], $h['data']];
}
/** Ripartisce un importo (e la quantità) sui mesi del periodo in proporzione ai giorni; l'arrotondamento va all'ultimo mese. */
function an_ripartisci(string $da, string $a, float $imp, ?float $q): array
{
    $d1 = new DateTime($da); $d2 = new DateTime(max($da, $a)); $tot = (int)$d1->diff($d2)->days + 1; $o = []; $cur = clone $d1;
    while ($cur <= $d2) { $fine = (clone $cur)->modify('last day of this month'); if ($fine > $d2) $fine = clone $d2; $g = (int)$cur->diff($fine)->days + 1;
        $o[] = ['anno' => (int)$cur->format('Y'), 'mese' => (int)$cur->format('n'), 'giorni' => $g]; $cur = (clone $fine)->modify('+1 day'); }
    $ri = 0.0; $rq = 0.0; $n = count($o);
    foreach ($o as $i => &$m) { if ($i === $n - 1) { $m['importo'] = round($imp - $ri, 2); $m['quantita'] = $q === null ? null : round($q - $rq, 3); }
        else { $m['importo'] = round($imp * $m['giorni'] / $tot, 2); $m['quantita'] = $q === null ? null : round($q * $m['giorni'] / $tot, 3); $ri += $m['importo']; $rq += (float)$m['quantita']; }
        if ($n === 1) $m['giorni'] = null; }
    unset($m);
    return $o;
}
/** Costo medio ponderato (continuo, sull'azienda) dell'articolo alla data: i carichi da fuori (al prezzo della fattura, se c'è, o del DDT) alzano la media, le uscite la lasciano invariata. */
function an_cmp(int $az, int $art, string $data, bool $azzera = false): ?float
{
    static $C = [];
    if ($azzera) { $C = []; return null; }
    if (!isset($C[$az][$art])) {
        $M = db()->query("SELECT m.data, m.quantita, m.da_tipo, m.doc_id FROM str_movimenti m WHERE m.azienda_id = $az AND m.articolo_id = $art AND m.doc_tipo = 'md'
            AND ((m.da_tipo = 'esterno' AND m.a_tipo IN ('magazzino', 'mezzo')) OR (m.da_tipo IN ('magazzino', 'mezzo') AND m.a_tipo IN ('esterno', 'cantiere')))
            ORDER BY m.data, m.da_tipo = 'esterno' DESC, m.id")->fetchAll();
        $q = 0.0; $v = 0.0; $avg = null; $P = [];
        foreach ($M as $m) { $x = (float)$m['quantita'];
            if ($m['da_tipo'] === 'esterno') {   // carico da fuori: prezzo della fattura che evade la riga, altrimenti della riga
                $pz = db()->query("SELECT COALESCE((SELECT f.importo / NULLIF(f.quantita, 0) FROM md_righe f JOIN md_teste fh ON fh.id = f.testa_id WHERE f.origine_riga_id = r.id AND fh.stato NOT IN ('bozza', 'annullato') ORDER BY f.id DESC LIMIT 1),
                    r.importo / NULLIF(r.quantita, 0)) FROM md_righe r WHERE r.testa_id = " . (int)$m['doc_id'] . " AND r.articolo_id = $art ORDER BY r.id LIMIT 1")->fetchColumn();
                $pz = $pz === false || $pz === null ? $avg : (float)$pz;
                if ($q < 0) $q = 0.0; $v = ($q > 0 ? $v : 0.0) + $x * (float)$pz; $q += $x;
            } else { $q -= $x; $v = $q > 0 && $avg !== null ? $q * $avg : 0.0; }
            if ($q > 0) $avg = $v / $q;
            $P[] = [$m['data'], $avg];
        }
        $C[$az][$art] = $P;
    }
    $c = null; foreach ($C[$az][$art] as [$d, $x]) { if ($d > $data) break; if ($x !== null) $c = $x; }
    if ($c === null) { $u = db()->query("SELECT prezzo FROM articoli_ultimo_acquisto WHERE articolo_id = $art ORDER BY data DESC LIMIT 1")->fetchColumn(); $c = $u === false || $u === null ? null : (float)$u; }
    return $c;
}
/** Righe di analitica volute per il documento (senza scriverle). */
function an_doc_righe(array $h): array
{
    $lv = an_doc_livello($h); if (!$lv || !in_array($h['stato'], AN_STATI_DOC, true)) return [];
    $nat0 = $h['ciclo'] === 'attivo' ? 'ricavo' : 'costo'; $num = ($h['tcod'] ?? $h['tc']) . ' ' . $h['anno'] . '/' . $h['numero']; $o = [];
    $segno = ($h['fiscale'] ?? '') === 'nota' ? -1 : 1;   // v326: le note di credito tolgono ricavi o costi
    $NV = db()->query('SELECT id, natura FROM an_vds WHERE divisione_id = ' . (int)an_div_doc((int)$h['azienda_id'], $h['divisione_id'] === null ? null : (int)$h['divisione_id']))->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach (db()->query("SELECT * FROM md_righe WHERE testa_id = {$h['id']} ORDER BY ordine, id")->fetchAll() as $r) {
        $q = (float)$r['quantita'];
        if ($lv === 'scarico') { if (!$r['articolo_id']) continue; $cmp = an_cmp((int)$h['azienda_id'], (int)$r['articolo_id'], $h['data']); $imp = round($q * (float)$cmp, 2); $liv = 'definitivo';
            $desc = mb_substr(($r['descrizione'] ?: '') . ' · scarico al costo medio ' . ($cmp === null ? 'non disponibile' : number_format($cmp, 4, ',', '.')), 0, 255); }
        else {
            if ($r['importo'] === null || abs((float)$r['importo']) < 0.005) continue;
            if ($h['tc'] === 'NS' && (float)$r['qta_evasa'] > 0) continue;   // v221: spesa con fattura intestata all'azienda: il costo è nella fattura del fornitore
            if ($h['ciclo'] === 'passivo' && an_riga_stock($r, $h)) continue;
            if ($lv !== 'definitivo') $q = (int)$r['chiusa'] || $h['stato'] === 'chiuso' ? 0.0 : round($q - (float)$r['qta_evasa'], 3);
            if (abs($q) < 0.0005) continue;
            $imp = (float)$r['quantita'] != 0.0 ? round((float)$r['importo'] * $q / (float)$r['quantita'], 2) : (float)$r['importo']; $liv = $lv; $desc = mb_substr((string)$r['descrizione'], 0, 255);
            if ($segno < 0) { $imp = -$imp; $q = -$q; }
        }
        [$da, $a] = an_riga_periodo($r, $h);
        $nat = $r['an_vds_id'] && isset($NV[(int)$r['an_vds_id']]) ? $NV[(int)$r['an_vds_id']] : $nat0;
        foreach (an_ripartisci($da, $a, $imp, $q) as $m) $o[] = ['md_riga_id' => (int)$r['id'], 'data_reg' => $h['data'], 'anno' => $m['anno'], 'mese' => $m['mese'], 'livello' => $liv, 'natura' => $nat,
            'vds_id' => $r['an_vds_id'] ? (int)$r['an_vds_id'] : null, 'cdc_id' => $r['an_cdc_id'] ? (int)$r['an_cdc_id'] : null, 'quantita' => $m['quantita'], 'um' => (string)$r['um'], 'importo' => $m['importo'], 'giorni' => $m['giorni'], 'descrizione' => $desc ?: $num];
    }
    return $o;
}
/**
 * Scrive l'analitica del documento: via le righe dei mesi aperti, dentro quelle volute; nei mesi chiusi le righe restano e la differenza
 * (voluto − già scritto, per riga, mese, livello, voce e centro) va come rettifica nel primo mese aperto. Dopo un carico di magazzino si riscrivono gli scarichi successivi (costo medio).
 */
function an_doc(int $id, string $chi = '', bool $scarichi = true): void
{
    static $ok = null, $giro = [];
    if ($ok === null) $ok = tabella_esiste('an_righe'); if (!$ok || isset($giro[$id])) return;
    $h = an_testa_doc($id); if (!$h) return;
    $div = an_div_doc((int)$h['azienda_id'], $h['divisione_id'] === null ? null : (int)$h['divisione_id']); if (!$div) return;
    $giro[$id] = 1; if ($scarichi) an_cmp(0, 0, '', true);
    try {
        $chi = $chi ?: (string)(utente_corrente()['username'] ?? 'sistema');
        $D = an_doc_righe($h);
        $tid = (int)db()->query("SELECT id FROM an_teste WHERE md_testa_id = $id")->fetchColumn();
        if (!$tid && !$D) return;
        $desc = ($h['tcod'] ?? $h['tc']) . ' ' . $h['anno'] . '/' . $h['numero'];
        if (!$tid) { db()->prepare("INSERT INTO an_teste (azienda_id, divisione_id, tipo, md_testa_id, data_reg, descrizione, creato_da, aggiornato, aggiornato_da) VALUES (?, ?, 'documento', ?, ?, ?, ?, UTC_TIMESTAMP(), ?)")
            ->execute([$h['azienda_id'], $div, $id, $h['data'], $desc, $chi, $chi]); $tid = (int)db()->lastInsertId(); }
        else db()->prepare('UPDATE an_teste SET data_reg = ?, descrizione = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute([$h['data'], $desc, $chi, $tid]);
        an_testa_scrivi($tid, $div, $D, (string)$h['data'], $chi);
        // carichi di magazzino: gli scarichi dalla data in poi cambiano costo medio
        if ($scarichi) foreach (db()->query("SELECT DISTINCT s.doc_id FROM str_movimenti c JOIN str_movimenti s ON s.articolo_id = c.articolo_id AND s.azienda_id = c.azienda_id AND s.doc_tipo = 'md' AND s.data >= c.data
            AND s.da_tipo IN ('magazzino', 'mezzo') AND s.a_tipo IN ('esterno', 'cantiere') WHERE c.doc_tipo = 'md' AND c.doc_id = $id AND c.da_tipo = 'esterno'")->fetchAll(PDO::FETCH_COLUMN) as $s) an_doc((int)$s, $chi, false);
        if ($scarichi && $h['tc'] === 'FF') foreach (db()->query("SELECT DISTINCT o.testa_id FROM md_righe r JOIN md_righe o ON o.id = r.origine_riga_id WHERE r.testa_id = $id")->fetchAll(PDO::FETCH_COLUMN) as $o) an_doc((int)$o, $chi, true);
    } finally { unset($giro[$id]); }
}

/**
 * Scrive le righe volute ($D) di una testata di analitica: via le righe dei mesi aperti, dentro quelle volute; nei mesi chiusi le righe restano e la differenza
 * (voluto − già scritto, per riga, mese, livello, voce e centro) va come rettifica nel primo mese aperto. Senza righe la testata si toglie. (v328: estratta da an_doc)
 */
function an_testa_scrivi(int $tid, int $div, array $D, string $dataReg, string $chi): void
{
        $lim = an_chiuso_fino($div);
        db()->exec("DELETE FROM an_righe WHERE testa_id = $tid AND anno * 12 + mese - 1 > $lim");
        $ins = db()->prepare('INSERT INTO an_righe (testa_id, md_riga_id, data_reg, anno, mese, livello, natura, vds_id, cdc_id, quantita, um, importo, giorni, rett_anno, rett_mese, descrizione, creato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $k = fn($r, $ym) => implode('|', [(int)$r['md_riga_id'], $ym, $r['livello'], $r['natura'], (int)$r['vds_id'], (int)$r['cdc_id']]);
        $SC = [];   // già scritto nei mesi chiusi (righe e rettifiche congelate: dopo la cancellazione restano solo quelle), per mese di competenza
        foreach (db()->query("SELECT *, COALESCE(rett_anno * 12 + rett_mese - 1, anno * 12 + mese - 1) ym FROM an_righe WHERE testa_id = $tid") as $r) { $kk = $k($r, (int)$r['ym']);
            $SC[$kk] ??= ['r' => $r, 'i' => 0.0, 'q' => 0.0]; $SC[$kk]['i'] += (float)$r['importo']; $SC[$kk]['q'] += (float)$r['quantita']; }
        $VC = [];   // voluto nei mesi chiusi
        foreach ($D as $r) { $ym = $r['anno'] * 12 + $r['mese'] - 1;
            if ($ym > $lim) $ins->execute([$tid, $r['md_riga_id'], $r['data_reg'], $r['anno'], $r['mese'], $r['livello'], $r['natura'], $r['vds_id'], $r['cdc_id'], $r['quantita'], $r['um'], $r['importo'], $r['giorni'], null, null, $r['descrizione'], $chi]);
            else { $kk = $k($r, $ym); $VC[$kk] ??= ['r' => $r, 'i' => 0.0, 'q' => 0.0]; $VC[$kk]['i'] += $r['importo']; $VC[$kk]['q'] += (float)$r['quantita']; } }
        if ($lim >= 0) {
            $ap = $lim + 1; $an = intdiv($ap, 12); $me = $ap % 12 + 1;
            foreach (array_unique(array_merge(array_keys($VC), array_keys($SC))) as $kk) {
                $di = round(($VC[$kk]['i'] ?? 0) - ($SC[$kk]['i'] ?? 0), 2); if (abs($di) < 0.005) continue;
                $r = ($VC[$kk] ?? $SC[$kk])['r']; $ym = (int)explode('|', $kk)[1];
                $ins->execute([$tid, $r['md_riga_id'] ?: null, $dataReg, $an, $me, $r['livello'], $r['natura'], $r['vds_id'] ?: null, $r['cdc_id'] ?: null, round(($VC[$kk]['q'] ?? 0) - ($SC[$kk]['q'] ?? 0), 3), $r['um'], $di, null,
                    intdiv($ym, 12), $ym % 12 + 1, mb_substr('Rettifica di ' . sprintf('%02d/%d', $ym % 12 + 1, intdiv($ym, 12)) . ' · ' . $r['descrizione'], 0, 255), $chi]);
            }
        }
        if (!(int)db()->query("SELECT COUNT(*) FROM an_righe WHERE testa_id = $tid")->fetchColumn()) db()->exec("DELETE FROM an_teste WHERE id = $tid");
}

/* ======================= v220: ribalti dei centri di costo sui cantieri, costo del personale importato ======================= */
/*
 * Ribalto (per mese aperto e tipo di centro con gestione «ribalto»): i costi del mese del centro d'origine (consuntivo: provvisorio e definitivo, esclusi
 * impegni e altri ribalti), per voce e livello, vanno sui cantieri in proporzione al driver; testata «ribalto» (anno, mese, tipo); righe sui cantieri con
 * cdc_origine_id = centro d'origine e la quantità del driver; sul centro d'origine una riga di accredito (negativa) per voce e livello. Le scritture
 * d'origine restano. Driver: ore della prestazione (persone, mezzi, attrezzature), km della prestazione (mezzi; cisterne: litri erogati ai mezzi × km dei
 * mezzi sui cantieri), percentuali indicate a mano (an_quote, es. gare). Si rifà cancellando e riscrivendo; quello senza driver resta sul centro.
 * Import del personale (testata «import», anno, mese): costo del mese per persona e voce, definitivo; un nuovo import dello stesso mese sostituisce il precedente.
 */
function analitica_ribalti(PDO $pdo, string $T): void
{
    $pdo->exec("UPDATE an_righe SET livello = 'provvisorio' WHERE livello = 'maturato'");   // i SAL sono provvisori
    if (str_contains((string)$pdo->query("SELECT column_type FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'an_righe' AND column_name = 'livello'")->fetchColumn(), 'maturato'))
        $pdo->exec("ALTER TABLE an_righe MODIFY livello ENUM('impegno','provvisorio','definitivo') NOT NULL");
    if (!colonna_esiste('an_teste', 'cdc_tipo_id')) $pdo->exec("ALTER TABLE an_teste MODIFY tipo ENUM('documento','manuale','ribalto','import') NOT NULL DEFAULT 'documento',
        ADD anno SMALLINT NULL, ADD mese TINYINT NULL, ADD cdc_tipo_id INT NULL, ADD KEY k_ant_mese (divisione_id, tipo, anno, mese),
        ADD CONSTRAINT fk_ant_tipo FOREIGN KEY (cdc_tipo_id) REFERENCES an_cdc_tipi(id) ON DELETE SET NULL, ADD CONSTRAINT ck_ant_mese CHECK (mese IS NULL OR mese BETWEEN 1 AND 12)");
    if (!colonna_esiste('an_righe', 'cdc_origine_id')) $pdo->exec('ALTER TABLE an_righe ADD cdc_origine_id INT NULL, ADD KEY k_anr_ori (cdc_origine_id), ADD CONSTRAINT fk_anr_ori FOREIGN KEY (cdc_origine_id) REFERENCES an_cdc(id)');
    $pdo->exec("CREATE TABLE IF NOT EXISTS an_quote (cdc_id INT NOT NULL, dest_cdc_id INT NOT NULL, percentuale DECIMAL(7,3) NOT NULL, aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
        PRIMARY KEY (cdc_id, dest_cdc_id), KEY k_anq_d (dest_cdc_id), CONSTRAINT fk_anq_c FOREIGN KEY (cdc_id) REFERENCES an_cdc(id) ON DELETE CASCADE,
        CONSTRAINT fk_anq_d FOREIGN KEY (dest_cdc_id) REFERENCES an_cdc(id) ON DELETE CASCADE, CONSTRAINT ck_anq_p CHECK (percentuale > 0 AND percentuale <= 100)) $T");
}
function an_mese_date(int $anno, int $mese): array { $d1 = sprintf('%04d-%02d-01', $anno, $mese); return [$d1, date('Y-m-t', strtotime($d1))]; }
function an_mese_aperto(int $div, int $anno, int $mese): void
{
    if ($mese < 1 || $mese > 12 || $anno < 2000) errore('Mese non valido.');
    if ($anno * 12 + $mese - 1 <= an_chiuso_fino($div)) errore(sprintf('Il mese %02d/%d è chiuso.', $mese, $anno));
}
/** Costi del mese dei centri del tipo, per centro, voce e livello (esclusi impegni e ribalti). */
function an_rib_sorgenti(int $div, int $tipo, int $anno, int $mese): array
{
    $S = [];
    foreach (db()->query("SELECT r.cdc_id, r.vds_id, r.livello, SUM(r.importo) imp FROM an_righe r JOIN an_teste t ON t.id = r.testa_id JOIN an_cdc c ON c.id = r.cdc_id
        WHERE t.divisione_id = $div AND t.tipo <> 'ribalto' AND c.tipo_id = $tipo AND r.anno = $anno AND r.mese = $mese AND r.natura = 'costo' AND r.livello <> 'impegno'" . ap_escludi_sql($div) . "
        GROUP BY r.cdc_id, r.vds_id, r.livello HAVING ABS(imp) >= 0.005") as $x) $S[(int)$x['cdc_id']][] = ['vds' => $x['vds_id'] === null ? null : (int)$x['vds_id'], 'livello' => $x['livello'], 'imp' => (float)$x['imp']];
    return $S;
}
/** Driver del ribalto per i centri d'origine: [cdc => ['um', 'tot', 'D' => [cdc destinazione => ['q' => quantità, 'f' => quota 0..1]]]]. */
function an_rib_driver(int $az, int $div, array $t, array $cdc, int $anno, int $mese, string $chi): array
{
    if (!$cdc) return [];
    [$d1, $d2] = an_mese_date($anno, $mese); $o = [];
    $REF = db()->query('SELECT id, ref_id FROM an_cdc WHERE id IN (' . implode(',', $cdc) . ')')->fetchAll(PDO::FETCH_KEY_PAIR);
    $kc = function (int $k) use ($az, $div, $chi) { static $c = []; return $c[$k] ??= an_cdc_cantiere($az, $div, $k, $chi); };
    $prest = function (string $tp, string $col, string $campo, array $refs) use ($az, $d1, $d2) {   // [ref][cantiere] = somma
        $R = []; if (!$refs) return $R;
        foreach (db()->query("SELECT r.$col ref, p.cantiere_id k, SUM(COALESCE(r.$campo, 0)) q FROM v_str_prest_righe r JOIN v_str_prestazioni p ON p.id = r.prestazione_id
            WHERE p.azienda_id = $az AND p.data BETWEEN '$d1' AND '$d2' AND r.tipo = '$tp' AND p.cantiere_id IS NOT NULL AND r.$col IN (" . implode(',', array_map('intval', $refs)) . ") GROUP BY r.$col, p.cantiere_id") as $x)
            if ((float)$x['q'] > 0) $R[(int)$x['ref']][(int)$x['k']] = (float)$x['q'];
        return $R; };
    if ($t['driver'] === 'manuale') {
        foreach ($cdc as $c) { $D = []; foreach (db()->query("SELECT dest_cdc_id, percentuale FROM an_quote WHERE cdc_id = $c") as $x) $D[(int)$x['dest_cdc_id']] = ['q' => (float)$x['percentuale'], 'f' => (float)$x['percentuale'] / 100];
            if ($D) $o[$c] = ['um' => '%', 'tot' => 100.0, 'D' => $D]; }
        return $o;
    }
    $M = ['mezzo' => ['mezzo', 'mezzo_id'], 'attrezzatura' => ['attrezzatura', 'attrezzatura_id'], 'dipendente' => ['personale', 'dipendente_id']];
    if (isset($M[$t['fonte']]) && in_array($t['driver'], ['ore', 'km'], true)) {
        [$tp, $col] = $M[$t['fonte']]; $P = $prest($tp, $col, $t['driver'] === 'km' ? 'km' : 'quantita', array_values($REF));
        foreach ($REF as $c => $ref) { $Q = $P[(int)$ref] ?? []; $tot = array_sum($Q); if ($tot <= 0) continue; $D = [];
            foreach ($Q as $k => $q) if ($dc = $kc($k)) $D[$dc] = ['q' => $q, 'f' => $q / $tot];
            $o[$c] = ['um' => $t['driver'], 'tot' => $tot, 'D' => $D]; }
        return $o;
    }
    if ($t['fonte'] === 'cisterna' && $t['driver'] === 'km') {   // litri erogati dalla cisterna ai mezzi × km di quei mezzi sui cantieri
        $L = []; $LT = [];
        foreach (db()->query("SELECT cisterna_id c, mezzo_id m, SUM(litri) l FROM gas_movimenti WHERE azienda_id = $az AND tipo = 'erogazione' AND data BETWEEN '$d1' AND '$d2' AND cisterna_id IN (" . implode(',', array_map('intval', $REF)) . ') GROUP BY cisterna_id, mezzo_id') as $x) {
            $LT[(int)$x['c']] = ($LT[(int)$x['c']] ?? 0) + (float)$x['l']; if ($x['m']) $L[(int)$x['c']][(int)$x['m']] = (float)$x['l']; }
        $mz = []; foreach ($L as $x) $mz += array_flip(array_keys($x)); $K = $prest('mezzo', 'mezzo_id', 'km', array_keys($mz));
        foreach ($REF as $c => $ref) { $ref = (int)$ref; if (empty($LT[$ref])) continue; $D = []; $tot = 0.0;
            foreach ($L[$ref] ?? [] as $m => $l) { $km = $K[$m] ?? []; $kt = array_sum($km); if ($kt <= 0) continue;
                foreach ($km as $k => $q) if ($dc = $kc($k)) { $D[$dc] ??= ['q' => 0.0, 'f' => 0.0]; $D[$dc]['q'] += $q; $D[$dc]['f'] += $l / $LT[$ref] * $q / $kt; $tot += $q; } }
            if ($D) $o[$c] = ['um' => 'km', 'tot' => $tot, 'D' => $D]; }
    }
    return $o;
}
/** Anteprima del ribalto di un tipo nel mese: per centro d'origine costo, quote, ribaltato, non ribaltato; più lo stato della scrittura esistente. */
function an_ribalto_calcola(int $az, int $div, array $t, int $anno, int $mese, string $chi): array
{
    $S = an_rib_sorgenti($div, (int)$t['id'], $anno, $mese); $DR = an_rib_driver($az, $div, $t, array_keys($S), $anno, $mese, $chi); $o = [];
    foreach ($S as $c => $V) { $costo = array_sum(array_column($V, 'imp')); $d = $DR[$c] ?? null; $f = $d ? min(1.0, array_sum(array_column($d['D'], 'f'))) : 0.0;
        $o[$c] = ['cdc' => $c, 'costo' => round($costo, 2), 'quota' => $f, 'ribaltabile' => round($costo * $f, 2), 'um' => $d['um'] ?? '', 'tot' => $d['tot'] ?? 0, 'D' => $d['D'] ?? [], 'V' => $V]; }
    $tid = (int)db()->query("SELECT id FROM an_teste WHERE divisione_id = $div AND tipo = 'ribalto' AND anno = $anno AND mese = $mese AND cdc_tipo_id = " . (int)$t['id'])->fetchColumn();
    $fatto = $tid ? -(float)db()->query("SELECT COALESCE(SUM(importo), 0) FROM an_righe WHERE testa_id = $tid AND cdc_origine_id IS NULL")->fetchColumn() : null;
    $quando = $tid ? db()->query("SELECT aggiornato, aggiornato_da FROM an_teste WHERE id = $tid")->fetch() : null;
    return ['centri' => $o, 'testa' => $tid, 'ribaltato' => $fatto, 'quando' => $quando];
}
/** Esegue (o rifà) il ribalto del tipo nel mese. */
function an_ribalto_esegui(int $az, int $div, array $t, int $anno, int $mese, string $chi): array
{
    an_mese_aperto($div, $anno, $mese);
    if ($t['gestione'] !== 'ribalto') errore("I centri «{$t['nome']}» non si ribaltano.");
    db()->exec("DELETE FROM an_teste WHERE divisione_id = $div AND tipo = 'ribalto' AND anno = $anno AND mese = $mese AND cdc_tipo_id = " . (int)$t['id']);
    $C = an_ribalto_calcola($az, $div, $t, $anno, $mese, $chi)['centri']; $tot = 0.0; $n = 0;
    if (!array_filter($C, fn($x) => abs($x['ribaltabile']) >= 0.005)) return ['ribaltato' => 0, 'centri' => 0];
    [, $d2] = an_mese_date($anno, $mese);
    db()->prepare("INSERT INTO an_teste (azienda_id, divisione_id, tipo, anno, mese, cdc_tipo_id, data_reg, descrizione, creato_da, aggiornato, aggiornato_da) VALUES (?, ?, 'ribalto', ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)")
        ->execute([$az, $div, $anno, $mese, $t['id'], $d2, sprintf('Ribalto %s %02d/%d', $t['nome'], $mese, $anno), $chi, $chi]); $tid = (int)db()->lastInsertId();
    $ins = db()->prepare("INSERT INTO an_righe (testa_id, data_reg, anno, mese, livello, natura, vds_id, cdc_id, cdc_origine_id, quantita, um, importo, descrizione, creato_da) VALUES (?, ?, ?, ?, ?, 'costo', ?, ?, ?, ?, ?, ?, ?, ?)");
    $NOMI = db()->query('SELECT c.id, ' . an_cdc_nome_sql() . ' n FROM an_cdc c JOIN an_cdc_tipi t ON t.id = c.tipo_id WHERE c.id IN (' . implode(',', array_keys($C)) . ')')->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach ($C as $c => $x) { if (abs($x['ribaltabile']) < 0.005 || !$x['D']) continue; $n++; $fq = fn($v) => rtrim(rtrim(number_format($v, 2, ',', '.'), '0'), ',');
        foreach ($x['V'] as $v) { $all = round($v['imp'] * $x['quota'], 2); if (abs($all) < 0.005) continue; $resto = $all; $D = $x['D']; $ult = array_key_last($D);
            foreach ($D as $dc => $d) { $imp = $dc === $ult ? round($resto, 2) : round($v['imp'] * $d['f'], 2); $resto -= $imp;
                $ins->execute([$tid, $d2, $anno, $mese, $v['livello'], $v['vds'], $dc, $c, round($d['q'], 3), $x['um'], $imp,
                    mb_substr("Ribalto da {$NOMI[$c]}: " . $fq($d['q']) . " {$x['um']} su " . $fq((float)$x['tot']), 0, 255), $chi]); }
            $ins->execute([$tid, $d2, $anno, $mese, $v['livello'], $v['vds'], $c, null, null, '', -$all, mb_substr('Ribaltato sui cantieri (' . count($D) . ')', 0, 255), $chi]); $tot += $all; }
    }
    return ['ribaltato' => round($tot, 2), 'centri' => $n];
}
/** Costo del personale del mese (import): una testata per mese, righe per persona e voce; sostituisce l'import precedente dello stesso mese. */
function an_import_personale(int $az, int $div, int $anno, int $mese, array $R, string $nomeFile, string $chi): array
{
    an_mese_aperto($div, $anno, $mese);
    db()->exec("DELETE FROM an_teste WHERE divisione_id = $div AND tipo = 'import' AND anno = $anno AND mese = $mese");
    [, $d2] = an_mese_date($anno, $mese); $n = 0; $tot = 0.0; $tid = 0;
    $ins = db()->prepare("INSERT INTO an_righe (testa_id, data_reg, anno, mese, livello, natura, vds_id, cdc_id, importo, descrizione, creato_da) VALUES (?, ?, ?, ?, 'definitivo', ?, ?, ?, ?, ?, ?)");
    foreach ($R as $r) { $c = an_cdc_fonte($az, $div, 'dipendente', (int)$r['dipendente_id'], $chi); if (!$c) errore('Manca il tipo di centro di costo per le persone (anagrafica Dipendenti).');
        foreach ($r['importi'] as $vds => $imp) { if (abs($imp) < 0.005) continue;
            if (!$tid) { db()->prepare("INSERT INTO an_teste (azienda_id, divisione_id, tipo, anno, mese, data_reg, descrizione, creato_da, aggiornato, aggiornato_da) VALUES (?, ?, 'import', ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)")
                ->execute([$az, $div, $anno, $mese, $d2, mb_substr(sprintf('Costo del personale %02d/%d', $mese, $anno) . ($nomeFile ? " ($nomeFile)" : ''), 0, 255), $chi, $chi]); $tid = (int)db()->lastInsertId(); }
            $nat = (string)db()->query("SELECT natura FROM an_vds WHERE id = " . (int)$vds)->fetchColumn();
            $ins->execute([$tid, $d2, $anno, $mese, $nat ?: 'costo', $vds, $c, round($imp, 2), mb_substr('Costo del personale · ' . $r['nome'], 0, 255), $chi]); $n++; $tot += $imp; } }
    return ['righe' => $n, 'totale' => round($tot, 2)];
}
