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
            elseif ($controlla && $amm && !in_array((int)$x['tipo_id'], $amm, true)) errore("$n: la voce di spesa non ammette centri di tipo «{$x['nome']}».");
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
