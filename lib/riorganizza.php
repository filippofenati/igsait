<?php
/**
 * Riorganizzazione del database (docs/RIORGANIZZAZIONE_DB.md): anagrafiche uniche per azienda con l'abbinamento alle divisioni.
 * Fase 1A: clienti, fornitori e articoli abbinati alle divisioni con tabelle di collegamento (al posto del testo «facility,strade»);
 * destinazioni come sedi del cliente.
 */
declare(strict_types=1);

/** Anagrafiche abbinate alle divisioni: tabella => [tabella di collegamento, colonna]. */
const ANAG_DIVISIONI = ['clienti' => ['clienti_divisioni', 'cliente_id'], 'fornitori' => ['fornitori_divisioni', 'fornitore_id'], 'articoli' => ['articoli_divisioni', 'articolo_id'],
    'mezzi' => ['mezzi_divisioni', 'mezzo_id'], 'attrezzature' => ['attrezzature_divisioni', 'attrezzatura_id']];
/** Tabelle rinominate dalla riorganizzazione: vecchio nome => nuovo (anche nello storico delle modifiche). */
const RIORG_RINOMINE = ['str_mezzi' => 'mezzi', 'str_attrezzature' => 'attrezzature'];

function riorg_rinomine(PDO $pdo): void
{
    foreach (RIORG_RINOMINE as $da => $a) {
        if (!tabella_esiste($da) || tabella_esiste($a)) continue;
        $pdo->exec("RENAME TABLE $da TO $a");
        if (tabella_esiste('storico_modifiche')) $pdo->prepare('UPDATE storico_modifiche SET tabella = ? WHERE tabella = ?')->execute([$a, $da]);
    }
}
function riorg_1b(PDO $pdo, string $T): void
{
    foreach (['mezzi', 'attrezzature'] as $tab) {
        [$lk, $col] = ANAG_DIVISIONI[$tab]; $nuova = !tabella_esiste($lk);
        $pdo->exec("CREATE TABLE IF NOT EXISTS $lk ($col INT NOT NULL, divisione_id INT NOT NULL, PRIMARY KEY ($col, divisione_id), KEY k_{$lk}_div (divisione_id),
            CONSTRAINT fk_{$lk}_x FOREIGN KEY ($col) REFERENCES $tab(id) ON DELETE CASCADE, CONSTRAINT fk_{$lk}_div FOREIGN KEY (divisione_id) REFERENCES divisioni(id) ON DELETE CASCADE) $T");
        if ($nuova) $pdo->exec("INSERT IGNORE INTO $lk ($col, divisione_id) SELECT x.id, d.id FROM $tab x JOIN divisioni d ON d.azienda_id = x.azienda_id AND d.codice = 'strade'");
    }
}

function riorg_1a(PDO $pdo, string $T): void
{
    foreach (['clienti', 'fornitori', 'articoli'] as $tab) { [$lk, $col] = ANAG_DIVISIONI[$tab];
        $nuova = !tabella_esiste($lk);
        $pdo->exec("CREATE TABLE IF NOT EXISTS $lk ($col INT NOT NULL, divisione_id INT NOT NULL, PRIMARY KEY ($col, divisione_id), KEY k_{$lk}_div (divisione_id),
            CONSTRAINT fk_{$lk}_x FOREIGN KEY ($col) REFERENCES $tab(id) ON DELETE CASCADE, CONSTRAINT fk_{$lk}_div FOREIGN KEY (divisione_id) REFERENCES divisioni(id) ON DELETE CASCADE) $T");
        if (!$nuova) continue;
        if ($tab === 'clienti' && colonna_esiste('clienti', 'divisioni')) {
            // dal testo «facility,strade» alle divisioni dell'azienda del cliente; Facility anche se ha cantieri Facility
            $pdo->exec("INSERT IGNORE INTO clienti_divisioni (cliente_id, divisione_id) SELECT c.id, d.id FROM clienti c JOIN divisioni d ON d.azienda_id = c.azienda_id AND FIND_IN_SET(d.codice, c.divisioni) > 0");
            $pdo->exec("INSERT IGNORE INTO clienti_divisioni (cliente_id, divisione_id) SELECT DISTINCT c.id, d.id FROM clienti c JOIN cantieri k ON k.cliente_id = c.id OR k.cliente_fatt_id = c.id
                JOIN divisioni d ON d.azienda_id = c.azienda_id AND d.codice = 'facility'");
        } elseif ($tab !== 'clienti') {
            // fornitori e articoli finora visibili in tutte le divisioni dell'azienda
            $pdo->exec("INSERT IGNORE INTO $lk ($col, divisione_id) SELECT x.id, d.id FROM $tab x JOIN divisioni d ON d.azienda_id = x.azienda_id");
        }
    }
    if (colonna_esiste('clienti', 'divisioni')) $pdo->exec('ALTER TABLE clienti DROP COLUMN divisioni');
    // destinazioni: sedi del cliente (dal cliente dei cantieri che le usano)
    if (!colonna_esiste('destinazioni', 'cliente_id')) {
        $pdo->exec('ALTER TABLE destinazioni ADD cliente_id INT NULL AFTER id, ADD KEY k_dest_cli (cliente_id), ADD CONSTRAINT fk_dest_cli FOREIGN KEY (cliente_id) REFERENCES clienti(id)');
        $pdo->exec('UPDATE destinazioni d JOIN (SELECT destinazione_id, MIN(cliente_id) c, COUNT(DISTINCT cliente_id) n FROM cantieri WHERE destinazione_id IS NOT NULL GROUP BY destinazione_id) k ON k.destinazione_id = d.id
            SET d.cliente_id = k.c WHERE k.n = 1');
        // sede di nessun cliente: resta senza cliente finché non si sceglie (la colonna diventa obbligatoria quando tutte hanno il cliente)
        if (!(int)$pdo->query('SELECT COUNT(*) FROM destinazioni WHERE cliente_id IS NULL')->fetchColumn()) $pdo->exec('ALTER TABLE destinazioni MODIFY cliente_id INT NOT NULL');
    }
}

/** Condizione SQL: l'elemento ($alias.id della tabella $tab) è abbinato alla divisione corrente (sempre vera senza divisione). */
function in_div(string $tab, string $alias, ?int $div = null): string
{
    $div = $div ?? (int)(divisione_corrente()['id'] ?? 0); if (!$div) return '1=1';
    [$lk, $col] = ANAG_DIVISIONI[$tab];
    return "EXISTS (SELECT 1 FROM $lk xd WHERE xd.$col = $alias.id AND xd.divisione_id = $div)";
}
/** Condizione SQL: il cliente $alias è abbinato alla divisione con questo codice (facility, strade) della sua azienda. */
function cli_div_sql(string $alias, string $codice): string
{
    return "EXISTS (SELECT 1 FROM clienti_divisioni xcd JOIN divisioni xdd ON xdd.id = xcd.divisione_id WHERE xcd.cliente_id = $alias.id AND xdd.codice = " . db()->quote($codice) . ')';
}
/** Abbina (o toglie) un'anagrafica alla divisione di codice $codice dell'azienda $az. */
function anag_div(string $tab, int $id, string $codice, int $az, bool $abbina = true): void
{
    [$lk, $col] = ANAG_DIVISIONI[$tab];
    $st = db()->prepare('SELECT id FROM divisioni WHERE azienda_id = ? AND codice = ?'); $st->execute([$az, $codice]); $d = (int)$st->fetchColumn(); if (!$d) return;
    if ($abbina) db()->prepare("INSERT IGNORE INTO $lk ($col, divisione_id) VALUES (?, ?)")->execute([$id, $d]);
    else db()->prepare("DELETE FROM $lk WHERE $col = ? AND divisione_id = ?")->execute([$id, $d]);
}
/** Codici delle divisioni a cui è abbinato un cliente. */
function cli_div_codici(int $cid): array
{
    return db()->query("SELECT d.codice FROM clienti_divisioni x JOIN divisioni d ON d.id = x.divisione_id WHERE x.cliente_id = $cid ORDER BY d.codice")->fetchAll(PDO::FETCH_COLUMN);
}
/** Divisioni (id) abbinate a un'anagrafica e divisioni dell'azienda corrente (per le caselle nella scheda). */
function anag_div_ids(string $tab, int $id): array
{
    [$lk, $col] = ANAG_DIVISIONI[$tab];
    return array_map('intval', db()->query("SELECT divisione_id FROM $lk WHERE $col = $id")->fetchAll(PDO::FETCH_COLUMN));
}
function divisioni_azienda(int $az): array
{
    return array_map(fn($d) => ['id' => (int)$d['id'], 'codice' => $d['codice'], 'nome' => $d['nome']], db()->query("SELECT id, codice, nome FROM divisioni WHERE azienda_id = $az AND attivo = 1 ORDER BY id")->fetchAll());
}
/** Salva le divisioni scelte nella scheda (solo divisioni dell'azienda; almeno quella corrente se nessuna). */
function anag_div_salva(string $tab, int $id, $scelte, int $az): void
{
    [$lk, $col] = ANAG_DIVISIONI[$tab];
    $ok = array_column(divisioni_azienda($az), 'id'); $S = array_values(array_intersect($ok, array_map('intval', (array)$scelte)));
    if (!$S) { $c = (int)(divisione_corrente()['id'] ?? 0); if ($c) $S = [$c]; }
    db()->prepare("DELETE FROM $lk WHERE $col = ? AND divisione_id IN (" . implode(',', $ok ?: [0]) . ')')->execute([$id]);
    $ins = db()->prepare("INSERT IGNORE INTO $lk ($col, divisione_id) VALUES (?, ?)"); foreach ($S as $d) $ins->execute([$id, $d]);
}

/** Passi di aggiornamento dopo la v72 (la catena storica in core.php si esegue solo per le installazioni più vecchie). */
function migra_dopo_72(PDO $pdo, string $T, int $v): void
{
    if ($v < 73) riorg_1c($pdo, $T);   // v73: dipendenti in un'anagrafica unica per azienda, abbinati alle divisioni
}

/* ---------------- fase 1C: dipendenti (persona unica per azienda) ---------------- */
/** Colonne che dipendono dalla coppia persona-divisione (in dipendenti_divisioni). */
const DIP_COLONNE_DIV = ['area_id', 'caposquadra'];

/** Divide «ROSSI MARIO» in cognome e nome: con il codice fiscale si sceglie il punto in cui le lettere del cognome corrispondono; altrimenti l'ultima parola è il nome. */
function riorg_dividi_nome(string $nominativo, ?string $cf): array
{
    $p = preg_split('/\s+/', trim($nominativo)); if (count($p) < 2) return [trim($nominativo), ''];
    $cod = function (string $s, bool $nome): string { $s = strtoupper(preg_replace('/[^A-Za-z]/', '', iconv('UTF-8', 'ASCII//TRANSLIT', $s) ?: $s));
        $c = preg_replace('/[AEIOU]/', '', $s); $v = preg_replace('/[^AEIOU]/', '', $s);
        if ($nome && strlen($c) >= 4) $c = $c[0] . $c[2] . $c[3];
        return substr(str_pad(substr($c . $v, 0, 3), 3, 'X'), 0, 3); };
    $cf = strtoupper(trim((string)$cf));
    if (strlen($cf) === 16) for ($i = 1; $i < count($p); $i++) {
        $cg = implode(' ', array_slice($p, 0, $i)); $nm = implode(' ', array_slice($p, $i));
        if ($cod($cg, false) === substr($cf, 0, 3) && $cod($nm, true) === substr($cf, 3, 3)) return [$cg, $nm];
    }
    // senza codice fiscale: il cognome è la prima parola (con le particelle De, Di, Da, Del, Della, La, Lo, Van, Von…), il resto è il nome
    $n = 1; while ($n < count($p) - 1 && in_array(mb_strtoupper(rtrim($p[$n - 1], "'")), ['DE', 'DI', 'DA', 'DEL', 'DELLA', 'DELLE', 'DEI', 'DEGLI', 'DAL', 'DALLA', 'LA', 'LO', 'LE', 'LI', 'VAN', 'VON', 'D', 'MC', 'MAC', 'EL', 'AL', 'BEN', 'ABU'], true)) $n++;
    return [implode(' ', array_slice($p, 0, $n)), implode(' ', array_slice($p, $n))];
}

function riorg_1c(PDO $pdo, string $T): void
{
    if (!tabella_esiste('str_dipendenti')) return;   // già fatto
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    $base = (int)$pdo->query('SELECT COALESCE(MAX(id), 0) FROM str_dipendenti')->fetchColumn();
    // vincoli verso i dipendenti Facility: si tolgono, si rinumerano i riferimenti, si ricreano verso l'anagrafica unica
    $fk = $pdo->query("SELECT k.table_name t, k.column_name c, k.constraint_name n, r.delete_rule d FROM information_schema.key_column_usage k JOIN information_schema.referential_constraints r
        ON r.constraint_schema = k.constraint_schema AND r.constraint_name = k.constraint_name WHERE k.table_schema = DATABASE() AND k.referenced_table_name = 'dipendenti'")->fetchAll();
    foreach ($fk as $f) $pdo->exec("ALTER TABLE `{$f['t']}` DROP FOREIGN KEY `{$f['n']}`");
    foreach (array_unique(array_map(fn($f) => $f['t'] . '|' . $f['c'], $fk)) as $tc) { [$t, $c] = explode('|', $tc); $pdo->exec("UPDATE `$t` SET `$c` = `$c` + $base WHERE `$c` IS NOT NULL"); }
    foreach ($pdo->query('SELECT * FROM paghe_mese')->fetchAll() as $pm) {   // ore paghe preparate: chiavi «dipendente|cantiere»
        $d = json_decode($pm['dati'], true) ?: []; $n = [];
        foreach ($d as $k => $v) { [$dip, $c] = array_pad(explode('|', (string)$k, 2), 2, ''); $n[((int)$dip + $base) . "|$c"] = $v; }
        $pdo->prepare('UPDATE paghe_mese SET dati = ? WHERE anno = ? AND mese = ? AND azienda_id = ?')->execute([json_encode($n), $pm['anno'], $pm['mese'], $pm['azienda_id']]);
    }
    if (tabella_esiste('storico_modifiche')) { $pdo->exec("UPDATE storico_modifiche SET record_id = record_id + $base WHERE tabella = 'dipendenti'"); $pdo->exec("UPDATE storico_modifiche SET tabella = 'dipendenti' WHERE tabella = 'str_dipendenti'"); }
    if (tabella_esiste('documenti_link')) $pdo->exec("UPDATE documenti_link SET ref_id = ref_id + $base WHERE oggetto = 'dipendente'");
    // persone Facility nell'anagrafica unica (con cognome e nome separati)
    if (!colonna_esiste('str_dipendenti', 'nominativo_norm')) $pdo->exec("ALTER TABLE str_dipendenti ADD nominativo VARCHAR(161) AS (TRIM(CONCAT(cognome, ' ', nome))) VIRTUAL AFTER nome,
        ADD nominativo_norm VARCHAR(160) NOT NULL DEFAULT '' AFTER nominativo, ADD KEY k_dip_norm (azienda_id, nominativo_norm)");
    $pdo->exec("UPDATE str_dipendenti SET nominativo_norm = UPPER(TRIM(REGEXP_REPLACE(CONCAT(cognome, ' ', nome), '\\\\s+', ' ')))");
    $ins = $pdo->prepare("INSERT INTO str_dipendenti (id, azienda_id, codice_project, cognome, nome, codice_fiscale, nominativo_norm, stato, note, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $FM = $pdo->query('SELECT * FROM dipendenti ORDER BY id')->fetchAll();
    foreach ($FM as $d) { [$cg, $nm] = riorg_dividi_nome((string)$d['nominativo'], $d['codice_fiscale']);
        $ins->execute([(int)$d['id'] + $base, $d['azienda_id'], $d['codice_project'], mb_substr($cg, 0, 80), mb_substr($nm, 0, 80), (string)($d['codice_fiscale'] ?? ''), $d['nominativo_norm'],
            (int)$d['attivo'] ? 'in_forza' : 'cessato', $d['note'], $d['aggiornato'], $d['aggiornato_da']]); }
    // abbinamento alle divisioni con i dati propri della coppia persona-divisione (area, caposquadra)
    $pdo->exec("CREATE TABLE IF NOT EXISTS dipendenti_divisioni (dipendente_id INT NOT NULL, divisione_id INT NOT NULL, area_id INT NULL, caposquadra TINYINT(1) NOT NULL DEFAULT 0,
        PRIMARY KEY (dipendente_id, divisione_id), KEY k_dd_div (divisione_id), KEY k_dd_area (area_id),
        CONSTRAINT fk_dd_dip FOREIGN KEY (dipendente_id) REFERENCES str_dipendenti(id) ON DELETE CASCADE, CONSTRAINT fk_dd_div FOREIGN KEY (divisione_id) REFERENCES divisioni(id) ON DELETE CASCADE,
        CONSTRAINT fk_dd_area FOREIGN KEY (area_id) REFERENCES aree(id) ON DELETE SET NULL) $T");
    $pdo->exec("INSERT IGNORE INTO dipendenti_divisioni (dipendente_id, divisione_id, area_id, caposquadra) SELECT s.id, d.id, s.area_id, s.caposquadra FROM str_dipendenti s
        JOIN divisioni d ON d.azienda_id = s.azienda_id AND d.codice = 'strade' WHERE s.id <= $base");
    $pdo->exec("INSERT IGNORE INTO dipendenti_divisioni (dipendente_id, divisione_id) SELECT s.id, d.id FROM str_dipendenti s JOIN divisioni d ON d.azienda_id = s.azienda_id AND d.codice = 'facility' WHERE s.id > $base");
    $pdo->exec('ALTER TABLE str_dipendenti DROP FOREIGN KEY fk_sdip_area'); $pdo->exec('ALTER TABLE str_dipendenti DROP COLUMN area_id, DROP COLUMN caposquadra');
    $pdo->exec('DROP TABLE dipendenti');
    $pdo->exec('RENAME TABLE str_dipendenti TO dipendenti');
    foreach ($fk as $f) $pdo->exec("ALTER TABLE `{$f['t']}` ADD CONSTRAINT `{$f['n']}` FOREIGN KEY (`{$f['c']}`) REFERENCES dipendenti(id) ON DELETE {$f['d']}");
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    riorg_viste_dipendenti($pdo);
}
/** Viste per divisione: le persone abbinate alla divisione con i dati della coppia persona-divisione (si leggono come una tabella). */
function riorg_viste_dipendenti(PDO $pdo): void
{
    $pdo->exec("CREATE OR REPLACE VIEW v_dipendenti_strade AS SELECT d.*, dd.area_id, dd.caposquadra, dd.divisione_id FROM dipendenti d JOIN dipendenti_divisioni dd ON dd.dipendente_id = d.id
        JOIN divisioni dv ON dv.id = dd.divisione_id AND dv.codice = 'strade'");
    $pdo->exec("CREATE OR REPLACE VIEW v_dipendenti_facility AS SELECT d.*, (d.stato = 'in_forza') attivo, dd.area_id, dd.divisione_id FROM dipendenti d JOIN dipendenti_divisioni dd ON dd.dipendente_id = d.id
        JOIN divisioni dv ON dv.id = dd.divisione_id AND dv.codice = 'facility'");
}
/**
 * Scrive una persona dell'anagrafica unica e i suoi dati nella divisione (area, caposquadra) e la abbina alla divisione.
 * $id = 0: nuova. Restituisce l'id.
 */
function dip_scrivi(int $id, array $campi, string $divCodice, int $az, string $chi): int
{
    $div = array_intersect_key($campi, array_flip(DIP_COLONNE_DIV)); $per = array_diff_key($campi, $div);
    if (isset($per['cognome']) || isset($per['nome']) || isset($per['nominativo'])) {
        if (isset($per['nominativo'])) { [$per['cognome'], $per['nome']] = riorg_dividi_nome((string)$per['nominativo'], $per['codice_fiscale'] ?? null); unset($per['nominativo']); }
        $per['nominativo_norm'] = norm_nome(trim(($per['cognome'] ?? '') . ' ' . ($per['nome'] ?? '')));
    }
    if ($id) { if ($per) db()->prepare('UPDATE dipendenti SET ' . implode(', ', array_map(fn($c) => "$c = ?", array_keys($per))) . ', aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute(array_merge(array_values($per), [$chi, $id])); }
    else { db()->prepare('INSERT INTO dipendenti (' . implode(', ', array_keys($per)) . ', azienda_id, aggiornato, aggiornato_da) VALUES (' . str_repeat('?, ', count($per)) . '?, UTC_TIMESTAMP(), ?)')->execute(array_merge(array_values($per), [$az, $chi])); $id = (int)db()->lastInsertId(); }
    dip_div_scrivi($id, $divCodice, $az, $div);
    return $id;
}
/** Abbina la persona alla divisione (codice) e scrive area e caposquadra se indicati. */
function dip_div_scrivi(int $id, string $divCodice, int $az, array $div = []): void
{
    $st = db()->prepare('SELECT id FROM divisioni WHERE azienda_id = ? AND codice = ?'); $st->execute([$az, $divCodice]); $d = (int)$st->fetchColumn(); if (!$d) return;
    db()->prepare('INSERT IGNORE INTO dipendenti_divisioni (dipendente_id, divisione_id) VALUES (?, ?)')->execute([$id, $d]);
    if ($div) db()->prepare('UPDATE dipendenti_divisioni SET ' . implode(', ', array_map(fn($c) => "$c = ?", array_keys($div))) . ' WHERE dipendente_id = ? AND divisione_id = ?')->execute(array_merge(array_values($div), [$id, $d]));
}
