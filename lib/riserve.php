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
const RIS_RIF = ['iscrivere' => 'D.Lgs. 36/2023 art. 115 c. 2; allegato II.14 art. 7 (primo atto idoneo)', 'esplicare' => 'contratti con il codice 2016: 15 giorni per esplicare la riserva firmata (DPR 207/2010 art. 190; DM 49/2018 art. 9). Con il D.Lgs. 36/2023 (allegato II.14 art. 7 c. 2) la riserva va quantificata già quando si iscrive',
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

/* ---------------- v278: passo 3, bozze proposte dagli eventi ---------------- */
/** Parametri del calcolo (modificabili): utile e spese generali tolti dall'importo, aliquota delle spese generali infruttifere, tasso degli interessi di mora (vuoto = non calcolato), ore al giorno. */
const RIS_CALCOLO = ['utile' => 10, 'spese_generali' => 15, 'aliquota' => 6.5, 'tasso_mora' => null, 'ore_giorno' => 8, 'giorni_minimi' => 1];
function ris_calcolo_par(): array { $p = json_decode(impostazione('ris_calcolo', '{}'), true) ?: []; return array_merge(RIS_CALCOLO, array_intersect_key($p, RIS_CALCOLO)); }
function ris_scarti_tabella(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS ris_scarti (evento_id INT NOT NULL PRIMARY KEY, motivo VARCHAR(300) NOT NULL DEFAULT '', chi VARCHAR(60) NOT NULL DEFAULT '', quando DATETIME NOT NULL,
        CONSTRAINT fk_riss_ev FOREIGN KEY (evento_id) REFERENCES flu_eventi(id) ON DELETE CASCADE) $T");
}
function ris_giorni(string $a, string $b): int { return max(0, (int)(new DateTimeImmutable($a))->diff(new DateTimeImmutable($b))->format('%r%a')); }
function ris_lavorativi(string $a, string $b): int { $n = 0; for ($d = new DateTimeImmutable($a); $d->format('Y-m-d') < $b; $d = $d->modify('+1 day')) if ((int)$d->format('N') <= 5) $n++; return $n; }
/** Durata contrattuale in giorni: dati del contratto (con l'eredità dall'accordo quadro), altrimenti dalle date di inizio e scadenza. */
function ris_durata(string $t, int $id, array $k): ?int
{
    $g = flu_parametri($t, $id)['valori']['durata_giorni'] ?? null; if ($g) return (int)$g;
    return $k['data_inizio'] && $k['data_scadenza'] ? max(1, ris_giorni($k['data_inizio'], $k['data_scadenza'])) : null;
}
/** Persone e mezzi sul cantiere nell'ultimo giorno lavorato prima della sospensione (documenti prestazione con i costi orari): costo di un giorno. */
function ris_consistenza(string $t, int $id, string $prima): array
{
    $pdo = db(); $K = $pdo->query('SELECT cantiere_id FROM cantieri_strade WHERE ' . ($t === 'aq' ? 'aq_id' : 'att_id') . " = $id")->fetchAll(PDO::FETCH_COLUMN);
    if (!$K) return ['giorno' => null, 'persone' => 0, 'mezzi' => 0, 'costoPersone' => 0.0, 'costoMezzi' => 0.0, 'nota' => 'nessun cantiere collegato al contratto'];
    $st = $pdo->prepare('SELECT MAX(data) FROM v_str_prestazioni WHERE cantiere_id IN (' . implode(',', array_map('intval', $K)) . ') AND data < ? AND data >= ? - INTERVAL 30 DAY'); $st->execute([$prima, $prima]); $g = $st->fetchColumn();
    if (!$g) return ['giorno' => null, 'persone' => 0, 'mezzi' => 0, 'costoPersone' => 0.0, 'costoMezzi' => 0.0, 'nota' => 'nessun documento prestazione nei 30 giorni prima'];
    $P = 0; $M = 0; $sc = 0; $cp = 0.0; $cm = 0.0; $ore = (float)ris_calcolo_par()['ore_giorno'];
    foreach ($K as $kid) { $c = str_costi_cantiere((int)$kid, $g);
        foreach ($c['costi']['personale']['righe'] ?? [] as $x) { $P++; if (!$x['costoUnitario']) $sc++; $cp += ($x['costoUnitario'] ?? 0) * $ore; }
        foreach (array_merge($c['costi']['mezzo']['righe'] ?? [], $c['costi']['attrezzatura']['righe'] ?? []) as $x) { $M++; if (!$x['costoUnitario']) $sc++; $cm += ($x['costoUnitario'] ?? 0) * $ore; } }
    return ['giorno' => $g, 'persone' => $P, 'mezzi' => $M, 'costoPersone' => round($cp, 2), 'costoMezzi' => round($cm, 2), 'nota' => $sc ? "$sc tra persone e mezzi senza costo orario del mese (Costi orari): il valore è incompleto" : ''];
}
/** Bozze proposte: sospensioni (con il calcolo dell'allegato II.14 art. 8 c. 2 e le soglie dell'art. 121 c. 5) e consegna oltre il termine. Escluse quelle già collegate a una riserva o scartate. */
function ris_proposte(int $az): array
{
    $pdo = db(); $P = ris_calcolo_par(); $oggi = (new DateTimeImmutable('now', new DateTimeZone('Europe/Rome')))->format('Y-m-d'); $out = [];
    $usati = array_flip(array_merge($pdo->query('SELECT evento_id FROM ris_riserve WHERE evento_id IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN), tabella_esiste('ris_scarti') ? $pdo->query('SELECT evento_id FROM ris_scarti')->fetchAll(PDO::FETCH_COLUMN) : []));
    $K = []; foreach ($pdo->query("SELECT 'aq' t, id, codice, descrizione, importo, data_stipula, data_inizio, data_scadenza FROM str_accordi_quadro WHERE azienda_id = $az AND stato <> 'concluso'
        UNION ALL SELECT 'att', id, codice, descrizione, importo, data_stipula, data_inizio, data_scadenza FROM str_attuativi WHERE azienda_id = $az AND stato <> 'concluso'") as $k) $K[$k['t'] . ':' . $k['id']] = $k;
    $E = []; foreach ($pdo->query("SELECT id, aq_id, att_id, evento, data, numero FROM flu_eventi WHERE evento IN ('sospensione', 'ripresa', 'consegna') ORDER BY data, id") as $e) $E[$e['aq_id'] ? 'aq:' . $e['aq_id'] : 'att:' . $e['att_id']][] = $e;
    foreach ($E as $key => $L) { $k = $K[$key] ?? null; if (!$k) continue; [$t, $id] = explode(':', $key); $id = (int)$id; $imp = (float)$k['importo']; $dur = null; $tot = 0;
        $sosp = array_values(array_filter($L, fn($e) => $e['evento'] === 'sospensione')); $rip = array_values(array_filter($L, fn($e) => $e['evento'] === 'ripresa'));
        $periodi = []; foreach ($sosp as $s) { $r = null; foreach ($rip as $x) if ($x['data'] >= $s['data']) { $r = $x; break; } $fine = $r ? $r['data'] : $oggi; $g = ris_giorni($s['data'], $fine); $tot += $g; $periodi[] = [$s, $r, $fine, $g]; }
        foreach ($periodi as [$s, $r, $fine, $g]) { if (isset($usati[$s['id']]) || $g < (int)$P['giorni_minimi']) continue;
            $dur ??= ris_durata($t, $id, $k); $soglia = $dur ? ($tot > $dur / 4 || $tot > 180) : $tot > 180;
            $cal = []; $somma = 0.0;
            if ($imp > 0 && $dur) { $base = $imp / ((1 + $P['utile'] / 100) * (1 + $P['spese_generali'] / 100)); $a = round($base * $P['aliquota'] / 100 / $dur * $g, 2); $somma += $a;
                $cal[] = ['voce' => 'a) spese generali infruttifere', 'calcolo' => sprintf('importo %s / (1 + %s%% utile) / (1 + %s%% spese generali) = %s; × %s%% / %d giorni contrattuali × %d giorni di sospensione', flu_eur($imp), $P['utile'], $P['spese_generali'], flu_eur($base), $P['aliquota'], $dur, $g), 'importo' => $a]; }
            else $cal[] = ['voce' => 'a) spese generali infruttifere', 'calcolo' => 'manca ' . (!$imp ? 'l\'importo del contratto' : 'la durata del contratto (dati del contratto o date di inizio e scadenza)'), 'importo' => null];
            if ($imp > 0 && $P['tasso_mora'] !== null && $P['tasso_mora'] !== '') { $ut = $imp - $imp / (1 + $P['utile'] / 100); $b = round($ut * (float)$P['tasso_mora'] / 100 * $g / 365, 2); $somma += $b;
                $cal[] = ['voce' => 'b) lesione dell\'utile', 'calcolo' => sprintf('utile %s%% = %s × interessi di mora %s%% × %d/365', $P['utile'], flu_eur($ut), $P['tasso_mora'], $g), 'importo' => $b]; }
            else $cal[] = ['voce' => 'b) lesione dell\'utile', 'calcolo' => 'indicate il tasso degli interessi legali di mora del semestre (Riserve dei contratti → Giorni e soglie)', 'importo' => null];
            $cs = ris_consistenza($t, $id, $s['data']); $gl = ris_lavorativi($s['data'], $fine);
            if ($cs['giorno']) { $c = round(($cs['costoPersone'] + $cs['costoMezzi']) * $gl, 2); $somma += $c;
                $cal[] = ['voce' => 'c) retribuzioni e mezzi fermi', 'calcolo' => sprintf('il %s sul cantiere %d persone (%s al giorno) e %d mezzi e attrezzature (%s al giorno, costo orario × %s ore) × %d giorni lavorativi. Valore indicativo: va confrontato con la consistenza scritta nel verbale di sospensione e, per i mezzi, con l\'ammortamento fiscale',
                    date('d/m/Y', strtotime($cs['giorno'])), $cs['persone'], flu_eur($cs['costoPersone']), $cs['mezzi'], flu_eur($cs['costoMezzi']), $P['ore_giorno'], $gl) . ($cs['nota'] ? '. Attenzione: ' . $cs['nota'] : ''), 'importo' => $c]; }
            else $cal[] = ['voce' => 'c) retribuzioni e mezzi fermi', 'calcolo' => $cs['nota'] . ': da scrivere dalla consistenza del verbale di sospensione', 'importo' => null];
            $out[] = ['eventoId' => (int)$s['id'], 'tipo' => $t, 'contrattoId' => $id, 'codice' => $k['codice'], 'descrizione' => $k['descrizione'], 'categoria' => 'sospensione', 'fattoData' => $s['data'],
                'fatto' => 'Sospensione dei lavori dal ' . date('d/m/Y', strtotime($s['data'])) . ($r ? ' al ' . date('d/m/Y', strtotime($r['data'])) . " ($g giorni)" : " ancora in corso ($g giorni a oggi)") . ($soglia ? '; le sospensioni del contratto (' . $tot . ' giorni in tutto) superano ' . ($dur && $tot > $dur / 4 ? 'un quarto della durata contrattuale' : 'sei mesi') . ' (art. 121 c. 5)' : '') . '.',
                'motivo' => $soglia ? 'oltre la soglia dell\'art. 121 c. 5: l\'esecutore può chiedere la risoluzione; se la stazione appaltante si oppone, rifusione dei maggiori oneri' : 'sospensione da verificare: se disposta fuori dai casi dell\'art. 121 c. 1, 2 e 6, risarcimento con i criteri dell\'allegato II.14 art. 8 c. 2',
                'calcolo' => $cal, 'totale' => round($somma, 2), 'riferimento' => 'D.Lgs. 36/2023 art. 121; allegato II.14 art. 8 c. 2 (criteri di calcolo, da verificare con chi segue il contenzioso)']; }
        foreach (array_filter($L, fn($e) => $e['evento'] === 'consegna') as $c) { if (isset($usati[$c['id']]) || !$k['data_stipula']) continue;
            $gg = (int)(flu_parametri($t, $id)['valori']['consegna_giorni'] ?? 0) ?: 45; $lim = date('Y-m-d', strtotime($k['data_stipula'] . " +$gg days")); if ($c['data'] <= $lim) continue; $rit = ris_giorni($lim, $c['data']);
            $out[] = ['eventoId' => (int)$c['id'], 'tipo' => $t, 'contrattoId' => $id, 'codice' => $k['codice'], 'descrizione' => $k['descrizione'], 'categoria' => 'consegna', 'fattoData' => $c['data'],
                'fatto' => 'Consegna dei lavori avvenuta il ' . date('d/m/Y', strtotime($c['data'])) . ", $rit giorni dopo il termine di $gg giorni dalla stipula del " . date('d/m/Y', strtotime($k['data_stipula'])) . '.',
                'motivo' => 'ritardata consegna per fatto della stazione appaltante: da valutare (recesso o rimborso delle spese, allegato II.14 art. 3)', 'calcolo' => [['voce' => 'importo', 'calcolo' => 'da quantificare con chi segue il contenzioso', 'importo' => null]], 'totale' => 0.0,
                'riferimento' => 'allegato II.14 art. 3 (consegna dei lavori)']; } }
    usort($out, fn($a, $b) => strcmp($b['fattoData'], $a['fattoData'])); return $out;
}
/** «Crea la bozza» da una proposta (riserva in bozza con il calcolo nelle note) o «Scarta». */
function ris_proposta_decidi(int $az, array $in, string $chi): array
{
    $ev = (int)($in['eventoId'] ?? 0); $P = array_values(array_filter(ris_proposte($az), fn($p) => $p['eventoId'] === $ev)); if (!$P) errore('Proposta non trovata (forse già usata o scartata).'); $p = $P[0];
    if (($in['azione'] ?? '') === 'scarta') { db()->prepare('INSERT INTO ris_scarti (evento_id, motivo, chi, quando) VALUES (?, ?, ?, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE motivo = VALUES(motivo)')->execute([$ev, mb_substr((string)($in['motivo'] ?? ''), 0, 300), $chi]); registra('ris_proposta_scarta', "$chi: evento $ev"); return ['ok' => true]; }
    $note = 'Proposta dal programma: ' . $p['motivo'] . '. Calcolo: ' . implode('; ', array_map(fn($c) => $c['voce'] . ' ' . ($c['importo'] !== null ? flu_eur($c['importo']) : '—') . ' (' . $c['calcolo'] . ')', $p['calcolo'])) . '. Rif.: ' . $p['riferimento'];
    $id = ris_salva($az, ['tipo' => $p['tipo'], 'contrattoId' => $p['contrattoId'], 'categoria' => $p['categoria'], 'fattoData' => $p['fattoData'], 'eventoId' => $ev, 'fatto' => $p['fatto'], 'note' => mb_substr($note, 0, 1000)], $chi);
    return ['ok' => true, 'id' => $id, 'totale' => $p['totale']];
}
