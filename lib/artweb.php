<?php
/**
 * v362 (schema 221): ricerca in rete degli articoli, per riconoscerli in inventario (marca, codice del produttore, foto di riferimento).
 * - Solo su pulsante (punto IA «art_web», con la ricerca web), un articolo per richiesta; lotto di prova scelto dall'ufficio tecnico.
 * - Si parte dagli articoli con il codice del costruttore nella descrizione («COD …») e senza ricerche precedenti.
 * - L'IA trova la pagina del prodotto; il PROGRAMMA controlla: pagina tra i risultati della ricerca, pagina che contiene davvero il codice, foto presa
 *   dalla pagina stessa (og:image o immagine citata nella pagina), parole in comune tra le descrizioni. Solo indirizzi pubblici (mai reti interne).
 * - Esiti: «certo» (tutti i controlli + certezza dell'IA + codice uguale a quello della descrizione): indizio validato subito (codice del produttore
 *   negli articoli_codici, foto di riferimento); «probabile»: indizio da validare dall'ufficio tecnico; «non trovato»; «errore».
 * - Ogni ricerca resta in art_web (costo, pagina, foto, controlli) per misurare la prova e non ripetere gli stessi articoli.
 */
if (!defined('PREVISTO')) exit;

const AW_ESITI = ['certo' => 'Certo (applicato)', 'probabile' => 'Probabile (da validare)', 'non_trovato' => 'Non trovato', 'errore' => 'Errore'];

function aw_362(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS art_web (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, articolo_id INT NOT NULL, esito VARCHAR(12) NOT NULL, marca VARCHAR(80) NOT NULL DEFAULT '',
        codice VARCHAR(80) NOT NULL DEFAULT '', descrizione_trovata VARCHAR(255) NOT NULL DEFAULT '', pagina_url VARCHAR(500) NOT NULL DEFAULT '', foto_url VARCHAR(500) NOT NULL DEFAULT '',
        controlli VARCHAR(255) NOT NULL DEFAULT '', motivo VARCHAR(500) NOT NULL DEFAULT '', chiamata_id INT NULL, costo DECIMAL(10,4) NULL, indizio_id INT NULL,
        creato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, creato_da VARCHAR(60) NOT NULL DEFAULT '', KEY k_aw_art (articolo_id), KEY k_aw_az (azienda_id, creato),
        CONSTRAINT fk_aw_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_aw_art FOREIGN KEY (articolo_id) REFERENCES articoli(id),
        CONSTRAINT fk_aw_ind FOREIGN KEY (indizio_id) REFERENCES art_indizi(id), CONSTRAINT ck_aw_esito CHECK (esito IN ('certo', 'probabile', 'non_trovato', 'errore'))) $T");
}
/** Codici del costruttore scritti nella descrizione (dopo «COD», almeno 5 caratteri e 3 cifre). */
function aw_codici(string $d): array
{
    if (!preg_match_all('/COD(?:ICE)?\.?\s*([A-Z0-9][A-Z0-9.\/-]{4,})/i', $d, $m)) return [];
    return array_values(array_unique(array_filter(array_map(fn($t) => strtoupper(rtrim($t, '.')), $m[1]), fn($t) => preg_match_all('/\d/', $t) >= 3)));
}
function aw_norm(string $s): string { return preg_replace('/[^A-Z0-9]/', '', mb_strtoupper($s)); }
function aw_parole(string $s): array { $s = mb_strtoupper(preg_replace('/\bCOD(ICE)?\.?\s*[A-Z0-9.\/-]+/i', ' ', $s)); preg_match_all('/\p{L}{4,}/u', $s, $m); return array_values(array_unique($m[0])); }
/** v363: i 100 articoli più movimentati nell'anno (righe dei documenti d'acquisto di Project e del gestionale): articoli attivi che vanno in magazzino
 *  e in inventario, non servizi né voci contabili. [id, codice, descrizione, righe, cercato] */
function aw_movimentati(int $az, int $anno, int $n = 100): array
{
    $d1 = "$anno-01-01"; $d2 = ($anno + 1) . '-01-01';
    return db()->query("SELECT a.id, a.codice, a.descrizione, x.n righe, EXISTS (SELECT 1 FROM art_web w WHERE w.articolo_id = a.id) cercato FROM (
            SELECT articolo_id, SUM(n) n FROM (SELECT p.articolo_id, COUNT(*) n FROM forn_prezzi_project p WHERE p.data >= '$d1' AND p.data < '$d2' GROUP BY p.articolo_id
                UNION ALL SELECT r.articolo_id, COUNT(*) FROM md_righe r JOIN md_teste h ON h.id = r.testa_id WHERE h.azienda_id = $az AND h.data >= '$d1' AND h.data < '$d2' AND h.stato <> 'annullato' AND r.articolo_id IS NOT NULL GROUP BY r.articolo_id) u
            GROUP BY articolo_id) x JOIN articoli a ON a.id = x.articolo_id LEFT JOIN articoli_tipi t ON t.id = a.tipo_id
        WHERE a.azienda_id = $az AND a.attivo = 1 AND a.movimenta = 1 AND a.inventario = 1 AND COALESCE(t.codice, '') NOT IN ('SER', 'ALT') ORDER BY x.n DESC, a.codice LIMIT " . max(1, min(500, $n)))->fetchAll();
}
/** Prossimi articoli da cercare: con il codice nella descrizione (o tra i più movimentati dell'anno), attivi, mai cercati. */
function aw_prossimi(int $az, int $n, string $gruppo = 'codice'): array
{
    if ($gruppo === 'mov') return array_slice(array_values(array_filter(aw_movimentati($az, (int)gmdate('Y')), fn($x) => !(int)$x['cercato'])), 0, $n);
    return db()->query("SELECT a.id, a.codice, a.descrizione FROM articoli a WHERE a.azienda_id = $az AND a.attivo = 1 AND a.descrizione LIKE '%COD%'
        AND NOT EXISTS (SELECT 1 FROM art_web w WHERE w.articolo_id = a.id) ORDER BY a.id LIMIT " . max(1, min(50, $n)))->fetchAll();
}
/** GET di una risorsa pubblica (pagina o foto), con limite di dimensione. */
function aw_scarica(string $url, int $max): ?array
{
    if (!por_url_pubblico($url)) return null;
    $buf = ''; $h = curl_init($url);
    curl_setopt_array($h, [CURLOPT_RETURNTRANSFER => false, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 20, CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (IGSA gestionale; riconoscimento articoli)', CURLOPT_ENCODING => '',
        CURLOPT_WRITEFUNCTION => function ($ch, $d) use (&$buf, $max) { $buf .= $d; return strlen($buf) > $max ? 0 : strlen($d); }]);
    $ok = curl_exec($h); $s = (int)curl_getinfo($h, CURLINFO_RESPONSE_CODE); $ct = (string)curl_getinfo($h, CURLINFO_CONTENT_TYPE); curl_close($h);
    return $ok && $s === 200 ? ['corpo' => $buf, 'tipo' => $ct] : null;
}
/** Foto della pagina: og:image, altrimenti la foto indicata dall'IA solo se compare nella pagina. Indirizzo assoluto. */
function aw_foto_pagina(string $html, string $pagina, string $suggerita): string
{
    $abs = function (string $u) use ($pagina): string { $u = html_entity_decode(trim($u)); if ($u === '') return ''; if (preg_match('~^https?://~i', $u)) return $u; $p = parse_url($pagina);
        if (str_starts_with($u, '//')) return ($p['scheme'] ?? 'https') . ':' . $u; if (str_starts_with($u, '/')) return ($p['scheme'] ?? 'https') . '://' . $p['host'] . $u;
        return ($p['scheme'] ?? 'https') . '://' . $p['host'] . rtrim(dirname($p['path'] ?? '/'), '/') . '/' . $u; };
    if (preg_match('/<meta[^>]+property=["\']og:image["\'][^>]+content=["\']([^"\']+)/i', $html, $m) || preg_match('/<meta[^>]+content=["\']([^"\']+)["\'][^>]+property=["\']og:image/i', $html, $m)) return $abs($m[1]);
    if ($suggerita !== '' && (str_contains($html, $suggerita) || str_contains($html, (string)parse_url($suggerita, PHP_URL_PATH)))) return $abs($suggerita);
    return '';
}
/** Cerca un articolo in rete e registra l'esito. */
function aw_cerca(array $u, int $az, int $art): array
{
    $pdo = db(); $a = $pdo->query("SELECT id, codice, descrizione FROM articoli WHERE id = $art AND azienda_id = $az")->fetch(); if (!$a) errore('Articolo non trovato.', 404);
    $cod = aw_codici($a['descrizione']);
    $reg = function (string $esito, array $x) use ($pdo, $az, $art, $u): array {
        $pdo->prepare('INSERT INTO art_web (azienda_id, articolo_id, esito, marca, codice, descrizione_trovata, pagina_url, foto_url, controlli, motivo, chiamata_id, costo, indizio_id, creato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$az, $art, $esito, mb_substr($x['marca'] ?? '', 0, 80), mb_substr($x['codice'] ?? '', 0, 80), mb_substr($x['descrizione'] ?? '', 0, 255), mb_substr($x['pagina'] ?? '', 0, 500), mb_substr($x['foto'] ?? '', 0, 500),
                mb_substr($x['controlli'] ?? '', 0, 255), mb_substr($x['motivo'] ?? '', 0, 500), $x['chiamata'] ?? null, $x['costo'] ?? null, $x['indizio'] ?? null, mb_substr($u['username'], 0, 60)]);
        return ['esito' => $esito] + $x;
    };
    $sys = "Sei un esperto di ricambi per mezzi pesanti, macchine operatrici e materiali da cantiere. Trova in rete la pagina del prodotto indicato dal codice del costruttore.
Rispondi SOLO con un oggetto JSON: {\"trovato\": true|false, \"marca\": \"…\", \"codice\": \"codice del produttore esattamente come scritto nella pagina\", \"descrizione\": \"descrizione del prodotto nella pagina\",
\"pagina\": \"indirizzo della pagina del prodotto (scheda del produttore o di un catalogo ricambi), presa dai risultati della ricerca\", \"foto\": \"indirizzo della foto del prodotto presente in quella pagina, o vuoto\",
\"certezza\": \"certa\"|\"probabile\", \"motivo\": \"perché è quel prodotto, in una frase\"}.
Certa solo se la pagina riporta lo stesso codice e un prodotto dello stesso tipo della descrizione. Se non trovi la pagina del prodotto, trovato=false. Non scrivere indirizzi che non hai visto nei risultati.";
    $dati = "Articolo: {$a['descrizione']}\n" . ($cod ? 'Codice o codici del costruttore: ' . implode(', ', $cod) : 'Codice del costruttore: non indicato (cerca il prodotto dalla descrizione, con la marca o il modello se ci sono; certezza «certa» solo se la descrizione identifica un solo prodotto)');
    $r = ia_chiama($u, $az, 'art_web', 'art ' . $a['codice'], $sys, [['type' => 'text', 'text' => $dati]], true, 1500);
    $base = ['chiamata' => $r['uso']['id'], 'costo' => $r['uso']['costo']];
    $j = ia_json($r['testo']);
    if (!$j || empty($j['trovato'])) return $reg('non_trovato', $base + ['motivo' => mb_substr((string)($j['motivo'] ?? 'Nessuna pagina del prodotto trovata'), 0, 500)]);
    $x = $base + ['marca' => trim((string)($j['marca'] ?? '')), 'codice' => trim((string)($j['codice'] ?? '')), 'descrizione' => trim((string)($j['descrizione'] ?? '')), 'pagina' => trim((string)($j['pagina'] ?? '')), 'motivo' => trim((string)($j['motivo'] ?? ''))];
    // controlli del programma
    $C = []; $ok = true;
    $fonti = array_column($r['fonti'], 'url'); $inFonti = in_array($x['pagina'], $fonti, true); $C[] = 'pagina tra i risultati: ' . ($inFonti ? 'sì' : 'no'); $ok = $ok && $inFonti;
    $codUguale = $cod && in_array(aw_norm($x['codice']), array_map('aw_norm', $cod), true) || (bool)array_filter($cod, fn($c) => str_ends_with(aw_norm($x['codice']), aw_norm($c)) && strlen(aw_norm($c)) >= 6);
    $C[] = 'codice uguale a quello della descrizione: ' . ($codUguale ? 'sì' : 'no'); $ok = $ok && $codUguale;
    $pg = $x['pagina'] !== '' ? aw_scarica($x['pagina'], 3 * 1024 * 1024) : null; $html = $pg ? $pg['corpo'] : '';
    $nelPag = $html !== '' && $cod && (bool)array_filter($cod, fn($c) => str_contains(aw_norm(strip_tags($html)), aw_norm($c)));
    $C[] = 'pagina letta: ' . ($pg ? 'sì' : 'no') . ', codice nella pagina: ' . ($nelPag ? 'sì' : 'no'); $ok = $ok && $nelPag;
    $comuni = array_values(array_intersect(aw_parole($a['descrizione']), aw_parole($x['descrizione'] . ' ' . (preg_match('/<title>(.*?)<\/title>/is', $html, $t) ? html_entity_decode($t[1]) : ''))));
    $C[] = 'parole in comune: ' . ($comuni ? implode(', ', array_slice($comuni, 0, 4)) : 'nessuna'); $ok = $ok && (bool)$comuni;
    $certa = ($j['certezza'] ?? '') === 'certa'; $C[] = 'certezza dell\'IA: ' . ($certa ? 'certa' : 'probabile'); $ok = $ok && $certa;
    $x['foto'] = $html !== '' ? aw_foto_pagina($html, $x['pagina'], trim((string)($j['foto'] ?? ''))) : '';
    $img = $x['foto'] !== '' ? aw_scarica($x['foto'], 5 * 1024 * 1024) : null; $tmp = null;
    if ($img) { $tmp = tempnam(sys_get_temp_dir(), 'aw'); file_put_contents($tmp, $img['corpo']); $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp) ?: '';
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) { @unlink($tmp); $tmp = null; } }
    $C[] = 'foto dalla pagina: ' . ($tmp ? 'sì' : 'no'); $ok = $ok && (bool)$tmp;
    $x['controlli'] = implode('; ', $C);
    if ($cod && !$nelPag && !$codUguale) { if ($tmp) @unlink($tmp); return $reg('non_trovato', $x + ['motivo' => 'Pagina senza il codice cercato: ' . $x['motivo']]); }
    if (!$cod && (!$tmp || !$comuni)) { if ($tmp) @unlink($tmp); return $reg('non_trovato', $x + ['motivo' => 'Senza codice del costruttore: ' . (!$tmp ? 'nessuna foto nella pagina' : 'descrizioni senza parole in comune') . '. ' . $x['motivo']]); }
    if (!$codUguale && !$tmp) return $reg('probabile', $x + ['motivo' => 'Pagina con il codice ma senza foto e con un codice scritto diversamente: da guardare a mano. ' . $x['motivo']]);
    // indizio con la foto e il codice: validato se certo, altrimenti in coda all'ufficio tecnico
    $iid = ind_crea($az, ['articoloId' => $art, 'fonte' => 'articolo', 'stato' => 'da_validare', 'testo' => '', 'codice' => $codUguale ? $x['codice'] : '', 'formato' => 'produttore',
        'nota' => mb_substr('Ricerca in rete: ' . ($x['marca'] ? $x['marca'] . ' ' : '') . $x['codice'] . ' · ' . $x['pagina'], 0, 255)], $tmp ? [[['tmp_name' => $tmp, 'size' => filesize($tmp), 'error' => 0], 'pezzo']] : [], 'ricerca in rete');
    if ($tmp) @unlink($tmp);
    $x['indizio'] = $iid;
    if ($ok) { try { ind_valida($u, $az, $iid, $art, null); return $reg('certo', $x); } catch (Throwable $e) { $x['controlli'] .= '; non applicato: ' . $e->getMessage(); } }
    return $reg('probabile', $x);
}
function aw_api(string $a): void
{
    $az = AZ(); $pdo = db();
    $u = richiedi(); if (!puo($u, 'art_indizi', 'M')) errore('Serve l\'accesso agli indizi sugli articoli (Modifica).', 403);
    switch ($a) {
    case 'aw_dati':
        $S = $pdo->query("SELECT esito, COUNT(*) n, COALESCE(SUM(costo), 0) c FROM art_web WHERE azienda_id = $az GROUP BY esito")->fetchAll();
        json_out(['riepilogo' => array_map(fn($s) => ['esito' => $s['esito'], 'n' => (int)$s['n'], 'costo' => round((float)$s['c'], 2)], $S), 'esiti' => AW_ESITI,
            'mov' => array_map(fn($m) => ['codice' => $m['codice'], 'descrizione' => $m['descrizione'], 'righe' => (int)$m['righe'], 'cercato' => (int)$m['cercato']], aw_movimentati($az, (int)gmdate('Y'))), 'anno' => (int)gmdate('Y'),
            'daCercare' => (int)$pdo->query("SELECT COUNT(*) FROM articoli a WHERE a.azienda_id = $az AND a.attivo = 1 AND a.descrizione LIKE '%COD%' AND NOT EXISTS (SELECT 1 FROM art_web w WHERE w.articolo_id = a.id)")->fetchColumn(),
            'ultimi' => array_map(fn($w) => ['id' => (int)$w['id'], 'articolo' => $w['ac'] . ' · ' . $w['ad'], 'esito' => $w['esito'], 'marca' => $w['marca'], 'codice' => $w['codice'], 'pagina' => $w['pagina_url'], 'controlli' => $w['controlli'],
                'motivo' => $w['motivo'], 'costo' => $w['costo'] !== null ? (float)$w['costo'] : null, 'foto' => $w['fid'] ? (int)$w['fid'] : null, 'quando' => $w['creato']],
                $pdo->query("SELECT w.*, a.codice ac, a.descrizione ad, (SELECT al.id FROM allegati al WHERE al.tipo = 'art_indizio' AND al.ref_id = w.indizio_id LIMIT 1) fid FROM art_web w JOIN articoli a ON a.id = w.articolo_id WHERE w.azienda_id = $az ORDER BY w.id DESC LIMIT 200")->fetchAll()),
            'attivo' => ia_attivo('art_web') ? 1 : 0]);
    case 'aw_cerca':   // un articolo alla volta (il pulsante ripete fino al numero scelto)
        $n = aw_prossimi($az, 1, (string)(input()['gruppo'] ?? 'codice')); if (!$n) json_out(['fine' => 1]);
        json_out(['articolo' => $n[0]['codice'] . ' · ' . $n[0]['descrizione']] + aw_cerca($u, $az, (int)$n[0]['id']));
    }
    errore('Azione sconosciuta.');
}
