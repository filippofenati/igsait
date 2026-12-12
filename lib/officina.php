<?php
/**
 * v350: modulo officine, fase 1 (basi). Progetto: docs/progetti/OFFICINE_PROPOSTA_DEFINITIVA.md
 * - Officine: interne (Ravenna, Alfonsine: aree «OFFICINA …» della divisione Strade) ed esterne (sedi di un fornitore).
 *   L'officina interna è legata al suo magazzino e ne usa area, indirizzo e coordinate (nessun dato ripetuto);
 *   l'esterna ha la posizione della sua sede. Ognuna ha il raggio di tolleranza per il controllo della posizione dei mezzi.
 * - Proprietario dei mezzi: sul titolo di possesso (mezzi_classi, tipo «possesso», da Project): un'azienda del gruppo, un fornitore,
 *   oppure «sul singolo mezzo» (leasing, noleggio) e allora il fornitore si indica nella scheda del mezzo (off_mezzi).
 * - Garanzia del mezzo: fino a data, km od ore, officina autorizzata (esterna).
 * - Letture vere di km e ore (contachilometri, contaore): non si cancellano, si annullano con il motivo; la sequenza deve crescere,
 *   salvo la lettura segnata «contatore sostituito» da cui riparte. Il GPS di Record si mostra accanto solo come confronto.
 * Nulla di collegato si cancella: chiavi esterne senza cascata, vincoli CHECK sulle combinazioni ammesse.
 */
if (!defined('PREVISTO')) exit;

const OFF_FONTI_LETTURA = ['manuale' => 'Inserita a mano', 'accettazione' => 'Accettazione', 'intervento' => 'Intervento', 'consegna' => 'Consegna a officina esterna', 'ritiro' => 'Ritiro da officina esterna', 'collaudo' => 'Collaudo al rientro'];
const OFF_AREE_INTERNE = ['OFFICINA RAVENNA' => ['Officina Ravenna', 'Ravenna'], 'OFFICINA ALFONSINE' => ['Officina Alfonsine', 'Alfonsine']];

/** Schema 210. */
function off_tabelle(PDO $pdo, string $T): void
{
    // chiavi composte (id, azienda) per legare officine, magazzini e fornitori della stessa azienda
    if (!$pdo->query("SHOW INDEX FROM str_magazzini WHERE Key_name = 'uk_mag_idaz'")->fetch()) $pdo->exec('ALTER TABLE str_magazzini ADD UNIQUE KEY uk_mag_idaz (id, azienda_id)');
    if (!$pdo->query("SHOW INDEX FROM mezzi WHERE Key_name = 'uk_mezzi_idaz'")->fetch()) $pdo->exec('ALTER TABLE mezzi ADD UNIQUE KEY uk_mezzi_idaz (id, azienda_id)');
    $pdo->exec("CREATE TABLE IF NOT EXISTS off_officine (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, tipo VARCHAR(10) NOT NULL, nome VARCHAR(120) NOT NULL,
        magazzino_id INT NULL, fornitore_id INT NULL, indirizzo VARCHAR(200) NOT NULL DEFAULT '', latitudine DECIMAL(9,6) NULL, longitudine DECIMAL(9,6) NULL, raggio_m INT NOT NULL,
        note VARCHAR(500) NOT NULL DEFAULT '', attivo TINYINT(1) NOT NULL DEFAULT 1, creato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, creato_da VARCHAR(60) NOT NULL DEFAULT '',
        aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
        UNIQUE KEY uk_off_nome (azienda_id, nome), UNIQUE KEY uk_off_mag (magazzino_id), UNIQUE KEY uk_off_idaz (id, azienda_id), KEY k_off_forn (fornitore_id, azienda_id),
        CONSTRAINT fk_off_az FOREIGN KEY (azienda_id) REFERENCES aziende(id),
        CONSTRAINT fk_off_mag FOREIGN KEY (magazzino_id, azienda_id) REFERENCES str_magazzini(id, azienda_id),
        CONSTRAINT fk_off_forn FOREIGN KEY (fornitore_id, azienda_id) REFERENCES fornitori(id, azienda_id),
        CONSTRAINT ck_off_tipo CHECK (tipo IN ('interna', 'esterna')),
        CONSTRAINT ck_off_rif CHECK ((tipo = 'interna' AND magazzino_id IS NOT NULL AND fornitore_id IS NULL AND latitudine IS NULL AND longitudine IS NULL AND indirizzo = '')
            OR (tipo = 'esterna' AND fornitore_id IS NOT NULL AND magazzino_id IS NULL)),
        CONSTRAINT ck_off_coord CHECK ((latitudine IS NULL AND longitudine IS NULL) OR (latitudine BETWEEN -90 AND 90 AND longitudine BETWEEN -180 AND 180)),
        CONSTRAINT ck_off_raggio CHECK (raggio_m BETWEEN 20 AND 20000),
        CONSTRAINT ck_b_off_officine_attivo CHECK (attivo IN (0, 1))) $T");
    if (!colonna_esiste('mezzi_classi', 'proprietario_per_mezzo')) {
        $pdo->exec('ALTER TABLE mezzi_classi ADD COLUMN proprietario_azienda_id INT NULL, ADD COLUMN proprietario_fornitore_id INT NULL, ADD COLUMN proprietario_per_mezzo TINYINT(1) NOT NULL DEFAULT 0,
            ADD CONSTRAINT fk_mcl_paz FOREIGN KEY (proprietario_azienda_id) REFERENCES aziende(id),
            ADD CONSTRAINT fk_mcl_pforn FOREIGN KEY (proprietario_fornitore_id, azienda_id) REFERENCES fornitori(id, azienda_id),
            ADD CONSTRAINT ck_b_mezzi_classi_proprietario_per_mezzo CHECK (proprietario_per_mezzo IN (0, 1)),
            ADD CONSTRAINT ck_mcl_prop CHECK ((tipo = \'possesso\' OR (proprietario_azienda_id IS NULL AND proprietario_fornitore_id IS NULL AND proprietario_per_mezzo = 0))
                AND ((proprietario_azienda_id IS NOT NULL) + (proprietario_fornitore_id IS NOT NULL) + proprietario_per_mezzo) <= 1)');
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS off_mezzi (mezzo_id INT NOT NULL PRIMARY KEY, garanzia_km INT NULL, garanzia_ore INT NULL, garanzia_officina_id INT NULL,
        proprietario_fornitore_id INT NULL, note VARCHAR(500) NOT NULL DEFAULT '', creato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, creato_da VARCHAR(60) NOT NULL DEFAULT '',
        aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
        CONSTRAINT fk_offm_mz FOREIGN KEY (mezzo_id) REFERENCES mezzi(id),
        CONSTRAINT fk_offm_off FOREIGN KEY (garanzia_officina_id) REFERENCES off_officine(id),
        CONSTRAINT fk_offm_forn FOREIGN KEY (proprietario_fornitore_id) REFERENCES fornitori(id),
        CONSTRAINT ck_offm_gar CHECK ((garanzia_km IS NULL OR garanzia_km >= 0) AND (garanzia_ore IS NULL OR garanzia_ore >= 0))) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS off_letture (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, mezzo_id INT NOT NULL, letto_il DATETIME NOT NULL,
        km DECIMAL(10,1) NULL, ore DECIMAL(9,1) NULL, fonte VARCHAR(16) NOT NULL DEFAULT 'manuale', sostituzione TINYINT(1) NOT NULL DEFAULT 0, note VARCHAR(500) NOT NULL DEFAULT '',
        annullata_il DATETIME NULL, annullata_da VARCHAR(60) NOT NULL DEFAULT '', motivo_annullo VARCHAR(255) NOT NULL DEFAULT '',
        creato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, creato_da VARCHAR(60) NOT NULL DEFAULT '', KEY k_offl_mz (mezzo_id, letto_il),
        CONSTRAINT fk_offl_az FOREIGN KEY (azienda_id) REFERENCES aziende(id),
        CONSTRAINT fk_offl_mz FOREIGN KEY (mezzo_id, azienda_id) REFERENCES mezzi(id, azienda_id),
        CONSTRAINT ck_offl_val CHECK ((km IS NOT NULL OR ore IS NOT NULL) AND (km IS NULL OR km >= 0) AND (ore IS NULL OR ore >= 0)),
        CONSTRAINT ck_offl_fonte CHECK (fonte IN ('manuale', 'accettazione', 'intervento', 'consegna', 'ritiro')),
        CONSTRAINT ck_b_off_letture_sostituzione CHECK (sostituzione IN (0, 1)),
        CONSTRAINT ck_offl_sost CHECK (sostituzione = 0 OR note <> ''),
        CONSTRAINT ck_offl_ann CHECK ((annullata_il IS NULL AND annullata_da = '' AND motivo_annullo = '') OR (annullata_il IS NOT NULL AND motivo_annullo <> ''))) $T");
    // le due officine interne sulle aree che esistono già (da Project): magazzino dell'officina nuovo, senza coordinate (si scrivono nella pagina Officine)
    $st = $pdo->query("SELECT a.id, a.nome, d.azienda_id FROM aree a JOIN divisioni d ON d.id = a.divisione_id WHERE d.codice = 'strade' AND a.nome IN ('" . implode("','", array_keys(OFF_AREE_INTERNE)) . "')");
    foreach ($st->fetchAll() as $a) {
        [$nm, $mn] = OFF_AREE_INTERNE[$a['nome']]; $az = (int)$a['azienda_id'];
        $q = $pdo->prepare('SELECT id FROM str_magazzini WHERE azienda_id = ? AND nome = ?'); $q->execute([$az, $nm]); $mag = (int)$q->fetchColumn();
        if (!$mag) { $pdo->prepare("INSERT INTO str_magazzini (azienda_id, nome, area_id, note, creato_da) VALUES (?, ?, ?, 'Magazzino ricambi dell\\'officina (v350)', 'sistema (v350)')")->execute([$az, $nm, $a['id']]); $mag = (int)$pdo->lastInsertId(); }
        $pdo->prepare("INSERT IGNORE INTO off_officine (azienda_id, tipo, nome, magazzino_id, raggio_m, aggiornato, aggiornato_da, creato_da) VALUES (?, 'interna', ?, ?, ?, UTC_TIMESTAMP(), 'sistema (v350)', 'sistema (v350)')")
            ->execute([$az, $nm, $mag, (int)(PARAMETRI['off_raggio'][2] ?? 300)]);
    }
    // voce di menu accanto a «Mezzi e attrezzature» nei menu personalizzati
    if (tabella_esiste('menu_cfg')) $pdo->exec("INSERT IGNORE INTO menu_cfg (azienda_id, divisione_id, chiave, etichetta, padre, ordine, nascosta, aggiornato, aggiornato_da)
        SELECT azienda_id, divisione_id, 'strofficine', '', padre, COALESCE(ordine, 0) + 5, 0, UTC_TIMESTAMP(), 'aggiornamento' FROM menu_cfg m WHERE chiave = 'strrisorse'
        AND NOT EXISTS (SELECT 1 FROM (SELECT azienda_id, divisione_id FROM menu_cfg WHERE chiave = 'strofficine') x WHERE x.azienda_id = m.azienda_id AND x.divisione_id = m.divisione_id)");
    // ruoli dell'officina nelle divisioni Strade, con i permessi proposti (l'amministratore li cambia in Utenti e accessi)
    $insR = $pdo->prepare('INSERT IGNORE INTO ruoli_div (divisione_id, codice, nome, ordine) VALUES (?, ?, ?, ?)');
    $insP = $pdo->prepare('INSERT IGNORE INTO permessi_div (divisione_id, ruolo, funzione, livello) VALUES (?, ?, ?, ?)');
    foreach ($pdo->query("SELECT id FROM divisioni WHERE codice = 'strade'")->fetchAll(PDO::FETCH_COLUMN) as $d) {
        $insR->execute([$d, 'capo_officina', 'Capo officina', 95]); $insR->execute([$d, 'meccanico', 'Meccanico', 96]);
        foreach ($pdo->query("SELECT codice FROM ruoli_div WHERE divisione_id = $d")->fetchAll(PDO::FETCH_COLUMN) as $r)
            foreach (PERMESSI_DEFAULT_STRADE[$r] ?? [] as $f => $l) if ($f === 'str_officina' || in_array($r, ['capo_officina', 'meccanico'], true)) $insP->execute([$d, $r, $f, $l]);
    }
}

/* ---------- regole ---------- */

/** Proprietario del mezzo: [testo, fonte] dal titolo di possesso (ed eventualmente dalla scheda del mezzo). */
function off_proprietario(?array $cl, ?array $om): array
{
    if (!$cl || !$cl['id']) return ['', 'Titolo di possesso non indicato'];
    if ((int)$cl['proprietario_per_mezzo']) return $om && $om['pforn'] ? [$om['pforn'], 'Indicato sul mezzo (titolo «' . $cl['descrizione'] . '»)'] : ['', 'Da indicare sul mezzo (titolo «' . $cl['descrizione'] . '»)'];
    if ($cl['paz']) return [$cl['paz'], 'Dal titolo di possesso «' . $cl['descrizione'] . '»'];
    if ($cl['pforn']) return [$cl['pforn'], 'Dal titolo di possesso «' . $cl['descrizione'] . '»'];
    return ['', 'Proprietario non indicato sul titolo di possesso «' . $cl['descrizione'] . '»'];
}

/** Controlla una sequenza di letture (ordinate per data): null se va bene, altrimenti il problema. */
function off_sequenza_errore(array $L): ?string
{
    usort($L, fn($a, $b) => strcmp($a['letto_il'], $b['letto_il']) ?: ((int)($a['id'] ?? PHP_INT_MAX) <=> (int)($b['id'] ?? PHP_INT_MAX)));
    $ult = ['km' => null, 'ore' => null]; $prec = null;
    foreach ($L as $r) {
        if ((int)$r['sostituzione']) $ult = ['km' => null, 'ore' => null];
        foreach (['km' => 'km', 'ore' => 'ore'] as $k => $n)
            if ($r[$k] !== null && $r[$k] !== '') {
                if ($ult[$k] !== null && (float)$r[$k] < $ult[$k][0]) return "La lettura del " . off_quando($r['letto_il']) . " ($n " . off_num((float)$r[$k]) . ") è più bassa di quella del " . off_quando($ult[$k][1]) . " ($n " . off_num($ult[$k][0]) . "). Se il contatore è stato sostituito, indicalo nella lettura e scrivi il motivo nelle note.";
                $ult[$k] = [(float)$r[$k], $r['letto_il']];
            }
    }
    return null;
}
function off_quando(string $utc): string { return rec_locale($utc)->format('d/m/Y H:i'); }
function off_num(float $v): string { return number_format($v, $v == floor($v) ? 0 : 1, ',', '.'); }
/** Data e ora locali (gg/mm/aaaa o aaaa-mm-gg, hh:mm) → UTC per il database. */
function off_utc(string $data, string $ora): string
{
    $d = data_iso($data, 'Data della lettura') ?? errore('Indica la data della lettura.');
    $o = trim($ora) === '' ? '12:00' : trim($ora); if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $o)) errore('Ora della lettura non valida (hh:mm).');
    return (new DateTimeImmutable("$d $o:00", new DateTimeZone(PR_TZ)))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
}

/* ---------- dati ---------- */

function off_officine_elenco(int $az): array
{
    $o = [];
    foreach (db()->query("SELECT o.*, m.nome mag, m.indirizzo mind, m.latitudine mlat, m.longitudine mlon, a.nome area, f.ragione_sociale forn,
            (SELECT COUNT(*) FROM off_mezzi x WHERE x.garanzia_officina_id = o.id) n_gar" . (colonna_esiste('off_officine', 'cantiere_id') ? ", (SELECT CONCAT(k.codice, ' ', k.descrizione) FROM cantieri k WHERE k.id = o.cantiere_id) cant, (SELECT CONCAT(c.codice, ' ', c.descrizione) FROM centri_costo c WHERE c.id = o.centro_costo_id) cdc" : '') . "
        FROM off_officine o LEFT JOIN str_magazzini m ON m.id = o.magazzino_id LEFT JOIN aree a ON a.id = m.area_id LEFT JOIN fornitori f ON f.id = o.fornitore_id
        WHERE o.azienda_id = $az ORDER BY o.tipo DESC, o.attivo DESC, o.nome") as $r) {
        $int = $r['tipo'] === 'interna';
        $o[] = ['id' => (int)$r['id'], 'tipo' => $r['tipo'], 'nome' => $r['nome'], 'magazzinoId' => $r['magazzino_id'] ? (int)$r['magazzino_id'] : null, 'magazzino' => $r['mag'] ?? '',
            'area' => $r['area'] ?? '', 'fornitoreId' => $r['fornitore_id'] ? (int)$r['fornitore_id'] : null, 'fornitore' => $r['forn'] ?? '',
            'indirizzo' => $int ? (string)$r['mind'] : $r['indirizzo'], 'lat' => ($int ? $r['mlat'] : $r['latitudine']) !== null ? (float)($int ? $r['mlat'] : $r['latitudine']) : null,
            'lon' => ($int ? $r['mlon'] : $r['longitudine']) !== null ? (float)($int ? $r['mlon'] : $r['longitudine']) : null, 'raggio' => (int)$r['raggio_m'],
            'note' => $r['note'], 'attivo' => (int)$r['attivo'], 'usi' => (int)$r['n_gar'],
            'cantiereId' => isset($r['cantiere_id']) ? (int)$r['cantiere_id'] : null, 'cantiere' => $r['cant'] ?? '', 'centroCostoId' => isset($r['centro_costo_id']) ? (int)$r['centro_costo_id'] : null, 'centroCosto' => $r['cdc'] ?? '', 'aggiornato' => $r['aggiornato'], 'aggiornatoDa' => $r['aggiornato_da']];
    }
    return $o;
}

function off_coord($v, string $c, float $lim): ?float
{
    $s = str_replace(',', '.', trim((string)($v ?? ''))); if ($s === '') return null;
    if (!is_numeric($s) || abs((float)$s) > $lim) errore("$c non valida."); return round((float)$s, 6);
}

/* ---------- API ---------- */

function off_api(string $a): void
{
    $az = AZ(); $pdo = db();
    switch ($a) {
    case 'off_dati':
        $u = str_richiedi('str_officina');
        $mag = $pdo->query("SELECT m.id, m.nome, a.nome area, (SELECT o.id FROM off_officine o WHERE o.magazzino_id = m.id) off FROM str_magazzini m LEFT JOIN aree a ON a.id = m.area_id WHERE m.azienda_id = $az AND m.attivo = 1 ORDER BY m.nome")->fetchAll();
        $cl = $pdo->query("SELECT c.id, c.codice, c.descrizione, c.attivo, c.proprietario_azienda_id, c.proprietario_fornitore_id, c.proprietario_per_mezzo, c.manutenzioni_utilizzatore,
            (SELECT COUNT(*) FROM mezzi_amm x JOIN mezzi m ON m.id = x.mezzo_id WHERE x.possesso_id = c.id AND m.attivo = 1) n
            FROM mezzi_classi c WHERE c.azienda_id = $az AND c.tipo = 'possesso' ORDER BY c.codice")->fetchAll();
        json_out(['officine' => off_officine_elenco($az),
            'magazzini' => array_map(fn($m) => ['id' => (int)$m['id'], 'nome' => $m['nome'], 'area' => $m['area'] ?? '', 'officinaId' => $m['off'] ? (int)$m['off'] : null], $mag),
            'fornitori' => array_map(fn($f) => ['id' => (int)$f['id'], 'nome' => $f['ragione_sociale'], 'citta' => $f['citta']], $pdo->query("SELECT id, ragione_sociale, citta FROM fornitori WHERE azienda_id = $az AND attivo = 1 ORDER BY ragione_sociale")->fetchAll()),
            'aziende' => array_map(fn($x) => ['id' => (int)$x['id'], 'nome' => $x['nome']], $pdo->query('SELECT id, nome FROM aziende ORDER BY id')->fetchAll()),
            'titoli' => array_map(fn($c) => ['id' => (int)$c['id'], 'codice' => $c['codice'], 'descrizione' => $c['descrizione'], 'attivo' => (int)$c['attivo'], 'mezzi' => (int)$c['n'], 'manutenzioni' => (int)$c['manutenzioni_utilizzatore'],
                'proprietario' => (int)$c['proprietario_per_mezzo'] ? 'mezzo' : ($c['proprietario_azienda_id'] ? 'a' . $c['proprietario_azienda_id'] : ($c['proprietario_fornitore_id'] ? 'f' . $c['proprietario_fornitore_id'] : ''))], $cl),
            'cantieri' => array_map(fn($k) => ['id' => (int)$k['id'], 'nome' => $k['codice'] . ' ' . $k['descrizione'], 'areaId' => $k['area_id'] ? (int)$k['area_id'] : null],
                $pdo->query("SELECT k.id, k.codice, k.descrizione, k.area_id FROM v_cantieri_strade k WHERE k.azienda_id = $az AND k.attivo = 1 AND (k.codice LIKE 'OFF-%' OR k.area_id IN (SELECT g.area_id FROM off_officine o JOIN str_magazzini g ON g.id = o.magazzino_id WHERE o.tipo = 'interna')) ORDER BY k.codice")->fetchAll()),
            'centriCosto' => array_map(fn($c) => ['id' => (int)$c['id'], 'nome' => $c['codice'] . ' ' . $c['descrizione']], $pdo->query("SELECT id, codice, descrizione FROM centri_costo WHERE azienda_id = $az AND codice LIKE 'OFF%' ORDER BY codice")->fetchAll()),
            'raggio' => (int)param_strade($az, 'off_raggio'), 'modifica' => puo($u, 'str_officina', 'M') ? 1 : 0]);

    case 'off_officina_salva':
        $u = str_richiedi('str_officina', 'M'); $in = input(); $id = (int)($in['id'] ?? 0);
        $tipo = ($in['tipo'] ?? '') === 'interna' ? 'interna' : 'esterna';
        if ($id) { $q = $pdo->prepare('SELECT * FROM off_officine WHERE id = ? AND azienda_id = ?'); $q->execute([$id, $az]); $old = $q->fetch() ?: errore('Officina non trovata.', 404);
            if ($old['tipo'] !== $tipo) errore('Il tipo di un\'officina (interna o esterna) non si cambia: creane una nuova.'); }
        $nome = testo($in['nome'] ?? '', 120, true, 'Nome');
        $r = (int)($in['raggio'] ?? 0); if ($r < 20 || $r > 20000) errore('Il raggio deve essere tra 20 e 20.000 metri.');
        $lat = off_coord($in['lat'] ?? '', 'Latitudine', 90); $lon = off_coord($in['lon'] ?? '', 'Longitudine', 180);
        if (($lat === null) !== ($lon === null)) errore('Scrivi sia la latitudine sia la longitudine (o nessuna delle due).');
        $ind = testo($in['indirizzo'] ?? '', 200, false, 'Indirizzo'); $note = testo($in['note'] ?? '', 500, false, 'Note'); $att = empty($in['attivo']) ? 0 : 1;
        $q = $pdo->prepare('SELECT id FROM off_officine WHERE azienda_id = ? AND nome = ? AND id <> ?'); $q->execute([$az, $nome, $id]); if ($q->fetch()) errore('C\'è già un\'officina con questo nome.');
        $pdo->beginTransaction();
        if ($tipo === 'interna') {
            $mag = (int)($in['magazzinoId'] ?? 0); della_azienda('str_magazzini', $mag, 'Magazzino');
            $q = $pdo->prepare('SELECT id FROM off_officine WHERE magazzino_id = ? AND id <> ?'); $q->execute([$mag, $id]); if ($q->fetch()) errore('Questo magazzino è già di un\'altra officina.');
            if (!$pdo->query("SELECT area_id FROM str_magazzini WHERE id = $mag")->fetchColumn()) errore('Il magazzino dell\'officina interna deve avere l\'area (la sede): indicala nell\'anagrafica del magazzino.');
            // posizione e indirizzo stanno sul magazzino: un solo dato
            $pdo->prepare('UPDATE str_magazzini SET indirizzo = ?, latitudine = ?, longitudine = ? WHERE id = ?')->execute([$ind, $lat, $lon, $mag]);
            $v = ['tipo' => 'interna', 'nome' => $nome, 'magazzino_id' => $mag, 'fornitore_id' => null, 'indirizzo' => '', 'latitudine' => null, 'longitudine' => null];
            if (colonna_esiste('off_officine', 'cantiere_id')) {   // v353: cantiere delle ore dei meccanici (stessa posizione dell'officina, per la timbratura) e centro di costo
                $k = (int)($in['cantiereId'] ?? 0) ?: null; if ($k) { $q = $pdo->prepare("SELECT 1 FROM v_cantieri_strade WHERE id = ? AND azienda_id = ?"); $q->execute([$k, $az]); if (!$q->fetch()) errore('Cantiere non valido.');
                    $q = $pdo->prepare('SELECT id FROM off_officine WHERE cantiere_id = ? AND id <> ?'); $q->execute([$k, $id]); if ($q->fetch()) errore('Questo cantiere è già di un\'altra officina.');
                    $pdo->prepare('UPDATE cantieri SET latitudine = ?, longitudine = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute([$lat, $lon, $u['username'], $k]); }
                $c = (int)($in['centroCostoId'] ?? 0) ?: null; if ($c) della_azienda('centri_costo', $c, 'Centro di costo');
                $v['cantiere_id'] = $k; $v['centro_costo_id'] = $c;
            }
        } else {
            $f = (int)($in['fornitoreId'] ?? 0); della_azienda('fornitori', $f, 'Fornitore');
            $v = ['tipo' => 'esterna', 'nome' => $nome, 'magazzino_id' => null, 'fornitore_id' => $f, 'indirizzo' => $ind, 'latitudine' => $lat, 'longitudine' => $lon];
            if (colonna_esiste('off_officine', 'cantiere_id')) { $v['cantiere_id'] = null; $v['centro_costo_id'] = null; }
        }
        $v += ['raggio_m' => $r, 'note' => $note, 'attivo' => $att];
        if ($id) $pdo->prepare('UPDATE off_officine SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($v))) . ', aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute([...array_values($v), $u['username'], $id]);
        else { $pdo->prepare('INSERT INTO off_officine (' . implode(', ', array_keys($v)) . ', azienda_id, aggiornato, aggiornato_da) VALUES (' . str_repeat('?, ', count($v)) . '?, UTC_TIMESTAMP(), ?)')->execute([...array_values($v), $az, $u['username']]); $id = (int)$pdo->lastInsertId(); }
        $pdo->commit();
        registra('off_officina_salva', "$tipo $id $nome");
        json_out(['ok' => true, 'id' => $id]);

    case 'off_officina_elimina':
        str_richiedi('str_officina', 'M'); $id = (int)(input()['id'] ?? 0); della_azienda('off_officine', $id, 'Officina');
        verifica_eliminabile('off_officine', $id, 'il record dell\'officina', 'toglila da quei mezzi o segnala l\'officina come non attiva');
        $pdo->prepare('DELETE FROM off_officine WHERE id = ?')->execute([$id]);
        registra('off_officina_elimina', (string)$id); json_out(['ok' => true]);

    case 'off_titolo_salva':
        $u = str_richiedi('str_officina', 'M'); $in = input(); $id = (int)($in['id'] ?? 0);
        $q = $pdo->prepare("SELECT * FROM mezzi_classi WHERE id = ? AND azienda_id = ? AND tipo = 'possesso'"); $q->execute([$id, $az]); $c = $q->fetch() ?: errore('Titolo di possesso non trovato.', 404);
        if (array_key_exists('manutenzioni', $in)) {   // v351: manutenzioni a carico di chi usa il mezzo (IGSA), dato del titolo
            $pdo->prepare('UPDATE mezzi_classi SET manutenzioni_utilizzatore = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute([empty($in['manutenzioni']) ? 0 : 1, $u['username'], $id]);
            registra('off_titolo_salva', $c['codice'] . ' manutenzioni ' . (empty($in['manutenzioni']) ? 'no' : 'sì')); json_out(['ok' => true]); }
        $p = (string)($in['proprietario'] ?? ''); $pa = null; $pf = null; $pm = 0;
        if ($p === 'mezzo') $pm = 1;
        elseif (preg_match('/^a(\d+)$/', $p, $m)) { $pa = (int)$m[1]; if (!$pdo->query("SELECT 1 FROM aziende WHERE id = $pa")->fetchColumn()) errore('Azienda non valida.'); }
        elseif (preg_match('/^f(\d+)$/', $p, $m)) { $pf = (int)$m[1]; della_azienda('fornitori', $pf, 'Fornitore'); }
        elseif ($p !== '') errore('Proprietario non valido.');
        if (!$pm && (int)$c['proprietario_per_mezzo']) {   // tolto «sul singolo mezzo»: i fornitori scritti sui mezzi non varrebbero più
            $n = (int)$pdo->query("SELECT COUNT(*) FROM off_mezzi o JOIN mezzi_amm x ON x.mezzo_id = o.mezzo_id WHERE x.possesso_id = $id AND o.proprietario_fornitore_id IS NOT NULL")->fetchColumn();
            if ($n) errore("$n mezzi con questo titolo hanno il proprietario indicato sulla scheda: toglilo prima dalle schede, poi cambia il titolo.");
        }
        $pdo->prepare('UPDATE mezzi_classi SET proprietario_azienda_id = ?, proprietario_fornitore_id = ?, proprietario_per_mezzo = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute([$pa, $pf, $pm, $u['username'], $id]);
        registra('off_titolo_salva', $c['codice'] . ' ' . ($p ?: 'nessuno')); json_out(['ok' => true]);

    case 'off_mezzo':
        $u = str_richiedi('str_officina'); $id = (int)($_GET['id'] ?? 0); della_azienda('mezzi', $id, 'Mezzo');
        $cl = $pdo->query("SELECT c.id, c.codice, c.descrizione, c.proprietario_per_mezzo, a.nome paz, f.ragione_sociale pforn FROM mezzi_amm x JOIN mezzi_classi c ON c.id = x.possesso_id
            LEFT JOIN aziende a ON a.id = c.proprietario_azienda_id LEFT JOIN fornitori f ON f.id = c.proprietario_fornitore_id WHERE x.mezzo_id = $id")->fetch() ?: null;
        $om = $pdo->query("SELECT o.*, f.ragione_sociale pforn, g.nome goff FROM off_mezzi o LEFT JOIN fornitori f ON f.id = o.proprietario_fornitore_id LEFT JOIN off_officine g ON g.id = o.garanzia_officina_id WHERE o.mezzo_id = $id")->fetch() ?: null;
        [$prop, $fonte] = off_proprietario($cl, $om);
        $gdoc = $pdo->query("SELECT MAX(d.scadenza) s, COUNT(*) n FROM documenti_mezzi x JOIN mezzi_doc_tipi t ON t.id = x.tipo_id JOIN documenti d ON d.id = x.documento_id WHERE x.mezzo_id = $id AND t.codice = 'garanzia'")->fetch();
        $L = array_map(fn($r) => ['id' => (int)$r['id'], 'lettoIl' => $r['letto_il'], 'quando' => off_quando($r['letto_il']), 'km' => $r['km'] !== null ? (float)$r['km'] : null, 'ore' => $r['ore'] !== null ? (float)$r['ore'] : null,
            'fonte' => OFF_FONTI_LETTURA[$r['fonte']] ?? $r['fonte'], 'manuale' => $r['fonte'] === 'manuale' ? 1 : 0, 'sostituzione' => (int)$r['sostituzione'], 'note' => $r['note'], 'da' => $r['creato_da'],
            'annullata' => $r['annullata_il'] ? ['quando' => off_quando($r['annullata_il']), 'da' => $r['annullata_da'], 'motivo' => $r['motivo_annullo']] : null],
            $pdo->query("SELECT * FROM off_letture WHERE mezzo_id = $id ORDER BY letto_il DESC, id DESC LIMIT 200")->fetchAll());
        $gps = tabella_esiste('rec_mezzi') ? $pdo->query("SELECT km_totali, ore_totali, fix_gps FROM rec_mezzi WHERE mezzo_id = $id ORDER BY fix_gps DESC LIMIT 1")->fetch() : null;
        json_out(['possesso' => $cl ? $cl['codice'] . ' ' . $cl['descrizione'] : '', 'perMezzo' => $cl ? (int)$cl['proprietario_per_mezzo'] : 0, 'proprietario' => $prop, 'fonteProprietario' => $fonte,
            'proprietarioFornitoreId' => $om && $om['proprietario_fornitore_id'] ? (int)$om['proprietario_fornitore_id'] : null,
            'garanzia' => ['fino' => $gdoc['s'] ?: null, 'documenti' => (int)$gdoc['n'], 'km' => isset($om['garanzia_km']) ? (int)$om['garanzia_km'] : null, 'ore' => isset($om['garanzia_ore']) ? (int)$om['garanzia_ore'] : null,
                'officinaId' => $om && $om['garanzia_officina_id'] ? (int)$om['garanzia_officina_id'] : null, 'officina' => $om['goff'] ?? '', 'note' => $om['note'] ?? ''],
            'letture' => $L, 'gps' => $gps && $gps['fix_gps'] ? ['km' => $gps['km_totali'] !== null ? (float)$gps['km_totali'] : null, 'ore' => $gps['ore_totali'] !== null ? (float)$gps['ore_totali'] : null, 'quando' => off_quando($gps['fix_gps'])] : null,
            'officineEsterne' => array_values(array_map(fn($o) => ['id' => $o['id'], 'nome' => $o['nome'] . ($o['attivo'] ? '' : ' (non attiva)')], array_filter(off_officine_elenco($az), fn($o) => $o['tipo'] === 'esterna'))),
            'fornitori' => $cl && (int)$cl['proprietario_per_mezzo'] ? array_map(fn($f) => ['id' => (int)$f['id'], 'nome' => $f['ragione_sociale']], $pdo->query("SELECT id, ragione_sociale FROM fornitori WHERE azienda_id = $az AND attivo = 1 ORDER BY ragione_sociale")->fetchAll()) : [],
            'modifica' => puo($u, 'str_officina', 'M') ? 1 : 0]);

    case 'off_mezzo_salva':
        $u = str_richiedi('str_officina', 'M'); $in = input(); $id = (int)($in['mezzoId'] ?? 0); della_azienda('mezzi', $id, 'Mezzo');
        $num = function ($k, $n) use ($in) { $s = trim((string)($in[$k] ?? '')); if ($s === '') return null; $s = str_replace('.', '', $s); if (!ctype_digit($s) || strlen($s) > 9) errore("$n non valido (numero intero)."); return (int)$s; };
        $gkm = $num('garanziaKm', 'Garanzia fino a km'); $gore = $num('garanziaOre', 'Garanzia fino a ore');
        $go = (int)($in['garanziaOfficinaId'] ?? 0) ?: null;
        if ($go) { $q = $pdo->prepare("SELECT 1 FROM off_officine WHERE id = ? AND azienda_id = ? AND tipo = 'esterna'"); $q->execute([$go, $az]); if (!$q->fetch()) errore('L\'officina della garanzia deve essere un\'officina esterna di questa azienda.'); }
        $pf = (int)($in['proprietarioFornitoreId'] ?? 0) ?: null;
        if ($pf) { della_azienda('fornitori', $pf, 'Proprietario');
            if (!(int)$pdo->query("SELECT c.proprietario_per_mezzo FROM mezzi_amm x JOIN mezzi_classi c ON c.id = x.possesso_id WHERE x.mezzo_id = $id")->fetchColumn())
                errore('Il proprietario si indica sul mezzo solo se il suo titolo di possesso dice «sul singolo mezzo» (leasing, noleggio): altrimenti vale quello del titolo.'); }
        $note = testo($in['note'] ?? '', 500, false, 'Note');
        if ($gkm === null && $gore === null && !$go && !$pf && $note === '') $pdo->prepare('DELETE FROM off_mezzi WHERE mezzo_id = ?')->execute([$id]);   // riga vuota: nessun dato da tenere
        else $pdo->prepare('INSERT INTO off_mezzi (mezzo_id, garanzia_km, garanzia_ore, garanzia_officina_id, proprietario_fornitore_id, note, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)
            ON DUPLICATE KEY UPDATE garanzia_km = VALUES(garanzia_km), garanzia_ore = VALUES(garanzia_ore), garanzia_officina_id = VALUES(garanzia_officina_id),
            proprietario_fornitore_id = VALUES(proprietario_fornitore_id), note = VALUES(note), aggiornato = VALUES(aggiornato), aggiornato_da = VALUES(aggiornato_da)')->execute([$id, $gkm, $gore, $go, $pf, $note, $u['username']]);
        registra('off_mezzo_salva', (string)$id); json_out(['ok' => true]);

    case 'off_lettura_salva':
        $u = str_richiedi('str_officina', 'M'); $in = input(); $id = (int)($in['mezzoId'] ?? 0); della_azienda('mezzi', $id, 'Mezzo');
        $quando = off_utc((string)($in['data'] ?? ''), (string)($in['ora'] ?? ''));
        if (strtotime($quando . ' UTC') > time() + 600) errore('La lettura non può essere nel futuro.');
        $v = function ($k, $n, $max) use ($in) { $s = str_replace(['.', ','], ['', '.'], trim((string)($in[$k] ?? ''))); if ($s === '') return null; if (!is_numeric($s) || (float)$s < 0 || (float)$s > $max) errore("$n non valido."); return round((float)$s, 1); };
        $km = $v('km', 'Km', 99999999); $ore = $v('ore', 'Ore', 9999999);
        if ($km === null && $ore === null) errore('Scrivi i km, le ore o entrambi.');
        $sost = empty($in['sostituzione']) ? 0 : 1; $note = testo($in['note'] ?? '', 500, false, 'Note');
        if ($sost && $note === '') errore('Per il contatore sostituito scrivi nelle note che cosa è successo.');
        $pdo->beginTransaction();
        $pdo->query("SELECT id FROM mezzi WHERE id = $id FOR UPDATE");   // una lettura alla volta per mezzo
        $L = $pdo->query("SELECT id, letto_il, km, ore, sostituzione FROM off_letture WHERE mezzo_id = $id AND annullata_il IS NULL")->fetchAll();
        $L[] = ['id' => null, 'letto_il' => $quando, 'km' => $km, 'ore' => $ore, 'sostituzione' => $sost];
        if ($e = off_sequenza_errore($L)) { $pdo->rollBack(); errore($e); }
        $pdo->prepare("INSERT INTO off_letture (azienda_id, mezzo_id, letto_il, km, ore, fonte, sostituzione, note) VALUES (?, ?, ?, ?, ?, 'manuale', ?, ?)")->execute([$az, $id, $quando, $km, $ore, $sost, $note]);
        $pdo->commit();
        registra('off_lettura_salva', "$id " . ($km ?? '') . ' km ' . ($ore ?? '') . ' ore'); json_out(['ok' => true]);

    case 'off_lettura_annulla':
        $u = str_richiedi('str_officina', 'M'); $in = input(); $lid = (int)($in['id'] ?? 0); della_azienda('off_letture', $lid, 'Lettura');
        $mot = testo($in['motivo'] ?? '', 255, true, 'Motivo');
        $r = $pdo->query("SELECT * FROM off_letture WHERE id = $lid")->fetch();
        if ($r['annullata_il']) errore('La lettura è già annullata.');
        if ($r['fonte'] !== 'manuale') errore('Questa lettura viene da un documento (' . (OFF_FONTI_LETTURA[$r['fonte']] ?? $r['fonte']) . '): si corregge dal documento.');
        $pdo->beginTransaction(); $mz = (int)$r['mezzo_id'];
        $pdo->query("SELECT id FROM mezzi WHERE id = $mz FOR UPDATE");
        $L = $pdo->query("SELECT id, letto_il, km, ore, sostituzione FROM off_letture WHERE mezzo_id = $mz AND annullata_il IS NULL AND id <> $lid")->fetchAll();
        if ($e = off_sequenza_errore($L)) { $pdo->rollBack(); errore('Senza questa lettura la sequenza non torna: ' . $e . ' Annulla prima le letture successive.'); }
        $pdo->prepare('UPDATE off_letture SET annullata_il = UTC_TIMESTAMP(), annullata_da = ?, motivo_annullo = ? WHERE id = ?')->execute([$u['username'], $mot, $lid]);
        $pdo->commit();
        registra('off_lettura_annulla', "$lid $mot"); json_out(['ok' => true]);
    }
    errore('Azione sconosciuta.');
}

/* ---------- v351: titolo di possesso in un solo posto ----------
 * Il titolo è quello di Project (mezzi_amm.possesso_id). Il vecchio testo libero «Proprietà» (mezzi.proprieta) e il testo del registro gasolio
 * (mezzi_gasolio.titolo_possesso) si tolgono: prima si copiano in conv_proprieta / conv_gas_titolo (nulla si perde) e le altre informazioni che contenevano
 * diventano dati: «iscritto al REN noleggi» (mezzi.ren_noleggi), «non revisioniamo» (mezzi.revisione_sospesa con il motivo),
 * «le manutenzioni sono a carico di IGSA» (mezzi_classi.manutenzioni_utilizzatore, sul titolo); il resto va nelle note del mezzo.
 * Il titolo che il testo indicava si confronta con quello di Project: le differenze restano nei controlli di integrità finché non si correggono in Project.
 * La garanzia «fino al» è la scadenza del documento Garanzia del mezzo: off_mezzi.garanzia_fino si toglie (era un secondo posto per la stessa data). */
const OFF_TESTO_TITOLO = [   // solo per leggere il vecchio testo (una volta): frase del titolo → codice del titolo di Project
    "/^propriet[aà]'?\s+igsa(\s+srl)?/iu" => 'P-01', "/^contratto affitto ramo d'azienda gsa/iu" => 'P-02', "/^contratto affitto ramo d'azienda intergeos/iu" => 'P-03',
    '/^usufrutto da gsa a igsa/iu' => 'P-04', '/^usufrutto da intergeos a igsa/iu' => 'P-05', '/^sublocato da gsa/iu' => 'P-06', '/^sublocato da intergeos/iu' => 'P-07',
    "/^propriet[aà]'?\s+intergeos/iu" => 'P-10', '/^locatario igsa(\s+srl)?/iu' => 'P-12', '/^subentro leasing da (gsa|intergeos) a igsa(\s+srl)?/iu' => 'P-12'];

/** Schema 211. */
function off_351(PDO $pdo, string $T): void
{
    if (!colonna_esiste('mezzi', 'revisione_sospesa'))
        $pdo->exec("ALTER TABLE mezzi ADD COLUMN ren_noleggi TINYINT(1) NOT NULL DEFAULT 0, ADD COLUMN revisione_sospesa TINYINT(1) NOT NULL DEFAULT 0, ADD COLUMN revisione_sospesa_motivo VARCHAR(255) NOT NULL DEFAULT '',
            ADD CONSTRAINT ck_b_mezzi_ren_noleggi CHECK (ren_noleggi IN (0, 1)), ADD CONSTRAINT ck_b_mezzi_revisione_sospesa CHECK (revisione_sospesa IN (0, 1)),
            ADD CONSTRAINT ck_mz_rev_sosp CHECK ((revisione_sospesa = 1 AND revisione_sospesa_motivo <> '') OR (revisione_sospesa = 0 AND revisione_sospesa_motivo = ''))");
    if (!colonna_esiste('mezzi_classi', 'manutenzioni_utilizzatore'))
        $pdo->exec("ALTER TABLE mezzi_classi ADD COLUMN manutenzioni_utilizzatore TINYINT(1) NOT NULL DEFAULT 0, ADD CONSTRAINT ck_b_mezzi_classi_manutenzioni_utilizzatore CHECK (manutenzioni_utilizzatore IN (0, 1)),
            ADD CONSTRAINT ck_mcl_manut CHECK (tipo = 'possesso' OR manutenzioni_utilizzatore = 0)");
    if (colonna_esiste('mezzi', 'proprieta')) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS conv_proprieta (mezzo_id INT NOT NULL PRIMARY KEY, testo VARCHAR(200) NOT NULL, titolo_testo VARCHAR(12) NOT NULL DEFAULT '', possesso_id INT NULL,
            congruente TINYINT(1) NULL, ren TINYINT(1) NOT NULL DEFAULT 0, revisione VARCHAR(255) NOT NULL DEFAULT '', manutenzioni TINYINT(1) NOT NULL DEFAULT 0, nelle_note VARCHAR(255) NOT NULL DEFAULT '',
            migrato_il DATETIME NOT NULL, CONSTRAINT fk_cpr_mz FOREIGN KEY (mezzo_id) REFERENCES mezzi(id), CONSTRAINT fk_cpr_pos FOREIGN KEY (possesso_id) REFERENCES mezzi_classi(id)) $T");
        $cod = []; foreach ($pdo->query("SELECT id, azienda_id, codice FROM mezzi_classi WHERE tipo = 'possesso'") as $c) $cod[(int)$c['id']] = $c['codice'];
        $ins = $pdo->prepare('INSERT IGNORE INTO conv_proprieta (mezzo_id, testo, titolo_testo, possesso_id, congruente, ren, revisione, manutenzioni, nelle_note, migrato_il) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())');
        $upd = $pdo->prepare("UPDATE mezzi SET ren_noleggi = ?, revisione_sospesa = ?, revisione_sospesa_motivo = ?, note = ? WHERE id = ?");
        $manut = []; $luoghi = ['alfonsine' => 'Alfonsine'];   // l'unico nome di luogo nei testi da convertire (vedi conv_proprieta)
        foreach ($pdo->query("SELECT m.id, m.proprieta, m.note, x.possesso_id FROM mezzi m LEFT JOIN mezzi_amm x ON x.mezzo_id = m.id WHERE m.proprieta <> ''")->fetchAll() as $m) {
            $t = trim($m['proprieta']); $tit = ''; $resto = $t;
            foreach (OFF_TESTO_TITOLO as $re => $c) if (preg_match($re, $t, $mm)) { $tit = $c; $resto = trim(mb_substr($t, mb_strlen($mm[0]))); break; }
            $ren = 0; $man = 0; $alt = [];
            foreach (preg_split('/\s+-\s+|^\s*[,-]\s*|,\s+(?=le manutenzioni)/iu', $resto) as $s) {
                $s = trim(ltrim(trim($s), '*,')); if ($s === '') continue;
                if (preg_match('/ren\s+noleggi/iu', $s)) { $ren = 1; continue; }
                if (preg_match('/manutenzioni sono a carico di igsa/iu', $s)) { $man = 1; continue; }
                $alt[] = $s;
            }
            $altri = $alt ? off_frase(implode(' - ', $alt), $luoghi) : '';
            $rev = $altri !== '' && preg_match('/revision/iu', $altri) ? mb_substr($altri, 0, 255) : '';
            $nota = $tit === '' ? $t : ($rev === '' ? $altri : '');   // testo non riconosciuto: tutto nelle note
            $pos = $m['possesso_id'] !== null ? (int)$m['possesso_id'] : null;
            $cong = $tit === '' || $pos === null ? null : (int)(($cod[$pos] ?? '') === $tit);
            $ins->execute([(int)$m['id'], $t, $tit, $pos, $cong, $ren, $rev, $man, mb_substr($nota, 0, 255)]);
            $note = $m['note']; if ($nota !== '') $note = trim(trim((string)$note) . (trim((string)$note) !== '' ? "\n" : '') . 'Dalla vecchia «Proprietà»: ' . $nota);
            $upd->execute([$ren, $rev !== '' ? 1 : 0, $rev, $note, (int)$m['id']]);
            if ($man && $pos) $manut[$pos] = 1;
        }
        foreach (array_keys($manut) as $p) $pdo->exec("UPDATE mezzi_classi SET manutenzioni_utilizzatore = 1 WHERE id = $p");
        $pdo->exec('ALTER TABLE mezzi DROP COLUMN proprieta');
    }
    if (tabella_esiste('mezzi_gasolio') && colonna_esiste('mezzi_gasolio', 'titolo_possesso')) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS conv_gas_titolo (mezzo_id INT NOT NULL PRIMARY KEY, testo VARCHAR(160) NOT NULL, migrato_il DATETIME NOT NULL, CONSTRAINT fk_cgt_mz FOREIGN KEY (mezzo_id) REFERENCES mezzi(id)) $T");
        $pdo->exec("INSERT IGNORE INTO conv_gas_titolo (mezzo_id, testo, migrato_il) SELECT mezzo_id, titolo_possesso, UTC_TIMESTAMP() FROM mezzi_gasolio WHERE titolo_possesso <> ''");
        $pdo->exec('ALTER TABLE mezzi_gasolio DROP COLUMN titolo_possesso');
    }
    if (tabella_esiste('off_mezzi') && colonna_esiste('off_mezzi', 'garanzia_fino') && !(int)$pdo->query('SELECT COUNT(*) FROM off_mezzi WHERE garanzia_fino IS NOT NULL')->fetchColumn())
        $pdo->exec('ALTER TABLE off_mezzi DROP COLUMN garanzia_fino');   // se qualcuno l'avesse già scritta, la colonna resta e la segnalano i controlli di integrità
}
/** Testo scritto tutto maiuscolo → frase (maiuscola all'inizio di ogni frase, nomi di luogo delle aree con la maiuscola). */
function off_frase(string $t, array $luoghi): string
{
    if (preg_match('/\p{Ll}/u', $t) && !preg_match('/\b\p{Lu}{4,}\b/u', $t)) return $t;   // già scritto bene
    $t = mb_strtolower($t);
    $t = preg_replace_callback('/(^|[.!?]\s+)(\p{Ll})/u', fn($m) => $m[1] . mb_strtoupper($m[2]), $t);
    return preg_replace_callback('/\p{L}+/u', fn($m) => $luoghi[$m[0]] ?? $m[0], $t);
}
/** Titolo di possesso (da Project) di un mezzo, per le schede e le stampe. */
const OFF_SQL_TITOLO = "(SELECT c.descrizione FROM mezzi_amm xa JOIN mezzi_classi c ON c.id = xa.possesso_id WHERE xa.mezzo_id = %s)";

/* ---------- v353: ordini di lavoro e interventi d'officina (fase 2) ----------
 * Ordine di lavoro (ODO): documento del motore. Testata: data di accettazione, area = sede dell'officina che lo gestisce, oggetto = lavoro richiesto,
 * stato (aperto, pronto, chiuso, annullato; «in lavorazione» si vede quando un ordine aperto ha interventi: non è un dato da aggiornare).
 * off_odl: mezzo, officina (interna o esterna: il tipo si legge dall'officina), causa (elenco off_cause), mezzo fermo, motivo dell'esterna.
 * Data prevista di ritiro: storico in off_odl_ritiro (la valida è l'ultima). Anomalie del mezzo collegate con str_anomalie.odl_id.
 * Intervento (INT): prestazione di genere «officina» sul cantiere dell'officina interna, con le stesse righe della prestazione (persone → ore in rilevazione)
 * e le lavorazioni codificate con le ore (off_int_lavorazioni, per il tempario). La lettura di km e ore si registra in off_letture, legata al documento. */
const OFF_STATI_ODL = ['aperto' => 'Aperto', 'pronto' => 'Pronto per il ritiro', 'chiuso' => 'Chiuso (riconsegnato)', 'annullato' => 'Annullato'];
const OFF_CAUSE_BASE = [['guasto', 'Guasto', 1], ['incidente', 'Incidente', 1], ['tagliando', 'Tagliando o manutenzione programmata', 0], ['revisione', 'Revisione o verifica periodica', 0],
    ['pneumatici', 'Pneumatici', 0], ['controllo', 'Controllo', 0], ['allestimento', 'Allestimento o modifica', 0], ['altro', 'Altro', 0]];
const OFF_CENTRI_SEDI = ['OFFICINA RAVENNA' => 'OFF001001001', 'OFFICINA ALFONSINE' => 'OFF001002001'];   // centri di costo Project delle due officine (scelta del 12/12)
const OFF_LAVORAZIONI_BASE = [   // prima proposta (documento «Lavorazioni standard»): si correggono nella pagina Officina
    ['MAN-TAG', 'Manutenzione programmata', 'Tagliando completo (olio motore e filtri)'],
    ['MAN-OLM', 'Manutenzione programmata', 'Sostituzione olio motore e filtro olio'],
    ['MAN-FAR', 'Manutenzione programmata', 'Sostituzione filtro aria'],
    ['MAN-FCA', 'Manutenzione programmata', 'Sostituzione filtro carburante e separatore acqua'],
    ['MAN-FAB', 'Manutenzione programmata', 'Sostituzione filtro abitacolo'],
    ['MAN-IDR', 'Manutenzione programmata', 'Sostituzione olio e filtri impianto idraulico'],
    ['MAN-CAM', 'Manutenzione programmata', 'Sostituzione olio cambio'],
    ['MAN-DIF', 'Manutenzione programmata', 'Sostituzione olio differenziale e riduttori'],
    ['MAN-REF', 'Manutenzione programmata', 'Sostituzione liquido di raffreddamento'],
    ['MAN-ADB', 'Manutenzione programmata', 'Controllo e rabbocco AdBlue, filtro AdBlue'],
    ['MAN-ING', 'Manutenzione programmata', 'Ingrassaggio generale'],
    ['MAN-CIN', 'Manutenzione programmata', 'Sostituzione cinghie e tenditori'],
    ['FRE-PAS', 'Freni', 'Sostituzione pastiglie (per asse)'],
    ['FRE-DIS', 'Freni', 'Sostituzione dischi e pastiglie (per asse)'],
    ['FRE-GAN', 'Freni', 'Sostituzione ganasce e tamburi (per asse)'],
    ['FRE-PNE', 'Freni', 'Controllo e riparazione impianto frenante pneumatico (valvole, essiccatore)'],
    ['FRE-LIQ', 'Freni', 'Sostituzione liquido freni'],
    ['PNE-SOS', 'Pneumatici', 'Sostituzione pneumatico (per pneumatico)'],
    ['PNE-STA', 'Pneumatici', 'Cambio stagionale (treno completo)'],
    ['PNE-RIP', 'Pneumatici', 'Riparazione foratura'],
    ['PNE-ALL', 'Pneumatici', 'Equilibratura e convergenza'],
    ['PNE-CON', 'Pneumatici', 'Controllo pressione e battistrada (giro completo)'],
    ['ELE-BAT', 'Impianto elettrico', 'Sostituzione batteria'],
    ['ELE-ALT', 'Impianto elettrico', 'Sostituzione alternatore o motorino di avviamento'],
    ['ELE-LUC', 'Impianto elettrico', 'Riparazione luci e segnalazioni (anche lampeggianti e frecce)'],
    ['ELE-DIA', 'Impianto elettrico', 'Diagnosi elettronica con strumento'],
    ['ELE-TAC', 'Impianto elettrico', 'Intervento sul tachigrafo (non la verifica periodica)'],
    ['IDR-TUB', 'Impianto idraulico', 'Sostituzione tubo idraulico'],
    ['IDR-CIL', 'Impianto idraulico', 'Revisione cilindro idraulico'],
    ['IDR-POM', 'Impianto idraulico', 'Sostituzione o revisione pompa idraulica'],
    ['MOT-DIA', 'Motore', 'Diagnosi guasto motore'],
    ['MOT-INI', 'Motore', 'Sostituzione iniettori'],
    ['MOT-TUR', 'Motore', 'Sostituzione turbina'],
    ['MOT-FAP', 'Motore', 'Pulizia o rigenerazione filtro antiparticolato'],
    ['MOT-RAD', 'Motore', 'Sostituzione radiatore o pompa acqua'],
    ['TRA-FRI', 'Trasmissione', 'Sostituzione frizione'],
    ['TRA-SOS', 'Sospensioni e sterzo', 'Sostituzione ammortizzatori o molle (per asse)'],
    ['TRA-SOF', 'Sospensioni e sterzo', 'Sostituzione soffietti sospensione pneumatica'],
    ['TRA-STE', 'Sospensioni e sterzo', 'Riparazione sterzo, testine e tiranti'],
    ['SOT-CIN', 'Sottocarro', 'Sostituzione cingoli, rulli o ruote dentate'],
    ['SOT-DEN', 'Sottocarro', 'Sostituzione denti e lame della benna'],
    ['CAR-RIP', 'Carrozzeria', 'Riparazione carrozzeria o telaio'],
    ['CAR-VET', 'Carrozzeria', 'Sostituzione cristallo o specchio'],
    ['CAR-SAL', 'Carrozzeria', 'Saldature su telaio o attrezzatura'],
    ['CLI-REV', 'Climatizzazione', 'Ricarica e controllo climatizzatore'],
    ['CTR-PRE', 'Controlli', 'Controllo prima della revisione'],
    ['CTR-SIC', 'Controlli', 'Controllo dispositivi di sicurezza (estintore, cassetta, segnaletica a bordo)'],
    ['CTR-SOL', 'Controlli', 'Verifica periodica dell\'attrezzatura di sollevamento'],
    ['CTR-GEN', 'Controlli', 'Controllo generale al rientro da un cantiere'],
    ['VAR-SOC', 'Varie', 'Soccorso o intervento fuori sede'],
    ['VAR-LAV', 'Varie', 'Lavaggio e pulizia'],
    ['VAR-ALT', 'Varie', 'Altra lavorazione (descrizione libera)'],
];

/** Schema 213. */
function off_353(PDO $pdo, string $T): void
{
    // officina interna: cantiere dove lavorano i meccanici (ore in rilevazione) e centro di costo dell'officina
    if (!colonna_esiste('off_officine', 'cantiere_id'))
        $pdo->exec("ALTER TABLE off_officine ADD COLUMN cantiere_id INT NULL, ADD COLUMN centro_costo_id INT NULL, ADD UNIQUE KEY uk_off_cant (cantiere_id),
            ADD CONSTRAINT fk_off_cant FOREIGN KEY (cantiere_id) REFERENCES cantieri(id), ADD CONSTRAINT fk_off_cdc FOREIGN KEY (centro_costo_id) REFERENCES centri_costo(id),
            ADD CONSTRAINT ck_off_interna CHECK (tipo = 'interna' OR (cantiere_id IS NULL AND centro_costo_id IS NULL))");
    $pdo->exec("CREATE TABLE IF NOT EXISTS off_cause (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, codice VARCHAR(20) NOT NULL, nome VARCHAR(120) NOT NULL, fermo TINYINT(1) NOT NULL DEFAULT 0,
        ordine SMALLINT NOT NULL DEFAULT 0, attivo TINYINT(1) NOT NULL DEFAULT 1, creato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, creato_da VARCHAR(60) NOT NULL DEFAULT '', aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
        UNIQUE KEY uk_offc (azienda_id, codice), CONSTRAINT fk_offc_az FOREIGN KEY (azienda_id) REFERENCES aziende(id),
        CONSTRAINT ck_b_off_cause_fermo CHECK (fermo IN (0, 1)), CONSTRAINT ck_b_off_cause_attivo CHECK (attivo IN (0, 1))) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS off_lavorazioni (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, codice VARCHAR(20) NOT NULL, gruppo VARCHAR(80) NOT NULL DEFAULT '', nome VARCHAR(200) NOT NULL,
        ore_standard DECIMAL(6,2) NULL, attivo TINYINT(1) NOT NULL DEFAULT 1, creato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, creato_da VARCHAR(60) NOT NULL DEFAULT '', aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
        UNIQUE KEY uk_offlav (azienda_id, codice), CONSTRAINT fk_offlav_az FOREIGN KEY (azienda_id) REFERENCES aziende(id),
        CONSTRAINT ck_offlav_ore CHECK (ore_standard IS NULL OR ore_standard > 0), CONSTRAINT ck_b_off_lavorazioni_attivo CHECK (attivo IN (0, 1))) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS off_lav_categorie (lavorazione_id INT NOT NULL, categoria_id INT NOT NULL, PRIMARY KEY (lavorazione_id, categoria_id),
        CONSTRAINT fk_offlc_l FOREIGN KEY (lavorazione_id) REFERENCES off_lavorazioni(id) ON DELETE CASCADE, CONSTRAINT fk_offlc_c FOREIGN KEY (categoria_id) REFERENCES mezzi_classi(id)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS off_odl (id INT AUTO_INCREMENT PRIMARY KEY, testa_id INT NOT NULL, mezzo_id INT NOT NULL, officina_id INT NOT NULL, causa_id INT NOT NULL,
        fermo TINYINT(1) NOT NULL DEFAULT 0, motivo_esterna VARCHAR(255) NOT NULL DEFAULT '',
        UNIQUE KEY uk_offodl_testa (testa_id), KEY k_offodl_mz (mezzo_id),
        CONSTRAINT fk_offodl_testa FOREIGN KEY (testa_id) REFERENCES md_teste(id) ON DELETE CASCADE, CONSTRAINT fk_offodl_mz FOREIGN KEY (mezzo_id) REFERENCES mezzi(id),
        CONSTRAINT fk_offodl_off FOREIGN KEY (officina_id) REFERENCES off_officine(id), CONSTRAINT fk_offodl_causa FOREIGN KEY (causa_id) REFERENCES off_cause(id),
        CONSTRAINT ck_b_off_odl_fermo CHECK (fermo IN (0, 1))) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS off_odl_ritiro (id INT AUTO_INCREMENT PRIMARY KEY, odl_id INT NOT NULL, data DATE NOT NULL, motivo VARCHAR(255) NOT NULL DEFAULT '',
        creato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, creato_da VARCHAR(60) NOT NULL DEFAULT '', KEY k_offr (odl_id, id), CONSTRAINT fk_offr_odl FOREIGN KEY (odl_id) REFERENCES off_odl(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS off_odl_eventi (id INT AUTO_INCREMENT PRIMARY KEY, odl_id INT NOT NULL, stato VARCHAR(12) NOT NULL, nota VARCHAR(500) NOT NULL DEFAULT '',
        creato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, creato_da VARCHAR(60) NOT NULL DEFAULT '', KEY k_offe (odl_id, id), CONSTRAINT fk_offe_odl FOREIGN KEY (odl_id) REFERENCES off_odl(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS off_interventi (prestazione_id INT NOT NULL PRIMARY KEY, odl_id INT NOT NULL, KEY k_offi_odl (odl_id),
        CONSTRAINT fk_offi_p FOREIGN KEY (prestazione_id) REFERENCES str_prestazioni(id) ON DELETE CASCADE, CONSTRAINT fk_offi_odl FOREIGN KEY (odl_id) REFERENCES off_odl(id)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS off_int_lavorazioni (id INT AUTO_INCREMENT PRIMARY KEY, prestazione_id INT NOT NULL, lavorazione_id INT NOT NULL, ore DECIMAL(6,2) NULL, note VARCHAR(255) NOT NULL DEFAULT '',
        ordine SMALLINT NOT NULL DEFAULT 0, UNIQUE KEY uk_offil (prestazione_id, lavorazione_id), KEY k_offil_l (lavorazione_id),
        CONSTRAINT fk_offil_p FOREIGN KEY (prestazione_id) REFERENCES str_prestazioni(id) ON DELETE CASCADE, CONSTRAINT fk_offil_l FOREIGN KEY (lavorazione_id) REFERENCES off_lavorazioni(id),
        CONSTRAINT ck_offil_ore CHECK (ore IS NULL OR ore > 0)) $T");
    if (!colonna_esiste('str_anomalie', 'odl_id')) $pdo->exec('ALTER TABLE str_anomalie ADD COLUMN odl_id INT NULL, ADD KEY k_an_odl (odl_id), ADD CONSTRAINT fk_an_odl FOREIGN KEY (odl_id) REFERENCES off_odl(id)');
    if (!colonna_esiste('off_letture', 'testa_id'))   // lettura fatta in un documento (accettazione, intervento, consegna, ritiro): il documento la porta con sé
        $pdo->exec("ALTER TABLE off_letture ADD COLUMN testa_id INT NULL, ADD KEY k_offl_testa (testa_id), ADD CONSTRAINT fk_offl_testa FOREIGN KEY (testa_id) REFERENCES md_teste(id) ON DELETE CASCADE,
            ADD CONSTRAINT ck_offl_doc CHECK ((fonte = 'manuale' AND testa_id IS NULL) OR (fonte <> 'manuale' AND testa_id IS NOT NULL))");
    riorg_vista_genere($pdo, 'odl_officina');
    if (tabella_esiste('menu_cfg')) $pdo->exec("INSERT IGNORE INTO menu_cfg (azienda_id, divisione_id, chiave, etichetta, padre, ordine, nascosta, aggiornato, aggiornato_da)
        SELECT azienda_id, divisione_id, 'strodl', '', padre, COALESCE(ordine, 0) + 3, 0, UTC_TIMESTAMP(), 'aggiornamento' FROM menu_cfg m WHERE chiave = 'strrisorse'
        AND NOT EXISTS (SELECT 1 FROM (SELECT azienda_id, divisione_id FROM menu_cfg WHERE chiave = 'strodl') x WHERE x.azienda_id = m.azienda_id AND x.divisione_id = m.divisione_id)");
    // dati di partenza (modificabili nella pagina Officina): cause, lavorazioni, cantieri e centri di costo delle due officine
    foreach ($pdo->query("SELECT DISTINCT d.azienda_id FROM divisioni d WHERE d.codice = 'strade'")->fetchAll(PDO::FETCH_COLUMN) as $az) {
        $ins = $pdo->prepare("INSERT IGNORE INTO off_cause (azienda_id, codice, nome, fermo, ordine, aggiornato, aggiornato_da, creato_da) VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP(), 'sistema (v353)', 'sistema (v353)')");
        foreach (OFF_CAUSE_BASE as $i => [$c, $n, $f]) $ins->execute([$az, $c, $n, $f, ($i + 1) * 10]);
        $ins = $pdo->prepare("INSERT IGNORE INTO off_lavorazioni (azienda_id, codice, gruppo, nome, aggiornato, aggiornato_da, creato_da) VALUES (?, ?, ?, ?, UTC_TIMESTAMP(), 'sistema (v353)', 'sistema (v353)')");
        foreach (OFF_LAVORAZIONI_BASE as [$c, $g, $n]) $ins->execute([$az, $c, $g, $n]);
    }
    $cli = $pdo->prepare("SELECT id FROM clienti WHERE azienda_id = ? AND ragione_sociale = 'IGSA SRL' AND attivo = 1 ORDER BY id LIMIT 1");
    foreach ($pdo->query("SELECT o.id, o.azienda_id, o.nome, g.area_id, a.nome area FROM off_officine o JOIN str_magazzini g ON g.id = o.magazzino_id JOIN aree a ON a.id = g.area_id WHERE o.tipo = 'interna' AND o.cantiere_id IS NULL")->fetchAll() as $o) {
        $cdc = isset(OFF_CENTRI_SEDI[$o['area']]) ? $pdo->query("SELECT id FROM centri_costo WHERE azienda_id = {$o['azienda_id']} AND codice = " . $pdo->quote(OFF_CENTRI_SEDI[$o['area']]))->fetchColumn() : false;
        if ($cdc) $pdo->exec("UPDATE off_officine SET centro_costo_id = $cdc WHERE id = {$o['id']}");
        $cli->execute([$o['azienda_id']]); $c = (int)$cli->fetchColumn(); if (!$c) continue;   // senza il cliente IGSA SRL il cantiere si sceglie nella pagina Officina
        $cod = 'OFF-' . strtoupper(preg_replace('/^officina\s+/i', '', $o['nome']));
        $q = $pdo->prepare("SELECT k.id FROM cantieri k JOIN divisioni d ON d.id = k.divisione_id WHERE k.azienda_id = ? AND d.codice = 'strade' AND k.codice = ?"); $q->execute([$o['azienda_id'], $cod]);
        $k = (int)$q->fetchColumn() ?: cant_scrivi(0, ['azienda_id' => (int)$o['azienda_id'], 'codice' => $cod, 'descrizione' => $o['nome'], 'cliente_id' => $c, 'area_id' => (int)$o['area_id'],
            'note' => "Cantiere dell'officina: ore dei meccanici e interventi (v353)", 'attivo' => 1], 'strade', (int)$o['azienda_id'], 'sistema (v353)');
        $pdo->exec("UPDATE off_officine SET cantiere_id = $k WHERE id = {$o['id']}");
    }
}

/** Ordine di lavoro con i dati per le schede: null se non è di questa azienda. */
function off_odl_leggi(int $id): ?array
{
    $o = db()->query("SELECT o.*, h.azienda_id, h.anno, h.numero, h.data, h.stato, h.area_id, h.oggetto, h.note, h.creato, h.creato_da, h.aggiornato, h.aggiornato_da,
        m.codice mcod, m.targa, m.descrizione mdesc, f.nome off_nome, f.tipo off_tipo, f.cantiere_id off_cant, c.nome causa, a.nome area,
        (SELECT r.data FROM off_odl_ritiro r WHERE r.odl_id = o.id ORDER BY r.id DESC LIMIT 1) ritiro,
        (SELECT COUNT(*) FROM off_interventi i WHERE i.odl_id = o.id) n_int,
        (SELECT COALESCE(SUM(r.quantita), 0) FROM off_interventi i JOIN v_str_prest_righe r ON r.prestazione_id = i.prestazione_id WHERE i.odl_id = o.id AND r.tipo = 'personale') ore_fatte" . (tabella_esiste('off_odl_lavorazioni') ? ", (SELECT SUM(b.ore_budget) FROM off_odl_lavorazioni b WHERE b.odl_id = o.id) ore_budget" : '')
        . (colonna_esiste('rda', 'odl_id') ? ", (SELECT hr.stato FROM rda r JOIN md_teste hr ON hr.id = r.testa_id WHERE r.odl_id = o.id AND hr.stato NOT IN ('annullata', 'rifiutata') ORDER BY r.id DESC LIMIT 1) rda_stato,
            (SELECT COUNT(*) FROM rda r JOIN md_teste hf ON hf.rda_id = r.id JOIN md_tipi tf ON tf.id = hf.tipo_id WHERE r.odl_id = o.id AND tf.codice = 'OF' AND hf.stato NOT IN ('bozza', 'annullato')) n_of" : '') . (tabella_esiste('off_passaggi') ? ", (SELECT GROUP_CONCAT(CONCAT(p.tipo, IF(p.esito <> '', CONCAT(':', p.esito), ''))) FROM off_passaggi p JOIN md_teste hp ON hp.id = p.testa_id WHERE p.odl_id = o.id AND hp.stato <> 'annullato') passaggi" : '') . "
        FROM off_odl o JOIN md_teste h ON h.id = o.testa_id JOIN mezzi m ON m.id = o.mezzo_id JOIN off_officine f ON f.id = o.officina_id JOIN off_cause c ON c.id = o.causa_id LEFT JOIN aree a ON a.id = h.area_id
        WHERE o.id = $id AND h.azienda_id = " . AZ())->fetch();
    return $o ?: null;
}
function off_odl_num(array $o): string { return sprintf('ODO %d/%04d', $o['anno'], $o['numero']); }
/** Fase che si vede: dallo stato e dagli interventi (non è un dato salvato). */
function off_odl_fase(array $o): string
{
    if (!in_array($o['stato'], ['aperto', 'pronto'], true)) return $o['stato'];
    $P = array_filter(explode(',', (string)($o['passaggi'] ?? '')));   // v357: consegna, ritiro e collaudo dell'officina esterna
    if (in_array('collaudo:ok', $P, true)) return 'collaudato'; if (in_array('collaudo:non_ok', $P, true)) return 'collaudo_ko';
    if (in_array('ritiro', $P, true)) return 'ritirato';
    if ($o['stato'] === 'pronto') return 'pronto';
    if ((int)$o['n_int']) return 'in_lavorazione';
    if (in_array('consegna', $P, true)) return 'consegnato';
    if ((int)($o['n_of'] ?? 0)) return 'ordinato';   // v356: officina esterna, dalla RdA e dall'ordine al fornitore
    $r = $o['rda_stato'] ?? null;
    return $r === null ? 'aperto' : ($r === 'in_autorizzazione' ? 'in_autorizzazione' : ($r === 'autorizzata' || $r === 'chiusa' ? 'autorizzato' : 'preventivi'));
}
function off_odl_json(array $o): array
{
    $oggi = (new DateTimeImmutable('now', new DateTimeZone(PR_TZ)))->format('Y-m-d');
    return ['id' => (int)$o['id'], 'numero' => off_odl_num($o), 'data' => $o['data'], 'stato' => $o['stato'], 'fase' => off_odl_fase($o), 'mezzoId' => (int)$o['mezzo_id'],
        'mezzo' => trim($o['mcod'] . ' ' . $o['targa']), 'mezzoDesc' => $o['mdesc'], 'officinaId' => (int)$o['officina_id'], 'officina' => $o['off_nome'], 'esterna' => $o['off_tipo'] === 'esterna' ? 1 : 0,
        'causaId' => (int)$o['causa_id'], 'causa' => $o['causa'], 'fermo' => (int)$o['fermo'], 'motivoEsterna' => $o['motivo_esterna'], 'areaId' => $o['area_id'] ? (int)$o['area_id'] : null, 'area' => $o['area'] ?? '',
        'oggetto' => $o['oggetto'], 'note' => (string)$o['note'], 'ritiro' => $o['ritiro'], 'ritardo' => $o['ritiro'] && $o['ritiro'] < $oggi && in_array($o['stato'], ['aperto', 'pronto'], true) ? 1 : 0, 'interventi' => (int)$o['n_int'],
        'oreFatte' => (float)$o['ore_fatte'], 'oreBudget' => isset($o['ore_budget']) ? (float)$o['ore_budget'] : null];
}

function off_api2(string $a): void
{
    $az = AZ(); $pdo = db();
    switch ($a) {
    case 'off_odl_dati':
        $u = str_richiedi('str_officina');
        json_out(['officine' => array_values(array_map(fn($o) => ['id' => $o['id'], 'nome' => $o['nome'], 'tipo' => $o['tipo'], 'areaId' => null, 'attivo' => $o['attivo']], off_officine_elenco($az))),
            'sedi' => array_map(fn($r) => ['officinaId' => (int)$r['id'], 'areaId' => (int)$r['area_id'], 'nome' => $r['nome'], 'cantiere' => $r['cantiere_id'] ? 1 : 0], $pdo->query("SELECT o.id, g.area_id, o.nome, o.cantiere_id FROM off_officine o JOIN str_magazzini g ON g.id = o.magazzino_id WHERE o.azienda_id = $az AND o.tipo = 'interna' AND o.attivo = 1 ORDER BY o.nome")->fetchAll()),
            'cause' => array_map(fn($c) => ['id' => (int)$c['id'], 'nome' => $c['nome'], 'fermo' => (int)$c['fermo']], $pdo->query("SELECT id, nome, fermo FROM off_cause WHERE azienda_id = $az AND attivo = 1 ORDER BY ordine, nome")->fetchAll()),
            'mezzi' => array_map(fn($m) => ['id' => (int)$m['id'], 'nome' => trim($m['codice'] . ' · ' . $m['targa'] . ' · ' . $m['descrizione'], ' ·')], $pdo->query("SELECT id, codice, targa, descrizione FROM mezzi WHERE azienda_id = $az AND stato <> 'non_in_forza' ORDER BY codice")->fetchAll()),
            'lavorazioni' => array_map(fn($l) => ['id' => (int)$l['id'], 'codice' => $l['codice'], 'nome' => $l['nome'], 'gruppo' => $l['gruppo'], 'oreStandard' => $l['ore_standard'] !== null ? (float)$l['ore_standard'] : null],
                $pdo->query("SELECT * FROM off_lavorazioni WHERE azienda_id = $az AND attivo = 1 ORDER BY codice")->fetchAll()),
            'persone' => array_map(fn($d) => ['id' => (int)$d['id'], 'nome' => $d['n'], 'areaId' => $d['area_id'] ? (int)$d['area_id'] : null], $pdo->query("SELECT id, CONCAT(cognome, ' ', nome) n, area_id FROM v_dipendenti_strade WHERE azienda_id = $az AND stato = 'in_forza' ORDER BY cognome, nome")->fetchAll()),
            'stati' => OFF_STATI_ODL, 'modifica' => puo($u, 'str_officina', 'M') ? 1 : 0, 'areaUtente' => $u['ruolo'] === 'admin' ? 0 : (int)($u['area_id'] ?? 0),
            'oreProposte' => tabella_esiste('off_motivi') ? off_ore_proposte($az) : [], 'soglia' => (int)param_strade($az, 'off_budget_soglia'),
            'motivi' => tabella_esiste('off_motivi') ? array_map(fn($m) => ['id' => (int)$m['id'], 'nome' => $m['nome']], $pdo->query("SELECT id, nome FROM off_motivi WHERE azienda_id = $az AND attivo = 1 ORDER BY ordine, nome")->fetchAll()) : []]);

    case 'off_odl_elenco':
        $u = str_richiedi('str_officina'); [$w, $p] = solo_area($u, 'h');
        $st = $pdo->prepare("SELECT o.id FROM off_odl o JOIN md_teste h ON h.id = o.testa_id WHERE h.azienda_id = ? AND $w ORDER BY (h.stato IN ('chiuso', 'annullato')), h.data DESC, o.id DESC LIMIT 1000");
        $st->execute(array_merge([$az], $p));
        json_out(['odl' => array_map(fn($i) => off_odl_json(off_odl_leggi((int)$i)), $st->fetchAll(PDO::FETCH_COLUMN))]);

    case 'off_odl':
        $u = str_richiedi('str_officina'); $id = (int)($_GET['id'] ?? 0); $o = off_odl_leggi($id) ?? errore('Ordine di lavoro non trovato.', 404); off_area_ok($u, $o);
        $int = $pdo->query("SELECT p.id, h.anno, h.numero, h.data, h.note, (SELECT COALESCE(SUM(r.quantita), 0) FROM v_str_prest_righe r WHERE r.prestazione_id = p.id AND r.tipo = 'personale') ore,
            (SELECT GROUP_CONCAT(l.codice ORDER BY x.ordine SEPARATOR ', ') FROM off_int_lavorazioni x JOIN off_lavorazioni l ON l.id = x.lavorazione_id WHERE x.prestazione_id = p.id) lav
            FROM off_interventi i JOIN str_prestazioni p ON p.id = i.prestazione_id JOIN md_teste h ON h.id = p.testa_id WHERE i.odl_id = $id ORDER BY h.data, p.id")->fetchAll();
        $acc = $pdo->query("SELECT km, ore FROM off_letture WHERE testa_id = {$o['testa_id']} AND annullata_il IS NULL LIMIT 1")->fetch();
        json_out(['odl' => off_odl_json($o) + ['creato' => $o['creato'], 'creatoDa' => $o['creato_da'], 'aggiornato' => $o['aggiornato'], 'aggiornatoDa' => $o['aggiornato_da'],
                'lettura' => $acc ? ['km' => $acc['km'] !== null ? (float)$acc['km'] : null, 'ore' => $acc['ore'] !== null ? (float)$acc['ore'] : null] : null],
            'ritiri' => array_map(fn($r) => ['data' => $r['data'], 'motivo' => $r['motivo'], 'quando' => $r['creato'], 'da' => $r['creato_da']], $pdo->query("SELECT * FROM off_odl_ritiro WHERE odl_id = $id ORDER BY id")->fetchAll()),
            'eventi' => array_map(fn($r) => ['stato' => $r['stato'], 'nota' => $r['nota'], 'quando' => $r['creato'], 'da' => $r['creato_da']], $pdo->query("SELECT * FROM off_odl_eventi WHERE odl_id = $id ORDER BY id")->fetchAll()),
            'anomalie' => array_map(fn($r) => ['id' => (int)$r['id'], 'descrizione' => $r['descrizione'], 'fermo' => (int)$r['fermo'], 'stato' => $r['stato'], 'creato' => $r['creato'], 'collegata' => (int)$r['odl_id'] === $id ? 1 : 0],
                $pdo->query("SELECT id, descrizione, fermo, stato, creato, odl_id FROM str_anomalie WHERE mezzo_id = {$o['mezzo_id']} AND (odl_id = $id OR (odl_id IS NULL AND stato <> 'risolta')) ORDER BY id DESC")->fetchAll()),
            'budget' => tabella_esiste('off_odl_lavorazioni') ? array_map(fn($l, $b) => ['lavorazioneId' => $l, 'budget' => $b['budget'], 'consumo' => $b['consumo'], 'oltre' => $b['oltre'], 'motivo' => $b['motivo']], array_keys(off_budget($id)), off_budget($id)) : [],
            'interventi' => array_map(fn($r) => ['id' => (int)$r['id'], 'numero' => sprintf('INT %d/%04d', $r['anno'], $r['numero']), 'data' => $r['data'], 'ore' => (float)$r['ore'], 'lavorazioni' => (string)$r['lav'], 'note' => (string)$r['note']], $int),
            'acquisti' => $o['off_tipo'] === 'esterna' ? off_odl_acquisti($id) : null,
            'passaggi' => $o['off_tipo'] === 'esterna' ? off_pass_elenco($id) : [], 'ricambiEsterna' => $o['off_tipo'] === 'esterna' && tabella_esiste('off_passaggi') ? off_ricambi_esterna($id) : [],
            'garanzia' => $o['off_tipo'] === 'esterna' && tabella_esiste('off_mezzi') && off_in_garanzia((int)$o['mezzo_id'], (int)$o['officina_id']) ? 1 : 0,
            'controlli' => tabella_esiste('off_controlli') ? off_controlli($az) : [], 'collaudoObbligatorio' => (int)param_strade($az, 'off_collaudo_obbligatorio')]);

    case 'off_pass_salva':   // v357: consegna, ritiro o collaudo dal gestionale (multipart: dati JSON, foto[], firma)
        $u = str_richiedi('str_officina', 'M'); $in = json_decode((string)($_POST['dati'] ?? ''), true); if (!is_array($in)) errore('Dati non validi.');
        json_out(['ok' => true] + off_pass_scrivi($u, $in, $_FILES, 'gestionale'));

    case 'off_manut':   // v358: mezzi in manutenzione (posizione, ritiro, attese e solleciti)
        $u = str_richiedi('str_officina'); $area = $u['ruolo'] === 'admin' ? null : ((int)($u['area_id'] ?? 0) ?: null);
        $L = array_map(fn($x) => $x['json'], off_manutenzione($az, null, $area));
        $C = off_soll_cfg($az); $RN = ruoli_div((int)(divisione_corrente()['id'] ?? 0));
        json_out(['odl' => $L, 'officine' => array_map(fn($f) => ['id' => (int)$f['id'], 'nome' => $f['nome'], 'tipo' => $f['tipo'], 'lat' => $f['lat'] !== null ? (float)$f['lat'] : null, 'lon' => $f['lon'] !== null ? (float)$f['lon'] : null, 'raggio' => (int)$f['raggio_m']],
                $pdo->query("SELECT o.id, o.nome, o.tipo, o.raggio_m, COALESCE(g.latitudine, o.latitudine) lat, COALESCE(g.longitudine, o.longitudine) lon FROM off_officine o LEFT JOIN str_magazzini g ON g.id = o.magazzino_id WHERE o.azienda_id = $az AND o.attivo = 1 ORDER BY o.tipo, o.nome")->fetchAll()),
            'passi' => array_map(fn($p, $k) => ['codice' => $k, 'nome' => $p[0], 'giorni' => $p[1], 'livelli' => array_map(fn($l, $c) => ['livello' => $l] + $c + ['ruoliNomi' => array_map(fn($r) => $RN[$r] ?? $r, $c['ruoli'])], array_keys($C[$k] ?? []), $C[$k] ?? [])], OFF_SOLL_PASSI, array_keys(OFF_SOLL_PASSI)),
            'ruoli' => $RN, 'parametri' => ['provaKm' => (int)param_strade($az, 'off_prova_km'), 'gpsOre' => (int)param_strade($az, 'off_gps_ore')], 'modifica' => puo($u, 'str_officina', 'M') ? 1 : 0]);

    case 'off_soll_salva':   // livello di sollecito: giorni, canale, attivo, ruoli
        $u = str_richiedi('str_officina', 'M'); $in = input(); $id = (int)($in['id'] ?? 0); della_azienda('off_solleciti', $id, 'Sollecito');
        $g = (int)($in['giorni'] ?? -1); if ($g < 0 || $g > 365) errore('Giorni tra 0 e 365.');
        $can = in_array($in['canale'] ?? '', ['gestionale', 'email'], true) ? $in['canale'] : errore('Canale non valido.');
        $RN = ruoli_div((int)(divisione_corrente()['id'] ?? 0)); $R = array_values(array_unique(array_filter((array)($in['ruoli'] ?? []), fn($r) => isset($RN[$r])))); if (!$R) errore('Indica almeno un ruolo.');
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE off_solleciti SET giorni = ?, canale = ?, attivo = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute([$g, $can, empty($in['attivo']) ? 0 : 1, $u['username'], $id]);
        $pdo->prepare('DELETE FROM off_sollecito_ruoli WHERE sollecito_id = ?')->execute([$id]); foreach ($R as $r) $pdo->prepare('INSERT INTO off_sollecito_ruoli (sollecito_id, ruolo) VALUES (?, ?)')->execute([$id, $r]);
        $pdo->commit(); registra('off_soll_salva', "sollecito $id"); json_out(['ok' => true]);

    case 'off_pass_annulla':
        $u = str_richiedi('str_officina', 'M'); $in = input(); off_pass_annulla($u, (int)($in['id'] ?? 0), testo($in['motivo'] ?? '', 255, false, 'Motivo')); json_out(['ok' => true]);

    case 'off_ricambi_esterna':   // ricambi del nostro magazzino consegnati all'officina esterna (documento RO)
        $u = str_richiedi('str_officina', 'M'); $in = input();
        json_out(['ok' => true, 'id' => off_ricambi_esterna_consegna($u, (int)($in['id'] ?? 0), data_iso($in['data'] ?? '', 'Data') ?? pr_oggi())]);

    case 'off_odl_rda':   // v356: chiede i preventivi all'officina esterna (crea la RdA dalle lavorazioni previste, o la riallinea finché è in bozza)
        $u = str_richiedi('str_officina', 'M'); if (!puo($u, 'rda', 'M')) errore('Per chiedere i preventivi serve l\'accesso alle richieste d\'acquisto (Modifica).', 403);
        json_out(['ok' => true, 'rdaId' => off_odl_rda($u, (int)(input()['id'] ?? 0))]);

    case 'off_odl_salva':
        $u = str_richiedi('str_officina', 'M'); $in = input(); $id = (int)($in['id'] ?? 0);
        $mz = (int)($in['mezzoId'] ?? 0); della_azienda('mezzi', $mz, 'Mezzo');
        $q = $pdo->prepare("SELECT o.*, g.area_id FROM off_officine o LEFT JOIN str_magazzini g ON g.id = o.magazzino_id WHERE o.id = ? AND o.azienda_id = ?"); $q->execute([(int)($in['officinaId'] ?? 0), $az]);
        $f = $q->fetch() ?: errore('Scegli l\'officina.');
        $cs = (int)($in['causaId'] ?? 0); $q = $pdo->prepare('SELECT id FROM off_cause WHERE id = ? AND azienda_id = ?'); $q->execute([$cs, $az]); if (!$q->fetch()) errore('Scegli la causa.');
        $data = data_iso($in['data'] ?? '', 'Data di accettazione') ?? errore('Indica la data di accettazione.');
        $ogg = testo($in['oggetto'] ?? '', 2000, true, 'Lavoro richiesto'); $note = testo($in['note'] ?? '', 4000, false, 'Note');
        $mot = testo($in['motivoEsterna'] ?? '', 255, false, 'Motivo dell\'officina esterna');
        if ($f['tipo'] === 'esterna' && $mot === '') errore('Scrivi perché il lavoro va all\'officina esterna (garanzia, attrezzatura, competenze, carico di lavoro…).');
        if ($f['tipo'] === 'interna') { $mot = ''; $area = (int)$f['area_id']; }   // la sede è quella dell'officina interna
        else { $area = (int)($in['areaId'] ?? 0); if (!$pdo->query("SELECT 1 FROM off_officine o JOIN str_magazzini g ON g.id = o.magazzino_id WHERE o.azienda_id = $az AND o.tipo = 'interna' AND g.area_id = $area")->fetchColumn()) errore('Indica la sede (Ravenna o Alfonsine) che segue il lavoro esterno.'); }
        if ($u['ruolo'] !== 'admin' && $u['area_id'] && (int)$u['area_id'] !== $area) errore('Puoi gestire solo gli ordini della tua sede.', 403);
        $rit = data_iso($in['ritiro'] ?? '', 'Data prevista di ritiro') ?? errore('Indica la data prevista di ritiro.');
        if ($rit < $data) errore('La data prevista di ritiro non può essere prima dell\'accettazione.');
        $motRit = testo($in['motivoRitiro'] ?? '', 255, false, 'Motivo dello spostamento');
        $pdo->beginTransaction();
        if ($id) {
            $o = off_odl_leggi($id) ?? errore('Ordine di lavoro non trovato.', 404); off_area_ok($u, $o);
            if (in_array($o['stato'], ['chiuso', 'annullato'], true)) errore('L\'ordine è ' . $o['stato'] . ': non si modifica.');
            if ((int)$o['n_int'] && ((int)$o['mezzo_id'] !== $mz || (int)$o['officina_id'] !== (int)$f['id'])) errore('L\'ordine ha già interventi: mezzo e officina non si cambiano.');
            if (($o['rda_stato'] ?? null) !== null && ($f['tipo'] !== 'esterna' || (int)$o['mezzo_id'] !== $mz)) errore('L\'ordine ha la richiesta dei preventivi: il mezzo non si cambia e l\'officina resta esterna (puoi scegliere un\'altra officina esterna).');
            if ((int)($o['n_of'] ?? 0) && (int)$o['officina_id'] !== (int)$f['id']) errore('C\'è già un ordine confermato all\'officina esterna: l\'officina non si cambia.');
            gen_scrivi('odl_officina', $id, ['data' => $data, 'area_id' => $area, 'oggetto' => $ogg, 'note' => $note, 'mezzo_id' => $mz, 'officina_id' => (int)$f['id'], 'causa_id' => $cs, 'fermo' => empty($in['fermo']) ? 0 : 1, 'motivo_esterna' => $mot], $u['username']);
            if ($o['ritiro'] !== $rit) { if ($motRit === '') errore('Hai cambiato la data prevista di ritiro: scrivi il motivo.');
                $pdo->prepare('INSERT INTO off_odl_ritiro (odl_id, data, motivo) VALUES (?, ?, ?)')->execute([$id, $rit, $motRit]); }
        } else {
            $q = $pdo->prepare("SELECT h.anno, h.numero FROM off_odl o JOIN md_teste h ON h.id = o.testa_id WHERE o.mezzo_id = ? AND h.stato IN ('aperto', 'pronto') LIMIT 1"); $q->execute([$mz]);   // v358: un solo ordine aperto per mezzo
            if ($x = $q->fetch()) { $pdo->rollBack(); errore('Il mezzo ha già un ordine di lavoro aperto (' . off_odl_num($x) . '): aggiungi il lavoro a quello.'); }
            $id = gen_scrivi('odl_officina', 0, ['azienda_id' => $az, 'data' => $data, 'area_id' => $area, 'oggetto' => $ogg, 'note' => $note, 'mezzo_id' => $mz, 'officina_id' => (int)$f['id'], 'causa_id' => $cs, 'fermo' => empty($in['fermo']) ? 0 : 1, 'motivo_esterna' => $mot], $u['username']);
            $pdo->prepare('INSERT INTO off_odl_ritiro (odl_id, data, motivo) VALUES (?, ?, ?)')->execute([$id, $rit, '']);
            $pdo->prepare("INSERT INTO off_odl_eventi (odl_id, stato, nota) VALUES (?, 'aperto', 'Accettazione')")->execute([$id]);
        }
        $o = off_odl_leggi($id);
        // lettura di km e ore all'accettazione (si sostituisce quella dell'ordine)
        if (array_key_exists('km', $in) || array_key_exists('ore', $in)) off_lettura_doc((int)$o['testa_id'], $mz, $data, 'accettazione', $in['km'] ?? '', $in['ore'] ?? '');
        // anomalie del mezzo collegate (quelle tolte tornano libere)
        if (isset($in['budget']) && tabella_esiste('off_odl_lavorazioni')) {   // v354: lavorazioni previste con le ore (solo con l'ordine aperto)
            if ($o['stato'] !== 'aperto') errore('Il budget si cambia solo con l\'ordine aperto.');
            $pdo->prepare('DELETE FROM off_odl_lavorazioni WHERE odl_id = ?')->execute([$id]); $i = 0; $vis = [];
            foreach ((array)$in['budget'] as $b) { $l = (int)($b['lavorazioneId'] ?? 0); if (!$l) continue; if (isset($vis[$l])) errore('Una lavorazione prevista è indicata due volte.'); $vis[$l] = 1;
                $q = $pdo->prepare('SELECT 1 FROM off_lavorazioni WHERE id = ? AND azienda_id = ?'); $q->execute([$l, $az]); if (!$q->fetch()) errore('Lavorazione prevista non valida.');
                $h = numero_o_null(str_replace(',', '.', (string)($b['ore'] ?? '')), 'Ore di budget', 999); if (!$h || $h <= 0) errore('Indica le ore di budget di ogni lavorazione prevista.');
                $pdo->prepare('INSERT INTO off_odl_lavorazioni (odl_id, lavorazione_id, ore_budget, ordine) VALUES (?, ?, ?, ?)')->execute([$id, $l, $h, $i++]); }
            $pdo->exec("DELETE FROM off_odl_scostamenti WHERE odl_id = $id");   // il budget è cambiato: i motivi si riscrivono
        }
        if (isset($in['anomalie'])) {
            $ids = array_values(array_filter(array_map('intval', (array)$in['anomalie'])));
            $pdo->prepare('UPDATE str_anomalie SET odl_id = NULL WHERE odl_id = ?')->execute([$id]);
            foreach ($ids as $an) { $q = $pdo->prepare("UPDATE str_anomalie SET odl_id = ?, stato = IF(stato = 'aperta', 'in_carico', stato), gestito_da = IF(gestito_da = '', ?, gestito_da), gestito_il = COALESCE(gestito_il, UTC_TIMESTAMP())
                WHERE id = ? AND azienda_id = ? AND mezzo_id = ? AND (odl_id IS NULL OR odl_id = ?)"); $q->execute([$id, $u['username'], $an, $az, $mz, $id]); }
        }
        $pdo->commit();
        registra('off_odl_salva', off_odl_num($o)); json_out(['ok' => true, 'id' => $id]);

    case 'off_odl_stato':
        $u = str_richiedi('str_officina', 'M'); $in = input(); $id = (int)($in['id'] ?? 0); $o = off_odl_leggi($id) ?? errore('Ordine di lavoro non trovato.', 404); off_area_ok($u, $o);
        $s = (string)($in['stato'] ?? ''); $nota = testo($in['nota'] ?? '', 500, false, 'Nota');
        $ok = ['aperto' => ['pronto', 'annullato'], 'pronto' => ['aperto', 'chiuso'], 'chiuso' => ['aperto'], 'annullato' => []][$o['stato']] ?? [];
        if (!in_array($s, $ok, true)) errore('Passaggio di stato non ammesso (da «' . (OFF_STATI_ODL[$o['stato']] ?? $o['stato']) . '»).');
        if ($s === 'annullato' && (int)$o['n_int']) errore('L\'ordine ha interventi: non si annulla.');
        if (in_array($s, ['annullato', 'chiuso'], true) && ($o['rda_stato'] ?? null) !== null && !in_array($o['rda_stato'], ['autorizzata', 'chiusa'], true))
            errore('La richiesta d\'acquisto dei preventivi è ancora ' . (STATI_RDA[$o['rda_stato']] ?? $o['rda_stato']) . ': prima annullala o falla autorizzare.');
        if ($s === 'chiuso' && $o['off_tipo'] === 'esterna' && tabella_esiste('off_passaggi')) {   // v357: riconsegnato = ritirato dall'officina e, se previsto, collaudato con esito positivo
            $P = off_passaggi_validi($id);
            if (isset($P['consegna']) && !isset($P['ritiro'])) errore('Il mezzo risulta ancora all\'officina esterna: manca il documento di ritiro.');
            if (isset($P['ritiro']) && param_strade(AZ(), 'off_collaudo_obbligatorio') && (($P['collaudo']['esito'] ?? '') !== 'ok')) errore('Manca il collaudo al rientro con esito positivo.');
        }
        if ($s === 'annullato' && tabella_esiste('off_passaggi') && off_passaggi_validi($id)) errore('L\'ordine ha documenti di consegna o ritiro: annullali prima.');
        if ($s === 'annullato' && (int)($o['n_of'] ?? 0)) errore('C\'è già un ordine confermato all\'officina esterna: l\'ordine di lavoro non si annulla.');
        if (in_array($s, ['annullato'], true) && $nota === '') errore('Scrivi il motivo dell\'annullamento.');
        if ($s === 'pronto' && tabella_esiste('off_odl_scostamenti')) {   // v354: oltre il budget serve il motivo, lavorazione per lavorazione
            $MI = []; foreach ((array)($in['scostamenti'] ?? []) as $x) { $l = (int)($x['lavorazioneId'] ?? 0); $m = (int)($x['motivoId'] ?? 0); if ($l && $m) $MI[$l] = [$m, testo($x['nota'] ?? '', 255, false, 'Nota')]; }
            $manca = [];
            foreach (off_budget($id) as $l => $b) if ($b['oltre'] && !$b['motivo']) {
                if (!isset($MI[$l])) { $manca[] = (string)$pdo->query("SELECT codice FROM off_lavorazioni WHERE id = $l")->fetchColumn(); continue; }
                $q = $pdo->prepare('SELECT 1 FROM off_motivi WHERE id = ? AND azienda_id = ?'); $q->execute([$MI[$l][0], $az]); if (!$q->fetch()) errore('Motivo non valido.');
                $pdo->prepare('INSERT INTO off_odl_scostamenti (odl_id, lavorazione_id, motivo_id, nota) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE motivo_id = VALUES(motivo_id), nota = VALUES(nota)')->execute([$id, $l, $MI[$l][0], $MI[$l][1]]);
            }
            if ($manca) errore('Ore oltre il budget per ' . implode(', ', $manca) . ': indica il motivo per ogni lavorazione.');
        }
        if ($o['stato'] === 'chiuso' && $nota === '') errore('Per riaprire un ordine chiuso scrivi il motivo.');
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE md_teste SET stato = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute([$s, $u['username'], $o['testa_id']]);
        $pdo->prepare('INSERT INTO off_odl_eventi (odl_id, stato, nota) VALUES (?, ?, ?)')->execute([$id, $s, $nota]);
        if ($s === 'chiuso') $pdo->prepare("UPDATE str_anomalie SET stato = 'risolta', gestito_da = ?, gestito_il = UTC_TIMESTAMP(), note_gestione = TRIM(CONCAT(COALESCE(note_gestione, ''), ' Risolta con ', ?)) WHERE odl_id = ? AND stato <> 'risolta'")->execute([$u['username'], off_odl_num($o), $id]);
        if ($s === 'annullato') $pdo->prepare('UPDATE str_anomalie SET odl_id = NULL WHERE odl_id = ?')->execute([$id]);
        $pdo->commit();
        registra('off_odl_stato', off_odl_num($o) . " → $s"); json_out(['ok' => true]);

    case 'off_int':
        $u = str_richiedi('str_officina'); $id = (int)($_GET['id'] ?? 0); $x = off_int_leggi($u, $id);
        json_out(['intervento' => $x]);

    case 'off_int_salva':
        $u = str_richiedi('str_officina', 'M'); json_out(['ok' => true] + off_int_scrivi($u, input()));

    case 'off_int_elimina':
        $u = str_richiedi('str_officina', 'M'); $id = (int)(input()['id'] ?? 0); $x = off_int_leggi($u, $id);
        $o = off_odl_leggi($x['odlId']); if (!in_array($o['stato'], ['aperto', 'pronto'], true)) errore('L\'ordine è ' . $o['stato'] . ': l\'intervento non si elimina.');
        $pdo->beginTransaction();
        $tid = (int)$pdo->query("SELECT testa_id FROM str_prestazioni WHERE id = $id")->fetchColumn();
        foreach ($pdo->query("SELECT h.id FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id WHERE h.prestazione_id = $id AND t.codice = 'RO' AND h.stato <> 'annullato'")->fetchAll(PDO::FETCH_COLUMN) as $ro) md_annulla((int)$ro, $u['username']);   // i ricambi tornano in magazzino
        $pdo->prepare('DELETE FROM off_interventi WHERE prestazione_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM md_teste WHERE id = ?')->execute([$tid]);   // con la testata vanno via intervento, righe, ore del registro, lavorazioni e lettura
        $pdo->commit();
        registra('off_int_elimina', off_odl_num($o) . " intervento $id"); json_out(['ok' => true]);

    case 'off_ricambi':   // v354: ricambi del magazzino della sede (con la giacenza) e ricerca negli articoli
        str_richiedi('str_officina'); $o = off_odl_leggi((int)($_GET['odl'] ?? 0)) ?? errore('Ordine di lavoro non trovato.', 404);
        $mag = (int)$pdo->query("SELECT magazzino_id FROM off_officine WHERE id = {$o['officina_id']}")->fetchColumn();
        $G = $mag ? mag_giacenze($az, 'magazzino', $mag) : []; $q = trim((string)($_GET['q'] ?? ''));
        if ($q !== '') { $st = $pdo->prepare("SELECT id, codice, descrizione, um, movimenta FROM articoli WHERE azienda_id = ? AND attivo = 1 AND (codice LIKE ? OR descrizione LIKE ?) ORDER BY codice LIMIT 30"); $st->execute([$az, "%$q%", "%$q%"]); $A = $st->fetchAll(); }
        else $A = $G ? $pdo->query('SELECT id, codice, descrizione, um, movimenta FROM articoli WHERE id IN (' . implode(',', array_map('intval', array_keys(array_filter($G, fn($x) => $x > 0.0005)))) . ') ORDER BY codice')->fetchAll() : [];
        json_out(['magazzino' => (string)$pdo->query("SELECT nome FROM str_magazzini WHERE id = $mag")->fetchColumn(), 'articoli' => array_map(fn($a) => ['id' => (int)$a['id'], 'nome' => trim($a['codice'] . ' ' . $a['descrizione']), 'um' => $a['um'],
            'giacenza' => (int)$a['movimenta'] ? (float)($G[(int)$a['id']] ?? 0) : null], $A)]);

    case 'off_anomalie':   // anomalie aperte del mezzo non ancora collegate a un ordine
        str_richiedi('str_officina'); $mz = (int)($_GET['mezzo'] ?? 0); della_azienda('mezzi', $mz, 'Mezzo');
        json_out(['anomalie' => array_map(fn($r) => ['id' => (int)$r['id'], 'descrizione' => $r['descrizione'], 'fermo' => (int)$r['fermo'], 'stato' => $r['stato'], 'creato' => $r['creato'], 'collegata' => 0],
            $pdo->query("SELECT id, descrizione, fermo, stato, creato FROM str_anomalie WHERE mezzo_id = $mz AND odl_id IS NULL AND stato <> 'risolta' ORDER BY id DESC")->fetchAll())]);

    case 'off_anag_salva':   // cause e lavorazioni (pagina Officina)
        $u = str_richiedi('str_officina', 'M'); $in = input(); $t = (string)($in['tipo'] ?? ''); $id = (int)($in['id'] ?? 0);
        if (!in_array($t, ['causa', 'lavorazione', 'motivo', 'controllo'], true)) errore('Tipo non valido.');
        $tab = ['causa' => 'off_cause', 'lavorazione' => 'off_lavorazioni', 'motivo' => 'off_motivi', 'controllo' => 'off_controlli'][$t];
        $v = ['codice' => mb_strtoupper(testo($in['codice'] ?? '', 20, true, 'Codice')), 'nome' => testo($in['nome'] ?? '', $t === 'causa' ? 120 : 200, true, 'Nome'), 'attivo' => empty($in['attivo']) ? 0 : 1];
        if ($t === 'causa') { $v['codice'] = mb_strtolower($v['codice']); $v['fermo'] = empty($in['fermo']) ? 0 : 1; $v['ordine'] = (int)($in['ordine'] ?? 0); }
        elseif ($t === 'motivo') { $v['codice'] = mb_strtolower($v['codice']); $v['ordine'] = (int)($in['ordine'] ?? 0); }
        elseif ($t === 'controllo') { $v['codice'] = mb_strtolower($v['codice']); $v['ordine'] = (int)($in['ordine'] ?? 0); $v['obbligatorio'] = empty($in['obbligatorio']) ? 0 : 1;   // v357: foto e dotazioni di consegna e ritiro
            $v['tipo'] = in_array($in['tipoControllo'] ?? '', ['foto', 'dotazione'], true) ? $in['tipoControllo'] : errore('Indica se è una foto o una dotazione.');
            if ($id && (string)$pdo->query('SELECT tipo FROM off_controlli WHERE id = ' . $id)->fetchColumn() !== $v['tipo'] && $pdo->query("SELECT 1 FROM off_pass_dotazioni WHERE controllo_id = $id UNION SELECT 1 FROM off_pass_foto WHERE controllo_id = $id LIMIT 1")->fetchColumn()) errore('La voce è già usata nei documenti: non cambia tipo (creane una nuova).'); }
        else { $v['gruppo'] = testo($in['gruppo'] ?? '', 80, false, 'Gruppo'); $h = trim((string)($in['oreStandard'] ?? '')); $v['ore_standard'] = $h === '' ? null : numero_o_null(str_replace(',', '.', $h), 'Ore standard', 999); if ($v['ore_standard'] !== null && $v['ore_standard'] <= 0) errore('Ore standard: più di zero o vuote.'); }
        $q = $pdo->prepare("SELECT id FROM $tab WHERE azienda_id = ? AND codice = ? AND id <> ?" . ($t === 'controllo' ? ' AND tipo = ' . $pdo->quote($v['tipo']) : '')); $q->execute([$az, $v['codice'], $id]); if ($q->fetch()) errore('Codice già usato.');
        if ($id) { della_azienda($tab, $id, ucfirst($t)); $pdo->prepare("UPDATE $tab SET " . implode(', ', array_map(fn($k) => "$k = ?", array_keys($v))) . ', aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute([...array_values($v), $u['username'], $id]); }
        else { $pdo->prepare("INSERT INTO $tab (" . implode(', ', array_keys($v)) . ', azienda_id, aggiornato, aggiornato_da) VALUES (' . str_repeat('?, ', count($v)) . '?, UTC_TIMESTAMP(), ?)')->execute([...array_values($v), $az, $u['username']]); $id = (int)$pdo->lastInsertId(); }
        if ($t === 'lavorazione' && isset($in['categorie'])) {
            $pdo->prepare('DELETE FROM off_lav_categorie WHERE lavorazione_id = ?')->execute([$id]);
            foreach (array_unique(array_map('intval', (array)$in['categorie'])) as $c) { $q = $pdo->prepare("SELECT 1 FROM mezzi_classi WHERE id = ? AND azienda_id = ? AND tipo = 'categoria'"); $q->execute([$c, $az]);
                if ($q->fetch()) $pdo->prepare('INSERT INTO off_lav_categorie (lavorazione_id, categoria_id) VALUES (?, ?)')->execute([$id, $c]); }
        }
        registra('off_anag_salva', "$t {$v['codice']}"); json_out(['ok' => true, 'id' => $id]);

    case 'off_anag':
        $u = str_richiedi('str_officina');
        $cat = []; foreach ($pdo->query('SELECT lavorazione_id, categoria_id FROM off_lav_categorie') as $r) $cat[(int)$r['lavorazione_id']][] = (int)$r['categoria_id'];
        json_out(['cause' => array_map(fn($c) => ['id' => (int)$c['id'], 'codice' => $c['codice'], 'nome' => $c['nome'], 'fermo' => (int)$c['fermo'], 'ordine' => (int)$c['ordine'], 'attivo' => (int)$c['attivo']], $pdo->query("SELECT * FROM off_cause WHERE azienda_id = $az ORDER BY ordine, nome")->fetchAll()),
            'lavorazioni' => array_map(fn($l) => ['id' => (int)$l['id'], 'codice' => $l['codice'], 'gruppo' => $l['gruppo'], 'nome' => $l['nome'], 'oreStandard' => $l['ore_standard'] !== null ? (float)$l['ore_standard'] : null, 'attivo' => (int)$l['attivo'], 'categorie' => $cat[(int)$l['id']] ?? [],
                'usi' => (int)$l['usi'], 'oreMedie' => $l['media'] !== null ? round((float)$l['media'], 2) : null],
                $pdo->query("SELECT l.*, (SELECT COUNT(*) FROM off_int_lavorazioni x WHERE x.lavorazione_id = l.id) usi, (SELECT AVG(x.ore) FROM off_int_lavorazioni x WHERE x.lavorazione_id = l.id AND x.ore IS NOT NULL) media FROM off_lavorazioni l WHERE l.azienda_id = $az ORDER BY l.codice")->fetchAll()),
            'categorie' => array_map(fn($c) => ['id' => (int)$c['id'], 'nome' => $c['codice'] . ' ' . $c['descrizione']], $pdo->query("SELECT id, codice, descrizione FROM mezzi_classi WHERE azienda_id = $az AND tipo = 'categoria' AND attivo = 1 ORDER BY codice")->fetchAll()),
            'motivi' => tabella_esiste('off_motivi') ? array_map(fn($c) => ['id' => (int)$c['id'], 'codice' => $c['codice'], 'nome' => $c['nome'], 'fermo' => 0, 'ordine' => (int)$c['ordine'], 'attivo' => (int)$c['attivo']], $pdo->query("SELECT * FROM off_motivi WHERE azienda_id = $az ORDER BY ordine, nome")->fetchAll()) : [],
            'controlli' => tabella_esiste('off_controlli') ? array_map(fn($c) => ['id' => (int)$c['id'], 'tipo' => $c['tipo'], 'codice' => $c['codice'], 'nome' => $c['nome'], 'obbligatorio' => (int)$c['obbligatorio'], 'ordine' => (int)$c['ordine'], 'attivo' => (int)$c['attivo']],
                $pdo->query("SELECT * FROM off_controlli WHERE azienda_id = $az ORDER BY tipo, ordine, nome")->fetchAll()) : [],
            'modifica' => puo($u, 'str_officina', 'M') ? 1 : 0]);
    }
    errore('Azione sconosciuta.');
}
function off_area_ok(array $u, array $o): void { if ($u['ruolo'] !== 'admin' && $u['area_id'] && (int)$u['area_id'] !== (int)$o['area_id']) errore('Ordine di lavoro di un\'altra sede.', 403); }
/** Intervento: dati per la scheda (con il controllo della sede). */
function off_int_leggi(array $u, int $id): array
{
    $p = db()->query("SELECT p.id, p.versione, h.anno, h.numero, h.data, h.note, h.azienda_id, i.odl_id, p.testa_id FROM str_prestazioni p JOIN md_teste h ON h.id = p.testa_id JOIN off_interventi i ON i.prestazione_id = p.id WHERE p.id = $id AND p.genere = 'officina'")->fetch();
    if (!$p || (int)$p['azienda_id'] !== AZ()) errore('Intervento non trovato.', 404);
    $o = off_odl_leggi((int)$p['odl_id']); off_area_ok($u, $o);
    $l = db()->query("SELECT km, ore FROM off_letture WHERE testa_id = {$p['testa_id']} AND annullata_il IS NULL LIMIT 1")->fetch();
    return ['id' => (int)$p['id'], 'numero' => sprintf('INT %d/%04d', $p['anno'], $p['numero']), 'versione' => (int)$p['versione'], 'odlId' => (int)$p['odl_id'], 'data' => $p['data'], 'note' => (string)$p['note'],
        'persone' => array_map(fn($r) => ['dipendenteId' => (int)$r['dipendente_id'], 'ore' => (float)$r['quantita']], db()->query("SELECT dipendente_id, quantita FROM v_str_prest_righe WHERE prestazione_id = $id AND tipo = 'personale' ORDER BY ordine, id")->fetchAll()),
        'lavorazioni' => array_map(fn($r) => ['lavorazioneId' => (int)$r['lavorazione_id'], 'ore' => $r['ore'] !== null ? (float)$r['ore'] : null, 'note' => $r['note']], db()->query("SELECT * FROM off_int_lavorazioni WHERE prestazione_id = $id ORDER BY ordine, id")->fetchAll()),
        'km' => $l && $l['km'] !== null ? (float)$l['km'] : null, 'oreMotore' => $l && $l['ore'] !== null ? (float)$l['ore'] : null,
        'ricambi' => array_map(fn($r) => ['articoloId' => (int)$r['articolo_id'], 'articolo' => trim($r['codice'] . ' ' . $r['descrizione']), 'um' => $r['um'], 'quantita' => (float)$r['quantita']],
            db()->query("SELECT r.articolo_id, r.quantita, a.codice, a.descrizione, a.um FROM str_prest_righe r JOIN articoli a ON a.id = r.articolo_id WHERE r.prestazione_id = $id AND r.tipo = 'materiale' ORDER BY r.ordine, r.id")->fetchAll()),
        'documentoRicambi' => db()->query("SELECT CONCAT('RO ', h.anno, '/', h.numero) FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id WHERE h.prestazione_id = $id AND t.codice = 'RO' AND h.stato <> 'annullato' LIMIT 1")->fetchColumn() ?: ''];
}
/** Lettura di km e ore fatta in un documento: sostituisce quella già legata al documento; la sequenza del mezzo deve tornare. */
function off_lettura_doc(int $testa, int $mz, string $data, string $fonte, $km, $ore, ?string $quandoUtc = null): void
{
    $v = function ($s, $n, $max) { $s = str_replace(['.', ','], ['', '.'], trim((string)$s)); if ($s === '') return null; if (!is_numeric($s) || (float)$s < 0 || (float)$s > $max) errore("$n non valido."); return round((float)$s, 1); };
    $km = $v($km, 'Km', 99999999); $ore = $v($ore, 'Ore motore', 9999999);
    $pdo = db(); $pdo->query("SELECT id FROM mezzi WHERE id = $mz FOR UPDATE");
    $pdo->prepare('DELETE FROM off_letture WHERE testa_id = ?')->execute([$testa]);
    if ($km === null && $ore === null) return;
    $quando = $quandoUtc ?? off_utc($data, $fonte === 'accettazione' ? '08:00' : '12:00');   // stesso giorno: prima l'accettazione, poi gli interventi (v357: consegna e ritiro con l'ora vera)
    $L = $pdo->query("SELECT id, letto_il, km, ore, sostituzione FROM off_letture WHERE mezzo_id = $mz AND annullata_il IS NULL")->fetchAll();
    $L[] = ['id' => null, 'letto_il' => $quando, 'km' => $km, 'ore' => $ore, 'sostituzione' => 0];
    if ($e = off_sequenza_errore($L)) errore($e);
    $pdo->prepare('INSERT INTO off_letture (azienda_id, mezzo_id, letto_il, km, ore, fonte, testa_id) VALUES (?, ?, ?, ?, ?, ?, ?)')->execute([AZ(), $mz, $quando, $km, $ore, $fonte, $testa]);
}

/* ---------- v354: ricambi negli interventi e budget delle ore (tempario) ----------
 * Ricambi: righe «materiale» dell'intervento (origine magazzino) e documento RO «Ricambi montati in officina» (causale USO_OFF: dal magazzino della sede
 * a consumo), con il mezzo lavorato come destinazione e il suo centro di costo sulle righe; si crea, si aggiorna e si annulla con l'intervento.
 * La giacenza non va sotto zero (parametro mag_no_negativo, controllo in mag_movimenti).
 * Budget: lavorazioni previste nell'ordine (off_odl_lavorazioni) con le ore proposte dal tempario; il consumo è la somma delle ore delle lavorazioni degli interventi
 * (dato calcolato, non salvato). Oltre la soglia (parametro) per passare a «pronto» serve il motivo per lavorazione (off_odl_scostamenti, motivi in off_motivi). */
const OFF_MOTIVI_BASE = [['danno', 'Danno maggiore del previsto'], ['mezzo', 'Condizioni del mezzo (usura, ruggine, bloccaggi)'], ['ricambio', 'Ricambio sbagliato o difettoso'],
    ['attrezzatura', 'Attrezzatura mancante'], ['diagnosi', 'Diagnosi difficile'], ['budget', 'Budget sottostimato'], ['altro', 'Altro']];
/** Schema 214. */
function off_354(PDO $pdo, string $T): void
{
    foreach ($pdo->query('SELECT id FROM aziende')->fetchAll(PDO::FETCH_COLUMN) as $az) if (function_exists('md_inizializza') && (int)$pdo->query("SELECT COUNT(*) FROM md_tipi WHERE azienda_id = $az")->fetchColumn()) {
        $pdo->prepare('INSERT IGNORE INTO md_causali (azienda_id, codice, nome, da_tipo, a_tipo) VALUES (?, ?, ?, ?, ?)')->execute([$az, 'USO_OFF', 'Ricambi montati in officina sul mezzo', 'magazzino', 'esterno']);
        $pdo->prepare("INSERT IGNORE INTO md_tipi (azienda_id, codice, nome, ciclo, intestatario, causali, valorizzato, evadibile_da, ordine, destinazione) VALUES (?, 'RO', 'Ricambi montati in officina', 'magazzino', '', 'USO_OFF', 0, '', 117, 'mezzo')")->execute([$az]);
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS off_motivi (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, codice VARCHAR(20) NOT NULL, nome VARCHAR(120) NOT NULL, ordine SMALLINT NOT NULL DEFAULT 0,
        attivo TINYINT(1) NOT NULL DEFAULT 1, creato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, creato_da VARCHAR(60) NOT NULL DEFAULT '', aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
        UNIQUE KEY uk_offm (azienda_id, codice), CONSTRAINT fk_offm_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT ck_b_off_motivi_attivo CHECK (attivo IN (0, 1))) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS off_odl_lavorazioni (id INT AUTO_INCREMENT PRIMARY KEY, odl_id INT NOT NULL, lavorazione_id INT NOT NULL, ore_budget DECIMAL(6,2) NOT NULL, ordine SMALLINT NOT NULL DEFAULT 0,
        UNIQUE KEY uk_offol (odl_id, lavorazione_id), KEY k_offol_l (lavorazione_id), CONSTRAINT fk_offol_odl FOREIGN KEY (odl_id) REFERENCES off_odl(id) ON DELETE CASCADE,
        CONSTRAINT fk_offol_l FOREIGN KEY (lavorazione_id) REFERENCES off_lavorazioni(id), CONSTRAINT ck_offol_ore CHECK (ore_budget > 0)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS off_odl_scostamenti (id INT AUTO_INCREMENT PRIMARY KEY, odl_id INT NOT NULL, lavorazione_id INT NOT NULL, motivo_id INT NOT NULL, nota VARCHAR(255) NOT NULL DEFAULT '',
        creato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, creato_da VARCHAR(60) NOT NULL DEFAULT '', UNIQUE KEY uk_offs (odl_id, lavorazione_id),
        CONSTRAINT fk_offs_odl FOREIGN KEY (odl_id) REFERENCES off_odl(id) ON DELETE CASCADE, CONSTRAINT fk_offs_l FOREIGN KEY (lavorazione_id) REFERENCES off_lavorazioni(id),
        CONSTRAINT fk_offs_m FOREIGN KEY (motivo_id) REFERENCES off_motivi(id)) $T");
    foreach ($pdo->query("SELECT DISTINCT azienda_id FROM divisioni WHERE codice = 'strade'")->fetchAll(PDO::FETCH_COLUMN) as $az) {
        $ins = $pdo->prepare("INSERT IGNORE INTO off_motivi (azienda_id, codice, nome, ordine, aggiornato, aggiornato_da, creato_da) VALUES (?, ?, ?, ?, UTC_TIMESTAMP(), 'sistema (v354)', 'sistema (v354)')");
        foreach (OFF_MOTIVI_BASE as $i => [$c, $n]) $ins->execute([$az, $c, $n, ($i + 1) * 10]);
    }
}
/** Ore proposte per una lavorazione: quella standard scritta a mano, altrimenti la media vera (con abbastanza interventi). */
function off_ore_proposte(int $az): array
{
    $min = (int)param_strade($az, 'off_tempario_min'); $o = [];
    foreach (db()->query("SELECT l.id, l.ore_standard, (SELECT COUNT(*) FROM off_int_lavorazioni x WHERE x.lavorazione_id = l.id AND x.ore IS NOT NULL) n, (SELECT AVG(x.ore) FROM off_int_lavorazioni x WHERE x.lavorazione_id = l.id AND x.ore IS NOT NULL) m FROM off_lavorazioni l WHERE l.azienda_id = $az") as $r)
        $o[(int)$r['id']] = $r['ore_standard'] !== null ? ['ore' => (float)$r['ore_standard'], 'fonte' => 'standard'] : ((int)$r['n'] >= $min && $r['m'] ? ['ore' => round((float)$r['m'], 2), 'fonte' => 'media di ' . $r['n'] . ' interventi'] : null);
    return array_filter($o);
}
/** Budget e consumo per lavorazione di un ordine: [lavorazione_id => [budget, consumo, scostamento %, oltre soglia, motivo]]. */
function off_budget(int $odl): array
{
    $az = AZ(); $soglia = (float)param_strade($az, 'off_budget_soglia'); $B = [];
    foreach (db()->query("SELECT b.lavorazione_id l, b.ore_budget o FROM off_odl_lavorazioni b WHERE b.odl_id = $odl ORDER BY b.ordine, b.id") as $r) $B[(int)$r['l']] = ['budget' => (float)$r['o'], 'consumo' => 0.0];
    foreach (db()->query("SELECT x.lavorazione_id l, SUM(x.ore) o FROM off_int_lavorazioni x JOIN off_interventi i ON i.prestazione_id = x.prestazione_id WHERE i.odl_id = $odl GROUP BY x.lavorazione_id") as $r)
        $B[(int)$r['l']] = ['budget' => $B[(int)$r['l']]['budget'] ?? 0.0, 'consumo' => (float)$r['o']];
    $mot = []; foreach (db()->query("SELECT s.lavorazione_id, s.motivo_id, m.nome, s.nota FROM off_odl_scostamenti s JOIN off_motivi m ON m.id = s.motivo_id WHERE s.odl_id = $odl") as $r) $mot[(int)$r['lavorazione_id']] = ['id' => (int)$r['motivo_id'], 'nome' => $r['nome'], 'nota' => $r['nota']];
    foreach ($B as $l => &$x) { $x['oltre'] = $x['consumo'] > $x['budget'] * (1 + $soglia / 100) + 0.0001 ? 1 : 0; $x['motivo'] = $mot[$l] ?? null; } unset($x);
    return $B;
}
/** Documento RO dei ricambi dell'intervento: creato, aggiornato o annullato secondo le righe. */
function off_ricambi_documento(int $pid, array $o, string $chi): void
{
    $az = AZ(); md_inizializza($az, $chi);
    $p = db()->query("SELECT h.data FROM str_prestazioni p JOIN md_teste h ON h.id = p.testa_id WHERE p.id = $pid")->fetch();
    $mag = (int)db()->query("SELECT magazzino_id FROM off_officine WHERE id = {$o['officina_id']}")->fetchColumn();
    $cdc = db()->query("SELECT centro_costo_id FROM mezzi_amm WHERE mezzo_id = {$o['mezzo_id']}")->fetchColumn() ?: null;
    $R = array_map(fn($x) => ['articolo_id' => (int)$x['articolo_id'], 'descrizione' => $x['descrizione'], 'um' => $x['um'], 'quantita' => (float)$x['q'], 'cantiere_id' => (int)$o['off_cant'], 'centro_costo_id' => $cdc ? (int)$cdc : null, 'note' => 'Intervento d\'officina'],
        db()->query("SELECT r.articolo_id, MAX(a.descrizione) descrizione, MAX(a.um) um, SUM(r.quantita) q FROM str_prest_righe r JOIN articoli a ON a.id = r.articolo_id WHERE r.prestazione_id = $pid AND r.tipo = 'materiale' GROUP BY r.articolo_id")->fetchAll());
    $old = db()->query("SELECT h.* FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id WHERE h.prestazione_id = $pid AND t.codice = 'RO' AND h.stato <> 'annullato' LIMIT 1")->fetch();
    if (!$R) { if ($old) md_annulla((int)$old['id'], $chi); return; }
    if ($old) {
        db()->prepare('UPDATE md_teste SET data = ?, orig_tipo = ?, orig_id = ?, dest_tipo = ?, dest_id = ?, cantiere_id = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute([$p['data'], 'magazzino', $mag, 'mezzo', (int)$o['mezzo_id'], (int)$o['off_cant'], $chi, $old['id']]);
        md_righe_scrivi((int)$old['id'], $R); md_movimenti((int)$old['id'], $chi);
    } else {
        $id = md_crea($az, 'RO', ['data' => $p['data'], 'orig_tipo' => 'magazzino', 'orig_id' => $mag, 'dest_tipo' => 'mezzo', 'dest_id' => (int)$o['mezzo_id'], 'cantiere_id' => (int)$o['off_cant'], 'area_id' => (int)$o['area_id'],
            'stato' => 'evaso', 'note' => off_odl_num($o) . ' · ricambi montati sul mezzo'], $R, $chi);
        db()->prepare('UPDATE md_teste SET prestazione_id = ? WHERE id = ?')->execute([$pid, $id]);
    }
}

/** Scrive un intervento d'officina (gestionale e app): controlli, righe, ore in rilevazione, lavorazioni, ricambi, lettura. */
function off_int_scrivi(array $u, array $in): array
{
    $az = AZ(); $pdo = db();
    $id = (int)($in['id'] ?? 0);
    if ($id) { $x = off_int_leggi($u, $id); $odl = $x['odlId']; } else $odl = (int)($in['odlId'] ?? 0);
    $o = off_odl_leggi($odl) ?? errore('Ordine di lavoro non trovato.', 404); off_area_ok($u, $o);
    if (!in_array($o['stato'], ['aperto', 'pronto'], true)) errore('L\'ordine è ' . $o['stato'] . ': gli interventi non si modificano. Riaprilo se serve.');
    if ($o['off_tipo'] !== 'interna') errore('L\'ordine è di un\'officina esterna: gli interventi si registrano solo nelle officine interne.');
    if (!$o['off_cant']) errore('L\'officina non ha il cantiere per le ore dei meccanici: indicalo nella pagina Officina.');
    $data = data_iso($in['data'] ?? '', 'Data dell\'intervento') ?? errore('Indica la data dell\'intervento.');
    if ($data < $o['data']) errore('L\'intervento non può essere prima dell\'accettazione dell\'ordine (' . date('d/m/Y', strtotime($o['data'])) . ').');
    $note = testo($in['note'] ?? '', 4000, false, 'Note');
    $P = []; foreach ((array)($in['persone'] ?? []) as $r) { $d = (int)($r['dipendenteId'] ?? 0); if (!$d) continue; della_azienda('dipendenti', $d, 'Meccanico');
        $h = numero_o_null(str_replace(',', '.', (string)($r['ore'] ?? '')), 'Ore', 24) ?? errore('Indica le ore di ogni meccanico.'); if ($h <= 0) errore('Le ore devono essere più di zero.');
        if (isset($P[$d])) errore('Un meccanico è indicato due volte.'); $P[$d] = $h; }
    if (!$P) errore('Indica almeno un meccanico con le ore.');
    $L = []; foreach ((array)($in['lavorazioni'] ?? []) as $r) { $l = (int)($r['lavorazioneId'] ?? 0); if (!$l) continue;
        $q = $pdo->prepare('SELECT id FROM off_lavorazioni WHERE id = ? AND azienda_id = ?'); $q->execute([$l, $az]); if (!$q->fetch()) errore('Lavorazione non valida.');
        if (isset($L[$l])) errore('Una lavorazione è indicata due volte.');
        $h = trim((string)($r['ore'] ?? '')) === '' ? null : numero_o_null(str_replace(',', '.', (string)$r['ore']), 'Ore della lavorazione', 999);
        $L[$l] = ['ore' => $h ?: null, 'note' => testo($r['note'] ?? '', 255, false, 'Note della lavorazione')]; }
    if (!$L) errore('Indica almeno una lavorazione (serve al tempario e allo storico del mezzo).');
    $hasB = tabella_esiste('off_odl_lavorazioni') && (int)$pdo->query("SELECT COUNT(*) FROM off_odl_lavorazioni WHERE odl_id = $odl")->fetchColumn();
    if ($hasB) foreach ($L as $x) if (!$x['ore']) errore('L\'ordine ha il budget delle ore: indica le ore di ogni lavorazione.');
    $RIC = []; foreach ((array)($in['ricambi'] ?? []) as $r) { $art = (int)($r['articoloId'] ?? 0); if (!$art) continue;
        $q = $pdo->prepare('SELECT id, descrizione, um FROM articoli WHERE id = ? AND azienda_id = ?'); $q->execute([$art, $az]); $a = $q->fetch() ?: errore('Ricambio non valido.');
        $qt = numero_o_null(str_replace(',', '.', (string)($r['quantita'] ?? '')), 'Quantità del ricambio', 99999) ?? 0; if ($qt <= 0) errore('Indica la quantità di ogni ricambio.');
        $RIC[$art] = ['q' => ($RIC[$art]['q'] ?? 0) + $qt, 'd' => $a['descrizione'], 'um' => $a['um']]; }
    $oreL = array_sum(array_map(fn($x) => (float)$x['ore'], $L)); $oreP = array_sum($P);
    if ($oreL > 0 && abs($oreL - $oreP) > 0.01) errore('Le ore delle lavorazioni (' . off_num($oreL) . ') devono essere uguali alle ore dei meccanici (' . off_num($oreP) . '), oppure lascia vuote le ore delle lavorazioni.');
    $tx = !db_in_transazione(); if ($tx) $pdo->beginTransaction();
    $campi = ['cantiere_id' => (int)$o['off_cant'], 'area_id' => (int)$o['area_id'], 'data' => $data, 'note' => $note, 'descrizione' => mb_substr(off_odl_num($o) . ' · ' . trim($o['mcod'] . ' ' . $o['targa']), 0, 255)];
    if ($id) {
        $st = $pdo->prepare('UPDATE str_prestazioni SET versione = versione + 1 WHERE id = ? AND versione = ?'); $st->execute([$id, (int)($in['versione'] ?? 0)]);
        if (!$st->rowCount()) { errore('L\'intervento è stato modificato da un altro utente: ricarica e riprova.', 409); }
        gen_scrivi('intervento', $id, $campi, $u['username']);
        $pdo->prepare('DELETE FROM str_prest_righe WHERE prestazione_id = ?')->execute([$id]);   // le ore del registro vanno via con le righe
        $pdo->prepare('DELETE FROM off_int_lavorazioni WHERE prestazione_id = ?')->execute([$id]);
    } else {
        $id = gen_scrivi('intervento', 0, $campi + ['azienda_id' => $az, 'anno' => (int)substr($data, 0, 4), 'genere' => 'officina'], $u['username']);
        $pdo->prepare('INSERT INTO off_interventi (prestazione_id, odl_id) VALUES (?, ?)')->execute([$id, $odl]);
    }
    $ins = $pdo->prepare("INSERT INTO str_prest_righe (prestazione_id, tipo, dipendente_id, quantita, um, ordine) VALUES (?, 'personale', ?, ?, 'H', ?)");
    $i = 0; foreach ($P as $d => $h) $ins->execute([$id, $d, $h, $i++]);
    ore_prestazione_scrivi($id, $u['username']);   // le ore dei meccanici vanno nel registro unico (rilevazione), sul cantiere dell'officina
    $ins = $pdo->prepare("INSERT INTO str_prest_righe (prestazione_id, tipo, articolo_id, origine, descrizione, quantita, um, ordine) VALUES (?, 'materiale', ?, 'magazzino', ?, ?, ?, ?)");
    foreach ($RIC as $art => $x) $ins->execute([$id, $art, mb_substr((string)$x['d'], 0, 255), $x['q'], mb_substr((string)$x['um'], 0, 12), $i++]);
    if (tabella_esiste('off_motivi')) off_ricambi_documento($id, $o, $u['username']);   // v354: scarico dal magazzino della sede (la giacenza non va sotto zero)
    $ins = $pdo->prepare('INSERT INTO off_int_lavorazioni (prestazione_id, lavorazione_id, ore, note, ordine) VALUES (?, ?, ?, ?, ?)');
    $i = 0; foreach ($L as $l => $x) $ins->execute([$id, $l, $x['ore'], $x['note'], $i++]);
    $tid = (int)$pdo->query("SELECT testa_id FROM str_prestazioni WHERE id = $id")->fetchColumn();
    if (array_key_exists('km', $in) || array_key_exists('ore', $in)) off_lettura_doc($tid, (int)$o['mezzo_id'], $data, 'intervento', $in['km'] ?? '', $in['ore'] ?? '');
    if ($tx) $pdo->commit();
    registra('off_int_salva', off_odl_num($o) . " intervento $id" . (!empty($u['app']) ? ' (app)' : ''));
    return ['id' => $id, 'numero' => (string)$pdo->query("SELECT CONCAT('INT ', h.anno, '/', LPAD(h.numero, 4, '0')) FROM str_prestazioni p JOIN md_teste h ON h.id = p.testa_id WHERE p.id = $id")->fetchColumn()];
}

/* ---------- v355: officina nell'app «IGSA lavoro» (funzione app_officina) ----------
 * Il meccanico vede gli ordini aperti e pronti della sua sede (area del dipendente nella divisione Strade) e registra l'intervento: meccanici e ore,
 * lavorazioni con le ore, ricambi dal magazzino della sede, km e ore del mezzo, note, foto. Senza rete resta in coda e si invia una volta sola (uuid). */
/** Schema 215: la funzione dell'app ai ruoli dell'officina. */
function off_355(PDO $pdo, string $T): void
{
    if (tabella_esiste('menu_cfg')) $pdo->exec("INSERT IGNORE INTO menu_cfg (azienda_id, divisione_id, chiave, etichetta, padre, ordine, nascosta, aggiornato, aggiornato_da)
        SELECT azienda_id, divisione_id, 'strtempario', '', padre, COALESCE(ordine, 0) + 1, 0, UTC_TIMESTAMP(), 'aggiornamento' FROM menu_cfg m WHERE chiave = 'strofficine'
        AND NOT EXISTS (SELECT 1 FROM (SELECT azienda_id, divisione_id FROM menu_cfg WHERE chiave = 'strtempario') x WHERE x.azienda_id = m.azienda_id AND x.divisione_id = m.divisione_id)");
    if (colonna_esiste('ruoli_div', 'solo_app')) $pdo->exec("UPDATE ruoli_div r JOIN divisioni d ON d.id = r.divisione_id SET r.solo_app = 1 WHERE d.codice = 'strade' AND r.codice = 'meccanico'");   // il meccanico entra dall'app, come l'operaio
    $ins = $pdo->prepare('INSERT IGNORE INTO permessi_div (divisione_id, ruolo, funzione, livello) VALUES (?, ?, ?, ?)');
    foreach ($pdo->query("SELECT r.divisione_id, r.codice FROM ruoli_div r JOIN divisioni d ON d.id = r.divisione_id WHERE d.codice = 'strade'")->fetchAll() as $r)
        if (isset(PERMESSI_DEFAULT_STRADE[$r['codice']]['app_officina'])) $ins->execute([$r['divisione_id'], $r['codice'], 'app_officina', PERMESSI_DEFAULT_STRADE[$r['codice']]['app_officina']]);
}
/** Utente dell'app con la sede del dipendente (per vedere solo gli ordini della sua officina). */
function off_app_utente(array $d): array
{
    $u = app_contesto($d)['u'];
    $st = db()->prepare("SELECT dd.area_id FROM dipendenti_divisioni dd JOIN divisioni v ON v.id = dd.divisione_id WHERE dd.dipendente_id = ? AND v.codice = 'strade'"); $st->execute([(int)$d['id']]);
    $u['area_id'] = ($a = $st->fetchColumn()) ? (int)$a : null;
    return $u;
}
function off_app_dati(array $d): array
{
    $u = off_app_utente($d); $az = AZ(); $pdo = db();
    $w = $u['area_id'] ? ' AND h.area_id = ' . (int)$u['area_id'] : '';
    $L = []; $mag = [];
    if (app_puo($d, 'officina')) foreach ($pdo->query("SELECT o.id FROM off_odl o JOIN md_teste h ON h.id = o.testa_id JOIN off_officine f ON f.id = o.officina_id WHERE h.azienda_id = $az AND h.stato IN ('aperto', 'pronto') AND f.tipo = 'interna'$w ORDER BY h.data, o.id")->fetchAll(PDO::FETCH_COLUMN) as $id) {
        $o = off_odl_leggi((int)$id); $j = off_odl_json($o);
        $j['budget'] = array_map(fn($l, $b) => ['lavorazioneId' => $l, 'budget' => $b['budget'], 'consumo' => $b['consumo']], array_keys(off_budget((int)$id)), off_budget((int)$id));
        $j['anomalie'] = array_map(fn($r) => ['descrizione' => $r['descrizione'], 'fermo' => (int)$r['fermo']], $pdo->query("SELECT descrizione, fermo FROM str_anomalie WHERE odl_id = " . (int)$id . " ORDER BY id")->fetchAll());
        $j['interventiFatti'] = array_map(fn($r) => ['numero' => sprintf('INT %d/%04d', $r['anno'], $r['numero']), 'data' => $r['data'], 'ore' => (float)$r['ore']],
            $pdo->query("SELECT h.anno, h.numero, h.data, (SELECT COALESCE(SUM(r.quantita), 0) FROM v_str_prest_righe r WHERE r.prestazione_id = p.id AND r.tipo = 'personale') ore FROM off_interventi i JOIN str_prestazioni p ON p.id = i.prestazione_id JOIN md_teste h ON h.id = p.testa_id WHERE i.odl_id = " . (int)$id . ' ORDER BY h.data')->fetchAll());
        $j['magazzinoId'] = (int)$pdo->query("SELECT magazzino_id FROM off_officine WHERE id = {$o['officina_id']}")->fetchColumn(); $mag[$j['magazzinoId']] = 1;
        $L[] = $j;
    }
    $R = []; foreach (array_keys($mag) as $m) { if (!$m) continue; $G = array_filter(mag_giacenze($az, 'magazzino', $m), fn($x) => $x > 0.0005);
        $R[$m] = $G ? array_map(fn($a) => ['id' => (int)$a['id'], 'nome' => trim($a['codice'] . ' ' . $a['descrizione']), 'um' => $a['um'], 'giacenza' => (float)$G[(int)$a['id']]], $pdo->query('SELECT id, codice, descrizione, um FROM articoli WHERE id IN (' . implode(',', array_map('intval', array_keys($G))) . ') ORDER BY codice')->fetchAll()) : []; }
    $wp = $u['area_id'] ? ' AND area_id = ' . (int)$u['area_id'] : '';
    // v357: mezzi da consegnare o da ritirare alle officine esterne della sede (per l'autista)
    $CR = [];
    if (app_puo($d, 'off_consegne') && tabella_esiste('off_passaggi')) foreach ($pdo->query("SELECT o.id FROM off_odl o JOIN md_teste h ON h.id = o.testa_id JOIN off_officine f ON f.id = o.officina_id WHERE h.azienda_id = $az AND h.stato IN ('aperto', 'pronto') AND f.tipo = 'esterna'$w ORDER BY h.data, o.id")->fetchAll(PDO::FETCH_COLUMN) as $id) {
        $o = off_odl_leggi((int)$id); $P = off_passaggi_validi((int)$id);
        $azione = !isset($P['consegna']) ? ((int)($o['n_of'] ?? 0) || off_in_garanzia((int)$o['mezzo_id'], (int)$o['officina_id']) ? 'consegna' : null) : (!isset($P['ritiro']) ? 'ritiro' : null);
        if (!$azione) continue;
        $f = $pdo->query("SELECT o.nome, o.indirizzo, o.latitudine, o.longitudine, o.raggio_m FROM off_officine o WHERE o.id = {$o['officina_id']}")->fetch();
        $rec = tabella_esiste('rec_mezzi') ? $pdo->query("SELECT km_totali, ore_totali FROM rec_mezzi WHERE mezzo_id = {$o['mezzo_id']} ORDER BY fix_gps DESC LIMIT 1")->fetch() : null;
        $CR[] = ['odlId' => (int)$id, 'numero' => off_odl_num($o), 'azione' => $azione, 'mezzo' => trim($o['mcod'] . ' ' . $o['targa']), 'mezzoDesc' => $o['mdesc'], 'oggetto' => $o['oggetto'], 'fase' => off_odl_fase($o),
            'officina' => $f['nome'], 'indirizzo' => $f['indirizzo'], 'lat' => $f['latitudine'] !== null ? (float)$f['latitudine'] : null, 'lon' => $f['longitudine'] !== null ? (float)$f['longitudine'] : null, 'raggio' => (int)$f['raggio_m'], 'ritiro' => $o['ritiro'],
            'kmRecord' => $rec && $rec['km_totali'] !== null ? (float)$rec['km_totali'] : null, 'oreRecord' => $rec && $rec['ore_totali'] !== null ? (float)$rec['ore_totali'] : null];
    }
    return ['odl' => $L, 'ricambi' => $R, 'io' => (int)$d['id'], 'consegne' => $CR, 'controlli' => tabella_esiste('off_controlli') && app_puo($d, 'off_consegne') ? off_controlli($az) : [],
        'colleghi' => array_map(fn($x) => ['id' => (int)$x['id'], 'nome' => $x['n']], $pdo->query("SELECT id, CONCAT(cognome, ' ', nome) n FROM v_dipendenti_strade WHERE azienda_id = $az AND stato = 'in_forza'$wp ORDER BY cognome, nome")->fetchAll()),
        'lavorazioni' => array_map(fn($l) => ['id' => (int)$l['id'], 'codice' => $l['codice'], 'nome' => $l['nome']], $pdo->query("SELECT id, codice, nome FROM off_lavorazioni WHERE azienda_id = $az AND attivo = 1 ORDER BY codice")->fetchAll())];
}
/** Intervento dall'app: una volta sola per uuid (anche le foto lo trovano con l'uuid, come la prestazione). */
function off_app_int(array $d, array $in): array
{
    $uuid = strtolower((string)($in['uuid'] ?? '')); if (!preg_match('/^[0-9a-f-]{36}$/', $uuid)) errore('Intervento non valido.');
    $st = db()->prepare("SELECT ref_id FROM app_invii WHERE uuid = ? AND tipo = 'prestazione'"); $st->execute([$uuid]); if ($x = $st->fetchColumn()) return ['id' => (int)$x, 'doppio' => true];
    $u = off_app_utente($d);
    $pdo = db(); $pdo->beginTransaction();
    $r = off_int_scrivi($u, ['odlId' => (int)($in['odlId'] ?? 0), 'data' => $in['data'] ?? '', 'note' => $in['note'] ?? '', 'persone' => $in['persone'] ?? [], 'lavorazioni' => $in['lavorazioni'] ?? [],
        'ricambi' => $in['ricambi'] ?? [], 'km' => $in['km'] ?? '', 'ore' => $in['oreMotore'] ?? '']);
    $pdo->prepare("INSERT INTO app_invii (uuid, tipo, ref_id, dipendente_id, ricevuto) VALUES (?, 'prestazione', ?, ?, UTC_TIMESTAMP())")->execute([$uuid, $r['id'], (int)$d['id']]);
    $pdo->commit();
    return $r;
}

/* ===== v356 (schema 216): officina esterna. Preventivi con la richiesta d'acquisto collegata all'ordine di lavoro (decisione del 12/12):
 * righe = lavorazioni standard (a corpo, con le ore offerte da ogni officina per il confronto con il tempario) e ricambi;
 * flusso «Officina esterna» (Flussi autorizzativi) con la verifica del magazzino solo per i ricambi e un'autorizzazione dei titolari senza soglia;
 * l'ordine al fornitore va sul mezzo (destinazione mezzo), la fattura lo evade come sempre. ===== */
const FLUSSO_OFFICINA_ESTERNA_BASE = [
    ['nome' => "Richiesta dell'officina", 'tipo' => 'richiesta', 'ruoli' => ['capo_officina'], 'approvatori' => 'uno', 'sogliaMin' => null, 'sogliaMax' => null, 'saltabile' => 0, 'seSalta' => '', 'azioni' => ['invia'], 'note' => "Il capo officina chiede i preventivi dall'ordine di lavoro."],
    ['nome' => 'Verifica dei ricambi', 'tipo' => 'verifica', 'ruoli' => ['magazzino'], 'approvatori' => 'uno', 'sogliaMin' => null, 'sogliaMax' => null, 'saltabile' => 1, 'seSalta' => 'prosegui', 'azioni' => ['approva', 'rimanda'], 'note' => 'Il magazzino verifica solo le righe di ricambio; le lavorazioni passano direttamente all\'ufficio acquisti.'],
    ['nome' => 'Preventivi delle officine', 'tipo' => 'preventivi', 'ruoli' => ['acquisti'], 'approvatori' => 'uno', 'sogliaMin' => null, 'sogliaMax' => null, 'saltabile' => 0, 'seSalta' => '', 'azioni' => ['approva', 'rimanda', 'rifiuta'], 'note' => "L'ufficio acquisti raccoglie i preventivi: per ogni lavorazione importo e ore."],
    ['nome' => 'Autorizzazione', 'tipo' => 'autorizzazione', 'ruoli' => ['titolare'], 'approvatori' => 'uno', 'sogliaMin' => null, 'sogliaMax' => null, 'saltabile' => 0, 'seSalta' => '', 'azioni' => ['approva', 'rimanda', 'rifiuta'], 'note' => 'Una sola autorizzazione dei titolari, sempre, con il confronto con il tempario.'],
];
/** Flusso proposto per la divisione: solo i ruoli che la divisione ha. */
function off_flusso_esterna_proposta(int $div): array
{
    $R = ruoli_div($div); $F = [];
    foreach (FLUSSO_OFFICINA_ESTERNA_BASE as $p) { $p['ruoli'] = array_values(array_filter($p['ruoli'], fn($r) => isset($R[$r]))); if ($p['ruoli']) $F[] = $p; }
    return $F;
}
function off_356(PDO $pdo, string $T): void
{
    if (!colonna_esiste('rda', 'odl_id')) $pdo->exec('ALTER TABLE rda ADD COLUMN odl_id INT NULL, ADD KEY k_rda_odl (odl_id), ADD CONSTRAINT fk_rda_odl FOREIGN KEY (odl_id) REFERENCES off_odl(id)');
    $pdo->exec("CREATE TABLE IF NOT EXISTS off_rda_righe (riga_id INT NOT NULL PRIMARY KEY, lavorazione_id INT NOT NULL, KEY k_offrr_l (lavorazione_id),
        CONSTRAINT fk_offrr_r FOREIGN KEY (riga_id) REFERENCES md_righe(id) ON DELETE CASCADE, CONSTRAINT fk_offrr_l FOREIGN KEY (lavorazione_id) REFERENCES off_lavorazioni(id)) $T");
    if (!colonna_esiste('rda_offerte', 'ore')) $pdo->exec('ALTER TABLE rda_offerte ADD COLUMN ore DECIMAL(7,2) NULL, ADD CONSTRAINT ck_rdao_ore CHECK (ore IS NULL OR ore > 0)');
    riorg_vista_genere($pdo, 'rda');
    $insF = $pdo->prepare("INSERT IGNORE INTO flussi (divisione_id, tipo, passi, aggiornato, aggiornato_da) VALUES (?, 'officina_esterna', ?, UTC_TIMESTAMP(), 'sistema (v356)')");
    $insP = $pdo->prepare("INSERT IGNORE INTO permessi_div (divisione_id, ruolo, funzione, livello) VALUES (?, 'capo_officina', 'rda', 'M')");
    foreach ($pdo->query("SELECT id FROM divisioni WHERE codice = 'strade'")->fetchAll(PDO::FETCH_COLUMN) as $d) {
        $insF->execute([$d, json_encode(off_flusso_esterna_proposta((int)$d), JSON_UNESCAPED_UNICODE)]);
        if ($pdo->query("SELECT 1 FROM ruoli_div WHERE divisione_id = $d AND codice = 'capo_officina'")->fetchColumn()) $insP->execute([$d]);
    }
}
/** Tipo di flusso della RdA: quello dell'officina esterna se è collegata a un ordine di lavoro. */
function off_rda_flusso_tipo(?array $r): string { return $r && !empty($r['odl_id']) ? 'officina_esterna' : 'acquisti'; }
/** Lavorazione delle righe di una testata: [riga_id => lavorazione_id]. */
function off_rda_lavorazioni(int $testa): array
{
    if (!tabella_esiste('off_rda_righe')) return [];
    $L = []; foreach (db()->query("SELECT x.riga_id, x.lavorazione_id FROM off_rda_righe x JOIN md_righe r ON r.id = x.riga_id WHERE r.testa_id = $testa") as $r) $L[(int)$r['riga_id']] = (int)$r['lavorazione_id'];
    return $L;
}
/** Riferimenti del tempario per le lavorazioni: standard scritta a mano, ore vere dei nostri meccanici (numero, media, minimo, massimo), ore dei preventivi esterni scelti. */
function off_tempario_rif(int $az, array $ids, int $tranneTesta = 0): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids)))); if (!$ids) return [];
    $in = implode(',', $ids); $R = [];
    foreach (db()->query("SELECT l.id, l.codice, l.nome, l.ore_standard, (SELECT COUNT(*) FROM off_int_lavorazioni x WHERE x.lavorazione_id = l.id AND x.ore IS NOT NULL) n,
        (SELECT AVG(x.ore) FROM off_int_lavorazioni x WHERE x.lavorazione_id = l.id AND x.ore IS NOT NULL) m, (SELECT MIN(x.ore) FROM off_int_lavorazioni x WHERE x.lavorazione_id = l.id AND x.ore IS NOT NULL) mi,
        (SELECT MAX(x.ore) FROM off_int_lavorazioni x WHERE x.lavorazione_id = l.id AND x.ore IS NOT NULL) ma FROM off_lavorazioni l WHERE l.azienda_id = $az AND l.id IN ($in)") as $l)
        $R[(int)$l['id']] = ['codice' => $l['codice'], 'nome' => $l['nome'], 'standard' => $l['ore_standard'] !== null ? (float)$l['ore_standard'] : null, 'n' => (int)$l['n'],
            'media' => $l['m'] !== null ? round((float)$l['m'], 2) : null, 'min' => $l['mi'] !== null ? (float)$l['mi'] : null, 'max' => $l['ma'] !== null ? (float)$l['ma'] : null, 'esterneN' => 0, 'esterneMedia' => null];
    foreach (db()->query("SELECT x.lavorazione_id l, COUNT(*) n, AVG(o.ore) m FROM off_rda_righe x JOIN rda_offerte o ON o.riga_id = x.riga_id AND o.scelta = 1 AND o.ore IS NOT NULL
        JOIN md_righe r ON r.id = x.riga_id JOIN rda a ON a.testa_id = r.testa_id JOIN md_teste h ON h.id = a.testa_id WHERE h.stato IN ('autorizzata', 'chiusa') AND x.lavorazione_id IN ($in) AND a.testa_id <> $tranneTesta GROUP BY x.lavorazione_id") as $e)
        if (isset($R[(int)$e['l']])) { $R[(int)$e['l']]['esterneN'] = (int)$e['n']; $R[(int)$e['l']]['esterneMedia'] = round((float)$e['m'], 2); }
    // ore di riferimento per il confronto: la standard, altrimenti la media vera con abbastanza interventi (come il budget)
    $min = (int)param_strade($az, 'off_tempario_min');
    foreach ($R as &$x) $x['rif'] = $x['standard'] ?? ($x['n'] >= $min ? $x['media'] : null); unset($x);
    return $R;
}
/** Scostamento delle ore offerte dal riferimento, in percentuale (null se manca un dato). */
function off_scost(?float $ore, ?float $rif): ?int { return $ore === null || !$rif ? null : (int)round(($ore - $rif) / $rif * 100); }
/** Righe di lavorazione della RdA con le offerte oltre la soglia del tempario (per l'autorizzazione). */
function off_rda_scostamenti(array $r): array
{
    $L = off_rda_lavorazioni((int)$r['testa_id']); if (!$L) return [];
    $soglia = (int)param_strade((int)$r['azienda_id'], 'off_preventivo_soglia'); $T = off_tempario_rif((int)$r['azienda_id'], $L, (int)$r['testa_id']); $S = [];
    foreach (db()->query('SELECT o.riga_id, o.ore, x.descrizione FROM rda_offerte o JOIN md_righe x ON x.id = o.riga_id WHERE o.scelta = 1 AND o.riga_id IN (' . implode(',', array_keys($L)) . ')') as $o) {
        $t = $T[$L[(int)$o['riga_id']]] ?? null; $sc = off_scost($o['ore'] === null ? null : (float)$o['ore'], $t['rif'] ?? null);
        if ($sc !== null && $sc > $soglia) $S[] = ['descrizione' => $o['descrizione'], 'ore' => (float)$o['ore'], 'rif' => $t['rif'], 'scostamento' => $sc];
    }
    return $S;
}
/** Righe dell'ordine di lavoro esterno da mettere nella RdA: le lavorazioni previste (a corpo). Restituisce l'id della RdA. */
function off_odl_rda(array $u, int $odl): int
{
    $az = AZ(); $pdo = db();
    $o = off_odl_leggi($odl) ?? errore('Ordine di lavoro non trovato.', 404); off_area_ok($u, $o);
    if ($o['off_tipo'] !== 'esterna') errore('I preventivi si chiedono solo per i lavori all\'officina esterna.');
    if ($o['stato'] !== 'aperto') errore('L\'ordine di lavoro è ' . (OFF_STATI_ODL[$o['stato']] ?? $o['stato']) . ': i preventivi si chiedono con l\'ordine aperto.');
    $B = $pdo->query("SELECT b.lavorazione_id, l.codice, l.nome FROM off_odl_lavorazioni b JOIN off_lavorazioni l ON l.id = b.lavorazione_id WHERE b.odl_id = $odl ORDER BY b.ordine, b.id")->fetchAll();
    if (!$B) errore('Indica prima nell\'ordine di lavoro le lavorazioni previste: diventano le righe del preventivo.');
    $d = divisione_corrente(); if (($d['codice'] ?? '') !== 'strade') errore('Le officine sono della divisione Strade e autostrade.');
    $rid = (int)$pdo->query("SELECT r.id FROM rda r JOIN md_teste h ON h.id = r.testa_id WHERE r.odl_id = $odl AND h.stato NOT IN ('annullata', 'rifiutata') ORDER BY r.id DESC LIMIT 1")->fetchColumn();
    $pdo->beginTransaction();
    if ($rid) {
        $r = $pdo->query("SELECT * FROM v_rda WHERE id = $rid")->fetch();
        if ($r['stato'] !== 'bozza') { $pdo->rollBack(); errore('La richiesta d\'acquisto di questo ordine è già inserita: le righe si cambiano dalla richiesta.'); }
    } else {
        $sede = (int)$pdo->query("SELECT o.cantiere_id FROM off_officine o JOIN str_magazzini g ON g.id = o.magazzino_id WHERE o.azienda_id = $az AND o.tipo = 'interna' AND g.area_id = " . (int)$o['area_id'] . ' ORDER BY o.id LIMIT 1')->fetchColumn() ?: null;
        $anno = (int)gmdate('Y'); $f = $pdo->query("SELECT fornitore_id FROM off_officine WHERE id = {$o['officina_id']}")->fetchColumn();
        $rid = gen_scrivi('rda', 0, ['azienda_id' => $az, 'divisione_id' => (int)$d['id'], 'anno' => $anno, 'numero' => gen_numero($az, 'rda', $anno), 'richiedente_id' => (int)$u['id'], 'stato' => 'bozza',
            'oggetto' => mb_substr('Officina esterna · ' . trim($o['mcod'] . ' ' . $o['targa']) . ' · ' . off_odl_num($o), 0, 200), 'descrizione' => $o['oggetto'], 'data_esecuzione' => pr_oggi(),
            'cantiere_id' => $sede, 'area_id' => (int)$o['area_id'], 'fornitore_prop_id' => $f ? (int)$f : null, 'fornitore_prop' => '', 'odl_id' => $odl], $u['username']);
        rda_evento(['id' => $rid], $u, 'creata', '', 'bozza', 'Dall\'ordine di lavoro ' . off_odl_num($o));
        $r = $pdo->query("SELECT * FROM v_rda WHERE id = $rid")->fetch();
    }
    // le righe di lavorazione seguono le lavorazioni previste; le righe dei ricambi restano come sono
    $tid = (int)$r['testa_id']; $L = off_rda_lavorazioni($tid); $per = array_flip($L);
    $R = []; foreach ($pdo->query("SELECT * FROM md_righe WHERE testa_id = $tid ORDER BY ordine, id")->fetchAll() as $x) if (!isset($L[(int)$x['id']])) $R[] = $x + ['_lav' => 0];
    $lav = array_map(fn($b) => ['id' => $per[(int)$b['lavorazione_id']] ?? 0, 'articolo_id' => null, 'descrizione' => mb_substr($b['codice'] . ' · ' . $b['nome'], 0, 255), 'um' => 'a corpo', 'quantita' => 1, 'note' => '', '_lav' => (int)$b['lavorazione_id']], $B);
    $R = array_merge($lav, $R);
    md_righe_scrivi($tid, array_map(fn($x) => array_diff_key($x, ['_lav' => 1]), $R));
    $pdo->exec("DELETE x FROM off_rda_righe x JOIN md_righe r ON r.id = x.riga_id WHERE r.testa_id = $tid");
    $ins = $pdo->prepare('INSERT INTO off_rda_righe (riga_id, lavorazione_id) VALUES (?, ?)');
    $ids = $pdo->query("SELECT id FROM md_righe WHERE testa_id = $tid ORDER BY ordine, id")->fetchAll(PDO::FETCH_COLUMN);
    foreach (array_values($R) as $i => $x) if ($x['_lav']) $ins->execute([(int)$ids[$i], $x['_lav']]);
    $pdo->commit();
    registra('off_odl_rda', off_odl_num($o) . " → RdA $rid");
    return $rid;
}
/** Richieste d'acquisto e ordini ai fornitori di un ordine di lavoro esterno, per la scheda e la fase. */
function off_odl_acquisti(int $odl): array
{
    if (!colonna_esiste('rda', 'odl_id')) return ['rda' => [], 'ordini' => []];
    $R = db()->query("SELECT r.id, r.anno, r.numero, r.stato, r.totale FROM v_rda r WHERE r.odl_id = $odl ORDER BY r.id")->fetchAll();
    $O = $R ? db()->query("SELECT h.id, h.anno, h.numero, h.stato, h.totale, h.data, h.fornitore_id, f.ragione_sociale forn, h.rda_id FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id LEFT JOIN fornitori f ON f.id = h.fornitore_id
        WHERE t.codice = 'OF' AND h.rda_id IN (" . implode(',', array_map(fn($x) => (int)$x['id'], $R)) . ") ORDER BY h.id")->fetchAll() : [];
    return ['rda' => array_map(fn($x) => ['id' => (int)$x['id'], 'numero' => sprintf('%d/%03d', $x['anno'], $x['numero']), 'stato' => $x['stato'], 'statoNome' => STATI_RDA[$x['stato']] ?? $x['stato'], 'totale' => $x['totale'] !== null ? (float)$x['totale'] : null], $R),
        'ordini' => array_map(fn($x) => ['id' => (int)$x['id'], 'numero' => sprintf('OF %d/%d', $x['anno'], $x['numero']), 'stato' => $x['stato'], 'data' => $x['data'], 'fornitoreId' => (int)$x['fornitore_id'], 'fornitore' => (string)$x['forn'], 'totale' => $x['totale'] !== null ? (float)$x['totale'] : null], $O)];
}
/** v356: l'ordine al fornitore di una RdA dell'officina esterna va al fornitore dell'officina indicata nell'ordine di lavoro e sul mezzo dell'ordine. */
function off_of_controlla(array $h): void
{
    if (!colonna_esiste('rda', 'odl_id')) return;
    $o = db()->query('SELECT o.id, o.mezzo_id, f.fornitore_id, f.nome FROM rda r JOIN off_odl o ON o.id = r.odl_id JOIN off_officine f ON f.id = o.officina_id WHERE r.id = ' . (int)$h['rda_id'])->fetch();
    if (!$o) return;
    if ((int)$h['fornitore_id'] !== (int)$o['fornitore_id']) {
        $n = (string)db()->query('SELECT ragione_sociale FROM fornitori WHERE id = ' . (int)$h['fornitore_id'])->fetchColumn();
        errore("L'ordine di lavoro indica l'officina «{$o['nome']}», ma questo ordine è a «{$n}». Prima cambia l'officina nell'ordine di lavoro (la sede di {$n} che fa il lavoro), poi conferma.");
    }
    if ($h['dest_tipo'] !== 'mezzo' || (int)$h['dest_id'] !== (int)$o['mezzo_id']) errore("L'ordine all'officina esterna va sul mezzo dell'ordine di lavoro: indica come destinazione il mezzo.");
}

/* ===== v357 (schema 217): consegna, ritiro e collaudo dell'officina esterna; ricambi del nostro magazzino consegnati all'officina esterna =====
 * Documento «Consegna e ritiro del mezzo» (CRM, genere passaggio_off, tabella off_passaggi): tipo consegna | ritiro | collaudo, data e ora, autista che firma
 * (consegna e ritiro), persona dell'officina, km e ore (lettura del documento in off_letture), carburante, dotazioni a bordo (off_pass_dotazioni),
 * foto guidate (allegati «off_pass» con la voce in off_pass_foto), firma (allegato «off_firma»), posizione del telefono e del mezzo da Record al momento
 * della firma (copiate nel documento come prova di quel momento). Esito del collaudo al rientro. Foto e dotazioni richieste: off_controlli (pagina Officina).
 * Nulla si cancella: un documento sbagliato si annulla con il motivo (la sua lettura viene annullata). */
const OFF_PASS_TIPI = ['consegna' => "Consegna all'officina esterna", 'ritiro' => "Ritiro dall'officina esterna", 'collaudo' => 'Collaudo al rientro'];
const OFF_CONTROLLI_BASE = [   // dal documento della proposta: quattro lati, quadro, eventuali danni; estintore, cassetta, triangolo, chiavi
    ['foto', 'davanti', 'Davanti', 1], ['foto', 'dietro', 'Dietro', 1], ['foto', 'sinistra', 'Lato sinistro', 1], ['foto', 'destra', 'Lato destro', 1],
    ['foto', 'quadro', 'Quadro (km e ore)', 1], ['foto', 'danni', 'Danni (se ci sono)', 0],
    ['dotazione', 'estintore', 'Estintore', 0], ['dotazione', 'cassetta', 'Cassetta di pronto soccorso', 0], ['dotazione', 'triangolo', 'Triangolo', 0], ['dotazione', 'chiavi', 'Chiavi', 0]];
function off_357(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS off_controlli (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, tipo VARCHAR(10) NOT NULL, codice VARCHAR(20) NOT NULL, nome VARCHAR(120) NOT NULL,
        obbligatorio TINYINT(1) NOT NULL DEFAULT 0, ordine SMALLINT NOT NULL DEFAULT 0, attivo TINYINT(1) NOT NULL DEFAULT 1, creato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, creato_da VARCHAR(60) NOT NULL DEFAULT '',
        aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '', UNIQUE KEY uk_offct (azienda_id, tipo, codice), CONSTRAINT fk_offct_az FOREIGN KEY (azienda_id) REFERENCES aziende(id),
        CONSTRAINT ck_offct_tipo CHECK (tipo IN ('foto', 'dotazione')), CONSTRAINT ck_b_off_controlli_obbligatorio CHECK (obbligatorio IN (0, 1)), CONSTRAINT ck_b_off_controlli_attivo CHECK (attivo IN (0, 1))) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS off_passaggi (id INT AUTO_INCREMENT PRIMARY KEY, testa_id INT NOT NULL, odl_id INT NOT NULL, tipo VARCHAR(10) NOT NULL, ora TIME NULL,
        autista_id INT NULL, persona_officina VARCHAR(120) NOT NULL DEFAULT '', carburante TINYINT NULL, esito VARCHAR(6) NOT NULL DEFAULT '', fonte VARCHAR(10) NOT NULL DEFAULT 'gestionale',
        tel_lat DECIMAL(9,6) NULL, tel_lon DECIMAL(9,6) NULL, tel_precisione INT NULL, mz_lat DECIMAL(9,6) NULL, mz_lon DECIMAL(9,6) NULL, mz_fix DATETIME NULL, motivo_annullo VARCHAR(255) NOT NULL DEFAULT '',
        UNIQUE KEY uk_offp_testa (testa_id), KEY k_offp_odl (odl_id, tipo),
        CONSTRAINT fk_offp_testa FOREIGN KEY (testa_id) REFERENCES md_teste(id), CONSTRAINT fk_offp_odl FOREIGN KEY (odl_id) REFERENCES off_odl(id), CONSTRAINT fk_offp_aut FOREIGN KEY (autista_id) REFERENCES dipendenti(id),
        CONSTRAINT ck_offp_tipo CHECK (tipo IN ('consegna', 'ritiro', 'collaudo')), CONSTRAINT ck_offp_fonte CHECK (fonte IN ('gestionale', 'app')),
        CONSTRAINT ck_offp_esito CHECK ((tipo = 'collaudo' AND esito IN ('ok', 'non_ok')) OR (tipo <> 'collaudo' AND esito = '')),
        CONSTRAINT ck_offp_autista CHECK (tipo = 'collaudo' OR autista_id IS NOT NULL), CONSTRAINT ck_offp_carb CHECK (carburante IS NULL OR carburante BETWEEN 0 AND 100)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS off_pass_dotazioni (passaggio_id INT NOT NULL, controllo_id INT NOT NULL, presente TINYINT(1) NOT NULL, PRIMARY KEY (passaggio_id, controllo_id), KEY k_offpd_c (controllo_id),
        CONSTRAINT fk_offpd_p FOREIGN KEY (passaggio_id) REFERENCES off_passaggi(id), CONSTRAINT fk_offpd_c FOREIGN KEY (controllo_id) REFERENCES off_controlli(id), CONSTRAINT ck_b_off_pass_dotazioni_presente CHECK (presente IN (0, 1))) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS off_pass_foto (allegato_id INT NOT NULL PRIMARY KEY, controllo_id INT NOT NULL, KEY k_offpf_c (controllo_id),
        CONSTRAINT fk_offpf_a FOREIGN KEY (allegato_id) REFERENCES allegati(id) ON DELETE CASCADE, CONSTRAINT fk_offpf_c FOREIGN KEY (controllo_id) REFERENCES off_controlli(id)) $T");
    riorg_vista_genere($pdo, 'passaggio_off');
    // lettura del collaudo al rientro (la regola delle fonti si rifà con la fonte nuova)
    if (!str_contains((string)$pdo->query("SELECT CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'ck_offl_fonte'")->fetchColumn(), 'collaudo'))
        $pdo->exec("ALTER TABLE off_letture DROP CONSTRAINT ck_offl_fonte, ADD CONSTRAINT ck_offl_fonte CHECK (fonte IN ('manuale', 'accettazione', 'intervento', 'consegna', 'ritiro', 'collaudo'))");
    $e = (string)$pdo->query("SELECT column_type FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'allegati' AND column_name = 'tipo'")->fetchColumn();
    if ($e && str_starts_with($e, 'enum') && !str_contains($e, "'off_pass'")) $pdo->exec('ALTER TABLE allegati MODIFY tipo ' . substr($e, 0, -1) . ",'off_pass','off_firma') NOT NULL");   // foto e firma di consegna e ritiro
    $ins = $pdo->prepare("INSERT IGNORE INTO off_controlli (azienda_id, tipo, codice, nome, obbligatorio, ordine, aggiornato, aggiornato_da, creato_da) VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), 'sistema (v357)', 'sistema (v357)')");
    foreach ($pdo->query("SELECT DISTINCT azienda_id FROM divisioni WHERE codice = 'strade'")->fetchAll(PDO::FETCH_COLUMN) as $az) foreach (OFF_CONTROLLI_BASE as $i => [$t, $c, $n, $o]) $ins->execute([$az, $t, $c, $n, $o, ($i + 1) * 10]);
    $insP = $pdo->prepare('INSERT IGNORE INTO permessi_div (divisione_id, ruolo, funzione, livello) VALUES (?, ?, ?, ?)');
    foreach ($pdo->query("SELECT r.divisione_id, r.codice FROM ruoli_div r JOIN divisioni d ON d.id = r.divisione_id WHERE d.codice = 'strade'")->fetchAll() as $r)
        if (isset(PERMESSI_DEFAULT_STRADE[$r['codice']]['app_off_consegne'])) $insP->execute([$r['divisione_id'], $r['codice'], 'app_off_consegne', PERMESSI_DEFAULT_STRADE[$r['codice']]['app_off_consegne']]);
}
/** Foto e dotazioni richieste (attive) dell'azienda. */
function off_controlli(int $az): array
{
    return array_map(fn($c) => ['id' => (int)$c['id'], 'tipo' => $c['tipo'], 'codice' => $c['codice'], 'nome' => $c['nome'], 'obbligatorio' => (int)$c['obbligatorio']],
        db()->query("SELECT * FROM off_controlli WHERE azienda_id = $az AND attivo = 1 ORDER BY tipo = 'dotazione', ordine, nome")->fetchAll());
}
/** Documenti di consegna, ritiro e collaudo validi di un ordine: [tipo => riga] (l'ultimo non annullato). */
function off_passaggi_validi(int $odl): array
{
    if (!tabella_esiste('off_passaggi')) return [];
    $P = []; foreach (db()->query("SELECT p.*, h.data, h.anno, h.numero, h.stato, h.creato_da FROM off_passaggi p JOIN md_teste h ON h.id = p.testa_id WHERE p.odl_id = $odl AND h.stato <> 'annullato' ORDER BY p.id") as $r) $P[$r['tipo']] = $r;
    return $P;
}
/** Il mezzo è in garanzia presso l'officina (documento «garanzia» non scaduto e officina della garanzia): si consegna senza preventivo. */
function off_in_garanzia(int $mz, int $officina): bool
{
    if ((int)db()->query("SELECT garanzia_officina_id FROM off_mezzi WHERE mezzo_id = $mz")->fetchColumn() !== $officina) return false;
    $s = db()->query("SELECT MAX(d.scadenza) FROM documenti_mezzi x JOIN mezzi_doc_tipi t ON t.id = x.tipo_id JOIN documenti d ON d.id = x.documento_id WHERE x.mezzo_id = $mz AND t.codice = 'garanzia'")->fetchColumn();
    return $s && $s >= pr_oggi();
}
function off_pass_num(array $p): string { return sprintf('CRM %d/%04d', $p['anno'], $p['numero']); }
/** Registra consegna, ritiro o collaudo (gestionale o app). $F = $_FILES: foto[] con fotoVoci (id della voce per ogni foto), firma. */
function off_pass_scrivi(array $u, array $in, array $F, string $fonte, ?int $dipApp = null): array
{
    $az = AZ(); $pdo = db();
    $odl = (int)($in['odlId'] ?? 0); $o = off_odl_leggi($odl) ?? errore('Ordine di lavoro non trovato.', 404); off_area_ok($u, $o);
    $tipo = (string)($in['tipo'] ?? ''); if (!isset(OFF_PASS_TIPI[$tipo])) errore('Tipo di documento non valido.');
    if ($o['off_tipo'] !== 'esterna') errore('Consegna, ritiro e collaudo sono per l\'officina esterna: in officina interna vale l\'accettazione.');
    if (!in_array($o['stato'], ['aperto', 'pronto'], true)) errore('L\'ordine di lavoro è ' . (OFF_STATI_ODL[$o['stato']] ?? $o['stato']) . '.');
    $P = off_passaggi_validi($odl);
    if (isset($P[$tipo])) errore('C\'è già il documento di ' . mb_strtolower(OFF_PASS_TIPI[$tipo]) . ' (' . off_pass_num($P[$tipo]) . '): se è sbagliato, annullalo prima.');
    if ($tipo === 'consegna' && !(int)($o['n_of'] ?? 0) && !off_in_garanzia((int)$o['mezzo_id'], (int)$o['officina_id'])) errore('Prima l\'ordine all\'officina confermato (dopo il preventivo autorizzato), oppure il mezzo in garanzia presso questa officina.');
    if ($tipo === 'ritiro' && !isset($P['consegna'])) errore('Manca il documento di consegna all\'officina.');
    if ($tipo === 'collaudo' && !isset($P['ritiro'])) errore('Il collaudo si fa al rientro: manca il documento di ritiro.');
    $data = data_iso($in['data'] ?? '', 'Data') ?? errore('Indica la data.'); if ($data > pr_oggi()) errore('La data non può essere futura.');
    $ora = (string)($in['ora'] ?? ''); if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $ora)) errore('Indica l\'ora (hh:mm).');
    if ($data < $o['data']) errore('La data non può essere prima dell\'accettazione dell\'ordine.');
    foreach (['consegna' => [], 'ritiro' => ['consegna'], 'collaudo' => ['ritiro']][$tipo] as $prima) if (isset($P[$prima]) && $data . ' ' . $ora < $P[$prima]['data'] . ' ' . substr((string)$P[$prima]['ora'], 0, 5)) errore('La data e l\'ora vengono prima del documento di ' . $prima . '.');
    $aut = null; $firma = !empty($F['firma']['tmp_name']) && ($F['firma']['error'] ?? 1) === UPLOAD_ERR_OK;
    if ($tipo !== 'collaudo') {
        $aut = $dipApp ?: ((int)($in['autistaId'] ?? 0) ?: errore('Indica l\'autista.'));
        $q = $pdo->prepare("SELECT 1 FROM v_dipendenti_strade WHERE id = ? AND azienda_id = ?"); $q->execute([$aut, $az]); if (!$q->fetch()) errore('Autista non valido.');
        if (!$firma) errore('Manca la firma dell\'autista.');
    }
    $esito = $tipo === 'collaudo' ? (in_array($in['esito'] ?? '', ['ok', 'non_ok'], true) ? $in['esito'] : errore('Indica l\'esito del collaudo.')) : '';
    $note = testo($in['note'] ?? '', 2000, false, 'Note'); if ($esito === 'non_ok' && $note === '') errore('Collaudo non superato: scrivi cosa non va.');
    $carb = $tipo === 'collaudo' || ($in['carburante'] ?? '') === '' ? null : (int)$in['carburante']; if ($carb !== null && ($carb < 0 || $carb > 100)) errore('Carburante tra 0 e 100%.');
    $C = []; foreach (off_controlli($az) as $c) $C[$c['id']] = $c;
    // foto: ogni file con la sua voce (anche quelle senza voce, come «altre»)
    $foto = []; $fv = array_values((array)($in['fotoVoci'] ?? [])); $ff = $F['foto'] ?? null;
    if ($ff && is_array($ff['name'] ?? null)) foreach (array_keys($ff['name']) as $i) if ($ff['error'][$i] === UPLOAD_ERR_OK) $foto[] = [$ff['tmp_name'][$i], (int)$ff['size'][$i], isset($C[(int)($fv[$i] ?? 0)]) ? (int)$fv[$i] : null];
    if (count($foto) > 30) errore('Troppe foto (al massimo 30).');
    if ($tipo !== 'collaudo') { $manca = array_filter($C, fn($c) => $c['tipo'] === 'foto' && $c['obbligatorio'] && !in_array($c['id'], array_column($foto, 2), true));
        if ($manca) errore('Mancano le foto: ' . implode(', ', array_column($manca, 'nome')) . '.'); }
    $dot = []; if ($tipo !== 'collaudo') foreach ($C as $c) if ($c['tipo'] === 'dotazione') { $v = $in['dotazioni'][$c['id']] ?? $in['dotazioni'][(string)$c['id']] ?? null; if ($v === null || $v === '') errore("Indica se a bordo c'è: {$c['nome']}."); $dot[$c['id']] = empty($v) ? 0 : 1; }
    $tel = fn($k, $lim) => ($in[$k] ?? '') === '' || $in[$k] === null ? null : (is_numeric($in[$k]) && abs((float)$in[$k]) <= $lim ? round((float)$in[$k], 6) : null);
    $tlat = $tel('lat', 90); $tlon = $tel('lon', 180); if ($tlat === null || $tlon === null) $tlat = $tlon = null; $tpr = $tlat !== null && is_numeric($in['precisione'] ?? null) ? (int)$in['precisione'] : null;
    $rec = tabella_esiste('rec_mezzi') ? $pdo->query("SELECT lat, lon, fix_gps FROM rec_mezzi WHERE mezzo_id = {$o['mezzo_id']} AND lat IS NOT NULL ORDER BY fix_gps DESC LIMIT 1")->fetch() : null;   // ultima posizione nota (nessuna chiamata esterna qui)
    $tx = !db_in_transazione(); if ($tx) $pdo->beginTransaction();
    $id = gen_scrivi('passaggio_off', 0, ['azienda_id' => $az, 'data' => "$data $ora:00", 'area_id' => (int)$o['area_id'], 'note' => $note, 'stato' => 'registrato', 'odl_id' => $odl, 'tipo' => $tipo,
        'autista_id' => $aut, 'persona_officina' => testo($in['personaOfficina'] ?? '', 120, false, 'Persona dell\'officina'), 'carburante' => $carb, 'esito' => $esito, 'fonte' => $fonte,
        'tel_lat' => $tlat, 'tel_lon' => $tlon, 'tel_precisione' => $tpr, 'mz_lat' => $rec['lat'] ?? null, 'mz_lon' => $rec['lon'] ?? null, 'mz_fix' => $rec['fix_gps'] ?? null], $u['username']);
    $p = $pdo->query("SELECT p.*, h.anno, h.numero FROM off_passaggi p JOIN md_teste h ON h.id = p.testa_id WHERE p.id = $id")->fetch();
    $ins = $pdo->prepare('INSERT INTO off_pass_dotazioni (passaggio_id, controllo_id, presente) VALUES (?, ?, ?)'); foreach ($dot as $c => $v) $ins->execute([$id, $c, $v]);
    off_lettura_doc((int)$p['testa_id'], (int)$o['mezzo_id'], $data, $tipo, $in['km'] ?? '', $in['ore'] ?? '', off_utc($data, $ora));
    $div = divisione_di($az, 'strade'); $chi = mb_substr($u['username'], 0, 60); $n = 0;
    $salva = function (string $tmp, int $size, string $tp, string $nome, int $ord) use ($pdo, $chi, $az, $div, $id): int {
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp) ?: '';
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/heic', 'image/heif', 'image/webp'], true) || $size > 15 * 1024 * 1024) errore('Le foto e la firma devono essere immagini (al massimo 15 MB).');
        $file = gmdate('Y') . '/' . bin2hex(random_bytes(16)) . '.dat'; @mkdir(cartella_allegati() . '/' . gmdate('Y'), 0775, true);
        if (!(is_uploaded_file($tmp) ? move_uploaded_file($tmp, allegato_file($file)) : rename($tmp, allegato_file($file)))) errore('File non salvato.', 500);
        $pdo->prepare('INSERT INTO allegati (tipo, ref_id, nome, file, mime, dimensione, caricato_da, ordine, azienda_id, divisione_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute([$tp, $id, $nome, $file, $mime, $size, $chi, $ord, $az, $div]);
        return (int)$pdo->lastInsertId();
    };
    foreach ($foto as [$tmp, $size, $voce]) { $a = $salva($tmp, $size, 'off_pass', 'foto' . (++$n) . '.jpg', $n); if ($voce) $pdo->prepare('INSERT INTO off_pass_foto (allegato_id, controllo_id) VALUES (?, ?)')->execute([$a, $voce]); }
    if ($firma) $salva($F['firma']['tmp_name'], (int)$F['firma']['size'], 'off_firma', 'firma_autista.png', 1);
    $pdo->prepare('INSERT INTO off_odl_eventi (odl_id, stato, nota) VALUES (?, ?, ?)')->execute([$odl, $tipo, off_pass_num($p) . ($esito ? ' · esito ' . ($esito === 'ok' ? 'positivo' : 'negativo') : '')]);
    if ($tx) $pdo->commit();
    registra('off_pass', off_odl_num($o) . ' · ' . off_pass_num($p) . " $tipo ($fonte)");
    return ['id' => $id, 'numero' => off_pass_num($p)];
}
/** Annulla un documento di consegna, ritiro o collaudo con il motivo (non quelli seguiti da un altro valido). */
function off_pass_annulla(array $u, int $id, string $motivo): void
{
    $pdo = db(); $p = $pdo->query("SELECT p.*, h.stato, h.anno, h.numero, h.azienda_id FROM off_passaggi p JOIN md_teste h ON h.id = p.testa_id WHERE p.id = $id")->fetch();
    if (!$p || (int)$p['azienda_id'] !== AZ()) errore('Documento non trovato.', 404); $o = off_odl_leggi((int)$p['odl_id']); off_area_ok($u, $o);
    if ($p['stato'] === 'annullato') errore('Il documento è già annullato.'); if ($motivo === '') errore('Scrivi il motivo dell\'annullamento.');
    if (!in_array($o['stato'], ['aperto', 'pronto'], true)) errore('L\'ordine di lavoro è chiuso: riaprilo prima.');
    $V = off_passaggi_validi((int)$p['odl_id']); $dopo = ['consegna' => 'ritiro', 'ritiro' => 'collaudo', 'collaudo' => null][$p['tipo']];
    if ($dopo && isset($V[$dopo])) errore('Prima annulla il documento di ' . $dopo . '.');
    $pdo->beginTransaction();
    $pdo->prepare("UPDATE md_teste SET stato = 'annullato', aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?")->execute([$u['username'], $p['testa_id']]);
    $pdo->prepare('UPDATE off_passaggi SET motivo_annullo = ? WHERE id = ?')->execute([$motivo, $id]);
    $pdo->prepare('UPDATE off_letture SET annullata_il = UTC_TIMESTAMP(), annullata_da = ?, motivo_annullo = ? WHERE testa_id = ? AND annullata_il IS NULL')->execute([$u['username'], 'Documento annullato: ' . $motivo, $p['testa_id']]);
    $pdo->prepare('INSERT INTO off_odl_eventi (odl_id, stato, nota) VALUES (?, ?, ?)')->execute([$p['odl_id'], 'annullato', off_pass_num($p) . ' annullato: ' . $motivo]);
    $pdo->commit(); registra('off_pass_annulla', off_pass_num($p));
}
/** Documenti dell'ordine per la scheda (anche gli annullati), con dotazioni e allegati. */
function off_pass_elenco(int $odl): array
{
    if (!tabella_esiste('off_passaggi')) return [];
    $R = db()->query("SELECT p.*, h.data, h.anno, h.numero, h.stato, h.note, h.creato_da, CONCAT(d.cognome, ' ', d.nome) autista, l.km, l.ore lore FROM off_passaggi p JOIN md_teste h ON h.id = p.testa_id
        LEFT JOIN dipendenti d ON d.id = p.autista_id LEFT JOIN off_letture l ON l.testa_id = p.testa_id WHERE p.odl_id = $odl ORDER BY p.id")->fetchAll();
    return array_map(function ($p) {
        $id = (int)$p['id'];
        $dot = array_map(fn($x) => ['nome' => $x['nome'], 'presente' => (int)$x['presente']], db()->query("SELECT c.nome, x.presente FROM off_pass_dotazioni x JOIN off_controlli c ON c.id = x.controllo_id WHERE x.passaggio_id = $id ORDER BY c.ordine")->fetchAll());
        $all = array_map(fn($a) => ['id' => (int)$a['id'], 'tipo' => $a['tipo'], 'voce' => (string)$a['voce']], db()->query("SELECT a.id, a.tipo, c.nome voce FROM allegati a LEFT JOIN off_pass_foto f ON f.allegato_id = a.id LEFT JOIN off_controlli c ON c.id = f.controllo_id WHERE a.tipo IN ('off_pass', 'off_firma') AND a.ref_id = $id ORDER BY a.tipo, a.ordine")->fetchAll());
        return ['id' => $id, 'numero' => off_pass_num($p), 'tipo' => $p['tipo'], 'data' => $p['data'], 'ora' => substr((string)$p['ora'], 0, 5), 'stato' => $p['stato'], 'autista' => (string)$p['autista'], 'personaOfficina' => $p['persona_officina'],
            'km' => $p['km'] !== null ? (float)$p['km'] : null, 'ore' => $p['lore'] !== null ? (float)$p['lore'] : null, 'carburante' => $p['carburante'] !== null ? (int)$p['carburante'] : null, 'esito' => $p['esito'], 'note' => (string)$p['note'],
            'fonte' => $p['fonte'], 'telefono' => $p['tel_lat'] !== null ? ['lat' => (float)$p['tel_lat'], 'lon' => (float)$p['tel_lon'], 'precisione' => $p['tel_precisione'] !== null ? (int)$p['tel_precisione'] : null] : null,
            'mezzo' => $p['mz_lat'] !== null ? ['lat' => (float)$p['mz_lat'], 'lon' => (float)$p['mz_lon'], 'fix' => $p['mz_fix']] : null, 'motivoAnnullo' => $p['motivo_annullo'], 'da' => $p['creato_da'], 'dotazioni' => $dot, 'allegati' => $all];
    }, $R);
}
/** Ricambi del nostro magazzino per l'officina esterna: righe della RdA disponibili in magazzino e non ancora consegnate. */
function off_ricambi_esterna(int $odl): array
{
    if (!colonna_esiste('rda', 'odl_id')) return [];
    return array_map(fn($x) => ['rigaId' => (int)$x['id'], 'articoloId' => (int)$x['articolo_id'], 'descrizione' => $x['descrizione'], 'um' => $x['um'], 'disponibile' => (float)$x['qta_disp'], 'consegnata' => (float)$x['cons'], 'rdaId' => (int)$x['rda_id']],
        db()->query("SELECT x.id, x.articolo_id, x.descrizione, x.um, x.qta_disp, r.id rda_id, (SELECT COALESCE(SUM(y.quantita), 0) FROM md_righe y JOIN md_teste hy ON hy.id = y.testa_id JOIN md_tipi ty ON ty.id = hy.tipo_id WHERE y.origine_riga_id = x.id AND ty.codice = 'RO' AND hy.stato <> 'annullato') cons
            FROM rda r JOIN md_teste h ON h.id = r.testa_id JOIN md_righe x ON x.testa_id = r.testa_id LEFT JOIN off_rda_righe l ON l.riga_id = x.id
            WHERE r.odl_id = $odl AND h.stato NOT IN ('annullata', 'rifiutata', 'bozza') AND l.riga_id IS NULL AND x.articolo_id IS NOT NULL AND x.qta_disp > 0 ORDER BY x.ordine, x.id")->fetchAll());
}
/** Consegna all'officina esterna dei ricambi del nostro magazzino: documento RO dal magazzino della sede al mezzo (evade le righe della RdA). */
function off_ricambi_esterna_consegna(array $u, int $odl, string $data): int
{
    $az = AZ(); $o = off_odl_leggi($odl) ?? errore('Ordine di lavoro non trovato.', 404); off_area_ok($u, $o);
    if ($o['off_tipo'] !== 'esterna' || !in_array($o['stato'], ['aperto', 'pronto'], true)) errore('Solo per un ordine di lavoro esterno aperto.');
    $mag = (int)db()->query("SELECT o.magazzino_id FROM off_officine o JOIN str_magazzini g ON g.id = o.magazzino_id WHERE o.azienda_id = $az AND o.tipo = 'interna' AND g.area_id = " . (int)$o['area_id'] . ' ORDER BY o.id LIMIT 1')->fetchColumn() ?: errore('La sede dell\'ordine non ha il magazzino dell\'officina.');
    $cant = (int)db()->query("SELECT o.cantiere_id FROM off_officine o WHERE o.magazzino_id = $mag")->fetchColumn() ?: null;
    $cdc = db()->query("SELECT centro_costo_id FROM mezzi_amm WHERE mezzo_id = {$o['mezzo_id']}")->fetchColumn() ?: null;
    $L = array_filter(off_ricambi_esterna($odl), fn($x) => $x['disponibile'] - $x['consegnata'] > 0.0005); if (!$L) errore('Non ci sono ricambi del nostro magazzino da consegnare.');
    $R = array_map(fn($x) => ['articolo_id' => $x['articoloId'], 'descrizione' => $x['descrizione'], 'um' => $x['um'], 'quantita' => round($x['disponibile'] - $x['consegnata'], 3), 'origine_riga_id' => $x['rigaId'], 'cantiere_id' => $cant, 'centro_costo_id' => $cdc ? (int)$cdc : null, 'note' => 'Officina esterna'], $L);
    md_inizializza($az, $u['username']);
    $pdo = db(); $tx = !db_in_transazione(); if ($tx) $pdo->beginTransaction();
    $id = md_crea($az, 'RO', ['data' => $data, 'orig_tipo' => 'magazzino', 'orig_id' => $mag, 'dest_tipo' => 'mezzo', 'dest_id' => (int)$o['mezzo_id'], 'cantiere_id' => $cant, 'area_id' => (int)$o['area_id'], 'rda_id' => $L[array_key_first($L)]['rdaId'],
        'stato' => 'evaso', 'note' => off_odl_num($o) . " · ricambi del nostro magazzino consegnati all'officina esterna {$o['off_nome']}"], array_values($R), $u['username']);
    $pdo->prepare('INSERT INTO off_odl_eventi (odl_id, stato, nota) VALUES (?, ?, ?)')->execute([$odl, 'ricambi', 'Ricambi del magazzino consegnati all\'officina (RO)']);
    if ($tx) $pdo->commit();
    registra('off_ricambi_esterna', off_odl_num($o) . " → RO $id");
    return $id;
}
/** v357: consegna o ritiro dall'app: autista = chi è collegato; una volta sola per uuid. */
function off_app_pass(array $d, array $F): array
{
    $uuid = strtolower((string)($_POST['uuid'] ?? '')); if (!preg_match('/^[0-9a-f-]{36}$/', $uuid)) errore('Documento non valido.');
    $st = db()->prepare("SELECT ref_id FROM app_invii WHERE uuid = ? AND tipo = 'off_pass'"); $st->execute([$uuid]); if ($x = $st->fetchColumn()) return ['id' => (int)$x, 'doppio' => true];
    $in = json_decode((string)($_POST['dati'] ?? ''), true); if (!is_array($in)) errore('Documento non valido.');
    if (!in_array($in['tipo'] ?? '', ['consegna', 'ritiro'], true)) errore('Dall\'app si registrano consegna e ritiro.');
    $u = off_app_utente($d); $u['username'] = mb_substr('app:' . trim($d['cognome'] . ' ' . $d['nome']), 0, 60);
    $pdo = db(); $pdo->beginTransaction();
    $r = off_pass_scrivi($u, $in, $F, 'app', (int)$d['id']);
    $pdo->prepare("INSERT INTO app_invii (uuid, tipo, ref_id, dipendente_id, ricevuto) VALUES (?, 'off_pass', ?, ?, UTC_TIMESTAMP())")->execute([$uuid, $r['id'], (int)$d['id']]);
    $pdo->commit();
    return $r;
}

/* ===== v358 (schema 218): mezzi in manutenzione (posizione e ritiro) e solleciti a livelli =====
 * Posizione: ultima posizione nota del localizzatore (rec_mezzi, aggiornata dal giro di Record già attivo; qui nessuna chiamata esterna) confrontata con il luogo
 * dove il mezzo dovrebbe essere: officina interna (posizione del suo magazzino) o esterna dopo la consegna e prima del ritiro. Esiti calcolati, non salvati.
 * Solleciti: per ogni passo un livello con i giorni, i ruoli destinatari (off_sollecito_ruoli) e il canale; gli invii fatti in off_solleciti_invii
 * (un invio per ordine, passo, livello e riferimento: se la data prevista cambia o la RdA ricomincia, si riparte). Giro giornaliero dal cron. */
const OFF_SOLL_PASSI = [
    'ritiro_preavviso' => ['Ritiro previsto a breve', 'giorni prima della data prevista di ritiro'],
    'ritiro_preavviso_est' => ['Ritiro previsto a breve (officina esterna: chi organizza il ritiro)', 'giorni prima della data prevista di ritiro'],
    'ritiro_ritardo' => ['Data prevista di ritiro superata', 'giorni dopo la data prevista di ritiro'],
    'prev_mancante' => ['Preventivi chiesti, nessuno arrivato', 'giorni da quando la richiesta è arrivata agli acquisti'],
    'prev_confronto' => ['Preventivi arrivati, autorizzazione non chiesta', 'giorni da quando la richiesta è arrivata agli acquisti'],
    'autorizzazione' => ['In autorizzazione, nessuna decisione', 'giorni dalla richiesta di autorizzazione'],
    'ordine' => ['Autorizzato, ordine all\'officina non confermato', 'giorni dall\'autorizzazione'],
];
// tabella dei solleciti approvata il 12/12 (livelli e ruoli); i giorni sono la proposta di partenza, da confermare nella pagina Officina
const OFF_SOLL_BASE = [
    ['ritiro_preavviso', 1, 7, ['capo_officina']], ['ritiro_preavviso_est', 1, 7, ['acquisti']],
    ['ritiro_ritardo', 1, 1, ['capo_officina']], ['ritiro_ritardo', 2, 8, ['direzione']],
    ['prev_mancante', 1, 3, ['acquisti']], ['prev_mancante', 2, 5, ['capo_officina']], ['prev_mancante', 3, 7, ['direzione']],
    ['prev_confronto', 1, 3, ['capo_officina']], ['prev_confronto', 2, 5, ['acquisti']], ['prev_confronto', 3, 7, ['direzione']],
    ['autorizzazione', 1, 2, ['titolare']], ['autorizzazione', 2, 4, ['direzione']],
    ['ordine', 1, 2, ['acquisti']], ['ordine', 2, 4, ['capo_officina']], ['ordine', 3, 6, ['direzione']],
];
function off_358(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS off_solleciti (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, passo VARCHAR(24) NOT NULL, livello TINYINT NOT NULL, giorni SMALLINT NOT NULL,
        canale VARCHAR(10) NOT NULL DEFAULT 'gestionale', attivo TINYINT(1) NOT NULL DEFAULT 1, creato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, creato_da VARCHAR(60) NOT NULL DEFAULT '',
        aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '', UNIQUE KEY uk_offs_pl (azienda_id, passo, livello), CONSTRAINT fk_offsl_az FOREIGN KEY (azienda_id) REFERENCES aziende(id),
        CONSTRAINT ck_offsl_passo CHECK (passo IN ('" . implode("', '", array_keys(OFF_SOLL_PASSI)) . "')), CONSTRAINT ck_offsl_liv CHECK (livello BETWEEN 1 AND 3), CONSTRAINT ck_offsl_gg CHECK (giorni BETWEEN 0 AND 365),
        CONSTRAINT ck_offsl_canale CHECK (canale IN ('gestionale', 'email')), CONSTRAINT ck_b_off_solleciti_attivo CHECK (attivo IN (0, 1))) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS off_sollecito_ruoli (sollecito_id INT NOT NULL, ruolo VARCHAR(30) NOT NULL, PRIMARY KEY (sollecito_id, ruolo),
        CONSTRAINT fk_offsr_s FOREIGN KEY (sollecito_id) REFERENCES off_solleciti(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS off_solleciti_invii (id INT AUTO_INCREMENT PRIMARY KEY, odl_id INT NOT NULL, passo VARCHAR(24) NOT NULL, livello TINYINT NOT NULL, riferimento VARCHAR(40) NOT NULL,
        inviato DATETIME NOT NULL, destinatari SMALLINT NOT NULL DEFAULT 0, UNIQUE KEY uk_offsi (odl_id, passo, livello, riferimento), CONSTRAINT fk_offsi_odl FOREIGN KEY (odl_id) REFERENCES off_odl(id)) $T");
    $ins = $pdo->prepare("INSERT IGNORE INTO off_solleciti (azienda_id, passo, livello, giorni, aggiornato, aggiornato_da, creato_da) VALUES (?, ?, ?, ?, UTC_TIMESTAMP(), 'sistema (v358)', 'sistema (v358)')");
    $insR = $pdo->prepare('INSERT IGNORE INTO off_sollecito_ruoli (sollecito_id, ruolo) VALUES (?, ?)');
    foreach ($pdo->query("SELECT DISTINCT azienda_id FROM divisioni WHERE codice = 'strade'")->fetchAll(PDO::FETCH_COLUMN) as $az) foreach (OFF_SOLL_BASE as [$p, $l, $g, $R]) {
        $ins->execute([$az, $p, $l, $g]); if (!$ins->rowCount()) continue; $id = (int)$pdo->lastInsertId(); foreach ($R as $r) $insR->execute([$id, $r]); }
    if (tabella_esiste('menu_cfg')) $pdo->exec("INSERT IGNORE INTO menu_cfg (azienda_id, divisione_id, chiave, etichetta, padre, ordine, nascosta, aggiornato, aggiornato_da)
        SELECT azienda_id, divisione_id, 'strmanut', '', padre, COALESCE(ordine, 0) + 1, 0, UTC_TIMESTAMP(), 'aggiornamento' FROM menu_cfg m WHERE chiave = 'strodl'
        AND NOT EXISTS (SELECT 1 FROM (SELECT azienda_id, divisione_id FROM menu_cfg WHERE chiave = 'strmanut') x WHERE x.azienda_id = m.azienda_id AND x.divisione_id = m.divisione_id)");
}
/** Configurazione dei solleciti: [passo => [livello => [id, giorni, canale, attivo, ruoli[]]]]. */
function off_soll_cfg(int $az): array
{
    $C = []; $R = [];
    foreach (db()->query("SELECT r.sollecito_id, r.ruolo FROM off_sollecito_ruoli r JOIN off_solleciti s ON s.id = r.sollecito_id WHERE s.azienda_id = $az") as $x) $R[(int)$x['sollecito_id']][] = $x['ruolo'];
    foreach (db()->query("SELECT * FROM off_solleciti WHERE azienda_id = $az ORDER BY passo, livello") as $s)
        $C[$s['passo']][(int)$s['livello']] = ['id' => (int)$s['id'], 'giorni' => (int)$s['giorni'], 'canale' => $s['canale'], 'attivo' => (int)$s['attivo'], 'ruoli' => $R[(int)$s['id']] ?? []];
    return $C;
}
function off_distanza(float $a1, float $o1, float $a2, float $o2): float
{
    $r = M_PI / 180; $x = sin(($a2 - $a1) * $r / 2) ** 2 + cos($a1 * $r) * cos($a2 * $r) * sin(($o2 - $o1) * $r / 2) ** 2;
    return 6371000 * 2 * atan2(sqrt($x), sqrt(1 - $x));
}
/** Giorni interi tra due date (Y-m-d). */
function off_gg(string $da, string $a): int { return (int)round((strtotime($a . ' 12:00') - strtotime($da . ' 12:00')) / 86400); }
/** Situazione degli ordini aperti: posizione, ritiro e passi in attesa con il livello di sollecito dovuto. $solo = id dell'ordine. */
function off_manutenzione(int $az, ?int $solo = null, ?int $area = null): array
{
    $pdo = db(); $oggi = pr_oggi(); $raggioProva = (int)param_strade($az, 'off_prova_km') * 1000; $vecchia = (int)param_strade($az, 'off_gps_ore');
    $C = tabella_esiste('off_solleciti') ? off_soll_cfg($az) : [];
    $W = "h.azienda_id = $az AND h.stato IN ('aperto', 'pronto')" . ($solo ? " AND o.id = $solo" : '') . ($area ? " AND h.area_id = $area" : '');
    $out = [];
    foreach ($pdo->query("SELECT o.id FROM off_odl o JOIN md_teste h ON h.id = o.testa_id WHERE $W ORDER BY h.data, o.id")->fetchAll(PDO::FETCH_COLUMN) as $id) {
        $o = off_odl_leggi((int)$id); $est = $o['off_tipo'] === 'esterna'; $P = $est ? off_passaggi_validi((int)$id) : [];
        $f = $pdo->query("SELECT o.nome, o.raggio_m, COALESCE(g.latitudine, o.latitudine) lat, COALESCE(g.longitudine, o.longitudine) lon FROM off_officine o LEFT JOIN str_magazzini g ON g.id = o.magazzino_id WHERE o.id = {$o['officina_id']}")->fetch();
        $rec = tabella_esiste('rec_mezzi') ? $pdo->query("SELECT lat, lon, fix_gps, velocita, indirizzo FROM rec_mezzi WHERE mezzo_id = {$o['mezzo_id']} AND lat IS NOT NULL ORDER BY fix_gps DESC LIMIT 1")->fetch() : null;
        $fase = off_odl_fase($o); $da = (string)$pdo->query("SELECT creato FROM off_odl_eventi WHERE odl_id = $id ORDER BY id DESC LIMIT 1")->fetchColumn();
        // dove dovrebbe essere il mezzo
        $atteso = !$est ? 'officina' : (isset($P['ritiro']) ? 'rientrato' : (isset($P['consegna']) ? 'officina' : 'da_consegnare'));
        $pos = ['esito' => 'non_verificabile', 'nota' => '', 'distanza' => null, 'lat' => null, 'lon' => null, 'fix' => null, 'eta' => null, 'indirizzo' => ''];
        if (!$rec) $pos['nota'] = 'mezzo senza localizzatore';
        else {
            $eta = (int)round((time() - strtotime($rec['fix_gps'] . ' UTC')) / 3600); $pos = ['lat' => (float)$rec['lat'], 'lon' => (float)$rec['lon'], 'fix' => $rec['fix_gps'], 'eta' => $eta, 'indirizzo' => (string)$rec['indirizzo']] + $pos;
            $d = $f['lat'] !== null && $f['lon'] !== null ? (int)round(off_distanza((float)$rec['lat'], (float)$rec['lon'], (float)$f['lat'], (float)$f['lon'])) : null; $pos['distanza'] = $d;
            $muove = (int)$rec['velocita'] > 3;
            if ($eta > $vecchia) $pos['nota'] = "posizione vecchia di $eta ore";
            elseif ($atteso === 'rientrato') { $pos['esito'] = 'rientrato'; $pos['nota'] = 'ritirato dall\'officina'; }
            elseif ($d === null) $pos['nota'] = 'officina senza posizione (coordinate da inserire)';
            elseif ($atteso === 'da_consegnare') { $pos['esito'] = $muove ? 'in_trasferimento' : 'da_consegnare'; $pos['nota'] = 'a ' . number_format($d / 1000, 1, ',', '.') . ' km dall\'officina'; }
            elseif ($d <= (int)$f['raggio_m']) { $pos['esito'] = 'coerente'; $pos['nota'] = 'in officina'; }
            elseif ($d <= $raggioProva) { $pos['esito'] = 'coerente'; $pos['nota'] = 'a ' . number_format($d / 1000, 1, ',', '.') . ' km: prova su strada ammessa'; }
            else { $pos['esito'] = $muove && $est ? 'in_trasferimento' : 'lontano'; $pos['nota'] = 'a ' . number_format($d / 1000, 1, ',', '.') . ' km dall\'officina'; }
        }
        // passi in attesa: [passo, giorni passati, riferimento]
        $A = [];
        $rit = $o['ritiro']; $tornato = $est ? isset($P['ritiro']) : false;
        if ($rit && !$tornato) { $g = off_gg($oggi, $rit);
            if ($g >= 0) { $A[] = ['ritiro_preavviso', -$g, $rit, true]; if ($est) $A[] = ['ritiro_preavviso_est', -$g, $rit, true]; }
            else $A[] = ['ritiro_ritardo', -$g, $rit, false]; }
        if ($est && colonna_esiste('rda', 'odl_id') && ($r = $pdo->query("SELECT r.id, h.stato FROM rda r JOIN md_teste h ON h.id = r.testa_id WHERE r.odl_id = $id AND h.stato NOT IN ('annullata', 'rifiutata', 'bozza', 'chiusa') ORDER BY r.id DESC LIMIT 1")->fetch())) {
            $ts = fn(string $w) => (string)$pdo->query("SELECT MAX(ts) FROM rda_eventi WHERE rda_id = {$r['id']} AND $w")->fetchColumn();
            if (in_array($r['stato'], ['inserita', 'da_acquistare', 'presa_in_carico'], true) && ($t = $ts("a_stato IN ('da_acquistare', 'inserita')"))) {
                $off = (int)$pdo->query("SELECT COUNT(*) FROM rda_offerte o JOIN md_righe x ON x.id = o.riga_id WHERE x.testa_id = (SELECT testa_id FROM rda WHERE id = {$r['id']})")->fetchColumn();
                $A[] = [$off ? 'prev_confronto' : 'prev_mancante', off_gg(substr(rec_locale($t)->format('Y-m-d'), 0, 10), $oggi), "rda{$r['id']}:$t", false]; }
            if ($r['stato'] === 'in_autorizzazione' && ($t = $ts("azione = 'invia_autorizzazione'"))) $A[] = ['autorizzazione', off_gg(rec_locale($t)->format('Y-m-d'), $oggi), "rda{$r['id']}:$t", false];
            if ($r['stato'] === 'autorizzata' && !(int)($o['n_of'] ?? 0) && ($t = $ts("a_stato = 'autorizzata'"))) $A[] = ['ordine', off_gg(rec_locale($t)->format('Y-m-d'), $oggi), "rda{$r['id']}:$t", false];
        }
        $S = [];
        foreach ($A as [$passo, $gg, $rif, $prima]) {
            $liv = 0; foreach ($C[$passo] ?? [] as $l => $c) if ($c['attivo'] && ($prima ? $gg >= -$c['giorni'] : $gg >= $c['giorni'])) $liv = max($liv, $l);
            if ($prima && !$liv) continue;   // preavviso del ritiro: solo quando è nel periodo di preavviso
            $S[] = ['passo' => $passo, 'nome' => OFF_SOLL_PASSI[$passo][0], 'giorni' => $gg, 'riferimento' => $rif, 'livello' => $liv];
        }
        $out[] = ['odl' => $o, 'json' => off_odl_json($o) + ['fase' => $fase, 'faseDa' => $da, 'officinaLat' => $f['lat'] !== null ? (float)$f['lat'] : null, 'officinaLon' => $f['lon'] !== null ? (float)$f['lon'] : null,
            'raggio' => (int)$f['raggio_m'], 'posizione' => $pos, 'attese' => $S, 'spostamenti' => max(0, (int)$pdo->query("SELECT COUNT(*) FROM off_odl_ritiro WHERE odl_id = $id")->fetchColumn() - 1)]];
    }
    return $out;
}
/** Giro dei solleciti (una volta al giorno dal cron, o forzato): avvisa i ruoli del livello dovuto non ancora avvisati. */
function off_solleciti(bool $forza = false): array
{
    if (!tabella_esiste('off_solleciti')) return []; $oggi = gmdate('Y-m-d');
    if (!$forza && impostazione('off_solleciti_giorno', '') === $oggi) return ['saltato' => 1];
    db()->prepare("INSERT INTO impostazioni (chiave, valore) VALUES ('off_solleciti_giorno', ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)")->execute([$oggi]);
    $n = 0; $pdo = db();
    $ins = $pdo->prepare('INSERT IGNORE INTO off_solleciti_invii (odl_id, passo, livello, riferimento, inviato) VALUES (?, ?, ?, ?, UTC_TIMESTAMP())');
    foreach ($pdo->query("SELECT DISTINCT azienda_id FROM divisioni WHERE codice = 'strade'")->fetchAll(PDO::FETCH_COLUMN) as $az) {
        $az = (int)$az; $drow = $pdo->query("SELECT * FROM divisioni WHERE azienda_id = $az AND codice = 'strade' ORDER BY id LIMIT 1")->fetch(); $div = (int)$drow['id']; $C = off_soll_cfg($az);
        $prima = $GLOBALS['APP_CTX'] ?? null; $GLOBALS['APP_CTX'] = ['az' => $az, 'u' => null, 'div' => $drow];   // dal cron non c'è la sessione: azienda e divisione del giro
        foreach (off_manutenzione($az) as $x) foreach ($x['json']['attese'] as $s) for ($l = 1; $l <= $s['livello']; $l++) {
            $c = $C[$s['passo']][$l] ?? null; if (!$c || !$c['attivo']) continue;
            $ins->execute([$x['json']['id'], $s['passo'], $l, $s['riferimento']]); if (!$ins->rowCount()) continue;
            $sid = (int)$pdo->lastInsertId(); $o = $x['odl'];
            $U = []; if ($c['ruoli']) { $q = $pdo->prepare('SELECT u.id, u.email FROM utenti_accessi a JOIN utenti u ON u.id = a.utente_id WHERE a.divisione_id = ? AND a.ruolo IN (' . implode(',', array_fill(0, count($c['ruoli']), '?')) . ')
                AND a.sola_lettura = 0 AND u.attivo = 1 AND (a.area_id IS NULL OR ? IS NULL OR a.area_id = ?)'); $q->execute(array_merge([$div], $c['ruoli'], [$o['area_id'], $o['area_id']])); $U = $q->fetchAll(); }
            $gg = $s['giorni'];
            $testo = '⏰ ' . off_odl_num($o) . ' · ' . trim($o['mcod'] . ' ' . $o['targa']) . ': ' . $s['nome'] . ($s['passo'] === 'ritiro_preavviso' || $s['passo'] === 'ritiro_preavviso_est' ? ($gg === 0 ? ' (oggi)' : ' (tra ' . (-$gg) . ' giorni, il ' . date('d/m/Y', strtotime($o['ritiro'])) . ')') : ' da ' . $gg . ' giorni') . ($l > 1 ? " · sollecito di livello $l" : '');
            $nt = $pdo->prepare("INSERT INTO notifiche (utente_id, ts, azienda_id, divisione_id, link, testo) VALUES (?, UTC_TIMESTAMP(), ?, ?, '#strmanut', ?)");
            foreach ($U as $u) $nt->execute([(int)$u['id'], $az, $div, mb_substr($testo, 0, 500)]);
            if ($c['canale'] === 'email' && ($em = array_filter(array_column($U, 'email'), fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL))))
                try { invia_email(implode(',', $em), $testo, $testo . "\n\nNel gestionale: Mezzi e logistica › Officina: mezzi in manutenzione.\n\n— " . nome_app() . ' (messaggio automatico)'); } catch (Throwable $e) { registra('email_errore', 'sollecito officina: ' . mb_substr($e->getMessage(), 0, 200)); }
            $pdo->prepare('UPDATE off_solleciti_invii SET destinatari = ? WHERE id = ?')->execute([count($U), $sid]); $n++;
        }
        $GLOBALS['APP_CTX'] = $prima;
    }
    return ['solleciti' => $n];
}
