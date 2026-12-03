<?php
/**
 * Importazioni («corse») dalla copia di Project (prj_rec) nelle anagrafiche del programma.
 * Ogni corsa è di prova (calcola nuovi, aggiornati, scarti senza scrivere) o definitiva (scrive); il rapporto riga per riga resta archiviato.
 * Regole (Filippo, 03/12/2026): finché si usa Project vince Project sui dati amministrativi; il codice Project è la chiave.
 * Cantieri: 1° livello = accordo quadro, 2° = attuativo, 3° = ODL, 4° = cantiere (codice di 12 cifre, 3 per livello);
 * i codici con lettere (ZPM, GEN, MAG…) sono centri di costo a parte.
 */
declare(strict_types=1);

const PRJI_ARCHIVI = [
    'cdc' => ['Accordi quadro, attuativi, ODL e cantieri', 'cdcedili: 1° livello accordo quadro, 2° attuativo, 3° ODL, 4° cantiere (codici di 12 cifre)'],
    'centri' => ['Centri di costo', 'cdcedili: codici con lettere (parco mezzi, generali, magazzino, immobili, officina…)'],
];
const PRJI_AZIONI = ['nuovo' => 'Nuovo', 'aggiorna' => 'Da aggiornare', 'scarto' => 'Scartato', 'uguale' => 'Uguale'];

function prji_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS prj_corse (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, archivio VARCHAR(30) NOT NULL, tipo VARCHAR(12) NOT NULL, creato DATETIME NOT NULL, creato_da VARCHAR(60) NOT NULL DEFAULT '',
        durata DECIMAL(8,1) NULL, riepilogo TEXT NULL, esito VARCHAR(20) NOT NULL DEFAULT 'ok', messaggio VARCHAR(1000) NOT NULL DEFAULT '', KEY k_prjc (archivio, creato)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS prj_corse_righe (id INT AUTO_INCREMENT PRIMARY KEY, corsa_id INT NOT NULL, oggetto VARCHAR(20) NOT NULL, codice VARCHAR(40) NOT NULL, descrizione VARCHAR(255) NOT NULL DEFAULT '',
        azione VARCHAR(12) NOT NULL, dettaglio TEXT NULL, motivo VARCHAR(500) NOT NULL DEFAULT '', KEY k_prjcr (corsa_id, azione), CONSTRAINT fk_prjcr FOREIGN KEY (corsa_id) REFERENCES prj_corse(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS centri_costo (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, codice VARCHAR(20) NOT NULL, descrizione VARCHAR(255) NOT NULL DEFAULT '', livello TINYINT NOT NULL DEFAULT 1,
        padre_id INT NULL, gruppo VARCHAR(10) NOT NULL DEFAULT '', attivo TINYINT(1) NOT NULL DEFAULT 1, note TEXT NULL, aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
        UNIQUE KEY u_cc (azienda_id, codice), KEY k_cc_padre (padre_id), CONSTRAINT fk_cc_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_cc_padre FOREIGN KEY (padre_id) REFERENCES centri_costo(id) ON DELETE SET NULL) $T");
}
/** Righe vive di una tabella della copia di Project. */
function prji_righe(string $tab): array
{
    $st = db()->prepare('SELECT dati FROM prj_rec WHERE tabella = ? AND eliminato IS NULL'); $st->execute([$tab]);
    return array_map(fn($r) => json_decode($r['dati'], true) ?: [], $st->fetchAll());
}
function prji_t($v): string { return trim(preg_replace('/\s+/', ' ', (string)($v ?? ''))); }
function prji_data($v): ?string { $v = substr((string)($v ?? ''), 0, 10); return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && $v > '1901-01-01' ? $v : null; }
/** Livello del codice di Project (12 caratteri, 3 per livello): 1…4. */
function prji_livello(string $c): int { return substr($c, 9) !== '000' ? 4 : (substr($c, 6, 3) !== '000' ? 3 : (substr($c, 3, 3) !== '000' ? 2 : 1)); }

/** Committente del programma dal codice cliente di Project (C00002…): codice annotato, partita IVA univoca, ragione sociale. */
function prji_committenti(int $az): array
{
    $M = []; $piva = []; $nome = [];
    foreach (db()->query("SELECT id, ragione_sociale, partita_iva, note FROM clienti WHERE azienda_id = $az") as $c) {
        if (preg_match('/Codice nel gestionale:\s*(C\d+)/', (string)$c['note'], $m)) $M[$m[1]] = (int)$c['id'];
        if ($c['partita_iva']) $piva[$c['partita_iva']][] = (int)$c['id'];
        $nome[mb_strtolower(prji_t($c['ragione_sociale']))] = (int)$c['id'];
    }
    foreach (prji_righe('anagrafe') as $a) { $k = $a['CODICE'] ?? ''; if ($k === '' || isset($M[$k]) || $k[0] !== 'C') continue;
        $p = preg_replace('/\D/', '', (string)($a['PARTIVA'] ?? ''));
        if ($p !== '' && count($piva[$p] ?? []) === 1) $M[$k] = $piva[$p][0];
        elseif (isset($nome[mb_strtolower(prji_t($a['DESCRIZION'] ?? ''))])) $M[$k] = $nome[mb_strtolower(prji_t($a['DESCRIZION'] ?? ''))]; }
    $N = []; foreach (prji_righe('anagrafe') as $a) $N[$a['CODICE'] ?? ''] = prji_t($a['DESCRIZION'] ?? '');
    return [$M, $N];
}

/**
 * Corsa dei cantieri: accordi quadro, attuativi, ODL e cantieri. Esistenti: descrizione, CIG, importo, date, stato e collegamenti come in Project
 * (il committente resta quello del programma: nel programma le strutture territoriali ANAS sono committenti a parte). Nuovi: committente dal cliente di Project.
 */
function prji_cdc(int $az, bool $scrivi, string $chi, callable $riga): array
{
    $pdo = db(); [$COM, $NOMI] = prji_committenti($az);
    $P = [1 => [], 2 => [], 3 => [], 4 => []];
    foreach (prji_righe('cdcedili') as $d) { $c = (string)($d['CODICE'] ?? ''); if (preg_match('/^\d{12}$/', $c)) $P[prji_livello($c)][$c] = $d; }
    foreach ($P as &$x) ksort($x, SORT_STRING); unset($x);
    // nel programma lo stesso codice può esserci più volte, con committenti diversi (es. strutture territoriali ANAS, punti vendita): si tengono tutti
    $G = []; $COD = []; foreach (STR_TABELLE as $tp => $tab) foreach ($pdo->query("SELECT * FROM $tab WHERE azienda_id = $az ORDER BY id") as $r) { $G[$tp][(string)$r['codice']][] = $r; $COD[$tp][(int)$r['id']] = (string)$r['codice']; }
    $K = []; foreach ($pdo->query("SELECT * FROM v_cantieri_strade WHERE azienda_id = $az") as $r) $K[(string)$r['codice']] = $r;
    $n = ['nuovo' => 0, 'aggiorna' => 0, 'uguale' => 0, 'scarto' => 0]; $ID = ['aq' => [], 'att' => [], 'odl' => []];
    foreach (['aq', 'att', 'odl'] as $tp) foreach ($G[$tp] ?? [] as $c => $L) foreach ($L as $r) $ID[$tp][(string)$c][] = ['id' => (int)$r['id'], 'com' => (int)$r['committente_id']];
    $TP = [1 => 'aq', 2 => 'att', 3 => 'odl']; $PADRE = [2 => 'aq', 3 => 'att']; $CPADRE = [2 => 'aq_id', 3 => 'att_id'];
    $padreCod = fn(string $c, int $l) => $l === 2 ? substr($c, 0, 3) . '000000000' : ($l === 3 ? substr($c, 0, 6) . '000000' : substr($c, 0, 9) . '000');
    $scegli = fn(array $L, ?int $com) => array_values(array_filter($L, fn($x) => $com && $x['com'] === $com))[0] ?? $L[0];   // stesso committente, se c'è
    foreach ([1, 2, 3] as $l) { $tp = $TP[$l]; $tab = STR_TABELLE[$tp];
        foreach ($P[$l] as $c => $d) { $c = (string)$c;
            $desc = mb_substr(prji_t($d['DESCRIZION'] ?? '') ?: $c, 0, 255);
            $v = ['descrizione' => $desc, 'cig' => mb_substr(prji_t($d['CIG'] ?? ''), 0, 20) ?: null, 'importo' => (float)($d['IMPORTOCON'] ?? 0) > 0 ? round((float)$d['IMPORTOCON'], 2) : null,
                'data_inizio' => prji_data($d['DATINILAV'] ?? null), 'data_scadenza' => prji_data($d['DATFINLAV'] ?? null)];
            $chiuso = (int)($d['STATOCDC'] ?? 1) === 3;
            $pc = $l > 1 ? $padreCod($c, $l) : null; $PL = $pc ? ($ID[$PADRE[$l]][$pc] ?? []) : [];
            if ($l > 1 && !$PL) { $n['scarto']++; $riga($tp, $c, $desc, 'scarto', null, "il livello superiore $pc è stato scartato o non c'è in Project"); continue; }
            if (!empty($G[$tp][$c])) {
                foreach ($G[$tp][$c] as $g) {
                    $w = $v; $w['stato'] = $chiuso ? 'concluso' : ($g['stato'] === 'concluso' ? 'attivo' : null);
                    if ($l > 1 && ($COD[$PADRE[$l]][(int)$g[$CPADRE[$l]]] ?? null) !== $pc) $w[$CPADRE[$l]] = $scegli($PL, (int)$g['committente_id'])['id'];   // collegamento al livello superiore sbagliato o mancante
                    $D = []; foreach ($w as $k => $x) { if ($x === null) continue; $p = $g[$k] ?? null;
                        if (is_numeric($x) && is_numeric($p) ? abs((float)$x - (float)$p) > 0.004 : (string)$x !== (string)$p) $D[$k] = [$p, $x]; }
                    if (!$D) { $n['uguale']++; continue; }
                    $n['aggiorna']++; $riga($tp, $c, $desc, 'aggiorna', $D, count($G[$tp][$c]) > 1 ? 'codice presente ' . count($G[$tp][$c]) . ' volte nel programma (committenti diversi)' : '');
                    if ($scrivi) $pdo->prepare("UPDATE $tab SET " . implode(', ', array_map(fn($k) => "$k = ?", array_keys($D))) . ', aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')
                        ->execute(array_merge(array_column($D, 1), [$chi, $g['id']]));
                }
                continue;
            }
            $cp = $COM[$d['CLIENTE'] ?? ''] ?? null; $padre = $PL ? $scegli($PL, $cp) : null; $com = $padre['com'] ?? $cp;
            if (!$com) { $cl = prji_t($d['CLIENTE'] ?? ''); $n['scarto']++;
                $riga($tp, $c, $desc, 'scarto', null, isset($NOMI[$cl]) ? "committente $cl «{$NOMI[$cl]}» non ancora nel programma (arriva con l'importazione dei clienti)" : 'in Project non è indicato il cliente (campo cliente vuoto o incompleto: «' . $cl . '»)'); continue; }
            if ($chiuso) $v['stato'] = 'concluso';
            $n['nuovo']++; $riga($tp, $c, $desc, 'nuovo', array_filter($v, fn($x) => $x !== null), '');
            $id = 0;
            if ($scrivi) { $cols = array_filter($v, fn($x) => $x !== null) + ['azienda_id' => $az, 'committente_id' => $com, 'codice' => $c, 'aggiornato' => gmdate('Y-m-d H:i:s'), 'aggiornato_da' => $chi];
                if ($padre) $cols[$CPADRE[$l]] = $padre['id'];
                $pdo->prepare("INSERT INTO $tab (" . implode(', ', array_keys($cols)) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')')->execute(array_values($cols)); $id = (int)$pdo->lastInsertId(); $COD[$tp][$id] = $c; }
            $ID[$tp][$c][] = ['id' => $id, 'com' => $com];   // in prova l'id è 0: i figli risultano comunque «nuovi»
        } }
    foreach ($P[4] as $c => $d) { $c = (string)$c;
        $desc = mb_substr(prji_t($d['DESCRIZION'] ?? '') ?: $c, 0, 255);
        $oc = $padreCod($c, 4); $OL = $ID['odl'][$oc] ?? [];
        if (!$OL) { $n['scarto']++; $riga('cantiere', $c, $desc, 'scarto', null, "manca l'ODL $oc (scartato o assente in Project)"); continue; }
        $g = $K[$c] ?? null; $cp = $g ? (int)$g['cliente_id'] : ($COM[$d['CLIENTE'] ?? ''] ?? null);
        $odl = ($g && ($COD['odl'][(int)$g['odl_id']] ?? null) === $oc) ? ['id' => (int)$g['odl_id'], 'com' => $cp] : $scegli($OL, $cp);
        $atl = $ID['att'][substr($c, 0, 6) . '000000'] ?? []; $aql = $ID['aq'][substr($c, 0, 3) . '000000000'] ?? [];
        $att = ($g && ($COD['att'][(int)$g['att_id']] ?? null) === substr($c, 0, 6) . '000000') ? (int)$g['att_id'] : ($atl ? $scegli($atl, $odl['com'])['id'] : null);
        $aq = ($g && ($COD['aq'][(int)$g['aq_id']] ?? null) === substr($c, 0, 3) . '000000000') ? (int)$g['aq_id'] : ($aql ? $scegli($aql, $odl['com'])['id'] : null);
        $v = ['descrizione' => $desc, 'codice_project' => $c, 'attivo' => (int)($d['STATOCDC'] ?? 1) === 3 ? 0 : 1, 'aq_id' => $aq, 'att_id' => $att, 'odl_id' => $odl['id']];
        if ($g) {
            $D = []; foreach ($v as $k => $x) { $p = $g[$k] ?? null; if ((string)$x !== (string)$p) $D[$k] = [$p, $x]; }
            if (!empty($d['LAT']) && !empty($d['LONG']) && $g['latitudine'] === null) { $D['latitudine'] = [null, (float)$d['LAT']]; $D['longitudine'] = [null, (float)$d['LONG']]; }   // coordinate solo se mancano
            if (!$D) { $n['uguale']++; continue; }
            $n['aggiorna']++; $riga('cantiere', $c, $desc, 'aggiorna', $D, '');
            if ($scrivi) cant_scrivi((int)$g['id'], array_map(fn($x) => $x[1], $D), 'strade', $az, $chi);
            continue;
        }
        $com = $odl['com'] ?: $cp;
        $n['nuovo']++; $riga('cantiere', $c, $desc, 'nuovo', ['descrizione' => $desc, 'attivo' => $v['attivo']], '');
        if ($scrivi) cant_scrivi(0, ['azienda_id' => $az, 'codice' => $c, 'cliente_id' => $com] + $v + (!empty($d['LAT']) && !empty($d['LONG']) ? ['latitudine' => (float)$d['LAT'], 'longitudine' => (float)$d['LONG']] : []), 'strade', $az, $chi);
    }
    return $n;
}
/** Corsa dei centri di costo (codici con lettere di cdcedili): albero per livelli, gruppo = prime 3 lettere. */
function prji_centri(int $az, bool $scrivi, string $chi, callable $riga): array
{
    $pdo = db(); $n = ['nuovo' => 0, 'aggiorna' => 0, 'uguale' => 0, 'scarto' => 0];
    $P = []; foreach (prji_righe('cdcedili') as $d) { $c = (string)($d['CODICE'] ?? ''); if ($c !== '' && !preg_match('/^\d{12}$/', $c)) $P[$c] = $d; }
    ksort($P, SORT_STRING);
    $G = []; foreach ($pdo->query("SELECT * FROM centri_costo WHERE azienda_id = $az") as $r) $G[$r['codice']] = $r;
    $padre = function (string $c) use ($P): ?string { if (strlen($c) !== 12) return null; $l = prji_livello($c); if ($l === 1) return null;
        $p = $l === 4 ? substr($c, 0, 9) . '000' : ($l === 3 ? substr($c, 0, 6) . '000000' : substr($c, 0, 3) . '000000000'); return isset($P[$p]) ? $p : null; };
    foreach ($P as $c => $d) { $c = (string)$c;
        $desc = mb_substr(prji_t($d['DESCRIZION'] ?? '') ?: $c, 0, 255); $pc = $padre($c);
        $v = ['descrizione' => $desc, 'livello' => strlen($c) === 12 ? prji_livello($c) : 1, 'gruppo' => substr($c, 0, 3), 'attivo' => (int)($d['STATOCDC'] ?? 1) === 3 ? 0 : 1, 'note' => prji_t($d['NOTE'] ?? '') ?: null];
        $g = $G[$c] ?? null;
        if ($g) { $D = []; foreach ($v as $k => $x) if ((string)$x !== (string)$g[$k]) $D[$k] = [$g[$k], $x];
            if (!$D) { $n['uguale']++; continue; }
            $n['aggiorna']++; $riga('centro', $c, $desc, 'aggiorna', $D, '');
            if ($scrivi) $pdo->prepare('UPDATE centri_costo SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($D))) . ', aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute(array_merge(array_column($D, 1), [$chi, $g['id']]));
            continue; }
        $n['nuovo']++; $riga('centro', $c, $desc, 'nuovo', ['descrizione' => $desc, 'padre' => $pc], '');
        if ($scrivi) { $pdo->prepare('INSERT INTO centri_costo (azienda_id, codice, descrizione, livello, gruppo, attivo, note, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)')
                ->execute([$az, $c, $v['descrizione'], $v['livello'], $v['gruppo'], $v['attivo'], $v['note'], $chi]); $G[$c] = ['id' => (int)$pdo->lastInsertId()] + $v; }
    }
    if ($scrivi) foreach ($P as $c => $d) if (($pc = $padre((string)$c)) && isset($G[$c]['id'], $G[$pc]['id'])) $pdo->prepare('UPDATE centri_costo SET padre_id = ? WHERE id = ? AND padre_id <=> NULL')->execute([$G[$pc]['id'], $G[$c]['id']]);
    return $n;
}
/** Esegue una corsa (prova o definitiva) e archivia il rapporto. */
function prji_corsa(int $az, string $archivio, bool $definitiva, string $chi): array
{
    if (!isset(PRJI_ARCHIVI[$archivio])) errore('Archivio non previsto.');
    if (!(int)db()->query("SELECT COUNT(*) FROM prj_rec WHERE tabella = 'cdcedili'")->fetchColumn()) errore('La copia di Project non ha ancora la tabella cdcedili: fai prima un giro dell\'agente.');
    @set_time_limit(600); $t = microtime(true); $pdo = db();
    $pdo->prepare('INSERT INTO prj_corse (azienda_id, archivio, tipo, creato, creato_da, esito) VALUES (?, ?, ?, UTC_TIMESTAMP(), ?, ?)')->execute([$az, $archivio, $definitiva ? 'definitiva' : 'prova', $chi, 'in corso']);
    $id = (int)$pdo->lastInsertId(); $buf = [];
    $flush = function () use (&$buf, $pdo, $id) { if (!$buf) return; $pdo->prepare('INSERT INTO prj_corse_righe (corsa_id, oggetto, codice, descrizione, azione, dettaglio, motivo) VALUES ' . implode(', ', array_fill(0, count($buf), '(?, ?, ?, ?, ?, ?, ?)')))
        ->execute(array_merge(...array_map(fn($r) => array_merge([$id], $r), $buf))); $buf = []; };
    $riga = function (string $og, string $cod, string $desc, string $az2, ?array $det, string $motivo) use (&$buf, $flush) {
        $buf[] = [$og, $cod, mb_substr($desc, 0, 255), $az2, $det ? json_encode($det, JSON_UNESCAPED_UNICODE) : null, mb_substr($motivo, 0, 500)]; if (count($buf) >= 300) $flush(); };
    try {
        if ($definitiva) $pdo->beginTransaction();
        $n = $archivio === 'cdc' ? prji_cdc($az, $definitiva, $chi, $riga) : prji_centri($az, $definitiva, $chi, $riga);
        if ($definitiva) $pdo->commit();
        $flush();
        $pdo->prepare("UPDATE prj_corse SET durata = ?, riepilogo = ?, esito = 'ok' WHERE id = ?")->execute([round(microtime(true) - $t, 1), json_encode($n), $id]);
        return ['id' => $id] + $n;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $pdo->prepare("UPDATE prj_corse SET esito = 'errore', messaggio = ? WHERE id = ?")->execute([mb_substr($e->getMessage(), 0, 1000), $id]);
        throw $e;
    }
}
