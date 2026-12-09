<?php
/* ================= viste personalizzate e catalogo delle viste (v300) =================
 * - Catalogo (Amministrazione › Database › Viste): le viste del database con colonne e dove le usa il programma (ricerca nel codice, sempre aggiornata).
 * - Viste personalizzate: query di sola lettura scritte dall'amministratore generale, per divisione, visibili ai ruoli scelti.
 *   Posizione: pagina «📊 Viste» (con la sezione scelta) e/o pulsante nella scheda (cantiere, prestazione, fornitore).
 *   Parametri automatici nel testo: {{azienda}}, {{divisione}}, {{utente}}, {{oggi}}, {{id}} (della scheda), {{data}}, {{dal}}, {{al}} (chiesti a chi apre).
 *   Stessi limiti delle query: una SELECT, connessione a parte in sola lettura, 20 secondi, 5.000 righe; niente segreti né dati sensibili.
 *   Risultato: tabella con ricerca, Excel, stampa. Nessun invio automatico.
 */
defined('PREVISTO') or exit;
const VISTE_SCHEDE = ['' => 'solo nella pagina Viste', 'cantiere' => 'scheda del cantiere', 'prestazione' => 'documento prestazione', 'fornitore' => 'scheda del fornitore'];
const VISTE_PARAM = ['data' => 'un giorno', 'periodo' => 'dal … al …'];
/** Tabelle con dati sensibili (salute, disciplina, selezione, paghe, posta): non si leggono dalle viste personalizzate. */
const VISTE_VIETATE = ['str_dip_doc', 'v_str_dip_doc', 'str_ods', 'cd_', 'str_hr_', 'hr_', 'paghe', 'cedolin', 'pec_', 'posta_', 'vs_firme', 'str_limitaz'];

function viste_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS viste (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, divisione_id INT NOT NULL, nome VARCHAR(120) NOT NULL, sezione VARCHAR(80) NOT NULL DEFAULT '',
        descrizione VARCHAR(1000) NOT NULL DEFAULT '', testo TEXT NOT NULL, scheda VARCHAR(20) NOT NULL DEFAULT '', parametri VARCHAR(20) NOT NULL DEFAULT '', in_pagina TINYINT(1) NOT NULL DEFAULT 1,
        ordine SMALLINT NOT NULL DEFAULT 0, attiva TINYINT(1) NOT NULL DEFAULT 1, creato DATETIME NULL DEFAULT CURRENT_TIMESTAMP, creato_da VARCHAR(60) NOT NULL DEFAULT '', aggiornato DATETIME NULL,
        aggiornato_da VARCHAR(60) NOT NULL DEFAULT '', UNIQUE KEY uk_vis (divisione_id, nome), KEY k_vis_az (azienda_id), CONSTRAINT fk_vis_az FOREIGN KEY (azienda_id) REFERENCES aziende(id),
        CONSTRAINT fk_vis_div FOREIGN KEY (divisione_id) REFERENCES divisioni(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS viste_ruoli (vista_id INT NOT NULL, ruolo VARCHAR(40) NOT NULL, PRIMARY KEY (vista_id, ruolo), CONSTRAINT fk_visr_v FOREIGN KEY (vista_id) REFERENCES viste(id) ON DELETE CASCADE) $T");
}

/** Testo controllato: niente tabelle sensibili, segnaposti noti. */
function vista_controlla(string $q): void
{
    $low = strtolower(dbs_scheletro($q));
    foreach (VISTE_VIETATE as $t) if (preg_match('/\b' . preg_quote($t, '/') . (str_ends_with($t, '_') ? '' : '\b') . '/', $low)) errore("Le viste personalizzate non leggono «{$t}»: contiene dati sensibili.");
    if (preg_match_all('/\{\{\s*([a-z]+)\s*\}\}/', $q, $m)) foreach ($m[1] as $p) if (!in_array($p, ['azienda', 'divisione', 'utente', 'oggi', 'id', 'data', 'dal', 'al'], true)) errore("Segnaposto sconosciuto: {{{$p}}}.");
}
/** Esegue la vista con i parametri (valori messi dal server, già controllati e tra apici). */
function vista_esegui(array $v, array $u, array $in): array
{
    vista_controlla($v['testo']); $pdo = db();
    $P = ['azienda' => (string)(int)$v['azienda_id'], 'divisione' => (string)(int)$v['divisione_id'], 'utente' => $pdo->quote($u['username']), 'oggi' => $pdo->quote(pr_oggi()), 'id' => (string)(int)($in['id'] ?? 0)];
    foreach (['data', 'dal', 'al'] as $k) { $d = data_iso($in[$k] ?? '', $k); $P[$k] = $d ? $pdo->quote($d) : 'NULL'; }
    if (str_contains($v['testo'], '{{id}}') && !(int)($in['id'] ?? 0)) errore('Questa vista si apre dalla sua scheda.');
    $q = preg_replace_callback('/\{\{\s*([a-z]+)\s*\}\}/', fn($m) => $P[$m[1]], $v['testo']);
    return dbs_esegui($q);
}
function vista_visibile(array $u, int $id): array
{
    $d = divisione_corrente(); if (!$d) errore('Entra in una divisione.', 403);
    $st = db()->prepare('SELECT * FROM viste WHERE id = ? AND divisione_id = ? AND attiva = 1'); $st->execute([$id, $d['id']]); $v = $st->fetch(); if (!$v) errore('Vista non trovata.', 404);
    if ($u['ruolo'] !== 'admin' && !db()->query('SELECT 1 FROM viste_ruoli WHERE vista_id = ' . (int)$v['id'] . ' AND ruolo = ' . db()->quote((string)$u['ruolo']))->fetchColumn()) errore('Non hai accesso a questa vista.', 403);
    return $v;
}
function vista_json(array $v): array
{
    return ['id' => (int)$v['id'], 'nome' => $v['nome'], 'sezione' => $v['sezione'], 'descrizione' => $v['descrizione'], 'scheda' => $v['scheda'], 'parametri' => $v['parametri'], 'inPagina' => (int)$v['in_pagina'], 'ordine' => (int)$v['ordine']];
}
/** Catalogo: viste del database e dove le usa il programma (funzioni del codice che le nominano). */
function viste_catalogo(): array
{
    $V = db()->query("SELECT table_name n FROM information_schema.views WHERE table_schema = DATABASE() ORDER BY table_name")->fetchAll(PDO::FETCH_COLUMN);
    $C = []; foreach (db()->query("SELECT table_name t, COUNT(*) n FROM information_schema.columns WHERE table_schema = DATABASE() GROUP BY table_name") as $x) $C[$x['t']] = (int)$x['n'];
    $file = array_merge(glob(__DIR__ . '/*.php'), [dirname(__DIR__) . '/api.php']); $uso = [];
    foreach ($file as $f) {
        $L = file($f); $fn = ''; $nome = (basename($f) === 'api.php' ? '' : 'lib/') . basename($f);
        foreach ($L as $i => $riga) {
            if (preg_match('/^\s*function\s+(\w+)\s*\(/', $riga, $m)) $fn = $m[1] . '()'; elseif (preg_match("/^case '([a-z0-9_]+)':/", $riga, $m)) $fn = "azione {$m[1]}";
            foreach ($V as $v) if (str_contains($riga, $v) && preg_match('/\b' . preg_quote($v, '/') . '\b/', $riga)) $uso[$v][$nome . ' · ' . ($fn ?: 'inizio')] = 1;
        }
    }
    return array_map(fn($v) => ['nome' => $v, 'colonne' => $C[$v] ?? 0, 'usata' => array_keys($uso[$v] ?? [])], $V);
}

function viste_api(string $a): void
{
    switch ($a) {
        case 'viste_admin':   // amministratore generale: catalogo e viste personalizzate della divisione
            dbs_richiedi(); $d = divisione_corrente(); if (!$d) errore('Entra in una divisione.');
            $L = db()->query('SELECT * FROM viste WHERE divisione_id = ' . (int)$d['id'] . ' ORDER BY sezione, ordine, nome')->fetchAll(); $R = [];
            foreach (db()->query('SELECT r.* FROM viste_ruoli r JOIN viste v ON v.id = r.vista_id WHERE v.divisione_id = ' . (int)$d['id']) as $x) $R[(int)$x['vista_id']][] = $x['ruolo'];
            json_out(['divisione' => $d['nome'] ?? '', 'viste' => array_map(fn($v) => vista_json($v) + ['testo' => $v['testo'], 'attiva' => (int)$v['attiva'], 'ruoli' => $R[(int)$v['id']] ?? []], $L),
                'ruoli' => array_map(fn($k, $n) => ['codice' => $k, 'nome' => $n], array_keys(ruoli_div((int)$d['id'])), ruoli_div((int)$d['id'])), 'schede' => VISTE_SCHEDE, 'param' => VISTE_PARAM,
                'vietate' => VISTE_VIETATE, 'catalogo' => viste_catalogo()]);
        case 'vista_salva':
            $u = dbs_richiedi(); $d = divisione_corrente(); if (!$d) errore('Entra in una divisione.'); $in = input(); $id = (int)($in['id'] ?? 0);
            $testo = trim((string)($in['testo'] ?? '')); dbs_controlla(preg_replace('/\{\{\s*[a-z]+\s*\}\}/', '0', $testo)); vista_controlla($testo);
            $c = ['nome' => testo($in['nome'] ?? '', 120, true, 'Nome'), 'sezione' => testo($in['sezione'] ?? '', 80, false, 'Sezione'), 'descrizione' => testo($in['descrizione'] ?? '', 1000, false, 'Descrizione'),
                'testo' => $testo, 'scheda' => array_key_exists($in['scheda'] ?? '', VISTE_SCHEDE) ? (string)$in['scheda'] : '', 'parametri' => array_key_exists($in['parametri'] ?? '', VISTE_PARAM) ? (string)$in['parametri'] : '',
                'in_pagina' => empty($in['inPagina']) ? 0 : 1, 'ordine' => (int)($in['ordine'] ?? 0), 'attiva' => empty($in['attiva']) ? 0 : 1, 'aggiornato_da' => $u['username']];
            if ($c['scheda'] !== '' && !str_contains($testo, '{{id}}')) errore('Una vista nella scheda usa {{id}} (l\'id del cantiere, della prestazione…).');
            if ($c['scheda'] === '' && str_contains($testo, '{{id}}')) errore('{{id}} serve solo alle viste messe in una scheda.');
            $st = db()->prepare('SELECT id FROM viste WHERE divisione_id = ? AND nome = ? AND id <> ?'); $st->execute([$d['id'], $c['nome'], $id]); if ($st->fetch()) errore('C\'è già una vista con questo nome.');
            $pdo = db(); $pdo->beginTransaction();
            if ($id) { della_azienda('viste', $id, 'Vista'); $pdo->prepare('UPDATE viste SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($c))) . ', aggiornato = UTC_TIMESTAMP() WHERE id = ?')->execute(array_merge(array_values($c), [$id])); }
            else { $pdo->prepare('INSERT INTO viste (azienda_id, divisione_id, creato_da, aggiornato, ' . implode(', ', array_keys($c)) . ') VALUES (?, ?, ?, UTC_TIMESTAMP()' . str_repeat(', ?', count($c)) . ')')->execute(array_merge([AZ(), $d['id'], $u['username']], array_values($c))); $id = (int)$pdo->lastInsertId(); }
            $pdo->exec("DELETE FROM viste_ruoli WHERE vista_id = $id"); $ok = array_keys(ruoli_div((int)$d['id']));
            $ins = $pdo->prepare('INSERT INTO viste_ruoli (vista_id, ruolo) VALUES (?, ?)'); foreach (array_unique((array)($in['ruoli'] ?? [])) as $r) if (in_array($r, $ok, true)) $ins->execute([$id, $r]);
            $pdo->commit(); registra('vista_salva', $c['nome']); json_out(['ok' => true, 'id' => $id]);
        case 'vista_elimina':
            dbs_richiedi(); $id = (int)(input()['id'] ?? 0); della_azienda('viste', $id, 'Vista'); db()->prepare('DELETE FROM viste WHERE id = ?')->execute([$id]); registra('vista_elimina', (string)$id); json_out(['ok' => true]);
        case 'vista_prova':   // l'amministratore prova il testo con parametri di esempio
            $u = dbs_richiedi(); $d = divisione_corrente(); if (!$d) errore('Entra in una divisione.'); $in = input();
            json_out(vista_esegui(['testo' => (string)($in['testo'] ?? ''), 'azienda_id' => AZ(), 'divisione_id' => $d['id']], $u, $in));
        case 'viste_mie':   // viste che l'utente può aprire nella divisione
            $u = richiedi(); $d = divisione_corrente(); if (!$d || !tabella_esiste('viste')) json_out(['viste' => []]);
            $w = $u['ruolo'] === 'admin' ? '' : ' AND EXISTS (SELECT 1 FROM viste_ruoli r WHERE r.vista_id = v.id AND r.ruolo = ' . db()->quote((string)$u['ruolo']) . ')';
            json_out(['viste' => array_map('vista_json', db()->query('SELECT v.* FROM viste v WHERE v.divisione_id = ' . (int)$d['id'] . " AND v.attiva = 1$w ORDER BY v.sezione, v.ordine, v.nome")->fetchAll())]);
        case 'vista_apri':
            $u = richiedi(); $in = input(); $v = vista_visibile($u, (int)($in['vista'] ?? 0)); $r = vista_esegui($v, $u, $in);
            registra('vista_apri', $v['nome']); json_out(['vista' => vista_json($v)] + $r);
    }
}
