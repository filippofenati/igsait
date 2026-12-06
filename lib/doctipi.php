<?php
/**
 * Tipi e categorie dei documenti allegati (v117): un solo albero in `doc_categorie` per divisione, fino a tre livelli (categoria › sottocategoria › tipo).
 * - L'ambito della radice dice dove si usano: archivio (gestione documentale e anagrafiche), personale, mezzi, lavori (foto dei lavori);
 *   in Facility restano cliente e richiesta. I figli hanno l'ambito della radice.
 * - Tipi del personale e dei mezzi: nome, gruppo (= sottocategoria), ordine e attivo sono quelli della categoria. Le proprietà proprie
 *   (campi, validità, rinnovo, sensibile, scadenza collegata del mezzo…) sono nelle estensioni 1:1 `doc_tipi_personale` e `doc_tipi_mezzi`;
 *   le viste `str_doc_tipi` e `mezzi_doc_tipi` le ripresentano con le colonne di prima (per le letture).
 * - `doc_categorie.in_app`: i documenti della categoria vanno nell'app degli operai («Documenti importanti», con conferma di lettura obbligatoria);
 *   quelli del fascicolo di un dipendente solo a lui.
 * - Modelli di mezzi e attrezzature (`mezzi_modelli`): manuali e dichiarazioni CE sono allegati del modello (tipo 'mz_modello').
 * I documenti gestionali (fatture, ordini, DDT…) sono un'altra cosa: motore documenti (md_teste).
 */
if (!defined('PREVISTO')) exit;

const DOC_RADICI = ['personale' => 'Personale', 'mezzi' => 'Mezzi e attrezzature'];
const DOC_EXT = ['personale' => ['doc_tipi_personale', ['speciale', 'campi', 'validita_mesi', 'rinnovo', 'sensibile', 'in_riepilogo', 'occorrente']],
    'mezzi' => ['doc_tipi_mezzi', ['campi', 'validita_mesi', 'rinnovo', 'campo_mezzo', 'in_riepilogo', 'operai', 'calendario', 'costi']]];
/** Tipi dei documenti dei mezzi che gli operai vedono nell'app (scheda del mezzo o dell'attrezzatura), all'inizio; poi si cambia nel tipo. */
const MZ_TIPI_OPERAI = ['libretto', 'assicurazione', 'revisione', 'tachigrafo', 'autorizzazioni', 'verifica_gru', 'registro_controllo', 'ce', 'manuale'];

/** Divisione in cui stanno i tipi di documento dell'azienda: la Strade (o la prima divisione). */
function doc_div_tipi(int $az): int
{
    static $c = [];
    return $c[$az] ??= (int)(divisione_di($az, 'strade') ?: db()->query("SELECT id FROM divisioni WHERE azienda_id = $az ORDER BY id LIMIT 1")->fetchColumn());
}
/** Radice di un ambito (personale, mezzi) della divisione: la crea se manca. */
function doc_radice(int $div, string $ambito): int
{
    $st = db()->prepare('SELECT id FROM doc_categorie WHERE divisione_id = ? AND padre_id IS NULL AND ambito = ? ORDER BY id LIMIT 1'); $st->execute([$div, $ambito]);
    if ($x = (int)$st->fetchColumn()) return $x;
    db()->prepare('INSERT INTO doc_categorie (nome, padre_id, ordine, divisione_id, ambito) VALUES (?, NULL, ?, ?, ?)')->execute([DOC_RADICI[$ambito] ?? ucfirst($ambito), $ambito === 'personale' ? 50 : 60, $div, $ambito]);
    return (int)db()->lastInsertId();
}
/** Sottocategoria (gruppo) con quel nome sotto la radice: la crea se manca. */
function doc_gruppo(int $div, int $radice, string $nome, string $ambito): int
{
    $nome = mb_substr(trim($nome) ?: 'Altro', 0, 120);
    $st = db()->prepare('SELECT id FROM doc_categorie WHERE padre_id = ? AND nome = ? LIMIT 1'); $st->execute([$radice, $nome]);
    if ($x = (int)$st->fetchColumn()) return $x;
    $o = (int)db()->query("SELECT COALESCE(MAX(ordine), 0) + 10 FROM doc_categorie WHERE padre_id = $radice")->fetchColumn();
    db()->prepare('INSERT INTO doc_categorie (nome, padre_id, ordine, divisione_id, ambito) VALUES (?, ?, ?, ?, ?)')->execute([$nome, $radice, $o, $div, $ambito]);
    return (int)db()->lastInsertId();
}
/**
 * Scrive un tipo di documento del personale o dei mezzi: categoria (nome, gruppo, ordine, attivo) ed estensione (proprietà proprie).
 * $c: nome, gruppo, ordine, attivo e i campi dell'estensione. $id = 0: nuovo (serve $codice). Restituisce l'id del tipo.
 */
function doc_tipo_scrivi(string $g, int $az, int $id, array $c, string $codice = ''): int
{
    [$tab, $col] = DOC_EXT[$g]; $div = doc_div_tipi($az); $pdo = db();
    $grp = doc_gruppo($div, doc_radice($div, $g), (string)($c['gruppo'] ?? ''), $g);
    $ext = array_intersect_key($c, array_flip($col));
    if ($id) {
        $st = $pdo->prepare("SELECT categoria_id FROM $tab WHERE id = ? AND azienda_id = ?"); $st->execute([$id, $az]); $cat = (int)$st->fetchColumn(); if (!$cat) errore('Tipo di documento non trovato.', 404);
        $set = ['nome' => mb_substr((string)$c['nome'], 0, 120), 'padre_id' => $grp]; if (!empty($c['ordine'])) $set['ordine'] = (int)$c['ordine'] % 1000; if (isset($c['attivo'])) $set['attivo'] = (int)$c['attivo'];   // nelle viste l'ordine è gruppo × 1000 + tipo
        $pdo->prepare('UPDATE doc_categorie SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($set))) . ' WHERE id = ?')->execute(array_merge(array_values($set), [$cat]));
        if ($ext) $pdo->prepare("UPDATE $tab SET " . implode(', ', array_map(fn($k) => "$k = ?", array_keys($ext))) . ' WHERE id = ?')->execute(array_merge(array_values($ext), [$id]));
        return $id;
    }
    $ord = (int)($c['ordine'] ?? 0) % 1000 ?: (int)$pdo->query("SELECT COALESCE(MAX(ordine), 0) + 10 FROM doc_categorie WHERE padre_id = $grp")->fetchColumn();
    $pdo->prepare('INSERT INTO doc_categorie (nome, padre_id, ordine, attivo, divisione_id, ambito) VALUES (?, ?, ?, ?, ?, ?)')->execute([mb_substr((string)$c['nome'], 0, 120), $grp, $ord, (int)($c['attivo'] ?? 1), $div, $g]);
    $cat = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO $tab (azienda_id, codice, categoria_id" . ($ext ? ', ' . implode(', ', array_keys($ext)) : '') . ') VALUES (?, ?, ?' . str_repeat(', ?', count($ext)) . ')')->execute(array_merge([$az, $codice, $cat], array_values($ext)));
    return (int)$pdo->lastInsertId();
}
/** Tipo di documento con quel codice (lo crea se manca: per i tipi di base e le importazioni). */
function doc_tipo_crea(string $g, int $az, string $codice, string $nome, string $gruppo, int $ordine, array $ext): int
{
    $st = db()->prepare('SELECT id FROM ' . DOC_EXT[$g][0] . ' WHERE azienda_id = ? AND codice = ?'); $st->execute([$az, $codice]);
    return (int)$st->fetchColumn() ?: doc_tipo_scrivi($g, $az, 0, ['nome' => $nome, 'gruppo' => $gruppo, 'ordine' => $ordine, 'attivo' => 1] + $ext, $codice);
}
/** Elimina un tipo (estensione e categoria): chi chiama verifica che non sia usato. */
function doc_tipo_elimina(string $g, int $id): void
{
    $tab = DOC_EXT[$g][0]; $cat = (int)db()->query("SELECT categoria_id FROM $tab WHERE id = $id")->fetchColumn();
    $grp = $cat ? (int)db()->query("SELECT padre_id FROM doc_categorie WHERE id = $cat")->fetchColumn() : 0;
    db()->prepare("DELETE FROM $tab WHERE id = ?")->execute([$id]);
    if ($cat && !(int)db()->query("SELECT COUNT(*) FROM allegati WHERE categoria_id = $cat")->fetchColumn()) db()->prepare('DELETE FROM doc_categorie WHERE id = ?')->execute([$cat]);
    elseif ($cat) db()->prepare('UPDATE doc_categorie SET attivo = 0 WHERE id = ?')->execute([$cat]);
    if ($grp && !(int)db()->query("SELECT (SELECT COUNT(*) FROM doc_categorie WHERE padre_id = $grp) + (SELECT COUNT(*) FROM allegati WHERE categoria_id = $grp)")->fetchColumn()
        && db()->query("SELECT padre_id FROM doc_categorie WHERE id = $grp")->fetchColumn()) db()->prepare('DELETE FROM doc_categorie WHERE id = ?')->execute([$grp]);   // gruppo rimasto vuoto
}
/** Codice nuovo dal nome (unico per azienda grazie al suffisso casuale). */
function doc_tipo_codice(string $nome): string
{
    return substr(preg_replace('/[^a-z0-9]+/', '_', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $nome) ?: $nome)), 0, 24) . '_' . bin2hex(random_bytes(2));
}

/* ---------------- modelli di mezzi e attrezzature ---------------- */
function mz_modello_crea(int $az, string $nome): int
{
    $nome = mb_substr(trim($nome), 0, 120); if ($nome === '') errore('Scrivi il nome del modello.');
    $st = db()->prepare('SELECT id FROM mezzi_modelli WHERE azienda_id = ? AND nome = ?'); $st->execute([$az, $nome]);
    if ($x = (int)$st->fetchColumn()) return $x;
    db()->prepare('INSERT INTO mezzi_modelli (azienda_id, nome) VALUES (?, ?)')->execute([$az, $nome]); return (int)db()->lastInsertId();
}
/** Tipo «manuali» o «dichiarazione CE» dei documenti dei mezzi (categoria), per i file dei modelli. */
function mz_cat_tipo(int $az, string $codice): ?int
{
    $st = db()->prepare('SELECT categoria_id FROM doc_tipi_mezzi WHERE azienda_id = ? AND codice = ?'); $st->execute([$az, $codice]); return ((int)$st->fetchColumn()) ?: null;
}

/* ---------------- migrazione v117 ---------------- */
function doc_tipi_unifica(PDO $pdo, string $T): void
{
    $pdo->exec('ALTER TABLE doc_categorie MODIFY nome VARCHAR(120) NOT NULL');
    if (!colonna_esiste('doc_categorie', 'in_app')) $pdo->exec('ALTER TABLE doc_categorie ADD in_app TINYINT(1) NOT NULL DEFAULT 0 AFTER attivo');
    // allegati dei modelli (manuali e CE)
    $t = $pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'allegati' AND COLUMN_NAME = 'tipo'")->fetchColumn();
    if ($t && str_starts_with($t, 'enum') && !str_contains($t, "'mz_modello'")) $pdo->exec('ALTER TABLE allegati MODIFY tipo ' . substr($t, 0, -1) . ",'mz_modello') NOT NULL");
    $base = fn(string $t) => (string)$pdo->query("SELECT TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = " . $pdo->quote($t))->fetchColumn() === 'BASE TABLE';
    foreach ($pdo->query("SELECT id, azienda_id FROM divisioni WHERE codice = 'strade'")->fetchAll() as $dv) {
        $div = (int)$dv['id']; $az = (int)$dv['azienda_id'];
        // radici: «Personale e mezzi» diventa «Personale»; «Mezzi e attrezzature» sale a radice
        $pm = (int)$pdo->query("SELECT id FROM doc_categorie WHERE divisione_id = $div AND padre_id IS NULL AND nome = 'Personale e mezzi' LIMIT 1")->fetchColumn();
        if ($pm && !(int)$pdo->query("SELECT COUNT(*) FROM doc_categorie WHERE divisione_id = $div AND padre_id IS NULL AND ambito = 'personale'")->fetchColumn())
            $pdo->exec("UPDATE doc_categorie SET nome = 'Personale', ambito = 'personale' WHERE id = $pm");
        $mz = (int)$pdo->query("SELECT id FROM doc_categorie WHERE divisione_id = $div AND nome = 'Mezzi e attrezzature' AND ambito <> 'mezzi' ORDER BY padre_id IS NULL DESC LIMIT 1")->fetchColumn();
        if ($mz && !(int)$pdo->query("SELECT COUNT(*) FROM doc_categorie WHERE divisione_id = $div AND padre_id IS NULL AND ambito = 'mezzi'")->fetchColumn())
            $pdo->exec("UPDATE doc_categorie SET padre_id = NULL, ambito = 'mezzi', ordine = 60 WHERE id = $mz");
        // tipi del personale e dei mezzi sotto radice › gruppo (la categoria del tipo ha il nome, l'ordine e lo stato del tipo)
        foreach (['personale' => 'str_doc_tipi', 'mezzi' => 'mezzi_doc_tipi'] as $g => $vecchia) {
            if (!$base($vecchia)) continue;
            $rad = doc_radice($div, $g);
            foreach ($pdo->query("SELECT * FROM $vecchia WHERE azienda_id = $az ORDER BY ordine, id")->fetchAll() as $t) {
                $grp = doc_gruppo($div, $rad, (string)$t['gruppo'], $g);
                $cat = $t['categoria_id'] && $pdo->query('SELECT 1 FROM doc_categorie WHERE id = ' . (int)$t['categoria_id'])->fetchColumn() ? (int)$t['categoria_id'] : 0;
                if ($cat && (int)$pdo->query("SELECT COUNT(*) FROM $vecchia WHERE categoria_id = $cat")->fetchColumn() > 1) $cat = 0;   // categoria condivisa: una propria per tipo
                if (!$cat) { $pdo->prepare('INSERT INTO doc_categorie (nome, padre_id, ordine, divisione_id, ambito) VALUES (?, ?, 0, ?, ?)')->execute([$t['nome'], $grp, $div, $g]); $cat = (int)$pdo->lastInsertId(); }
                $pdo->prepare('UPDATE doc_categorie SET nome = ?, padre_id = ?, ordine = ?, attivo = ?, ambito = ?, divisione_id = ? WHERE id = ?')->execute([mb_substr($t['nome'], 0, 120), $grp, (int)$t['ordine'], (int)$t['attivo'], $g, $div, $cat]);
                $pdo->prepare("UPDATE $vecchia SET categoria_id = ? WHERE id = ?")->execute([$cat, $t['id']]);
            }
        }
        // modelli: le sottocartelle di «Manuali e CE di attrezzature e macchine» diventano modelli; i file sono allegati del modello (manuale o CE)
        $pdo->exec("CREATE TABLE IF NOT EXISTS mezzi_modelli (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, nome VARCHAR(120) NOT NULL, UNIQUE KEY u_mzmod (azienda_id, nome),
            CONSTRAINT fk_mzmod_az FOREIGN KEY (azienda_id) REFERENCES aziende(id)) $T");
        $man = (int)$pdo->query("SELECT id FROM doc_categorie WHERE divisione_id = $div AND nome = 'Manuali e CE di attrezzature e macchine' LIMIT 1")->fetchColumn();
        if ($man) {
            $cMan = (int)$pdo->query("SELECT categoria_id FROM mezzi_doc_tipi WHERE azienda_id = $az AND codice = 'manuale'")->fetchColumn() ?: null;
            $cCe = (int)$pdo->query("SELECT categoria_id FROM mezzi_doc_tipi WHERE azienda_id = $az AND codice = 'ce'")->fetchColumn() ?: $cMan;
            foreach (['mezzi', 'attrezzature'] as $tab) if (!colonna_esiste($tab, 'modello_id')) $pdo->exec("ALTER TABLE $tab ADD modello_id INT NULL, ADD CONSTRAINT fk_{$tab}_mod FOREIGN KEY (modello_id) REFERENCES mezzi_modelli(id) ON DELETE SET NULL");
            foreach ($pdo->query("SELECT id, nome FROM doc_categorie WHERE padre_id = $man")->fetchAll() as $c) {
                $pdo->prepare('INSERT IGNORE INTO mezzi_modelli (azienda_id, nome) VALUES (?, ?)')->execute([$az, mb_substr($c['nome'], 0, 120)]);
                $st = $pdo->prepare('SELECT id FROM mezzi_modelli WHERE azienda_id = ? AND nome = ?'); $st->execute([$az, mb_substr($c['nome'], 0, 120)]); $mid = (int)$st->fetchColumn();
                foreach (['mezzi', 'attrezzature'] as $tab) $pdo->exec("UPDATE $tab SET modello_id = $mid WHERE modello_cat_id = {$c['id']}");
                foreach ($pdo->query("SELECT id, nome FROM allegati WHERE categoria_id = {$c['id']}")->fetchAll() as $a)
                    $pdo->prepare("UPDATE allegati SET tipo = 'mz_modello', ref_id = ?, categoria_id = ?, divisione_id = ? WHERE id = ?")->execute([$mid, preg_match('/\bCE\b|conformit/i', $a['nome']) ? $cCe : $cMan, $div, $a['id']]);
                $pdo->prepare("UPDATE import_file SET all_tipo = 'mz_modello', all_ref = ?, categoria_id = ? WHERE categoria_id = ? AND caricato IS NULL")->execute([$mid, $cMan, $c['id']]);
            }
            $pdo->exec("UPDATE allegati SET categoria_id = " . ($cMan ?? 'NULL') . " WHERE categoria_id = $man");
            $pdo->exec("DELETE FROM doc_categorie WHERE padre_id = $man"); $pdo->exec("DELETE FROM doc_categorie WHERE id = $man");
        }
        // documenti importanti: le sezioni dell'app diventano categorie dell'archivio «Comunicazioni al personale» con «nell'app»
        $app = (int)$pdo->query("SELECT id FROM doc_categorie WHERE divisione_id = $div AND padre_id IS NULL AND ambito = 'app' LIMIT 1")->fetchColumn();
        if ($app) {
            $pdo->prepare("INSERT INTO doc_categorie (nome, padre_id, ordine, divisione_id, ambito) VALUES ('Comunicazioni al personale', NULL, 70, ?, 'archivio')")->execute([$div]); $com = (int)$pdo->lastInsertId();
            $pdo->exec("UPDATE doc_categorie SET padre_id = $com, ambito = 'archivio', in_app = 1 WHERE padre_id = $app");
            $pdo->exec("DELETE FROM doc_categorie WHERE id = $app");
        }
    }
    foreach (['mezzi', 'attrezzature'] as $tab) if (colonna_esiste($tab, 'modello_cat_id')) {
        foreach ($pdo->query("SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$tab' AND COLUMN_NAME = 'modello_cat_id' AND REFERENCED_TABLE_NAME IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN) as $fk) $pdo->exec("ALTER TABLE $tab DROP FOREIGN KEY `$fk`");
        if (!colonna_esiste($tab, 'modello_id')) $pdo->exec("ALTER TABLE $tab ADD modello_id INT NULL, ADD CONSTRAINT fk_{$tab}_mod FOREIGN KEY (modello_id) REFERENCES mezzi_modelli(id) ON DELETE SET NULL");
        $pdo->exec("ALTER TABLE $tab DROP COLUMN modello_cat_id");
    }
    // documenti importanti: la condivisione la decide la categoria; le letture restano legate all'allegato
    if (tabella_esiste('app_documenti')) {
        $pdo->exec('UPDATE allegati a JOIN app_documenti x ON x.allegato_id = a.id SET a.categoria_id = x.sezione_id');
        foreach ($pdo->query("SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'app_letture' AND REFERENCED_TABLE_NAME = 'app_documenti'")->fetchAll(PDO::FETCH_COLUMN) as $fk) $pdo->exec("ALTER TABLE app_letture DROP FOREIGN KEY `$fk`");
        $pdo->exec('DELETE l FROM app_letture l LEFT JOIN allegati a ON a.id = l.allegato_id WHERE a.id IS NULL');
        $pdo->exec('ALTER TABLE app_letture ADD CONSTRAINT fk_appl_all FOREIGN KEY (allegato_id) REFERENCES allegati(id) ON DELETE CASCADE');
        $pdo->exec('DROP TABLE app_documenti');
    }
    // estensioni dei tipi: nome, gruppo, ordine e attivo li tiene la categoria; viste con le colonne di prima
    foreach (['str_doc_tipi' => ['doc_tipi_personale', 'u_dtp_cat'], 'mezzi_doc_tipi' => ['doc_tipi_mezzi', 'u_dtm_cat']] as $vecchia => [$nuova, $uk]) {
        if (!$base($vecchia)) continue;
        $pdo->exec("RENAME TABLE $vecchia TO $nuova");
        foreach ($pdo->query("SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$nuova' AND COLUMN_NAME = 'categoria_id' AND REFERENCED_TABLE_NAME IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN) as $fk) $pdo->exec("ALTER TABLE $nuova DROP FOREIGN KEY `$fk`");
        $pdo->exec("ALTER TABLE $nuova DROP COLUMN nome, DROP COLUMN gruppo, DROP COLUMN ordine, DROP COLUMN attivo, MODIFY categoria_id INT NOT NULL, ADD UNIQUE KEY $uk (categoria_id), ADD CONSTRAINT fk_{$uk} FOREIGN KEY (categoria_id) REFERENCES doc_categorie(id)");   // la categoria di un tipo non si elimina finché c'è il tipo
    }
    doc_tipi_viste($pdo);
}
/** v118: documenti dei mezzi e delle attrezzature nell'app (scheda con manuali e documenti): quali tipi vedono gli operai, funzione dell'app per ruolo. */
function doc_tipi_operai(PDO $pdo, string $T): void
{
    if (tabella_esiste('doc_tipi_mezzi') && !colonna_esiste('doc_tipi_mezzi', 'operai')) {
        $pdo->exec('ALTER TABLE doc_tipi_mezzi ADD operai TINYINT(1) NOT NULL DEFAULT 0');
        $pdo->exec("UPDATE doc_tipi_mezzi SET operai = 1 WHERE codice IN ('" . implode("','", MZ_TIPI_OPERAI) . "')");
    }
    $ins = $pdo->prepare('INSERT IGNORE INTO permessi_div (divisione_id, ruolo, funzione, livello) VALUES (?, ?, ?, ?)');
    foreach ($pdo->query("SELECT r.divisione_id, r.codice FROM ruoli_div r JOIN divisioni d ON d.id = r.divisione_id WHERE d.codice = 'strade'")->fetchAll() as $r)
        $ins->execute([$r['divisione_id'], $r['codice'], 'app_mezzi', PERMESSI_DEFAULT_STRADE[$r['codice']]['app_mezzi'] ?? 'N']);
    doc_tipi_viste($pdo);
}
function doc_tipi_viste(PDO $pdo): void
{
    $pdo->exec("CREATE OR REPLACE VIEW str_doc_tipi AS SELECT t.id, t.azienda_id, t.codice, c.nome, COALESCE(p.nome, '') AS gruppo, t.speciale, t.campi, t.validita_mesi, t.rinnovo, t.sensibile, t.in_riepilogo,
        COALESCE(p.ordine, 0) * 1000 + c.ordine AS ordine, c.attivo, t.categoria_id, t.occorrente, (c.in_app = 1 OR p.in_app = 1 OR COALESCE(g.in_app, 0) = 1) AS in_app FROM doc_tipi_personale t JOIN doc_categorie c ON c.id = t.categoria_id LEFT JOIN doc_categorie p ON p.id = c.padre_id LEFT JOIN doc_categorie g ON g.id = p.padre_id");
    $pdo->exec("CREATE OR REPLACE VIEW mezzi_doc_tipi AS SELECT t.id, t.azienda_id, t.codice, c.nome, COALESCE(p.nome, '') AS gruppo, t.campi, t.validita_mesi, t.rinnovo, t.campo_mezzo, t.in_riepilogo, " . (colonna_esiste('doc_tipi_mezzi', 'operai') ? 't.operai,' : '0 AS operai,') . (colonna_esiste('doc_tipi_mezzi', 'costi') ? 't.calendario, t.costi,' : '0 AS calendario, 0 AS costi,') . "
        COALESCE(p.ordine, 0) * 1000 + c.ordine AS ordine, c.attivo, t.categoria_id, (c.in_app = 1 OR p.in_app = 1 OR COALESCE(g.in_app, 0) = 1) AS in_app FROM doc_tipi_mezzi t JOIN doc_categorie c ON c.id = t.categoria_id LEFT JOIN doc_categorie p ON p.id = c.padre_id LEFT JOIN doc_categorie g ON g.id = p.padre_id");
}
