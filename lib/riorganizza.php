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
