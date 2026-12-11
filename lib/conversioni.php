<?php
/**
 * v325: tabelle di conversione del gestionale verso Project (storico, fino al passaggio) e verso Odoo (collegamento quotidiano),
 * e verifica della migrazione con registro delle verifiche.
 *
 * Una tabella di conversione per entità (cv_conti, cv_iva, cv_pagamenti, cv_banche, cv_clienti, cv_fornitori), ognuna con chiave esterna
 * composta (id, azienda) verso la riga del gestionale: nessuna tabella «jolly», nessuna conversione verso una riga di un'altra azienda.
 * Una riga = un abbinamento: sistema (project | odoo), database Odoo, codice e descrizione esterni, id Odoo, validità.
 * Un abbinamento superato non si cancella: si chiude con la data di fine validità (valido_al) e se ne apre uno nuovo.
 * Vincoli: una sola conversione aperta per riga del gestionale e sistema; un codice Project aperto su una sola riga per azienda;
 * un id Odoo aperto su una sola riga per database.
 */

const CV_ENT = [
    'conti'     => ['tab' => 'pdc',          'col' => 'pdc_id',          'p' => 'cvc', 'nome' => 'Piano dei conti', 'uno' => 'conto',     'modello' => 'account.account',      'mig' => 'conto'],
    'iva'       => ['tab' => 'aliquote_iva', 'col' => 'aliquota_iva_id', 'p' => 'cvi', 'nome' => 'Codici IVA',      'uno' => 'codice IVA', 'modello' => 'account.tax',         'mig' => 'iva'],
    'pagamenti' => ['tab' => 'pagamenti',    'col' => 'pagamento_id',    'p' => 'cvp', 'nome' => 'Pagamenti',       'uno' => 'pagamento', 'modello' => 'account.payment.term', 'mig' => 'pagamento'],
    'banche'    => ['tab' => 'banche',       'col' => 'banca_id',        'p' => 'cvb', 'nome' => 'Banche',          'uno' => 'banca',     'modello' => 'account.journal',      'mig' => ''],
    'clienti'   => ['tab' => 'clienti',      'col' => 'cliente_id',      'p' => 'cvk', 'nome' => 'Clienti',         'uno' => 'cliente',   'modello' => 'res.partner',          'mig' => 'soggetto'],
    'fornitori' => ['tab' => 'fornitori',    'col' => 'fornitore_id',    'p' => 'cvf', 'nome' => 'Fornitori',       'uno' => 'fornitore', 'modello' => 'res.partner',          'mig' => 'soggetto'],
    'dipendenti' => ['tab' => 'dipendenti',  'col' => 'dipendente_id',   'p' => 'cvd', 'nome' => 'Dipendenti (partner)', 'uno' => 'dipendente', 'modello' => 'res.partner',     'mig' => ''],   // v330: debito delle note spese
    'dip_conti' => ['tab' => 'dipendenti',   'col' => 'dipendente_id',   'p' => 'cvdc', 'nome' => 'Conti dei dipendenti', 'uno' => 'dipendente', 'modello' => 'account.account', 'mig' => ''],   // v330: se si sceglie un conto per dipendente
    'tipi'      => ['tab' => 'md_tipi',      'col' => 'tipo_id',         'p' => 'cvt', 'nome' => 'Tipi di fattura', 'uno' => 'tipo di fattura', 'modello' => 'account.journal', 'mig' => 'giornale'],   // v326: tipo documento → registro IVA (giornale)
];
/** Colonna della descrizione nel gestionale e righe che hanno conversione (alias x). */
function cv_desc(string $e): string { return ['clienti' => 'x.ragione_sociale', 'fornitori' => 'x.ragione_sociale', 'tipi' => 'x.nome', 'dipendenti' => "CONCAT(x.cognome, ' ', x.nome)", 'dip_conti' => "CONCAT(x.cognome, ' ', x.nome)"][$e] ?? 'x.descrizione'; }
/** Entità che hanno la conversione verso Project (le altre solo verso Odoo). */
const CV_CON_PROJECT = ['conti', 'iva', 'pagamenti', 'banche', 'clienti', 'fornitori', 'tipi'];
function cv_dove(string $e): string { return $e === 'tipi' ? " AND x.fiscale <> '' AND x.codice NOT IN ('FT', 'FF')" : ''; }
const CV_USI = ['vendite' => 'sale', 'acquisti' => 'purchase'];

function cv_indice_esiste(string $t, string $k): bool
{
    $st = db()->prepare('SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?'); $st->execute([$t, $k]);
    return (int)$st->fetchColumn() > 0;
}
/** Schema 196: tabelle di conversione, registro delle verifiche; copia degli abbinamenti già fatti (Project, migrazione di prova, collegamento demo). */
function cv_tabelle(PDO $pdo, string $T): void
{
    foreach (array_keys(CV_ENT) as $e) if ($e !== 'tipi') cv_crea_tabella($pdo, $T, $e);
    // registro delle verifiche: righe che non si modificano e non si cancellano (nessuna funzione del programma lo fa)
    $pdo->exec("CREATE TABLE IF NOT EXISTS ver_esecuzioni (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, passo VARCHAR(30) NOT NULL, eseguita DATETIME NOT NULL, utente VARCHAR(120) NOT NULL,
        durata DECIMAL(8,1) NOT NULL DEFAULT 0, esito ENUM('verde', 'giallo', 'rosso') NOT NULL, KEY k_vere (azienda_id, passo, eseguita),
        CONSTRAINT fk_vere_az FOREIGN KEY (azienda_id) REFERENCES aziende(id)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS ver_controlli (id INT AUTO_INCREMENT PRIMARY KEY, esecuzione_id INT NOT NULL, ordine TINYINT NOT NULL, controllo VARCHAR(40) NOT NULL, titolo VARCHAR(200) NOT NULL,
        confrontati INT NOT NULL DEFAULT 0, differenze INT NOT NULL DEFAULT 0, esito ENUM('verde', 'rosso', 'non eseguito') NOT NULL, messaggio VARCHAR(1000) NOT NULL DEFAULT '', dettaglio MEDIUMTEXT NULL,
        UNIQUE KEY u_verc (esecuzione_id, controllo), CONSTRAINT fk_verc_es FOREIGN KEY (esecuzione_id) REFERENCES ver_esecuzioni(id) ON DELETE RESTRICT) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS ver_accettazioni (id INT AUTO_INCREMENT PRIMARY KEY, controllo_id INT NOT NULL, nota VARCHAR(2000) NOT NULL, utente VARCHAR(120) NOT NULL, quando DATETIME NOT NULL,
        UNIQUE KEY u_vera (controllo_id), CONSTRAINT fk_vera_c FOREIGN KEY (controllo_id) REFERENCES ver_controlli(id) ON DELETE RESTRICT, CONSTRAINT ck_vera_n CHECK (CHAR_LENGTH(TRIM(nota)) >= 5)) $T");
    foreach (array_column($pdo->query('SELECT id FROM aziende')->fetchAll(), 'id') as $az) cv_allinea_project((int)$az, 'aggiornamento v325', true);
    cv_copia_abbinamenti('aggiornamento v325');
    if (tabella_esiste('ol_partner')) {   // abbinamenti del collegamento operativo (database demo) nelle conversioni; poi la tabella si toglie
        foreach ($pdo->query('SELECT * FROM ol_partner')->fetchAll() as $r) {
            $e = $r['genere'] === 'cliente' ? 'clienti' : 'fornitori'; $c = CV_ENT[$e]['col'];
            $az = (int)$pdo->query('SELECT azienda_id FROM ' . CV_ENT[$e]['tab'] . ' WHERE id = ' . (int)$r['locale_id'])->fetchColumn(); if (!$az) continue;
            $pdo->prepare("INSERT IGNORE INTO cv_$e (azienda_id, $c, sistema, db, odoo_id, aggiornato, aggiornato_da, nota) VALUES (?, ?, 'odoo', ?, ?, ?, 'aggiornamento v325', 'dal collegamento operativo')")
                ->execute([$az, (int)$r['locale_id'], $r['db'], (int)$r['odoo_id'], $r['aggiornato']]);
        }
        $pdo->exec('DROP TABLE ol_partner');
    }
}

/** Schema 197: conversione dei tipi di fattura (Project: tipo documento; Odoo: giornale del registro IVA). */
function cv_197(PDO $pdo, string $T): void
{
    cv_crea_tabella($pdo, $T, 'tipi');
    foreach (array_column($pdo->query('SELECT id FROM aziende')->fetchAll(), 'id') as $az) cv_allinea_project((int)$az, 'aggiornamento v326', true);
    cv_copia_abbinamenti('aggiornamento v326');
}
/** Tabella di conversione di un'entità (con l'indice (id, azienda) sulla tabella del gestionale per la chiave composta). */
function cv_crea_tabella(PDO $pdo, string $T, string $e): void
{
    $d = CV_ENT[$e]; {
        $t = $d['tab']; $p = $d['p']; $c = $d['col'];
        if (!cv_indice_esiste($t, "u_{$t}_idaz")) $pdo->exec("ALTER TABLE `$t` ADD UNIQUE KEY u_{$t}_idaz (id, azienda_id)");   // per la chiave esterna composta (riga e azienda)
        $uso = $e === 'iva' ? "uso ENUM('', 'vendite', 'acquisti') NOT NULL DEFAULT ''," : '';
        $usoK = $e === 'iva' ? 'uso, ' : '';
        $usoCk = $e === 'iva' ? " AND ((sistema = 'odoo' AND uso <> '') OR (sistema = 'project' AND uso = ''))" : '';
        $pdo->exec("CREATE TABLE IF NOT EXISTS cv_$e (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, $c INT NOT NULL,
            sistema ENUM('project', 'odoo') NOT NULL, db VARCHAR(100) NOT NULL DEFAULT '', $uso
            codice VARCHAR(64) NULL, descrizione VARCHAR(255) NOT NULL DEFAULT '', odoo_id INT NULL,
            valido_dal DATE NULL, valido_al DATE NULL,
            aperto TINYINT AS (IF(valido_al IS NULL, 1, NULL)) STORED,
            cod_prj VARCHAR(64) AS (IF(sistema = 'project', codice, NULL)) STORED,
            id_odoo INT AS (IF(sistema = 'odoo', odoo_id, NULL)) STORED,
            nota VARCHAR(255) NOT NULL DEFAULT '', aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(120) NOT NULL DEFAULT '',
            UNIQUE KEY u_{$p}_riga (sistema, db, $usoK$c, aperto), UNIQUE KEY u_{$p}_prj (azienda_id, cod_prj, aperto), " . ($e === 'tipi' ? "KEY k_{$p}_odoo (db, id_odoo)" : "UNIQUE KEY u_{$p}_odoo (db, {$usoK}id_odoo, aperto)") . ",
            KEY k_{$p}_riga ($c, azienda_id),
            CONSTRAINT fk_{$p}_az FOREIGN KEY (azienda_id) REFERENCES aziende(id),
            CONSTRAINT fk_{$p}_riga FOREIGN KEY ($c, azienda_id) REFERENCES `$t`(id, azienda_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
            CONSTRAINT ck_{$p}_sis CHECK (((sistema = 'project' AND db = '' AND odoo_id IS NULL AND codice IS NOT NULL AND codice <> '') OR (sistema = 'odoo' AND db <> '' AND odoo_id IS NOT NULL))$usoCk),
            CONSTRAINT ck_{$p}_val CHECK (valido_al IS NULL OR valido_dal IS NULL OR valido_al >= valido_dal)) $T");
    }
}

/* ---------- Project: una conversione aperta per ogni riga che ha un codice di Project ---------- */
/**
 * Allinea le conversioni verso Project ai codici del gestionale (finché i codici coincidono con quelli di Project) e, per clienti e fornitori,
 * al codice Project dei dati amministrativi. Un codice cambiato chiude la conversione vecchia e ne apre una nuova. Restituisce i conteggi.
 */
function cv_allinea_project(int $az, string $chi, bool $iniziale = false): array
{
    $pdo = db(); $n = ['nuove' => 0, 'chiuse' => 0, 'descrizioni' => 0]; $oggi = gmdate('Y-m-d'); $ora = gmdate('Y-m-d H:i:s');
    $PD = []; foreach (['anagrafe', 'conti', 'aliquote', 'pagament', 'banche', 'docana'] as $tb) foreach (prji_righe($tb) as $d) { $k = (string)($d['CODICE'] ?? ''); if ($k !== '') $PD[$tb][$k] = prji_t($d['DESCRIZION'] ?? ''); }
    foreach (CV_ENT as $e => $d) {
        $c = $d['col']; $t = $d['tab']; if (!in_array($e, CV_CON_PROJECT, true)) continue;
        if ($e === 'clienti' || $e === 'fornitori') { $at = $t . '_amm';
            $G = $pdo->query("SELECT x.id, a.codice_project codice, x.ragione_sociale descrizione FROM $t x JOIN $at a ON a.$c = x.id WHERE x.azienda_id = $az AND a.codice_project IS NOT NULL AND a.codice_project <> ''")->fetchAll();
            $src = 'anagrafe';
        } elseif ($e === 'tipi') {   // solo i tipi di fattura che esistono anche in Project
            if (!tabella_esiste('cv_tipi') || !colonna_esiste('md_tipi', 'fiscale')) continue;
            if (!(int)$pdo->query("SELECT COUNT(*) FROM pdc WHERE azienda_id = $az")->fetchColumn()) continue;   // azienda senza dati di Project (la copia di Project è di una sola ditta)
            $G = array_values(array_filter($pdo->query("SELECT x.id, x.codice, x.nome descrizione FROM md_tipi x WHERE x.azienda_id = $az" . cv_dove('tipi'))->fetchAll(), fn($g) => isset($PD['docana'][(string)$g['codice']]))); $src = 'docana';
        } else { $G = $pdo->query("SELECT id, codice, descrizione FROM $t WHERE azienda_id = $az")->fetchAll(); $src = ['conti' => 'conti', 'iva' => 'aliquote', 'pagamenti' => 'pagament', 'banche' => 'banche'][$e]; }
        $A = []; foreach ($pdo->query("SELECT id, $c rid, codice, descrizione FROM cv_$e WHERE azienda_id = $az AND sistema = 'project' AND valido_al IS NULL") as $r) $A[(int)$r['rid']] = $r;
        $V = []; foreach ($G as $g) $V[(int)$g['id']] = $g;
        // chiusura delle conversioni il cui codice non è più quello del gestionale (o la riga non ha più codice)
        foreach ($A as $rid => $r) { $g = $V[$rid] ?? null;
            if (!$g || (string)$g['codice'] !== (string)$r['codice']) { $pdo->prepare("UPDATE cv_$e SET valido_al = ?, aggiornato = ?, aggiornato_da = ? WHERE id = ?")->execute([$oggi, $ora, $chi, $r['id']]); unset($A[$rid]); $n['chiuse']++; } }
        // codici liberati da righe diverse prima di aprirne di nuovi (il vincolo vuole un codice aperto su una sola riga)
        $ins = $pdo->prepare("INSERT INTO cv_$e (azienda_id, $c, sistema, db, codice, descrizione, valido_dal, aggiornato, aggiornato_da) VALUES (?, ?, 'project', '', ?, ?, ?, ?, ?)");
        $upd = $pdo->prepare("UPDATE cv_$e SET descrizione = ?, aggiornato = ?, aggiornato_da = ? WHERE id = ?");
        foreach ($V as $rid => $g) { $desc = mb_substr($PD[$src][(string)$g['codice']] ?? (string)$g['descrizione'], 0, 255);
            if (isset($A[$rid])) { if ((string)$A[$rid]['descrizione'] !== $desc) { $upd->execute([$desc, $ora, $chi, $A[$rid]['id']]); $n['descrizioni']++; } continue; }
            try { $ins->execute([$az, $rid, (string)$g['codice'], $desc, $iniziale ? null : $oggi, $ora, $chi]); $n['nuove']++; }
            catch (PDOException $x) { if ((string)$x->errorInfo[1] !== '1062') throw $x; $n['doppi'][] = $d['uno'] . ' ' . $g['codice']; }
        }
    }
    return $n;
}
/** Copia nelle conversioni gli abbinamenti della migrazione di prova (odoo_mig_rif, che resta come storico). Rieseguibile: non duplica. */
function cv_copia_abbinamenti(string $chi): array
{
    $pdo = db(); $n = ['copiati' => 0, 'gia' => 0, 'senza_riga' => 0, 'in_conflitto' => 0];
    if (!tabella_esiste('odoo_mig_rif')) return $n;
    $mig = impostazione('odoo_mig_db', ''); if ($mig === '') return $n;
    $st = $pdo->prepare("SELECT tipo, codice, odoo_id, aggiornato FROM odoo_mig_rif WHERE db = ? AND tipo IN ('conto', 'iva', 'pagamento', 'soggetto')"); $st->execute([$mig]); $RR = $st->fetchAll();
    if (tabella_esiste('cv_tipi')) {   // v326: tipo di fattura → causale contabile di Project → registro IVA → giornale abbinato nella migrazione
        $st = $pdo->prepare("SELECT codice, odoo_id, aggiornato FROM odoo_mig_rif WHERE db = ? AND tipo = 'giornale'"); $st->execute([$mig]); $GI = []; foreach ($st->fetchAll() as $g) $GI[(string)$g['codice']] = $g;
        $CR = []; foreach (prji_righe('causali') as $c) $CR[(string)($c['CODICE'] ?? '')] = prji_t($c['CODREGIVA'] ?? '');
        foreach (prji_righe('docana') as $d) { $reg = $CR[prji_t($d['CAUCONT'] ?? '')] ?? ''; if ($reg !== '' && isset($GI[$reg])) $RR[] = ['tipo' => 'giornale', 'codice' => (string)$d['CODICE'], 'odoo_id' => $GI[$reg]['odoo_id'], 'aggiornato' => $GI[$reg]['aggiornato'], 'molti' => 1]; }
    }
    foreach ($RR as $r) {
        $cod = (string)$r['codice']; $uso = '';
        if ($r['tipo'] === 'iva') { [$cod, $va] = array_pad(explode('|', $cod, 2), 2, ''); $uso = $va === 'V' ? 'vendite' : ($va === 'A' ? 'acquisti' : ''); if ($uso === '') continue; }
        $e = ['conto' => 'conti', 'iva' => 'iva', 'pagamento' => 'pagamenti', 'giornale' => 'tipi', 'soggetto' => (($cod[0] ?? '') === 'C' ? 'clienti' : 'fornitori')][$r['tipo']]; $c = CV_ENT[$e]['col'];
        $p = $pdo->prepare("SELECT azienda_id, $c rid FROM cv_$e WHERE sistema = 'project' AND codice = ? AND valido_al IS NULL"); $p->execute([$cod]); $P = $p->fetchAll();
        if (count($P) !== 1) { $n['senza_riga']++; continue; }
        $x = $pdo->prepare("SELECT odoo_id FROM cv_$e WHERE sistema = 'odoo' AND db = ? AND $c = ?" . ($e === 'iva' ? ' AND uso = ?' : '') . ' AND valido_al IS NULL');
        $x->execute(array_merge([$mig, (int)$P[0]['rid']], $e === 'iva' ? [$uso] : [])); $o = $x->fetchColumn();
        if ($o !== false) { $n[(int)$o === (int)$r['odoo_id'] ? 'gia' : 'in_conflitto']++; continue; }
        try { $pdo->prepare("INSERT INTO cv_$e (azienda_id, $c, sistema, db, " . ($e === 'iva' ? 'uso, ' : '') . "odoo_id, aggiornato, aggiornato_da, nota) VALUES (?, ?, 'odoo', ?, " . ($e === 'iva' ? '?, ' : '') . "?, ?, ?, 'dalla migrazione di prova')")
                ->execute(array_merge([(int)$P[0]['azienda_id'], (int)$P[0]['rid'], $mig], $e === 'iva' ? [$uso] : [], [(int)$r['odoo_id'], $r['aggiornato'], $chi])); $n['copiati']++; }
        catch (PDOException $x) { if ((string)$x->errorInfo[1] !== '1062') throw $x; $n['in_conflitto']++; }
    }
    return $n;
}

/* ---------- Odoo: lettura delle conversioni per il collegamento ---------- */
/** Id Odoo della riga del gestionale: prima nel database del collegamento, poi in quello di riferimento (la prova di cui il demo è copia). */
function cv_odoo(string $e, int $rid, string $uso = ''): int
{
    if (!$rid) return 0; $T = ol_target(); $c = CV_ENT[$e]['col'];
    foreach (array_unique(array_filter([$T['db'], $T['rif'] ?? ''])) as $db) {
        $st = db()->prepare("SELECT odoo_id FROM cv_$e WHERE sistema = 'odoo' AND db = ? AND $c = ? AND valido_al IS NULL" . ($e === 'iva' ? ' AND uso = ?' : ''));
        $st->execute(array_merge([$db, $rid], $e === 'iva' ? [$uso] : [])); if ($o = (int)$st->fetchColumn()) return $o;
    }
    return 0;
}
/** Registra (o sostituisce, chiudendo la vecchia) la conversione verso Odoo nel database del collegamento. */
function cv_odoo_registra(string $e, int $az, int $rid, int $odooId, string $uso, string $chi, string $nota = '', ?string $db = null, ?string $codice = null, string $desc = ''): void
{
    $pdo = db(); $c = CV_ENT[$e]['col']; $db ??= ol_target()['db']; $oggi = gmdate('Y-m-d'); $ora = gmdate('Y-m-d H:i:s'); $iva = $e === 'iva';
    $st = $pdo->prepare("SELECT id, odoo_id FROM cv_$e WHERE sistema = 'odoo' AND db = ? AND $c = ? AND valido_al IS NULL" . ($iva ? ' AND uso = ?' : '')); $st->execute(array_merge([$db, $rid], $iva ? [$uso] : [])); $v = $st->fetch();
    if ($v && (int)$v['odoo_id'] === $odooId) { if ($codice !== null) $pdo->prepare("UPDATE cv_$e SET codice = ?, descrizione = ?, aggiornato = ?, aggiornato_da = ? WHERE id = ?")->execute([$codice, mb_substr($desc, 0, 255), $ora, $chi, $v['id']]); return; }
    if ($v) $pdo->prepare("UPDATE cv_$e SET valido_al = ?, aggiornato = ?, aggiornato_da = ? WHERE id = ?")->execute([$oggi, $ora, $chi, $v['id']]);
    $pdo->prepare("INSERT INTO cv_$e (azienda_id, $c, sistema, db, " . ($iva ? 'uso, ' : '') . "codice, descrizione, odoo_id, valido_dal, aggiornato, aggiornato_da, nota) VALUES (?, ?, 'odoo', ?, " . ($iva ? '?, ' : '') . '?, ?, ?, ?, ?, ?, ?)')
        ->execute(array_merge([$az, $rid, $db], $iva ? [$uso] : [], [$codice, mb_substr($desc, 0, 255), $odooId, $v ? $oggi : null, $ora, $chi, mb_substr($nota, 0, 255)]));
}
/** Campi letti da Odoo per codice e descrizione, per modello. */
function cv_odoo_campi(string $e): array
{
    return ['conti' => ['code', 'name'], 'iva' => ['name', 'description'], 'pagamenti' => ['name', 'name'], 'banche' => ['code', 'name'], 'clienti' => ['ref', 'name'], 'fornitori' => ['ref', 'name'], 'tipi' => ['code', 'name'], 'dipendenti' => ['ref', 'name'], 'dip_conti' => ['code', 'name']][$e];
}
function cv_odoo_testo($v): string { return is_array($v) ? (string)($v[1] ?? '') : ($v === false || $v === null ? '' : trim(strip_tags((string)$v))); }
/** Legge da Odoo (database del collegamento) codice e descrizione delle conversioni verso Odoo; segnala quelle il cui id non esiste più. */
function cv_odoo_leggi(int $az, string $chi): array
{
    $T = ol_target(); $pdo = db(); $n = ['lette' => 0, 'mancanti' => []];
    foreach (CV_ENT as $e => $d) { $c = $d['col']; [$fc, $fd] = cv_odoo_campi($e);
        $st = $pdo->prepare("SELECT id, odoo_id FROM cv_$e WHERE azienda_id = ? AND sistema = 'odoo' AND db IN (?, ?) AND valido_al IS NULL"); $st->execute([$az, $T['db'], $T['rif'] ?? $T['db']]); $R = $st->fetchAll();
        foreach (array_chunk($R, 300) as $B) { $ids = array_map(fn($r) => (int)$r['odoo_id'], $B);
            $L = []; foreach (ol_x($d['modello'], 'read', [$ids], ['fields' => array_values(array_unique([$fc, $fd]))]) as $x) $L[(int)$x['id']] = $x;
            $up = $pdo->prepare("UPDATE cv_$e SET codice = ?, descrizione = ?, aggiornato = ?, aggiornato_da = ? WHERE id = ?");
            foreach ($B as $r) { $x = $L[(int)$r['odoo_id']] ?? null;
                if (!$x) { $n['mancanti'][] = $d['uno'] . ' (id Odoo ' . $r['odoo_id'] . ')'; continue; }
                $up->execute([mb_substr(cv_odoo_testo($x[$fc]), 0, 64) ?: null, mb_substr(cv_odoo_testo($x[$fd]), 0, 255), gmdate('Y-m-d H:i:s'), $chi, $r['id']]); $n['lette']++; } }
    }
    return $n;
}
/** Ricerca in Odoo (database del collegamento) dei record da abbinare a una riga. */
function cv_odoo_cerca(string $e, string $q, int $az, string $uso): array
{
    $d = CV_ENT[$e]; [$fc, $fd] = cv_odoo_campi($e); $dom = [];
    $q = trim($q); if ($q !== '') $dom = ['|', [$fc, 'ilike', $q], [$fd, 'ilike', $q]];
    if ($e === 'iva') $dom[] = ['type_tax_use', '=', CV_USI[$uso] ?? 'sale'];
    if ($e === 'banche') $dom[] = ['type', '=', 'bank'];
    if ($e === 'tipi') $dom[] = ['type', 'in', ['sale', 'purchase']];
    if (in_array($e, ['conti', 'iva', 'banche', 'tipi', 'dip_conti'], true)) { try { $comp = ol_azienda_odoo($az); $dom[] = in_array($e, ['conti', 'dip_conti'], true) ? ['company_ids', 'in', [$comp]] : ['company_id', '=', $comp]; } catch (RuntimeException $x) {} }
    $kw = ['fields' => array_values(array_unique([$fc, $fd])), 'limit' => 40, 'order' => $e === 'conti' || $e === 'banche' ? 'code' : 'name'];
    $L = ol_x($d['modello'], 'search_read', [$dom], $kw);
    return array_map(fn($x) => ['id' => (int)$x['id'], 'codice' => cv_odoo_testo($x[$fc]), 'descrizione' => cv_odoo_testo($x[$fd])], $L);
}

/* ---------- elenco e modifica delle conversioni ---------- */
const CV_PAG = 100;
function cv_elenco(int $az, string $e, string $q, string $filtro, int $pag): array
{
    if (!isset(CV_ENT[$e])) errore('Tabella non prevista.');
    $d = CV_ENT[$e]; $t = $d['tab']; $c = $d['col']; $pdo = db();
    $desc = cv_desc($e);
    $cod = in_array($e, ['clienti', 'fornitori'], true) ? "COALESCE(a.codice_project, '')" : (in_array($e, ['dipendenti', 'dip_conti'], true) ? "COALESCE(x.codice_project, '')" : 'x.codice');
    $join = in_array($e, ['clienti', 'fornitori'], true) ? "LEFT JOIN {$t}_amm a ON a.$c = x.id" : '';
    $W = ['x.azienda_id = ?' . cv_dove($e)]; $P = [$az];
    if ($q !== '') { foreach (preg_split('/\s+/', $q) as $w) { $W[] = "(CONCAT_WS(' ', $cod, $desc) LIKE ? OR EXISTS (SELECT 1 FROM cv_$e v WHERE v.$c = x.id AND v.valido_al IS NULL AND CONCAT_WS(' ', v.codice, v.descrizione) LIKE ?))"; $P[] = "%$w%"; $P[] = "%$w%"; } }
    $ex = fn($s) => "EXISTS (SELECT 1 FROM cv_$e v WHERE v.$c = x.id AND v.valido_al IS NULL AND v.sistema = '$s')";
    if ($filtro === 'senza_project') $W[] = 'NOT ' . $ex('project');
    if ($filtro === 'senza_odoo') $W[] = 'NOT ' . $ex('odoo');
    if ($filtro === 'attivi' && colonna_esiste($t, 'attivo')) $W[] = 'x.attivo = 1';
    if ($filtro === 'attivi' && $t === 'dipendenti') $W[] = "x.stato = 'in_forza'";
    $wh = implode(' AND ', $W);
    $st = $pdo->prepare("SELECT COUNT(*) FROM $t x $join WHERE $wh"); $st->execute($P); $tot = (int)$st->fetchColumn();
    $st = $pdo->prepare("SELECT x.id, $cod codice, $desc descrizione" . (colonna_esiste($t, 'attivo') ? ', x.attivo' : ($t === 'dipendenti' ? ", IF(x.stato = 'in_forza', 1, 0) attivo" : ', 1 attivo')) . " FROM $t x $join WHERE $wh ORDER BY " . ($e === 'clienti' || $e === 'fornitori' ? 'x.ragione_sociale' : ($t === 'dipendenti' ? 'x.cognome, x.nome' : 'x.codice')) . ' LIMIT ' . CV_PAG . ' OFFSET ' . max(0, $pag) * CV_PAG);
    $st->execute($P); $R = $st->fetchAll();
    $V = []; if ($R) { foreach ($pdo->query("SELECT * FROM cv_$e WHERE $c IN (" . implode(',', array_map(fn($r) => (int)$r['id'], $R)) . ') AND valido_al IS NULL ORDER BY sistema, db') as $v) $V[(int)$v[$c]][] = $v; }
    $T = null; try { $T = ol_disponibile() ? ol_target() : null; } catch (RuntimeException $x) { $T = null; }
    $sti = $pdo->prepare("SELECT COUNT(*) FROM cv_$e WHERE azienda_id = ? AND valido_al IS NULL AND sistema = ?");
    $conta = []; foreach (['project', 'odoo'] as $s) { $sti->execute([$az, $s]); $conta[$s] = (int)$sti->fetchColumn(); }
    $stt = $pdo->prepare("SELECT COUNT(*) FROM $t x WHERE x.azienda_id = ?" . cv_dove($e)); $stt->execute([$az]);
    return ['ent' => $e, 'nome' => $d['nome'], 'totale' => $tot, 'righeTabella' => (int)$stt->fetchColumn(), 'conta' => $conta, 'pagina' => $pag, 'perPagina' => CV_PAG, 'iva' => $e === 'iva',
        'odooDb' => $T ? $T['db'] : '', 'odooRif' => $T ? ($T['rif'] ?? '') : '',
        'righe' => array_map(fn($r) => ['id' => (int)$r['id'], 'codice' => (string)$r['codice'], 'descrizione' => (string)$r['descrizione'], 'attivo' => (int)$r['attivo'],
            'conv' => array_map(fn($v) => ['id' => (int)$v['id'], 'sistema' => $v['sistema'], 'db' => $v['db'], 'uso' => $v['uso'] ?? '', 'codice' => (string)$v['codice'], 'descrizione' => $v['descrizione'],
                'odooId' => $v['odoo_id'] !== null ? (int)$v['odoo_id'] : null, 'dal' => $v['valido_dal'], 'nota' => $v['nota']], $V[(int)$r['id']] ?? [])], $R)];
}
/** Storico (anche chiuse) delle conversioni di una riga. */
function cv_storico(int $az, string $e, int $rid): array
{
    if (!isset(CV_ENT[$e])) errore('Tabella non prevista.'); della_azienda(CV_ENT[$e]['tab'], $rid, ucfirst(CV_ENT[$e]['uno']));
    $st = db()->prepare('SELECT * FROM cv_' . $e . ' WHERE ' . CV_ENT[$e]['col'] . ' = ? ORDER BY sistema, db, (valido_al IS NULL) DESC, valido_al DESC, id DESC'); $st->execute([$rid]);
    return array_map(fn($v) => ['sistema' => $v['sistema'], 'db' => $v['db'], 'uso' => $v['uso'] ?? '', 'codice' => (string)$v['codice'], 'descrizione' => $v['descrizione'], 'odooId' => $v['odoo_id'] !== null ? (int)$v['odoo_id'] : null,
        'dal' => $v['valido_dal'], 'al' => $v['valido_al'], 'nota' => $v['nota'], 'aggiornato' => $v['aggiornato'], 'da' => $v['aggiornato_da']], $st->fetchAll());
}
/**
 * Abbinamento verso Odoo scelto a mano (sul database del collegamento): sostituisce quello aperto chiudendolo. Le conversioni verso Project non si modificano qui:
 * finché Project è in uso seguono i codici importati (cv_allinea_project).
 */
function cv_salva_odoo(int $az, string $e, int $rid, int $odooId, string $uso, string $chi): void
{
    if (!isset(CV_ENT[$e])) errore('Tabella non prevista.'); della_azienda(CV_ENT[$e]['tab'], $rid, ucfirst(CV_ENT[$e]['uno']));
    if ($e === 'iva' && !isset(CV_USI[$uso])) errore('Indica se l\'imposta di Odoo è per le vendite o per gli acquisti.'); if ($e !== 'iva') $uso = '';
    if ($odooId <= 0) errore('Scegli il record di Odoo.');
    [$fc, $fd] = cv_odoo_campi($e); $x = ol_x(CV_ENT[$e]['modello'], 'read', [[$odooId]], ['fields' => array_values(array_unique([$fc, $fd]))])[0] ?? null;
    if (!$x) errore('Il record di Odoo non esiste.');
    $T = ol_target(); $c = CV_ENT[$e]['col'];
    $st = db()->prepare("SELECT $c FROM cv_$e WHERE sistema = 'odoo' AND db = ? AND odoo_id = ? AND valido_al IS NULL" . ($e === 'iva' ? ' AND uso = ?' : '') . " AND $c <> ?");
    $st->execute(array_merge([$T['db'], $odooId], $e === 'iva' ? [$uso] : [], [$rid])); if ($e !== 'tipi' && ($o = $st->fetchColumn())) errore("Questo record di Odoo è già abbinato a un altro " . CV_ENT[$e]['uno'] . " del gestionale (id $o): un codice esterno corrisponde a un solo codice del gestionale.");
    db()->beginTransaction();
    try { cv_odoo_registra($e, $az, $rid, $odooId, $uso, $chi, 'scelto a mano', $T['db'], mb_substr(cv_odoo_testo($x[$fc]), 0, 64) ?: null, cv_odoo_testo($x[$fd])); db()->commit(); }
    catch (Throwable $x) { db()->rollBack(); throw $x; }
}
/** Chiude (senza cancellare) l'abbinamento aperto verso Odoo di una riga. */
function cv_chiudi_odoo(int $az, string $e, int $rid, string $uso, string $chi): void
{
    if (!isset(CV_ENT[$e])) errore('Tabella non prevista.'); della_azienda(CV_ENT[$e]['tab'], $rid, ucfirst(CV_ENT[$e]['uno']));
    $T = ol_target(); $c = CV_ENT[$e]['col'];
    $st = db()->prepare("UPDATE cv_$e SET valido_al = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE sistema = 'odoo' AND db = ? AND $c = ? AND valido_al IS NULL" . ($e === 'iva' ? ' AND uso = ?' : ''));
    $st->execute(array_merge([gmdate('Y-m-d'), $chi, $T['db'], $rid], $e === 'iva' ? [$uso] : []));
    if (!$st->rowCount()) errore('Non c\'è un abbinamento aperto da chiudere.');
}

/* ---------- verifica della migrazione ---------- */
const VM_PASSI = ['project_gestionale' => 'Da Project al gestionale', 'gestionale_odoo' => 'Dal gestionale a Odoo (migrazione di prova)', 'odoo_gestionale' => 'Da Odoo al gestionale (collegamento, ogni giorno)'];
const VM_MAX_DIFF = 5000;
/** Controlli di un passo: [chiave, titolo, funzione che restituisce [confrontati, differenze (elenco), messaggio]]. */
function vm_controlli(string $passo): array
{
    if ($passo === 'project_gestionale') return [
        ['codici', 'Corrispondenza dei codici: ogni codice di Project c\'è nel gestionale e viceversa (conteggi per tabella)', 'vm_codici'],
        ['contenuto', 'Contenuto riga per riga: i campi del gestionale sono quelli di Project (stesse regole dell\'importazione)', 'vm_contenuto'],
        ['riferimenti', 'Riferimenti risolti: pagamenti, codici IVA, conti e voci usati in Project esistono nel gestionale', 'vm_riferimenti'],
        ['conversioni', 'Conversioni verso Project complete e identiche al codice del gestionale (anche clienti e fornitori)', 'vm_conv_project'],
    ];
    if ($passo === 'gestionale_odoo') return [
        ['conv_odoo', 'Tabelle master: ogni riga attiva del gestionale ha la conversione verso Odoo (database della migrazione)', 'vm_conv_odoo'],
        ['molti_a_uno', 'Abbinamenti univoci: nella migrazione nessun record di Odoo raccoglie più codici di Project', 'vm_molti_a_uno'],
        ['saldi', 'Saldi 2026 per conto: Project e database Odoo della migrazione (apertura e movimenti)', 'vm_saldi'],
    ];
    if ($passo === 'odoo_gestionale') return [   // v327: controlli quotidiani del ritorno da Odoo (per azienda, divisioni sommate)
        ['scadenze', 'Scadenze: la somma delle scadenze copiate è uguale al totale del documento in Odoo', 'vm_ol_scadenze'],
        ['residui', 'Residuo: la somma dei residui delle scadenze è uguale al residuo del documento', 'vm_ol_residui'],
        ['da_attribuire', 'Righe di costo e ricavo fatte direttamente in Odoo ancora da attribuire o da rivedere nel gestionale', 'vm_ol_orfani'],
        ['attribuzioni', 'Attribuzioni: per ogni riga attribuita la somma è uguale all\'importo in Odoo e l\'analitica scritta è uguale alle attribuzioni', 'vm_olm_attribuzioni'],
        ['sincronizzazione', 'Sincronizzazione: ultimo giro riuscito entro 15 minuti e nessun documento con errore', 'vm_ol_giro'],
    ];
    errore('Passo non previsto.');
}
/** Documenti del collegamento dell'azienda (database Odoo del collegamento): testata, totale e residuo in Odoo, somma e residuo delle scadenze copiate. */
function vm_ol_doc(int $az): array
{
    $T = ol_target();
    $st = db()->prepare("SELECT d.testa_id, d.totale, d.residuo, d.stato, d.errore, CONCAT(y.codice, ' ', t.anno, '/', t.numero) doc, (SELECT COALESCE(SUM(s.importo), 0) FROM ol_scadenze s WHERE s.db = d.db AND s.testa_id = d.testa_id) simp,
        (SELECT COALESCE(SUM(s.residuo), 0) FROM ol_scadenze s WHERE s.db = d.db AND s.testa_id = d.testa_id) sres, (SELECT COUNT(*) FROM ol_scadenze s WHERE s.db = d.db AND s.testa_id = d.testa_id) ns
        FROM ol_doc d JOIN md_teste t ON t.id = d.testa_id JOIN md_tipi y ON y.id = t.tipo_id WHERE d.db = ? AND t.azienda_id = ?"); $st->execute([$T['db'], $az]);
    return [$T, $st->fetchAll()];
}
function vm_ol_scadenze(int $az): array
{
    [$T, $L] = vm_ol_doc($az); $D = []; $n = 0;
    foreach ($L as $r) { if ($r['stato'] !== 'posted') continue; $n++;
        if (abs((float)$r['simp'] - (float)$r['totale']) > 0.005) vm_diff($D, 'documenti', $r['doc'], (int)$r['ns'] ? 'somma delle scadenze diversa dal totale' : 'nessuna scadenza copiata', number_format((float)$r['totale'], 2, ',', '.'), number_format((float)$r['simp'], 2, ',', '.')); }
    return [$n, $D, "Database: {$T['db']}. Solo i documenti registrati in Odoo."];
}
function vm_ol_residui(int $az): array
{
    [$T, $L] = vm_ol_doc($az); $D = []; $n = 0;
    foreach ($L as $r) { if ($r['stato'] !== 'posted' || !(int)$r['ns']) continue; $n++;
        if (abs((float)$r['sres'] - (float)$r['residuo']) > 0.005) vm_diff($D, 'documenti', $r['doc'], 'residuo delle scadenze diverso dal residuo del documento', number_format((float)$r['residuo'], 2, ',', '.'), number_format((float)$r['sres'], 2, ',', '.')); }
    return [$n, $D, "Database: {$T['db']}."];
}
function vm_ol_orfani(int $az): array
{
    $T = ol_target(); $st = db()->prepare("SELECT registrazione, data, partner, conto, importo, stato FROM ol_movimenti WHERE db = ? AND azienda_id = ? AND stato IN ('da_attribuire', 'da_rivedere') ORDER BY data, id"); $st->execute([$T['db'], $az]); $D = [];
    foreach ($st->fetchAll() as $o) vm_diff($D, $o['stato'] === 'da_rivedere' ? 'da rivedere' : 'da attribuire', (string)$o['registrazione'], trim($o['partner'] . ' · ' . $o['conto'] . ' del ' . date('d/m/Y', strtotime($o['data']))), '', number_format((float)$o['importo'], 2, ',', '.'));
    $n = (int)db()->query('SELECT COUNT(*) FROM ol_movimenti WHERE azienda_id = ' . $az)->fetchColumn();
    return [$n, $D, 'Il controllo resta rosso finché ci sono righe da attribuire o da rivedere.'];
}
/** Somma delle attribuzioni = importo della riga Odoo; analitica scritta (testate «odoo», divisioni con il piano delle voci) = attribuzioni, per riga e divisione. */
function vm_olm_attribuzioni(int $az): array
{
    $pdo = db(); $D = [];
    $L = $pdo->query("SELECT m.id, m.registrazione, m.importo, (SELECT COALESCE(SUM(a.importo), 0) FROM ol_attribuzioni a WHERE a.movimento_id = m.id AND a.sostituita_il IS NULL) att FROM ol_movimenti m WHERE m.azienda_id = $az AND m.stato = 'attribuito'")->fetchAll();
    foreach ($L as $r) if (abs((float)$r['att'] - (float)$r['importo']) > 0.005) vm_diff($D, 'attribuzioni', $r['registrazione'], 'somma delle attribuzioni diversa dalla riga di Odoo', number_format((float)$r['importo'], 2, ',', '.'), number_format((float)$r['att'], 2, ',', '.'));
    foreach ($pdo->query("SELECT m.registrazione, a.divisione_id, d.nome, SUM(a.importo) att, (SELECT COALESCE(SUM(r.importo), 0) FROM an_teste t JOIN an_righe r ON r.testa_id = t.id WHERE t.ol_movimento_id = m.id AND t.divisione_id = a.divisione_id) an
        FROM ol_attribuzioni a JOIN ol_movimenti m ON m.id = a.movimento_id JOIN divisioni d ON d.id = a.divisione_id WHERE m.azienda_id = $az AND a.sostituita_il IS NULL AND m.stato = 'attribuito'
        AND EXISTS (SELECT 1 FROM an_vds v WHERE v.divisione_id = a.divisione_id) GROUP BY m.id, a.divisione_id") as $r)
        if (abs((float)$r['att'] - (float)$r['an']) > 0.005) vm_diff($D, 'analitica ' . $r['nome'], $r['registrazione'], 'analitica diversa dalle attribuzioni', number_format((float)$r['att'], 2, ',', '.'), number_format((float)$r['an'], 2, ',', '.'));
    return [count($L), $D, 'Le divisioni senza piano delle voci di analitica (oggi il Facility) tengono l\'attribuzione ma non scrivono ancora l\'analitica.'];
}
function vm_ol_giro(int $az): array
{
    [$T, $L] = vm_ol_doc($az); $D = []; $g = impostazione('ol_giro_' . $T['db'], '');
    if ($g === '' || strtotime("$g UTC") < time() - 15 * 60) vm_diff($D, 'sincronizzazione', $T['db'], $g === '' ? 'mai eseguita' : 'ultimo giro più vecchio di 15 minuti', 'entro 15 minuti', $g);
    foreach ($L as $r) if ((string)$r['errore'] !== '') vm_diff($D, 'documenti', $r['doc'], 'errore dal collegamento', '', mb_substr((string)$r['errore'], 0, 300));
    return [count($L) + 1, $D, "Database: {$T['db']}."];
}
function vm_diff(array &$D, string $tabella, string $codice, string $cosa, $atteso = null, $trovato = null): void
{
    $D[] = ['tabella' => $tabella, 'codice' => $codice, 'differenza' => $cosa, 'atteso' => $atteso === null ? '' : (is_scalar($atteso) ? (string)$atteso : json_encode($atteso, JSON_UNESCAPED_UNICODE)),
        'trovato' => $trovato === null ? '' : (is_scalar($trovato) ? (string)$trovato : json_encode($trovato, JSON_UNESCAPED_UNICODE))];
}
/** Coppie tabella di Project → tabella del gestionale con i codici da confrontare. */
function vm_coppie(int $az): array
{
    $pdo = db(); $cod = fn($q) => array_map('strval', $pdo->query($q)->fetchAll(PDO::FETCH_COLUMN));
    $prj = function (string $tb, ?string $pre = null) { $o = []; foreach (prji_righe($tb) as $d) { $c = (string)($d['CODICE'] ?? ''); if ($c !== '' && ($pre === null || ($c[0] ?? '') === $pre)) $o[] = $c; } return $o; };
    return [
        'voci di spesa' => [$prj('canvds'), $cod("SELECT codice FROM voci_spesa WHERE azienda_id = $az")],
        'piano dei conti' => [$prj('conti'), $cod("SELECT codice FROM pdc WHERE azienda_id = $az")],
        'pagamenti' => [$prj('pagament'), $cod("SELECT codice FROM pagamenti WHERE azienda_id = $az")],
        'codici IVA' => [$prj('aliquote'), $cod("SELECT codice FROM aliquote_iva WHERE azienda_id = $az")],
        'banche' => [$prj('banche'), $cod("SELECT codice FROM banche WHERE azienda_id = $az")],
        'clienti' => [$prj('anagrafe', 'C'), $cod("SELECT codice_project FROM clienti_amm WHERE azienda_id = $az AND codice_project IS NOT NULL")],
        'fornitori' => [$prj('anagrafe', 'F'), $cod("SELECT codice_project FROM fornitori_amm WHERE azienda_id = $az AND codice_project IS NOT NULL")],
    ] + (colonna_esiste('md_tipi', 'fiscale') ? ['tipi di fattura' => [array_values(array_map(fn($d) => (string)$d['CODICE'], array_filter(prji_righe('docana'), fn($d) => in_array((string)($d['TIPO'] ?? ''), ['F', 'N'], true) && !empty($d['CONTAB'])))),
        $cod("SELECT x.codice FROM md_tipi x WHERE x.azienda_id = $az" . cv_dove('tipi'))]] : []);
}
function vm_codici(int $az): array
{
    $D = []; $n = 0; $conti = [];
    foreach (vm_coppie($az) as $tab => [$P, $G]) { $n += count($P);
        $sP = array_flip($P); $sG = array_flip($G);
        foreach ($P as $c) if (!isset($sG[$c])) vm_diff($D, $tab, $c, 'in Project, manca nel gestionale');
        foreach ($G as $c) if (!isset($sP[$c])) vm_diff($D, $tab, $c, 'nel gestionale, non c\'è (più) in Project');
        $conti[] = "$tab " . count($P) . '/' . count($G); }
    return [$n, $D, 'Project/gestionale: ' . implode(' · ', $conti)];
}
/** Stesse regole dell'importazione (corsa di prova, senza scrivere): ogni «aggiorna» o «nuovo» è una differenza. Gli scarti di Project si contano a parte. */
function vm_contenuto(int $az): array
{
    if (!(int)db()->query("SELECT COUNT(*) FROM pdc WHERE azienda_id = $az")->fetchColumn()) throw new RuntimeException('Questa azienda non ha ancora il piano dei conti importato da Project.');
    $D = []; $n = 0; $sc = 0;
    $riga = function (string $og, string $cod, string $desc, string $azione, ?array $det, string $motivo) use (&$D, &$n, &$sc) {
        if ($azione === 'scarto') { $sc++; return; }
        if ($azione === 'nuovo') { vm_diff($D, $og, $cod, 'manca nel gestionale', $desc); return; }
        foreach ((array)$det as $campo => [$g, $p]) vm_diff($D, $og, $cod, "campo $campo diverso", $p, $g);
    };
    $c1 = prji_basi($az, false, 'verifica', $riga); $c2 = prji_soggetti($az, false, 'verifica', $riga);
    foreach ([$c1, $c2] as $c) $n += array_sum($c);
    return [$n, $D, "uguali: " . ($c1['uguale'] + $c2['uguale']) . ($sc ? " · scartati da Project perché incompleti: $sc (non sono differenze)" : '')];
}
function vm_riferimenti(int $az): array
{
    $pdo = db(); $D = []; $n = 0;
    $has = fn($t) => array_flip(array_map('strval', $pdo->query("SELECT codice FROM $t WHERE azienda_id = $az")->fetchAll(PDO::FETCH_COLUMN)));
    $PAG = $has('pagamenti'); $IVA = $has('aliquote_iva'); $PDC = $has('pdc'); $VDS = $has('voci_spesa');
    foreach (prji_righe('anagrafe') as $d) { $c = (string)($d['CODICE'] ?? ''); if ($c === '') continue; $n++;
        foreach (['PAG' => [$PAG, 'pagamento'], 'ALIIVA' => [$IVA, 'codice IVA'], 'CONTRPART' => [$PDC, 'conto']] as $f => [$S, $cosa]) { $v = prji_t($d[$f] ?? '');
            if ($v !== '' && !isset($S[$v])) vm_diff($D, ($c[0] === 'C' ? 'clienti' : 'fornitori'), $c, "$cosa $v non esiste nel gestionale", $v, ''); } }
    foreach (prji_righe('conti') as $d) { $c = (string)($d['CODICE'] ?? ''); $v = prji_t($d['CODVDS'] ?? ''); if ($c === '') continue; $n++;
        if ($v !== '' && !isset($VDS[$v])) vm_diff($D, 'piano dei conti', $c, "voce di spesa $v non esiste nel gestionale", $v, ''); }
    foreach (prji_righe('banche') as $d) { $c = (string)($d['CODICE'] ?? ''); $v = prji_t($d['CONTO'] ?? ''); if ($c === '') continue; $n++;
        if ($v !== '' && !isset($PDC[$v])) vm_diff($D, 'banche', $c, "conto $v non esiste nel gestionale", $v, ''); }
    return [$n, $D, ''];
}
function vm_conv_project(int $az): array
{
    $pdo = db(); $D = []; $n = 0;
    foreach (CV_ENT as $e => $d) { $c = $d['col']; $t = $d['tab']; if (!in_array($e, CV_CON_PROJECT, true)) continue;
        $q = in_array($e, ['clienti', 'fornitori'], true)
            ? "SELECT x.id, a.codice_project codice, v.codice conv FROM $t x JOIN {$t}_amm a ON a.$c = x.id LEFT JOIN cv_$e v ON v.$c = x.id AND v.sistema = 'project' AND v.valido_al IS NULL WHERE x.azienda_id = $az AND a.codice_project IS NOT NULL"
            : "SELECT x.id, x.codice, v.codice conv FROM $t x LEFT JOIN cv_$e v ON v.$c = x.id AND v.sistema = 'project' AND v.valido_al IS NULL WHERE x.azienda_id = $az" . cv_dove($e);
        if ($e === 'tipi') { if (!tabella_esiste('cv_tipi')) continue; $PT = []; foreach (prji_righe('docana') as $dd) $PT[(string)($dd['CODICE'] ?? '')] = 1; }
        foreach ($pdo->query($q) as $r) { if ($e === 'tipi' && !isset($PT[(string)$r['codice']])) continue; $n++;
            if ($r['conv'] === null) vm_diff($D, $d['nome'], (string)$r['codice'], 'manca la conversione verso Project', $r['codice'], '');
            elseif ((string)$r['conv'] !== (string)$r['codice']) vm_diff($D, $d['nome'], (string)$r['codice'], 'codice nella conversione diverso', $r['codice'], $r['conv']); }
        foreach ($pdo->query(in_array($e, ['clienti', 'fornitori'], true)
            ? "SELECT v.codice FROM cv_$e v LEFT JOIN {$t}_amm a ON a.$c = v.$c WHERE v.azienda_id = $az AND v.sistema = 'project' AND v.valido_al IS NULL AND (a.codice_project IS NULL OR a.codice_project <> v.codice)"
            : "SELECT v.codice FROM cv_$e v JOIN $t x ON x.id = v.$c WHERE v.azienda_id = $az AND v.sistema = 'project' AND v.valido_al IS NULL AND x.codice <> v.codice") as $r)
            vm_diff($D, $d['nome'], (string)$r['codice'], 'conversione aperta su un codice che il gestionale non ha più', '', $r['codice']);
    }
    return [$n, $D, 'Quando questo controllo è verde i codici Project di clienti e fornitori sono identici nelle conversioni.'];
}
function vm_conv_odoo(int $az): array
{
    $db = impostazione('odoo_mig_db', ''); if ($db === '') throw new RuntimeException('Manca il database Odoo della migrazione di prova.');
    $pdo = db(); $D = []; $n = 0;
    foreach (CV_ENT as $e => $d) { $c = $d['col']; $t = $d['tab'];
        if ($e === 'banche' || !in_array($e, CV_CON_PROJECT, true)) continue;   // le banche diventano giornali di Odoo: abbinamento non ancora previsto nella migrazione; i dipendenti si abbinano con le note spese
        if ($e === 'tipi') { if (!tabella_esiste('cv_tipi')) continue; $only .= cv_dove('tipi'); }
        $att = colonna_esiste($t, 'attivo') ? ' AND x.attivo = 1' : '';
        $only = in_array($e, ['clienti', 'fornitori'], true) ? " AND EXISTS (SELECT 1 FROM cv_$e p WHERE p.$c = x.id AND p.sistema = 'project' AND p.valido_al IS NULL)" : '';
        if ($e === 'conti') $only .= ' AND NOT EXISTS (SELECT 1 FROM pdc f WHERE f.padre_id = x.id)';   // solo i conti movimentabili (senza sottoconti)
        $usi = $e === 'iva' ? ['vendite', 'acquisti'] : [''];
        foreach ($usi as $uso) {
            $st = $pdo->prepare("SELECT x.id, " . (in_array($e, ['clienti', 'fornitori'], true) ? 'x.ragione_sociale' : "CONCAT(x.codice, ' ', " . cv_desc($e) . ")") . " nome FROM $t x WHERE x.azienda_id = ?$att$only
                AND NOT EXISTS (SELECT 1 FROM cv_$e v WHERE v.$c = x.id AND v.sistema = 'odoo' AND v.db = ? AND v.valido_al IS NULL" . ($e === 'iva' ? ' AND v.uso = ?' : '') . ')');
            $st->execute(array_merge([$az, $db], $e === 'iva' ? [$uso] : [])); $M = $st->fetchAll();
            $st = $pdo->prepare("SELECT COUNT(*) FROM $t x WHERE x.azienda_id = ?$att$only"); $st->execute([$az]); $n += (int)$st->fetchColumn();
            foreach ($M as $r) vm_diff($D, $d['nome'] . ($uso ? " ($uso)" : ''), (string)$r['nome'], "nessuna conversione verso Odoo ($db)");
        }
    }
    return [$n, $D, "Database: $db. Le banche si abbinano ai giornali di Odoo in un passo successivo."];
}
/** Abbinamenti della migrazione in cui più codici di Project vanno sullo stesso record di Odoo: la conversione vuole un codice per parte, vanno decisi uno per uno. */
function vm_molti_a_uno(int $az): array
{
    $db = impostazione('odoo_mig_db', ''); if ($db === '' || !tabella_esiste('odoo_mig_rif')) throw new RuntimeException('Manca il database Odoo della migrazione di prova.');
    $st = db()->prepare("SELECT tipo, codice, odoo_id FROM odoo_mig_rif WHERE db = ? AND tipo IN ('conto', 'iva', 'pagamento', 'soggetto') ORDER BY tipo, odoo_id, codice"); $st->execute([$db]);
    $G = []; $n = 0; foreach ($st->fetchAll() as $r) { $n++; $cod = (string)$r['codice'];
        $k = $r['tipo'] === 'iva' ? 'iva ' . (str_ends_with($cod, '|V') ? 'vendite' : 'acquisti') : ($r['tipo'] === 'soggetto' ? (($cod[0] ?? '') === 'C' ? 'clienti' : 'fornitori') : $r['tipo']);
        $G[$k][(int)$r['odoo_id']][] = preg_replace('/\|[VA]$/', '', $cod); }
    $D = []; foreach ($G as $k => $O) foreach ($O as $oid => $C) if (count($C) > 1) vm_diff($D, $k, implode(', ', $C), count($C) . " codici di Project sullo stesso record di Odoo (id $oid)", 'un codice per parte', implode(', ', $C));
    return [$n, $D, "Database: $db. Per ogni riga: unire i codici nel gestionale (doppioni) oppure creare in Odoo record distinti."];
}
function vm_saldi(int $az): array
{
    $Q = om_quadrature(); if (!empty($Q['odoo']['errore'])) throw new RuntimeException('Odoo: ' . $Q['odoo']['errore']);
    if (empty($Q['odoo']['ok'])) throw new RuntimeException('La migrazione di prova non ha ancora i movimenti in Odoo.');
    $D = []; foreach ($Q['conti'] as $c) if (abs((float)($c['diff'] ?? 0)) > 0.005) vm_diff($D, 'saldi 2026', (string)$c['conto'], 'saldo diverso: ' . ($c['descrizione'] ?? ''), number_format((float)$c['saldo'], 2, ',', '.'), number_format((float)($c['odoo']['saldo'] ?? 0), 2, ',', '.'));
    return [count($Q['conti']), $D, 'Tolleranza: nessuna (al centesimo).'];
}
/** Esegue tutti i controlli del passo, li registra e restituisce l'esecuzione. */
function vm_esegui(int $az, string $passo, string $chi): array
{
    $C = vm_controlli($passo); $t0 = microtime(true); @set_time_limit(600); $pdo = db(); $R = [];
    foreach ($C as $i => [$k, $tit, $fn]) {
        try { [$n, $D, $msg] = $fn($az); $R[] = [$i, $k, $tit, $n, count($D), $D ? 'rosso' : 'verde', $msg, $D]; }
        catch (Throwable $e) { $R[] = [$i, $k, $tit, 0, 0, 'non eseguito', mb_substr($e->getMessage(), 0, 1000), []]; }
    }
    $esito = in_array('rosso', array_column($R, 5), true) || in_array('non eseguito', array_column($R, 5), true) ? 'rosso' : 'verde';
    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT INTO ver_esecuzioni (azienda_id, passo, eseguita, utente, durata, esito) VALUES (?, ?, UTC_TIMESTAMP(), ?, ?, ?)')->execute([$az, $passo, $chi, round(microtime(true) - $t0, 1), $esito]);
        $id = (int)$pdo->lastInsertId();
        $ins = $pdo->prepare('INSERT INTO ver_controlli (esecuzione_id, ordine, controllo, titolo, confrontati, differenze, esito, messaggio, dettaglio) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($R as [$i, $k, $tit, $n, $nd, $es, $msg, $D]) $ins->execute([$id, $i, $k, mb_substr($tit, 0, 200), $n, $nd, $es, $msg, $D ? json_encode(array_slice($D, 0, VM_MAX_DIFF), JSON_UNESCAPED_UNICODE) : null]);
        $pdo->commit();
    } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
    return vm_esecuzione($az, $id);
}
/** Esito di un controllo: verde, giallo (differenze accettate con nota), rosso (differenze aperte o controllo non eseguito). */
function vm_esito_controllo(array $c): string { return $c['esito'] === 'verde' ? 'verde' : ($c['esito'] === 'rosso' && !empty($c['acc_id']) ? 'giallo' : 'rosso'); }
function vm_esecuzione(int $az, int $id, bool $dettaglio = true): array
{
    $pdo = db(); $st = $pdo->prepare('SELECT * FROM ver_esecuzioni WHERE id = ? AND azienda_id = ?'); $st->execute([$id, $az]); $E = $st->fetch(); if (!$E) errore('Verifica non trovata.', 404);
    $st = $pdo->prepare('SELECT c.*, a.id acc_id, a.nota acc_nota, a.utente acc_utente, a.quando acc_quando FROM ver_controlli c LEFT JOIN ver_accettazioni a ON a.controllo_id = c.id WHERE c.esecuzione_id = ? ORDER BY c.ordine');
    $st->execute([$id]); $C = $st->fetchAll();
    $es = array_map('vm_esito_controllo', $C);
    return ['id' => (int)$E['id'], 'passo' => $E['passo'], 'passoNome' => VM_PASSI[$E['passo']] ?? $E['passo'], 'eseguita' => $E['eseguita'], 'utente' => $E['utente'], 'durata' => (float)$E['durata'],
        'esito' => in_array('rosso', $es, true) ? 'rosso' : (in_array('giallo', $es, true) ? 'giallo' : 'verde'),
        'controlli' => array_map(fn($c, $x) => ['id' => (int)$c['id'], 'controllo' => $c['controllo'], 'titolo' => $c['titolo'], 'confrontati' => (int)$c['confrontati'], 'differenze' => (int)$c['differenze'],
            'esito' => $x, 'messaggio' => $c['messaggio'], 'accettazione' => $c['acc_id'] ? ['nota' => $c['acc_nota'], 'utente' => $c['acc_utente'], 'quando' => $c['acc_quando']] : null,
            'dettaglio' => $dettaglio && $c['dettaglio'] ? json_decode($c['dettaglio'], true) : null, 'troncato' => (int)$c['differenze'] > VM_MAX_DIFF], $C, $es)];
}
function vm_storico(int $az): array
{
    $st = db()->prepare('SELECT id FROM ver_esecuzioni WHERE azienda_id = ? ORDER BY id DESC LIMIT 30'); $st->execute([$az]);
    return array_map(fn($id) => vm_esecuzione($az, (int)$id, false), $st->fetchAll(PDO::FETCH_COLUMN));
}
function vm_accetta(int $az, int $controlloId, string $nota, string $chi): void
{
    $nota = trim($nota); if (mb_strlen($nota) < 15) errore('Scrivi nella nota perché le differenze si accettano o chi le sistemerà (almeno 15 caratteri).');
    $st = db()->prepare('SELECT c.esito, c.differenze FROM ver_controlli c JOIN ver_esecuzioni e ON e.id = c.esecuzione_id WHERE c.id = ? AND e.azienda_id = ?'); $st->execute([$controlloId, $az]); $c = $st->fetch();
    if (!$c) errore('Controllo non trovato.', 404);
    if ($c['esito'] !== 'rosso') errore($c['esito'] === 'verde' ? 'Il controllo non ha differenze da accettare.' : 'Un controllo non eseguito non si accetta: correggi la causa ed esegui di nuovo la verifica.');
    try { db()->prepare('INSERT INTO ver_accettazioni (controllo_id, nota, utente, quando) VALUES (?, ?, ?, UTC_TIMESTAMP())')->execute([$controlloId, mb_substr($nota, 0, 2000), $chi]); }
    catch (PDOException $e) { if ((string)$e->errorInfo[1] === '1062') errore('Le differenze di questo controllo sono già state accettate.'); throw $e; }
}

function cv_api(string $a): void
{
    $u = richiedi_amministratore(); $az = AZ(); $in = in_array($a, ['cv_elenco', 'cv_storico', 'vm_storico', 'vm_esecuzione'], true) ? $_GET : input();
    try {
        switch ($a) {
            case 'cv_elenco': json_out(cv_elenco($az, (string)($in['ent'] ?? 'conti'), trim((string)($in['q'] ?? '')), (string)($in['filtro'] ?? ''), (int)($in['pag'] ?? 0)));
            case 'cv_storico': json_out(['storico' => cv_storico($az, (string)($in['ent'] ?? ''), (int)($in['id'] ?? 0))]);
            case 'cv_allinea': $r = cv_allinea_project($az, $u['username']) + ['migrazione' => cv_copia_abbinamenti($u['username'])]; registra('cv_allinea', json_encode($r, JSON_UNESCAPED_UNICODE)); json_out(['ok' => true, 'esito' => $r]);
            case 'cv_odoo_leggi': $r = cv_odoo_leggi($az, $u['username']); registra('cv_odoo_leggi', $r['lette'] . ' lette, ' . count($r['mancanti']) . ' mancanti'); json_out(['ok' => true, 'esito' => $r]);
            case 'cv_odoo_cerca': json_out(['righe' => cv_odoo_cerca((string)($in['ent'] ?? ''), (string)($in['q'] ?? ''), $az, (string)($in['uso'] ?? ''))]);
            case 'cv_salva': cv_salva_odoo($az, (string)($in['ent'] ?? ''), (int)($in['id'] ?? 0), (int)($in['odooId'] ?? 0), (string)($in['uso'] ?? ''), $u['username']); registra('cv_salva', ($in['ent'] ?? '') . ' ' . ($in['id'] ?? '') . ' → ' . ($in['odooId'] ?? '')); json_out(['ok' => true]);
            case 'cv_chiudi': cv_chiudi_odoo($az, (string)($in['ent'] ?? ''), (int)($in['id'] ?? 0), (string)($in['uso'] ?? ''), $u['username']); registra('cv_chiudi', ($in['ent'] ?? '') . ' ' . ($in['id'] ?? '')); json_out(['ok' => true]);
            case 'vm_esegui': $p = (string)($in['passo'] ?? ''); if (!isset(VM_PASSI[$p])) errore('Passo non previsto.'); $r = vm_esegui($az, $p, $u['username']); registra('vm_esegui', "$p: {$r['esito']}"); json_out($r);
            case 'vm_storico': json_out(['passi' => VM_PASSI, 'storico' => vm_storico($az)]);
            case 'vm_esecuzione': json_out(vm_esecuzione($az, (int)($in['id'] ?? 0)));
            case 'vm_accetta': vm_accetta($az, (int)($in['id'] ?? 0), (string)($in['nota'] ?? ''), $u['username']); registra('vm_accetta', 'controllo ' . ($in['id'] ?? '')); json_out(['ok' => true]);
        }
    } catch (RuntimeException $e) { errore($e->getMessage()); }
}
