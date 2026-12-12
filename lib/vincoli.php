<?php
/**
 * Vincoli del database allineati con quelli del programma (v121).
 * - Programma → database: i collegamenti che il programma controlla (USI_RECORD, campi *_id) diventano chiavi esterne;
 *   dove il programma blocca la cancellazione, il database fa lo stesso (RESTRICT al posto di CASCADE / SET NULL);
 *   le validazioni dei valori (date, importi, ore, percentuali, sì/no) diventano vincoli CHECK.
 * - Database → programma: usi_record() legge anche le chiavi esterne del database (blocco delle cancellazioni con il messaggio
 *   «è usato in …»), e gli errori dei vincoli diventano messaggi chiari (vincolo_messaggio()).
 * Nessun vincolo si aggiunge se i dati attuali non lo rispettano: resta nel registro (vincoli_v121) con il motivo.
 */
if (!defined('PREVISTO')) exit;

/** Nuove chiavi esterne: [tabella, colonna, tabella di riferimento, ON DELETE]. */
const DB_FK_NUOVE = [
    // azienda e divisione (non si eliminano)
    ['prj_import_excel', 'azienda_id', 'aziende', 'RESTRICT'], ['piano_conti', 'azienda_id', 'aziende', 'RESTRICT'], ['storico_modifiche', 'azienda_id', 'aziende', 'RESTRICT'],
    ['contratti_modelli', 'azienda_id', 'aziende', 'RESTRICT'], ['destinazioni', 'azienda_id', 'aziende', 'RESTRICT'], ['listini', 'azienda_id', 'aziende', 'RESTRICT'],
    ['import_file', 'azienda_id', 'aziende', 'RESTRICT'], ['prj_corse', 'azienda_id', 'aziende', 'RESTRICT'], ['notifiche', 'azienda_id', 'aziende', 'RESTRICT'],
    ['prj_analitica', 'azienda_id', 'aziende', 'RESTRICT'], ['clienti', 'azienda_id', 'aziende', 'RESTRICT'], ['preventivi_modelli', 'azienda_id', 'aziende', 'RESTRICT'],
    ['articoli', 'azienda_id', 'aziende', 'RESTRICT'], ['prj_vds_map', 'azienda_id', 'aziende', 'RESTRICT'], ['posta_arrivo', 'azienda_id', 'aziende', 'RESTRICT'],
    ['mesi_analitica', 'azienda_id', 'aziende', 'RESTRICT'], ['str_prog_log', 'azienda_id', 'aziende', 'RESTRICT'], ['assenze_giornata', 'azienda_id', 'aziende', 'RESTRICT'],
    ['doc_categorie', 'divisione_id', 'divisioni', 'RESTRICT'], ['aree', 'divisione_id', 'divisioni', 'RESTRICT'], ['notifiche', 'divisione_id', 'divisioni', 'RESTRICT'],
    // anagrafiche: il programma blocca la cancellazione se usate
    ['utenti_accessi', 'area_id', 'aree', 'RESTRICT'],
    ['movimenti_analitici', 'cliente_id', 'clienti', 'RESTRICT'], ['movimenti_analitici', 'destinazione_id', 'destinazioni', 'RESTRICT'],
    ['movimenti_analitici', 'servizio_id', 'servizi', 'RESTRICT'], ['movimenti_analitici', 'area_id', 'aree', 'RESTRICT'],
    ['rate_fatturazione', 'cliente_fatt_id', 'clienti', 'RESTRICT'], ['rate_fatturazione', 'canone_id', 'canoni', 'RESTRICT'], ['rate_fatturazione', 'contratto_id', 'contratti', 'RESTRICT'],
    ['contratti', 'cliente_fatt_id', 'clienti', 'RESTRICT'], ['canoni', 'contratto_id', 'contratti', 'RESTRICT'], ['canoni', 'frequenza_id', 'frequenze_fatturazione', 'RESTRICT'],
    ['canoni', 'conto_ricavo_id', 'piano_conti', 'RESTRICT'], ['prj_vds_map', 'conto_id', 'piano_conti', 'RESTRICT'], ['preventivi', 'contratto_id', 'contratti', 'RESTRICT'],
    ['collegamenti_extra', 'cantiere_id', 'cantieri', 'RESTRICT'],
    ['rda_eventi', 'utente_id', 'utenti', 'RESTRICT'], ['rda_messaggi', 'utente_id', 'utenti', 'RESTRICT'], ['segnalazioni', 'responsabile_id', 'utenti', 'RESTRICT'],
    ['dipendenti', 'taglia_scarpe_id', 'str_tabelle', 'RESTRICT'], ['dipendenti', 'taglia_giubbotto_id', 'str_tabelle', 'RESTRICT'],
    ['dipendenti', 'taglia_maglia_id', 'str_tabelle', 'RESTRICT'], ['dipendenti', 'taglia_pantaloni_id', 'str_tabelle', 'RESTRICT'],
    ['str_prestazioni', 'furgone_id', 'mezzi', 'RESTRICT'], ['mezzi', 'caposquadra_id', 'dipendenti', 'RESTRICT'],
    ['str_cont_giorni', 'aq_id', 'str_accordi_quadro', 'RESTRICT'], ['str_cont_giorni', 'att_id', 'str_attuativi', 'RESTRICT'],
    ['contratti', 'modello_id', 'contratti_modelli', 'SET NULL'], ['preventivi', 'modello_id', 'preventivi_modelli', 'SET NULL'],
    // collegamenti che il programma toglie quando l'oggetto collegato sparisce (azzeramento, budget eliminati)
    ['movimenti_analitici', 'canone_id', 'canoni', 'SET NULL'], ['assunzioni', 'budget_id', 'budget_ore', 'SET NULL'], ['righe_mese', 'budget_id', 'budget_ore', 'SET NULL'],
    ['preventivi', 'richiesta_id', 'richieste_extra', 'SET NULL'], ['posta_arrivo', 'richiesta_id', 'richieste_extra', 'SET NULL'], ['posta_arrivo', 'segnalazione_id', 'segnalazioni', 'SET NULL'],
    ['import_file', 'allegato_id', 'allegati', 'SET NULL'], ['import_file', 'categoria_id', 'doc_categorie', 'SET NULL'],
    // dati derivati: spariscono con l'oggetto
    ['notifiche', 'rda_id', 'rda', 'CASCADE'], ['str_evento_avvisi', 'dipendente_id', 'dipendenti', 'CASCADE'],
];
/** Riferimenti orfani che si possono togliere prima di mettere il vincolo (registro con gli id): solo dati di servizio. */
const DB_ORFANI_NULL = ['import_file.categoria_id'];
/** Chiavi esterne esistenti che il programma tratta come «blocca se usato»: diventano RESTRICT (prima CASCADE o SET NULL). */
const DB_FK_RESTRICT = [
    ['str_segn_doc', 'cliente_id'], ['cantieri', 'cliente_fatt_id'], ['listini', 'cliente_id'], ['canoni', 'cantiere_id'], ['assunzioni', 'cantiere_id'],
    ['righe_mese', 'cantiere_id'], ['ore_registro', 'cantiere_id'], ['listini', 'cantiere_id'], ['budget_mat', 'cantiere_id'], ['movimenti_analitici', 'dipendente_id'],
    ['assenze_giornata', 'dipendente_id'], ['str_prog_membri', 'dipendente_id'], ['cantieri', 'destinazione_id'], ['richiesta_righe', 'listino_id'],
    ['articoli_fornitori', 'fornitore_id'], ['richiesta_righe', 'articolo_id'], ['md_righe', 'voce_id'], ['articoli', 'conto_id'], ['doc_categorie', 'padre_id'],
    ['allegati', 'categoria_id'], ['mezzi', 'padre_id'], ['documenti_mezzi', 'mezzo_id'], ['documenti_mezzi', 'attrezzatura_id'],
];
/** Vincoli sui valori: nome => [tabella, condizione, messaggio]. Le stesse regole che il programma controlla nei salvataggi. */
const DB_CHECK = [
    'ck_cant_prev' => ['cantieri', 'prev_inizio IS NULL OR prev_fine IS NULL OR prev_fine >= prev_inizio', 'La fine prevista del cantiere è prima dell\'inizio.'],
    'ck_cant_prog' => ['cantieri', 'prog_inizio IS NULL OR prog_fine IS NULL OR prog_fine >= prog_inizio', 'La fine programmata del cantiere è prima dell\'inizio.'],
    'ck_cant_eff' => ['cantieri', 'eff_inizio IS NULL OR eff_fine IS NULL OR eff_fine >= eff_inizio', 'La fine effettiva del cantiere è prima dell\'inizio.'],
    'ck_cant_pkm' => ['cantieri', '(pkm_da IS NULL OR pkm_da >= 0) AND (pkm_a IS NULL OR pkm_a >= 0)', 'Le progressive chilometriche non possono essere negative.'],
    'ck_cant_coord' => ['cantieri', '(latitudine IS NULL OR latitudine BETWEEN -90 AND 90) AND (longitudine IS NULL OR longitudine BETWEEN -180 AND 180) AND (latitudine_fine IS NULL OR latitudine_fine BETWEEN -90 AND 90) AND (longitudine_fine IS NULL OR longitudine_fine BETWEEN -180 AND 180)', 'Coordinate del cantiere non valide.'],
    'ck_aq_date' => ['str_accordi_quadro', '(data_inizio IS NULL OR data_scadenza IS NULL OR data_scadenza >= data_inizio) AND (importo IS NULL OR importo >= 0)', 'Accordo quadro: la scadenza è prima dell\'inizio o l\'importo è negativo.'],
    'ck_att_date' => ['str_attuativi', '(data_inizio IS NULL OR data_scadenza IS NULL OR data_scadenza >= data_inizio) AND (importo IS NULL OR importo >= 0)', 'Attuativo: la scadenza è prima dell\'inizio o l\'importo è negativo.'],
    'ck_odl_date' => ['str_odl', '(data_inizio IS NULL OR data_scadenza IS NULL OR data_scadenza >= data_inizio) AND (importo IS NULL OR importo >= 0)', 'ODL: la scadenza è prima dell\'inizio o l\'importo è negativo.'],
    'ck_listini_date' => ['listini', 'valido_dal IS NULL OR valido_al IS NULL OR valido_al >= valido_dal', 'Listino: la data «valido al» è prima di «valido dal».'],
    'ck_doc_scad' => ['documenti', 'data_doc IS NULL OR scadenza IS NULL OR scadenza >= data_doc', 'La scadenza del documento è prima della sua data.'],
    'ck_contr' => ['contratti', '(decorrenza IS NULL OR scadenza IS NULL OR scadenza >= decorrenza) AND (valore_annuo IS NULL OR valore_annuo >= 0) AND (valore_totale IS NULL OR valore_totale >= 0) AND (preavviso_gg IS NULL OR preavviso_gg >= 0)', 'Contratto: la scadenza è prima della decorrenza o un valore è negativo.'],
    'ck_canoni' => ['canoni', '(importo IS NULL OR importo >= 0) AND (inizio IS NULL OR fine IS NULL OR fine >= inizio)', 'Canone: importo negativo o fine prima dell\'inizio.'],
    'ck_cantf_canone' => ['cantieri_facility', 'canone_mensile IS NULL OR canone_mensile >= 0', 'Il canone mensile non può essere negativo.'],
    'ck_freq_mesi' => ['frequenze_fatturazione', 'mesi BETWEEN 1 AND 24', 'Il numero di mesi deve essere tra 1 e 24.'],
    'ck_costi' => ['costi', '(costo IS NULL OR costo >= 0) AND mese BETWEEN 1 AND 12', 'Il costo orario non può essere negativo.'],
    'ck_slist_rib' => ['str_listini', 'ribasso BETWEEN 0 AND 100', 'Il ribasso deve essere tra 0 e 100.'],
    'ck_slr_prezzo' => ['str_listino_righe', 'prezzo >= 0', 'Il prezzo non può essere negativo.'],
    'ck_cont' => ['str_contabilita', 'quantita > 0 AND prezzo >= 0 AND ribasso BETWEEN 0 AND 100', 'Contabilità: la quantità deve essere maggiore di zero, il prezzo non negativo, il ribasso tra 0 e 100.'],
    'ck_prest_q' => ['str_prest_righe', 'quantita IS NULL OR quantita >= 0', 'Le quantità della prestazione non possono essere negative.'],
    'ck_ferie_ore' => ['pers_ferie_giorni', "(tipo = 'ferie' AND ore IS NULL) OR (tipo = 'permesso' AND ore BETWEEN 0.25 AND 12)", 'Il permesso va indicato in ore (da 0,25 a 12); le ferie a giornata.'],
    'ck_aliq' => ['aliquote_iva', 'aliquota BETWEEN 0 AND 100', 'L\'aliquota deve essere tra 0 e 100.'],
    'ck_timb_coord' => ['str_timbrature', '(lat IS NULL OR lat BETWEEN -90 AND 90) AND (lon IS NULL OR lon BETWEEN -180 AND 180)', 'Posizione della timbratura non valida.'],
    'ck_pos_coord' => ['app_posizioni', 'lat BETWEEN -90 AND 90 AND lon BETWEEN -180 AND 180', 'Posizione non valida.'],
    'ck_artforn_prezzo' => ['articoli_fornitori', 'prezzo IS NULL OR prezzo >= 0', 'Il prezzo del fornitore non può essere negativo.'],
    'ck_richr' => ['richiesta_righe', '(quantita IS NULL OR quantita >= 0) AND (prezzo IS NULL OR prezzo >= 0)', 'Quantità e prezzi non possono essere negativi.'],
    'ck_lisr_prezzo' => ['listino_righe', 'prezzo IS NULL OR prezzo >= 0', 'Il prezzo del listino non può essere negativo.'],
    'ck_mdt_num' => ['md_teste', 'anno BETWEEN 2000 AND 2100 AND numero >= 1 AND revisione >= 0', 'Anno o numero del documento non validi.'],
    'ck_prog_date' => ['str_prog_squadre', 'inizio_data IS NULL OR fine_data IS NULL OR fine_data >= inizio_data', 'La fine dei lavori è prima dell\'inizio.'],
];

/** v121: chiavi esterne, regole di cancellazione e vincoli sui valori; colonna calcolata dei nominativi; viste ricreate con la stessa collation. */
function vincoli_applica(PDO $pdo, string $T): void
{
    $log = [];
    $fkDi = function (string $t, string $c) use ($pdo): ?array {
        $st = $pdo->prepare("SELECT k.CONSTRAINT_NAME n, k.REFERENCED_TABLE_NAME p, r.DELETE_RULE d FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r
            ON r.CONSTRAINT_SCHEMA = k.TABLE_SCHEMA AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME AND r.TABLE_NAME = k.TABLE_NAME WHERE k.TABLE_SCHEMA = DATABASE() AND k.TABLE_NAME = ? AND k.COLUMN_NAME = ? AND k.REFERENCED_TABLE_NAME IS NOT NULL");
        $st->execute([$t, $c]); return $st->fetch() ?: null;
    };
    $base = fn(string $t) => (string)$pdo->query('SELECT TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ' . $pdo->quote($t))->fetchColumn() === 'BASE TABLE';
    // nuove chiavi esterne
    foreach (DB_FK_NUOVE as [$t, $c, $p, $od]) {
        if (!$base($t) || !$base($p) || !colonna_esiste($t, $c) || $fkDi($t, $c)) continue;
        $orf = $pdo->query("SELECT x.`$c` FROM `$t` x LEFT JOIN `$p` y ON y.id = x.`$c` WHERE x.`$c` IS NOT NULL AND y.id IS NULL")->fetchAll(PDO::FETCH_COLUMN);
        if ($orf && in_array("$t.$c", DB_ORFANI_NULL, true)) { $pdo->exec("UPDATE `$t` x LEFT JOIN `$p` y ON y.id = x.`$c` SET x.`$c` = NULL WHERE x.`$c` IS NOT NULL AND y.id IS NULL"); $log[] = "$t.$c: " . count($orf) . ' riferimenti a ' . $p . ' inesistenti tolti (' . implode(',', array_slice(array_unique($orf), 0, 30)) . ')'; $orf = []; }
        if ($orf) { $log[] = "$t.$c → $p non aggiunta: " . count($orf) . ' righe puntano a record che non esistono (' . implode(',', array_slice(array_unique($orf), 0, 15)) . ')'; continue; }
        $pdo->exec("ALTER TABLE `$t` ADD CONSTRAINT `fk_v121_" . substr(md5("$t.$c"), 0, 10) . "` FOREIGN KEY (`$c`) REFERENCES `$p`(id) ON DELETE $od");
    }
    // regole di cancellazione allineate al programma
    foreach (DB_FK_RESTRICT as [$t, $c]) {
        $f = $fkDi($t, $c); if (!$f || in_array($f['d'], ['RESTRICT', 'NO ACTION'], true)) continue;
        $pdo->exec("ALTER TABLE `$t` DROP FOREIGN KEY `{$f['n']}`");
        $pdo->exec("ALTER TABLE `$t` ADD CONSTRAINT `{$f['n']}` FOREIGN KEY (`$c`) REFERENCES `{$f['p']}`(id) ON DELETE RESTRICT");
    }
    // vincoli sui valori (solo se i dati li rispettano)
    $ckEsiste = fn(string $t, string $n) => (bool)$pdo->query('SELECT 1 FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = ' . $pdo->quote($t) . ' AND CONSTRAINT_NAME = ' . $pdo->quote($n) . " AND CONSTRAINT_TYPE = 'CHECK'")->fetchColumn();
    foreach (DB_CHECK as $n => [$t, $e, $m]) {
        if (!$base($t) || $ckEsiste($t, $n)) continue;
        try { $k = (int)$pdo->query("SELECT COUNT(*) FROM `$t` WHERE NOT ($e)")->fetchColumn(); } catch (Throwable $x) { $log[] = "$n non aggiunto: " . mb_substr($x->getMessage(), 0, 120); continue; }
        if ($k) { $log[] = "$n non aggiunto: $k righe non lo rispettano"; continue; }
        $pdo->exec("ALTER TABLE `$t` ADD CONSTRAINT `$n` CHECK ($e)");
    }
    // sì/no: le colonne TINYINT(1) valgono solo 0 o 1 (come le scrive il programma)
    $B = [];
    foreach ($pdo->query("SELECT c.TABLE_NAME t, c.COLUMN_NAME c FROM information_schema.COLUMNS c JOIN information_schema.TABLES x ON x.TABLE_SCHEMA = c.TABLE_SCHEMA AND x.TABLE_NAME = c.TABLE_NAME
        WHERE c.TABLE_SCHEMA = DATABASE() AND x.TABLE_TYPE = 'BASE TABLE' AND c.COLUMN_TYPE = 'tinyint(1)' AND IFNULL(c.GENERATION_EXPRESSION, '') = ''") as $r) $B[$r['t']][$r['c']] = 1;
    foreach ($B as $t => $C) {
        $add = [];
        foreach (array_keys($C) as $c) {
            $n = 'ck_b_' . substr($t, 0, 30) . '_' . substr($c, 0, 24); if ($ckEsiste($t, $n)) continue;
            $k = (int)$pdo->query("SELECT COUNT(*) FROM `$t` WHERE `$c` NOT IN (0, 1)")->fetchColumn();
            if ($k) { $log[] = "$t.$c (sì/no): $k righe con valori diversi da 0 e 1"; continue; }
            $add[] = "ADD CONSTRAINT `$n` CHECK (`$c` IN (0, 1))";
        }
        if ($add) $pdo->exec("ALTER TABLE `$t` " . implode(', ', $add));
    }
    // nominativo normalizzato del dipendente: calcolato dal database (prima lo scriveva il programma, anche con il solo cognome)
    $g = $pdo->query("SELECT GENERATION_EXPRESSION FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'dipendenti' AND COLUMN_NAME = 'nominativo_norm'")->fetchColumn();
    if ($g === null || $g === '' || $g === false) {
        $diff = (int)$pdo->query("SELECT COUNT(*) FROM dipendenti WHERE nominativo_norm <> UPPER(TRIM(REGEXP_REPLACE(CONCAT(cognome, ' ', nome), '\\\\s+', ' ')))")->fetchColumn();
        if ($diff) $log[] = "dipendenti.nominativo_norm: $diff nominativi normalizzati diversi da cognome + nome (ricalcolati)";
        $idx = $pdo->query("SELECT DISTINCT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'dipendenti' AND COLUMN_NAME = 'nominativo_norm'")->fetchAll(PDO::FETCH_COLUMN);
        $def = [];
        foreach ($idx as $i) { $col = $pdo->query("SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) c, MAX(NON_UNIQUE) nu FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'dipendenti' AND INDEX_NAME = " . $pdo->quote($i))->fetch();
            $def[] = ((int)$col['nu'] ? 'ADD KEY' : 'ADD UNIQUE KEY') . " `$i` (" . implode(', ', array_map(fn($x) => "`$x`", explode(',', $col['c']))) . ')'; }
        $pdo->exec('ALTER TABLE dipendenti ' . implode('', array_map(fn($i) => "DROP INDEX `$i`, ", $idx)) . "DROP COLUMN nominativo_norm");
        $pdo->exec("ALTER TABLE dipendenti ADD nominativo_norm VARCHAR(160) AS (UPPER(TRIM(REGEXP_REPLACE(CONCAT(cognome, ' ', nome), '\\\\s+', ' ')))) STORED AFTER nominativo" . ($def ? ', ' . implode(', ', $def) : ''));
    }
    // registro della vecchia conversione in maiuscolo: archiviato in un file, poi tolto
    if (tabella_esiste('conv_maiuscole')) {
        $dir = cartella_allegati() . '/archivio'; @mkdir($dir, 0750, true); if (!is_file("$dir/.htaccess")) @file_put_contents("$dir/.htaccess", "Require all denied\n");
        $R = $pdo->query('SELECT * FROM conv_maiuscole')->fetchAll();
        if (file_put_contents("$dir/conv_maiuscole_v121.json", json_encode($R, JSON_UNESCAPED_UNICODE)) !== false) { $pdo->exec('DROP TABLE conv_maiuscole'); $log[] = 'conv_maiuscole: ' . count($R) . ' righe archiviate in allegati/archivio/conv_maiuscole_v121.json'; }
    }
    // vecchio link personale di timbratura (sostituito dall'app): codici cancellati, colonna tolta
    if (colonna_esiste('dipendenti', 'token_timbra')) {
        $n = (int)$pdo->query("SELECT COUNT(*) FROM dipendenti WHERE token_timbra IS NOT NULL AND token_timbra <> ''")->fetchColumn();
        $pdo->exec('ALTER TABLE dipendenti DROP COLUMN token_timbra'); $log[] = "link personali di timbratura disattivati: $n";
    }
    // viste ricreate con la collation della connessione (utf8mb4_unicode_ci), senza l'utente che le ha create
    // le viste dei dipendenti (d.*) vanno ridefinite dopo le modifiche alle colonne, le altre si ricreano dalla definizione salvata
    riorg_viste_dipendenti($pdo);
    require_once __DIR__ . '/backup_db.php';
    foreach (backup_db_viste($pdo) as $v => $sql) { $pdo->exec("DROP VIEW IF EXISTS `$v`"); $pdo->exec($sql); }
    foreach (array_chunk($log, 1) as [$l]) $pdo->prepare("INSERT INTO registro (utente, azione, dettaglio) VALUES ('sistema', 'vincoli_v121', ?)")->execute([mb_substr($l, 0, 255)]);
}

/* ---------------- database → programma ---------------- */
/** Etichette delle tabelle per i messaggi (dove sono usati i record). */
const TAB_ETICHETTE = ['str_prest_strade' => 'dati stradali dei documenti prestazione', 'off_officine' => 'officine (garanzia)', 'off_mezzi' => 'dati d\'officina dei mezzi (garanzia, proprietario)', 'off_letture' => 'letture di km e ore', 'cv_conti' => 'conversioni (Project, Odoo)', 'cv_iva' => 'conversioni (Project, Odoo)', 'cv_pagamenti' => 'conversioni (Project, Odoo)', 'cv_banche' => 'conversioni (Project, Odoo)', 'cv_clienti' => 'conversioni (Project, Odoo)', 'cv_fornitori' => 'conversioni (Project, Odoo)',
    
    'docaz_testi' => 'testi della documentazione aziendale', 'docaz_revisioni' => 'revisioni della documentazione aziendale',
    'fi_test' => 'test mensili sulla sicurezza', 'azioni_correttive' => 'azioni correttive (formazione, accessori di sollevamento, visite in cantiere)', 'vs_visite' => 'visite di sicurezza in cantiere', 'vs_righe' => 'voci verificate nelle visite in cantiere', 'vs_voci' => 'voci della checklist delle visite', 'fi_refresh' => 'refresh formativi', 'fi_refresh_part' => 'esiti dei refresh formativi', 'fi_domande' => 'domande della formazione modificate o aggiunte',
    'md_teste' => 'documenti', 'md_righe' => 'righe di documenti', 'cantieri' => 'cantieri', 'dipendenti' => 'dipendenti', 'documenti_personale' => 'documenti del personale',
    'documenti_mezzi' => 'documenti dei mezzi', 'str_prest_righe' => 'righe di documenti prestazione', 'str_prestazioni' => 'documenti prestazione', 'str_prog_membri' => 'squadre programmate',
    'str_prog_materiali' => 'materiali della programmazione', 'str_timbrature' => 'timbrature', 'app_dispositivi' => 'telefoni dell\'app', 'str_hr_lettere' => 'lettere di assunzione',
    'articoli' => 'articoli', 'mezzi' => 'mezzi', 'attrezzature' => 'attrezzature', 'rda' => 'richieste d\'acquisto', 'gas_movimenti' => 'movimenti del gasolio',
    'sto_cont_rapportini' => 'rapportini dello storico contabilità', 'sto_cont_righe' => 'righe dello storico contabilità', 'str_contabilita' => 'righe di contabilità',
    'listino_righe' => 'righe di listino', 'org_nodi' => 'caselle dell\'organigramma', 'org_nodi_persone' => 'persone nell\'organigramma', 'nomine' => 'nomine', 'org_esterni' => 'persone esterne', 'listini' => 'listini', 'articoli_ultimo_acquisto' => 'ultimi prezzi d\'acquisto', 'canoni' => 'canoni', 'rate_fatturazione' => 'rate fatturate', 'movimenti_analitici' => 'movimenti di analitica', 'allegati' => 'documenti allegati',
    'utenti_accessi' => 'accessi degli utenti', 'doc_tipi_personale' => 'tipi di documento del personale', 'doc_tipi_mezzi' => 'tipi di documento dei mezzi', 'cittadinanze_lingue' => 'cittadinanze', 'divisioni_funzioni' => 'funzioni delle divisioni',
];
function tab_etichetta(string $t): string { return TAB_ETICHETTE[$t] ?? str_replace('_', ' ', preg_replace('/^(str_|v_)/', '', $t)); }
/** Tabelle e colonne che puntano a $tab con un vincolo che blocca la cancellazione. */
function fk_figli(string $tab): array
{
    static $c = null;
    if ($c === null) { $c = [];
        foreach (db()->query("SELECT k.TABLE_NAME t, k.COLUMN_NAME c, k.REFERENCED_TABLE_NAME p FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r
            ON r.CONSTRAINT_SCHEMA = k.TABLE_SCHEMA AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME AND r.TABLE_NAME = k.TABLE_NAME
            WHERE k.TABLE_SCHEMA = DATABASE() AND k.REFERENCED_TABLE_NAME IS NOT NULL AND k.REFERENCED_COLUMN_NAME = 'id' AND r.DELETE_RULE IN ('RESTRICT', 'NO ACTION')") as $r) $c[$r['p']][] = [$r['t'], $r['c']]; }
    return $c[$tab] ?? [];
}
/** Messaggio chiaro per un errore di vincolo del database (null se non è un errore di vincolo). */
function vincolo_messaggio(PDOException $e): ?string
{
    $m = $e->getMessage(); $code = (int)($e->errorInfo[1] ?? 0);
    if ($code === 4025 || str_contains($m, 'CONSTRAINT `ck_')) {
        if (preg_match('/CONSTRAINT `([^`]+)` failed/', $m, $x)) {
            if (isset(DB_CHECK[$x[1]])) return DB_CHECK[$x[1]][2];
            if (isset(LISTINI_CHECK[$x[1]])) return LISTINI_CHECK[$x[1]];
            if (str_starts_with($x[1], 'ck_b_')) return 'Valore non valido: i campi sì/no accettano solo sì o no.';
        }
        return 'Valore non ammesso dalle regole dei dati.';
    }
    if ($code === 1451 || str_contains($m, 'Cannot delete or update a parent row')) {
        $t = preg_match('/a foreign key constraint fails \(`[^`]+`\.`([^`]+)`/', $m, $x) ? $x[1] : '';
        return 'Non si può eliminare: è usato in ' . ($t ? tab_etichetta($t) : 'altri dati') . '. Disattivalo, oppure elimina prima ciò che lo usa.';
    }
    if ($code === 1452 || str_contains($m, 'Cannot add or update a child row')) {
        $p = preg_match('/REFERENCES `([^`]+)`/', $m, $x) ? $x[1] : '';
        return 'Il dato fa riferimento a un record che non esiste più' . ($p ? ' (' . tab_etichetta($p) . ')' : '') . ', forse eliminato nel frattempo: ricarica la pagina e riprova.';
    }
    if ($code === 1062 || str_contains($m, 'Duplicate entry')) {
        $v = preg_match("/Duplicate entry '([^']*)'/", $m, $x) ? mb_substr(str_replace('-', ' ', $x[1]), 0, 80) : '';
        return 'Esiste già un elemento con questo valore' . ($v !== '' ? " ($v)" : '') . ': i codici e i nomi devono essere unici.';
    }
    if ($code === 1048 && preg_match("/Column '([^']+)' cannot be null/", $m, $x)) return 'Manca un dato obbligatorio (' . str_replace('_', ' ', $x[1]) . ').';
    return null;
}

/* ---------------- v123: chi ha creato il record e quando ---------------- */
/** Anagrafiche, testate e record inseriti uno per uno. Esclusi (vedi docs/RIORGANIZZAZIONE_DB.md): righe dei documenti e righe riscritte
 *  a ogni salvataggio (il chi e quando è sulla testata), righe importate in massa (c'è l'importazione), tabelle di collegamento,
 *  configurazione e registri, estensioni 1:1 di un'altra tabella. */
const DB_CREAZIONE = ['allegati', 'app_dispositivi', 'articoli', 'articoli_classi', 'articoli_tipi', 'assunzioni', 'attrezzature', 'aree', 'aziende',
    'budget_mat', 'budget_ore', 'canoni', 'cantieri', 'clienti', 'costi', 'destinazioni', 'dipendenti', 'divisioni', 'doc_categorie', 'doc_tipi_mezzi',
    'doc_tipi_personale', 'festivi', 'fornitori', 'frequenze_fatturazione', 'gas_badge', 'gas_cisterne', 'giustificativi', 'import_file', 'listini',
    'md_causali', 'md_tipi', 'mezzi', 'mezzi_classi', 'mezzi_modelli', 'piano_conti', 'servizi', 'str_accordi_quadro', 'str_alloggi', 'str_anomalie',
    'str_attuativi', 'str_autostrade', 'str_ccnl', 'str_ccnl_livelli', 'str_eventi', 'str_forn_listino', 'str_hr_modelli', 'str_hr_richieste',
    'str_listini', 'str_magazzini', 'str_odl', 'str_sic_schede', 'str_squadre_tipo', 'str_tabelle', 'str_tipi_lavorazione', 'tipi_fornitore',
    'tipi_segnalazione', 'utenti', 'org_esterni', 'org_schemi', 'org_nodi', 'nomine_tipi', 'nomine'];   // dalla v125 anche organigramma e nomine
/** Tabelle che avevano già creato_da (prima della v123): anche qui l'autore lo aggiunge il programma se l'istruzione non lo indica. */
const DB_CREATO_DA_PRIMA = ['contratti_modelli', 'documenti', 'gas_dichiarazioni', 'gas_misure', 'gas_movimenti', 'md_teste', 'movimenti_analitici', 'preventivi_modelli',
    'prj_corse', 'prj_import_excel', 'rate_fatturazione', 'str_hr_lettere', 'str_movimenti', 'str_prog_versioni', 'str_segn_doc', 'off_officine', 'off_mezzi', 'off_letture', 'off_cause', 'off_lavorazioni', 'off_odl_ritiro', 'off_odl_eventi', 'off_motivi', 'off_odl_scostamenti', 'off_controlli', 'off_solleciti', 'forn_portali'];   // v350: officina
/**
 * Chi crea il record: ogni INSERT … VALUES su queste tabelle che non indica creato_da lo riceve dal programma (IgsaPDO in core.php),
 * con il valore della variabile di sessione @igsa_utente (l'utente collegato, «app:…» dall'app, «sistema» altrimenti).
 * Non si usa un valore predefinito con la variabile: MariaDB lo calcola una volta per tabella e lo riusa tra le connessioni.
 */
function sql_creato_da(string $q): string
{
    static $T = null;
    if (strncasecmp(ltrim($q), 'INSERT', 6) !== 0) return $q;
    if (!preg_match('/^\s*INSERT\s+(?:IGNORE\s+)?INTO\s+`?(\w+)`?\s*\(([^()]*)\)\s*VALUES\s*/is', $q, $m)) return $q;
    $T ??= array_flip(array_merge(DB_CREAZIONE, DB_CREATO_DA_PRIMA));
    if (!isset($T[$m[1]]) || preg_match('/(^|[\s,`])creato_da([\s,`]|$)/i', $m[2])) return $q;
    // le tuple di VALUES: parentesi bilanciate, senza guardare dentro le stringhe
    $i = strlen($m[0]); $n = strlen($q); $out = substr($q, 0, $i - strlen($m[0])) . rtrim(substr($m[0], 0, strrpos($m[0], ')'))) . ', creato_da) VALUES ';
    $prima = true;
    while (true) {
        while ($i < $n && ctype_space($q[$i])) $i++;
        if ($i >= $n || $q[$i] !== '(') return $q;
        $liv = 0; $j = $i; $str = null;
        for (; $j < $n; $j++) {
            $c = $q[$j];
            if ($str !== null) { if ($c === '\\') { $j++; continue; } if ($c === $str) $str = null; continue; }
            if ($c === "'" || $c === '"') { $str = $c; continue; }
            if ($c === '(') $liv++;
            elseif ($c === ')') { $liv--; if ($liv === 0) break; }
        }
        if ($j >= $n) return $q;
        $out .= ($prima ? '' : ', ') . substr($q, $i, $j - $i) . ", COALESCE(@igsa_utente, ''))";
        $prima = false; $i = $j + 1;
        while ($i < $n && ctype_space($q[$i])) $i++;
        if ($i < $n && $q[$i] === ',') { $i++; continue; }
        return $out . ($i < $n ? ' ' . substr($q, $i) : '');
    }
}
function creazione_colonne(PDO $pdo, string $T): void
{
    $log = []; $nAgg = 0; $nDef = 0;
    $col = fn(string $t, string $c) => $pdo->query("SELECT COLUMN_DEFAULT, IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = " . $pdo->quote($t) . " AND COLUMN_NAME = " . $pdo->quote($c))->fetch();
    // tutte le tabelle che hanno (o avranno) creato e creato_da: il database li compila da solo
    $tutte = array_unique(array_merge(DB_CREAZIONE, $pdo->query("SELECT DISTINCT TABLE_NAME FROM information_schema.COLUMNS c JOIN information_schema.TABLES t USING (TABLE_SCHEMA, TABLE_NAME)
        WHERE c.TABLE_SCHEMA = DATABASE() AND t.TABLE_TYPE = 'BASE TABLE' AND c.COLUMN_NAME IN ('creato', 'creato_da')")->fetchAll(PDO::FETCH_COLUMN)));
    sort($tutte);
    foreach ($tutte as $t) {
        if (!tabella_esiste($t)) continue;
        $nuova = in_array($t, DB_CREAZIONE, true); $add = [];
        // le colonne nuove partono vuote per i record che ci sono già (data e autore non si conoscono: niente dati inventati)
        if ($nuova && !$col($t, 'creato')) $add[] = 'ADD creato DATETIME NULL';
        if ($nuova && !$col($t, 'creato_da')) $add[] = "ADD creato_da VARCHAR(60) NOT NULL DEFAULT ''";
        if ($add) { $pdo->exec("ALTER TABLE `$t` " . implode(', ', $add)); $nAgg++; }
        // da qui in avanti: data e ora dal database (l'autore lo aggiunge il programma, sql_creato_da)
        if (($c = $col($t, 'creato')) && stripos((string)$c['COLUMN_DEFAULT'], 'current_timestamp') === false) { $pdo->exec("ALTER TABLE `$t` ALTER COLUMN creato SET DEFAULT CURRENT_TIMESTAMP"); $nDef++; }
    }
    // dove c'è la traccia vera (storico delle modifiche: «nuovo»), data e autore dei record già esistenti
    $rec = 0;
    if (tabella_esiste('storico_modifiche')) foreach ($pdo->query("SELECT tabella, record_id, MIN(quando) q, SUBSTRING_INDEX(GROUP_CONCAT(utente ORDER BY quando), ',', 1) u FROM storico_modifiche WHERE azione = 'nuovo' GROUP BY tabella, record_id")->fetchAll() as $r) {
        if (!in_array($r['tabella'], DB_CREAZIONE, true) || !colonna_esiste($r['tabella'], 'creato')) continue;
        $st = $pdo->prepare("UPDATE `{$r['tabella']}` SET creato = ?, creato_da = ? WHERE id = ? AND creato IS NULL"); $st->execute([$r['q'], mb_substr((string)$r['u'], 0, 60), $r['record_id']]); $rec += $st->rowCount();
    }
    // le viste con d.* / k.* prendono le colonne nuove
    riorg_viste_dipendenti($pdo); riorg_viste_cantieri($pdo);
    $log[] = "creato e creato_da: aggiunti in $nAgg tabelle, data automatica impostata in $nDef; $rec record esistenti datati dallo storico delle modifiche";
    foreach ($log as $l) $pdo->prepare("INSERT INTO registro (utente, azione, dettaglio) VALUES ('sistema', 'creazione_v123', ?)")->execute([mb_substr($l, 0, 255)]);
}

