<?php
/**
 * Cantierizzazioni e segnaletica: schemi segnaletici dei clienti (documento con allegato e righe con codice, descrizione, immagine e campi di raggruppamento),
 * anagrafica delle autostrade (aggiornabile da OpenStreetMap), progressive chilometriche (km + hm) su cantieri, programma e prestazione,
 * posizione dell'inizio del cantiere dalla progressiva (cippi chilometrici di OpenStreetMap) e verifica della testata
 * (curve, svincoli, gallerie, corsie di accelerazione/decelerazione, piste di esazione, aree di servizio) con la proposta di allungare inizio e fine.
 * Registro delle aperture dei documenti e delle prese in carico dei capisquadra.
 */
declare(strict_types=1);

/** Campi di raggruppamento delle righe degli schemi (codice => [etichetta, valori]); «condizioni» e «corsie interessate» possono avere più valori. */
const SG_GRUPPI = [
    'tipologia' => ['Tipo di cantiere', ['fisso' => 'Fisso', 'mobile' => 'Mobile', 'generale' => 'Tavola generale']],
    'sede' => ['Sede', ['carreggiata' => 'Carreggiata', 'svincolo' => 'Rami di svincolo e pertinenze', 'stazione' => 'Stazione / piazzale', 'area_servizio' => 'Area di servizio', 'galleria' => 'Galleria']],
    'corsie' => ['Corsie della carreggiata', ['2' => '2 corsie', '3' => '3 corsie', '4' => '4 corsie', '5' => '5 corsie']],
    'chiuse' => ['Corsie interessate', ['emergenza' => 'Emergenza', 'marcia' => 'Marcia', 'centrale' => 'Centrale', 'sorpasso' => 'Sorpasso', 'carreggiata' => 'Intera carreggiata', 'ramo' => 'Ramo di svincolo', 'piazzale' => 'Piazzale', 'pista' => 'Pista di esazione']],
    'intervento' => ['Tipo di intervento', ['chiusura_corsia' => 'Chiusura di corsia', 'chiusura_carreggiata' => 'Chiusura della carreggiata', 'flesso' => 'Flesso', 'deviazione' => 'Deviazione (scambio di carreggiata)',
        'deviazione_parziale' => 'Deviazione parziale', 'entrata' => 'Entrata (svincolo)', 'uscita' => 'Uscita (svincolo)', 'cuspide' => 'Cuspide in uscita', 'limitazione_piazzale' => 'Limitazione del piazzale',
        'veicoli_operativi' => 'Veicoli operativi fermi o in avanzamento', 'lento_movimento' => 'Lento movimento', 'protezione_veicoli' => 'Protezione di veicoli speciali (rapida esecuzione)', 'avanzamento' => 'Cantiere in avanzamento']],
    'durata' => ['Durata dei lavori', ['le7' => 'fino a 7 giorni', 'gt7' => 'oltre 7 giorni']],
    'condizioni' => ['Condizioni particolari', ['emergenza_ridotta' => 'Corsia di emergenza ridotta', 'presegnalamento_destra' => 'Presegnalamento solo in destra', 'prerestringimento' => 'Con prerestringimento',
        'flesso' => 'Con flesso', 'personale_a_terra' => 'Personale a terra', 'protezione_pesante' => 'Veicolo di protezione ≥ 180 q o con assorbitore', 'rapida_esecuzione' => 'Rapida esecuzione',
        'smaltimento_code' => 'Smaltimento code', 'zona_svincolo' => 'In zona di svincolo', 'doppio_senso' => 'Ramo a doppio senso', 'scambio_carreggiata' => 'Scambio di carreggiata',
        'freccia_croce' => 'Impianto freccia/croce all\'imbocco', 'senza_freccia_croce' => 'Senza impianto freccia/croce', 'galleria_le500' => 'Galleria ≤ 500 m', 'galleria_500_2000' => 'Galleria 500–2000 m', 'galleria_gt2000' => 'Galleria > 2000 m']],
];
const SG_CARREGGIATE = ['N' => 'carreggiata Nord', 'S' => 'carreggiata Sud', 'O' => 'carreggiata Ovest', 'E' => 'carreggiata Est', 'entrambe' => 'entrambe le carreggiate',
    'crescente' => 'verso km crescenti', 'decrescente' => 'verso km decrescenti'];   // v211: si sceglie Nord, Sud, Ovest, Est; crescente/decrescente restano per i dati di prima
/** Carreggiate con il nome della direzione: per ogni strada la direzione dei km crescenti (Nord, Sud, Est, Ovest); l'altra carreggiata è l'opposta. */
const SG_DIR = ['N' => 'Nord', 'S' => 'Sud', 'E' => 'Est', 'O' => 'Ovest'];
const SG_DIR_OPP = ['N' => 'S', 'S' => 'N', 'E' => 'O', 'O' => 'E'];
/** Direzione dei km crescenti delle autostrade principali (si corregge in Tabelle → Strade e autostrade). */
const SG_DIR_BASE = ['A1' => 'S', 'A2' => 'S', 'A3' => 'S', 'A4' => 'E', 'A5' => 'N', 'A6' => 'S', 'A7' => 'S', 'A8' => 'N', 'A9' => 'N', 'A10' => 'O', 'A11' => 'O', 'A12' => 'S', 'A13' => 'N', 'A14' => 'S', 'A15' => 'S',
    'A16' => 'E', 'A18' => 'S', 'A19' => 'E', 'A20' => 'O', 'A21' => 'E', 'A22' => 'S', 'A23' => 'N', 'A24' => 'E', 'A25' => 'E', 'A26' => 'N', 'A27' => 'N', 'A30' => 'S', 'A31' => 'N', 'A32' => 'O', 'A33' => 'S', 'A35' => 'O'];
/** Nome della carreggiata: «carreggiata Sud» se si conosce la direzione dei km crescenti della strada, altrimenti «verso km crescenti/decrescenti». */
function sg_carr_nome(?string $dir, string $carr): string
{
    if (isset(SG_DIR[$carr])) return 'carreggiata ' . SG_DIR[$carr];
    if (($carr === 'crescente' || $carr === 'decrescente') && $dir && isset(SG_DIR[$dir])) return 'carreggiata ' . SG_DIR[$carr === 'crescente' ? $dir : SG_DIR_OPP[$dir]];
    return SG_CARREGGIATE[$carr] ?? $carr;
}
/**
 * v211: verso dei km (crescente o decrescente) di ogni carreggiata Nord, Sud, Ovest, Est della strada.
 * Asse della strada (direzione dei km crescenti): stessa direzione = crescente, opposta = decrescente.
 * Direzione di traverso (es. Est su una strada Nord-Sud): dal primo all'ultimo cippo, se la strada si sposta abbastanza in quel senso; altrimenti '' (non si sa).
 */
function sg_versi_calcola(string $dir, ?array $v): array
{
    $U = ['N' => [1, 0], 'S' => [-1, 0], 'E' => [0, 1], 'O' => [0, -1]]; $o = [];
    foreach ($U as $c => [$y, $x]) {
        if ($dir !== '' && $c === $dir) { $o[$c] = 'crescente'; continue; }
        if ($dir !== '' && $c === SG_DIR_OPP[$dir]) { $o[$c] = 'decrescente'; continue; }
        $o[$c] = '';
        if ($v) { $n = hypot($v[0], $v[1]); $p = $n > 0 ? ($v[0] * $y + $v[1] * $x) / $n : 0; if (abs($p) >= 0.25) $o[$c] = $p > 0 ? 'crescente' : 'decrescente'; }
    }
    return $o;
}
/** Spostamento dal primo all'ultimo cippo di ogni strada: [dLat, dLon corretta] (solo con almeno due cippi). */
function sg_vettori(?int $aid = null): array
{
    $o = []; if (!tabella_esiste('str_autostrade_cippi')) return $o;
    $w = $aid ? "WHERE c.autostrada_id = $aid" : '';
    foreach (db()->query("SELECT c.autostrada_id a, c.lat, c.lon, c.km FROM str_autostrade_cippi c JOIN (SELECT autostrada_id, MIN(km) k1, MAX(km) k2 FROM str_autostrade_cippi GROUP BY autostrada_id HAVING COUNT(*) > 1) m
        ON m.autostrada_id = c.autostrada_id AND c.km IN (m.k1, m.k2) " . ($aid ? "AND c.autostrada_id = $aid" : '') . ' ORDER BY c.autostrada_id, c.km') as $r) $o[(int)$r['a']][] = [(float)$r['lat'], (float)$r['lon']];
    $V = []; foreach ($o as $a => $P) if (count($P) >= 2) { $A = $P[0]; $B = $P[count($P) - 1]; $V[$a] = [$B[0] - $A[0], ($B[1] - $A[1]) * cos(deg2rad($A[0]))]; }
    return $V;
}
/** Verso dei km della carreggiata della strada: crescente, decrescente o '' (entrambe, non indicata o non determinabile). */
function sg_verso(int $aid, string $carr): string
{
    if ($carr === 'crescente' || $carr === 'decrescente') return $carr;
    if (!isset(SG_DIR[$carr]) || !$aid) return '';
    static $c = [];
    return ($c[$aid] ??= sg_versi_calcola(sg_dir_strada($aid), sg_vettori($aid)[$aid] ?? null))[$carr];
}
/** Verso richiesto (posizionamento, verifica della testata): errore chiaro se la carreggiata manca o non si sa a che verso dei km corrisponde. */
function sg_verso_richiesto(int $aid, string $carr, string $perche = ''): string
{
    $v = sg_verso($aid, $carr); if ($v !== '') return $v;
    if (isset(SG_DIR[$carr])) { $d = sg_dir_strada($aid); $cod = (string)db()->query("SELECT codice FROM str_autostrade WHERE id = $aid")->fetchColumn();
        errore("Sulla $cod non so se la carreggiata " . SG_DIR[$carr] . ' va verso i km crescenti o decrescenti' . ($d ? ' (i km crescono verso ' . SG_DIR[$d] . ': scegli ' . SG_DIR[$d] . ' o ' . SG_DIR[SG_DIR_OPP[$d]] . ')' : ' (indica la direzione dei km crescenti in Tabelle → Strade e autostrade)') . '.'); }
    errore('Indica la carreggiata (Nord, Sud, Ovest o Est)' . ($perche !== '' ? ": $perche" : '') . '.');
}
function sg_dir_strada(int $aid): string { return $aid ? (string)db()->query("SELECT dir_crescente FROM str_autostrade WHERE id = $aid")->fetchColumn() : ''; }
/** Direzione dei km crescenti dai cippi: dal primo all'ultimo, la componente prevalente (latitudine → Nord/Sud, longitudine → Est/Ovest). */
function sg_dir_da_cippi(int $aid): string
{
    $q = db()->query("SELECT lat, lon FROM str_autostrade_cippi WHERE autostrada_id = $aid ORDER BY km"); $P = $q->fetchAll(); if (count($P) < 2) return '';
    $a = $P[0]; $b = $P[count($P) - 1]; $dy = (float)$b['lat'] - (float)$a['lat']; $dx = ((float)$b['lon'] - (float)$a['lon']) * cos(deg2rad((float)$a['lat']));
    return abs($dy) >= abs($dx) ? ($dy >= 0 ? 'N' : 'S') : ($dx >= 0 ? 'E' : 'O');
}
/** v110: direzione dei km crescenti di ogni strada (dalla tabella delle autostrade principali, altrimenti dai cippi). */
function sg_dir_tabelle(PDO $pdo, string $T): void
{
    if (!colonna_esiste('str_autostrade', 'dir_crescente')) $pdo->exec("ALTER TABLE str_autostrade ADD dir_crescente CHAR(1) NOT NULL DEFAULT '' AFTER km_fine");
    $up = $pdo->prepare("UPDATE str_autostrade SET dir_crescente = ? WHERE id = ? AND dir_crescente = ''");
    foreach ($pdo->query('SELECT id, codice FROM str_autostrade')->fetchAll() as $a) { $d = SG_DIR_BASE[strtoupper($a['codice'])] ?? sg_dir_da_cippi((int)$a['id']); if ($d) $up->execute([$d, $a['id']]); }
}
/** Parametri della verifica della testata (metri; raggio di curva minimo). */
const SG_PARAMETRI = ['presegnalamento' => 1000, 'testata' => 150, 'fine' => 300, 'margine' => 150, 'raggio' => 600, 'massimo' => 3000,
    'fine_cantiere' => 50, 'testata_lavoro' => 200, 'lavori' => 800, 'rientro' => 1000, 'integrativo' => 200, 'ostacolo' => 400, 'cartelli' => 150,
    'integrativo_emergenza' => 50, 'tolleranza' => 60, 'interdistanza' => 100, 'arrotondamento' => 10,
    'limite_strada' => 130, 'limite_primo' => 10, 'limite_passo' => 20, 'limite_minimo' => 40, 'pmv' => 30, 'piazzola' => 20, 'zebratura' => 150,
    'evita_galleria' => 1, 'evita_ponte' => 1, 'evita_accelerazione' => 1, 'evita_decelerazione' => 1, 'evita_svincolo' => 1, 'evita_servizio' => 1, 'evita_parcheggio' => 1,
    'giorni_coni' => 2, 'giorni_lunghi' => 7, 'cavalletti' => 500, 'franco' => 150];
/** Parametri modificabili della verifica (Tabelle → Autostrade): etichetta, minimo, massimo (metri). */
const SG_PARAMETRI_DEF = [
    'presegnalamento' => ['Zona di presegnalamento prima della testata (m)', 100, 5000],
    'testata' => ['Zona della testata dopo l\'inizio (m)', 0, 1000],
    'fine' => ['Zona di rientro dopo la fine del cantiere (m)', 0, 3000],
    'margine' => ['Margine di sicurezza oltre l\'elemento critico (m)', 0, 1000],
    'raggio' => ['Raggio minimo di curva: sotto è una curva stretta (m)', 100, 3000],
    'massimo' => ['Spostamento massimo proposto per l\'inizio del cantiere (m)', 200, 20000],
    'fine_cantiere' => ['Fine del cantiere: metri dopo il punto di lavoro', 0, 2000],
    'testata_lavoro' => ['Ultima freccia della testata: metri prima del punto di lavoro', 0, 2000],
    'lavori' => ['Cartello «lavori in corso»: metri prima della testata se lo schema non lo indica', 100, 5000],
    'rientro' => ['Cartello «favorire il rientro»: metri prima del «lavori in corso»', 100, 5000],
    'integrativo' => ['Mezzo integrativo: metri prima del «favorire il rientro»', 0, 3000],
    'ostacolo' => ['Ostacolo (curva, dosso, galleria, svincolo…) a meno di questi metri prima della testata: anticipare l\'inizio del cantiere', 0, 3000],
    'cartelli' => ['Cartello a meno di questi metri da un ostacolo: segnalare', 0, 1000],
    'integrativo_emergenza' => ['Mezzo integrativo con la sola corsia di emergenza chiusa: metri prima del «lavori» (DdS 4/2025)', 0, 500],
    'tolleranza' => ['Cartelli: spostamento massimo proposto per evitare un ostacolo (m)', 0, 500],
    'interdistanza' => ['Cartelli: distanza minima tra due cartelli di presegnalamento (m)', 30, 500],
    'arrotondamento' => ['Cartelli: arrotondamento dei km (m)', 1, 100],
    'limite_strada' => ['Cartelli: limite di velocità della strada se l\'autostrada non lo indica (km/h)', 50, 150],
    'limite_primo' => ['Cartelli: primo limite proposto, km/h sotto il limite della strada', 0, 50],
    'limite_passo' => ['Cartelli: riduzione tra un limite proposto e il successivo (km/h)', 5, 50],
    'limite_minimo' => ['Cartelli: limite più basso proposto (km/h)', 20, 130],
    'pmv' => ['Cartelli: distanza minima da un pannello a messaggio variabile (m)', 0, 300],
    'piazzola' => ['Cartelli: tolleranza per considerare un cartello in piazzola (m)', 0, 200],
    'zebratura' => ['Cartelli: lunghezza utile della zebratura alla cuspide (m)', 0, 500],
    'evita_galleria' => ['Cartelli: evitare le gallerie (1 sì, 0 no)', 0, 1],
    'evita_ponte' => ['Cartelli: evitare ponti e viadotti (1 sì, 0 no)', 0, 1],
    'evita_accelerazione' => ['Cartelli: evitare le corsie di accelerazione (1 sì, 0 no)', 0, 1],
    'evita_decelerazione' => ['Cartelli: evitare le corsie di decelerazione (1 sì, 0 no)', 0, 1],
    'evita_svincolo' => ['Cartelli: evitare gli svincoli (1 sì, 0 no)', 0, 1],
    'evita_servizio' => ['Cartelli: evitare le aree di servizio (1 sì, 0 no)', 0, 1],
    'evita_parcheggio' => ['Cartelli: evitare le aree di parcheggio (1 sì, 0 no)', 0, 1],
    'giorni_coni' => ['Misure: oltre questi giorni delineatori al posto dei coni, radar e «lavori a 3 km»', 1, 30],
    'giorni_lunghi' => ['Misure: oltre questi giorni segnaletica orizzontale gialla e dispositivi fotovoltaici', 1, 60],
    'cavalletti' => ['Misure: cavalletto ripetuto ogni (m)', 100, 2000],
    'franco' => ['Misure: zona di lavoro ad almeno questi metri dalla fine del raccordo', 0, 500],
];
/** Punti del cantiere nel verso di marcia: etichetta, colonne km, latitudine, longitudine. Testata e fine usano le colonne del tratto (inizio e fine). */
const GEO_PUNTI = [
    'integrativo' => ['Mezzo integrativo', 'pkm_integrativo', 'lat_integrativo', 'lon_integrativo'],
    'rientro' => ['Cartello «favorire il rientro»', 'pkm_rientro', 'lat_rientro', 'lon_rientro'],
    'lavori' => ['Cartello «lavori in corso»', 'pkm_lavori', 'lat_lavori', 'lon_lavori'],
    'testata' => ['Ultima freccia della testata (inizio del cantiere)', 'pkm_da', 'latitudine', 'longitudine'],
    'lavoro' => ['Punto di lavoro', 'pkm_lavoro', 'lat_lavoro', 'lon_lavoro'],
    'fine' => ['Fine del cantiere', 'pkm_a', 'latitudine_fine', 'longitudine_fine'],
];
/** Colonne di posizione copiate dal cantiere alla programmazione e al documento prestazione. */
function geo_colonne(): array
{
    $c = ['autostrada_id', 'carreggiata', 'corsia'];
    foreach (GEO_PUNTI as [, $k, $la, $lo]) array_push($c, $k, $la, $lo);
    return $c;
}
/** Testo della progressiva (13+050). */
function km_testo($k): string { if ($k === null || $k === '') return ''; $k = (float)$k; $i = (int)floor($k + 1e-9); return sprintf('%d+%03d', $i, (int)round(($k - $i) * 1000)); }
/** Parametri della verifica dell'azienda (impostazione sg_parametri_<azienda>, altrimenti i valori di base). */
function sg_parametri(int $az): array
{
    $j = json_decode(impostazione('sg_parametri_' . $az, ''), true) ?: []; $o = SG_PARAMETRI;
    foreach (SG_PARAMETRI_DEF as $k => [, $min, $max]) if (isset($j[$k]) && is_numeric($j[$k])) $o[$k] = max($min, min($max, (int)$j[$k]));
    return $o;
}
const SG_TIPI_EL = ['curva' => 'una curva stretta', 'svincolo' => 'uno svincolo', 'rampa' => 'una corsia di accelerazione/decelerazione', 'galleria' => 'una galleria', 'esazione' => 'una pista di esazione', 'servizio' => 'un\'area di servizio'];
const SG_OVERPASS = ['https://maps.mail.ru/osm/tools/overpass/api/interpreter', 'https://overpass-api.de/api/interpreter', 'https://overpass.private.coffee/api/interpreter'];
/** Autostrade e raccordi italiani di partenza (si aggiornano da OpenStreetMap con «Aggiorna da internet»). */
const SG_AUTOSTRADE = [
    ['A1', 'Milano – Napoli (Autostrada del Sole)'], ['A1dir', 'Diramazioni di Roma (A1)'], ['A2', 'Salerno – Reggio Calabria (Autostrada del Mediterraneo)'], ['A3', 'Napoli – Salerno'],
    ['A4', 'Torino – Trieste'], ['A5', 'Torino – Aosta – Monte Bianco'], ['A6', 'Torino – Savona'], ['A7', 'Milano – Genova'], ['A8', 'Milano – Varese'], ['A9', 'Lainate – Como – Chiasso'],
    ['A10', 'Genova – Ventimiglia'], ['A11', 'Firenze – Pisa'], ['A12', 'Genova – Roma'], ['A13', 'Bologna – Padova'], ['A14', 'Bologna – Taranto (Adriatica)'], ['A14dir', 'Diramazione per Ravenna'],
    ['A15', 'Parma – La Spezia'], ['A16', 'Napoli – Canosa'], ['A18', 'Messina – Catania / Siracusa – Gela'], ['A19', 'Palermo – Catania'], ['A20', 'Messina – Palermo'], ['A21', 'Torino – Piacenza – Brescia'],
    ['A22', 'Brennero – Modena'], ['A23', 'Palmanova – Tarvisio'], ['A24', 'Roma – Teramo'], ['A25', 'Torano – Pescara'], ['A26', 'Genova Voltri – Gravellona Toce'], ['A27', 'Venezia – Belluno'],
    ['A28', 'Portogruaro – Conegliano'], ['A29', 'Palermo – Mazara del Vallo'], ['A30', 'Caserta – Salerno'], ['A31', 'Valdastico'], ['A32', 'Torino – Bardonecchia'], ['A33', 'Asti – Cuneo'],
    ['A34', 'Villesse – Gorizia'], ['A35', 'Brescia – Bergamo – Milano (BreBeMi)'], ['A36', 'Pedemontana Lombarda'], ['A50', 'Tangenziale Ovest di Milano'], ['A51', 'Tangenziale Est di Milano'],
    ['A52', 'Tangenziale Nord di Milano'], ['A53', 'Raccordo Bereguardo – Pavia'], ['A54', 'Tangenziale di Pavia'], ['A55', 'Tangenziale di Torino'], ['A56', 'Tangenziale di Napoli'], ['A57', 'Tangenziale di Mestre'],
    ['A58', 'Tangenziale Est Esterna di Milano (TEEM)'], ['A59', 'Tangenziale di Como'], ['A60', 'Tangenziale di Varese'], ['A90', 'Grande Raccordo Anulare di Roma'], ['A91', 'Roma – Aeroporto di Fiumicino'],
    ['E45', 'Strada europea E45 (SS 3 bis Tiberina, Orte – Ravenna)'], ['E55', 'Strada europea E55 (SS 309 Romea)'],
];
/** Azioni del registro della presa in carico. */
const SG_AZIONI_LOG = ['siv' => 'Richiesta di apertura SIV', 'allegato' => 'Apertura documento', 'schema' => 'Apertura schema segnaletico', 'foglio' => 'Apertura del foglio della segnaletica (app)', 'presa' => 'Presa in carico', 'rifiuto' => 'Presa in carico non consentita'];

function sg_tabelle_crea(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_autostrade (id INT AUTO_INCREMENT PRIMARY KEY, codice VARCHAR(12) NOT NULL, nome VARCHAR(200) NOT NULL DEFAULT '', gestore VARCHAR(150) NOT NULL DEFAULT '',
        km_inizio DECIMAL(8,3) NULL, km_fine DECIMAL(8,3) NULL, osm_id BIGINT NULL, cippi_n INT NOT NULL DEFAULT 0, cippi_il DATETIME NULL, cippi_esito VARCHAR(255) NOT NULL DEFAULT '', attivo TINYINT(1) NOT NULL DEFAULT 1,
        aggiornato DATETIME NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '', UNIQUE KEY u_aut (codice)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_autostrade_cippi (id INT AUTO_INCREMENT PRIMARY KEY, autostrada_id INT NOT NULL, km DECIMAL(8,3) NOT NULL, lat DECIMAL(10,7) NOT NULL, lon DECIMAL(10,7) NOT NULL,
        KEY k_cip (autostrada_id, km), CONSTRAINT fk_cip_aut FOREIGN KEY (autostrada_id) REFERENCES str_autostrade(id) ON DELETE CASCADE) $T");
    $geo = fn(string $t, string $dopo) => colonna_esiste($t, 'autostrada_id') ? null : $pdo->exec("ALTER TABLE $t ADD autostrada_id INT NULL AFTER $dopo, ADD carreggiata VARCHAR(12) NOT NULL DEFAULT '' AFTER autostrada_id,
        ADD pkm_da DECIMAL(8,3) NULL AFTER carreggiata, ADD pkm_a DECIMAL(8,3) NULL AFTER pkm_da, ADD CONSTRAINT fk_{$t}_aut FOREIGN KEY (autostrada_id) REFERENCES str_autostrade(id) ON DELETE SET NULL");
    if (tabella_esiste('str_cantieri')) $geo('str_cantieri', 'longitudine'); $geo('str_prestazioni', 'descrizione'); $geo('str_prog_squadre', 'cantiere_id');
    if (!colonna_esiste('str_prog_squadre', 'inizio_data')) $pdo->exec("ALTER TABLE str_prog_squadre ADD inizio_data DATE NULL AFTER data, ADD inizio_ora TIME NULL AFTER inizio_data,
        ADD latitudine DECIMAL(10,7) NULL AFTER pkm_a, ADD longitudine DECIMAL(10,7) NULL AFTER latitudine, ADD verifica MEDIUMTEXT NULL, ADD verifica_il DATETIME NULL");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_segn_doc (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, cliente_id INT NULL, titolo VARCHAR(200) NOT NULL, codice VARCHAR(80) NOT NULL DEFAULT '',
        revisione VARCHAR(40) NOT NULL DEFAULT '', data_doc DATE NULL, note TEXT NULL, attivo TINYINT(1) NOT NULL DEFAULT 1, creato DATETIME NOT NULL, creato_da VARCHAR(60) NOT NULL DEFAULT '',
        aggiornato DATETIME NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '', KEY k_sgd (azienda_id, cliente_id),
        CONSTRAINT fk_sgd_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_sgd_cli FOREIGN KEY (cliente_id) REFERENCES clienti(id) ON DELETE SET NULL) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_segn_righe (id INT AUTO_INCREMENT PRIMARY KEY, doc_id INT NOT NULL, codice VARCHAR(30) NOT NULL, descrizione VARCHAR(600) NOT NULL DEFAULT '', pagina SMALLINT NULL,
        tipologia VARCHAR(20) NOT NULL DEFAULT '', sede VARCHAR(20) NOT NULL DEFAULT '', corsie TINYINT NULL, chiuse VARCHAR(120) NOT NULL DEFAULT '', intervento VARCHAR(30) NOT NULL DEFAULT '',
        durata VARCHAR(6) NOT NULL DEFAULT '', condizioni VARCHAR(400) NOT NULL DEFAULT '', gruppo VARCHAR(100) NOT NULL DEFAULT '', note TEXT NULL, ordine INT NOT NULL DEFAULT 0, attivo TINYINT(1) NOT NULL DEFAULT 1,
        KEY k_sgr (doc_id, ordine), CONSTRAINT fk_sgr_doc FOREIGN KEY (doc_id) REFERENCES str_segn_doc(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_prog_segn (squadra_id INT NOT NULL, riga_id INT NOT NULL, ordine SMALLINT NOT NULL DEFAULT 0, scelto_da VARCHAR(60) NOT NULL DEFAULT '', scelto_il DATETIME NULL,
        PRIMARY KEY (squadra_id, riga_id), CONSTRAINT fk_sgp_sq FOREIGN KEY (squadra_id) REFERENCES str_prog_squadre(id) ON DELETE CASCADE, CONSTRAINT fk_sgp_r FOREIGN KEY (riga_id) REFERENCES str_segn_righe(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_prog_log (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, squadra_id INT NULL, dipendente_id INT NULL, utente VARCHAR(60) NOT NULL DEFAULT '',
        azione VARCHAR(12) NOT NULL, oggetto VARCHAR(255) NOT NULL DEFAULT '', ref_id INT NULL, quando DATETIME NOT NULL, ip VARCHAR(45) NOT NULL DEFAULT '', dispositivo VARCHAR(255) NOT NULL DEFAULT '',
        KEY k_plog (azienda_id, quando), KEY k_plog_sq (squadra_id, utente),
        CONSTRAINT fk_plog_sq FOREIGN KEY (squadra_id) REFERENCES str_prog_squadre(id) ON DELETE SET NULL, CONSTRAINT fk_plog_dip FOREIGN KEY (dipendente_id) REFERENCES str_dipendenti(id) ON DELETE SET NULL) $T");
    $ins = $pdo->prepare('INSERT IGNORE INTO str_autostrade (codice, nome, aggiornato, aggiornato_da) VALUES (?, ?, UTC_TIMESTAMP(), ?)');
    foreach (SG_AUTOSTRADE as [$c, $n]) $ins->execute([$c, $n, 'aggiornamento']);
}

/* ---------------- progressive chilometriche ---------------- */
/** Progressiva in km (decimale) da km + hm o da «123+400» / «123,4». */
function sg_pkm($v, string $nome): ?float
{
    if ($v === null || $v === '') return null;
    if (is_array($v)) { $km = trim((string)($v['km'] ?? '')); $hm = trim((string)($v['hm'] ?? ''));
        if ($km === '' && $hm === '') return null; if (!ctype_digit($km) || ($hm !== '' && !ctype_digit($hm)) || (int)$hm > 9) errore("$nome: indica i km (intero) e gli hm (da 0 a 9).");
        return round((int)$km + (int)$hm / 10, 3); }
    $s = str_replace(' ', '', (string)$v);
    if (preg_match('/^(\d{1,4})\+(\d{1,3})$/', $s, $m)) return round((int)$m[1] + (int)str_pad($m[2], 3, '0', STR_PAD_LEFT) / 1000, 3);
    $s = str_replace(',', '.', $s); if (!is_numeric($s) || (float)$s < 0 || (float)$s > 9999) errore(str_ends_with($nome, '.') ? $nome : "$nome non valida."); return round((float)$s, 3);
}
function sg_pkm_testo(?float $k): string { if ($k === null) return ''; $m = (int)round($k * 1000); return 'km ' . intdiv($m, 1000) . '+' . str_pad((string)($m % 1000), 3, '0', STR_PAD_LEFT); }
/** Campi di posizione (autostrada, carreggiata, da/a) letti dalla richiesta. */
function sg_geo_input(array $in): array
{
    $aut = (int)($in['autostradaId'] ?? 0) ?: null;
    if ($aut && !db()->query("SELECT 1 FROM str_autostrade WHERE id = $aut")->fetchColumn()) errore('Autostrada non valida.');
    $car = (string)($in['carreggiata'] ?? ''); if ($car !== '' && !isset(SG_CARREGGIATE[$car])) errore('Carreggiata non valida.');
    $da = sg_pkm($in['pkmDa'] ?? null, 'Progressiva di inizio'); $a = sg_pkm($in['pkmA'] ?? null, 'Progressiva di fine');
    if (($da !== null || $a !== null) && !$aut) errore('Indica l\'autostrada delle progressive.');
    $r = ['autostrada_id' => $aut, 'carreggiata' => $car];
    if (array_key_exists('pkmDa', $in)) $r['pkm_da'] = $da; if (array_key_exists('pkmA', $in)) $r['pkm_a'] = $a;
    if (array_key_exists('corsia', $in)) { $co = (string)$in['corsia']; if ($co !== '' && !isset(SG_GRUPPI['chiuse'][1][$co])) errore('Corsia interessata non valida.'); $r['corsia'] = $co; }
    // punti del cantiere: {lavoro: {km: "13+200", coord: "44.53, 11.34"}, …}; si scrivono solo quelli indicati
    foreach ((array)($in['punti'] ?? []) as $p => $v) { if (!isset(GEO_PUNTI[$p])) continue; [$nome, $ck, $cla, $clo] = GEO_PUNTI[$p]; $v = (array)$v;
        if (array_key_exists('km', $v)) { $r[$ck] = sg_pkm(is_string($v['km']) ? trim($v['km']) : $v['km'], "$nome: km non validi, scrivili come 13+050."); if ($r[$ck] !== null && !$aut) errore('Indica l\'autostrada delle progressive.'); }
        if (array_key_exists('coord', $v)) [$r[$cla], $r[$clo]] = geo_coord_leggi((string)$v['coord'], mb_strtolower($nome)); }
    // coordinate di inizio e fine del tratto («lat, long» come si copiano da una mappa)
    foreach (['coordInizio' => ['latitudine', 'longitudine', 'inizio'], 'coordFine' => ['latitudine_fine', 'longitudine_fine', 'fine']] as $k => [$cla, $clo, $n]) if (array_key_exists($k, $in)) {
        $t = trim(str_replace(';', ',', (string)$in[$k]));
        if ($t === '') { $r[$cla] = null; $r[$clo] = null; continue; }
        [$r[$cla], $r[$clo]] = geo_coord_leggi($t, $n);
    }
    return $r;
}
/** «lat, long» → [lat, lon] (vuoto → [null, null]). */
function geo_coord_leggi(string $t, string $n): array
{
    $t = trim(str_replace(';', ',', $t)); if ($t === '') return [null, null];
    if (!preg_match('/^(-?\d{1,2}(?:\.\d+)?)\s*[,\s]\s*(-?\d{1,3}(?:\.\d+)?)$/', $t, $m) || abs((float)$m[1]) > 90 || abs((float)$m[2]) > 180) errore("Coordinate di $n non valide: scrivi «latitudine, longitudine» (es. 44.53037, 11.34190).");
    return [round((float)$m[1], 7), round((float)$m[2], 7)];
}
/** Punti del cantiere per l'interfaccia: {lavoro: {km: "13+200", kmN: 13.2, coord: "…"}, …}. */
function geo_punti_json(array $r): array
{
    $o = [];
    foreach (GEO_PUNTI as $p => [, $ck, $cla, $clo]) $o[$p] = ['km' => km_testo($r[$ck] ?? null), 'kmN' => isset($r[$ck]) && $r[$ck] !== null ? (float)$r[$ck] : null, 'coord' => geo_coord_testo($r[$cla] ?? null, $r[$clo] ?? null)];
    return $o;
}
/** Distanza (m) di un punto dal tratto tra due punti (o dal punto, se ce n'è uno solo). */
function geo_dist_tratto(float $la, float $lo, float $la1, float $lo1, ?float $la2, ?float $lo2): float
{
    $kx = 111320 * cos(deg2rad($la)); $ky = 110540;
    $px = ($lo - $lo1) * $kx; $py = ($la - $la1) * $ky;
    if ($la2 === null || $lo2 === null) return sqrt($px * $px + $py * $py);
    $vx = ($lo2 - $lo1) * $kx; $vy = ($la2 - $la1) * $ky; $l2 = $vx * $vx + $vy * $vy;
    $t = $l2 > 0 ? max(0, min(1, ($px * $vx + $py * $vy) / $l2)) : 0;
    $dx = $px - $t * $vx; $dy = $py - $t * $vy; return sqrt($dx * $dx + $dy * $dy);
}
function sg_geo_json(array $r): array
{
    $n = fn($k) => isset($r[$k]) && $r[$k] !== null ? (float)$r[$k] : null;
    $aut = (int)($r['autostrada_id'] ?? 0);
    return ['autostradaId' => $aut, 'autostrada' => $aut ? (string)db()->query("SELECT codice FROM str_autostrade WHERE id = $aut")->fetchColumn() : '', 'carreggiata' => (string)($r['carreggiata'] ?? ''),
        'pkmDa' => $n('pkm_da'), 'pkmA' => $n('pkm_a'), 'coordInizio' => geo_coord_testo($r['latitudine'] ?? null, $r['longitudine'] ?? null), 'coordFine' => geo_coord_testo($r['latitudine_fine'] ?? null, $r['longitudine_fine'] ?? null),
        'corsia' => (string)($r['corsia'] ?? ''), 'punti' => geo_punti_json($r)];
}
function geo_coord_testo($la, $lo): string { return $la === null || $lo === null || $la === '' ? '' : rtrim(rtrim(number_format((float)$la, 6, '.', ''), '0'), '.') . ', ' . rtrim(rtrim(number_format((float)$lo, 6, '.', ''), '0'), '.'); }
function sg_geo_testo(array $g): string
{
    if (!$g['autostradaId']) return '';
    $lav = $g['punti']['lavoro']['km'] ?? '';
    return trim($g['autostrada'] . ' ' . ($lav !== '' ? 'punto di lavoro km ' . $lav : ($g['pkmDa'] !== null ? 'da ' . sg_pkm_testo($g['pkmDa']) : '') . ($g['pkmA'] !== null ? ' a ' . sg_pkm_testo($g['pkmA']) : ''))
        . ($g['carreggiata'] ? ' · ' . sg_carr_nome(sg_dir_strada((int)$g['autostradaId']), $g['carreggiata']) : '') . (!empty($g['corsia']) ? ' · corsia ' . mb_strtolower(SG_GRUPPI['chiuse'][1][$g['corsia']] ?? $g['corsia']) : ''));
}

/* ---------------- servizio dati: OpenStreetMap (Overpass) ---------------- */
function sg_overpass(string $q, int $timeout = 90): array
{
    if (!function_exists('curl_init')) throw new RuntimeException('estensione curl non disponibile sul server');
    $alt = impostazione('sg_overpass', ''); $url = $alt !== '' ? [$alt] : SG_OVERPASS; $err = [];
    try { db()->exec('SET SESSION wait_timeout = 900'); } catch (Throwable $e) {}   // la risposta può richiedere minuti: la connessione al database non deve scadere
    $vivo = function () { try { @db()->query('SELECT 1'); } catch (Throwable $e) { db(true); } };
    $fine = microtime(true) + min($timeout, 52);   // il server web chiude le richieste dopo circa 60 secondi
    foreach ($url as $u) {
        $resta = (int)floor($fine - microtime(true)); if ($resta < 5) { $err[] = 'tempo scaduto'; break; }
        $ch = curl_init($u . '?data=' . rawurlencode($q));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $resta, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_USERAGENT => 'IgsaFacility/1.0 (gestione cantieri stradali)']);
        $raw = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $e = curl_error($ch); curl_close($ch); $vivo();
        if ($raw !== false && $code === 200) { $j = json_decode((string)$raw, true); if (is_array($j) && isset($j['elements'])) return $j['elements']; $err[] = parse_url($u, PHP_URL_HOST) . ': risposta non valida'; continue; }
        $err[] = parse_url($u, PHP_URL_HOST) . ': ' . ($e ?: "HTTP $code");
    }
    throw new RuntimeException('servizio OpenStreetMap non raggiungibile (' . implode('; ', $err) . ')');
}
function sg_ref_regex(string $codice): string { return '(^|;) *' . preg_quote($codice, '/') . ' *(;|$)'; }
/** Aggiorna l'anagrafica delle autostrade dalle relazioni stradali di OpenStreetMap (nome, gestore). */
const SG_Q_AUTOSTRADE = '[out:json][timeout:120];relation["type"="route"]["route"="road"]["ref"~"^ *A *[0-9]+"](35.2,6.5,47.2,18.6);out tags;';
function sg_autostrade_aggiorna(string $chi, ?array $E = null): array
{
    if ($E === null) $E = sg_overpass(SG_Q_AUTOSTRADE, 50);
    $tot = []; foreach ($E as $e) { $t = $e['tags'] ?? []; foreach (preg_split('/;/', (string)($t['ref'] ?? '')) as $r) { $c = preg_replace('/\s+/', '', $r);
        if (!preg_match('/^A\d{1,2}(dir|var)?$/i', $c)) continue; $c = 'A' . substr($c, 1);
        $x = &$tot[$c]; $x['nome'] = $x['nome'] ?? ($t['name'] ?? ($t['description'] ?? '')); $x['gestore'] = $x['gestore'] ?? ($t['operator'] ?? ''); $x['osm'] = $x['osm'] ?? (int)$e['id']; unset($x); } }
    $nuove = 0; $agg = 0;
    foreach ($tot as $c => $x) {
        $st = db()->prepare('SELECT * FROM str_autostrade WHERE codice = ?'); $st->execute([$c]); $a = $st->fetch();
        if (!$a) { db()->prepare('INSERT INTO str_autostrade (codice, nome, gestore, osm_id, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, UTC_TIMESTAMP(), ?)')->execute([$c, mb_substr($x['nome'] ?: $c, 0, 200), mb_substr($x['gestore'], 0, 150), $x['osm'], $chi]); $nuove++; continue; }
        db()->prepare("UPDATE str_autostrade SET gestore = IF(gestore = '', ?, gestore), nome = IF(nome = '', ?, nome), osm_id = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?")
            ->execute([mb_substr($x['gestore'], 0, 150), mb_substr($x['nome'], 0, 200), $x['osm'], $chi, $a['id']]); $agg++;
    }
    registra('autostrade_aggiorna', "$nuove nuove, $agg aggiornate");
    return ['trovate' => count($tot), 'nuove' => $nuove, 'aggiornate' => $agg];
}
/** Scarica i cippi chilometrici (highway=milestone) lungo l'autostrada: servono per passare dalla progressiva alle coordinate. */
function sg_cippi_query(int $aid): string
{
    $a = db()->query("SELECT codice FROM str_autostrade WHERE id = $aid")->fetch(); if (!$a) errore('Autostrada non trovata.', 404);
    $rx = str_replace('"', '', sg_ref_regex($a['codice']));
    return '[out:json][timeout:180];way["highway"~"^(motorway|trunk)$"]["ref"~"' . $rx . '"](35.2,6.5,47.2,18.6)->.w;node(around.w:60)["highway"="milestone"];out;';
}
function sg_cippi_scarica(int $aid, string $chi, ?array $E = null): array
{
    $a = db()->query("SELECT * FROM str_autostrade WHERE id = $aid")->fetch(); if (!$a) errore('Autostrada non trovata.', 404);
    if ($E === null) { try { $E = sg_overpass(sg_cippi_query($aid), 55); } catch (Throwable $e) { db()->prepare('UPDATE str_autostrade SET cippi_esito = ? WHERE id = ?')->execute([mb_substr($e->getMessage(), 0, 255), $aid]); throw $e; } }
    $P = [];
    foreach ($E as $e) { if (($e['type'] ?? '') !== 'node') continue; $t = $e['tags'] ?? []; $v = $t['distance'] ?? ($t['pk'] ?? ($t['km'] ?? ''));
        $v = str_replace(' ', '', (string)$v); if (preg_match('/^(\d+)\+(\d{1,3})$/', $v, $m)) $k = (int)$m[1] + (int)str_pad($m[2], 3, '0', STR_PAD_LEFT) / 1000; elseif (is_numeric(str_replace(',', '.', $v))) $k = (float)str_replace(',', '.', $v); else continue;
        if ($k < 0 || $k > 2000) continue; $P[] = [$k, (float)$e['lat'], (float)$e['lon']]; }
    db()->beginTransaction();
    db()->prepare('DELETE FROM str_autostrade_cippi WHERE autostrada_id = ?')->execute([$aid]);
    $ins = db()->prepare('INSERT INTO str_autostrade_cippi (autostrada_id, km, lat, lon) VALUES (?, ?, ?, ?)'); foreach ($P as [$k, $la, $lo]) $ins->execute([$aid, round($k, 3), $la, $lo]);
    $km = $P ? [min(array_column($P, 0)), max(array_column($P, 0))] : [null, null];
    $esito = count($P) ? count($P) . ' cippi da km ' . round($km[0], 1) . ' a km ' . round($km[1], 1) : 'nessun cippo chilometrico su OpenStreetMap per questa autostrada';
    db()->prepare('UPDATE str_autostrade SET cippi_n = ?, cippi_il = UTC_TIMESTAMP(), cippi_esito = ?, km_inizio = COALESCE(km_inizio, ?), km_fine = COALESCE(km_fine, ?) WHERE id = ?')->execute([count($P), $esito, $km[0], $km[1], $aid]);
    db()->commit(); registra('autostrada_cippi', "{$a['codice']}: $esito");
    if (($a['dir_crescente'] ?? '') === '' && ($d = sg_dir_da_cippi($aid))) db()->prepare('UPDATE str_autostrade SET dir_crescente = ? WHERE id = ?')->execute([$d, $aid]);
    return ['n' => count($P), 'esito' => $esito];
}
/** Polilinea dei cippi (km, lat, lon) ordinata, con le due carreggiate unite (media per progressiva). */
function sg_polilinea(int $aid): array
{
    $G = [];
    foreach (db()->query("SELECT km, lat, lon FROM str_autostrade_cippi WHERE autostrada_id = $aid ORDER BY km") as $r) { $k = (string)round((float)$r['km'], 1); $G[$k][] = [(float)$r['lat'], (float)$r['lon']]; }
    $P = []; foreach ($G as $k => $L) $P[] = [(float)$k, array_sum(array_column($L, 0)) / count($L), array_sum(array_column($L, 1)) / count($L)];
    usort($P, fn($a, $b) => $a[0] <=> $b[0]); return $P;
}
function sg_dist(float $la1, float $lo1, float $la2, float $lo2): float
{
    $r = 6371000; $p1 = deg2rad($la1); $p2 = deg2rad($la2); $dp = $p2 - $p1; $dl = deg2rad($lo2 - $lo1);
    $a = sin($dp / 2) ** 2 + cos($p1) * cos($p2) * sin($dl / 2) ** 2; return 2 * $r * asin(min(1, sqrt($a)));
}
function sg_direzione(float $la1, float $lo1, float $la2, float $lo2): float
{
    $p1 = deg2rad($la1); $p2 = deg2rad($la2); $dl = deg2rad($lo2 - $lo1);
    return fmod(rad2deg(atan2(sin($dl) * cos($p2), cos($p1) * sin($p2) - sin($p1) * cos($p2) * cos($dl))) + 360, 360);
}
/** Coordinate della progressiva (interpolazione tra i cippi); null se fuori dai cippi conosciuti o in un tratto senza cippi. */
function sg_coord(array $P, float $km): ?array
{
    $n = count($P); if ($n < 2) return null;
    for ($i = 0; $i < $n - 1; $i++) {
        [$k1, $a1, $o1] = $P[$i]; [$k2, $a2, $o2] = $P[$i + 1];
        if ($km >= $k1 - 1e-9 && $km <= $k2 + 1e-9) { if ($k2 - $k1 > 5) return null; $t = $k2 > $k1 ? ($km - $k1) / ($k2 - $k1) : 0;
            return ['lat' => $a1 + ($a2 - $a1) * $t, 'lon' => $o1 + ($o2 - $o1) * $t, 'precisione' => $k2 - $k1 <= 1.05 ? 'buona' : 'approssimata', 'direzione' => sg_direzione($a1, $o1, $a2, $o2)]; }
    }
    // poco fuori dai cippi: estrapolazione fino a 1 km
    foreach ([[0, 1, $P[0][0] - $km], [$n - 2, $n - 1, $km - $P[$n - 1][0]]] as [$i, $j, $fuori]) if ($fuori > 0 && $fuori <= 1) {
        [$k1, $a1, $o1] = $P[$i]; [$k2, $a2, $o2] = $P[$j]; if ($k2 == $k1) return null; $t = ($km - $k1) / ($k2 - $k1);
        return ['lat' => $a1 + ($a2 - $a1) * $t, 'lon' => $o1 + ($o2 - $o1) * $t, 'precisione' => 'approssimata', 'direzione' => sg_direzione($a1, $o1, $a2, $o2)]; }
    return null;
}
/** Progressiva di un punto (proiezione sulla polilinea dei cippi): [km, distanza in metri dall'asse]. */
function sg_proietta(array $P, float $la, float $lo): ?array
{
    $best = null; $c = cos(deg2rad($la));
    for ($i = 0; $i < count($P) - 1; $i++) {
        [$k1, $a1, $o1] = $P[$i]; [$k2, $a2, $o2] = $P[$i + 1]; if ($k2 - $k1 > 5) continue;
        $x1 = $o1 * $c; $y1 = $a1; $x2 = $o2 * $c; $y2 = $a2; $x = $lo * $c; $y = $la; $dx = $x2 - $x1; $dy = $y2 - $y1; $l2 = $dx * $dx + $dy * $dy;
        $t = $l2 > 0 ? max(0, min(1, (($x - $x1) * $dx + ($y - $y1) * $dy) / $l2)) : 0;
        $d = sg_dist($la, $lo, $a1 + ($a2 - $a1) * $t, $o1 + ($o2 - $o1) * $t);
        if (!$best || $d < $best[1]) $best = [$k1 + ($k2 - $k1) * $t, $d];
    }
    return $best;
}
/** Raggio del cerchio per tre punti (metri). */
function sg_raggio(array $a, array $b, array $c): float
{
    $ab = sg_dist($a[0], $a[1], $b[0], $b[1]); $bc = sg_dist($b[0], $b[1], $c[0], $c[1]); $ca = sg_dist($c[0], $c[1], $a[0], $a[1]);
    $s = ($ab + $bc + $ca) / 2; $area = sqrt(max(0, $s * ($s - $ab) * ($s - $bc) * ($s - $ca)));
    return $area < 1e-6 ? INF : ($ab * $bc * $ca) / (4 * $area);
}
/** Ricampiona una linea ogni $passo metri. */
function sg_ricampiona(array $L, float $passo): array
{
    if (count($L) < 2) return $L; $out = [$L[0]]; $resto = 0.0;
    for ($i = 1; $i < count($L); $i++) {
        $a = $L[$i - 1]; $b = $L[$i]; $d = sg_dist($a[0], $a[1], $b[0], $b[1]); if ($d <= 0) continue; $pos = $passo - $resto;
        while ($pos <= $d) { $t = $pos / $d; $out[] = [$a[0] + ($b[0] - $a[0]) * $t, $a[1] + ($b[1] - $a[1]) * $t]; $pos += $passo; }
        $resto = $d - ($pos - $passo);
    }
    return $out;
}
/**
 * Punti noti (progressiva → coordinate) per un'autostrada: cippi chilometrici di OpenStreetMap e inizi dei cantieri, delle squadre e delle prestazioni
 * per cui sono state indicate sia la progressiva sia le coordinate. Servono per calcolare le coordinate da una progressiva.
 */
function sg_ancore(int $aid): array
{
    $P = sg_polilinea($aid); $G = [];
    foreach ($P as [$k, $la, $lo]) $G[(string)round($k, 1)] = [$k, $la, $lo];
    foreach (["SELECT pkm_da k, latitudine la, longitudine lo FROM v_cantieri_strade WHERE autostrada_id = $aid AND pkm_da IS NOT NULL AND latitudine IS NOT NULL",
              "SELECT pkm_da k, latitudine la, longitudine lo FROM v_str_prog_squadre WHERE autostrada_id = $aid AND pkm_da IS NOT NULL AND latitudine IS NOT NULL ORDER BY id DESC LIMIT 2000"] as $q)
        foreach (db()->query($q) as $r) { $k = (string)round((float)$r['k'], 1); if (!isset($G[$k])) $G[$k] = [(float)$r['k'], (float)$r['la'], (float)$r['lo']]; }
    $A = array_values($G); usort($A, fn($x, $y) => $x[0] <=> $y[0]);
    // scarta i punti incoerenti (distanza in linea d'aria molto più grande della differenza di progressiva)
    $ok = []; foreach ($A as $p) { $l = $ok ? end($ok) : null; if ($l && sg_dist($l[1], $l[2], $p[1], $p[2]) > ($p[0] - $l[0]) * 1000 * 1.5 + 300) continue; $ok[] = $p; }
    return $ok;
}
/** Zona da scaricare per la verifica: rettangolo intorno all'inizio abbastanza grande per presegnalamento, cantiere ed estensioni. */
function sg_verifica_query(float $la, float $lo, float $L, array $par = []): string
{
    $par += SG_PARAMETRI; $r = ($L + $par['presegnalamento'] + $par['fine'] + 2 * $par['massimo'] + 1500);
    $dla = $r / 111320; $dlo = $r / (111320 * cos(deg2rad($la)));
    $bb = sprintf('%.5f,%.5f,%.5f,%.5f', $la - $dla, $lo - $dlo, $la + $dla, $lo + $dlo);
    return "[out:json][timeout:90];(way[\"highway\"~\"^(motorway|motorway_link|trunk|trunk_link)$\"]($bb);node[\"highway\"=\"motorway_junction\"]($bb);node[\"barrier\"=\"toll_booth\"]($bb);way[\"barrier\"=\"toll_booth\"]($bb);way[\"highway\"~\"^(services|rest_area)$\"]($bb);node[\"highway\"~\"^(services|rest_area)$\"]($bb););out geom;";
}
/** Proiezione di un punto su una polilinea [[lat, lon, s], …]: [s, distanza]. */
function sg_proietta_linea(array $C, float $la, float $lo): ?array
{
    $best = null; $c = cos(deg2rad($la));
    for ($i = 0; $i < count($C) - 1; $i++) {
        [$a1, $o1, $s1] = $C[$i]; [$a2, $o2, $s2] = $C[$i + 1];
        $dx = ($o2 - $o1) * $c; $dy = $a2 - $a1; $l2 = $dx * $dx + $dy * $dy; $t = $l2 > 0 ? max(0, min(1, ((($lo - $o1) * $c) * $dx + ($la - $a1) * $dy) / $l2)) : 0;
        $d = sg_dist($la, $lo, $a1 + ($a2 - $a1) * $t, $o1 + ($o2 - $o1) * $t); if (!$best || $d < $best[1]) $best = [$s1 + ($s2 - $s1) * $t, $d];
    }
    return $best;
}
function sg_punto_linea(array $C, float $s): ?array
{
    for ($i = 0; $i < count($C) - 1; $i++) { [$a1, $o1, $s1] = $C[$i]; [$a2, $o2, $s2] = $C[$i + 1];
        if ($s >= $s1 && $s <= $s2) { $t = $s2 > $s1 ? ($s - $s1) / ($s2 - $s1) : 0; return ['lat' => $a1 + ($a2 - $a1) * $t, 'lon' => $o1 + ($o2 - $o1) * $t, 'direzione' => sg_direzione($a1, $o1, $a2, $o2)]; } }
    return null;
}
/**
 * Verifica della testata sui dati di OpenStreetMap ($E: elementi scaricati con sg_verifica_query intorno all'inizio).
 * Si ricostruisce la carreggiata percorsa (vie autostradali a senso unico collegate per nodo, nel verso di marcia), si misurano le distanze lungo la strada
 * dall'inizio (s = 0) e si cercano curve strette, svincoli, rampe (decelerazione in uscita, accelerazione in entrata), gallerie, piste di esazione e aree di servizio
 * nella zona di presegnalamento e testata e nella zona di rientro; se ce ne sono si propone di allungare l'inizio e/o la fine.
 */
function sg_verifica_elabora(array $E, array $in, array $par = []): array
{
    $par += SG_PARAMETRI; ['lat' => $la0, 'lon' => $lo0, 'codice' => $cod, 'carreggiata' => $car, 'da' => $da, 'a' => $a] = $in; $dirC = $in['direzioneCrescente'] ?? null;
    $cre = $car !== 'decrescente'; $I = $cre ? min($da, $a) : max($da, $a); $L = abs($a - $da) * 1000;
    $W = []; $N = []; $nodiStrada = [];
    foreach ($E as $e) {
        if ($e['type'] === 'node') { $N[] = $e; continue; }
        if (($e['type'] ?? '') !== 'way' || empty($e['geometry'])) continue;
        $t = $e['tags'] ?? []; $G = []; foreach ($e['geometry'] as $i => $g) if ($g) $G[] = [(float)$g['lat'], (float)$g['lon'], (int)($e['nodes'][$i] ?? 0)];
        if (($t['oneway'] ?? '') === '-1') $G = array_reverse($G);
        $W[(int)$e['id']] = ['t' => $t, 'g' => $G];
    }
    $ref = fn($t) => in_array(strtoupper($cod), array_map(fn($x) => strtoupper(str_replace(' ', '', $x)), preg_split('/;/', (string)($t['ref'] ?? ''))), true);
    // carreggiate dell'autostrada: vie con il codice in «ref» e quelle senza «ref» con lo stesso nome (su OpenStreetMap molti tratti non hanno il codice)
    $princ = array_filter($W, fn($w) => in_array($w['t']['highway'] ?? '', ['motorway', 'trunk'], true) && count($w['g']) > 1);
    $nomiAut = array_unique(array_filter(array_map(fn($w) => (string)($w['t']['name'] ?? ''), array_filter($princ, fn($w) => $ref($w['t'])))));
    if ($nomiAut || array_filter($princ, fn($w) => $ref($w['t'])))
        $princ = array_filter($princ, fn($w) => $ref($w['t']) || (trim((string)($w['t']['ref'] ?? '')) === '' && ($w['t']['highway'] ?? '') === 'motorway' && (in_array((string)($w['t']['name'] ?? ''), $nomiAut, true) || ($w['t']['name'] ?? '') === '')));
    else $princ = array_filter($princ, fn($w) => ($w['t']['highway'] ?? '') === 'motorway');
    if (!$princ) return ['ok' => false, 'errore' => 'Nei dati di OpenStreetMap intorno all\'inizio non c\'è l\'autostrada ' . $cod . ': controlla le coordinate dell\'inizio.'];
    // carreggiata di partenza: la più vicina all'inizio (e, se si conosce il verso dei km crescenti, quella con il verso giusto)
    $cand = [];
    foreach ($princ as $id => $w) { $C = []; foreach ($w['g'] as $g) $C[] = [$g[0], $g[1], 0.0]; $p = sg_proietta_linea($C, $la0, $lo0); if (!$p) continue;
        $i = 0; $best = INF; for ($j = 0; $j < count($w['g']) - 1; $j++) { $d = sg_dist($la0, $lo0, $w['g'][$j][0], $w['g'][$j][1]); if ($d < $best) { $best = $d; $i = $j; } }
        $cand[] = ['id' => $id, 'd' => $p[1], 'dir' => sg_direzione($w['g'][$i][0], $w['g'][$i][1], $w['g'][$i + 1][0], $w['g'][$i + 1][1])]; }
    usort($cand, fn($x, $y) => $x['d'] <=> $y['d']); if (!$cand || $cand[0]['d'] > 300) return ['ok' => false, 'errore' => 'L\'inizio è a più di 300 m dall\'autostrada ' . $cod . ': controlla le coordinate.'];
    $scelta = $cand[0]; $versoNoto = false;
    if ($dirC !== null && $car !== '' && $car !== 'entrambe') { $voluta = $cre ? $dirC : fmod($dirC + 180, 360);
        $ok = array_values(array_filter($cand, fn($c) => $c['d'] <= 120 && abs(fmod($c['dir'] - $voluta + 540, 360) - 180) < 80)); if ($ok) { $scelta = $ok[0]; $versoNoto = true; } }
    // catena della carreggiata: vie principali collegate per nodo (stesso senso), a monte e a valle
    $inizioDi = []; $fineDi = []; foreach ($princ as $id => $w) { $inizioDi[$w['g'][0][2]][] = $id; $fineDi[end($w['g'])[2]][] = $id; }
    $pesca = function (array $L, array $usate, float $dir) use ($princ) { $best = null; foreach ($L as $id) { if (isset($usate[$id])) continue; $g = $princ[$id]['g']; $d2 = sg_direzione($g[0][0], $g[0][1], $g[1][0], $g[1][1]);
        $diff = abs(fmod($d2 - $dir + 540, 360) - 180); if ($best === null || $diff < $best[1]) $best = [$id, $diff]; } return $best && $best[1] < 60 ? $best[0] : null; };
    $usate = [$scelta['id'] => 1]; $seq = [$scelta['id']]; $lim = $L + $par['fine'] + $par['massimo'] + 2000; $limM = $par['presegnalamento'] + $par['massimo'] + 2000;
    $lung = fn($g) => array_sum(array_map(fn($i) => sg_dist($g[$i][0], $g[$i][1], $g[$i + 1][0], $g[$i + 1][1]), range(0, count($g) - 2)));
    for ($tot = 0, $x = $scelta['id']; $tot < $lim + 5000;) { $g = $princ[$x]['g']; $n = count($g); $dir = sg_direzione($g[$n - 2][0], $g[$n - 2][1], $g[$n - 1][0], $g[$n - 1][1]);
        $nx = $pesca($inizioDi[$g[$n - 1][2]] ?? [], $usate, $dir); if ($nx === null) break; $usate[$nx] = 1; $seq[] = $nx; $tot += $lung($princ[$nx]['g']); $x = $nx; }
    for ($tot = 0, $x = $scelta['id']; $tot < $limM + 5000;) { $g = $princ[$x]['g']; $dir = sg_direzione($g[0][0], $g[0][1], $g[1][0], $g[1][1]); $best = null;
        foreach ($fineDi[$g[0][2]] ?? [] as $id) { if (isset($usate[$id])) continue; $h = $princ[$id]['g']; $m = count($h); $d2 = sg_direzione($h[$m - 2][0], $h[$m - 2][1], $h[$m - 1][0], $h[$m - 1][1]); $diff = abs(fmod($d2 - $dir + 540, 360) - 180); if ($diff < 60 && (!$best || $diff < $best[1])) $best = [$id, $diff]; }
        if (!$best) break; $usate[$best[0]] = 1; array_unshift($seq, $best[0]); $tot += $lung($princ[$best[0]]['g']); $x = $best[0]; }
    // polilinea con la distanza progressiva e l'origine (s = 0) nella proiezione dell'inizio
    $C = []; $tunnel = []; $s = 0.0; $nodoS = [];
    foreach ($seq as $id) { $w = $princ[$id]; $t0 = null;
        foreach ($w['g'] as $i => $g) { if ($C) { $l = end($C); if ($l[0] === $g[0] && $l[1] === $g[1]) { if ($g[2]) $nodoS[$g[2]] = $s; if ($i === 0) $t0 = $s; continue; } $s += sg_dist($l[0], $l[1], $g[0], $g[1]); }
            $C[] = [$g[0], $g[1], $s]; if ($g[2]) $nodoS[$g[2]] = $s; if ($i === 0) $t0 = $s; }
        if (!empty($w['t']['tunnel']) && $w['t']['tunnel'] !== 'no') { $nm = (string)($w['t']['tunnel:name'] ?? ''); if ($nm === '' && !in_array((string)($w['t']['name'] ?? ''), $nomiAut, true)) $nm = (string)($w['t']['name'] ?? '');
            $tunnel[] = [$t0, $s, $nm]; } }
    $p0 = sg_proietta_linea($C, $la0, $lo0); $o = $p0[0]; foreach ($C as &$c) $c[2] -= $o; unset($c); foreach ($nodoS as &$v) $v -= $o; unset($v); foreach ($tunnel as &$v) { $v[0] -= $o; $v[1] -= $o; } unset($v);
    $sMin = $C[0][2]; $sMax = end($C)[2];
    $H = [];   // [tipo, nome, s da, s a]
    foreach ($tunnel as [$x1, $x2, $nm]) $H[] = ['galleria', preg_match('/galleria/i', $nm) ? preg_replace('/^.*?(galleria)/i', 'Galleria', $nm) : 'Galleria' . ($nm !== '' ? ' ' . $nm : ''), $x1, $x2];
    foreach ($W as $id => $w) { $hw = $w['t']['highway'] ?? ''; if (!str_ends_with($hw, '_link')) continue; $g = $w['g']; $nm = trim((string)($w['t']['destination'] ?? ($w['t']['name'] ?? '')));
        $a0 = $nodoS[$g[0][2]] ?? null; $a1 = $nodoS[end($g)[2]] ?? null;
        if ($a0 !== null) $H[] = ['rampa', 'Uscita: inizio della corsia di decelerazione' . ($nm ? ' (' . $nm . ')' : ''), $a0 - 250, $a0];
        if ($a1 !== null) $H[] = ['rampa', 'Entrata: corsia di accelerazione' . ($nm ? ' (' . $nm . ')' : ''), $a1, $a1 + 250]; }
    foreach ($N as $n) { $t = $n['tags'] ?? []; $s1 = $nodoS[(int)$n['id']] ?? null;
        if ($s1 === null) { $p = sg_proietta_linea($C, (float)$n['lat'], (float)$n['lon']); if (!$p || $p[1] > (($t['highway'] ?? '') === 'motorway_junction' || ($t['barrier'] ?? '') === 'toll_booth' ? 60 : 250)) continue; $s1 = $p[0]; }
        $nm = trim((string)($t['name'] ?? '') . (isset($t['ref']) && ($t['highway'] ?? '') === 'motorway_junction' ? ' (uscita ' . $t['ref'] . ')' : ''));
        if (($t['highway'] ?? '') === 'motorway_junction') $H[] = ['svincolo', 'Svincolo' . ($nm ? ' ' . $nm : ''), $s1, $s1];
        elseif (($t['barrier'] ?? '') === 'toll_booth') $H[] = ['esazione', 'Barriera / pista di esazione' . ($nm ? ' ' . $nm : ''), $s1, $s1];
        else $H[] = ['servizio', 'Area di servizio / parcheggio' . ($nm ? ' ' . $nm : ''), $s1, $s1]; }
    foreach ($W as $w) { $t = $w['t']; $tol = ($t['barrier'] ?? '') === 'toll_booth'; if (!$tol && !in_array($t['highway'] ?? '', ['services', 'rest_area'], true)) continue;
        $ss = []; foreach ($w['g'] as $g) { $p = sg_proietta_linea($C, $g[0], $g[1]); if ($p && $p[1] <= ($tol ? 60 : 300)) $ss[] = $p[0]; } if (!$ss) continue;
        $H[] = [$tol ? 'esazione' : 'servizio', ($tol ? 'Barriera / pista di esazione' : 'Area di servizio / parcheggio') . (!empty($t['name']) ? ' ' . $t['name'] : ''), min($ss), max($ss)]; }
    // curve lungo la carreggiata
    $R = sg_ricampiona(array_map(fn($c) => [$c[0], $c[1]], $C), 25); $cur = null; $sR = fn($i) => $C[0][2] + $i * 25;
    $chiudi = function () use (&$cur, &$H) { if ($cur && $cur[3] >= 3) $H[] = ['curva', 'Curva con raggio di circa ' . (int)(round($cur[2] / 10) * 10) . ' m', $cur[0], $cur[1], $cur[2]]; $cur = null; };
    for ($i = 4; $i < count($R) - 4; $i++) { $r = sg_raggio($R[$i - 4], $R[$i], $R[$i + 4]);
        if ($r < $par['raggio']) { $k = $sR($i); $cur = $cur ? [min($cur[0], $k), max($cur[1], $k), min($cur[2], $r), $cur[3] + 1] : [$k, $k, $r, 1]; } else $chiudi(); }
    $chiudi();
    usort($H, fn($x, $y) => [$x[0], $x[2]] <=> [$y[0], $y[2]]); $U = [];
    foreach ($H as $h) { $l = $U ? end($U) : null;
        if ($l && $l[0] === $h[0] && ($l[1] === $h[1] || $h[0] === 'curva') && $h[2] - $l[3] < 80) { $U[count($U) - 1][3] = max($l[3], $h[3]); $U[count($U) - 1][4] = min($l[4] ?? INF, $h[4] ?? INF); continue; } $U[] = $h; }
    foreach ($U as &$h) if ($h[0] === 'curva' && isset($h[4]) && is_finite($h[4])) $h[1] = 'Curva con raggio di circa ' . (int)(round($h[4] / 10) * 10) . ' m'; unset($h);
    $H = array_values(array_filter($U, fn($h) => $h[3] >= $sMin && $h[2] <= $sMax));
    // zone (metri lungo la strada, verso di marcia): presegnalamento e testata, rientro
    $tocca = fn($h, $z) => $h[3] >= $z[0] && $h[2] <= $z[1];
    $zi = fn($x) => [$x - $par['presegnalamento'], $x + $par['testata']]; $zf = fn($x) => [$x - 100, $x + $par['fine']];
    $nI = 0.0; for ($k = 0; $k < 8; $k++) { $Lh = array_filter($H, fn($h) => $tocca($h, $zi($nI))); if (!$Lh) break; $c = min(array_column($Lh, 2)) - $par['testata'] - $par['margine']; $c = floor($c / 100) * 100;
        if (-$c > $par['massimo'] || $c >= $nI) { $nI = null; break; } $nI = $c; }
    $nF = $L; for ($k = 0; $k < 8 && $nF !== null; $k++) { $Lh = array_filter($H, fn($h) => $tocca($h, $zf($nF))); if (!$Lh) break; $c = max(array_column($Lh, 3)) + 100 + $par['margine']; $c = $L + ceil(($c - $L) / 100) * 100;
        if ($c - $L > $par['massimo'] || $c <= $nF) { $nF = null; break; } $nF = $c; }
    $pk = fn($x) => round($I + ($cre ? 1 : -1) * $x / 1000, 3);
    $nomi = fn($zona) => implode(', ', array_unique(array_map(fn($h) => SG_TIPI_EL[$h[0]] ?? $h[0], array_filter($H, fn($h) => $tocca($h, $zona)))));
    $prop = []; $nuovoI = null; $nuovoF = null;
    if ($nI === null) $prop[] = 'All\'inizio ci sono elementi critici per più di ' . ($par['massimo'] / 1000) . ' km: valuta con il CSE/DEC uno schema diverso o misure integrative (' . $nomi($zi(0)) . ').';
    elseif ($nI < 0) { $nuovoI = $pk($nI); $prop[] = 'Anticipa l\'inizio (testata) da ' . sg_pkm_testo($I) . ' a ' . sg_pkm_testo($nuovoI) . ' (+' . (int)round(-$nI) . ' m): presegnalamento e testata cadrebbero su ' . $nomi($zi(0)) . '.'; }
    if ($nF === null) $prop[] = 'Alla fine ci sono elementi critici per più di ' . ($par['massimo'] / 1000) . ' km: valuta con il CSE/DEC (' . $nomi($zf($L)) . ').';
    elseif ($nF > $L) { $nuovoF = $pk($nF); $prop[] = 'Prolunga la fine da ' . sg_pkm_testo($pk($L)) . ' a ' . sg_pkm_testo($nuovoF) . ' (+' . (int)round($nF - $L) . ' m) per uscire da ' . $nomi($zf($L)) . '.'; }
    if ($sMin > -$par['presegnalamento'] || $sMax < $L + $par['fine']) $prop[] = 'Attenzione: i dati della carreggiata sono incompleti intorno al cantiere (tratto ricostruito da ' . (int)$sMin . ' m a +' . (int)$sMax . ' m): controlla a vista.';
    $nuovoDa = $nuovoA = null; if ($nuovoI !== null) { if ($da <= $a xor !$cre) $nuovoDa = $nuovoI; else $nuovoA = $nuovoI; } if ($nuovoF !== null) { if ($da <= $a xor !$cre) $nuovoA = $nuovoF; else $nuovoDa = $nuovoF; }
    $ci = sg_punto_linea($C, 0) ?: ['lat' => $la0, 'lon' => $lo0, 'direzione' => 0]; $cf = sg_punto_linea($C, $L);
    $el = array_map(function ($h) use ($pk, $tocca, $zi, $zf, $L, $C) { $c = sg_punto_linea($C, ($h[2] + $h[3]) / 2);
        return ['tipo' => $h[0], 'nome' => $h[1], 'da' => $pk($h[2]), 'a' => $pk($h[3]), 'testo' => sg_pkm_testo($pk($h[2])) . ($h[3] - $h[2] >= 50 ? ' – ' . sg_pkm_testo($pk($h[3])) : ''),
            'rispettoInizio' => (int)round($h[2]), 'zona' => $tocca($h, $zi(0)) ? 'inizio' : ($tocca($h, $zf($L)) ? 'fine' : ''), 'lat' => $c['lat'] ?? null, 'lon' => $c['lon'] ?? null]; }, $H);
    usort($el, fn($x, $y) => $x['rispettoInizio'] <=> $y['rispettoInizio']);
    $el = array_values(array_filter($el, fn($x) => $x['rispettoInizio'] > -($par['presegnalamento'] + $par['massimo']) && $x['rispettoInizio'] < $L + $par['fine'] + $par['massimo']));
    $h = round($ci['direzione']);
    return ['ok' => true, 'quando' => gmdate('Y-m-d H:i:s'), 'autostrada' => $cod, 'carreggiata' => $car, 'inizio' => ['km' => $I, 'testo' => sg_pkm_testo($I), 'lat' => $ci['lat'], 'lon' => $ci['lon'], 'precisione' => $in['fonte'] ?? ''],
        'fine' => ['km' => $pk($L), 'testo' => sg_pkm_testo($pk($L))] + ($cf ? ['lat' => $cf['lat'], 'lon' => $cf['lon']] : []), 'direzioneMarcia' => $h, 'parametri' => $par, 'elementi' => $el, 'proposte' => $prop,
        'nuovoDa' => $nuovoDa, 'nuovoA' => $nuovoA, 'tratto' => [(int)$sMin, (int)$sMax], 'nuovoInizio' => $nuovoI !== null && ($q = sg_punto_linea($C, (float)$nI)) ? ['lat' => round($q['lat'], 7), 'lon' => round($q['lon'], 7)] : null,
        'streetview' => 'https://www.google.com/maps/@?api=1&map_action=pano&viewpoint=' . round($ci['lat'], 6) . ',' . round($ci['lon'], 6) . '&heading=' . $h,
        'streetviewEmbed' => 'https://www.google.com/maps?layer=c&cbll=' . round($ci['lat'], 6) . ',' . round($ci['lon'], 6) . '&cbp=12,' . $h . ',0,0,0&output=svembed',
        'mappa' => 'https://www.openstreetmap.org/?mlat=' . round($ci['lat'], 6) . '&mlon=' . round($ci['lon'], 6) . '#map=15/' . round($ci['lat'], 6) . '/' . round($ci['lon'], 6),
        'nota' => ($car === '' || $car === 'entrambe' ? 'Carreggiata non indicata: si considera il verso dei km crescenti. ' : '') . ($versoNoto ? '' : 'Carreggiata scelta: quella più vicina al punto di inizio (verso di marcia ' . $h . '°). ')];
}

/* ---------------- schemi segnaletici ---------------- */
function sg_riga_json(array $r, array $img): array
{
    return ['id' => (int)$r['id'], 'docId' => (int)$r['doc_id'], 'codice' => $r['codice'], 'descrizione' => $r['descrizione'], 'pagina' => $r['pagina'] === null ? null : (int)$r['pagina'],
        'tipologia' => $r['tipologia'], 'sede' => $r['sede'], 'corsie' => $r['corsie'] === null ? '' : (string)$r['corsie'], 'chiuse' => array_values(array_filter(explode(',', $r['chiuse']))), 'intervento' => $r['intervento'],
        'durata' => $r['durata'], 'condizioni' => array_values(array_filter(explode(',', $r['condizioni']))), 'gruppo' => $r['gruppo'], 'note' => $r['note'] ?? '', 'ordine' => (int)$r['ordine'], 'attivo' => (int)$r['attivo'],
        'immagine' => $img[(int)$r['id']] ?? 0, 'distLavori' => isset($r['dist_lavori']) && $r['dist_lavori'] !== null ? (int)$r['dist_lavori'] : null,
        'posizioni' => !empty($r['posizioni']) ? json_decode($r['posizioni'], true) : null, 'catena' => !empty($r['catena']) ? json_decode($r['catena'], true) : null];
}
/** Immagini delle righe (allegato più recente per riga). */
function sg_immagini(array $ids): array
{
    $ids = array_filter(array_map('intval', $ids)); if (!$ids) return [];
    $o = []; foreach (db()->query("SELECT ref_id, MAX(id) id FROM allegati WHERE tipo = 'str_segn_img' AND ref_id IN (" . implode(',', $ids) . ') GROUP BY ref_id') as $a) $o[(int)$a['ref_id']] = (int)$a['id'];
    return $o;
}
function sg_righe_input(array $r): array
{
    $multi = function ($v, string $g) { $ok = SG_GRUPPI[$g][1]; return implode(',', array_values(array_filter((array)$v, fn($x) => isset($ok[$x])))); };
    $uno = fn($v, string $g) => isset(SG_GRUPPI[$g][1][(string)$v]) ? (string)$v : '';
    $o = ['codice' => testo($r['codice'] ?? '', 30, true, 'Codice'), 'descrizione' => testo($r['descrizione'] ?? '', 600, false, 'Descrizione'),
        'pagina' => ($r['pagina'] ?? '') === '' || $r['pagina'] === null ? null : max(0, min(9999, (int)$r['pagina'])),
        'tipologia' => $uno($r['tipologia'] ?? '', 'tipologia'), 'sede' => $uno($r['sede'] ?? '', 'sede'), 'corsie' => $uno($r['corsie'] ?? '', 'corsie') === '' ? null : (int)$r['corsie'],
        'chiuse' => $multi($r['chiuse'] ?? [], 'chiuse'), 'intervento' => $uno($r['intervento'] ?? '', 'intervento'), 'durata' => $uno($r['durata'] ?? '', 'durata'),
        'condizioni' => $multi($r['condizioni'] ?? [], 'condizioni'), 'gruppo' => testo($r['gruppo'] ?? '', 100, false, 'Gruppo libero'), 'note' => testo($r['note'] ?? '', 4000, false, 'Note'),
        'attivo' => array_key_exists('attivo', $r) && empty($r['attivo']) ? 0 : 1,
        'dist_lavori' => ($r['distLavori'] ?? '') === '' || $r['distLavori'] === null ? null : max(0, min(9999, (int)$r['distLavori']))] + (array_key_exists('posizioni', $r) ? ['posizioni' => sg_posizioni_input($r['posizioni'])] : [])
;
    if (array_key_exists('catena', $r)) { $o['catena'] = sg_catena_input($r['catena']); if ($o['catena'] && ($d = sg_catena_dist(json_decode($o['catena'], true)))) $o['dist_lavori'] = $d; }
    return $o;
}
/** Posizioni dei punti sull'immagine dello schema: verso del traffico e coordinate relative (0–1) di lavori in corso, testata, punto di lavoro, fine. */
function sg_posizioni_input($p): ?string
{
    if (!is_array($p)) return null; $o = ['verso' => ($p['verso'] ?? 'sx') === 'dx' ? 'dx' : 'sx'];
    foreach (['lavori', 'testata', 'lavoro', 'fine'] as $k) if (isset($p[$k][0], $p[$k][1]) && is_numeric($p[$k][0]) && is_numeric($p[$k][1])) $o[$k] = [round(max(0, min(1, (float)$p[$k][0])), 4), round(max(0, min(1, (float)$p[$k][1])), 4)];
    return count($o) > 1 ? json_encode($o) : null;

}
/** Salva un file come allegato (contenuto binario). */
function sg_allegato_scrivi(string $tipo, int $ref, string $nome, string $bin, string $mime, string $chi, int $az): int
{
    $file = gmdate('Y') . '/' . bin2hex(random_bytes(16)) . '.dat'; @mkdir(cartella_allegati() . '/' . gmdate('Y'), 0775, true);
    if (file_put_contents(cartella_allegati() . '/' . $file, $bin) === false) throw new RuntimeException('impossibile scrivere il file');
    db()->prepare('INSERT INTO allegati (tipo, ref_id, nome, file, mime, dimensione, caricato_da, azienda_id, divisione_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$tipo, $ref, mb_substr($nome, 0, 200), $file, $mime, strlen($bin), mb_substr($chi, 0, 60), $az, divisione_di($az, 'strade')]);
    return (int)db()->lastInsertId();
}
/**
 * Importazione di un documento di schemi (anche a più riprese): testa (titolo, codice, revisione, cliente cercato per nome) e righe con l'immagine in base64.
 * Le righe esistenti con lo stesso codice si aggiornano; l'immagine si sostituisce solo se inviata.
 */
function sg_importa(int $az, array $in, string $chi): array
{
    $tit = testo($in['titolo'] ?? '', 200, true, 'Titolo'); $cod = testo($in['codice'] ?? '', 80, false, 'Codice');
    $cli = null; if (!empty($in['cliente'])) { $st = db()->prepare('SELECT id FROM clienti WHERE (azienda_id = ? OR azienda_id IS NULL) AND (ragione_sociale LIKE ? OR ragione_sociale LIKE ?) ORDER BY attivo DESC, id LIMIT 1');
        try { $st->execute([$az, '%' . $in['cliente'] . '%', '%' . str_replace(' ', '%', (string)$in['cliente']) . '%']); $cli = (int)$st->fetchColumn() ?: null; } catch (Throwable $e) { $cli = null; } }
    $st = db()->prepare('SELECT id FROM str_segn_doc WHERE azienda_id = ? AND titolo = ? AND codice = ?'); $st->execute([$az, $tit, $cod]); $did = (int)$st->fetchColumn();
    if (!$did) { db()->prepare('INSERT INTO str_segn_doc (azienda_id, cliente_id, titolo, codice, revisione, data_doc, note, creato, creato_da) VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)')
        ->execute([$az, $cli, $tit, $cod, testo($in['revisione'] ?? '', 40, false, 'Revisione'), data_iso($in['dataDoc'] ?? '', 'data') ?: null, testo($in['note'] ?? '', 4000, false, 'Note'), $chi]); $did = (int)db()->lastInsertId(); }
    elseif ($cli) db()->prepare('UPDATE str_segn_doc SET cliente_id = COALESCE(cliente_id, ?) WHERE id = ?')->execute([$cli, $did]);
    $n = 0; $img = 0;
    foreach ((array)($in['righe'] ?? []) as $r) {
        $c = sg_righe_input($r); $st = db()->prepare('SELECT id FROM str_segn_righe WHERE doc_id = ? AND codice = ?'); $st->execute([$did, $c['codice']]); $rid = (int)$st->fetchColumn();
        $c['ordine'] = (int)($r['ordine'] ?? 0);
        if ($rid) { db()->prepare('UPDATE str_segn_righe SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($c))) . ' WHERE id = ?')->execute(array_merge(array_values($c), [$rid])); }
        else { db()->prepare('INSERT INTO str_segn_righe (doc_id, ' . implode(', ', array_keys($c)) . ') VALUES (?' . str_repeat(', ?', count($c)) . ')')->execute(array_merge([$did], array_values($c))); $rid = (int)db()->lastInsertId(); }
        $n++;
        if (!empty($r['immagine'])) { $bin = base64_decode((string)$r['immagine'], true); if ($bin === false || strlen($bin) > 8 * 1024 * 1024) continue;
            $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($bin) ?: ''; if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) continue;
            $st = db()->prepare("SELECT file FROM allegati WHERE tipo = 'str_segn_img' AND ref_id = ?"); $st->execute([$rid]); foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $f) @unlink(cartella_allegati() . '/' . $f);
            db()->prepare("DELETE FROM allegati WHERE tipo = 'str_segn_img' AND ref_id = ?")->execute([$rid]); sg_allegato_scrivi('str_segn_img', $rid, preg_replace('/[^A-Za-z0-9._-]/', '_', $c['codice']) . ($mime === 'image/png' ? '.png' : '.jpg'), $bin, $mime, $chi, $az); $img++; }
    }
    $na = 0;   // documenti del cliente allegati alla testa (si salta un file con lo stesso nome già presente)
    foreach ((array)($in['allegati'] ?? []) as $f) { $nome = mb_substr(preg_replace('/[^\p{L}\p{N} ._()\'’-]/u', '_', (string)($f['nome'] ?? 'documento.pdf')), 0, 200);
        $st = db()->prepare("SELECT 1 FROM allegati WHERE tipo = 'str_segn' AND ref_id = ? AND nome = ?"); $st->execute([$did, $nome]); if ($st->fetch()) continue;
        $bin = base64_decode((string)($f['contenuto'] ?? ''), true); if ($bin === false || $bin === '') continue; $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($bin) ?: 'application/octet-stream';
        if ($mime !== 'application/pdf') continue; sg_allegato_scrivi('str_segn', $did, $nome, $bin, $mime, $chi, $az); $na++; }
    return ['documento' => $did, 'cliente' => $cli, 'righe' => $n, 'immagini' => $img, 'allegati' => $na];
}

/* ---------------- registro delle prese in carico ---------------- */
function sg_log(int $az, ?int $sid, ?int $dip, string $utente, string $azione, string $oggetto, ?int $ref): void
{
    db()->prepare('INSERT INTO str_prog_log (azienda_id, squadra_id, dipendente_id, utente, azione, oggetto, ref_id, quando, ip, dispositivo) VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?, ?)')
        ->execute([$az, $sid, $dip, mb_substr($utente, 0, 60), $azione, mb_substr($oggetto, 0, 255), $ref, mb_substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45), mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255)]);
}
/** Documenti della squadra da aprire prima della presa in carico (allegati e schemi segnaletici) con l'indicazione di quelli già aperti dall'utente. */
function sg_da_aprire(int $sid, string $utente): array
{
    $aperti = []; $st = db()->prepare("SELECT azione, ref_id FROM str_prog_log WHERE squadra_id = ? AND utente = ? AND azione IN ('allegato', 'schema')"); $st->execute([$sid, $utente]);
    foreach ($st as $r) $aperti[$r['azione'] . $r['ref_id']] = true;
    $L = [];
    foreach (sq_allegati_squadra($sid) as $a) $L[] = ['tipo' => 'allegato', 'id' => (int)$a['id'], 'nome' => $a['nome'], 'origine' => $a['origine'], 'aperto' => isset($aperti['allegato' . $a['id']])];
    foreach (db()->query("SELECT r.id, r.codice, r.descrizione FROM str_prog_segn p JOIN str_segn_righe r ON r.id = p.riga_id WHERE p.squadra_id = $sid ORDER BY p.ordine, r.ordine") as $r)
        $L[] = ['tipo' => 'schema', 'id' => (int)$r['id'], 'nome' => 'Schema ' . $r['codice'] . ' · ' . $r['descrizione'], 'aperto' => isset($aperti['schema' . $r['id']])];
    return $L;
}
/**
 * Documenti da leggere della squadra: allegati della programmazione e documenti del cantiere programmato, del suo accordo quadro, attuativo e ODL
 * (caricati nella loro scheda o collegati dalla gestione documentale). Le foto dei lavori non sono documenti da leggere.
 */
function sq_allegati_squadra(int $sid): array
{
    $foto = function_exists('prg_foto_ids') && tabella_esiste('str_prog_versioni') ? implode(',', prg_foto_ids() ?: [0]) : '0';
    $O = ['str_prog' => [$sid, '']];
    $k = db()->query("SELECT k.id, k.aq_id, k.att_id, k.odl_id FROM v_str_prog_squadre s JOIN v_cantieri_strade k ON k.id = s.cantiere_id WHERE s.id = $sid")->fetch();
    if ($k) foreach (['str_cantiere' => ['id', 'Cantiere'], 'str_aq' => ['aq_id', 'Accordo quadro'], 'str_att' => ['att_id', 'Attuativo'], 'str_odl' => ['odl_id', 'ODL']] as $t => [$c, $l]) if ((int)$k[$c]) $O[$t] = [(int)$k[$c], $l];
    $w = []; $wl = [];
    foreach ($O as $t => [$id]) { $w[] = "(a.tipo = '$t' AND a.ref_id = $id)"; if ($t !== 'str_prog') $wl[] = "(l.oggetto = '$t' AND l.ref_id = $id)"; }
    $link = $wl && tabella_esiste('allegati_link') ? ' OR a.id IN (SELECT l.allegato_id FROM allegati_link l WHERE ' . implode(' OR ', $wl) . ')' : '';
    $L = [];
    foreach (db()->query('SELECT a.id, a.nome, a.tipo, a.file, a.mime FROM allegati a WHERE (' . implode(' OR ', $w) . "$link) AND (a.categoria_id IS NULL OR a.categoria_id NOT IN ($foto)) ORDER BY a.tipo = 'str_prog' DESC, a.id") as $a)
        $L[(int)$a['id']] = $a + ['origine' => $O[$a['tipo']][1] ?? 'Documento'];
    return array_values($L);
}
/** Allegato tra i documenti della squadra (null se non è suo). */
function sq_allegato_squadra(int $sid, int $id): ?array
{
    foreach (sq_allegati_squadra($sid) as $a) if ((int)$a['id'] === $id) return db()->query('SELECT * FROM allegati WHERE id = ' . $id)->fetch() ?: null;
    return null;
}
/** Simbolo di un punto del cantiere per stampe e anteprime: cartelli veri (immagini dagli schemi ASPI) o segni neutri per i punti che non sono cartelli. $px: altezza. */
function geo_simbolo(string $p, string $corsia = '', int $px = 34): string
{
    $sx = !in_array($corsia, ['sorpasso'], true);   // corsie di destra chiuse: passaggio obbligatorio a sinistra
    switch ($p) {
        case 'rientro': return '<img src="assets/segnale_favorire_rientro.png" alt="favorire il rientro" style="height:' . $px . 'px">';
        case 'lavori': return '<img src="assets/segnale_lavori_in_corso.png" alt="lavori in corso" style="height:' . (int)round($px * 0.8) . 'px">';
        case 'testata': return '<svg viewBox="0 0 24 24" style="height:' . (int)round($px * 0.75) . 'px"><circle cx="12" cy="12" r="11" fill="#1a5fb4" stroke="#fff" stroke-width="1.4"/>'
            . ($sx ? '<path d="M16.5 7.5 L9.5 14.5" stroke="#fff" stroke-width="2.8"/><path d="M6.5 11 L6.5 17.5 L13 17.5 Z" fill="#fff"/>' : '<path d="M7.5 7.5 L14.5 14.5" stroke="#fff" stroke-width="2.8"/><path d="M17.5 11 L17.5 17.5 L11 17.5 Z" fill="#fff"/>') . '</svg>';
        case 'integrativo': return '<svg viewBox="0 0 40 24" style="height:' . (int)round($px * 0.7) . 'px"><rect x="2" y="6" width="26" height="12" rx="2" fill="#eee" stroke="#333"/><rect x="28" y="9" width="9" height="9" rx="2" fill="#eee" stroke="#333"/>'
            . '<rect x="4" y="2" width="14" height="9" fill="#222"/><path d="M7 6.5 h6 l-2 -2 m2 2 l-2 2" stroke="#ffd400" stroke-width="1.4" fill="none"/><circle cx="9" cy="19" r="3" fill="#333"/><circle cx="31" cy="19" r="3" fill="#333"/><circle cx="21" cy="3.5" r="2" fill="#f5a400"/></svg>';
        case 'lavoro': return '<svg viewBox="0 0 24 24" style="height:' . (int)round($px * 0.6) . 'px"><path d="M12 2 L22 12 L12 22 L2 12 Z" fill="#222"/><circle cx="12" cy="12" r="3" fill="#fff"/></svg>';
        case 'fine': return '<svg viewBox="0 0 24 24" style="height:' . (int)round($px * 0.6) . 'px"><path d="M5 2 v20" stroke="#222" stroke-width="2"/><path d="M6 3 h14 v10 h-14 Z" fill="#fff" stroke="#222"/><path d="M6 3h3.5v3.3h-3.5zM13 3h3.5v3.3h-3.5zM9.5 6.3h3.5v3.4h-3.5zM16.5 6.3h3.5v3.4h-3.5zM6 9.7h3.5v3.3h-3.5zM13 9.7h3.5v3.3h-3.5z" fill="#222"/></svg>';
    }
    return '';
}
/** Tabella dei punti del cantiere (nel verso di marcia) per le stampe. $geo: sg_geo_json. */
function geo_punti_html(array $geo): string
{
    $h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); $r = '';
    foreach (GEO_PUNTI as $p => [$nome]) { $q = $geo['punti'][$p] ?? null; if (!$q || ($q['km'] === '' && $q['coord'] === '')) continue;
        $r .= '<tr><td style="text-align:center;width:60px">' . geo_simbolo($p, (string)($geo['corsia'] ?? ''), 30) . '</td><td>' . $h($nome) . '</td><td><b>' . $h($q['km'] !== '' ? 'km ' . $q['km'] : '') . '</b></td><td>'
            . ($q['coord'] !== '' ? '<a href="https://www.google.com/maps?q=' . $h(str_replace(' ', '', $q['coord'])) . '">' . $h($q['coord']) . '</a> · <a href="https://www.google.com/maps/@?api=1&amp;map_action=pano&amp;viewpoint=' . $h(str_replace(' ', '', $q['coord'])) . '">Street View</a>' : '') . '</td></tr>'; }
    return $r ? '<table class="punti">' . $r . '</table>' : '';
}
/** Configurazione del committente per la divisione Strade: portale Autostrade (AGE) e email per la richiesta di apertura SIV. */
function comm_cfg(int $cid): array
{
    static $M = []; if (isset($M[$cid])) return $M[$cid];
    $r = $cid && tabella_esiste('str_committenti_cfg') ? db()->query("SELECT * FROM str_committenti_cfg WHERE cliente_id = $cid")->fetch() : null;
    return $M[$cid] = ['age' => (bool)($r['portale_age'] ?? false), 'siv' => (string)($r['siv_email'] ?? ''), 'sivRichiesto' => !empty($r['siv_richiesto']) || (string)($r['siv_email'] ?? '') !== ''];
}
/** Il committente usa il portale Autostrade (e il collegamento è impostato). */
function comm_age(int $cid): bool { return comm_cfg($cid)['age'] && age_attivo(); }
/** Committente del cantiere di una squadra. */
function sq_committente(int $sid): int { return (int)db()->query("SELECT k.cliente_id FROM v_str_prog_squadre s JOIN cantieri k ON k.id = s.cantiere_id WHERE s.id = $sid")->fetchColumn(); }
/** Famiglia della barriera (tipologico) per il supporto dei cartelli. */
function barriera_famiglia(string $smp): string
{
    $s = strtolower($smp);
    if (str_starts_with($s, 'nj')) return 'New Jersey in calcestruzzo';
    if (preg_match('/^3n/', $s)) return 'Guardrail metallico a tripla onda';
    if (preg_match('/^2n/', $s)) return 'Guardrail metallico a doppia onda';
    return ['muro' => 'Muro', 'varco' => 'Varco (barriera amovibile)', 'integrata' => 'Barriera integrata (antirumore)', 'assorbitore' => 'Attenuatore d\'urto', 'assenza' => 'Senza barriera', 'rete' => 'Rete'][$s] ?? ($smp !== '' ? $smp : 'Non indicata');
}
/** Barriere sul margine sinistro dal «lavori in corso» alla testata (tipologici per i supporti dei cartelli), per le stampe. */
function geo_barriere_html(array $B): string
{
    if (!$B) return ''; $h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); $r = '';
    foreach ($B as $b) $r .= '<tr><td>km ' . $h(km_testo($b['da'])) . ' – ' . $h(km_testo($b['a'])) . '</td><td><b>' . $h($b['famiglia']) . '</b></td><td>' . $h(trim($b['codice'] . ' ' . ($b['filare'] !== '' ? mb_strtolower($b['filare']) : '') . ($b['posa'] !== '' ? ', su ' . $b['posa'] : ''))) . '</td><td>' . $h($b['descrizione']) . '</td></tr>';
    return '<p style="margin:4px 0 1px"><b>Margine sinistro (spartitraffico) dal «lavori in corso» alla testata</b> — tipologici di barriera per i supporti dei cartelli</p><table class="punti">' . $r . '</table>';
}


/* ---------------- v233: catena dei cartelli degli schemi e posizionamento cartello per cartello ---------------- */
/** Elementi della catena di uno schema (nel verso di marcia): nome, «cartello» (va posizionato a bordo strada) o «punto» (in carreggiata). */
const SG_ELEMENTI = [
    'integrativa' => ['Segnaletica integrativa di presegnalazione', 'cartello'], 'lavori' => ['Lavori (primo segnale)', 'cartello'], 'limite' => ['Limite di velocità', 'cartello'],
    'sorpasso' => ['Divieto di sorpasso (con limite)', 'cartello'], 'preavviso' => ['Preavviso di corsie chiuse o deviazione', 'cartello'], 'uscita' => ['Uscita obbligatoria', 'cartello'],
    'altro' => ['Altro segnale', 'cartello'], 'raccordo' => ['Inizio del raccordo obliquo', 'punto'], 'freccia' => ['Prima freccia della testata', 'punto'],
    'testata' => ['Ultima freccia della testata', 'punto'], 'cavalletto' => ['Cavalletto (barriera con lampada)', 'punto'], 'zona' => ['Zona di lavoro (lunghezza variabile)', 'punto'],
    'fine' => ['Fine delle prescrizioni', 'cartello'],
];
const SG_LATI = ['ent' => 'destra e sinistra', 'dx' => 'destra', 'sx' => 'sinistra', '' => 'in carreggiata'];
/** Catene di base degli schemi del Disciplinare ASPI rev. 03/2025 (distanze del righello delle tavole). [elemento, metri dal precedente, valore, lato]. */
const SG_CATENA_RIDUZIONE = [['lavori', 0, '', 'ent'], ['limite', 120, '110', 'ent'], ['limite', 120, '90', 'ent'], ['preavviso', 120, '350 m', 'ent'], ['sorpasso', 120, '60', 'ent'], ['preavviso', 120, '100 m', 'ent'],
    ['raccordo', 60, '', ''], ['freccia', 36, '', ''], ['testata', 108, '', ''], ['cavalletto', 36, '', ''], ['zona', null, '', ''], ['fine', 48, '', 'dx']];
const SG_CATENE_BASE = [
    'F.2' => SG_CATENA_RIDUZIONE, 'F.3' => SG_CATENA_RIDUZIONE, 'F.14' => SG_CATENA_RIDUZIONE, 'F.18' => SG_CATENA_RIDUZIONE,
    'F.15' => [['integrativa', 0, '', 'dx'], ['lavori', 300, '', 'dx'], ['limite', 120, '110', 'dx'], ['limite', 120, '90', 'dx'], ['integrativa', 120, '', 'dx'], ['preavviso', 120, '', 'dx'], ['sorpasso', 120, '90', 'dx'],
        ['preavviso', 120, '', 'dx'], ['preavviso', 240, '100 m', 'dx'], ['raccordo', 60, '', ''], ['freccia', 36, '', ''], ['testata', 108, '', ''], ['cavalletto', 36, '', ''], ['zona', null, '', ''], ['fine', 48, '', 'dx']],
    'F.16' => [['lavori', 0, '', 'ent'], ['limite', 120, '110', 'ent'], ['limite', 120, '90', 'ent'], ['preavviso', 120, '350 m', 'ent'], ['sorpasso', 120, '90', 'ent'], ['preavviso', 120, '100 m', 'ent'],
        ['raccordo', 60, '', ''], ['freccia', 36, '', ''], ['testata', 108, '', ''], ['cavalletto', 36, '', ''], ['preavviso', 60, '', 'ent'], ['sorpasso', 120, '60', 'ent'], ['preavviso', 96, '100 m', 'ent'],
        ['raccordo', 60, '', ''], ['freccia', 36, '', ''], ['testata', 108, '', ''], ['cavalletto', 36, '', ''], ['zona', null, '', ''], ['fine', 48, '', 'dx']],
    'F.4' => [['lavori', 0, '', 'ent'], ['limite', 120, '110', 'ent'], ['limite', 120, '90', 'ent'], ['preavviso', 120, '250 m', 'ent'], ['sorpasso', 120, '60', 'ent'], ['preavviso', 120, '100 m', 'ent'],
        ['raccordo', 60, '', ''], ['freccia', 36, '', ''], ['testata', 108, '', ''], ['cavalletto', 36, '', ''], ['limite', 96, '40', 'ent'], ['preavviso', 96, '', 'ent'], ['freccia', 36, '', ''],
        ['testata', 108, '', ''], ['cavalletto', 36, '', ''], ['zona', null, '', ''], ['fine', 48, '', 'dx']],
    'F.36' => [['integrativa', 0, '', 'dx'], ['lavori', 300, '', 'ent'], ['limite', 120, '110', 'ent'], ['limite', 120, '110', 'ent'], ['integrativa', 120, '', 'ent'], ['preavviso', 120, '800 m', 'ent'],
        ['limite', 120, '110', 'ent'], ['preavviso', 120, '350 m', 'ent'], ['preavviso', 240, '100 m', 'ent'], ['raccordo', 60, '', ''], ['freccia', 36, '', ''], ['testata', 108, '', ''], ['cavalletto', 36, '', ''],
        ['preavviso', 120, '350 m', 'ent'], ['sorpasso', 120, '60', 'ent'], ['preavviso', 120, '100 m', 'ent'], ['raccordo', 60, '', ''], ['freccia', 36, '', ''], ['testata', 108, '', ''], ['cavalletto', 36, '', ''],
        ['zona', null, '', ''], ['fine', 48, '', 'dx']],
    'F.12' => [['lavori', 0, '', 'ent'], ['limite', 120, '110', 'ent'], ['limite', 120, '90', 'ent'], ['preavviso', 120, '', 'ent'], ['sorpasso', 120, '60', 'ent'], ['preavviso', 120, '100 m', 'ent'],
        ['raccordo', 60, '', ''], ['freccia', 36, '', ''], ['testata', 108, '', ''], ['cavalletto', 36, '', ''], ['uscita', 96, '', 'dx'], ['limite', 240, '60', 'dx'], ['limite', 120, '40', 'dx'], ['uscita', 120, '', 'dx'],
        ['zona', null, '', ''], ['fine', 120, '', 'dx']],
];
/** Catena dello schema dall'input: elenco ordinato di elementi validi; null se vuota. */
function sg_catena_input($c): ?string
{
    if (!is_array($c)) return null; $o = [];
    foreach ($c as $x) { $e = (string)($x['e'] ?? ''); if (!isset(SG_ELEMENTI[$e])) continue;
        $d = $e === 'zona' || ($x['d'] ?? '') === '' || ($x['d'] ?? null) === null ? null : max(0, min(5000, (int)$x['d']));
        if (!$o) $d = 0;
        $y = ['e' => $e, 'd' => $d, 'v' => mb_substr(trim((string)($x['v'] ?? '')), 0, 20), 'lato' => isset(SG_LATI[$x['lato'] ?? '']) ? (string)$x['lato'] : ''];
        foreach (['x', 'y'] as $k) if (isset($x[$k]) && is_numeric($x[$k])) $y[$k] = round(max(0, min(1, (float)$x[$k])), 4);
        $o[] = $y; }
    return $o ? json_encode($o, JSON_UNESCAPED_UNICODE) : null;
}
/** Metri dal primo segnale «lavori» all'ultima freccia dell'ultima testata (null se la catena non li ha). */
function sg_catena_dist(?array $c): ?int
{
    if (!$c) return null; $s = 0; $l = null; $t = null;
    foreach ($c as $x) { if ($x['e'] === 'zona') break; $s += (int)($x['d'] ?? 0); if ($x['e'] === 'lavori' && $l === null) $l = $s; if ($x['e'] === 'testata') $t = $s; }
    return $l !== null && $t !== null && $t > $l ? $t - $l : null;
}
/** Metri dal primo elemento della catena (es. segnaletica integrativa) al segnale «lavori»: il «favorire il rientro» va prima del primo elemento. */
function sg_catena_pre(?array $c): int
{
    $s = 0; foreach ($c ?: [] as $i => $x) { if ($i) $s += (int)($x['d'] ?? 0); if ($x['e'] === 'lavori') return $s; }
    return 0;
}
/** v233: colonne della catena e del posizionamento dei cartelli; catene di base degli schemi ASPI (solo se la distanza coincide con quella già registrata). */
function sg_catene_tabelle(PDO $pdo): void
{
    if (!colonna_esiste('str_segn_righe', 'catena')) $pdo->exec('ALTER TABLE str_segn_righe ADD catena TEXT NULL AFTER posizioni');
    if (!colonna_esiste('str_prog_squadre', 'cartelli')) { $pdo->exec('ALTER TABLE str_prog_squadre ADD cartelli MEDIUMTEXT NULL AFTER pos_tratto'); riorg_vista_genere($pdo, 'programmazione'); }
    if (!colonna_esiste('str_autostrade', 'limite')) $pdo->exec('ALTER TABLE str_autostrade ADD limite SMALLINT NULL AFTER km_fine');
    $n = 0;
    foreach ($pdo->query("SELECT r.id, r.codice, r.dist_lavori FROM str_segn_righe r JOIN str_segn_doc d ON d.id = r.doc_id WHERE d.codice LIKE 'ASPI%' AND r.catena IS NULL")->fetchAll() as $r) {
        $cod = strtoupper(trim((string)$r['codice'])); if (!isset(SG_CATENE_BASE[$cod])) continue;
        $c = array_map(fn($x) => ['e' => $x[0], 'd' => $x[1], 'v' => $x[2], 'lato' => $x[3]], SG_CATENE_BASE[$cod]); $dist = sg_catena_dist($c);
        if ($r['dist_lavori'] !== null && (int)$r['dist_lavori'] !== $dist) continue;   // distanza già registrata diversa: la catena si scrive a mano
        $pdo->prepare('UPDATE str_segn_righe SET catena = ?, dist_lavori = ? WHERE id = ?')->execute([json_encode($c, JSON_UNESCAPED_UNICODE), $dist, $r['id']]); $n++;
    }
    if ($n) $pdo->prepare("INSERT INTO registro (utente, azione, dettaglio) VALUES ('sistema', 'sg_catene', ?)")->execute(["catene di base scritte su $n schemi ASPI"]);
}
/** Posizionamento dei cartelli salvato per la squadra (km di ogni elemento degli schemi, titolo, fine dei lavori, limite della tratta, chiusure di stazioni). */
function sg_cartelli_input(array $in): string
{
    $km = fn($v) => ($v === null || $v === '') ? null : (is_numeric($v) ? round((float)$v, 3) : (preg_match('/^\s*(\d+)\s*[+.,]\s*(\d{1,3})\s*$/', (string)$v, $m) ? round((int)$m[1] + (int)str_pad($m[2], 3, '0') / 1000, 3) : errore('Km non valido: ' . $v)));
    $o = ['titolo' => mb_substr(trim((string)($in['titolo'] ?? '')), 0, 200), 'fineLavori' => $km($in['fineLavori'] ?? null), 'limite' => ($in['limite'] ?? '') === '' ? null : max(30, min(130, (int)$in['limite'])),
        'stazioni' => mb_substr(trim((string)($in['stazioni'] ?? '')), 0, 300), 'schemi' => []];
    foreach ((array)($in['schemi'] ?? []) as $rid => $L) { $rid = (int)$rid; if (!$rid) continue;
        foreach ((array)$L as $x) $o['schemi'][$rid][] = ['i' => (int)($x['i'] ?? 0), 'km' => $km($x['km'] ?? null), 'v' => mb_substr(trim((string)($x['v'] ?? '')), 0, 20), 'man' => empty($x['man']) ? 0 : 1, 'vm' => empty($x['vm']) ? 0 : 1, 'nota' => mb_substr(trim((string)($x['nota'] ?? '')), 0, 200)]; }
    return json_encode($o, JSON_UNESCAPED_UNICODE);
}
/** Misure integrative per durata e tipo di cantiere (Disciplinare ASPI rev. 03/2025, DdS 4/2025 e 8/2024): solo quelle con la regola scritta nei documenti. */
function sg_misure(array $s, array $schemi, ?array $P = null): array
{
    static $PC = null; $P = $P ?? ($PC ??= sg_parametri(AZ())); $gc = (int)$P['giorni_coni']; $gl = (int)$P['giorni_lunghi'];
    $g = fn($d) => $d ? strtotime($d) : null; $i = $g($s['inizioData'] ?? $s['data'] ?? null); $f = $g($s['fineData'] ?? null) ?: $i;
    $gg = $i ? max(1, (int)round(($f - $i) / 86400) + (($s['fineOra'] ?? '') !== '' && ($s['inizioOra'] ?? '') !== '' && $s['fineOra'] < $s['inizioOra'] ? 0 : 1)) : 1;
    $rid = (bool)array_filter($schemi, fn($r) => in_array($r['intervento'] ?? '', ['chiusura_corsia', 'chiusura_carreggiata', 'flesso', 'deviazione', 'deviazione_parziale'], true) && !in_array('emergenza', $r['chiuse'] ?? [], true));
    $gt = fn($n) => $n . ($n === 1 ? ' giorno' : ' giorni');
    $M = [];
    $M[] = $gg <= $gc ? 'Durata ' . $gt($gg) . ': delimitazione con coni.' : 'Durata ' . $gt($gg) . ': delimitazione con delineatori flessibili (oltre ' . $gt($gc) . ').';
    if ($gg > $gl) { $M[] = 'Oltre ' . $gt($gl) . ': segnaletica orizzontale temporanea gialla.'; $M[] = 'Oltre ' . $gt($gl) . ': dispositivi luminosi con alimentazione fotovoltaica (DdS 8/2024).'; }
    if ($rid) $M[] = $gg > $gc ? 'Segnaletica integrativa di presegnalazione: «lavori a 3 km – possibili code – favorire il rientro da destra».' : 'Segnaletica integrativa di presegnalazione: «favorire il rientro da destra».';
    if ($rid && $gg > $gc) $M[] = 'Oltre ' . $gt($gc) . ', con personale nel cantiere: dissuasore con misuratore radar della velocità sul margine destro, nei restringimenti (Disciplinare 7.6).';
    if ($rid) $M[] = 'Cavalletto dopo ogni testata e ripetuto ogni ' . (int)$P['cavalletti'] . ' m nella corsia chiusa adiacente al traffico (non oltre la testata successiva).';
    if ((int)$P['franco'] > 0) $M[] = 'Zona di lavoro ad almeno ' . (int)$P['franco'] . ' m dalla fine del raccordo obliquo, ove possibile (Disciplinare 7.5).';
    return ['giorni' => $gg, 'misure' => $M];
}
