<?php
/* Divisione Strade e autostrade: importazioni (elenco cantieri del gestionale, elenco prezzi) e funzioni comuni. */

/** "063 - Descrizione" → ['063', 'Descrizione'] ('000' = livello non usato). */
function str_livello_split($v): array
{
    $v = trim((string)$v);
    if (!preg_match('/^(\d{1,4})\s*-\s*(.*)$/s', $v, $m)) return [$v === '' ? '000' : $v, ''];
    return [str_pad($m[1], 3, '0', STR_PAD_LEFT), trim($m[2])];
}
function str_piva_norm(string $v): string { return preg_replace('/\D/', '', $v); }

/**
 * Importa l'elenco cantieri del gestionale: colonne cliente, descrizione anagrafe, partita iva, codice fiscale, località, provincia, indirizzo,
 * livello 1 (accordo quadro), livello 2 (attuativo), livello 3 (ODL), livello 4 (rapportino), Cod.Cantiere, Descr.Cantiere, n. rapportino del cliente, ODL del cliente.
 * Crea o aggiorna committenti (solo se mancano), accordi quadro, attuativi, ODL e cantieri (livello 4). Non cancella nulla. Ripetibile.
 */
function str_importa_righe(int $az, array $righe, string $chi): array
{
    $pdo = db();
    $n = ['righe' => 0, 'saltate' => 0, 'committenti_nuovi' => 0, 'committenti_abilitati' => 0, 'aq' => 0, 'att' => 0, 'odl' => 0, 'cantieri_nuovi' => 0, 'cantieri_aggiornati' => 0];
    static $cli = [], $ent = [];
    $ora = gmdate('Y-m-d H:i:s');
    $pdo->beginTransaction();
    try {
        foreach ($righe as $r) {
            $r = array_values(array_map(fn($x) => trim((string)$x), (array)$r));
            if (count($r) < 13 || $r[0] === '' || $r[1] === '' || strcasecmp($r[0], 'cliente') === 0) { $n['saltate']++; continue; }
            $n['righe']++;
            // committente: per codice del gestionale (annotato quando lo si crea) o ragione sociale identica; altrimenti si crea.
            // Non si unisce per partita IVA: nel gestionale clienti diversi possono averla uguale (es. strutture territoriali ANAS)
            $kc = $az . '|' . $r[0];
            if (!isset($cli[$kc])) {
                $pi = str_piva_norm($r[2]); $cf = strtoupper(preg_replace('/\s/', '', $r[3]));
                $st = $pdo->prepare("SELECT id FROM clienti WHERE azienda_id = ? AND (note LIKE ? OR LOWER(TRIM(ragione_sociale)) = LOWER(?)) ORDER BY (note LIKE ?) DESC, id LIMIT 1");
                $st->execute([$az, '%Codice nel gestionale: ' . $r[0] . '%', $r[1], '%Codice nel gestionale: ' . $r[0] . '%']); $c = $st->fetch();
                if ($c) {
                    if (!in_array('strade', cli_div_codici((int)$c['id']), true)) { anag_div('clienti', (int)$c['id'], 'strade', $az); $n['committenti_abilitati']++; }
                    $cli[$kc] = (int)$c['id'];
                } else {
                    $pdo->prepare("INSERT INTO clienti (ragione_sociale, partita_iva, codice_fiscale, indirizzo, citta, provincia, note, aggiornato, aggiornato_da, azienda_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
                        ->execute([mb_substr($r[1], 0, 200), $pi, $cf, mb_substr($r[6] ?? '', 0, 200), mb_substr($r[4] ?? '', 0, 100), mb_substr($r[5] ?? '', 0, 4), 'Codice nel gestionale: ' . $r[0], $ora, $chi, $az]);
                    $cli[$kc] = (int)$pdo->lastInsertId(); anag_div('clienti', $cli[$kc], 'strade', $az); $n['committenti_nuovi']++;
                }
            }
            $com = $cli[$kc];
            [$c1, $d1] = str_livello_split($r[7]); [$c2, $d2] = str_livello_split($r[8]); [$c3, $d3] = str_livello_split($r[9]); $c4 = str_pad(preg_replace('/\D/', '', $r[10]) ?: '0', 3, '0', STR_PAD_LEFT);
            if ($c1 === '000' || $c1 === '') { $n['saltate']++; continue; }
            $odlCli = preg_replace('/\s+/', ' ', $r[14] ?? ''); $numRap = $r[13] ?? '';
            // accordo quadro, attuativo, ODL: codici di 12 cifre come nel gestionale
            $upsert = function (string $tp, string $cod, string $desc, array $extra) use ($pdo, $az, $com, $chi, $ora, &$ent, &$n) {
                $k = "$az|$com|$tp|$cod";
                if (isset($ent[$k])) {
                    if ($extra) { $sets = implode(', ', array_map(fn($c) => "$c = COALESCE($c, ?)", array_keys($extra))); $pdo->prepare('UPDATE ' . STR_TABELLE[$tp] . " SET $sets WHERE id = ?")->execute(array_merge(array_values($extra), [$ent[$k]])); }
                    return $ent[$k];
                }
                $tab = STR_TABELLE[$tp];
                $st = $pdo->prepare("SELECT id FROM $tab WHERE azienda_id = ? AND committente_id = ? AND codice = ?"); $st->execute([$az, $com, $cod]); $id = (int)$st->fetchColumn();
                if ($id) {
                    $sets = ['descrizione = IF(descrizione = \'\', ?, descrizione)']; $p = [mb_substr($desc ?: $cod, 0, 255)];
                    foreach ($extra as $c => $v) { $sets[] = "$c = COALESCE($c, ?)"; $p[] = $v; }
                    $pdo->prepare("UPDATE $tab SET " . implode(', ', $sets) . " WHERE id = ?")->execute(array_merge($p, [$id]));
                } else {
                    $cols = array_merge(['azienda_id', 'committente_id', 'codice', 'descrizione', 'aggiornato', 'aggiornato_da'], array_keys($extra));
                    $pdo->prepare("INSERT INTO $tab (" . implode(', ', $cols) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')')
                        ->execute(array_merge([$az, $com, $cod, mb_substr($desc ?: $cod, 0, 255), $ora, $chi], array_values($extra)));
                    $id = (int)$pdo->lastInsertId(); $n[$tp]++;
                }
                return $ent[$k] = $id;
            };
            $aq = $upsert('aq', $c1 . '000000000', $d1, []);
            $att = $c2 !== '000' ? $upsert('att', $c1 . $c2 . '000000', $d2, ['aq_id' => $aq]) : null;
            $odl = $c3 !== '000' ? $upsert('odl', $c1 . $c2 . $c3 . '000', $d3, array_filter(['att_id' => $att, 'codice_committente' => $odlCli !== '' ? mb_substr($odlCli, 0, 80) : null], fn($v) => $v !== null)) : null;
            if ($c4 === '000') continue;
            // cantiere (livello 4 = rapportino)
            $cod = preg_replace('/\D/', '', $r[11]) ?: ($c1 . $c2 . $c3 . $c4);
            $st = $pdo->prepare('SELECT id FROM v_cantieri_strade WHERE azienda_id = ? AND codice = ?'); $st->execute([$az, $cod]); $kid = (int)$st->fetchColumn();
            $desc = mb_substr($r[12] !== '' ? $r[12] : $cod, 0, 255);
            if ($kid) {
                cant_scrivi($kid, ['descrizione' => $desc, 'cliente_id' => $com, 'aq_id' => $aq, 'att_id' => $att, 'odl_id' => $odl] + ($numRap !== '' ? ['codice_committente' => mb_substr($numRap, 0, 80)] : []), 'strade', $az, $chi);
                $n['cantieri_aggiornati']++;
            } else {
                cant_scrivi(0, ['azienda_id' => $az, 'codice' => $cod, 'codice_committente' => mb_substr($numRap, 0, 80), 'descrizione' => $desc, 'cliente_id' => $com, 'aq_id' => $aq, 'att_id' => $att, 'odl_id' => $odl, 'attivo' => 1], 'strade', $az, $chi);
                $n['cantieri_nuovi']++;
            }
        }
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); $cli = []; $ent = []; throw $e; }
    return $n;
}

/**
 * Importa (o aggiorna) un listino dell'elenco prezzi: crea le voci mancanti (codice, descrizione, unità di misura) e i prezzi del listino.
 * $d = ['codice', 'nome', 'ribasso', 'committenteId', 'righe' => [[codice, descrizione, um, prezzo], …], 'collega' => [['tipo' => 'aq', 'codice' => '063000000000'], …]]
 */
function str_importa_listino(int $az, array $d, string $chi): array
{
    $pdo = db(); $ora = gmdate('Y-m-d H:i:s');
    $cod = mb_substr(trim((string)($d['codice'] ?? '')), 0, 40); if ($cod === '') errore('Indica il codice del listino.');
    $n = ['voci_nuove' => 0, 'voci_aggiornate' => 0, 'prezzi' => 0, 'collegati' => 0];
    $pdo->beginTransaction();
    $st = $pdo->prepare("SELECT id FROM listini WHERE azienda_id = ? AND codice = ?"); $st->execute([$az, $cod]); $lx = $st->fetch(); $lid = (int)($lx['id'] ?? 0);
    $comm = (int)($d['committenteId'] ?? 0) ?: null;
    if ($lid) $pdo->prepare('UPDATE listini SET nome = ?, aggiornato = ?, aggiornato_da = ? WHERE id = ?')->execute([mb_substr((string)($d['nome'] ?? $cod), 0, 200), $ora, $chi, $lid]);
    else { $pdo->prepare("INSERT INTO listini (divisione_id, azienda_id, codice, nome, cliente_id, ribasso, note, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)")
        ->execute([divisione_di($az, 'strade'), $az, $cod, mb_substr((string)($d['nome'] ?? $cod), 0, 200), $comm, (float)($d['ribasso'] ?? 0), (string)($d['note'] ?? ''), $ora, $chi]); $lid = (int)$pdo->lastInsertId(); }
    // le voci sono articoli di tipologia «Articoli contabilità»
    $sv = $pdo->prepare('SELECT id FROM articoli WHERE azienda_id = ? AND codice = ?');
    $uv = $pdo->prepare("UPDATE articoli SET descrizione = IF(CHAR_LENGTH(?) > 0, ?, descrizione), descrizione_estesa = IF(CHAR_LENGTH(?) > 0, ?, descrizione_estesa), um = IF(CHAR_LENGTH(?) > 0, ?, um), aggiornato = ?, aggiornato_da = ? WHERE id = ?");
    $ir = $pdo->prepare('INSERT INTO listino_righe (listino_id, articolo_id, um, prezzo) SELECT ?, id, um, ? FROM articoli WHERE id = ? ON DUPLICATE KEY UPDATE prezzo = VALUES(prezzo)');
    foreach ((array)($d['righe'] ?? []) as $r) {
        $r = array_values((array)$r); $vc = mb_substr(trim((string)($r[0] ?? '')), 0, 40); if ($vc === '') continue;
        $ds = trim((string)($r[1] ?? '')); $um = mb_substr(strtoupper(trim((string)($r[2] ?? ''))), 0, 12);
        $pz = $r[3] ?? null; $pz = is_numeric($pz) ? (float)$pz : (is_string($pz) && $pz !== '' ? (float)str_replace(['.', ',', "'"], ['', '.', ''], $pz) : null);
        $sv->execute([$az, $vc]); $vid = (int)$sv->fetchColumn();
        if ($vid && !empty($d['mantieniDescrizioni'])) $n['voci_aggiornate']++;   // v283: elenco di un contratto: la voce esistente tiene descrizione e unità, cambia solo il prezzo del listino
        elseif ($vid) { [$b, $e] = $ds !== '' ? art_descrizioni($ds) : ['', null]; $uv->execute([$b, $b, $ds, $e, $um, mb_substr($um, 0, 10), $ora, $chi, $vid]); $n['voci_aggiornate']++; }
        else { $vid = art_voce_crea($az, $vc, $ds !== '' ? $ds : $vc, $um, $chi); $n['voci_nuove']++; }
        if ($pz !== null) { $ir->execute([$lid, round($pz, 4), $vid]); $n['prezzi']++; }
    }
    foreach ((array)($d['collega'] ?? []) as $c) {
        $tp = (string)($c['tipo'] ?? ''); if (!isset(STR_TABELLE[$tp])) continue;
        if (!empty($c['id'])) { $st = $pdo->prepare('UPDATE ' . STR_TABELLE[$tp] . ' SET listino_id = ? WHERE azienda_id = ? AND id = ?'); $st->execute([$lid, $az, (int)$c['id']]); }   // v283: per id
        else { $st = $pdo->prepare('UPDATE ' . STR_TABELLE[$tp] . ' SET listino_id = ? WHERE azienda_id = ? AND codice = ?'); $st->execute([$lid, $az, (string)$c['codice']]); }
        $n['collegati'] += $st->rowCount();
    }
    $pdo->commit();
    return $n + ['listinoId' => $lid];
}

/** Listino che vale per il cantiere: quello dell'ODL, altrimenti dell'attuativo, altrimenti dell'accordo quadro. */
function str_listino_cantiere(array $k): ?array
{
    foreach (['odl', 'att', 'aq'] as $tp) if (!empty($k[$tp . '_id'])) {
        $st = db()->prepare('SELECT l.*, ? AS da_tipo, x.codice AS da_codice FROM ' . STR_TABELLE[$tp] . ' x JOIN listini l ON l.id = x.listino_id WHERE x.id = ?'); $st->execute([$tp, $k[$tp . '_id']]);
        if ($l = $st->fetch()) return $l;
    }
    return null;
}

/* ---------- meteo del giorno (Open-Meteo: archivio storico e previsioni, dati dei servizi meteorologici europei) ---------- */
const METEO_WMO = [0 => 'Sereno', 1 => 'Prevalentemente sereno', 2 => 'Parzialmente nuvoloso', 3 => 'Coperto', 45 => 'Nebbia', 48 => 'Nebbia con brina',
    51 => 'Pioviggine debole', 53 => 'Pioviggine moderata', 55 => 'Pioviggine intensa', 56 => 'Pioviggine gelata debole', 57 => 'Pioviggine gelata intensa',
    61 => 'Pioggia debole', 63 => 'Pioggia moderata', 65 => 'Pioggia forte', 66 => 'Pioggia gelata debole', 67 => 'Pioggia gelata forte',
    71 => 'Neve debole', 73 => 'Neve moderata', 75 => 'Neve forte', 77 => 'Granuli di neve', 80 => 'Rovesci deboli', 81 => 'Rovesci moderati', 82 => 'Rovesci violenti',
    85 => 'Rovesci di neve deboli', 86 => 'Rovesci di neve forti', 95 => 'Temporale', 96 => 'Temporale con grandine debole', 99 => 'Temporale con grandine forte'];

/** Scarica il meteo di un giorno per le coordinate: ['tmin','tmax','codice','descr','pioggia','vento','link','ore' => [[ora, temp, pioggia, codice, vento], …]] o ['errore' => …]. */
function str_meteo(float $lat, float $lon, string $data): array
{
    if (!function_exists('curl_init')) return ['errore' => 'estensione curl non disponibile sul server'];
    $giorni = (int)floor((strtotime($data) - strtotime(gmdate('Y-m-d'))) / 86400);
    if ($giorni > 15) return ['errore' => 'data troppo lontana: il meteo si scarica fino a 15 giorni prima'];
    $base = $giorni < -60 ? 'https://archive-api.open-meteo.com/v1/archive' : 'https://api.open-meteo.com/v1/forecast';
    $q = http_build_query(['latitude' => round($lat, 4), 'longitude' => round($lon, 4), 'start_date' => $data, 'end_date' => $data, 'timezone' => 'Europe/Rome',
        'daily' => 'weather_code,temperature_2m_max,temperature_2m_min,precipitation_sum,wind_speed_10m_max', 'hourly' => 'temperature_2m,precipitation,weather_code,wind_speed_10m']);
    $ch = curl_init("$base?$q");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_USERAGENT => 'IgsaFacility/1.0']);
    $raw = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
    if ($raw === false || $code !== 200) {
        $j = json_decode((string)$raw, true);
        return ['errore' => 'servizio meteo non raggiungibile' . ($j['reason'] ?? '' ? ': ' . $j['reason'] : ($err ? ": $err" : " (HTTP $code)"))];
    }
    $j = json_decode($raw, true); $d = $j['daily'] ?? [];
    if (!isset($d['time'][0])) return ['errore' => 'nessun dato meteo per questa data'];
    $cod = isset($d['weather_code'][0]) ? (int)$d['weather_code'][0] : null;
    $ore = [];
    foreach ($j['hourly']['time'] ?? [] as $i => $t) $ore[] = [substr($t, 11, 5), $j['hourly']['temperature_2m'][$i] ?? null, $j['hourly']['precipitation'][$i] ?? null, $j['hourly']['weather_code'][$i] ?? null, $j['hourly']['wind_speed_10m'][$i] ?? null];
    $link = 'https://open-meteo.com/en/docs/historical-weather-api?' . http_build_query(['latitude' => round($lat, 4), 'longitude' => round($lon, 4), 'start_date' => $data, 'end_date' => $data,
        'hourly' => 'temperature_2m,precipitation,weather_code,wind_speed_10m', 'timezone' => 'Europe/Rome']);
    return ['tmin' => $d['temperature_2m_min'][0] ?? null, 'tmax' => $d['temperature_2m_max'][0] ?? null, 'codice' => $cod, 'descr' => METEO_WMO[$cod] ?? ($cod === null ? '' : "codice $cod"),
        'pioggia' => $d['precipitation_sum'][0] ?? null, 'vento' => $d['wind_speed_10m_max'][0] ?? null, 'link' => $link, 'ore' => $ore, 'fonte' => $giorni < -60 ? 'archivio' : 'previsione/analisi'];
}

/** Scheda meteo del giorno come immagine SVG (temperatura e pioggia ora per ora), da conservare tra i documenti della prestazione. */
function str_meteo_svg(array $m, string $titolo): string
{
    $e = fn($s) => htmlspecialchars((string)$s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $W = 720; $H = 300; $x0 = 50; $y0 = 90; $w = 640; $h = 160;
    $T = array_values(array_filter(array_column($m['ore'], 1), fn($v) => $v !== null));
    $tmin = $T ? floor(min($T)) - 1 : 0; $tmax = $T ? ceil(max($T)) + 1 : 1; if ($tmax - $tmin < 4) $tmax = $tmin + 4;
    $P = array_map(fn($v) => (float)$v, array_column($m['ore'], 2)); $pmax = max(1.0, $P ? max($P) : 1.0);
    $n = max(1, count($m['ore']) - 1);
    $pts = []; $bars = '';
    foreach ($m['ore'] as $i => $o) {
        $x = $x0 + $w * $i / $n;
        if ($o[1] !== null) $pts[] = round($x, 1) . ',' . round($y0 + $h - ($o[1] - $tmin) / ($tmax - $tmin) * $h, 1);
        if ((float)$o[2] > 0) { $bh = $h * 0.6 * (float)$o[2] / $pmax; $bars .= '<rect x="' . round($x - 6, 1) . '" y="' . round($y0 + $h - $bh, 1) . '" width="12" height="' . round($bh, 1) . '" fill="#7fb3e6"/>'; }
    }
    $ass = '';
    for ($i = 0; $i <= 24; $i += 3) { $x = $x0 + $w * min($i, $n) / $n; $ass .= '<text x="' . round($x, 1) . '" y="' . ($y0 + $h + 16) . '" font-size="11" text-anchor="middle" fill="#555">' . sprintf('%02d', $i) . '</text>'; }
    foreach ([$tmin, ($tmin + $tmax) / 2, $tmax] as $t) $ass .= '<text x="' . ($x0 - 6) . '" y="' . round($y0 + $h - ($t - $tmin) / ($tmax - $tmin) * $h + 4, 1) . '" font-size="11" text-anchor="end" fill="#555">' . round($t) . '°</text>';
    $f = fn($v, $u) => $v === null ? '—' : str_replace('.', ',', (string)$v) . $u;
    return '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<svg xmlns="http://www.w3.org/2000/svg" width="' . $W . '" height="' . $H . '" viewBox="0 0 ' . $W . ' ' . $H . '" font-family="Arial, sans-serif">'
        . '<rect width="100%" height="100%" fill="#fff" stroke="#ccc"/>'
        . '<text x="20" y="28" font-size="16" font-weight="bold" fill="#123">' . $e($titolo) . '</text>'
        . '<text x="20" y="52" font-size="14" fill="#123">' . $e($m['descr']) . ' · min ' . $f($m['tmin'], '°C') . ' · max ' . $f($m['tmax'], '°C') . ' · pioggia ' . $f($m['pioggia'], ' mm') . ' · vento max ' . $f($m['vento'], ' km/h') . '</text>'
        . '<text x="20" y="72" font-size="11" fill="#777">Fonte: Open-Meteo (' . $e($m['fonte'] ?? '') . ') · scaricato il ' . (new DateTime('now', new DateTimeZone('Europe/Rome')))->format('d/m/Y H:i') . ' · linea: temperatura, barre: pioggia oraria</text>'
        . '<rect x="' . $x0 . '" y="' . $y0 . '" width="' . $w . '" height="' . $h . '" fill="#f7f9fb" stroke="#ddd"/>' . $bars
        . ($pts ? '<polyline points="' . implode(' ', $pts) . '" fill="none" stroke="#d9534f" stroke-width="2"/>' : '') . $ass . '</svg>';
}

/* ---------- costi e ricavi del cantiere ---------- */
/**
 * Costi registrati sul cantiere (nel giorno $data, o in tutto se null): righe dei documenti prestazione valorizzate con i costi orari del mese
 * (dipendenti, mezzi, attrezzature) e con il costo unitario dei documenti per materiali e noleggi.
 */
function str_costi_cantiere(int $kid, ?string $data, ?string $al = null): array
{
    $az = AZ(); $per = $data && $al && $al !== $data;   // periodo (dal $data al $al, nello stesso mese): solo consultazione
    $fd = fn(string $c) => $data ? ($per ? " AND $c BETWEEN ? AND ?" : " AND $c = ?") : '';
    $w = 'p.cantiere_id = ?' . $fd('p.data'); $par = $data ? ($per ? [$kid, $data, $al] : [$kid, $data]) : [$kid];
    $chiaveData = $per ? null : $data;
    $st = db()->prepare("SELECT r.*, p.data, p.id pid, p.anno, p.numero, YEAR(p.data) a, MONTH(p.data) m,
        CONCAT(d.cognome, ' ', d.nome) nominativo, mz.codice mz_cod, mz.descrizione mz_desc, at.codice at_cod, at.descrizione at_desc, ar.codice ar_cod, ar.descrizione ar_desc, f.ragione_sociale forn,
        CASE r.tipo
          WHEN 'personale' THEN (SELECT c2.costo FROM v_costi_orari c2 WHERE c2.azienda_id = p.azienda_id AND c2.genere = 'dipendente' AND c2.ref_id = r.dipendente_id AND c2.anno * 12 + c2.mese <= YEAR(p.data) * 12 + MONTH(p.data) ORDER BY c2.anno DESC, c2.mese DESC LIMIT 1)
          WHEN 'mezzo' THEN COALESCE(mz.costo_orario, co.costo) WHEN 'attrezzatura' THEN COALESCE(at.costo_orario, co.costo) ELSE NULL END tariffa
        FROM v_str_prest_righe r JOIN v_str_prestazioni p ON p.id = r.prestazione_id
        LEFT JOIN v_dipendenti_strade d ON d.id = r.dipendente_id LEFT JOIN mezzi mz ON mz.id = r.mezzo_id LEFT JOIN attrezzature at ON at.id = r.attrezzatura_id
        LEFT JOIN articoli ar ON ar.id = r.articolo_id LEFT JOIN fornitori f ON f.id = r.fornitore_id
        LEFT JOIN v_costi_orari co ON co.azienda_id = p.azienda_id AND co.anno = YEAR(p.data) AND co.mese = MONTH(p.data)
            AND ((r.tipo = 'personale' AND co.genere = 'dipendente' AND co.ref_id = r.dipendente_id) OR (r.tipo = 'mezzo' AND co.genere = 'mezzo' AND co.ref_id = r.mezzo_id) OR (r.tipo = 'attrezzatura' AND co.genere = 'attrezzatura' AND co.ref_id = r.attrezzatura_id))
        WHERE $w ORDER BY p.data, p.id, r.ordine");
    $st->execute($par);
    $sez = ['personale' => [], 'mezzo' => [], 'attrezzatura' => [], 'materiale' => [], 'noleggio' => []]; $mancano = 0;
    // ore del personale scelte dalla control room (per dipendente, giorno e cantiere): sostituiscono quelle dei documenti prestazione
    $sc = db()->prepare('SELECT dipendente_id, data, SUM(ore) ore FROM str_ore_scelte WHERE cantiere_id = ?' . $fd('data') . ' GROUP BY dipendente_id, data'); $sc->execute($par);
    $scelte = []; foreach ($sc as $x) $scelte[$x['dipendente_id'] . '|' . $x['data']] = (float)$x['ore']; $usate = [];
    foreach ($st as $r) {
        $ore = in_array($r['tipo'], ['personale', 'mezzo', 'attrezzatura'], true);
        if ($r['tipo'] === 'personale' && isset($scelte[$r['dipendente_id'] . '|' . $r['data']])) {
            $ks = $r['dipendente_id'] . '|' . $r['data']; $r['quantita'] = isset($usate[$ks]) ? 0 : $scelte[$ks]; $usate[$ks] = 1; $r['scelta'] = 1; }
        if ($ore) {
            $nome = $r['tipo'] === 'personale' ? (string)$r['nominativo'] : ($r['tipo'] === 'mezzo' ? $r['mz_cod'] . ' · ' . $r['mz_desc'] : $r['at_cod'] . ' · ' . $r['at_desc']);
            $k = $r['tipo'] . '|' . ($r['dipendente_id'] ?: ($r['mezzo_id'] ?: $r['attrezzatura_id'])) . '|' . $r['a'] . '-' . $r['m'];
            $t = $r['tariffa'] === null ? null : (float)$r['tariffa']; if ($t === null) $mancano++;
            $x = &$sez[$r['tipo']][$k];
            $x = ($x ?? ['nome' => $nome, 'mese' => sprintf('%02d/%d', $r['m'], $r['a']), 'quantita' => 0.0, 'um' => 'H', 'costoUnitario' => $t, 'importo' => 0.0, 'documenti' => [], 'oreScelte' => 0,
                'chiave' => $chiaveData ? $r['tipo'] . '|' . ($r['dipendente_id'] ?: ($r['mezzo_id'] ?: $r['attrezzatura_id'])) . '|' . $chiaveData : null, 'data' => $chiaveData, 'dettaglio' => []]);
            if (!empty($r['scelta'])) $x['oreScelte'] = 1;
            $x['quantita'] += (float)$r['quantita']; $x['importo'] += $t === null ? 0 : $t * (float)$r['quantita'];
            $dn = sprintf('P%d/%04d', $r['anno'], $r['numero']); $x['documenti'][$dn] = (int)$r['pid'];
            $x['dettaglio'][] = ['data' => $r['data'], 'documento' => $dn, 'id' => (int)$r['pid'], 'quantita' => (float)$r['quantita'], 'importo' => $t === null ? null : round($t * (float)$r['quantita'], 2), 'scelta' => !empty($r['scelta']) ? 1 : 0]; unset($x);
        } else {
            $cu = $r['costo_unitario'] === null ? null : (float)$r['costo_unitario']; if ($cu === null) $mancano++;
            $sez[$r['tipo']][] = ['nome' => $r['ar_cod'] ? $r['ar_cod'] . ' · ' . $r['ar_desc'] . ($r['descrizione'] !== '' ? ' — ' . $r['descrizione'] : '') : $r['descrizione'],
                'origine' => $r['origine'], 'fornitore' => $r['forn'] ?? '', 'documento' => $r['documento'], 'quantita' => (float)$r['quantita'], 'um' => $r['um'], 'costoUnitario' => $cu,
                'importo' => $cu === null ? 0 : round($cu * (float)$r['quantita'], 2), 'documenti' => [sprintf('P%d/%04d', $r['anno'], $r['numero']) => (int)$r['pid']], 'data' => $r['data'], 'chiave' => $per ? null : 'riga|' . $r['id'],
                'dettaglio' => [['data' => $r['data'], 'documento' => sprintf('P%d/%04d', $r['anno'], $r['numero']), 'id' => (int)$r['pid'], 'quantita' => (float)$r['quantita'], 'importo' => $cu === null ? null : round($cu * (float)$r['quantita'], 2), 'scelta' => 0]]];
        }
    }
    // ore scelte di dipendenti che non sono nei documenti prestazione (es. solo timbrature)
    foreach ($scelte as $ks => $q) if (!isset($usate[$ks])) {
        [$dip, $g] = explode('|', $ks); $dip = (int)$dip;
        $n = (string)db()->query("SELECT CONCAT(cognome, ' ', nome) FROM v_dipendenti_strade WHERE id = $dip")->fetchColumn();
        $t = db()->prepare("SELECT costo FROM v_costi_orari WHERE azienda_id = ? AND genere = 'dipendente' AND ref_id = ? AND anno * 12 + mese <= ? ORDER BY anno DESC, mese DESC LIMIT 1");
        $t->execute([$az, $dip, (int)substr($g, 0, 4) * 12 + (int)substr($g, 5, 2)]); $t = $t->fetchColumn(); $t = $t === false ? null : (float)$t; if ($t === null) $mancano++;
        $k = "personale|$dip|" . (int)substr($g, 0, 4) . '-' . (int)substr($g, 5, 2);
        $x = &$sez['personale'][$k]; $x = ($x ?? ['nome' => $n, 'mese' => substr($g, 5, 2) . '/' . substr($g, 0, 4), 'quantita' => 0.0, 'um' => 'H', 'costoUnitario' => $t, 'importo' => 0.0, 'documenti' => [], 'oreScelte' => 1,
            'chiave' => $chiaveData ? "personale|$dip|$chiaveData" : null, 'data' => $chiaveData, 'dettaglio' => []]);
        $x['quantita'] += $q; $x['importo'] += $t === null ? 0 : $t * $q; $x['oreScelte'] = 1;
        $x['dettaglio'][] = ['data' => $g, 'documento' => '', 'id' => 0, 'quantita' => $q, 'importo' => $t === null ? null : round($t * $q, 2), 'scelta' => 1]; unset($x);
    }
    $out = []; $tot = 0.0;
    foreach ($sez as $tp => $L) {
        $L = array_values($L); foreach ($L as &$x) $x['importo'] = round($x['importo'], 2); unset($x);
        $q = array_sum(array_column($L, 'quantita')); $i = round(array_sum(array_column($L, 'importo')), 2); $tot += $i;
        $out[$tp] = ['righe' => $L, 'quantita' => round($q, 3), 'importo' => $i];
    }
    // ricavi: contabilità sulle voci di elenco prezzi (prezzo netto = prezzo × (1 − ribasso))
    $st = db()->prepare('SELECT c.*, v.codice, v.descrizione, v.um FROM str_contabilita c JOIN str_voci v ON v.id = c.voce_id WHERE c.cantiere_id = ?' . $fd('c.data') . ' ORDER BY c.data, c.ordine, c.id');
    $st->execute($par);
    $cont = array_map(function ($c) { $n = round((float)$c['prezzo'] * (1 - (float)$c['ribasso'] / 100), 4);
        return ['id' => (int)$c['id'], 'data' => $c['data'], 'voceId' => (int)$c['voce_id'], 'codice' => $c['codice'], 'descrizione' => $c['descrizione'], 'um' => $c['um'], 'quantita' => (float)$c['quantita'],
            'prezzo' => (float)$c['prezzo'], 'ribasso' => (float)$c['ribasso'], 'netto' => $n, 'importo' => round($n * (float)$c['quantita'], 2), 'note' => $c['note'], 'origine' => $c['origine']]; }, $st->fetchAll());
    $ric = round(array_sum(array_column($cont, 'importo')), 2);
    return ['costi' => $out, 'totaleCosti' => round($tot, 2), 'costiMancanti' => $mancano, 'contabilita' => $cont, 'ricavi' => $ric,
        'margine' => round($ric - $tot, 2), 'marginePerc' => $ric > 0 ? round(($ric - $tot) / $ric * 100, 1) : null];
}
