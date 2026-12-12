<?php
/* ================= parametri generali per divisione (v298) =================
 * Amministrazione › Parametri generali: interruttori e valori delle funzioni che si possono attivare o disattivare, per divisione
 * (impostazione «param_div_<id>», JSON). Senza valore salvato vale il predefinito: le funzioni nuove partono spente.
 * - Timbratura vicino al cantiere: inizio e fine solo entro il raggio dal punto del mezzo integrativo della segnaletica della squadra
 *   (altrimenti punto di lavoro, inizio lavori, inizio del tratto, cantiere). Esclusi i dipendenti che timbrano da luogo fisso.
 *   Senza GPS, con posizione poco precisa o timbratura inviata dopo (senza rete): si registra con la segnalazione.
 * - Soste dei mezzi (control room): fermate fra due viaggi GPS di almeno N minuti, con gli esercizi commerciali entro R metri
 *   (OpenStreetMap: bar, caffè, ristoranti, fast food, pub, supermercati, alimentari, tabacchi, aree di servizio, distributori). Indicazione, non prova.
 */
defined('PREVISTO') or exit;

/** chiave => [etichetta, tipo (bool|int), predefinito, spiegazione, sezione, minimo, massimo] */
const PARAMETRI = [
    'timbra_vicino' => ['Timbratura solo vicino al cantiere', 'bool', 0, 'Inizio e fine si timbrano solo entro il raggio dal punto del mezzo integrativo della segnaletica della squadra (se manca: punto di lavoro, inizio lavori, inizio del tratto, cantiere). Non vale per chi timbra da luogo fisso. Senza GPS, con posizione poco precisa o se la timbratura arriva dopo (senza rete) si registra con la segnalazione all\'ufficio.', 'Timbratura', 0, 1],
    'timbra_raggio' => ['Raggio della timbratura (metri)', 'int', 500, 'Distanza massima dal punto di riferimento.', 'Timbratura', 50, 5000],
    'timbra_precisione' => ['Precisione minima del GPS (metri)', 'int', 100, 'Se il telefono dà una posizione meno precisa di così, non si blocca: si registra con la segnalazione.', 'Timbratura', 10, 1000],
    'ddt_registra_bo' => ['Registrazione del DDT dal back office', 'bool', 0, 'Spento: il magazziniere controlla la merce e registra il DDT. Acceso: il magazziniere mette il visto (controlli ed esito) e il DDT lo registra il back office (documenti in modifica), come nella P05.', 'Ricevimento merce', 0, 1],
    'val_mesi' => ['Periodo valutato (mesi)', 'int', 12, 'La valutazione guarda le consegne e le non conformità degli ultimi mesi.', 'Valutazione dei fornitori', 1, 36],
    'val_min_consegne' => ['Consegne minime per la classe', 'int', 3, 'Con meno consegne nel periodo il fornitore resta «non valutabile».', 'Valutazione dei fornitori', 1, 50],
    'val_peso_nc' => ['Peso delle non conformità', 'int', 40, 'Punti tolti (su 100) se tutte le consegne avessero una NC; in proporzione alle NC per consegna. Le NC «non sussiste» non contano.', 'Valutazione dei fornitori', 0, 100],
    'val_peso_ritardi' => ['Peso dei ritardi di consegna', 'int', 30, 'Punti tolti in proporzione alle consegne arrivate dopo la data prevista dell\'ordine (più la tolleranza).', 'Valutazione dei fornitori', 0, 100],
    'val_tolleranza' => ['Tolleranza sul ritardo (giorni)', 'int', 2, 'Giorni di ritardo sulla data prevista dell\'ordine che non contano.', 'Valutazione dei fornitori', 0, 30],
    'val_peso_tracc' => ['Peso della tracciabilità chiesta', 'int', 30, 'Punti tolti in proporzione alle consegne per cui è stato chiesto il documento di tracciabilità mancante.', 'Valutazione dei fornitori', 0, 100],
    'val_soglia_a' => ['Classe A da (punti)', 'int', 85, 'Punteggio minimo per la classe A.', 'Valutazione dei fornitori', 0, 100],
    'val_soglia_b' => ['Classe B da (punti)', 'int', 70, 'Punteggio minimo per la classe B; sotto è C.', 'Valutazione dei fornitori', 0, 100],
    'soste_attive' => ['Soste dei mezzi nel controllo ore', 'bool', 0, 'Nella control room, per ogni persona: dove si sono fermati i mezzi (dal GPS) e se vicino ci sono esercizi commerciali (OpenStreetMap). È un\'indicazione, non una prova. Prima di attivarla verifica con il consulente del lavoro o il DPO: accordo o autorizzazione (art. 4 Statuto dei lavoratori) e informativa ai lavoratori.', 'Controllo ore', 0, 1],
    'soste_minuti' => ['Durata minima della sosta (minuti)', 'int', 10, 'Una fermata fra due viaggi conta come sosta se dura almeno così.', 'Controllo ore', 1, 240],
    'mag_no_negativo' => ['Nessuna giacenza sotto zero', 'bool', 1, 'Acceso: un documento che porterebbe un magazzino o un furgone sotto zero viene rifiutato (prima si registra il carico o la rettifica). Non vale per gli articoli che non movimentano il magazzino.', 'Magazzino', 0, 1],
    'off_budget_soglia' => ['Scostamento ammesso sul budget ore (%)', 'int', 10, 'Ordine di lavoro: se le ore di una lavorazione superano il budget oltre questa percentuale, per passare a «pronto» serve il motivo.', 'Officina', 0, 100],
    'por_giro_codici' => ['Portali dei fornitori: codici riletti a ogni giro (ogni ora)', 'int', 15, 'Prezzo netto e disponibilità degli articoli abbinati, i più vecchi per primi; 0 = nessun giro automatico (si aggiorna solo dalla richiesta d\'acquisto o dalla ricerca).', 'Acquisti', 0, 60],   // v361
    'off_prova_km' => ['Distanza ammessa per la prova su strada (km)', 'int', 5, 'Mezzi in manutenzione: oltre il raggio dell\'officina ma entro questa distanza il mezzo è considerato in prova su strada (coerente); oltre, «lontano».', 'Officina', 1, 100],   // v358
    'off_gps_ore' => ['Età massima della posizione del localizzatore (ore)', 'int', 24, 'Mezzi in manutenzione: una posizione più vecchia di così rende la posizione «non verificabile».', 'Officina', 1, 720],   // v358
    'off_collaudo_obbligatorio' => ['Collaudo al rientro obbligatorio', 'bool', 1, 'Officina esterna: l\'ordine di lavoro si chiude (mezzo riconsegnato) solo dopo il ritiro e il collaudo con esito positivo.', 'Officina', 0, 1],   // v357
    'off_preventivo_soglia' => ['Scostamento ammesso dal tempario nei preventivi esterni (%)', 'int', 20, 'Officina esterna: le ore offerte per una lavorazione oltre il tempario di questa percentuale sono evidenziate e scritte nella richiesta di autorizzazione ai titolari.', 'Officina', 0, 200],   // v356
    'off_tempario_min' => ['Interventi minimi per usare la media reale', 'int', 3, 'Il budget proposto è l\'ora standard scritta a mano; se manca, la media delle ore vere, solo con almeno questi interventi.', 'Officina', 1, 50],
    'off_raggio' => ['Raggio di tolleranza delle officine (metri)', 'int', 300, 'Valore proposto per le officine nuove: un mezzo entro questa distanza dall\'officina si considera lì. Ogni officina ha poi il suo raggio.', 'Officina', 20, 20000],
    'soste_raggio' => ['Esercizi commerciali entro (metri)', 'int', 200, 'Distanza massima dell\'esercizio dal punto della sosta.', 'Controllo ore', 20, 1000],
];
const SOSTE_TAG = ['amenity' => ['bar' => 'bar', 'cafe' => 'caffè', 'restaurant' => 'ristorante', 'fast_food' => 'fast food', 'pub' => 'pub', 'fuel' => 'distributore'],
    'shop' => ['supermarket' => 'supermercato', 'convenience' => 'alimentari', 'tobacco' => 'tabacchi'], 'highway' => ['services' => 'area di servizio']];

function param_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_soste_poi (id INT AUTO_INCREMENT PRIMARY KEY, lat DECIMAL(9,6) NOT NULL, lon DECIMAL(9,6) NOT NULL, raggio SMALLINT NOT NULL, risultato MEDIUMTEXT NOT NULL,
        letto DATETIME NOT NULL, UNIQUE KEY uk_ssp (lat, lon, raggio)) $T");   // cache delle letture OpenStreetMap (posizione arrotondata a ~10 m)
}
function param_tutti(int $div): array
{
    $v = json_decode(impostazione("param_div_$div", ''), true) ?: []; $o = [];
    foreach (PARAMETRI as $k => $p) $o[$k] = array_key_exists($k, $v) ? $v[$k] : $p[2];
    return $o;
}
function param(int $div, string $k) { return param_tutti($div)[$k] ?? (PARAMETRI[$k][2] ?? null); }
/** Parametro della divisione Strade dell'azienda. */
function param_strade(int $az, string $k) { $d = divisione_di($az, 'strade'); return $d ? param((int)$d, $k) : (PARAMETRI[$k][2] ?? null); }

/** Punto di riferimento per la timbratura vicino al cantiere: [lat, lon, descrizione] o null. */
function param_tb_punto(int $dip, int $kid, string $data): ?array
{
    $st = db()->prepare('SELECT s.* FROM v_str_prog_squadre s JOIN str_prog_membri m ON m.squadra_id = s.id WHERE s.cantiere_id = ? AND s.data = ? AND m.dipendente_id = ? ORDER BY s.id DESC LIMIT 1');
    $st->execute([$kid, $data, $dip]); $s = $st->fetch() ?: [];
    foreach ([['integrativo', 'punto del mezzo integrativo della segnaletica'], ['lavoro', 'punto di lavoro'], ['lavori', 'inizio dei lavori']] as [$p, $n])
        if (isset($s["lat_$p"], $s["lon_$p"]) && $s["lat_$p"] !== null && $s["lon_$p"] !== null) return [(float)$s["lat_$p"], (float)$s["lon_$p"], $n];
    if (($s['latitudine'] ?? null) !== null && ($s['longitudine'] ?? null) !== null) return [(float)$s['latitudine'], (float)$s['longitudine'], 'inizio del tratto della squadra'];
    $k = db()->query("SELECT latitudine, longitudine FROM v_cantieri_strade WHERE id = $kid")->fetch();
    return $k && $k['latitudine'] !== null && $k['longitudine'] !== null ? [(float)$k['latitudine'], (float)$k['longitudine'], 'cantiere'] : null;
}
/** Controllo prima di registrare: errore se fuori raggio (solo con GPS preciso, timbratura in tempo reale, parametro attivo). */
function param_tb_controlla(array $d, ?int $kid, ?float $lat, ?float $lon, ?int $prec, string $quando, bool $differita): void
{
    if (!$kid || (int)$d['timbra_fisso'] || $differita || $lat === null || $lon === null) return;
    $P = param_tutti((int)(divisione_di((int)$d['azienda_id'], 'strade') ?: 0)); if (!(int)$P['timbra_vicino']) return;
    if ($prec !== null && $prec > (int)$P['timbra_precisione']) return;
    $r = param_tb_punto((int)$d['id'], $kid, pr_locale($quando, 'Y-m-d')); if (!$r) return;
    $dist = pr_distanza($lat, $lon, $r[0], $r[1]);
    if ($dist > (int)$P['timbra_raggio']) errore("Sei a $dist m dal {$r[2]}: si timbra solo entro " . (int)$P['timbra_raggio'] . ' m. Avvicinati e riprova.');
}

/** Soste dei mezzi del giorno (fermate fra due viaggi dello stesso mezzo) di almeno N minuti. */
function soste_giorno(array $mezzi, string $data, int $min): array
{
    $mezzi = array_values(array_filter(array_map('intval', $mezzi))); if (!$mezzi) return [];
    $st = db()->prepare('SELECT g.*, m.codice mc FROM str_gps g LEFT JOIN mezzi m ON m.id = g.mezzo_id WHERE g.azienda_id = ? AND g.data = ? AND g.mezzo_id IN (' . implode(',', $mezzi) . ') AND g.inizio IS NOT NULL AND g.fine IS NOT NULL ORDER BY g.mezzo_id, g.inizio');
    $st->execute([AZ(), $data]); $o = []; $prima = [];
    foreach ($st as $g) {
        $m = (int)$g['mezzo_id']; $p = $prima[$m] ?? null; $prima[$m] = $g;
        if (!$p || $p['lat_fine'] === null) continue;
        $dur = (int)round((strtotime("$data {$g['inizio']}") - strtotime("$data {$p['fine']}")) / 60); if ($dur < $min) continue;
        $o[] = ['mezzo' => $g['mc'] ?: $g['targa'], 'dalle' => substr($p['fine'], 0, 5), 'alle' => substr($g['inizio'], 0, 5), 'minuti' => $dur, 'lat' => (float)$p['lat_fine'], 'lon' => (float)$p['lon_fine']];
    }
    usort($o, fn($a, $b) => strcmp($a['dalle'], $b['dalle']));
    return $o;
}
/** Esercizi vicino alle soste (OpenStreetMap, una sola richiesta per i punti non ancora letti; cache per sempre). */
function soste_poi(array &$S, int $r): void
{
    $key = fn($x) => [round($x['lat'], 4), round($x['lon'], 4)];
    $q = db()->prepare('SELECT risultato FROM str_soste_poi WHERE lat = ? AND lon = ? AND raggio = ?'); $manca = [];
    foreach ($S as $i => $x) { [$a, $b] = $key($x); $q->execute([$a, $b, $r]); $v = $q->fetchColumn(); if ($v !== false) $S[$i]['vicino'] = json_decode($v, true); else $manca[$i] = [$a, $b]; }
    if (!$manca) return;
    $parti = []; foreach (array_unique(array_map(fn($p) => "$p[0],$p[1]", $manca)) as $ll) foreach (SOSTE_TAG as $tag => $V) $parti[] = "nwr(around:$r,$ll)[\"$tag\"~\"^(" . implode('|', array_keys($V)) . ')$"];';
    try { $E = sg_overpass('[out:json][timeout:40];(' . implode('', $parti) . ');out center tags;', 45); }
    catch (Throwable $e) { foreach ($manca as $i => $_) $S[$i]['errore'] = 'OpenStreetMap non risponde: riprova più tardi.'; return; }
    $ins = db()->prepare('INSERT INTO str_soste_poi (lat, lon, raggio, risultato, letto) VALUES (?, ?, ?, ?, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE risultato = VALUES(risultato), letto = VALUES(letto)');
    foreach (array_unique(array_map(fn($p) => "$p[0],$p[1]", $manca)) as $ll) {
        [$a, $b] = array_map('floatval', explode(',', $ll)); $L = [];
        foreach ($E as $e) { $la = $e['lat'] ?? $e['center']['lat'] ?? null; $lo = $e['lon'] ?? $e['center']['lon'] ?? null; if ($la === null) continue;
            $dist = pr_distanza($a, $b, (float)$la, (float)$lo); if ($dist > $r) continue; $t = $e['tags'] ?? []; $cat = '';
            foreach (SOSTE_TAG as $tag => $V) if (isset($t[$tag], $V[$t[$tag]])) $cat = $V[$t[$tag]];
            if ($cat === '') continue;
            $L[] = ['nome' => (string)($t['name'] ?? $t['brand'] ?? ''), 'tipo' => $cat, 'metri' => $dist, 'osm' => $e['type'] . '/' . $e['id']]; }
        usort($L, fn($x, $y) => $x['metri'] <=> $y['metri']); $ins->execute([$a, $b, $r, json_encode($L, JSON_UNESCAPED_UNICODE)]);
        foreach ($manca as $i => $p) if ("$p[0],$p[1]" === $ll) $S[$i]['vicino'] = $L;
    }
}

function param_api(string $a): void
{
    switch ($a) {
        case 'param_dati':
        case 'param_salva':
            $me = richiedi_amministratore(); $in = $a === 'param_salva' ? input() : $_GET;
            $d = acc_divisione($me, (int)($in['divisione'] ?? 0)); $div = (int)$d['id'];
            if ($a === 'param_salva') {
                $v = param_tutti($div);
                foreach ((array)($in['valori'] ?? []) as $k => $x) { $p = PARAMETRI[$k] ?? null; if (!$p) continue;
                    if ($p[1] === 'bool') $v[$k] = empty($x) ? 0 : 1;
                    else { $n = (int)$x; if ($n < $p[5] || $n > $p[6]) errore("{$p[0]}: tra {$p[5]} e {$p[6]}."); $v[$k] = $n; } }
                db()->prepare('INSERT INTO impostazioni (chiave, valore) VALUES (?, ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)')->execute(["param_div_$div", json_encode($v)]);
                registra('param_salva', "divisione $div: " . json_encode($v)); json_out(['ok' => true]);
            }
            json_out(['divisione' => ['id' => $div, 'nome' => $d['nome'] ?? ''], 'valori' => param_tutti($div),
                'parametri' => array_map(fn($k, $p) => ['chiave' => $k, 'nome' => $p[0], 'tipo' => $p[1], 'predefinito' => $p[2], 'spiegazione' => $p[3], 'sezione' => $p[4], 'min' => $p[5], 'max' => $p[6]], array_keys(PARAMETRI), PARAMETRI)]);
        case 'cr_soste':   // control room: soste dei mezzi della persona nel giorno, con gli esercizi vicini
            $u = str_richiedi('str_controlroom', 'L'); $az = AZ(); $div = (int)(divisione_di($az, 'strade') ?: 0); $P = param_tutti($div);
            if (!(int)$P['soste_attive']) errore('Le soste dei mezzi non sono attive (Amministrazione › Parametri generali).');
            $data = data_iso($_GET['data'] ?? '', 'data') ?: errore('Indica il giorno.'); $dip = (int)($_GET['dipendente'] ?? 0); della_azienda('dipendenti', $dip, 'Dipendente');
            $st = db()->prepare("SELECT DISTINCT mezzo_id FROM str_gps WHERE azienda_id = ? AND data = ? AND dipendente_id = ? AND mezzo_id IS NOT NULL
                UNION SELECT r.mezzo_id FROM v_str_prest_righe r JOIN v_str_prestazioni p ON p.id = r.prestazione_id WHERE p.data = ? AND r.tipo = 'mezzo' AND (r.operatore_id = ? OR p.caposquadra_id = ?)");
            $st->execute([$az, $data, $dip, $data, $dip, $dip]);
            $S = soste_giorno($st->fetchAll(PDO::FETCH_COLUMN), $data, (int)$P['soste_minuti']); soste_poi($S, (int)$P['soste_raggio']);
            registra('cr_soste', "$data dipendente $dip");
            json_out(['soste' => $S, 'minuti' => (int)$P['soste_minuti'], 'raggio' => (int)$P['soste_raggio']]);
    }
}
