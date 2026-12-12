<?php
/**
 * Motore dei documenti (divisione stradale): tipi di documento configurabili (ciclo attivo, passivo, magazzino, interno),
 * testa e righe, evasione riga per riga con quantità residue (da un documento o da una RdA), causali di magazzino che generano
 * i movimenti (str_movimenti, doc_tipo 'md') alla conferma. I magazzini hanno area principale e aree secondarie, il magazzino
 * centrale e i magazzinieri di riferimento.
 */
declare(strict_types=1);

const MD_CICLI = ['attivo' => 'Ciclo attivo (clienti)', 'passivo' => 'Ciclo passivo (fornitori)', 'magazzino' => 'Magazzino', 'interno' => 'Richieste interne'];
const MD_STATI = ['in_autorizzazione' => 'In autorizzazione', 'autorizzato' => 'Autorizzato', 'rifiutato' => 'Rifiutato', 'bozza' => 'Bozza', 'confermato' => 'Da evadere', 'parziale' => 'Evaso in parte', 'evaso' => 'Evaso', 'chiuso' => 'Chiuso', 'annullato' => 'Annullato'];
const MD_LUOGHI = ['' => '—', 'magazzino' => 'Magazzino', 'mezzo' => 'Mezzo / furgone', 'cantiere' => 'Cantiere', 'esterno' => 'Esterno (fornitore / cliente)'];
/** v217: tipi del motore usati nel Facility (senza magazzino): ordine al fornitore (da RdA autorizzata), DDT e fattura del fornitore, fattura al cliente. */
const MD_TIPI_FACILITY = ['OF', 'DF', 'FF', 'FT', 'VI', 'VF', 'VA', 'VC', 'VE', 'NC', 'FA', 'FP', 'FC', 'FR', 'F7', 'F8', 'NF', 'NR', 'N8'];
/**
 * v326: tipi delle fatture, gli stessi di Project (solo fatture di vendita e di acquisto): [codice, nome, ciclo, fiscale (fattura | nota), evadibile da, ordine].
 * «da FT» / «da FF» = evadibile dagli stessi documenti delle vecchie FT / FF. FT e FF restano per i documenti già fatti ma non si usano più.
 */
const MD_TIPI_FATTURE = [
    ['VI', 'Fattura immediata', 'attivo', 'fattura', 'da FT senza DDT', 30],
    ['VF', 'Fattura differita (da DDT)', 'attivo', 'fattura', 'DDT', 31],
    ['VA', 'Fattura di acconto', 'attivo', 'fattura', '', 32],
    ['VC', 'Fattura di vendita di un cespite', 'attivo', 'fattura', '', 33],
    ['VE', 'Fattura a cliente da emettere', 'attivo', 'fattura', '', 34],
    ['NC', 'Nota di credito a cliente', 'attivo', 'nota', '', 35],
    ['FA', 'Fattura di acquisto', 'passivo', 'fattura', 'da FF', 60],
    ['FP', 'Fattura di professionista', 'passivo', 'fattura', 'da FF', 61],
    ['FC', 'Fattura di acquisto di un cespite', 'passivo', 'fattura', 'da FF', 62],
    ['FR', 'Fattura di acquisto da ricevere', 'passivo', 'fattura', '', 63],
    ['F7', 'Fattura di acquisto di servizi dall\'estero', 'passivo', 'fattura', 'da FF', 64],
    ['F8', 'Fattura di acquisto intracomunitaria di merci', 'passivo', 'fattura', 'da FF', 65],
    ['NF', 'Nota di credito di fornitore', 'passivo', 'nota', '', 66],
    ['NR', 'Nota di credito da ricevere', 'passivo', 'nota', '', 67],
    ['N8', 'Nota di credito intracomunitaria di merci', 'passivo', 'nota', '', 68],
];
/** Famiglia del tipo nelle query (alias t di md_tipi): FT per le fatture e note a cliente, FF per quelle dei fornitori, altrimenti il codice. */
const MD_FAM_SQL = "IF(t.fiscale <> '', IF(t.ciclo = 'attivo', 'FT', 'FF'), t.codice)";
/** Tipi delle fatture dell'azienda (creati se mancano) e vecchi FT e FF non più usabili per i nuovi documenti. */
function md_fatture_tipi(int $az): void
{
    $pdo = db(); if (!colonna_esiste('md_tipi', 'fiscale')) return;
    $ev = []; foreach ($pdo->query("SELECT codice, evadibile_da FROM md_tipi WHERE azienda_id = $az AND codice IN ('FT', 'FF')") as $r) $ev[$r['codice']] = $r['evadibile_da'];
    $base = []; foreach (MD_TIPI_BASE as $t) $base[$t[0]] = $t[6] . ($t[0] === 'FF' ? ',RP,CP' : '');
    $ins = $pdo->prepare('INSERT IGNORE INTO md_tipi (azienda_id, codice, nome, ciclo, intestatario, causali, valorizzato, evadibile_da, ordine, destinazione, fiscale) VALUES (?, ?, ?, ?, ?, \'\', 1, ?, ?, \'\', ?)');
    foreach (MD_TIPI_FATTURE as [$c, $n, $ci, $fi, $da, $o]) {
        $e = $da === 'da FF' ? ($ev['FF'] ?? $base['FF']) : ($da === 'da FT senza DDT' ? implode(',', array_diff(explode(',', $ev['FT'] ?? $base['FT']), ['DDT'])) : $da);
        $ins->execute([$az, $c, $n, $ci, $ci === 'attivo' ? 'cliente' : 'fornitore', trim($e, ','), $o, $fi]);
    }
    $pdo->exec("UPDATE md_tipi SET fiscale = 'fattura', attivo = 0 WHERE azienda_id = $az AND codice IN ('FT', 'FF') AND (fiscale = '' OR attivo = 1)");
}
/** Schema 197: colonna «fiscale» dei tipi (fattura o nota) e tipi delle fatture di Project in ogni azienda. */
function md_197(PDO $pdo): void
{
    if (!colonna_esiste('md_tipi', 'fiscale')) $pdo->exec("ALTER TABLE md_tipi ADD fiscale ENUM('', 'fattura', 'nota') NOT NULL DEFAULT '' AFTER ciclo,
        ADD CONSTRAINT ck_mdt_fisc CHECK (fiscale = '' OR ciclo IN ('attivo', 'passivo'))");
    foreach ($pdo->query('SELECT id FROM aziende')->fetchAll(PDO::FETCH_COLUMN) as $az) md_fatture_tipi((int)$az);
}
/** Tipo e famiglia di un codice di tipo dell'azienda: ['fiscale' => '', 'ciclo' => …, 'fam' => 'FT' | 'FF' | codice]. */
function md_fam(int $az, string $cod): array
{
    static $C = []; $k = "$az|$cod"; if (isset($C[$k])) return $C[$k];
    $st = db()->prepare('SELECT ciclo, fiscale FROM md_tipi WHERE azienda_id = ? AND codice = ?'); $st->execute([$az, $cod]); $t = $st->fetch() ?: ['ciclo' => '', 'fiscale' => ''];
    return $C[$k] = ['ciclo' => $t['ciclo'], 'fiscale' => $t['fiscale'], 'fam' => $t['fiscale'] !== '' ? ($t['ciclo'] === 'attivo' ? 'FT' : 'FF') : $cod];
}
/**
 * Tipo di fattura proposto quando il programma chiede «FT» o «FF» (tipi non più usati): VF dal DDT, altrimenti VI;
 * FP se il fornitore ha la ritenuta d'acconto nei dati amministrativi, altrimenti FA. Gli altri codici restano.
 */
function md_tipo_fattura(int $az, string $cod, ?int $fornitore = null, bool $daDdt = false): string
{
    if (!colonna_esiste('md_tipi', 'fiscale')) return $cod;
    if ($cod === 'FT') return $daDdt ? 'VF' : 'VI';
    if ($cod === 'FF') {
        $rit = $fornitore ? (int)db()->query('SELECT ritenuta FROM fornitori_amm WHERE fornitore_id = ' . (int)$fornitore)->fetchColumn() : 0;
        return $rit ? 'FP' : 'FA';
    }
    return $cod;
}
/**
 * Schema 199: evasione libera come parametro del tipo (da quali tipi di origine si genera con righe diverse e totali per gruppo uguali; prima solo SAL → FT),
 * note di credito legate alla fattura stornata (testata e righe), senza cambiare lo stato della fattura.
 */
function md_199(PDO $pdo): void
{
    if (!colonna_esiste('md_tipi', 'evasione_libera')) { $pdo->exec("ALTER TABLE md_tipi ADD evasione_libera VARCHAR(100) NOT NULL DEFAULT '' AFTER evadibile_da");
        $pdo->exec("UPDATE md_tipi SET evasione_libera = 'SAL' WHERE codice IN ('VI', 'FT')"); }
    if (!colonna_esiste('md_teste', 'storno_di_id')) $pdo->exec('ALTER TABLE md_teste ADD storno_di_id INT NULL, ADD KEY k_mdt_storno (storno_di_id), ADD CONSTRAINT fk_mdt_storno FOREIGN KEY (storno_di_id) REFERENCES md_teste(id)');
    if (!colonna_esiste('md_righe', 'storno_riga_id')) $pdo->exec('ALTER TABLE md_righe ADD storno_riga_id INT NULL, ADD KEY k_mdr_storno (storno_riga_id), ADD CONSTRAINT fk_mdr_storno FOREIGN KEY (storno_riga_id) REFERENCES md_righe(id)');
}
/** Importo già stornato di ogni riga della fattura (note confermate, non annullate; esclusa la nota $tranne). */
function md_stornato(int $fatt, int $tranne = 0): array
{
    $o = []; foreach (db()->query("SELECT r.storno_riga_id k, SUM(r.importo) i FROM md_righe r JOIN md_teste h ON h.id = r.testa_id JOIN md_righe o ON o.id = r.storno_riga_id
        WHERE o.testa_id = $fatt AND h.id <> $tranne AND h.stato NOT IN ('bozza', 'annullato') GROUP BY r.storno_riga_id") as $r) $o[(int)$r['k']] = (float)$r['i'];
    return $o;
}
/**
 * Nota di credito che storna una fattura: bozza del tipo nota dello stesso ciclo (NC per i clienti, NF per i fornitori) con le righe della fattura ancora da stornare
 * ($righe: [rigaId => importo] per uno storno parziale; vuoto = tutto il residuo), legata alla fattura e riga per riga. Stessi cantieri e voci di analitica.
 */
function md_storna(int $az, int $fatt, array $righe, string $chi, ?string $data = null, string $tipoNota = '', string $rif = ''): int
{
    $h = db()->query("SELECT h.*, t.codice tc, t.ciclo, t.fiscale FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id WHERE h.id = $fatt AND h.azienda_id = $az")->fetch();
    if (!$h) errore('Fattura non trovata.', 404);
    if ($h['fiscale'] !== 'fattura') errore('Si storna solo una fattura (non una nota di credito o un altro documento).');
    if (in_array($h['stato'], ['bozza', 'annullato'], true)) errore('Si storna solo una fattura confermata.');
    $tipoNota = $tipoNota ?: ($h['ciclo'] === 'attivo' ? 'NC' : 'NF'); $tn = md_tipo($az, $tipoNota);
    if ($tn['fiscale'] !== 'nota' || $tn['ciclo'] !== $h['ciclo'] || !(int)$tn['attivo']) errore('Tipo di nota di credito non valido per questa fattura.');
    $gia = md_stornato($fatt); $R = []; $map = [];
    foreach (db()->query("SELECT * FROM md_righe WHERE testa_id = $fatt ORDER BY ordine, id")->fetchAll() as $r) {
        if ($r['importo'] === null) continue; $res = round((float)$r['importo'] - ($gia[(int)$r['id']] ?? 0), 2);
        $imp = $righe ? round((float)($righe[(int)$r['id']] ?? 0), 2) : $res; if (abs($imp) < 0.005) continue;
        if ($imp > $res + 0.005) errore('La riga «' . mb_substr((string)$r['descrizione'], 0, 60) . '» ha ancora ' . number_format($res, 2, ',', '.') . ' € da stornare.');
        $tot = abs($imp - (float)$r['importo']) < 0.005;   // storno totale della riga: stesse quantità e prezzo; parziale: 1 × importo
        $R[] = ['articolo_id' => $r['articolo_id'], 'voce_id' => $r['voce_id'], 'descrizione' => 'Storno: ' . $r['descrizione'], 'um' => $tot ? $r['um'] : '', 'quantita' => $tot ? (float)$r['quantita'] : 1,
            'prezzo' => $tot ? $r['prezzo'] : $imp, 'sconto' => $tot ? $r['sconto'] : null, 'iva' => $r['iva'], 'cantiere_id' => $r['cantiere_id'], 'note' => '', 'voce_spesa_id' => $r['voce_spesa_id'], 'centro_costo_id' => $r['centro_costo_id'],
            'pdc_id' => $r['pdc_id'], 'an_vds_id' => $r['an_vds_id'] ?? null, 'an_cdc_id' => $r['an_cdc_id'] ?? null, 'data_inizio' => $r['data_inizio'], 'data_fine' => $r['data_fine']];
        $map[] = (int)$r['id'];
    }
    if (!$R) errore('Non resta niente da stornare in questa fattura.');
    $id = md_crea($az, $tipoNota, ['data' => $data ?: pr_oggi(), 'cliente_id' => $h['cliente_id'], 'fornitore_id' => $h['fornitore_id'], 'cantiere_id' => $h['cantiere_id'], 'aq_id' => $h['aq_id'], 'att_id' => $h['att_id'],
        'riferimento' => mb_substr($rif !== '' ? $rif : $h['tc'] . ' ' . $h['anno'] . '/' . $h['numero'], 0, 80), 'note' => '', 'stato' => 'bozza'], $R, $chi);
    db()->prepare('UPDATE md_teste SET storno_di_id = ?, divisione_id = ? WHERE id = ?')->execute([$fatt, $h['divisione_id'], $id]);
    $ids = db()->query("SELECT id FROM md_righe WHERE testa_id = $id ORDER BY ordine, id")->fetchAll(PDO::FETCH_COLUMN);
    $up = db()->prepare('UPDATE md_righe SET storno_riga_id = ? WHERE id = ?'); foreach ($ids as $i => $rid) $up->execute([$map[$i], (int)$rid]);
    return $id;
}
/** Alla conferma di una nota: ogni riga legata non supera quanto resta da stornare della riga della fattura. */
function md_storno_controlla(int $id): void
{
    $f = (int)db()->query("SELECT storno_di_id FROM md_teste WHERE id = $id")->fetchColumn(); if (!$f) return;
    $gia = md_stornato($f, $id);
    foreach (db()->query("SELECT r.importo, r.storno_riga_id, o.importo oi, o.descrizione od FROM md_righe r JOIN md_righe o ON o.id = r.storno_riga_id WHERE r.testa_id = $id") as $r) {
        $res = round((float)$r['oi'] - ($gia[(int)$r['storno_riga_id']] ?? 0), 2);
        if ((float)$r['importo'] > $res + 0.005) errore('La riga stornata «' . mb_substr((string)$r['od'], 0, 60) . '» ha ancora ' . number_format($res, 2, ',', '.') . ' € da stornare.');
    }
}
/** Tipi del Facility dell'azienda (creati se mancano, con la definizione di base). */
function md_fac_tipi(int $az): void
{
    $ins = db()->prepare('INSERT IGNORE INTO md_tipi (azienda_id, codice, nome, ciclo, intestatario, causali, valorizzato, evadibile_da, ordine, destinazione) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    foreach (MD_TIPI_BASE as $t) if (in_array($t[0], MD_TIPI_FACILITY, true) && !in_array($t[0], ['FT', 'FF'], true)) $ins->execute([$az, $t[0], $t[1], $t[2], $t[3], $t[4], $t[5], $t[6] . ($t[0] === 'FF' ? ',RP,CP' : ''), $t[7], $t[8]]);
    md_fatture_tipi_se_mancano($az);
}
/** I tipi delle fatture si creano solo se ne manca qualcuno (una lettura a ogni apertura dei documenti). */
function md_fatture_tipi_se_mancano(int $az): void
{
    if (!colonna_esiste('md_tipi', 'fiscale')) return;
    if ((int)db()->query("SELECT COUNT(*) FROM md_tipi WHERE azienda_id = $az AND fiscale <> '' AND codice NOT IN ('FT', 'FF')")->fetchColumn() < count(MD_TIPI_FATTURE)) md_fatture_tipi($az);
}
/** v212: tipi che non si creano da «Nuovo documento» ma solo dal documento d'origine (indicato). */
const MD_SOLO_DA = ['OF' => "una richiesta d'acquisto autorizzata", 'CON' => 'la contabilità del cantiere', 'LIF' => 'Acquisti → Listini fornitori', 'RP' => 'Costi formazione e visite / Costi mezzi e attrezzature', 'CP' => 'Acquisti → Contratti passivi'];
const MD_INTEST = ['' => 'Nessuno', 'cliente' => 'Cliente', 'fornitore' => 'Fornitore'];
/** Causali di base: [codice, nome, da, a] */
const MD_CAUSALI_BASE = [
    ['TRF_FURG', 'Scarico magazzino e carico furgone', 'magazzino', 'mezzo'],
    ['RESO_FURG', 'Reso dal furgone al magazzino', 'mezzo', 'magazzino'],
    ['CAR_FORN', 'Carico di magazzino da fornitore', 'esterno', 'magazzino'],
    ['CONS_CANT', 'Consegna diretta del fornitore al cantiere', 'esterno', 'cantiere'],
    ['SCAR_CANT', 'Scarico di magazzino al cantiere', 'magazzino', 'cantiere'],
    ['TRASF_MAG', 'Trasferimento tra magazzini', 'magazzino', 'magazzino'],
    ['VEND_CLI', 'Scarico di magazzino per vendita al cliente', 'magazzino', 'esterno'],
    ['RETT_PIU', 'Rettifica inventario in aumento', 'esterno', 'magazzino'],
    ['RETT_MENO', 'Rettifica inventario in diminuzione', 'magazzino', 'esterno'],
    ['CAR_MAG', 'Carico di magazzino (altro)', 'esterno', 'magazzino'],
    ['USO_CANT', 'Scarico del furgone al cantiere (materiale usato)', 'mezzo', 'cantiere'],
    ['USO_OFF', 'Ricambi montati in officina sul mezzo', 'magazzino', 'esterno'],   // v354
    ['RESO_FORN', 'Reso al fornitore dal magazzino', 'magazzino', 'esterno'],   // v304: non conformità
    ['RESO_FORN_K', 'Reso al fornitore dal cantiere', 'cantiere', 'esterno'],
    ['RETT_PIU_MZ', 'Rettifica inventario del furgone in aumento', 'esterno', 'mezzo'],   // v305: inventario dei furgoni
    ['RETT_MENO_MZ', 'Rettifica inventario del furgone in diminuzione', 'mezzo', 'esterno'],
];
/** Tipi di base: [codice, nome, ciclo, intestatario, causali ammesse (la prima è la proposta), valorizzato, evadibile da, ordine, destinazione proposta] */
const MD_TIPI_BASE = [
    ['OC', 'Ordine cliente', 'attivo', 'cliente', '', 1, '', 10, ''],
    ['DDT', 'DDT a cliente', 'attivo', 'cliente', 'VEND_CLI', 1, 'OC', 20, ''],
    ['CON', 'Contabilità', 'attivo', 'cliente', '', 1, '', 24, ''],
    ['SAL', 'Stato avanzamento lavori (SAL)', 'attivo', 'cliente', '', 1, 'CON', 26, ''],
    ['FT', 'Fattura a cliente', 'attivo', 'cliente', '', 1, 'OC,DDT,SAL', 30, ''],
    ['OF', 'Ordine a fornitore', 'passivo', 'fornitore', '', 1, 'RDA', 40, 'magazzino'],
    ['DF', 'DDT di fornitore', 'passivo', 'fornitore', 'CAR_FORN,CONS_CANT', 1, 'OF', 50, ''],
    ['RF', 'Reso a fornitore', 'passivo', 'fornitore', 'RESO_FORN,RESO_FORN_K', 0, '', 55, ''],
    ['FF', 'Fattura di fornitore', 'passivo', 'fornitore', '', 1, 'OF,DF', 60, ''],
    ['RM', 'Richiesta al magazzino', 'interno', '', '', 0, '', 70, 'mezzo'],
    ['LP', 'Lista di prelievo', 'magazzino', '', '', 0, 'RM,RDA', 80, 'mezzo'],
    ['SM', 'Scarico di magazzino (carico furgone)', 'magazzino', '', 'TRF_FURG,SCAR_CANT', 0, 'LP,RM', 90, 'mezzo'],
    ['CM', 'Carico di magazzino', 'magazzino', 'fornitore', 'CAR_MAG,RETT_PIU', 1, '', 100, ''],
    ['RS', 'Reso dal furgone', 'magazzino', '', 'RESO_FURG', 0, 'LR', 110, ''],
    ['SF', 'Scarico del furgone al cantiere', 'magazzino', '', 'USO_CANT', 0, '', 115, 'cantiere'],
    ['RO', 'Ricambi montati in officina', 'magazzino', '', 'USO_OFF', 0, '', 117, 'mezzo'],   // v354: dal magazzino della sede, sul mezzo lavorato (intervento d'officina)
    ['LR', 'Lista di rientro al magazzino', 'magazzino', '', '', 0, '', 116, 'magazzino'],
    ['TM', 'Trasferimento tra magazzini', 'magazzino', '', 'TRASF_MAG', 0, '', 120, ''],
    ['RI', 'Rettifica inventario', 'magazzino', '', 'RETT_MENO,RETT_PIU,RETT_MENO_MZ,RETT_PIU_MZ', 0, '', 130, ''],
];

function md_tabelle_crea(PDO $pdo, string $T): void
{
    if (!colonna_esiste('str_magazzini', 'area_id')) $pdo->exec('ALTER TABLE str_magazzini ADD area_id INT NULL, ADD centrale TINYINT(1) NOT NULL DEFAULT 0, ADD CONSTRAINT fk_mag_area FOREIGN KEY (area_id) REFERENCES aree(id) ON DELETE SET NULL');
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_magazzino_aree (magazzino_id INT NOT NULL, area_id INT NOT NULL, PRIMARY KEY (magazzino_id, area_id),
      CONSTRAINT fk_maga_m FOREIGN KEY (magazzino_id) REFERENCES str_magazzini(id) ON DELETE CASCADE, CONSTRAINT fk_maga_a FOREIGN KEY (area_id) REFERENCES aree(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_magazzino_utenti (magazzino_id INT NOT NULL, utente_id INT NOT NULL, PRIMARY KEY (magazzino_id, utente_id),
      CONSTRAINT fk_magu_m FOREIGN KEY (magazzino_id) REFERENCES str_magazzini(id) ON DELETE CASCADE, CONSTRAINT fk_magu_u FOREIGN KEY (utente_id) REFERENCES utenti(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS md_causali (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, codice VARCHAR(20) NOT NULL, nome VARCHAR(120) NOT NULL,
      da_tipo VARCHAR(10) NOT NULL DEFAULT '', a_tipo VARCHAR(10) NOT NULL DEFAULT '', attivo TINYINT(1) NOT NULL DEFAULT 1, note VARCHAR(255) NOT NULL DEFAULT '',
      UNIQUE KEY uk_mdc (azienda_id, codice), CONSTRAINT fk_mdc_az FOREIGN KEY (azienda_id) REFERENCES aziende(id)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS md_tipi (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, codice VARCHAR(10) NOT NULL, nome VARCHAR(100) NOT NULL, ciclo VARCHAR(10) NOT NULL,
      intestatario VARCHAR(10) NOT NULL DEFAULT '', causali VARCHAR(200) NOT NULL DEFAULT '', valorizzato TINYINT(1) NOT NULL DEFAULT 0, evadibile_da VARCHAR(100) NOT NULL DEFAULT '',
      destinazione VARCHAR(10) NOT NULL DEFAULT '', attivo TINYINT(1) NOT NULL DEFAULT 1, ordine INT NOT NULL DEFAULT 0, note VARCHAR(255) NOT NULL DEFAULT '',
      UNIQUE KEY uk_mdt (azienda_id, codice), CONSTRAINT fk_mdt_az FOREIGN KEY (azienda_id) REFERENCES aziende(id)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS md_teste (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, tipo_id INT NOT NULL, anno SMALLINT NOT NULL, numero INT NOT NULL, data DATE NOT NULL,
      stato VARCHAR(12) NOT NULL DEFAULT 'bozza', causale_id INT NULL, cliente_id INT NULL, fornitore_id INT NULL, orig_tipo VARCHAR(10) NOT NULL DEFAULT '', orig_id INT NULL, dest_tipo VARCHAR(10) NOT NULL DEFAULT '', dest_id INT NULL,
      cantiere_id INT NULL, caposquadra_id INT NULL, squadra_id INT NULL, rda_id INT NULL, area_id INT NULL, riferimento VARCHAR(80) NOT NULL DEFAULT '', data_rif DATE NULL, data_consegna DATE NULL,
      note TEXT NULL, totale DECIMAL(14,2) NULL, creato DATETIME NOT NULL, creato_da VARCHAR(60) NOT NULL DEFAULT '', aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
      confermato_il DATETIME NULL, confermato_da VARCHAR(60) NOT NULL DEFAULT '',
      UNIQUE KEY uk_mdh (azienda_id, tipo_id, anno, numero), KEY k_mdh (azienda_id, stato, data), KEY k_mdh_s (squadra_id), KEY k_mdh_r (rda_id),
      CONSTRAINT fk_mdh_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_mdh_t FOREIGN KEY (tipo_id) REFERENCES md_tipi(id),
      CONSTRAINT fk_mdh_c FOREIGN KEY (causale_id) REFERENCES md_causali(id), CONSTRAINT fk_mdh_cli FOREIGN KEY (cliente_id) REFERENCES clienti(id),
      CONSTRAINT fk_mdh_for FOREIGN KEY (fornitore_id) REFERENCES fornitori(id), CONSTRAINT fk_mdh_k FOREIGN KEY (cantiere_id) REFERENCES str_cantieri(id) ON DELETE SET NULL,
      CONSTRAINT fk_mdh_cs FOREIGN KEY (caposquadra_id) REFERENCES str_dipendenti(id) ON DELETE SET NULL, CONSTRAINT fk_mdh_sq FOREIGN KEY (squadra_id) REFERENCES str_prog_squadre(id) ON DELETE SET NULL,
      CONSTRAINT fk_mdh_rda FOREIGN KEY (rda_id) REFERENCES rda(id) ON DELETE SET NULL, CONSTRAINT fk_mdh_area FOREIGN KEY (area_id) REFERENCES aree(id) ON DELETE SET NULL) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS md_righe (id INT AUTO_INCREMENT PRIMARY KEY, testa_id INT NOT NULL, ordine SMALLINT NOT NULL DEFAULT 0, articolo_id INT NULL, descrizione VARCHAR(255) NOT NULL DEFAULT '',
      um VARCHAR(12) NOT NULL DEFAULT '', quantita DECIMAL(12,3) NOT NULL, qta_evasa DECIMAL(12,3) NOT NULL DEFAULT 0, chiusa TINYINT(1) NOT NULL DEFAULT 0,
      prezzo DECIMAL(12,4) NULL, sconto DECIMAL(6,2) NULL, iva DECIMAL(5,2) NULL, importo DECIMAL(14,2) NULL, cantiere_id INT NULL,
      origine_riga_id INT NULL, qta_disp DECIMAL(12,3) NULL, note VARCHAR(255) NOT NULL DEFAULT '',
      KEY k_mdr (testa_id), KEY k_mdr_o (origine_riga_id),
      CONSTRAINT fk_mdr_t FOREIGN KEY (testa_id) REFERENCES md_teste(id) ON DELETE CASCADE, CONSTRAINT fk_mdr_art FOREIGN KEY (articolo_id) REFERENCES articoli(id),
      CONSTRAINT fk_mdr_o FOREIGN KEY (origine_riga_id) REFERENCES md_righe(id) ON DELETE SET NULL,
      CONSTRAINT fk_mdr_k FOREIGN KEY (cantiere_id) REFERENCES str_cantieri(id) ON DELETE SET NULL) $T");
    // v67: merce riservata a un cantiere nel magazzino; voce di elenco prezzi del cantiere nelle righe (ordini cliente)
    if (!colonna_esiste('md_righe', 'riservata')) $pdo->exec('ALTER TABLE md_righe ADD riservata TINYINT(1) NOT NULL DEFAULT 0, ADD voce_id INT NULL, ADD CONSTRAINT fk_mdr_voce FOREIGN KEY (voce_id) REFERENCES str_voci(id) ON DELETE SET NULL');
    // v68: documenti generati dal documento prestazione (scarico del furgone al cantiere, lista di rientro)
    if (!colonna_esiste('md_teste', 'prestazione_id')) $pdo->exec('ALTER TABLE md_teste ADD prestazione_id INT NULL, ADD KEY k_mdh_p (prestazione_id), ADD CONSTRAINT fk_mdh_p FOREIGN KEY (prestazione_id) REFERENCES str_prestazioni(id) ON DELETE SET NULL');
}
/**
 * v212 (schema 133): le righe della RdA sono righe del motore dei documenti (md_righe della testata della RdA), come gli altri documenti:
 * quantità disponibile in magazzino in md_righe.qta_disp, offerte dei fornitori sulla riga (rda_offerte.riga_id → md_righe),
 * LP e OF evadono la riga della RdA con l'evasione normale (origine_riga_id). Spariscono rda_righe e md_righe.origine_rda_riga_id.
 */
function md_rda_righe(PDO $pdo, string $T): void
{
    if (!colonna_esiste('md_righe', 'qta_disp')) $pdo->exec('ALTER TABLE md_righe ADD qta_disp DECIMAL(12,3) NULL AFTER origine_riga_id');
    $fk = fn(string $t, string $n) => (bool)$pdo->query("SELECT 1 FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = '$t' AND CONSTRAINT_NAME = '$n'")->fetchColumn();
    if (tabella_esiste('rda_righe')) {
        // copia di sicurezza (cifrata, in allegati/archivio)
        $dir = cartella_allegati() . '/archivio'; @mkdir($dir, 0750, true); if (!is_file("$dir/.htaccess")) @file_put_contents("$dir/.htaccess", "Require all denied\n");
        $arch = ['rda_righe' => $pdo->query('SELECT * FROM rda_righe')->fetchAll(), 'rda_offerte' => $pdo->query('SELECT * FROM rda_offerte')->fetchAll()];
        if (file_put_contents("$dir/rda_righe_v212.json", json_encode($arch, JSON_UNESCAPED_UNICODE)) === false) throw new RuntimeException('Copia delle righe delle RdA non riuscita: aggiornamento annullato.');
        require_once __DIR__ . '/backup_cifra.php'; try { backup_cifra_file("$dir/rda_righe_v212.json"); } catch (Throwable $e) { }
        $pdo->exec('CREATE TEMPORARY TABLE IF NOT EXISTS tmp_rda_map (vecchio INT PRIMARY KEY, nuovo INT NOT NULL)');
        $ins = $pdo->prepare('INSERT INTO md_righe (testa_id, ordine, articolo_id, descrizione, um, quantita, qta_evasa, qta_disp, note) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'); $map = $pdo->prepare('INSERT INTO tmp_rda_map (vecchio, nuovo) VALUES (?, ?)');
        foreach ($pdo->query('SELECT x.*, r.testa_id FROM rda_righe x JOIN rda r ON r.id = x.rda_id ORDER BY x.rda_id, x.ordine, x.id')->fetchAll() as $x) {
            $ins->execute([$x['testa_id'], (int)$x['ordine'] + 1, $x['articolo_id'], $x['descrizione'], $x['um'], $x['qta'], $x['qta_evasa'] ?? 0, $x['qta_disp'], $x['note']]); $map->execute([$x['id'], $pdo->lastInsertId()]); }
        if (colonna_esiste('md_righe', 'origine_rda_riga_id')) $pdo->exec('UPDATE md_righe r JOIN tmp_rda_map m ON m.vecchio = r.origine_rda_riga_id SET r.origine_riga_id = m.nuovo WHERE r.origine_riga_id IS NULL');
        if ($fk('rda_offerte', 'fk_rdao_riga')) $pdo->exec('ALTER TABLE rda_offerte DROP FOREIGN KEY fk_rdao_riga');
        $pdo->exec('UPDATE rda_offerte o JOIN tmp_rda_map m ON m.vecchio = o.riga_id SET o.riga_id = m.nuovo');
        $pdo->exec('DELETE o FROM rda_offerte o LEFT JOIN md_righe r ON r.id = o.riga_id WHERE r.id IS NULL');
    }
    if (colonna_esiste('md_righe', 'origine_rda_riga_id')) { if ($fk('md_righe', 'fk_mdr_or')) $pdo->exec('ALTER TABLE md_righe DROP FOREIGN KEY fk_mdr_or'); $pdo->exec('ALTER TABLE md_righe DROP COLUMN origine_rda_riga_id'); }
    if (!$fk('rda_offerte', 'fk_rdao_riga')) $pdo->exec('ALTER TABLE rda_offerte ADD CONSTRAINT fk_rdao_riga FOREIGN KEY (riga_id) REFERENCES md_righe(id) ON DELETE CASCADE');
    if (tabella_esiste('rda_righe')) $pdo->exec('DROP TABLE rda_righe');
}

/** Causali e tipi di base, magazzino centrale (Ravenna) e migrazione di BT e richieste al magazzino (una volta sola per azienda). */
function md_inizializza(int $az, string $chi = 'sistema'): void
{
    $pdo = db();
    $ins = $pdo->prepare('INSERT IGNORE INTO md_causali (azienda_id, codice, nome, da_tipo, a_tipo) VALUES (?, ?, ?, ?, ?)');
    foreach (MD_CAUSALI_BASE as $c) $ins->execute(array_merge([$az], $c));
    $nuovo = !(int)$pdo->query("SELECT COUNT(*) FROM md_tipi WHERE azienda_id = $az")->fetchColumn();
    $ins = $pdo->prepare('INSERT IGNORE INTO md_tipi (azienda_id, codice, nome, ciclo, intestatario, causali, valorizzato, evadibile_da, ordine, destinazione) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    foreach (MD_TIPI_BASE as $t) if (!in_array($t[0], ['FT', 'FF'], true) || !colonna_esiste('md_tipi', 'fiscale')) $ins->execute(array_merge([$az], $t));   // v326: FT e FF sostituiti dai tipi delle fatture
    md_fatture_tipi_se_mancano($az);
    if (!$nuovo) $pdo->exec("UPDATE md_tipi SET causali = 'RETT_MENO,RETT_PIU,RETT_MENO_MZ,RETT_PIU_MZ' WHERE azienda_id = $az AND codice = 'RI' AND causali = 'RETT_MENO,RETT_PIU'");   // v305: rettifiche dei furgoni
    if (!$nuovo && impostazione("md_v68_$az", '') === '') {   // il reso dal furgone evade la lista di rientro
        $pdo->exec("UPDATE md_tipi SET evadibile_da = TRIM(BOTH ',' FROM CONCAT(evadibile_da, ',LR')) WHERE azienda_id = $az AND codice = 'RS' AND FIND_IN_SET('LR', evadibile_da) = 0");
        $pdo->prepare('INSERT INTO impostazioni (chiave, valore) VALUES (?, ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)')->execute(["md_v68_$az", '1']);
    }
    pr_inizializza($az);
    if (!(int)$pdo->query("SELECT COUNT(*) FROM str_magazzini WHERE azienda_id = $az AND centrale = 1")->fetchColumn())
        $pdo->exec("UPDATE str_magazzini SET centrale = 1 WHERE azienda_id = $az AND nome = 'Ravenna'");
    md_migra($az, $chi);
}
function md_tipo(int $az, string $cod): array
{
    $st = db()->prepare('SELECT * FROM md_tipi WHERE azienda_id = ? AND codice = ?'); $st->execute([$az, $cod]); $t = $st->fetch();
    if (!$t) errore("Tipo di documento $cod non configurato.");
    return $t;
}
function md_causale_cod(int $az, string $cod): ?array
{
    $st = db()->prepare('SELECT * FROM md_causali WHERE azienda_id = ? AND codice = ?'); $st->execute([$az, $cod]); return $st->fetch() ?: null;
}
function md_numero_nuovo(int $az, int $tipo, int $anno): int
{
    return (int)db()->query("SELECT COALESCE(MAX(numero), 0) + 1 FROM md_teste WHERE azienda_id = $az AND tipo_id = $tipo AND anno = $anno FOR UPDATE")->fetchColumn();
}
/** Crea un documento (testa + righe). $h: campi della testa; $R: righe [articolo_id, descrizione, um, quantita, prezzo, sconto, iva, cantiere_id, origine_riga_id, qta_disp, note]. */
function md_crea(int $az, string $tipoCod, array $h, array $R, string $chi): int
{
    $tipoCod = md_tipo_fattura($az, $tipoCod, isset($h['fornitore_id']) ? (int)$h['fornitore_id'] : null);   // v326: «FT» / «FF» = tipo di fattura proposto
    $t = md_tipo($az, $tipoCod); $pdo = db();
    $data = $h['data'] ?? pr_oggi(); $anno = (int)substr($data, 0, 4);
    if (!array_key_exists('causale_id', $h)) { $cc = array_values(array_filter(explode(',', $t['causali']))); $h['causale_id'] = $cc ? (md_causale_cod($az, $cc[0])['id'] ?? null) : null; }
    $c = ['azienda_id' => $az, 'tipo_id' => (int)$t['id'], 'anno' => $anno, 'numero' => md_numero_nuovo($az, (int)$t['id'], $anno), 'data' => $data, 'stato' => $h['stato'] ?? 'bozza'];
    if (($dc = divisione_corrente()) && $dc['codice'] === 'facility' && $az === (int)($_SESSION['azienda'] ?? 0)) $c['divisione_id'] = (int)$dc['id'];   // v217: i documenti del Facility hanno la sua divisione
    foreach (['causale_id', 'cliente_id', 'fornitore_id', 'orig_tipo', 'orig_id', 'dest_tipo', 'dest_id', 'cantiere_id', 'caposquadra_id', 'squadra_id', 'rda_id', 'area_id', 'riferimento', 'data_rif', 'data_consegna', 'note', 'sal_numero', 'aq_id', 'att_id', 'oggetto', 'data_fine', 'odl_id', 'evento_id', 'alloggio_id', 'ora_conferma', 'lat', 'lon'] as $k) if (array_key_exists($k, $h)) $c[$k] = $h[$k];
    $pdo->prepare('INSERT INTO md_teste (' . implode(', ', array_keys($c)) . ', creato, creato_da, aggiornato, aggiornato_da) VALUES (' . str_repeat('?, ', count($c)) . 'UTC_TIMESTAMP(), ?, UTC_TIMESTAMP(), ?)')->execute(array_merge(array_values($c), [$chi, $chi]));
    $id = (int)$pdo->lastInsertId(); md_righe_scrivi($id, $R); md_totale($id);
    if ($c['stato'] !== 'bozza') md_conferma($id, $chi, true);
    return $id;
}
function md_righe_scrivi(int $id, array $R): void
{
    // v218: voce di spesa e centro di costo dell'analitica proposti (articolo, cantiere della riga) per ogni documento che passa di qui
    static $an = false; if (!$an) $an = colonna_esiste('md_righe', 'an_vds_id');
    if ($an && ($h = db()->query("SELECT h.azienda_id, h.divisione_id, t.ciclo FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id WHERE h.id = $id")->fetch()))
        an_righe_completa((int)$h['azienda_id'], $h['divisione_id'] === null ? null : (int)$h['divisione_id'], (string)$h['ciclo'], $R, (string)(utente_corrente()['username'] ?? 'sistema'), false);
    // v219: le righe che arrivano con il loro id restano le stesse (id stabili per l'analitica e per la quadratura con Project); le altre si aggiungono, quelle non più presenti si tolgono
    $C = ['ordine', 'articolo_id', 'descrizione', 'um', 'quantita', 'prezzo', 'sconto', 'iva', 'importo', 'cantiere_id', 'origine_riga_id', 'qta_disp', 'note', 'riservata', 'voce_id',
        'voce_spesa_id', 'centro_costo_id', 'pdc_id', 'data_inizio', 'data_fine', 'frequenza', 'anticipata']; if ($an) array_push($C, 'an_vds_id', 'an_cdc_id'); static $lt; if ($lt ??= bar_attivo()) $C[] = 'lotto_id';   // v301: codice punzonato
    static $dp; if ($dp ??= colonna_esiste('md_righe', 'dipendente_id')) $C[] = 'dipendente_id';   // v223: persona della riga (pernotti)
    $esist = array_map('intval', db()->query("SELECT id FROM md_righe WHERE testa_id = $id")->fetchAll(PDO::FETCH_COLUMN));
    $tieni = array_values(array_intersect($esist, array_map(fn($r) => (int)($r['id'] ?? 0), $R)));
    $via = array_diff($esist, $tieni); if ($via) db()->exec("DELETE FROM md_righe WHERE id IN (" . implode(',', $via) . ')');
    $ins = db()->prepare('INSERT INTO md_righe (testa_id, ' . implode(', ', $C) . ') VALUES (?' . str_repeat(', ?', count($C)) . ')');
    $upd = db()->prepare('UPDATE md_righe SET ' . implode(', ', array_map(fn($c) => in_array($c, ['dipendente_id', 'lotto_id'], true) ? "$c = IF(? <=> -1, $c, ?)" : "$c = ?", $C)) . ' WHERE id = ?');   // persona: resta com'è se la riga non la porta (editor generico)
    $usati = [];
    foreach (array_values($R) as $i => $r) {
        $q = (float)$r['quantita']; $p = $r['prezzo'] ?? null; $imp = $p === null ? null : round($q * (float)$p * (1 - (float)($r['sconto'] ?? 0) / 100), 2);
        $v = [$i + 1, $r['articolo_id'] ?? null, mb_substr((string)($r['descrizione'] ?? ''), 0, 255), mb_substr((string)($r['um'] ?? ''), 0, 12), $q, $p, $r['sconto'] ?? null, $r['iva'] ?? null, $imp,
            $r['cantiere_id'] ?? null, $r['origine_riga_id'] ?? null, $r['qta_disp'] ?? null, mb_substr((string)($r['note'] ?? ''), 0, 255), empty($r['riservata']) ? 0 : 1, $r['voce_id'] ?? null,
            $r['voce_spesa_id'] ?? null, $r['centro_costo_id'] ?? null, $r['pdc_id'] ?? null, $r['data_inizio'] ?? null, $r['data_fine'] ?? null, $r['frequenza'] ?? null, $r['anticipata'] ?? null];
        if ($an) array_push($v, $r['an_vds_id'] ?? null, $r['an_cdc_id'] ?? null);
        $rid = (int)($r['id'] ?? 0); $dv = array_key_exists('dipendente_id', $r) ? $r['dipendente_id'] : -1;
        $lv = array_key_exists('lotto_id', $r) ? $r['lotto_id'] : -1;   // v301: il codice punzonato resta com'è se chi scrive la riga non lo porta
        if ($rid && in_array($rid, $tieni, true) && !isset($usati[$rid])) { $usati[$rid] = 1; $upd->execute(array_merge($v, $lt ? [$lv, $lv] : [], $dp ? [$dv, $dv] : [], [$rid])); }
        else $ins->execute(array_merge([$id], $v, $lt ? [$lv === -1 ? null : $lv] : [], $dp ? [$dv === -1 ? null : $dv] : []));
    }
}
function md_totale(int $id): void { db()->exec("UPDATE md_teste SET totale = (SELECT SUM(importo) FROM md_righe WHERE testa_id = $id) WHERE id = $id"); }

/** Movimenti di magazzino del documento secondo la causale (da/a: tipi di luogo; id dalla testa). */
function md_movimenti(int $id, string $chi): void
{
    $h = db()->query("SELECT h.*, c.da_tipo, c.a_tipo FROM md_teste h LEFT JOIN md_causali c ON c.id = h.causale_id WHERE h.id = $id")->fetch();
    $mov = [];
    if ($h && $h['da_tipo'] && $h['a_tipo'] && in_array($h['stato'], ['confermato', 'parziale', 'evaso', 'chiuso'], true)) {
        $luogo = function (string $tp, string $lato) use ($h) {
            if ($tp === 'esterno') return 0;
            if ($lato === 'da' && $h['orig_tipo'] === $tp) return (int)$h['orig_id'];
            if ($lato === 'a' && $h['dest_tipo'] === $tp) return (int)$h['dest_id'];
            if ($tp === 'cantiere' && $h['cantiere_id']) return (int)$h['cantiere_id'];
            return 0;
        };
        $da = $luogo($h['da_tipo'], 'da'); $a = $luogo($h['a_tipo'], 'a');
        if (($h['da_tipo'] !== 'esterno' && !$da) || ($h['a_tipo'] !== 'esterno' && !$a)) errore('Indica ' . ($h['da_tipo'] !== 'esterno' && !$da ? 'da dove esce il materiale (' . MD_LUOGHI[$h['da_tipo']] . ')' : 'dove va il materiale (' . MD_LUOGHI[$h['a_tipo']] . ')') . '.');
        foreach (db()->query("SELECT * FROM md_righe WHERE testa_id = $id AND articolo_id IS NOT NULL") as $r)
            $mov[] = ['data' => $h['data'], 'articolo_id' => (int)$r['articolo_id'], 'quantita' => (float)$r['quantita'], 'da_tipo' => $h['da_tipo'], 'da_id' => $da, 'a_tipo' => $h['a_tipo'], 'a_id' => $a, 'note' => $r['note'], 'lotto_id' => isset($r['lotto_id']) ? ($r['lotto_id'] === null ? null : (int)$r['lotto_id']) : null];
    }
    mag_movimenti((int)$h['azienda_id'], 'md', $id, $mov, $chi);
}
/** Conferma: il documento diventa «da evadere» (o evaso, se non si evade), movimenta il magazzino e aggiorna l'evasione delle origini. */
function md_conferma(int $id, string $chi, bool $interno = false): void
{
    $h = db()->query("SELECT h.*, t.codice tc FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id WHERE h.id = $id")->fetch();
    if (!$interno && $h['stato'] !== 'bozza') errore('Il documento è già confermato.');
    if (!(int)db()->query("SELECT COUNT(*) FROM md_righe WHERE testa_id = $id")->fetchColumn()) errore('Il documento non ha righe.');
    if (colonna_esiste('md_teste', 'storno_di_id')) md_storno_controlla($id);   // v329: nota di credito entro il residuo della fattura stornata
    if ($h['tc'] === 'OF' && $h['rda_id'] && function_exists('off_of_controlla')) off_of_controlla($h);   // v356: ordine all'officina esterna coerente con l'ordine di lavoro
    // tipi che non vengono evasi da altri documenti: confermati sono già «evasi»
    $evadibile = (int)db()->query("SELECT COUNT(*) FROM md_tipi WHERE azienda_id = {$h['azienda_id']} AND attivo = 1 AND FIND_IN_SET(" . db()->quote($h['tc']) . ", evadibile_da) > 0")->fetchColumn();
    $tx = !db_in_transazione(); if ($tx) db()->beginTransaction();   // v354: stato e movimenti insieme (il controllo delle giacenze può bloccare)
    db()->prepare('UPDATE md_teste SET stato = ?, confermato_il = COALESCE(confermato_il, UTC_TIMESTAMP()), confermato_da = IF(confermato_da = \'\', ?, confermato_da) WHERE id = ?')->execute([$evadibile ? 'confermato' : 'evaso', $chi, $id]);
    md_movimenti($id, $chi);
    md_aggiorna_origini($id);
    an_doc($id, $chi);   // v219: analitica del documento
    if ($tx) db()->commit();
}
/** Ricalcola l'evasione delle righe di origine (documenti, RdA comprese) collegate a questo documento. */
function md_aggiorna_origini(int $id): void
{
    $o = db()->query("SELECT DISTINCT o.testa_id FROM md_righe r JOIN md_righe o ON o.id = r.origine_riga_id WHERE r.testa_id = $id
        UNION SELECT DISTINCT o.testa_id FROM md_righe r JOIN md_evasioni e ON e.riga_id = r.id JOIN md_righe o ON o.id = e.origine_riga_id WHERE r.testa_id = $id")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($o as $t) md_ricalcola((int)$t);   // anche la RdA (v212: le sue righe sono righe del motore)
}
function md_ricalcola(int $t): void
{
    db()->exec("UPDATE md_righe x SET qta_evasa = COALESCE((SELECT SUM(r.quantita) FROM md_righe r JOIN md_teste h ON h.id = r.testa_id WHERE r.origine_riga_id = x.id AND h.stato NOT IN ('bozza', 'annullato')), 0)
        + COALESCE((SELECT SUM(e.quantita) FROM md_evasioni e JOIN md_righe r ON r.id = e.riga_id JOIN md_teste h ON h.id = r.testa_id WHERE e.origine_riga_id = x.id AND h.stato NOT IN ('bozza', 'annullato')), 0) WHERE x.testa_id = $t");
    $h = db()->query("SELECT stato FROM md_teste WHERE id = $t")->fetchColumn();
    if (!in_array($h, ['confermato', 'parziale', 'evaso'], true)) { an_doc($t); return; }
    $r = db()->query("SELECT SUM(CASE WHEN chiusa = 0 AND qta_evasa < quantita - 0.0005 THEN 1 ELSE 0 END) aperte, SUM(CASE WHEN qta_evasa > 0 THEN 1 ELSE 0 END) toccate FROM md_righe WHERE testa_id = $t")->fetch();
    $s = (int)$r['aperte'] === 0 ? 'evaso' : ((int)$r['toccate'] > 0 ? 'parziale' : 'confermato');
    db()->prepare('UPDATE md_teste SET stato = ? WHERE id = ?')->execute([$s, $t]);
    an_doc($t);   // v219: il residuo da evadere è cambiato
}
/** Annulla: tolgono i movimenti e l'evasione delle origini. Non si annulla se ha documenti successivi confermati. */
function md_annulla(int $id, string $chi): void
{
    $n = (int)db()->query("SELECT COUNT(*) FROM md_righe r JOIN md_righe f ON f.origine_riga_id = r.id JOIN md_teste h ON h.id = f.testa_id WHERE r.testa_id = $id AND h.stato NOT IN ('bozza', 'annullato')")->fetchColumn()
        + (int)db()->query("SELECT COUNT(*) FROM md_righe r JOIN md_evasioni e ON e.origine_riga_id = r.id JOIN md_righe f ON f.id = e.riga_id JOIN md_teste h ON h.id = f.testa_id WHERE r.testa_id = $id AND h.stato NOT IN ('bozza', 'annullato')")->fetchColumn();
    if ($n) errore('Il documento è già stato evaso da altri documenti: annulla prima quelli.');
    $tx = !db_in_transazione(); if ($tx) db()->beginTransaction();   // v354
    db()->prepare("UPDATE md_teste SET stato = 'annullato', aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?")->execute([$chi, $id]);
    mag_movimenti((int)db()->query("SELECT azienda_id FROM md_teste WHERE id = $id")->fetchColumn(), 'md', $id, [], $chi);
    md_aggiorna_origini($id);
    an_doc($id, $chi);
    if ($tx) db()->commit();
}
/** Fattura stornata da questa nota e note di credito che stornano questa fattura (v329). */
function md_json_storni(array $h): array
{
    static $C = []; $id = (int)$h['id']; if (isset($C[$id])) return $C[$id];
    if (!colonna_esiste('md_teste', 'storno_di_id')) return $C[$id] = ['di' => null, 'note' => []];
    $q = fn($w) => db()->query("SELECT h.id, CONCAT(t.codice, ' ', h.anno, '/', h.numero) numero, h.stato, h.totale FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id WHERE $w ORDER BY h.data, h.id")->fetchAll();
    $di = $h['storno_di_id'] ? ($q('h.id = ' . (int)$h['storno_di_id'])[0] ?? null) : null;
    return $C[$id] = ['di' => $di ? ['id' => (int)$di['id'], 'numero' => $di['numero']] : null,
        'note' => array_map(fn($x) => ['id' => (int)$x['id'], 'numero' => $x['numero'], 'stato' => $x['stato'], 'totale' => $x['totale'] === null ? null : (float)$x['totale']], $q("h.storno_di_id = $id AND h.stato <> 'annullato'"))];
}
/** Documento completo per il browser. */
function md_json(int $id): array
{
    $h = db()->query("SELECT h.*, t.codice tc, t.nome tn, t.ciclo, " . (colonna_esiste('md_tipi', 'fiscale') ? 't.fiscale' : "''") . " fiscale, t.intestatario, t.valorizzato, t.causali tcaus, c.codice cc, c.nome cn, c.da_tipo, c.a_tipo, cl.ragione_sociale cli, f.ragione_sociale forn, k.codice kc, k.descrizione kd,
        CONCAT(d.cognome, ' ', d.nome) cs, rd.anno rda_a, rd.numero rda_n, aq.codice aq_c, aq.codice_committente aq_cc, att.codice att_c, att.codice_committente att_cc FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id LEFT JOIN md_causali c ON c.id = h.causale_id LEFT JOIN clienti cl ON cl.id = h.cliente_id
        LEFT JOIN fornitori f ON f.id = h.fornitore_id LEFT JOIN cantieri k ON k.id = h.cantiere_id LEFT JOIN v_dipendenti_strade d ON d.id = h.caposquadra_id LEFT JOIN v_rda rd ON rd.id = h.rda_id LEFT JOIN str_accordi_quadro aq ON aq.id = h.aq_id LEFT JOIN str_attuativi att ON att.id = h.att_id WHERE h.id = $id")->fetch();
    if (!$h) errore('Documento non trovato.', 404);
    $R = db()->query("SELECT r.*, a.codice ac, a.descrizione ad, " . (sgm_attivo() ? 'a.segnaletica' : '0') . " sg, o.testa_id ot, kk.codice rkc, CONCAT(vs.codice, ' ', vs.descrizione) vds, CONCAT(cc.codice, ' ', cc.descrizione) cdc,
        CONCAT(av.codice, ' ', av.nome) anv, " . (bar_attivo() ? 'a.tracciato tr, ml.codice lc,' : '0 tr, NULL lc,') . " act.nome anct, act.id anctid, " . an_cdc_nome_sql('ac', 'act') . " anc FROM md_righe r LEFT JOIN articoli a ON a.id = r.articolo_id LEFT JOIN md_righe o ON o.id = r.origine_riga_id LEFT JOIN cantieri kk ON kk.id = r.cantiere_id
        LEFT JOIN voci_spesa vs ON vs.id = r.voce_spesa_id LEFT JOIN centri_costo cc ON cc.id = r.centro_costo_id LEFT JOIN an_vds av ON av.id = r.an_vds_id LEFT JOIN an_cdc ac ON ac.id = r.an_cdc_id LEFT JOIN an_cdc_tipi act ON act.id = ac.tipo_id" . (bar_attivo() ? ' LEFT JOIN mag_lotti ml ON ml.id = r.lotto_id' : '') . " WHERE r.testa_id = $id ORDER BY r.ordine, r.id")->fetchAll();
    // evasione libera (SAL → fattura): righe di origine di ogni riga creata e righe create da ogni riga di origine
    $EL = []; foreach (db()->query("SELECT e.*, o.ordine oo, f.ordine fo, ho.id hoi, CONCAT(tho.codice, ' ', ho.anno, '/', ho.numero) hon, CONCAT(thf.codice, ' ', hf.anno, '/', hf.numero) hfn FROM md_evasioni e
        JOIN md_righe o ON o.id = e.origine_riga_id JOIN md_teste ho ON ho.id = o.testa_id JOIN md_tipi tho ON tho.id = ho.tipo_id JOIN md_righe f ON f.id = e.riga_id JOIN md_teste hf ON hf.id = f.testa_id JOIN md_tipi thf ON thf.id = hf.tipo_id
        WHERE (f.testa_id = $id OR o.testa_id = $id) AND hf.stato <> 'annullato'") as $e) {
        $EL['d'][(int)$e['riga_id']][] = ['doc' => $e['hon'], 'riga' => (int)$e['oo'], 'quantita' => (float)$e['quantita'], 'importo' => (float)$e['importo'], 'gruppo' => (int)$e['gruppo']];
        $EL['o'][(int)$e['origine_riga_id']][] = ['doc' => $e['hfn'], 'riga' => (int)$e['fo'], 'quantita' => (float)$e['quantita'], 'importo' => (float)$e['importo'], 'gruppo' => (int)$e['gruppo']]; }
    $contK = []; if ($h['tc'] === 'CON') foreach (db()->query("SELECT c.md_riga_id, c.data, c.cantiere_id FROM str_contabilita c JOIN md_righe r ON r.id = c.md_riga_id WHERE r.testa_id = $id") as $c) $contK[(int)$c['md_riga_id']] = ['data' => $c['data'], 'cantiereId' => (int)$c['cantiere_id']];
    $orig = []; foreach (db()->query("SELECT DISTINCT h.id, t.codice, h.anno, h.numero, h.stato FROM md_righe r JOIN md_righe o ON o.id = r.origine_riga_id JOIN md_teste h ON h.id = o.testa_id JOIN md_tipi t ON t.id = h.tipo_id WHERE r.testa_id = $id
        UNION SELECT DISTINCT h.id, t.codice, h.anno, h.numero, h.stato FROM md_righe r JOIN md_evasioni e ON e.riga_id = r.id JOIN md_righe o ON o.id = e.origine_riga_id JOIN md_teste h ON h.id = o.testa_id JOIN md_tipi t ON t.id = h.tipo_id WHERE r.testa_id = $id") as $o) $orig[] = ['id' => (int)$o['id'], 'numero' => ($o['codice'] === 'RDA' ? 'RdA' : $o['codice']) . ' ' . $o['anno'] . '/' . $o['numero'], 'stato' => $o['stato'],
        'rdaId' => $o['codice'] === 'RDA' ? (int)db()->query('SELECT id FROM rda WHERE testa_id = ' . (int)$o['id'])->fetchColumn() : 0];   // v212: la RdA si apre nella sua pagina
    $figli = []; foreach (db()->query("SELECT DISTINCT h.id, t.codice, h.anno, h.numero, h.stato FROM md_righe r JOIN md_righe f ON f.origine_riga_id = r.id JOIN md_teste h ON h.id = f.testa_id JOIN md_tipi t ON t.id = h.tipo_id WHERE r.testa_id = $id
        UNION SELECT DISTINCT h.id, t.codice, h.anno, h.numero, h.stato FROM md_righe r JOIN md_evasioni e ON e.origine_riga_id = r.id JOIN md_righe f ON f.id = e.riga_id JOIN md_teste h ON h.id = f.testa_id JOIN md_tipi t ON t.id = h.tipo_id WHERE r.testa_id = $id") as $o) $figli[] = ['id' => (int)$o['id'], 'numero' => $o['codice'] . ' ' . $o['anno'] . '/' . $o['numero'], 'stato' => $o['stato']];
    $luogo = fn($tp, $lid) => !$lid ? '' : ($tp === 'magazzino' ? (string)db()->query('SELECT nome FROM str_magazzini WHERE id = ' . (int)$lid)->fetchColumn() : ($tp === 'mezzo' ? (string)db()->query("SELECT CONCAT(COALESCE(NULLIF(targa, ''), codice), ' · ', descrizione) FROM mezzi WHERE id = " . (int)$lid)->fetchColumn() : ($tp === 'cantiere' ? (string)db()->query("SELECT CONCAT(codice, ' · ', descrizione) FROM v_cantieri_strade WHERE id = " . (int)$lid)->fetchColumn() : '')));
    $RSV = $h['orig_tipo'] === 'magazzino' && function_exists('ric_riserve_aperte') ? ric_riserve_aperte((int)$h['azienda_id']) : [];   // v303: merce arrivata con riserva (prelevabile con avviso)
    $ARR = function_exists('ric_attivo') && ric_attivo() ? (int)db()->query("SELECT id FROM mag_arrivi WHERE md_id = $id LIMIT 1")->fetchColumn() : 0;
    $G = $h['orig_tipo'] === 'magazzino' && $h['orig_id'] ? mag_giacenze((int)$h['azienda_id'], 'magazzino', (int)$h['orig_id']) : [];
    $RIS = $G ? md_riservate((int)$h['azienda_id'], (int)$h['orig_id']) : [];
    $libera = fn($a) => !$a || !$G ? null : round(($G[$a] ?? 0) - array_sum(array_filter($RIS[$a] ?? [], fn($q, $k) => $k !== (int)($h['cantiere_id'] ?? 0), ARRAY_FILTER_USE_BOTH)), 3);
    return ['id' => $id, 'tipo' => $h['tc'], 'tipoNome' => $h['tn'], 'ciclo' => $h['ciclo'], 'fiscale' => $h['fiscale'], 'famiglia' => $h['fiscale'] !== '' ? ($h['ciclo'] === 'attivo' ? 'FT' : 'FF') : $h['tc'], 'intestatario' => $h['intestatario'], 'valorizzato' => (int)$h['valorizzato'], 'causaliAmmesse' => array_values(array_filter(explode(',', $h['tcaus']))),
        'numero' => $h['tc'] . ' ' . $h['anno'] . '/' . $h['numero'], 'data' => $h['data'], 'stato' => $h['stato'], 'causaleId' => (int)($h['causale_id'] ?? 0), 'causale' => $h['cc'] ? $h['cc'] . ' · ' . $h['cn'] : '', 'daTipo' => $h['da_tipo'] ?? '', 'aTipo' => $h['a_tipo'] ?? '',
        'clienteId' => (int)($h['cliente_id'] ?? 0), 'cliente' => $h['cli'] ?? '', 'fornitoreId' => (int)($h['fornitore_id'] ?? 0), 'fornitore' => $h['forn'] ?? '',
        'origTipo' => $h['orig_tipo'], 'origId' => (int)($h['orig_id'] ?? 0), 'orig' => $luogo($h['orig_tipo'], $h['orig_id']), 'destTipo' => $h['dest_tipo'], 'destId' => (int)($h['dest_id'] ?? 0), 'dest' => $luogo($h['dest_tipo'], $h['dest_id']),
        'cantiereId' => (int)($h['cantiere_id'] ?? 0), 'cantiere' => $h['kc'] ? $h['kc'] . ' · ' . $h['kd'] : '', 'caposquadraId' => (int)($h['caposquadra_id'] ?? 0), 'caposquadra' => $h['cs'] ?? '', 'squadraId' => (int)($h['squadra_id'] ?? 0),
        'rdaId' => (int)($h['rda_id'] ?? 0), 'rda' => $h['rda_a'] ? 'RdA ' . $h['rda_a'] . '/' . $h['rda_n'] : '', 'riferimento' => $h['riferimento'], 'dataRif' => $h['data_rif'], 'dataConsegna' => $h['data_consegna'], 'note' => $h['note'] ?? '',
        'totale' => $h['totale'] === null ? null : (float)$h['totale'], 'pagRichiesto' => $h['pag_richiesto'] ?? null, 'pagRichiestoDa' => $h['pag_richiesto_da'] ?? '', 'pagatoIl' => $h['pagato_il'] ?? null, 'pagatoDa' => $h['pagato_da'] ?? '', 'creato' => $h['creato'], 'creatoDa' => $h['creato_da'], 'confermatoIl' => $h['confermato_il'], 'confermatoDa' => $h['confermato_da'],
        'origini' => $orig, 'successivi' => $figli, 'stornoDi' => md_json_storni($h)['di'], 'storni' => md_json_storni($h)['note'], 'arrivoId' => $ARR, 'ncAvviso' => $h['fiscale'] === 'fattura' && $h['ciclo'] === 'passivo' && function_exists('nc_avviso_fattura') ? nc_avviso_fattura(array_column($orig, 'id')) : '',
        'righe' => array_map(fn($r) => ['id' => (int)$r['id'], 'articoloId' => (int)($r['articolo_id'] ?? 0), 'articolo' => $r['ac'] ? $r['ac'] . ' · ' . $r['ad'] : '', 'descrizione' => $r['descrizione'], 'um' => $r['um'], 'quantita' => (float)$r['quantita'],
            'evasa' => (float)$r['qta_evasa'], 'chiusa' => (int)$r['chiusa'], 'segnaletica' => (int)($r['sg'] ?? 0), 'riserva' => $r['articolo_id'] ? ($RSV[(int)$r['articolo_id']] ?? '') : '', 'tracciato' => (int)($r['tr'] ?? 0), 'lottoId' => (int)($r['lotto_id'] ?? 0), 'lottoCodice' => (string)($r['lc'] ?? ''), 'prezzo' => $r['prezzo'] === null ? null : (float)$r['prezzo'], 'sconto' => $r['sconto'] === null ? null : (float)$r['sconto'], 'iva' => $r['iva'] === null ? null : (float)$r['iva'],
            'importo' => $r['importo'] === null ? null : (float)$r['importo'], 'origineRigaId' => (int)($r['origine_riga_id'] ?? 0), 'stornoRigaId' => (int)($r['storno_riga_id'] ?? 0), 'qtaDisp' => $r['qta_disp'] === null ? null : (float)$r['qta_disp'], 'note' => $r['note'],
            'giacenza' => $r['articolo_id'] && $G !== [] ? ($G[(int)$r['articolo_id']] ?? 0) : ($r['articolo_id'] && $h['orig_tipo'] === 'magazzino' && $h['orig_id'] ? 0 : null),
            'libera' => $libera((int)$r['articolo_id']), 'riservata' => (int)$r['riservata'], 'voceId' => (int)($r['voce_id'] ?? 0),
            'cantiereRiga' => $r['rkc'] ?? '', 'cantiereRigaId' => (int)($r['cantiere_id'] ?? 0), 'voceSpesaId' => (int)($r['voce_spesa_id'] ?? 0), 'centroCostoId' => (int)($r['centro_costo_id'] ?? 0), 'pdcId' => (int)($r['pdc_id'] ?? 0),
            'dataInizio' => $r['data_inizio'] ?? '', 'dataFine' => $r['data_fine'] ?? '', 'vds' => $r['vds'] ?? '', 'cdc' => $r['cdc'] ?? '', 'anVdsId' => (int)($r['an_vds_id'] ?? 0), 'anVds' => $r['anv'] ?? '', 'anCdcId' => (int)($r['an_cdc_id'] ?? 0), 'anCdcTipoId' => (int)($r['anctid'] ?? 0), 'anCdc' => $r['an_cdc_id'] ? $r['anct'] . ': ' . $r['anc'] : '', 'contabilita' => $contK[(int)$r['id']] ?? null, 'da' => $EL['d'][(int)$r['id']] ?? [], 'a' => $EL['o'][(int)$r['id']] ?? []], $R),
        'salNumero' => $h['sal_numero'] === null ? null : (int)$h['sal_numero'], 'aqId' => (int)($h['aq_id'] ?? 0), 'attId' => (int)($h['att_id'] ?? 0),
        'aq' => $h['aq_c'] ? $h['aq_c'] . ($h['aq_cc'] ? ' (' . $h['aq_cc'] . ')' : '') : '', 'att' => $h['att_c'] ? $h['att_c'] . ($h['att_cc'] ? ' (' . $h['att_cc'] . ')' : '') : '',
        'evasioneLibera' => !empty($EL['d']) && array_intersect(array_keys($EL['d']), array_map(fn($r) => (int)$r['id'], $R)) ? 1 : 0];
}
/**
 * Proposta di evasione: nuovo documento del tipo $tipo con le righe residue dei documenti $ids (o delle righe di una RdA).
 * Ritorna la bozza (non salvata) per il browser.
 */
function md_proposta(int $az, string $tipo, array $ids, int $rda = 0, bool $vuotaOk = false, int $soloForn = 0): array
{
    if (in_array($tipo, ['FT', 'FF'], true)) {   // v326: tipo di fattura proposto dai documenti d'origine (DDT → VF; fornitore con ritenuta → FP)
        $O = $ids ? db()->query('SELECT t.codice, h.fornitore_id FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id WHERE h.id IN (' . implode(',', array_map('intval', $ids)) . ')')->fetchAll() : [];
        $tipo = md_tipo_fattura($az, $tipo, (int)($O[0]['fornitore_id'] ?? 0) ?: null, in_array('DDT', array_column($O, 'codice'), true));
    }
    $t = md_tipo($az, $tipo); $ammessi = array_filter(explode(',', $t['evadibile_da']));
    $D = ['id' => 0, 'tipo' => $tipo, 'tipoNome' => $t['nome'], 'ciclo' => $t['ciclo'], 'fiscale' => (string)($t['fiscale'] ?? ''), 'famiglia' => ($t['fiscale'] ?? '') !== '' ? ($t['ciclo'] === 'attivo' ? 'FT' : 'FF') : $tipo, 'intestatario' => $t['intestatario'], 'valorizzato' => (int)$t['valorizzato'], 'causaliAmmesse' => array_values(array_filter(explode(',', $t['causali']))),
        'data' => pr_oggi(), 'stato' => 'bozza', 'righe' => [], 'origini' => [], 'successivi' => [], 'note' => '', 'riferimento' => '', 'destTipo' => $t['destinazione'], 'origTipo' => ''];
    $cc = $D['causaliAmmesse'] ? md_causale_cod($az, $D['causaliAmmesse'][0]) : null; if ($cc) { $D['causaleId'] = (int)$cc['id']; $D['origTipo'] = $cc['da_tipo'] === 'esterno' ? '' : $cc['da_tipo']; $D['destTipo'] = $cc['a_tipo'] === 'esterno' ? '' : $cc['a_tipo']; }
    if ($rda) {
        if (!in_array('RDA', $ammessi, true)) errore("Il tipo {$t['nome']} non si genera da una richiesta d'acquisto.");
        $r = db()->query("SELECT * FROM v_rda WHERE id = $rda AND azienda_id = $az")->fetch(); if (!$r) errore('RdA non trovata.', 404);
        if ($tipo === 'OF' && $r['stato'] !== 'autorizzata') errore("L'ordine al fornitore si genera solo dalla RdA autorizzata (la RdA {$r['anno']}/{$r['numero']} è " . str_replace('_', ' ', $r['stato']) . ').');
        $D['rdaId'] = $rda; $D['cantiereId'] = (int)($r['cantiere_id'] ?? 0); $D['areaId'] = (int)($r['area_id'] ?? 0);
        $cen = (int)db()->query("SELECT id FROM str_magazzini WHERE azienda_id = $az AND centrale = 1 ORDER BY id LIMIT 1")->fetchColumn();
        if ($tipo === 'LP' && $cen) { $D['origTipo'] = 'magazzino'; $D['origId'] = $cen; }
        $fac = (divisione_corrente()['codice'] ?? '') === 'facility';
        $mzOdl = !empty($r['odl_id']) ? (int)db()->query('SELECT mezzo_id FROM off_odl WHERE id = ' . (int)$r['odl_id'])->fetchColumn() : 0;   // v356: officina esterna, il lavoro va sul mezzo
        if ($tipo === 'OF' && !$fac) { $D['destTipo'] = $mzOdl ? 'mezzo' : 'magazzino'; $D['destId'] = $mzOdl ?: $cen; }
        if ($fac) { $D['causaliAmmesse'] = []; $D['destTipo'] = ''; $D['origTipo'] = ''; unset($D['causaleId']); }
        $forn = [];
        foreach (db()->query("SELECT x.*, a.codice ac, a.descrizione ad, a.um aum, (SELECT o.fornitore_id FROM rda_offerte o WHERE o.riga_id = x.id AND o.scelta = 1 LIMIT 1) fo, (SELECT o.prezzo FROM rda_offerte o WHERE o.riga_id = x.id AND o.scelta = 1 LIMIT 1) po FROM md_righe x LEFT JOIN articoli a ON a.id = x.articolo_id WHERE x.testa_id = " . (int)$r['testa_id'] . " ORDER BY x.ordine, x.id") as $x) {
            // da magazzino la quantità disponibile, da fornitore il resto; meno quanto già evaso dallo stesso tipo di documento
            $gia = (float)db()->query("SELECT COALESCE(SUM(r.quantita), 0) FROM md_righe r JOIN md_teste h ON h.id = r.testa_id JOIN md_tipi t ON t.id = h.tipo_id WHERE r.origine_riga_id = {$x['id']} AND h.stato <> 'annullato' AND t.codice = " . db()->quote($tipo))->fetchColumn();
            $disp = $x['qta_disp'] === null ? 0.0 : (float)$x['qta_disp'];
            $q = ($tipo === 'LP' ? $disp : max(0, (float)$x['quantita'] - $disp)) - $gia; if ($q <= 0.0005) continue;
            if ($soloForn && (int)$x['fo'] !== $soloForn) continue;   // v257: ordine spacchettato, solo le righe scelte per questo fornitore
            if ($x['fo']) $forn[(int)$x['fo']] = true;
            $D['righe'][] = ['articoloId' => (int)($x['articolo_id'] ?? 0), 'articolo' => $x['ac'] ? $x['ac'] . ' · ' . $x['ad'] : '', 'descrizione' => $x['ac'] ? '' : $x['descrizione'], 'um' => $x['um'] ?: ($x['aum'] ?? ''), 'quantita' => round($q, 3),
                'prezzo' => $tipo === 'OF' && $x['po'] !== null ? (float)$x['po'] : null, 'origineRigaId' => (int)$x['id'], 'note' => $x['note'] ?? '', 'riservata' => $r['cantiere_id'] && !$fac && !$mzOdl ? 1 : 0, 'anVdsId' => (int)($x['an_vds_id'] ?? 0), 'anCdcId' => (int)($x['an_cdc_id'] ?? 0), 'anVds' => an_vds_etichetta((int)($x['an_vds_id'] ?? 0)), 'anCdc' => an_cdc_etichetta((int)($x['an_cdc_id'] ?? 0))];
        }
        if (!$D['righe'] && !$vuotaOk) errore($tipo === 'OF' ? "Nella RdA {$r['anno']}/{$r['numero']} non resta niente da ordinare." : "Nella RdA {$r['anno']}/{$r['numero']} non resta niente da prelevare dal magazzino.");
        if ($tipo === 'OF' && count($forn) === 1) $D['fornitoreId'] = array_key_first($forn);
        $D['origini'] = [['rda' => 1, 'numero' => 'RdA ' . $r['anno'] . '/' . $r['numero']]];
        return as_proposta_rimappa($D);   // v367
    }
    foreach ($ids as $oid) {
        $o = md_json((int)$oid);
        if (!in_array($o['tipo'], $ammessi, true)) errore("{$t['nome']} non si genera da {$o['tipoNome']}.");
        if (!in_array($o['stato'], ['confermato', 'parziale'], true)) errore("{$o['numero']}: si evadono solo i documenti confermati e non ancora evasi.");
        foreach (['clienteId', 'fornitoreId', 'cantiereId', 'caposquadraId', 'squadraId', 'rdaId', 'salNumero', 'aqId', 'attId', 'aq', 'att'] as $k) if (!empty($o[$k]) && empty($D[$k])) $D[$k] = $o[$k];
        if ((!empty($o['aqId']) && $o['aqId'] !== $D['aqId']) || (!empty($o['attId']) && $o['attId'] !== $D['attId'])) errore("{$o['numero']}: accordo quadro o attuativo diversi dagli altri documenti scelti.");
        // il luogo di destinazione del documento di origine resta tale (es. il furgone della richiesta); l'origine è il magazzino
        if (empty($D['causaleId'])) {   // senza causale (documenti che non movimentano): stessi luoghi del documento di origine
            if ($o['origTipo'] && empty($D['origId'])) { $D['origTipo'] = $o['origTipo']; $D['origId'] = $o['origId']; }
            if ($o['destTipo'] && empty($D['destId'])) { $D['destTipo'] = $o['destTipo']; $D['destId'] = $o['destId']; }
        }
        if ($o['destTipo'] && $o['destId'] && $D['destTipo'] === $o['destTipo'] && empty($D['destId'])) $D['destId'] = $o['destId'];
        if ($o['origTipo'] && $o['origId'] && $D['origTipo'] === $o['origTipo'] && empty($D['origId'])) $D['origId'] = $o['origId'];
        if (($tipo === 'DF' || md_fam($az, $tipo)['fam'] === 'FF') && $o['destTipo'] === 'cantiere') { $c2 = md_causale_cod($az, 'CONS_CANT'); if ($c2 && in_array('CONS_CANT', $D['causaliAmmesse'], true)) { $D['causaleId'] = (int)$c2['id']; $D['destTipo'] = 'cantiere'; $D['destId'] = $o['destId']; } }
        elseif (in_array($tipo, ['DF'], true) && $o['destTipo'] === 'magazzino') { $D['destTipo'] = 'magazzino'; $D['destId'] = $o['destId']; }
        $D['origini'][] = ['id' => $o['id'], 'numero' => $o['numero']];
        foreach ($o['righe'] as $r) { if ($r['chiusa']) continue; $res = round($r['quantita'] - $r['evasa'], 3); if ($res <= 0.0005) continue;
            $D['righe'][] = ['articoloId' => $r['articoloId'], 'articolo' => $r['articolo'], 'descrizione' => $r['descrizione'], 'um' => $r['um'], 'quantita' => $res, 'prezzo' => $r['prezzo'], 'sconto' => $r['sconto'], 'iva' => $r['iva'],
                'origineRigaId' => $r['id'], 'note' => $r['note'], 'voceSpesaId' => $r['voceSpesaId'], 'centroCostoId' => $r['centroCostoId'], 'pdcId' => $r['pdcId'], 'dataInizio' => $r['dataInizio'], 'dataFine' => $r['dataFine'], 'riservata' => $r['riservata'], 'voceId' => $r['voceId'], 'cantiereRigaId' => $r['cantiereRigaId'], 'cantiereRiga' => $r['cantiereRiga'],
                'anVdsId' => $r['anVdsId'], 'anVds' => $r['anVds'], 'anCdcId' => $r['anCdcId'], 'anCdcTipoId' => $r['anCdcTipoId'], 'anCdc' => $r['anCdc'],
                'tracciato' => $r['tracciato'], 'lottoCodice' => $r['lottoCodice']]; }   // v301: il codice punzonato segue la merce (prelievo → carico del furgone)
    }
    if (!$D['righe']) errore('Non ci sono quantità residue da evadere.');
    return as_proposta_rimappa($D);   // v367
}
/** Magazzino competente per un'area (principale o secondaria), altrimenti il centrale. */
function md_magazzino_area(int $az, ?int $area): ?int
{
    if ($area) { $m = db()->query("SELECT id FROM str_magazzini WHERE azienda_id = $az AND attivo = 1 AND (area_id = $area OR id IN (SELECT magazzino_id FROM str_magazzino_aree WHERE area_id = $area)) ORDER BY area_id = $area DESC, id LIMIT 1")->fetchColumn(); if ($m) return (int)$m; }
    $c = db()->query("SELECT id FROM str_magazzini WHERE azienda_id = $az AND centrale = 1 ORDER BY id LIMIT 1")->fetchColumn();
    return $c ? (int)$c : null;
}
/** Magazzini dell'utente magazziniere. */
function md_miei_magazzini(array $u): array
{
    return array_map('intval', db()->query('SELECT magazzino_id FROM str_magazzino_utenti WHERE utente_id = ' . (int)$u['id'])->fetchAll(PDO::FETCH_COLUMN));
}

/** Migrazione (una volta): BT, carichi e resi → documenti SM / CM / RS; richieste al magazzino → RM (+ LP se in prelievo o evase). */
function md_migra(int $az, string $chi): void
{
    if (impostazione("md_migrato_$az", '') !== '') return;
    $pdo = db(); $mapBt = [];
    $TIP = ['bt' => ['SM', 'TRF_FURG', 'magazzino', 'mezzo'], 'carico' => ['CM', 'CAR_MAG', '', 'magazzino'], 'reso' => ['RS', 'RESO_FURG', 'mezzo', 'magazzino']];
    if (tabella_esiste('str_bt')) foreach ($pdo->query("SELECT * FROM str_bt WHERE azienda_id = $az ORDER BY id")->fetchAll() as $b) {
        [$tc, $cc, $ot, $dt] = $TIP[$b['tipo']] ?? $TIP['bt'];
        $t = md_tipo($az, $tc); $c = md_causale_cod($az, $cc);
        $orig = $ot === 'magazzino' ? $b['magazzino_id'] : ($ot === 'mezzo' ? $b['mezzo_id'] : null); $dest = $dt === 'magazzino' ? $b['magazzino_id'] : ($dt === 'mezzo' ? $b['mezzo_id'] : null);
        $pdo->prepare("INSERT INTO md_teste (azienda_id, tipo_id, anno, numero, data, stato, causale_id, orig_tipo, orig_id, dest_tipo, dest_id, caposquadra_id, note, creato, creato_da, aggiornato, aggiornato_da, confermato_il, confermato_da) VALUES (?, ?, ?, ?, ?, 'evaso', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
            ->execute([$az, $t['id'], $b['anno'], md_numero_nuovo($az, (int)$t['id'], (int)$b['anno']), $b['data'], $c['id'] ?? null, $ot, $orig, $dt, $dest, $b['caposquadra_id'], trim(($b['note'] ?? '') . ' [da ' . strtoupper($b['tipo']) . ' ' . $b['anno'] . '/' . $b['numero'] . ']'), $b['creato'], $b['creato_da'], $b['aggiornato'], $b['aggiornato_da'], $b['creato'], $b['creato_da']]);
        $nid = (int)$pdo->lastInsertId(); $mapBt[(int)$b['id']] = $nid;
        $R = []; foreach ($pdo->query("SELECT r.*, a.um FROM str_bt_righe r LEFT JOIN articoli a ON a.id = r.articolo_id WHERE r.bt_id = {$b['id']} ORDER BY r.ordine, r.id") as $r) $R[] = ['articolo_id' => (int)$r['articolo_id'], 'um' => $r['um'] ?? '', 'quantita' => (float)$r['quantita'], 'note' => $r['note']];
        md_righe_scrivi($nid, $R);
        $pdo->prepare("UPDATE str_movimenti SET doc_tipo = 'md', doc_id = ? WHERE doc_tipo = 'bt' AND doc_id = ?")->execute([$nid, $b['id']]);
    }
    if (tabella_esiste('str_rmag')) foreach ($pdo->query("SELECT * FROM str_rmag WHERE azienda_id = $az ORDER BY id")->fetchAll() as $q) {
        $t = md_tipo($az, 'RM');
        $pdo->prepare("INSERT INTO md_teste (azienda_id, tipo_id, anno, numero, data, stato, orig_tipo, orig_id, dest_tipo, dest_id, cantiere_id, caposquadra_id, squadra_id, note, creato, creato_da, aggiornato, aggiornato_da, confermato_il, confermato_da) VALUES (?, ?, ?, ?, ?, ?, 'magazzino', ?, 'mezzo', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
            ->execute([$az, $t['id'], $q['anno'], md_numero_nuovo($az, (int)$t['id'], (int)$q['anno']), $q['data'], ['richiesta' => 'confermato', 'prelievo' => 'confermato', 'evasa' => 'evaso', 'annullata' => 'annullato'][$q['stato']] ?? 'confermato',
                $q['magazzino_id'], $q['mezzo_id'], $q['cantiere_id'], $q['caposquadra_id'], $q['squadra_id'], $q['note'], $q['creato'], $q['creato_da'], $q['aggiornato'], $q['aggiornato_da'], $q['creato'], $q['creato_da']]);
        $rm = (int)$pdo->lastInsertId();
        $RR = $pdo->query("SELECT * FROM str_rmag_righe WHERE rmag_id = {$q['id']} ORDER BY ordine, id")->fetchAll();
        md_righe_scrivi($rm, array_map(fn($r) => ['articolo_id' => $r['articolo_id'] ? (int)$r['articolo_id'] : null, 'descrizione' => $r['descrizione'], 'um' => $r['um'], 'quantita' => (float)$r['quantita'], 'note' => $r['note']], $RR));
        if (in_array($q['stato'], ['prelievo', 'evasa'], true)) {
            $tl = md_tipo($az, 'LP'); $ids = $pdo->query("SELECT id FROM md_righe WHERE testa_id = $rm ORDER BY ordine")->fetchAll(PDO::FETCH_COLUMN);
            $pdo->prepare("INSERT INTO md_teste (azienda_id, tipo_id, anno, numero, data, stato, orig_tipo, orig_id, dest_tipo, dest_id, cantiere_id, caposquadra_id, squadra_id, creato, creato_da, aggiornato, aggiornato_da, confermato_il, confermato_da) VALUES (?, ?, ?, ?, ?, ?, 'magazzino', ?, 'mezzo', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$az, $tl['id'], $q['anno'], md_numero_nuovo($az, (int)$tl['id'], (int)$q['anno']), $q['data'], $q['stato'] === 'evasa' ? 'evaso' : 'confermato', $q['magazzino_id'], $q['mezzo_id'], $q['cantiere_id'], $q['caposquadra_id'], $q['squadra_id'],
                    $q['prelievo_il'] ?? $q['creato'], $q['prelievo_da'] ?: $q['creato_da'], $q['aggiornato'], $q['aggiornato_da'], $q['prelievo_il'] ?? $q['creato'], $q['prelievo_da'] ?: $q['creato_da']]);
            $lp = (int)$pdo->lastInsertId();
            md_righe_scrivi($lp, array_map(fn($r, $i) => ['articolo_id' => $r['articolo_id'] ? (int)$r['articolo_id'] : null, 'descrizione' => $r['descrizione'], 'um' => $r['um'], 'quantita' => (float)($r['qta_prelevata'] ?? $r['quantita']), 'note' => $r['note'], 'origine_riga_id' => (int)($ids[$i] ?? 0) ?: null], $RR, array_keys($RR)));
            md_ricalcola($rm);
            if ($q['bt_id'] && isset($mapBt[(int)$q['bt_id']])) {   // collega lo scarico alla lista di prelievo
                $lr = $pdo->query("SELECT id, articolo_id FROM md_righe WHERE testa_id = $lp")->fetchAll();
                foreach ($lr as $l) if ($l['articolo_id']) $pdo->prepare('UPDATE md_righe SET origine_riga_id = ? WHERE testa_id = ? AND articolo_id = ? AND origine_riga_id IS NULL LIMIT 1')->execute([$l['id'], $mapBt[(int)$q['bt_id']], $l['articolo_id']]);
                md_ricalcola($lp);
            }
        }
    }
    $pdo->prepare('INSERT INTO impostazioni (chiave, valore) VALUES (?, ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)')->execute(["md_migrato_$az", gmdate('Y-m-d H:i:s')]);
}

/**
 * Merce riservata nel magazzino per cantiere: carichi con righe «riservata» (es. DDT fornitore per la RdA del cantiere)
 * meno le uscite dal magazzino verso quel cantiere. Ritorna [articolo_id => [cantiere_id => quantità ancora riservata]].
 */
function md_riservate(int $az, int $mag): array
{
    $C = []; $ok = "h.stato IN ('confermato', 'parziale', 'evaso', 'chiuso')";
    $primo = [];
    foreach (db()->query("SELECT r.articolo_id a, COALESCE(r.cantiere_id, h.cantiere_id) k, SUM(r.quantita) q, MIN(h.id) p FROM md_righe r JOIN md_teste h ON h.id = r.testa_id JOIN md_causali c ON c.id = h.causale_id
        WHERE h.azienda_id = $az AND $ok AND r.riservata = 1 AND r.articolo_id IS NOT NULL AND c.a_tipo = 'magazzino' AND h.dest_tipo = 'magazzino' AND h.dest_id = $mag GROUP BY a, k HAVING k IS NOT NULL") as $x) { $C[(int)$x['a']][(int)$x['k']] = (float)$x['q']; $primo[(int)$x['a']][(int)$x['k']] = (int)$x['p']; }
    if (!$C) return [];
    // contano le uscite verso il cantiere successive al primo carico riservato
    foreach (db()->query("SELECT r.articolo_id a, h.cantiere_id k, h.id t, r.quantita q FROM md_righe r JOIN md_teste h ON h.id = r.testa_id JOIN md_causali c ON c.id = h.causale_id
        WHERE h.azienda_id = $az AND $ok AND r.articolo_id IS NOT NULL AND c.da_tipo = 'magazzino' AND h.orig_tipo = 'magazzino' AND h.orig_id = $mag AND h.cantiere_id IS NOT NULL") as $x)
        if (isset($C[(int)$x['a']][(int)$x['k']]) && (int)$x['t'] > $primo[(int)$x['a']][(int)$x['k']]) $C[(int)$x['a']][(int)$x['k']] -= (float)$x['q'];
    foreach ($C as $a => &$K) { $K = array_filter(array_map(fn($q) => round(max(0, $q), 3), $K), fn($q) => $q > 0); if (!$K) unset($C[$a]); } unset($K);
    return $C;
}
/** Documenti del cantiere per l'economia: ordinato e fatturato al cliente, ordinato, ricevuto e fatturato dai fornitori. */
function md_cantiere_riepilogo(int $az, int $k): array
{
    $fis = colonna_esiste('md_tipi', 'fiscale'); $F = ['FT' => 0.0, 'FF' => 0.0];
    $T = []; foreach (db()->query("SELECT t.codice, t.nome, t.ciclo, " . ($fis ? 't.fiscale' : "''") . " fiscale, COUNT(DISTINCT h.id) n, SUM(r.importo) imp FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id JOIN md_righe r ON r.testa_id = h.id
        WHERE h.azienda_id = $az AND (h.cantiere_id = $k OR r.cantiere_id = $k) AND h.stato NOT IN ('bozza', 'annullato') AND t.ciclo IN ('attivo', 'passivo') GROUP BY t.codice, t.nome, t.ciclo ORDER BY t.ciclo, t.codice") as $x) {
        $T[$x['codice']] = ['tipo' => $x['nome'], 'ciclo' => $x['ciclo'], 'documenti' => (int)$x['n'], 'importo' => $x['imp'] === null ? null : round((float)$x['imp'], 2)];
        if ($x['fiscale'] !== '' || in_array($x['codice'], ['FT', 'FF'], true)) $F[$x['ciclo'] === 'attivo' ? 'FT' : 'FF'] += ($x['fiscale'] === 'nota' ? -1 : 1) * (float)$x['imp']; }   // v326: fatture meno note di credito
    $D = array_map(fn($h) => ['id' => (int)$h['id'], 'numero' => $h['codice'] . ' ' . $h['anno'] . '/' . $h['numero'], 'tipo' => $h['nome'], 'data' => $h['data'], 'stato' => $h['stato'], 'intestatario' => ($h['cli'] ?? '') ?: ($h['forn'] ?? ''), 'totale' => $h['totale'] === null ? null : (float)$h['totale']],
        db()->query("SELECT h.*, t.codice, t.nome, cl.ragione_sociale cli, f.ragione_sociale forn FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id LEFT JOIN clienti cl ON cl.id = h.cliente_id LEFT JOIN fornitori f ON f.id = h.fornitore_id
            WHERE h.azienda_id = $az AND h.cantiere_id = $k AND h.stato <> 'annullato' AND t.genere = 'motore' ORDER BY h.data DESC, h.id DESC LIMIT 200")->fetchAll());
    $imp = fn($c) => $T[$c]['importo'] ?? 0;
    return ['perTipo' => $T, 'documenti' => $D, 'ordinatoCliente' => $imp('OC'), 'fatturatoCliente' => round($F['FT'], 2), 'daFatturare' => round($imp('OC') - $F['FT'], 2),
        'ordinatoFornitori' => $imp('OF'), 'ricevutoFornitori' => $imp('DF'), 'fatturatoFornitori' => round($F['FF'], 2)];
}

/**
 * Documenti di magazzino del documento prestazione: lo scarico del furgone al cantiere (SF) con il materiale usato
 * e la lista di rientro (LR) per il magazziniere con quanto resta sul furgone; il magazziniere la evade con il reso (RS) furgone → magazzino.
 * Ritorna gli avvisi (es. rientro già registrato dal magazzino).
 */
function md_prestazione_documenti(int $az, int $pid, string $chi): array
{
    $p = db()->query("SELECT p.*, k.area_id karea FROM v_str_prestazioni p JOIN v_cantieri_strade k ON k.id = p.cantiere_id WHERE p.id = $pid")->fetch(); if (!$p) return [];
    $avv = []; $furg = $p['furgone_id'] ? (int)$p['furgone_id'] : null;
    // vecchi movimenti diretti della prestazione (prima del motore documenti)
    mag_movimenti($az, 'prestazione', $pid, [], $chi);
    $esist = fn($cod) => db()->query("SELECT h.* FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id WHERE h.prestazione_id = $pid AND t.codice = " . db()->quote($cod) . " AND h.stato <> 'annullato' ORDER BY h.id DESC LIMIT 1")->fetch() ?: null;
    $succ = fn($id) => (int)db()->query("SELECT COUNT(*) FROM md_righe r JOIN md_righe f ON f.origine_riga_id = r.id JOIN md_teste h ON h.id = f.testa_id WHERE r.testa_id = $id AND h.stato <> 'annullato'")->fetchColumn();
    // 1) materiale usato: per ogni mezzo di origine uno scarico al cantiere
    $bl = bar_attivo();   // v301: una riga per codice punzonato
    $U = []; foreach (db()->query("SELECT r.mezzo_id, r.articolo_id, SUM(r.quantita) q, MAX(a.um) um, " . ($bl ? 'pr.lotto_id' : 'NULL lotto_id') . " FROM v_str_prest_righe r JOIN articoli a ON a.id = r.articolo_id" . ($bl ? ' JOIN str_prest_righe pr ON pr.id = r.id' : '') . "
        WHERE r.prestazione_id = $pid AND r.tipo = 'materiale' AND r.origine = 'mezzo' AND r.mezzo_id IS NOT NULL GROUP BY r.mezzo_id, r.articolo_id" . ($bl ? ', pr.lotto_id' : '')) as $x) $U[(int)$x['mezzo_id']][] = $x;
    foreach (db()->query("SELECT h.id FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id WHERE h.prestazione_id = $pid AND t.codice = 'SF' AND h.stato <> 'annullato'")->fetchAll(PDO::FETCH_COLUMN) as $sf) {
        $o = (int)db()->query("SELECT orig_id FROM md_teste WHERE id = $sf")->fetchColumn();
        if (!isset($U[$o])) md_annulla((int)$sf, $chi);
    }
    foreach ($U as $mz => $L) {
        $R = array_map(fn($x) => ['articolo_id' => (int)$x['articolo_id'], 'um' => $x['um'], 'quantita' => (float)$x['q'], 'cantiere_id' => (int)$p['cantiere_id'], 'note' => 'Prestazione', 'lotto_id' => $x['lotto_id'] === null ? null : (int)$x['lotto_id']], $L);
        $old = db()->query("SELECT h.* FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id WHERE h.prestazione_id = $pid AND t.codice = 'SF' AND h.orig_id = $mz AND h.stato <> 'annullato' LIMIT 1")->fetch();
        if ($old) { db()->prepare('UPDATE md_teste SET data = ?, dest_id = ?, cantiere_id = ?, caposquadra_id = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute([$p['data'], $p['cantiere_id'], $p['cantiere_id'], $p['caposquadra_id'], $chi, $old['id']]);
            md_righe_scrivi((int)$old['id'], $R); md_movimenti((int)$old['id'], $chi); }
        else { $id = md_crea($az, 'SF', ['data' => $p['data'], 'orig_tipo' => 'mezzo', 'orig_id' => $mz, 'dest_tipo' => 'cantiere', 'dest_id' => $p['cantiere_id'], 'cantiere_id' => $p['cantiere_id'], 'caposquadra_id' => $p['caposquadra_id'], 'stato' => 'evaso', 'note' => 'Materiale usato nel documento prestazione'], $R, $chi);
            db()->prepare('UPDATE md_teste SET prestazione_id = ? WHERE id = ?')->execute([$pid, $id]); }
    }
    // 2) quanto resta sul furgone torna al magazzino: lista di rientro da confermare dal magazziniere
    $lr = $esist('LR');
    if ($lr && $succ((int)$lr['id'])) return ['Il rientro dal furgone di ' . 'LR ' . $lr['anno'] . '/' . $lr['numero'] . ' è già stato registrato dal magazzino: la lista non si aggiorna.'];
    $G = $furg ? array_filter(mag_giacenze($az, 'mezzo', $furg), fn($q) => $q > 0.0005) : [];
    if ($G && function_exists('sgm_attivo') && sgm_attivo()) foreach (db()->query('SELECT id FROM articoli WHERE segnaletica = 1 AND id IN (' . implode(',', array_map('intval', array_keys($G))) . ')')->fetchAll(PDO::FETCH_COLUMN) as $x) unset($G[(int)$x]);   // v296: la segnaletica resta sul furgone
    if (!$G) { if ($lr) md_annulla((int)$lr['id'], $chi); return $avv; }
    // magazzino di rientro: quello da cui il furgone è stato caricato l'ultima volta, altrimenti quello dell'area, altrimenti il centrale
    $mag = db()->query("SELECT h.orig_id FROM md_teste h JOIN md_causali c ON c.id = h.causale_id WHERE h.azienda_id = $az AND h.dest_tipo = 'mezzo' AND h.dest_id = $furg AND h.orig_tipo = 'magazzino' AND c.da_tipo = 'magazzino' AND h.stato <> 'annullato' ORDER BY h.data DESC, h.id DESC LIMIT 1")->fetchColumn();
    $mag = $mag ? (int)$mag : md_magazzino_area($az, $p['karea'] ? (int)$p['karea'] : null);
    $A = db()->query('SELECT id, um FROM articoli WHERE id IN (' . implode(',', array_keys($G)) . ')')->fetchAll(PDO::FETCH_KEY_PAIR);
    $R = []; foreach ($G as $a => $q) {
        $GL = $bl ? bar_giacenze_luogo($az, 'mezzo', $furg, (int)$a) : [];   // v301: le barriere tornano per codice punzonato
        foreach ($GL as $l => $ql) { $ql = min($ql, $q); if ($ql <= 0.0005) continue; $R[] = ['articolo_id' => (int)$a, 'um' => $A[$a] ?? '', 'quantita' => round($ql, 3), 'note' => 'Rimasto sul furgone', 'lotto_id' => $l]; $q -= $ql; }
        if ($q > 0.0005) $R[] = ['articolo_id' => (int)$a, 'um' => $A[$a] ?? '', 'quantita' => round($q, 3), 'note' => 'Rimasto sul furgone', 'lotto_id' => null]; }
    if ($lr) { db()->prepare('UPDATE md_teste SET data = ?, orig_id = ?, dest_id = COALESCE(dest_id, ?), cantiere_id = ?, caposquadra_id = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute([$p['data'], $furg, $mag, $p['cantiere_id'], $p['caposquadra_id'], $chi, $lr['id']]); md_righe_scrivi((int)$lr['id'], $R); }
    else { $id = md_crea($az, 'LR', ['data' => $p['data'], 'orig_tipo' => 'mezzo', 'orig_id' => $furg, 'dest_tipo' => 'magazzino', 'dest_id' => $mag, 'cantiere_id' => $p['cantiere_id'], 'caposquadra_id' => $p['caposquadra_id'], 'stato' => 'confermato', 'note' => 'Materiale non usato rimasto sul furgone'], $R, $chi);
        db()->prepare('UPDATE md_teste SET prestazione_id = ? WHERE id = ?')->execute([$pid, $id]); }
    return $avv;
}
/** Documenti di magazzino collegati alla prestazione (per l'editor). */
function md_prestazione_elenco(int $pid): array
{
    return array_map(fn($h) => ['id' => (int)$h['id'], 'numero' => $h['codice'] . ' ' . $h['anno'] . '/' . $h['numero'], 'tipo' => $h['nome'], 'stato' => $h['stato'], 'statoNome' => MD_STATI[$h['stato']] ?? $h['stato']],
        db()->query("SELECT h.id, h.anno, h.numero, h.stato, t.codice, t.nome FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id WHERE h.prestazione_id = $pid AND h.stato <> 'annullato' ORDER BY h.id")->fetchAll());
}
