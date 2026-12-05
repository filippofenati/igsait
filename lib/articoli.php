<?php
/**
 * Anagrafica articoli: tipologia (tabella articoli_tipi) e «genera movimenti di magazzino» (v120).
 * - La tipologia sostituisce la vecchia categoria (materiale, attrezzatura, servizio, altro) e la spunta DPI: Articoli contabilità, Merce e materiali,
 *   Attrezzature, DPI, Servizi e prestazioni, Altro. Ogni tipologia ha il valore iniziale di «genera movimenti» e la macro-categoria di prima
 *   (usata dove serve ancora, es. il budget di Facility).
 * - articoli.movimenta: l'articolo genera movimenti di magazzino (carichi, scarichi, giacenze, libro di magazzino). Gli articoli contabilità
 *   (voci da rendicontare al committente) non li generano.
 * - Le voci dell'elenco prezzi (prima tabella str_voci) sono articoli di tipologia «Articoli contabilità»: listino, contabilità e storico puntano
 *   agli articoli; str_voci resta come vista per le letture.
 */
if (!defined('PREVISTO')) exit;

const ART_TIPI_BASE = [
    // codice => [nome, macro-categoria di prima, genera movimenti, ordine]
    'CON' => ['Articoli contabilità', 'servizio', 0, 10],
    'MER' => ['Merce e materiali', 'materiale', 1, 20],
    'ATT' => ['Attrezzature', 'attrezzatura', 1, 30],
    'DPI' => ['DPI', 'materiale', 1, 40],
    'SER' => ['Servizi e prestazioni', 'servizio', 0, 50],
    'ALT' => ['Altro', 'altro', 0, 60],
];
/** Tipologia dalla vecchia categoria e spunta DPI (anche per l'importazione da Project e il salvataggio dalle anagrafiche di Facility). */
function art_tipo_codice(string $categoria, bool $dpi): string
{
    if ($dpi) return 'DPI';
    return ['materiale' => 'MER', 'attrezzatura' => 'ATT', 'servizio' => 'SER'][$categoria] ?? 'ALT';
}
/** Tipologie dell'azienda (codice => riga); le crea se mancano. */
function art_tipi(int $az): array
{
    static $c = [];
    if (isset($c[$az])) return $c[$az];
    $R = []; foreach (db()->query("SELECT * FROM articoli_tipi WHERE azienda_id = $az ORDER BY ordine, nome") as $r) $R[$r['codice']] = $r;
    if (array_diff_key(ART_TIPI_BASE, $R)) { art_tipi_semina(db(), $az); return art_tipi($az); }
    return $c[$az] = $R;
}
function art_tipi_semina(PDO $pdo, int $az): void
{
    $ins = $pdo->prepare('INSERT IGNORE INTO articoli_tipi (azienda_id, codice, nome, categoria, movimenta, ordine) VALUES (?, ?, ?, ?, ?, ?)');
    foreach (ART_TIPI_BASE as $k => [$n, $cat, $mov, $o]) $ins->execute([$az, $k, $n, $cat, $mov, $o]);
}
function art_tipo_id(int $az, string $codice): int { return (int)art_tipi($az)[$codice]['id']; }

/** Crea l'articolo di contabilità (voce di elenco prezzi) se non c'è; restituisce l'id. Descrizione lunga in descrizione_estesa. */
function art_voce_crea(int $az, string $codice, string $descrizione, string $um, string $chi, ?int $div = null): int
{
    $st = db()->prepare('SELECT id FROM articoli WHERE azienda_id = ? AND codice = ?'); $st->execute([$az, $codice]);
    if ($id = (int)$st->fetchColumn()) return $id;
    [$breve, $estesa] = art_descrizioni($descrizione);
    db()->prepare('INSERT INTO articoli (azienda_id, codice, descrizione, descrizione_estesa, um, tipo_id, movimenta, attivo, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, 0, 1, UTC_TIMESTAMP(), ?)')
        ->execute([$az, $codice, $breve, $estesa, mb_substr($um, 0, 10), art_tipo_id($az, 'CON'), $chi]);
    $id = (int)db()->lastInsertId();
    $div = $div ?? divisione_di($az, 'strade');
    if ($div) db()->prepare('INSERT IGNORE INTO articoli_divisioni (articolo_id, divisione_id) VALUES (?, ?)')->execute([$id, $div]);
    return $id;
}
/** Descrizione breve (200 caratteri, per elenchi e documenti) e descrizione estesa (testo completo, solo se più lungo). */
function art_descrizioni(string $d): array
{
    $d = trim(preg_replace('/\s+/u', ' ', $d));
    if (mb_strlen($d) <= 200) return [$d, null];
    $b = mb_substr($d, 0, 199); $p = mb_strrpos($b, ' '); if ($p !== false && $p > 150) $b = mb_substr($b, 0, $p);
    return [rtrim($b, ' ,;.:') . '…', $d];
}

/**
 * v120: tipologie degli articoli, «genera movimenti», descrizione estesa; le voci dell'elenco prezzi diventano articoli di contabilità.
 * Nessun dato si perde: categoria e DPI diventano la tipologia (i DPI che erano «attrezzatura» restano nel registro, voce articoli_dpi_v120).
 */
function art_tipi_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS articoli_tipi (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, codice VARCHAR(12) NOT NULL, nome VARCHAR(80) NOT NULL,
        categoria ENUM('materiale','attrezzatura','servizio','altro') NOT NULL DEFAULT 'materiale', movimenta TINYINT(1) NOT NULL DEFAULT 1, ordine SMALLINT NOT NULL DEFAULT 0, attivo TINYINT(1) NOT NULL DEFAULT 1,
        UNIQUE KEY uk_arttipi (azienda_id, codice), CONSTRAINT fk_arttipi_az FOREIGN KEY (azienda_id) REFERENCES aziende(id)) $T");
    foreach ($pdo->query('SELECT id FROM aziende')->fetchAll(PDO::FETCH_COLUMN) as $az) art_tipi_semina($pdo, (int)$az);
    if (!colonna_esiste('articoli', 'tipo_id')) {
        $pdo->exec("ALTER TABLE articoli ADD descrizione_estesa TEXT NULL AFTER descrizione, ADD tipo_id INT NULL AFTER um, ADD movimenta TINYINT(1) NOT NULL DEFAULT 1 AFTER tipo_id,
            ADD aggiornato DATETIME NULL, ADD aggiornato_da VARCHAR(60) NOT NULL DEFAULT ''");
        $dpiAtt = $pdo->query("SELECT GROUP_CONCAT(codice ORDER BY codice SEPARATOR ', ') FROM articoli WHERE dpi = 1 AND categoria = 'attrezzatura'")->fetchColumn();
        if ($dpiAtt) $pdo->prepare("INSERT INTO registro (utente, azione, dettaglio) VALUES ('sistema', 'articoli_dpi_v120', ?)")->execute([mb_substr('DPI che erano «attrezzatura» (ora tipologia DPI): ' . $dpiAtt, 0, 255)]);
        $pdo->exec("UPDATE articoli a JOIN articoli_tipi t ON t.azienda_id = a.azienda_id AND t.codice = IF(a.dpi = 1, 'DPI', CASE a.categoria WHEN 'materiale' THEN 'MER' WHEN 'attrezzatura' THEN 'ATT' WHEN 'servizio' THEN 'SER' ELSE 'ALT' END)
            SET a.tipo_id = t.id, a.movimenta = t.movimenta");
        $pdo->exec('ALTER TABLE articoli MODIFY tipo_id INT NOT NULL, ADD KEY k_art_tipo (tipo_id), ADD CONSTRAINT fk_art_tipo FOREIGN KEY (tipo_id) REFERENCES articoli_tipi(id), DROP COLUMN categoria, DROP COLUMN dpi');
    }
    // voci dell'elenco prezzi → articoli di contabilità (stesso codice); listino, contabilità e righe dei documenti puntano all'articolo
    $tipoVoci = $pdo->query("SELECT TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'str_voci'")->fetchColumn();
    if ($tipoVoci === 'BASE TABLE') {
        $map = [];
        $sel = $pdo->prepare('SELECT id FROM articoli WHERE azienda_id = ? AND codice = ?');
        $ins = $pdo->prepare('INSERT INTO articoli (azienda_id, codice, descrizione, descrizione_estesa, um, tipo_id, movimenta, note, attivo, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?)');
        $div = $pdo->prepare('INSERT IGNORE INTO articoli_divisioni (articolo_id, divisione_id) SELECT ?, id FROM divisioni WHERE azienda_id = ? AND codice = \'strade\'');
        foreach ($pdo->query('SELECT * FROM str_voci ORDER BY id')->fetchAll() as $v) {
            $az = (int)$v['azienda_id']; $sel->execute([$az, $v['codice']]); $id = (int)$sel->fetchColumn();
            if (!$id) { [$b, $e] = art_descrizioni((string)$v['descrizione']); $tp = (int)$pdo->query("SELECT id FROM articoli_tipi WHERE azienda_id = $az AND codice = 'CON'")->fetchColumn();
                $ins->execute([$az, $v['codice'], $b, $e, mb_substr((string)$v['um'], 0, 10), $tp, $v['note'], (int)$v['attivo'], $v['aggiornato'], $v['aggiornato_da']]); $id = (int)$pdo->lastInsertId(); }
            $div->execute([$id, $az]); $map[(int)$v['id']] = $id;
        }
        foreach ([['str_listino_righe', 'fk_slr_v', 'voce_id', ''], ['str_contabilita', 'fk_cont_voce', 'voce_id', ''], ['md_righe', 'fk_mdr_voce', 'voce_id', ' ON DELETE SET NULL']] as [$t, $fk, $c, $od]) {
            if (!tabella_esiste($t) || !colonna_esiste($t, $c)) continue;
            if ($pdo->query("SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = '$t' AND CONSTRAINT_NAME = '$fk'")->fetchColumn()) $pdo->exec("ALTER TABLE $t DROP FOREIGN KEY $fk");
            $up = $pdo->prepare("UPDATE $t SET $c = ? WHERE $c = ?");
            // prima su valori negativi per non scambiare id vecchi e nuovi che coincidono
            foreach ($map as $old => $new) $up->execute([-$old, $old]);
            foreach ($map as $old => $new) $up->execute([$new, -$old]);
            $pdo->exec("ALTER TABLE $t ADD CONSTRAINT $fk FOREIGN KEY ($c) REFERENCES articoli(id)$od");
        }
        $pdo->exec('DROP TABLE str_voci');
    }
    art_vista_voci($pdo);
}
/** Vista str_voci: le voci dell'elenco prezzi sono gli articoli di contabilità (descrizione completa). */
function art_vista_voci(PDO $pdo): void
{
    $pdo->exec("CREATE OR REPLACE VIEW str_voci AS SELECT a.id, a.azienda_id, a.codice, COALESCE(a.descrizione_estesa, a.descrizione) AS descrizione, a.um, a.note, a.attivo, a.aggiornato, a.aggiornato_da
        FROM articoli a JOIN articoli_tipi t ON t.id = a.tipo_id WHERE t.codice = 'CON'");
}
