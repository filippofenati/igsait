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
    uscita_esterna('il portale di Autostrade');   // v308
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
    if (stripos($r['corpo'], 'pkmslogin.form') !== false && stripos($r['corpo'], 'jsonMenuGEE') === false) {
        coll_avviso('age', 'Accesso al portale non riuscito', 'Il portale Autostrade non accetta più l\'accesso con l\'utenza salvata (password cambiata o scaduta, utenza bloccata o pagina di accesso cambiata). Finché non si sistema, il calcolo dei punti dal portale non funziona.', 'login' . gmdate('Ymd'));
        throw new RuntimeException('Accesso al portale Autostrade non riuscito: controlla utente e password nelle impostazioni.'); }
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
    coll_avviso('age', 'Il portale non restituisce i dati', "Il servizio $servizio del portale Autostrade non ha restituito dati validi anche dopo un nuovo accesso: il portale potrebbe essere cambiato o non disponibile.", 'json' . $servizio . gmdate('Ymd'));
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
/** Rete intera di un livello del portale (curve, dossi…): per carreggiata (C_PER) gli estremi [lat1, lon1, lat2, lon2]; in memoria (file) per un giorno. */
function age_rete(string $grp, string $tipo): array
{
    static $M = []; if (isset($M[$tipo])) return $M[$tipo];
    $f = dirname(age_cookie_file()) . '/rete2_' . preg_replace('/\W/', '', $tipo) . '.json';
    if (is_file($f) && filemtime($f) > time() - 86400 && is_array($j = json_decode((string)file_get_contents($f), true))) return $M[$tipo] = $j;
    $R = [];
    foreach ((array)(age_json('lanciaRecuperaAutostrada.php', ['GRP' => $grp, 'TIPO_OBJ' => $tipo], false)['features'] ?? []) as $ft) {
        $c = $ft['geometry']['coordinates'] ?? []; if (($ft['geometry']['type'] ?? '') === 'MultiLineString') $c = array_merge(...$c); if (count($c) < 1) continue;
        $p = (string)($ft['properties']['C_PER'] ?? ''); $a = $c[0]; $b = $c[count($c) - 1];
        // raggio medio della curva: lunghezza / angolo di deviazione (metri locali)
        $kx = 111320 * cos(deg2rad((float)$a[1])); $len = 0; $ang = 0; $hp = null;
        for ($i = 1; $i < count($c); $i++) { $dx = ((float)$c[$i][0] - (float)$c[$i - 1][0]) * $kx; $dy = ((float)$c[$i][1] - (float)$c[$i - 1][1]) * 110540; $d = sqrt($dx * $dx + $dy * $dy); if ($d < 0.5) continue;
            $len += $d; $h = atan2($dy, $dx); if ($hp !== null) { $dh = $h - $hp; while ($dh > M_PI) $dh -= 2 * M_PI; while ($dh < -M_PI) $dh += 2 * M_PI; $ang += $dh; } $hp = $h; }
        $R[$p][] = [round((float)$a[1], 6), round((float)$a[0], 6), round((float)$b[1], 6), round((float)$b[0], 6), abs($ang) > 0.005 ? (int)round($len / abs($ang)) : 99999];
    }
    if ($R) @file_put_contents($f, json_encode($R));
    return $M[$tipo] = $R;
}
/** Ostacoli che impongono di anticipare l'inizio del cantiere se sono a meno della distanza impostata prima della testata. */
const AGE_OSTACOLI = ['curva', 'dosso', 'galleria', 'svincolo', 'area di servizio', 'area di parcheggio', 'corsia di accelerazione', 'corsia di decelerazione'];
/** Km (W) di un punto sulla carreggiata $per; null se il punto è a più di $max metri dalla carreggiata (altra strada o altra carreggiata). */
function age_km_di(float $lat, float $lon, string $per, int $max = 40): ?float
{
    foreach ((array)age_json('lanciaRecuperaKmaDaCoordCPer.php', ['LAT' => $lat, 'LNG' => $lon, 'CPER' => $per, 'DISTMT' => max(60, $max)], false) as $x)
        if ((string)($x['C_PER'] ?? '') === $per && isset($x['W'])) return (float)($x['DIST'] ?? 0) <= $max ? round((float)$x['W'], 3) : null;
    return null;
}
/**
 * Punti del cantiere dal punto di lavoro (nel verso di marcia): mezzo integrativo, «favorire il rientro», «lavori in corso», ultima freccia della testata, punto di lavoro, fine.
 * Testata = lavoro − testata_lavoro; se c'è un ostacolo (curva, dosso, galleria, svincolo, area, corsie di immissione/uscita) a meno di «ostacolo» metri prima della testata,
 * la testata va prima dell'ostacolo (meno «margine») e si ripete il controllo; poi «lavori in corso» = testata − distanza dello schema, «favorire il rientro» = lavori − rientro,
 * mezzo integrativo = rientro − integrativo, fine = lavoro + fine_cantiere. Coordinate di tutti i punti, elementi del tratto con il km, cantieri SIV.
 */
/** $O (v233): 'emergenza' => solo corsia di emergenza chiusa (niente «favorire il rientro», mezzo integrativo a 50 m dal «lavori», DdS 4/2025),
 *  'kmFine' => fine dell'area di lavoro (la fine del cantiere è dopo di questa), 'testate' => numero di testate degli schemi (per l'avviso del secondo operatore). */
function age_punti(string $cod, string $carr, float $kmLav, ?int $distLavori, array $P, array $O = []): array
{
    @set_time_limit(300);
    $v = $carr === 'decrescente' ? -1 : 1;
    $su = fn(float $k, float $m) => round($k - $v * $m / 1000, 3);   // $m metri prima (a monte, nel verso di marcia)
    $giu = fn(float $k, float $m) => round($k + $v * $m / 1000, 3);
    $monte = fn(float $da, float $k) => $v * ($da - $k) * 1000;     // metri di $k prima di $da (negativo se dopo)
    $pL = age_km_coord($cod, $kmLav, $carr);
    if (!$pL || empty($pL['per'])) throw new RuntimeException('Il portale Autostrade non ha il km ' . km_testo($kmLav) . ' su questa autostrada e carreggiata.');
    $per = $pL['per'];
    // elementi del tratto: corsie (immissioni, uscite, emergenza), gallerie, piazzole e cantieri SIV per rettangolo; curve e dossi dalla rete intera (in memoria per un giorno)
    $E = []; $visti = []; $fatto = [null, null]; $corsie = []; $box = null; $traccia = [];
    $raggio = (float)$P['raggio'];
    $raccogli = function (float $k1, float $k2) use (&$E, &$visti, &$fatto, &$corsie, &$box, &$traccia, $cod, $carr, $per, $raggio) {
        $lo = min($k1, $k2); $hi = max($k1, $k2);
        if ($fatto[0] !== null && $lo >= $fatto[0] - 1e-6 && $hi <= $fatto[1] + 1e-6) return;
        $lo = $fatto[0] === null ? $lo : min($lo, $fatto[0]); $hi = $fatto[1] === null ? $hi : max($hi, $fatto[1]); $fatto = [$lo, $hi];
        $b = [90, 180, -90, -180];   // rettangolo del tratto dai punti della carreggiata ogni 500 m
        for ($k = $lo; $k <= $hi + 0.25; $k += 0.5) { $c = age_km_coord($cod, min($k, $hi), $carr); if ($c) { $b = [min($b[0], $c['lat']), min($b[1], $c['lon']), max($b[2], $c['lat']), max($b[3], $c['lon'])]; $traccia[number_format(min($k, $hi), 3, '.', '')] = [round(min($k, $hi), 3), $c['lat'], $c['lon']]; } }
        if ($b[0] > $b[2]) return;
        $box = [$b[0] - 0.004, $b[1] - 0.005, $b[2] + 0.004, $b[3] + 0.005]; $bb = ['LATNE' => $box[2], 'LNGNE' => $box[3], 'LATSW' => $box[0], 'LNGSW' => $box[1]];
        $add = function (string $id, ?float $a, ?float $b2, array $e, string $n = '') use (&$E, &$visti) { if (isset($visti[$id])) return; $visti[$id] = 1; $b2 = $b2 ?? $a;
            if ($a !== null && str_starts_with($id, 'crs')) foreach ($E as &$x) if ($x['e'][0] === $e[0] && $x['a'] !== null && (abs(max($x['a'], $x['b']) - min($a, $b2)) < 0.003 || abs(min($x['a'], $x['b']) - max($a, $b2)) < 0.003)) {   // tratti contigui della stessa corsia
                $lo = min($x['a'], $x['b'], $a, $b2); $hi = max($x['a'], $x['b'], $a, $b2); $x['a'] = $lo; $x['b'] = $hi; $x['e'][1] = 'dal ' . km_testo($lo) . ' al ' . km_testo($hi); return; }
            unset($x);
            if ($a !== null && $b2 !== null && abs($a - $b2) > 0.0005 && !str_contains($e[1], ' dal ')) $e[1] = trim($e[1] . ($e[1] !== '' ? ', ' : '') . 'dal ' . km_testo(min($a, $b2)) . ' al ' . km_testo(max($a, $b2)));
            $E[] = ['a' => $a, 'b' => $b2, 'e' => $e, 'n' => $n]; };
        try { foreach (age_corsie($per, ...$box) as $c) { $corsie["{$c['ini']}"] = $c;
            if (in_array($c['ban'], [6, 7], true)) $add('crs' . $c['ini'], $c['ini'], $c['fin'], [$c['banchina'], 'dal ' . km_testo($c['ini']) . ' al ' . km_testo($c['fin']), true]); } } catch (Throwable $e) { }
        try { foreach ((array)age_json('lanciaRecuperaListaOpereAgeGeomBBOX.php', ['C_CAT_OPE' => 'GA', 'C_SOC' => 6] + $bb, false) as $o) if ((string)($o['C_PER'] ?? '') === $per)
            $add('ga' . $o['C_OPE'], (float)$o['N_KM_INI'], (float)$o['N_KM_FIN'], ['galleria', trim((string)($o['T_DEN'] ?? '')) . ' dal ' . km_testo((float)$o['N_KM_INI']) . ' al ' . km_testo((float)$o['N_KM_FIN']), true]); } catch (Throwable $e) { }
        try { foreach ((array)age_json('lanciaRecuperaHub.php', ['TYPE' => 'PSE'] + $bb, false) as $o) if ((string)($o['C_PER'] ?? '') === $per)
            $add('pse' . $o['C_PSO'], (float)$o['N_KMA'], null, ['piazzola', trim((string)($o['T_DEN'] ?? '')), false]); } catch (Throwable $e) { }
        try { foreach (age_siv(...$box) as $c) $add('siv' . $c['numero'], null, null, ['cantiere SIV', 'n. ' . $c['numero'] . ' (' . $c['tipo'] . ', stato ' . $c['stato'] . ')', true], $c['numero']); } catch (Throwable $e) { }
        foreach ([['PLA', 'PLA_CUR', 'curva'], ['ALT', 'ALT_DOS', 'dosso']] as [$g, $t, $et])
            foreach (age_rete($g, $t)[$per] ?? [] as $i => $q) {
                if (!(($q[0] >= $box[0] && $q[0] <= $box[2] && $q[1] >= $box[1] && $q[1] <= $box[3]) || ($q[2] >= $box[0] && $q[2] <= $box[2] && $q[3] >= $box[1] && $q[3] <= $box[3]))) continue;
                if (isset($visti["$t$i"]) || ($t === 'PLA_CUR' && ($q[4] ?? 0) >= 3 * $raggio)) continue;   // curve molto ampie: non interessano
                $a = age_km_di($q[0], $q[1], $per, 60); $b2 = age_km_di($q[2], $q[3], $per, 60); if ($a === null && $b2 === null) continue;
                $add("$t$i", $a ?? $b2, $b2 ?? $a, $t === 'PLA_CUR' ? ['curva', 'raggio circa ' . $q[4] . ' m', $q[4] < $raggio] : [$et, '', true]);
            }
    };
    $L = $distLavori ?: (int)$P['lavori']; $emerg = !empty($O['emergenza']);
    $kmFine = isset($O['kmFine']) && $O['kmFine'] !== null && $v * ((float)$O['kmFine'] - $kmLav) > 0 ? (float)$O['kmFine'] : $kmLav;   // fine dell'area di lavoro (nel verso di marcia dopo il punto di lavoro)
    $raccogli($su($kmLav, (float)$P['testata_lavoro'] + $L + (float)($O['pre'] ?? 0) + (float)$P['rientro'] + (float)$P['integrativo'] + (float)$P['cartelli'] + (float)$P['ostacolo']), $giu($kmFine, (float)$P['fine_cantiere'] + 150));
    $T0 = $su($kmLav, (float)$P['testata_lavoro']);
    // testata: prima degli ostacoli a meno di «ostacolo» metri a monte
    $T = $T0; $mosse = []; $osta = (float)$P['ostacolo']; $marg = (float)$P['margine'];
    for ($i = 0; $i < 12; $i++) {
        $hit = null;
        foreach ($E as $x) { if ($x['a'] === null || !$x['e'][2] || !in_array($x['e'][0], AGE_OSTACOLI, true)) continue;
            $mu = max($monte($T, $x['a']), $monte($T, $x['b'])); $md = min($monte($T, $x['a']), $monte($T, $x['b']));   // estremo a monte e a valle (metri prima della testata)
            if ($mu >= 0 && $md < $osta && (!$hit || $mu > $hit['mu'])) $hit = $x + ['mu' => $mu, 'md' => $md]; }
        if (!$hit) break;
        $u = $v > 0 ? min($hit['a'], $hit['b']) : max($hit['a'], $hit['b']);   // inizio dell'ostacolo nel verso di marcia
        $nT = $su($u, $marg);
        if ($monte($T0, $nT) > (float)$P['massimo']) { $mosse[] = ['ostacolo' => $hit, 'da' => $T, 'a' => null]; break; }
        $mosse[] = ['ostacolo' => $hit, 'da' => $T, 'a' => $nT]; $T = $nT;
        $raccogli($su($T, $osta + $L + (float)$P['rientro'] + (float)$P['integrativo'] + (float)$P['cartelli']), $T);
    }
    $K = ['lavoro' => $kmLav, 'fine' => $giu($kmFine, (float)$P['fine_cantiere']), 'testata' => $T];
    $K['lavori'] = $su($T, $L);
    $pre = (float)($O['pre'] ?? 0);   // segnaletica della catena prima del «lavori» (es. integrativa a 300 m): rientro e mezzo integrativo si contano dal primo elemento
    if ($emerg) { $K['rientro'] = null; $K['integrativo'] = $su($K['lavori'], $pre + (float)($P['integrativo_emergenza'] ?? 50)); }   // DdS 4/2025: sola emergenza chiusa
    else { $K['rientro'] = $su($K['lavori'], $pre + (float)$P['rientro']); $K['integrativo'] = $su($K['rientro'], (float)$P['integrativo']); }
    // barriere sul margine sinistro (spartitraffico) dal «lavori in corso» all'ultima testata: tipologici per i supporti dei cartelli
    $barr = [];
    try { $k1 = min($K['lavori'], $T); $k2 = max($K['lavori'], $T); $bb = $box ? ['LATNE' => $box[2], 'LNGNE' => $box[3], 'LATSW' => $box[0], 'LNGSW' => $box[1]] : null;
        if ($bb) foreach ((array)age_json('lanciaRecuperaListaBarriereGeom.php', $bb, false) as $o) {
            if ((string)($o['C_PER'] ?? '') !== $per || strtolower((string)($o['T_LAT'] ?? '')) !== 'centrale') continue;
            $a = (float)$o['N_KMA_INI']; $b = (float)$o['N_KMA_FIN']; if ($b < $k1 || $a > $k2) continue;
            $smp = trim((string)($o['C_CAT_SMP'] ?? ''));
            $barr[] = ['da' => round(max($a, $k1), 3), 'a' => round(min($b, $k2), 3), 'famiglia' => barriera_famiglia($smp), 'tipo' => $smp, 'codice' => trim((string)($o['C_CAT'] ?? '')),
                'descrizione' => trim((string)($o['T_NOT_CAT'] ?? '')), 'materiale' => trim((string)($o['T_MAT'] ?? '')), 'filare' => trim((string)($o['T_TIP'] ?? '')), 'posa' => trim((string)($o['T_DOV'] ?? '')),
                'generazione' => trim((string)($o['T_DES_GEN'] ?? ''))];
        }
        usort($barr, fn($x, $y) => $v * $x['da'] <=> $v * $y['da']);
    } catch (Throwable $e) { }
    $punti = [];
    foreach (GEO_PUNTI as $p => $d) { $c = $p === 'lavoro' ? $pL : ($K[$p] === null ? null : age_km_coord($cod, $K[$p], $carr)); $punti[$p] = ['km' => $K[$p], 'lat' => $c['lat'] ?? null, 'lon' => $c['lon'] ?? null];
        if ($c && $K[$p] !== null) $traccia[number_format($K[$p], 3, '.', '')] = [$K[$p], $c['lat'], $c['lon']]; }
    // indicazioni
    $nomi = ['integrativo' => 'il mezzo integrativo', 'rientro' => 'il cartello «favorire il rientro»', 'lavori' => 'il cartello «lavori in corso»'];
    $note = [];
    foreach ($mosse as $m) { $o = $m['ostacolo']; $ok = ucfirst($o['e'][0]) . ($o['a'] !== $o['b'] ? ' (' . $o['e'][1] . ')' : ' al km ' . km_testo($o['a']));
        $note[] = $m['a'] === null
            ? ['km' => $o['a'], 'testo' => "$ok " . ($o['md'] < 0 ? 'in corrispondenza della testata' : 'a ' . (int)round($o['md']) . ' m prima della testata') . ': per superarlo l\'inizio del cantiere andrebbe spostato oltre il massimo impostato (' . (int)$P['massimo'] . ' m). Valuta un altro schema o un\'altra posizione.', 'tipo' => 'sicurezza', 'origine' => 'auto', 'critico' => true]
            : ['km' => $m['a'], 'testo' => ($o['md'] < 0 ? 'La testata al km ' . km_testo($m['da']) . ' cadrebbe in corrispondenza di ' . mb_strtolower($ok) . ':' : "$ok a " . (int)round($o['md']) . ' m prima della testata (meno di ' . (int)$osta . ' m):') . ' inizio del cantiere anticipato dal km ' . km_testo($m['da']) . ' al km ' . km_testo($m['a']) . ', prima dell\'ostacolo; spostati di conseguenza «lavori in corso», «favorire il rientro» e mezzo integrativo.', 'tipo' => 'posizionamento', 'origine' => 'auto', 'critico' => true]; }
    if ($emerg) unset($nomi['rientro']);
    foreach ($nomi as $p => $n) foreach ($E as $x) { if ($x['a'] === null || !$x['e'][2] || !in_array($x['e'][0], AGE_OSTACOLI, true)) continue;
        $d = min(abs($monte($K[$p], $x['a'])), abs($monte($K[$p], $x['b']))); if (($x['a'] - $K[$p]) * ($x['b'] - $K[$p]) <= 0) $d = 0;
        if ($d <= (float)$P['cartelli']) $note[] = ['km' => $K[$p], 'testo' => ucfirst($n) . ' (km ' . km_testo($K[$p]) . ') cade ' . ($d ? "a " . (int)round($d) . ' m da ' : 'in corrispondenza di ') . $x['e'][0] . ($x['a'] !== $x['b'] ? ' (' . $x['e'][1] . ')' : ' (km ' . km_testo($x['a']) . ')') . ': spostalo in un punto ben visibile.', 'tipo' => 'posizionamento', 'origine' => 'auto', 'critico' => true]; }
    $piazz = array_filter($E, fn($x) => $x['e'][0] === 'piazzola' && $x['a'] !== null && abs($monte($K['integrativo'], $x['a'])) <= 300);
    usort($piazz, fn($a, $b) => abs($a['a'] - $K['integrativo']) <=> abs($b['a'] - $K['integrativo']));
    if ($piazz) { $x = reset($piazz); $note[] = ['km' => $x['a'], 'testo' => 'Piazzola a ' . (int)round(abs($monte($K['integrativo'], $x['a']))) . ' m ' . ($monte($K['integrativo'], $x['a']) > 0 ? 'prima' : 'dopo') . ' del punto del mezzo integrativo: fermare il mezzo integrativo in piazzola', 'tipo' => 'posizionamento', 'origine' => 'auto', 'critico' => false]; }
    // elementi dal mezzo integrativo a 150 m dopo la fine
    $da = $su($K['integrativo'], 150); $a = $giu($K['fine'], 150);
    foreach ($E as $x) { if ($x['a'] === null || $x['e'][0] === 'piazzola' && $piazz && $x === reset($piazz)) continue;
        if (max($monte($da, $x['a']), $monte($da, $x['b'])) > 0 || min($monte($a, $x['a']), $monte($a, $x['b'])) < 0) continue;
        $note[] = ['km' => $v > 0 ? min($x['a'], $x['b']) : max($x['a'], $x['b']), 'testo' => ucfirst($x['e'][0]) . ($x['e'][1] !== '' ? ': ' . $x['e'][1] : ''), 'tipo' => 'posizionamento', 'origine' => 'auto', 'critico' => $x['e'][2]]; }
    // corsie: tratto alla testata e cambi
    $tr = ['corsie' => null, 'banchina' => '', 'emergenza' => '', 'larghezza' => null, 'galleria' => false, 'svincolo' => false, 'area' => false];
    $senza = [];
    foreach ($corsie as $c) { if ($T >= $c['ini'] - 0.0005 && $T <= $c['fin'] + 0.0005) { $tr['corsie'] = $c['corsie']; $tr['banchina'] = $c['banchina']; $tr['larghezza'] = $c['larghezza']; $tr['emergenza'] = [4 => 'si', 3 => 'ridotta', 1 => 'no', 2 => 'no'][$c['ban']] ?? ''; }
        if (in_array($c['ban'], [1, 2], true) && $c['fin'] >= min($da, $a) && $c['ini'] <= max($da, $a)) $senza[] = [$c['ini'], $c['fin']]; }
    // tratti senza corsia di emergenza: uniti se contigui
    usort($senza, fn($x, $y) => $x[0] <=> $y[0]); $U = [];
    foreach ($senza as $q) { if ($U && $q[0] <= $U[count($U) - 1][1] + 0.003) $U[count($U) - 1][1] = max($U[count($U) - 1][1], $q[1]); else $U[] = $q; }
    foreach ($U as [$i1, $i2]) $note[] = ['km' => $v > 0 ? $i1 : $i2, 'testo' => 'Senza corsia di emergenza (solo banchina) dal ' . km_testo($v > 0 ? $i1 : $i2) . ' al ' . km_testo($v > 0 ? $i2 : $i1) . ': niente spazio per fermarsi', 'tipo' => 'sicurezza', 'origine' => 'auto', 'critico' => true];
    foreach ($E as $x) if ($x['a'] !== null && max($monte($T, $x['a']), $monte($T, $x['b'])) > -50 && min($monte($T, $x['a']), $monte($T, $x['b'])) < (float)$P['ostacolo'] + 300) {
        if ($x['e'][0] === 'galleria') $tr['galleria'] = true; if (in_array($x['e'][0], ['svincolo', 'corsia di accelerazione', 'corsia di decelerazione'], true)) $tr['svincolo'] = true; if ($x['e'][0] === 'area di servizio') $tr['area'] = true; }
    // cantieri SIV della zona
    foreach ($E as $x) if ($x['e'][0] === 'cantiere SIV') $note[] = ['km' => null, 'testo' => 'Cantiere SIV ' . $x['e'][1] . ' nella zona: verifica le interferenze con i lavori', 'tipo' => 'sicurezza', 'origine' => 'auto', 'critico' => true];
    $vis = []; $note = array_values(array_filter($note, function ($n) use (&$vis) { $k = $n['testo'] . '|' . $n['km']; if (isset($vis[$k])) return false; return $vis[$k] = true; }));
    usort($note, fn($a, $b) => [$a['km'] === null ? 1 : 0, $a['km'] === null ? 0 : $v * $a['km']] <=> [$b['km'] === null ? 1 : 0, $b['km'] === null ? 0 : $v * $b['km']]);
    if ($emerg) $note[] = ['km' => $K['integrativo'], 'testo' => 'Sola corsia di emergenza chiusa: mezzo integrativo a ' . (int)($P['integrativo_emergenza'] ?? 50) . ' m prima del cartello «lavori», niente «favorire il rientro» (DdS 4/2025)', 'tipo' => 'posizionamento', 'origine' => 'auto', 'critico' => false];
    if ((int)($O['testate'] ?? 1) > 1) $note[] = ['km' => $K['integrativo'], 'testo' => 'Più testate di riduzione: sul mezzo integrativo serve un secondo operatore durante posa e rimozione (DdS 4/2025, modalità B)', 'tipo' => 'sicurezza', 'origine' => 'auto', 'critico' => true];
    // elementi del tratto per il controllo dei singoli cartelli (programmazione → Cartelli) e traccia km → coordinate (Street View)
    $EL = []; foreach ($E as $x) if ($x['a'] !== null) $EL[] = [$x['e'][0], round((float)$x['a'], 3), round((float)($x['b'] ?? $x['a']), 3), $x['e'][2] ? 1 : 0, mb_substr((string)$x['e'][1], 0, 120)];
    ksort($traccia, SORT_NUMERIC);
    return ['elementi' => $EL, 'traccia' => array_values($traccia), 'punti' => $punti, 'barriere' => $barr, 'testataBase' => $T0, 'spostamento' => (int)round($monte($T0, $T)), 'distLavori' => $L, 'distDaSchema' => (bool)$distLavori, 'note' => array_slice($note, 0, 60), 'tratto' => $tr];
}
