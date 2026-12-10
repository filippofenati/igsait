<?php
/**
 * v277: lettura dei documenti della cartella 150 (fase 3b, passi 2 e 3).
 *
 * L'agente della cartella 150 (1.7, PC della control room) legge in sola lettura il testo dei file che il gestionale gli chiede — solo delle sezioni scelte
 * (D_Contratto, L_Verbali-Certificati, F_Contabilità; I_ se è dei verbali) dei contratti collegati — anche con il riconoscimento del testo di Windows (OCR) per
 * le scansioni, e lo manda in HTTPS al gestionale. Il gestionale estrae con regole fisse i valori che si riconoscono con certezza e li propone nella scheda del
 * contratto, con la frase da cui vengono e il file accanto: niente si scrive senza che una persona prema «Usa».
 * - arc_testi: una riga per file (impronta): stato della lettura e testo compresso, che resta al massimo TXT_GIORNI giorni (serve per il pulsante dell'IA e per
 *   rifare l'estrazione) e poi si cancella; l'esito resta, così il file non si rilegge.
 * - arc_estratti: le proposte (regole fisse o IA), per contratto, con stato proposta / usata / scartata.
 * - IA (punto doc_dati): solo su pulsante; ogni valore deve avere la frase esatta del documento, che il programma ritrova nel testo, altrimenti lo scarta.
 */
declare(strict_types=1);

const TXT_GIORNI = 45;
const TXT_SEZIONI = 'D,L,F';
const TXT_EST = '/\.(pdf|p7m|docx|xlsx|xlsm|txt|doc|xls)$/i';
const TXT_STATI = ['letto' => 'testo letto', 'ocr' => 'letto con il riconoscimento del testo (OCR)', 'vuoto' => 'senza testo (scansione non leggibile)', 'non_leggibile' => 'formato non leggibile', 'errore' => 'errore di lettura'];
const TXT_MESI = ['gennaio' => 1, 'febbraio' => 2, 'marzo' => 3, 'aprile' => 4, 'maggio' => 5, 'giugno' => 6, 'luglio' => 7, 'agosto' => 8, 'settembre' => 9, 'ottobre' => 10, 'novembre' => 11, 'dicembre' => 12];
/** Tipi di documento riconosciuti dal testo (prime righe) e dal nome: evento del flusso. */
const TXT_DOC = [['cel', '/certificat\w*\s+(di\s+)?esecuzione\s+(dei\s+)?lavori|\bC\.?E\.?L\.?\b/i'], ['conto_finale', '/conto\s+finale/i'], ['collaudo', '/certificat\w*\s+di\s+(collaudo|regolare\s+esecuzione)|\bC\.?R\.?E\.?\b/i'],
    ['ultimazione', '/(certificat\w*|verbale)\s+di\s+ultimazione/i'], ['sospensione', '/verbale\s+di\s+sospensione/i'],
    ['ripresa', '/verbale\s+di\s+ripresa/i'], ['consegna', '/verbale\s+di\s+consegna/i'],
    ['certificato', '/certificat\w*\s+di\s+pagamento/i'], ['sal', '/stato\s+(di\s+)?avanzamento\s+(dei\s+)?lavori|\bS\.?A\.?L\.?\s*(n\.?|n°|nr\.?)\s*\d/i']];
/** Campi del contratto che si riconoscono con certezza nei documenti del contratto (sezione D). */
const TXT_CAMPI = ['ribasso' => '/ribasso[^\n%]{0,80}?(\d{1,2}[,.]\d{1,5})\s*%/i', 'oneri_sicurezza' => '/oneri\s+(per\s+la\s+|della\s+)?sicurezza[^\n€]{0,80}?(?:€|euro)\s*([\d.]+,\d{2})/i',
    'importo_base' => '/importo\s+(complessivo\s+)?(a\s+base\s+(di\s+)?(gara|asta)|dei\s+lavori\s+a\s+base)[^\n€]{0,80}?(?:€|euro)\s*([\d.]+,\d{2})/i',
    'consegna_giorni' => '/consegna[^\n]{0,60}?entro\s+(\d{1,3})\s+giorni/i', 'durata_giorni' => '/(?:durata|tempo\s+utile)[^\n]{0,80}?(\d{2,4})\s*\(?[a-z ]*\)?\s*giorni\s+(naturali|solari)/i',
    'penale_permille' => '/penale[^\n]{0,120}?(\d(?:[,.]\d{1,2})?)\s*(?:‰|per\s*mille)/i', 'repertorio' => '/\b(?:rep\.?|repertorio)\s*(?:n\.?|n°)?\s*([0-9][0-9\/\-.]{0,20})/i'];

function txt_attivo(): bool { return tabella_esiste('arc_estratti'); }

function txt_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS arc_testi (file_id INT NOT NULL PRIMARY KEY, stato VARCHAR(14) NOT NULL, metodo VARCHAR(8) NOT NULL DEFAULT '', pagine SMALLINT NULL, caratteri INT NOT NULL DEFAULT 0,
        testo MEDIUMBLOB NULL, letto DATETIME NOT NULL, errore VARCHAR(300) NOT NULL DEFAULT '', KEY k_arct_s (stato, letto),
        CONSTRAINT fk_arct_f FOREIGN KEY (file_id) REFERENCES arc_file(id) ON DELETE CASCADE, CONSTRAINT ck_arct_s CHECK (stato IN ('letto', 'ocr', 'vuoto', 'non_leggibile', 'errore'))) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS arc_estratti (id INT AUTO_INCREMENT PRIMARY KEY, chiave VARCHAR(150) NOT NULL, file_id INT NOT NULL, posizione_id INT NULL, aq_id INT NULL, att_id INT NULL,
        tipo VARCHAR(16) NOT NULL, valore VARCHAR(300) NOT NULL DEFAULT '', dati VARCHAR(2000) NOT NULL DEFAULT '{}', frase VARCHAR(600) NOT NULL DEFAULT '', origine VARCHAR(6) NOT NULL DEFAULT 'regole',
        stato VARCHAR(10) NOT NULL DEFAULT 'proposta', creato DATETIME NOT NULL, deciso DATETIME NULL, deciso_da VARCHAR(60) NOT NULL DEFAULT '',
        UNIQUE KEY u_arce (chiave), KEY k_arce_aq (aq_id, stato), KEY k_arce_att (att_id, stato), KEY k_arce_f (file_id),
        CONSTRAINT fk_arce_f FOREIGN KEY (file_id) REFERENCES arc_file(id) ON DELETE CASCADE, CONSTRAINT fk_arce_p FOREIGN KEY (posizione_id) REFERENCES arc_posizioni(id) ON DELETE SET NULL,
        CONSTRAINT fk_arce_aq FOREIGN KEY (aq_id) REFERENCES str_accordi_quadro(id) ON DELETE CASCADE, CONSTRAINT fk_arce_att FOREIGN KEY (att_id) REFERENCES str_attuativi(id) ON DELETE CASCADE,
        CONSTRAINT ck_arce_c CHECK ((aq_id IS NULL) <> (att_id IS NULL)), CONSTRAINT ck_arce_s CHECK (stato IN ('proposta', 'usata', 'scartata')), CONSTRAINT ck_arce_o CHECK (origine IN ('regole', 'ia'))) $T");
}

/** Contratto di una cartella (la cartella collegata più vicina risalendo) e se la cartella è in una sezione da leggere. */
function txt_contratto_cartella(int $cid): ?array
{
    static $M = []; if (array_key_exists($cid, $M)) return $M[$cid]; $A = arc_albero(); if (!$cid || !isset($A[$cid])) return $M[$cid] = null;
    [$p, , $aq, $att] = $A[$cid]; if ($aq) return $M[$cid] = ['aq', (int)$aq]; if ($att) return $M[$cid] = ['att', (int)$att];
    return $M[$cid] = $p ? txt_contratto_cartella((int)$p) : null;   // v283: memoria anche delle cartelle intermedie (prima si risaliva l'albero per ogni cartella)
}
function txt_cartella_da_leggere(int $cid): bool
{
    static $M = [], $S = null; if (isset($M[$cid])) return $M[$cid]; $S ??= array_filter(array_map('trim', explode(',', impostazione('txt_sezioni', TXT_SEZIONI))));
    $s = arc_sez($cid); if ($s === '') return $M[$cid] = false; if (in_array($s, $S, true)) return $M[$cid] = true;
    if ($s === 'I') { $A = arc_albero(); $c = $cid; $n = 0; while ($c && isset($A[$c]) && $n++ < 40) { if (preg_match('/^I_/', $A[$c][1])) return $M[$cid] = (bool)preg_match('/verbal/i', $A[$c][1]); $c = (int)$A[$c][0]; } }
    return $M[$cid] = false;
}
/** Cartelle da leggere (sezioni scelte dei contratti collegati). */
function txt_cartelle(): array
{
    $C = []; foreach (arc_albero() as $cid => $x) if (txt_contratto_cartella((int)$cid) && txt_cartella_da_leggere((int)$cid)) $C[] = (int)$cid; return $C;
}

/** Ordine per l'agente: file da leggere (uno per impronta), dai contratti non conclusi. */
function txt_ordine(int $max = 120): array
{
    if (!txt_attivo() || impostazione('txt_attivo', '1') !== '1') return ['file' => []];
    $C = txt_cartelle(); if (!$C) return ['file' => []];
    $pdo = db(); $out = []; $P = $pdo->prepare('SELECT cartella_id, nome FROM arc_posizioni WHERE id = ?');
    foreach (function_exists('ep_da_leggere') ? ep_da_leggere(min(40, $max)) : [] as [$fid, $pid]) { $P->execute([$pid]); $p = $P->fetch(); if ($p) $out[] = ['id' => $fid, 'percorso' => ltrim(arc_percorso((int)$p['cartella_id']) . '\\' . $p['nome'], '\\'), 'maxPagine' => 200, 'maxCaratteri' => 1500000]; }   // v283: prima gli elenchi prezzi, per intero
    if (count($out) >= $max) return ['file' => $out, 'ocr' => impostazione('txt_ocr', '1') === '1', 'maxPagine' => 20, 'maxCaratteri' => 400000];
    $st = $pdo->query('SELECT p.file_id, MIN(p.id) pid FROM arc_posizioni p JOIN arc_file f ON f.id = p.file_id LEFT JOIN arc_testi t ON t.file_id = p.file_id
        WHERE t.file_id IS NULL AND f.dimensione BETWEEN 1 AND 60000000 AND p.cartella_id IN (' . implode(',', $C) . ") AND p.nome REGEXP '\\\\.(pdf|p7m|docx|xlsx|xlsm|txt|doc|xls)$'
        GROUP BY p.file_id ORDER BY MAX(p.modificato) DESC LIMIT " . (int)($max - count($out)));
    $gia = array_flip(array_column($out, 'id'));
    foreach ($st as $r) { if (isset($gia[(int)$r['file_id']])) continue; $P->execute([$r['pid']]); $p = $P->fetch(); if (!$p) continue; $out[] = ['id' => (int)$r['file_id'], 'percorso' => ltrim(arc_percorso((int)$p['cartella_id']) . '\\' . $p['nome'], '\\')]; }
    $out = txt_bloccati($out);
    return ['file' => $out, 'ocr' => impostazione('txt_ocr', '1') === '1', 'maxPagine' => 20, 'maxCaratteri' => 400000];
}
function txt_da_leggere(): int
{
    $C = txt_cartelle(); if (!$C) return 0;
    return (int)db()->query('SELECT COUNT(DISTINCT p.file_id) FROM arc_posizioni p JOIN arc_file f ON f.id = p.file_id LEFT JOIN arc_testi t ON t.file_id = p.file_id WHERE t.file_id IS NULL AND f.dimensione BETWEEN 1 AND 60000000 AND p.cartella_id IN ('
        . implode(',', $C) . ") AND p.nome REGEXP '\\\\.(pdf|p7m|docx|xlsx|xlsm|txt|doc|xls)$'")->fetchColumn();
}

/** Testi mandati dall'agente: si salvano (compressi, per TXT_GIORNI giorni) e si estraggono le proposte per ogni contratto in cui il file compare. */
function txt_lotto(array $in): array
{
    $pdo = db(); $n = 0; $prop = 0; txt_segna('txt_ultimo_lotto', gmdate('Y-m-d H:i:s') . ' · ' . count((array)($in['file'] ?? [])) . ' file');
    $ins = $pdo->prepare('INSERT INTO arc_testi (file_id, stato, metodo, pagine, caratteri, testo, letto, errore) VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)
        ON DUPLICATE KEY UPDATE stato = VALUES(stato), metodo = VALUES(metodo), pagine = VALUES(pagine), caratteri = VALUES(caratteri), testo = VALUES(testo), letto = VALUES(letto), errore = VALUES(errore)');
    foreach ((array)($in['file'] ?? []) as $f) {
        $id = (int)($f['id'] ?? 0); if (!$id || !$pdo->query("SELECT 1 FROM arc_file WHERE id = $id")->fetchColumn()) continue;
        $s = (string)($f['stato'] ?? 'errore'); if (!isset(TXT_STATI[$s])) $s = 'errore';
        $t = mb_substr((string)($f['testo'] ?? ''), 0, 1500000); $t = trim(str_replace("\r", '', $t));
        if (in_array($s, ['letto', 'ocr'], true) && mb_strlen($t) < 30) $s = 'vuoto';
        $ins->execute([$id, $s, mb_substr((string)($f['metodo'] ?? ''), 0, 8), isset($f['pagine']) ? min(32000, (int)$f['pagine']) : null, mb_strlen($t), $t !== '' ? gzcompress($t, 6) : null, mb_substr((string)($f['errore'] ?? ''), 0, 300)]);
        $n++; if ($t !== '' && in_array($s, ['letto', 'ocr'], true)) $prop += txt_estrai_file($id, $t);
    }
    $pdo->exec('UPDATE arc_testi SET testo = NULL WHERE testo IS NOT NULL AND letto < UTC_TIMESTAMP() - INTERVAL ' . TXT_GIORNI . ' DAY');
    return ['ok' => true, 'ricevuti' => $n, 'proposte' => $prop, 'restano' => txt_da_leggere()];
}

/* ---------------- estrazione con regole fisse ---------------- */

function txt_num(string $s): ?float { $s = str_replace('.', '', trim($s)); $s = str_replace(',', '.', $s); return is_numeric($s) ? (float)$s : null; }
/** Date nel testo: [posizione, aaaa-mm-gg, testo trovato]. */
function txt_date(string $t): array
{
    $D = []; $mesi = implode('|', array_keys(TXT_MESI));
    preg_match_all('/(?<!\d)(\d{1,2})\s*[\/.\-]\s*(\d{1,2})\s*[\/.\-]\s*(20\d\d|19\d\d)(?!\d)/', $t, $M, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
    foreach ($M as $m) if (checkdate((int)$m[2][0], (int)$m[1][0], (int)$m[3][0])) $D[] = [$m[0][1], sprintf('%04d-%02d-%02d', $m[3][0], $m[2][0], $m[1][0]), $m[0][0]];
    preg_match_all('/(?<!\d)(\d{1,2})(?:°|º)?\s+(' . $mesi . ')\s+(20\d\d|19\d\d)/iu', $t, $M, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
    foreach ($M as $m) { $mm = TXT_MESI[mb_strtolower($m[2][0])]; if (checkdate($mm, (int)$m[1][0], (int)$m[3][0])) $D[] = [$m[0][1], sprintf('%04d-%02d-%02d', $m[3][0], $mm, $m[1][0]), $m[0][0]]; }
    usort($D, fn($a, $b) => $a[0] <=> $b[0]); return $D;
}
/** La frase (riga) intorno a una posizione del testo. */
function txt_frase(string $t, int $pos, int $len = 0): string
{
    $a = strrpos(substr($t, 0, $pos), "\n"); $a = $a === false ? max(0, $pos - 160) : $a + 1; if ($pos - $a > 250) $a = $pos - 200;
    $b = strpos($t, "\n", $pos + $len); $b = $b === false ? min(strlen($t), $pos + $len + 200) : $b; if ($b - $pos > 300) $b = $pos + $len + 250;
    return trim(mb_substr(preg_replace('/\s+/u', ' ', mb_convert_encoding(substr($t, $a, $b - $a), 'UTF-8', 'UTF-8')), 0, 590));
}
/** Proposte da un testo: tipo di documento (evento con data, numero, importo), CIG/CUP, campi del contratto, righe del CEL. Ogni proposta ha la sua frase. */
function txt_estrai(string $t, string $nome, string $sez): array
{
    $P = []; $testa = mb_substr($t, 0, 2500); $doc = null;
    $posDoc = 0; foreach (TXT_DOC as [$e, $re]) { if (preg_match($re, $testa, $m, PREG_OFFSET_CAPTURE)) { $doc = $e; $posDoc = $m[0][1]; break; } if (preg_match($re, $nome)) { $doc = $e; break; } }
    if ($doc && in_array($sez, ['L', 'I', 'F', 'M'], true)) {
        $D = txt_date($t); $data = null; $fd = '';
        if (preg_match('/(in\s+data|addì|addi|il\s+giorno|lì|li,|data\s*:)\s*/iu', $t, $m, PREG_OFFSET_CAPTURE)) foreach ($D as $d) if ($d[0] >= $m[0][1] && $d[0] - $m[0][1] < 60) { $data = $d[1]; $fd = txt_frase($t, $d[0], strlen($d[2])); break; }
        if (!$data && $D) { $data = $D[0][1]; $fd = txt_frase($t, $D[0][0], strlen($D[0][2])); }
        $num = ''; $fn = '';
        if (in_array($doc, ['sal', 'certificato'], true) && (preg_match('/stato\s+(?:di\s+)?avanzamento\s+(?:dei\s+)?lavori\s*(?:n\.?|nr\.?|n°|numero)?\s*(\d{1,3})\b/i', $t, $m, PREG_OFFSET_CAPTURE)
            || preg_match('/\bS\.?A\.?L\.?\s*(?:n\.?|n°|nr\.?)?\s*(\d{1,3})\b/i', $t, $m, PREG_OFFSET_CAPTURE) || preg_match('/certificat\w*\s+di\s+pagamento\s*(?:n\.?|n°|nr\.?)\s*(\d{1,3})/i', $t, $m, PREG_OFFSET_CAPTURE))) { $num = (string)(int)$m[1][0]; $fn = txt_frase($t, $m[0][1], strlen($m[0][0])); }
        $imp = null; $fi = '';
        if (in_array($doc, ['sal', 'certificato', 'conto_finale', 'cel'], true) && preg_match('/(importo\s+(netto|del\s+presente|complessivo|da\s+pagare|della\s+rata|lavori\s+eseguiti)|ammontare|totale\s+(netto|lavori)|a\s+pagare|si\s+pu[oò]\s+pagare)[^\n€\d]{0,80}(?:€|euro)?\s*([\d.]{1,15},\d{2})/iu', $t, $m, PREG_OFFSET_CAPTURE))
            { $imp = txt_num($m[3][0]); $fi = txt_frase($t, $m[0][1], strlen($m[0][0])); }
        $P[] = ['tipo' => 'evento', 'valore' => $doc . '|' . $num . '|' . $data, 'dati' => ['evento' => $doc, 'data' => $data, 'numero' => $num, 'importo' => $imp], 'frase' => trim(txt_frase($t, $posDoc) . ($fd && !str_contains(txt_frase($t, $posDoc), $fd) ? ' … ' . $fd : '') . ($fn ? ' … ' . $fn : '') . ($fi ? ' … ' . $fi : ''))];
        if ($doc === 'cel') {   // righe del CEL: categoria con l'importo sulla stessa riga
            foreach (preg_split('/\n/', $t) as $riga) if (preg_match('/\b(O[GS])\s*-?\s*(\d{1,2})(?:\s*-?\s*([AB]))?\b/', $riga, $c) && preg_match_all('/(?<![\d.,])(\d{1,3}(?:\.\d{3})+,\d{2}|\d{4,9},\d{2})(?![\d])/', $riga, $I)) {
                $cod = $c[1] . ' ' . (int)$c[2] . (isset($c[3]) && $c[3] !== '' ? '-' . $c[3] : ''); if (!isset(APL_SOA[$cod])) continue;
                $v = max(array_map('txt_num', $I[1])); $cl = '';
                if (preg_match('/\b(VIII|VII|VI|IV|V|III|II|I)(?:\s*-?\s*(bis))?\b/i', preg_replace('/\b(O[GS])\s*-?\s*\d+(\s*-?\s*[AB]\b)?/', '', $riga), $k)) $cl = strtoupper($k[1]) . (!empty($k[2]) ? '-bis' : '');
                $P[] = ['tipo' => 'cel_riga', 'valore' => $cod . '|' . $v, 'dati' => ['soa' => $cod, 'importo' => $v, 'classifica' => array_key_exists($cl, APL_CLASSIFICHE) ? $cl : '', 'data' => $data], 'frase' => mb_substr(trim(preg_replace('/\s+/u', ' ', $riga)), 0, 590)]; }
        }
    }
    if (preg_match('/\bC\.?I\.?G\.?\s*(?:n\.?|:|-)?\s*([A-Z0-9]{10})\b/', $t, $m, PREG_OFFSET_CAPTURE) && preg_match('/\d/', $m[1][0])) $P[] = ['tipo' => 'cig', 'valore' => $m[1][0], 'dati' => [], 'frase' => txt_frase($t, $m[0][1], strlen($m[0][0]))];
    if (preg_match('/\bC\.?U\.?P\.?\s*(?:n\.?|:|-)?\s*([A-Z][0-9]{2}[A-Z][0-9]{2}[0-9A-Z]{9})\b/', $t, $m, PREG_OFFSET_CAPTURE)) $P[] = ['tipo' => 'cup', 'valore' => $m[1][0], 'dati' => [], 'frase' => txt_frase($t, $m[0][1], strlen($m[0][0]))];
    if ($sez === 'D') foreach (TXT_CAMPI as $c => $re) if (preg_match($re, $t, $m, PREG_OFFSET_CAPTURE)) { $g = $m[count($m) - 1][0]; if ($c === 'durata_giorni') $g = $m[1][0];
        $v = in_array($c, ['repertorio'], true) ? trim($g, ' .-/') : (in_array($c, ['consegna_giorni', 'durata_giorni'], true) ? (string)(int)$g : (string)txt_num($g)); if ($v === '' || $v === '0') continue;
        $P[] = ['tipo' => 'campo', 'valore' => $c . '|' . $v, 'dati' => ['campo' => $c, 'valore' => $v, 'etichetta' => APL_CAMPI[$c][0]], 'frase' => txt_frase($t, $m[0][1], strlen($m[0][0]))]; }
    if (preg_match('/riserv[ae]\s*(?:n\.?|n°)\s*(\d{1,3})/i', $t, $m, PREG_OFFSET_CAPTURE)) {
        $imp = preg_match('/riserv[ae][^\n]{0,200}?(?:€|euro)\s*([\d.]{1,15},\d{2})/iu', $t, $k) ? txt_num($k[1]) : null;
        $P[] = ['tipo' => 'riserva', 'valore' => (string)(int)$m[1][0], 'dati' => ['numero' => (int)$m[1][0], 'importo' => $imp], 'frase' => txt_frase($t, $m[0][1], strlen($m[0][0]))]; }
    return $P;
}
/** Estrae le proposte di un file per ogni contratto in cui compare (cartelle da leggere) e le salva come «proposta» se non ci sono già. */
function txt_estrai_file(int $fid, string $t, string $origine = 'regole', ?array $P0 = null): int
{
    $pdo = db(); $n = 0;
    $ins = $pdo->prepare("INSERT IGNORE INTO arc_estratti (chiave, file_id, posizione_id, aq_id, att_id, tipo, valore, dati, frase, origine, stato, creato) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'proposta', UTC_TIMESTAMP())");
    $visti = [];
    foreach ($pdo->query("SELECT id, cartella_id, nome FROM arc_posizioni WHERE file_id = $fid") as $p) {
        $k = txt_contratto_cartella((int)$p['cartella_id']); if (!$k || !txt_cartella_da_leggere((int)$p['cartella_id'])) continue; if (isset($visti[$k[0] . $k[1]])) continue; $visti[$k[0] . $k[1]] = 1;
        $tab = $k[0] === 'aq' ? 'str_accordi_quadro' : 'str_attuativi'; $c = $pdo->query("SELECT cig, cup FROM $tab WHERE id = " . $k[1])->fetch() ?: ['cig' => '', 'cup' => ''];
        foreach ($P0 ?? txt_estrai($t, $p['nome'], arc_sez((int)$p['cartella_id'])) as $x) {
            if (in_array($x['tipo'], ['cig', 'cup'], true) && trim((string)$c[$x['tipo']]) !== '') continue;   // si propone solo se il contratto non l'ha (un CIG diverso nei documenti è spesso di un altro lotto)
            $ch = substr(hash('sha256', $fid . '|' . $k[0] . $k[1] . '|' . $x['tipo'] . '|' . $x['valore']), 0, 40) . '|' . $origine;
            $ins->execute([$ch, $fid, (int)$p['id'], $k[0] === 'aq' ? $k[1] : null, $k[0] === 'att' ? $k[1] : null, $x['tipo'], mb_substr((string)$x['valore'], 0, 300), json_encode($x['dati'], JSON_UNESCAPED_UNICODE), mb_substr((string)$x['frase'], 0, 600), $origine]);
            $n += $ins->rowCount(); }
    }
    return $n;
}

/* ---------------- proposte nella scheda del contratto ---------------- */

function txt_contratto(string $t, int $id): array
{
    $col = $t === 'aq' ? 'aq_id' : 'att_id'; $pdo = db();
    $R = $pdo->query("SELECT e.*, p.nome pnome, p.cartella_id, x.stato tstato, x.testo IS NOT NULL ha_testo FROM arc_estratti e LEFT JOIN arc_posizioni p ON p.id = e.posizione_id LEFT JOIN arc_testi x ON x.file_id = e.file_id
        WHERE e.$col = $id AND e.stato = 'proposta' ORDER BY e.tipo = 'evento' DESC, e.tipo, e.id LIMIT 300")->fetchAll();
    $L = array_map(fn($r) => ['id' => (int)$r['id'], 'tipo' => $r['tipo'], 'valore' => $r['valore'], 'dati' => json_decode($r['dati'], true) ?: [], 'frase' => $r['frase'], 'origine' => $r['origine'],
        'fileId' => (int)$r['file_id'], 'arcId' => $r['posizione_id'] ? (int)$r['posizione_id'] : null, 'file' => $r['posizione_id'] ? ltrim(arc_percorso((int)$r['cartella_id']) . '\\' . $r['pnome'], '\\') : '', 'ocr' => $r['tstato'] === 'ocr', 'haTesto' => (bool)$r['ha_testo']], $R);
    $ids = []; foreach (arc_albero() as $cid => [, , $aq, $att]) if (($t === 'aq' ? $aq : $att) === $id) $ids[] = (int)$cid;
    $S = ['file' => 0, 'daLeggere' => 0] + array_fill_keys(array_keys(TXT_STATI), 0);
    if ($ids) { $C = array_values(array_filter(arc_sotto($ids), fn($c) => txt_cartella_da_leggere((int)$c)));
        if ($C) foreach ($pdo->query("SELECT x.stato, COUNT(DISTINCT p.file_id) n FROM arc_posizioni p LEFT JOIN arc_testi x ON x.file_id = p.file_id WHERE p.cartella_id IN (" . implode(',', $C) . ") AND p.nome REGEXP '\\\\.(pdf|p7m|docx|xlsx|xlsm|txt|doc|xls)$' GROUP BY x.stato") as $r) {
            $S['file'] += (int)$r['n']; $S[$r['stato'] ?? 'daLeggere'] += (int)$r['n']; } }
    return ['proposte' => $L, 'lettura' => $S, 'ia' => ia_attivo('doc_dati'), 'campi' => array_map(fn($c) => $c[0], APL_CAMPI)];
}
/** Decisione su una proposta: «usata» (dopo aver registrato l'evento, la riga del CEL o il campo) o «scartata». Usa direttamente: CIG/CUP vuoti, campi del contratto vuoti, righe del CEL. */
function txt_decidi(int $az, array $in, array $u): array
{
    $pdo = db(); $id = (int)($in['id'] ?? 0);
    $e = $pdo->query("SELECT e.* FROM arc_estratti e LEFT JOIN str_accordi_quadro a ON a.id = e.aq_id LEFT JOIN str_attuativi t ON t.id = e.att_id WHERE e.id = $id AND COALESCE(a.azienda_id, t.azienda_id) = $az")->fetch();
    if (!$e) errore('Proposta non trovata.'); $azione = (string)($in['azione'] ?? '');
    $t = $e['aq_id'] ? 'aq' : 'att'; $cid = (int)($e['aq_id'] ?: $e['att_id']); $D = json_decode($e['dati'], true) ?: []; $esito = '';
    if ($azione === 'applica') {
        if (in_array($e['tipo'], ['cig', 'cup'], true)) { $tab = $t === 'aq' ? 'str_accordi_quadro' : 'str_attuativi'; $col = $e['tipo'];
            $v = (string)$pdo->query("SELECT COALESCE($col, '') FROM $tab WHERE id = $cid")->fetchColumn(); if (trim($v) !== '' && strtoupper(trim($v)) !== $e['valore']) errore('Il contratto ha già un ' . strtoupper($col) . ' diverso (' . $v . '): correggilo a mano dalla scheda se serve.');
            $pdo->prepare("UPDATE $tab SET $col = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?")->execute([$e['valore'], $u['username'], $cid]); $esito = strtoupper($col) . ' scritto nel contratto'; }
        elseif ($e['tipo'] === 'campo') { $c = (string)($D['campo'] ?? ''); if (!isset(TXT_CAMPI[$c])) errore('Campo non valido.'); [$lab, $tipo] = APL_CAMPI[$c];
            $v = $tipo === 'int' ? (int)$D['valore'] : ($tipo === 'testo:60' ? mb_substr((string)$D['valore'], 0, 60) : apl_num($D['valore'], $lab, 0, $tipo === 'pct' ? 100 : 999999999999));
            $k = $t === 'aq' ? 'aq_id' : 'att_id'; $cur = apl_valori($t, $cid)['valori'][$c] ?? null; if ($cur !== null && (string)$cur !== '' && (float)$cur != (float)$v && (string)$cur !== (string)$v) errore("$lab è già indicato nel contratto ($cur): correggilo a mano dai dati del contratto se serve.");
            $pdo->prepare("INSERT INTO str_appalto ($k, $c, aggiornato, aggiornato_da) VALUES (?, ?, UTC_TIMESTAMP(), ?) ON DUPLICATE KEY UPDATE $c = COALESCE($c, VALUES($c)), aggiornato = VALUES(aggiornato), aggiornato_da = VALUES(aggiornato_da)")->execute([$cid, $v, $u['username']]);
            $esito = "$lab scritto nei dati del contratto"; }
        elseif ($e['tipo'] === 'cel_riga') { $col = $t === 'aq' ? 'aq_id' : 'att_id';
            $ev = (int)$pdo->query("SELECT id FROM flu_eventi WHERE $col = $cid AND evento = 'cel' AND (arc_posizione_id = " . (int)$e['posizione_id'] . ' OR ' . (int)$e['posizione_id'] . " = 0) ORDER BY id DESC LIMIT 1")->fetchColumn();
            if (!$ev) { $d = (string)($in['data'] ?? ($D['data'] ?? '')); if (!preg_match('/^\d{4}-\d\d-\d\d$/', $d)) errore('Indica la data del CEL.');
                $ev = flu_evento_salva($t, $cid, ['evento' => 'cel', 'data' => $d, 'arcId' => $e['posizione_id']], $u['username']); }
            qua_cel_riga_salva($az, ['eventoId' => $ev, 'soa' => $D['soa'], 'classifica' => $D['classifica'] ?? '', 'importo' => (string)($in['importo'] ?? '') !== '' ? $in['importo'] : $D['importo'], 'quota' => $in['quota'] ?? null], $u['username']); $esito = 'riga del CEL registrata';
            $pdo->prepare("UPDATE arc_estratti SET stato = 'usata', deciso = UTC_TIMESTAMP(), deciso_da = ? WHERE file_id = ? AND $col = ? AND tipo = 'evento' AND valore LIKE 'cel|%' AND stato = 'proposta'")->execute([$u['username'], (int)$e['file_id'], $cid]); }
        elseif (!in_array($e['tipo'], ['evento', 'riserva'], true)) errore('Questa proposta si usa dalla sua finestra.');
    } elseif ($azione !== 'scarta') errore('Azione non valida.');
    $pdo->prepare("UPDATE arc_estratti SET stato = ?, deciso = UTC_TIMESTAMP(), deciso_da = ? WHERE id = ?")->execute([$azione === 'scarta' ? 'scartata' : 'usata', $u['username'], $id]);
    registra('txt_proposta', $u['username'] . ": proposta $id ({$e['tipo']} {$e['valore']}) " . ($azione === 'scarta' ? 'scartata' : 'usata') . ($esito ? " — $esito" : ''));
    return ['ok' => true, 'esito' => $esito];
}

/** IA su pulsante (punto doc_dati): legge il testo di un file del contratto e propone i valori; ogni valore deve avere la frase esatta, ritrovata nel testo. */
function txt_ia(int $az, string $t, int $cid, int $fid, array $u): array
{
    $pdo = db(); $col = $t === 'aq' ? 'aq_id' : 'att_id';
    if (!$pdo->query("SELECT 1 FROM arc_estratti WHERE file_id = $fid AND $col = $cid LIMIT 1")->fetchColumn()) {
        $ok = false; foreach ($pdo->query("SELECT cartella_id FROM arc_posizioni WHERE file_id = $fid") as $p) { $k = txt_contratto_cartella((int)$p['cartella_id']); if ($k && $k[0] === $t && $k[1] === $cid) $ok = true; }
        if (!$ok) errore('Il file non è nella cartella di questo contratto.'); }
    $x = $pdo->query("SELECT testo, stato FROM arc_testi WHERE file_id = $fid")->fetch(); if (!$x || $x['testo'] === null) errore('Il testo di questo file non è disponibile (non ancora letto o cancellato dopo ' . TXT_GIORNI . ' giorni): premi «Rileggi» e riprova dopo la prossima lettura dell\'agente.');
    $testo = gzuncompress($x['testo']); $nome = (string)$pdo->query("SELECT nome FROM arc_posizioni WHERE file_id = $fid LIMIT 1")->fetchColumn();
    $sys = "Sei l'assistente dell'ufficio contratti di un'impresa di lavori stradali. Ricevi il testo di UN documento (letto da PDF, Word, Excel o con riconoscimento del testo) della cartella di un contratto d'appalto pubblico. "
        . "Estrai SOLO i valori che il documento dice in modo esplicito, tra questi: tipo di documento e data (eventi: consegna, sospensione, ripresa, ultimazione, sal, certificato, conto_finale, collaudo, cel), numero del SAL o del certificato, importo; "
        . "CIG, CUP; campi del contratto (" . implode(', ', array_map(fn($c) => "$c = " . APL_CAMPI[$c][0], array_keys(TXT_CAMPI))) . "); righe del CEL (categoria SOA come «OG 3», classifica, importo eseguito, quota in percentuale se in raggruppamento); riserve (numero, importo). "
        . "Per OGNI valore copia nel campo «frase» le parole ESATTE del documento da cui lo prendi (al massimo 300 caratteri, senza cambiare nulla): un valore senza frase esatta verrà scartato. Se un valore non c'è, non metterlo. "
        . "Rispondi solo con JSON: {\"valori\":[{\"tipo\":\"evento|cig|cup|campo|cel_riga|riserva\",\"evento\":\"…\",\"data\":\"AAAA-MM-GG\",\"numero\":\"…\",\"importo\":123.45,\"campo\":\"…\",\"valore\":\"…\",\"soa\":\"OG 3\",\"classifica\":\"V\",\"quota\":60,\"frase\":\"…\"}]}";
    $r = ia_chiama($u, $az, 'doc_dati', "$t:$cid:$fid", $sys, [['type' => 'text', 'text' => "Nome del file: $nome\n\nTESTO DEL DOCUMENTO:\n" . mb_substr($testo, 0, 120000)]], false, 4000);
    $j = ia_json($r['testo']); if (!$j || !isset($j['valori']) || !is_array($j['valori'])) errore('Risposta dell\'IA non leggibile: riprova.');
    $norm = fn(string $s) => mb_strtolower(preg_replace('/\s+/u', ' ', $s)); $T = $norm($testo); $P = []; $scarti = 0;
    foreach ($j['valori'] as $v) { $fr = trim((string)($v['frase'] ?? '')); if ($fr === '' || mb_strlen($fr) < 4 || !str_contains($T, $norm($fr))) { $scarti++; continue; }   // la frase deve essere nel documento
        $tp = (string)($v['tipo'] ?? '');
        if ($tp === 'evento' && isset(FLU_EVENTI[$v['evento'] ?? ''])) { $d = preg_match('/^\d{4}-\d\d-\d\d$/', (string)($v['data'] ?? '')) ? $v['data'] : null; $P[] = ['tipo' => 'evento', 'valore' => $v['evento'] . '|' . ($v['numero'] ?? '') . '|' . $d, 'dati' => ['evento' => $v['evento'], 'data' => $d, 'numero' => (string)($v['numero'] ?? ''), 'importo' => is_numeric($v['importo'] ?? null) ? (float)$v['importo'] : null], 'frase' => $fr]; }
        elseif (in_array($tp, ['cig', 'cup'], true) && preg_match('/^[A-Z0-9]{10,15}$/', strtoupper((string)($v['valore'] ?? '')))) $P[] = ['tipo' => $tp, 'valore' => strtoupper((string)$v['valore']), 'dati' => [], 'frase' => $fr];
        elseif ($tp === 'campo' && isset(TXT_CAMPI[$v['campo'] ?? ''])) $P[] = ['tipo' => 'campo', 'valore' => $v['campo'] . '|' . $v['valore'], 'dati' => ['campo' => $v['campo'], 'valore' => (string)$v['valore'], 'etichetta' => APL_CAMPI[$v['campo']][0]], 'frase' => $fr];
        elseif ($tp === 'cel_riga' && isset(APL_SOA[$v['soa'] ?? '']) && is_numeric($v['importo'] ?? null)) $P[] = ['tipo' => 'cel_riga', 'valore' => $v['soa'] . '|' . $v['importo'], 'dati' => ['soa' => $v['soa'], 'importo' => (float)$v['importo'], 'classifica' => array_key_exists((string)($v['classifica'] ?? ''), APL_CLASSIFICHE) ? $v['classifica'] : '', 'quota' => is_numeric($v['quota'] ?? null) ? (float)$v['quota'] : null], 'frase' => $fr];
        elseif ($tp === 'riserva' && is_numeric($v['numero'] ?? null)) $P[] = ['tipo' => 'riserva', 'valore' => (string)(int)$v['numero'], 'dati' => ['numero' => (int)$v['numero'], 'importo' => is_numeric($v['importo'] ?? null) ? (float)$v['importo'] : null], 'frase' => $fr];
        else $scarti++; }
    $n = txt_estrai_file($fid, $testo, 'ia', $P);
    return ['proposte' => $n, 'scartate' => $scarti, 'uso' => $r['uso']];
}
/** Rileggere un file (per esempio dopo che il testo è stato cancellato o se la lettura era sbagliata): si toglie l'esito e l'agente lo rilegge. */
function txt_rileggi(int $fid, string $chi): void { db()->exec("DELETE FROM arc_testi WHERE file_id = $fid"); registra('txt_rileggi', "$chi: file $fid da rileggere"); }

/** Stato complessivo per la pagina dell'archivio. */
function txt_stato(): array
{
    $pdo = db(); $S = []; foreach ($pdo->query('SELECT stato, COUNT(*) n, SUM(testo IS NOT NULL) t FROM arc_testi GROUP BY stato') as $r) $S[$r['stato']] = (int)$r['n'];
    $P = []; foreach ($pdo->query('SELECT tipo, stato, COUNT(*) n FROM arc_estratti GROUP BY tipo, stato') as $r) $P[$r['tipo']][$r['stato']] = (int)$r['n'];
    return ['stati' => $S, 'nomi' => TXT_STATI, 'daLeggere' => txt_da_leggere(), 'proposte' => $P, 'sezioni' => impostazione('txt_sezioni', TXT_SEZIONI), 'ocr' => impostazione('txt_ocr', '1') === '1',
        'attivo' => impostazione('txt_attivo', '1') === '1', 'ultimo' => (string)$pdo->query('SELECT MAX(letto) FROM arc_testi')->fetchColumn(), 'giorni' => TXT_GIORNI];
}

/* v300: file che bloccano la lettura (l'agente li riceve ma il risultato non arriva mai, per esempio un OCR che non finisce):
 * si contano le consegne senza risultato (il conto resta finché il file non è letto). v307: il primo file non letto consegnato già due volte
 * si manda da solo; se nemmeno da solo arriva per due volte, è lui che blocca: si segna «errore» e si salta, così la coda va avanti.
 * Gli altri file non vengono mai saltati per colpa sua. Diagnosi in txt_ultimo_ordine. */
function txt_segna(string $k, string $v): void { db()->prepare('INSERT INTO impostazioni (chiave, valore) VALUES (?, ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)')->execute([$k, $v]); }
function txt_bloccati(array $out): array
{
    $C = json_decode(impostazione('txt_consegne', ''), true) ?: []; $ids = array_values(array_unique(array_merge(array_map('intval', array_column($out, 'id')), array_map('intval', array_keys($C)))));
    $fatti = $ids ? array_map('intval', db()->query('SELECT file_id FROM arc_testi WHERE file_id IN (' . implode(',', $ids) . ')')->fetchAll(PDO::FETCH_COLUMN)) : [];
    foreach ($C as $id => $n) if (in_array((int)$id, $fatti, true)) unset($C[$id]);   // letti: si tolgono dal conto
    $nota = ''; $ins = db()->prepare("INSERT IGNORE INTO arc_testi (file_id, stato, metodo, caratteri, letto, errore) VALUES (?, 'errore', '', 0, UTC_TIMESTAMP(), 'la lettura si è bloccata su questo file (consegnato da solo due volte senza risultato): saltato')");
    while (true) {
        $primo = null; foreach ($out as $x) if (!in_array((int)$x['id'], $fatti, true)) { $primo = (int)$x['id']; break; }
        if ($primo === null || (int)($C[$primo] ?? 0) < 2) break;
        if ((int)$C[$primo] >= 4) {   // consegnato da solo due volte e mai letto: è lui che blocca
            $ins->execute([$primo]); unset($C[$primo]); $nota .= ' · saltato ' . $primo;
            $out = array_values(array_filter($out, fn($x) => (int)$x['id'] !== $primo)); continue;
        }
        $out = array_values(array_filter($out, fn($x) => (int)$x['id'] === $primo)); $nota .= ' · solo ' . $primo;   // consegnato due volte senza risultato: ora da solo
        break;
    }
    foreach ($out as $x) { $id = (int)$x['id']; if (!in_array($id, $fatti, true)) $C[$id] = (int)($C[$id] ?? 0) + 1; }
    if (count($C) > 2000) $C = array_slice($C, -2000, null, true);
    txt_segna('txt_consegne', json_encode((object)$C));
    txt_segna('txt_ultimo_ordine', gmdate('Y-m-d H:i:s') . ' · ' . count($out) . ' file' . $nota);
    return $out;
}
