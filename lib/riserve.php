<?php
/**
 * v274: riserve dei contratti Strade (fase 4 di gare, contratti, SAL e riserve), passi 1 e 2.
 *
 * - ris_riserve: una riga per riserva (contratto, numero, categoria, fatto che la origina, esito). Il fatto può essere un evento del flusso (per esempio la sospensione).
 * - ris_iscrizioni: ogni volta che la riserva è iscritta o riportata (verbale, ordine di servizio, registro di contabilità, SAL, conto finale), con l'importo di quel momento.
 *   L'importo attuale è quello dell'ultima iscrizione; lo stato si ricava (bozza, iscritta, confermata nel conto finale) e si salva solo l'esito: nessun dato ricopiato.
 * - Documenti: i file dell'indice della cartella 150 (nessun file caricato).
 * - Termini (esplicazione, riporto nei SAL, conferma nel conto finale) e soglia dell'accordo bonario sono parametri modificabili, da verificare sul testo vigente.
 * Il programma ricorda e calcola; la riserva la scrive, firma e iscrive sempre una persona. Nessuna intelligenza artificiale.
 */
declare(strict_types=1);

const RIS_CATEGORIE = [['sospensione', 'Maggiori oneri per sospensione dei lavori'], ['consegna', 'Ritardata consegna dei lavori'], ['lavorazioni', 'Lavorazioni non previste o ordini di servizio'],
    ['prezzi', 'Nuovi prezzi'], ['quantita', 'Quantità contestate'], ['pagamenti', 'Ritardati pagamenti'], ['altro', 'Altro']];
const RIS_ATTI = ['verbale' => 'Verbale (consegna, sospensione, ripresa…)', 'ordine_servizio' => 'Ordine di servizio', 'registro' => 'Registro di contabilità', 'sal' => 'SAL',
    'conto_finale' => 'Conto finale', 'altro' => 'Altro atto'];
const RIS_ESITI = ['accordo_bonario' => 'In accordo bonario', 'riconosciuta' => 'Riconosciuta', 'respinta' => 'Respinta', 'rinunciata' => 'Rinunciata'];
const RIS_STATI = ['bozza' => 'Bozza (non ancora iscritta)', 'iscritta' => 'Iscritta', 'confermata' => 'Confermata nel conto finale'] + RIS_ESITI;
/** Parametri di base (modificabili dall'amministratore): da verificare sul testo vigente prima dell'uso. */
const RIS_PARAMETRI = ['esplicazione_giorni' => 15, 'conto_finale_giorni' => 30, 'soglia_min' => 5, 'soglia_max' => 15];
const RIS_RIF = ['iscrivere' => 'D.Lgs. 36/2023 art. 115 c. 2; allegato II.14 art. 7 (primo atto idoneo)', 'esplicare' => 'allegato II.14 art. 7 (esplicazione e quantificazione)',
    'sal' => 'allegato II.14 art. 7 (riserve riportate nel registro di contabilità)', 'conto_finale' => 'allegato II.14 art. 7 c. 3 (conferma alla firma del conto finale)', 'bonario' => 'D.Lgs. 36/2023 art. 210 (accordo bonario)'];

function ris_attivo(): bool { return tabella_esiste('ris_iscrizioni'); }

function ris_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS ris_categorie (codice VARCHAR(20) NOT NULL PRIMARY KEY, nome VARCHAR(120) NOT NULL, ordine SMALLINT NOT NULL DEFAULT 0, attiva TINYINT(1) NOT NULL DEFAULT 1) $T");
    $st = $pdo->prepare('INSERT IGNORE INTO ris_categorie (codice, nome, ordine) VALUES (?, ?, ?)'); foreach (RIS_CATEGORIE as $i => [$c, $n]) $st->execute([$c, $n, ($i + 1) * 10]);
    $pdo->exec("CREATE TABLE IF NOT EXISTS ris_riserve (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, aq_id INT NULL, att_id INT NULL, numero SMALLINT NOT NULL, categoria VARCHAR(20) NOT NULL,
        fatto_data DATE NOT NULL, fatto VARCHAR(2000) NOT NULL, evento_id INT NULL, esito VARCHAR(16) NULL, esito_data DATE NULL, importo_riconosciuto DECIMAL(14,2) NULL, note VARCHAR(1000) NOT NULL DEFAULT '',
        creato DATETIME NOT NULL, creato_da VARCHAR(60) NOT NULL DEFAULT '', aggiornato DATETIME NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
        KEY k_ris_aq (aq_id), KEY k_ris_att (att_id), KEY k_ris_az (azienda_id),
        CONSTRAINT fk_ris_az FOREIGN KEY (azienda_id) REFERENCES aziende(id) ON DELETE CASCADE, CONSTRAINT fk_ris_aq FOREIGN KEY (aq_id) REFERENCES str_accordi_quadro(id) ON DELETE CASCADE,
        CONSTRAINT fk_ris_att FOREIGN KEY (att_id) REFERENCES str_attuativi(id) ON DELETE CASCADE, CONSTRAINT fk_ris_cat FOREIGN KEY (categoria) REFERENCES ris_categorie(codice),
        CONSTRAINT fk_ris_ev FOREIGN KEY (evento_id) REFERENCES flu_eventi(id) ON DELETE SET NULL,
        CONSTRAINT ck_ris_contr CHECK ((aq_id IS NULL) <> (att_id IS NULL)), CONSTRAINT ck_ris_esito CHECK (esito IS NULL OR esito IN ('accordo_bonario', 'riconosciuta', 'respinta', 'rinunciata'))) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS ris_iscrizioni (id INT AUTO_INCREMENT PRIMARY KEY, riserva_id INT NOT NULL, data DATE NOT NULL, atto VARCHAR(16) NOT NULL, evento_id INT NULL, importo DECIMAL(14,2) NOT NULL,
        da_esplicare TINYINT(1) NOT NULL DEFAULT 0, esplicata_il DATE NULL, arc_posizione_id INT NULL, nota VARCHAR(500) NOT NULL DEFAULT '', creato DATETIME NOT NULL, creato_da VARCHAR(60) NOT NULL DEFAULT '',
        KEY k_risi (riserva_id, data), KEY k_risi_ev (evento_id),
        CONSTRAINT fk_risi_r FOREIGN KEY (riserva_id) REFERENCES ris_riserve(id) ON DELETE CASCADE, CONSTRAINT fk_risi_ev FOREIGN KEY (evento_id) REFERENCES flu_eventi(id) ON DELETE SET NULL,
        CONSTRAINT fk_risi_arc FOREIGN KEY (arc_posizione_id) REFERENCES arc_posizioni(id) ON DELETE SET NULL,
        CONSTRAINT ck_risi_atto CHECK (atto IN ('verbale', 'ordine_servizio', 'registro', 'sal', 'conto_finale', 'altro'))) $T");
    if (tabella_esiste('menu_cfg')) $pdo->exec("INSERT IGNORE INTO menu_cfg (azienda_id, divisione_id, chiave, etichetta, padre, ordine, nascosta, aggiornato, aggiornato_da) SELECT azienda_id, divisione_id, 'strriserve', '', padre, COALESCE(ordine, 0) + 1, 0, UTC_TIMESTAMP(), 'aggiornamento' FROM menu_cfg WHERE chiave = 'strscadctr'");
}

function ris_parametri(): array { return array_map('intval', (json_decode(impostazione('ris_parametri', '{}'), true) ?: []) + RIS_PARAMETRI); }
function ris_categorie(): array { return db()->query('SELECT codice, nome, attiva FROM ris_categorie ORDER BY ordine, nome')->fetchAll(); }

/** Riserve con iscrizioni, stato e importo attuale. $W: condizione su r (già sicura). */
function ris_carica(string $W): array
{
    $pdo = db(); $R = $pdo->query("SELECT r.*, c.nome cat_nome, e.evento ev_tipo, e.data ev_data, e.numero ev_numero FROM ris_riserve r JOIN ris_categorie c ON c.codice = r.categoria LEFT JOIN flu_eventi e ON e.id = r.evento_id WHERE $W ORDER BY r.fatto_data, r.numero")->fetchAll();
    if (!$R) return []; $ids = implode(',', array_map(fn($r) => (int)$r['id'], $R)); $I = [];
    foreach ($pdo->query("SELECT i.*, e.evento ev_tipo, e.numero ev_numero, p.nome pnome, p.cartella_id FROM ris_iscrizioni i LEFT JOIN flu_eventi e ON e.id = i.evento_id LEFT JOIN arc_posizioni p ON p.id = i.arc_posizione_id WHERE i.riserva_id IN ($ids) ORDER BY i.data, i.id") as $i)
        $I[(int)$i['riserva_id']][] = ['id' => (int)$i['id'], 'data' => $i['data'], 'atto' => $i['atto'], 'eventoId' => $i['evento_id'] ? (int)$i['evento_id'] : null, 'evento' => $i['ev_tipo'] ? (FLU_EVENTI[$i['ev_tipo']][0] ?? $i['ev_tipo']) . ($i['ev_numero'] !== '' ? ' n. ' . $i['ev_numero'] : '') : '',
            'importo' => (float)$i['importo'], 'daEsplicare' => (bool)$i['da_esplicare'], 'esplicataIl' => $i['esplicata_il'], 'arcId' => $i['arc_posizione_id'] ? (int)$i['arc_posizione_id'] : null,
            'file' => $i['arc_posizione_id'] ? ltrim(arc_percorso((int)$i['cartella_id']) . '\\' . $i['pnome'], '\\') : '', 'nota' => $i['nota'], 'creatoDa' => $i['creato_da']];
    return array_map(function ($r) use ($I) { $is = $I[(int)$r['id']] ?? []; $ult = $is ? end($is) : null;
        $stato = $r['esito'] ?? ($is && array_filter($is, fn($i) => $i['atto'] === 'conto_finale') ? 'confermata' : ($is ? 'iscritta' : 'bozza'));
        return ['id' => (int)$r['id'], 'tipo' => $r['aq_id'] ? 'aq' : 'att', 'contrattoId' => (int)($r['aq_id'] ?: $r['att_id']), 'numero' => (int)$r['numero'], 'categoria' => $r['categoria'], 'categoriaNome' => $r['cat_nome'],
            'fattoData' => $r['fatto_data'], 'fatto' => $r['fatto'], 'eventoId' => $r['evento_id'] ? (int)$r['evento_id'] : null,
            'evento' => $r['ev_tipo'] ? (FLU_EVENTI[$r['ev_tipo']][0] ?? $r['ev_tipo']) . ($r['ev_numero'] !== '' ? ' n. ' . $r['ev_numero'] : '') . ' del ' . date('d/m/Y', strtotime($r['ev_data'])) : '',
            'esito' => $r['esito'], 'esitoData' => $r['esito_data'], 'importoRiconosciuto' => $r['importo_riconosciuto'] === null ? null : (float)$r['importo_riconosciuto'], 'note' => $r['note'],
            'stato' => $stato, 'aperta' => in_array($stato, ['bozza', 'iscritta', 'confermata', 'accordo_bonario'], true), 'importo' => $ult ? $ult['importo'] : null, 'iscrizioni' => $is,
            'creato' => $r['creato'], 'creatoDa' => $r['creato_da'], 'aggiornato' => $r['aggiornato'], 'aggiornatoDa' => $r['aggiornato_da']]; }, $R);
}

/** Riquadro della scheda: riserve del contratto, eventi utili, file della cartella con «riserv» nel nome non ancora collegati, soglia dell'accordo bonario. */
function ris_contratto(string $t, int $id): array
{
    $col = $t === 'aq' ? 'aq_id' : 'att_id'; $R = ris_carica("r.$col = $id");
    $ev = array_values(array_filter(flu_eventi_contratto($t, $id), fn($e) => in_array($e['evento'], ['consegna', 'sospensione', 'ripresa', 'sal', 'ultimazione', 'conto_finale', 'certificato', 'incasso'], true)));
    $usati = array_flip(array_filter(array_merge(...array_map(fn($r) => array_column($r['iscrizioni'], 'arcId'), $R ?: [['iscrizioni' => []]]))));
    $prop = array_values(array_filter(flu_file_contratto($t, $id, 'riserv'), fn($f) => !isset($usati[$f['id']])));
    $imp = (float)db()->query('SELECT COALESCE(importo, 0) FROM ' . ($t === 'aq' ? 'str_accordi_quadro' : 'str_attuativi') . " WHERE id = $id")->fetchColumn();
    return ['riserve' => $R, 'eventi' => $ev, 'fileProposti' => $prop, 'importoContratto' => $imp, 'bonario' => ris_bonario($R, $imp), 'categorie' => ris_categorie(), 'atti' => RIS_ATTI, 'esiti' => RIS_ESITI, 'stati' => RIS_STATI, 'rif' => RIS_RIF];
}
/** Somma delle riserve aperte (importo attuale) rispetto all'importo del contratto e alle soglie dell'accordo bonario. */
function ris_bonario(array $R, float $imp): array
{
    $P = ris_parametri(); $s = array_sum(array_map(fn($r) => $r['aperta'] ? (float)$r['importo'] : 0, $R)); $pc = $imp > 0 ? round($s / $imp * 100, 2) : null;
    return ['totale' => $s, 'percentuale' => $pc, 'sogliaMin' => $P['soglia_min'], 'sogliaMax' => $P['soglia_max'], 'raggiunta' => $pc !== null && $pc >= $P['soglia_min'], 'riferimento' => RIS_RIF['bonario']];
}

/** Pagina «Riserve dei contratti»: tutte le riserve dell'azienda, con i dati del contratto e i totali. */
function ris_elenco(int $az): array
{
    $R = ris_carica("r.azienda_id = $az"); $K = [];
    foreach (db()->query("SELECT 'aq' t, a.id, a.codice, a.descrizione, a.importo, c.ragione_sociale comm FROM str_accordi_quadro a LEFT JOIN clienti c ON c.id = a.committente_id WHERE a.azienda_id = $az AND a.id IN (SELECT aq_id FROM ris_riserve WHERE aq_id IS NOT NULL)
        UNION ALL SELECT 'att', a.id, a.codice, a.descrizione, a.importo, c.ragione_sociale FROM str_attuativi a LEFT JOIN clienti c ON c.id = a.committente_id WHERE a.azienda_id = $az AND a.id IN (SELECT att_id FROM ris_riserve WHERE att_id IS NOT NULL)") as $k) $K[$k['t'] . ':' . $k['id']] = $k;
    $per = []; foreach ($R as $r) $per[$r['tipo'] . ':' . $r['contrattoId']][] = $r;
    $C = []; foreach ($per as $key => $L) { $k = $K[$key] ?? null; if (!$k) continue;
        $C[] = ['chiave' => $key, 'tipo' => $k['t'], 'id' => (int)$k['id'], 'codice' => $k['codice'], 'descrizione' => $k['descrizione'], 'committente' => $k['comm'] ?? '', 'importo' => (float)$k['importo'], 'bonario' => ris_bonario($L, (float)$k['importo'])]; }
    return ['riserve' => $R, 'contratti' => $C, 'scadenze' => ris_scadenze($az), 'categorie' => ris_categorie(), 'stati' => RIS_STATI, 'atti' => RIS_ATTI, 'parametri' => ris_parametri(), 'rif' => RIS_RIF];
}

/** Termini delle riserve aperte: da iscrivere, da esplicare, da riportare nell'ultimo SAL, da confermare nel conto finale. */
function ris_scadenze(int $az): array
{
    if (!ris_attivo()) return []; $P = ris_parametri(); $oggi = (new DateTimeImmutable('now', new DateTimeZone('Europe/Rome')))->format('Y-m-d');
    $R = array_filter(ris_carica("r.azienda_id = $az"), fn($r) => $r['aperta'] && $r['stato'] !== 'confermata'); if (!$R) return [];
    $E = []; foreach (db()->query("SELECT id, aq_id, att_id, evento, data, numero FROM flu_eventi WHERE evento IN ('sal', 'conto_finale') ORDER BY data, id") as $e) $E[($e['aq_id'] ? 'aq:' . $e['aq_id'] : 'att:' . $e['att_id'])][$e['evento']][] = $e;
    $K = []; foreach (db()->query("SELECT 'aq' t, id, codice, descrizione FROM str_accordi_quadro WHERE azienda_id = $az UNION ALL SELECT 'att', id, codice, descrizione FROM str_attuativi WHERE azienda_id = $az") as $k) $K[$k['t'] . ':' . $k['id']] = $k;
    $out = []; $add = function (array $r, string $cosa, string $testo, string $scad, string $rif) use (&$out, $K, $oggi) { $key = $r['tipo'] . ':' . $r['contrattoId']; $k = $K[$key] ?? ['codice' => '', 'descrizione' => ''];
        $out[] = ['chiave' => 'ris|' . $key . '|' . $r['id'] . '|' . $cosa . '|' . $scad, 'tipo' => $r['tipo'], 'id' => $r['contrattoId'], 'codice' => $k['codice'], 'descrizione' => $k['descrizione'], 'riservaId' => $r['id'], 'numero' => $r['numero'],
            'cosa' => $cosa, 'testo' => $testo, 'scadenza' => $scad, 'mancano' => (int)(new DateTimeImmutable($oggi))->diff(new DateTimeImmutable($scad))->format('%r%a'), 'riferimento' => $rif]; };
    foreach ($R as $r) {
        $is = $r['iscrizioni']; $key = $r['tipo'] . ':' . $r['contrattoId'];
        if (!$is) { $add($r, 'iscrivere', 'Iscrivere la riserva sul primo atto utile dopo il fatto', $r['fattoData'], RIS_RIF['iscrivere']); continue; }
        foreach ($is as $i) if ($i['daEsplicare'] && !$i['esplicataIl']) $add($r, 'esplicare', 'Esplicare e quantificare la riserva iscritta il ' . date('d/m/Y', strtotime($i['data'])), flu_g($i['data'], $P['esplicazione_giorni']), RIS_RIF['esplicare']);
        $prima = $is[0]['data']; $sal = array_values(array_filter($E[$key]['sal'] ?? [], fn($e) => $e['data'] >= $prima)); $riportati = array_flip(array_filter(array_column($is, 'eventoId')));
        if ($sal) { $u = end($sal); if (!isset($riportati[(int)$u['id']]) && $u['data'] > end($is)['data']) $add($r, 'sal', 'Riportare la riserva nel registro e nel SAL n. ' . $u['numero'] . ' del ' . date('d/m/Y', strtotime($u['data'])), $u['data'], RIS_RIF['sal']); }
        $cf = array_values(array_filter($E[$key]['conto_finale'] ?? [], fn($e) => $e['data'] >= $prima));
        if ($cf) $add($r, 'conto_finale', 'Confermare la riserva alla firma del conto finale del ' . date('d/m/Y', strtotime(end($cf)['data'])), flu_g(end($cf)['data'], $P['conto_finale_giorni']), RIS_RIF['conto_finale']);
    }
    usort($out, fn($a, $b) => strcmp($a['scadenza'], $b['scadenza'])); return $out;
}

function ris_della(int $rid, int $az): array
{
    $r = db()->query("SELECT * FROM ris_riserve WHERE id = $rid AND azienda_id = $az")->fetch(); if (!$r) errore('Riserva non trovata.'); return $r;
}
function ris_data(?string $d, string $nome, bool $obbl = true): ?string
{
    $d = trim((string)$d); if ($d === '' && !$obbl) return null;
    if (!preg_match('/^\d{4}-\d\d-\d\d$/', $d) || !checkdate((int)substr($d, 5, 2), (int)substr($d, 8, 2), (int)substr($d, 0, 4))) errore("$nome: data non valida."); return $d;
}
/** Nuova riserva o modifica (fatto, categoria, esito). Il numero è il successivo del contratto, se non indicato. */
function ris_salva(int $az, array $in, string $chi): int
{
    $pdo = db(); $rid = (int)($in['id'] ?? 0);
    if ($rid) { $r = ris_della($rid, $az); $t = $r['aq_id'] ? 'aq' : 'att'; $id = (int)($r['aq_id'] ?: $r['att_id']); }
    else { $t = (string)($in['tipo'] ?? ''); if (!in_array($t, ['aq', 'att'], true)) errore('Tipo non valido.'); $id = (int)($in['contrattoId'] ?? 0); della_azienda($t === 'aq' ? 'str_accordi_quadro' : 'str_attuativi', $id); }
    $col = $t === 'aq' ? 'aq_id' : 'att_id';
    $cat = (string)($in['categoria'] ?? ''); if (!$pdo->query('SELECT 1 FROM ris_categorie WHERE codice = ' . $pdo->quote($cat))->fetchColumn()) errore('Categoria non valida.');
    $fd = ris_data($in['fattoData'] ?? '', 'Data del fatto'); $fatto = trim((string)($in['fatto'] ?? '')); if ($fatto === '') errore('Descrivi il fatto che origina la riserva.'); if (mb_strlen($fatto) > 2000) errore('Descrizione del fatto troppo lunga (al massimo 2000 caratteri).');
    $ev = (int)($in['eventoId'] ?? 0) ?: null; if ($ev && !$pdo->query("SELECT 1 FROM flu_eventi WHERE id = $ev AND $col = $id")->fetchColumn()) errore('Evento non valido per questo contratto.');
    $es = (string)($in['esito'] ?? ''); $es = $es === '' ? null : $es; if ($es !== null && !isset(RIS_ESITI[$es])) errore('Esito non valido.');
    $esd = $es ? ris_data($in['esitoData'] ?? '', 'Data dell\'esito', false) : null; $ric = $es === 'riconosciuta' || $es === 'accordo_bonario' ? apl_num($in['importoRiconosciuto'] ?? null, 'Importo riconosciuto', 0, 999999999999) : null;
    $note = mb_substr(trim((string)($in['note'] ?? '')), 0, 1000);
    $num = (int)($in['numero'] ?? 0) ?: ($rid ? (int)$r['numero'] : (int)$pdo->query("SELECT COALESCE(MAX(numero), 0) + 1 FROM ris_riserve WHERE $col = $id")->fetchColumn());
    if ($num < 1 || $num > 999) errore('Numero non valido.');
    if ($pdo->query("SELECT 1 FROM ris_riserve WHERE $col = $id AND numero = $num AND id <> $rid")->fetchColumn()) errore("Il contratto ha già la riserva n. $num.");
    if ($rid) { $pdo->prepare('UPDATE ris_riserve SET numero = ?, categoria = ?, fatto_data = ?, fatto = ?, evento_id = ?, esito = ?, esito_data = ?, importo_riconosciuto = ?, note = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')
        ->execute([$num, $cat, $fd, $fatto, $ev, $es, $esd, $ric, $note, $chi, $rid]); registra('ris_modifica', "$chi: riserva $rid ($t $id) n. $num" . ($es ? " esito $es" : '')); return $rid; }
    $pdo->prepare("INSERT INTO ris_riserve (azienda_id, $col, numero, categoria, fatto_data, fatto, evento_id, esito, esito_data, importo_riconosciuto, note, creato, creato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)")
        ->execute([$az, $id, $num, $cat, $fd, $fatto, $ev, $es, $esd, $ric, $note, $chi]); $rid = (int)$pdo->lastInsertId(); registra('ris_nuova', "$chi: riserva $rid ($t $id) n. $num"); return $rid;
}
function ris_iscrizione_salva(int $az, array $in, string $chi): int
{
    $pdo = db(); $iid = (int)($in['id'] ?? 0);
    if ($iid) { $rid = (int)$pdo->query("SELECT riserva_id FROM ris_iscrizioni WHERE id = $iid")->fetchColumn(); if (!$rid) errore('Iscrizione non trovata.'); } else $rid = (int)($in['riservaId'] ?? 0);
    $r = ris_della($rid, $az); $col = $r['aq_id'] ? 'aq_id' : 'att_id'; $id = (int)($r['aq_id'] ?: $r['att_id']);
    $d = ris_data($in['data'] ?? '', 'Data dell\'iscrizione'); if ($d < $r['fatto_data']) errore('L\'iscrizione non può essere precedente al fatto.');
    $atto = (string)($in['atto'] ?? ''); if (!isset(RIS_ATTI[$atto])) errore('Atto non valido.');
    $imp = apl_num($in['importo'] ?? null, 'Importo', 0, 999999999999); if ($imp === null) errore('Indica l\'importo della riserva (anche 0 se non ancora quantificata: allora segna «da esplicare»).');
    $ev = (int)($in['eventoId'] ?? 0) ?: null; if ($ev && !$pdo->query("SELECT 1 FROM flu_eventi WHERE id = $ev AND $col = $id")->fetchColumn()) errore('Evento non valido per questo contratto.');
    $arc = (int)($in['arcId'] ?? 0) ?: null; if ($arc && !$pdo->query("SELECT 1 FROM arc_posizioni WHERE id = $arc")->fetchColumn()) errore('File della cartella 150 non trovato.');
    $de = !empty($in['daEsplicare']) ? 1 : 0; $el = $de ? ris_data($in['esplicataIl'] ?? '', 'Data dell\'esplicazione', false) : null; $nota = mb_substr(trim((string)($in['nota'] ?? '')), 0, 500);
    if ($iid) $pdo->prepare('UPDATE ris_iscrizioni SET data = ?, atto = ?, evento_id = ?, importo = ?, da_esplicare = ?, esplicata_il = ?, arc_posizione_id = ?, nota = ? WHERE id = ?')->execute([$d, $atto, $ev, $imp, $de, $el, $arc, $nota, $iid]);
    else { $pdo->prepare('INSERT INTO ris_iscrizioni (riserva_id, data, atto, evento_id, importo, da_esplicare, esplicata_il, arc_posizione_id, nota, creato, creato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)')->execute([$rid, $d, $atto, $ev, $imp, $de, $el, $arc, $nota, $chi]); $iid = (int)$pdo->lastInsertId(); }
    $pdo->prepare('UPDATE ris_riserve SET aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute([$chi, $rid]); registra('ris_iscrizione', "$chi: riserva $rid, iscrizione $iid ($atto del $d, " . number_format($imp, 2, ',', '.') . ')');
    return $iid;
}
function ris_elimina(int $az, array $in, string $chi): void
{
    $pdo = db();
    if ($iid = (int)($in['iscrizioneId'] ?? 0)) { $rid = (int)$pdo->query("SELECT riserva_id FROM ris_iscrizioni WHERE id = $iid")->fetchColumn(); ris_della($rid, $az); $pdo->exec("DELETE FROM ris_iscrizioni WHERE id = $iid"); registra('ris_iscrizione_elimina', "$chi: riserva $rid, iscrizione $iid"); return; }
    $rid = (int)($in['id'] ?? 0); ris_della($rid, $az);
    if ($pdo->query("SELECT 1 FROM ris_iscrizioni WHERE riserva_id = $rid")->fetchColumn()) errore('La riserva ha iscrizioni: per chiuderla indica l\'esito (per esempio «rinunciata»); si elimina solo una bozza.');
    $pdo->exec("DELETE FROM ris_riserve WHERE id = $rid"); registra('ris_elimina', "$chi: riserva $rid (bozza)");
}
function ris_parametri_salva(array $in, string $chi): void
{
    $P = []; foreach (RIS_PARAMETRI as $k => $v) { $x = (int)($in[$k] ?? $v); if ($x < 0 || $x > 365) errore("Valore non valido: $k."); $P[$k] = $x; }
    if ($P['soglia_min'] > $P['soglia_max']) errore('La soglia minima supera la massima.');
    db()->prepare("INSERT INTO impostazioni (chiave, valore) VALUES ('ris_parametri', ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)")->execute([json_encode($P)]); registra('ris_parametri', "$chi: " . json_encode($P));
}

/** Promemoria interni dei termini delle riserve (una volta, quando mancano 3 giorni o meno): all'ufficio contratti. Chiamato da flu_promemoria. */
function ris_promemoria(int $az, PDOStatement $ins): int
{
    if (!ris_attivo()) return 0; $n = 0;
    foreach (ris_scadenze($az) as $s) { if ($s['mancano'] > 3) continue; $U = flu_utenti_interni($s['tipo'], $s['id'], 'contratti');
        $ins->execute([$s['chiave'], $s['tipo'] === 'aq' ? $s['id'] : null, $s['tipo'] === 'att' ? $s['id'] : null, 'riserva', null, null, $s['scadenza'], implode(',', $U)]); if (!$ins->rowCount()) continue;
        if ($U) pec_notifica($U, $az, '#strriserve', ($s['tipo'] === 'aq' ? 'AQ ' : 'Att. ') . $s['codice'] . ', riserva n. ' . $s['numero'] . ': ' . $s['testo'] . ($s['mancano'] < 0 ? ' (scaduto il ' : ' (entro il ') . date('d/m/Y', strtotime($s['scadenza'])) . ')'); $n++; }
    return $n;
}
/** v276: categorie delle riserve modificabili dall'amministratore (nuove, nome, attiva). Il codice di una categoria usata non cambia. */
function ris_categorie_salva(array $L, string $chi): void
{
    $pdo = db(); $ord = 0;
    foreach ($L as $c) { $nome = mb_substr(trim((string)($c['nome'] ?? '')), 0, 120); $cod = (string)($c['codice'] ?? ''); $att = !empty($c['attiva']) ? 1 : 0; $ord += 10; if ($nome === '') continue;
        if ($cod === '') { $cod = substr(trim(preg_replace('/[^a-z0-9]+/', '_', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $nome) ?: 'categoria')), '_'), 0, 16) ?: 'categoria'; $b = $cod; $i = 2;
            while ($pdo->query('SELECT 1 FROM ris_categorie WHERE codice = ' . $pdo->quote($cod))->fetchColumn()) $cod = substr($b, 0, 14) . $i++;
            $pdo->prepare('INSERT INTO ris_categorie (codice, nome, ordine, attiva) VALUES (?, ?, ?, ?)')->execute([$cod, $nome, $ord, $att]); }
        else $pdo->prepare('UPDATE ris_categorie SET nome = ?, ordine = ?, attiva = ? WHERE codice = ?')->execute([$nome, $ord, $att, $cod]); }
    registra('ris_categorie', "$chi: " . implode(', ', array_map(fn($c) => (string)($c['nome'] ?? ''), $L)));
}
