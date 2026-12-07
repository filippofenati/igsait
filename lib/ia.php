<?php
/**
 * v236 — Intelligenza artificiale (Claude, Anthropic): un solo punto di accesso per tutto il programma.
 * - Si usa SOLO dai punti elencati in IA_PUNTI, SOLO su pulsante premuto da un utente (richiesta POST con il token di sessione):
 *   nessuna chiamata automatica, pianificata o in background. Ogni punto si può spegnere in Amministrazione → Intelligenza artificiale.
 * - Chiave API cifrata nelle impostazioni (ia_chiave), mai nei file; modello e prezzi modificabili; ogni chiamata è registrata (ia_chiamate)
 *   con utente, punto, pratica, token, ricerche web, costo stimato, durata ed esito.
 */
if (!defined('PREVISTO')) exit;

/** Punti in cui il programma usa l'IA: [nome, dove, cosa fa, dati inviati, ricerca web]. Un punto non elencato qui non può chiamare l'IA. */
const IA_PUNTI = [
    'cd_contestazione' => ['Bozza della contestazione disciplinare', 'Personale → Contestazioni disciplinari → pratica → «Contestazione» → pulsante «🤖 Prepara la bozza con l\'IA»',
        'Scrive la bozza del testo della contestazione (fatti e norme violate) e, a parte, un parere sintetico con le fonti (norme, CCNL, giurisprudenza con il link).',
        'Fatto, data, luogo, chat della pratica, articoli disciplinari del CCNL scelto, precedenti disciplinari degli ultimi 2 anni, due lettere aziendali come esempio di stile. Nome, codice fiscale e indirizzo del lavoratore NON si inviano: diventa [LAVORATORE]; i nomi dei dipendenti e di chi ha fatto la richiesta sono sostituiti, dei testimoni si invia solo il numero e degli esempi solo il corpo (senza destinatari e indirizzi). Nomi di persone esterne scritti nel fatto restano: meglio non scriverli.', 1],
    'cd_provvedimento' => ['Bozza del provvedimento disciplinare', 'Personale → Contestazioni disciplinari → pratica → «Provvedimento» → pulsante «🤖 Prepara la bozza con l\'IA»',
        'Scrive la bozza della motivazione del provvedimento (valutazione delle giustificazioni, sanzione proporzionata) con il parere sintetico e le fonti.',
        'Gli stessi dati della contestazione più il testo della contestazione inviata, le giustificazioni del lavoratore e la sanzione che l\'ufficio sta valutando. Dati personali sostituiti come sopra.', 1],
    'cd_ccnl' => ['Codice disciplinare dal testo del CCNL', 'Personale → Contestazioni disciplinari → Codici disciplinari → CCNL → pulsante «🤖 Proponi dal testo del CCNL»',
        'Legge il PDF del CCNL caricato in Tabelle → CCNL e propone termini (giustificazioni, provvedimento), sanzioni massime e tabella delle infrazioni con gli articoli. Da controllare e salvare a mano.',
        'Il PDF del CCNL (documento pubblico). Nessun dato di persone.', 0],
];
const IA_MODELLO_BASE = 'claude-opus-5-5';
/** Prezzi di listino (USD per milione di token: ingresso, uscita) per famiglia di modello; ricerca web 10 USD ogni 1.000 ricerche. */
const IA_PREZZI_BASE = ['opus' => [4, 20], 'sonnet' => [2, 10], 'haiku' => [0.1, 0.5], 'ricerca' => 0.01];

function ia_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS ia_chiamate (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NULL, punto VARCHAR(20) NOT NULL, rif VARCHAR(40) NOT NULL DEFAULT '', utente VARCHAR(60) NOT NULL,
        modello VARCHAR(40) NOT NULL DEFAULT '', token_in INT NOT NULL DEFAULT 0, token_out INT NOT NULL DEFAULT 0, ricerche SMALLINT NOT NULL DEFAULT 0, costo DECIMAL(8,4) NOT NULL DEFAULT 0,
        durata_ms INT NOT NULL DEFAULT 0, esito VARCHAR(10) NOT NULL DEFAULT 'ok', errore VARCHAR(255) NOT NULL DEFAULT '', creato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY k_ia_az (azienda_id, creato), KEY k_ia_punto (punto, creato), CONSTRAINT fk_ia_az FOREIGN KEY (azienda_id) REFERENCES aziende(id) ON DELETE SET NULL,
        CONSTRAINT ck_ia_esito CHECK (esito IN ('ok', 'errore'))) $T");
}
function ia_cfg(): array
{
    $p = json_decode(impostazione('ia_punti', ''), true); $pr = json_decode(impostazione('ia_prezzi', ''), true);
    $att = []; foreach (IA_PUNTI as $k => $x) $att[$k] = is_array($p) && isset($p[$k]) ? (int)$p[$k] : 1;
    return ['chiave' => impostazione('ia_chiave', '') !== '', 'modello' => impostazione('ia_modello', '') ?: IA_MODELLO_BASE, 'punti' => $att,
        'prezzi' => is_array($pr) ? array_replace(IA_PREZZI_BASE, $pr) : IA_PREZZI_BASE, 'limiteMese' => (float)(impostazione('ia_limite_mese', '') ?: 50)];
}
function ia_attivo(string $punto): bool { $c = ia_cfg(); return $c['chiave'] && !empty($c['punti'][$punto]); }
function ia_costo(string $modello, int $in, int $out, int $ric, array $P): float
{
    $f = str_contains($modello, 'haiku') ? 'haiku' : (str_contains($modello, 'sonnet') ? 'sonnet' : 'opus');
    return round($in / 1e6 * $P[$f][0] + $out / 1e6 * $P[$f][1] + $ric * $P['ricerca'], 4);
}
/** Speso nel mese corrente (USD stimati). */
function ia_speso_mese(): float { return (float)db()->query("SELECT COALESCE(SUM(costo), 0) FROM ia_chiamate WHERE creato >= DATE_FORMAT(UTC_TIMESTAMP(), '%Y-%m-01')")->fetchColumn(); }
/**
 * Chiamata all'IA da un punto previsto, su richiesta dell'utente. $contenuto: blocchi del messaggio (testo, documenti PDF).
 * Ritorna ['testo', 'fonti' => [[titolo, url]], 'uso' => [...]]. Errore leggibile se il punto è spento, manca la chiave o si supera il limite di spesa del mese.
 */
function ia_chiama(array $u, ?int $az, string $punto, string $rif, string $system, array $contenuto, bool $web, int $maxTok = 6000): array
{
    if (!isset(IA_PUNTI[$punto])) errore('Questo punto del programma non usa l\'intelligenza artificiale.', 403);
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') errore('L\'intelligenza artificiale si usa solo premendo il pulsante.', 405);
    $C = ia_cfg(); if (!$C['chiave']) errore('Intelligenza artificiale non configurata: l\'amministratore inserisce la chiave in Amministrazione → Intelligenza artificiale.');
    if (empty($C['punti'][$punto])) errore('L\'intelligenza artificiale è spenta per «' . IA_PUNTI[$punto][0] . '» (Amministrazione → Intelligenza artificiale).');
    if (ia_speso_mese() >= $C['limiteMese']) errore('Raggiunto il limite di spesa del mese per l\'intelligenza artificiale (' . $C['limiteMese'] . ' USD): l\'amministratore può alzarlo.');
    $k = posta_decifra(impostazione('ia_chiave', ''));
    $body = ['model' => $C['modello'], 'max_tokens' => $maxTok, 'system' => $system, 'messages' => [['role' => 'user', 'content' => $contenuto]]];
    if ($web) $body['tools'] = [['type' => 'web_search_20250305', 'name' => 'web_search', 'max_uses' => 6, 'user_location' => ['type' => 'approximate', 'country' => 'IT', 'timezone' => 'Europe/Rome']]];
    @set_time_limit(300); $t0 = microtime(true); $in = 0; $out = 0; $ric = 0; $testo = ''; $fonti = []; $err = '';
    for ($giro = 0; $giro < 4; $giro++) {   // con la ricerca web la risposta può arrivare a pezzi (pause_turn): si continua
        $ch = curl_init('https://api.anthropic.com/v1/messages');
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 240, CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_HTTPHEADER => ['x-api-key: ' . $k, 'anthropic-version: 2023-06-01', 'content-type: application/json'], CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE)]);
        $r = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $ce = curl_error($ch); curl_close($ch);
        $j = is_string($r) ? json_decode($r, true) : null;
        if ($r === false || $code !== 200 || !is_array($j)) { $err = $ce ?: ('HTTP ' . $code . ': ' . mb_substr((string)($j['error']['message'] ?? $r), 0, 180)); break; }
        $in += (int)($j['usage']['input_tokens'] ?? 0); $out += (int)($j['usage']['output_tokens'] ?? 0); $ric += (int)($j['usage']['server_tool_use']['web_search_requests'] ?? 0);
        foreach ($j['content'] ?? [] as $b) {
            if (($b['type'] ?? '') === 'text') { $testo .= $b['text']; foreach ($b['citations'] ?? [] as $c) if (!empty($c['url'])) $fonti[$c['url']] = (string)($c['title'] ?? $c['url']); }
            if (($b['type'] ?? '') === 'web_search_tool_result' && is_array($b['content'] ?? null)) foreach ($b['content'] as $w) if (!empty($w['url'])) $fonti[$w['url']] = $fonti[$w['url']] ?? (string)($w['title'] ?? $w['url']);
        }
        if (($j['stop_reason'] ?? '') !== 'pause_turn') break;
        $body['messages'][] = ['role' => 'assistant', 'content' => $j['content']];
    }
    $costo = ia_costo($C['modello'], $in, $out, $ric, $C['prezzi']);
    db()->prepare('INSERT INTO ia_chiamate (azienda_id, punto, rif, utente, modello, token_in, token_out, ricerche, costo, durata_ms, esito, errore) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$az, $punto, mb_substr($rif, 0, 40), mb_substr($u['username'], 0, 60), $C['modello'], $in, $out, $ric, $costo, (int)((microtime(true) - $t0) * 1000), $err === '' ? 'ok' : 'errore', mb_substr($err, 0, 255)]);
    if ($err !== '') errore('L\'intelligenza artificiale non ha risposto: ' . $err);
    return ['testo' => $testo, 'fonti' => array_map(fn($u, $t) => ['url' => $u, 'titolo' => $t], array_keys($fonti), $fonti), 'uso' => ['in' => $in, 'out' => $out, 'ricerche' => $ric, 'costo' => $costo, 'modello' => $C['modello']]];
}
/** JSON dalla risposta (anche dentro un blocco di codice o con testo attorno). */
function ia_json(string $t): ?array
{
    if (preg_match('/```(?:json)?\s*(\{.*\})\s*```/s', $t, $m)) $t = $m[1]; elseif (preg_match('/\{.*\}/s', $t, $m)) $t = $m[0];
    $j = json_decode($t, true); return is_array($j) ? $j : null;
}

/* ---------------- Amministrazione → Intelligenza artificiale ---------------- */
function ia_api(string $a): void
{
    $u = richiedi_amministratore();
    switch ($a) {
        case 'ia_dati':
            $C = ia_cfg();
            json_out(['cfg' => $C, 'punti' => array_map(fn($k, $p) => ['codice' => $k, 'nome' => $p[0], 'dove' => $p[1], 'cosa' => $p[2], 'dati' => $p[3], 'web' => $p[4], 'attivo' => $C['punti'][$k]], array_keys(IA_PUNTI), IA_PUNTI),
                'spesoMese' => ia_speso_mese(),
                'mesi' => db()->query("SELECT DATE_FORMAT(creato, '%Y-%m') mese, COUNT(*) n, SUM(costo) costo, SUM(ricerche) ricerche FROM ia_chiamate GROUP BY mese ORDER BY mese DESC LIMIT 12")->fetchAll(),
                'ultime' => db()->query('SELECT creato, punto, rif, utente, modello, token_in, token_out, ricerche, costo, durata_ms, esito, errore FROM ia_chiamate ORDER BY id DESC LIMIT 100')->fetchAll()]);
        case 'ia_salva':
            $in = input();
            if (array_key_exists('chiave', $in) && trim((string)$in['chiave']) !== '') {
                $k = trim((string)$in['chiave']); if (!preg_match('/^sk-ant-[A-Za-z0-9_\-]{20,}$/', $k)) errore('La chiave non sembra una chiave API di Anthropic (inizia con «sk-ant-»).');
                db()->prepare("INSERT INTO impostazioni (chiave, valore) VALUES ('ia_chiave', ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)")->execute([posta_cifra($k)]); registra('ia_chiave', 'impostata');
            }
            if (!empty($in['togliChiave'])) { db()->exec("UPDATE impostazioni SET valore = '' WHERE chiave = 'ia_chiave'"); registra('ia_chiave', 'tolta'); }
            if (isset($in['modello'])) { $m = trim((string)$in['modello']); if (!preg_match('/^claude-[a-z0-9.\-]{3,40}$/', $m)) errore('Modello non valido.');
                db()->prepare("INSERT INTO impostazioni (chiave, valore) VALUES ('ia_modello', ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)")->execute([$m]); }
            if (isset($in['limiteMese'])) db()->prepare("INSERT INTO impostazioni (chiave, valore) VALUES ('ia_limite_mese', ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)")->execute([(string)max(0, min(10000, (float)$in['limiteMese']))]);
            if (isset($in['punti']) && is_array($in['punti'])) { $p = []; foreach (IA_PUNTI as $k => $x) $p[$k] = empty($in['punti'][$k]) ? 0 : 1;
                db()->prepare("INSERT INTO impostazioni (chiave, valore) VALUES ('ia_punti', ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)")->execute([json_encode($p)]); }
            if (isset($in['prezzi']) && is_array($in['prezzi'])) { $p = IA_PREZZI_BASE; foreach (['opus', 'sonnet', 'haiku'] as $f) if (isset($in['prezzi'][$f])) $p[$f] = [max(0, (float)$in['prezzi'][$f][0]), max(0, (float)$in['prezzi'][$f][1])];
                if (isset($in['prezzi']['ricerca'])) $p['ricerca'] = max(0, (float)$in['prezzi']['ricerca']);
                db()->prepare("INSERT INTO impostazioni (chiave, valore) VALUES ('ia_prezzi', ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)")->execute([json_encode($p)]); }
            registra('ia_cfg', 'impostazioni dell\'intelligenza artificiale'); json_out(['ok' => true]);
    }
}
