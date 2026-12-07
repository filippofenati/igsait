<?php
/**
 * v231 — Accessori di sollevamento (P15.000 e istruzione P15.I01): brache in tessuto, brache di catena e di fune, ganci, grilli, maglie.
 * - Ogni accessorio è un'attrezzatura (codice «AS-0001», matricola, data d'acquisto, marcatura CE, area) con i dati propri in sol_accessori (1:1):
 *   tipo, portata (WLL), lunghezza, colore, grado, bracci, fabbricante, norma, valori nominali per le misure, sede (magazzino o mezzo), stato.
 *   Gli accessori non sono abbinati alle divisioni: non entrano in programmazione, prestazioni e costi orari.
 * - Tipi con la checklist del controllo (domande sì/no e misure con i limiti in % del valore nominale) e la periodicità, modificabili nelle impostazioni.
 * - Controlli (periodico, straordinario, messa in servizio) dal gestionale o dall'app (QR o codice), con foto (allegati «sol_controllo»):
 *   esito idoneo / idoneo da tenere sotto controllo / non idoneo (fuori servizio); l'esito minimo lo calcola il programma dalle risposte e dalle misure.
 * - Azioni correttive nella tabella unica azioni_correttive (prima fi_azioni della formazione interna), origine «sollevamento».
 * - Avvisi giornalieri dei controlli in scadenza e scaduti al ruolo «sicurezza»; persona competente designata con le nomine (tipo PCS).
 */
if (!defined('PREVISTO')) exit;

const SOL_ESITI = ['idoneo' => 'Idoneo', 'sotto_controllo' => 'Idoneo da tenere sotto controllo', 'non_idoneo' => 'Non idoneo (fuori servizio)'];
const SOL_TIPI_CONTROLLO = ['periodico' => 'Periodico', 'straordinario' => 'Straordinario (dopo un evento)', 'messa_servizio' => 'Messa in servizio'];
const SOL_FAMIGLIE = ['tessuto' => 'Brache in tessuto (piatte e tonde)', 'catena' => 'Brache di catena', 'fune' => 'Brache di fune', 'gancio' => 'Ganci', 'grillo' => 'Grilli, maglie e campanelle', 'altro' => 'Altro'];
const SOL_NOMINALI = ['dn_mm' => 'Diametro nominale d (mm)', 'passo_mm' => 'Lunghezza di riferimento su 11 maglie (mm)', 'apertura_mm' => 'Apertura nominale della bocca (mm)',
    'sezione_mm' => 'Sezione / spessore nominale (mm)', 'perno_mm' => 'Diametro nominale del perno (mm)'];
const SOL_AZIONI = ['ricontrollo' => 'Ricontrollo ravvicinato', 'riparazione' => 'Riparazione dal fabbricante', 'sostituzione' => 'Sostituzione', 'dismissione' => 'Dismissione e distruzione', 'altro' => 'Altro'];
const SOL_COLORI_TRIMESTRE = [1 => 'blu', 2 => 'giallo', 3 => 'verde', 4 => 'rosso'];
const SOL_CFG_BASE = ['preavviso' => 15, 'colori' => SOL_COLORI_TRIMESTRE];
/** Checklist di base per famiglia (criteri della P15.I01 rev. 01). Domanda sì/no: «Sì» = difetto; e = esito se c'è il difetto (ni = non idoneo, sc = sotto controllo).
 *  Misura: k = chiave, rif = valore nominale dell'anagrafica, min/max = limite in % del nominale, con = altra misura da mediare (dm = (d1 + d2) / 2). */
const SOL_DOMANDE_BASE = [
    'tessuto' => [['t' => 'Etichetta mancante o illeggibile'], ['t' => 'Tagli, strappi o lacerazioni del nastro o della guaina'], ['t' => 'Cuciture rotte o danneggiate'],
        ['t' => 'Danni da agenti chimici (macchie, indurimenti, parti friabili)'], ['t' => 'Danni da calore o da attrito (parti lucide, fuse o indurite)'], ['t' => 'Asole o terminali danneggiati, deformati o usurati'],
        ['t' => 'Nodi'], ['t' => 'Abrasione localizzata profonda o fibre portanti rotte'], ['t' => 'Braca tonda: guaina lacerata con l\'anima visibile'],
        ['t' => 'Abrasione superficiale lieve, senza fibre portanti rotte', 'e' => 'sc']],
    'catena' => [['t' => 'Targhetta mancante o illeggibile'], ['t' => 'Maglie deformate, piegate o attorcigliate'], ['t' => 'Tagli, intagli, cricche o solchi'],
        ['t' => 'Corrosione profonda (vaiolature)'], ['t' => 'Danni da calore (colorazione, scaglie)'], ['t' => 'Maglie rigide che non si articolano liberamente'],
        ['t' => 'Componenti (gancio, campanella, maglie di giunzione) con difetti'], ['t' => 'Corrosione superficiale lieve', 'e' => 'sc'],
        ['t' => 'Spessore d1 della maglia più usurata (mm)', 'g' => 'mis', 'k' => 'd1'],
        ['t' => 'Spessore d2 a 90° (mm): dm = (d1 + d2) / 2 almeno il 90% di dn', 'g' => 'mis', 'k' => 'd2', 'con' => 'd1', 'rif' => 'dn_mm', 'min' => 90],
        ['t' => 'Lunghezza su 11 maglie (mm): allungamento al massimo del 5%', 'g' => 'mis', 'k' => 'lp', 'rif' => 'passo_mm', 'max' => 105]],
    'fune' => [['t' => 'Targhetta mancante o illeggibile'], ['t' => 'Fili rotti oltre il limite (UNI EN 13414-2: es. 6 fili su 6d o 14 su 30d)'], ['t' => 'Deformazioni: schiacciamenti, nodi, gabbie, piegature'],
        ['t' => 'Corrosione interna o profonda'], ['t' => 'Terminali, manicotti o impalmature danneggiati o scorsi'], ['t' => 'Redancia deformata o mancante'], ['t' => 'Danni da calore o da arco elettrico'],
        ['t' => 'Fili rotti isolati entro il limite', 'e' => 'sc'],
        ['t' => 'Diametro della fune nel punto più usurato (mm): almeno il 90% del nominale', 'g' => 'mis', 'k' => 'd', 'rif' => 'dn_mm', 'min' => 90]],
    'gancio' => [['t' => 'Marcatura mancante o illeggibile'], ['t' => 'Cricche, intagli o saldature'], ['t' => 'Deformazioni o torsioni'], ['t' => 'Sicura antisgancio mancante, deformata o non funzionante'],
        ['t' => 'Corrosione profonda'],
        ['t' => 'Apertura della bocca (mm): al massimo il 110% del nominale', 'g' => 'mis', 'k' => 'ap', 'rif' => 'apertura_mm', 'max' => 110],
        ['t' => 'Spessore h2 alla base (mm): almeno il 95% del nominale', 'g' => 'mis', 'k' => 'h2', 'rif' => 'sezione_mm', 'min' => 95]],
    'grillo' => [['t' => 'Marcatura mancante o illeggibile'], ['t' => 'Cricche o intagli'], ['t' => 'Deformazioni del corpo o dell\'occhio'], ['t' => 'Perno non originale, piegato o con il filetto danneggiato'],
        ['t' => 'Corrosione profonda'],
        ['t' => 'Sezione del corpo (mm): almeno il 90% del nominale', 'g' => 'mis', 'k' => 'sez', 'rif' => 'sezione_mm', 'min' => 90],
        ['t' => 'Diametro del perno (mm): almeno il 95% del nominale', 'g' => 'mis', 'k' => 'pr', 'rif' => 'perno_mm', 'min' => 95]],
    'altro' => [['t' => 'Marcatura mancante o illeggibile'], ['t' => 'Danni, deformazioni o usura visibili']],
];
const SOL_TIPI_BASE = [   // codice => [nome, famiglia, norma]
    'BT' => ['Braca in tessuto', 'tessuto', 'UNI EN 1492-1 / 1492-2'], 'BC' => ['Braca di catena', 'catena', 'UNI EN 818-4 / 818-6'], 'BF' => ['Braca di fune', 'fune', 'UNI EN 13414-1 / 13414-2'],
    'GA' => ['Gancio', 'gancio', 'UNI EN 1677-2'], 'GR' => ['Grillo', 'grillo', 'UNI EN 13889'], 'MG' => ['Maglia di giunzione o campanella', 'grillo', 'UNI EN 1677-1 / 1677-4'],
];
/** Testo delle note operative per le targhette (pulsante «Note operative»). */
const SOL_NOTE_OPERATIVE = [
    'Targhette a basso costo da fare internamente' => [
        '**Supporto:** targhette in alluminio anodizzato nero (centesimi l\'una, già forate).',
        '**Incisione:** incisore laser a diodo 10–20 W (qualche centinaio di euro). Il programma prepara il file (SVG, che si apre nel programma del laser; con «Stampa» anche PDF) con il codice leggibile «AS-0001» e il QR di almeno 15 mm, correzione d\'errore alta.',
        '**Fissaggio:** brache in tessuto con fascetta o cavetto inox sull\'asola, senza forare il nastro; catene sulla campanella; ganci e grilli con un anellino.',
        '**Non incidere né punzonare l\'accessorio** (maglie, ganci, grilli): altera il materiale e la marcatura del fabbricante. È scritto anche nella procedura.',
        '**Alternativa senza laser:** punzoni a lettere su targhetta di alluminio, solo il codice senza QR; nell\'app il codice si può sempre scrivere a mano.'],
    'Passi per un accessorio nuovo' => [
        'Registra l\'accessorio (tipo, matricola o lotto, portata, lunghezza, valori nominali per le misure) e allega la dichiarazione CE o il certificato del fabbricante.',
        'Incidi e fissa la targhetta con il codice; registra il controllo di messa in servizio.',
        'Ogni trimestre: controllo periodico con l\'app (QR o codice), foto dei difetti; segna il colore del trimestre sull\'accessorio.',
        'Non idoneo: l\'accessorio va subito fuori servizio, separato e segnato; l\'azione correttiva (riparazione dal fabbricante, sostituzione o distruzione) si chiude nel programma.'],
];

/** v231: tabelle degli accessori di sollevamento, azioni correttive unificate, anomalie anche delle attrezzature, menu, registro M015 e procedure P15. */
function sol_tabelle(PDO $pdo, string $T): void
{
    $chi = "creato DATETIME NULL DEFAULT CURRENT_TIMESTAMP, creato_da VARCHAR(60) NOT NULL DEFAULT '', aggiornato DATETIME NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT ''";
    $pdo->exec("CREATE TABLE IF NOT EXISTS sol_tipi (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, codice VARCHAR(10) NOT NULL, nome VARCHAR(80) NOT NULL, famiglia VARCHAR(10) NOT NULL DEFAULT 'altro',
        norma VARCHAR(80) NOT NULL DEFAULT '', periodicita_mesi TINYINT NOT NULL DEFAULT 3, domande TEXT NULL, ordine SMALLINT NOT NULL DEFAULT 0, attivo TINYINT(1) NOT NULL DEFAULT 1, $chi,
        UNIQUE KEY uk_solt (azienda_id, codice), CONSTRAINT fk_solt_az FOREIGN KEY (azienda_id) REFERENCES aziende(id),
        CONSTRAINT ck_solt_per CHECK (periodicita_mesi BETWEEN 1 AND 12), CONSTRAINT ck_b_sol_tipi_attivo CHECK (attivo IN (0, 1))) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS sol_accessori (attrezzatura_id INT NOT NULL PRIMARY KEY, tipo_id INT NOT NULL, wll_kg INT NULL, lunghezza_m DECIMAL(6,2) NULL, colore VARCHAR(20) NOT NULL DEFAULT '',
        grado VARCHAR(20) NOT NULL DEFAULT '', bracci TINYINT NULL, fabbricante VARCHAR(120) NOT NULL DEFAULT '', norma VARCHAR(80) NOT NULL DEFAULT '',
        dn_mm DECIMAL(7,2) NULL, passo_mm DECIMAL(7,2) NULL, apertura_mm DECIMAL(7,2) NULL, sezione_mm DECIMAL(7,2) NULL, perno_mm DECIMAL(7,2) NULL,
        magazzino_id INT NULL, mezzo_id INT NULL, messa_servizio DATE NULL, stato VARCHAR(15) NOT NULL DEFAULT 'in_servizio', dismesso_il DATE NULL, motivo VARCHAR(255) NOT NULL DEFAULT '',
        vecchio_id VARCHAR(30) NOT NULL DEFAULT '', KEY k_sola_tipo (tipo_id), KEY k_sola_mag (magazzino_id), KEY k_sola_mz (mezzo_id),
        CONSTRAINT fk_sola_at FOREIGN KEY (attrezzatura_id) REFERENCES attrezzature(id) ON DELETE CASCADE, CONSTRAINT fk_sola_tipo FOREIGN KEY (tipo_id) REFERENCES sol_tipi(id),
        CONSTRAINT fk_sola_mag FOREIGN KEY (magazzino_id) REFERENCES str_magazzini(id) ON DELETE SET NULL, CONSTRAINT fk_sola_mz FOREIGN KEY (mezzo_id) REFERENCES mezzi(id) ON DELETE SET NULL,
        CONSTRAINT ck_sola_stato CHECK (stato IN ('in_servizio', 'fuori_servizio', 'dismesso'))) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS sol_controlli (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, attrezzatura_id INT NOT NULL, data DATE NOT NULL, tipo VARCHAR(15) NOT NULL DEFAULT 'periodico',
        esito VARCHAR(15) NOT NULL, luogo VARCHAR(120) NOT NULL DEFAULT '', mezzo_id INT NULL, verificatore_id INT NULL, verificatore VARCHAR(120) NOT NULL DEFAULT '', fornitore_id INT NULL,
        colore VARCHAR(10) NOT NULL DEFAULT '', risposte TEXT NULL, note TEXT NULL, fonte VARCHAR(10) NOT NULL DEFAULT 'gestionale', uuid CHAR(36) NULL,
        creato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, creato_da VARCHAR(60) NOT NULL DEFAULT '',
        UNIQUE KEY uk_solc_uuid (uuid), KEY k_solc_at (attrezzatura_id, data), KEY k_solc_az (azienda_id, data),
        CONSTRAINT fk_solc_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_solc_at FOREIGN KEY (attrezzatura_id) REFERENCES attrezzature(id) ON DELETE CASCADE,
        CONSTRAINT fk_solc_mz FOREIGN KEY (mezzo_id) REFERENCES mezzi(id) ON DELETE SET NULL, CONSTRAINT fk_solc_ver FOREIGN KEY (verificatore_id) REFERENCES dipendenti(id) ON DELETE SET NULL,
        CONSTRAINT fk_solc_forn FOREIGN KEY (fornitore_id) REFERENCES fornitori(id) ON DELETE SET NULL,
        CONSTRAINT ck_solc_esito CHECK (esito IN ('idoneo', 'sotto_controllo', 'non_idoneo'))) $T");
    // azioni correttive in una tabella unica: la tabella della formazione interna (fi_azioni) con l'origine e gli oggetti a cui si riferisce
    if (tabella_esiste('fi_azioni') && !tabella_esiste('azioni_correttive')) $pdo->exec('RENAME TABLE fi_azioni TO azioni_correttive');
    if (!colonna_esiste('azioni_correttive', 'origine')) {
        $pdo->exec("ALTER TABLE azioni_correttive ADD origine VARCHAR(15) NOT NULL DEFAULT 'formazione' AFTER azienda_id, MODIFY dipendente_id INT NULL,
            ADD attrezzatura_id INT NULL AFTER dipendente_id, ADD controllo_id INT NULL AFTER attrezzatura_id, MODIFY tipo VARCHAR(14) NOT NULL DEFAULT '',
            ADD KEY k_azc_orig (azienda_id, origine, stato), ADD KEY k_azc_at (attrezzatura_id), ADD KEY k_azc_ctrl (controllo_id),
            ADD CONSTRAINT fk_azc_at FOREIGN KEY (attrezzatura_id) REFERENCES attrezzature(id) ON DELETE CASCADE,
            ADD CONSTRAINT fk_azc_ctrl FOREIGN KEY (controllo_id) REFERENCES sol_controlli(id) ON DELETE SET NULL");
    }
    // foto dei controlli e documenti dell'accessorio (dichiarazione CE, certificato, manuale)
    $t = $pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'allegati' AND COLUMN_NAME = 'tipo'")->fetchColumn();
    if ($t && str_starts_with($t, 'enum') && !str_contains($t, "'sol_controllo'")) $pdo->exec('ALTER TABLE allegati MODIFY tipo ' . substr($t, 0, -1) . ",'sol_controllo','sol_doc') NOT NULL");
    // anomalie dei mezzi e delle attrezzature
    if (!colonna_esiste('str_anomalie', 'attrezzatura_id')) $pdo->exec('ALTER TABLE str_anomalie ADD attrezzatura_id INT NULL AFTER mezzo_id, ADD KEY k_an_at (attrezzatura_id),
        ADD CONSTRAINT fk_an_at FOREIGN KEY (attrezzatura_id) REFERENCES attrezzature(id) ON DELETE SET NULL');
    // persona competente per il controllo degli accessori (nomina)
    foreach ($pdo->query('SELECT id FROM aziende')->fetchAll(PDO::FETCH_COLUMN) as $az) {
        $pdo->prepare("INSERT IGNORE INTO nomine_tipi (azienda_id, codice, nome, ambito, durata_mesi, ordine, creato_da) VALUES (?, 'PCS', ?, 'azienda', NULL, 160, 'sistema')")
            ->execute([$az, NOMINE_TIPI_BASE['PCS'][0]]);
        if (divisione_di((int)$az, 'strade')) sol_semina($pdo, (int)$az);
    }
    sol_menu($pdo);
    sol_importa_registro($pdo);
    sol_archivia_procedure($pdo);
}
/** Tipi di base dell'azienda con le checklist. */
function sol_semina(PDO $pdo, int $az): void
{
    $ins = $pdo->prepare("INSERT IGNORE INTO sol_tipi (azienda_id, codice, nome, famiglia, norma, periodicita_mesi, domande, ordine, creato_da) VALUES (?, ?, ?, ?, ?, 3, ?, ?, 'sistema')"); $o = 0;
    foreach (SOL_TIPI_BASE as $c => [$n, $f, $nr]) $ins->execute([$az, $c, $n, $f, $nr, json_encode(SOL_DOMANDE_BASE[$f], JSON_UNESCAPED_UNICODE), $o += 10]);
}
/** Menu personalizzati: «Documentazione aziendale» nel menu di qualità e legale, «Accessori di sollevamento» accanto alle schede «3 minuti» (menu Sicurezza). */
function sol_menu(PDO $pdo): void
{
    foreach ($pdo->query('SELECT DISTINCT azienda_id, divisione_id FROM menu_cfg')->fetchAll() as $x) {
        $a = (int)$x['azienda_id']; $dv = (int)$x['divisione_id']; $chiavi = $pdo->query("SELECT chiave, padre, ordine FROM menu_cfg WHERE azienda_id = $a AND divisione_id = $dv")->fetchAll(PDO::FETCH_UNIQUE);
        $ins = $pdo->prepare("INSERT INTO menu_cfg (azienda_id, divisione_id, chiave, etichetta, padre, ordine, nascosta, aggiornato, aggiornato_da) VALUES (?, ?, ?, '', ?, ?, 0, UTC_TIMESTAMP(), 'sistema')");
        $q = $pdo->prepare("SELECT chiave FROM menu_cfg WHERE azienda_id = ? AND divisione_id = ? AND chiave LIKE 'n:%' AND etichetta LIKE ? ORDER BY ordine LIMIT 1");
        $q->execute([$a, $dv, '%legale%']); $g = $q->fetchColumn();
        if (!$g) { $q->execute([$a, $dv, '%qualit%']); $g = $q->fetchColumn(); }
        if ($g && !isset($chiavi['docaz'])) $ins->execute([$a, $dv, 'docaz', $g, 5]);
        if (!isset($chiavi['strsoll'])) {
            $q->execute([$a, $dv, '%sicurezza%']); $s = $q->fetchColumn();
            if ($s) $ins->execute([$a, $dv, 'strsoll', $s, 15]);
            elseif (isset($chiavi['strsicurezza'])) $ins->execute([$a, $dv, 'strsoll', $chiavi['strsicurezza']['padre'], (int)$chiavi['strsicurezza']['ordine'] + 1]);
        }
    }
}

/* ---------------- dati ---------------- */
function sol_cfg(int $az): array { $c = json_decode(impostazione("sol_cfg_$az", ''), true); return is_array($c) ? array_replace_recursive(SOL_CFG_BASE, $c) : SOL_CFG_BASE; }
function sol_tipi(int $az, bool $tutti = true): array
{
    return array_map(fn($t) => ['id' => (int)$t['id'], 'codice' => $t['codice'], 'nome' => $t['nome'], 'famiglia' => $t['famiglia'], 'norma' => $t['norma'], 'periodicita' => (int)$t['periodicita_mesi'],
        'domande' => json_decode((string)$t['domande'], true) ?: [], 'ordine' => (int)$t['ordine'], 'attivo' => (int)$t['attivo']],
        db()->query("SELECT * FROM sol_tipi WHERE azienda_id = $az" . ($tutti ? '' : ' AND attivo = 1') . ' ORDER BY ordine, nome')->fetchAll());
}
/** Data del prossimo controllo: ultimo controllo (o messa in servizio) + periodicità del tipo. */
function sol_prossimo(?string $ultimo, int $mesi): ?string { return $ultimo ? date('Y-m-d', strtotime("$ultimo +$mesi months")) : null; }
/** Colore del trimestre di una data. */
function sol_colore(int $az, string $data): string { $c = sol_cfg($az)['colori']; return (string)($c[intdiv((int)substr($data, 5, 2) - 1, 3) + 1] ?? ''); }
/** Elenco degli accessori con l'ultimo controllo, il prossimo e le azioni aperte. */
function sol_elenco(int $az, ?int $id = null): array
{
    $w = "a.azienda_id = $az" . ($id ? " AND a.id = $id" : '');
    $R = db()->query("SELECT a.id, a.codice, a.descrizione, a.matricola, a.data_acquisto, a.ce, a.note, a.area_id, a.stato astato, s.*, t.codice tcod, t.nome tnome, t.famiglia, t.periodicita_mesi,
        m.nome magazzino, z.targa mtarga, z.codice mcod, ar.nome area,
        c.id cid, c.data cdata, c.esito cesito, c.colore ccol,
        (SELECT COUNT(*) FROM sol_controlli x WHERE x.attrezzatura_id = a.id) nctrl,
        (SELECT COUNT(*) FROM azioni_correttive y WHERE y.attrezzatura_id = a.id AND y.stato = 'aperta') nazioni,
        (SELECT COUNT(*) FROM allegati g WHERE g.tipo = 'sol_doc' AND g.ref_id = a.id) ndoc
        FROM attrezzature a JOIN sol_accessori s ON s.attrezzatura_id = a.id JOIN sol_tipi t ON t.id = s.tipo_id
        LEFT JOIN str_magazzini m ON m.id = s.magazzino_id LEFT JOIN mezzi z ON z.id = s.mezzo_id LEFT JOIN aree ar ON ar.id = a.area_id
        LEFT JOIN sol_controlli c ON c.id = (SELECT c2.id FROM sol_controlli c2 WHERE c2.attrezzatura_id = a.id ORDER BY c2.data DESC, c2.id DESC LIMIT 1)
        WHERE $w ORDER BY s.stato = 'dismesso', a.codice")->fetchAll();
    $oggi = gmdate('Y-m-d');
    return array_map(function ($r) use ($oggi) {
        $pr = $r['stato'] === 'in_servizio' ? sol_prossimo($r['cdata'] ?: $r['messa_servizio'], (int)$r['periodicita_mesi']) : null;
        $x = ['id' => (int)$r['id'], 'codice' => $r['codice'], 'descrizione' => $r['descrizione'], 'matricola' => $r['matricola'], 'acquisto' => $r['data_acquisto'], 'ce' => $r['ce'], 'note' => (string)$r['note'],
            'areaId' => (int)($r['area_id'] ?? 0), 'area' => $r['area'] ?? '', 'tipoId' => (int)$r['tipo_id'], 'tipo' => $r['tnome'], 'tipoCodice' => $r['tcod'], 'famiglia' => $r['famiglia'],
            'wll' => $r['wll_kg'] !== null ? (int)$r['wll_kg'] : null, 'lunghezza' => $r['lunghezza_m'] !== null ? (float)$r['lunghezza_m'] : null, 'colore' => $r['colore'], 'grado' => $r['grado'],
            'bracci' => $r['bracci'] !== null ? (int)$r['bracci'] : null, 'fabbricante' => $r['fabbricante'], 'norma' => $r['norma'],
            'magazzinoId' => (int)($r['magazzino_id'] ?? 0), 'magazzino' => $r['magazzino'] ?? '', 'mezzoId' => (int)($r['mezzo_id'] ?? 0), 'mezzo' => $r['mtarga'] ?: ($r['mcod'] ?? ''),
            'messaServizio' => $r['messa_servizio'], 'stato' => $r['stato'], 'dismessoIl' => $r['dismesso_il'], 'motivo' => $r['motivo'], 'vecchioId' => $r['vecchio_id'],
            'ultimo' => $r['cdata'], 'ultimoEsito' => $r['cesito'], 'ultimoColore' => $r['ccol'], 'prossimo' => $pr, 'scaduto' => $pr !== null && $pr < $oggi,
            'nControlli' => (int)$r['nctrl'], 'nAzioni' => (int)$r['nazioni'], 'nDoc' => (int)$r['ndoc']];
        foreach (array_keys(SOL_NOMINALI) as $k) $x[$k] = $r[$k] !== null ? (float)$r[$k] : null;
        return $x;
    }, $R);
}
function sol_controllo_json(array $c): array
{
    return ['id' => (int)$c['id'], 'accessorioId' => (int)$c['attrezzatura_id'], 'codice' => $c['codice'] ?? '', 'descrizione' => $c['descrizione'] ?? '', 'data' => $c['data'], 'tipo' => $c['tipo'], 'esito' => $c['esito'],
        'luogo' => $c['luogo'], 'mezzoId' => (int)($c['mezzo_id'] ?? 0), 'mezzo' => $c['mtarga'] ?? '', 'verificatoreId' => (int)($c['verificatore_id'] ?? 0), 'verificatore' => $c['verificatore'],
        'fornitoreId' => (int)($c['fornitore_id'] ?? 0), 'fornitore' => $c['fnome'] ?? '', 'colore' => $c['colore'], 'risposte' => json_decode((string)$c['risposte'], true) ?: [], 'note' => (string)$c['note'],
        'fonte' => $c['fonte'], 'nFoto' => (int)($c['nfoto'] ?? 0), 'creato' => $c['creato'], 'creatoDa' => $c['creato_da']];
}
function sol_controlli(int $az, string $w = '1=1', array $p = [], int $lim = 2000): array
{
    $st = db()->prepare("SELECT c.*, a.codice, a.descrizione, z.targa mtarga, f.ragione_sociale fnome, (SELECT COUNT(*) FROM allegati g WHERE g.tipo = 'sol_controllo' AND g.ref_id = c.id) nfoto
        FROM sol_controlli c JOIN attrezzature a ON a.id = c.attrezzatura_id LEFT JOIN mezzi z ON z.id = c.mezzo_id LEFT JOIN fornitori f ON f.id = c.fornitore_id
        WHERE c.azienda_id = $az AND $w ORDER BY c.data DESC, c.id DESC LIMIT $lim"); $st->execute($p);
    return array_map('sol_controllo_json', $st->fetchAll());
}
function sol_azioni(int $az, string $w = '1=1'): array
{
    return array_map(fn($a) => ['id' => (int)$a['id'], 'accessorioId' => (int)$a['attrezzatura_id'], 'codice' => $a['codice'] ?? '', 'descrizione' => $a['adesc'] ?? '', 'controlloId' => (int)($a['controllo_id'] ?? 0),
        'dataControllo' => $a['cdata'] ?? '', 'tipo' => $a['tipo'], 'testo' => (string)$a['descrizione'], 'scadenza' => $a['scadenza'], 'stato' => $a['stato'], 'esito' => (string)$a['esito'],
        'creato' => $a['creato'], 'creatoDa' => $a['creato_da'], 'chiuso' => $a['chiuso'], 'chiusoDa' => $a['chiuso_da']],
        db()->query("SELECT y.*, a.codice, a.descrizione adesc, c.data cdata FROM azioni_correttive y LEFT JOIN attrezzature a ON a.id = y.attrezzatura_id LEFT JOIN sol_controlli c ON c.id = y.controllo_id
            WHERE y.azienda_id = $az AND y.origine = 'sollevamento' AND $w ORDER BY y.stato = 'chiusa', COALESCE(y.scadenza, '9999-12-31'), y.id DESC")->fetchAll());
}

/* ---------------- anagrafica ---------------- */
/** Codice libero successivo («AS-0001»). */
function sol_codice_nuovo(int $az): string
{
    $n = (int)db()->query("SELECT MAX(CAST(SUBSTRING(codice, 4) AS UNSIGNED)) FROM attrezzature WHERE azienda_id = $az AND codice REGEXP '^AS-[0-9]+$'")->fetchColumn();
    return sprintf('AS-%04d', $n + 1);
}
function sol_descrizione(array $t, array $s): string
{
    $p = [$t['nome']];
    if (!empty($s['bracci']) && (int)$s['bracci'] > 1) $p[] = (int)$s['bracci'] . ' bracci';
    if (!empty($s['wll_kg'])) $p[] = number_format((int)$s['wll_kg'], 0, ',', '.') . ' kg';
    if (!empty($s['lunghezza_m'])) $p[] = str_replace('.', ',', rtrim(rtrim(number_format((float)$s['lunghezza_m'], 2, '.', ''), '0'), '.')) . ' m';
    if (($s['colore'] ?? '') !== '') $p[] = $s['colore'];
    return mb_substr(implode(' · ', $p), 0, 200);
}
/** Nuovo accessorio o modifica: attrezzatura (codice, matricola, acquisto, CE, area, note) e dati propri. */
function sol_salva(int $az, array $in, string $chi): int
{
    $id = (int)($in['id'] ?? 0);
    $tipo = (int)($in['tipoId'] ?? 0); $t = db()->query("SELECT * FROM sol_tipi WHERE id = $tipo AND azienda_id = $az")->fetch(); if (!$t) errore('Scegli il tipo di accessorio.');
    $num = function ($v, string $n, float $max) { if ($v === null || $v === '') return null; $v = str_replace(',', '.', (string)$v); if (!is_numeric($v) || (float)$v < 0 || (float)$v > $max) errore("Valore non valido: $n."); return (float)$v; };
    $mag = (int)($in['magazzinoId'] ?? 0) ?: null; if ($mag) della_azienda('str_magazzini', $mag, 'Magazzino');
    $mz = (int)($in['mezzoId'] ?? 0) ?: null; if ($mz) della_azienda('mezzi', $mz, 'Mezzo');
    $area = (int)($in['areaId'] ?? 0) ?: null; if ($area && !db()->query("SELECT 1 FROM aree WHERE id = $area AND divisione_id = " . (int)divisione_di($az, 'strade'))->fetchColumn()) errore('Area non valida.');
    $S = ['tipo_id' => $tipo, 'wll_kg' => ($w = $num($in['wll'] ?? null, 'portata', 1000000)) !== null ? (int)round($w) : null, 'lunghezza_m' => $num($in['lunghezza'] ?? null, 'lunghezza', 1000),
        'colore' => testo($in['colore'] ?? '', 20, false, 'Colore'), 'grado' => testo($in['grado'] ?? '', 20, false, 'Grado'), 'bracci' => ($b = $num($in['bracci'] ?? null, 'bracci', 8)) !== null ? (int)$b : null,
        'fabbricante' => testo($in['fabbricante'] ?? '', 120, false, 'Fabbricante'), 'norma' => testo($in['norma'] ?? '', 80, false, 'Norma') ?: $t['norma'],
        'magazzino_id' => $mag, 'mezzo_id' => $mz, 'messa_servizio' => data_iso($in['messaServizio'] ?? '', 'Messa in servizio')];
    foreach (SOL_NOMINALI as $k => $n) $S[$k] = $num($in[$k] ?? null, $n, 10000);
    $A = ['matricola' => testo($in['matricola'] ?? '', 60, false, 'Matricola / lotto'), 'data_acquisto' => data_iso($in['acquisto'] ?? '', 'Data d\'acquisto'), 'ce' => testo($in['ce'] ?? '', 20, false, 'Marcatura CE'),
        'note' => testo($in['note'] ?? '', 4000, false, 'Note'), 'area_id' => $area, 'tipo' => mb_substr($t['nome'], 0, 80), 'descrizione' => sol_descrizione($t, $S)];
    $pdo = db();
    if ($id) {
        if (!$pdo->query("SELECT 1 FROM attrezzature a JOIN sol_accessori s ON s.attrezzatura_id = a.id WHERE a.id = $id AND a.azienda_id = $az")->fetch()) errore('Accessorio non trovato.', 404);
        $pdo->prepare('UPDATE attrezzature SET ' . implode('', array_map(fn($k) => "$k = ?, ", array_keys($A))) . 'aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute(array_merge(array_values($A), [$chi, $id]));
        $pdo->prepare('UPDATE sol_accessori SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($S))) . ' WHERE attrezzatura_id = ?')->execute(array_merge(array_values($S), [$id]));
        return $id;
    }
    $cod = testo($in['codice'] ?? '', 40, false, 'Codice') ?: sol_codice_nuovo($az);
    $st = $pdo->prepare('SELECT 1 FROM attrezzature WHERE azienda_id = ? AND codice = ?'); $st->execute([$az, $cod]); if ($st->fetch()) errore("Il codice $cod è già usato da un'altra attrezzatura.");
    $A += ['azienda_id' => $az, 'codice' => $cod, 'stato' => 'in_forza', 'attivo' => 1];
    $pdo->prepare('INSERT INTO attrezzature (' . implode(', ', array_keys($A)) . ', aggiornato, aggiornato_da, creato, creato_da) VALUES (' . str_repeat('?, ', count($A)) . 'UTC_TIMESTAMP(), ?, UTC_TIMESTAMP(), ?)')
        ->execute(array_merge(array_values($A), [$chi, $chi]));
    $id = (int)$pdo->lastInsertId(); $S['vecchio_id'] = testo($in['vecchioId'] ?? '', 30, false, 'ID del registro');
    $pdo->prepare('INSERT INTO sol_accessori (attrezzatura_id, ' . implode(', ', array_keys($S)) . ') VALUES (?' . str_repeat(', ?', count($S)) . ')')->execute(array_merge([$id], array_values($S)));
    return $id;
}
/** Dismissione (fuori uso definitivo, distrutto o reso): l'attrezzatura non è più in forza. Annullabile solo se dismesso per errore. */
function sol_dismetti(int $az, int $id, bool $si, string $data, string $motivo, string $chi): void
{
    if (!db()->query("SELECT 1 FROM attrezzature a JOIN sol_accessori s ON s.attrezzatura_id = a.id WHERE a.id = $id AND a.azienda_id = $az")->fetch()) errore('Accessorio non trovato.', 404);
    if ($si) {
        db()->prepare("UPDATE sol_accessori SET stato = 'dismesso', dismesso_il = ?, motivo = ? WHERE attrezzatura_id = ?")->execute([$data, $motivo, $id]);
        db()->prepare("UPDATE attrezzature SET stato = 'non_in_forza', attivo = 0, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?")->execute([$chi, $id]);
    } else {
        $e = db()->query("SELECT esito FROM sol_controlli WHERE attrezzatura_id = $id ORDER BY data DESC, id DESC LIMIT 1")->fetchColumn();
        db()->prepare("UPDATE sol_accessori SET stato = ?, dismesso_il = NULL, motivo = '' WHERE attrezzatura_id = ?")->execute([$e === 'non_idoneo' ? 'fuori_servizio' : 'in_servizio', $id]);
        db()->prepare("UPDATE attrezzature SET stato = 'in_forza', attivo = 1, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?")->execute([$chi, $id]);
    }
}

/* ---------------- controllo ---------------- */
/** Valuta le risposte con la checklist del tipo e i valori nominali dell'accessorio: [esito minimo, risposte con l'esito di ognuna, avvisi]. */
function sol_valuta(array $domande, array $acc, array $risp): array
{
    $R = []; $es = 'idoneo'; $avv = []; $V = [];
    $peg = fn($a, $b) => ['idoneo' => 0, 'sotto_controllo' => 1, 'non_idoneo' => 2][$a] >= ['idoneo' => 0, 'sotto_controllo' => 1, 'non_idoneo' => 2][$b] ? $a : $b;
    foreach ($domande as $i => $d) if (($d['g'] ?? 'sn') === 'mis') { $v = $risp[$i] ?? null; $v = $v === null || $v === '' ? null : str_replace(',', '.', (string)$v); $V[$d['k'] ?? "m$i"] = is_numeric($v) ? (float)$v : null; }
    foreach ($domande as $i => $d) {
        $g = $d['g'] ?? 'sn'; $v = $risp[$i] ?? null; $r = ['t' => $d['t'], 'g' => $g];
        if ($g === 'sn') {
            $v = in_array($v, ['si', 'no'], true) ? $v : null; if ($v === null) errore('Rispondi a tutte le domande della checklist: «' . $d['t'] . '».');
            $r['v'] = $v; $r['e'] = $v === 'si' ? (($d['e'] ?? 'ni') === 'sc' ? 'sotto_controllo' : 'non_idoneo') : 'idoneo';
        } else {
            $k = $d['k'] ?? "m$i"; $x = $V[$k]; $r['v'] = $x; $r['e'] = 'idoneo';
            if ($x !== null && !empty($d['rif'])) {
                $val = !empty($d['con']) && ($V[$d['con']] ?? null) !== null ? ($x + $V[$d['con']]) / 2 : $x;
                $nom = $acc[$d['rif']] ?? null;
                if (!$nom) $avv[] = 'Manca il valore nominale «' . (SOL_NOMINALI[$d['rif']] ?? $d['rif']) . '»: la misura «' . $d['t'] . '» è registrata ma non confrontata.';
                else { $pct = round($val / $nom * 100, 1); $r['pct'] = $pct; if (!empty($d['con'])) $r['media'] = round($val, 2);
                    if ((isset($d['min']) && $pct < (float)$d['min']) || (isset($d['max']) && $pct > (float)$d['max'])) $r['e'] = 'non_idoneo'; }
            }
        }
        $es = $peg($es, $r['e']); $R[] = $r;
    }
    return [$es, $R, $avv];
}
/** Registra un controllo (gestionale o app): esito non migliore di quello calcolato, stato dell'accessorio, azione correttiva se non idoneo o sotto controllo, foto. */
function sol_controllo_salva(int $az, array $in, ?array $foto, string $chi, string $fonte, ?string $uuid = null, ?int $verDip = null): array
{
    if ($uuid) { $st = db()->prepare('SELECT id, esito FROM sol_controlli WHERE uuid = ?'); $st->execute([$uuid]); if ($x = $st->fetch()) return ['id' => (int)$x['id'], 'esito' => $x['esito'], 'doppio' => 1]; }
    $id = (int)($in['accessorioId'] ?? 0); $L = sol_elenco($az, $id); if (!$L) errore('Accessorio non trovato.', 404); $acc = $L[0];
    if ($acc['stato'] === 'dismesso') errore("L'accessorio {$acc['codice']} è dismesso.");
    $t = db()->query('SELECT * FROM sol_tipi WHERE id = ' . $acc['tipoId'])->fetch();
    $data = data_iso($in['data'] ?? '', 'Data del controllo') ?: gmdate('Y-m-d'); if ($data > gmdate('Y-m-d')) errore('La data del controllo non può essere futura.');
    $tipo = isset(SOL_TIPI_CONTROLLO[$in['tipo'] ?? '']) ? $in['tipo'] : 'periodico';
    $risp = (array)($in['risposte'] ?? []);
    [$calc, $R, $avv] = sol_valuta(json_decode((string)$t['domande'], true) ?: [], $acc, $risp);
    $es = isset(SOL_ESITI[$in['esito'] ?? '']) ? $in['esito'] : $calc; $ord = ['idoneo' => 0, 'sotto_controllo' => 1, 'non_idoneo' => 2];
    if ($ord[$es] < $ord[$calc]) $es = $calc;   // il giudizio può solo peggiorare l'esito calcolato dai criteri
    $note = testo($in['note'] ?? '', 4000, false, 'Note');
    if ($es !== 'idoneo' && $note === '') errore('Con esito «' . SOL_ESITI[$es] . '» scrivi nelle note i difetti trovati e cosa fare.');
    $mz = (int)($in['mezzoId'] ?? 0) ?: null; if ($mz) della_azienda('mezzi', $mz, 'Mezzo');
    $forn = (int)($in['fornitoreId'] ?? 0) ?: null; if ($forn) della_azienda('fornitori', $forn, 'Fornitore');
    $ver = $verDip ?? ((int)($in['verificatoreId'] ?? 0) ?: null);
    $vn = testo($in['verificatore'] ?? '', 120, false, 'Verificatore');
    if ($ver) { $x = db()->query("SELECT CONCAT(nome, ' ', cognome) FROM dipendenti WHERE id = $ver AND azienda_id = $az")->fetchColumn(); if ($x === false) errore('Verificatore non trovato.'); $vn = $vn ?: (string)$x; }
    if ($vn === '' && !$forn) errore('Indica chi ha fatto il controllo.');
    $pdo = db(); $pdo->beginTransaction();
    $pdo->prepare('INSERT INTO sol_controlli (azienda_id, attrezzatura_id, data, tipo, esito, luogo, mezzo_id, verificatore_id, verificatore, fornitore_id, colore, risposte, note, fonte, uuid, creato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$az, $id, $data, $tipo, $es, testo($in['luogo'] ?? '', 120, false, 'Luogo'), $mz, $ver, $vn, $forn, sol_colore($az, $data), json_encode($R, JSON_UNESCAPED_UNICODE), $note, $fonte, $uuid, mb_substr($chi, 0, 60)]);
    $cid = (int)$pdo->lastInsertId();
    // stato dall'ultimo controllo (un controllo con data precedente all'ultimo non cambia lo stato)
    $ult = (int)$pdo->query("SELECT id FROM sol_controlli WHERE attrezzatura_id = $id ORDER BY data DESC, id DESC LIMIT 1")->fetchColumn();
    if ($ult === $cid) $pdo->prepare('UPDATE sol_accessori SET stato = ?, messa_servizio = COALESCE(messa_servizio, ?) WHERE attrezzatura_id = ?')->execute([$es === 'non_idoneo' ? 'fuori_servizio' : 'in_servizio', $data, $id]);
    if ($mz && !empty($in['aggiornaSede'])) $pdo->prepare('UPDATE sol_accessori SET mezzo_id = ? WHERE attrezzatura_id = ?')->execute([$mz, $id]);
    if ($es !== 'idoneo') {   // azione correttiva proposta: chi gestisce la cambia o la chiude
        [$at, $gg] = $es === 'non_idoneo' ? ['sostituzione', 7] : ['ricontrollo', 30];
        $pdo->prepare("INSERT INTO azioni_correttive (azienda_id, origine, attrezzatura_id, controllo_id, tipo, descrizione, scadenza, stato, creato, creato_da) VALUES (?, 'sollevamento', ?, ?, ?, ?, ?, 'aperta', UTC_TIMESTAMP(), ?)")
            ->execute([$az, $id, $cid, $at, ($es === 'non_idoneo' ? 'Accessorio non idoneo, fuori servizio: riparazione dal fabbricante, sostituzione o distruzione. ' : 'Da tenere sotto controllo: ricontrollo ravvicinato. ') . $note, date('Y-m-d', strtotime("$data +$gg days")), mb_substr($chi, 0, 60)]);
    }
    $n = 0;
    if ($foto && is_array($foto['name'] ?? null)) { $fi = new finfo(FILEINFO_MIME_TYPE); $amm = ['image/jpeg' => 1, 'image/png' => 1, 'image/heic' => 1, 'image/heif' => 1, 'image/webp' => 1];
        foreach (array_keys($foto['name']) as $i) { if ($n >= 10 || $foto['error'][$i] !== UPLOAD_ERR_OK || $foto['size'][$i] > 15 * 1024 * 1024) continue; $mime = $fi->file($foto['tmp_name'][$i]) ?: ''; if (!isset($amm[$mime])) continue;
            $file = gmdate('Y') . '/' . bin2hex(random_bytes(16)) . '.dat'; @mkdir(cartella_allegati() . '/' . gmdate('Y'), 0775, true);
            if (!(is_uploaded_file($foto['tmp_name'][$i]) ? move_uploaded_file($foto['tmp_name'][$i], cartella_allegati() . '/' . $file) : rename($foto['tmp_name'][$i], cartella_allegati() . '/' . $file))) continue;
            $pdo->prepare("INSERT INTO allegati (tipo, ref_id, nome, file, mime, dimensione, caricato_da, ordine, azienda_id, divisione_id) VALUES ('sol_controllo', ?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$cid, 'foto' . ($n + 1) . '.jpg', $file, $mime, (int)$foto['size'][$i], mb_substr($chi, 0, 60), ++$n, $az, divisione_di($az, 'strade')]); } }
    $pdo->commit();
    registra('sol_controllo', "{$acc['codice']} $es ($fonte)");
    if ($es === 'non_idoneo') sol_avvisa($az, "Accessorio di sollevamento {$acc['codice']} ({$acc['descrizione']}) NON IDONEO al controllo del " . date('d/m/Y', strtotime($data)) . ": fuori servizio. $note", '#strsoll/' . $id);
    return ['id' => $cid, 'esito' => $es, 'calcolato' => $calc, 'foto' => $n, 'avvisi' => $avv];
}

/* ---------------- avvisi ---------------- */
/** Utenti avvisati: ruolo «sicurezza» della divisione Strade dell'azienda (se la funzione non è spenta), altrimenti chi modifica gli accessori. */
function sol_destinatari(int $az): array
{
    $div = divisione_di($az, 'strade'); if (!$div || funzione_spenta($div, 'strade', 'str_sollevamento')) return [];
    $U = []; $P = permessi_div($div); $alt = [];
    foreach (db()->query("SELECT ua.utente_id, ua.ruolo FROM utenti_accessi ua JOIN utenti u ON u.id = ua.utente_id WHERE u.attivo = 1 AND ua.divisione_id = $div") as $x) {
        if ($x['ruolo'] === 'sicurezza') $U[(int)$x['utente_id']] = 1;
        elseif (($P[$x['ruolo']]['str_sollevamento'] ?? 'N') === 'M') $alt[(int)$x['utente_id']] = 1;
    }
    return array_keys($U ?: $alt);
}
function sol_avvisa(int $az, string $testo, string $link): void
{
    $U = sol_destinatari($az); if (!$U) return; $div = divisione_di($az, 'strade');
    $ins = db()->prepare('INSERT INTO notifiche (utente_id, ts, azienda_id, divisione_id, link, testo) VALUES (?, UTC_TIMESTAMP(), ?, ?, ?, ?)');
    foreach ($U as $i) $ins->execute([$i, $az, $div, $link, mb_substr($testo, 0, 500)]);
}
/** Una volta al giorno: controlli in scadenza (al giorno del preavviso e il giorno stesso) e, il lunedì, il riepilogo di quelli scaduti. */
function sol_avvisi(): void
{
    if (impostazione('sol_avvisi_giorno', '') === gmdate('Y-m-d') || !tabella_esiste('sol_accessori')) return;
    db()->prepare("INSERT INTO impostazioni (chiave, valore) VALUES ('sol_avvisi_giorno', ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)")->execute([gmdate('Y-m-d')]);
    $oggi = gmdate('Y-m-d'); $lun = gmdate('N') === '1';
    foreach (db()->query('SELECT DISTINCT a.azienda_id FROM sol_accessori s JOIN attrezzature a ON a.id = s.attrezzatura_id')->fetchAll(PDO::FETCH_COLUMN) as $az) {
        $az = (int)$az; $pre = date('Y-m-d', strtotime("$oggi +" . (int)sol_cfg($az)['preavviso'] . ' days'));
        $L = array_filter(sol_elenco($az), fn($a) => $a['stato'] === 'in_servizio' && $a['prossimo']);
        $tra = array_filter($L, fn($a) => $a['prossimo'] === $pre || $a['prossimo'] === $oggi); $sc = array_filter($L, fn($a) => $a['prossimo'] < $oggi);
        $m = [];
        if ($tra) $m[] = 'Controlli in scadenza: ' . implode(', ', array_map(fn($a) => "{$a['codice']} il " . date('d/m/Y', strtotime($a['prossimo'])), $tra)) . '.';
        if ($lun && $sc) $m[] = count($sc) . ' accessori con il controllo scaduto: ' . implode(', ', array_map(fn($a) => $a['codice'], array_slice($sc, 0, 30))) . (count($sc) > 30 ? '…' : '') . '. Vanno controllati prima dell\'uso.';
        if ($m) sol_avvisa($az, 'Accessori di sollevamento. ' . implode(' ', $m), '#strsoll');
    }
}

/* ---------------- targhette ---------------- */
/** Righe dell'elenco per la stampa del registro (M015_001 in servizio, M015_002 dismessi). */
function sol_registro(int $az, bool $dismessi): array
{
    $L = array_values(array_filter(sol_elenco($az), fn($a) => ($a['stato'] === 'dismesso') === $dismessi));
    $C = []; foreach (sol_controlli($az) as $c) $C[$c['accessorioId']][] = $c;
    return array_map(fn($a) => $a + ['controlli' => array_reverse($C[$a['id']] ?? [])], $L);
}

/* ---------------- importazione del registro Excel M015 e archivio delle procedure ---------------- */
/** Una volta: registro M015_001 (accessori e controlli) e M015_002 (dismessi) da lib/modelli/acc_registro_m015.json. */
function sol_importa_registro(PDO $pdo): void
{
    $f = __DIR__ . '/modelli/acc_registro_m015.json'; if (!is_file($f) || impostazione('sol_import_m015', '') !== '') return;
    $st = $pdo->query("SELECT azienda_id, id FROM mezzi WHERE REPLACE(targa, ' ', '') IN ('HA804SE', 'GP898LS', 'GD137ES') ORDER BY id LIMIT 1"); $x = $st->fetch();
    if (!$x) return;   // azienda del registro non presente (installazione nuova)
    $az = (int)$x['azienda_id']; sol_semina($pdo, $az);
    $T = $pdo->query("SELECT famiglia, id FROM sol_tipi WHERE azienda_id = $az AND codice IN ('BT', 'BC')")->fetchAll(PDO::FETCH_KEY_PAIR);
    $mag = (int)$pdo->query("SELECT id FROM str_magazzini WHERE azienda_id = $az AND attivo = 1 ORDER BY centrale DESC, id LIMIT 1")->fetchColumn() ?: null;
    $ver = $pdo->query("SELECT id FROM dipendenti WHERE azienda_id = $az AND cognome = 'Monti' AND nome = 'Valeria' LIMIT 1")->fetchColumn() ?: null;
    $mz = []; foreach ($pdo->query("SELECT id, REPLACE(UPPER(targa), ' ', '') t FROM mezzi WHERE azienda_id = $az AND targa <> ''") as $m) $mz[$m['t']] = (int)$m['id'];
    $trova = function (string $t) use ($mz) { $t = strtoupper(str_replace(' ', '', $t)); if ($t === '') return null; if (isset($mz[$t])) return $mz[$t]; foreach ($mz as $k => $i) if (str_starts_with($k, $t)) return $i; return null; };
    $chi = 'importazione registro M015'; $n = 0; $nc = 0;
    foreach (json_decode(file_get_contents($f), true) as $a) {
        $tipo = (int)($T[$a['tipo'] === 'catena' ? 'catena' : 'tessuto'] ?? 0); if (!$tipo) continue;
        $ult = end($a['controlli']) ?: null; $mezzo = $ult ? $trova((string)$ult['mezzo']) : null;
        $S = ['tipo_id' => $tipo, 'wll_kg' => $a['wll'], 'lunghezza_m' => $a['lunghezza'], 'colore' => (string)$a['colore'], 'bracci' => $a['tipo'] === 'catena' ? null : 1];
        $t = ['nome' => $a['tipo'] === 'catena' ? 'Braca di catena' : 'Braca in tessuto'];
        $note = trim($a['note'] . ($a['note'] ? '. ' : '') . "Dal registro Excel M015, ID {$a['id']}.");
        $cod = sprintf('AS-%04d', ++$n);
        $pdo->prepare("INSERT INTO attrezzature (azienda_id, codice, descrizione, matricola, tipo, note, attivo, stato, data_acquisto, aggiornato, aggiornato_da, creato, creato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?, UTC_TIMESTAMP(), ?)")
            ->execute([$az, $cod, sol_descrizione($t, $S), (string)$a['matricola'], $t['nome'], $note, $a['dismesso'] ? 0 : 1, $a['dismesso'] ? 'non_in_forza' : 'in_forza', $a['acquisto'], $chi, $chi]);
        $id = (int)$pdo->lastInsertId();
        $stato = $a['dismesso'] ? 'dismesso' : ($ult && $ult['esito'] === 'non_idoneo' ? 'fuori_servizio' : 'in_servizio');
        $pdo->prepare('INSERT INTO sol_accessori (attrezzatura_id, tipo_id, wll_kg, lunghezza_m, colore, bracci, norma, magazzino_id, mezzo_id, messa_servizio, stato, dismesso_il, motivo, vecchio_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$id, $tipo, $a['wll'], $a['lunghezza'], (string)$a['colore'], $S['bracci'], SOL_TIPI_BASE[$a['tipo'] === 'catena' ? 'BC' : 'BT'][2], $mag, $mezzo, $a['acquisto'] ?: ($a['controlli'][0]['data'] ?? null), $stato,
                $a['dismesso'] ? ($ult['data'] ?? null) : null, $a['dismesso'] ? 'Registro delle dismesse M015_002' . ($ult && $ult['note'] ? ': ' . $ult['note'] : '') : '', $a['id']]);
        foreach ($a['controlli'] as $c) {
            $R = array_map(fn($r) => ['t' => $r[0], 'g' => preg_match('/\(mm\)/', $r[0]) ? 'mis' : 'sn', 'v' => preg_match('/\(mm\)/', $r[0]) ? (float)preg_replace('/[^0-9.,]/', '', str_replace(',', '.', $r[1])) : (stripos($r[1], 'SI') === 0 ? 'si' : 'no'), 'nota' => $r[1]], $c['risposte']);
            $pdo->prepare("INSERT INTO sol_controlli (azienda_id, attrezzatura_id, data, tipo, esito, luogo, mezzo_id, verificatore_id, verificatore, colore, risposte, note, fonte, creato_da) VALUES (?, ?, ?, 'periodico', ?, ?, ?, ?, ?, ?, ?, ?, 'import', ?)")
                ->execute([$az, $id, $c['data'], $c['esito'], mb_substr($c['luogo'], 0, 120), $trova((string)$c['mezzo']), $c['verificatore'] === 'Valeria Monti' ? $ver : null, mb_substr($c['verificatore'], 0, 120),
                    mb_substr($c['colore'], 0, 10), json_encode($R, JSON_UNESCAPED_UNICODE), trim("Stato nel registro: {$c['statoRegistro']}. " . ($c['note'] === 'nessuna' ? '' : $c['note'])), $chi]);
            $cid = (int)$pdo->lastInsertId(); $nc++;
        }
        if ($ult && !$a['dismesso'] && $ult['esito'] !== 'idoneo') {
            $tagli = (bool)array_filter($ult['risposte'], fn($r) => stripos($r[0], 'tagli') !== false && stripos($r[1], 'SI') === 0);
            $pdo->prepare("INSERT INTO azioni_correttive (azienda_id, origine, attrezzatura_id, controllo_id, tipo, descrizione, scadenza, stato, creato, creato_da) VALUES (?, 'sollevamento', ?, ?, 'ricontrollo', ?, ?, 'aperta', UTC_TIMESTAMP(), ?)")
                ->execute([$az, $id, $cid, $tagli ? "Nel registro era «discreto» con tagli: con i criteri della P15.I01 rev. 01 la braca con tagli è NON IDONEA. Ricontrollarla subito e, se i tagli ci sono, metterla fuori servizio. {$ult['note']}"
                    : "Nel registro era «discreto» (da attenzionare): ricontrollo ravvicinato. {$ult['note']}", gmdate('Y-m-d'), $chi]);
        }
    }
    $pdo->prepare("INSERT INTO impostazioni (chiave, valore) VALUES ('sol_import_m015', ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)")->execute([gmdate('Y-m-d H:i') . " azienda $az: $n accessori, $nc controlli"]);
    $pdo->prepare("INSERT INTO registro (utente, azione, dettaglio) VALUES ('sistema', 'sol_import_m015', ?)")->execute(["$n accessori, $nc controlli dal registro M015 (azienda $az)"]);
}
/** Una volta: P15.000 e P15.I01 rev. 01 nella gestione documentale della divisione Strade (categoria «Sistema qualità → Procedure e istruzioni»). */
function sol_archivia_procedure(PDO $pdo): void
{
    $F = ['P15.000_Procedura_Accessori_Sollevamento_rev.01.docx' => 'P15.000 Procedura per la gestione degli accessori di sollevamento · rev. 01',
          'P15.I01_Controllo_periodico_accessori_sollevamento_rev.01.docx' => 'P15.I01 Istruzione operativa per il controllo periodico degli accessori di sollevamento · rev. 01'];
    if (impostazione('sol_archivio_p15', '') !== '') return;
    $x = $pdo->query("SELECT azienda_id FROM mezzi WHERE REPLACE(targa, ' ', '') = 'HA804SE' LIMIT 1")->fetchColumn(); if (!$x) return;
    $az = (int)$x; $div = divisione_di($az, 'strade'); if (!$div) return;
    $cat = function (string $nome, ?int $padre) use ($pdo, $div): int {
        $st = $pdo->prepare('SELECT id FROM doc_categorie WHERE divisione_id = ? AND nome = ? AND ' . ($padre ? 'padre_id = ' . $padre : 'padre_id IS NULL')); $st->execute([$div, $nome]);
        if ($i = (int)$st->fetchColumn()) return $i;
        $o = (int)$pdo->query("SELECT COALESCE(MAX(ordine), 0) + 1 FROM doc_categorie WHERE divisione_id = $div AND " . ($padre ? "padre_id = $padre" : 'padre_id IS NULL'))->fetchColumn();
        $pdo->prepare("INSERT INTO doc_categorie (nome, padre_id, ordine, attivo, in_app, divisione_id, ambito, creato_da) VALUES (?, ?, ?, 1, 0, ?, 'archivio', 'sistema')")->execute([$nome, $padre, $o, $div]);
        return (int)$pdo->lastInsertId();
    };
    $c = $cat('Procedure e istruzioni', $cat('Sistema qualità', null)); $n = 0;
    foreach ($F as $nome => $desc) {
        $src = __DIR__ . '/modelli/' . $nome; if (!is_file($src)) continue;
        $file = gmdate('Y') . '/' . bin2hex(random_bytes(16)) . '.dat'; @mkdir(cartella_allegati() . '/' . gmdate('Y'), 0775, true);
        if (!@copy($src, cartella_allegati() . '/' . $file)) continue;
        $pdo->prepare("INSERT INTO allegati (tipo, ref_id, nome, file, mime, dimensione, caricato_da, categoria_id, descrizione, data_doc, azienda_id, divisione_id) VALUES ('documento', 0, ?, ?, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', ?, 'sistema', ?, ?, '2026-12-07', ?, ?)")
            ->execute([$nome, $file, filesize($src), $c, $desc, $az, $div]); $n++;
    }
    if ($n) $pdo->prepare("INSERT INTO impostazioni (chiave, valore) VALUES ('sol_archivio_p15', ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)")->execute([gmdate('Y-m-d H:i') . " $n documenti"]);
}

/* ---------------- API del gestionale ---------------- */
function sol_api(string $a): void
{
    $az = AZ();
    switch ($a) {
        case 'sol_dati':
            $u = str_richiedi('str_sollevamento');
            json_out(['accessori' => sol_elenco($az), 'tipi' => sol_tipi($az), 'cfg' => sol_cfg($az), 'modifica' => puo($u, 'str_sollevamento', 'M'),
                'magazzini' => db()->query("SELECT id, nome FROM str_magazzini WHERE azienda_id = $az AND attivo = 1 ORDER BY centrale DESC, nome")->fetchAll(),
                'mezzi' => array_map(fn($m) => ['id' => (int)$m['id'], 'nome' => $m['t'] . ($m['descrizione'] ? ' · ' . mb_substr($m['descrizione'], 0, 40) : '')], db()->query("SELECT id, COALESCE(NULLIF(targa, ''), codice) t, descrizione FROM mezzi WHERE azienda_id = $az AND attivo = 1 AND stato <> 'non_in_forza' ORDER BY t")->fetchAll()),
                'aree' => db()->query('SELECT id, nome FROM aree WHERE attivo = 1 AND divisione_id = ' . (int)divisione_di($az, 'strade') . ' ORDER BY nome')->fetchAll(),
                'verificatori' => sol_verificatori($az), 'esiti' => SOL_ESITI, 'tipiControllo' => SOL_TIPI_CONTROLLO, 'famiglie' => SOL_FAMIGLIE, 'nominali' => SOL_NOMINALI, 'tipiAzione' => SOL_AZIONI,
                'noteOperative' => SOL_NOTE_OPERATIVE, 'azioniAperte' => (int)db()->query("SELECT COUNT(*) FROM azioni_correttive WHERE azienda_id = $az AND origine = 'sollevamento' AND stato = 'aperta'")->fetchColumn()]);
        case 'sol_scheda':
            str_richiedi('str_sollevamento'); $id = (int)($_GET['id'] ?? 0); $L = sol_elenco($az, $id); if (!$L) errore('Accessorio non trovato.', 404);
            json_out(['accessorio' => $L[0], 'controlli' => sol_controlli($az, 'c.attrezzatura_id = ?', [$id]), 'azioni' => sol_azioni($az, "y.attrezzatura_id = $id")]);
        case 'sol_controlli':
            str_richiedi('str_sollevamento'); $dal = data_iso($_GET['dal'] ?? '', 'Dal') ?: date('Y-01-01'); $al = data_iso($_GET['al'] ?? '', 'Al') ?: gmdate('Y-m-d');
            json_out(['controlli' => sol_controlli($az, 'c.data BETWEEN ? AND ?', [$dal, $al])]);
        case 'sol_azioni':
            str_richiedi('str_sollevamento'); json_out(['azioni' => sol_azioni($az, ($_GET['stato'] ?? 'aperta') === 'tutte' ? '1=1' : "y.stato = 'aperta'")]);
        case 'sol_registro':
            str_richiedi('str_sollevamento'); json_out(['righe' => sol_registro($az, !empty($_GET['dismessi'])), 'azienda' => (string)db()->query("SELECT nome FROM aziende WHERE id = $az")->fetchColumn()]);
        case 'sol_salva':
            $u = str_richiedi('str_sollevamento', 'M'); $in = input(); $pdo = db(); $pdo->beginTransaction(); $id = sol_salva($az, $in, $u['username']); $pdo->commit();
            registra('sol_salva', "accessorio $id"); json_out(['ok' => true, 'id' => $id]);
        case 'sol_dismetti':
            $u = str_richiedi('str_sollevamento', 'M'); $in = input(); $si = empty($in['annulla']);
            sol_dismetti($az, (int)($in['id'] ?? 0), $si, $si ? (data_iso($in['data'] ?? '', 'Data') ?: gmdate('Y-m-d')) : '', $si ? testo($in['motivo'] ?? '', 255, true, 'Motivo') : '', $u['username']);
            registra('sol_dismetti', (int)($in['id'] ?? 0) . ($si ? '' : ' annullata')); json_out(['ok' => true]);
        case 'sol_elimina':
            $u = str_richiedi('str_sollevamento', 'M'); $id = (int)(input()['id'] ?? 0);
            if (!db()->query("SELECT 1 FROM attrezzature a JOIN sol_accessori s ON s.attrezzatura_id = a.id WHERE a.id = $id AND a.azienda_id = $az")->fetch()) errore('Accessorio non trovato.', 404);
            if (db()->query("SELECT COUNT(*) FROM sol_controlli WHERE attrezzatura_id = $id")->fetchColumn()) errore('L\'accessorio ha dei controlli registrati: non si elimina, si dismette.');
            elimina_allegati('sol_doc', $id); db()->exec("DELETE FROM attrezzature WHERE id = $id"); registra('sol_elimina', (string)$id); json_out(['ok' => true]);
        case 'sol_controllo':
            $u = str_richiedi('str_sollevamento', 'M'); $in = json_decode((string)($_POST['dati'] ?? ''), true); if (!is_array($in)) $in = input();
            json_out(['ok' => true] + sol_controllo_salva($az, $in, $_FILES['foto'] ?? null, $u['username'], 'gestionale'));
        case 'sol_controllo_elimina':
            $u = str_richiedi('str_sollevamento', 'M'); $id = (int)(input()['id'] ?? 0); $c = db()->query("SELECT * FROM sol_controlli WHERE id = $id AND azienda_id = $az")->fetch(); if (!$c) errore('Controllo non trovato.', 404);
            if ($c['fonte'] === 'import') errore('I controlli importati dal registro non si eliminano.');
            $pdo = db(); $pdo->beginTransaction(); elimina_allegati('sol_controllo', $id); $pdo->exec("DELETE FROM azioni_correttive WHERE controllo_id = $id AND stato = 'aperta'"); $pdo->exec("DELETE FROM sol_controlli WHERE id = $id");
            $e = $pdo->query("SELECT esito FROM sol_controlli WHERE attrezzatura_id = {$c['attrezzatura_id']} ORDER BY data DESC, id DESC LIMIT 1")->fetchColumn();
            $pdo->exec("UPDATE sol_accessori SET stato = '" . ($e === 'non_idoneo' ? 'fuori_servizio' : 'in_servizio') . "' WHERE attrezzatura_id = {$c['attrezzatura_id']} AND stato <> 'dismesso'");
            $pdo->commit(); registra('sol_controllo_elimina', "$id"); json_out(['ok' => true]);
        case 'sol_azione_salva':
            $u = str_richiedi('str_sollevamento', 'M'); $in = input(); $id = (int)($in['id'] ?? 0);
            $tipo = isset(SOL_AZIONI[$in['tipo'] ?? '']) ? $in['tipo'] : 'altro'; $st = ($in['stato'] ?? '') === 'chiusa' ? 'chiusa' : 'aperta';
            $esito = testo($in['esito'] ?? '', 2000, false, 'Esito'); if ($st === 'chiusa' && $esito === '') errore('Per chiudere l\'azione scrivi l\'esito (cosa è stato fatto).');
            $V = [$tipo, testo($in['testo'] ?? '', 4000, true, 'Descrizione'), data_iso($in['scadenza'] ?? '', 'Scadenza'), $esito, $st];
            if ($id) {
                if (!db()->query("SELECT 1 FROM azioni_correttive WHERE id = $id AND azienda_id = $az AND origine = 'sollevamento'")->fetch()) errore('Azione non trovata.', 404);
                if (!empty($in['elimina'])) { db()->exec("DELETE FROM azioni_correttive WHERE id = $id"); registra('sol_azione_elimina', "$id"); json_out(['ok' => true]); }
                db()->prepare("UPDATE azioni_correttive SET tipo = ?, descrizione = ?, scadenza = ?, esito = ?, stato = ?, chiuso = IF(? = 'chiusa', COALESCE(chiuso, UTC_TIMESTAMP()), NULL), chiuso_da = IF(? = 'chiusa', ?, '') WHERE id = ?")
                    ->execute(array_merge($V, [$st, $st, $u['username'], $id]));
            } else {
                $acc = (int)($in['accessorioId'] ?? 0); if (!db()->query("SELECT 1 FROM sol_accessori s JOIN attrezzature a ON a.id = s.attrezzatura_id WHERE a.id = $acc AND a.azienda_id = $az")->fetch()) errore('Accessorio non trovato.');
                db()->prepare("INSERT INTO azioni_correttive (azienda_id, origine, attrezzatura_id, tipo, descrizione, scadenza, esito, stato, chiuso, chiuso_da, creato, creato_da) VALUES (?, 'sollevamento', ?, ?, ?, ?, ?, ?, IF(? = 'chiusa', UTC_TIMESTAMP(), NULL), IF(? = 'chiusa', ?, ''), UTC_TIMESTAMP(), ?)")
                    ->execute(array_merge([$az, $acc], $V, [$st, $st, $u['username'], $u['username']]));
                $id = (int)db()->lastInsertId();
            }
            registra('sol_azione', "$id $st"); json_out(['ok' => true, 'id' => $id]);
        case 'sol_tipo_salva':
            $u = str_richiedi('str_sollevamento', 'M'); $in = input(); $id = (int)($in['id'] ?? 0);
            $fam = isset(SOL_FAMIGLIE[$in['famiglia'] ?? '']) ? $in['famiglia'] : 'altro'; $D = [];
            foreach ((array)($in['domande'] ?? []) as $d) { $t = testo($d['t'] ?? '', 200, false, 'Domanda'); if ($t === '') continue;
                if (($d['g'] ?? 'sn') === 'mis') { $x = ['t' => $t, 'g' => 'mis', 'k' => preg_replace('/[^a-z0-9]/', '', strtolower((string)($d['k'] ?? ''))) ?: 'm' . count($D)];
                    if (isset(SOL_NOMINALI[$d['rif'] ?? ''])) $x['rif'] = $d['rif'];
                    foreach (['min', 'max'] as $k) if (isset($d[$k]) && $d[$k] !== '' && is_numeric($d[$k])) $x[$k] = (float)$d[$k];
                    if (!empty($d['con'])) $x['con'] = preg_replace('/[^a-z0-9]/', '', strtolower((string)$d['con']));
                    $D[] = $x; }
                else $D[] = ['t' => $t] + (($d['e'] ?? '') === 'sc' ? ['e' => 'sc'] : []); }
            if (!$D) errore('La checklist deve avere almeno una domanda.');
            $V = [testo($in['nome'] ?? '', 80, true, 'Nome'), $fam, testo($in['norma'] ?? '', 80, false, 'Norma'), max(1, min(12, (int)($in['periodicita'] ?? 3))), json_encode($D, JSON_UNESCAPED_UNICODE), (int)($in['ordine'] ?? 0), empty($in['attivo']) ? 0 : 1];
            if ($id) { if (!db()->query("SELECT 1 FROM sol_tipi WHERE id = $id AND azienda_id = $az")->fetch()) errore('Tipo non trovato.', 404);
                db()->prepare('UPDATE sol_tipi SET nome = ?, famiglia = ?, norma = ?, periodicita_mesi = ?, domande = ?, ordine = ?, attivo = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute(array_merge($V, [$u['username'], $id])); }
            else { $cod = strtoupper(testo($in['codice'] ?? '', 10, true, 'Codice'));
                $st = db()->prepare('SELECT 1 FROM sol_tipi WHERE azienda_id = ? AND codice = ?'); $st->execute([$az, $cod]); if ($st->fetch()) errore("Il codice $cod è già usato.");
                db()->prepare('INSERT INTO sol_tipi (azienda_id, codice, nome, famiglia, norma, periodicita_mesi, domande, ordine, attivo, creato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute(array_merge([$az, $cod], $V, [$u['username']])); $id = (int)db()->lastInsertId(); }
            registra('sol_tipo', "$id"); json_out(['ok' => true, 'id' => $id]);
        case 'sol_tipo_base':
            // checklist di base della famiglia (per ripartire dai criteri della P15.I01)
            str_richiedi('str_sollevamento', 'M'); $f = (string)($_GET['famiglia'] ?? ''); json_out(['domande' => SOL_DOMANDE_BASE[$f] ?? SOL_DOMANDE_BASE['altro']]);
        case 'sol_cfg_salva':
            $u = str_richiedi('str_sollevamento', 'M'); $in = input(); $col = [];
            foreach (SOL_COLORI_TRIMESTRE as $q => $c) $col[$q] = mb_substr(trim((string)($in['colori'][$q] ?? $in['colori'][(string)$q] ?? $c)), 0, 10) ?: $c;
            $c = ['preavviso' => max(0, min(90, (int)($in['preavviso'] ?? 15))), 'colori' => $col];
            db()->prepare('INSERT INTO impostazioni (chiave, valore) VALUES (?, ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)')->execute(["sol_cfg_$az", json_encode($c, JSON_UNESCAPED_UNICODE)]);
            registra('sol_cfg', json_encode($c)); json_out(['ok' => true]);
    }
}
/** Chi può fare i controlli: le persone con la nomina di persona competente (PCS) in corso, poi gli altri dipendenti in forza. */
function sol_verificatori(int $az): array
{
    $N = db()->query("SELECT DISTINCT n.dipendente_id FROM nomine n JOIN nomine_tipi t ON t.id = n.tipo_id WHERE n.azienda_id = $az AND t.codice = 'PCS' AND n.dipendente_id IS NOT NULL AND n.cessata_il IS NULL AND (n.scadenza IS NULL OR n.scadenza >= CURDATE())")->fetchAll(PDO::FETCH_COLUMN);
    $N = array_flip(array_map('intval', $N));
    $L = array_map(fn($d) => ['id' => (int)$d['id'], 'nome' => trim($d['cognome'] . ' ' . $d['nome']), 'competente' => isset($N[(int)$d['id']]) ? 1 : 0],
        db()->query("SELECT id, cognome, nome FROM v_dipendenti_strade WHERE azienda_id = $az AND stato = 'in_forza' ORDER BY cognome, nome")->fetchAll());
    usort($L, fn($a, $b) => $b['competente'] <=> $a['competente'] ?: strcmp($a['nome'], $b['nome']));
    return $L;
}

/* ---------------- app ---------------- */
/** Accessori per l'app (anche senza rete): codice, descrizione, tipo, stato, prossimo controllo; tipi con la checklist; mezzi. */
function sol_app_dati(array $d): array
{
    $az = (int)$d['azienda_id'];
    $L = array_values(array_filter(sol_elenco($az), fn($a) => $a['stato'] !== 'dismesso'));
    return ['il' => gmdate('c'), 'accessori' => array_map(fn($a) => ['id' => $a['id'], 'codice' => $a['codice'], 'descrizione' => $a['descrizione'], 'matricola' => $a['matricola'], 'tipoId' => $a['tipoId'],
            'stato' => $a['stato'], 'ultimo' => $a['ultimo'], 'ultimoEsito' => $a['ultimoEsito'], 'prossimo' => $a['prossimo'], 'scaduto' => $a['scaduto'], 'mezzoId' => $a['mezzoId'], 'mezzo' => $a['mezzo'], 'magazzino' => $a['magazzino']]
            + array_intersect_key($a, SOL_NOMINALI), $L),
        'tipi' => array_map(fn($t) => array_intersect_key($t, array_flip(['id', 'nome', 'famiglia', 'domande'])), sol_tipi($az, false)),
        'esiti' => SOL_ESITI, 'colore' => sol_colore($az, gmdate('Y-m-d'))];
}
