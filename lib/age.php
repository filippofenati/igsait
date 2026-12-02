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
}
/** Dati JSON da un servizio del portale (/AGE/php/...): rientra da solo se la sessione è scaduta. */
function age_json(string $servizio, array $par = [], bool $post = true)
{
    $url = '/AGE/php/' . $servizio . ($par ? '?' . http_build_query($par) : '');
    for ($i = 0; $i < 2; $i++) {
        $r = age_http($url, $post ? [] : null);
        $b = trim($r['corpo']);
        if ($b !== '' && ($b[0] === '[' || $b[0] === '{')) { $j = json_decode($b, true); if ($j !== null) return $j; }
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
        foreach ($ok as $c => $v) if ($carreggiata !== '' && $lato[$c] === $carreggiata) { $q = $pk($v); return ['lat' => round($q[0], 7), 'lon' => round($q[1], 7), 'fonte' => 'Autostrade', 'carreggiata' => $carreggiata]; }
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
