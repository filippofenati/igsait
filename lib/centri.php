<?php
/**
 * v291 — Centri di esercizio del committente (es. CEBO1…CEBO5 del tronco di Bologna) e invio della programmazione per centro.
 * - str_centri: codice, nome, committente; i contatti sono nella tabella unica «contatti» (tipo «centro»), chi ha lo scopo «programmazione» riceve l'invio.
 * - Il centro sta sul cantiere (cantieri_strade.centro_id); la squadra lo prende dal cantiere (non si copia).
 * - Dallo storico contabilità (sto_cont_odl.centro, numero 1–5 per ODL) e dalla direzione di tronco dell'accordo quadro («DT3»…) si propongono i centri e si assegnano ai cantieri senza centro.
 * - Invio di fine programmazione: una email per centro con tutte le squadre provvisorie del giorno (senza le squadre «senza SIV»); poi il numero SIV si scrive su ogni squadra e si valida in definitivo.
 */
if (!defined('PREVISTO')) exit;

function ce_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_centri (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, committente_id INT NULL, codice VARCHAR(20) NOT NULL, nome VARCHAR(120) NOT NULL DEFAULT '',
        note VARCHAR(500) NOT NULL DEFAULT '', attivo TINYINT(1) NOT NULL DEFAULT 1, aggiornato DATETIME NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
        UNIQUE KEY uk_ce (azienda_id, codice), KEY k_ce_comm (committente_id), CONSTRAINT fk_ce_az FOREIGN KEY (azienda_id) REFERENCES aziende(id),
        CONSTRAINT fk_ce_comm FOREIGN KEY (committente_id) REFERENCES clienti(id) ON DELETE SET NULL, CONSTRAINT ck_b_str_centri_attivo CHECK (attivo IN (0, 1))) $T");
    if (!colonna_esiste('cantieri_strade', 'centro_id')) $pdo->exec('ALTER TABLE cantieri_strade ADD centro_id INT NULL, ADD KEY k_cst_ce (centro_id),
        ADD CONSTRAINT fk_cst_ce FOREIGN KEY (centro_id) REFERENCES str_centri(id) ON DELETE SET NULL');
    if (!colonna_esiste('str_prog_squadre', 'senza_siv')) $pdo->exec('ALTER TABLE str_prog_squadre ADD senza_siv TINYINT(1) NOT NULL DEFAULT 0, ADD CONSTRAINT ck_b_sps_senza_siv CHECK (senza_siv IN (0, 1))');
    // voce di menu «Centri di esercizio» accanto a «Committenti» nei menu personalizzati
    foreach ($pdo->query('SELECT DISTINCT azienda_id, divisione_id FROM menu_cfg')->fetchAll() as $x) {
        $a = (int)$x['azienda_id']; $dv = (int)$x['divisione_id'];
        $C = $pdo->query("SELECT chiave, padre, ordine FROM menu_cfg WHERE azienda_id = $a AND divisione_id = $dv")->fetchAll(PDO::FETCH_UNIQUE);
        if (isset($C['strcentri']) || !isset($C['strcommittenti'])) continue;
        $pdo->prepare("INSERT INTO menu_cfg (azienda_id, divisione_id, chiave, etichetta, padre, ordine, nascosta, aggiornato, aggiornato_da) VALUES (?, ?, 'strcentri', '', ?, ?, 0, UTC_TIMESTAMP(), 'sistema')")
            ->execute([$a, $dv, $C['strcommittenti']['padre'], (int)$C['strcommittenti']['ordine'] + 1]);
    }
}

/** Direzione di tronco dall'accordo quadro (es. «… lotto 7 DT3» → «DT3»). */
function ce_dt(string $s): string { return preg_match('/\bDT\s*_?\s*(\d{1,2})\b/i', $s, $m) ? 'DT' . (int)$m[1] : ''; }

function ce_elenco(int $az): array
{
    $C = []; foreach (db()->query("SELECT ref_id, nome, ruolo, email, telefono, scopi, note FROM contatti WHERE tipo = 'centro' ORDER BY ordine, id") as $c)
        $C[(int)$c['ref_id']][] = ['nome' => $c['nome'], 'ruolo' => $c['ruolo'], 'email' => $c['email'], 'telefono' => $c['telefono'], 'scopi' => array_values(array_filter(explode(',', (string)$c['scopi']))), 'note' => $c['note']];
    return array_map(fn($x) => ['id' => (int)$x['id'], 'codice' => $x['codice'], 'nome' => $x['nome'], 'committenteId' => (int)($x['committente_id'] ?? 0), 'committente' => (string)($x['cn'] ?? ''),
        'note' => $x['note'], 'attivo' => (int)$x['attivo'], 'nCantieri' => (int)$x['nk'], 'contatti' => $C[(int)$x['id']] ?? []],
        db()->query("SELECT c.*, k.ragione_sociale cn, (SELECT COUNT(*) FROM cantieri_strade s WHERE s.centro_id = c.id) nk FROM str_centri c LEFT JOIN clienti k ON k.id = c.committente_id
            WHERE c.azienda_id = $az ORDER BY c.codice")->fetchAll());
}
/** Destinatari dell'invio della programmazione di un centro: contatti con lo scopo «programmazione» (o tutti quelli con email se nessuno ha lo scopo). */
function ce_destinatari(int $ce): array
{
    $L = db()->query("SELECT email, scopi FROM contatti WHERE tipo = 'centro' AND ref_id = $ce AND email <> ''")->fetchAll();
    $P = array_filter($L, fn($c) => in_array('programmazione', explode(',', (string)$c['scopi']), true));
    return array_values(array_unique(array_column($P ?: $L, 'email')));
}

/** Proposta dallo storico: per ogni direzione di tronco e numero di centro, quanti cantieri senza centro si possono assegnare. */
function ce_storico(int $az): array
{
    $R = [];
    foreach (db()->query("SELECT q.descrizione qd, q.committente_id qc, o.centro, COUNT(*) n, SUM(s.centro_id IS NULL) liberi FROM cantieri_strade s JOIN v_cantieri_strade k ON k.id = s.cantiere_id
        JOIN str_accordi_quadro q ON q.id = s.aq_id JOIN sto_cont_odl o ON o.odl_id = s.odl_id WHERE k.azienda_id = $az AND o.centro REGEXP '^[0-9]+$' GROUP BY q.id, o.centro") as $x) {
        $dt = ce_dt((string)$x['qd']); if ($dt === '') continue;
        $k = $dt . '|' . (int)$x['qc'];
        $R[$k] = $R[$k] ?? ['dt' => $dt, 'committenteId' => (int)$x['qc'], 'centri' => []];
        $c = (int)$x['centro']; $R[$k]['centri'][$c] = ($R[$k]['centri'][$c] ?? ['numero' => $c, 'cantieri' => 0, 'liberi' => 0]);
        $R[$k]['centri'][$c]['cantieri'] += (int)$x['n']; $R[$k]['centri'][$c]['liberi'] += (int)$x['liberi'];
    }
    foreach ($R as &$r) { ksort($r['centri']); $r['centri'] = array_values($r['centri']); } unset($r);
    $R = array_values($R); usort($R, fn($a, $b) => strnatcmp($a['dt'], $b['dt']));
    return $R;
}

/** Testo della squadra per la richiesta SIV (strada, carreggiata, corsia, punti, orario SIV, schemi, lavori, preposto). */
function ce_testo_squadra(array $S): string
{
    $g = $S['geo']; $pre = array_values(array_filter($S['membri'], fn($m) => in_array('preposto', $m['ruoli'], true)));
    $righe = []; foreach (GEO_PUNTI as $p => [$nome]) { $q = $g['punti'][$p] ?? null; if ($q && $q['km'] !== '') $righe[] = "    - $nome: km {$q['km']}" . ($q['coord'] !== '' ? " ({$q['coord']})" : ''); }
    return 'Cantiere: ' . ($S['cantiere'] ? $S['cantiere']['codice'] . ' – ' . $S['cantiere']['descrizione'] . (($S['cantiere']['odl'] ?? '') ? ' (ODL ' . $S['cantiere']['odl'] . ')' : '') : '') . "\n"
        . '  Orario SIV: ' . date('d/m/Y', strtotime($S['inizioData'] ?: $S['data'])) . ($S['inizioOra'] ? ' ore ' . $S['inizioOra'] : '') . ($S['fineData'] || $S['fineOra'] ? ' · fine ' . ($S['fineData'] ? date('d/m/Y', strtotime($S['fineData'])) : '') . ($S['fineOra'] ? ' ore ' . $S['fineOra'] : '') : '')
        . ' · turno ' . (SQ_TURNI[$S['turno']] ?? $S['turno']) . "\n"
        . (($g['autostrada'] ?? '') === '' ? '' : '  Strada/autostrada: ' . $g['autostrada'] . ($g['carreggiata'] ? ' · ' . sg_carr_nome(sg_dir_strada((int)$g['autostradaId']), $g['carreggiata']) : '') . ($g['corsia'] ? ' · corsia da chiudere: ' . mb_strtolower(SG_GRUPPI['chiuse'][1][$g['corsia']] ?? $g['corsia']) : '') . "\n")
        . ($righe ? "  Posizione:\n" . implode("\n", $righe) . "\n" : '')
        . ($S['segnaletica'] ? '  Schemi segnaletici: ' . implode(', ', array_map(fn($x) => $x['codice'] . ' ' . $x['descrizione'], $S['segnaletica'])) . "\n" : '')
        . ($S['descrizione'] !== '' ? '  Lavori: ' . trim(preg_replace('/\s+/', ' ', $S['descrizione'])) . "\n" : '')
        . ($pre ? '  Preposto: ' . $pre[0]['nome'] . ($pre[0]['telefono'] ? ' (' . $pre[0]['telefono'] . ')' : '') . "\n" : '');
}

/** Gruppi dell'invio di un giorno: squadre provvisorie con richiesta SIV, per centro di esercizio (senza centro: all'indirizzo SIV del committente). */
function ce_invio_gruppi(array $u, string $data): array
{
    $az = AZ(); [$w, $p] = sq_prog_filtro($u);
    $S = sq_squadre_json($az, $data, "$w AND s.stato = 'provvisoria' AND s.senza_siv = 0", $p, false);
    $KC = []; if ($S) foreach (db()->query('SELECT s.cantiere_id, s.centro_id FROM cantieri_strade s WHERE s.cantiere_id IN (' . implode(',', array_map(fn($x) => (int)$x['cantiereId'], $S)) . ')') as $x) $KC[(int)$x['cantiere_id']] = (int)($x['centro_id'] ?? 0);
    $CE = []; foreach (db()->query("SELECT id, codice, nome, committente_id FROM str_centri WHERE azienda_id = $az") as $c) $CE[(int)$c['id']] = $c;
    $G = [];
    foreach ($S as $s) {
        if (!comm_cfg((int)($s['cantiere']['committenteId'] ?? 0))['sivRichiesto']) continue;
        $ce = $KC[(int)$s['cantiereId']] ?? 0; $k = $ce ?: 'c' . (int)($s['cantiere']['committenteId'] ?? 0);
        if (!isset($G[$k])) {
            $cid = $ce ? (int)($CE[$ce]['committente_id'] ?? 0) : (int)($s['cantiere']['committenteId'] ?? 0);
            $dest = $ce ? ce_destinatari($ce) : [];
            $G[$k] = ['chiave' => (string)$k, 'centroId' => $ce, 'centro' => $ce ? $CE[$ce]['codice'] : '', 'centroNome' => $ce ? $CE[$ce]['nome'] : '',
                'a' => implode(', ', $dest ?: array_filter(array_map('trim', explode(',', (string)comm_cfg($cid)['siv'])))), 'squadre' => []];
        }
        $G[$k]['squadre'][] = ['id' => $s['id'], 'numero' => $s['numero'], 'cantiere' => $s['cantiere']['codice'] ?? '', 'richiestaIl' => $s['sivRichiestaIl'], 'testo' => ce_testo_squadra($s)];
    }
    $firma = (string)($u['nome'] ?? $u['username']) . "\n" . nome_azienda($az);
    foreach ($G as &$g) {
        $n = count($g['squadre']);
        $g['oggetto'] = 'Programmazione lavori del ' . date('d/m/Y', strtotime($data)) . ' – ' . nome_azienda($az) . ($g['centro'] ? ' – ' . $g['centro'] : '') . " – richiesta apertura SIV ($n " . ($n === 1 ? 'cantiere' : 'cantieri') . ')';
        $g['testo'] = "Buongiorno,\n\nvi inviamo la programmazione dei lavori del " . date('d/m/Y', strtotime($data)) . ($g['centro'] ? ' per il centro di esercizio ' . $g['centro'] . ($g['centroNome'] ? ' (' . $g['centroNome'] . ')' : '') : '')
            . " e chiediamo l'apertura del SIV per ciascun cantiere.\n\nImpresa: " . nome_azienda($az) . "\n\n"
            . implode("\n", array_map(fn($i, $q) => ($i + 1) . '. ' . $q['testo'], array_keys($g['squadre']), $g['squadre']))
            . "\nVi preghiamo di rispondere con il numero SIV di ciascun cantiere.\n\nCordiali saluti\n" . $firma;
    } unset($g);
    uasort($G, fn($a, $b) => strnatcmp($a['centro'] ?: 'zzz', $b['centro'] ?: 'zzz'));
    return array_values($G);
}

/** Chi dell'area non è in nessuna squadra del giorno (esclusi impegni del calendario e ferie), per l'avviso di fine programmazione. */
function ce_non_programmati(array $u, string $data): array
{
    $az = AZ(); [$wd, $pd] = str_dip_filtro($u);
    $occ = array_flip(array_map('intval', db()->query("SELECT m.dipendente_id FROM str_prog_membri m JOIN v_str_prog_squadre s ON s.id = m.squadra_id WHERE s.azienda_id = $az AND s.data = '$data'")->fetchAll(PDO::FETCH_COLUMN)));
    $IMP = sq_impegni($az, $data, $data)[$data] ?? [];
    $FER = []; if (tabella_esiste('pers_ferie_giorni')) foreach (db()->query("SELECT f.dipendente_id FROM v_pers_ferie f JOIN pers_ferie_giorni g ON g.ferie_id = f.id WHERE f.azienda_id = $az AND g.data = '$data' AND g.tipo = 'ferie' AND f.stato IN ('autorizzata', 'richiesta')") as $x) $FER[(int)$x['dipendente_id']] = 1;
    // area: quella dell'utente; per chi vede tutte le aree, le aree delle squadre del giorno (altrimenti l'elenco sarebbe tutta l'azienda)
    $area = $u['ruolo'] === 'admin' ? 0 : (int)($u['area_id'] ?? 0);
    $aree = $area ? [$area] : array_map('intval', db()->query("SELECT DISTINCT area_id FROM v_str_prog_squadre WHERE azienda_id = $az AND data = '$data' AND area_id IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN));
    if (!$aree) return ['persone' => [], 'mezzi' => [], 'aree' => []];
    $inA = implode(',', $aree);
    $st = db()->prepare("SELECT d.id, d.cognome, d.nome, m.valore mansione FROM v_dipendenti_strade d LEFT JOIN str_tabelle m ON m.id = d.mansione_id WHERE d.azienda_id = ? AND d.stato = 'in_forza' AND d.area_id IN ($inA) AND $wd ORDER BY d.cognome, d.nome");
    $st->execute(array_merge([$az], $pd));
    $P = []; foreach ($st as $d) { $i = (int)$d['id']; if (isset($occ[$i]) || !empty($IMP['d' . $i]) || isset($FER[$i])) continue; $P[] = ['id' => $i, 'nome' => trim($d['cognome'] . ' ' . $d['nome']), 'mansione' => (string)($d['mansione'] ?? '')]; }
    $occR = array_flip(db()->query("SELECT CONCAT(r.genere, r.ref_id) FROM str_prog_risorse r JOIN v_str_prog_squadre s ON s.id = r.squadra_id WHERE s.azienda_id = $az AND s.data = '$data'")->fetchAll(PDO::FETCH_COLUMN));
    $M = []; foreach (db()->query("SELECT id, codice, targa, tipo, descrizione, area_id FROM mezzi WHERE azienda_id = $az AND attivo = 1 AND padre_id IS NULL AND COALESCE(stato, 'in_forza') = 'in_forza' AND area_id IN ($inA) ORDER BY tipo, targa, codice") as $m) {
        if (isset($occR['mezzo' . $m['id']]) || !empty($IMP['m' . $m['id']])) continue;
        $M[] = ['id' => (int)$m['id'], 'nome' => trim(($m['targa'] ?: $m['codice']) . ' · ' . ($m['tipo'] ?: $m['descrizione']), ' ·')];
    }
    return ['persone' => $P, 'mezzi' => $M, 'aree' => array_values(array_map(fn($a) => (string)db()->query("SELECT nome FROM aree WHERE id = $a")->fetchColumn(), $aree))];
}

/** Crea i centri «CE + sigla + numero» per le direzioni di tronco indicate e li assegna ai cantieri senza centro (dagli ODL dello storico contabilità). */
function ce_storico_esegui(int $az, array $sigle, string $chi): array
{
    $sig = [];
    foreach ($sigle as $dt => $s) { $s = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)$s)); if ($s !== '' && preg_match('/^DT\d{1,2}$/', (string)$dt)) $sig[$dt] = mb_substr($s, 0, 8); }
    if (!$sig) errore('Indica la sigla di almeno una direzione di tronco.');
    $pdo = db(); $pdo->beginTransaction(); $nC = 0; $nK = 0;
    $q = $pdo->query("SELECT s.cantiere_id, q.descrizione qd, q.committente_id qc, o.centro FROM cantieri_strade s JOIN v_cantieri_strade k ON k.id = s.cantiere_id JOIN str_accordi_quadro q ON q.id = s.aq_id
        JOIN sto_cont_odl o ON o.odl_id = s.odl_id WHERE k.azienda_id = $az AND s.centro_id IS NULL AND o.centro REGEXP '^[0-9]+$'")->fetchAll();
    $trova = $pdo->prepare('SELECT id FROM str_centri WHERE azienda_id = ? AND codice = ?');
    $crea = $pdo->prepare("INSERT INTO str_centri (azienda_id, committente_id, codice, nome, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, UTC_TIMESTAMP(), ?)");
    $up = $pdo->prepare('UPDATE cantieri_strade SET centro_id = ? WHERE cantiere_id = ? AND centro_id IS NULL'); $cache = [];
    foreach ($q as $x) {
        $dt = ce_dt((string)$x['qd']); if (!isset($sig[$dt])) continue;
        $cod = 'CE' . $sig[$dt] . (int)$x['centro'];
        if (!isset($cache[$cod])) { $trova->execute([$az, $cod]); $cid = (int)$trova->fetchColumn();
            if (!$cid) { $crea->execute([$az, (int)$x['qc'] ?: null, $cod, "Centro di esercizio {$x['centro']} – $dt", $chi]); $cid = (int)$pdo->lastInsertId(); $nC++; }
            $cache[$cod] = $cid; }
        $up->execute([$cache[$cod], (int)$x['cantiere_id']]); $nK += $up->rowCount();
    }
    $pdo->commit();
    db()->prepare('INSERT INTO registro (utente, azione, dettaglio) VALUES (?, ?, ?)')->execute([mb_substr($chi, 0, 60), 'ce_storico', mb_substr("$nC centri creati, $nK cantieri assegnati (" . implode(', ', array_map(fn($d, $s) => "$d=$s", array_keys($sig), $sig)) . ')', 0, 255)]);
    return ['centri' => $nC, 'cantieri' => $nK];
}

function ce_api(string $a): void
{
    $az = AZ();
    switch ($a) {
        case 'ce_dati':
            $u = str_richiedi('str_anagrafiche');
            json_out(['centri' => ce_elenco($az), 'storico' => ce_storico($az), 'scopi' => SCOPI_CONTATTO, 'modifica' => puo($u, 'str_anagrafiche', 'M'),
                'committenti' => array_map(fn($c) => ['id' => (int)$c['id'], 'nome' => $c['ragione_sociale']], db()->query("SELECT c.id, c.ragione_sociale FROM clienti c WHERE c.azienda_id = $az AND " . cli_div_sql('c', 'strade') . ' ORDER BY c.ragione_sociale')->fetchAll())]);
        case 'ce_lista':
            str_richiedi('str_anagrafiche');
            json_out(['centri' => array_map(fn($c) => ['id' => (int)$c['id'], 'codice' => $c['codice'], 'nome' => $c['nome'], 'committenteId' => (int)($c['committente_id'] ?? 0), 'attivo' => (int)$c['attivo']],
                db()->query("SELECT id, codice, nome, committente_id, attivo FROM str_centri WHERE azienda_id = $az ORDER BY codice")->fetchAll())]);
        case 'ce_salva':
            $u = str_richiedi('str_anagrafiche', 'M'); $in = input(); $id = (int)($in['id'] ?? 0); if ($id) della_azienda('str_centri', $id, 'Centro di esercizio');
            if (!empty($in['elimina'])) { db()->prepare("DELETE FROM contatti WHERE tipo = 'centro' AND ref_id = ?")->execute([$id]); db()->prepare('DELETE FROM str_centri WHERE id = ?')->execute([$id]); registra('ce_elimina', "#$id"); json_out(['ok' => true]); }
            $cod = strtoupper(preg_replace('/\s+/', '', testo($in['codice'] ?? '', 20, true, 'Codice')));
            $st = db()->prepare('SELECT id FROM str_centri WHERE azienda_id = ? AND codice = ? AND id <> ?'); $st->execute([$az, $cod, $id]); if ($st->fetch()) errore("Esiste già il centro $cod.");
            $cm = (int)($in['committenteId'] ?? 0) ?: null; if ($cm) della_azienda('clienti', $cm, 'Committente');
            $V = [$cod, testo($in['nome'] ?? '', 120, false, 'Nome'), $cm, testo($in['note'] ?? '', 500, false, 'Note'), empty($in['attivo']) && $id ? 0 : 1, $u['username']];
            $pdo = db(); $pdo->beginTransaction();
            if ($id) $pdo->prepare('UPDATE str_centri SET codice = ?, nome = ?, committente_id = ?, note = ?, attivo = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute(array_merge($V, [$id]));
            else { $pdo->prepare('INSERT INTO str_centri (codice, nome, committente_id, note, attivo, aggiornato, aggiornato_da, azienda_id) VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?, ?)')->execute(array_merge($V, [$az])); $id = (int)$pdo->lastInsertId(); }
            contatti_salva('centro', $id, $in['contatti'] ?? []);
            $pdo->commit(); registra('ce_salva', $cod); json_out(['ok' => true, 'id' => $id]);
        case 'ce_storico_applica':
            // crea i centri «CE + sigla + numero» per le direzioni di tronco indicate e li assegna ai cantieri senza centro (dagli ODL dello storico contabilità)
            $u = str_richiedi('str_anagrafiche', 'M'); json_out(['ok' => true] + ce_storico_esegui($az, (array)(input()['sigle'] ?? []), $u['username']));
        case 'prog_ce_invio':
            // fine programmazione: anteprima (senza «invia») o invio delle email ai centri di esercizio, una per centro
            $u = str_richiedi('str_programma', 'M'); $in = input(); $data = data_iso($in['data'] ?? '', 'data') ?: pr_oggi();
            $G = ce_invio_gruppi($u, $data);
            if (empty($in['invia'])) json_out(['ok' => true, 'gruppi' => $G, 'nonProgrammati' => ce_non_programmati($u, $data), 'rispondiA' => (string)db()->query('SELECT email FROM utenti WHERE id = ' . (int)$u['id'])->fetchColumn()]);
            $rispA = (string)db()->query('SELECT email FROM utenti WHERE id = ' . (int)$u['id'])->fetchColumn(); $n = 0; $err = [];
            $per = []; foreach ($G as $g) $per[$g['chiave']] = $g;
            foreach ((array)($in['gruppi'] ?? []) as $x) {
                $g = $per[(string)($x['chiave'] ?? '')] ?? null; if (!$g || empty($x['invia'])) continue;
                $dest = array_values(array_filter(array_map('trim', preg_split('/[,;\s]+/', (string)($x['a'] ?? '')))));
                if (!$dest) { $err[] = ($g['centro'] ?: 'senza centro') . ': manca l\'indirizzo'; continue; }
                foreach ($dest as $e) if (!filter_var($e, FILTER_VALIDATE_EMAIL)) errore("Email non valida: $e");
                $ogg = testo($x['oggetto'] ?? $g['oggetto'], 300, true, 'Oggetto'); $tx = testo($x['testo'] ?? $g['testo'], 40000, true, 'Testo');
                try { invia_email(implode(', ', $dest), $ogg, $tx, [], $rispA); } catch (Throwable $e) { $err[] = ($g['centro'] ?: 'senza centro') . ': ' . $e->getMessage(); continue; }
                $ids = implode(',', array_map(fn($q) => (int)$q['id'], $g['squadre']));
                db()->prepare("UPDATE str_prog_squadre SET siv_richiesta_il = UTC_TIMESTAMP(), siv_richiesta_da = ? WHERE id IN ($ids)")->execute([$u['username']]);
                foreach ($g['squadre'] as $q) sg_log($az, (int)$q['id'], null, $u['username'], 'siv', 'Programmazione al centro ' . ($g['centro'] ?: '—') . ': ' . implode(', ', $dest), (int)$q['id']);
                $n++;
            }
            registra('prog_ce_invio', "$data: $n email" . ($err ? ' · ' . implode('; ', $err) : ''));
            json_out(['ok' => true, 'inviate' => $n, 'errori' => $err]);
        case 'prog_senza_siv':
            $u = str_richiedi('str_programma', 'M'); $in = input(); $sid = (int)($in['squadraId'] ?? 0); $s = sq_squadra($u, $sid);
            if (!in_array($s['stato'], ['bozza', 'provvisoria'], true)) errore('La squadra è già validata: ritirala per cambiare.');
            $v = empty($in['senza']) ? 0 : 1;
            if ($v && $s['stato'] === 'provvisoria') prog_scrivi($sid, ['stato' => 'bozza', 'prov_il' => null, 'prov_da' => '']);   // poi si valida direttamente in definitivo
            db()->prepare('UPDATE str_prog_squadre SET senza_siv = ? WHERE id = ?')->execute([$v, $sid]);
            sq_toccata($sid, $u['username']); registra('prog_senza_siv', "squadra $sid: " . ($v ? 'senza SIV' : 'con SIV')); json_out(['ok' => true]);
    }
}
