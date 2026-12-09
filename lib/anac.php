<?php
/**
 * v266: dati aperti di ANAC (Banca dati nazionale dei contratti pubblici) per i CIG di accordi quadro e attuativi.
 * Il sito di ANAC non accetta letture automatiche: i file pubblici (categorie delle opere, CIG per anno, aggiudicatari) li scarica una persona
 * dal browser e li carica nel gestionale. Il file viene letto nel browser e al server arrivano solo le righe dei nostri CIG.
 * Qui c'è solo la copia di quelle righe (anac_cig, anac_categorie, anac_aggiudicatari); le proposte di SOA e CPV si calcolano confrontandole con
 * le righe dei contratti (contratto_qualifiche) e si applicano solo dove il contratto non ne ha già: quello scritto a mano non si tocca.
 */
if (!defined('PREVISTO')) exit;

/** Codici delle categorie di ANAC che non sono categorie SOA: indicano la natura della parte (per esempio un contratto di servizi con lavori scorporabili). */
const ANAC_NON_SOA = ['FS' => 'servizi', 'FB' => 'forniture di beni', '999' => 'categoria non definita', 'AA' => 'qualificazione propria della stazione appaltante'];
const ANAC_TIPI_FILE = ['categorie' => 'Categorie delle opere', 'cig' => 'CIG (bandi)', 'aggiudicatari' => 'Aggiudicatari'];

function anac_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS anac_cig (cig CHAR(10) NOT NULL PRIMARY KEY, cpv VARCHAR(12) NULL, cpv_descrizione VARCHAR(400) NULL, oggetto VARCHAR(1000) NULL, importo DECIMAL(15,2) NULL,
        cig_aq VARCHAR(12) NULL, stazione VARCHAR(255) NULL, aggiornato DATETIME NOT NULL) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS anac_categorie (cig CHAR(10) NOT NULL, categoria VARCHAR(16) NOT NULL, tipo VARCHAR(40) NOT NULL DEFAULT '', PRIMARY KEY (cig, categoria, tipo)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS anac_aggiudicatari (cig CHAR(10) NOT NULL, codice_fiscale VARCHAR(16) NOT NULL, denominazione VARCHAR(255) NOT NULL DEFAULT '', ruolo VARCHAR(80) NOT NULL DEFAULT '',
        PRIMARY KEY (cig, codice_fiscale)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS anac_file (id INT AUTO_INCREMENT PRIMARY KEY, nome VARCHAR(255) NOT NULL, tipo VARCHAR(16) NOT NULL, righe_lette INT NOT NULL DEFAULT 0, righe_nostre INT NOT NULL DEFAULT 0,
        cig_trovati INT NOT NULL DEFAULT 0, caricato DATETIME NOT NULL, caricato_da VARCHAR(60) NOT NULL DEFAULT '') $T");
    if (tabella_esiste('menu_cfg')) $pdo->exec("INSERT IGNORE INTO menu_cfg (azienda_id, divisione_id, chiave, etichetta, padre, ordine, nascosta, aggiornato, aggiornato_da) SELECT azienda_id, divisione_id, 'stranac', '', padre, COALESCE(ordine, 0) + 2, 0, UTC_TIMESTAMP(), 'aggiornamento' FROM menu_cfg WHERE chiave = 'strarchivio'");
}
function anac_cig_ok(string $c): bool { return (bool)preg_match('/^[A-Z0-9]{10}$/', $c); }
/** Contratti dell'azienda con il loro CIG (maiuscolo, senza spazi). */
function anac_contratti(int $az): array
{
    return db()->query("SELECT 'aq' t, a.id, a.codice, a.descrizione, a.stato, UPPER(TRIM(a.cig)) cig, NULL aq_id, c.ragione_sociale comm FROM str_accordi_quadro a LEFT JOIN clienti c ON c.id = a.committente_id WHERE a.azienda_id = $az
        UNION ALL SELECT 'att', a.id, a.codice, a.descrizione, a.stato, UPPER(TRIM(a.cig)), a.aq_id, c.ragione_sociale FROM str_attuativi a LEFT JOIN clienti c ON c.id = a.committente_id WHERE a.azienda_id = $az ORDER BY codice")->fetchAll();
}
/** CIG da cercare nei file (tutte le aziende). */
function anac_cig_nostri(): array
{
    $C = db()->query("SELECT UPPER(TRIM(cig)) FROM str_accordi_quadro UNION SELECT UPPER(TRIM(cig)) FROM str_attuativi")->fetchAll(PDO::FETCH_COLUMN);
    return array_values(array_filter($C, 'anac_cig_ok'));
}
/** Righe dei nostri CIG lette dal file nel browser. Per ogni CIG presente nel file si sostituisce quello che c'era (il file è la fonte). */
function anac_carica(string $tipo, string $nome, array $righe, int $lette, string $chi): array
{
    if (!isset(ANAC_TIPI_FILE[$tipo])) errore('Tipo di file non valido.');
    $nostri = array_flip(anac_cig_nostri()); $pdo = db(); $per = [];
    foreach (array_slice($righe, 0, 20000) as $r) { $c = strtoupper(trim((string)($r['cig'] ?? ''))); if (isset($nostri[$c])) $per[$c][] = $r; }
    $pdo->beginTransaction();
    $n = 0;
    foreach ($per as $cig => $R) {
        if ($tipo === 'categorie') {
            $pdo->prepare('DELETE FROM anac_categorie WHERE cig = ?')->execute([$cig]);
            $st = $pdo->prepare('INSERT IGNORE INTO anac_categorie (cig, categoria, tipo) VALUES (?, ?, ?)');
            foreach ($R as $r) { $cat = mb_substr(trim((string)($r['categoria'] ?? '')), 0, 16); if ($cat === '') continue; $st->execute([$cig, $cat, mb_substr(trim((string)($r['tipo'] ?? '')), 0, 40)]); $n++; }
        } elseif ($tipo === 'aggiudicatari') {
            $pdo->prepare('DELETE FROM anac_aggiudicatari WHERE cig = ?')->execute([$cig]);
            $st = $pdo->prepare('INSERT IGNORE INTO anac_aggiudicatari (cig, codice_fiscale, denominazione, ruolo) VALUES (?, ?, ?, ?)');
            foreach ($R as $r) { $cf = mb_substr(strtoupper(trim((string)($r['codice_fiscale'] ?? ''))), 0, 16); if ($cf === '') continue;
                $st->execute([$cig, $cf, mb_substr(trim((string)($r['denominazione'] ?? '')), 0, 255), mb_substr(trim((string)($r['ruolo'] ?? '')), 0, 80)]); $n++; }
        } else {
            $pv = array_values(array_filter($R, fn($x) => in_array(strtoupper(trim((string)($x['flag_prevalente'] ?? ''))), ['1', 'S', 'SI', 'TRUE'], true)));   // il CPV prevalente, se il file lo indica
            $r = $pv ? $pv[0] : end($R); $imp = trim((string)($r['importo'] ?? '')); $imp = $imp === '' ? null : (float)str_replace(',', '.', $imp);
            $pdo->prepare('INSERT INTO anac_cig (cig, cpv, cpv_descrizione, oggetto, importo, cig_aq, stazione, aggiornato) VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())
                ON DUPLICATE KEY UPDATE cpv = VALUES(cpv), cpv_descrizione = VALUES(cpv_descrizione), oggetto = VALUES(oggetto), importo = VALUES(importo), cig_aq = VALUES(cig_aq), stazione = VALUES(stazione), aggiornato = VALUES(aggiornato)')
                ->execute([$cig, mb_substr(trim((string)($r['cpv'] ?? '')), 0, 12) ?: null, mb_substr(trim((string)($r['cpv_descrizione'] ?? '')), 0, 400) ?: null, mb_substr(trim((string)($r['oggetto'] ?? '')), 0, 1000) ?: null,
                    $imp, mb_substr(strtoupper(trim((string)($r['cig_aq'] ?? ''))), 0, 12) ?: null, mb_substr(trim((string)($r['stazione'] ?? '')), 0, 255) ?: null]); $n++;
        }
    }
    $pdo->prepare('INSERT INTO anac_file (nome, tipo, righe_lette, righe_nostre, cig_trovati, caricato, caricato_da) VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)')->execute([mb_substr($nome, 0, 255), $tipo, max(0, $lette), $n, count($per), $chi]);
    $pdo->commit();
    registra('anac_carica', "$nome: " . count($per) . " CIG, $n righe");
    return ['cig' => count($per), 'righe' => $n];
}
/** Categoria di ANAC → codice della tabella SOA («OS12A», «OS 12-A», «os12-a» → «OS 12-A»); null se non riconosciuta. */
function anac_soa(string $c): ?string
{
    static $M = null; if ($M === null) { $M = []; foreach (array_keys(APL_SOA) as $k) $M[preg_replace('/[^A-Z0-9]/', '', $k)] = $k; }
    return $M[preg_replace('/[^A-Z0-9]/', '', strtoupper($c))] ?? null;
}
/** Tipo di ANAC → ruolo: prevalente o scorporabile; null se non riconosciuto. */
function anac_ruolo(string $t): ?string
{
    $t = strtoupper(trim($t)); return $t === 'P' || str_contains($t, 'PREVAL') ? 'prevalente' : ($t === 'S' || str_contains($t, 'SCORP') ? 'scorporabile' : null);
}
/** CPV di ANAC → codice del vocabolario (per le prime 8 cifre). */
function anac_cpv(?string $c): ?string
{
    if (!$c || !preg_match('/(\d{8})/', $c, $m)) return null; $st = db()->prepare('SELECT codice FROM cpv WHERE codice LIKE ?'); $st->execute([$m[1] . '-%']); return $st->fetchColumn() ?: null;
}
/** Proposte per ogni contratto: categorie e CPV di ANAC confrontati con le righe del contratto (o, per l'attuativo, con quelle che eredita). */
/** v275: società del gruppo (codice fiscale e nome), per riconoscere gli appalti aggiudicati a noi. Modificabili dall'amministratore nella pagina Dati ANAC. */
const ANAC_GRUPPO_BASE = [['02760110391', 'IGSA S.R.L.'], ['02198630390', 'GSA - Gestione Servizi Ambientali S.R.L.'], ['00553830399', 'Intergeos S.R.L.'], ['06934780963', 'Consorzio Stabile 3 Emme (consorzio di cui IGSA fa parte: consorziata esecutrice)']];
function anac_gruppo(): array { $g = json_decode(impostazione('anac_gruppo', ''), true); return is_array($g) ? $g : ANAC_GRUPPO_BASE; }
function anac_del_gruppo(array $r): bool
{
    static $cf = null; $cf ??= array_flip(array_map(fn($g) => strtoupper(trim((string)$g[0])), anac_gruppo()));
    return isset($cf[strtoupper(trim((string)$r['codice_fiscale']))]) || stripos((string)$r['denominazione'], 'IGSA') !== false;
}
function anac_gruppo_salva(array $L, string $chi): void
{
    $out = []; foreach ($L as $g) { $cf = strtoupper(preg_replace('/\s+/', '', (string)($g['cf'] ?? ''))); $n = mb_substr(trim((string)($g['nome'] ?? '')), 0, 160); if ($cf === '' && $n === '') continue;
        if (!preg_match('/^([0-9]{11}|[A-Z0-9]{16})$/', $cf)) errore("Codice fiscale non valido: $cf."); $out[] = [$cf, $n]; }
    db()->prepare("INSERT INTO impostazioni (chiave, valore) VALUES ('anac_gruppo', ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)")->execute([json_encode($out, JSON_UNESCAPED_UNICODE)]);
    registra('anac_gruppo', $chi . ': ' . implode(', ', array_map(fn($g) => $g[1] . ' ' . $g[0], $out)));
}
function anac_dati(int $az): array
{
    $pdo = db(); $K = anac_contratti($az);
    $CAT = []; foreach ($pdo->query('SELECT * FROM anac_categorie') as $r) $CAT[$r['cig']][] = $r;
    $CIG = []; foreach ($pdo->query('SELECT * FROM anac_cig') as $r) $CIG[$r['cig']] = $r;
    $AGG = []; foreach ($pdo->query('SELECT * FROM anac_aggiudicatari') as $r) $AGG[$r['cig']][] = $r;
    $Q = []; foreach ($pdo->query('SELECT aq_id, att_id, soa, cpv, ruolo FROM contratto_qualifiche') as $r) { $k = $r['aq_id'] ? 'aq:' . $r['aq_id'] : 'att:' . $r['att_id']; $Q[$k][$r['soa'] !== null ? 'soa' : 'cpv'][] = [$r['soa'] ?? $r['cpv'], $r['ruolo']]; }
    $AQc = []; foreach ($K as $k) if ($k['t'] === 'aq') $AQc[(int)$k['id']] = $k['cig'];
    $out = []; $firma = fn(array $L) => implode('|', array_map(fn($x) => $x[0] . '/' . $x[1], (function ($L) { usort($L, fn($a, $b) => strcmp($a[0], $b[0])); return $L; })($L)));
    foreach ($K as $k) {
        $key = $k['t'] . ':' . $k['id']; $cig = $k['cig']; $x = ['chiave' => $key, 'tipo' => $k['t'], 'id' => (int)$k['id'], 'codice' => $k['codice'], 'descrizione' => $k['descrizione'], 'stato' => $k['stato'], 'committente' => $k['comm'] ?? '', 'cig' => $cig];
        if (!anac_cig_ok($cig)) { $out[] = $x + ['esito' => 'cig_non_valido']; continue; }
        $cats = $CAT[$cig] ?? []; $c = $CIG[$cig] ?? null;
        if (!$cats && !$c) { $out[] = $x + ['esito' => 'nessun_dato']; continue; }
        $soa = []; $nonRic = [];
        $natura = [];
        foreach ($cats as $r) { $s = anac_soa($r['categoria']); $ru = anac_ruolo($r['tipo']); $ns = ANAC_NON_SOA[strtoupper(trim($r['categoria']))] ?? null;
            if ($s && $ru) $soa[] = [$s, $ru]; elseif ($ns) $natura[] = $ns . ($ru ? ' ' . $ru : ''); else $nonRic[] = $r['categoria'] . ($r['tipo'] !== '' ? ' (' . $r['tipo'] . ')' : ''); }
        $cpv = $c ? anac_cpv($c['cpv']) : null; $cpvL = $cpv ? [[$cpv, 'principale']] : [];
        $propri = $Q[$key] ?? []; $ered = ($k['t'] === 'att' && $k['aq_id']) ? ($Q['aq:' . $k['aq_id']] ?? []) : [];
        $val = fn(string $tp) => $propri[$tp] ?? ($ered[$tp] ?? []);   // righe che valgono oggi
        $stato = function (string $tp, array $A) use ($propri, $val, $firma) {
            if (!$A) return 'nessuna'; $V = $val($tp);
            if (!$V) return 'da_applicare'; if ($firma($V) === $firma($A)) return isset($propri[$tp]) ? 'uguale' : 'uguale_aq';
            return isset($propri[$tp]) ? 'diverso' : 'diverso_aq'; };
        $ag = $AGG[$cig] ?? [];
        $out[] = $x + ['esito' => 'dati', 'soa' => $soa, 'soaNonRiconosciute' => $nonRic, 'natura' => $natura, 'statoSoa' => $stato('soa', $soa), 'cpv' => $cpvL, 'cpvAnac' => $c['cpv'] ?? '', 'cpvDescrizione' => $c['cpv_descrizione'] ?? '',
            'statoCpv' => $stato('cpv', $cpvL), 'attuali' => ['soa' => $val('soa'), 'cpv' => $val('cpv')], 'daAq' => !isset($propri['soa']) && $k['t'] === 'att',
            'oggetto' => $c['oggetto'] ?? '', 'importo' => $c && $c['importo'] !== null ? (float)$c['importo'] : null, 'stazione' => $c['stazione'] ?? '',
            'cigAq' => $c['cig_aq'] ?? '', 'cigAqNostro' => $k['t'] === 'att' && $k['aq_id'] ? ($AQc[(int)$k['aq_id']] ?? '') : '',
            'aggiudicatari' => array_map(fn($r) => ['cf' => $r['codice_fiscale'], 'nome' => $r['denominazione'], 'ruolo' => $r['ruolo']], $ag),
            'igsaAggiudicataria' => $ag ? (bool)($nostre = array_values(array_filter($ag, fn($r) => anac_del_gruppo($r)))) : null,   // v275: una società del gruppo (IGSA, GSA, Intergeos…)
            'gruppo' => $ag ? array_map(fn($r) => trim($r['denominazione'] . ($r['ruolo'] !== '' ? ' (' . mb_strtolower($r['ruolo']) . ')' : '')), $nostre ?? []) : []];
    }
    return ['gruppoSocieta' => anac_gruppo(), 'contratti' => $out, 'file' => $pdo->query('SELECT * FROM anac_file ORDER BY id DESC LIMIT 30')->fetchAll(), 'cigNostri' => count(anac_cig_nostri()),
        'conteggi' => ['categorie' => (int)$pdo->query('SELECT COUNT(DISTINCT cig) FROM anac_categorie')->fetchColumn(), 'cig' => (int)$pdo->query('SELECT COUNT(*) FROM anac_cig')->fetchColumn(),
            'aggiudicatari' => (int)$pdo->query('SELECT COUNT(DISTINCT cig) FROM anac_aggiudicatari')->fetchColumn()]];
}
/** v267: prova del collegamento dal server ai dati aperti di ANAC, premuta da un amministratore. Due letture pubbliche, senza credenziali e con un nome
 *  del programma dichiarato: la pagina del dataset delle categorie e l'interfaccia del catalogo (per sapere se si può scaricare in automatico). Nessun dato viene salvato. */
function anac_prova(string $chi): array
{
    $out = [];
    foreach (['Pagina del dataset' => 'https://dati.anticorruzione.it/opendata/dataset/categorie-opera', 'Interfaccia del catalogo (API)' => 'https://dati.anticorruzione.it/opendata/api/3/action/package_show?id=categorie-opera'] as $nome => $url) {
        $c = curl_init($url);
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_USERAGENT => 'IGSA-gestionale/1.0 (+https://igsait.com; dati aperti ANAC per i CIG dei propri contratti)', CURLOPT_HTTPHEADER => ['Accept: application/json, text/html']]);
        $b = (string)curl_exec($c); $i = curl_getinfo($c); $e = curl_error($c); curl_close($c);
        $rif = stripos($b, 'Request Rejected') !== false; $j = json_decode($b, true); $ris = [];
        if (is_array($j) && !empty($j['result']['resources'])) foreach (array_slice($j['result']['resources'], 0, 40) as $r) $ris[] = ['nome' => (string)($r['name'] ?? ''), 'formato' => (string)($r['format'] ?? ''), 'url' => (string)($r['url'] ?? ''), 'byte' => (int)($r['size'] ?? 0)];
        $out[] = ['prova' => $nome, 'url' => $url, 'http' => (int)($i['http_code'] ?? 0), 'tipo' => (string)($i['content_type'] ?? ''), 'byte' => strlen($b), 'errore' => $e,
            'esito' => $e !== '' ? 'non raggiungibile' : ($rif ? 'rifiutato dal filtro di ANAC' : (($i['http_code'] ?? 0) === 200 ? (is_array($j) ? 'risponde (dati leggibili)' : 'risponde') : 'risposta ' . ($i['http_code'] ?? 0))), 'risorse' => $ris];
    }
    registra('anac_prova', $chi . ': ' . implode('; ', array_map(fn($x) => $x['prova'] . ' ' . $x['esito'], $out)));
    return ['prove' => $out, 'quando' => gmdate('Y-m-d H:i:s')];
}
/** Applica le proposte: solo ai contratti che per quel tipo (SOA o CPV) non hanno righe proprie e la cui situazione è «da applicare» o «diversa dall'accordo quadro». */
function anac_applica(array $chiavi, array $tipi, int $az, string $chi): array
{
    $n = ['soa' => 0, 'cpv' => 0]; $chiavi = array_map('strval', $chiavi);
    // prima gli accordi quadro, poi gli attuativi ricalcolati: l'attuativo uguale al suo accordo quadro non riceve righe (vale quello dell'accordo quadro)
    foreach (['aq', 'att'] as $giro) {
        $D = []; foreach (anac_dati($az)['contratti'] as $x) $D[$x['chiave']] = $x;
        $pdo = db(); $pdo->beginTransaction();
        foreach ($chiavi as $k) { $x = $D[$k] ?? null; if (!$x || $x['esito'] !== 'dati' || $x['tipo'] !== $giro) continue; $col = $x['tipo'] === 'aq' ? 'aq_id' : 'att_id';
            foreach (['soa' => 'statoSoa', 'cpv' => 'statoCpv'] as $tp => $st) {
                if (!in_array($tp, $tipi, true) || !in_array($x[$st], ['da_applicare', 'diverso_aq'], true)) continue;
                if ((int)$pdo->query("SELECT COUNT(*) FROM contratto_qualifiche WHERE $col = {$x['id']} AND " . ($tp === 'soa' ? 'soa' : 'cpv') . ' IS NOT NULL')->fetchColumn()) continue;   // scritto a mano nel frattempo
                $ins = $pdo->prepare("INSERT INTO contratto_qualifiche ($col, soa, cpv, ruolo, ordine) VALUES (?, ?, ?, ?, ?)"); $o = 0;
                foreach ($x[$tp] as [$cod, $ru]) $ins->execute([$x['id'], $tp === 'soa' ? $cod : null, $tp === 'cpv' ? $cod : null, $ru, $o++]);
                $n[$tp]++; } }
        $pdo->commit();
    }
    registra('anac_applica', "$chi: SOA su {$n['soa']} contratti, CPV su {$n['cpv']}");
    return $n;
}
