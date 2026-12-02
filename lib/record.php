<?php
/**
 * Collegamento al software GPS Record Italia (WebTrax): scarica i viaggi dei mezzi tramite le API/web service di Record
 * e li salva in str_gps come l'importazione da file. Parametri in impostazioni «str_record_<azienda>»: chiavi e password cifrate,
 * mai restituite al browser. La sincronizzazione automatica gira al massimo ogni REC_OGNI secondi (cron o richieste degli utenti).
 */
declare(strict_types=1);

const REC_OGNI = 7200;
/** Nomi di campo riconosciuti in automatico (minuscolo, senza spazi/underscore) se nella mappa non è indicato altro. */
const REC_CAMPI = [
    'targa'   => '/^(targa|plate|licenseplate|platenumber|veicolo|vehicle|vehicleplate|mezzo|automezzo|registration)$/',
    'data'    => '/^(data|date|giorno|day|datainizio|startdate)$/',
    'inizio'  => '/^(inizio|orainizio|start|starttime|startdatetime|partenza|datapartenza|accensione|dalle|from|begin|datetimestart|inizioviaggio|tripstart)$/',
    'fine'    => '/^(fine|orafine|end|endtime|enddatetime|arrivo|dataarrivo|spegnimento|alle|to|stop|datetimeend|fineviaggio|tripend)$/',
    'km'      => '/^(km|chilometri|distanza|distance|distancekm|kmpercorsi|percorsokm|mileage)$/',
    'autista' => '/^(autista|conducente|driver|drivername|nomeautista|guidatore)$/',
];

function rec_cfg(int $az): array
{
    $c = json_decode(impostazione("str_record_$az", ''), true) ?: [];
    return $c + ['attivo' => 0, 'url' => '', 'metodo' => 'GET', 'auth' => 'header', 'headerNome' => 'Authorization', 'prefisso' => 'Bearer ',
        'paramNome' => 'apikey', 'chiave' => '', 'utente' => '', 'password' => '', 'loginUrl' => '', 'campoUtente' => 'username', 'campoPassword' => 'password',
        'campoToken' => 'token', 'parametri' => 'dal={dal}&al={al}', 'formatoData' => 'Y-m-d', 'percorso' => '', 'mappa' => [], 'giorni' => 1, 'ultimo' => null];
}
function rec_cfg_salva(int $az, array $c): void
{
    db()->prepare('INSERT INTO impostazioni (chiave, valore) VALUES (?, ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)')
        ->execute(["str_record_$az", json_encode($c, JSON_UNESCAPED_UNICODE)]);
}
/** Configurazione per il browser: segreti tolti, solo se sono impostati. */
function rec_cfg_pubblica(array $c): array
{
    $c['chiaveImpostata'] = $c['chiave'] !== ''; $c['passwordImpostata'] = $c['password'] !== '';
    unset($c['chiave'], $c['password']); return $c;
}

function rec_http(string $url, string $metodo, array $headers, ?string $body, string $userpwd = ''): array
{
    if (!function_exists('curl_init')) return [0, '', 'estensione curl non disponibile sul server'];
    $ch = curl_init($url);
    $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
        CURLOPT_HTTPHEADER => array_merge(['Accept: application/json, text/csv, */*'], $headers), CURLOPT_USERAGENT => 'IgsaFacility/1.0'];
    if ($metodo === 'POST') { $o[CURLOPT_POST] = true; $o[CURLOPT_POSTFIELDS] = $body ?? ''; }
    if ($userpwd !== '') { $o[CURLOPT_USERPWD] = $userpwd; $o[CURLOPT_HTTPAUTH] = CURLAUTH_BASIC; }
    curl_setopt_array($ch, $o);
    $r = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $ct = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE); $err = curl_error($ch); curl_close($ch);
    return [$code, $ct, $r === false ? "errore di collegamento: $err" : (string)$r];
}

/** Valore da un JSON con percorso a punti (es. «data.token»). */
function rec_percorso($j, string $p)
{
    if ($p === '') return $j;
    foreach (explode('.', $p) as $k) { if (!is_array($j) || !array_key_exists($k, $j)) return null; $j = $j[$k]; }
    return $j;
}

/** Scarica i dati del periodo. Ritorna [codice HTTP, content-type, corpo, url chiamato senza segreti]. */
function rec_scarica(array $c, string $dal, string $al): array
{
    if (trim($c['url']) === '') return [0, '', 'Manca l\'indirizzo delle API di Record.', ''];
    $f = fn($d) => date($c['formatoData'] ?: 'Y-m-d', strtotime($d));
    $par = strtr((string)$c['parametri'], ['{dal}' => rawurlencode($f($dal)), '{al}' => rawurlencode($f($al)),
        '{dalOra}' => rawurlencode($f($dal) . ' 00:00:00'), '{alOra}' => rawurlencode($f($al) . ' 23:59:59')]);
    $chiave = $c['chiave'] !== '' ? posta_decifra($c['chiave']) : ''; $pwd = $c['password'] !== '' ? posta_decifra($c['password']) : '';
    $H = []; $userpwd = ''; $url = $c['url']; $visto = $url;
    switch ($c['auth']) {
        case 'header': if ($chiave !== '') $H[] = ($c['headerNome'] ?: 'Authorization') . ': ' . $c['prefisso'] . $chiave; break;
        case 'query': $par .= ($par !== '' ? '&' : '') . rawurlencode($c['paramNome'] ?: 'apikey') . '=' . rawurlencode($chiave); break;
        case 'basic': $userpwd = $c['utente'] . ':' . $pwd; break;
        case 'login':
            // accesso con utente e password: il servizio restituisce un token da usare nelle chiamate
            [$lc, , $lb] = rec_http($c['loginUrl'], 'POST', ['Content-Type: application/json'], json_encode([$c['campoUtente'] ?: 'username' => $c['utente'], $c['campoPassword'] ?: 'password' => $pwd]));
            $tok = rec_percorso(json_decode($lb, true), $c['campoToken'] ?: 'token');
            if ($lc < 200 || $lc >= 300 || !is_string($tok) || $tok === '') return [$lc, '', "Accesso non riuscito (HTTP $lc): " . mb_substr($lb, 0, 300), $c['loginUrl']];
            $H[] = ($c['headerNome'] ?: 'Authorization') . ': ' . $c['prefisso'] . $tok; break;
    }
    if ($c['metodo'] === 'POST') { $H[] = 'Content-Type: application/x-www-form-urlencoded'; [$code, $ct, $b] = rec_http($url, 'POST', $H, $par, $userpwd); }
    else { $url .= $par !== '' ? (str_contains($url, '?') ? '&' : '?') . $par : ''; [$code, $ct, $b] = rec_http($url, 'GET', $H, null, $userpwd); }
    $visto = $c['auth'] === 'query' ? preg_replace('/(' . preg_quote(rawurlencode($c['paramNome'] ?: 'apikey'), '/') . '=)[^&]*/', '$1***', $url) : $url;
    return [$code, $ct, $b, $visto];
}

/** Righe (array associativi piatti) da un corpo JSON o CSV. */
function rec_righe_grezze(string $b, string $percorso = ''): array
{
    $t = ltrim($b, "\xEF\xBB\xBF \t\r\n");
    if ($t !== '' && ($t[0] === '[' || $t[0] === '{')) {
        $j = json_decode($t, true); if (!is_array($j)) return [];
        if ($percorso !== '') $j = rec_percorso($j, $percorso);
        else {   // la prima lista di oggetti, anche annidata (es. {"data":{"trips":[...]}})
            $cerca = function ($x) use (&$cerca) { if (is_array($x) && $x && array_keys($x) === range(0, count($x) - 1) && is_array($x[0])) return $x; if (is_array($x)) foreach ($x as $v) { $r = $cerca($v); if ($r) return $r; } return null; };
            $j = $cerca($j) ?? [];
        }
        $piatta = function (array $a, string $pre = '') use (&$piatta) { $o = []; foreach ($a as $k => $v) { if (is_array($v)) $o += $piatta($v, "$pre$k."); else $o["$pre$k"] = $v; } return $o; };
        return array_map(fn($r) => is_array($r) ? $piatta($r) : [], is_array($j) ? array_values($j) : []);
    }
    // CSV: separatore ; , o tab, prima riga con intestazioni
    $L = preg_split('/\r\n|\n|\r/', trim($t)); if (count($L) < 2) return [];
    $sep = substr_count($L[0], ';') >= substr_count($L[0], ',') ? (substr_count($L[0], "\t") > substr_count($L[0], ';') ? "\t" : ';') : ',';
    $H = str_getcsv($L[0], $sep, '"', ''); $R = [];
    foreach (array_slice($L, 1) as $l) { if (trim($l) === '') continue; $v = str_getcsv($l, $sep, '"', ''); $R[] = array_combine($H, array_pad(array_slice($v, 0, count($H)), count($H), '')); }
    return $R;
}

/** Data e ora da un valore (data, data-ora ISO o italiana, timestamp). Ritorna [Y-m-d|null, H:i|null]. */
function rec_data_ora($v): array
{
    if ($v === null || $v === '') return [null, null];
    if (is_numeric($v) && (float)$v > 1e9) {   // timestamp Unix (anche in millisecondi)
        $s = (float)$v > 1e12 ? (int)((float)$v / 1000) : (int)$v;
        $d = (new DateTimeImmutable("@$s"))->setTimezone(new DateTimeZone(PR_TZ)); return [$d->format('Y-m-d'), $d->format('H:i')];
    }
    $v = trim((string)$v); $d = null; $o = null;
    if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?(\.\d+)?(Z|[+-]\d{2}:?\d{2})$/', $v)) {   // ISO con fuso: ora italiana
        $x = (new DateTimeImmutable($v))->setTimezone(new DateTimeZone(PR_TZ)); return [$x->format('Y-m-d'), $x->format('H:i')];
    }
    if (preg_match('/(\d{4})-(\d{2})-(\d{2})/', $v, $m)) $d = "$m[1]-$m[2]-$m[3]";
    elseif (preg_match('/(\d{1,2})[\/.-](\d{1,2})[\/.-](\d{2,4})/', $v, $m)) $d = sprintf('%04d-%02d-%02d', strlen($m[3]) === 2 ? 2000 + (int)$m[3] : (int)$m[3], $m[2], $m[1]);
    if (preg_match('/(?:^|[T\s])(\d{1,2}):(\d{2})/', $v, $m)) $o = sprintf('%02d:%02d', $m[1], $m[2]);
    return [$d, $o];
}

/** Righe grezze → righe per str_gps {targa, data, inizio, fine, km, autista}; ritorna anche le colonne usate. */
function rec_mappa(array $R, array $mappa): array
{
    if (!$R) return [[], []];
    $norm = fn($k) => strtolower(preg_replace('/[^a-z0-9]/i', '', (string)$k));
    $chiavi = []; foreach (array_slice($R, 0, 20) as $r) foreach (array_keys($r) as $k) $chiavi[$k] = 1;
    $col = [];
    foreach (REC_CAMPI as $campo => $re) {
        $m = trim((string)($mappa[$campo] ?? ''));
        if ($m !== '') { $col[$campo] = $m; continue; }
        foreach (array_keys($chiavi) as $k) { $u = $norm(preg_replace('/^.*\./', '', (string)$k)); if (preg_match($re, $u)) { $col[$campo] = $k; break; } }
    }
    $out = [];
    foreach ($R as $r) {
        $g = fn($c) => isset($col[$c]) ? ($r[$col[$c]] ?? null) : null;
        [$di, $oi] = rec_data_ora($g('inizio')); [$df, $of] = rec_data_ora($g('fine')); [$dd] = rec_data_ora($g('data'));
        $km = $g('km'); $km = is_numeric(str_replace(',', '.', (string)$km)) ? (float)str_replace(',', '.', (string)$km) : '';
        if (is_float($km) && preg_match('/^m$|metri|meters/i', (string)($col['km'] ?? ''))) $km = round($km / 1000, 2);
        $out[] = ['targa' => (string)$g('targa'), 'data' => $dd ?? $di ?? $df ?? '', 'inizio' => $oi ?? '', 'fine' => $of ?? '', 'km' => $km, 'autista' => (string)$g('autista')];
    }
    return [$out, $col];
}

/** Salva le righe GPS (file o Record): sostituisce le righe con stessa targa, giorno e ora di inizio. */
function gps_salva(int $az, array $righe, string $utente): array
{
    $n = 0; $senza = 0;
    $mz = []; foreach (db()->query("SELECT id, UPPER(REPLACE(targa, ' ', '')) t FROM mezzi WHERE azienda_id = $az AND CHAR_LENGTH(targa) > 2") as $m) $mz[$m['t']] = (int)$m['id'];
    $dips = []; foreach (db()->query("SELECT id, UPPER(CONCAT(cognome, ' ', nome)) a, UPPER(CONCAT(nome, ' ', cognome)) b FROM v_dipendenti_strade WHERE azienda_id = $az") as $d) { $dips[$d['a']] = (int)$d['id']; $dips[$d['b']] = (int)$d['id']; }
    $pdo = db(); $pdo->beginTransaction();
    $del = $pdo->prepare('DELETE FROM str_gps WHERE azienda_id = ? AND targa = ? AND data = ? AND inizio <=> ?');
    $ins = $pdo->prepare('INSERT INTO str_gps (azienda_id, mezzo_id, targa, data, inizio, fine, ore, km, autista, dipendente_id, importato, importato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)');
    $ora = fn($v) => preg_match('/^(\d{1,2}):(\d{2})/', trim((string)$v), $m) ? sprintf('%02d:%02d:00', $m[1], $m[2]) : null;
    foreach (array_slice($righe, 0, 20000) as $r) {
        $tg = strtoupper(preg_replace('/[\s\-]+/', '', (string)($r['targa'] ?? ''))); $dt = data_iso($r['data'] ?? '', 'data'); if ($tg === '' || !$dt) continue;
        $i = $ora($r['inizio'] ?? ''); $f = $ora($r['fine'] ?? ''); $ore = $i && $f ? round((strtotime("2000-01-01 $f") - strtotime("2000-01-01 $i")) / 3600, 2) : null; if ($ore !== null && $ore < 0) $ore += 24;
        $aut = mb_substr(trim((string)($r['autista'] ?? '')), 0, 120); $dip = $dips[mb_strtoupper(preg_replace('/\s+/', ' ', $aut))] ?? null;
        if (!isset($mz[$tg])) $senza++;
        $km = $r['km'] ?? ''; $km = is_numeric(str_replace(',', '.', (string)$km)) ? (float)str_replace(',', '.', (string)$km) : null;
        $del->execute([$az, $tg, $dt, $i]);
        $ins->execute([$az, $mz[$tg] ?? null, $tg, $dt, $i, $f, $ore, $km, $aut, $dip, $utente]); $n++;
    }
    $pdo->commit();
    return ['n' => $n, 'senzaMezzo' => $senza];
}

/** Scarica, legge e salva il periodo; registra l'esito nella configurazione. */
function rec_sincronizza(int $az, string $dal, string $al, string $utente): array
{
    $c = rec_cfg($az);
    [$code, $ct, $b] = rec_scarica($c, $dal, $al);
    if ($code < 200 || $code >= 300) $es = ['ok' => false, 'errore' => $code && !str_starts_with($b, 'Accesso non riuscito') ? "Record ha risposto HTTP $code: " . mb_substr(trim(strip_tags($b)), 0, 300) : $b];
    else {
        [$righe, $col] = rec_mappa(rec_righe_grezze($b, (string)$c['percorso']), (array)$c['mappa']);
        if ($righe && !isset($col['targa'])) $es = ['ok' => false, 'errore' => 'Nella risposta non trovo la targa: indica nella mappa il nome del campo.'];
        else $es = ['ok' => true] + gps_salva($az, $righe, $utente);
    }
    $c = rec_cfg($az); $c['ultimo'] = ['quando' => gmdate('Y-m-d H:i:s'), 'dal' => $dal, 'al' => $al, 'da' => $utente] + $es; rec_cfg_salva($az, $c);
    registra('record_sync', "azienda $az $dal-$al: " . ($es['ok'] ? "{$es['n']} righe" : $es['errore']));
    return $es;
}

/** Sincronizzazione automatica delle aziende con il collegamento attivo (ieri e oggi), al massimo ogni REC_OGNI secondi. */
function rec_automatico(bool $forza = false): array
{
    $ult = impostazione('str_record_giro', '');
    if (!$forza && $ult !== '' && strtotime($ult . ' UTC') > time() - REC_OGNI) return ['saltato' => 1];
    db()->prepare("INSERT INTO impostazioni (chiave, valore) VALUES ('str_record_giro', ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)")->execute([gmdate('Y-m-d H:i:s')]);
    $out = [];
    foreach (db()->query("SELECT chiave FROM impostazioni WHERE chiave LIKE 'str\\_record\\_%' AND chiave <> 'str_record_giro'")->fetchAll() as $r) {
        $az = (int)substr($r['chiave'], 11); if ($az <= 0) continue;
        $c = rec_cfg($az); if (!$c['attivo'] || trim($c['url']) === '') continue;
        $oggi = pr_oggi(); $dal = date('Y-m-d', strtotime($oggi . ' -' . max(0, min(7, (int)$c['giorni'])) . ' days'));
        try { $out[$az] = rec_sincronizza($az, $dal, $oggi, 'automatico'); } catch (Throwable $e) { $out[$az] = ['ok' => false, 'errore' => $e->getMessage()]; error_log('[record] ' . $e->getMessage()); }
    }
    return $out;
}
