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
/* ===== v364 (schema 222): classe dell'articolo per la ricerca (identificabile | generico, automatica o corretta a mano), marche riconosciute (impostazione),
 * proposte trovate in rete (codice del fornitore, scheda tecnica, scheda di sicurezza) da applicare all'articolo o al codice del fornitore. ===== */
const AW_CLASSI = ['identificabile' => 'Da cercare in rete', 'generico' => 'Generico (non si cerca)'];
function aw_364(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS art_web_classe (articolo_id INT NOT NULL PRIMARY KEY, classe VARCHAR(14) NOT NULL, fonte VARCHAR(10) NOT NULL, motivo VARCHAR(255) NOT NULL DEFAULT '',
        aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '', CONSTRAINT fk_awc_art FOREIGN KEY (articolo_id) REFERENCES articoli(id) ON DELETE CASCADE,
        CONSTRAINT ck_awc_classe CHECK (classe IN ('identificabile', 'generico')), CONSTRAINT ck_awc_fonte CHECK (fonte IN ('automatica', 'manuale'))) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS art_web_proposte (id INT AUTO_INCREMENT PRIMARY KEY, web_id INT NOT NULL, tipo VARCHAR(18) NOT NULL, fornitore_id INT NULL, codice VARCHAR(80) NOT NULL DEFAULT '',
        url VARCHAR(500) NOT NULL DEFAULT '', revisione VARCHAR(40) NOT NULL DEFAULT '', allegato_id INT NULL, stato VARCHAR(10) NOT NULL DEFAULT 'proposta', deciso_il DATETIME NULL, deciso_da VARCHAR(60) NOT NULL DEFAULT '',
        KEY k_awp_web (web_id), KEY k_awp_stato (stato), CONSTRAINT fk_awp_web FOREIGN KEY (web_id) REFERENCES art_web(id), CONSTRAINT fk_awp_forn FOREIGN KEY (fornitore_id) REFERENCES fornitori(id),
        CONSTRAINT fk_awp_all FOREIGN KEY (allegato_id) REFERENCES allegati(id) ON DELETE SET NULL, CONSTRAINT ck_awp_tipo CHECK (tipo IN ('codice_fornitore', 'scheda_tecnica', 'scheda_sicurezza')),
        CONSTRAINT ck_awp_stato CHECK (stato IN ('proposta', 'applicata', 'scartata'))) $T");
    $e = (string)$pdo->query("SELECT column_type FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'allegati' AND column_name = 'tipo'")->fetchColumn();
    if ($e && str_starts_with($e, 'enum') && !str_contains($e, "'artf_tecnica'")) $pdo->exec('ALTER TABLE allegati MODIFY tipo ' . substr($e, 0, -1) . ",'artf_tecnica','artf_sicurezza','aw_doc') NOT NULL");
}
/** v366: note degli articoli da Project (magart.NOTE) nel campo note, solo dove è vuoto; poi nuova classificazione automatica. */
function aw_366(PDO $pdo): void
{
    if (!tabella_esiste('prj_rec')) return;
    $az = (int)$pdo->query("SELECT azienda_id FROM prj_corse WHERE archivio = 'articoli' ORDER BY id DESC LIMIT 1")->fetchColumn();
    if (!$az) return;
    aw_note_project($pdo, $az);
    if (tabella_esiste('art_web_classe')) { $pdo->exec("DELETE c FROM art_web_classe c JOIN articoli a ON a.id = c.articolo_id WHERE a.azienda_id = $az AND c.fonte = 'automatica'"); }
}
/** Testo della nota di Project pulito (a capo uniformi, spazi doppi tolti). */
function aw_nota_pulita($v): string { return trim(preg_replace(['/\r\n?/', '/[ \t]+/', '/\n{2,}/'], ["\n", ' ', "\n"], (string)($v ?? ''))); }
/** Copia magart.NOTE nel campo note degli articoli con lo stesso codice e la nota vuota. Restituisce quanti. */
function aw_note_project(PDO $pdo, int $az): int
{
    $up = $pdo->prepare("UPDATE articoli SET note = ? WHERE azienda_id = ? AND codice = ? AND (note IS NULL OR note = '')"); $n = 0;
    foreach ($pdo->query("SELECT dati FROM prj_rec WHERE tabella = 'magart' AND eliminato IS NULL") as $r) { $d = json_decode($r['dati'], true) ?: [];
        $t = mb_substr(aw_nota_pulita($d['NOTE'] ?? ''), 0, 2000); if ($t === '' || ($d['CODICE'] ?? '') === '') continue;
        $up->execute([$t, $az, (string)$d['CODICE']]); $n += $up->rowCount(); }
    return $n;
}
/** Note uguali su 3 o più articoli con descrizioni diverse: probabilmente copiate per errore, non si usano per decidere. [nota maiuscola => n] */
function aw_note_ripetute(int $az): array
{
    $o = []; foreach (db()->query("SELECT UPPER(TRIM(note)) t, COUNT(*) n, COUNT(DISTINCT descrizione) d FROM articoli WHERE azienda_id = $az AND attivo = 1 AND note IS NOT NULL AND TRIM(note) <> '' GROUP BY UPPER(TRIM(note)) HAVING n >= 3 AND d >= 3") as $r) $o[$r['t']] = (int)$r['n'];
    return $o;
}
/** Marche riconosciute (Amministrazione o pagina degli indizi): impostazione aw_marche; di partenza le marche dei listini dei portali. */
function aw_marche(int $az): array
{
    $m = json_decode(impostazione("aw_marche_$az", ''), true);
    if (is_array($m)) return $m;
    $o = []; foreach (db()->query("SELECT parametri FROM forn_portali WHERE azienda_id = $az")->fetchAll(PDO::FETCH_COLUMN) as $p) foreach ((json_decode((string)$p, true)['marche'] ?? []) as $x) $o[] = mb_strtoupper($x['nome']);
    return array_values(array_unique($o));
}
/** Classe automatica: identificabile se c'è un codice del costruttore, un codice del fornitore o a barre, una marca riconosciuta o una sigla con lettere e cifre che non sia una misura. */
function aw_classe_auto(array $a, array $marche, bool $codFornitore, array $ripetute = []): array
{
    $d = mb_strtoupper($a['descrizione'] . ' ' . ($a['descrizione_estesa'] ?? ''));
    $nota = mb_strtoupper(trim((string)($a['note'] ?? ''))); $notaDubbia = $nota !== '' && isset($ripetute[$nota]);
    $r = aw_classe_testo($d, $marche, $codFornitore, '');
    if ($r[0] === 'identificabile' || $nota === '') return $r;
    if ($notaDubbia) return ['generico', 'nessun codice, marca o sigla (nota ignorata: uguale su ' . $ripetute[$nota] . ' articoli)'];
    return aw_classe_testo($nota, $marche, false, ' nelle note');
}
/** Regole sul testo (descrizione oppure note): codice dopo «COD», codice fornitore, marca, sigla che non sia una misura. */
function aw_classe_testo(string $d, array $marche, bool $codFornitore, string $dove): array
{
    if (aw_codici($d)) return ['identificabile', $dove ? "codice$dove" : 'codice del costruttore nella descrizione'];
    if ($codFornitore) return ['identificabile', 'codice del fornitore o a barre in anagrafica'];
    foreach ($marche as $m) if ($m !== '' && preg_match('/\b' . preg_quote($m, '/') . '\b/u', $d)) return ['identificabile', "marca $m$dove"];
    foreach (preg_split('/[\s,;()]+/', $d) as $t) { $t = trim($t, '.-/:'); if (strlen($t) < 5) continue;
        if (preg_match('/^\d+([.,]\d+)?(X\d+([.,]\d+)?)+(MM|CM|M|KG|G|L|ML|V|W|AH)?$/', $t) || preg_match('/^(TG|CONF|SCT|PZ|ML|KG|MM|CM|AH)\d/', $t) || preg_match('/^M\d+(X\d+([.,]\d+)?)?$/', $t) || preg_match('/^\d+([.,]\d+)?(MM|CM|M|KG|G|L|ML|V|W|AH|BAR|PZ)$/', $t)
            || preg_match('/^(EN|UNI|ISO|DIN|CEI|CNR)\d/', $t) || preg_match('/^(HEA|HEB|HEM|IPE|IPN|UPN|UPE)\d+$/', $t) || preg_match('/^[HLPDSB]\d+$/', $t) || str_contains($t, 'CESPITE') || str_contains($t, '/CPR')) continue;   // misure, taglie, confezioni, norme, profilati
        if ((preg_match('/\d/', $t) && preg_match('/[A-Z]/', $t) && preg_match_all('/\d/', $t) >= 3) || preg_match('/^\d{6,}$/', $t)) return ['identificabile', "sigla $t$dove"]; }
    return ['generico', 'nessun codice, marca o sigla'];
}
/** Classifica gli articoli non ancora classificati (le correzioni a mano restano). */
function aw_classifica(int $az, bool $tutti = false): int
{
    $pdo = db(); $M = aw_marche($az); $n = 0; $RIP = aw_note_ripetute($az);
    $CF = array_flip($pdo->query("SELECT DISTINCT f.articolo_id FROM articoli_fornitori f JOIN articoli a ON a.id = f.articolo_id WHERE a.azienda_id = $az AND f.codice <> ''
        UNION SELECT articolo_id FROM articoli_codici WHERE azienda_id = $az")->fetchAll(PDO::FETCH_COLUMN));
    $ins = $pdo->prepare("INSERT INTO art_web_classe (articolo_id, classe, fonte, motivo, aggiornato, aggiornato_da) VALUES (?, ?, 'automatica', ?, UTC_TIMESTAMP(), 'sistema')
        ON DUPLICATE KEY UPDATE classe = IF(fonte = 'manuale', classe, VALUES(classe)), motivo = IF(fonte = 'manuale', motivo, VALUES(motivo)), aggiornato = IF(fonte = 'manuale', aggiornato, VALUES(aggiornato))");
    foreach ($pdo->query("SELECT a.id, a.descrizione, a.descrizione_estesa, a.note FROM articoli a" . ($tutti ? '' : ' LEFT JOIN art_web_classe c ON c.articolo_id = a.id') . " WHERE a.azienda_id = $az AND a.attivo = 1" . ($tutti ? '' : ' AND c.articolo_id IS NULL'))->fetchAll() as $a) {
        [$c, $m] = aw_classe_auto($a, $M, isset($CF[(int)$a['id']]), $RIP); $ins->execute([(int)$a['id'], $c, $m]); $n++; }
    return $n;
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
    return db()->query("SELECT a.id, a.codice, a.descrizione, a.note, x.n righe, EXISTS (SELECT 1 FROM art_web w WHERE w.articolo_id = a.id) cercato, COALESCE(c.classe, '') classe, COALESCE(c.fonte, '') cfonte, COALESCE(c.motivo, '') cmotivo,
        (SELECT w.esito FROM art_web w WHERE w.articolo_id = a.id ORDER BY w.id DESC LIMIT 1) esito, (SELECT w.creato FROM art_web w WHERE w.articolo_id = a.id ORDER BY w.id DESC LIMIT 1) quando FROM (
            SELECT articolo_id, SUM(n) n FROM (SELECT p.articolo_id, COUNT(*) n FROM forn_prezzi_project p WHERE p.data >= '$d1' AND p.data < '$d2' GROUP BY p.articolo_id
                UNION ALL SELECT r.articolo_id, COUNT(*) FROM md_righe r JOIN md_teste h ON h.id = r.testa_id WHERE h.azienda_id = $az AND h.data >= '$d1' AND h.data < '$d2' AND h.stato <> 'annullato' AND r.articolo_id IS NOT NULL GROUP BY r.articolo_id) u
            GROUP BY articolo_id) x JOIN articoli a ON a.id = x.articolo_id LEFT JOIN articoli_tipi t ON t.id = a.tipo_id LEFT JOIN art_web_classe c ON c.articolo_id = a.id
        WHERE a.azienda_id = $az AND a.attivo = 1 AND a.movimenta = 1 AND a.inventario = 1 AND COALESCE(t.codice, '') NOT IN ('SER', 'ALT') ORDER BY x.n DESC, a.codice LIMIT " . max(1, min(5000, $n)))->fetchAll();
}
/** Prossimi articoli da cercare: con il codice nella descrizione (o tra i più movimentati dell'anno), attivi, mai cercati. */
function aw_prossimi(int $az, int $n, string $gruppo = 'codice'): array
{
    if ($gruppo === 'mov') return array_slice(array_values(array_filter(aw_movimentati($az, (int)gmdate('Y'), 2000), fn($x) => !(int)$x['cercato'] && $x['classe'] === 'identificabile')), 0, $n);
    // articoli con il codice del costruttore: esclusi quelli già cercati e quelli segnati a mano come generici
    return db()->query("SELECT a.id, a.codice, a.descrizione, a.note, c.motivo cmotivo FROM articoli a LEFT JOIN art_web_classe c ON c.articolo_id = a.id WHERE a.azienda_id = $az AND a.attivo = 1 AND a.descrizione LIKE '%COD%'
        AND NOT (COALESCE(c.fonte, '') = 'manuale' AND COALESCE(c.classe, '') = 'generico')
        AND NOT EXISTS (SELECT 1 FROM art_web w WHERE w.articolo_id = a.id) ORDER BY a.id LIMIT " . max(1, min(2000, $n)))->fetchAll();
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
    $pdo = db(); $a = $pdo->query("SELECT id, codice, descrizione, note FROM articoli WHERE id = $art AND azienda_id = $az")->fetch(); if (!$a) errore('Articolo non trovato.', 404);
    $nota = trim((string)$a['note']); if ($nota !== '' && isset(aw_note_ripetute($az)[mb_strtoupper($nota)])) $nota = '';   // nota copiata su molti articoli: non si usa
    $cod = array_values(array_unique(array_merge(aw_codici($a['descrizione']), $nota !== '' ? aw_codici(mb_strtoupper($nota)) : [])));
    $reg = function (string $esito, array $x) use ($pdo, $az, $art, $u): array {
        $pdo->prepare('INSERT INTO art_web (azienda_id, articolo_id, esito, marca, codice, descrizione_trovata, pagina_url, foto_url, controlli, motivo, chiamata_id, costo, indizio_id, creato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$az, $art, $esito, mb_substr($x['marca'] ?? '', 0, 80), mb_substr($x['codice'] ?? '', 0, 80), mb_substr($x['descrizione'] ?? '', 0, 255), mb_substr($x['pagina'] ?? '', 0, 500), mb_substr($x['foto'] ?? '', 0, 500),
                mb_substr($x['controlli'] ?? '', 0, 255), mb_substr($x['motivo'] ?? '', 0, 500), $x['chiamata'] ?? null, $x['costo'] ?? null, $x['indizio'] ?? null, mb_substr($u['username'], 0, 60)]);
        return ['esito' => $esito] + $x;
    };
    $sys = "Sei un esperto di ricambi per mezzi pesanti, macchine operatrici e materiali da cantiere. Trova in rete la pagina del prodotto indicato dal codice del costruttore.
Rispondi SOLO con un oggetto JSON: {\"trovato\": true|false, \"marca\": \"…\", \"codice\": \"codice del produttore esattamente come scritto nella pagina\", \"descrizione\": \"descrizione del prodotto nella pagina\",
\"pagina\": \"indirizzo della pagina del prodotto (scheda del produttore o di un catalogo ricambi), presa dai risultati della ricerca\", \"foto\": \"indirizzo della foto del prodotto presente in quella pagina, o vuoto\",
\"certezza\": \"certa\"|\"probabile\", \"motivo\": \"perché è quel prodotto, in una frase\",
\"scheda_tecnica\": \"indirizzo del PDF della scheda tecnica del produttore, o vuoto\", \"scheda_sicurezza\": \"indirizzo del PDF della scheda di sicurezza, o vuoto\", \"revisione_sicurezza\": \"data o numero di revisione scritto sulla scheda di sicurezza, o vuoto\",
\"fornitori\": [{\"nome\": \"nome ESATTO preso dall'elenco dei fornitori dato\", \"codice\": \"codice con cui quel fornitore vende il prodotto\", \"pagina\": \"pagina del fornitore con quel codice\"}]}.
Nei fornitori metti solo quelli dell'elenco dato, solo se hai visto la loro pagina con il prodotto; altrimenti lista vuota.
Certa solo se la pagina riporta lo stesso codice e un prodotto dello stesso tipo della descrizione. Se non trovi la pagina del prodotto, trovato=false. Non scrivere indirizzi che non hai visto nei risultati.";
    $FO = $pdo->query("SELECT f.id, f.ragione_sociale FROM articoli_fornitori af JOIN fornitori f ON f.id = af.fornitore_id WHERE af.articolo_id = $art")->fetchAll(PDO::FETCH_KEY_PAIR);
    $dati = "Articolo: {$a['descrizione']}\n" . ($nota !== '' ? "Nota interna dell'articolo (scritta a mano, può contenere errori: usala come indizio, non come certezza): " . mb_substr($nota, 0, 500) . "\n" : '') . "Fornitori dell'articolo in anagrafica: " . ($FO ? implode('; ', $FO) : 'nessuno') . "\n" . ($cod ? 'Codice o codici del costruttore: ' . implode(', ', $cod) : 'Codice del costruttore: non indicato (cerca il prodotto dalla descrizione, con la marca o il modello se ci sono; certezza «certa» solo se la descrizione identifica un solo prodotto)');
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
    $esito = 'probabile';
    if ($ok) { try { ind_valida($u, $az, $iid, $art, null); $esito = 'certo'; } catch (Throwable $e) { $x['controlli'] .= '; non applicato: ' . $e->getMessage(); } }
    $r2 = $reg($esito, $x); $wid = (int)$pdo->lastInsertId();
    // v364: schede e codici dei fornitori trovati (sempre controllati dal programma); la scheda tecnica si applica da sola solo se l'esito è certo
    $fontiOk = fn(string $url) => $url !== '' && (in_array($url, $fonti, true) || ($html !== '' && (str_contains($html, $url) || (($pp = (string)parse_url($url, PHP_URL_PATH)) !== '' && strlen($pp) > 8 && str_contains($html, $pp)))));
    $prop = $pdo->prepare('INSERT INTO art_web_proposte (web_id, tipo, fornitore_id, codice, url, revisione, allegato_id) VALUES (?, ?, ?, ?, ?, ?, ?)');
    foreach (['scheda_tecnica' => trim((string)($j['scheda_tecnica'] ?? '')), 'scheda_sicurezza' => trim((string)($j['scheda_sicurezza'] ?? ''))] as $tp => $url) {
        if ($url === '' || !$fontiOk($url)) continue;
        $pdf = aw_scarica($url, 15 * 1024 * 1024); if (!$pdf || !str_starts_with($pdf['corpo'], '%PDF')) continue;
        $aid = aw_allegato_pdf($az, $pdf['corpo'], ($tp === 'scheda_tecnica' ? 'Scheda tecnica' : 'Scheda di sicurezza') . ' - ' . ($x['marca'] ?: 'rete') . ' ' . $x['codice'] . '.pdf', $u['username']);
        $prop->execute([$wid, $tp, null, $x['codice'], $url, $tp === 'scheda_sicurezza' ? mb_substr(trim((string)($j['revisione_sicurezza'] ?? '')), 0, 40) : '', $aid]);
        $pid = (int)$pdo->lastInsertId(); $pdo->prepare('UPDATE allegati SET ref_id = ? WHERE id = ?')->execute([$pid, $aid]);
        if ($tp === 'scheda_tecnica' && $esito === 'certo') aw_proposta_applica($u, $az, $pid, 'articolo');
    }
    foreach ((array)($j['fornitori'] ?? []) as $f) {
        $fid = array_search(trim((string)($f['nome'] ?? '')), $FO, true); $c = trim((string)($f['codice'] ?? '')); $pg2 = trim((string)($f['pagina'] ?? ''));
        if (!$fid || $c === '' || !in_array($pg2, $fonti, true)) continue;
        $h2 = aw_scarica($pg2, 3 * 1024 * 1024); if (!$h2 || !str_contains(aw_norm(strip_tags($h2['corpo'])), aw_norm($c))) continue;
        $prop->execute([$wid, 'codice_fornitore', (int)$fid, mb_substr($c, 0, 80), $pg2, '', null]);
    }
    return $r2;
}
/** PDF scaricato come allegato in attesa (tipo aw_doc, legato alla proposta). */
function aw_allegato_pdf(int $az, string $corpo, string $nome, string $chi): int
{
    $file = gmdate('Y') . '/' . bin2hex(random_bytes(16)) . '.dat'; @mkdir(cartella_allegati() . '/' . gmdate('Y'), 0775, true);
    if (file_put_contents(allegato_file($file), $corpo) === false) errore('File non salvato.', 500);
    db()->prepare("INSERT INTO allegati (tipo, ref_id, nome, file, mime, dimensione, caricato_da, ordine, azienda_id, divisione_id) VALUES ('aw_doc', 0, ?, ?, 'application/pdf', ?, ?, 0, ?, NULL)")
        ->execute([mb_substr(preg_replace('/[^\w .()-]/u', '_', $nome), 0, 200), $file, strlen($corpo), mb_substr($chi, 0, 60), $az]);
    return (int)db()->lastInsertId();
}
/** Applica una proposta: codice del fornitore sulla sua riga; scheda all'articolo («articolo») o al codice di un fornitore («fornitore:<id della riga articoli_fornitori>»). */
function aw_proposta_applica(array $u, int $az, int $id, string $dest): void
{
    $pdo = db(); $p = $pdo->query("SELECT p.*, w.articolo_id, w.marca FROM art_web_proposte p JOIN art_web w ON w.id = p.web_id WHERE p.id = $id AND w.azienda_id = $az")->fetch();
    if (!$p) errore('Proposta non trovata.', 404); if ($p['stato'] !== 'proposta') errore('La proposta è già stata decisa.');
    $art = (int)$p['articolo_id'];
    if ($p['tipo'] === 'codice_fornitore') {
        $q = $pdo->prepare("SELECT articolo_id FROM articoli_fornitori WHERE fornitore_id = ? AND UPPER(codice) = UPPER(?) AND articolo_id <> ?"); $q->execute([$p['fornitore_id'], $p['codice'], $art]);
        if ($q->fetchColumn()) errore('Questo codice del fornitore è già su un altro articolo.');
        $pdo->prepare("INSERT INTO articoli_fornitori (articolo_id, fornitore_id, codice, descrizione, preferito, note) VALUES (?, ?, ?, '', 0, 'ricerca in rete') ON DUPLICATE KEY UPDATE codice = VALUES(codice)")->execute([$art, $p['fornitore_id'], $p['codice']]);
    } else {
        if (!$p['allegato_id']) errore('Il file della scheda non c\'è più.');
        $suf = $p['tipo'] === 'scheda_tecnica' ? 'tecnica' : 'sicurezza';
        if ($dest === 'articolo') { $tp = "art_$suf"; $ref = $art; }
        elseif (preg_match('/^fornitore:(\d+)$/', $dest, $m) && (int)$pdo->query("SELECT articolo_id FROM articoli_fornitori WHERE id = " . (int)$m[1])->fetchColumn() === $art) { $tp = "artf_$suf"; $ref = (int)$m[1]; }
        else errore('Scegli dove mettere la scheda: all\'articolo o al codice di un suo fornitore.');
        $pdo->prepare('UPDATE allegati SET tipo = ?, ref_id = ?, descrizione = ? WHERE id = ? AND tipo = \'aw_doc\'')->execute([$tp, $ref, mb_substr('Dalla rete: ' . $p['url'] . ($p['revisione'] ? ' · revisione ' . $p['revisione'] : ''), 0, 255), $p['allegato_id']]);
    }
    $pdo->prepare("UPDATE art_web_proposte SET stato = 'applicata', deciso_il = UTC_TIMESTAMP(), deciso_da = ? WHERE id = ?")->execute([mb_substr($u['username'], 0, 60), $id]);
    registra('aw_proposta', "proposta $id ({$p['tipo']}) → $dest");
}
function aw_api(string $a): void
{
    $az = AZ(); $pdo = db();
    $u = richiedi(); if (!puo($u, 'art_indizi', 'M')) errore('Serve l\'accesso agli indizi sugli articoli (Modifica).', 403);
    switch ($a) {
    case 'aw_dati':
        if (tabella_esiste('art_web_classe')) aw_classifica($az);   // solo gli articoli non ancora classificati
        $S = $pdo->query("SELECT esito, COUNT(*) n, COALESCE(SUM(costo), 0) c FROM art_web WHERE azienda_id = $az GROUP BY esito")->fetchAll();
        json_out(['riepilogo' => array_map(fn($s) => ['esito' => $s['esito'], 'n' => (int)$s['n'], 'costo' => round((float)$s['c'], 2)], $S), 'esiti' => AW_ESITI,
            'mov' => array_map(fn($m) => ['id' => (int)$m['id'], 'codice' => $m['codice'], 'descrizione' => $m['descrizione'], 'righe' => (int)$m['righe'], 'cercato' => (int)$m['cercato'], 'classe' => $m['classe'], 'fonte' => $m['cfonte'],
                'motivo' => $m['cmotivo'], 'esito' => $m['esito'], 'quando' => $m['quando']], aw_movimentati($az, (int)gmdate('Y'), 300)), 'anno' => (int)gmdate('Y'), 'marche' => aw_marche($az),
            'proposte' => array_map(function ($p) use ($pdo) { $F = array_map(fn($f) => ['id' => (int)$f['id'], 'nome' => $f['ragione_sociale'] . ($f['codice'] ? ' (' . $f['codice'] . ')' : '')], $pdo->query("SELECT af.id, af.codice, f.ragione_sociale FROM articoli_fornitori af JOIN fornitori f ON f.id = af.fornitore_id WHERE af.articolo_id = {$p['articolo_id']}")->fetchAll());
                return ['id' => (int)$p['id'], 'tipo' => $p['tipo'], 'articolo' => $p['ac'] . ' · ' . $p['ad'], 'fornitore' => (string)$p['fn'], 'codice' => $p['codice'], 'url' => $p['url'], 'revisione' => $p['revisione'], 'allegato' => $p['allegato_id'] ? (int)$p['allegato_id'] : null, 'fornitori' => $F]; },
                $pdo->query("SELECT p.*, w.articolo_id, a.codice ac, a.descrizione ad, f.ragione_sociale fn FROM art_web_proposte p JOIN art_web w ON w.id = p.web_id JOIN articoli a ON a.id = w.articolo_id LEFT JOIN fornitori f ON f.id = p.fornitore_id WHERE w.azienda_id = $az AND p.stato = 'proposta' ORDER BY p.id")->fetchAll()),
            'daCercare' => (int)$pdo->query("SELECT COUNT(*) FROM articoli a WHERE a.azienda_id = $az AND a.attivo = 1 AND a.descrizione LIKE '%COD%' AND NOT EXISTS (SELECT 1 FROM art_web w WHERE w.articolo_id = a.id)")->fetchColumn(),
            'ultimi' => array_map(fn($w) => ['id' => (int)$w['id'], 'articolo' => $w['ac'] . ' · ' . $w['ad'], 'esito' => $w['esito'], 'marca' => $w['marca'], 'codice' => $w['codice'], 'pagina' => $w['pagina_url'], 'controlli' => $w['controlli'],
                'motivo' => $w['motivo'], 'costo' => $w['costo'] !== null ? (float)$w['costo'] : null, 'foto' => $w['fid'] ? (int)$w['fid'] : null, 'quando' => $w['creato']],
                $pdo->query("SELECT w.*, a.codice ac, a.descrizione ad, (SELECT al.id FROM allegati al WHERE al.tipo = 'art_indizio' AND al.ref_id = w.indizio_id LIMIT 1) fid FROM art_web w JOIN articoli a ON a.id = w.articolo_id WHERE w.azienda_id = $az ORDER BY w.id DESC LIMIT 200")->fetchAll()),
            'noteRipetute' => array_map(fn($t, $n) => ['nota' => $t, 'n' => $n, 'esempi' => array_column($pdo->query("SELECT CONCAT(codice, ' · ', descrizione) x FROM articoli WHERE azienda_id = $az AND attivo = 1 AND UPPER(TRIM(note)) = " . $pdo->quote($t) . " ORDER BY codice LIMIT 4")->fetchAll(), 'x')], array_keys($R = aw_note_ripetute($az)), $R),
            'attivo' => ia_attivo('art_web') ? 1 : 0]);
    case 'aw_classe':   // correzione a mano della classe (da cercare | generico)
        $in = input(); $art = (int)($in['articoloId'] ?? 0); della_azienda('articoli', $art, 'Articolo'); $c = (string)($in['classe'] ?? ''); if (!isset(AW_CLASSI[$c])) errore('Classe non valida.');
        $pdo->prepare("INSERT INTO art_web_classe (articolo_id, classe, fonte, motivo, aggiornato, aggiornato_da) VALUES (?, ?, 'manuale', 'scelta a mano', UTC_TIMESTAMP(), ?) ON DUPLICATE KEY UPDATE classe = VALUES(classe), fonte = 'manuale', motivo = VALUES(motivo), aggiornato = VALUES(aggiornato), aggiornato_da = VALUES(aggiornato_da)")
            ->execute([$art, $c, mb_substr($u['username'], 0, 60)]); json_out(['ok' => true]);
    case 'aw_marche':   // elenco delle marche riconosciute, poi nuova classificazione automatica (le correzioni a mano restano)
        $M = array_values(array_unique(array_filter(array_map(fn($x) => mb_strtoupper(trim($x)), preg_split('/[\n,;]+/', (string)(input()['marche'] ?? ''))), fn($x) => mb_strlen($x) >= 2 && mb_strlen($x) <= 40)));
        $pdo->prepare("INSERT INTO impostazioni (chiave, valore) VALUES (?, ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)")->execute(["aw_marche_$az", json_encode($M, JSON_UNESCAPED_UNICODE)]);
        json_out(['ok' => true, 'classificati' => aw_classifica($az, true)]);
    case 'aw_proposta':
        $in = input(); $id = (int)($in['id'] ?? 0);
        if (($in['azione'] ?? '') === 'scarta') { $p = $pdo->query("SELECT p.allegato_id FROM art_web_proposte p JOIN art_web w ON w.id = p.web_id WHERE p.id = $id AND w.azienda_id = $az AND p.stato = 'proposta'")->fetch() ?: errore('Proposta non trovata.', 404);
            $pdo->prepare("UPDATE art_web_proposte SET stato = 'scartata', deciso_il = UTC_TIMESTAMP(), deciso_da = ? WHERE id = ?")->execute([mb_substr($u['username'], 0, 60), $id]); json_out(['ok' => true]); }
        aw_proposta_applica($u, $az, $id, (string)($in['dest'] ?? 'articolo')); json_out(['ok' => true]);
    case 'aw_cerca':   // un articolo alla volta (il pulsante ripete fino al numero scelto)
        $in = input(); $art = (int)($in['articoloId'] ?? 0);
        if ($art) {   // v365: un articolo dell'elenco visto prima di avviare; saltato se nel frattempo è stato cercato o segnato generico
            $a = $pdo->query("SELECT a.id, a.codice, a.descrizione FROM articoli a LEFT JOIN art_web_classe c ON c.articolo_id = a.id WHERE a.id = $art AND a.azienda_id = $az
                AND NOT EXISTS (SELECT 1 FROM art_web w WHERE w.articolo_id = a.id) AND NOT (COALESCE(c.fonte, '') = 'manuale' AND COALESCE(c.classe, '') = 'generico')")->fetch();
            if (!$a) json_out(['saltato' => 1]);
            json_out(['articolo' => $a['codice'] . ' · ' . $a['descrizione']] + aw_cerca($u, $az, $art));
        }
        $n = aw_prossimi($az, 1, (string)($in['gruppo'] ?? 'codice')); if (!$n) json_out(['fine' => 1]);
        json_out(['articolo' => $n[0]['codice'] . ' · ' . $n[0]['descrizione']] + aw_cerca($u, $az, (int)$n[0]['id']));
    case 'aw_anteprima':   // v365: gli articoli che la ricerca prenderebbe, in ordine, da guardare prima di avviare
        aw_classifica($az); $in = input(); $L = aw_prossimi($az, max(1, min(2000, (int)($in['n'] ?? 100))), (string)($in['gruppo'] ?? 'mov'));
        json_out(['articoli' => array_map(fn($x) => ['id' => (int)$x['id'], 'codice' => $x['codice'], 'descrizione' => $x['descrizione'], 'righe' => isset($x['righe']) ? (int)$x['righe'] : null, 'motivo' => (string)($x['cmotivo'] ?? ''), 'nota' => mb_substr(trim((string)($x['note'] ?? '')), 0, 200)], $L)]);
    }
    errore('Azione sconosciuta.');
}
