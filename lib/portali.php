<?php
/**
 * v359 (schema 219): portali dei fornitori (prima configurazione: Maurelli). Solo lettura: il gestionale non invia mai ordini.
 * - forn_portali: per fornitore l'indirizzo, il tipo di portale (sap_spo = portale vendite SAP «Sales Portal», file = solo listino in file),
 *   utente e password (password cifrata, mai mostrata), i parametri letti dal profilo del cliente alla prova del collegamento, limite di chiamate al minuto e durata della cache.
 * - forn_catalogo: listino del fornitore (codice, descrizione, unità, prezzo di listino, famiglia e categoria di sconto, gerarchia, validità), per marca:
 *   scaricato dal portale (CSV del «Download Listino») o caricato dal file. Copia del dato esterno: si sostituisce per marca a ogni scaricamento.
 * - forn_portale_prezzi: prezzo netto, di listino e disponibilità letti dal vivo per codice (cache).
 * - forn_prezzi_portale: storico dei prezzi netti degli articoli abbinati (codice del fornitore in articoli_fornitori), una riga per giorno: entra nei listini ricostruiti.
 * - forn_portali_chiamate: registro di ogni chiamata (esito e durata). Se il portale cambia, compare l'errore e si continua a mano.
 * Indirizzi del portale Maurelli letti nella verifica del 12/12 (servizio «salesportal-ws-horsa»): access/login (autenticazione Basic, sessione con cookie),
 * access/profile, config/loadtab (marche), material/supplyCatalog-csv (listino per marca, CSV in base64), material/availability (prezzo netto e disponibilità per codice).
 */
if (!defined('PREVISTO')) exit;

const POR_TIPI = ['sap_spo' => 'Portale vendite SAP (Sales Portal)', 'file' => 'Solo listino in file'];
const POR_SPO_CONTESTO = '/salesportal-ws-horsa';

function por_359(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS forn_portali (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, fornitore_id INT NOT NULL, nome VARCHAR(120) NOT NULL, tipo VARCHAR(10) NOT NULL,
        url VARCHAR(255) NOT NULL DEFAULT '', utente VARCHAR(120) NOT NULL DEFAULT '', password TEXT NULL, parametri TEXT NULL, limite_minuto SMALLINT NOT NULL DEFAULT 20, cache_ore SMALLINT NOT NULL DEFAULT 24,
        attivo TINYINT(1) NOT NULL DEFAULT 0, creato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, creato_da VARCHAR(60) NOT NULL DEFAULT '', aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
        UNIQUE KEY uk_porf (azienda_id, fornitore_id), CONSTRAINT fk_por_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_por_forn FOREIGN KEY (fornitore_id) REFERENCES fornitori(id),
        CONSTRAINT ck_por_tipo CHECK (tipo IN ('sap_spo', 'file')), CONSTRAINT ck_por_par CHECK (parametri IS NULL OR JSON_VALID(parametri)), CONSTRAINT ck_por_lim CHECK (limite_minuto BETWEEN 1 AND 120),
        CONSTRAINT ck_por_cache CHECK (cache_ore BETWEEN 0 AND 720), CONSTRAINT ck_b_forn_portali_attivo CHECK (attivo IN (0, 1))) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS forn_catalogo (id INT AUTO_INCREMENT PRIMARY KEY, portale_id INT NOT NULL, codice VARCHAR(40) NOT NULL, marca VARCHAR(10) NOT NULL DEFAULT '', descrizione VARCHAR(255) NOT NULL DEFAULT '',
        um VARCHAR(12) NOT NULL DEFAULT '', prezzo_listino DECIMAL(12,4) NULL, famiglia_sconto VARCHAR(20) NOT NULL DEFAULT '', categoria_sconto VARCHAR(20) NOT NULL DEFAULT '', gerarchia VARCHAR(40) NOT NULL DEFAULT '',
        valido_dal DATE NULL, valido_al DATE NULL, caricato DATETIME NOT NULL, UNIQUE KEY uk_forc (portale_id, codice), KEY k_forc_marca (portale_id, marca), KEY k_forc_desc (descrizione),
        CONSTRAINT fk_forc_por FOREIGN KEY (portale_id) REFERENCES forn_portali(id) ON DELETE CASCADE, CONSTRAINT ck_forc_prezzo CHECK (prezzo_listino IS NULL OR prezzo_listino > 0)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS forn_portale_prezzi (portale_id INT NOT NULL, codice VARCHAR(40) NOT NULL, prezzo_netto DECIMAL(12,4) NULL, prezzo_listino DECIMAL(12,4) NULL, disponibile DECIMAL(14,3) NULL,
        stato VARCHAR(10) NOT NULL DEFAULT '', um VARCHAR(12) NOT NULL DEFAULT '', descrizione VARCHAR(255) NOT NULL DEFAULT '', letto DATETIME NOT NULL, PRIMARY KEY (portale_id, codice),
        CONSTRAINT fk_forpp_por FOREIGN KEY (portale_id) REFERENCES forn_portali(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS forn_prezzi_portale (articolo_id INT NOT NULL, fornitore_id INT NOT NULL, data DATE NOT NULL, prezzo DECIMAL(12,4) NOT NULL, um VARCHAR(12) NULL, codice VARCHAR(40) NOT NULL,
        letto DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (articolo_id, fornitore_id, data), KEY k_fprp_forn (fornitore_id, articolo_id),
        CONSTRAINT fk_fprp_art FOREIGN KEY (articolo_id) REFERENCES articoli(id), CONSTRAINT fk_fprp_forn FOREIGN KEY (fornitore_id) REFERENCES fornitori(id), CONSTRAINT ck_fprp_prezzo CHECK (prezzo > 0)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS forn_portali_chiamate (id INT AUTO_INCREMENT PRIMARY KEY, portale_id INT NOT NULL, quando DATETIME NOT NULL, operazione VARCHAR(20) NOT NULL, esito VARCHAR(10) NOT NULL,
        ms INT NULL, dettaglio VARCHAR(255) NOT NULL DEFAULT '', utente VARCHAR(60) NOT NULL DEFAULT '', KEY k_forch (portale_id, quando),
        CONSTRAINT fk_forch_por FOREIGN KEY (portale_id) REFERENCES forn_portali(id) ON DELETE CASCADE, CONSTRAINT ck_forch_esito CHECK (esito IN ('ok', 'errore'))) $T");
    fp_vista($pdo);
    // primo portale configurato: Maurelli (indirizzo dalla verifica del 12/12); utente e password li scrive chi lo gestisce, il collegamento parte spento
    $ins = $pdo->prepare("INSERT IGNORE INTO forn_portali (azienda_id, fornitore_id, nome, tipo, url, aggiornato, aggiornato_da, creato_da) VALUES (?, ?, 'Maurelli', 'sap_spo', 'https://ecommerce.maurelli.it', UTC_TIMESTAMP(), 'sistema (v359)', 'sistema (v359)')");
    foreach ($pdo->query("SELECT MIN(id) id, azienda_id FROM fornitori WHERE ragione_sociale LIKE 'Maurelli%' AND attivo = 1 GROUP BY azienda_id")->fetchAll() as $f) $ins->execute([$f['azienda_id'], $f['id']]);
    if (tabella_esiste('menu_cfg')) $pdo->exec("INSERT IGNORE INTO menu_cfg (azienda_id, divisione_id, chiave, etichetta, padre, ordine, nascosta, aggiornato, aggiornato_da)
        SELECT azienda_id, divisione_id, 'acqportali', '', padre, COALESCE(ordine, 0) + 1, 0, UTC_TIMESTAMP(), 'aggiornamento' FROM menu_cfg m WHERE chiave = 'lisforn'
        AND NOT EXISTS (SELECT 1 FROM (SELECT azienda_id, divisione_id FROM menu_cfg WHERE chiave = 'acqportali') x WHERE x.azienda_id = m.azienda_id AND x.divisione_id = m.divisione_id)");
}

function por_leggi(int $id): array
{
    $p = db()->query("SELECT * FROM forn_portali WHERE id = $id AND azienda_id = " . AZ())->fetch();
    if (!$p) errore('Portale non trovato.', 404);
    $p['par'] = json_decode((string)$p['parametri'], true) ?: [];
    return $p;
}
function por_log(int $pid, string $op, bool $ok, ?int $ms, string $det): void
{
    db()->prepare('INSERT INTO forn_portali_chiamate (portale_id, quando, operazione, esito, ms, dettaglio, utente) VALUES (?, UTC_TIMESTAMP(), ?, ?, ?, ?, ?)')
        ->execute([$pid, $op, $ok ? 'ok' : 'errore', $ms, mb_substr($det, 0, 255), mb_substr((string)(utente_corrente()['username'] ?? 'sistema'), 0, 60)]);
}
/** Sessione HTTP verso il portale: login con autenticazione Basic, poi le chiamate con lo stesso cookie. Limite di chiamate al minuto. */
final class PorSessione
{
    private $h; private array $p; private bool $dentro = false;
    public function __construct(array $p)
    {
        if ($p['tipo'] !== 'sap_spo') errore('Questo portale non ha il collegamento: si carica solo il listino in file.');
        if (!(int)$p['attivo']) errore('Il collegamento al portale è spento: accendilo nella pagina Portali dei fornitori.');
        if ($p['utente'] === '' || !$p['password']) errore('Mancano utente o password del portale (pagina Portali dei fornitori).');
        if (!preg_match('~^https://[a-z0-9.-]+(:\d+)?$~i', rtrim($p['url'], '/'))) errore('Indirizzo del portale non valido: serve https://nome.dominio');
        $this->p = $p;
        $n = (int)db()->query("SELECT COUNT(*) FROM forn_portali_chiamate WHERE portale_id = {$p['id']} AND quando > UTC_TIMESTAMP() - INTERVAL 60 SECOND")->fetchColumn();
        if ($n >= (int)$p['limite_minuto']) errore('Troppe richieste al portale in un minuto: riprova tra poco.');
        $this->h = curl_init();
        curl_setopt_array($this->h, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => '', CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 60, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_USERAGENT => 'IGSA gestionale (sola lettura)', CURLOPT_HTTPHEADER => ['Accept: application/json']]);
    }
    private function get(string $op, string $path, array $q, array $hdr = [], bool $json = true): array
    {
        $url = rtrim($this->p['url'], '/') . POR_SPO_CONTESTO . $path . ($q ? '?' . http_build_query($q) : '');
        curl_setopt($this->h, CURLOPT_URL, $url); curl_setopt($this->h, CURLOPT_HTTPGET, true); curl_setopt($this->h, CURLOPT_HTTPHEADER, array_merge(['Accept: application/json'], $hdr));
        $t = microtime(true); $b = curl_exec($this->h); $ms = (int)round((microtime(true) - $t) * 1000); $s = (int)curl_getinfo($this->h, CURLINFO_RESPONSE_CODE);
        if ($b === false || $s !== 200) { $e = $b === false ? curl_error($this->h) : "HTTP $s"; por_log((int)$this->p['id'], $op, false, $ms, $path . ': ' . $e);
            errore("Il portale non risponde come previsto ($e): continua a mano; se si ripete, il portale potrebbe essere cambiato.", 502); }
        $j = json_decode((string)$b, true);
        if (!$json) { por_log((int)$this->p['id'], $op, true, $ms, $path); return is_array($j) ? $j : []; }   // il login può rispondere senza JSON: conta solo l'esito
        if (!is_array($j)) { por_log((int)$this->p['id'], $op, false, $ms, $path . ': risposta non JSON'); errore('Il portale ha risposto in un formato non previsto: continua a mano.', 502); }
        por_log((int)$this->p['id'], $op, true, $ms, $path);
        return $j;
    }
    public function entra(): void
    {
        if ($this->dentro) return;
        $pw = posta_decifra((string)$this->p['password']);
        $this->get('login', '/access/login', [], ['Authorization: Basic ' . base64_encode($this->p['utente'] . ':' . $pw), 'Accept-Language: IT'], false);
        $this->dentro = true;
    }
    /** Parametri del cliente letti dal profilo (organizzazione commerciale, canale, settore, filiale, codice cliente, paese). */
    public function profilo(): array
    {
        $this->entra(); $j = $this->get('profilo', '/access/profile', ['language' => 'IT', 'username' => $this->p['utente']]);
        $x = $j['contained_bean']['profiles'][0] ?? null; $a = $x['user_sales_areas'][0] ?? null;
        if (!$x || !$a) errore('Il profilo del portale non ha i dati del cliente: continua a mano.', 502);
        return ['customer_number' => (string)$x['user_code'], 'business_organization' => (string)$a['business_organization'], 'distribution_channel' => (string)$a['distribution_channel'],
            'commodity_sector' => (string)$a['commodity_sector'], 'division' => (string)($a['division']['werks'] ?? ''), 'land1' => (string)($x['land1'] ?? 'IT'), 'language' => 'IT'];
    }
    public function marche(string $bo): array
    {
        $this->entra(); $j = $this->get('marche', '/config/loadtab', ['business_organization' => $bo, 'language' => 'IT']);
        return array_map(fn($m) => ['codice' => (string)$m['code'], 'nome' => (string)$m['label']], (array)($j['material_code_prefixes'] ?? []));
    }
    /** CSV del listino di una marca (testo). */
    public function listino(string $marca): string
    {
        $this->entra(); $j = $this->get('listino', '/material/supplyCatalog-csv', ['language' => 'IT', 'materialCodePrefix' => $marca]);
        $d = base64_decode((string)($j['download']['data'] ?? ''), true);
        if ($d === false || $d === '') errore("Il listino della marca $marca è vuoto o in un formato non previsto.", 502);
        return $d;
    }
    /** Prezzo netto, di listino e disponibilità di un codice. */
    public function prezzo(string $codice): ?array
    {
        $this->entra(); $P = $this->p['par'];
        $j = $this->get('prezzo', '/material/availability', ['agent_code' => '', 'business_organization' => $P['business_organization'] ?? '', 'commodity_sector' => $P['commodity_sector'] ?? '',
            'customer_number' => $P['customer_number'] ?? '', 'distribution_channel' => $P['distribution_channel'] ?? '', 'division' => $P['division'] ?? '', 'email' => $this->p['utente'],
            'land1' => $P['land1'] ?? 'IT', 'language' => 'IT', 'material_code' => $codice, 'material_desc' => '']);
        foreach ($j as $m) if (is_array($m) && strcasecmp((string)($m['code'] ?? ''), $codice) === 0)
            return ['netto' => isset($m['unit_price']) && (float)$m['unit_price'] > 0 ? (float)$m['unit_price'] : null, 'listino' => isset($m['price_list']) && (float)$m['price_list'] > 0 ? (float)$m['price_list'] : null,
                'disponibile' => isset($m['available_quantity']) ? (float)$m['available_quantity'] : null, 'stato' => mb_substr((string)($m['available_status'] ?? ''), 0, 10),
                'um' => mb_substr((string)($m['measure_unit'] ?? ''), 0, 12), 'descrizione' => mb_substr((string)($m['description'] ?? ''), 0, 255)];
        return null;
    }
    public function __destruct() { if ($this->h) curl_close($this->h); }
}
/** Carica il CSV del listino (colonne: codice, descrizione, unità, prezzo, famiglia sconto, categoria sconto, gerarchia, inizio e fine validità). */
function por_carica_csv(array $p, string $csv, string $marca): array
{
    if (!mb_check_encoding($csv, 'UTF-8')) $csv = mb_convert_encoding($csv, 'UTF-8', 'Windows-1252');
    $righe = preg_split('/\r\n|\n|\r/', trim($csv)); $tes = str_getcsv(array_shift($righe));
    if (count($tes) < 9 || stripos($tes[0], 'codice') === false || stripos($tes[3], 'prezzo') === false) errore('Il file non ha le colonne del listino (Codice Materiale, Descrizione, Unità, Prezzo, Famiglia sconto, Categoria sconto, Gerarchia, Inizio e Fine validità).');
    $dt = function (string $s): ?string { if (!preg_match('~^(\d{2})/(\d{2})/(\d{2,4})$~', trim($s), $m)) return null; $y = strlen($m[3]) === 2 ? 2000 + (int)$m[3] : (int)$m[3]; return checkdate((int)$m[2], (int)$m[1], $y) ? sprintf('%04d-%02d-%02d', $y, $m[2], $m[1]) : null; };
    $pdo = db(); $pid = (int)$p['id']; $tx = !db_in_transazione(); if ($tx) $pdo->beginTransaction();
    $ins = $pdo->prepare('INSERT INTO forn_catalogo (portale_id, codice, marca, descrizione, um, prezzo_listino, famiglia_sconto, categoria_sconto, gerarchia, valido_dal, valido_al, caricato) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())
        ON DUPLICATE KEY UPDATE marca = VALUES(marca), descrizione = VALUES(descrizione), um = VALUES(um), prezzo_listino = VALUES(prezzo_listino), famiglia_sconto = VALUES(famiglia_sconto), categoria_sconto = VALUES(categoria_sconto),
        gerarchia = VALUES(gerarchia), valido_dal = VALUES(valido_dal), valido_al = VALUES(valido_al), caricato = VALUES(caricato)');
    $n = 0; $senza = 0; $visti = [];
    foreach ($righe as $r) { if (trim($r) === '') continue; $c = str_getcsv($r); $cod = mb_strtoupper(trim((string)($c[0] ?? ''))); if ($cod === '' || strlen($cod) > 40) continue;
        $pr = is_numeric(trim((string)($c[3] ?? ''))) ? (float)$c[3] : 0.0; if ($pr <= 0) $senza++;
        $ins->execute([$pid, $cod, $marca, mb_substr(trim((string)($c[1] ?? '')), 0, 255), mb_substr(trim((string)($c[2] ?? '')), 0, 12), $pr > 0 ? round($pr, 4) : null, mb_substr(trim((string)($c[4] ?? '')), 0, 20),
            mb_substr(trim((string)($c[5] ?? '')), 0, 20), mb_substr(trim((string)($c[6] ?? '')), 0, 40), $dt((string)($c[7] ?? '')), $dt((string)($c[8] ?? ''))]); $visti[$cod] = 1; $n++; }
    if (!$n) { if ($tx) $pdo->rollBack(); errore('Il file non contiene righe del listino.'); }
    // la marca si sostituisce: i codici che non ci sono più escono dal catalogo (è la copia del listino del fornitore, nessun documento li usa)
    $tolti = 0; if ($marca !== '') { $st = $pdo->prepare('SELECT codice FROM forn_catalogo WHERE portale_id = ? AND marca = ?'); $st->execute([$pid, $marca]);
        $via = array_values(array_filter($st->fetchAll(PDO::FETCH_COLUMN), fn($c) => !isset($visti[$c])));
        foreach (array_chunk($via, 500) as $ch) { $q = $pdo->prepare('DELETE FROM forn_catalogo WHERE portale_id = ? AND codice IN (' . implode(',', array_fill(0, count($ch), '?')) . ')'); $q->execute(array_merge([$pid], $ch)); $tolti += $q->rowCount(); } }
    if ($tx) $pdo->commit();
    return ['righe' => $n, 'senzaPrezzo' => $senza, 'tolte' => $tolti];
}
/** Prezzi dal vivo per alcuni codici (cache per le ore del portale); gli articoli abbinati entrano nello storico dei prezzi. */
function por_prezzi(array $p, array $codici): array
{
    $pdo = db(); $pid = (int)$p['id']; $out = []; $S = null;
    foreach (array_slice(array_values(array_unique(array_filter(array_map(fn($c) => mb_strtoupper(trim((string)$c)), $codici)))), 0, 10) as $c) {
        $st = $pdo->prepare('SELECT * FROM forn_portale_prezzi WHERE portale_id = ? AND codice = ? AND letto > UTC_TIMESTAMP() - INTERVAL ? HOUR'); $st->execute([$pid, $c, (int)$p['cache_ore']]);
        if ($x = $st->fetch()) { $out[$c] = ['netto' => $x['prezzo_netto'] !== null ? (float)$x['prezzo_netto'] : null, 'listino' => $x['prezzo_listino'] !== null ? (float)$x['prezzo_listino'] : null, 'disponibile' => $x['disponibile'] !== null ? (float)$x['disponibile'] : null,
            'stato' => $x['stato'], 'um' => $x['um'], 'letto' => $x['letto'], 'cache' => 1]; continue; }
        $S ??= new PorSessione($p); $r = $S->prezzo($c);
        if (!$r) { $out[$c] = null; continue; }
        $pdo->prepare('INSERT INTO forn_portale_prezzi (portale_id, codice, prezzo_netto, prezzo_listino, disponibile, stato, um, descrizione, letto) VALUES (?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())
            ON DUPLICATE KEY UPDATE prezzo_netto = VALUES(prezzo_netto), prezzo_listino = VALUES(prezzo_listino), disponibile = VALUES(disponibile), stato = VALUES(stato), um = VALUES(um), descrizione = VALUES(descrizione), letto = VALUES(letto)')
            ->execute([$pid, $c, $r['netto'], $r['listino'], $r['disponibile'], $r['stato'], $r['um'], $r['descrizione']]);
        if ($r['netto']) { $st = $pdo->prepare('SELECT articolo_id FROM articoli_fornitori WHERE fornitore_id = ? AND UPPER(codice) = ?'); $st->execute([(int)$p['fornitore_id'], $c]);
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $a) $pdo->prepare('INSERT INTO forn_prezzi_portale (articolo_id, fornitore_id, data, prezzo, um, codice) VALUES (?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE prezzo = VALUES(prezzo), um = VALUES(um), codice = VALUES(codice), letto = UTC_TIMESTAMP()')
                ->execute([(int)$a, (int)$p['fornitore_id'], pr_oggi(), $r['netto'], $r['um'] ?: null, $c]); }
        $out[$c] = $r + ['letto' => gmdate('Y-m-d H:i:s'), 'cache' => 0];
    }
    return $out;
}
/** Proposte di abbinamento: articoli del fornitore senza codice, con un codice del costruttore nella descrizione («COD 504006261») che corrisponde a un codice del catalogo (anche dopo il prefisso della marca). */
function por_proposte(array $p): array
{
    $pdo = db(); $pid = (int)$p['id']; $out = [];
    foreach ($pdo->query("SELECT af.articolo_id, a.codice, a.descrizione FROM articoli_fornitori af JOIN articoli a ON a.id = af.articolo_id WHERE af.fornitore_id = {$p['fornitore_id']} AND af.codice = '' AND a.attivo = 1 ORDER BY a.codice LIMIT 2000") as $a) {
        if (!preg_match_all('~(?:COD(?:ICE)?\.?\s*|\s-\s)([A-Z0-9][A-Z0-9./-]{4,})~i', $a['descrizione'], $m)) continue;
        foreach (array_unique($m[1]) as $tok) { $t = strtoupper(str_replace(['.', ' '], '', $tok));
            $st = $pdo->prepare('SELECT codice, descrizione, prezzo_listino FROM forn_catalogo WHERE portale_id = ? AND (codice = ? OR SUBSTRING(codice, 4) = ?) LIMIT 3'); $st->execute([$pid, $t, $t]);
            foreach ($st as $c) $out[] = ['articoloId' => (int)$a['articolo_id'], 'articolo' => $a['codice'] . ' · ' . $a['descrizione'], 'codice' => $c['codice'], 'descrizione' => $c['descrizione'], 'listino' => $c['prezzo_listino'] !== null ? (float)$c['prezzo_listino'] : null]; }
        if (count($out) >= 300) break;
    }
    return $out;
}
function por_json(array $p): array
{
    $par = json_decode((string)$p['parametri'], true) ?: [];
    $M = []; foreach (db()->query("SELECT marca, COUNT(*) n, SUM(prezzo_listino IS NULL) s, MAX(caricato) c FROM forn_catalogo WHERE portale_id = {$p['id']} GROUP BY marca ORDER BY marca") as $m) $M[] = ['marca' => $m['marca'], 'righe' => (int)$m['n'], 'senzaPrezzo' => (int)$m['s'], 'caricato' => $m['c']];
    return ['id' => (int)$p['id'], 'fornitoreId' => (int)$p['fornitore_id'], 'fornitore' => (string)db()->query("SELECT ragione_sociale FROM fornitori WHERE id = {$p['fornitore_id']}")->fetchColumn(), 'nome' => $p['nome'], 'tipo' => $p['tipo'],
        'url' => $p['url'], 'utente' => $p['utente'], 'passwordImpostata' => $p['password'] ? 1 : 0, 'parametri' => $par, 'marche' => $par['marche'] ?? [], 'limiteMinuto' => (int)$p['limite_minuto'], 'cacheOre' => (int)$p['cache_ore'], 'attivo' => (int)$p['attivo'],
        'catalogo' => $M, 'abbinati' => (int)db()->query("SELECT COUNT(*) FROM articoli_fornitori WHERE fornitore_id = {$p['fornitore_id']} AND codice <> ''")->fetchColumn(),
        'chiamate' => array_map(fn($c) => ['quando' => $c['quando'], 'operazione' => $c['operazione'], 'esito' => $c['esito'], 'ms' => $c['ms'] !== null ? (int)$c['ms'] : null, 'dettaglio' => $c['dettaglio'], 'utente' => $c['utente']],
            db()->query("SELECT * FROM forn_portali_chiamate WHERE portale_id = {$p['id']} ORDER BY id DESC LIMIT 30")->fetchAll())];
}
function por_api(string $a): void
{
    $az = AZ(); $pdo = db();
    $gestisce = fn() => richiedi_perm(acq_funzione(), 'M');
    $cerca = function () { $u = richiedi(); if (!puo($u, 'rda') && !puo($u, acq_funzione())) errore('Non hai accesso ai portali dei fornitori.', 403); return $u; };
    switch ($a) {
    case 'por_dati':
        $u = richiedi_perm(acq_funzione(), 'L');
        json_out(['portali' => array_map('por_json', $pdo->query("SELECT * FROM forn_portali WHERE azienda_id = $az ORDER BY nome")->fetchAll()), 'tipi' => POR_TIPI, 'modifica' => puo($u, acq_funzione(), 'M') ? 1 : 0,
            'fornitori' => array_map(fn($f) => ['id' => (int)$f['id'], 'nome' => $f['ragione_sociale']], $pdo->query("SELECT id, ragione_sociale FROM fornitori WHERE azienda_id = $az AND attivo = 1 ORDER BY ragione_sociale")->fetchAll())]);
    case 'por_salva':
        $u = $gestisce(); $in = input(); $id = (int)($in['id'] ?? 0);
        $tipo = isset(POR_TIPI[$in['tipo'] ?? '']) ? $in['tipo'] : errore('Tipo di portale non valido.');
        $url = rtrim(trim((string)($in['url'] ?? '')), '/'); if ($tipo === 'sap_spo' && !preg_match('~^https://[a-z0-9.-]+(:\d+)?$~i', $url)) errore('Indirizzo: serve https://nome.dominio (senza percorso).');
        $lim = (int)($in['limiteMinuto'] ?? 20); $cache = (int)($in['cacheOre'] ?? 24); if ($lim < 1 || $lim > 120 || $cache < 0 || $cache > 720) errore('Limite al minuto tra 1 e 120, cache tra 0 e 720 ore.');
        $v = ['nome' => testo($in['nome'] ?? '', 120, true, 'Nome'), 'tipo' => $tipo, 'url' => $url, 'utente' => testo($in['utente'] ?? '', 120, false, 'Utente'), 'limite_minuto' => $lim, 'cache_ore' => $cache, 'attivo' => empty($in['attivo']) ? 0 : 1];
        if (($in['password'] ?? '') !== '') $v['password'] = posta_cifra((string)$in['password']);   // si scrive solo quando la si cambia; non torna mai al browser
        if ($v['attivo'] && $tipo === 'sap_spo' && ($v['utente'] === '' || (!isset($v['password']) && !($id && $pdo->query("SELECT password IS NOT NULL FROM forn_portali WHERE id = $id")->fetchColumn())))) errore('Per accendere il collegamento servono utente e password.');
        if ($id) { por_leggi($id); $pdo->prepare('UPDATE forn_portali SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($v))) . ', aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute([...array_values($v), $u['username'], $id]); }
        else { $f = (int)($in['fornitoreId'] ?? 0); della_azienda('fornitori', $f, 'Fornitore'); $q = $pdo->prepare('SELECT 1 FROM forn_portali WHERE azienda_id = ? AND fornitore_id = ?'); $q->execute([$az, $f]); if ($q->fetch()) errore('Questo fornitore ha già il suo portale.');
            $pdo->prepare('INSERT INTO forn_portali (azienda_id, fornitore_id, ' . implode(', ', array_keys($v)) . ', aggiornato, aggiornato_da, creato_da) VALUES (?, ?' . str_repeat(', ?', count($v)) . ', UTC_TIMESTAMP(), ?, ?)')->execute([$az, $f, ...array_values($v), $u['username'], $u['username']]); $id = (int)$pdo->lastInsertId(); }
        registra('por_salva', "portale $id" . (isset($v['password']) ? ' (password cambiata)' : '')); json_out(['ok' => true, 'id' => $id]);
    case 'por_prova':   // login, parametri del cliente dal profilo, marche del listino
        $u = $gestisce(); $p = por_leggi((int)(input()['id'] ?? 0)); $S = new PorSessione($p);
        $par = $S->profilo(); $par['marche'] = $S->marche($par['business_organization']);
        $pdo->prepare('UPDATE forn_portali SET parametri = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute([json_encode($par, JSON_UNESCAPED_UNICODE), $u['username'], $p['id']]);
        registra('por_prova', "portale {$p['id']}"); json_out(['ok' => true, 'marche' => $par['marche']]);
    case 'por_listino':   // scarica il listino di una marca
        $u = $gestisce(); $in = input(); $p = por_leggi((int)($in['id'] ?? 0)); $m = mb_strtoupper(trim((string)($in['marca'] ?? '')));
        if (!in_array($m, array_column($p['par']['marche'] ?? [], 'codice'), true)) errore('Marca non valida: prima «Prova il collegamento» per leggere le marche.');
        $r = por_carica_csv($p, (new PorSessione($p))->listino($m), $m); registra('por_listino', "portale {$p['id']} marca $m: {$r['righe']} righe"); json_out(['ok' => true] + $r);
    case 'por_file':   // listino caricato dal file (anche per i portali senza collegamento)
        $u = $gestisce(); $p = por_leggi((int)($_POST['id'] ?? 0)); $f = $_FILES['file'] ?? null;
        if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || $f['size'] > 50 * 1024 * 1024) errore('Carica il file CSV del listino (al massimo 50 MB).');
        $m = mb_strtoupper(preg_replace('/[^A-Z0-9]/i', '', (string)($_POST['marca'] ?? ''))); if (strlen($m) > 10) errore('Marca: al massimo 10 caratteri.');
        $r = por_carica_csv($p, (string)file_get_contents($f['tmp_name']), $m); registra('por_file', "portale {$p['id']} marca $m: {$r['righe']} righe"); json_out(['ok' => true] + $r);
    case 'por_cerca':   // ricerca nei cataloghi (codice o descrizione), con l'articolo abbinato e l'ultimo prezzo letto
        $cerca(); $q = trim((string)($_GET['q'] ?? '')); if (mb_strlen($q) < 3) json_out(['righe' => []]);
        $pid = (int)($_GET['portale'] ?? 0); $w = $pid ? ' AND p.id = ' . $pid : '';
        $parole = array_slice(preg_split('/\s+/', mb_strtoupper($q)), 0, 5); $cond = []; $args = [];
        foreach ($parole as $x) { $cond[] = '(c.codice LIKE ? OR c.descrizione LIKE ?)'; $args[] = $x . '%'; $args[] = '%' . $x . '%'; }
        $st = $pdo->prepare("SELECT c.*, p.nome portale, p.fornitore_id, p.id pid, (SELECT af.articolo_id FROM articoli_fornitori af WHERE af.fornitore_id = p.fornitore_id AND UPPER(af.codice) = c.codice LIMIT 1) art,
            pp.prezzo_netto, pp.disponibile, pp.letto FROM forn_catalogo c JOIN forn_portali p ON p.id = c.portale_id LEFT JOIN forn_portale_prezzi pp ON pp.portale_id = c.portale_id AND pp.codice = c.codice
            WHERE p.azienda_id = $az$w AND " . implode(' AND ', $cond) . ' ORDER BY (c.codice = ?) DESC, c.codice LIMIT 60');
        $st->execute(array_merge($args, [mb_strtoupper($q)]));
        $A = []; $R = $st->fetchAll(); $ids = array_filter(array_map(fn($r) => (int)$r['art'], $R));
        if ($ids) foreach ($pdo->query('SELECT id, codice, descrizione, um FROM articoli WHERE id IN (' . implode(',', $ids) . ')') as $x) $A[(int)$x['id']] = $x;
        json_out(['righe' => array_map(fn($r) => ['portaleId' => (int)$r['pid'], 'portale' => $r['portale'], 'fornitoreId' => (int)$r['fornitore_id'], 'codice' => $r['codice'], 'marca' => $r['marca'], 'descrizione' => $r['descrizione'], 'um' => $r['um'],
            'listino' => $r['prezzo_listino'] !== null ? (float)$r['prezzo_listino'] : null, 'famiglia' => $r['famiglia_sconto'], 'validoAl' => $r['valido_al'], 'netto' => $r['prezzo_netto'] !== null ? (float)$r['prezzo_netto'] : null,
            'disponibile' => $r['disponibile'] !== null ? (float)$r['disponibile'] : null, 'letto' => $r['letto'],
            'articolo' => $r['art'] && isset($A[(int)$r['art']]) ? ['id' => (int)$r['art'], 'codice' => $A[(int)$r['art']]['codice'], 'descrizione' => $A[(int)$r['art']]['descrizione'], 'um' => $A[(int)$r['art']]['um']] : null], $R)]);
    case 'por_prezzo':   // prezzo netto e disponibilità dal vivo (al massimo 10 codici)
        $cerca(); $in = input(); $p = por_leggi((int)($in['id'] ?? 0)); json_out(['prezzi' => (object)por_prezzi($p, (array)($in['codici'] ?? []))]);
    case 'por_proposte':
        richiedi_perm(acq_funzione(), 'L'); json_out(['proposte' => por_proposte(por_leggi((int)($_GET['id'] ?? 0)))]);
    case 'por_abbina':   // codice del fornitore sull'articolo (articoli_fornitori); l'articolo resta com'è
        $u = $gestisce(); $in = input(); $p = por_leggi((int)($in['id'] ?? 0)); $art = (int)($in['articoloId'] ?? 0);
        if (!$art && ($c = trim((string)($in['articoloCodice'] ?? ''))) !== '') { $q = $pdo->prepare('SELECT id FROM articoli WHERE azienda_id = ? AND codice = ?'); $q->execute([$az, $c]); $art = (int)$q->fetchColumn() ?: errore("Articolo $c non trovato."); }
        della_azienda('articoli', $art, 'Articolo');
        $cod = mb_strtoupper(trim((string)($in['codice'] ?? ''))); $st = $pdo->prepare('SELECT descrizione FROM forn_catalogo WHERE portale_id = ? AND codice = ?'); $st->execute([$p['id'], $cod]); $d = $st->fetchColumn();
        if ($d === false) errore('Codice non presente nel listino del fornitore.');
        $q = $pdo->prepare('SELECT articolo_id FROM articoli_fornitori WHERE fornitore_id = ? AND UPPER(codice) = ? AND articolo_id <> ?'); $q->execute([$p['fornitore_id'], $cod, $art]);
        if ($x = $q->fetchColumn()) errore('Questo codice è già abbinato a un altro articolo (id ' . (int)$x . ').');
        $pdo->prepare("INSERT INTO articoli_fornitori (articolo_id, fornitore_id, codice, descrizione) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE codice = VALUES(codice), descrizione = IF(descrizione = '', VALUES(descrizione), descrizione)")
            ->execute([$art, $p['fornitore_id'], $cod, mb_substr((string)$d, 0, 200)]);
        registra('por_abbina', "articolo $art ↔ $cod"); json_out(['ok' => true]);
    }
    errore('Azione sconosciuta.');
}
