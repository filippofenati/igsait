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

const OFF_FONTI_LETTURA = ['manuale' => 'Inserita a mano', 'accettazione' => 'Accettazione', 'intervento' => 'Intervento', 'consegna' => 'Consegna a officina esterna', 'ritiro' => 'Ritiro da officina esterna'];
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
        if ($prec !== null && $prec === $r['letto_il']) return 'C\'è già una lettura alla stessa data e ora (' . off_quando($r['letto_il']) . ').';
        $prec = $r['letto_il'];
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
            (SELECT COUNT(*) FROM off_mezzi x WHERE x.garanzia_officina_id = o.id) n_gar
        FROM off_officine o LEFT JOIN str_magazzini m ON m.id = o.magazzino_id LEFT JOIN aree a ON a.id = m.area_id LEFT JOIN fornitori f ON f.id = o.fornitore_id
        WHERE o.azienda_id = $az ORDER BY o.tipo DESC, o.attivo DESC, o.nome") as $r) {
        $int = $r['tipo'] === 'interna';
        $o[] = ['id' => (int)$r['id'], 'tipo' => $r['tipo'], 'nome' => $r['nome'], 'magazzinoId' => $r['magazzino_id'] ? (int)$r['magazzino_id'] : null, 'magazzino' => $r['mag'] ?? '',
            'area' => $r['area'] ?? '', 'fornitoreId' => $r['fornitore_id'] ? (int)$r['fornitore_id'] : null, 'fornitore' => $r['forn'] ?? '',
            'indirizzo' => $int ? (string)$r['mind'] : $r['indirizzo'], 'lat' => ($int ? $r['mlat'] : $r['latitudine']) !== null ? (float)($int ? $r['mlat'] : $r['latitudine']) : null,
            'lon' => ($int ? $r['mlon'] : $r['longitudine']) !== null ? (float)($int ? $r['mlon'] : $r['longitudine']) : null, 'raggio' => (int)$r['raggio_m'],
            'note' => $r['note'], 'attivo' => (int)$r['attivo'], 'usi' => (int)$r['n_gar'], 'aggiornato' => $r['aggiornato'], 'aggiornatoDa' => $r['aggiornato_da']];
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
        } else {
            $f = (int)($in['fornitoreId'] ?? 0); della_azienda('fornitori', $f, 'Fornitore');
            $v = ['tipo' => 'esterna', 'nome' => $nome, 'magazzino_id' => null, 'fornitore_id' => $f, 'indirizzo' => $ind, 'latitudine' => $lat, 'longitudine' => $lon];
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
