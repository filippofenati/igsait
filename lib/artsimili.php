<?php
/**
 * v367: articoli simili e sostituzione di un articolo con un altro.
 *
 * - Ricerca dei simili: la fa il programma, senza IA. Stesso codice o sigla (descrizione o nota non ripetuta), oppure stessi numeri e parole quasi uguali (soglia parametrica).
 *   Gruppi ad albero: in cima l'articolo più usato. Le coppie dichiarate «non simili» non tornano (art_simili_esclusi).
 * - Sostituzione (vecchio → nuovo), solo su conferma: si sostituisce dove il lavoro è aperto (documenti in bozza, RdA aperte, listini, codici, fornitori, indizi, programmazione, budget, segnaletica);
 *   la giacenza passa con movimenti di rettifica (doc_tipo «art_sost»); i documenti chiusi e lo storico restano e si leggono come articolo nuovo (as_mappa); il vecchio diventa «non in uso».
 * - Le tabelle collegate si leggono dal database (chiavi esterne verso articoli), non da un elenco scritto a mano: ognuna ha una regola in AS_REGOLE.
 *   Una tabella nuova senza regola blocca la sostituzione degli articoli che vi compaiono, e il controllo di integrità la segnala.
 * - Storico e ritorno indietro: ogni riga cambiata o aggiunta è registrata (art_sostituzioni_righe); «Annulla» rimette tutto com'era, solo se nel frattempo quelle righe non sono cambiate.
 */

/** Regola per ogni colonna che punta agli articoli: sostituisci | aperti (solo documenti aperti) | unisci (copia, il vecchio resta) | storia | blocca | registro. */
const AS_REGOLE = [
    'articoli_amm.articolo_id' => 'storia', 'articoli_barriera.articolo_id' => 'sostituisci', 'articoli_codici.articolo_id' => 'sostituisci', 'articoli_divisioni.articolo_id' => 'unisci',
    'articoli_fornitori.articolo_id' => 'sostituisci', 'articoli_ultimo_acquisto.articolo_id' => 'storia', 'art_indizi.articolo_id' => 'sostituisci', 'art_sinonimi.articolo_id' => 'sostituisci',
    'art_web.articolo_id' => 'storia', 'art_web_classe.articolo_id' => 'storia', 'budget_mat.articolo_id' => 'sostituisci', 'forn_prezzi_project.articolo_id' => 'storia',
    'forn_prezzi_portale.articolo_id' => 'storia', 'listino_righe.articolo_id' => 'sostituisci', 'mag_cmp.articolo_id' => 'storia', 'mag_inventario_righe.articolo_id' => 'storia',
    'mag_lotti.articolo_id' => 'blocca', 'md_righe.articolo_id' => 'aperti', 'md_righe.voce_id' => 'storia', 'richiesta_righe.articolo_id' => 'storia',
    'sto_cont_giornate_voci.articolo_id' => 'storia', 'sto_cont_righe.articolo_id' => 'storia', 'str_contabilita.voce_id' => 'storia', 'str_movimenti.articolo_id' => 'storia',
    'str_prest_lavorazioni.voce_id' => 'storia', 'str_prest_righe.articolo_id' => 'storia', 'str_prog_materiali.articolo_id' => 'sostituisci', 'str_prog_obiettivi.voce_id' => 'storia',
    'str_prog_segn_var.articolo_id' => 'sostituisci', 'str_segn_distinta.articolo_id' => 'sostituisci', 'str_segn_elem_art.articolo_id' => 'sostituisci', 'str_segn_voci.articolo_id' => 'sostituisci',
    'art_sostituzioni.vecchio_id' => 'registro', 'art_sostituzioni.nuovo_id' => 'registro', 'art_simili_esclusi.a_id' => 'registro', 'art_simili_esclusi.b_id' => 'registro',
];
/** Nomi leggibili delle tabelle (quelle senza nome si mostrano col nome della tabella). */
const AS_NOMI = [
    'articoli_barriera' => 'Caratteristiche della barriera', 'articoli_codici' => 'Codici a barre e del produttore', 'articoli_divisioni' => 'Divisioni', 'articoli_fornitori' => 'Fornitori e codici del fornitore',
    'art_indizi' => 'Indizi e foto di riferimento', 'art_sinonimi' => 'Parole imparate', 'budget_mat' => 'Budget dei materiali', 'listino_righe' => 'Righe dei listini', 'md_righe' => 'Righe dei documenti',
    'str_prog_materiali' => 'Materiali delle squadre', 'str_prog_segn_var' => 'Segnaletica delle squadre', 'str_segn_distinta' => 'Distinte della segnaletica', 'str_segn_elem_art' => 'Elementi della segnaletica',
    'str_segn_voci' => 'Voci della segnaletica', 'articoli_amm' => 'Dati di Project', 'articoli_ultimo_acquisto' => 'Ultimo acquisto', 'art_web' => 'Ricerche in rete', 'art_web_classe' => 'Classe per la ricerca',
    'forn_prezzi_project' => 'Prezzi d\'acquisto di Project', 'forn_prezzi_portale' => 'Prezzi dei portali', 'mag_cmp' => 'Costo medio', 'mag_inventario_righe' => 'Righe degli inventari', 'mag_lotti' => 'Codici punzonati',
    'richiesta_righe' => 'Righe dei lavori extra', 'sto_cont_giornate_voci' => 'Contabilità storica (giornate)', 'sto_cont_righe' => 'Contabilità storica', 'str_contabilita' => 'Contabilità', 'str_movimenti' => 'Movimenti di magazzino',
    'str_prest_lavorazioni' => 'Lavorazioni delle prestazioni', 'str_prest_righe' => 'Materiali delle prestazioni', 'str_prog_obiettivi' => 'Obiettivi della programmazione',
];
/** Stati delle RdA in cui la richiesta è ancora aperta (le righe si sostituiscono). */
const AS_RDA_APERTE = ['bozza', 'inserita', 'rimandata', 'disponibile', 'da_acquistare', 'presa_in_carico', 'in_autorizzazione', 'autorizzata'];
const AS_SOGLIA = 0.85;
const AS_DISTINTIVE = [
    'colore' => ['NERO' => 'NERO', 'NERA' => 'NERO', 'BIANCO' => 'BIANCO', 'BIANCA' => 'BIANCO', 'ROSSO' => 'ROSSO', 'ROSSA' => 'ROSSO', 'GIALLO' => 'GIALLO', 'GIALLA' => 'GIALLO', 'VERDE' => 'VERDE',
        'BLU' => 'BLU', 'AZZURRO' => 'AZZURRO', 'AZZURRA' => 'AZZURRO', 'GRIGIO' => 'GRIGIO', 'GRIGIA' => 'GRIGIO', 'CIANO' => 'CIANO', 'MAGENTA' => 'MAGENTA', 'ARANCIO' => 'ARANCIO', 'ARANCIONE' => 'ARANCIO', 'MARRONE' => 'MARRONE', 'VIOLA' => 'VIOLA'],
    'lato' => ['DX' => 'DX', 'DESTRO' => 'DX', 'DESTRA' => 'DX', 'SX' => 'SX', 'SINISTRO' => 'SX', 'SINISTRA' => 'SX'],
    'posizione' => ['ANT' => 'ANT', 'ANTERIORE' => 'ANT', 'POST' => 'POST', 'POSTERIORE' => 'POST', 'SUP' => 'SUP', 'SUPERIORE' => 'SUP', 'INF' => 'INF', 'INFERIORE' => 'INF'],
    'genere' => ['MASCHIO' => 'M', 'FEMMINA' => 'F'],
];

function as_367(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS art_sostituzioni (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, vecchio_id INT NOT NULL, nuovo_id INT NOT NULL, stato VARCHAR(10) NOT NULL DEFAULT 'attiva',
        attiva_k TINYINT AS (IF(stato = 'attiva', 1, NULL)) PERSISTENT, motivo VARCHAR(255) NOT NULL DEFAULT '', attivo_prima TINYINT NOT NULL DEFAULT 1, giacenze TEXT NULL,
        creato DATETIME NOT NULL, creato_da VARCHAR(60) NOT NULL DEFAULT '', annullato_il DATETIME NULL, annullato_da VARCHAR(60) NOT NULL DEFAULT '',
        UNIQUE KEY uk_ass_vecchio (vecchio_id, attiva_k), KEY k_ass_nuovo (nuovo_id), KEY k_ass_az (azienda_id),
        CONSTRAINT fk_ass_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_ass_v FOREIGN KEY (vecchio_id) REFERENCES articoli(id), CONSTRAINT fk_ass_n FOREIGN KEY (nuovo_id) REFERENCES articoli(id),
        CONSTRAINT ck_ass_stato CHECK (stato IN ('attiva', 'annullata')), CONSTRAINT ck_ass_diversi CHECK (vecchio_id <> nuovo_id)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS art_sostituzioni_righe (id INT AUTO_INCREMENT PRIMARY KEY, sost_id INT NOT NULL, tabella VARCHAR(64) NOT NULL, colonna VARCHAR(64) NOT NULL, chiave VARCHAR(500) NOT NULL,
        azione VARCHAR(10) NOT NULL, dettaglio VARCHAR(255) NOT NULL DEFAULT '', KEY k_assr_sost (sost_id),
        CONSTRAINT fk_assr_sost FOREIGN KEY (sost_id) REFERENCES art_sostituzioni(id), CONSTRAINT ck_assr_azione CHECK (azione IN ('aggiornata', 'inserita', 'conflitto'))) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS art_simili_esclusi (a_id INT NOT NULL, b_id INT NOT NULL, creato DATETIME NOT NULL, creato_da VARCHAR(60) NOT NULL DEFAULT '', PRIMARY KEY (a_id, b_id), KEY k_ase_b (b_id),
        CONSTRAINT fk_ase_a FOREIGN KEY (a_id) REFERENCES articoli(id) ON DELETE CASCADE, CONSTRAINT fk_ase_b FOREIGN KEY (b_id) REFERENCES articoli(id) ON DELETE CASCADE, CONSTRAINT ck_ase_ord CHECK (a_id < b_id)) $T");
}
function as_attivo(): bool { static $x = null; return $x ??= tabella_esiste('art_sostituzioni'); }

/** Sostituzioni attive dell'azienda: [vecchio_id => nuovo_id]. Una sola lettura per richiesta. */
function as_mappa(int $az = 0): array
{
    static $M = []; if (!as_attivo()) return [];
    $az = $az ?: (int)(function_exists('AZ') ? AZ() : 0);
    return $M[$az] ??= array_map('intval', db()->query("SELECT vecchio_id, nuovo_id FROM art_sostituzioni WHERE stato = 'attiva'" . ($az ? " AND azienda_id = $az" : ''))->fetchAll(PDO::FETCH_KEY_PAIR));
}
/** Gli articoli richiesti più quelli che hanno sostituito (per leggere lo storico come articolo nuovo). */
function as_espandi(int $az, array $ids): array
{
    $M = as_mappa($az); if (!$M) return $ids; $S = array_flip(array_map('intval', $ids));
    foreach ($M as $v => $n) if (isset($S[$n])) $ids[] = $v;
    return array_values(array_unique(array_map('intval', $ids)));
}
/** Articolo da usare al posto di quello indicato (se sostituito). */
function as_radice(int $az, int $id): int { return as_mappa($az)[$id] ?? $id; }
/** Righe proposte da un documento d'origine: un articolo sostituito diventa il nuovo. */
function as_proposta_rimappa(array $D): array
{
    if (!as_attivo() || empty($D['righe'])) return $D; $M = as_mappa(); if (!$M) return $D;
    foreach ($D['righe'] as &$r) { $a = (int)($r['articoloId'] ?? 0); if (!$a || !isset($M[$a])) continue;
        $x = db()->query('SELECT codice, descrizione FROM articoli WHERE id = ' . $M[$a])->fetch(); $r['articoloId'] = $M[$a]; if ($x && !empty($r['articolo'])) $r['articolo'] = $x['codice'] . ' · ' . $x['descrizione']; }
    return $D;
}

/* ---------------- tabelle collegate agli articoli, lette dal database ---------------- */
/** Colonne con chiave esterna verso articoli(id): [['t' => tabella, 'c' => colonna, 'regola' => …]]. */
function as_collegamenti(): array
{
    static $L = null; if ($L !== null) return $L;
    $L = array_map(fn($r) => ['t' => $r['t'], 'c' => $r['c'], 'regola' => AS_REGOLE[$r['t'] . '.' . $r['c']] ?? 'da_classificare'],
        db()->query("SELECT table_name t, column_name c FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND referenced_table_name = 'articoli' AND referenced_column_name = 'id' ORDER BY table_name, column_name")->fetchAll());
    return $L;
}
function as_pk(string $t): array
{
    static $P = []; if (isset($P[$t])) return $P[$t];
    $st = db()->prepare("SELECT column_name FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = 'PRIMARY' ORDER BY seq_in_index"); $st->execute([$t]);
    return $P[$t] = $st->fetchAll(PDO::FETCH_COLUMN);
}
function as_q(string $n): string { if (!preg_match('/^[a-z0-9_]+$/i', $n)) errore('Nome di tabella non valido.'); return "`$n`"; }

/* ---------------- ricerca dei simili ---------------- */
function as_soglia(int $az): float { $v = (float)impostazione("as_soglia_$az", (string)AS_SOGLIA); return $v >= 0.5 && $v <= 1 ? $v : AS_SOGLIA; }
const AS_VUOTE = ['DI', 'DA', 'PER', 'CON', 'IN', 'E', 'IL', 'LA', 'LE', 'LO', 'GLI', 'DEL', 'DELLA', 'DELLE', 'DEI', 'AL', 'ALLA', 'A', 'TIPO', 'MOD', 'COD', 'CODICE', 'ART', 'NR', 'N', 'PZ'];
/** Parole (lettere), numeri e codici di un testo. */
function as_firma(string $d): array
{
    $d = mb_strtoupper(str_replace(['Ø', 'ø', 'Φ'], ' D ', $d));
    $W = []; $N = [];
    preg_match_all('/\p{L}+|\d+(?:[.,]\d+)?/u', $d, $m);
    foreach ($m[0] as $t) { if (preg_match('/^\d/', $t)) { $N[] = as_num($t); continue; }
        $t = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $t) ?: $t; if (strlen($t) < 2 || in_array($t, AS_VUOTE, true)) continue; $W[$t] = 1; }
    sort($N);
    $C = []; foreach (aw_codici($d) as $c) if (!as_misura($c)) $C[aw_norm($c)] = 1;
    foreach (preg_split('/[\s,;()]+/', $d) as $t) { $t = trim($t, '.-/:'); if (strlen($t) < 6 || as_misura($t)) continue;
        if ((preg_match_all('/[A-Z]/', $t) >= 2 && preg_match_all('/\d/', $t) >= 3) || preg_match('/^\d{6,}$/', $t)) $C[aw_norm($t)] = 1; }
    // numeri fuori dai codici e caratteristiche che distinguono (colore, lato, posizione, taglia)
    $sc = $d; foreach (preg_split('/[\s,;()]+/', $d) as $t) { $tt = trim($t, '.-/:'); if ($tt !== '' && isset($C[aw_norm($tt)])) $sc = str_replace($t, ' ', $sc); }
    foreach (aw_codici($d) as $c) $sc = str_ireplace($c, ' ', $sc);
    preg_match_all('/\d+(?:[.,]\d+)?/', $sc, $m2); $Nc = array_map('as_num', $m2[0]); sort($Nc);
    $DI = []; foreach (array_keys($W) as $w) foreach (AS_DISTINTIVE as $cat => $V) if (isset($V[$w])) $DI[$cat][$V[$w]] = 1;
    if (preg_match('/\b(NO|SENZA)\b|\bS\//', $d)) $DI['senza']['1'] = 1; else $DI['senza']['0'] = 1;   // «con valvola» e «senza valvola» non sono lo stesso
    if (preg_match_all('/\b(?:TG|TAGLIA)\.?\s*([A-Z0-9]{1,6})\b/', $d, $m3)) foreach ($m3[1] as $x) $DI['taglia'][$x] = 1;
    $W0 = array_keys($W); $p0 = $W0[0] ?? '';
    return ['W' => array_keys($W), 'N' => $N, 'C' => array_keys($C), 'Nc' => $Nc, 'DI' => array_map(fn($x) => array_keys($x), $DI), 'P' => $p0];
}
/** Due articoli che differiscono per colore, lato, posizione o taglia, oppure (con $numeri) per i numeri fuori dai codici, non sono lo stesso. */
function as_diversi(array $a, array $b, bool $numeri): bool
{
    foreach ($a['DI'] as $cat => $v) if (isset($b['DI'][$cat]) && $v !== $b['DI'][$cat]) return true;
    if (isset($a['DI']['lato']) !== isset($b['DI']['lato'])) return true;   // lato indicato solo in uno dei due (es. «mancorrente» e «mancorrente SX»)
    if ($numeri && $a['Nc'] && $b['Nc'] && $a['Nc'] !== $b['Nc']) return true;
    if (array_diff($a['C'], $b['C']) && array_diff($b['C'], $a['C'])) return true;   // ognuno ha un codice che l'altro non ha: pezzi diversi (es. filtri diversi della stessa macchina)
    return false;
}
/** Numero normalizzato: virgola come punto, zeri finali dei decimali tolti (2,50 = 2.5; 60 resta 60). */
function as_num(string $x): string { $x = str_replace(',', '.', $x); if (str_contains($x, '.')) $x = rtrim(rtrim($x, '0'), '.'); $x = ltrim($x, '0'); return ($x === '' || $x[0] === '.') ? '0' . $x : $x; }
/** Somiglianza delle parole: comuni / tutte, con le abbreviazioni («AUTOBLOCC» = «AUTOBLOCCANTE», almeno 4 lettere). */
/** Sigle che sono misure, tensioni, capacità, norme o materiali (non identificano un prodotto). */
function as_misura(string $t): bool
{
    $t = strtoupper($t);
    return (bool)(preg_match('/\dX\d/', $t) || preg_match('/^(M|L|H|D|S|SP|CH|DN|PN|TG|EI)\d/', $t) || preg_match('/^\d+([.,]\d+)?(V|W|KW|ML|L|LT|MM|CM|M|MT|KG|G|GR|BAR|A|AH|HP|PZ|NM|MQ|MC)$/', $t)
        || preg_match('/^\d+([.,\/-]\d+)*V$/', $t) || preg_match('/^(EN|UNI|ISO|DIN|CEI|CNR|ASTM)\d/', $t) || preg_match('/^(S|B|C|FE)\d{3}/', $t) || str_contains($t, 'CESPITE'));
}
function as_jaccard(array $a, array $b): float
{
    if (!$a || !$b) return 0; $usate = []; $comuni = 0;
    foreach ($a as $x) foreach ($b as $j => $y) { if (isset($usate[$j])) continue;
        if ($x === $y || (strlen($x) >= 4 && strlen($y) >= 4 && (str_starts_with($x, $y) || str_starts_with($y, $x)))) { $usate[$j] = 1; $comuni++; break; } }
    return $comuni / (count($a) + count($b) - $comuni);
}
/** Gruppi di articoli simili (articoli di magazzino in uso). */
function as_simili(int $az): array
{
    $pdo = db(); $soglia = as_soglia($az); $RIP = function_exists('aw_note_ripetute') ? aw_note_ripetute($az) : [];
    $A = []; foreach ($pdo->query("SELECT id, codice, descrizione, note, um, tipo_id FROM articoli WHERE azienda_id = $az AND attivo = 1 AND movimenta = 1") as $r) {
        $nota = trim((string)$r['note']); if ($nota !== '' && isset($RIP[mb_strtoupper($nota)])) $nota = '';
        $A[(int)$r['id']] = $r + ['f' => as_firma($r['descrizione'] . ($nota !== '' ? ' ' . $nota : '')), 'fd' => as_firma($r['descrizione']), 'nota' => $nota]; }
    if (!$A) return ['gruppi' => [], 'soglia' => $soglia];
    $USO = [];   // quanto è usato: righe di documenti, prezzi di Project, movimenti
    foreach (["SELECT articolo_id, COUNT(*) FROM md_righe WHERE articolo_id IS NOT NULL GROUP BY articolo_id", "SELECT articolo_id, COUNT(*) FROM forn_prezzi_project GROUP BY articolo_id", "SELECT articolo_id, COUNT(*) FROM str_movimenti GROUP BY articolo_id"] as $q)
        foreach ($pdo->query($q)->fetchAll(PDO::FETCH_KEY_PAIR) as $k => $n) $USO[(int)$k] = ($USO[(int)$k] ?? 0) + (int)$n;
    $ESC = []; foreach ($pdo->query('SELECT a_id, b_id FROM art_simili_esclusi') as $r) $ESC[$r['a_id'] . '-' . $r['b_id']] = 1;
    // indici: codici e parole rare
    $IC = []; $IW = []; $DF = [];
    foreach ($A as $id => $a) { foreach ($a['f']['C'] as $c) $IC[$c][] = $id; foreach ($a['fd']['W'] as $w) $DF[$w] = ($DF[$w] ?? 0) + 1; }
    foreach ($A as $id => $a) { $W = $a['fd']['W']; usort($W, fn($x, $y) => ($DF[$x] <=> $DF[$y]) ?: strcmp($x, $y)); foreach (array_slice($W, 0, 2) as $w) if ($DF[$w] <= 300) $IW[$w][] = $id; }
    $E = [];   // archi: "a-b" => [punteggio, motivo]
    $arco = function (int $a, int $b, float $p, string $m) use (&$E, $ESC) { if ($a === $b) return; [$x, $y] = $a < $b ? [$a, $b] : [$b, $a]; $k = "$x-$y"; if (isset($ESC[$k])) return; if (!isset($E[$k]) || $E[$k][0] < $p) $E[$k] = [$p, $m]; };
    foreach ($IC as $c => $L) { if (count($L) < 2 || count($L) > 4) continue; foreach ($L as $i => $a) foreach (array_slice($L, $i + 1) as $b) {
        if (as_diversi($A[$a]['f'], $A[$b]['f'], true) || as_jaccard($A[$a]['fd']['W'], $A[$b]['fd']['W']) < 0.3) continue;   // stesso codice ma pezzi diversi (codice della macchina, colori, misure)
        $arco($a, $b, 1.0, "stesso codice $c"); } }   // un codice comune a molti articoli non identifica
    foreach ($A as $id => $a) { $cand = [];
        foreach (array_slice((function ($W) use ($DF) { usort($W, fn($x, $y) => ($DF[$x] <=> $DF[$y]) ?: strcmp($x, $y)); return $W; })($a['fd']['W']), 0, 2) as $w) foreach ($IW[$w] ?? [] as $b) if ($b > $id) $cand[$b] = 1;
        foreach (array_keys($cand) as $b) { $x = $A[$b];
            if ($a['fd']['N'] !== $x['fd']['N'] || count($a['fd']['W']) < 2 || count($x['fd']['W']) < 2 || as_diversi($a['f'], $x['f'], false)) continue;
            $p1 = $a['fd']['P']; $p2 = $x['fd']['P']; if (!($p1 === $p2 || (strlen($p1) >= 4 && strlen($p2) >= 4 && (str_starts_with($p1, $p2) || str_starts_with($p2, $p1))))) continue;   // la prima parola (cosa è) deve essere la stessa: «rastrello con manico» non è «manico per rastrello»   // i numeri (misure, quantità) devono essere uguali
            $j = as_jaccard($a['fd']['W'], $x['fd']['W']); if ($j >= $soglia) $arco($id, $b, round($j, 2), $j >= 0.999 ? 'stessa descrizione' : 'descrizione simile (' . (int)round($j * 100) . '%)'); } }
    // gruppi a stella: in ordine d'uso, ogni articolo non ancora preso diventa capogruppo dei suoi simili diretti (niente catene: ogni figlio è simile al capogruppo)
    $VIC = []; foreach ($E as $k => $e) { [$x, $y] = array_map('intval', explode('-', $k)); $VIC[$x][$y] = $e; $VIC[$y][$x] = $e; }
    $ord = array_keys($VIC); usort($ord, fn($x, $y) => (($USO[$y] ?? 0) <=> ($USO[$x] ?? 0)) ?: ($x <=> $y)); $preso = []; $out = [];
    foreach ($ord as $rad) { if (isset($preso[$rad])) continue; $figli = array_values(array_filter(array_keys($VIC[$rad]), fn($x) => !isset($preso[$x]))); if (!$figli) continue;
        $preso[$rad] = 1; foreach ($figli as $x) $preso[$x] = 1;
        usort($figli, fn($x, $y) => ($VIC[$rad][$y][0] <=> $VIC[$rad][$x][0]) ?: (($USO[$y] ?? 0) <=> ($USO[$x] ?? 0)));
        $riga = fn($id, $e) => ['id' => $id, 'codice' => $A[$id]['codice'], 'descrizione' => $A[$id]['descrizione'], 'nota' => mb_substr($A[$id]['nota'], 0, 200), 'um' => $A[$id]['um'], 'uso' => $USO[$id] ?? 0,
            'punteggio' => $e ? $e[0] : null, 'motivo' => $e ? $e[1] : '', 'umDiversa' => mb_strtolower(trim($A[$id]['um'])) !== mb_strtolower(trim($A[$rad]['um'])) ? 1 : 0];
        $righe = [$riga($rad, null)]; foreach ($figli as $x) $righe[] = $riga($x, $VIC[$rad][$x]);
        $out[] = ['righe' => $righe, 'codice' => count(array_filter($righe, fn($r) => str_starts_with($r['motivo'], 'stesso codice'))) > 0 ? 1 : 0, 'punteggio' => max(array_map(fn($r) => (float)$r['punteggio'], $righe))];
    }
    usort($out, fn($x, $y) => ($y['codice'] <=> $x['codice']) ?: ($y['punteggio'] <=> $x['punteggio']) ?: (count($y['righe']) <=> count($x['righe'])));
    return ['gruppi' => $out, 'soglia' => $soglia, 'articoli' => count($A)];
}

/* ---------------- sostituzione ---------------- */
/**
 * Sostituisce $vec con $nuo. $prova = true: simulazione (tutto in una transazione annullata alla fine) per mostrare l'effetto esatto, conflitti e blocchi compresi.
 * Restituisce ['id', 'blocchi' => [], 'tabelle' => [nome, regola, righe, cambiate, conflitti], 'giacenze' => [luogo, quantità], 'avvisi' => []].
 */
function as_sostituisci(array $u, int $az, int $vec, int $nuo, string $motivo, bool $prova): array
{
    $pdo = db(); if ($vec === $nuo) errore('Scegli due articoli diversi.');
    if (db_in_transazione()) errore('Operazione non disponibile dentro un\'altra transazione.');
    $pdo->beginTransaction();
    try {
        $A = []; foreach ($pdo->query("SELECT id, codice, descrizione, um, movimenta, inventario, tipo_id, attivo FROM articoli WHERE id IN ($vec, $nuo) AND azienda_id = $az FOR UPDATE") as $r) $A[(int)$r['id']] = $r;
        if (count($A) !== 2) errore('Articolo non trovato.');
        $V = $A[$vec]; $N = $A[$nuo]; $B = []; $AVV = [];
        if (!(int)$V['attivo']) $B[] = "{$V['codice']} è già non in uso.";
        if (!(int)$N['attivo']) $B[] = "{$N['codice']} non è in uso: scegli un articolo in uso da tenere.";
        if (mb_strtolower(trim($V['um'])) !== mb_strtolower(trim($N['um']))) $B[] = "Unità di misura diverse ({$V['um']} e {$N['um']}): le quantità non si possono sommare.";
        if ((int)$V['movimenta'] !== (int)$N['movimenta']) $B[] = 'Uno dei due movimenta il magazzino e l\'altro no.';
        if ((int)$V['tipo_id'] !== (int)$N['tipo_id']) $AVV[] = 'Tipologie diverse: resta quella dell\'articolo tenuto.';
        if ($pdo->query("SELECT 1 FROM art_sostituzioni WHERE stato = 'attiva' AND vecchio_id = $vec")->fetchColumn()) $B[] = "{$V['codice']} è già stato sostituito.";
        if ($pdo->query("SELECT 1 FROM art_sostituzioni WHERE stato = 'attiva' AND nuovo_id = $vec")->fetchColumn()) $B[] = "{$V['codice']} ha già preso il posto di altri articoli: tienilo come articolo principale, oppure annulla prima quelle sostituzioni.";
        if ($pdo->query("SELECT 1 FROM mag_inventario_righe r JOIN mag_inventari i ON i.id = r.inventario_id WHERE r.articolo_id = $vec AND i.stato = 'aperto' LIMIT 1")->fetchColumn()) $B[] = "{$V['codice']} è in un inventario aperto: chiudilo prima.";
        $pdo->prepare("INSERT INTO art_sostituzioni (azienda_id, vecchio_id, nuovo_id, stato, motivo, attivo_prima, creato, creato_da) VALUES (?, ?, ?, 'attiva', ?, ?, UTC_TIMESTAMP(), ?)")
            ->execute([$az, $vec, $nuo, mb_substr($motivo, 0, 255), (int)$V['attivo'], mb_substr($u['username'], 0, 60)]);
        $sid = (int)$pdo->lastInsertId();
        $reg = $pdo->prepare('INSERT INTO art_sostituzioni_righe (sost_id, tabella, colonna, chiave, azione, dettaglio) VALUES (?, ?, ?, ?, ?, ?)');
        $TAB = [];
        $APERTI = "SELECT r.id FROM md_righe r JOIN md_teste h ON h.id = r.testa_id JOIN md_tipi t ON t.id = h.tipo_id WHERE r.articolo_id = $vec AND (h.stato = 'bozza' OR (t.genere = 'rda' AND h.stato IN ('" . implode("','", AS_RDA_APERTE) . "')))";
        foreach (as_collegamenti() as $L) { $t = $L['t']; $c = $L['c']; $rg = $L['regola']; if ($rg === 'registro') continue;
            $tq = as_q($t); $cq = as_q($c); $n = (int)$pdo->query("SELECT COUNT(*) FROM $tq WHERE $cq = $vec")->fetchColumn();
            $x = ['tabella' => $t, 'nome' => AS_NOMI[$t] ?? $t, 'colonna' => $c, 'regola' => $rg, 'righe' => $n, 'cambiate' => 0, 'conflitti' => 0];
            if ($n && $rg === 'da_classificare') $B[] = "La tabella «{$t}» (righe con questo articolo: $n) è nuova e non ha ancora una regola per la sostituzione: va classificata nel programma.";
            if ($n && $rg === 'blocca') $B[] = (AS_NOMI[$t] ?? $t) . ": $n righe. Con questi dati la sostituzione non si fa.";
            if ($n && in_array($rg, ['sostituisci', 'aperti'], true)) {
                $pk = as_pk($t); if (!$pk) { $B[] = "La tabella «{$t}» non ha chiave primaria: non si può registrare il ritorno indietro."; $TAB[] = $x; continue; }
                $pkq = implode(', ', array_map('as_q', $pk));
                $rows = $rg === 'aperti' ? $pdo->query("SELECT " . $pkq . " FROM $tq WHERE id IN ($APERTI)")->fetchAll() : $pdo->query("SELECT $pkq FROM $tq WHERE $cq = $vec")->fetchAll();
                if ($rg === 'aperti') $x['restano'] = $n - count($rows);
                foreach ($rows as $r) { $k = []; foreach ($pk as $p) $k[$p] = $r[$p]; $w = implode(' AND ', array_map(fn($p) => as_q($p) . ' = ?', $pk));
                    $pdo->exec('SAVEPOINT asr');
                    try { $up = $pdo->prepare("UPDATE $tq SET $cq = ? WHERE $w AND $cq = ?"); $up->execute(array_merge([$nuo], array_values($k), [$vec]));
                        if (isset($k[$c])) $k[$c] = $nuo;
                        $reg->execute([$sid, $t, $c, json_encode($k), 'aggiornata', '']); $x['cambiate']++; }
                    catch (PDOException $e) { $pdo->exec('ROLLBACK TO SAVEPOINT asr'); if ($e->getCode() !== '23000') throw $e;
                        $reg->execute([$sid, $t, $c, json_encode($k), 'conflitto', 'c\'è già la stessa riga per l\'articolo tenuto']); $x['conflitti']++; } }
            }
            if ($n && $rg === 'unisci') {
                $cols = array_values(array_filter($pdo->query("SELECT column_name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = " . $pdo->quote($t) . " AND extra NOT LIKE '%GENERATED%' AND extra NOT LIKE '%auto_increment%' ORDER BY ordinal_position")->fetchAll(PDO::FETCH_COLUMN)));
                $pk = as_pk($t);
                foreach ($pdo->query("SELECT * FROM $tq WHERE $cq = $vec")->fetchAll() as $r) { $r[$c] = $nuo; $vals = array_map(fn($k) => $r[$k], $cols);
                    $ins = $pdo->prepare("INSERT IGNORE INTO $tq (" . implode(', ', array_map('as_q', $cols)) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')'); $ins->execute($vals);
                    if ($ins->rowCount()) { $k = []; foreach ($pk as $p) $k[$p] = $r[$p]; $reg->execute([$sid, $t, $c, json_encode($k), 'inserita', '']); $x['cambiate']++; } }
            }
            if ($n || in_array($rg, ['sostituisci', 'aperti', 'unisci'], true)) $TAB[] = $x;
        }
        // il codice del vecchio articolo diventa un codice letto del nuovo (etichette e ricerche col vecchio codice trovano il nuovo)
        if (tabella_esiste('articoli_codici')) { $ic = $pdo->prepare("INSERT IGNORE INTO articoli_codici (azienda_id, articolo_id, codice, formato, fornitore_id, creato, creato_da) VALUES (?, ?, ?, 'sostituito', NULL, UTC_TIMESTAMP(), ?)");
            $ic->execute([$az, $nuo, $V['codice'], mb_substr($u['username'], 0, 60)]);
            if ($ic->rowCount()) $reg->execute([$sid, 'articoli_codici', 'articolo_id', json_encode(['id' => (int)$pdo->lastInsertId()]), 'inserita', 'codice ' . $V['codice']]); }
        // giacenza: esce dal vecchio ed entra nel nuovo, luogo per luogo
        $GI = []; $mov = []; $oggi = gmdate('Y-m-d');
        foreach ($pdo->query("SELECT t, i, SUM(q) q FROM (SELECT a_tipo t, a_id i, quantita q FROM str_movimenti WHERE articolo_id = $vec AND a_tipo <> 'esterno' UNION ALL SELECT da_tipo, da_id, -quantita FROM str_movimenti WHERE articolo_id = $vec AND da_tipo <> 'esterno') z GROUP BY t, i HAVING ABS(SUM(q)) > 0.0005") as $g) {
            $q = round((float)$g['q'], 3); $GI[] = ['tipo' => $g['t'], 'id' => (int)$g['i'], 'quantita' => $q, 'luogo' => as_luogo($g['t'], (int)$g['i'])];
            $nt = "Sostituzione articolo {$V['codice']} → {$N['codice']}";
            if ($q > 0) { $mov[] = ['data' => $oggi, 'articolo_id' => $vec, 'quantita' => $q, 'da_tipo' => $g['t'], 'da_id' => (int)$g['i'], 'a_tipo' => 'esterno', 'a_id' => 0, 'note' => $nt];
                $mov[] = ['data' => $oggi, 'articolo_id' => $nuo, 'quantita' => $q, 'da_tipo' => 'esterno', 'da_id' => 0, 'a_tipo' => $g['t'], 'a_id' => (int)$g['i'], 'note' => $nt]; }
            else { $mov[] = ['data' => $oggi, 'articolo_id' => $vec, 'quantita' => -$q, 'da_tipo' => 'esterno', 'da_id' => 0, 'a_tipo' => $g['t'], 'a_id' => (int)$g['i'], 'note' => $nt];
                $mov[] = ['data' => $oggi, 'articolo_id' => $nuo, 'quantita' => -$q, 'da_tipo' => $g['t'], 'da_id' => (int)$g['i'], 'a_tipo' => 'esterno', 'a_id' => 0, 'note' => $nt]; }
        }
        if ($mov && !$B) { try { mag_movimenti($az, 'art_sost', $sid, $mov, $u['username']); } catch (Throwable $e) { $B[] = 'Giacenza: ' . $e->getMessage(); } }
        $pdo->prepare('UPDATE art_sostituzioni SET giacenze = ? WHERE id = ?')->execute([$GI ? json_encode($GI, JSON_UNESCAPED_UNICODE) : null, $sid]);
        $pdo->exec("UPDATE articoli SET attivo = 0, aggiornato = UTC_TIMESTAMP(), aggiornato_da = " . $pdo->quote(mb_substr($u['username'], 0, 60)) . " WHERE id = $vec");
        $R = ['id' => $sid, 'vecchio' => $V['codice'] . ' · ' . $V['descrizione'], 'nuovo' => $N['codice'] . ' · ' . $N['descrizione'], 'blocchi' => $B, 'avvisi' => $AVV, 'tabelle' => $TAB, 'giacenze' => $GI];
        if ($prova || $B) { $pdo->rollBack(); $R['id'] = 0; return $R; }
        $pdo->commit();
        registra('art_sostituisci', "{$V['codice']} → {$N['codice']} (sostituzione $sid)");
        return $R;
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}
function as_luogo(string $t, int $i): string
{
    if ($t === 'magazzino') return 'Magazzino ' . (string)db()->query("SELECT nome FROM str_magazzini WHERE id = $i")->fetchColumn();
    if ($t === 'mezzo') return 'Furgone ' . (string)db()->query("SELECT COALESCE(NULLIF(targa, ''), codice) FROM mezzi WHERE id = $i")->fetchColumn();
    if ($t === 'cantiere') return 'Cantiere ' . (string)db()->query("SELECT codice FROM cantieri WHERE id = $i")->fetchColumn();
    return "$t $i";
}
/** Ritorno indietro: rimette ogni riga com'era, solo se nessuna è cambiata dopo; toglie i movimenti di giacenza; l'articolo torna in uso. */
function as_annulla(array $u, int $az, int $sid): void
{
    $pdo = db(); if (db_in_transazione()) errore('Operazione non disponibile dentro un\'altra transazione.');
    $pdo->beginTransaction();
    try {
        $s = $pdo->query("SELECT * FROM art_sostituzioni WHERE id = $sid AND azienda_id = $az FOR UPDATE")->fetch();
        if (!$s || $s['stato'] !== 'attiva') errore('Sostituzione non trovata o già annullata.');
        $vec = (int)$s['vecchio_id']; $nuo = (int)$s['nuovo_id'];
        if ($pdo->query("SELECT 1 FROM art_sostituzioni WHERE stato = 'attiva' AND vecchio_id = $nuo")->fetchColumn()) errore('L\'articolo tenuto è stato poi sostituito a sua volta: annulla prima quella sostituzione.');
        $err = [];
        foreach ($pdo->query("SELECT * FROM art_sostituzioni_righe WHERE sost_id = $sid AND azione <> 'conflitto' ORDER BY id DESC")->fetchAll() as $r) {
            $tq = as_q($r['tabella']); $cq = as_q($r['colonna']); $k = json_decode($r['chiave'], true) ?: [];
            $w = implode(' AND ', array_map(fn($p) => as_q($p) . ' = ?', array_keys($k)));
            if ($r['azione'] === 'aggiornata') {
                $up = $pdo->prepare("UPDATE $tq SET $cq = ? WHERE $w AND $cq = ?");
                try { $up->execute(array_merge([$vec], array_values($k), [$nuo])); } catch (PDOException $e) { if ($e->getCode() !== '23000') throw $e; $err[] = (AS_NOMI[$r['tabella']] ?? $r['tabella']) . ': nel frattempo c\'è una riga uguale per l\'articolo da ripristinare'; continue; }
                if (!$up->rowCount()) $err[] = (AS_NOMI[$r['tabella']] ?? $r['tabella']) . ': la riga ' . $r['chiave'] . ' è cambiata o non c\'è più'; }
            else { $pdo->prepare("DELETE FROM $tq WHERE $w AND $cq = ?")->execute(array_merge(array_values($k), [$nuo])); }
        }
        if ($err) errore('Non posso tornare indietro, perché dopo la sostituzione alcuni dati sono cambiati: ' . implode('; ', array_slice($err, 0, 5)) . (count($err) > 5 ? '; e altri ' . (count($err) - 5) : '') . '.');
        mag_movimenti($az, 'art_sost', $sid, [], $u['username']);   // la giacenza torna sull'articolo di prima (il controllo dei negativi vale anche qui)
        $pdo->prepare('UPDATE articoli SET attivo = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute([(int)$s['attivo_prima'], mb_substr($u['username'], 0, 60), $vec]);
        $pdo->prepare("UPDATE art_sostituzioni SET stato = 'annullata', annullato_il = UTC_TIMESTAMP(), annullato_da = ? WHERE id = ?")->execute([mb_substr($u['username'], 0, 60), $sid]);
        $pdo->commit();
        registra('art_sostituzione_annulla', "sostituzione $sid annullata");
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}
/** Registro delle sostituzioni, con quelle ancora visibili in Project (da nascondere lì). */
function as_registro(int $az): array
{
    $pdo = db(); $PRJ = [];
    if (tabella_esiste('prj_rec')) foreach ($pdo->query("SELECT v.codice FROM art_sostituzioni s JOIN articoli v ON v.id = s.vecchio_id WHERE s.azienda_id = $az AND s.stato = 'attiva'")->fetchAll(PDO::FETCH_COLUMN) as $c) {
        $st = $pdo->prepare("SELECT dati FROM prj_rec WHERE tabella = 'magart' AND chiave = ? AND eliminato IS NULL"); $st->execute([$c]); $d = json_decode((string)$st->fetchColumn(), true);
        if ($d && empty($d['NASCOSTO'])) $PRJ[$c] = 1; }
    return array_map(fn($r) => ['id' => (int)$r['id'], 'vecchio' => $r['vc'] . ' · ' . $r['vd'], 'vecchioCodice' => $r['vc'], 'nuovo' => $r['nc'] . ' · ' . $r['nd'], 'stato' => $r['stato'], 'motivo' => $r['motivo'],
        'quando' => $r['creato'], 'chi' => $r['creato_da'], 'annullatoIl' => $r['annullato_il'], 'annullatoDa' => $r['annullato_da'], 'righe' => (int)$r['n'], 'conflitti' => (int)$r['nc2'],
        'giacenze' => json_decode((string)$r['giacenze'], true) ?: [], 'project' => isset($PRJ[$r['vc']]) ? 1 : 0],
        $pdo->query("SELECT s.*, v.codice vc, v.descrizione vd, n.codice nc, n.descrizione nd, (SELECT COUNT(*) FROM art_sostituzioni_righe r WHERE r.sost_id = s.id AND r.azione <> 'conflitto') n,
            (SELECT COUNT(*) FROM art_sostituzioni_righe r WHERE r.sost_id = s.id AND r.azione = 'conflitto') nc2 FROM art_sostituzioni s JOIN articoli v ON v.id = s.vecchio_id JOIN articoli n ON n.id = s.nuovo_id
            WHERE s.azienda_id = $az ORDER BY s.id DESC LIMIT 500")->fetchAll());
}

function as_api(string $a): void
{
    $az = AZ(); $pdo = db();
    $u = richiedi(); if (!puo($u, 'art_indizi', 'M')) errore('Serve l\'accesso agli indizi sugli articoli (Modifica).', 403);
    $mod = function () use ($u) { if (!puo($u, acq_funzione(), 'M')) errore('Per sostituire un articolo serve la modifica dell\'anagrafica articoli.', 403); };
    $in = input();
    switch ($a) {
    case 'as_dati':
        json_out(['registro' => as_registro($az), 'soglia' => as_soglia($az), 'puoSostituire' => puo($u, acq_funzione(), 'M') ? 1 : 0]);
    case 'as_cerca':
        if (isset($in['soglia'])) { $s = (float)str_replace(',', '.', (string)$in['soglia']); if ($s < 0.5 || $s > 1) errore('La soglia va da 0,5 a 1.');
            $pdo->prepare("INSERT INTO impostazioni (chiave, valore) VALUES (?, ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)")->execute(["as_soglia_$az", (string)$s]); }
        json_out(as_simili($az));
    case 'as_escludi':
        $x = (int)($in['a'] ?? 0); $y = (int)($in['b'] ?? 0); della_azienda('articoli', $x, 'Articolo'); della_azienda('articoli', $y, 'Articolo'); if ($x === $y) errore('Scegli due articoli diversi.');
        $pdo->prepare('INSERT IGNORE INTO art_simili_esclusi (a_id, b_id, creato, creato_da) VALUES (?, ?, UTC_TIMESTAMP(), ?)')->execute([min($x, $y), max($x, $y), mb_substr($u['username'], 0, 60)]);
        json_out(['ok' => true]);
    case 'as_prova': case 'as_sostituisci':
        $mod(); $v = (int)($in['vecchio'] ?? 0); $n = (int)($in['nuovo'] ?? 0);
        $r = as_sostituisci($u, $az, $v, $n, (string)($in['motivo'] ?? ''), $a === 'as_prova');
        if ($a === 'as_sostituisci' && $r['blocchi']) errore('Sostituzione non fatta: ' . implode(' ', $r['blocchi']));
        json_out($r);
    case 'as_annulla':
        $mod(); as_annulla($u, $az, (int)($in['id'] ?? 0)); json_out(['ok' => true]);
    }
    errore('Azione sconosciuta.');
}
