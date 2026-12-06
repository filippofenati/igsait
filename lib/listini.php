<?php
/**
 * Listini (v197, schema 124): una sola entità per i listini dei clienti e dei fornitori, a testata e righe riferite all'articolo.
 * - listini: tipo (cliente | fornitore), codice facoltativo (unico per azienda), nome, cliente o fornitore, cantiere (solo clienti),
 *   divisione (clienti: Facility o Strade; fornitori: nessuna, valgono per tutte), ribasso (elenchi prezzi dei committenti), validità dal/al.
 * - listino_righe: articolo, unità di misura, prezzo, note (una riga per articolo).
 * - articoli_fornitori: solo la codifica del fornitore (codice e descrizione del fornitore, preferito, note), senza prezzi.
 * - articoli_ultimo_acquisto: ultimo prezzo d'acquisto per articolo e fornitore (da Project, solo consultazione).
 * Prima della v124: listini (solo Facility) e str_listini / str_listino_righe (elenchi prezzi di Strade), prezzi dentro articoli_fornitori,
 * str_forn_listino (voci dei corsi del fornitore, senza articolo).
 */
declare(strict_types=1);

/** Messaggi dei controlli del database aggiunti con i listini (vedi vincolo_messaggio). */
const LISTINI_CHECK = [
    'ck_lis_tipo' => 'Un listino cliente non ha il fornitore; un listino fornitore ha il fornitore e non ha cliente né cantiere.',
    'ck_lis_rib' => 'Il ribasso deve essere tra 0 e 100.',
    'ck_aua_prezzo' => 'Il prezzo d\'acquisto non può essere negativo.',
];

/** Prezzo dell'articolo nel listino del fornitore valido alla data (il listino in vigore con l'inizio più recente). */
function listino_fornitore_prezzo(int $articolo, int $fornitore, ?string $data = null): ?array
{
    $d = $data ?: gmdate('Y-m-d');
    $st = db()->prepare("SELECT r.prezzo, r.um, l.id, l.nome, l.valido_dal, l.valido_al FROM listino_righe r JOIN listini l ON l.id = r.listino_id
        WHERE l.tipo = 'fornitore' AND l.attivo = 1 AND l.approvazione = 'autorizzato' AND l.fornitore_id = ? AND r.articolo_id = ? AND (l.valido_dal IS NULL OR l.valido_dal <= ?) AND (l.valido_al IS NULL OR l.valido_al >= ?)
        ORDER BY l.valido_dal IS NULL, l.valido_dal DESC, l.id DESC LIMIT 1");
    $st->execute([$fornitore, $articolo, $d, $d]);
    $r = $st->fetch();
    return $r ? ['prezzo' => (float)$r['prezzo'], 'um' => $r['um'], 'listinoId' => (int)$r['id'], 'listino' => $r['nome'], 'dal' => $r['valido_dal'], 'al' => $r['valido_al']] : null;
}
/** Listino dell'azienda e del tipo indicato (i listini dei clienti: della divisione su cui si lavora); altrimenti errore. */
function listino_mio(int $id, string $tipo): array
{
    $st = db()->prepare('SELECT * FROM listini WHERE id = ? AND azienda_id = ? AND tipo = ?'); $st->execute([$id, AZ(), $tipo]); $l = $st->fetch();
    if (!$l || ($tipo === 'cliente' && (int)$l['divisione_id'] !== (int)(divisione_corrente()['id'] ?? 0))) errore('Listino non trovato.', 404);
    return $l;
}
/** Stato del listino rispetto a oggi. */
function listino_stato(array $l): string
{
    $oggi = gmdate('Y-m-d');
    if (!(int)$l['attivo']) return 'non_attivo';
    if ($l['valido_al'] && $l['valido_al'] < $oggi) return 'scaduto';
    if ($l['valido_dal'] && $l['valido_dal'] > $oggi) return 'futuro';
    return 'in_vigore';
}
/** v210: approvazione dei listini dei fornitori (proposto → autorizzato o rifiutato). I listini esistenti restano autorizzati; i listini dei clienti non la usano. */
function listini_approvazione(PDO $pdo, string $T): void
{
    if (colonna_esiste('listini', 'approvazione')) return;
    $pdo->exec("ALTER TABLE listini ADD approvazione ENUM('proposto','autorizzato','rifiutato') NOT NULL DEFAULT 'autorizzato' AFTER attivo,
        ADD proposto_il DATETIME NULL AFTER approvazione, ADD proposto_da VARCHAR(60) NULL AFTER proposto_il,
        ADD approvato_il DATETIME NULL AFTER proposto_da, ADD approvato_da VARCHAR(60) NULL AFTER approvato_il, ADD approvazione_note VARCHAR(500) NOT NULL DEFAULT '' AFTER approvato_da,
        ADD KEY k_lis_appr (azienda_id, tipo, approvazione),
        ADD CONSTRAINT ck_lis_appr CHECK (tipo = 'fornitore' OR approvazione = 'autorizzato')");
}
/** v210: il flusso di approvazione dei listini dei fornitori vale nella divisione Strade (le divisioni Facility lavorano come prima). */
function listini_con_approvazione(): bool { return (divisione_corrente()['codice'] ?? '') === 'strade'; }
/** Utenti attivi della divisione che autorizzano i listini (permesso «listini_autorizza» del ruolo). */
function listini_autorizzatori(int $div): array
{
    $R = array_keys(array_filter(permessi_div($div), fn($f) => ($f['listini_autorizza'] ?? 'N') === 'M'));
    if (!$R) return [];
    $st = db()->prepare('SELECT u.id FROM utenti u JOIN utenti_accessi a ON a.utente_id = u.id WHERE u.attivo = 1 AND a.divisione_id = ? AND a.ruolo IN (' . implode(',', array_fill(0, count($R), '?')) . ')');
    $st->execute(array_merge([$div], $R)); return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
}
/** Notifica (campanella ed email) sui listini: link alla pagina dei listini con il listino. */
function listini_notifica(array $l, array $dest, string $testo, int $escludi = 0): void
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $dest), fn($i) => $i && $i !== $escludi))); if (!$ids) return;
    $d = divisione_corrente(); $link = '#lisforn/' . $l['id'];
    $ins = db()->prepare('INSERT INTO notifiche (utente_id, ts, azienda_id, divisione_id, link, testo) VALUES (?, UTC_TIMESTAMP(), ?, ?, ?, ?)');
    foreach ($ids as $i) $ins->execute([$i, $l['azienda_id'], $d['id'] ?? null, $link, mb_substr($testo, 0, 500)]);
    $em = array_filter(db()->query('SELECT email FROM utenti WHERE attivo = 1 AND email <> \'\' AND id IN (' . implode(',', $ids) . ')')->fetchAll(PDO::FETCH_COLUMN), fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL));
    if (!$em) return;
    try { invia_email(implode(',', $em), strtok($testo, "\n"), $testo . "\n\nApri il listino: " . url_app() . $link . "\n\n— " . nome_app() . ' (messaggio automatico)'); }
    catch (Throwable $e) { registra('email_errore', 'listino ' . $l['id'] . ': ' . mb_substr($e->getMessage(), 0, 200)); }
}
/** Divisione di un tipo per l'azienda (id) o null. */
function listini_div(PDO $pdo, int $az, string $cod): ?int
{
    $st = $pdo->prepare('SELECT id FROM divisioni WHERE azienda_id = ? AND codice = ? ORDER BY id LIMIT 1'); $st->execute([$az, $cod]);
    return ($x = $st->fetchColumn()) ? (int)$x : null;
}

/** v124: una sola testata e una sola tabella di righe per tutti i listini; prezzi dei fornitori fuori dall'articolo. */
function listini_unifica(PDO $pdo, string $T): void
{
    $log = [];
    $fkDi = function (string $t, string $c) use ($pdo): array {
        $st = $pdo->prepare('SELECT k.CONSTRAINT_NAME, k.REFERENCED_TABLE_NAME, r.DELETE_RULE FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r
            ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME WHERE k.TABLE_SCHEMA = DATABASE() AND k.TABLE_NAME = ? AND k.COLUMN_NAME = ? AND k.REFERENCED_TABLE_NAME IS NOT NULL');
        $st->execute([$t, $c]); return $st->fetchAll();
    };
    $az1 = (int)$pdo->query('SELECT MIN(id) FROM aziende')->fetchColumn();

    // 1. testata unica
    if (!colonna_esiste('listini', 'tipo')) {
        $pdo->exec("UPDATE listini SET azienda_id = $az1 WHERE azienda_id IS NULL");
        $pdo->exec("ALTER TABLE listini ADD tipo ENUM('cliente', 'fornitore') NOT NULL DEFAULT 'cliente' AFTER id, ADD codice VARCHAR(40) NULL AFTER tipo,
            ADD divisione_id INT NULL AFTER azienda_id, ADD fornitore_id INT NULL AFTER cliente_id, ADD ribasso DECIMAL(7,4) NOT NULL DEFAULT 0 AFTER cantiere_id,
            MODIFY nome VARCHAR(200) NOT NULL, MODIFY azienda_id INT NOT NULL");
        $pdo->exec("UPDATE listini l SET divisione_id = (SELECT d.id FROM divisioni d WHERE d.azienda_id = l.azienda_id AND d.codice = 'facility' ORDER BY d.id LIMIT 1) WHERE l.tipo = 'cliente'");
        $pdo->exec("ALTER TABLE listini ADD UNIQUE KEY uk_lis_cod (azienda_id, codice), ADD KEY k_lis_tipo (azienda_id, tipo, attivo),
            ADD CONSTRAINT fk_lis_forn FOREIGN KEY (fornitore_id) REFERENCES fornitori(id), ADD CONSTRAINT fk_lis_div FOREIGN KEY (divisione_id) REFERENCES divisioni(id),
            ADD CONSTRAINT ck_lis_tipo CHECK ((tipo = 'cliente' AND fornitore_id IS NULL) OR (tipo = 'fornitore' AND fornitore_id IS NOT NULL AND cliente_id IS NULL AND cantiere_id IS NULL)),
            ADD CONSTRAINT ck_lis_rib CHECK (ribasso BETWEEN 0 AND 100)");
    }
    if (!colonna_esiste('listino_righe', 'note'))
        $pdo->exec("ALTER TABLE listino_righe MODIFY prezzo DECIMAL(14,4) NOT NULL DEFAULT 0, ADD note VARCHAR(255) NOT NULL DEFAULT ''");

    // copia dei dati che si spostano (cifrata, in allegati/archivio)
    $arch = [];
    foreach (['str_listini', 'str_listino_righe', 'str_forn_listino'] as $t) if (tabella_esiste($t)) $arch[$t] = $pdo->query("SELECT * FROM `$t`")->fetchAll();
    if (colonna_esiste('articoli_fornitori', 'prezzo')) $arch['articoli_fornitori'] = $pdo->query('SELECT * FROM articoli_fornitori')->fetchAll();
    if ($arch) {
        $dir = cartella_allegati() . '/archivio'; @mkdir($dir, 0750, true); if (!is_file("$dir/.htaccess")) @file_put_contents("$dir/.htaccess", "Require all denied\n");
        if (file_put_contents("$dir/listini_v124.json", json_encode($arch, JSON_UNESCAPED_UNICODE)) === false) throw new RuntimeException('Copia dei listini non riuscita: aggiornamento annullato.');
        require_once __DIR__ . '/backup_cifra.php'; try { backup_cifra_file("$dir/listini_v124.json"); } catch (Throwable $e) { }
    }
    $pdo->exec('CREATE TEMPORARY TABLE IF NOT EXISTS tmp_lis_map (vecchio INT PRIMARY KEY, nuovo INT NOT NULL)');
    $ripunta = function (string $vecchia, string $nuova) use ($pdo, $fkDi, &$log): void {   // le colonne che puntavano alla tabella vecchia puntano a quella nuova, con gli id nuovi
        $st = $pdo->prepare('SELECT DISTINCT TABLE_NAME, COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = ?'); $st->execute([$vecchia]);
        foreach ($st->fetchAll(PDO::FETCH_NUM) as [$t, $c]) {
            if ($t === 'str_listino_righe' || $t === $vecchia) continue;
            foreach ($fkDi($t, $c) as $f) if ($f['REFERENCED_TABLE_NAME'] === $vecchia) {
                $regola = in_array($f['DELETE_RULE'], ['CASCADE', 'SET NULL'], true) ? ' ON DELETE ' . $f['DELETE_RULE'] : '';
                $pdo->exec("ALTER TABLE `$t` DROP FOREIGN KEY `{$f['CONSTRAINT_NAME']}`");
                $pdo->exec("UPDATE `$t` x JOIN tmp_lis_map m ON m.vecchio = x.`$c` SET x.`$c` = m.nuovo");
                $pdo->exec("ALTER TABLE `$t` ADD CONSTRAINT `{$f['CONSTRAINT_NAME']}` FOREIGN KEY (`$c`) REFERENCES `$nuova`(id)$regola");
                $log[] = "$t.$c ora punta a $nuova";
            }
        }
    };

    // 2. elenchi prezzi dei committenti (Strade) → listini cliente della divisione Strade
    if (tabella_esiste('str_listini')) {
        $pdo->exec('DELETE FROM tmp_lis_map');
        $ins = $pdo->prepare("INSERT INTO listini (tipo, codice, nome, azienda_id, divisione_id, cliente_id, ribasso, note, attivo, aggiornato, aggiornato_da, creato, creato_da)
            VALUES ('cliente', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $n = 0;
        foreach ($pdo->query('SELECT * FROM str_listini ORDER BY id')->fetchAll() as $l) {
            $ins->execute([$l['codice'], $l['nome'], $l['azienda_id'], listini_div($pdo, (int)$l['azienda_id'], 'strade'), $l['committente_id'], $l['ribasso'], $l['note'], $l['attivo'],
                $l['aggiornato'], $l['aggiornato_da'], $l['creato'] ?? null, $l['creato_da'] ?? '']);
            $pdo->prepare('INSERT INTO tmp_lis_map (vecchio, nuovo) VALUES (?, ?)')->execute([$l['id'], (int)$pdo->lastInsertId()]); $n++;
        }
        $nr = $pdo->exec("INSERT INTO listino_righe (listino_id, articolo_id, um, prezzo) SELECT m.nuovo, r.voce_id, a.um, r.prezzo FROM str_listino_righe r JOIN tmp_lis_map m ON m.vecchio = r.listino_id JOIN articoli a ON a.id = r.voce_id");
        $ripunta('str_listini', 'listini');
        $pdo->exec('DROP TABLE IF EXISTS str_listino_righe'); $pdo->exec('DROP TABLE str_listini');
        $log[] = "elenchi prezzi di Strade: $n listini e $nr righe portati in listini / listino_righe";
    }

    // 3. voci dei corsi dei fornitori (senza articolo) → articoli «Servizi» nel listino del fornitore
    if (tabella_esiste('str_forn_listino')) {
        $map = []; $nl = 0;
        foreach ($pdo->query('SELECT DISTINCT azienda_id, fornitore_id FROM str_forn_listino')->fetchAll() as $g) {
            $pdo->prepare("INSERT INTO listini (tipo, nome, azienda_id, fornitore_id, attivo, aggiornato, aggiornato_da) VALUES ('fornitore', 'Corsi e servizi', ?, ?, 1, UTC_TIMESTAMP(), 'sistema')")
                ->execute([$g['azienda_id'], $g['fornitore_id']]);
            $lid = (int)$pdo->lastInsertId(); $nl++;
            $st = $pdo->prepare('SELECT * FROM str_forn_listino WHERE azienda_id = ? AND fornitore_id = ? ORDER BY ordine, id'); $st->execute([$g['azienda_id'], $g['fornitore_id']]);
            foreach ($st->fetchAll() as $v) {
                $cod = $v['codice'] !== '' ? $v['codice'] : 'SER-' . $v['id'];
                $ex = $pdo->prepare('SELECT id FROM articoli WHERE azienda_id = ? AND codice = ?'); $ex->execute([$g['azienda_id'], $cod]);
                if (!($aid = (int)$ex->fetchColumn())) {
                    $pdo->prepare('INSERT INTO articoli (azienda_id, codice, descrizione, um, tipo_id, movimenta, attivo, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, 0, ?, UTC_TIMESTAMP(), ?)')
                        ->execute([$g['azienda_id'], mb_substr($cod, 0, 40), mb_substr($v['descrizione'], 0, 200), mb_substr($v['um'], 0, 10), art_tipo_id((int)$g['azienda_id'], 'SER'), $v['attivo'], 'sistema']);
                    $aid = (int)$pdo->lastInsertId();
                }
                $pdo->prepare('INSERT IGNORE INTO listino_righe (listino_id, articolo_id, um, prezzo) VALUES (?, ?, ?, ?)')->execute([$lid, $aid, mb_substr($v['um'], 0, 10), $v['prezzo']]);
                $map[(int)$v['id']] = $aid;
            }
        }
        if (colonna_esiste('str_evento_costi', 'voce_id')) {
            foreach ($fkDi('str_evento_costi', 'voce_id') as $f) $pdo->exec("ALTER TABLE str_evento_costi DROP FOREIGN KEY `{$f['CONSTRAINT_NAME']}`");
            foreach ($map as $old => $new) $pdo->prepare('UPDATE str_evento_costi SET voce_id = ? WHERE voce_id = ?')->execute([$new, $old]);
            $pdo->exec('UPDATE str_evento_costi SET voce_id = NULL WHERE voce_id IS NOT NULL AND voce_id NOT IN (SELECT id FROM articoli)');
            $pdo->exec('ALTER TABLE str_evento_costi CHANGE voce_id articolo_id INT NULL, ADD CONSTRAINT fk_evc_art FOREIGN KEY (articolo_id) REFERENCES articoli(id)');
        }
        $pdo->exec('DROP TABLE str_forn_listino');
        $log[] = "voci dei corsi dei fornitori: " . count($map) . " voci in $nl listini fornitore (articoli della tipologia Servizi)";
    }

    // 4. prezzi fuori dall'articolo: ultimo prezzo d'acquisto (Project) a parte, sull'articolo solo la codifica del fornitore
    $pdo->exec("CREATE TABLE IF NOT EXISTS articoli_ultimo_acquisto (articolo_id INT NOT NULL, fornitore_id INT NOT NULL, prezzo DECIMAL(12,4) NOT NULL, data DATE NULL,
        origine VARCHAR(20) NOT NULL DEFAULT 'project', aggiornato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (articolo_id, fornitore_id), KEY k_aua_forn (fornitore_id),
        CONSTRAINT fk_aua_art FOREIGN KEY (articolo_id) REFERENCES articoli(id) ON DELETE CASCADE, CONSTRAINT fk_aua_forn FOREIGN KEY (fornitore_id) REFERENCES fornitori(id),
        CONSTRAINT ck_aua_prezzo CHECK (prezzo >= 0)) $T");
    if (colonna_esiste('articoli_fornitori', 'prezzo')) {
        $n = $pdo->exec('INSERT IGNORE INTO articoli_ultimo_acquisto (articolo_id, fornitore_id, prezzo, data, origine) SELECT articolo_id, fornitore_id, prezzo, '
            . (colonna_esiste('articoli_fornitori', 'data_prezzo') ? 'data_prezzo' : 'NULL') . ", 'project' FROM articoli_fornitori WHERE prezzo IS NOT NULL");
        foreach ($pdo->query("SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'articoli_fornitori' AND CONSTRAINT_TYPE = 'CHECK' AND CONSTRAINT_NAME = 'ck_artforn_prezzo'")->fetchAll(PDO::FETCH_COLUMN) as $c)
            $pdo->exec("ALTER TABLE articoli_fornitori DROP CONSTRAINT `$c`");
        $pdo->exec('ALTER TABLE articoli_fornitori DROP COLUMN prezzo' . (colonna_esiste('articoli_fornitori', 'data_prezzo') ? ', DROP COLUMN data_prezzo' : ''));
        $log[] = "ultimo prezzo d'acquisto da Project: $n prezzi in articoli_ultimo_acquisto; articoli_fornitori senza prezzo";
    }
    $pdo->exec('DROP TEMPORARY TABLE IF EXISTS tmp_lis_map');
    foreach ($log as $l) $pdo->prepare("INSERT INTO registro (utente, azione, dettaglio) VALUES ('sistema', 'listini_v124', ?)")->execute([mb_substr($l, 0, 255)]);
}
