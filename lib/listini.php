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

/**
 * v213: i listini dei fornitori sono documenti del motore (tipo LIF): testata md_teste (fornitore, data = valido dal, data_fine = valido al,
 * oggetto = nome, riferimento = codice, stato: in_autorizzazione | autorizzato | rifiutato | chiuso = non attivo), righe md_righe (articolo, UM, prezzo; quantità 0).
 * Si usano solo se autorizzati e validi alla data; le righe di RP e degli altri documenti li evadono (origine_riga_id) finché sono validi.
 */
const LIF_ATTIVI = "('in_autorizzazione', 'autorizzato')";
/** Tipo LIF dell'azienda (creato se manca: i listini dei fornitori valgono per tutte le divisioni). */
function lif_tipo(int $az): array
{
    db()->prepare("INSERT IGNORE INTO md_tipi (azienda_id, codice, nome, ciclo, intestatario, causali, valorizzato, evadibile_da, ordine, destinazione) VALUES (?, 'LIF', 'Listino fornitore', 'passivo', 'fornitore', '', 1, '', 35, '')")->execute([$az]);
    return md_tipo($az, 'LIF');
}
/** Prezzo dell'articolo nel listino autorizzato del fornitore valido alla data (il listino con l'inizio più recente). */
function listino_fornitore_prezzo(int $articolo, int $fornitore, ?string $data = null): ?array
{
    $d = $data ?: gmdate('Y-m-d');
    $st = db()->prepare("SELECT r.id riga_id, r.prezzo, r.um, h.id, h.oggetto nome, h.data valido_dal, h.data_fine valido_al FROM md_righe r JOIN md_teste h ON h.id = r.testa_id JOIN md_tipi t ON t.id = h.tipo_id
        WHERE t.codice = 'LIF' AND h.stato = 'autorizzato' AND h.fornitore_id = ? AND r.articolo_id = ? AND h.data <= ? AND (h.data_fine IS NULL OR h.data_fine >= ?)
        ORDER BY h.data DESC, h.id DESC LIMIT 1");
    $st->execute([$fornitore, $articolo, $d, $d]);
    $r = $st->fetch();
    return $r ? ['prezzo' => (float)$r['prezzo'], 'um' => $r['um'], 'listinoId' => (int)$r['id'], 'rigaId' => (int)$r['riga_id'], 'listino' => $r['nome'], 'dal' => $r['valido_dal'], 'al' => $r['valido_al']] : null;
}
/** Voci (articoli con prezzo) dei listini autorizzati del fornitore validi alla data: articolo => riga (la più recente). */
function lif_voci(int $fornitore, string $data): array
{
    $V = []; $st = db()->prepare("SELECT r.id riga_id, r.articolo_id, r.um, r.prezzo, h.id listino_id, h.oggetto listino, a.codice, a.descrizione FROM md_righe r JOIN md_teste h ON h.id = r.testa_id JOIN md_tipi t ON t.id = h.tipo_id
        JOIN articoli a ON a.id = r.articolo_id WHERE t.codice = 'LIF' AND h.stato = 'autorizzato' AND h.fornitore_id = ? AND h.data <= ? AND (h.data_fine IS NULL OR h.data_fine >= ?) ORDER BY a.codice, h.data DESC, h.id DESC");
    $st->execute([$fornitore, $data, $data]);
    foreach ($st as $r) $V[(int)$r['articolo_id']] ??= $r;
    return $V;
}
/** Listino del cliente dell'azienda (della divisione su cui si lavora); altrimenti errore. */
function listino_mio(int $id): array
{
    $st = db()->prepare('SELECT * FROM listini WHERE id = ? AND azienda_id = ?'); $st->execute([$id, AZ()]); $l = $st->fetch();
    if (!$l || (int)$l['divisione_id'] !== (int)(divisione_corrente()['id'] ?? 0)) errore('Listino non trovato.', 404);
    return $l;
}
/** Stato del listino rispetto a oggi. */
function listino_stato(array $l): string
{
    $oggi = gmdate('Y-m-d');
    if (!(int)$l['attivo']) return 'non_attivo';   // per i listini dei fornitori (v213): attivo = stato diverso da «chiuso», valido_dal/al dalla testata
    if ($l['valido_al'] && $l['valido_al'] < $oggi) return 'scaduto';
    if ($l['valido_dal'] && $l['valido_dal'] > $oggi) return 'futuro';
    return 'in_vigore';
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

/**
 * v213 (schema 134): i listini dei fornitori diventano documenti LIF del motore con il flusso autorizzativo «listini»; la tabella listini resta per i clienti.
 * Copia di sicurezza cifrata; voci di costo degli eventi e notifiche ripuntate; tolte le colonne dei fornitori e dell'approvazione della v210.
 */
function listini_fornitore_doc(PDO $pdo, string $T): void
{
    flussi_doc_tabelle($pdo, $T);
    $fk = fn(string $t, string $n) => (bool)$pdo->query("SELECT 1 FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = '$t' AND CONSTRAINT_NAME = '$n'")->fetchColumn();
    $ck = fn(string $t, string $n) => (bool)$pdo->query("SELECT 1 FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = '$t' AND CONSTRAINT_NAME = '$n' AND CONSTRAINT_TYPE = 'CHECK'")->fetchColumn();
    if (colonna_esiste('listini', 'tipo')) {
        $L = $pdo->query("SELECT * FROM listini WHERE tipo = 'fornitore' ORDER BY id")->fetchAll();
        if ($L) {
            $dir = cartella_allegati() . '/archivio'; @mkdir($dir, 0750, true); if (!is_file("$dir/.htaccess")) @file_put_contents("$dir/.htaccess", "Require all denied\n");
            $ids = implode(',', array_column($L, 'id'));
            $arch = ['listini' => $L, 'listino_righe' => $pdo->query("SELECT * FROM listino_righe WHERE listino_id IN ($ids)")->fetchAll()];
            if (file_put_contents("$dir/listini_fornitori_v213.json", json_encode($arch, JSON_UNESCAPED_UNICODE)) === false) throw new RuntimeException('Copia dei listini dei fornitori non riuscita: aggiornamento annullato.');
            require_once __DIR__ . '/backup_cifra.php'; try { backup_cifra_file("$dir/listini_fornitori_v213.json"); } catch (Throwable $e) { }
            $map = [];
            $insH = $pdo->prepare('INSERT INTO md_teste (azienda_id, tipo_id, anno, numero, data, data_fine, stato, passo_aut, fornitore_id, oggetto, riferimento, note, creato, creato_da, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $insR = $pdo->prepare('INSERT INTO md_righe (testa_id, ordine, articolo_id, um, quantita, prezzo, note) VALUES (?, ?, ?, ?, 0, ?, ?)');
            $insA = $pdo->prepare('INSERT INTO md_approvazioni (testa_id, quando, utente_id, utente, azione, passo, nota) VALUES (?, ?, (SELECT id FROM utenti WHERE username = ? LIMIT 1), ?, ?, ?, ?)');
            foreach ($L as $l) {
                $t = (int)lif_tipo((int)$l['azienda_id'])['id'];
                $data = $l['valido_dal'] ?: substr((string)($l['creato'] ?: $l['aggiornato']), 0, 10); $anno = (int)substr($data, 0, 4);
                $num = (int)$pdo->query('SELECT COALESCE(MAX(numero), 0) + 1 FROM md_teste WHERE azienda_id = ' . (int)$l['azienda_id'] . " AND tipo_id = $t AND anno = $anno")->fetchColumn();
                $ap = $l['approvazione'] ?? 'autorizzato';
                $stato = !(int)$l['attivo'] ? 'chiuso' : ($ap === 'proposto' ? 'in_autorizzazione' : ($ap === 'rifiutato' ? 'rifiutato' : 'autorizzato'));
                $insH->execute([$l['azienda_id'], $t, $anno, $num, $data, $l['valido_al'], $stato, $stato === 'in_autorizzazione' ? 0 : null, $l['fornitore_id'], $l['nome'], (string)($l['codice'] ?? ''), $l['note'],
                    $l['creato'] ?: $l['aggiornato'], $l['creato_da'] ?: $l['aggiornato_da'], $l['aggiornato'], $l['aggiornato_da']]);
                $h = (int)$pdo->lastInsertId(); $map[(int)$l['id']] = $h;
                $o = 0; foreach ($pdo->query('SELECT * FROM listino_righe WHERE listino_id = ' . (int)$l['id'] . ' ORDER BY id') as $r) $insR->execute([$h, ++$o, $r['articolo_id'], $r['um'], $r['prezzo'], (string)($r['note'] ?? '')]);
                if (!empty($l['proposto_il'])) $insA->execute([$h, $l['proposto_il'], $l['proposto_da'], (string)$l['proposto_da'], 'proponi', null, '']);
                if (!empty($l['approvato_il'])) $insA->execute([$h, $l['approvato_il'], $l['approvato_da'], (string)$l['approvato_da'], $ap === 'rifiutato' ? 'rifiuta' : 'approva', 0, (string)($l['approvazione_note'] ?? '')]);
            }
            // voci di costo degli eventi (listino → documento LIF) e notifiche
            if (tabella_esiste('str_evento_costi') && colonna_esiste('str_evento_costi', 'listino_id')) {
                if ($fk('str_evento_costi', 'fk_ec_lis')) $pdo->exec('ALTER TABLE str_evento_costi DROP FOREIGN KEY fk_ec_lis');
                foreach ($map as $v => $n) $pdo->exec("UPDATE str_evento_costi SET listino_id = $n WHERE listino_id = $v");
            }
            foreach ($map as $v => $n) $pdo->exec("UPDATE notifiche SET link = '#lisforn/$n' WHERE link = '#lisforn/$v'");
            $pdo->exec("DELETE FROM listino_righe WHERE listino_id IN ($ids)"); $pdo->exec("DELETE FROM listini WHERE id IN ($ids)");
        }
        if (tabella_esiste('str_evento_costi') && colonna_esiste('str_evento_costi', 'listino_id')) {
            if ($fk('str_evento_costi', 'fk_ec_lis')) $pdo->exec('ALTER TABLE str_evento_costi DROP FOREIGN KEY fk_ec_lis');
            $pdo->exec('UPDATE str_evento_costi c LEFT JOIN md_teste h ON h.id = c.listino_id SET c.listino_id = NULL WHERE c.listino_id IS NOT NULL AND h.id IS NULL');
            $pdo->exec('ALTER TABLE str_evento_costi ADD CONSTRAINT fk_ec_lis FOREIGN KEY (listino_id) REFERENCES md_teste(id) ON DELETE SET NULL');
        }
        // listini: solo dei clienti
        foreach (['ck_lis_appr', 'ck_lis_tipo'] as $c) if ($ck('listini', $c)) $pdo->exec("ALTER TABLE listini DROP CONSTRAINT $c");
        if ($fk('listini', 'fk_lis_forn')) $pdo->exec('ALTER TABLE listini DROP FOREIGN KEY fk_lis_forn');
        foreach (['k_lis_appr', 'k_lis_tipo', 'fk_lis_forn'] as $k) if ($pdo->query("SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'listini' AND INDEX_NAME = '$k'")->fetchColumn()) $pdo->exec("ALTER TABLE listini DROP INDEX $k");
        $drop = array_values(array_filter(['approvazione', 'proposto_il', 'proposto_da', 'approvato_il', 'approvato_da', 'approvazione_note', 'fornitore_id', 'tipo'], fn($c) => colonna_esiste('listini', $c)));
        if ($drop) $pdo->exec('ALTER TABLE listini ' . implode(', ', array_map(fn($c) => "DROP COLUMN $c", $drop)) . ', ADD KEY k_lis_att (azienda_id, attivo)');
    }
    $pdo->exec("DELETE FROM permessi_div WHERE funzione IN ('listini_proposta', 'listini_autorizza')");
}
