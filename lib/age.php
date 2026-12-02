<?php
/**
 * Collegamento al portale Autostrade per l'Italia «AGE» (Google Earth Enterprise per Autostrade, area riservata).
 * Le credenziali stanno nelle impostazioni (password cifrata) e si usano solo dal server; la sessione (cookie) resta in un file
 * fuori dalla cartella pubblica. Solo indirizzi del dominio autostrade.it.
 */
if (!defined('PREVISTO')) exit;

const AGE_BASE = 'https://www2.autostrade.it';

function age_credenziali(): array
{
    return ['utente' => impostazione('age_utente', ''), 'password' => posta_decifra(impostazione('age_password', ''))];
}
function age_credenziali_salva(string $utente, string $password): void
{
    $s = db()->prepare('INSERT INTO impostazioni (chiave, valore) VALUES (?, ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)');
    $s->execute(['age_utente', $utente]);
    if ($password !== '') $s->execute(['age_password', posta_cifra($password)]);
}
function age_cookie_file(): string
{
    $d = cartella_allegati() . '/.age'; if (!is_dir($d)) @mkdir($d, 0700, true);
    return $d . '/sessione.txt';
}
/** Richiesta HTTP al portale (GET o POST con campi), con i cookie della sessione. Ritorna codice, url finale, intestazioni e corpo. */
function age_http(string $url, ?array $post = null, array $hdr = []): array
{
    if (!str_starts_with($url, 'http')) $url = AGE_BASE . '/' . ltrim($url, '/');
    $host = (string)parse_url($url, PHP_URL_HOST);
    if (!preg_match('/(^|\.)autostrade\.it$/i', $host)) throw new RuntimeException('Indirizzo non ammesso: ' . $host);
    if (!function_exists('curl_init')) throw new RuntimeException('estensione curl non disponibile sul server');
    $ch = curl_init($url); $H = []; $corpo = '';
    curl_setopt_array($ch, [CURLOPT_WRITEFUNCTION => function ($c, $d) use (&$corpo) { $corpo .= $d; return strlen($d); }, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 8, CURLOPT_TIMEOUT => 40, CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_COOKIEJAR => age_cookie_file(), CURLOPT_COOKIEFILE => age_cookie_file(), CURLOPT_ENCODING => '',
        CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36',
        CURLOPT_HTTPHEADER => array_merge(['Accept-Language: it-IT,it;q=0.9'], $hdr),
        CURLOPT_HEADERFUNCTION => function ($c, $l) use (&$H) { $p = strpos($l, ':'); if ($p) $H[strtolower(trim(substr($l, 0, $p)))][] = trim(substr($l, $p + 1)); return strlen($l); }]);
    if ($post !== null) { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post)); }
    curl_exec($ch); $err = curl_error($ch); $b = $corpo;
    if (str_contains($err, 'unexpected eof')) $err = '';   // il server chiude la connessione senza avviso TLS: i dati ricevuti sono completi
    $r = ['codice' => (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE), 'url' => (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL), 'tipo' => (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE),
        'intestazioni' => array_map(fn($v) => implode(' | ', $v), array_diff_key($H, ['set-cookie' => 1])), 'cookie' => array_map(fn($c) => explode('=', $c, 2)[0], $H['set-cookie'] ?? []),
        'corpo' => $b === false ? '' : $b, 'errore' => $err];
    curl_close($ch);
    return $r;
}
/** Moduli (form) e campi di una pagina HTML: per capire come si accede. Le password non vengono mai restituite. */
function age_moduli(string $html): array
{
    $F = [];
    if (preg_match_all('/<form\b([^>]*)>(.*?)<\/form>/is', $html, $mm, PREG_SET_ORDER)) foreach ($mm as $m) {
        preg_match('/action\s*=\s*["\']([^"\']*)/i', $m[1], $a); preg_match('/method\s*=\s*["\']?(\w+)/i', $m[1], $me);
        $campi = [];
        if (preg_match_all('/<(input|select|textarea)\b([^>]*)>/i', $m[2], $ii, PREG_SET_ORDER)) foreach ($ii as $i) {
            preg_match('/name\s*=\s*["\']([^"\']*)/i', $i[2], $n); preg_match('/type\s*=\s*["\']([^"\']*)/i', $i[2], $t); preg_match('/value\s*=\s*["\']([^"\']*)/i', $i[2], $v);
            $tp = strtolower($t[1] ?? $i[1]);
            $campi[] = ['nome' => $n[1] ?? '', 'tipo' => $tp, 'valore' => $tp === 'password' ? '' : mb_substr(html_entity_decode($v[1] ?? ''), 0, 200)];
        }
        $F[] = ['azione' => html_entity_decode($a[1] ?? ''), 'metodo' => strtoupper($me[1] ?? 'GET'), 'campi' => $campi];
    }
    return $F;
}
/** Riassunto di una risposta: stato, moduli, script, collegamenti, testo (per esplorare il portale senza esporre dati sensibili). */
function age_riassunto(array $r, int $testo = 3000): array
{
    $h = $r['corpo'];
    preg_match_all('/<script\b[^>]*src\s*=\s*["\']([^"\']+)/i', $h, $sc); preg_match_all('/<(?:a|link|iframe)\b[^>]*(?:href|src)\s*=\s*["\']([^"\'#][^"\']*)/i', $h, $ln);
    preg_match_all('/(?:url|href|src|file|kml|layer)\s*[:=]\s*["\']([^"\']{4,200})["\']/i', $h, $js);
    $t = trim(preg_replace('/\s+/', ' ', strip_tags(preg_replace('/<(script|style)\b.*?<\/\1>/is', ' ', $h))));
    return ['codice' => $r['codice'], 'url' => $r['url'], 'tipo' => $r['tipo'], 'errore' => $r['errore'], 'cookie' => $r['cookie'], 'intestazioni' => $r['intestazioni'],
        'byte' => strlen($h), 'moduli' => age_moduli($h), 'script' => array_values(array_unique($sc[1])), 'collegamenti' => array_slice(array_values(array_unique($ln[1])), 0, 80),
        'riferimenti_js' => array_slice(array_values(array_unique($js[1])), 0, 80), 'testo' => mb_substr($t, 0, $testo)];
}

/* ---------------- servizi dati del portale (usati dal programma) ---------------- */
function age_attivo(): bool { $c = age_credenziali(); return $c['utente'] !== '' && $c['password'] !== ''; }
/** Accesso al portale (sessione nel file dei cookie del server). */
function age_accedi(): void
{
    $c = age_credenziali(); if ($c['utente'] === '' || $c['password'] === '') throw new RuntimeException('Credenziali del portale Autostrade non impostate.');
    @unlink(age_cookie_file());
    $r = age_http('/pkmslogin.form', ['username' => $c['utente'], 'password' => $c['password'], 'login-form-type' => 'pwd']);
    if (stripos($r['corpo'], 'pkmslogin.form') !== false && stripos($r['corpo'], 'jsonMenuGEE') === false) throw new RuntimeException('Accesso al portale Autostrade non riuscito: controlla utente e password nelle impostazioni.');
    age_http('/AGE/', null);   // la pagina dell'applicazione prepara la sessione (società dell'utente): senza, i servizi rispondono vuoti
}
/** Dati JSON da un servizio del portale (/AGE/php/...): rientra da solo se la sessione è scaduta. */
function age_json(string $servizio, array $par = [], bool $post = true)
{
    $url = '/AGE/php/' . $servizio . ($par ? '?' . http_build_query($par) : '');
    for ($i = 0; $i < 2; $i++) {
        $r = age_http($url, $post ? [] : null);
        $b = trim($r['corpo']);
        if ($b !== '' && ($b[0] === '[' || $b[0] === '{')) { $j = json_decode($b, true);
            if ($j === [] && $i === 0) { age_http('/AGE/', null); continue; }   // sessione dell'applicazione scaduta: la riprepara e riprova
            if ($j !== null) return $j; }
        if ($i === 0) age_accedi();   // pagina di accesso o risposta non valida: nuova sessione e riprova
    }
    throw new RuntimeException('Il portale Autostrade non ha restituito dati (' . $servizio . ').');
}
/** Rami (autostrade, raccordi, complanari) dei tronchi ASPI, in memoria per un giorno. */
function age_rami(): array
{
    $c = json_decode(impostazione('age_rami', ''), true);
    if (is_array($c) && ($c['quando'] ?? 0) > time() - 86400 && !empty($c['rami'])) return $c['rami'];
    $R = [];
    foreach (age_json('lanciaRecuperaTroncoBySoc.php', ['CODSOC' => 6]) as $t)
        foreach (age_json('lanciaRecuperaStradeByTronco.php', ['TRN' => $t['C_TRN']]) as $x)
            $R[] = ['trn' => (int)$x['C_TRN'], 'ram' => trim($x['C_RAM']), 'nome' => trim($x['T_DES_RAM']), 'str' => (int)$x['N_PRG_STR'], 'nprg' => (int)$x['N_PRG_RAM'], 'da' => (float)$x['N_PRG_INI'], 'a' => (float)$x['N_PRG_FIN']];
    db()->prepare('INSERT INTO impostazioni (chiave, valore) VALUES (?, ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)')->execute(['age_rami', json_encode(['quando' => time(), 'rami' => $R])]);
    return $R;
}
/** Codice del portale per il codice dell'autostrada del programma: A1 → A01, A14 → A14, T06 → T06. */
function age_codice(string $cod): string { return preg_match('/^([A-Z])(\d)$/', strtoupper(trim($cod)), $m) ? $m[1] . '0' . $m[2] : strtoupper(trim($cod)); }
/** Coordinate di una progressiva (km) dal portale Autostrade: carreggiata «crescente» (verso km crescenti) o «decrescente»; altrimenti asse tra le due. */
function age_km_coord(string $codAutostrada, float $km, string $carreggiata = ''): ?array
{
    $ram = age_codice($codAutostrada);
    foreach (age_rami() as $r) if ($r['ram'] === $ram && $km >= $r['da'] - 0.0001 && $km <= $r['a'] + 0.0001) {
        $km2 = $km + 0.1 <= $r['a'] ? $km + 0.1 : $km - 0.1;   // un secondo punto per capire il verso dei km
        $P = age_json('lanciaRecuperaKma.php', ['KMDA' => number_format(min($km, $km2), 3, '.', ''), 'KMA' => number_format(max($km, $km2), 3, '.', ''), 'TRN' => $r['trn'], 'RAM' => $r['nprg'], 'STR' => $r['str']]);
        if (!$P) return null;
        $per = [];   // carreggiata → [punto al km minore, punto al km maggiore]
        foreach ($P as $p) $per[$p['C_PER']][] = [(float)$p['Y'], (float)$p['X']];
        $ok = array_filter($per, fn($v) => count($v) >= 2);
        if (!$ok) { $p = reset($per)[0]; return ['lat' => $p[0], 'lon' => $p[1], 'fonte' => 'Autostrade', 'carreggiata' => '']; }
        // verso dei km crescenti (media delle carreggiate) e lato: in Italia si viaggia a destra
        $vx = 0; $vy = 0; $mx = 0; $my = 0; $n = 0;
        foreach ($ok as $v) { $vx += $v[1][1] - $v[0][1]; $vy += $v[1][0] - $v[0][0]; foreach ($v as $q) { $mx += $q[1]; $my += $q[0]; $n++; } }
        $mx /= $n; $my /= $n;
        $lato = []; foreach ($ok as $c => $v) { $wx = $v[0][1] - $mx; $wy = $v[0][0] - $my; $lato[$c] = $vx * $wy - $vy * $wx < 0 ? 'crescente' : 'decrescente'; }
        $pk = fn($v) => $km <= $km2 ? $v[0] : $v[1];   // il punto del km richiesto
        foreach ($ok as $c => $v) if ($carreggiata !== '' && $lato[$c] === $carreggiata) { $q = $pk($v); return ['lat' => round($q[0], 7), 'lon' => round($q[1], 7), 'fonte' => 'Autostrade', 'carreggiata' => $carreggiata, 'per' => (string)$c]; }
        $la = 0; $lo = 0; foreach ($ok as $v) { $q = $pk($v); $la += $q[0]; $lo += $q[1]; }
        return ['lat' => round($la / count($ok), 7), 'lon' => round($lo / count($ok), 7), 'fonte' => 'Autostrade (asse)', 'carreggiata' => ''];
    }
    return null;
}
/** Oggetti del portale entro $dist metri da un punto (svincoli, piazzole, barriere, segnali…): tipo, descrizione, distanza. */
function age_vicino(float $lat, float $lon, int $dist = 300): array
{
    $out = [];
    foreach ((array)age_json('lanciaSearchGeneraleByCoords.php', ['LAT' => $lat, 'LON' => $lon, 'DIST' => $dist], false) as $o)
        $out[] = ['tipo' => (string)($o['TIPO_OBJ'] ?? ''), 'descr' => trim((string)($o['T_DEN_UFF'] ?? '') !== '-' ? ($o['T_DEN_UFF'] ?? '') : ($o['T_DEN_CNV'] ?? '')) ?: (string)($o['C_CAT_1'] ?? ''), 'dist' => (int)round((float)($o['DIST'] ?? 0)),
            'lat' => isset($o['GEO'][0][0]['LAT']) ? (float)$o['GEO'][0][0]['LAT'] : null, 'lon' => isset($o['GEO'][0][0]['LON']) ? (float)$o['GEO'][0][0]['LON'] : null];
    usort($out, fn($a, $b) => $a['dist'] <=> $b['dist']);
    return $out;
}
/** Cantieri SIV (lavori programmati di Autostrade) nel rettangolo: tipo, stato, ordinanza, punti. */
function age_siv(float $latS, float $lonW, float $latN, float $lonE): array
{
    $out = [];
    foreach ((array)age_json('lanciaRecuperaListaCantieriSIVGeomBBOX.php', ['LATNE' => $latN, 'LNGNE' => $lonE, 'LATSW' => $latS, 'LNGSW' => $lonW], false) as $tipo => $L)
        foreach ((array)$L as $c) $out[] = ['tipo' => substr((string)$tipo, 8), 'numero' => (string)($c['N_PRG_CAN'] ?? ''), 'stato' => (string)($c['C_STA'] ?? ''), 'giorni' => (string)($c['C_GRN'] ?? ''), 'versione' => (string)($c['T_ID_VER'] ?? ''),
            'geo' => array_map(fn($p) => [(float)$p['LAT'], (float)$p['LON']], (array)($c['GEO'][0] ?? []))];
    return $out;
}

/* ---------------- indicazioni di posizionamento e sicurezza (programma lavori) ---------------- */
/** Elementi del portale che contano per la segnaletica: tipo => [etichetta, critico vicino ai cartelli]. */
const AGE_BANCHINE = [1 => 'banchina ridotta', 2 => 'banchina', 3 => 'emergenza ridotta', 4 => 'emergenza', 5 => 'isola di traffico', 6 => 'corsia di decelerazione', 7 => 'corsia di accelerazione', 8 => 'barriera di esazione'];
/** Tratte del grafo corsie del portale (numero di corsie e tipo di banchina a destra) della carreggiata $per nel rettangolo: ordinate per km. */
function age_corsie(string $per, float $latS, float $lonW, float $latN, float $lonE): array
{
    $out = []; $visti = [];
    foreach (['CRS_NEW_EMERG_SI', 'CRS_NEW_EMERG_NO'] as $t)
        foreach ((array)age_json('lanciaManageCorsie.php', ['ACT' => 'GET_BBOX_LIST', 'TIPO_OBJ' => $t, 'C_SOC' => 6, 'LATNE' => $latN, 'LNGNE' => $lonE, 'LATSW' => $latS, 'LNGSW' => $lonW], false) as $c) {
            if ((string)($c['C_PER'] ?? '') !== $per || isset($visti[$c['C_CRS']])) continue; $visti[$c['C_CRS']] = 1;
            $out[] = ['ini' => (float)$c['N_KMA_INI'], 'fin' => (float)$c['N_KMA_FIN'], 'corsie' => (int)$c['N_COR'], 'ban' => (int)$c['N_TIP_BAN'], 'banchina' => AGE_BANCHINE[(int)$c['N_TIP_BAN']] ?? '', 'larghezza' => (float)($c['N_LAR_CAR'] ?? 0)];
        }
    usort($out, fn($a, $b) => $a['ini'] <=> $b['ini']);
    return $out;
}
/** Classifica un oggetto del portale per il posizionamento dei cartelli: [etichetta, descrizione, critico] o null se non interessa. */
function age_elemento(array $o): ?array
{
    $t = (string)($o['TIPO_OBJ'] ?? ''); $nome = trim((string)($o['T_DEN_CNV'] ?? '')) ?: trim((string)($o['T_DEN_UFF'] ?? ''));
    $km = isset($o['N_KMA_CHAR']) ? ' (km ' . trim((string)$o['N_KMA_CHAR']) . ')' : '';
    switch ($t) {
        case 'PLA': return stripos((string)($o['T_DIR'] ?? ''), 'curv') !== false ? ['curva', 'pendenza trasversale ' . ($o['N_PND_CAL'] ?? '?') . '%', true] : null;
        case 'ALT': $d = (string)($o['T_DIR'] ?? ''); $pn = (float)($o['N_PND_LON'] ?? 0);
            if (stripos($d, 'dosso') !== false) return ['dosso', 'visibilità ridotta', true];
            if (stripos($d, 'sacca') !== false) return ['avvallamento', '', false];
            return $pn >= 4 ? ['pendenza', $d . ' ' . $pn . '%', true] : null;
        case 'SL': return ['svincolo', $nome, true];
        case 'PSE': case 'PSO': return ['piazzola', trim($nome . $km) . ': utile per il mezzo integrativo o per fermarsi', false];
        case 'GA': return ['galleria', $nome, true];
        case 'VER_AS': case 'ADS': return ['area di servizio', $nome, true];
        case 'ADP': return ['area di parcheggio', $nome, true];
        case 'IMP_PMV': return ['pannello a messaggio variabile', trim((string)($o['T_DES_CEN_PMV'] ?? '')), false];
        case 'CNT_SIV': if (preg_match('#^(\d\d)/(\d\d)/(\d{4})#', (string)($o['D_ORA_RMZ_PRE'] ?? ''), $d) && "$d[3]-$d[2]-$d[1]" < date('Y-m-d')) return null;   // già concluso
            return ['cantiere SIV', trim(($o['T_DES_LAV'] ?? $nome) . ' n. ' . ($o['N_PRG_CAN'] ?? '') . (isset($o['D_ORA_RMZ_PRE']) ? ', previsto fino al ' . substr((string)$o['D_ORA_RMZ_PRE'], 0, 10) : '')), true];
    }
    if (in_array($t, ['OPE_MAG', 'OPE_MIN'], true)) {
        if (preg_match('/ponte|viadott/i', $nome)) return ['ponte/viadotto', $nome . ': niente banchina, attenzione allo spazio per i cartelli', true];
        if (preg_match('/galleri/i', $nome)) return ['galleria', $nome, true];
    }
    return null;
}
/** Proposta delle indicazioni per una squadra: km del primo cartello e della testata (inizio dei lavori nel verso di marcia),
 *  elementi del portale lungo il tratto con il km, criticità con lo spostamento consigliato, cantieri SIV. $pres: metri di presegnalamento. */
function age_posizionamento(string $cod, string $carr, float $testata, float $pres, float $raggio = 150): array
{
    $verso = $carr === 'decrescente' ? -1 : 1;   // nel verso di marcia i km crescono (crescente) o calano (decrescente)
    $primo = round($testata - $verso * $pres / 1000, 3);
    $pT = age_km_coord($cod, $testata, $carr); $pP = age_km_coord($cod, $primo, $carr);
    if (!$pT || !$pP) throw new RuntimeException('Il portale Autostrade non ha la progressiva indicata su questa autostrada.');
    $kmTesto = fn(float $k) => sprintf('%d+%03d', (int)floor($k + 1e-9), (int)round(($k - floor($k + 1e-9)) * 1000));
    // coordinate locali in metri: asse dal primo cartello (s = 0) alla testata (s = L)
    $kx = 111320 * cos(deg2rad($pP['lat'])); $ky = 110540;
    $vx = ($pT['lon'] - $pP['lon']) * $kx; $vy = ($pT['lat'] - $pP['lat']) * $ky; $L = max(1.0, sqrt($vx * $vx + $vy * $vy)); $ux = $vx / $L; $uy = $vy / $L;
    $kmDi = fn(float $sm) => round($primo + $verso * $sm / 1000 * ($pres / $L), 3);   // metri lungo l'asse → km (scala sul presegnalamento)
    $E = []; $visti = [];
    $mLa = ($pT['lat'] + $pP['lat']) / 2; $mLo = ($pT['lon'] + $pP['lon']) / 2;
    foreach ([[$pT, $raggio + 150], [$pP, $raggio + 150], [['lat' => $mLa, 'lon' => $mLo], (int)ceil($L / 2) + 80]] as [$p, $r]) {
        foreach ((array)age_json('lanciaSearchGeneraleByCoords.php', ['LAT' => $p['lat'], 'LON' => $p['lon'], 'DIST' => (int)$r], false) as $o) {
            $e = age_elemento($o); if (!$e) continue;
            if ($e[0] === 'piazzola' && preg_match('/_(DX|SX)_/', (string)($o['T_DEN_UFF'] ?? ''), $mm) && $mm[1] !== ($verso > 0 ? 'DX' : 'SX')) continue;   // piazzola dell'altra carreggiata
            $la = $o['LAT'] ?? ($o['GEO'][0][0]['LAT'] ?? null); $lo = $o['LON'] ?? ($o['GEO'][0][0]['LON'] ?? null);
            $key = ($o['TIPO_OBJ'] ?? '') . '|' . ($o['C_OBJ_RIC'] ?? $e[1]); if (isset($visti[$key])) continue; $visti[$key] = 1;
            if ($la === null || $lo === null) { if ($e[0] === 'cantiere SIV') $E[] = ['s' => null, 'km' => null, 'e' => $e, 'n' => $o['N_PRG_CAN'] ?? '']; continue; }
            $px = ((float)$lo - $pP['lon']) * $kx; $py = ((float)$la - $pP['lat']) * $ky;
            $sm = $px * $ux + $py * $uy; $lat = abs($px * $uy - $py * $ux);   // posizione lungo l'asse e distanza dall'asse
            if ($lat > 90 || $sm < -$raggio - 150 || $sm > $L + $raggio + 150) continue;   // altre strade o troppo lontano
            $E[] = ['s' => $sm, 'km' => isset($o['N_KMA']) ? (float)$o['N_KMA'] : $kmDi($sm), 'e' => $e, 'n' => $o['N_PRG_CAN'] ?? ''];
        }
    }
    usort($E, fn($a, $b) => ($a['s'] ?? 1e9) <=> ($b['s'] ?? 1e9));
    $note = []; $crit = []; $cd = []; $sivVisti = [];
    foreach ($E as $x) {
        [$et, $ds, $cr] = $x['e']; if ($et === 'cantiere SIV') $sivVisti[(string)$x['n']] = 1;
        $dove = $x['s'] === null ? '' : ($x['s'] < -5 ? ' — ' . (int)round(-$x['s']) . ' m prima del primo cartello' : ($x['s'] > $L + 5 ? ' — ' . (int)round($x['s'] - $L) . ' m dopo la testata, dentro la zona dei lavori' : ' — tra il primo cartello e la testata'));
        $note[] = ['km' => $x['km'], 'testo' => ucfirst($et) . ($ds !== '' ? ': ' . $ds : '') . $dove, 'tipo' => $et === 'cantiere SIV' ? 'sicurezza' : 'posizionamento', 'origine' => 'auto', 'critico' => $cr];
        if (!$cr || $x['s'] === null || $et === 'cantiere SIV') continue;
        $dP = abs($x['s']); $dT = abs($x['s'] - $L);
        if ($dP <= $raggio && $dP < ($cd['primo|' . $et] ?? 1e9) && ($cd['primo|' . $et] = $dP) !== null) $crit['primo|' . $et] = ucfirst($et) . ' a ' . (int)round($dP) . ' m dal primo cartello: valuta di anticipare il primo cartello al km ' . $kmTesto($kmDi($x['s'] - $raggio)) . ' (più indietro nel verso di marcia), in un punto ben visibile.';
        if ($dT <= $raggio && $dT < ($cd['testata|' . $et] ?? 1e9) && ($cd['testata|' . $et] = $dT) !== null) $crit['testata|' . $et] = ucfirst($et) . ' a ' . (int)round($dT) . ' m dalla prima freccia della testata: valuta di spostare la testata al km ' . $kmTesto($kmDi($x['s'] - $raggio))
            . ' (prima dell\'elemento) o al km ' . $kmTesto($kmDi($x['s'] + $raggio)) . ' (dopo, allungando la zona di lavoro), così le frecce restano visibili.';
    }
    // corsie e banchina della carreggiata (grafo corsie del portale): numero di corsie alla testata, corsie di accelerazione/decelerazione e cambi lungo il tratto
    $tr = ['corsie' => null, 'banchina' => '', 'emergenza' => '', 'larghezza' => null, 'galleria' => false, 'svincolo' => false, 'area' => false];
    foreach ($E as $x) if ($x['s'] !== null && $x['s'] > -$raggio && $x['s'] < $L + 300) { if ($x['e'][0] === 'galleria') $tr['galleria'] = true; if ($x['e'][0] === 'svincolo') $tr['svincolo'] = true; if ($x['e'][0] === 'area di servizio') $tr['area'] = true; }
    if (!empty($pT['per'])) try {
        $C = age_corsie($pT['per'], min($pT['lat'], $pP['lat']) - 0.004, min($pT['lon'], $pP['lon']) - 0.005, max($pT['lat'], $pP['lat']) + 0.004, max($pT['lon'], $pP['lon']) + 0.005);
        $k1 = min($primo, $testata) - 0.15; $k2 = max($primo, $testata) + 0.3;   // dal primo cartello a 300 m oltre la testata (nel verso dei km)
        if ($verso < 0) { $k1 = min($primo, $testata) - 0.3; $k2 = max($primo, $testata) + 0.15; }
        foreach ($C as $c) if ($testata >= $c['ini'] - 0.0005 && $testata <= $c['fin'] + 0.0005) { $tr['corsie'] = $c['corsie']; $tr['banchina'] = $c['banchina']; $tr['larghezza'] = $c['larghezza'];
            $tr['emergenza'] = [4 => 'si', 3 => 'ridotta', 1 => 'no', 2 => 'no'][$c['ban']] ?? ''; }
        $prec = null;
        foreach ($verso > 0 ? $C : array_reverse($C) as $c) {
            if ($c['fin'] < $k1 || $c['ini'] > $k2) continue;
            [$da, $a] = $verso > 0 ? [$c['ini'], $c['fin']] : [$c['fin'], $c['ini']];   // nel verso di marcia
            if ($c['ban'] === 7) $note[] = ['km' => $a, 'testo' => 'Fine della corsia di accelerazione (inizia al ' . $kmTesto($da) . '): attenzione ai veicoli in immissione, favorisci il rientro', 'tipo' => 'posizionamento', 'origine' => 'auto', 'critico' => true];
            elseif ($c['ban'] === 6) $note[] = ['km' => $da, 'testo' => 'Inizio della corsia di decelerazione (fino al ' . $kmTesto($a) . '): uscita vicina', 'tipo' => 'posizionamento', 'origine' => 'auto', 'critico' => true];
            elseif ($c['ban'] === 1 || $c['ban'] === 2) $note[] = ['km' => $da, 'testo' => 'Senza corsia di emergenza (' . $c['banchina'] . ') fino al ' . $kmTesto($a) . ': niente spazio per fermarsi, valuta piazzole e protezioni', 'tipo' => 'sicurezza', 'origine' => 'auto', 'critico' => true];
            if ($prec !== null && $prec !== $c['corsie']) $note[] = ['km' => $da, 'testo' => "La carreggiata passa da $prec a {$c['corsie']} corsie", 'tipo' => 'posizionamento', 'origine' => 'auto', 'critico' => true];
            $prec = $c['corsie'];
        }
    } catch (Throwable $e) { }
    // cantieri SIV nel tratto e nei dintorni non già trovati (sicurezza dei lavoratori)
    try {
        $box = [min($pT['lat'], $pP['lat']) - 0.004, min($pT['lon'], $pP['lon']) - 0.005, max($pT['lat'], $pP['lat']) + 0.004, max($pT['lon'], $pP['lon']) + 0.005];
        foreach (age_siv(...$box) as $c) { if (isset($sivVisti[$c['numero']])) continue; $sivVisti[$c['numero']] = 1;
            $note[] = ['km' => null, 'testo' => 'Cantiere SIV n. ' . $c['numero'] . ' (' . $c['tipo'] . ', stato ' . $c['stato'] . ') nella zona: verifica le interferenze', 'tipo' => 'sicurezza', 'origine' => 'auto', 'critico' => true]; }
    } catch (Throwable $e) { }
    foreach ($note as &$n) if ($n['tipo'] === 'sicurezza' && $n['km'] === null && str_starts_with($n['testo'], 'Cantiere SIV:')) $n['testo'] .= ': verifica le interferenze con i lavori'; unset($n);
    usort($note, fn($a, $b) => ($a['km'] === null ? 1e9 : $verso * $a['km']) <=> ($b['km'] === null ? 1e9 : $verso * $b['km']));   // nel verso di marcia
    $note = array_merge(array_map(fn($c) => ['km' => null, 'testo' => $c, 'tipo' => 'posizionamento', 'origine' => 'auto', 'critico' => true], array_values($crit)), array_slice($note, 0, 40));
    return ['primo' => $primo, 'testata' => $testata, 'primoTesto' => $kmTesto($primo), 'testataTesto' => $kmTesto($testata), 'coordPrimo' => $pP, 'coordTestata' => $pT, 'note' => $note, 'tratto' => $tr];
}
