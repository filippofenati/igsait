<?php
/**
 * Lavori stradali: magazzini e movimenti dei materiali (BT: magazzino → mezzo; prestazione: mezzo → cantiere), timbrature geolocalizzate
 * dei dipendenti (link personale da smartphone), schede di sicurezza del caposquadra («3 minuti per la sicurezza» e checklist),
 * dati GPS dei mezzi, verifica delle ore in control room (prestazione / timbrature / GPS) e ore scelte per presenze, paghe e costi.
 */
declare(strict_types=1);

const PR_MAGAZZINI_BASE = ['Ravenna', 'Olgiate Olona', 'Romagnano Sesia', 'Valsamoggia', 'Fiesso Umbertiano'];
const PR_TZ = 'Europe/Rome';

/** Schede di sicurezza: domande (codice => testo) e tipo di risposta. */
const SIC_3MIN = [
    'titolo' => '3 minuti per la sicurezza',
    'intestazione' => ['gruppo' => 'Gruppo / appaltatore', 'societa' => 'Nome società', 'luogo' => 'Luogo (km o area di cantiere)', 'affidataria' => 'Impresa affidataria', 'esecutrice' => 'Impresa esecutrice', 'lavorazione' => 'Lavorazione', 'ruolo' => 'Compilato da (ruolo)'],
    'sezioni' => [
        ['titolo' => 'Argomenti', 'risposte' => ['fatto' => 'Fatto'], 'note' => true, 'domande' => [
            'a1' => 'Riflessione sui rischi e modalità esecutive dell\'attività riportati sui documenti di valutazione del rischio (POS/DVR/PSC, etc.) ed eventuali allegati specifici',
            'a2' => 'Rispetto di tutti gli inderogabili: utilizzo dei DPI obbligatori; completezza, corretto posizionamento e piena efficienza della segnaletica di cantiere; efficienza di macchine, mezzi d\'opera e attrezzature; housekeeping; protezione e segnalazione degli scavi']],
        ['titolo' => 'Controllo gestione rischi', 'risposte' => ['np' => 'Non presente', 'pg' => 'Presente e gestito'], 'domande' => [
            'r1' => 'Autorizzazione manovre e identificazione personale', 'r2' => 'Interferenze con servizi aerei e sottoservizi', 'r3' => 'Interferenze con altre lavorazioni o con aree interne/esterne al cantiere',
            'r4' => 'Rischio movimentazione manuale dei carichi', 'r5' => 'Rischio di investimento da veicoli circolanti nell\'area di cantiere o da utenti terzi', 'r6' => 'Rischio di ambienti confinati',
            'r7' => 'Rischio di caduta/seppellimento all\'interno di uno scavo aperto', 'r8' => 'Rischio di caduta dall\'alto', 'r9' => 'Rischio movimentazione meccanica dei carichi/caduta materiali dall\'alto',
            'r10' => 'Rischio di inciampo e scivolamento', 'r11' => 'Rischio di incendio o esplosione', 'r12' => 'Rischio di elettrocuzione', 'r13' => 'Rischio di esposizione all\'uso di sostanze chimiche',
            'r14' => 'Rischio urti, colpi, impatti, compressioni, schizzi, schegge, etc.', 'r15' => 'Rischio di condizioni meteorologiche avverse', 'r16' => 'Altro']],
    ],
    'testi' => ['appunti' => 'Spazio per gli appunti della squadra: punti di attenzione, segnalazioni o proposte da condividere con il responsabile'],
    'chiusura' => 'Ok, fatto tutto! Ora puoi procedere con le attività (attivate tutte le misure di sicurezza).',
];
const SIC_CHECK = [
    'titolo' => 'Checklist 3 minuti',
    'intestazione' => ['impresa' => 'Impresa', 'ruolo' => 'Ruolo', 'attivita' => 'Descrizione attività', 'durata' => 'Durata prevista del cantiere (≤ 2 gg / ≥ 3 gg / > 7 gg)', 'schema' => 'Schema disciplinare'],
    'sezioni' => [
        ['titolo' => '1ª fase – Preparazione all\'attività: caratteristiche del cantiere', 'risposte' => ['si' => 'SI', 'no' => 'NO', 'na' => 'NA'], 'domande' => [
            'c1' => 'Si conosce la lunghezza della tratta da cantierizzare?', 'c2' => 'È necessario applicare lo schema di presegnalamento?', 'c3' => 'È previsto l\'uso del carrello di presegnalamento? (fig. II 400)']],
        ['titolo' => '1ª fase – Materiali e dotazioni', 'risposte' => ['si' => 'SI', 'no' => 'NO', 'na' => 'NA'], 'domande' => [
            'm1' => 'Disponi del numero sufficiente di cartelli, supporti, cavalletti, pali, elementi di aggancio e sacchetti di appesantimento per tutti gli schemi da applicare?',
            'm2' => 'Sono state verificate la quantità, la qualità e l\'efficienza di cartelli, lampade, cavalletti, coni/delineatori per la corretta estensione del cantiere?',
            'm3' => 'Tutto il materiale è disposto correttamente sul furgone per scarico lato sicurezza e ordine di installazione?']],
        ['titolo' => '2ª fase – Prima di chiamare la sala radio: squadra e DPI', 'risposte' => ['si' => 'SI', 'no' => 'NO', 'na' => 'NA'], 'domande' => [
            's1' => 'La squadra è numericamente adeguata? (numero, qualifiche ed addetti emergenze)',
            's2' => 'Tutti i DPI obbligatori sono indossati correttamente e in buono stato (elmetto, sottogola, visiera/occhiali, scarpe antinfortunistiche, tuta alta visibilità classe 3)?',
            's3' => 'Verificata la validità delle autorizzazioni a manovra di tutti gli operatori?']],
        ['titolo' => '2ª fase – Mezzi e attrezzature', 'risposte' => ['si' => 'SI', 'no' => 'NO', 'na' => 'NA'], 'domande' => [
            'v1' => 'Mezzo di presegnalamento ≥ 35 q.li è presente, se previsto?', 'v2' => 'Tutti i dispositivi dei veicoli aziendali sono funzionanti (girofari, cicalini retromarcia, indicatori, PMV, telecamere)?']],
        ['titolo' => '2ª fase – Organizzazione del cantiere', 'risposte' => ['si' => 'SI', 'no' => 'NO', 'na' => 'NA'], 'domande' => [
            'o1' => 'È stato informato lo sbandieratore sulla posizione corretta e sulla modalità di attuazione del presegnalamento?',
            'o2' => 'Lo schema è totalmente applicabile nella tratta? Hai verificato eventuali anomalie (curve, dislivelli, visibilità)?', 'o3' => 'Hai ricevuto e recepito il verbale di coordinamento?',
            'o4' => 'Sono stati informati tutti i lavoratori sui contenuti del verbale di coordinamento e sulle imprese autorizzate all\'ingresso?', 'o5' => 'È chiaro il preposto responsabile della cantierizzazione (se più imprese)?',
            'o6' => 'È chiara a tutta la squadra la procedura in caso di maltempo o variazioni traffico?', 'o7' => 'È stata definita una modalità di comunicazione interna tra lavoratori durante le fasi dell\'attività?']],
    ],
    'testi' => ['commenti' => 'Commenti'],
    'chiusura' => 'Se tutto ok e nessun «NO» in checklist, contatta la Sala Radio!',
];
/** Fase 3 della checklist (a fine attività, facoltativa alla timbratura di fine). */
const SIC_CHECK3 = [
    'titolo' => 'Checklist – 3ª fase: chiudiamo il cerchio',
    'intestazione' => [],
    'sezioni' => [['titolo' => 'Analizziamo le attività anche quando vanno bene', 'risposte' => ['si' => 'SI', 'no' => 'NO'], 'domande' => [
        'f1' => 'Durante la posa o la rimozione della segnaletica ci sono stati degli imprevisti, dei cambiamenti rispetto a quello che si pensava o rispetto a quanto previsto/progettato?']]],
    'testi' => ['descrizione' => 'Se «SI» descrivilo brevemente (poi contatta il servizio di prevenzione e protezione per la parte successiva)'],
    'chiusura' => 'Condividi la tua esperienza al CSE/HSE: la tua attenzione è importante.',
];
function sic_moduli(): array { return ['3minuti' => SIC_3MIN, 'checklist' => SIC_CHECK, 'checklist3' => SIC_CHECK3]; }

function pr_tabelle_crea(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_magazzini (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, nome VARCHAR(100) NOT NULL, indirizzo VARCHAR(200) NOT NULL DEFAULT '',
      latitudine DECIMAL(9,6) NULL, longitudine DECIMAL(9,6) NULL, note TEXT NULL, attivo TINYINT(1) NOT NULL DEFAULT 1, UNIQUE KEY uk_mag (azienda_id, nome), CONSTRAINT fk_mag_az FOREIGN KEY (azienda_id) REFERENCES aziende(id)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_bt (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, anno SMALLINT NOT NULL, numero INT NOT NULL, data DATE NOT NULL, tipo VARCHAR(12) NOT NULL DEFAULT 'bt',
      magazzino_id INT NULL, mezzo_id INT NULL, caposquadra_id INT NULL, note TEXT NULL, creato DATETIME NOT NULL, creato_da VARCHAR(60) NOT NULL DEFAULT '', aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
      UNIQUE KEY uk_bt (azienda_id, tipo, anno, numero), CONSTRAINT fk_bt_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_bt_mag FOREIGN KEY (magazzino_id) REFERENCES str_magazzini(id),
      CONSTRAINT fk_bt_mz FOREIGN KEY (mezzo_id) REFERENCES mezzi(id), CONSTRAINT fk_bt_cs FOREIGN KEY (caposquadra_id) REFERENCES str_dipendenti(id) ON DELETE SET NULL) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_bt_righe (id INT AUTO_INCREMENT PRIMARY KEY, bt_id INT NOT NULL, articolo_id INT NOT NULL, quantita DECIMAL(12,3) NOT NULL, note VARCHAR(255) NOT NULL DEFAULT '', ordine SMALLINT NOT NULL DEFAULT 0,
      CONSTRAINT fk_btr_bt FOREIGN KEY (bt_id) REFERENCES str_bt(id) ON DELETE CASCADE, CONSTRAINT fk_btr_art FOREIGN KEY (articolo_id) REFERENCES articoli(id)) $T");
    // movimenti: da / a (magazzino, mezzo, cantiere, esterno) — la giacenza di un luogo è entrate − uscite
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_movimenti (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, data DATE NOT NULL, articolo_id INT NOT NULL, quantita DECIMAL(12,3) NOT NULL,
      da_tipo VARCHAR(10) NOT NULL, da_id INT NOT NULL DEFAULT 0, a_tipo VARCHAR(10) NOT NULL, a_id INT NOT NULL DEFAULT 0, doc_tipo VARCHAR(12) NOT NULL, doc_id INT NOT NULL, note VARCHAR(255) NOT NULL DEFAULT '',
      creato DATETIME NOT NULL, creato_da VARCHAR(60) NOT NULL DEFAULT '', KEY k_mov_doc (doc_tipo, doc_id), KEY k_mov_da (da_tipo, da_id, articolo_id), KEY k_mov_a (a_tipo, a_id, articolo_id),
      CONSTRAINT fk_mov_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_mov_art FOREIGN KEY (articolo_id) REFERENCES articoli(id)) $T");
    // dipendente: utente del programma, caposquadra, luogo fisso di timbratura, link personale
    if (!colonna_esiste('str_dipendenti', 'utente_id')) $pdo->exec("ALTER TABLE str_dipendenti ADD utente_id INT NULL, ADD caposquadra TINYINT(1) NOT NULL DEFAULT 0, ADD timbra_fisso TINYINT(1) NOT NULL DEFAULT 0,
      ADD timbra_luogo VARCHAR(150) NOT NULL DEFAULT '', ADD timbra_lat DECIMAL(9,6) NULL, ADD timbra_lon DECIMAL(9,6) NULL, ADD token_timbra VARCHAR(40) NULL, ADD UNIQUE KEY uk_dip_tok (token_timbra),
      ADD CONSTRAINT fk_dip_ut FOREIGN KEY (utente_id) REFERENCES utenti(id) ON DELETE SET NULL");
    foreach (['mezzi', 'attrezzature'] as $t) if (!colonna_esiste($t, 'costo_orario')) $pdo->exec("ALTER TABLE $t ADD costo_orario DECIMAL(10,4) NULL");
    if (!colonna_esiste('mezzi', 'furgone')) $pdo->exec('ALTER TABLE mezzi ADD furgone TINYINT(1) NOT NULL DEFAULT 0, ADD caposquadra_id INT NULL');
    if (!colonna_esiste('str_prestazioni', 'caposquadra_id') && !colonna_esiste('str_prestazioni', 'testa_id')) $pdo->exec('ALTER TABLE str_prestazioni ADD caposquadra_id INT NULL, ADD furgone_id INT NULL, ADD meteo_lat DECIMAL(9,6) NULL, ADD meteo_lon DECIMAL(9,6) NULL, ADD meteo_fonte VARCHAR(20) NOT NULL DEFAULT \'\'');
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_timbrature (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, dipendente_id INT NOT NULL, cantiere_id INT NULL, tipo VARCHAR(6) NOT NULL, quando DATETIME NOT NULL,
      lat DECIMAL(9,6) NULL, lon DECIMAL(9,6) NULL, precisione INT NULL, rif_lat DECIMAL(9,6) NULL, rif_lon DECIMAL(9,6) NULL, rif_luogo VARCHAR(150) NOT NULL DEFAULT '', distanza INT NULL, esito VARCHAR(12) NOT NULL,
      origine VARCHAR(10) NOT NULL DEFAULT 'link', note VARCHAR(255) NOT NULL DEFAULT '', annullata TINYINT(1) NOT NULL DEFAULT 0, registrata DATETIME NOT NULL, registrata_da VARCHAR(60) NOT NULL DEFAULT '',
      KEY k_tb_dip (dipendente_id, quando), KEY k_tb_az (azienda_id, quando), CONSTRAINT fk_tb_az FOREIGN KEY (azienda_id) REFERENCES aziende(id),
      CONSTRAINT fk_tb_dip FOREIGN KEY (dipendente_id) REFERENCES str_dipendenti(id) ON DELETE CASCADE, CONSTRAINT fk_tb_k FOREIGN KEY (cantiere_id) REFERENCES str_cantieri(id) ON DELETE SET NULL) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_sic_schede (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, modulo VARCHAR(12) NOT NULL, dipendente_id INT NOT NULL, cantiere_id INT NULL, data DATE NOT NULL, ora TIME NOT NULL,
      timbratura_id INT NULL, prestazione_id INT NULL, firma VARCHAR(150) NOT NULL DEFAULT '', esito VARCHAR(12) NOT NULL DEFAULT 'ok', creato DATETIME NOT NULL,
      KEY k_sic (azienda_id, data), KEY k_sic_dip (dipendente_id, data), CONSTRAINT fk_sic_az FOREIGN KEY (azienda_id) REFERENCES aziende(id),
      CONSTRAINT fk_sic_dip FOREIGN KEY (dipendente_id) REFERENCES str_dipendenti(id) ON DELETE CASCADE, CONSTRAINT fk_sic_k FOREIGN KEY (cantiere_id) REFERENCES str_cantieri(id) ON DELETE SET NULL,
      CONSTRAINT fk_sic_tb FOREIGN KEY (timbratura_id) REFERENCES str_timbrature(id) ON DELETE SET NULL, CONSTRAINT fk_sic_pr FOREIGN KEY (prestazione_id) REFERENCES str_prestazioni(id) ON DELETE SET NULL) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_sic_risposte (id INT AUTO_INCREMENT PRIMARY KEY, scheda_id INT NOT NULL, codice VARCHAR(20) NOT NULL, domanda VARCHAR(400) NOT NULL DEFAULT '', valore VARCHAR(20) NOT NULL DEFAULT '', testo TEXT NULL,
      KEY k_sicr (scheda_id), CONSTRAINT fk_sicr_s FOREIGN KEY (scheda_id) REFERENCES str_sic_schede(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_gps (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, mezzo_id INT NULL, targa VARCHAR(20) NOT NULL DEFAULT '', data DATE NOT NULL, inizio TIME NULL, fine TIME NULL,
      ore DECIMAL(5,2) NULL, km DECIMAL(9,1) NULL, autista VARCHAR(120) NOT NULL DEFAULT '', dipendente_id INT NULL, importato DATETIME NOT NULL, importato_da VARCHAR(60) NOT NULL DEFAULT '',
      KEY k_gps (azienda_id, data), KEY k_gps_dip (dipendente_id, data), CONSTRAINT fk_gps_az FOREIGN KEY (azienda_id) REFERENCES aziende(id),
      CONSTRAINT fk_gps_mz FOREIGN KEY (mezzo_id) REFERENCES mezzi(id) ON DELETE SET NULL, CONSTRAINT fk_gps_dip FOREIGN KEY (dipendente_id) REFERENCES str_dipendenti(id) ON DELETE SET NULL) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_ore_scelte (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, dipendente_id INT NOT NULL, data DATE NOT NULL, cantiere_id INT NULL, ore DECIMAL(5,2) NOT NULL,
      inizio TIME NULL, fine TIME NULL, pausa DECIMAL(4,2) NOT NULL DEFAULT 0, fonte VARCHAR(12) NOT NULL, note VARCHAR(255) NOT NULL DEFAULT '', scelto_il DATETIME NOT NULL, scelto_da VARCHAR(60) NOT NULL DEFAULT '',
      UNIQUE KEY uk_os (dipendente_id, data, cantiere_id), KEY k_os (azienda_id, data), CONSTRAINT fk_os_az FOREIGN KEY (azienda_id) REFERENCES aziende(id),
      CONSTRAINT fk_os_dip FOREIGN KEY (dipendente_id) REFERENCES str_dipendenti(id) ON DELETE CASCADE, CONSTRAINT fk_os_k FOREIGN KEY (cantiere_id) REFERENCES str_cantieri(id) ON DELETE SET NULL) $T");
}
function pr_inizializza(int $az): void
{
    if ((int)db()->query("SELECT COUNT(*) FROM str_magazzini WHERE azienda_id = $az")->fetchColumn()) return;
    $ins = db()->prepare('INSERT IGNORE INTO str_magazzini (azienda_id, nome) VALUES (?, ?)');
    foreach (PR_MAGAZZINI_BASE as $n) $ins->execute([$az, $n]);
}

/* ---------------- parametri delle presenze ---------------- */
function pr_cfg(int $az): array
{
    $c = json_decode(impostazione("str_presenze_$az", ''), true) ?: [];
    // notteDa–notteA: fascia notturna (vale per tutti); pausaNotte: da quali ore si toglie la pausa (diurne, notturne o in proporzione);
    // gpsPeriodico/gpsOre/gpsGiorni: posizione dall'app ogni gpsOre ore, solo mentre la timbratura è aperta, conservata gpsGiorni giorni
    return $c + ['raggio' => 300, 'sogliaPausa' => 6.5, 'pausa' => 1.0, 'tolleranza' => 0.25, 'notteDa' => '22:00', 'notteA' => '05:00', 'pausaNotte' => 'diurne',
        'gpsPeriodico' => 0, 'gpsOre' => 2, 'gpsGiorni' => 90];
}
const PR_PAUSA_NOTTE = ['diurne' => 'dalle ore diurne', 'notturne' => 'dalle ore notturne', 'proporzionale' => 'in proporzione tra diurne e notturne'];
/** Minuti nella fascia notturna tra due istanti (la fascia può passare la mezzanotte: 22:00–05:00 del giorno dopo). */
function pr_minuti_notte(DateTimeImmutable $a, DateTimeImmutable $b, array $cfg): int
{
    if ($b <= $a) return 0;
    $tz = new DateTimeZone(PR_TZ); $a = $a->setTimezone($tz); $b = $b->setTimezone($tz);
    [$h1, $m1] = array_map('intval', explode(':', (string)$cfg['notteDa'])); [$h2, $m2] = array_map('intval', explode(':', (string)$cfg['notteA']));
    $n = 0;
    for ($g = $a->setTime(0, 0)->modify('-1 day'); $g <= $b; $g = $g->modify('+1 day')) {
        $s = $g->setTime($h1, $m1); $e = $g->setTime($h2, $m2); if ($e <= $s) $e = $e->modify('+1 day');
        $x = $a > $s ? $a : $s; $y = $b < $e ? $b : $e;
        if ($y > $x) $n += intdiv($y->getTimestamp() - $x->getTimestamp(), 60);
    }
    return $n;
}
/** Ore lorde e lorde notturne, pausa da togliere → [diurne, notturne] nette, secondo il parametro pausaNotte. */
function pr_ripartisci(float $lorde, float $notteLorde, float $pausa, array $cfg): array
{
    $nl = min($notteLorde, $lorde); $dl = max(0, $lorde - $nl);
    switch ($cfg['pausaNotte'] ?? 'diurne') {
        case 'notturne': $pn = min($pausa, $nl); break;
        case 'proporzionale': $pn = $lorde > 0 ? $pausa * $nl / $lorde : 0; break;
        default: $pn = max(0, $pausa - $dl);
    }
    $notte = round(max(0, $nl - $pn), 2); $nette = round(max(0, $lorde - $pausa), 2);
    return [round(max(0, $nette - $notte), 2), min($notte, $nette)];
}
/** Ore notturne di un orario inizio–fine (fine prima dell'inizio = giorno dopo) con le ore e la pausa scelte. */
function pr_notturne_orario(string $data, ?string $inizio, ?string $fine, float $ore, float $pausa, array $cfg): float
{
    if (!$inizio || !$fine) return 0.0;
    $tz = new DateTimeZone(PR_TZ); $a = new DateTimeImmutable("$data $inizio", $tz); $b = new DateTimeImmutable("$data $fine", $tz); if ($b <= $a) $b = $b->modify('+1 day');
    $lorde = ($b->getTimestamp() - $a->getTimestamp()) / 3600; [, $nt] = pr_ripartisci($lorde, pr_minuti_notte($a, $b, $cfg) / 60, $pausa, $cfg);
    return round(min($nt, $ore), 2);
}
function pr_cfg_salva(int $az, array $c): void
{
    db()->prepare('INSERT INTO impostazioni (chiave, valore) VALUES (?, ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)')->execute(["str_presenze_$az", json_encode($c)]);
}
/** Ore lorde → [pausa, nette] con la regola della pausa automatica. */
function pr_netto(float $lorde, array $cfg): array
{
    $p = $lorde > (float)$cfg['sogliaPausa'] ? (float)$cfg['pausa'] : 0.0;
    return [$p, round(max(0, $lorde - $p), 2)];
}
function pr_distanza(float $a, float $b, float $c, float $d): int
{
    $R = 6371000; $p1 = deg2rad($a); $p2 = deg2rad($c); $dp = deg2rad($c - $a); $dl = deg2rad($d - $b);
    $h = sin($dp / 2) ** 2 + cos($p1) * cos($p2) * sin($dl / 2) ** 2;
    return (int)round(2 * $R * asin(min(1, sqrt($h))));
}
/** Ora locale (Europa/Roma) di un istante UTC. */
function pr_locale(string $utc, string $fmt = 'Y-m-d H:i:s'): string
{
    return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone(PR_TZ))->format($fmt);
}
function pr_oggi(): string { return (new DateTimeImmutable('now', new DateTimeZone(PR_TZ)))->format('Y-m-d'); }
/** Intervallo UTC di un giorno locale. */
function pr_giorno_utc(string $data): array
{
    $tz = new DateTimeZone(PR_TZ); $u = new DateTimeZone('UTC');
    return [(new DateTimeImmutable("$data 00:00:00", $tz))->setTimezone($u)->format('Y-m-d H:i:s'), (new DateTimeImmutable("$data 23:59:59", $tz))->setTimezone($u)->format('Y-m-d H:i:s')];
}

/* ---------------- timbrature ---------------- */
/** Luogo di riferimento: quello fisso del dipendente (se impostato) o il cantiere. */
function tb_riferimento(array $d, ?array $k): array
{
    if ((int)$d['timbra_fisso'] && $d['timbra_lat'] !== null && $d['timbra_lon'] !== null) return [(float)$d['timbra_lat'], (float)$d['timbra_lon'], $d['timbra_luogo'] ?: 'luogo fisso del dipendente'];
    if ($k && $k['latitudine'] !== null && $k['longitudine'] !== null) return [(float)$k['latitudine'], (float)$k['longitudine'], 'cantiere ' . $k['codice'] . (($k['latitudine_fine'] ?? null) !== null ? ' (tratto)' : ''),
        ($k['latitudine_fine'] ?? null) !== null ? (float)$k['latitudine_fine'] : null, ($k['longitudine_fine'] ?? null) !== null ? (float)$k['longitudine_fine'] : null];
    return [null, null, $k ? 'cantiere ' . $k['codice'] . ' (senza coordinate)' : ''];
}
/** Registra una timbratura (inizio o fine) con la posizione; ritorna il record. */
function tb_registra(array $d, ?int $cantiere, string $tipo, ?float $lat, ?float $lon, ?int $prec, string $origine, string $chi, string $nota = '', ?string $quando = null, ?string $uuid = null, ?int $disp = null, ?string $quandoDisp = null): array
{
    $k = null;
    if ($cantiere) { $st = db()->prepare('SELECT * FROM v_cantieri_strade WHERE id = ? AND azienda_id = ?'); $st->execute([$cantiere, $d['azienda_id']]); $k = $st->fetch() ?: null; if (!$k) errore('Cantiere non valido.'); }
    elseif (!(int)$d['timbra_fisso']) errore('Scegli il cantiere.');
    if ($k) {   // il tratto della squadra programmata oggi su quel cantiere, se ha le coordinate, è più preciso di quello del cantiere
        $st = db()->prepare('SELECT s.latitudine, s.longitudine, s.latitudine_fine, s.longitudine_fine FROM v_str_prog_squadre s JOIN str_prog_membri m ON m.squadra_id = s.id
            WHERE s.cantiere_id = ? AND s.data = ? AND m.dipendente_id = ? AND s.latitudine IS NOT NULL ORDER BY s.id DESC LIMIT 1');
        $st->execute([$k['id'], $quando ? pr_locale($quando, 'Y-m-d') : pr_oggi(), $d['id']]);
        if ($sq = $st->fetch()) $k = array_merge($k, $sq);
    }
    [$rl, $rn, $rluogo, $rl2, $rn2] = tb_riferimento($d, $k) + [3 => null, 4 => null]; $cfg = pr_cfg((int)$d['azienda_id']);
    $dist = null; $esito = 'senza_gps';
    if ($lat !== null && $lon !== null) { if ($rl === null) $esito = 'senza_rif'; else { $dist = (int)round($rl2 !== null ? geo_dist_tratto($lat, $lon, $rl, $rn, $rl2, $rn2) : pr_distanza($lat, $lon, $rl, $rn)); $esito = $dist <= (int)$cfg['raggio'] + min(500, (int)($prec ?? 0)) ? 'ok' : 'fuori'; } }
    db()->prepare('INSERT INTO str_timbrature (azienda_id, dipendente_id, cantiere_id, tipo, quando, lat, lon, precisione, rif_lat, rif_lon, rif_luogo, distanza, esito, origine, note, registrata, registrata_da, uuid, dispositivo_id, quando_dispositivo)
        VALUES (?, ?, ?, ?, COALESCE(?, UTC_TIMESTAMP()), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?, ?, ?, ?)')
        ->execute([$d['azienda_id'], $d['id'], $k['id'] ?? null, $tipo, $quando, $lat, $lon, $prec, $rl, $rn, mb_substr($rluogo, 0, 150), $dist, $esito, $origine, mb_substr($nota, 0, 255), $chi, $uuid, $disp, $quandoDisp]);
    $id = (int)db()->lastInsertId();
    return db()->query("SELECT * FROM str_timbrature WHERE id = $id")->fetch();
}
/** Coppie inizio/fine di un dipendente in un giorno, per cantiere: [cantiere_id => [inizio, fine, lorde, pausa, nette, diurne, notturne, esiti]].
 *  Un turno che passa la mezzanotte (21:00–05:00) è del giorno in cui inizia: la fine del giorno dopo si cerca fino a 20 ore oltre. */
function tb_giorno(int $dip, string $data, array $cfg): array
{
    [$da, $a] = pr_giorno_utc($data);
    $w0 = gmdate('Y-m-d H:i:s', strtotime("$da UTC") - 20 * 3600); $w1 = gmdate('Y-m-d H:i:s', strtotime("$a UTC") + 20 * 3600);
    $st = db()->prepare('SELECT * FROM str_timbrature WHERE dipendente_id = ? AND quando BETWEEN ? AND ? AND annullata = 0 ORDER BY quando, id'); $st->execute([$dip, $w0, $w1]);
    // coppie per cantiere, in ordine di tempo
    $coppie = []; $ap = [];
    foreach ($st as $t) {
        $k = (int)($t['cantiere_id'] ?? 0);
        if ($t['tipo'] === 'inizio') { if (isset($ap[$k])) $coppie[] = [$k, $ap[$k], null]; $ap[$k] = $t; }
        elseif (isset($ap[$k])) { $coppie[] = [$k, $ap[$k], $t]; unset($ap[$k]); }
        else $coppie[] = [$k, null, $t];
    }
    foreach ($ap as $k => $t) $coppie[] = [$k, $t, null, true];
    usort($coppie, fn($x, $y) => strcmp(($x[1] ?? $x[2])['quando'], ($y[1] ?? $y[2])['quando']));
    $per = []; $dentro = fn($q) => $q >= $da && $q <= $a; $utc = new DateTimeZone('UTC');
    foreach ($coppie as $c) {
        [$k, $i, $f] = $c; $aperta = !empty($c[3]);
        if (!$dentro(($i ?? $f)['quando'])) continue;   // la coppia è del giorno in cui inizia
        $x = &$per[$k]; $x = $x ?? ['inizio' => null, 'fine' => null, 'fineGiornoDopo' => false, 'minuti' => 0, 'minutiNotte' => 0, 'esiti' => [], 'timbrature' => [], 'aperta' => false];
        foreach ([$i, $f] as $t) if ($t) {
            $x['timbrature'][] = ['id' => (int)$t['id'], 'tipo' => $t['tipo'], 'ora' => pr_locale($t['quando'], 'H:i'), 'giorno' => pr_locale($t['quando'], 'Y-m-d'), 'esito' => $t['esito'], 'distanza' => $t['distanza'] === null ? null : (int)$t['distanza'],
                'luogo' => $t['rif_luogo'], 'lat' => $t['lat'], 'lon' => $t['lon'], 'origine' => $t['origine']];
            $x['esiti'][] = $t['esito'];
        }
        if ($i && $x['inizio'] === null) $x['inizio'] = pr_locale($i['quando'], 'H:i');
        if ($f) { $x['fine'] = pr_locale($f['quando'], 'H:i'); $x['fineGiornoDopo'] = pr_locale($f['quando'], 'Y-m-d') > $data; }
        if ($i && $f) { $ta = new DateTimeImmutable($i['quando'], $utc); $tb = new DateTimeImmutable($f['quando'], $utc);
            $x['minuti'] += (int)round(($tb->getTimestamp() - $ta->getTimestamp()) / 60); $x['minutiNotte'] += pr_minuti_notte($ta, $tb, $cfg); }
        if ($aperta) $x['aperta'] = true;
        unset($x);
    }
    foreach ($per as &$x) { $l = round($x['minuti'] / 60, 2); [$p, $n] = pr_netto($l, $cfg); [$di, $nt] = pr_ripartisci($l, $x['minutiNotte'] / 60, $p, $cfg);
        $x += ['lorde' => $l, 'pausa' => $p, 'nette' => $n, 'diurne' => $di, 'notturne' => $nt]; } unset($x);
    return $per;
}
/** Timbratura aperta del dipendente (ultima entro 20 ore, se è un inizio), anche se iniziata il giorno prima. */
function tb_aperta(int $dip, ?string $prima = null): ?array
{
    $q = $prima ? db()->quote($prima) : 'UTC_TIMESTAMP()';
    $t = db()->query("SELECT t.*, k.codice FROM str_timbrature t LEFT JOIN v_cantieri_strade k ON k.id = t.cantiere_id WHERE t.dipendente_id = $dip AND t.annullata = 0
        AND t.quando <= $q AND t.quando > $q - INTERVAL 20 HOUR ORDER BY t.quando DESC, t.id DESC LIMIT 1")->fetch();
    return $t && $t['tipo'] === 'inizio' ? $t : null;
}
/** Cantieri recenti del dipendente: timbrature e documenti prestazione degli ultimi 30 giorni. */
function tb_recenti(int $dip): array
{
    $rec = db()->prepare("SELECT k.id, k.codice, k.descrizione, MAX(x.q) q FROM (SELECT cantiere_id kid, quando q FROM str_timbrature WHERE dipendente_id = ? AND cantiere_id IS NOT NULL AND quando > UTC_TIMESTAMP() - INTERVAL 30 DAY
        UNION ALL SELECT p.cantiere_id, p.data FROM v_str_prest_righe r JOIN v_str_prestazioni p ON p.id = r.prestazione_id WHERE (r.dipendente_id = ? OR p.caposquadra_id = ?) AND p.data > CURDATE() - INTERVAL 30 DAY) x JOIN v_cantieri_strade k ON k.id = x.kid GROUP BY k.id, k.codice, k.descrizione ORDER BY q DESC LIMIT 12");
    $rec->execute([$dip, $dip, $dip]);
    return array_map(fn($k) => ['id' => (int)$k['id'], 'codice' => $k['codice'], 'descrizione' => mb_substr($k['descrizione'], 0, 80)], $rec->fetchAll());
}
/** Segnalazione di un'anomalia di un mezzo (dal link personale o dall'app): targa, descrizione, fermo, foto. Con uuid non si duplica. */
function tb_anomalia_salva(array $d, array $in, ?array $f, string $chi, ?string $uuid = null): array
{
    $az = (int)$d['azienda_id'];
    if ($uuid) { $st = db()->prepare('SELECT id FROM str_anomalie WHERE uuid = ?'); $st->execute([$uuid]); if ($id = (int)$st->fetchColumn()) return ['id' => $id, 'foto' => 0, 'doppia' => 1]; }
    $targa = strtoupper(testo($in['targa'] ?? '', 20, true, 'Targa')); $desc = testo($in['descrizione'] ?? '', 4000, true, 'Descrizione del problema');
    $st = db()->prepare("SELECT id FROM mezzi WHERE azienda_id = ? AND REPLACE(REPLACE(UPPER(targa), ' ', ''), '-', '') = ? LIMIT 1"); $st->execute([$az, preg_replace('/[^A-Z0-9]/', '', $targa)]); $mz = (int)$st->fetchColumn() ?: null;
    $prog = sq_cantieri_programmati((int)$d['id'], pr_oggi()); $k = (int)($in['cantiereId'] ?? 0); if (!in_array($k, array_column($prog, 'id'), true)) $k = $prog[0]['id'] ?? null;
    db()->prepare('INSERT INTO str_anomalie (azienda_id, mezzo_id, targa, descrizione, fermo, cantiere_id, dipendente_id, segnalato_da, creato, uuid) VALUES (?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)')
        ->execute([$az, $mz, $targa, $desc, empty($in['fermo']) ? 0 : 1, $k ?: null, $d['id'], mb_substr($chi, 0, 60), $uuid]);
    $id = (int)db()->lastInsertId(); $n = 0; $ammessi = ['image/jpeg' => 1, 'image/png' => 1, 'image/heic' => 1, 'image/heif' => 1, 'image/webp' => 1];
    if ($f && is_array($f['name'])) { $fi = new finfo(FILEINFO_MIME_TYPE);
        foreach (array_keys($f['name']) as $i) { if ($n >= 6 || $f['error'][$i] !== UPLOAD_ERR_OK || $f['size'][$i] > 15 * 1024 * 1024) continue; $mime = $fi->file($f['tmp_name'][$i]) ?: ''; if (!isset($ammessi[$mime])) continue;
            $file = gmdate('Y') . '/' . bin2hex(random_bytes(16)) . '.dat'; @mkdir(cartella_allegati() . '/' . gmdate('Y'), 0775, true);
            if (!move_uploaded_file($f['tmp_name'][$i], cartella_allegati() . '/' . $file)) continue;
            db()->prepare("INSERT INTO allegati (tipo, ref_id, nome, file, mime, dimensione, caricato_da, ordine, azienda_id, divisione_id) VALUES ('str_anomalia', ?, ?, ?, ?, ?, ?, ?, ?, ?)")->execute(array_merge([$id, mb_substr(preg_replace('/[^\p{L}\p{N} ._()-]/u', '_', basename((string)$f['name'][$i])), 0, 200), $file, $mime, (int)$f['size'][$i], mb_substr($chi, 0, 60), ++$n], all_ctx('str_anomalia', $az))); } }
    registra('anomalia_nuova', "$id $targa (" . (str_starts_with($chi, 'app:') ? 'app' : 'link') . ')');
    return ['id' => $id, 'foto' => $n];
}

/* ---------------- materiali: giacenze e movimenti ---------------- */
/** Giacenze di un luogo (magazzino o mezzo): articolo => quantità. */
function mag_giacenze(int $az, string $tipo, int $id): array
{
    $st = db()->prepare("SELECT articolo_id, SUM(CASE WHEN a_tipo = ? AND a_id = ? THEN quantita ELSE 0 END) - SUM(CASE WHEN da_tipo = ? AND da_id = ? THEN quantita ELSE 0 END) q
        FROM str_movimenti WHERE azienda_id = ? AND ((a_tipo = ? AND a_id = ?) OR (da_tipo = ? AND da_id = ?)) GROUP BY articolo_id HAVING ABS(q) > 0.0005");
    $st->execute([$tipo, $id, $tipo, $id, $az, $tipo, $id, $tipo, $id]);
    $R = []; foreach ($st as $r) $R[(int)$r['articolo_id']] = round((float)$r['q'], 3);
    return $R;
}
/** Sostituisce i movimenti di un documento. */
function mag_movimenti(int $az, string $docTipo, int $docId, array $mov, string $chi): void
{
    db()->prepare('DELETE FROM str_movimenti WHERE doc_tipo = ? AND doc_id = ?')->execute([$docTipo, $docId]);
    $ins = db()->prepare('INSERT INTO str_movimenti (azienda_id, data, articolo_id, quantita, da_tipo, da_id, a_tipo, a_id, doc_tipo, doc_id, note, creato, creato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)');
    foreach ($mov as $m) if ((float)$m['quantita'] != 0) $ins->execute([$az, $m['data'], $m['articolo_id'], $m['quantita'], $m['da_tipo'], $m['da_id'], $m['a_tipo'], $m['a_id'], $docTipo, $docId, mb_substr((string)($m['note'] ?? ''), 0, 255), $chi]);
}

/* ---------------- pagina di timbratura (link personale, smartphone) ---------------- */
function tb_pagina(string $token): string
{
    $t = htmlspecialchars($token, ENT_QUOTES, 'UTF-8');
    return <<<HTML
<!DOCTYPE html><html lang="it"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1"><meta name="robots" content="noindex"><title>Timbratura IGSA</title>
<style>*{box-sizing:border-box}body{font:16px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;margin:0;background:#f3f5f6;color:#16232b}header{background:#14313b;color:#fff;padding:12px 16px;font-weight:700}
main{padding:14px;max-width:560px;margin:0 auto}.card{background:#fff;border-radius:14px;padding:14px;margin-bottom:12px;box-shadow:0 1px 3px rgba(0,0,0,.08)}h2{font-size:18px;margin:0 0 8px}
.big{display:block;width:100%;padding:20px;font-size:22px;font-weight:700;border:0;border-radius:14px;margin:8px 0;color:#fff}.ini{background:#1d6b3f}.fin{background:#b3261e}.big:disabled{opacity:.45}
input,select,textarea{width:100%;font-size:16px;padding:10px;border:1px solid #c9d2d7;border-radius:10px;margin:4px 0}label{display:block;font-size:13px;color:#5d6b73;margin-top:6px}
.k{padding:10px;border:1px solid #d9e0e4;border-radius:10px;margin:4px 0;background:#fff}.k.sel{border:2px solid #0f4c5c;background:#e1eef1}.note{font-size:13px;color:#5d6b73}.ok{color:#1d6b3f;font-weight:700}.ko{color:#b3261e;font-weight:700}
.q{border-top:1px solid #eee;padding:8px 0}.opz{display:flex;gap:6px;flex-wrap:wrap;margin-top:4px}.opz label{display:inline-flex;align-items:center;gap:4px;margin:0;padding:8px 10px;border:1px solid #c9d2d7;border-radius:10px;font-size:14px;color:#16232b}
.opz input{width:auto;margin:0}.btn{padding:12px 16px;font-size:16px;border:0;border-radius:10px;background:#0f4c5c;color:#fff;font-weight:600}.btn2{background:#e1eef1;color:#0f4c5c}.rig{display:flex;justify-content:space-between;gap:8px}</style></head>
<body><header>IGSA · Timbratura <span id="nome" style="font-weight:400"></span></header><main id="m"><div class="card">Caricamento…</div></main>
<script>
const T="$t",S={};const m=document.getElementById("m");const e=s=>String(s??"").replace(/[&<>"']/g,c=>({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"}[c]));
async function api(a,body,q=""){const o=body?{method:"POST",headers:{"Content-Type":"application/json"},body:JSON.stringify(body)}:{};const r=await fetch("api.php?a="+a+"&t="+T+q,o);let d={};try{d=await r.json()}catch(x){}if(!r.ok)throw new Error(d.errore||"Errore");return d}
function pos(){return new Promise(res=>{if(!navigator.geolocation)return res(null);navigator.geolocation.getCurrentPosition(p=>res({lat:p.coords.latitude,lon:p.coords.longitude,prec:Math.round(p.coords.accuracy)}),()=>res(null),{enableHighAccuracy:true,timeout:15000,maximumAge:0})})}
async function carica(){try{Object.assign(S,await api("tb_dati"));document.getElementById("nome").textContent="· "+S.dipendente.nome;S.k=S.k||S.ultimo||0;render()}catch(x){m.innerHTML='<div class="card ko">'+e(x.message)+'</div>'}}
function render(){const d=S.dipendente,ap=S.aperta;let h='<div class="card"><h2>'+(ap?'Sei in attività':'Buongiorno '+e(d.nome.split(" ").slice(-1)[0]))+'</h2>';
  if(ap)h+='<p>Inizio alle <b>'+e(ap.ora)+'</b>'+(ap.cantiere?' · cantiere <b>'+e(ap.cantiere)+'</b>':'')+'</p>';
  h+=d.fisso?'<p class="note">Timbri presso: <b>'+e(d.luogo)+'</b></p>':'';
  if(!ap){const ks=S.kSel||[...(S.trovati||[]),...S.cantieri].find(k=>k.id===S.k);h+='<label>Cantiere'+(d.fisso?' (facoltativo)':'')+(S.programmati?' · <b>programmati per oggi</b>':'')+'</label>';
    if(ks&&!S.cambia)h+='<div class="k sel" style="display:flex;justify-content:space-between;gap:8px;align-items:center"><span>✔ <b>'+e(ks.codice)+'</b> '+e(ks.descrizione)+'</span><button type="button" class="btn btn2" id="kc" style="padding:6px 10px;font-size:14px">cambia</button></div>';
    else h+=(S.programmati&&S.cantieri.length<6?'':'<input id="q" placeholder="cerca: codice, descrizione, ODL…" value="'+e(S.q||"")+'" autocomplete="off">')+'<div id="kl">'+lista()+'</div>'}
  h+='<button class="big ini" id="bi" '+(ap?'disabled':'')+'>▶ Timbra INIZIO</button><button class="big fin" id="bf" '+(ap?'':'disabled')+'>■ Timbra FINE</button><p class="note" id="msg">La posizione del telefono viene registrata con la timbratura.</p></div>';
  h+='<div class="card"><h2>Oggi</h2>'+(S.oggi.length?S.oggi.map(t=>'<div class="rig"><span>'+(t.tipo=="inizio"?"▶ inizio":"■ fine")+' <b>'+e(t.ora)+'</b> '+e(t.cantiere||"")+'</span><span class="'+(t.esito=="ok"?"ok":"ko")+'">'+({ok:"posizione ok",fuori:"fuori luogo",senza_gps:"senza GPS",senza_rif:"senza riferimento"}[t.esito]||t.esito)+(t.distanza!=null?' ('+t.distanza+' m)':'')+'</span></div>').join(""):'<p class="note">Nessuna timbratura.</p>')+'</div>';
  for(const s of (S.squadre||[]))h+='<div class="card"><h2>La mia squadra oggi</h2><p><b>'+e(s.cantiere)+'</b><br><span class="note">'+e(s.turno)+(s.orario?' '+e(s.orario):'')+'</span></p>'+(s.descrizione?'<p style="white-space:pre-wrap">'+e(s.descrizione)+'</p>':'')
    +'<p class="note">Preposto: <b>'+e(s.preposto||'—')+'</b><br>Squadra: '+s.squadra.map(e).join(', ')+'</p>'+(s.mezzi.length?'<p class="note">Mezzi: '+s.mezzi.map(x=>'<b>'+e(x.targa)+'</b> '+e(x.tipo||'')).join(', ')+'</p>':'')
    +(s.allegati.length?'<h3 style="font-size:15px;margin:8px 0 4px">Documenti</h3>'+s.allegati.map(a=>'<div class="k"><a href="api.php?a=tb_allegato&t='+T+'&id='+a.id+'" target="_blank" rel="noopener">📄 '+e(a.nome)+'</a></div>').join(''):'')+'</div>';
  const tg=[...new Set((S.squadre||[]).flatMap(s=>s.mezzi.map(x=>x.targa)))];
  h+='<div class="card"><h2>🔧 Segnala un problema a un mezzo</h2><form id="an"><label>Targa</label><input name="targa" list="tgl" required style="text-transform:uppercase"><datalist id="tgl">'+tg.map(t=>'<option value="'+e(t)+'">').join('')+'</datalist>'
    +'<label>Descrizione del problema</label><textarea name="descrizione" rows="3" required></textarea><label style="display:flex;gap:6px;align-items:center;color:#16232b"><input type="checkbox" name="fermo" value="1" style="width:auto"> il mezzo non si può usare</label>'
    +'<label>Foto</label><input type="file" name="file[]" accept="image/*" capture="environment" multiple><button class="btn" style="width:100%;margin-top:8px">Invia segnalazione</button><p class="note" id="anm"></p></form></div>';
  m.innerHTML=h;const fa=document.getElementById("an");if(fa)fa.onsubmit=async ev=>{ev.preventDefault();const fd=new FormData(fa);const s0=(S.squadre||[])[0];if(s0)fd.append("cantiereId",s0.cantiereId);const mm=document.getElementById("anm");mm.textContent="Invio…";
    try{const r=await fetch("api.php?a=tb_anomalia&t="+T,{method:"POST",body:fd});const d=await r.json();if(!r.ok)throw new Error(d.errore||"Errore");fa.reset();mm.textContent="Segnalazione inviata"+(d.foto?" con "+d.foto+" foto":"")+". Grazie!"}catch(x){mm.textContent=x.message}};
  const q=document.getElementById("q");if(q)q.oninput=()=>{S.q=q.value;cerca()};
  sceltaK();const kc=document.getElementById("kc");if(kc)kc.onclick=()=>{S.cambia=true;render();const qq=document.getElementById("q");if(qq){qq.focus();qq.select()}};
  if(S.appenaScelto){S.appenaScelto=false;const bi=document.getElementById("bi");if(bi)bi.scrollIntoView({behavior:"smooth",block:"center"})}
  document.getElementById("bi").onclick=()=>timbra("inizio");document.getElementById("bf").onclick=()=>timbra("fine")}
function lista(){const L=(S.trovati&&S.q?S.trovati:S.cantieri);return L.map(k=>'<div class="k '+(k.id===S.k?"sel":"")+'" data-k="'+k.id+'"><b>'+e(k.codice)+'</b> '+e(k.descrizione)+'</div>').join("")||'<p class="note">Cerca il cantiere.</p>'}
let tq;function cerca(){clearTimeout(tq);tq=setTimeout(async()=>{if((S.q||"").length<2){S.trovati=null}else{S.trovati=(await api("tb_cantieri",null,"&q="+encodeURIComponent(S.q))).cantieri}document.getElementById("kl").innerHTML=lista();sceltaK()},300)}
/* scelto il cantiere: la lista si chiude, resta il cantiere scelto e il pulsante di inizio è subito sotto */
function sceltaK(){m.querySelectorAll("[data-k]").forEach(b=>b.onclick=()=>{S.k=+b.dataset.k;S.kSel=[...(S.trovati||[]),...S.cantieri].find(k=>k.id===S.k)||null;S.q="";S.trovati=null;S.cambia=false;S.appenaScelto=true;render()})}
async function timbra(tipo){const ap=S.aperta;const k=tipo=="fine"?(ap?ap.cantiereId:0):S.k;if(tipo=="inizio"&&!k&&!S.dipendente.fisso){alert("Scegli il cantiere");return}
  if(S.dipendente.caposquadra&&tipo=="inizio"&&!S.schede){return schede(k)}
  if(S.dipendente.caposquadra&&tipo=="fine"&&!S.fase3){return fase3(k)}
  const mg=document.getElementById("msg");if(mg)mg.textContent="Rilevo la posizione…";const p=await pos();
  try{const r=await api("tb_registra",{tipo,cantiereId:k,lat:p&&p.lat,lon:p&&p.lon,prec:p&&p.prec,schede:S.schede||null,fase3:S.fase3||null});S.schede=null;S.fase3=null;
    alert((tipo=="inizio"?"Inizio":"Fine")+" registrato alle "+r.ora+(r.esito=="ok"?"":"\\nAttenzione: "+r.messaggio));carica()}catch(x){alert(x.message);render()}}
function modulo(key,M){let h='<div class="card" data-mod="'+key+'"><h2>'+e(M.titolo)+'</h2>';
  for(const[c,l] of Object.entries(M.intestazione||{}))h+='<label>'+e(l)+'</label><input data-i="'+c+'" value="'+e((S.pre[key]||{})[c]||"")+'">';
  for(const s of M.sezioni){h+='<h3 style="font-size:15px;margin:12px 0 4px">'+e(s.titolo)+'</h3>';for(const[c,q] of Object.entries(s.domande)){h+='<div class="q">'+e(q)+'<div class="opz">'+Object.entries(s.risposte).map(([v,lab])=>'<label><input type="radio" name="'+key+c+'" data-q="'+c+'" value="'+v+'"> '+e(lab)+'</label>').join("")+'</div>'+(s.note?'<input data-n="'+c+'" placeholder="note">':'')+'</div>'}}
  for(const[c,l] of Object.entries(M.testi||{}))h+='<label>'+e(l)+'</label><textarea data-t="'+c+'" rows="2"></textarea>';
  return h+'<p class="note">'+e(M.chiusura)+'</p></div>'}
function leggi(key,M){const b=m.querySelector('[data-mod="'+key+'"]');const r={intestazione:{},risposte:{},note:{},testi:{}};let manca=0;
  b.querySelectorAll("[data-i]").forEach(x=>r.intestazione[x.dataset.i]=x.value);
  for(const s of M.sezioni)for(const c of Object.keys(s.domande)){const x=b.querySelector('input[name="'+key+c+'"]:checked');if(!x)manca++;else r.risposte[c]=x.value}
  b.querySelectorAll("[data-n]").forEach(x=>r.note[x.dataset.n]=x.value);b.querySelectorAll("[data-t]").forEach(x=>r.testi[x.dataset.t]=x.value);return [r,manca]}
async function schede(k){S.pre=S.precompila||{};m.innerHTML='<div class="card"><h2>Prima di iniziare</h2><p>Come caposquadra compila le due schede di sicurezza: poi la timbratura di inizio.</p></div>'+modulo("3minuti",S.moduli["3minuti"])+modulo("checklist",S.moduli.checklist)
   +'<div class="card"><label>Firma (nome e cognome)</label><input id="firma" value="'+e(S.dipendente.nome)+'"><button class="btn" id="ok" style="width:100%;margin-top:8px">Conferma e timbra inizio</button><button class="btn btn2" id="no" style="width:100%;margin-top:8px">Annulla</button></div>';
  scrollTo(0,0);document.getElementById("no").onclick=render;
  document.getElementById("ok").onclick=()=>{const[a,ma]=leggi("3minuti",S.moduli["3minuti"]),[b,mb]=leggi("checklist",S.moduli.checklist);if(ma||mb){alert("Rispondi a tutte le domande ("+(ma+mb)+" mancanti)");return}
    const no=Object.values(b.risposte).filter(v=>v=="no").length;if(no&&!confirm("Nella checklist ci sono "+no+" risposte NO: non contattare la sala radio finché non sono risolte. Registrare comunque?"))return;
    S.schede={"3minuti":a,checklist:b,firma:document.getElementById("firma").value};timbra("inizio")}}
async function fase3(k){m.innerHTML=modulo("checklist3",S.moduli.checklist3)+'<div class="card"><button class="btn" id="ok" style="width:100%">Conferma e timbra fine</button><button class="btn btn2" id="sk" style="width:100%;margin-top:8px">Salta e timbra fine</button><button class="btn btn2" id="no" style="width:100%;margin-top:8px">Annulla</button></div>';scrollTo(0,0);
  document.getElementById("no").onclick=render;document.getElementById("sk").onclick=()=>{S.fase3={salta:1};timbra("fine")};
  document.getElementById("ok").onclick=()=>{const[a,ma]=leggi("checklist3",S.moduli.checklist3);if(ma){alert("Rispondi alla domanda");return}S.fase3=a;timbra("fine")}}
carica();
</script></body></html>
HTML;
}
