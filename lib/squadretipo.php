<?php
/**
 * Squadre tipo (divisione Strade): squadre e programma tipo per tipo di lavorazione e area, con persone (ruoli di sicurezza e sostituti) e mezzi/attrezzature
 * (con chi li guida). Stessi controlli della programmazione su persone e mezzi (alla data di oggi, senza cantiere). Il tipo di lavorazione sta anche sul cantiere:
 * nella programmazione, per una squadra del cantiere, il programma propone la squadra tipo e la applica scegliendo per ogni posto il titolare o, se non è
 * disponibile quel giorno, il primo sostituto disponibile.
 */
if (!defined('PREVISTO')) exit;

/** v111: tipi di lavorazione, tipo sul cantiere (estensione Strade), squadre tipo con membri, sostituti e risorse. */
function sqt_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_tipi_lavorazione (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, nome VARCHAR(120) NOT NULL, ordine SMALLINT NOT NULL DEFAULT 0,
        attivo TINYINT(1) NOT NULL DEFAULT 1, UNIQUE KEY u_stl (azienda_id, nome), CONSTRAINT fk_stl_az FOREIGN KEY (azienda_id) REFERENCES aziende(id)) $T");
    if (!colonna_esiste('cantieri_strade', 'tipo_lavorazione_id')) $pdo->exec('ALTER TABLE cantieri_strade ADD tipo_lavorazione_id INT NULL, ADD CONSTRAINT fk_cst_tl FOREIGN KEY (tipo_lavorazione_id) REFERENCES str_tipi_lavorazione(id) ON DELETE SET NULL');
    $pdo->exec("CREATE OR REPLACE VIEW v_cantieri_strade AS SELECT k.*, k.cliente_id AS committente_id, s.aq_id, s.att_id, s.odl_id, s.importo_stimato, s.tipo_lavorazione_id FROM cantieri k JOIN cantieri_strade s ON s.cantiere_id = k.id");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_squadre_tipo (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, area_id INT NULL, tipo_lavorazione_id INT NULL, nome VARCHAR(120) NOT NULL,
        descrizione TEXT NULL, turno VARCHAR(20) NOT NULL DEFAULT 'diurno', orario VARCHAR(40) NOT NULL DEFAULT '', note TEXT NULL, attiva TINYINT(1) NOT NULL DEFAULT 1, ordine SMALLINT NOT NULL DEFAULT 0,
        aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '', KEY k_sqt (azienda_id, tipo_lavorazione_id, area_id),
        CONSTRAINT fk_sqt_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_sqt_area FOREIGN KEY (area_id) REFERENCES aree(id) ON DELETE SET NULL,
        CONSTRAINT fk_sqt_tl FOREIGN KEY (tipo_lavorazione_id) REFERENCES str_tipi_lavorazione(id) ON DELETE SET NULL) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_squadre_tipo_membri (id INT AUTO_INCREMENT PRIMARY KEY, squadra_id INT NOT NULL, dipendente_id INT NOT NULL, ruoli VARCHAR(200) NOT NULL DEFAULT '', ordine SMALLINT NOT NULL DEFAULT 0,
        UNIQUE KEY u_sqtm (squadra_id, dipendente_id), KEY k_sqtm_dip (dipendente_id), CONSTRAINT fk_sqtm_s FOREIGN KEY (squadra_id) REFERENCES str_squadre_tipo(id) ON DELETE CASCADE,
        CONSTRAINT fk_sqtm_dip FOREIGN KEY (dipendente_id) REFERENCES dipendenti(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_squadre_tipo_sostituti (membro_id INT NOT NULL, dipendente_id INT NOT NULL, ordine SMALLINT NOT NULL DEFAULT 0, PRIMARY KEY (membro_id, dipendente_id),
        KEY k_sqts_dip (dipendente_id), CONSTRAINT fk_sqts_m FOREIGN KEY (membro_id) REFERENCES str_squadre_tipo_membri(id) ON DELETE CASCADE,
        CONSTRAINT fk_sqts_dip FOREIGN KEY (dipendente_id) REFERENCES dipendenti(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_squadre_tipo_risorse (id INT AUTO_INCREMENT PRIMARY KEY, squadra_id INT NOT NULL, genere ENUM('mezzo','attrezzatura') NOT NULL, ref_id INT NOT NULL, dipendente_id INT NULL,
        ordine SMALLINT NOT NULL DEFAULT 0, UNIQUE KEY u_sqtr (squadra_id, genere, ref_id), KEY k_sqtr_ref (genere, ref_id), CONSTRAINT fk_sqtr_s FOREIGN KEY (squadra_id) REFERENCES str_squadre_tipo(id) ON DELETE CASCADE,
        CONSTRAINT fk_sqtr_dip FOREIGN KEY (dipendente_id) REFERENCES dipendenti(id) ON DELETE SET NULL) $T");
}

/** Squadre tipo visibili: chi ha un'area vede quelle della sua area e quelle senza area. */
function sqt_filtro(array $u): array
{
    if ($u['ruolo'] === 'admin' || $u['area_id'] === null) return ['1=1', []];
    return ['(t.area_id = ? OR t.area_id IS NULL)', [(int)$u['area_id']]];
}
function sqt_squadra(array $u, int $id): array
{
    [$w, $p] = sqt_filtro($u);
    $st = db()->prepare("SELECT t.* FROM str_squadre_tipo t WHERE t.id = ? AND t.azienda_id = ? AND $w"); $st->execute(array_merge([$id, AZ()], $p));
    $s = $st->fetch(); if (!$s) errore('Squadra tipo non trovata o non visibile.', 404);
    return $s;
}
function sqt_toccata(int $id, string $chi): void { db()->prepare('UPDATE str_squadre_tipo SET aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute([$chi, $id]); }
const SQT_KINFO = ['contratto' => '', 'baw' => null, 'bawMezzi' => null, 'avvisi' => []];

/** Squadre tipo con persone (ruoli, avvisi, sostituti con avvisi), mezzi/attrezzature (con chi li guida e avvisi) e avvisi della squadra. Controlli alla data di oggi. */
function sqt_json(int $az, string $where, array $par): array
{
    $st = db()->prepare("SELECT t.*, a.nome area, l.nome tipo FROM str_squadre_tipo t LEFT JOIN aree a ON a.id = t.area_id LEFT JOIN str_tipi_lavorazione l ON l.id = t.tipo_lavorazione_id
        WHERE t.azienda_id = ? AND $where ORDER BY l.ordine, l.nome, t.ordine, t.nome, t.id"); $st->execute(array_merge([$az], $par)); $S = $st->fetchAll(); if (!$S) return [];
    $ids = implode(',', array_map(fn($s) => (int)$s['id'], $S)); $oggi = pr_oggi(); $ruoliCfg = sq_ruoli($az);
    $M = []; foreach (db()->query("SELECT m.*, d.cognome, d.nome, d.codice_project, d.stato FROM str_squadre_tipo_membri m JOIN dipendenti d ON d.id = m.dipendente_id WHERE m.squadra_id IN ($ids) ORDER BY m.ordine, m.id") as $m) $M[(int)$m['squadra_id']][] = $m;
    $mids = implode(',', array_map(fn($m) => (int)$m['id'], array_merge([], ...array_values($M)))) ?: '0';
    $SO = []; foreach (db()->query("SELECT x.*, d.cognome, d.nome, d.codice_project, d.stato FROM str_squadre_tipo_sostituti x JOIN dipendenti d ON d.id = x.dipendente_id WHERE x.membro_id IN ($mids) ORDER BY x.ordine, d.cognome") as $x) $SO[(int)$x['membro_id']][] = $x;
    $R = []; foreach (db()->query("SELECT r.*, COALESCE(mz.codice, at.codice) codice, COALESCE(mz.descrizione, at.descrizione) descrizione, mz.targa, COALESCE(mz.tipo, at.tipo) tipo, mz.padre_id
        FROM str_squadre_tipo_risorse r LEFT JOIN mezzi mz ON r.genere = 'mezzo' AND mz.id = r.ref_id LEFT JOIN attrezzature at ON r.genere = 'attrezzatura' AND at.id = r.ref_id WHERE r.squadra_id IN ($ids) ORDER BY r.ordine, r.id") as $r) $R[(int)$r['squadra_id']][] = $r;
    // stesse persone e mezzi in più squadre tipo dello stesso tipo di lavorazione e area
    $occP = $occR = []; foreach ($S as $s) { $g = $s['tipo_lavorazione_id'] . '|' . $s['area_id'];
        foreach ($M[(int)$s['id']] ?? [] as $m) $occP[$g][(int)$m['dipendente_id']][] = $s['nome']; foreach ($R[(int)$s['id']] ?? [] as $r) $occR[$g][$r['genere'] . $r['ref_id']][] = $s['nome']; }
    $verDip = function (array $d, array $ruoli) use ($oggi, $ruoliCfg) { return sq_verifica_dip(['id' => $d['dipendente_id'], 'stato' => $d['stato']], $oggi, SQT_KINFO, $ruoli, $ruoliCfg); };
    $out = [];
    foreach ($S as $s) {
        $sid = (int)$s['id']; $g = $s['tipo_lavorazione_id'] . '|' . $s['area_id']; $avS = []; $membri = [];
        if (!$s['tipo_lavorazione_id']) $avS[] = ['livello' => 'avviso', 'testo' => 'tipo di lavorazione non indicato: la programmazione non la proporrà'];
        foreach ($M[$sid] ?? [] as $m) {
            $ruoli = array_values(array_filter(explode(',', $m['ruoli']))); $av = $verDip($m, $ruoli);
            if (count($occP[$g][(int)$m['dipendente_id']] ?? []) > 1) $av[] = ['livello' => 'avviso', 'testo' => 'anche in: ' . implode(', ', array_diff($occP[$g][(int)$m['dipendente_id']], [$s['nome']]))];
            $mezziGuida = array_filter($R[$sid] ?? [], fn($r) => (int)$r['dipendente_id'] === (int)$m['dipendente_id']);
            $sost = array_map(function ($x) use ($verDip, $ruoli, $mezziGuida, $oggi) { $av = $verDip($x, $ruoli);
                foreach ($mezziGuida as $r) foreach (str_verifica_abilitazioni((int)$x['dipendente_id'], $r['genere'], (int)$r['ref_id'], $oggi) as $p) $av[] = ['livello' => 'errore', 'testo' => ($r['targa'] ?: $r['codice']) . ': ' . $p];
                return ['dipendenteId' => (int)$x['dipendente_id'], 'nome' => trim($x['cognome'] . ' ' . $x['nome']), 'matricola' => $x['codice_project'] ?? '', 'avvisi' => array_map(fn($a) => is_array($a) && isset($a['livello']) ? $a : ['livello' => $a[0], 'testo' => $a[1]], $av)]; }, $SO[(int)$m['id']] ?? []);
            if (!$sost) $av[] = ['livello' => 'avviso', 'testo' => 'nessun sostituto'];
            $membri[] = ['id' => (int)$m['id'], 'dipendenteId' => (int)$m['dipendente_id'], 'nome' => trim($m['cognome'] . ' ' . $m['nome']), 'matricola' => $m['codice_project'] ?? '', 'ruoli' => $ruoli, 'avvisi' => $av, 'sostituti' => $sost];
        }
        $ris = [];
        foreach ($R[$sid] ?? [] as $r) {
            $x = $r['genere'] === 'mezzo' ? db()->query('SELECT * FROM mezzi WHERE id = ' . (int)$r['ref_id'])->fetch() : db()->query('SELECT * FROM attrezzature WHERE id = ' . (int)$r['ref_id'])->fetch();
            $av = $x ? sq_verifica_risorsa($r['genere'], $x, $r['dipendente_id'] ? (int)$r['dipendente_id'] : null, $oggi, SQT_KINFO) : [];
            if ($r['dipendente_id'] && !in_array((int)$r['dipendente_id'], array_map(fn($m) => (int)$m['dipendente_id'], $M[$sid] ?? []), true)) $av[] = ['livello' => 'avviso', 'testo' => 'chi lo guida non è nella squadra'];
            if (count($occR[$g][$r['genere'] . $r['ref_id']] ?? []) > 1) $av[] = ['livello' => 'avviso', 'testo' => 'anche in: ' . implode(', ', array_diff($occR[$g][$r['genere'] . $r['ref_id']], [$s['nome']]))];
            if ($r['genere'] === 'mezzo' && !$r['dipendente_id'] && !$r['padre_id']) $av[] = ['livello' => 'avviso', 'testo' => 'manca chi lo guida'];
            $ris[] = ['id' => (int)$r['id'], 'genere' => $r['genere'], 'refId' => (int)$r['ref_id'], 'codice' => $r['codice'] ?? '', 'descrizione' => $r['descrizione'] ?? '', 'targa' => $r['targa'] ?? '', 'tipo' => $r['tipo'] ?? '', 'dipendenteId' => (int)($r['dipendente_id'] ?? 0), 'avvisi' => $av];
        }
        foreach ($ruoliCfg as $rc) { $n = count(array_filter($membri, fn($m) => in_array($rc['codice'], $m['ruoli'], true)));
            if ($rc['richiesto'] && !$n && $membri) $avS[] = ['livello' => $rc['codice'] === 'preposto' ? 'errore' : 'avviso', 'testo' => 'manca: ' . mb_strtolower($rc['nome'])];
            if (!empty($rc['unico']) && $n > 1) $avS[] = ['livello' => 'avviso', 'testo' => 'più di un ' . mb_strtolower($rc['nome'])]; }
        $tutti = array_merge($avS, ...array_map(fn($m) => $m['avvisi'], $membri), ...array_map(fn($r) => $r['avvisi'], $ris));
        $out[] = ['id' => $sid, 'nome' => $s['nome'], 'tipoId' => (int)($s['tipo_lavorazione_id'] ?? 0), 'tipo' => $s['tipo'] ?? '', 'areaId' => (int)($s['area_id'] ?? 0), 'area' => $s['area'] ?? '',
            'descrizione' => $s['descrizione'] ?? '', 'turno' => $s['turno'], 'orario' => $s['orario'], 'note' => $s['note'] ?? '', 'attiva' => (int)$s['attiva'], 'membri' => $membri, 'risorse' => $ris, 'avvisi' => $avS,
            'nErrori' => count(array_filter($tutti, fn($a) => $a['livello'] === 'errore')), 'aggiornato' => $s['aggiornato'], 'aggiornatoDa' => $s['aggiornato_da']];
    }
    return $out;
}

/**
 * Applica una squadra tipo a una squadra della programmazione: descrizione, turno e orario se vuoti; per ogni posto il titolare o, se quel giorno non è disponibile
 * (già in un'altra squadra, impegnato nel calendario o con un errore nei controlli: contratto, documenti, permesso a manovre del cantiere), il primo sostituto disponibile;
 * mezzi e attrezzature non già programmati quel giorno, con chi li guida (il sostituto prende i mezzi del titolare). Ritorna il rapporto.
 */
function sqt_applica(array $u, int $sid, int $tid): array
{
    $pdo = db(); $s = sq_squadra($u, $sid); $t = sqt_squadra($u, $tid); $az = AZ(); $data = $s['data'];
    $ki = sq_cantiere_info($s['cantiere_id'] ? (int)$s['cantiere_id'] : null); $ruoliCfg = sq_ruoli($az); $IMP = sq_impegni($az, $data, $data)[$data] ?? [];
    $occP = []; foreach ($pdo->query("SELECT m.dipendente_id FROM str_prog_membri m JOIN v_str_prog_squadre x ON x.id = m.squadra_id WHERE x.azienda_id = $az AND x.data = '$data' AND x.id <> $sid") as $r) $occP[(int)$r['dipendente_id']] = 1;
    $occR = []; foreach ($pdo->query("SELECT r.genere, r.ref_id FROM str_prog_risorse r JOIN v_str_prog_squadre x ON x.id = r.squadra_id WHERE x.azienda_id = $az AND x.data = '$data' AND x.id <> $sid") as $r) $occR[$r['genere'] . $r['ref_id']] = 1;
    $stato = []; foreach ($pdo->query("SELECT id, stato, CONCAT(cognome, ' ', nome) n FROM dipendenti WHERE azienda_id = $az") as $d) $stato[(int)$d['id']] = $d;
    // [assente: già in un'altra squadra o impegnato nel calendario, primo errore dei controlli]
    $perche = function (int $dip, array $ruoli) use ($occP, $IMP, $data, $ki, $ruoliCfg, $stato): array {
        if (isset($occP[$dip])) return ['già in un\'altra squadra', ''];
        if (!empty($IMP['d' . $dip])) return ['impegnato: ' . $IMP['d' . $dip][0], ''];
        $e = array_values(array_filter(sq_verifica_dip(['id' => $dip, 'stato' => $stato[$dip]['stato'] ?? ''], $data, $ki, $ruoli, $ruoliCfg), fn($a) => $a['livello'] === 'errore'));
        return ['', $e ? $e[0]['testo'] : '']; };
    $rap = []; $mappa = []; $presi = [];
    if (trim((string)$s['descrizione']) === '' && trim((string)$t['descrizione']) !== '') $pdo->prepare('UPDATE str_prog_squadre SET descrizione = ? WHERE id = ?')->execute([$t['descrizione'], $sid]);
    if ($t['orario'] !== '' && $s['orario'] === '') $pdo->prepare('UPDATE str_prog_squadre SET orario = ?, turno = ? WHERE id = ?')->execute([$t['orario'], $t['turno'], $sid]);
    $gia = array_flip(array_map('intval', $pdo->query("SELECT dipendente_id FROM str_prog_membri WHERE squadra_id = $sid")->fetchAll(PDO::FETCH_COLUMN)));
    $ins = $pdo->prepare('INSERT IGNORE INTO str_prog_membri (squadra_id, dipendente_id, ruoli, ordine) VALUES (?, ?, ?, ?)'); $ord = 0;
    foreach ($pdo->query("SELECT * FROM str_squadre_tipo_membri WHERE squadra_id = $tid ORDER BY ordine, id")->fetchAll() as $m) {
        $ruoli = array_values(array_filter(explode(',', $m['ruoli']))); $tit = (int)$m['dipendente_id']; $nomeT = $stato[$tit]['n'] ?? '';
        $cand = array_merge([$tit], array_map('intval', $pdo->query("SELECT dipendente_id FROM str_squadre_tipo_sostituti WHERE membro_id = {$m['id']} ORDER BY ordine")->fetchAll(PDO::FETCH_COLUMN)));
        // il primo disponibile senza errori nei controlli; altrimenti il primo disponibile (gli errori restano da sistemare, come nella programmazione)
        $scelto = null; $riserva = null; $motivi = []; $errR = '';
        foreach ($cand as $c) { if (isset($gia[$c]) && !isset($presi[$c])) { $scelto = $c; break; } if (isset($presi[$c]) || isset($gia[$c])) continue;
            [$ass, $err] = $perche($c, $ruoli); if ($ass !== '') { $motivi[] = ($stato[$c]['n'] ?? '') . ': ' . $ass; continue; }
            if ($err === '') { $scelto = $c; break; } if (!$riserva) { $riserva = $c; $errR = $err; } $motivi[] = ($stato[$c]['n'] ?? '') . ': ' . $err; }
        if (!$scelto && $riserva) { $scelto = $riserva; $rap[] = ['livello' => 'errore', 'testo' => ($stato[$scelto]['n'] ?? '') . ': ' . $errR . ' (nessuno disponibile senza errori)']; }
        if (!$scelto) { $rap[] = ['livello' => 'errore', 'testo' => "Posto di $nomeT non coperto (" . implode('; ', $motivi) . ')']; continue; }
        $presi[$scelto] = 1; $mappa[$tit] = $scelto; $ins->execute([$sid, $scelto, implode(',', $ruoli), ++$ord]);
        if ($scelto !== $tit) $rap[] = ['livello' => 'avviso', 'testo' => ($stato[$scelto]['n'] ?? '') . " al posto di $nomeT (" . ($motivi[0] ?? '') . ')'];
    }
    $insR = $pdo->prepare('INSERT IGNORE INTO str_prog_risorse (squadra_id, genere, ref_id, dipendente_id, ordine) VALUES (?, ?, ?, ?, ?)');
    foreach ($pdo->query("SELECT r.*, COALESCE(mz.targa, mz.codice, at.codice) nome FROM str_squadre_tipo_risorse r LEFT JOIN mezzi mz ON r.genere = 'mezzo' AND mz.id = r.ref_id LEFT JOIN attrezzature at ON r.genere = 'attrezzatura' AND at.id = r.ref_id WHERE r.squadra_id = $tid ORDER BY r.ordine, r.id")->fetchAll() as $r) {
        if (isset($occR[$r['genere'] . $r['ref_id']])) { $rap[] = ['livello' => 'avviso', 'testo' => $r['nome'] . ' è già in un\'altra squadra: non aggiunto']; continue; }
        if ($r['genere'] === 'mezzo' && !empty($IMP['m' . $r['ref_id']])) $rap[] = ['livello' => 'avviso', 'testo' => $r['nome'] . ' impegnato: ' . $IMP['m' . $r['ref_id']][0]];
        $insR->execute([$sid, $r['genere'], (int)$r['ref_id'], $r['dipendente_id'] ? ($mappa[(int)$r['dipendente_id']] ?? null) : null, ++$ord]);
    }
    sq_toccata($sid, $u['username']);
    return ['rapporto' => $rap, 'persone' => count($presi)];
}
