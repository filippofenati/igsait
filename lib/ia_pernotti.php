<?php
/**
 * v238 — Ricerca di dove dormire per le richieste di pernotto (control room, solo gestionale).
 * 1. Soluzioni nostre, senza IA: alloggi aziendali con posti liberi in quelle notti, strutture già usate (fornitori «struttura ricettiva») con il prezzo pagato davvero.
 * 2. Link costruiti dal programma (Booking, Google) con zona, date, persone e camere: lì si vedono i prezzi veri del giorno.
 * 3. «🤖 Cerca altre strutture in zona» (punto IA al_pernotti, ricerca web): restano solo strutture con una pagina trovata davvero, prezzi solo con la pagina da cui vengono,
 *    indirizzo e telefono solo se si leggono nelle pagine citate. Proposte temporanee: non si salvano (resta la chiamata nel registro IA).
 */
if (!defined('PREVISTO')) exit;

const AL_CAMERE = ['singole' => 'Tutte singole', 'doppie' => 'Doppie dove possibile', 'triple' => 'Fino a 3 per camera'];
const AL_RICERCA_BASE = ['kmMax' => 25, 'prezzoMax' => 70, 'parcheggio' => 1, 'tardi' => 1, 'colazione' => 0];

function al_ia_tabelle(PDO $pdo, string $T): void
{
    if (!colonna_esiste('md_teste', 'lat')) $pdo->exec("ALTER TABLE md_teste ADD lat DECIMAL(10,7) NULL AFTER oggetto, ADD lon DECIMAL(10,7) NULL AFTER lat,
        ADD CONSTRAINT ck_mdt_latlon CHECK ((lat IS NULL AND lon IS NULL) OR (lat BETWEEN -90 AND 90 AND lon BETWEEN -180 AND 180))");
}
function al_ricerca_cfg(int $az): array
{
    $c = json_decode(impostazione("al_ricerca_$az", ''), true);
    return array_replace(AL_RICERCA_BASE, array_intersect_key(is_array($c) ? $c : [], AL_RICERCA_BASE));
}
/** Coordinate da usare: quelle scritte nella richiesta, altrimenti quelle del cantiere. */
function al_coord(array $h): ?array
{
    if ($h['lat'] !== null) return [(float)$h['lat'], (float)$h['lon'], 'richiesta'];
    if ($h['cantiere_id']) { $k = db()->query('SELECT COALESCE(lat_lavoro, latitudine) la, COALESCE(lon_lavoro, longitudine) lo FROM v_cantieri_strade WHERE id = ' . (int)$h['cantiere_id'])->fetch();
        if ($k && $k['la'] !== null && $k['lo'] !== null) return [(float)$k['la'], (float)$k['lo'], 'cantiere']; }
    return null;
}
function al_km(?array $c, $lat, $lon): ?float
{
    if (!$c || $lat === null || $lon === null) return null;
    $r = M_PI / 180; $a = sin(($lat - $c[0]) * $r / 2) ** 2 + cos($c[0] * $r) * cos($lat * $r) * sin(($lon - $c[1]) * $r / 2) ** 2;
    return round(6371 * 2 * atan2(sqrt($a), sqrt(1 - $a)), 1);
}
/** Richiesta con persone ancora da prenotare, notti, camere. */
function al_ricerca_base(int $az, array $u, int $id, array $in): array
{
    $t = rpn_tipo($az); $h = db()->query("SELECT * FROM md_teste WHERE id = $id AND tipo_id = {$t['id']} AND azienda_id = $az")->fetch() ?: errore('Richiesta non trovata.', 404);
    $R = rpn_json($id, $u);
    $P = array_values(array_filter($R['persone'], fn($p) => $p['prenotate'] < $p['notti'])); if (!$P) errore('Tutte le notti sono già prenotate.');
    $n = count($P); $pn = array_sum(array_map(fn($p) => $p['notti'] - $p['prenotate'], $P));
    $dal = min(array_column($P, 'dal')); $al = max(array_column($P, 'al')); $notti = al_notti($dal, $al);
    $tipo = isset(AL_CAMERE[$in['camereTipo'] ?? '']) ? $in['camereTipo'] : 'singole';
    $cam = (int)($in['camere'] ?? 0) ?: (int)ceil($n / ['singole' => 1, 'doppie' => 2, 'triple' => 3][$tipo]); $cam = max(1, min($n, $cam));
    $cfg = al_ricerca_cfg($az); foreach (AL_RICERCA_BASE as $k => $v) if (array_key_exists($k, $in)) $cfg[$k] = is_int($v) && $k !== 'prezzoMax' ? (int)$in[$k] : (float)$in[$k];
    return ['h' => $h, 'zona' => (string)$h['oggetto'], 'coord' => al_coord($h), 'dal' => $dal, 'al' => $al, 'notti' => $notti, 'persone' => $n, 'personeNotti' => $pn, 'camereTipo' => $tipo, 'camere' => $cam, 'cfg' => $cfg];
}
/** Link costruiti dal programma: i prezzi veri li mostra il sito, per quelle date. */
function al_link(array $B): array
{
    $q = rawurlencode($B['zona']);
    $bk = 'https://www.booking.com/searchresults.it.html?' . http_build_query(['ss' => $B['zona'], 'checkin' => $B['dal'], 'checkout' => $B['al'], 'group_adults' => $B['persone'], 'no_rooms' => $B['camere'], 'group_children' => 0, 'order' => 'price']
        + ($B['coord'] ? ['latitude' => $B['coord'][0], 'longitude' => $B['coord'][1]] : []));
    $L = [['nome' => 'Booking (ordinato per prezzo, con date, persone e camere)', 'url' => $bk],
        ['nome' => 'Google Hotel', 'url' => 'https://www.google.com/travel/search?q=' . rawurlencode('hotel vicino a ' . $B['zona'])]];
    if ($B['coord']) $L[] = ['nome' => 'Mappa delle strutture intorno al punto', 'url' => 'https://www.google.com/maps/search/hotel/@' . $B['coord'][0] . ',' . $B['coord'][1] . ',13z'];
    else $L[] = ['nome' => 'Mappa delle strutture nella zona', 'url' => 'https://www.google.com/maps/search/' . rawurlencode('hotel ' . $B['zona'])];
    return $L;
}
/** Soluzioni nostre, senza IA. */
function al_soluzioni(int $az, array $B): array
{
    $O = []; $c = $B['coord']; $occ = al_occupazione($az, $B['dal'], $B['al']);
    foreach (db()->query("SELECT * FROM str_alloggi WHERE azienda_id = $az AND attivo = 1") as $a) {
        $max = 0; foreach ($occ[(int)$a['id']]['notti'] ?? [] as $n) $max = max($max, count($n));
        $lib = $a['posti'] === null ? null : max(0, (int)$a['posti'] - $max); if ($lib === 0) continue;
        $km = al_km($c, $a['lat'], $a['lon']); if ($km !== null && $km > $B['cfg']['kmMax'] * 2) continue;
        $O[] = ['tipo' => 'alloggio', 'id' => (int)$a['id'], 'nome' => $a['nome'], 'indirizzo' => trim($a['indirizzo'] . ' ' . $a['comune']), 'km' => $km, 'postiLiberi' => $lib, 'costo' => 0,
            'nota' => ($lib === null ? 'posti non indicati nell\'alloggio' : "$lib posti liberi in tutte le notti") . ($km === null ? ' · coordinate dell\'alloggio mancanti: distanza sconosciuta' : ''), 'mappa' => $a['lat'] !== null ? "https://www.google.com/maps?q={$a['lat']},{$a['lon']}" : ''];
    }
    $tf = al_tipo_fornitore();
    $PZ = [];   // prezzi pagati davvero: media delle ultime 5 righe di prenotazione per struttura
    foreach (db()->query("SELECT h.fornitore_id, r.prezzo, h.data FROM md_righe r JOIN md_teste h ON h.id = r.testa_id JOIN md_tipi t ON t.id = h.tipo_id
        WHERE t.codice = 'PRN' AND h.azienda_id = $az AND h.fornitore_id IS NOT NULL AND h.stato <> 'annullato' AND r.prezzo > 0 ORDER BY h.data DESC, r.id DESC") as $x) {
        $k = (int)$x['fornitore_id']; if (count($PZ[$k]['p'] ?? []) >= 5) continue; $PZ[$k]['p'][] = (float)$x['prezzo']; $PZ[$k]['ud'] ??= $x['data']; }
    if ($tf) foreach (db()->query("SELECT f.* FROM fornitori f WHERE f.azienda_id = $az AND f.attivo = 1 AND EXISTS (SELECT 1 FROM fornitori_tipi x WHERE x.fornitore_id = f.id AND x.tipo_id = " . (int)$tf . ")") as $f) {
        $px = $PZ[(int)$f['id']] ?? null; $f['pm'] = $px ? array_sum($px['p']) / count($px['p']) : null; $f['ud'] = $px['ud'] ?? null;
        $km = al_km($c, $f['lat'], $f['lon']); if ($km !== null && $km > $B['cfg']['kmMax']) continue;
        if ($km === null && $f['pm'] === null) continue;
        $pm = $f['pm'] === null ? null : round((float)$f['pm'], 2);
        $O[] = ['tipo' => 'struttura', 'id' => (int)$f['id'], 'nome' => $f['ragione_sociale'], 'indirizzo' => trim($f['indirizzo'] . ' ' . $f['citta']), 'telefono' => $f['telefono'], 'km' => $km,
            'prezzo' => $pm, 'costo' => $pm === null ? null : round($pm * $B['personeNotti'], 2), 'oltre' => $pm !== null && $pm > $B['cfg']['prezzoMax'] ? 1 : 0,
            'nota' => $pm === null ? 'mai prenotata: prezzo da chiedere' : 'prezzo medio pagato a persona per notte (ultime prenotazioni, IVA esclusa), ultima il ' . date('d/m/Y', strtotime($f['ud'])),
            'mappa' => $f['lat'] !== null ? "https://www.google.com/maps?q={$f['lat']},{$f['lon']}" : 'https://www.google.com/maps/search/' . rawurlencode($f['ragione_sociale'] . ' ' . $f['citta'])];
    }
    usort($O, fn($a, $b) => [$a['km'] === null ? 1 : 0, $a['costo'] === null ? 1 : 0, $a['costo'] ?? 0, $a['km'] ?? 999] <=> [$b['km'] === null ? 1 : 0, $b['costo'] === null ? 1 : 0, $b['costo'] ?? 0, $b['km'] ?? 999]);   // prima quelle con la distanza nota
    return $O;
}
/** Dominio di un indirizzo web (per confrontare il sito proposto con le pagine trovate). */
function al_dominio(string $u): string { return preg_replace('/^www\./', '', strtolower((string)parse_url($u, PHP_URL_HOST))); }
/** IA: altre strutture nella zona, con la ricerca web (pulsante). */
function al_ia_cerca(array $u, int $az, array $B, array $nostre): array
{
    $c = $B['cfg']; $req = array_filter(['parcheggio per furgoni e mezzi da lavoro' => $c['parcheggio'], 'arrivo dopo le 22 o check-in 24 ore (turni notturni)' => $c['tardi'], 'colazione presto (prima delle 6)' => $c['colazione']]);
    $sys = "Aiuti la control room di un'impresa di lavori autostradali a trovare dove far dormire le squadre. Cerca sul web strutture ricettive (hotel, B&B, affittacamere, residence) vicine alla zona indicata, le più economiche, adatte a operai in trasferta.
Rispondi SOLO con JSON: {\"strutture\": [{\"nome\": \"\", \"comune\": \"\", \"indirizzo\": \"\", \"telefono\": \"\", \"sito\": \"url della pagina della struttura che hai trovato\", \"prezzo\": numero o null, \"prezzoPer\": \"camera|persona\", \"prezzoNota\": \"a cosa si riferisce il prezzo (tipo di camera, periodo)\", \"fontePrezzo\": \"url della pagina da cui leggi il prezzo\", \"parcheggio\": \"si|no|non indicato\", \"arrivoTardi\": \"si|no|non indicato\", \"colazionePresto\": \"si|no|non indicato\", \"fonti\": [\"url delle pagine lette\"]}] (al massimo 6), \"note\": \"\"}
Ogni struttura deve venire da pagine che hai trovato davvero: metti i loro indirizzi web in «fonti». Prezzo, indirizzo, telefono e servizi solo se li leggi in quelle pagine; altrimenti null o «non indicato». Non stimare prezzi.";
    $msg = "ZONA: {$B['zona']}" . ($B['coord'] ? "\nCOORDINATE: {$B['coord'][0]}, {$B['coord'][1]}" : '') . "\nDISTANZA MASSIMA: {$c['kmMax']} km\nARRIVO: {$B['dal']}  PARTENZA: {$B['al']} ({$B['notti']} notti)\nPERSONE: {$B['persone']}  CAMERE: {$B['camere']} (" . AL_CAMERE[$B['camereTipo']] . ")\nPREZZO MASSIMO: {$c['prezzoMax']} euro a persona per notte" .
        ($req ? "\nREQUISITI: " . implode('; ', array_keys($req)) : '') . "\nSTRUTTURE CHE CONOSCIAMO GIÀ (non riproporle): " . (implode(', ', array_column(array_filter($nostre, fn($x) => $x['tipo'] === 'struttura'), 'nome')) ?: 'nessuna');
    $r = ia_chiama($u, $az, 'al_pernotti', 'RPN ' . $B['h']['anno'] . '/' . $B['h']['numero'], $sys, [['type' => 'text', 'text' => $msg]], true, 3000);
    $o = ia_json($r['testo']); if (!$o) errore('L\'intelligenza artificiale non ha risposto in modo leggibile: riprova o usa i link.');
    // contro le invenzioni (PR-19): si tiene solo quello che viene da pagine trovate davvero
    $U = array_column($r['fonti'], 'url'); $Dm = array_flip(array_map('al_dominio', $U)); $letto = $r['citati'] . ' ' . implode(' ', array_column($r['fonti'], 'titolo'));
    $S = []; $tolte = 0; $nostriNomi = array_map(fn($x) => mb_strtolower($x['nome']), $nostre);
    foreach ((array)($o['strutture'] ?? []) as $x) {
        $f = array_values(array_filter(array_merge((array)($x['fonti'] ?? []), [(string)($x['sito'] ?? '')]), fn($v) => is_string($v) && $v !== '' && (in_array($v, $U, true) || isset($Dm[al_dominio($v)]))));
        $nome = trim((string)($x['nome'] ?? '')); if (!$f || $nome === '' || in_array(mb_strtolower($nome), $nostriNomi, true)) { $tolte++; continue; }
        $sito = in_array((string)($x['sito'] ?? ''), $f, true) ? (string)$x['sito'] : $f[0];
        $pz = is_numeric($x['prezzo'] ?? null) && in_array((string)($x['fontePrezzo'] ?? ''), $U, true) ? round((float)$x['prezzo'], 2) : null;
        $per = ($x['prezzoPer'] ?? '') === 'persona' ? 'persona' : 'camera';
        $v = fn($k) => in_array($x[$k] ?? '', ['si', 'no'], true) ? $x[$k] : 'non indicato';
        $ind = trim((string)($x['indirizzo'] ?? '')); $tel = trim((string)($x['telefono'] ?? ''));
        if ($ind !== '' && ia_non_nei_dati($ind, $letto, [])) $ind = '';   // indirizzo e telefono solo se si leggono nelle pagine citate
        if ($tel !== '' && ia_non_nei_dati($tel, $letto, [])) $tel = '';
        $S[] = ['nome' => mb_substr($nome, 0, 120), 'comune' => mb_substr((string)($x['comune'] ?? ''), 0, 80), 'indirizzo' => mb_substr($ind, 0, 200), 'telefono' => mb_substr($tel, 0, 40), 'sito' => $sito, 'fonti' => $f,
            'prezzo' => $pz, 'prezzoPer' => $per, 'prezzoNota' => $pz === null ? '' : mb_substr((string)($x['prezzoNota'] ?? ''), 0, 160), 'fontePrezzo' => $pz === null ? '' : (string)$x['fontePrezzo'],
            'costo' => $pz === null ? null : round($pz * ($per === 'persona' ? $B['personeNotti'] : $B['camere'] * $B['notti']), 2), 'oltre' => $pz !== null && ($per === 'persona' ? $pz : $pz * $B['camere'] / $B['persone']) > $c['prezzoMax'] ? 1 : 0,
            'parcheggio' => $v('parcheggio'), 'arrivoTardi' => $v('arrivoTardi'), 'colazionePresto' => $v('colazionePresto'),
            'mappa' => 'https://www.google.com/maps/search/' . rawurlencode($nome . ' ' . ($x['comune'] ?? '')),
            'fornitoreId' => (int)(db()->query('SELECT id FROM fornitori WHERE azienda_id = ' . $az . ' AND attivo = 1 AND ragione_sociale = ' . db()->quote($nome) . ' LIMIT 1')->fetchColumn() ?: 0)];
    }
    usort($S, fn($a, $b) => [$a['costo'] === null ? 1 : 0, $a['costo'] ?? 0] <=> [$b['costo'] === null ? 1 : 0, $b['costo'] ?? 0]);
    $conPrezzo = count(array_filter($S, fn($x) => $x['costo'] !== null));
    return ['strutture' => $S, 'tolte' => $tolte, 'conPrezzo' => $conPrezzo, 'note' => mb_substr((string)($o['note'] ?? ''), 0, 400), 'chiamataId' => (int)$r['uso']['id'], 'costo' => $r['uso']['costo']];
}
function al_ia_api(string $a): void
{
    $az = AZ();
    switch ($a) {
        case 'al_soluzioni':   // senza IA
            $u = str_richiedi('alloggi', 'M'); $B = al_ricerca_base($az, $u, (int)($_GET['id'] ?? 0), $_GET);
            json_out(['soluzioni' => al_soluzioni($az, $B), 'link' => al_link($B), 'ricerca' => ['dal' => $B['dal'], 'al' => $B['al'], 'notti' => $B['notti'], 'persone' => $B['persone'], 'personeNotti' => $B['personeNotti'],
                'camere' => $B['camere'], 'camereTipo' => $B['camereTipo'], 'coord' => $B['coord'], 'cfg' => $B['cfg']], 'camereTipi' => AL_CAMERE]);
        case 'al_ia_cerca':
            $u = str_richiedi('alloggi', 'M'); $in = input(); $B = al_ricerca_base($az, $u, (int)($in['id'] ?? 0), $in);
            json_out(['ok' => true] + al_ia_cerca($u, $az, $B, al_soluzioni($az, $B)));
        case 'al_ricerca_cfg_salva':
            $u = str_richiedi('alloggi', 'M'); $in = input(); $c = [];
            foreach (AL_RICERCA_BASE as $k => $v) $c[$k] = $k === 'prezzoMax' ? max(0, min(1000, (float)($in[$k] ?? $v))) : ($k === 'kmMax' ? max(1, min(200, (int)($in[$k] ?? $v))) : (empty($in[$k]) ? 0 : 1));
            db()->prepare('INSERT INTO impostazioni (chiave, valore) VALUES (?, ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)')->execute(["al_ricerca_$az", json_encode($c)]);
            registra('al_ricerca_cfg', json_encode($c)); json_out(['ok' => true]);
    }
}
