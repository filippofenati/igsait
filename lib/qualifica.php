<?php
/**
 * v276: qualificazione SOA (fase 5 di gare, contratti, SAL e riserve), passi 1–3.
 *
 * - soa_attestazioni + soa_att_categorie: attestazioni SOA dell'azienda (la corrente è l'ultima rilasciata), con categorie e classifiche, date e scadenze.
 * - cel_righe: righe del CEL (categoria, classifica, importo eseguito, quota nostra, periodo). Il CEL è un evento del flusso (flu_eventi, evento 'cel') con il suo file della cartella 150.
 * - Riepilogo per anno e categoria: «certificato» dalle righe dei CEL; «contabilizzato» dai SAL registrati negli eventi, ripartito tra le categorie del contratto
 *   in proporzione agli importi del bando (contratto_qualifiche.importo; senza importi tutto alla prevalente). Nessun totale salvato.
 * - Promemoria: verifica triennale e rinnovo quinquennale (giorni di anticipo modificabili, da verificare sul testo vigente).
 * La simulazione dell'aumento di classifica (passo 4) arriva dopo la verifica delle regole dell'allegato II.12.
 */
declare(strict_types=1);

const QUA_PARAMETRI = ['verifica_anticipo' => 90, 'rinnovo_anticipo' => 90];
const QUA_RIF = ['verifica' => 'verifica triennale: da chiedere prima della scadenza triennale (D.Lgs. 36/2023 allegato II.12; da verificare sul testo vigente)',
    'rinnovo' => 'rinnovo: contratto con la SOA prima della scadenza quinquennale (allegato II.12; da verificare sul testo vigente)'];

function qua_attivo(): bool { return tabella_esiste('cel_righe'); }

function qua_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS soa_attestazioni (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, numero VARCHAR(30) NOT NULL, sostituisce VARCHAR(30) NOT NULL DEFAULT '',
        societa_soa VARCHAR(160) NOT NULL DEFAULT '', rilascio_originaria DATE NULL, rilascio DATE NOT NULL, scadenza_triennale DATE NULL, verifica_triennale DATE NULL, scadenza_quinquennale DATE NULL,
        certificazione VARCHAR(255) NOT NULL DEFAULT '', certificazione_scadenza DATE NULL, consorzio VARCHAR(255) NOT NULL DEFAULT '', note VARCHAR(1000) NOT NULL DEFAULT '',
        creato DATETIME NOT NULL, creato_da VARCHAR(60) NOT NULL DEFAULT '', aggiornato DATETIME NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
        UNIQUE KEY u_soaa (azienda_id, numero), CONSTRAINT fk_soaa_az FOREIGN KEY (azienda_id) REFERENCES aziende(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS soa_att_categorie (attestazione_id INT NOT NULL, soa VARCHAR(8) NOT NULL, classifica VARCHAR(8) NOT NULL, PRIMARY KEY (attestazione_id, soa),
        CONSTRAINT fk_soac_a FOREIGN KEY (attestazione_id) REFERENCES soa_attestazioni(id) ON DELETE CASCADE, CONSTRAINT fk_soac_s FOREIGN KEY (soa) REFERENCES soa_categorie(codice),
        CONSTRAINT fk_soac_c FOREIGN KEY (classifica) REFERENCES soa_classifiche(classifica)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS cel_righe (id INT AUTO_INCREMENT PRIMARY KEY, evento_id INT NOT NULL, soa VARCHAR(8) NOT NULL, classifica VARCHAR(8) NULL, importo DECIMAL(14,2) NOT NULL,
        quota DECIMAL(5,2) NULL, inizio DATE NULL, fine DATE NULL, nota VARCHAR(300) NOT NULL DEFAULT '', creato DATETIME NOT NULL, creato_da VARCHAR(60) NOT NULL DEFAULT '', KEY k_celr (evento_id),
        CONSTRAINT fk_celr_ev FOREIGN KEY (evento_id) REFERENCES flu_eventi(id) ON DELETE CASCADE, CONSTRAINT fk_celr_s FOREIGN KEY (soa) REFERENCES soa_categorie(codice),
        CONSTRAINT fk_celr_c FOREIGN KEY (classifica) REFERENCES soa_classifiche(classifica), CONSTRAINT ck_celr_q CHECK (quota IS NULL OR (quota > 0 AND quota <= 100))) $T");
    if (tabella_esiste('menu_cfg')) $pdo->exec("INSERT IGNORE INTO menu_cfg (azienda_id, divisione_id, chiave, etichetta, padre, ordine, nascosta, aggiornato, aggiornato_da) SELECT azienda_id, divisione_id, 'strsoa', '', padre, COALESCE(ordine, 0) + 1, 0, UTC_TIMESTAMP(), 'aggiornamento' FROM menu_cfg WHERE chiave = 'strriserve'");
}

function qua_parametri(): array { return array_map('intval', (json_decode(impostazione('qua_parametri', '{}'), true) ?: []) + QUA_PARAMETRI); }
function qua_oggi(): string { return (new DateTimeImmutable('now', new DateTimeZone('Europe/Rome')))->format('Y-m-d'); }

/** Attestazioni dell'azienda, dalla più recente (la prima è quella in corso), con categorie e scadenze. */
function qua_attestazioni(int $az): array
{
    $pdo = db(); $A = $pdo->query("SELECT * FROM soa_attestazioni WHERE azienda_id = $az ORDER BY rilascio DESC, id DESC")->fetchAll(); if (!$A) return [];
    $C = []; foreach ($pdo->query('SELECT c.*, s.nome FROM soa_att_categorie c JOIN soa_categorie s ON s.codice = c.soa JOIN soa_classifiche k ON k.classifica = c.classifica WHERE c.attestazione_id IN (' . implode(',', array_column($A, 'id')) . ') ORDER BY c.soa') as $c)
        $C[(int)$c['attestazione_id']][] = ['soa' => $c['soa'], 'nome' => $c['nome'], 'classifica' => $c['classifica']];
    return array_map(fn($a) => ['id' => (int)$a['id'], 'numero' => $a['numero'], 'sostituisce' => $a['sostituisce'], 'societaSoa' => $a['societa_soa'], 'rilascioOriginaria' => $a['rilascio_originaria'], 'rilascio' => $a['rilascio'],
        'scadenzaTriennale' => $a['scadenza_triennale'], 'verificaTriennale' => $a['verifica_triennale'], 'scadenzaQuinquennale' => $a['scadenza_quinquennale'], 'certificazione' => $a['certificazione'],
        'certificazioneScadenza' => $a['certificazione_scadenza'], 'consorzio' => $a['consorzio'], 'note' => $a['note'], 'categorie' => $C[(int)$a['id']] ?? [], 'aggiornato' => $a['aggiornato'] ?? $a['creato'], 'aggiornatoDa' => $a['aggiornato_da'] ?: $a['creato_da']], $A);
}
/** Scadenze dell'attestazione in corso: verifica triennale (se non fatta), rinnovo quinquennale, certificazione di qualità. */
function qua_scadenze(int $az): array
{
    $A = qua_attestazioni($az); if (!$A) return []; $a = $A[0]; $P = qua_parametri(); $oggi = qua_oggi(); $out = [];
    $add = function (string $cosa, string $testo, ?string $scad, int $anticipo, string $rif) use (&$out, $oggi, $a) { if (!$scad) return;
        $da = date('Y-m-d', strtotime("$scad -$anticipo days")); $out[] = ['chiave' => 'soa|' . $a['numero'] . '|' . $cosa . '|' . $scad, 'cosa' => $cosa, 'testo' => $testo, 'scadenza' => $scad, 'daQuando' => $da,
            'mancano' => (int)(new DateTimeImmutable($oggi))->diff(new DateTimeImmutable($scad))->format('%r%a'), 'dovuto' => $da <= $oggi, 'riferimento' => $rif]; };
    if (!$a['verificaTriennale']) $add('verifica', 'Verifica triennale dell\'attestazione n. ' . $a['numero'], $a['scadenzaTriennale'], $P['verifica_anticipo'], QUA_RIF['verifica']);
    $add('rinnovo', 'Rinnovo dell\'attestazione n. ' . $a['numero'] . ' (scadenza quinquennale)', $a['scadenzaQuinquennale'], $P['rinnovo_anticipo'], QUA_RIF['rinnovo']);
    $add('certificazione', 'Rinnovo della certificazione di qualità' . ($a['certificazione'] ? ' (' . $a['certificazione'] . ')' : ''), $a['certificazioneScadenza'], $P['rinnovo_anticipo'], 'certificazione del sistema di qualità richiesta per la classifica III e superiori');
    return $out;
}
function qua_data($d, string $nome, bool $obbl = false): ?string { return ris_data($d === null ? '' : (string)$d, $nome, $obbl); }
function qua_attestazione_salva(int $az, array $in, string $chi): int
{
    $pdo = db(); $id = (int)($in['id'] ?? 0); if ($id && !$pdo->query("SELECT 1 FROM soa_attestazioni WHERE id = $id AND azienda_id = $az")->fetchColumn()) errore('Attestazione non trovata.');
    $num = trim((string)($in['numero'] ?? '')); if ($num === '' || mb_strlen($num) > 30) errore('Numero dell\'attestazione non valido.');
    $ril = qua_data($in['rilascio'] ?? '', 'Rilascio dell\'attestazione in corso', true);
    $V = [$num, mb_substr(trim((string)($in['sostituisce'] ?? '')), 0, 30), mb_substr(trim((string)($in['societaSoa'] ?? '')), 0, 160), qua_data($in['rilascioOriginaria'] ?? '', 'Rilascio originario'), $ril,
        qua_data($in['scadenzaTriennale'] ?? '', 'Scadenza triennale'), qua_data($in['verificaTriennale'] ?? '', 'Verifica triennale'), qua_data($in['scadenzaQuinquennale'] ?? '', 'Scadenza quinquennale'),
        mb_substr(trim((string)($in['certificazione'] ?? '')), 0, 255), qua_data($in['certificazioneScadenza'] ?? '', 'Scadenza della certificazione'), mb_substr(trim((string)($in['consorzio'] ?? '')), 0, 255), mb_substr(trim((string)($in['note'] ?? '')), 0, 1000)];
    $cat = []; foreach ((array)($in['categorie'] ?? []) as $c) { $s = trim((string)($c['soa'] ?? '')); $k = trim((string)($c['classifica'] ?? '')); if ($s === '') continue;
        if (!$pdo->query('SELECT 1 FROM soa_categorie WHERE codice = ' . $pdo->quote($s))->fetchColumn()) errore("Categoria SOA non valida: $s."); $kk = $pdo->query('SELECT classifica FROM soa_classifiche WHERE classifica = ' . $pdo->quote($k))->fetchColumn();
        if (!$kk) errore("Classifica non valida per $s: $k."); if (isset($cat[$s])) errore("Categoria $s ripetuta."); $cat[$s] = $kk; }
    if ($pdo->query("SELECT 1 FROM soa_attestazioni WHERE azienda_id = $az AND numero = " . $pdo->quote($num) . " AND id <> $id")->fetchColumn()) errore("L'attestazione n. $num c'è già.");
    $pdo->beginTransaction();
    if ($id) $pdo->prepare('UPDATE soa_attestazioni SET numero = ?, sostituisce = ?, societa_soa = ?, rilascio_originaria = ?, rilascio = ?, scadenza_triennale = ?, verifica_triennale = ?, scadenza_quinquennale = ?, certificazione = ?, certificazione_scadenza = ?, consorzio = ?, note = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute(array_merge($V, [$chi, $id]));
    else { $pdo->prepare('INSERT INTO soa_attestazioni (numero, sostituisce, societa_soa, rilascio_originaria, rilascio, scadenza_triennale, verifica_triennale, scadenza_quinquennale, certificazione, certificazione_scadenza, consorzio, note, azienda_id, creato, creato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)')->execute(array_merge($V, [$az, $chi])); $id = (int)$pdo->lastInsertId(); }
    $pdo->exec("DELETE FROM soa_att_categorie WHERE attestazione_id = $id"); $st = $pdo->prepare('INSERT INTO soa_att_categorie (attestazione_id, soa, classifica) VALUES (?, ?, ?)'); foreach ($cat as $s => $k) $st->execute([$id, $s, $k]);
    $pdo->commit(); registra('soa_attestazione', "$chi: attestazione $num (" . implode(', ', array_map(fn($s, $k) => "$s $k", array_keys($cat), $cat)) . ')'); return $id;
}

/** CEL registrati (eventi 'cel') con le loro righe; contratti conclusi senza CEL; proposte dai nomi dei file arrivano dalla scheda del contratto. */
function qua_cel(int $az): array
{
    $pdo = db(); $E = $pdo->query("SELECT e.id, e.aq_id, e.att_id, e.data, e.numero, e.importo, e.arc_posizione_id, p.nome pnome, p.cartella_id, COALESCE(a.codice, t.codice) codice, COALESCE(a.descrizione, t.descrizione) descrizione
        FROM flu_eventi e LEFT JOIN str_accordi_quadro a ON a.id = e.aq_id LEFT JOIN str_attuativi t ON t.id = e.att_id LEFT JOIN arc_posizioni p ON p.id = e.arc_posizione_id
        WHERE e.evento = 'cel' AND COALESCE(a.azienda_id, t.azienda_id) = $az ORDER BY e.data DESC")->fetchAll();
    $R = []; if ($E) foreach ($pdo->query('SELECT r.*, s.nome FROM cel_righe r JOIN soa_categorie s ON s.codice = r.soa WHERE r.evento_id IN (' . implode(',', array_column($E, 'id')) . ') ORDER BY r.id') as $r)
        $R[(int)$r['evento_id']][] = ['id' => (int)$r['id'], 'soa' => $r['soa'], 'nome' => $r['nome'], 'classifica' => $r['classifica'], 'importo' => (float)$r['importo'], 'quota' => $r['quota'] === null ? null : (float)$r['quota'],
            'nostro' => round((float)$r['importo'] * ($r['quota'] === null ? 1 : (float)$r['quota'] / 100), 2), 'inizio' => $r['inizio'], 'fine' => $r['fine'], 'nota' => $r['nota']];
    $cel = array_map(fn($e) => ['id' => (int)$e['id'], 'tipo' => $e['aq_id'] ? 'aq' : 'att', 'contrattoId' => (int)($e['aq_id'] ?: $e['att_id']), 'codice' => $e['codice'], 'descrizione' => $e['descrizione'], 'data' => $e['data'], 'numero' => $e['numero'],
        'file' => $e['arc_posizione_id'] ? ltrim(arc_percorso((int)$e['cartella_id']) . '\\' . $e['pnome'], '\\') : '', 'righe' => $R[(int)$e['id']] ?? []], $E);
    $senza = $pdo->query("SELECT 'aq' tipo, a.id, a.codice, a.descrizione, a.data_scadenza, a.stato, c.ragione_sociale comm FROM str_accordi_quadro a LEFT JOIN clienti c ON c.id = a.committente_id
        WHERE a.azienda_id = $az AND (a.stato = 'concluso' OR a.data_scadenza < CURDATE()) AND NOT EXISTS (SELECT 1 FROM flu_eventi e WHERE e.evento = 'cel' AND (e.aq_id = a.id OR e.att_id IN (SELECT id FROM str_attuativi WHERE aq_id = a.id)))
          AND NOT EXISTS (SELECT 1 FROM str_attuativi x WHERE x.aq_id = a.id)
        UNION ALL SELECT 'att', t.id, t.codice, t.descrizione, t.data_scadenza, t.stato, c.ragione_sociale FROM str_attuativi t LEFT JOIN clienti c ON c.id = t.committente_id
        WHERE t.azienda_id = $az AND (t.stato = 'concluso' OR t.data_scadenza < CURDATE()) AND NOT EXISTS (SELECT 1 FROM flu_eventi e WHERE e.evento = 'cel' AND (e.att_id = t.id OR e.aq_id = t.aq_id))
        ORDER BY data_scadenza DESC")->fetchAll();
    return ['cel' => $cel, 'senzaCel' => $senza];
}
function qua_cel_riga_salva(int $az, array $in, string $chi): int
{
    $pdo = db(); $rid = (int)($in['id'] ?? 0); $ev = $rid ? (int)$pdo->query("SELECT evento_id FROM cel_righe WHERE id = $rid")->fetchColumn() : (int)($in['eventoId'] ?? 0);
    $e = $pdo->query("SELECT e.* FROM flu_eventi e LEFT JOIN str_accordi_quadro a ON a.id = e.aq_id LEFT JOIN str_attuativi t ON t.id = e.att_id WHERE e.id = $ev AND e.evento = 'cel' AND COALESCE(a.azienda_id, t.azienda_id) = $az")->fetch();
    if (!$e) errore('CEL non trovato.');
    $s = trim((string)($in['soa'] ?? '')); if (!$pdo->query('SELECT 1 FROM soa_categorie WHERE codice = ' . $pdo->quote($s))->fetchColumn()) errore('Categoria SOA non valida.');
    $k = trim((string)($in['classifica'] ?? '')); $k = $k === '' ? null : ($pdo->query('SELECT classifica FROM soa_classifiche WHERE classifica = ' . $pdo->quote($k))->fetchColumn() ?: errore('Classifica non valida.'));
    $imp = apl_num($in['importo'] ?? null, 'Importo', 0, 999999999999); if ($imp === null) errore('Indica l\'importo eseguito della categoria.');
    $q = apl_num($in['quota'] ?? null, 'Quota', 0.01, 100); $ini = qua_data($in['inizio'] ?? '', 'Inizio'); $fin = qua_data($in['fine'] ?? '', 'Fine'); if ($ini && $fin && $fin < $ini) errore('La fine è prima dell\'inizio.');
    $V = [$s, $k, $imp, $q, $ini, $fin, mb_substr(trim((string)($in['nota'] ?? '')), 0, 300)];
    if ($rid) $pdo->prepare('UPDATE cel_righe SET soa = ?, classifica = ?, importo = ?, quota = ?, inizio = ?, fine = ?, nota = ? WHERE id = ?')->execute(array_merge($V, [$rid]));
    else { $pdo->prepare('INSERT INTO cel_righe (soa, classifica, importo, quota, inizio, fine, nota, evento_id, creato, creato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)')->execute(array_merge($V, [$ev, $chi])); $rid = (int)$pdo->lastInsertId(); }
    registra('cel_riga', "$chi: CEL evento $ev, $s " . number_format($imp, 2, ',', '.')); return $rid;
}
function qua_cel_riga_elimina(int $az, int $rid, string $chi): void
{
    $pdo = db(); $ev = (int)$pdo->query("SELECT r.evento_id FROM cel_righe r JOIN flu_eventi e ON e.id = r.evento_id LEFT JOIN str_accordi_quadro a ON a.id = e.aq_id LEFT JOIN str_attuativi t ON t.id = e.att_id WHERE r.id = $rid AND COALESCE(a.azienda_id, t.azienda_id) = $az")->fetchColumn();
    if (!$ev) errore('Riga non trovata.'); $pdo->exec("DELETE FROM cel_righe WHERE id = $rid"); registra('cel_riga_elimina', "$chi: CEL evento $ev, riga $rid");
}

/** Riepilogo anno × categoria: certificato (righe dei CEL, quota nostra, anno di fine o del CEL) e contabilizzato (SAL degli eventi, ripartito sulle categorie del contratto). */
function qua_riepilogo(int $az): array
{
    $pdo = db(); $out = []; $det = [];
    foreach (qua_cel($az)['cel'] as $c) foreach ($c['righe'] as $r) { $y = (int)substr($r['fine'] ?: $c['data'], 0, 4);
        $out[$y][$r['soa']]['cert'] = ($out[$y][$r['soa']]['cert'] ?? 0) + $r['nostro']; $det[] = ['anno' => $y, 'soa' => $r['soa'], 'tipo' => 'cert', 'contratto' => $c['codice'], 'chiave' => $c['tipo'] . ':' . $c['contrattoId'], 'cosa' => 'CEL del ' . date('d/m/Y', strtotime($c['data'])), 'importo' => $r['nostro']]; }
    $Q = []; foreach ($pdo->query('SELECT aq_id, att_id, soa, ruolo, importo FROM contratto_qualifiche WHERE soa IS NOT NULL') as $q) $Q[$q['aq_id'] ? 'aq:' . $q['aq_id'] : 'att:' . $q['att_id']][] = $q;
    $AQ = $pdo->query("SELECT id, aq_id FROM str_attuativi WHERE azienda_id = $az AND aq_id IS NOT NULL")->fetchAll(PDO::FETCH_KEY_PAIR); $nonRip = 0; $senzaCat = 0;
    foreach ($pdo->query("SELECT e.id, e.aq_id, e.att_id, e.data, e.numero, e.importo, COALESCE(a.codice, t.codice) codice FROM flu_eventi e LEFT JOIN str_accordi_quadro a ON a.id = e.aq_id LEFT JOIN str_attuativi t ON t.id = e.att_id
        WHERE e.evento = 'sal' AND e.importo IS NOT NULL AND COALESCE(a.azienda_id, t.azienda_id) = $az") as $s) {
        $key = $s['aq_id'] ? 'aq:' . $s['aq_id'] : 'att:' . $s['att_id']; $L = $Q[$key] ?? ($s['att_id'] && isset($AQ[(int)$s['att_id']]) ? ($Q['aq:' . $AQ[(int)$s['att_id']]] ?? []) : []);   // l'attuativo eredita dall'accordo quadro
        if (!$L) { $senzaCat++; continue; } $y = (int)substr($s['data'], 0, 4); $tot = array_sum(array_map(fn($q) => (float)$q['importo'], $L)); $conImp = count(array_filter($L, fn($q) => $q['importo'] !== null));
        if ($conImp === count($L) && $tot > 0) $P = array_map(fn($q) => [$q['soa'], (float)$q['importo'] / $tot], $L);
        else { $pv = array_values(array_filter($L, fn($q) => $q['ruolo'] === 'prevalente')); $P = [[($pv[0] ?? $L[0])['soa'], 1.0]]; $nonRip++; }
        foreach ($P as [$soa, $f]) { $v = round((float)$s['importo'] * $f, 2); $out[$y][$soa]['cont'] = ($out[$y][$soa]['cont'] ?? 0) + $v;
            $det[] = ['anno' => $y, 'soa' => $soa, 'tipo' => 'cont', 'contratto' => $s['codice'], 'chiave' => $key, 'cosa' => 'SAL n. ' . $s['numero'] . ' del ' . date('d/m/Y', strtotime($s['data'])) . ($f < 1 ? ' (' . round($f * 100, 1) . '%)' : ''), 'importo' => $v]; }
    }
    krsort($out); return ['anni' => $out, 'dettaglio' => $det, 'salNonRipartiti' => $nonRip, 'salSenzaCategorie' => $senzaCat];
}

function qua_dati(int $az): array
{
    return ['attestazioni' => qua_attestazioni($az), 'scadenze' => qua_scadenze($az), 'parametri' => qua_parametri(), 'rif' => QUA_RIF, 'soa' => array_keys(APL_SOA), 'classifiche' => array_keys(APL_CLASSIFICHE)] + qua_cel($az) + ['riepilogo' => qua_riepilogo($az)];
}

/** Promemoria interni delle scadenze dell'attestazione (una volta, dal giorno di anticipo): all'ufficio contratti. Chiamato da flu_promemoria. */
function qua_promemoria(int $az, PDOStatement $ins): int
{
    if (!qua_attivo()) return 0; $n = 0; $U = flu_utenti_interni('aq', 0, 'contratti');
    foreach (qua_scadenze($az) as $s) { if (!$s['dovuto']) continue; $ins->execute([$s['chiave'], null, null, 'soa', null, null, $s['scadenza'], implode(',', $U)]); if (!$ins->rowCount()) continue;
        if ($U) pec_notifica($U, $az, '#strsoa', $s['testo'] . ': scadenza ' . date('d/m/Y', strtotime($s['scadenza']))); $n++; }
    return $n;
}

/* ---------------- v278: passo 4, simulazione dell'aumento di classifica ---------------- */
/** Regole dell'allegato II.12 (D.Lgs. 36/2023, testo con il correttivo D.Lgs. 209/2024), modificabili: art. 21 c. 1 (periodo), art. 18 c. 9 lett. b) e c) (90% e lavori di punta),
 *  art. 18 c. 6 lett. b) (cifra d'affari), art. 2 c. 5 (importo convenzionale della classifica VIII). Da far controllare a chi segue la qualificazione. */
const QUA_REGOLE = ['anni' => 15, 'pct_categoria' => 90, 'punta1' => 40, 'punta2' => 55, 'punta3' => 65, 'cifra_pct' => 100, 'viii' => 20658000];
const QUA_REGOLE_RIF = ['anni' => 'allegato II.12 art. 21 c. 1: lavori realizzati nei quindici anni prima del contratto con la SOA (iniziati e ultimati nel periodo, o la parte eseguita nel periodo)',
    'pct_categoria' => 'art. 18 c. 9 lett. b): lavori nella categoria non inferiori al 90% della classifica richiesta',
    'punta' => 'art. 18 c. 9 lett. c): un lavoro ≥ 40% della classifica, oppure due ≥ 55% insieme, oppure tre ≥ 65% insieme',
    'cifra' => 'art. 18 c. 6 lett. b): cifra d\'affari in lavori ≥ 100% della somma delle classifiche richieste (dai bilanci: non è nel gestionale)',
    'altri' => 'art. 18 c. 12 e 14: attrezzatura ≥ 2% della cifra d\'affari (media annua degli ultimi 15 anni) e costo del personale ≥ 15% (di cui 40% operai) oppure ≥ 10% (di cui 80% tecnici): da verificare con la contabilità'];
function qua_regole(): array { $p = json_decode(impostazione('qua_regole', '{}'), true) ?: []; return array_map('floatval', array_merge(QUA_REGOLE, array_intersect_key($p, QUA_REGOLE))); }
/** Per ogni categoria: lavori certificati nel periodo (righe dei CEL, quota nostra, pro rata se iniziati prima), classifica che permettono, classifica posseduta, quanto manca alla successiva. */
function qua_simulazione(int $az, ?string $rif = null): array
{
    $R = qua_regole(); $rif = $rif && preg_match('/^\d{4}-\d\d-\d\d$/', $rif) ? $rif : qua_oggi(); $da = date('Y-m-d', strtotime($rif . ' -' . (int)$R['anni'] . ' years'));
    $CL = []; foreach (db()->query('SELECT classifica, importo_max FROM soa_classifiche ORDER BY ordine') as $c) $CL[$c['classifica']] = $c['importo_max'] === null ? (float)$R['viii'] : (float)$c['importo_max'];
    $A = qua_attestazioni($az); $pos = []; foreach ($A ? $A[0]['categorie'] : [] as $c) $pos[$c['soa']] = $c['classifica'];
    $lav = []; $fuori = 0;
    foreach (qua_cel($az)['cel'] as $c) foreach ($c['righe'] as $r) {
        $fine = $r['fine'] ?: $c['data']; $ini = $r['inizio'] ?: $fine; if ($fine < $da || $ini > $rif) { $fuori++; continue; }
        $v = $r['nostro']; if ($ini < $da && $fine > $ini) $v = round($v * ris_giorni($da, $fine) / max(1, ris_giorni($ini, $fine)), 2);   // solo la parte eseguita nel periodo
        $lav[$r['soa']][] = ['importo' => $v, 'contratto' => $c['codice'], 'cel' => $c['data'], 'fine' => $fine]; }
    $punta = function (array $L, float $imp) use ($R): bool { $v = array_column($L, 'importo'); rsort($v);
        return ($v[0] ?? 0) >= $imp * $R['punta1'] / 100 || (($v[0] ?? 0) + ($v[1] ?? 0)) >= $imp * $R['punta2'] / 100 && count($v) >= 2 || (($v[0] ?? 0) + ($v[1] ?? 0) + ($v[2] ?? 0)) >= $imp * $R['punta3'] / 100 && count($v) >= 3; };
    $out = []; $cats = array_unique(array_merge(array_keys($pos), array_keys($lav))); sort($cats);
    foreach ($cats as $s) { $L = $lav[$s] ?? []; usort($L, fn($a, $b) => $b['importo'] <=> $a['importo']); $tot = array_sum(array_column($L, 'importo')); $max = null;
        foreach ($CL as $k => $imp) if ($tot >= $imp * $R['pct_categoria'] / 100 && $punta($L, $imp)) $max = $k;
        $ord = array_keys($CL); $base = $pos[$s] ?? null; $iBase = $base !== null ? array_search(strtolower($base), array_map('strtolower', $ord)) : -1; $iMax = $max !== null ? array_search($max, $ord) : -1;
        $iSucc = max($iBase, $iMax) + 1; $succ = $ord[$iSucc] ?? null; $man = null;
        if ($succ) { $imp = $CL[$succ]; $v = array_column($L, 'importo'); rsort($v);
            $man = ['classifica' => $succ, 'importo' => $imp, 'serveTotale' => round($imp * $R['pct_categoria'] / 100, 2), 'mancaTotale' => round(max(0, $imp * $R['pct_categoria'] / 100 - $tot), 2),
                'serveUno' => round($imp * $R['punta1'] / 100, 2), 'mancaUno' => round(max(0, $imp * $R['punta1'] / 100 - ($v[0] ?? 0)), 2), 'puntaOk' => $punta($L, $imp)]; }
        $out[] = ['soa' => $s, 'nome' => APL_SOA[$s] ?? '', 'posseduta' => $base, 'certificato' => round($tot, 2), 'lavori' => array_slice($L, 0, 5), 'nLavori' => count($L), 'raggiungibile' => $max,
            'stato' => $base === null ? ($max ? 'nuova' : 'no') : ($iMax > $iBase ? 'aumento' : ($iMax === $iBase ? 'uguale' : 'sotto')), 'successiva' => $man]; }
    $somma = 0; foreach ($out as $o) { $k = $o['raggiungibile'] && ($o['posseduta'] === null || array_search($o['raggiungibile'], array_keys($CL)) > array_search($o['posseduta'], array_keys($CL))) ? $o['raggiungibile'] : $o['posseduta']; if ($k !== null) foreach ($CL as $kk => $v) if (strtolower($kk) === strtolower($k)) $somma += $v; }
    return ['riferimento' => $rif, 'dal' => $da, 'regole' => $R, 'rif' => QUA_REGOLE_RIF, 'categorie' => $out, 'fuoriPeriodo' => $fuori, 'cifraAffariMinima' => round($somma * $R['cifra_pct'] / 100, 2), 'classifiche' => $CL];
}
