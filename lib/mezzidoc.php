<?php
/**
 * Documenti dei mezzi e delle attrezzature (divisione stradale), con la stessa organizzazione dei documenti del personale:
 * tipi documentali (mezzi_doc_tipi), documenti nella testata unica `documenti` (genere 'mezzo') con l'estensione documenti_mezzi,
 * date precedenti nello storico (str_dip_doc_rinnovi, per documento), allegati 'str_mezzodoc'. Le scadenze collegate (bollo, revisione,
 * tachigrafo, assicurazione, leasing) aggiornano la scheda del mezzo. Manuali e CE: allegati del modello (mezzi_modelli, mezzi.modello_id).
 * Dalla v117 nome, gruppo, ordine e attivo dei tipi sono nella categoria (doc_categorie, ambito «mezzi»); mezzi_doc_tipi è una vista.
 */
declare(strict_types=1);

/** Tipi di base: [codice, nome, gruppo, versioni, scadenza del mezzo collegata, nel riepilogo] */
const MZ_DOC_TIPI_BASE = [
    ['libretto', 'Libretto / carta di circolazione e allegato tecnico', 'Circolazione', 'aggiorna', '', 1],
    ['bollo', 'Bollo', 'Circolazione', 'aggiorna', 'scad_bollo', 1],
    ['revisione', 'Revisione', 'Circolazione', 'aggiorna', 'scad_revisione', 1],
    ['tachigrafo', 'Verifica del tachigrafo', 'Circolazione', 'aggiorna', 'scad_tachigrafo', 1],
    ['assicurazione', 'Assicurazione (polizza, contrassegno, carta verde)', 'Circolazione', 'aggiorna', 'scad_assicurazione', 1],
    ['conto_proprio', 'Licenza conto proprio / iscrizione albo', 'Circolazione', 'aggiorna', '', 1],
    ['autorizzazioni', 'Autorizzazioni (manovre, trasporti eccezionali, ASL)', 'Circolazione', 'nuovo', '', 0],
    ['carte', 'Telepass, Viacard e carte carburante', 'Circolazione', 'nuovo', '', 0],
    ['leasing', 'Leasing, noleggio e finanziamento', 'Proprietà', 'nuovo', 'scad_leasing', 1],
    ['proprieta', 'Acquisto, proprietà, immatricolazione e volture', 'Proprietà', 'nuovo', '', 0],
    ['verifica_gru', 'Verifiche periodiche di gru e apparecchi di sollevamento', 'Sicurezza', 'aggiorna', '', 1],
    ['registro_controllo', 'Registro di controllo', 'Sicurezza', 'aggiorna', '', 0],
    ['ce', 'Dichiarazione CE di conformità', 'Sicurezza', 'nuovo', '', 0],
    ['manuale', "Manuali d'uso e manutenzione, cataloghi", 'Tecnici', 'nuovo', '', 0],
    ['garanzia', 'Garanzia', 'Tecnici', 'nuovo', '', 0],
    ['foto', 'Foto del mezzo', 'Tecnici', 'nuovo', '', 0],
    ['manutenzione', 'Manutenzioni e riparazioni (fatture, preventivi)', 'Manutenzione', 'nuovo', '', 0],
    ['sinistro', 'Sinistri', 'Eventi', 'nuovo', '', 0],
    ['multa', 'Multe e verbali', 'Eventi', 'nuovo', '', 0],
    ['comunicazioni', 'Comunicazioni e corrispondenza', 'Altro', 'nuovo', '', 0],
    ['altro', 'Altri documenti del mezzo', 'Altro', 'nuovo', '', 0],
];
/** v208: tipi che si programmano nel calendario e tipi che generano costi (da mandare in pagamento e in un RP); i costi stanno sull'evento, quindi «costi» vuole anche «calendario». */
const MZ_TIPI_CALENDARIO = ['revisione', 'tachigrafo', 'verifica_gru', 'manutenzione', 'bollo', 'assicurazione', 'autorizzazioni', 'registro_controllo'];
const MZ_TIPI_COSTI = ['revisione', 'tachigrafo', 'verifica_gru', 'manutenzione', 'bollo', 'assicurazione', 'autorizzazioni'];
const MZ_CAMPI_SCAD = ['scad_bollo' => 'Scadenza bollo', 'scad_revisione' => 'Scadenza revisione', 'scad_tachigrafo' => 'Scadenza tachigrafo', 'scad_assicurazione' => 'Scadenza assicurazione', 'scad_leasing' => 'Scadenza leasing'];

function mz_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS mezzi_doc_tipi (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, codice VARCHAR(40) NOT NULL, nome VARCHAR(120) NOT NULL, gruppo VARCHAR(40) NOT NULL DEFAULT '',
        campi VARCHAR(255) NOT NULL DEFAULT 'data,scadenza,numero,descrizione', validita_mesi INT NULL, rinnovo VARCHAR(10) NOT NULL DEFAULT 'nuovo', campo_mezzo VARCHAR(30) NOT NULL DEFAULT '',
        in_riepilogo TINYINT(1) NOT NULL DEFAULT 0, ordine INT NOT NULL DEFAULT 0, attivo TINYINT(1) NOT NULL DEFAULT 1, categoria_id INT NULL, UNIQUE KEY u_mzt (azienda_id, codice),
        CONSTRAINT fk_mzt_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_mzt_cat FOREIGN KEY (categoria_id) REFERENCES doc_categorie(id) ON DELETE SET NULL) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS documenti_mezzi (documento_id INT NOT NULL PRIMARY KEY, mezzo_id INT NULL, attrezzatura_id INT NULL, tipo_id INT NOT NULL, prevista DATE NULL, origine VARCHAR(12) NOT NULL DEFAULT 'manuale',
        KEY k_dm_mz (mezzo_id), KEY k_dm_at (attrezzatura_id), KEY k_dm_t (tipo_id),
        CONSTRAINT fk_dm_doc FOREIGN KEY (documento_id) REFERENCES documenti(id) ON DELETE CASCADE, CONSTRAINT fk_dm_mz FOREIGN KEY (mezzo_id) REFERENCES mezzi(id) ON DELETE CASCADE,
        CONSTRAINT fk_dm_at FOREIGN KEY (attrezzatura_id) REFERENCES attrezzature(id) ON DELETE CASCADE, CONSTRAINT fk_dm_t FOREIGN KEY (tipo_id) REFERENCES mezzi_doc_tipi(id)) $T");
    $pdo->exec("CREATE OR REPLACE VIEW v_mz_doc AS SELECT d.id, m.mezzo_id, m.attrezzatura_id, m.tipo_id, d.data_doc AS data, d.scadenza, m.prevista, d.stato, d.numero, d.descrizione, d.note, m.origine, d.azienda_id, d.divisione_id, d.categoria_id, d.creato, d.aggiornato, d.aggiornato_da
        FROM documenti d JOIN documenti_mezzi m ON m.documento_id = d.id");
    $t = $pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'allegati' AND COLUMN_NAME = 'tipo'")->fetchColumn();
    if ($t && !str_contains($t, "'str_mezzodoc'")) $pdo->exec('ALTER TABLE allegati MODIFY tipo ' . str_replace(')', ",'str_mezzodoc')", $t) . ' NOT NULL');
    foreach (['mezzi', 'attrezzature'] as $tab) if (!colonna_esiste($tab, 'modello_cat_id')) $pdo->exec("ALTER TABLE $tab ADD modello_cat_id INT NULL, ADD CONSTRAINT fk_{$tab}_modcat FOREIGN KEY (modello_cat_id) REFERENCES doc_categorie(id) ON DELETE SET NULL");
    // calendario: eventi dei mezzi nello stesso calendario del personale (ambito), con il tipo di documento del mezzo e i mezzi coinvolti
    if (!colonna_esiste('str_eventi', 'ambito')) $pdo->exec("ALTER TABLE str_eventi ADD ambito VARCHAR(10) NOT NULL DEFAULT 'personale' AFTER azienda_id, ADD mz_tipo_id INT NULL AFTER tipo_id, ADD CONSTRAINT fk_ev_mzt FOREIGN KEY (mz_tipo_id) REFERENCES mezzi_doc_tipi(id) ON DELETE SET NULL");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_evento_mezzi (id INT AUTO_INCREMENT PRIMARY KEY, evento_id INT NOT NULL, mezzo_id INT NOT NULL, doc_id INT NULL, doc_creato TINYINT(1) NOT NULL DEFAULT 0, esito VARCHAR(10) NOT NULL DEFAULT '', aggiunto DATETIME NOT NULL,
        UNIQUE KEY uk_evm (evento_id, mezzo_id), KEY k_evm_mz (mezzo_id), CONSTRAINT fk_evm_ev FOREIGN KEY (evento_id) REFERENCES str_eventi(id) ON DELETE CASCADE,
        CONSTRAINT fk_evm_mz FOREIGN KEY (mezzo_id) REFERENCES mezzi(id) ON DELETE CASCADE, CONSTRAINT fk_evm_doc FOREIGN KEY (doc_id) REFERENCES documenti(id) ON DELETE SET NULL) $T");
    if (!colonna_esiste('import_file', 'all_tipo')) $pdo->exec('ALTER TABLE import_file MODIFY doc_id INT NULL, ADD all_tipo VARCHAR(20) NULL, ADD all_ref INT NULL, ADD categoria_id INT NULL, ADD scadenza DATE NULL');
}
/**
 * v208 (schema 130): per tipo di documento dei mezzi «nel calendario» e «genera costi»; eventi anche per le attrezzature; RP del personale o dei mezzi.
 * - doc_tipi_mezzi.calendario / costi (CHECK: costi solo con calendario), valori iniziali da MZ_TIPI_CALENDARIO e MZ_TIPI_COSTI;
 * - str_evento_mezzi: mezzo_id oppure attrezzatura_id (CHECK: uno solo), univoci per evento;
 * - str_rp.ambito (personale | mezzi): un RP contiene costi di un solo ambito; la numerazione resta unica per azienda e anno.
 */
function mz_costi_tabelle(PDO $pdo, string $T): void
{
    if (tabella_esiste('doc_tipi_mezzi') && !colonna_esiste('doc_tipi_mezzi', 'costi')) {
        $pdo->exec('ALTER TABLE doc_tipi_mezzi ADD calendario TINYINT(1) NOT NULL DEFAULT 0, ADD costi TINYINT(1) NOT NULL DEFAULT 0, ADD CONSTRAINT ck_dtm_costi CHECK (costi = 0 OR calendario = 1)');
        $pdo->exec("UPDATE doc_tipi_mezzi SET calendario = 1 WHERE codice IN ('" . implode("','", MZ_TIPI_CALENDARIO) . "')");
        $pdo->exec("UPDATE doc_tipi_mezzi SET costi = 1 WHERE codice IN ('" . implode("','", MZ_TIPI_COSTI) . "') AND calendario = 1");
        // i tipi già usati negli eventi restano programmabili
        $pdo->exec('UPDATE doc_tipi_mezzi t JOIN (SELECT DISTINCT mz_tipo_id FROM str_eventi WHERE mz_tipo_id IS NOT NULL) e ON e.mz_tipo_id = t.id SET t.calendario = 1');
    }
    if (tabella_esiste('str_evento_mezzi') && !colonna_esiste('str_evento_mezzi', 'attrezzatura_id')) {
        $pdo->exec('ALTER TABLE str_evento_mezzi MODIFY mezzo_id INT NULL, ADD attrezzatura_id INT NULL AFTER mezzo_id, ADD UNIQUE KEY uk_eva (evento_id, attrezzatura_id), ADD KEY k_evm_at (attrezzatura_id),
            ADD CONSTRAINT fk_evm_at FOREIGN KEY (attrezzatura_id) REFERENCES attrezzature(id) ON DELETE CASCADE, ADD CONSTRAINT ck_evm_uno CHECK ((mezzo_id IS NULL) <> (attrezzatura_id IS NULL))');
    }
    if (tabella_esiste('str_rp') && !colonna_esiste('str_rp', 'ambito')) {
        $pdo->exec("ALTER TABLE str_rp ADD ambito VARCHAR(10) NOT NULL DEFAULT 'personale' AFTER azienda_id, ADD CONSTRAINT ck_rp_ambito CHECK (ambito IN ('personale', 'mezzi'))");
        $pdo->exec("UPDATE str_rp r SET ambito = 'mezzi' WHERE EXISTS (SELECT 1 FROM str_eventi e WHERE e.rp_id = r.id AND e.ambito = 'mezzi')");
    }
    doc_tipi_viste($pdo);
}
/** Chiave di un mezzo o di un'attrezzatura negli eventi: «m12», «a5» (un numero da solo è un mezzo). */
function mz_chiave($k): array
{
    $k = (string)$k; if (preg_match('/^a(\d+)$/', $k, $x)) return ['attrezzatura_id', (int)$x[1]];
    if (preg_match('/^m?(\d+)$/', $k, $x)) return ['mezzo_id', (int)$x[1]];
    errore('Mezzo o attrezzatura non valido.');
}
/** Tipi di base dei documenti dei mezzi (si creano quelli che mancano). */
function mz_inizializza(int $az): void
{
    static $fatto = []; if (isset($fatto[$az])) return; $fatto[$az] = 1;
    if (!tabella_esiste('doc_tipi_mezzi') || !mz_div($az)) return;
    $n = (int)db()->query("SELECT COUNT(*) FROM doc_tipi_mezzi WHERE azienda_id = $az")->fetchColumn(); if ($n >= count(MZ_DOC_TIPI_BASE)) return;
    foreach (MZ_DOC_TIPI_BASE as $i => $t) doc_tipo_crea('mezzi', $az, $t[0], $t[1], $t[2], ($i + 1) * 10, ['rinnovo' => $t[3], 'campo_mezzo' => $t[4], 'in_riepilogo' => $t[5]] + (colonna_esiste('doc_tipi_mezzi', 'operai') ? ['operai' => in_array($t[0], MZ_TIPI_OPERAI, true) ? 1 : 0] : [])
        + (colonna_esiste('doc_tipi_mezzi', 'costi') ? ['calendario' => in_array($t[0], MZ_TIPI_CALENDARIO, true) ? 1 : 0, 'costi' => in_array($t[0], MZ_TIPI_COSTI, true) ? 1 : 0] : []));
}
function mz_div(int $az): int { return (int)db()->query("SELECT id FROM divisioni WHERE azienda_id = $az AND codice = 'strade'")->fetchColumn(); }
/** Scrive un documento del mezzo (testata in documenti + estensione). Campi: mezzo_id | attrezzatura_id, tipo_id, data, scadenza, numero, descrizione, note, prevista, origine. */
function mz_scrivi(int $id, array $c, string $chi): int
{
    $B = []; $E = [];
    foreach (['data' => 'data_doc', 'scadenza' => 'scadenza', 'numero' => 'numero', 'descrizione' => 'descrizione', 'note' => 'note', 'stato' => 'stato'] as $k => $col) if (array_key_exists($k, $c)) $B[$col] = $c[$k];
    foreach (['mezzo_id', 'attrezzatura_id', 'tipo_id', 'prevista', 'origine'] as $k) if (array_key_exists($k, $c)) $E[$k] = $c[$k];
    if (isset($E['tipo_id'])) $B['categoria_id'] = db()->query('SELECT categoria_id FROM mezzi_doc_tipi WHERE id = ' . (int)$E['tipo_id'])->fetchColumn() ?: null;
    if ($id) {
        if ($B) db()->prepare('UPDATE documenti SET ' . implode('', array_map(fn($k) => "$k = ?, ", array_keys($B))) . 'aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute(array_merge(array_values($B), [$chi, $id]));
        if ($E) db()->prepare('UPDATE documenti_mezzi SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($E))) . ' WHERE documento_id = ?')->execute(array_merge(array_values($E), [$id]));
    } else {
        $az = (int)($c['azienda_id'] ?? 0) ?: (int)db()->query('SELECT azienda_id FROM ' . (!empty($E['mezzo_id']) ? 'mezzi WHERE id = ' . (int)$E['mezzo_id'] : 'attrezzature WHERE id = ' . (int)($E['attrezzatura_id'] ?? 0)))->fetchColumn();
        if (!$az) throw new RuntimeException('Mezzo del documento non trovato.');
        $B += ['azienda_id' => $az, 'divisione_id' => mz_div($az) ?: null, 'genere' => 'mezzo'];
        db()->prepare('INSERT INTO documenti (' . implode(', ', array_keys($B)) . ', creato, creato_da, aggiornato, aggiornato_da) VALUES (' . str_repeat('?, ', count($B)) . 'UTC_TIMESTAMP(), ?, UTC_TIMESTAMP(), ?)')->execute(array_merge(array_values($B), [$chi, $chi]));
        $id = (int)db()->lastInsertId();
        db()->prepare('INSERT INTO documenti_mezzi (documento_id, ' . implode(', ', array_keys($E)) . ') VALUES (?' . str_repeat(', ?', count($E)) . ')')->execute(array_merge([$id], array_values($E)));
    }
    mz_scadenze_mezzo($id);
    return $id;
}
/** La scadenza più lontana dei documenti del tipo collegato va nella scheda del mezzo (bollo, revisione, tachigrafo, assicurazione, leasing). */
function mz_scadenze_mezzo(int $docId): void
{
    $x = db()->query("SELECT m.mezzo_id, t.id tipo_id, t.campo_mezzo FROM documenti_mezzi m JOIN mezzi_doc_tipi t ON t.id = m.tipo_id WHERE m.documento_id = $docId")->fetch();
    if (!$x || !$x['mezzo_id'] || !isset(MZ_CAMPI_SCAD[$x['campo_mezzo']])) return;
    $s = db()->query("SELECT MAX(d.scadenza) FROM documenti d JOIN documenti_mezzi m ON m.documento_id = d.id WHERE m.mezzo_id = {$x['mezzo_id']} AND m.tipo_id = {$x['tipo_id']}")->fetchColumn();
    if ($s) db()->prepare("UPDATE mezzi SET {$x['campo_mezzo']} = ? WHERE id = ? AND ({$x['campo_mezzo']} IS NULL OR {$x['campo_mezzo']} < ?)")->execute([$s, $x['mezzo_id'], $s]);   // solo se più avanti
}
function mz_mezzo_json(array $m): array
{
    return ['id' => (int)$m['id'], 'codice' => $m['codice'], 'targa' => $m['targa'] ?? '', 'descrizione' => $m['descrizione'], 'tipo' => $m['tipo'] ?? '', 'uso' => $m['uso'] ?? '', 'marcaModello' => $m['marca_modello'] ?? '',
        'matricola' => $m['matricola'] ?? '', 'matricolaInt' => $m['matricola_int'] ?? '', 'telaio' => $m['telaio'] ?? '', 'annoImm' => $m['anno_imm'] === null ? null : (int)$m['anno_imm'], 'stato' => $m['stato'] ?? '', 'proprieta' => $m['proprieta'] ?? '',
        'scad' => array_map(fn($k) => $m[$k] ?? '', array_combine(array_keys(MZ_CAMPI_SCAD), array_keys(MZ_CAMPI_SCAD))), 'modelloId' => (int)($m['modello_id'] ?? 0)];
}
function mz_attr_json(array $m): array
{
    return ['id' => (int)$m['id'], 'codice' => $m['codice'], 'targa' => '', 'descrizione' => $m['descrizione'], 'tipo' => $m['tipo'] ?? '', 'uso' => '', 'marcaModello' => '', 'matricola' => $m['matricola'] ?? '', 'matricolaInt' => '',
        'telaio' => '', 'annoImm' => null, 'stato' => $m['stato'] ?? '', 'proprieta' => '', 'scad' => [], 'modelloId' => (int)($m['modello_id'] ?? 0)];
}
/** Modelli di mezzi e attrezzature con il numero di file (manuali e CE). */
function mz_modelli(int $az): array
{
    return array_map(fn($c) => ['id' => (int)$c['id'], 'nome' => $c['nome'], 'nFile' => (int)$c['n']], db()->query("SELECT m.id, m.nome, (SELECT COUNT(*) FROM allegati a WHERE a.tipo = 'mz_modello' AND a.ref_id = m.id) n FROM mezzi_modelli m WHERE m.azienda_id = $az ORDER BY m.nome")->fetchAll());
}
function mz_doc_json(array $x): array
{
    return ['id' => (int)$x['id'], 'tipoId' => (int)$x['tipo_id'], 'data' => $x['data'] ?? '', 'scadenza' => $x['scadenza'] ?? '', 'prevista' => $x['prevista'] ?? '', 'numero' => $x['numero'] ?? '',
        'descrizione' => $x['descrizione'] ?? '', 'note' => $x['note'] ?? '', 'stato' => $x['stato'] ?? '', 'origine' => $x['origine'] ?? '', 'nAllegati' => (int)($x['n_all'] ?? 0), 'aggiornato' => $x['aggiornato'] ?? '', 'aggiornatoDa' => $x['aggiornato_da'] ?? ''];
}
function mz_tipo_json(array $t): array
{
    return ['id' => (int)$t['id'], 'categoriaId' => (int)($t['categoria_id'] ?? 0), 'inApp' => (int)($t['in_app'] ?? 0), 'codice' => $t['codice'], 'nome' => $t['nome'], 'gruppo' => $t['gruppo'], 'campi' => array_values(array_filter(explode(',', $t['campi']))), 'validitaMesi' => $t['validita_mesi'] === null ? null : (int)$t['validita_mesi'],
        'rinnovo' => $t['rinnovo'], 'campoMezzo' => $t['campo_mezzo'], 'inRiepilogo' => (int)$t['in_riepilogo'], 'operai' => (int)($t['operai'] ?? 0), 'calendario' => (int)($t['calendario'] ?? 0), 'costi' => (int)($t['costi'] ?? 0), 'ordine' => (int)$t['ordine'], 'attivo' => (int)$t['attivo']];
}

/** Piano di importazione dei documenti dei mezzi (come per il personale): documenti nuovi o file aggiunti, date precedenti nello storico; manuali nella gestione documentale per modello. */
function mz_import_piano(int $az, array $P, string $chi): array
{
    $pdo = db(); mz_inizializza($az); $div = mz_div($az);
    $n = ['documenti' => 0, 'file' => 0, 'gia' => 0, 'scartati' => 0, 'storico' => 0, 'manuali' => 0, 'modelli' => 0];
    $pdo->beginTransaction();
    $T = []; foreach ($pdo->query("SELECT codice, id FROM mezzi_doc_tipi WHERE azienda_id = $az") as $t) $T[$t['codice']] = (int)$t['id'];
    $gia = $pdo->prepare('SELECT COALESCE(doc_id, -1) FROM import_file WHERE k = ?');
    $insF = $pdo->prepare('INSERT INTO import_file (k, azienda_id, doc_id, nome, dimensione, data_doc, percorso, creato, all_tipo, all_ref, categoria_id, scadenza) VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?, ?, ?, ?) ON DUPLICATE KEY UPDATE doc_id = VALUES(doc_id)');
    foreach ((array)($P['documenti'] ?? []) as $d) {
        $mz = (int)($d['mezzo'] ?? 0); $tid = $T[$d['tipo']] ?? 0;
        if (!$mz || !$tid || !(int)$pdo->query("SELECT COUNT(*) FROM mezzi WHERE id = $mz AND azienda_id = $az")->fetchColumn()) { $n['scartati'] += count($d['file'] ?? []); continue; }
        $doc = 0; foreach ((array)$d['file'] as $f) { $gia->execute([$f[0]]); if (($x = (int)$gia->fetchColumn()) > 0) { $doc = $x; break; } }
        if ($doc) $n['gia']++;
        else { $doc = mz_scrivi(0, ['mezzo_id' => $mz, 'tipo_id' => $tid, 'data' => $d['data'] ?: null, 'scadenza' => $d['scadenza'] ?: null, 'note' => 'Importato dalla cartella dei mezzi', 'origine' => 'cartella'], $chi); $n['documenti']++;
            foreach ((array)($d['storico'] ?? []) as $s) { $pdo->prepare('INSERT INTO str_dip_doc_rinnovi (doc_id, data, scadenza, registrato, registrato_da) VALUES (?, ?, ?, UTC_TIMESTAMP(), ?)')->execute([$doc, $s[0] ?: null, $s[1] ?: null, $chi]); $n['storico']++; } }
        foreach ((array)$d['file'] as $f) { $insF->execute([$f[0], $az, $doc, mb_substr((string)$f[1], 0, 200), (int)$f[2], $f[3] ?: null, mb_substr((string)($f[4] ?? ''), 0, 400), null, null, null, $f[5] ?? null]); $n['file']++; }
    }
    if (!empty($P['manuali'])) {
        $cMan = mz_cat_tipo($az, 'manuale'); $cCe = mz_cat_tipo($az, 'ce') ?: $cMan;
        foreach ((array)$P['manuali'] as $m) {   // [modello, [[k, nome, dimensione, data, percorso]]]: allegati del modello (manuale o CE)
            $mid = mz_modello_crea($az, (string)$m[0]); $n['modelli']++;
            foreach ((array)$m[1] as $f) { $insF->execute([$f[0], $az, null, mb_substr((string)$f[1], 0, 200), (int)$f[2], $f[3] ?: null, mb_substr((string)($f[4] ?? ''), 0, 400), 'mz_modello', $mid, preg_match('/\bCE\b|conformit/i', (string)$f[1]) ? $cCe : $cMan, null]); $n['manuali']++; }
        }
    }
    $pdo->commit();
    return $n;
}

/* ---------------- eventi dei mezzi nel calendario del personale ---------------- */
/** Ambiti del calendario che l'utente vede, con il livello: personale (str_eventi) e mezzi (str_eventi_mezzi). */
function ev_ambiti(array $u): array
{
    $A = [];
    if (puo($u, 'str_eventi')) $A['personale'] = puo($u, 'str_eventi', 'M') ? 'M' : 'L';
    if (puo($u, 'str_eventi_mezzi')) $A['mezzi'] = puo($u, 'str_eventi_mezzi', 'M') ? 'M' : 'L';
    return $A;
}
/** Calendario: serve almeno un ambito (con il livello chiesto, se indicato l'ambito). */
function ev_richiedi(string $liv = 'L', ?string $ambito = null): array
{
    $u = str_richiedi('', 'L'); $A = ev_ambiti($u);
    $ok = $ambito ? (isset($A[$ambito]) && ($liv === 'L' || $A[$ambito] === 'M')) : ($A && ($liv === 'L' || in_array('M', $A, true)));
    if (!$ok) errore('Non hai i permessi per ' . ($ambito === 'mezzi' ? 'gli eventi dei mezzi' : ($ambito ? 'gli eventi del personale' : 'il calendario')) . '.', 403);
    return $u;
}
function ev_ambiti_sql(array $u): string { $A = array_keys(ev_ambiti($u)); return $A ? "e.ambito IN ('" . implode("','", $A) . "')" : '0'; }
/** Collega (o crea «da fare») il documento del tipo dell'evento a ogni mezzo e ne aggiorna la data prevista. */
function mz_ev_collega(int $evId, string $chi): void
{
    $e = db()->query("SELECT * FROM str_eventi WHERE id = $evId")->fetch(); if (!$e || !$e['mz_tipo_id'] || $e['stato'] === 'annullato') return;
    $tp = db()->query('SELECT * FROM mezzi_doc_tipi WHERE id = ' . (int)$e['mz_tipo_id'])->fetch(); if (!$tp) return;
    foreach (db()->query("SELECT * FROM str_evento_mezzi WHERE evento_id = $evId")->fetchAll() as $p) {
        if ($e['stato'] === 'svolto' && $p['esito'] !== '') continue;
        $doc = $p['doc_id'] ? db()->query('SELECT * FROM v_mz_doc WHERE id = ' . (int)$p['doc_id'])->fetch() : null;
        if ($doc && (int)$doc['tipo_id'] !== (int)$e['mz_tipo_id']) { mz_ev_scollega($p, $e); $doc = null; }
        if (!$doc) {
            $col = $p['attrezzatura_id'] ? 'attrezzatura_id' : 'mezzo_id';   // v208: anche le attrezzature
            $doc = db()->query("SELECT * FROM v_mz_doc WHERE $col = " . (int)$p[$col] . ' AND tipo_id = ' . (int)$e['mz_tipo_id'] . ($tp['rinnovo'] === 'aggiorna' ? '' : ' AND data IS NULL')
                . ' ORDER BY COALESCE(scadenza, data, prevista) DESC, id DESC LIMIT 1')->fetch() ?: null;
            $creato = 0;
            if (!$doc) { $doc = ['id' => mz_scrivi(0, [$col => (int)$p[$col], 'tipo_id' => (int)$e['mz_tipo_id'], 'prevista' => $e['data'], 'stato' => 'da fare', 'note' => 'Da fare: ' . mb_substr($e['titolo'], 0, 200), 'origine' => 'evento'], $chi)]; $creato = 1; }
            db()->prepare('UPDATE str_evento_mezzi SET doc_id = ?, doc_creato = ? WHERE id = ?')->execute([$doc['id'], $creato, $p['id']]);
        }
        db()->prepare('UPDATE documenti_mezzi SET prevista = ? WHERE documento_id = ?')->execute([$e['data'], $doc['id']]);
    }
}
/** Toglie il collegamento: il documento creato dall'evento e mai compilato si elimina, altrimenti si toglie la data prevista. */
function mz_ev_scollega(array $p, array $e): void
{
    if (!$p['doc_id']) return;
    $doc = db()->query("SELECT d.*, (SELECT COUNT(*) FROM allegati a WHERE a.tipo = 'str_mezzodoc' AND a.ref_id = d.id) n_all FROM v_mz_doc d WHERE d.id = " . (int)$p['doc_id'])->fetch(); if (!$doc) return;
    if ((int)$p['doc_creato'] && !$doc['data'] && !$doc['scadenza'] && !(int)$doc['n_all']) {
        db()->prepare('UPDATE str_evento_mezzi SET doc_id = NULL WHERE id = ?')->execute([$p['id']]);
        db()->prepare('DELETE FROM documenti WHERE id = ?')->execute([$doc['id']]);
    } elseif ($doc['prevista'] === $e['data']) db()->prepare('UPDATE documenti_mezzi SET prevista = NULL WHERE documento_id = ?')->execute([$doc['id']]);
}
/** Evento dei mezzi svolto: i mezzi e le attrezzature fatti (chiavi «m12», «a5») prendono la data dell'evento sul documento (date precedenti nello storico se il tipo si aggiorna). */
function mz_ev_esito(int $evId, array $fatti, string $chi): array
{
    $e = db()->query("SELECT * FROM str_eventi WHERE id = $evId")->fetch();
    $tp = $e['mz_tipo_id'] ? db()->query('SELECT * FROM mezzi_doc_tipi WHERE id = ' . (int)$e['mz_tipo_id'])->fetch() : null;
    $n = ['presenti' => 0, 'assenti' => 0, 'documenti' => 0];
    mz_ev_collega($evId, $chi);
    foreach (db()->query("SELECT * FROM str_evento_mezzi WHERE evento_id = $evId")->fetchAll() as $p) {
        $ok = in_array($p['attrezzatura_id'] ? 'a' . $p['attrezzatura_id'] : 'm' . $p['mezzo_id'], $fatti, true);
        db()->prepare('UPDATE str_evento_mezzi SET esito = ? WHERE id = ?')->execute([$ok ? 'presente' : 'assente', $p['id']]);
        if (!$ok) { $n['assenti']++; mz_ev_scollega($p, $e); continue; }
        $n['presenti']++;
        if (!$tp || !$p['doc_id']) continue;
        $doc = db()->query('SELECT * FROM v_mz_doc WHERE id = ' . (int)$p['doc_id'])->fetch(); if (!$doc || $doc['data'] === $e['data']) continue;
        if ($tp['rinnovo'] === 'aggiorna' && ($doc['data'] || $doc['scadenza']))
            db()->prepare('INSERT INTO str_dip_doc_rinnovi (doc_id, data, scadenza, prevista, numero, stato, registrato, registrato_da) VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)')->execute([$doc['id'], $doc['data'], $doc['scadenza'], $doc['prevista'], $doc['numero'], $doc['stato'], $chi]);
        $note = trim((string)$doc['note']); if (str_starts_with($note, 'Da fare: ')) $note = 'Da evento: ' . substr($note, 9);
        mz_scrivi((int)$doc['id'], ['data' => $e['data'], 'scadenza' => $tp['validita_mesi'] ? date('Y-m-d', strtotime("{$e['data']} +{$tp['validita_mesi']} months -1 day")) : null, 'prevista' => null, 'stato' => '', 'note' => $note], $chi);
        $n['documenti']++;
    }
    db()->prepare("UPDATE str_eventi SET stato = 'svolto', svolto_il = UTC_TIMESTAMP(), svolto_da = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?")->execute([$chi, $chi, $evId]);
    return $n;
}
/** Salva un evento dei mezzi (stesso calendario, senza avvisi ai dipendenti): tipo di documento del mezzo e mezzi coinvolti. */
function mz_evento_salva(array $u, int $id, array $in): void
{
    $az = AZ();
    $tipo = (int)($in['mzTipoId'] ?? 0) ?: null; if ($tipo && !db()->query("SELECT 1 FROM mezzi_doc_tipi WHERE id = $tipo AND azienda_id = $az")->fetch()) errore('Tipo di documento non valido.');
    if ($tipo && !(int)db()->query("SELECT calendario FROM mezzi_doc_tipi WHERE id = $tipo")->fetchColumn() && (!$id || (int)db()->query("SELECT COALESCE(mz_tipo_id, 0) FROM str_eventi WHERE id = $id")->fetchColumn() !== $tipo))
        errore('Questo tipo di documento non si programma nel calendario: attiva «nel calendario» nei tipi di documento dei mezzi.');
    $forn = (int)($in['fornitoreId'] ?? 0) ?: null; if ($forn) della_azienda('fornitori', $forn, 'Fornitore');
    $ora = function ($v, $c) { $v = trim((string)$v); if ($v === '') return null; if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v)) errore("Ora non valida in $c."); return $v . ':00'; };
    $c = ['ambito' => 'mezzi', 'mz_tipo_id' => $tipo, 'titolo' => testo($in['titolo'] ?? '', 200, true, 'Descrizione'), 'data' => data_iso($in['data'] ?? '', 'data') ?? errore('Manca la data.'),
        'ora_inizio' => $ora($in['oraInizio'] ?? '', 'ora inizio'), 'ora_fine' => $ora($in['oraFine'] ?? '', 'ora fine'), 'fornitore_id' => $forn, 'luogo' => testo($in['luogo'] ?? '', 255, false, 'Luogo'),
        'occorrente' => testo($in['occorrente'] ?? '', 4000, false, 'Occorrente'), 'note' => testo($in['note'] ?? '', 4000, false, 'Note')];
    if ($c['ora_inizio'] && $c['ora_fine'] && $c['ora_fine'] <= $c['ora_inizio']) errore("L'ora di fine è prima dell'inizio.");
    $vecchio = null;
    if ($id) { $vecchio = db()->query("SELECT * FROM str_eventi WHERE id = $id AND azienda_id = $az")->fetch(); if (!$vecchio) errore('Evento non trovato.', 404);
        if ($vecchio['stato'] !== 'programmato') errore('Evento ' . ($vecchio['stato'] === 'svolto' ? 'già svolto' : 'annullato') . ': non si modifica più.'); }
    $nuovi = [];   // chiavi «m12» / «a5»
    foreach ((array)($in['mezzi'] ?? []) as $k) { [$col, $rid] = mz_chiave($k); della_azienda($col === 'mezzo_id' ? 'mezzi' : 'attrezzature', $rid, $col === 'mezzo_id' ? 'Mezzo' : 'Attrezzatura'); $nuovi[($col === 'mezzo_id' ? 'm' : 'a') . $rid] = [$col, $rid]; }
    $pdo = db(); $pdo->beginTransaction();
    if ($id) $pdo->prepare('UPDATE str_eventi SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($c))) . ', aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute(array_merge(array_values($c), [$u['username'], $id]));
    else { $pdo->prepare('INSERT INTO str_eventi (azienda_id, ' . implode(', ', array_keys($c)) . ', creato, aggiornato, aggiornato_da) VALUES (?' . str_repeat(', ?', count($c)) . ', UTC_TIMESTAMP(), UTC_TIMESTAMP(), ?)')->execute(array_merge([$az], array_values($c), [$u['username']])); $id = (int)$pdo->lastInsertId(); }
    $prima = []; foreach ($pdo->query("SELECT * FROM str_evento_mezzi WHERE evento_id = $id")->fetchAll() as $p) $prima[$p['attrezzatura_id'] ? 'a' . $p['attrezzatura_id'] : 'm' . $p['mezzo_id']] = $p;
    foreach ($prima as $k => $p) if (!isset($nuovi[$k])) { mz_ev_scollega($p, $vecchio ?: $c); $pdo->prepare('DELETE FROM str_evento_mezzi WHERE id = ?')->execute([$p['id']]); }
    foreach (array_diff_key($nuovi, $prima) as [$col, $rid]) $pdo->prepare("INSERT INTO str_evento_mezzi (evento_id, $col, aggiunto) VALUES (?, ?, UTC_TIMESTAMP())")->execute([$id, $rid]);
    if ($vecchio && $vecchio['data'] !== $c['data']) foreach ($pdo->query("SELECT doc_id FROM str_evento_mezzi WHERE evento_id = $id AND doc_id IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN) as $doc)
        $pdo->prepare('UPDATE documenti_mezzi SET prevista = NULL WHERE documento_id = ? AND prevista = ?')->execute([$doc, $vecchio['data']]);
    // v208: costo dell'evento, se il tipo genera costi (senza voci di costo, non pagato e non in un RP)
    if (array_key_exists('importoTxt', $in) && $tipo && (int)$pdo->query("SELECT costi FROM mezzi_doc_tipi WHERE id = $tipo")->fetchColumn() && !(int)$pdo->query("SELECT COUNT(*) FROM str_evento_costi WHERE evento_id = $id")->fetchColumn()) {
        $ev = $pdo->query("SELECT pagamento, rp_id FROM str_eventi WHERE id = $id")->fetch();
        if ($ev['pagamento'] !== 'pagato' && !$ev['rp_id']) { $t = str_replace(['€', ' '], '', trim((string)$in['importoTxt'])); if (str_contains($t, ',')) $t = str_replace(['.', ','], ['', '.'], $t);
            $pdo->prepare('UPDATE str_eventi SET importo = ? WHERE id = ?')->execute([numero_o_null($t, 'Costo', 9999999), $id]); }
    }
    mz_ev_collega($id, $u['username']);
    $pdo->commit();
    registra('str_evento_salva', $c['data'] . ' ' . $c['titolo'] . ' (' . count($nuovi) . ' mezzi e attrezzature)');
    json_out(['ok' => true, 'id' => $id, 'avvisi' => []]);
}
