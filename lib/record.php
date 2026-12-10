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
    if (amb_prova() || come_sola_visione()) return [0, '', amb_prova() ? 'ambiente di prova: collegamento con Record spento' : 'sola visione: collegamento con Record non usato'];   // v308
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
    // API v2: mezzi, viaggi e presenze ogni 15 minuti
    $out = [];
    $u2 = impostazione('str_record_giro2', '');
    if ($forza || $u2 === '' || strtotime($u2 . ' UTC') < time() - REC_GIRO_OGNI) {
        db()->prepare("INSERT INTO impostazioni (chiave, valore) VALUES ('str_record_giro2', ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)")->execute([gmdate('Y-m-d H:i:s')]);
        @set_time_limit(300);
        foreach (db()->query("SELECT chiave FROM impostazioni WHERE chiave REGEXP '^str_record_[0-9]+$'")->fetchAll() as $r) {
            $az = (int)substr($r['chiave'], 11); if ($az <= 0 || !rec_v2_attivo($az) || !tabella_esiste('rec_mezzi')) continue;
            try { $out["v2_$az"] = rec_giro($az, 28); } catch (Throwable $e) { $out["v2_$az"] = ['errore' => $e->getMessage()]; error_log('[record v2] ' . $e->getMessage());
                coll_avviso('record', 'Scaricamento automatico non riuscito', $e->getMessage(), 'v2' . $az . gmdate('Ymd') . md5($e->getMessage()), $az); }
        }
    }
    $ult = impostazione('str_record_giro', '');
    if (!$forza && $ult !== '' && strtotime($ult . ' UTC') > time() - REC_OGNI) return $out + ['saltato' => 1];
    db()->prepare("INSERT INTO impostazioni (chiave, valore) VALUES ('str_record_giro', ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)")->execute([gmdate('Y-m-d H:i:s')]);
    foreach (db()->query("SELECT chiave FROM impostazioni WHERE chiave REGEXP '^str_record_[0-9]+$'")->fetchAll() as $r) {
        $az = (int)substr($r['chiave'], 11); if ($az <= 0) continue;
        $c = rec_cfg($az); if (!$c['attivo'] || trim($c['url']) === '') continue;
        $oggi = pr_oggi(); $dal = date('Y-m-d', strtotime($oggi . ' -' . max(0, min(7, (int)$c['giorni'])) . ' days'));
        try { $out[$az] = rec_sincronizza($az, $dal, $oggi, 'automatico'); } catch (Throwable $e) { $out[$az] = ['ok' => false, 'errore' => $e->getMessage()]; error_log('[record] ' . $e->getMessage());
            coll_avviso('record', 'Scaricamento automatico non riuscito', $e->getMessage(), 'err' . $az . gmdate('Ymd') . md5($e->getMessage()), $az); }
    }
    return $out;
}

/* =====================================================================================================================
 * API Record v2 (api.recorditalia.net, intestazione «secret»): mezzi e posizioni, autisti, viaggi dallo storico,
 * presenza dei mezzi sul cantiere programmato, anomalie del localizzatore. Limite di Record: 5 chiamate al secondo.
 * ===================================================================================================================== */
const REC_API = 'https://api.recorditalia.net';
const REC_GIRO_OGNI = 900;   // elaborazione automatica al massimo ogni 15 minuti

/** Chiamata alle API v2: risposta JSON decodificata; eccezione se non riesce. */
function rec_api(int $az, string $path, ?array $body = null)
{
    static $ult = 0.0;
    $c = rec_cfg($az); $k = $c['chiave'] !== '' ? posta_decifra($c['chiave']) : ''; if ($k === '') throw new RuntimeException('Chiave di Record non impostata.');
    $w = 0.22 - (microtime(true) - $ult); if ($w > 0) usleep((int)($w * 1e6)); $ult = microtime(true);
    $H = ['secret: ' . $k, 'X-Requested-With: XMLHttpRequest', 'Content-Type: application/json'];
    [$code, , $b] = rec_http(REC_API . $path, $body === null ? 'GET' : 'POST', $H, $body === null ? null : json_encode($body));
    if ($code === 429) { sleep(1); [$code, , $b] = rec_http(REC_API . $path, $body === null ? 'GET' : 'POST', $H, $body === null ? null : json_encode($body)); }
    rec_db_viva();
    if ($code < 200 || $code >= 300) throw new RuntimeException("Record ha risposto HTTP $code" . ($code === 401 && stripos($b, 'installazione') === false ? ' (chiave non valida)' : '') . ': ' . mb_substr(trim(strip_tags($b)), 0, 200), $code);
    $j = json_decode($b, true); if ($j === null && trim($b) !== 'null') throw new RuntimeException('Risposta di Record non leggibile.');
    return $j;
}
/** Dopo le chiamate lunghe a Record la connessione al database può essere scaduta: la riapre. */
function rec_db_viva(): void { try { db()->query('SELECT 1'); } catch (Throwable $e) { db(true); try { db()->exec('SET SESSION wait_timeout = 900'); } catch (Throwable $e2) { } } }
function rec_v2_attivo(int $az): bool { $c = rec_cfg($az); return $c['chiave'] !== '' && !empty($c['v2']); }
function rec_targa_norm(?string $t): string { return strtoupper(preg_replace('/[\s\-\.]+/', '', (string)$t)); }
function rec_nome_norm(?string $n): string { return mb_strtoupper(trim(preg_replace('/[\s_]+/', ' ', preg_replace('/_\d+$/', '', (string)$n)))); }
/** Ora UTC (Y-m-d H:i:s) da un fixGps «2026-12-01T05:30:15Z». */
function rec_utc(?string $f): ?string { return $f ? gmdate('Y-m-d H:i:s', strtotime($f)) : null; }
/** Data e ora locali da un'ora UTC. */
function rec_locale(string $utc): DateTimeImmutable { return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone(PR_TZ)); }

/**
 * Mezzi e ultime posizioni: aggiorna rec_mezzi (abbinamento al mezzo per targa se non fatto a mano), rec_autisti (abbinamento al dipendente per nome),
 * telaio e marca/modello del mezzo se vuoti, anomalie del localizzatore. Ritorna i conteggi.
 */
function rec_aggiorna_mezzi(int $az): array
{
    $pdo = db(); $n = ['mezzi' => 0, 'abbinati' => 0, 'autisti' => 0, 'anomalie' => 0];
    $MZ = []; foreach ($pdo->query("SELECT id, targa, telaio, matricola, matricola_int FROM mezzi WHERE azienda_id = $az") as $m)
        foreach ([$m['targa'], $m['telaio'], $m['matricola'], $m['matricola_int']] as $t) if (strlen(rec_targa_norm($t)) > 2) $MZ[rec_targa_norm($t)] = (int)$m['id'];
    $DP = []; foreach ($pdo->query("SELECT id, UPPER(CONCAT(cognome, ' ', nome)) a, UPPER(CONCAT(nome, ' ', cognome)) b FROM v_dipendenti_strade WHERE azienda_id = $az AND stato = 'in_forza'") as $d) { $DP[rec_nome_norm($d['a'])] = (int)$d['id']; $DP[rec_nome_norm($d['b'])] = (int)$d['id']; }
    $up = $pdo->prepare("INSERT INTO rec_mezzi (servizio_id, azienda_id, flotta_id, mezzo_id, targa, nickname, tipologia, marca, modello, telaio, imei, km_totali, ore_totali, lat, lon, velocita, chiave, indirizzo, fix_gps, messaggio,
            guasto, lista_guasti, tensione, batteria, autista_id, autista_nome, aggiornato)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())
        ON DUPLICATE KEY UPDATE flotta_id = VALUES(flotta_id), mezzo_id = IF(abbinato_manuale = 1, mezzo_id, COALESCE(mezzo_id, VALUES(mezzo_id))), targa = VALUES(targa), nickname = VALUES(nickname), tipologia = VALUES(tipologia),
            marca = VALUES(marca), modello = VALUES(modello), telaio = VALUES(telaio), imei = VALUES(imei), km_totali = VALUES(km_totali), ore_totali = VALUES(ore_totali), lat = VALUES(lat), lon = VALUES(lon), velocita = VALUES(velocita),
            chiave = VALUES(chiave), indirizzo = VALUES(indirizzo), fix_gps = VALUES(fix_gps), messaggio = VALUES(messaggio), guasto = VALUES(guasto), lista_guasti = VALUES(lista_guasti), tensione = VALUES(tensione), batteria = VALUES(batteria),
            autista_id = VALUES(autista_id), autista_nome = VALUES(autista_nome), aggiornato = VALUES(aggiornato)");
    $aut = $pdo->prepare('INSERT INTO rec_autisti (id, azienda_id, nome, unitcode, tipo, dipendente_id, visto) VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())
        ON DUPLICATE KEY UPDATE nome = VALUES(nome), unitcode = VALUES(unitcode), tipo = VALUES(tipo), dipendente_id = IF(manuale = 1, dipendente_id, COALESCE(dipendente_id, VALUES(dipendente_id))), visto = VALUES(visto)');
    foreach ((array)rec_api($az, '/owner/flotta') as $u) foreach ((array)($u['flotta'] ?? []) as $f) {
        foreach ((array)rec_api($az, '/owner/posizione/flotta/' . (int)$f['id'], []) as $s) {
            $p = (array)($s['posizione'] ?? []); $a = (array)($p['autista'] ?? []);
            $mid = $MZ[rec_targa_norm($s['targa'] ?? '')] ?? $MZ[rec_targa_norm($s['telaio'] ?? '')] ?? $MZ[rec_targa_norm($s['nickname'] ?? '')] ?? null;
            $in = (array)($p['inputs'] ?? []); $ch = $in['CHIAVE'] ?? $in['MOVE'] ?? null;
            $up->execute([(int)$s['idServizio'], $az, (int)$f['id'], $mid, (string)($s['targa'] ?? ''), mb_substr((string)($s['nickname'] ?? ''), 0, 120), (string)($s['tipologia']['tipologia'] ?? ''), (string)($s['brand'] ?? ''), (string)($s['modello'] ?? ''),
                (string)($s['telaio'] ?? ''), (string)($s['imei'] ?? ''), $s['km_totali'] ?? null, $s['ore_totali'] ?? null, $p['latitude'] ?? null, $p['longitude'] ?? null, isset($p['speed']) ? (int)$p['speed'] : null, $ch === null ? '' : (string)$ch,
                mb_substr(trim((string)($p['address']['F'] ?? '')), 0, 255), rec_utc($p['fixGps'] ?? null), mb_substr((string)($p['message'] ?? ''), 0, 80), (int)($s['guasto'] ?? 0), mb_substr(is_array($s['listaGuasti'] ?? null) ? implode(', ', $s['listaGuasti']) : (string)($s['listaGuasti'] ?? ''), 0, 255),
                isset($p['externalVoltage']) ? (float)$p['externalVoltage'] : null, isset($p['battery']) ? (int)$p['battery'] : null, isset($a['id']) ? (int)$a['id'] : null, mb_substr((string)($a['nome'] ?? ''), 0, 120)]);
            $n['mezzi']++; if ($mid) $n['abbinati']++;
            if (isset($a['id']) && ($a['nome'] ?? '') !== '') { $aut->execute([(int)$a['id'], $az, mb_substr((string)$a['nome'], 0, 120), (string)($a['unitcode'] ?? ''), (string)($a['tipoRiconoscimento'] ?? ''), $DP[rec_nome_norm($a['nome'])] ?? null]); $n['autisti']++; }
        }
    }
    // anagrafica del mezzo: telaio e marca/modello solo se vuoti
    $pdo->exec("UPDATE mezzi m JOIN rec_mezzi r ON r.mezzo_id = m.id SET m.telaio = r.telaio WHERE m.azienda_id = $az AND COALESCE(m.telaio, '') = '' AND r.telaio <> ''");
    $pdo->exec("UPDATE mezzi m JOIN rec_mezzi r ON r.mezzo_id = m.id SET m.marca_modello = TRIM(CONCAT(r.marca, ' ', r.modello)) WHERE m.azienda_id = $az AND COALESCE(m.marca_modello, '') = '' AND CONCAT(r.marca, r.modello) <> ''");
    $n['anomalie'] = rec_anomalie($az);
    $c = rec_cfg($az); $c['mezziIl'] = gmdate('Y-m-d H:i:s'); $c['mezziEsito'] = $n; rec_cfg_salva($az, $c);
    return $n;
}

/** Anomalie del localizzatore nei mezzi abbinati (una aperta per mezzo e tipo): guasto, alimentazione mancante, batteria di riserva bassa, nessun segnale da 7 giorni. */
function rec_anomalie(int $az): int
{
    $pdo = db(); $n = 0;
    $esiste = $pdo->prepare("SELECT 1 FROM str_anomalie WHERE azienda_id = ? AND mezzo_id = ? AND rif = ? AND stato <> 'risolta'");
    $ins = $pdo->prepare("INSERT INTO str_anomalie (azienda_id, mezzo_id, targa, descrizione, fermo, segnalato_da, creato, stato, fonte, rif) VALUES (?, ?, ?, ?, 0, 'GPS Record', UTC_TIMESTAMP(), 'aperta', 'gps', ?)");
    // «nessun segnale» solo per i mezzi programmati negli ultimi 30 giorni (in uso ma senza posizioni)
    $usati = array_map('intval', $pdo->query("SELECT DISTINCT r.ref_id FROM str_prog_risorse r JOIN v_str_prog_squadre s ON s.id = r.squadra_id WHERE r.genere = 'mezzo' AND s.azienda_id = $az AND s.data >= CURDATE() - INTERVAL 30 DAY")->fetchAll(PDO::FETCH_COLUMN));
    foreach ($pdo->query("SELECT r.*, m.targa mt FROM rec_mezzi r JOIN mezzi m ON m.id = r.mezzo_id WHERE r.azienda_id = $az AND m.attivo = 1") as $r) {
        $A = [];
        if ((int)$r['guasto']) $A['guasto'] = 'GPS: localizzatore guasto' . ($r['lista_guasti'] !== '' ? ' (' . $r['lista_guasti'] . ')' : '');
        $recente = $r['fix_gps'] && strtotime($r['fix_gps'] . ' UTC') > time() - 2 * 86400;   // stato attuale, non un messaggio di mesi fa
        if ($recente && stripos((string)$r['messaggio'], 'alimentazione mancante') !== false) $A['alimentazione'] = 'GPS: alimentazione del localizzatore mancante' . ($r['fix_gps'] ? ' dal ' . rec_locale($r['fix_gps'])->format('d/m/Y H:i') : '') . ' (batteria del mezzo staccata o scarica?)';
        if ($recente && stripos((string)$r['messaggio'], 'batteria backup bassa') !== false) $A['batteria'] = 'GPS: batteria di riserva del localizzatore bassa';
        if ($r['fix_gps'] && strtotime($r['fix_gps'] . ' UTC') < time() - 7 * 86400 && in_array((int)$r['mezzo_id'], $usati, true)) $A['segnale'] = 'GPS: nessuna posizione dal ' . rec_locale($r['fix_gps'])->format('d/m/Y') . ' (mezzo fermo da tempo o localizzatore non funzionante)';
        foreach ($A as $rif => $t) { $esiste->execute([$az, $r['mezzo_id'], "rec:$rif"]); if ($esiste->fetch()) continue; $ins->execute([$az, $r['mezzo_id'], $r['mt'] ?: $r['targa'], $t, "rec:$rif"]); $n++; }
    }
    return $n;
}

/** Punti dello storico di un servizio tra due ore UTC (al massimo 24 ore per chiamata). */
function rec_storico(int $az, int $sid, string $daUtc, string $aUtc): array
{
    $j = rec_api($az, '/owner/storico/' . $sid, ['TimeZoneAdjustment' => 0, 'FromDate' => $daUtc, 'ToDate' => $aUtc]);
    $L = is_array($j) && isset($j[0]) ? $j : (is_array($j) ? (array)reset($j) : []);
    usort($L, fn($x, $y) => strcmp((string)($x['fixGps'] ?? ''), (string)($y['fixGps'] ?? '')));
    return $L;
}

/** Zone dei cantieri delle squadre di un giorno per ogni mezzo programmato: [mezzo_id => [[squadra_id, la1, lo1, la2|null, lo2|null], …]]. */
function rec_zone(int $az, string $data): array
{
    static $C = []; if (isset($C["$az|$data"])) return $C["$az|$data"];
    $Z = [];
    $st = db()->prepare("SELECT s.id, COALESCE(s.lat_integrativo, s.latitudine, s.lat_lavoro, k.latitudine, k.lat_lavoro) la1, COALESCE(s.lon_integrativo, s.longitudine, s.lon_lavoro, k.longitudine, k.lon_lavoro) lo1,
        COALESCE(s.latitudine_fine, s.lat_lavoro, k.latitudine_fine) la2, COALESCE(s.longitudine_fine, s.lon_lavoro, k.longitudine_fine) lo2, r.ref_id mezzo
        FROM v_str_prog_squadre s JOIN str_prog_risorse r ON r.squadra_id = s.id AND r.genere = 'mezzo' LEFT JOIN cantieri k ON k.id = s.cantiere_id WHERE s.azienda_id = ? AND s.data = ?");
    $st->execute([$az, $data]);
    foreach ($st as $x) if ($x['la1'] !== null) $Z[(int)$x['mezzo']][] = [(int)$x['id'], (float)$x['la1'], (float)$x['lo1'], $x['la2'] === null ? null : (float)$x['la2'], $x['lo2'] === null ? null : (float)$x['lo2']];
    return $C["$az|$data"] = $Z;
}

/**
 * Elabora i punti di un servizio: viaggi (chiave inserita → tolta) in str_gps con km dal contachilometri, ore e autista; presenza sul cantiere delle squadre del giorno.
 * Lo stato del viaggio aperto resta in rec_mezzi.trip tra un'elaborazione e l'altra.
 */
function rec_elabora(int $az, array $m, array $P): void
{
    if (!$P) return;
    $pdo = db(); $T = $m['trip'] ? json_decode($m['trip'], true) : null; $mid = $m['mezzo_id'] ? (int)$m['mezzo_id'] : null; $raggio = (float)(rec_cfg($az)['raggio'] ?? 300);
    $AU = []; foreach ($pdo->query("SELECT id, dipendente_id FROM rec_autisti WHERE azienda_id = $az") as $a) $AU[(int)$a['id']] = $a['dipendente_id'] ? (int)$a['dipendente_id'] : null;
    $chiudi = function (array $T, array $fine) use ($pdo, $az, $m, $mid, $AU) {
        $iu = $T['inizio']; $fu = rec_utc($fine['fixGps']); $L = rec_locale($iu); $F = rec_locale($fu);
        $ore = round((strtotime($fu) - strtotime($iu)) / 3600, 2); if ($ore < 0.02) return;   // accensioni di pochi secondi
        $km = isset($fine['km'], $T['km']) ? round((float)$fine['km'] - (float)$T['km'], 1) : null;
        arsort($T['autisti']); $aid = $T['autisti'] ? (int)array_key_first($T['autisti']) : null;
        $pdo->prepare('DELETE FROM str_gps WHERE rec_servizio_id = ? AND inizio_ts = ?')->execute([$m['servizio_id'], $iu]);
        $pdo->prepare("INSERT INTO str_gps (azienda_id, mezzo_id, targa, data, inizio, fine, ore, km, autista, dipendente_id, importato, importato_da, rec_servizio_id, inizio_ts, fine_ts, km_inizio, km_fine,
                lat_inizio, lon_inizio, lat_fine, lon_fine, rec_autista_id, fonte) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), 'Record', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'record')")
            ->execute([$az, $mid, rec_targa_norm($m['targa'] ?: $m['nickname']), $L->format('Y-m-d'), $L->format('H:i:s'), $F->format('H:i:s'), $ore, $km !== null && $km >= 0 ? $km : null,
                mb_substr((string)($T['nomi'][$aid] ?? ''), 0, 120), $aid ? ($AU[$aid] ?? null) : null, $m['servizio_id'], $iu, $fu, $T['km'] ?? null, $fine['km'] ?? null,
                $T['lat'] ?? null, $T['lon'] ?? null, $fine['latitude'] ?? null, $fine['longitude'] ?? null, $aid]);
    };
    $pres = [];   // squadra => [arrivo, partenza, minuti, dist]
    $prev = null;
    foreach ($P as $p) {
        if (empty($p['fixGps'])) continue;
        $in = (array)($p['inputs'] ?? []); $acc = isset($in['CHIAVE']) ? $in['CHIAVE'] !== '0' : (isset($in['MOVE']) ? $in['MOVE'] !== '0' : (float)($p['speed'] ?? 0) > 3);
        $u = rec_utc($p['fixGps']);
        if ($T && $prev && strtotime($u) - strtotime(rec_utc($prev['fixGps'])) > 3600) { $chiudi($T, $prev); $T = null; }   // buco di oltre un'ora: il viaggio si chiude all'ultimo punto
        if ($acc && !$T) $T = ['inizio' => $u, 'km' => $p['km'] ?? null, 'lat' => $p['latitude'] ?? null, 'lon' => $p['longitude'] ?? null, 'autisti' => [], 'nomi' => []];
        if ($T && !empty($p['autista']['id'])) { $a = (int)$p['autista']['id']; $T['autisti'][$a] = ($T['autisti'][$a] ?? 0) + 1; $T['nomi'][$a] = (string)($p['autista']['nome'] ?? ''); }
        if (!$acc && $T) { $chiudi($T, $p); $T = null; }
        // presenza sul cantiere delle squadre del giorno
        if ($mid && isset($p['latitude'], $p['longitude'])) {
            $d = rec_locale($u)->format('Y-m-d');
            foreach (rec_zone($az, $d)[$mid] ?? [] as [$sq, $la1, $lo1, $la2, $lo2]) {
                $dist = geo_dist_tratto((float)$p['latitude'], (float)$p['longitude'], $la1, $lo1, $la2, $lo2);
                $x = $pres[$sq] ?? ['data' => $d, 'arrivo' => null, 'partenza' => null, 'minuti' => 0.0, 'dist' => 1e9, 'ultimo' => null];
                $x['dist'] = min($x['dist'], $dist);
                if ($dist <= $raggio) { $x['arrivo'] = $x['arrivo'] ?? $u; $x['partenza'] = $u; if ($x['ultimo']) $x['minuti'] += min(10, (strtotime($u) - strtotime($x['ultimo'])) / 60); $x['ultimo'] = $u; }
                else $x['ultimo'] = null;
                $pres[$sq] = $x;
            }
        }
        $prev = $p;
    }
    $last = end($P);
    $pdo->prepare('UPDATE rec_mezzi SET trip = ?, elaborato_fino = ? WHERE servizio_id = ?')->execute([$T ? json_encode($T, JSON_UNESCAPED_UNICODE) : null, rec_utc($last['fixGps']), $m['servizio_id']]);
    $up = $pdo->prepare('INSERT INTO rec_presenze (squadra_id, mezzo_id, data, arrivo, partenza, minuti, dist_min, aggiornato) VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())
        ON DUPLICATE KEY UPDATE arrivo = COALESCE(LEAST(arrivo, VALUES(arrivo)), arrivo, VALUES(arrivo)), partenza = COALESCE(GREATEST(partenza, VALUES(partenza)), partenza, VALUES(partenza)), minuti = minuti + VALUES(minuti),
            dist_min = LEAST(dist_min, VALUES(dist_min)), aggiornato = VALUES(aggiornato)');
    foreach ($pres as $sq => $x) $up->execute([$sq, $mid, $x['data'], $x['arrivo'], $x['partenza'], (int)round($x['minuti']), (int)min(999999, round($x['dist']))]);
}

/**
 * Giro di elaborazione: aggiorna mezzi e posizioni, poi per i mezzi che si sono mossi scarica lo storico dall'ultimo punto elaborato (al massimo 24 ore per volta,
 * all'inizio da ieri alle 00:00) ed elabora viaggi e presenze. Si ferma dopo $budget secondi: il giro successivo riprende da dove è arrivato.
 */
function rec_giro(int $az, int $budget = 100, bool $mezzi = true): array
{
    $t0 = time(); $es = ['mezzi' => null, 'elaborati' => 0, 'restano' => 0, 'errori' => []];
    try { db()->exec('SET SESSION wait_timeout = 900'); } catch (Throwable $e) { }
    if ($mezzi) $es['mezzi'] = rec_aggiorna_mezzi($az);
    $inizio = gmdate('Y-m-d H:i:s', (new DateTimeImmutable(pr_oggi() . ' 00:00:00', new DateTimeZone(PR_TZ)))->modify('-1 day')->getTimestamp());
    $L = db()->query("SELECT * FROM rec_mezzi WHERE azienda_id = $az AND fix_gps IS NOT NULL AND fix_gps > COALESCE(elaborato_fino, '2000-01-01') AND fix_gps > '$inizio' ORDER BY elaborato_fino IS NOT NULL, elaborato_fino")->fetchAll();
    foreach ($L as $i => $m) {
        if (time() - $t0 > $budget) { $es['restano'] = count($L) - $i; break; }
        $da = max($m['elaborato_fino'] ? gmdate('Y-m-d H:i:s', strtotime($m['elaborato_fino'] . ' UTC') + 1) : $inizio, $inizio);
        $a = min(gmdate('Y-m-d H:i:s'), gmdate('Y-m-d H:i:s', strtotime($da . ' UTC') + 86399));
        db()->prepare("INSERT INTO impostazioni (chiave, valore) VALUES ('rec_in_corso', ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)")->execute([$m['servizio_id'] . ' ' . $da . ' ' . gmdate('H:i:s') . ' mem ' . round(memory_get_usage() / 1e6) . 'MB']);
        try { $P = rec_storico($az, (int)$m['servizio_id'], $da, $a);
            if ($P) rec_elabora($az, $m, $P); else db()->prepare('UPDATE rec_mezzi SET elaborato_fino = ? WHERE servizio_id = ?')->execute([$a, $m['servizio_id']]);
            $es['elaborati']++; }
        catch (Throwable $e) {
            // periodo prima dell'installazione del localizzatore: si salta in avanti
            if (stripos($e->getMessage(), 'installazione') !== false) { db()->prepare('UPDATE rec_mezzi SET elaborato_fino = ? WHERE servizio_id = ?')->execute([$a, $m['servizio_id']]); continue; }
            $es['errori'][] = ($m['targa'] ?: $m['nickname']) . ': ' . $e->getMessage(); if (count($es['errori']) > 5) break; }
    }
    $c = rec_cfg($az); $c['giro'] = ['quando' => gmdate('Y-m-d H:i:s')] + $es; rec_cfg_salva($az, $c);
    return $es;
}

/** Km del mezzo dal GPS per una riga di prestazione: km del giorno divisi tra le prestazioni dello stesso giorno in proporzione alle ore. */
function rec_km_prestazione(int $mezzo, string $data, float $ore, int $prestId): ?float
{
    $km = db()->query("SELECT SUM(km) FROM str_gps WHERE mezzo_id = $mezzo AND data = " . db()->quote($data))->fetchColumn();
    if ($km === null) return null;
    $st = db()->prepare("SELECT COALESCE(SUM(r.quantita), 0) FROM v_str_prest_righe r JOIN v_str_prestazioni p ON p.id = r.prestazione_id WHERE r.mezzo_id = ? AND p.data = ? AND p.id <> ?");
    $st->execute([$mezzo, $data, $prestId]); $altre = (float)$st->fetchColumn();
    return round((float)$km * ($ore > 0 && $altre > 0 ? $ore / ($ore + $altre) : 1), 1);
}
