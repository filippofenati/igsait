<?php
/* v245: giornate storiche provvisorie (dalle contabilità e dai rapportini digitalizzati del server, cartelle CEBO/ADS):
   per ogni rapportino dello storico, le giornate con le voci contabilizzate e le risorse impiegate (persone, mezzi, materiali con ore e costo).
   Servono a «Proponi da storico» (giornate simili e corrispondenze mezzo/persone → voce in economia) e all'IA della programmazione.
   Base provvisoria: si escludono con l'impostazione sto_giornate_attive e si cancellano con stg_svuota quando lo storico del gestionale basta.
   I nomi delle persone non riconosciute non si salvano (solo ore e costo). Allegati: nessuno, solo il percorso della cartella sul server. */

const STG_STOP = ['DEL', 'DELLA', 'DELLE', 'DEI', 'DEGLI', 'CON', 'PER', 'SUL', 'SULLA', 'NEL', 'NELLA', 'DAL', 'DALLA', 'ALLA', 'ALLE', 'AGLI', 'TRA', 'CAR', 'CARR', 'KM', 'NORD', 'SUD', 'EST', 'OVEST',
    'ODL', 'INC', 'ORARIO', 'INIZIO', 'FINE', 'ORE', 'DATA', 'ANCHE', 'PIU', 'NON', 'CHE', 'UNA', 'UNO', 'GLI', 'LE', 'IL', 'LA', 'DI', 'DA', 'IN', 'SU', 'ED', 'ALL', 'DELL', 'NELL', 'SULL'];

function stg_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS sto_cont_giornate (id INT AUTO_INCREMENT PRIMARY KEY, rapportino_id INT NOT NULL, data DATE NULL, turno VARCHAR(10) NOT NULL DEFAULT '', squadra VARCHAR(80) NOT NULL DEFAULT '',
        descrizione VARCHAR(1000) NOT NULL DEFAULT '', fonte VARCHAR(12) NOT NULL, cantiere_project VARCHAR(20) NOT NULL DEFAULT '', percorso VARCHAR(400) NOT NULL DEFAULT '',
        KEY k_stgg_r (rapportino_id), KEY k_stgg_d (data), CONSTRAINT fk_stgg_r FOREIGN KEY (rapportino_id) REFERENCES sto_cont_rapportini(id) ON DELETE CASCADE,
        CONSTRAINT ck_stgg_fonte CHECK (fonte IN ('contabilita', 'rapportino', 'entrambi'))) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS sto_cont_giornate_voci (giornata_id INT NOT NULL, riga SMALLINT NOT NULL, codice VARCHAR(30) NOT NULL, articolo_id INT NULL, quantita DECIMAL(14,3) NOT NULL, prezzo DECIMAL(14,4) NULL,
        PRIMARY KEY (giornata_id, riga), KEY k_stgv_a (articolo_id), CONSTRAINT fk_stgv_g FOREIGN KEY (giornata_id) REFERENCES sto_cont_giornate(id) ON DELETE CASCADE,
        CONSTRAINT fk_stgv_a FOREIGN KEY (articolo_id) REFERENCES articoli(id) ON DELETE SET NULL) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS sto_cont_risorse (giornata_id INT NOT NULL, riga SMALLINT NOT NULL, tipo VARCHAR(10) NOT NULL, dipendente_id INT NULL, mezzo_id INT NULL, descrizione VARCHAR(120) NOT NULL DEFAULT '',
        ore DECIMAL(10,3) NOT NULL, importo DECIMAL(12,2) NULL, PRIMARY KEY (giornata_id, riga), KEY k_stgr_m (mezzo_id), KEY k_stgr_d (dipendente_id),
        CONSTRAINT fk_stgr_g FOREIGN KEY (giornata_id) REFERENCES sto_cont_giornate(id) ON DELETE CASCADE, CONSTRAINT fk_stgr_d FOREIGN KEY (dipendente_id) REFERENCES dipendenti(id) ON DELETE SET NULL,
        CONSTRAINT fk_stgr_m FOREIGN KEY (mezzo_id) REFERENCES mezzi(id) ON DELETE SET NULL, CONSTRAINT ck_stgr_tipo CHECK (tipo IN ('persona', 'mezzo', 'materiale'))) $T");
}
function stg_attive(): bool { return impostazione('sto_giornate_attive', '1') === '1'; }

/** Carica un lotto di rapportini con le giornate (sostituisce quelle già caricate per quei rapportini). Id di dipendenti, mezzi e articoli controllati qui. */
function stg_carica(int $az, array $L): array
{
    $pdo = db(); $n = ['rapportini' => 0, 'giornate' => 0, 'voci' => 0, 'risorse' => 0, 'nonTrovati' => []];
    $esiste = function (string $t, array $ids) use ($pdo) { $ids = array_values(array_unique(array_filter(array_map('intval', $ids)))); if (!$ids) return [];
        return array_flip(array_map('intval', $pdo->query("SELECT id FROM $t WHERE id IN (" . implode(',', $ids) . ')')->fetchAll(PDO::FETCH_COLUMN))); };
    $D = $esiste('dipendenti', array_merge(...array_map(fn($r) => array_column(array_merge(...array_map(fn($g) => (array)$g['risorse'], (array)$r['giornate'])), 'dipendenteId'), $L)));
    $M = $esiste('mezzi', array_merge(...array_map(fn($r) => array_column(array_merge(...array_map(fn($g) => (array)$g['risorse'], (array)$r['giornate'])), 'mezzoId'), $L)));
    $A = $esiste('articoli', array_merge(...array_map(fn($r) => array_column(array_merge(...array_map(fn($g) => (array)$g['voci'], (array)$r['giornate'])), 'articoloId'), $L)));
    $aC = $pdo->prepare('SELECT id FROM articoli WHERE azienda_id = ? AND codice = ? LIMIT 1'); $aCod = [];   // articolo dal codice quando non è indicato (moduli ANAS)
    $rS = $pdo->prepare('SELECT id FROM sto_cont_rapportini WHERE azienda_id = ? AND codice = ? ORDER BY id LIMIT 1');
    $gD = $pdo->prepare('DELETE FROM sto_cont_giornate WHERE rapportino_id = ?');
    $gI = $pdo->prepare('INSERT INTO sto_cont_giornate (rapportino_id, data, turno, squadra, descrizione, fonte, cantiere_project, percorso) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    $vI = $pdo->prepare('INSERT INTO sto_cont_giornate_voci (giornata_id, riga, codice, articolo_id, quantita, prezzo) VALUES (?, ?, ?, ?, ?, ?)');
    $xI = $pdo->prepare('INSERT INTO sto_cont_risorse (giornata_id, riga, tipo, dipendente_id, mezzo_id, descrizione, ore, importo) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    $s = fn($v, $l) => mb_substr(trim(preg_replace('/\s+/u', ' ', (string)$v)), 0, $l);
    $nr = fn($v) => is_numeric($v) ? round((float)$v, 3) : null;
    $pdo->beginTransaction();
    foreach ($L as $R) {
        $rS->execute([$az, $s($R['codice'] ?? '', 20)]); $rid = (int)$rS->fetchColumn();
        if (!$rid) { $n['nonTrovati'][] = (string)($R['codice'] ?? ''); continue; }
        $gD->execute([$rid]); $n['rapportini']++;
        foreach ((array)$R['giornate'] as $g) {
            $d = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($g['data'] ?? '')) ? $g['data'] : null;
            $f = in_array($g['fonte'] ?? '', ['contabilita', 'rapportino', 'entrambi'], true) ? $g['fonte'] : 'contabilita';
            $gI->execute([$rid, $d, $s($g['turno'] ?? '', 10), $s($g['squadra'] ?? '', 80), $s($g['descrizione'] ?? '', 1000), $f, $s($g['cantiereProject'] ?? '', 20), $s($g['percorso'] ?? '', 400)]);
            $gid = (int)$pdo->lastInsertId(); $n['giornate']++; $i = 0;
            foreach ((array)$g['voci'] as $v) { $q = $nr($v['quantita'] ?? null); if ($q === null || abs($q) > 1e9) continue; $a = (int)($v['articoloId'] ?? 0);
                if (!$a && ($c = $s($v['codice'] ?? '', 30)) !== '') { if (!array_key_exists($c, $aCod)) { $aC->execute([$az, $c]); $aCod[$c] = (int)$aC->fetchColumn(); } $a = $aCod[$c]; if ($a) $A[$a] = 1; }
                $vI->execute([$gid, ++$i, $s($v['codice'] ?? '', 30), isset($A[$a]) ? $a : null, $q, $nr($v['prezzo'] ?? null)]); $n['voci']++; }
            $i = 0;
            foreach ((array)$g['risorse'] as $x) { $o = $nr($x['ore'] ?? null); if ($o === null || abs($o) > 1e6) continue; $t = in_array($x['tipo'] ?? '', ['persona', 'mezzo', 'materiale'], true) ? $x['tipo'] : 'mezzo';
                $di = (int)($x['dipendenteId'] ?? 0); $mi = (int)($x['mezzoId'] ?? 0); $imp = $nr($x['importo'] ?? null);
                $xI->execute([$gid, ++$i, $t, $t === 'persona' && isset($D[$di]) ? $di : null, $t === 'mezzo' && isset($M[$mi]) ? $mi : null, $t === 'persona' ? '' : $s($x['descrizione'] ?? '', 120), $o, $imp === null ? null : round($imp, 2)]); $n['risorse']++; }
        }
    }
    $pdo->commit();
    return $n;
}
/** Cancella tutte le giornate provvisorie (quando lo storico del gestionale basta). */
function stg_svuota(int $az): int
{
    return db()->exec("DELETE g FROM sto_cont_giornate g JOIN sto_cont_rapportini r ON r.id = g.rapportino_id WHERE r.azienda_id = $az");
}

/* ---------- confronto tra giornate ---------- */
function stg_norm(string $t): string { $t = strtoupper(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $t) ?: $t); return preg_replace('/[^A-Z0-9 ]/', ' ', $t); }
/** Parole significative di una descrizione (3+ lettere, senza parole vuote e numeri). */
function stg_parole(string $t): array
{
    $o = [];
    foreach (preg_split('/\s+/', stg_norm($t)) as $w) if (strlen($w) >= 4 && !ctype_digit($w) && !in_array($w, STG_STOP, true)) $o[substr($w, 0, 8)] = 1;   // radice di 8 lettere: FRESATURA/FRESATURE
    return $o;
}
/** Segni di riconoscimento di un mezzo o attrezzatura: tipo (35QL, SPAZZATRICE…), marca e modello; senza la targa. */
function stg_segni(string $t): array
{
    $t = stg_norm($t); $o = [];
    $t = preg_replace('/(?<![A-Z0-9])[A-Z]{2}\s?\d{3}\s?[A-Z]{2}(?![A-Z0-9])/', ' ', $t);   // targa
    $t = preg_replace(['/TORRE\s*FARO/', '/PIATTAFORMA AEREA|\bPLE\b/', '/ATTENUATORE[A-Z]*/'], ['TORREFARO', 'PIATTAFORMA', 'ATTENUATORE'], $t);   // stessi nomi scritti in modi diversi
    if (preg_match_all('/(\d{2,3})\s*QL/', $t, $m)) foreach ($m[1] as $q) $o[$q . 'QL'] = 1;
    foreach (preg_split('/\s+/', $t) as $w) if (strlen($w) >= 4 && !ctype_digit($w) && !in_array($w, STG_STOP, true) && !preg_match('/^\d+QL$/', $w)) $o[$w] = 1;
    return $o;
}
function stg_jac(array $a, array $b): float { if (!$a || !$b) return 0.0; $i = count(array_intersect_key($a, $b)); return $i / (count($a) + count($b) - $i); }

/** Giornate storiche (con voci) e il loro profilo: persone, ore, mezzi, parole. Calcolato una volta per richiesta. */
function stg_giornate(int $az): array
{
    static $C = [];
    if (isset($C[$az])) return $C[$az];
    $G = [];
    foreach (db()->query("SELECT g.id, g.data, g.squadra, g.descrizione, r.codice, r.cantiere_id, o.descrizione odl_desc, o.autostrada, o.tipo_lavorazione_id tl, s.tipo_lavorazione_id ktl
        FROM sto_cont_giornate g JOIN sto_cont_rapportini r ON r.id = g.rapportino_id JOIN sto_cont_odl o ON o.id = r.odl_id LEFT JOIN cantieri_strade s ON s.cantiere_id = r.cantiere_id
        WHERE r.azienda_id = $az AND r.stato <> 'Cancellato' AND EXISTS (SELECT 1 FROM sto_cont_giornate_voci v WHERE v.giornata_id = g.id AND v.articolo_id IS NOT NULL)") as $g)
        $G[(int)$g['id']] = ['id' => (int)$g['id'], 'data' => $g['data'], 'squadra' => $g['squadra'], 'codice' => $g['codice'], 'aut' => sto_aut((string)$g['autostrada']), 'tl' => (int)($g['tl'] ?: $g['ktl']),
            'parole' => stg_parole($g['descrizione'] . ' ' . $g['odl_desc']), 'np' => 0, 'ore' => 0.0, 'mezzi' => [], 'mid' => [], 'segni' => [], 'voci' => [], 'risorse' => []];
    if ($G) {
        foreach (db()->query("SELECT x.giornata_id g, x.tipo, x.mezzo_id, x.descrizione, x.ore, mz.tipo mt, mz.descrizione md FROM sto_cont_risorse x JOIN sto_cont_giornate g ON g.id = x.giornata_id
            JOIN sto_cont_rapportini r ON r.id = g.rapportino_id LEFT JOIN mezzi mz ON mz.id = x.mezzo_id WHERE r.azienda_id = $az AND x.tipo <> 'materiale'") as $x) {
            if (!isset($G[(int)$x['g']])) continue; $g = &$G[(int)$x['g']];
            if ($x['tipo'] === 'persona') { $g['np']++; $g['ore'] += (float)$x['ore']; $g['risorse'][] = ['persona', null, [], (float)$x['ore']]; }
            else { $sg = stg_segni($x['descrizione'] . ' ' . $x['mt'] . ' ' . $x['md']); $g['segni'] += $sg; if ($x['mezzo_id']) $g['mid'][(int)$x['mezzo_id']] = 1;
                $g['risorse'][] = ['mezzo', $x['mezzo_id'] ? (int)$x['mezzo_id'] : null, $sg, (float)$x['ore']]; }
            unset($g);
        }
        foreach (db()->query("SELECT v.giornata_id g, v.articolo_id a, v.quantita q, v.prezzo p FROM sto_cont_giornate_voci v JOIN sto_cont_giornate g ON g.id = v.giornata_id JOIN sto_cont_rapportini r ON r.id = g.rapportino_id
            WHERE r.azienda_id = $az AND v.articolo_id IS NOT NULL") as $v)
            if (isset($G[(int)$v['g']])) $G[(int)$v['g']]['voci'][] = [(int)$v['a'], (float)$v['q'], $v['p'] === null ? null : (float)$v['p']];
    }
    // v247: anche le contabilità validate del gestionale (giorno del cantiere): pesano di più e, col tempo, sostituiscono la base provvisoria
    foreach (db()->query("SELECT g.id, g.cantiere_id, g.data, k.codice, k.descrizione, k.autostrada_id, s.tipo_lavorazione_id tl, a.codice aut FROM str_cont_giorni g JOIN v_cantieri_strade k ON k.id = g.cantiere_id
        LEFT JOIN cantieri_strade s ON s.cantiere_id = g.cantiere_id LEFT JOIN str_autostrade a ON a.id = k.autostrada_id WHERE g.azienda_id = $az") as $x) {
        $gid = -(int)$x['id']; $kid = (int)$x['cantiere_id']; $d = db()->quote($x['data']);
        $V = []; foreach (db()->query("SELECT voce_id, quantita, prezzo FROM str_contabilita WHERE cantiere_id = $kid AND data = $d") as $v) $V[] = [(int)$v['voce_id'], (float)$v['quantita'], (float)$v['prezzo']];
        if (!$V) continue;
        $Pg = stg_profilo_giorno(['id' => $kid, 'descrizione' => $x['descrizione']], $x['data']); $R = []; $segni = []; $mid = [];
        foreach ($Pg['mezzi'] as $m) { $R[] = ['mezzo', $m['mid'], $m['segni'], (float)$m['ore']]; $segni += $m['segni']; if ($m['mid']) $mid[$m['mid']] = 1; }
        if ($Pg['ore'] > 0) $R[] = ['persona', null, [], (float)$Pg['ore']];
        $G[$gid] = ['id' => $gid, 'data' => $x['data'], 'squadra' => 'gestionale', 'codice' => 'cantiere ' . $x['codice'], 'aut' => sto_aut((string)$x['aut']), 'tl' => (int)$x['tl'], 'gestionale' => 1,
            'parole' => $Pg['parole'], 'np' => $Pg['np'], 'ore' => $Pg['ore'], 'mezzi' => [], 'mid' => $mid, 'segni' => $segni, 'voci' => $V, 'risorse' => $R];
    }
    if (!stg_attive()) $G = array_filter($G, fn($g) => !empty($g['gestionale']));   // giornate provvisorie escluse: restano quelle del gestionale
    return $C[$az] = $G;
}

/**
 * Corrispondenze imparate dallo storico: una voce oraria contabilizzata con le stesse ore di un mezzo della giornata (o delle persone),
 * per segno del mezzo (35QL, SPAZZATRICE…) o per mezzo preciso. [segno => [articolo => volte]], [segno => volte in cui il segno compare].
 */
function stg_corrispondenze(int $az): array
{
    static $C = [];
    if (isset($C[$az])) return $C[$az];
    $orarie = array_flip(array_map('intval', db()->query("SELECT id FROM articoli WHERE azienda_id = $az AND UPPER(TRIM(um)) IN ('H', 'ORE', 'ORA', 'HH', '€/H')")->fetchAll(PDO::FETCH_COLUMN)));
    $vs = []; $tot = []; $rap = [];
    foreach (stg_giornate($az) as $g) {
        foreach (stg_ore_chiavi($g['risorse']) as $c => $ore) {
            if ($ore <= 0) continue; $tot[$c] = ($tot[$c] ?? 0) + 1;
            foreach ($g['voci'] as [$a, $q]) if (isset($orarie[$a]) && $q > 0) { $vs[$c][$a] = ($vs[$c][$a] ?? 0) + 1; $rap[$c][$a][] = $q / $ore; }
        }
    }
    // per ogni voce oraria la chiave più specifica (quella che più alza la probabilità della voce), purché la voce ci sia in almeno metà
    // delle giornate con quella chiave, in almeno 10 casi, e di solito con le stesse ore (mediana del rapporto tra 0,9 e 1,1)
    $N = count(stg_giornate($az)) ?: 1; $na = []; foreach (stg_giornate($az) as $g) foreach (array_unique(array_column($g['voci'], 0)) as $a) if (isset($orarie[$a])) $na[$a] = ($na[$a] ?? 0) + 1;
    $M = [];
    foreach ($vs as $c => $X) foreach ($X as $a => $n) {
        $t = $tot[$c]; if ($n < 10 || $n / $t < 0.5) continue;
        $v = $rap[$c][$a]; sort($v); $m = count($v); $med = $m % 2 ? $v[intdiv($m, 2)] : ($v[$m / 2 - 1] + $v[$m / 2]) / 2; if ($med < 0.9 || $med > 1.1) continue;
        $lift = ($n / $t) / ($na[$a] / $N); if ($lift < 1.2) continue;   // la chiave deve dire qualcosa in più della frequenza della voce
        $M[$a][$c] = [$n, $t, $lift];
    }
    return $C[$az] = $M;
}
/** Ore per chiave di una giornata: per segno (somma dei mezzi con quel segno), per mezzo preciso (#id) e delle persone (@PERSONE). */
function stg_ore_chiavi(array $risorse): array
{
    $H = [];
    foreach ($risorse as [$t, $mid, $sg, $ore]) {
        if ($t === 'persona') { $H['@PERSONE'] = ($H['@PERSONE'] ?? 0) + $ore; continue; }
        foreach (array_keys($sg) as $c) $H[$c] = ($H[$c] ?? 0) + $ore;
        if ($mid) $H['#' . $mid] = ($H['#' . $mid] ?? 0) + $ore;
    }
    return $H;
}

/** Profilo del giorno su un cantiere: risorse delle prestazioni (persone, ore, mezzi e attrezzature con le ore) e descrizioni. */
function stg_profilo_giorno(array $k, string $data): array
{
    $P = ['np' => 0, 'ore' => 0.0, 'mezzi' => [], 'parole' => stg_parole(($k['descrizione_lunga'] ?? '') . ' ' . ($k['descrizione'] ?? ''))];
    $st = db()->prepare("SELECT r.tipo, r.dipendente_id, r.mezzo_id, r.attrezzatura_id, r.quantita, p.descrizione pd, mz.tipo mt, mz.descrizione md, mz.targa, at.tipo att, at.descrizione atd
        FROM v_str_prest_righe r JOIN v_str_prestazioni p ON p.id = r.prestazione_id LEFT JOIN mezzi mz ON mz.id = r.mezzo_id LEFT JOIN attrezzature at ON at.id = r.attrezzatura_id
        WHERE p.cantiere_id = ? AND p.data = ? AND r.tipo IN ('personale', 'mezzo', 'attrezzatura')");
    $st->execute([(int)$k['id'], $data]); $pers = [];
    foreach ($st as $r) {
        $P['parole'] += stg_parole((string)$r['pd']);
        if ($r['tipo'] === 'personale') { $pers[(int)$r['dipendente_id']] = 1; $P['ore'] += (float)$r['quantita']; continue; }
        $id = $r['tipo'] === 'mezzo' ? 'm' . $r['mezzo_id'] : 'a' . $r['attrezzatura_id'];
        $nome = $r['tipo'] === 'mezzo' ? trim($r['targa'] . ' ' . $r['md']) : (string)$r['atd'];
        $P['mezzi'][$id] ??= ['nome' => $nome, 'mid' => $r['tipo'] === 'mezzo' ? (int)$r['mezzo_id'] : null, 'segni' => stg_segni($r['tipo'] === 'mezzo' ? $r['mt'] . ' ' . $r['md'] : $r['att'] . ' ' . $r['atd']), 'ore' => 0.0];
        $P['mezzi'][$id]['ore'] += (float)$r['quantita'];
    }
    $P['np'] = count($pers);
    return $P;
}
/** Profilo di una squadra programmata: persone, mezzi e attrezzature con le ore dell'orario, lavori programmati. */
function stg_profilo_squadra(array $s, array $k): array
{
    $ore = function_exists('ob_ore') ? (float)ob_ore($s)[0] : 8.0; $sid = (int)$s['id'];   // v309: ob_ore restituisce [ore, fonte]
    $np = (int)db()->query("SELECT COUNT(*) FROM str_prog_membri WHERE squadra_id = $sid")->fetchColumn();
    $P = ['np' => $np, 'ore' => $np * $ore, 'mezzi' => [], 'parole' => stg_parole(($s['descrizione'] ?? '') . ' ' . ($k['descrizione_lunga'] ?? '') . ' ' . ($k['descrizione'] ?? ''))];
    foreach (db()->query("SELECT x.genere, x.ref_id, mz.tipo mt, mz.descrizione md, mz.targa, at.tipo att, at.descrizione atd FROM str_prog_risorse x LEFT JOIN mezzi mz ON x.genere = 'mezzo' AND mz.id = x.ref_id
        LEFT JOIN attrezzature at ON x.genere = 'attrezzatura' AND at.id = x.ref_id WHERE x.squadra_id = $sid") as $r) {
        $m = $r['genere'] === 'mezzo';
        $P['mezzi'][($m ? 'm' : 'a') . $r['ref_id']] = ['nome' => $m ? trim($r['targa'] . ' ' . $r['md']) : (string)$r['atd'], 'mid' => $m ? (int)$r['ref_id'] : null,
            'segni' => stg_segni($m ? $r['mt'] . ' ' . $r['md'] : $r['att'] . ' ' . $r['atd']), 'ore' => $ore];
    }
    return $P;
}

/**
 * Proposta dalle giornate storiche: le giornate più simili (tipo di lavorazione, autostrada, mezzi, persone, parole dei lavori) e le loro voci;
 * per le voci orarie, le corrispondenze imparate con le ore dei mezzi e delle persone del giorno (quantità dai dati del giorno, non stimate).
 */
function stg_proposta(array $k, array $P, int $max = 15): array
{
    $az = (int)$k['azienda_id']; $G = stg_giornate($az);
    if (!$G) return ['giornate' => 0, 'simili' => [], 'articoli' => []];
    $tl = (int)($k['tipo_lavorazione_id'] ?? 0); $aut = !empty($k['autostrada_id']) ? sto_aut((string)db()->query('SELECT codice FROM str_autostrade WHERE id = ' . (int)$k['autostrada_id'])->fetchColumn()) : '';
    $segni = []; $mid = []; foreach ($P['mezzi'] as $m) { $segni += $m['segni']; if ($m['mid']) $mid[$m['mid']] = 1; }
    $S = [];
    foreach ($G as $g) {
        $sc = ($tl && $g['tl'] === $tl ? 3 : 0) + ($aut !== '' && $g['aut'] === $aut ? 1 : 0) + 4 * stg_jac($segni, $g['segni']) + 2 * stg_jac($mid, $g['mid'])
            + ($P['np'] || $g['np'] ? 1.5 * (1 - abs($P['np'] - $g['np']) / max($P['np'], $g['np'], 1)) : 0) + 3 * stg_jac($P['parole'], $g['parole']) + (empty($g['gestionale']) ? 0 : 1);
        if ($sc >= 2) $S[$g['id']] = $sc;
    }
    arsort($S); $S = array_slice($S, 0, $max, true);
    $A = [];
    foreach ($S as $gid => $sc) foreach ($G[$gid]['voci'] as [$a, $q, $p]) {
        $x = &$A[$a]; $x ??= ['peso' => 0.0, 'giornate' => [], 'q' => [], 'p' => []];
        if (!isset($x['giornate'][$gid])) { $x['peso'] += $sc; $x['giornate'][$gid] = 1; }
        $x['q'][] = $q; if ($p) $x['p'][(string)$p] = ($x['p'][(string)$p] ?? 0) + 1; unset($x);
    }
    // corrispondenze con le ore di oggi: per ogni voce la chiave più affidabile (almeno 5 casi e metà delle volte); quantità = ore di oggi di quella chiave
    $M = stg_corrispondenze($az); $C = [];
    $R = []; foreach ($P['mezzi'] as $m) $R[] = ['mezzo', $m['mid'], $m['segni'], (float)$m['ore']];
    if ($P['ore'] > 0) $R[] = ['persona', null, [], (float)$P['ore']];
    $H = stg_ore_chiavi($R); $nomi = [];
    foreach ($P['mezzi'] as $m) { foreach (array_keys($m['segni']) as $c) $nomi[$c][] = $m['nome']; if ($m['mid']) $nomi['#' . $m['mid']][] = $m['nome']; }
    $nomi['@PERSONE'] = ['persone'];
    $h = fn($x) => rtrim(rtrim(number_format($x, 2, ',', ''), '0'), ',');
    foreach ($M as $a => $K) {
        $b = null; foreach ($K as $c => $x) if (($H[$c] ?? 0) > 0 && (!$b || $x[2] > $K[$b][2])) $b = $c;   // tra le chiavi di oggi, la più specifica
        if ($b === null) continue; $c = $b; [$n, $t] = $K[$c];
        $C[$a] = ['quantita' => round($H[$c], 2), 'motivi' => [implode(', ', array_unique($nomi[$c])) . ': oggi ' . $h($H[$c]) . ' h; nello storico questa voce c\'è in ' . round(100 * $n / $t) . "% delle $t giornate con " . ($c[0] === '#' ? 'questo mezzo' : ($c === '@PERSONE' ? 'persone' : "«{$c}»")) . ', di solito con le stesse ore']];
    }
    $ids = array_unique(array_merge(array_keys($A), array_keys($C)));
    $INFO = $ids ? db()->query('SELECT id, codice, descrizione, descrizione_estesa, um FROM articoli WHERE id IN (' . implode(',', $ids) . ')')->fetchAll(PDO::FETCH_UNIQUE) : [];
    $l = str_listino_cantiere($k); $LP = [];
    if ($l && $ids) foreach (db()->query('SELECT articolo_id, prezzo FROM listino_righe WHERE listino_id = ' . (int)$l['id'] . ' AND articolo_id IN (' . implode(',', $ids) . ')') as $x) $LP[(int)$x['articolo_id']] = (float)$x['prezzo'];
    $n = max(1, count($S)); $out = [];
    foreach ($ids as $a) {
        $i = $INFO[$a] ?? null; if (!$i) continue; $x = $A[$a] ?? null; $c = $C[$a] ?? null;
        $q = null; if ($x) { $v = $x['q']; sort($v); $m = count($v); $q = $m % 2 ? $v[intdiv($m, 2)] : ($v[$m / 2 - 1] + $v[$m / 2]) / 2; }
        $p = $x && $x['p'] ? (arsort($x['p']) ? (float)array_key_first($x['p']) : null) : null;
        $casi = $x ? array_map(fn($gid) => $G[$gid]['codice'] . ($G[$gid]['data'] ? ' del ' . date('d/m/Y', strtotime($G[$gid]['data'])) : ''), array_slice(array_keys($x['giornate']), 0, 3)) : [];
        $out[] = ['articoloId' => (int)$a, 'codice' => $i['codice'], 'descrizione' => $i['descrizione_estesa'] ?: $i['descrizione'], 'um' => $i['um'],
            'quantita' => round($c ? $c['quantita'] : ($q ?? 0), 3), 'daOre' => $c ? 1 : 0, 'motivo' => $c ? 'Ore di oggi: ' . implode('; ', $c['motivi']) : '',
            'rapportini' => $x ? count($x['giornate']) : 0, 'percentuale' => $x ? round(100 * count($x['giornate']) / $n, 1) : 0, 'casi' => $casi,
            'peso' => ($c ? 1000 : 0) + ($x['peso'] ?? 0), 'prezzoStorico' => $p, 'prezzoListino' => $LP[$a] ?? null];
    }
    usort($out, fn($a, $b) => $b['peso'] <=> $a['peso']);
    $sim = array_map(fn($gid, $sc) => ['codice' => $G[$gid]['codice'], 'data' => $G[$gid]['data'], 'squadra' => $G[$gid]['squadra'], 'persone' => $G[$gid]['np'], 'punteggio' => round($sc, 2)], array_keys($S), $S);
    return ['giornate' => count($G), 'simili' => $sim, 'articoli' => array_slice($out, 0, 40), 'listino' => $l ? $l['codice'] : null,
        'profilo' => ['persone' => $P['np'], 'ore' => round($P['ore'], 2), 'mezzi' => array_values(array_map(fn($m) => $m['nome'] . ' (' . round($m['ore'], 2) . ' h)', $P['mezzi']))]];
}

/** Giornate di un rapportino dello storico (scheda del rapportino). */
function stg_rapportino(int $rid): array
{
    $G = db()->query("SELECT * FROM sto_cont_giornate WHERE rapportino_id = $rid ORDER BY data, id")->fetchAll(); if (!$G) return [];
    $ids = implode(',', array_column($G, 'id')); $V = []; $X = [];
    foreach (db()->query("SELECT v.*, a.descrizione ad FROM sto_cont_giornate_voci v LEFT JOIN articoli a ON a.id = v.articolo_id WHERE v.giornata_id IN ($ids) ORDER BY v.riga") as $v) $V[(int)$v['giornata_id']][] = $v;
    foreach (db()->query("SELECT x.*, CONCAT(d.cognome, ' ', d.nome) dn, mz.targa, mz.descrizione md FROM sto_cont_risorse x LEFT JOIN dipendenti d ON d.id = x.dipendente_id LEFT JOIN mezzi mz ON mz.id = x.mezzo_id
        WHERE x.giornata_id IN ($ids) ORDER BY x.riga") as $x) $X[(int)$x['giornata_id']][] = $x;
    return array_map(fn($g) => ['data' => $g['data'] ?? '', 'turno' => $g['turno'], 'squadra' => $g['squadra'], 'descrizione' => $g['descrizione'], 'fonte' => $g['fonte'], 'percorso' => $g['percorso'],
        'voci' => array_map(fn($v) => ['codice' => $v['codice'], 'descrizione' => (string)($v['ad'] ?? ''), 'trovata' => $v['articolo_id'] ? 1 : 0, 'quantita' => (float)$v['quantita'], 'prezzo' => $v['prezzo'] === null ? null : (float)$v['prezzo']], $V[(int)$g['id']] ?? []),
        'risorse' => array_map(fn($x) => ['tipo' => $x['tipo'], 'nome' => $x['tipo'] === 'persona' ? ($x['dn'] ?: 'persona non in anagrafica') : ($x['mezzo_id'] ? trim($x['targa'] . ' ' . $x['md']) : $x['descrizione']),
            'ore' => (float)$x['ore'], 'importo' => $x['importo'] === null ? null : (float)$x['importo']], $X[(int)$g['id']] ?? [])], $G);
}
