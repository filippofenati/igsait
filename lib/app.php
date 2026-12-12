<?php
/**
 * App degli operai (Strade): applicazione per smartphone che funziona anche senza rete.
 * - Si entra con utente e password (v116): l'utente è collegato al dipendente e il suo ruolo nella divisione Strade decide le funzioni dell'app
 *   (permessi «app_*» in Ruoli e permessi); i ruoli «solo app» (operaio, caposquadra) non entrano nel gestionale. Il telefono riceve un token personale (sul server solo l'impronta SHA-256).
 * - Documenti importanti (v116): documenti condivisi con l'app in sezioni (manuali, ordini di servizio, circolari…); finché non conferma la lettura dei nuovi, l'operaio non può fare altro.
 * - Le azioni fatte senza rete (timbrature, posizioni, anomalie) restano in coda sul telefono e si inviano dopo, una volta sola (uuid).
 * - Posizione: alla timbratura di inizio e fine; ogni gpsOre ore solo mentre la timbratura è aperta (se attivo), conservata gpsGiorni giorni.
 * - Le chiamate dell'app (a=app_*) non usano la sessione del gestionale: autenticazione con l'intestazione X-App-Token.
 */
if (!defined('PREVISTO')) exit;

const APP_ORIGINI = ['capacitor://localhost', 'ionic://localhost', 'https://localhost', 'http://localhost'];
const APP_CODICE_ALFABETO = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

/** v112: dispositivi, codici di attivazione, posizioni periodiche; uuid delle timbrature e anomalie dall'app; ore notturne scelte. */
function app_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS app_dispositivi (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, dipendente_id INT NOT NULL, token_hash CHAR(64) NOT NULL,
        nome VARCHAR(120) NOT NULL DEFAULT '', piattaforma VARCHAR(20) NOT NULL DEFAULT '', versione VARCHAR(20) NOT NULL DEFAULT '', creato DATETIME NOT NULL, creato_ip VARCHAR(45) NOT NULL DEFAULT '',
        ultimo_accesso DATETIME NULL, revocato DATETIME NULL, revocato_da VARCHAR(60) NOT NULL DEFAULT '', UNIQUE KEY u_appd_tok (token_hash), KEY k_appd_dip (dipendente_id),
        CONSTRAINT fk_appd_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_appd_dip FOREIGN KEY (dipendente_id) REFERENCES dipendenti(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS app_attivazioni (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, dipendente_id INT NOT NULL, codice_hash CHAR(64) NOT NULL, scade DATETIME NOT NULL,
        usato DATETIME NULL, dispositivo_id INT NULL, creato DATETIME NOT NULL, creato_da VARCHAR(60) NOT NULL DEFAULT '', UNIQUE KEY u_appa_cod (codice_hash), KEY k_appa_dip (dipendente_id),
        CONSTRAINT fk_appa_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_appa_dip FOREIGN KEY (dipendente_id) REFERENCES dipendenti(id) ON DELETE CASCADE,
        CONSTRAINT fk_appa_disp FOREIGN KEY (dispositivo_id) REFERENCES app_dispositivi(id) ON DELETE SET NULL) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS app_posizioni (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, dipendente_id INT NOT NULL, dispositivo_id INT NULL, timbratura_id INT NULL,
        uuid CHAR(36) NOT NULL, quando DATETIME NOT NULL, lat DECIMAL(9,6) NOT NULL, lon DECIMAL(9,6) NOT NULL, precisione INT NULL, ricevuta DATETIME NOT NULL,
        UNIQUE KEY u_apppos_uuid (uuid), KEY k_apppos_dip (dipendente_id, quando), KEY k_apppos_q (azienda_id, quando),
        CONSTRAINT fk_apppos_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_apppos_dip FOREIGN KEY (dipendente_id) REFERENCES dipendenti(id) ON DELETE CASCADE,
        CONSTRAINT fk_apppos_disp FOREIGN KEY (dispositivo_id) REFERENCES app_dispositivi(id) ON DELETE SET NULL, CONSTRAINT fk_apppos_tb FOREIGN KEY (timbratura_id) REFERENCES str_timbrature(id) ON DELETE SET NULL) $T");
    if (!colonna_esiste('str_timbrature', 'uuid')) $pdo->exec('ALTER TABLE str_timbrature ADD uuid CHAR(36) NULL, ADD dispositivo_id INT NULL, ADD quando_dispositivo DATETIME NULL, ADD UNIQUE KEY u_tb_uuid (uuid),
        ADD CONSTRAINT fk_tb_disp FOREIGN KEY (dispositivo_id) REFERENCES app_dispositivi(id) ON DELETE SET NULL');
    if (!colonna_esiste('str_anomalie', 'uuid')) $pdo->exec('ALTER TABLE str_anomalie ADD uuid CHAR(36) NULL, ADD UNIQUE KEY u_an_uuid (uuid)');
    if (!colonna_esiste('str_ore_scelte', 'ore_notturne')) $pdo->exec('ALTER TABLE str_ore_scelte ADD ore_notturne DECIMAL(5,2) NOT NULL DEFAULT 0 AFTER ore');
}

/** v113: invii dell'app già ricevuti (es. prestazione creata senza rete): lo stesso uuid non crea un secondo documento. */
function app_tabelle_2(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS app_invii (uuid CHAR(36) NOT NULL PRIMARY KEY, tipo VARCHAR(20) NOT NULL, ref_id INT NULL, dipendente_id INT NOT NULL, ricevuto DATETIME NOT NULL,
        KEY k_appi_dip (dipendente_id), CONSTRAINT fk_appi_dip FOREIGN KEY (dipendente_id) REFERENCES dipendenti(id) ON DELETE CASCADE) $T");
}

/** Lingue: codice ISO 639-1 => [nome in italiano, nome nella lingua, da destra a sinistra]. La traduzione dell'app c'è se esiste app/lingue/<codice>.json. */
const LINGUE = ['it' => ['Italiano', 'Italiano', 0], 'ar' => ['Arabo', 'العربية', 1], 'ro' => ['Rumeno', 'Română', 0], 'bn' => ['Bengalese', 'বাংলা', 0], 'en' => ['Inglese', 'English', 0],
    'sq' => ['Albanese', 'Shqip', 0], 'fr' => ['Francese', 'Français', 0], 'ur' => ['Urdu', 'اردو', 1], 'uk' => ['Ucraino', 'Українська', 0], 'bg' => ['Bulgaro', 'Български', 0],
    'es' => ['Spagnolo', 'Español', 0], 'hi' => ['Hindi', 'हिन्दी', 0], 'pl' => ['Polacco', 'Polski', 0], 'mk' => ['Macedone', 'Македонски', 0], 'pa' => ['Punjabi', 'ਪੰਜਾਬੀ', 0],
    'zh' => ['Cinese', '中文', 0], 'ru' => ['Russo', 'Русский', 0], 'pt' => ['Portoghese', 'Português', 0], 'de' => ['Tedesco', 'Deutsch', 0], 'sr' => ['Serbo', 'Српски', 0],
    'tl' => ['Filippino', 'Filipino', 0], 'ta' => ['Tamil', 'தமிழ்', 0], 'si' => ['Singalese', 'සිංහල', 0], 'ti' => ['Tigrino', 'ትግርኛ', 0], 'so' => ['Somalo', 'Soomaali', 0]];
/** Cittadinanza (aggettivo, maiuscolo senza spazi) => lingua proposta; l'ufficio la può cambiare nelle tabelle del personale. */
const CITT_LINGUA = ['ITALIANA' => 'it', 'SAMMARINESE' => 'it', 'MAROCCHINA' => 'ar', 'TUNISINA' => 'ar', 'EGIZIANA' => 'ar', 'ALGERINA' => 'ar', 'LIBICA' => 'ar', 'SIRIANA' => 'ar', 'IRACHENA' => 'ar', 'GIORDANA' => 'ar',
    'LIBANESE' => 'ar', 'SUDANESE' => 'ar', 'MAURITANA' => 'ar', 'ROMENA' => 'ro', 'ROMANIA' => 'ro', 'RUMENA' => 'ro', 'MOLDAVA' => 'ro', 'BANGLADESE' => 'bn', 'BENGALESE' => 'bn',
    'NIGERIANA' => 'en', 'GAMBIANA' => 'en', 'GHANESE' => 'en', 'GHANA' => 'en', 'LIBERIANA' => 'en', 'SIERRALEONESE' => 'en', 'INGLESE' => 'en', 'BRITANNICA' => 'en', 'STATUNITENSE' => 'en', 'KENIOTA' => 'en',
    'ALBANESE' => 'sq', 'KOSOVARA' => 'sq', 'IVORIANA' => 'fr', 'SENEGALESE' => 'fr', 'GUINEANA' => 'fr', 'BURKINA' => 'fr', 'BURKINABE' => 'fr', 'MALIANA' => 'fr', 'TOGOLESE' => 'fr', 'BENINESE' => 'fr',
    'CAMERUNENSE' => 'fr', 'FRANCESE' => 'fr', 'CONGOLESE' => 'fr', 'NIGERINA' => 'fr', 'PAKISTANA' => 'ur', 'UCRAINA' => 'uk', 'BULGARA' => 'bg', 'SALVADOREGNA' => 'es', 'PERUVIANA' => 'es',
    'ECUADORIANA' => 'es', 'SPAGNOLA' => 'es', 'COLOMBIANA' => 'es', 'DOMINICANA' => 'es', 'ARGENTINA' => 'es', 'CUBANA' => 'es', 'BOLIVIANA' => 'es', 'INDIANA' => 'hi', 'POLACCA' => 'pl', 'MACEDONE' => 'mk',
    'CINESE' => 'zh', 'RUSSA' => 'ru', 'BRASILIANA' => 'pt', 'PORTOGHESE' => 'pt', 'CAPOVERDIANA' => 'pt', 'TEDESCA' => 'de', 'SERBA' => 'sr', 'FILIPPINA' => 'tl', 'SRILANKESE' => 'si', 'ERITREA' => 'ti', 'SOMALA' => 'so'];

/** Lingua proposta per una cittadinanza: nome uguale oppure quasi uguale (errori di battitura, es. «MARORCCHINA»). */
function app_lingua_indovina(string $valore): ?string
{
    $v = preg_replace('/[^A-Z]/', '', strtoupper(iconv('UTF-8', 'ASCII//TRANSLIT', $valore) ?: $valore)); if ($v === '') return null;
    if (isset(CITT_LINGUA[$v])) return CITT_LINGUA[$v];
    $best = null; $d = 3; foreach (CITT_LINGUA as $k => $l) { $x = levenshtein($v, $k); if ($x < $d) { $d = $x; $best = $l; } }
    return $best;
}
/** v114: lingue, lingua di ogni cittadinanza (tabelle del personale), lingua scelta sul telefono. */
function app_tabelle_3(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS lingue (codice VARCHAR(8) NOT NULL PRIMARY KEY, nome VARCHAR(60) NOT NULL, nome_nativo VARCHAR(60) NOT NULL, rtl TINYINT(1) NOT NULL DEFAULT 0, ordine SMALLINT NOT NULL DEFAULT 0) $T");
    $ins = $pdo->prepare('INSERT INTO lingue (codice, nome, nome_nativo, rtl, ordine) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE nome_nativo = VALUES(nome_nativo), rtl = VALUES(rtl)');
    $o = 0; foreach (LINGUE as $c => [$n, $nn, $r]) $ins->execute([$c, $n, $nn, $r, ++$o]);
    $pdo->exec("CREATE TABLE IF NOT EXISTS cittadinanze_lingue (cittadinanza_id INT NOT NULL PRIMARY KEY, lingua VARCHAR(8) NOT NULL, KEY k_cl_l (lingua),
        CONSTRAINT fk_cl_citt FOREIGN KEY (cittadinanza_id) REFERENCES str_tabelle(id) ON DELETE CASCADE, CONSTRAINT fk_cl_lingua FOREIGN KEY (lingua) REFERENCES lingue(codice) ON UPDATE CASCADE) $T");
    if (!colonna_esiste('app_dispositivi', 'lingua')) $pdo->exec('ALTER TABLE app_dispositivi ADD lingua VARCHAR(8) NULL AFTER versione, ADD CONSTRAINT fk_appd_lingua FOREIGN KEY (lingua) REFERENCES lingue(codice) ON UPDATE CASCADE ON DELETE SET NULL');
    $ins = $pdo->prepare('INSERT IGNORE INTO cittadinanze_lingue (cittadinanza_id, lingua) VALUES (?, ?)');
    foreach ($pdo->query("SELECT id, valore FROM str_tabelle WHERE tipo = 'cittadinanza'")->fetchAll() as $c) if ($l = app_lingua_indovina($c['valore'])) $ins->execute([$c['id'], $l]);
}
/** Lingue che il dipendente può scegliere nell'app: italiano e quella della sua cittadinanza, se l'app è tradotta. */
function app_lingue_dip(array $d): array
{
    $L = [['codice' => 'it', 'nome' => 'Italiano', 'nativo' => 'Italiano', 'rtl' => 0]];
    if (empty($d['cittadinanza_id'])) return $L;
    $st = db()->prepare('SELECT l.* FROM cittadinanze_lingue c JOIN lingue l ON l.codice = c.lingua WHERE c.cittadinanza_id = ?'); $st->execute([(int)$d['cittadinanza_id']]); $x = $st->fetch();
    if ($x && $x['codice'] !== 'it' && is_file(__DIR__ . '/../app/lingue/' . $x['codice'] . '.json')) $L[] = ['codice' => $x['codice'], 'nome' => $x['nome'], 'nativo' => $x['nome_nativo'], 'rtl' => (int)$x['rtl']];
    return $L;
}
/** Lingue con la traduzione dell'app (per il gestionale). */
function app_lingue_elenco(): array
{
    return array_map(fn($l) => ['codice' => $l['codice'], 'nome' => $l['nome'], 'nativo' => $l['nome_nativo'], 'app' => is_file(__DIR__ . '/../app/lingue/' . $l['codice'] . '.json') || $l['codice'] === 'it'],
        db()->query('SELECT * FROM lingue ORDER BY ordine, nome')->fetchAll());
}

/** v116: accesso con utente e password, ruoli «solo app», funzioni dell'app per ruolo, caposquadra dal ruolo, documenti importanti con conferma di lettura. */
function app_tabelle_4(PDO $pdo, string $T): void
{
    if (!colonna_esiste('ruoli_div', 'solo_app')) $pdo->exec('ALTER TABLE ruoli_div ADD solo_app TINYINT(1) NOT NULL DEFAULT 0 AFTER ordine');
    $SD = $pdo->query("SELECT id FROM divisioni WHERE codice = 'strade'")->fetchAll(PDO::FETCH_COLUMN);
    $ins = $pdo->prepare('INSERT IGNORE INTO permessi_div (divisione_id, ruolo, funzione, livello) VALUES (?, ?, ?, ?)');
    foreach ($SD as $ds) {
        $pdo->prepare("UPDATE ruoli_div SET solo_app = 1 WHERE divisione_id = ? AND codice IN ('caposquadra', 'operaio')")->execute([$ds]);
        // funzioni dell'app scritte per ogni ruolo (servono anche alla vista dei dipendenti per sapere chi è caposquadra)
        foreach ($pdo->query('SELECT codice FROM ruoli_div WHERE divisione_id = ' . (int)$ds)->fetchAll(PDO::FETCH_COLUMN) as $r)
            foreach (FUNZIONI_STRADE as $f => [, $t]) if ($t === 'app' || $f === 'app_condividi') $ins->execute([$ds, $r, $f, PERMESSI_DEFAULT_STRADE[$r][$f] ?? 'N']);
        app_sezioni_crea($pdo, (int)$ds);
    }
    // dispositivi: l'utente con cui si è entrati (quelli attivati con il vecchio codice restano senza utente e devono rientrare con utente e password)
    if (!colonna_esiste('app_dispositivi', 'utente_id')) $pdo->exec('ALTER TABLE app_dispositivi ADD utente_id INT NULL AFTER dipendente_id, ADD KEY k_appd_ut (utente_id), ADD CONSTRAINT fk_appd_ut FOREIGN KEY (utente_id) REFERENCES utenti(id) ON DELETE CASCADE');
    if (tabella_esiste('app_attivazioni')) $pdo->exec('DROP TABLE app_attivazioni');   // codici monouso dell'attivazione: non servono più (l'attivazione resta nel registro)
    // documenti importanti: documento condiviso (un allegato qualsiasi) in una sezione dell'app; conferme di lettura dei dipendenti
    $pdo->exec("CREATE TABLE IF NOT EXISTS app_documenti (allegato_id INT NOT NULL PRIMARY KEY, azienda_id INT NOT NULL, sezione_id INT NOT NULL, condiviso DATETIME NOT NULL, condiviso_da VARCHAR(60) NOT NULL DEFAULT '',
        KEY k_appdoc_az (azienda_id, condiviso), KEY k_appdoc_sez (sezione_id),
        CONSTRAINT fk_appdoc_all FOREIGN KEY (allegato_id) REFERENCES allegati(id) ON DELETE CASCADE, CONSTRAINT fk_appdoc_az FOREIGN KEY (azienda_id) REFERENCES aziende(id),
        CONSTRAINT fk_appdoc_sez FOREIGN KEY (sezione_id) REFERENCES doc_categorie(id)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS app_letture (allegato_id INT NOT NULL, dipendente_id INT NOT NULL, letto DATETIME NOT NULL, dispositivo_id INT NULL, PRIMARY KEY (allegato_id, dipendente_id), KEY k_appl_dip (dipendente_id),
        CONSTRAINT fk_appl_doc FOREIGN KEY (allegato_id) REFERENCES app_documenti(allegato_id) ON DELETE CASCADE, CONSTRAINT fk_appl_dip FOREIGN KEY (dipendente_id) REFERENCES dipendenti(id) ON DELETE CASCADE,
        CONSTRAINT fk_appl_disp FOREIGN KEY (dispositivo_id) REFERENCES app_dispositivi(id) ON DELETE SET NULL) $T");
    // caposquadra: dal ruolo dell'utente (non più un campo della persona). Chi era segnato resta nel registro, per dargli l'utente con il ruolo Caposquadra.
    if (colonna_esiste('dipendenti_divisioni', 'caposquadra')) {
        foreach ($pdo->query("SELECT d.id, d.cognome, d.nome, d.utente_id FROM dipendenti_divisioni x JOIN dipendenti d ON d.id = x.dipendente_id WHERE x.caposquadra = 1")->fetchAll() as $c)
            $pdo->prepare("INSERT INTO registro (utente, azione, dettaglio) VALUES ('sistema', 'caposquadra_v116', ?)")->execute([mb_substr("dipendente {$c['id']} {$c['cognome']} {$c['nome']}" . ($c['utente_id'] ? " (utente {$c['utente_id']})" : ' (senza utente)'), 0, 255)]);
        $pdo->exec('ALTER TABLE dipendenti_divisioni DROP COLUMN caposquadra');
    }
    riorg_viste_dipendenti($pdo);
}
/** Sezioni dei documenti importanti della divisione (categorie dei documenti con ambito «app»): si cambiano in Categorie dei documenti. */
const APP_SEZIONI = ['Manuali', 'Ordini di servizio', 'Circolari', 'Altre comunicazioni'];
function app_sezioni_crea(PDO $pdo, int $div): void
{
    $st = $pdo->prepare("SELECT id FROM doc_categorie WHERE ambito = 'app' AND divisione_id = ? AND padre_id IS NULL"); $st->execute([$div]);
    if ($st->fetchColumn()) return;
    $pdo->prepare("INSERT INTO doc_categorie (nome, padre_id, ordine, divisione_id, ambito) VALUES ('Documenti importanti dell''app', NULL, 95, ?, 'app')")->execute([$div]); $root = (int)$pdo->lastInsertId();
    foreach (APP_SEZIONI as $i => $n) $pdo->prepare("INSERT INTO doc_categorie (nome, padre_id, ordine, divisione_id, ambito) VALUES (?, ?, ?, ?, 'app')")->execute([$n, $root, $i + 1, $div]);
}
/** Categorie dei documenti «nell'app» della divisione (sezioni dei documenti importanti). */
function app_sezioni(int $div): array
{
    if (!colonna_esiste('doc_categorie', 'in_app')) return [];
    $st = db()->prepare("SELECT c.id, c.nome FROM doc_categorie c LEFT JOIN doc_categorie p ON p.id = c.padre_id LEFT JOIN doc_categorie g ON g.id = p.padre_id
        WHERE c.divisione_id = ? AND (c.in_app = 1 OR p.in_app = 1 OR g.in_app = 1) AND c.attivo = 1 AND c.ambito <> 'personale' AND NOT EXISTS (SELECT 1 FROM doc_categorie f WHERE f.padre_id = c.id AND f.attivo = 1)
        ORDER BY COALESCE(g.ordine, p.ordine, c.ordine), p.ordine, c.ordine, c.nome"); $st->execute([$div]);   // le voci finali; quelle del fascicolo personale compaiono solo a chi ha documenti   // le voci del fascicolo personale compaiono solo a chi ha documenti
    return array_map(fn($r) => ['id' => (int)$r['id'], 'nome' => $r['nome']], $st->fetchAll());
}

/* ---------------- utenti dell'app: funzioni per ruolo ---------------- */
/** Funzioni dell'app del dipendente (timbratura, programmazione, prestazione, sicurezza, anomalie, documenti) dal ruolo del suo utente nella divisione. */
function app_funzioni(array $d): array
{
    static $c = [];
    $uid = (int)($d['utente_id'] ?? 0); $div = (int)($d['divisione_id'] ?? 0); if (!$uid || !$div) return [];
    $k = "$uid|$div"; if (isset($c[$k])) return $c[$k];
    $st = db()->prepare('SELECT u.ruolo g, u.attivo, a.ruolo FROM utenti u LEFT JOIN utenti_accessi a ON a.utente_id = u.id AND a.divisione_id = ? WHERE u.id = ?'); $st->execute([$div, $uid]); $x = $st->fetch();
    if (!$x || !(int)$x['attivo']) return $c[$k] = [];
    $P = ($x['ruolo'] ?? '') !== '' ? (permessi_div($div)[$x['ruolo']] ?? []) : [];
    $f = [];
    foreach (FUNZIONI_STRADE as $n => [, $t]) if ($t === 'app' && !funzione_spenta($div, 'strade', $n) && ($x['g'] === 'admin' || ($P[$n] ?? 'N') === 'M')) $f[] = substr($n, 4);   // v193: non le funzioni spente nella divisione
    return $c[$k] = $f;
}
function app_puo(array $d, string $f): bool { return in_array($f, app_funzioni($d), true); }
function app_richiedi(array $d, string $f): void { if (!app_puo($d, $f)) errore('Questa funzione dell\'app non è prevista per il tuo ruolo.', 403); }
/** Ruoli «solo app» di una divisione (codici). */
function ruoli_solo_app(int $div): array
{
    $st = db()->prepare('SELECT codice FROM ruoli_div WHERE divisione_id = ? AND solo_app = 1'); $st->execute([$div]); return $st->fetchAll(PDO::FETCH_COLUMN);
}
/** L'utente ha solo ruoli «solo app»: entra dall'app, non dal gestionale. */
function utente_solo_app(array $u): bool
{
    if (($u['ruolo'] ?? '') === 'admin' || !colonna_esiste('ruoli_div', 'solo_app')) return false;
    $st = db()->prepare('SELECT COUNT(*) FROM utenti_aziende WHERE utente_id = ? AND admin = 1'); $st->execute([$u['id']]); if ((int)$st->fetchColumn()) return false;
    $st = db()->prepare('SELECT COUNT(*) n, COALESCE(SUM(COALESCE(r.solo_app, 0) = 0), 0) g FROM utenti_accessi a LEFT JOIN ruoli_div r ON r.divisione_id = a.divisione_id AND r.codice = a.ruolo WHERE a.utente_id = ?');
    $st->execute([$u['id']]); $x = $st->fetch();
    return (int)$x['n'] > 0 && (int)$x['g'] === 0;
}
/** Password provvisoria leggibile (lettere e numeri, senza caratteri che si confondono), da cambiare al primo accesso. */
function app_password_provvisoria(): string
{
    $l = 'abcdefghjkmnpqrstuvwxyz'; $n = '23456789'; $p = '';
    foreach ([$l, $l, $l, $l, '-', $n, $n, $n, $n, '-', $l, $l] as $a) $p .= $a === '-' ? '-' : $a[random_int(0, strlen($a) - 1)];
    return $p;
}
/** Nome utente proposto: cognome.nome (prima parola del nome), solo lettere e numeri; se esiste già si aggiunge un numero. */
function app_username(string $cognome, string $nome): string
{
    $pulisci = fn($s) => preg_replace('/[^a-z0-9]/', '', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $s) ?: $s));
    $base = substr($pulisci($cognome) . '.' . $pulisci(explode(' ', trim($nome))[0] ?? ''), 0, 50); $base = trim($base, '.') ?: 'operaio';
    $u = $base; $i = 2; $st = db()->prepare('SELECT 1 FROM utenti WHERE username = ?');
    while (true) { $st->execute([$u]); if (!$st->fetchColumn()) return $u; $u = $base . $i++; }
}
/** Telefono attivo del dipendente (ultimo non revocato). */
function app_telefono(int $dip): ?array
{
    $st = db()->prepare('SELECT * FROM app_dispositivi WHERE dipendente_id = ? AND revocato IS NULL ORDER BY id DESC LIMIT 1'); $st->execute([$dip]); $x = $st->fetch();
    return $x ? ['id' => (int)$x['id'], 'nome' => $x['nome'], 'piattaforma' => $x['piattaforma'], 'versione' => $x['versione'], 'creato' => $x['creato'], 'ultimo' => $x['ultimo_accesso'], 'conUtente' => $x['utente_id'] !== null] : null;
}

/* ---------------- documenti importanti ---------------- */
/**
 * Documenti dell'app per il dipendente: allegati con una categoria «nell'app» (archivio, anagrafiche, mezzi) e, del suo fascicolo,
 * quelli di un tipo «nell'app» (solo a lui). Ognuno: id, categoria (sezione), data di caricamento.
 */
function app_doc_sql(int $az, int $dip): string
{
    // «nell'app» vale per la voce e per tutto quello che sta sotto (categoria › sottocategoria › tipo)
    return "SELECT a.id, a.nome, a.mime, a.dimensione, a.descrizione, a.caricato, c.id AS sezione_id, c.nome AS sezione, NULL AS dip FROM allegati a JOIN doc_categorie c ON c.id = a.categoria_id AND c.attivo = 1
            LEFT JOIN doc_categorie p ON p.id = c.padre_id LEFT JOIN doc_categorie g ON g.id = p.padre_id
            WHERE a.azienda_id = $az AND a.tipo NOT IN ('str_dipdoc', 'str_mezzodoc') AND (c.in_app = 1 OR p.in_app = 1 OR g.in_app = 1)
        UNION ALL SELECT a.id, a.nome, a.mime, a.dimensione, a.descrizione, a.caricato, t.categoria_id, t.nome, x.dipendente_id FROM allegati a JOIN v_str_dip_doc x ON x.id = a.ref_id JOIN str_doc_tipi t ON t.id = x.tipo_id AND t.in_app = 1 AND t.attivo = 1
            WHERE a.tipo = 'str_dipdoc' AND x.dipendente_id = $dip
        UNION ALL SELECT a.id, a.nome, a.mime, a.dimensione, a.descrizione, a.caricato, t.categoria_id, t.nome, NULL FROM allegati a JOIN v_mz_doc x ON x.id = a.ref_id JOIN mezzi_doc_tipi t ON t.id = x.tipo_id AND t.in_app = 1 AND t.attivo = 1
            WHERE a.tipo = 'str_mezzodoc' AND x.azienda_id = $az";
}
function app_doc_importanti(array $d): array
{
    $dip = (int)$d['id'];
    $L = db()->query('SELECT x.*, l.letto FROM (' . app_doc_sql((int)$d['azienda_id'], $dip) . ") x LEFT JOIN app_letture l ON l.allegato_id = x.id AND l.dipendente_id = $dip ORDER BY x.caricato DESC, x.id DESC")->fetchAll();
    return array_map(fn($r) => ['id' => (int)$r['id'], 'nome' => $r['nome'], 'descrizione' => $r['descrizione'] ?? '', 'mime' => $r['mime'], 'dimensione' => (int)$r['dimensione'], 'sezioneId' => (int)$r['sezione_id'], 'sezione' => $r['sezione'],
        'personale' => $r['dip'] !== null, 'condiviso' => pr_locale($r['caricato'], 'Y-m-d'), 'letto' => $r['letto'] ? pr_locale($r['letto'], 'd/m/Y H:i') : null], $L);
}
/** Sezioni dell'app per il dipendente: le categorie «nell'app» della divisione e quelle dei suoi documenti personali. */
function app_doc_sezioni(array $d, array $docs): array
{
    $Z = array_column(app_sezioni((int)$d['divisione_id']), null, 'id');
    foreach ($docs as $x) $Z[$x['sezioneId']] ??= ['id' => $x['sezioneId'], 'nome' => $x['sezione']];
    return array_values($Z);
}
/** Il documento è tra quelli dell'app del dipendente. */
function app_doc_di(array $d, int $id): bool
{
    return (bool)db()->query('SELECT 1 FROM (' . app_doc_sql((int)$d['azienda_id'], (int)$d['id']) . ") x WHERE x.id = $id LIMIT 1")->fetchColumn();
}
/** Chi ha letto un documento dell'app e chi no (dipendenti in forza con l'app e la funzione dei documenti importanti; per un documento del fascicolo solo il dipendente). */
function app_doc_letture(int $id): array
{
    $a = db()->query("SELECT a.*, x.dipendente_id FROM allegati a LEFT JOIN v_str_dip_doc x ON a.tipo = 'str_dipdoc' AND x.id = a.ref_id WHERE a.id = $id")->fetch();
    if (!$a || ($a['azienda_id'] !== null && (int)$a['azienda_id'] !== AZ())) errore('Documento non trovato.', 404);
    $L = db()->prepare('SELECT dipendente_id, letto FROM app_letture WHERE allegato_id = ?'); $L->execute([$id]); $letti = array_column($L->fetchAll(), 'letto', 'dipendente_id');
    $letto = []; $manca = [];
    foreach (db()->query("SELECT * FROM v_dipendenti_strade WHERE azienda_id = " . AZ() . " AND stato = 'in_forza' AND utente_id IS NOT NULL" . ($a['dipendente_id'] ? ' AND id = ' . (int)$a['dipendente_id'] : '') . ' ORDER BY cognome, nome') as $d) {
        $n = trim($d['cognome'] . ' ' . $d['nome']);
        if (isset($letti[$d['id']])) $letto[] = ['nome' => $n, 'letto' => pr_locale($letti[$d['id']], 'd/m/Y H:i')];
        elseif (app_puo($d, 'documenti') && app_doc_di($d, $id)) $manca[] = ['nome' => $n];
    }
    return ['nome' => $a['nome'], 'condiviso' => pr_locale($a['caricato'], 'd/m/Y H:i'), 'condivisoDa' => $a['caricato_da'], 'letto' => $letto, 'manca' => $manca];
}

/* ---------------- mezzi e attrezzature: manuali del modello e documenti visibili agli operai ---------------- */
/** Elenco dei mezzi (m) o delle attrezzature (a) in uso dell'azienda, con il modello e il numero di manuali e documenti. */
function app_mezzi(array $d, string $og): array
{
    $az = (int)$d['azienda_id']; $tab = $og === 'a' ? 'attrezzature' : 'mezzi'; $col = $og === 'a' ? 'attrezzatura_id' : 'mezzo_id';
    $sig = $og === 'a' ? 'x.matricola' : 'x.targa';
    $L = db()->query("SELECT x.id, x.codice, x.descrizione, $sig sig, x.tipo, m.nome modello,
            (SELECT COUNT(*) FROM allegati a WHERE a.tipo = 'mz_modello' AND a.ref_id = x.modello_id) nman,
            (SELECT COUNT(*) FROM v_mz_doc v JOIN mezzi_doc_tipi t ON t.id = v.tipo_id AND t.operai = 1 JOIN allegati a ON a.tipo = 'str_mezzodoc' AND a.ref_id = v.id WHERE v.$col = x.id) ndoc
        FROM $tab x LEFT JOIN mezzi_modelli m ON m.id = x.modello_id WHERE x.azienda_id = $az AND COALESCE(x.stato, '') <> 'non_in_forza'" . ($og === 'a' ? ' AND NOT EXISTS (SELECT 1 FROM sol_accessori s WHERE s.attrezzatura_id = x.id)' : '') . " ORDER BY x.codice")->fetchAll();
    return array_map(fn($r) => ['id' => (int)$r['id'], 'codice' => $r['codice'], 'descrizione' => $r['descrizione'], 'sigla' => $r['sig'] ?? '', 'tipo' => $r['tipo'] ?? '', 'modello' => $r['modello'] ?? '',
        'nManuali' => (int)$r['nman'], 'nDoc' => (int)$r['ndoc']], $L);
}
/** Scheda del mezzo o dell'attrezzatura per l'app: manuali e CE del modello, documenti dei tipi visibili agli operai (ultimo di ogni documento). */
function app_mezzo(array $d, string $og, int $id): array
{
    $az = (int)$d['azienda_id']; $tab = $og === 'a' ? 'attrezzature' : 'mezzi'; $col = $og === 'a' ? 'attrezzatura_id' : 'mezzo_id';
    $x = db()->query("SELECT x.*, m.nome modello FROM $tab x LEFT JOIN mezzi_modelli m ON m.id = x.modello_id WHERE x.id = $id AND x.azienda_id = $az")->fetch(); if (!$x) errore('Non trovato.', 404);
    $man = $x['modello_id'] ? db()->query("SELECT a.id, a.nome, a.mime, a.dimensione, c.nome tipo FROM allegati a LEFT JOIN doc_categorie c ON c.id = a.categoria_id WHERE a.tipo = 'mz_modello' AND a.ref_id = " . (int)$x['modello_id'] . ' ORDER BY c.ordine, a.nome')->fetchAll() : [];
    $doc = db()->query("SELECT a.id, a.nome, a.mime, a.dimensione, t.nome tipo, v.data, v.scadenza FROM v_mz_doc v JOIN mezzi_doc_tipi t ON t.id = v.tipo_id AND t.operai = 1 JOIN allegati a ON a.tipo = 'str_mezzodoc' AND a.ref_id = v.id
        WHERE v.$col = $id ORDER BY t.ordine, COALESCE(v.scadenza, v.data) DESC, a.id DESC")->fetchAll();
    $f = fn($r) => ['id' => (int)$r['id'], 'nome' => $r['nome'], 'mime' => $r['mime'], 'dimensione' => (int)$r['dimensione'], 'tipo' => $r['tipo'] ?? '', 'data' => $r['data'] ?? '', 'scadenza' => $r['scadenza'] ?? ''];
    return ['id' => $id, 'ogg' => $og, 'codice' => $x['codice'], 'descrizione' => $x['descrizione'], 'sigla' => ($og === 'a' ? $x['matricola'] : $x['targa']) ?? '', 'tipo' => $x['tipo'] ?? '',
        'marca' => $x['marca_modello'] ?? '', 'modello' => $x['modello'] ?? '', 'manuali' => array_map($f, $man), 'documenti' => array_map($f, $doc)];
}
/** Il file è un manuale del modello o un documento visibile del mezzo/attrezzatura. */
function app_mezzo_file(array $d, string $og, int $id, int $all): ?array
{
    $M = app_mezzo($d, $og, $id);
    foreach (array_merge($M['manuali'], $M['documenti']) as $x) if ($x['id'] === $all) return db()->query("SELECT * FROM allegati WHERE id = $all")->fetch() ?: null;
    return null;
}

/* ---------------- API dell'app ---------------- */
function app_cors(): void
{
    $o = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
    if (in_array($o, APP_ORIGINI, true)) {
        header("Access-Control-Allow-Origin: $o"); header('Vary: Origin'); header('Access-Control-Allow-Headers: Content-Type, X-App-Token, X-App-Versione, X-App-Lingua');   // ogni intestazione inviata dall'app va elencata, altrimenti il telefono blocca la chiamata
        header('Access-Control-Allow-Methods: GET, POST, OPTIONS'); header('Access-Control-Max-Age: 86400');
    }
}
/** Dispositivo e dipendente dal token dell'app (401 se revocato, dipendente non in forza o token sconosciuto). */
function app_dispositivo(): array
{
    $t = (string)($_SERVER['HTTP_X_APP_TOKEN'] ?? '');
    if (!preg_match('/^[a-f0-9]{64}$/', $t)) errore('Telefono non attivato.', 401);
    $st = db()->prepare('SELECT * FROM app_dispositivi WHERE token_hash = ? AND revocato IS NULL'); $st->execute([hash('sha256', $t)]); $x = $st->fetch();
    if (!$x) errore('Questo telefono è stato scollegato: entra di nuovo con il tuo utente e la password.', 401);
    // v192: dopo 30 giorni senza uso il telefono si scollega da solo (si rientra con utente e password)
    $ult = $x['ultimo_accesso'] ?: $x['creato'];
    if ($ult && strtotime($ult . ' UTC') < time() - 30 * 86400) {
        db()->prepare("UPDATE app_dispositivi SET revocato = UTC_TIMESTAMP(), revocato_da = 'scaduto (30 giorni senza uso)' WHERE id = ?")->execute([$x['id']]);
        errore('Il telefono non è stato usato per più di 30 giorni: entra di nuovo con il tuo utente e la password.', 401);
    }
    if (!$x['utente_id']) errore('Da questa versione si entra con utente e password: chiedili all\'ufficio.', 401);
    $st = db()->prepare("SELECT * FROM v_dipendenti_strade WHERE id = ? AND stato = 'in_forza'"); $st->execute([$x['dipendente_id']]); $d = $st->fetch();
    if (!$d) errore('Il tuo profilo non è attivo: rivolgiti all\'ufficio personale.', 401);
    if ((int)$d['utente_id'] !== (int)$x['utente_id'] || !app_funzioni($d)) errore('Il tuo utente non può più usare l\'app: rivolgiti all\'ufficio.', 401);
    $v = mb_substr(preg_replace('/[^\w.\-]/', '', (string)($_SERVER['HTTP_X_APP_VERSIONE'] ?? '')), 0, 20);
    $lg = preg_replace('/[^a-z]/', '', strtolower((string)($_SERVER['HTTP_X_APP_LINGUA'] ?? '')));   // lingua scelta sul telefono (per avvisi e notifiche future)
    if ($lg && $lg !== ($x['lingua'] ?? '') && isset(LINGUE[$lg])) db()->prepare('UPDATE app_dispositivi SET lingua = ? WHERE id = ?')->execute([$lg, $x['id']]);
    if (!$x['ultimo_accesso'] || strtotime($x['ultimo_accesso'] . ' UTC') < time() - 300 || ($v && $v !== $x['versione']))
        db()->prepare('UPDATE app_dispositivi SET ultimo_accesso = UTC_TIMESTAMP(), versione = ? WHERE id = ?')->execute([$v ?: $x['versione'], $x['id']]);   // niente confronti tra stringhe in SQL: in produzione le collation della connessione e del server sono diverse
    return [$x, $d];
}
/** Contesto delle funzioni del gestionale chiamate dall'app: azienda del dipendente, divisione Strade, utente (quello collegato al dipendente o «app:nome»). */
function app_contesto(array $d): array
{
    $az = (int)$d['azienda_id']; $u = null;
    if (!empty($d['utente_id'])) { $st = db()->prepare('SELECT id, username, nome, email, area_id FROM utenti WHERE id = ? AND attivo = 1'); $st->execute([(int)$d['utente_id']]); $u = $st->fetch() ?: null; }
    $nome = trim($d['cognome'] . ' ' . $d['nome']);
    $u = ['id' => (int)($u['id'] ?? 0), 'username' => mb_substr($u['username'] ?? 'app:' . $nome, 0, 60), 'nome' => $nome, 'email' => '', 'ruolo' => 'utente', 'ruolo_globale' => 'utente', 'attivo' => 1,
        'cambio_password' => 0, 'area_id' => null, 'area' => null, 'app' => 1];
    $dv = divisione_di($az, 'strade'); $div = $dv ? db()->query("SELECT d.*, 'utente' AS ruolo, 0 AS sola_lettura FROM divisioni d WHERE d.id = $dv")->fetch() : null;
    db()->prepare('SET @igsa_utente = ?')->execute([$u['username']]);   // chi crea i record dall'app
    return $GLOBALS['APP_CTX'] = ['az' => $az, 'u' => $u, 'div' => $div ?: null];
}
/** La squadra programmata (validata o presa in carico) di cui il dipendente fa parte, con i suoi ruoli. */
function app_squadra(int $dip, int $sid): array
{
    $st = db()->prepare("SELECT s.*, m.ruoli mruoli FROM v_str_prog_squadre s JOIN str_prog_membri m ON m.squadra_id = s.id AND m.dipendente_id = ? WHERE s.id = ? AND s.stato IN ('validata', 'presa')"); $st->execute([$dip, $sid]);
    $s = $st->fetch(); if (!$s) errore('Programmazione non trovata o non ancora validata.', 404);
    return $s;
}
/** Programmazioni (squadre validate o prese in carico) del dipendente in un giorno, con documenti da aprire, squadra, mezzi, prestazione e ore proposte. */
function app_prog(array $d, string $data): array
{
    $dip = (int)$d['id']; $ctx = $GLOBALS['APP_CTX'] ?? app_contesto($d); $chi = $ctx['u']['username']; $cfg = pr_cfg((int)$d['azienda_id']); $capo = app_puo($d, 'prestazione');
    $S = sq_squadre_json((int)$d['azienda_id'], $data, "s.stato IN ('validata', 'presa') AND s.id IN (SELECT squadra_id FROM str_prog_membri WHERE dipendente_id = ?)", [$dip], false);
    $out = [];
    foreach ($S as $s) {
        $me = current(array_filter($s['membri'], fn($m) => $m['dipendenteId'] === $dip)) ?: ['ruoli' => []];
        $pre = in_array('preposto', $me['ruoli'], true);
        // v291: riepilogo dei compagni per il preposto (e il preposto segnaletica): solo nei giorni della lavorazione (dal giorno prima, nascosto fino al giorno) e finché la prestazione non è inviata
        $dal = $s['inizioData'] ?: $s['data']; $fino = max($s['fineData'] ?: $dal, $s['data']); $oggi = pr_oggi();
        $st = db()->prepare('SELECT id, anno, numero, descrizione, versione FROM v_str_prestazioni WHERE azienda_id = ? AND data = ? AND cantiere_id = ? AND caposquadra_id = ? ORDER BY id DESC LIMIT 1');
        $st->execute([$d['azienda_id'], $data, $s['cantiereId'], $dip]); $p = $st->fetch();
        $prest = null;
        if ($p) { $R = db()->query("SELECT r.tipo, r.quantita, CONCAT(d.cognome, ' ', d.nome) dn, COALESCE(NULLIF(mz.targa, ''), mz.codice, at.codice) rn FROM v_str_prest_righe r LEFT JOIN dipendenti d ON d.id = r.dipendente_id
                LEFT JOIN mezzi mz ON mz.id = r.mezzo_id LEFT JOIN attrezzature at ON at.id = r.attrezzatura_id WHERE r.prestazione_id = {$p['id']} AND r.tipo IN ('personale', 'mezzo', 'attrezzatura') ORDER BY r.ordine, r.id")->fetchAll();
            $prest = ['id' => (int)$p['id'], 'numero' => $p['anno'] . '/' . str_pad((string)$p['numero'], 4, '0', STR_PAD_LEFT), 'descrizione' => $p['descrizione'],
                'righe' => array_map(fn($r) => ['tipo' => $r['tipo'], 'nome' => $r['tipo'] === 'personale' ? $r['dn'] : $r['rn'], 'ore' => (float)$r['quantita']], $R)]; }
        // ore proposte: timbrature del giorno sul cantiere (nette), altrimenti l'orario della squadra, altrimenti 8
        $oreOrario = null;
        if (preg_match('/(\d{1,2})[:.](\d{2})\D+(\d{1,2})[:.](\d{2})/', (string)$s['orario'] . ' ' . $s['inizioOra'] . '-' . $s['fineOra'], $mm)) {
            $l = (((int)$mm[3] * 60 + (int)$mm[4]) - ((int)$mm[1] * 60 + (int)$mm[2]) + 1440) % 1440 / 60; if ($l > 0) $oreOrario = pr_netto($l, $cfg)[1]; }
        $ore = [];
        foreach ($s['membri'] as $m) {
            $x = tb_giorno_sintesi($m['dipendenteId'], $data, $s['cantiereId'], $cfg); $ore[$m['dipendenteId']] = $x ?? $oreOrario ?? 8.0; }
        // documenti: allegati della squadra e un solo «foglio della segnaletica» (schemi con i punti, cartelli, barriere, indicazioni) al posto dei singoli schemi
        $tutti = sg_da_aprire($s['id'], $chi); $sch = array_values(array_filter($tutti, fn($x) => $x['tipo'] === 'schema'));
        $doc = array_values(array_map(fn($x) => $x + ['file' => true], array_filter($tutti, fn($x) => $x['tipo'] === 'allegato')));
        $haPos = array_filter($s['geo']['punti'] ?? [], fn($q) => ($q['km'] ?? '') !== '') || array_filter($s['pos']['note'] ?? [], fn($n) => $n['scelta']);
        if ($sch || $haPos) array_unshift($doc, ['tipo' => 'foglio', 'id' => $s['id'], 'nome' => 'Segnaletica: schemi, posizionamento dei cartelli e indicazioni', 'file' => true,
            'aperto' => $sch ? !array_filter($sch, fn($x) => !$x['aperto']) : (bool)db()->query("SELECT 1 FROM str_prog_log WHERE squadra_id = {$s['id']} AND azione = 'foglio' AND utente = " . db()->quote($chi))->fetchColumn()]);
        $out[] = ['id' => $s['id'], 'data' => $s['data'], 'numero' => $s['numero'], 'cantiereId' => $s['cantiereId'], 'cantiere' => $s['cantiere'] ? ['codice' => $s['cantiere']['codice'], 'descrizione' => $s['cantiere']['descrizione'], 'odl' => $s['cantiere']['odl'] ?? ''] : null,
            'turno' => SQ_TURNI[$s['turno']] ?? $s['turno'], 'orario' => $s['orario'], 'inizio' => trim(($s['inizioData'] && $s['inizioData'] !== $s['data'] ? date('d/m', strtotime($s['inizioData'])) . ' ' : '') . $s['inizioOra']),
            'fine' => trim(($s['fineData'] && $s['fineData'] !== ($s['inizioData'] ?: $s['data']) ? date('d/m', strtotime($s['fineData'])) . ' ' : '') . $s['fineOra']), 'luogo' => sg_geo_testo($s['geo']),
            'lat' => $s['geo']['lat'] ?? null, 'lon' => $s['geo']['lon'] ?? null, 'siv' => $s['siv'], 'descrizione' => $s['descrizione'], 'note' => $s['note'], 'stato' => $s['stato'], 'presaIl' => $s['presaIl'] ? pr_locale($s['presaIl'], 'd/m H:i') : '', 'presaDa' => $s['presaDa'],
            'sonoPreposto' => $pre, 'puoPrestazione' => $pre || $capo,
            'compagni' => ($pre || in_array('preposto_segnaletica', $me['ruoli'], true)) && !$prest && $oggi >= date('Y-m-d', strtotime("$dal -1 day")) && $oggi <= $fino ? sq_compagni($s['membri'], $dip, min(max($oggi, $dal), $fino)) : null,
            'compagniDal' => $dal, 'compagniFino' => $fino,
            'membri' => array_map(fn($m) => ['dipendenteId' => $m['dipendenteId'], 'nome' => $m['nome'], 'ruoli' => array_values($m['ruoli']), 'telefono' => $m['telefono']], $s['membri']),
            'risorse' => array_map(fn($r) => ['genere' => $r['genere'], 'refId' => $r['refId'], 'targa' => $r['targa'], 'codice' => $r['codice'], 'descrizione' => $r['descrizione'], 'tipo' => $r['tipo'], 'dipendenteId' => $r['dipendenteId']], $s['risorse']),
            'portale' => !empty($s['agePortale']), 'documenti' => $doc, 'prestazione' => $prest, 'oreProposte' => (object)$ore, 'documento' => $s['documento'] ?? '',
            'cambiata' => prog_cambiata_dopo_presa($s['id'], $s['stato']),
            'fotoPre' => array_map(fn($a) => ['id' => (int)$a['id'], 'nome' => $a['nome']], db()->query("SELECT id, nome FROM allegati WHERE tipo = 'str_prog' AND ref_id = {$s['id']} AND categoria_id = " . (int)prg_foto_tipo((int)$d['azienda_id'], 'pre') . ' ORDER BY id')->fetchAll()),
            'materiali' => ($pre || $capo) && !$prest ? app_materiali_proposti((int)$d['azienda_id'], $dip, $s['id']) : null,
            'obiettivi' => ['voci' => array_map(fn($v) => array_intersect_key($v, array_flip(['voceId', 'codice', 'descrizione', 'um', 'quantita', 'misura'])), $s['obiettivi']['voci']), 'motivo' => $s['obiettivi']['motivo'], 'okIl' => $s['obiettivi']['okIl'], 'okDa' => $s['obiettivi']['okDa']],
            'vociListino' => ($pre || $capo) && !$prest ? array_values(array_map(fn($v) => [$v['id'], $v['codice'] . ' · ' . mb_substr($v['descrizione'], 0, 90), $v['um']], ob_listino((int)$s['cantiereId'])['voci'])) : [],   // senza prezzi
            'motivi' => OB_MOTIVI];
    }
    return $out;
}
/** Ore nette di un dipendente su un cantiere in un giorno dalle timbrature chiuse (null se non ci sono). */
function tb_giorno_sintesi(int $dip, string $data, int $k, array $cfg): ?float
{
    if ($data > pr_oggi()) return null;
    $t = tb_giorno($dip, $data, $cfg)[$k] ?? null;
    return $t && $t['nette'] > 0 ? (float)$t['nette'] : null;
}
/** Immagine come data URI (per i documenti da aprire anche senza rete). */
function app_data_uri(string $path, string $mime): string { return is_file($path) ? 'data:' . $mime . ';base64,' . base64_encode((string)file_get_contents($path)) : ''; }
/**
 * Foglio della segnaletica della squadra, come la stampa del gestionale: schemi segnaletici con i km dei punti segnati sopra, cartelli a monte
 * («favorire il rientro», mezzo integrativo), tabella dei punti, barriere del margine sinistro, indicazioni di posizionamento e di sicurezza.
 * Documento HTML completo con le immagini incluse, da aprire anche senza rete.
 */
function sg_foglio_html(int $sid): string
{
    $sq = db()->query("SELECT azienda_id, data FROM v_str_prog_squadre WHERE id = $sid")->fetch(); if (!$sq) return '';
    $S = sq_squadre_json((int)$sq['azienda_id'], (string)$sq['data'], 's.id = ?', [$sid], false); $s = $S[0] ?? null; if (!$s) return '';
    $h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); $g = $s['geo']; $corsia = (string)($g['corsia'] ?? ''); $sx = $corsia !== 'sorpasso';
    $km = fn($k) => (string)($g['punti'][$k]['km'] ?? '');
    $png = ['assets/segnale_favorire_rientro.png' => app_data_uri(__DIR__ . '/../assets/segnale_favorire_rientro.png', 'image/png'), 'assets/segnale_lavori_in_corso.png' => app_data_uri(__DIR__ . '/../assets/segnale_lavori_in_corso.png', 'image/png')];
    $sim = fn($k, $px) => strtr(geo_simbolo($k, $corsia, $px), $png);
    $dir = $g['autostradaId'] ? (string)db()->query('SELECT dir_crescente FROM str_autostrade WHERE id = ' . (int)$g['autostradaId'])->fetchColumn() : '';
    $testa = array_filter([$g['autostrada'] ?? '', $g['carreggiata'] ? sg_carr_nome($dir, $g['carreggiata']) : '', $corsia ? 'corsia da chiudere: ' . mb_strtolower(SG_GRUPPI['chiuse'][1][$corsia] ?? $corsia) : '']);
    $o = (!empty($s['cartelli']['titolo']) ? '<p style="font-size:17px;font-weight:700;margin:0 0 4px">' . $h($s['cartelli']['titolo']) . '</p>' : '') . '<h1>Segnaletica · squadra ' . $s['numero'] . '</h1><p><b>' . $h($s['cantiere'] ? $s['cantiere']['codice'] . ' ' . $s['cantiere']['descrizione'] : '') . '</b><br>' . $h(date('d/m/Y', strtotime($s['data'])))
        . ($s['inizioOra'] || $s['fineOra'] ? ' · orario SIV ' . $h(trim($s['inizioOra'] . ($s['fineOra'] ? '–' . $s['fineOra'] : ''))) : '') . ($s['siv'] !== '' ? ' · <b>SIV ' . $h($s['siv']) . '</b>' : '') . ($testa ? '<br>' . $h(implode(' · ', $testa)) : '') . '</p>';
    // schemi con i punti segnati sopra
    $pos = []; $ids = array_column($s['segnaletica'], 'id');
    if ($ids) foreach (db()->query('SELECT id, posizioni FROM str_segn_righe WHERE id IN (' . implode(',', array_map('intval', $ids)) . ')') as $r) $pos[(int)$r['id']] = json_decode((string)$r['posizioni'], true) ?: [];
    $nomi = ['lavori' => 'lavori in corso', 'testata' => 'ultima freccia testata', 'lavoro' => 'punto di lavoro', 'fine' => 'fine cantiere'];
    foreach ($s['segnaletica'] as $r) {
        $P = $pos[$r['id']] ?? []; $vsx = ($P['verso'] ?? 'sx') === 'sx';
        $img = $r['immagine'] ? db()->query('SELECT file, mime FROM allegati WHERE id = ' . (int)$r['immagine'])->fetch() : null;
        $src = $img ? app_data_uri(allegato_file($img['file']), $img['mime']) : '';
        $lab = ''; foreach ($nomi as $k => $t) { $q = $P[$k] ?? null; if (!$q || $km($k) === '') continue; $up = $q[1] > 0.5;
            $lab .= '<div class="sk" style="left:' . ($q[0] * 100) . '%;top:' . ($q[1] * 100) . '%"><div class="skp"></div><div class="skl" style="' . ($up ? 'bottom' : 'top') . ':14px;transform:translateX(' . ($q[0] > 0.8 ? '-100%' : ($q[0] < 0.2 ? '0' : '-50%')) . ')">' . $h($t) . '<br><b>km ' . $h($km($k)) . '</b></div></div>'; }
        $ext = array_values(array_filter(['rientro', 'integrativo'], fn($k) => $km($k) !== '')); if (!$vsx) $ext = array_reverse($ext);
        $extH = $ext ? '<div class="skx" style="justify-content:' . ($vsx ? 'flex-end' : 'flex-start') . '">' . implode('', array_map(fn($k) => '<div class="skxi">' . $sim($k, $k === 'rientro' ? 70 : 40) . '<div>' . $h(GEO_PUNTI[$k][0]) . '<br><b>km ' . $h($km($k)) . '</b></div></div>', $ext))
            . '<div class="nota" style="text-align:' . ($vsx ? 'right' : 'left') . '">' . ($vsx ? '← verso di marcia · cartelli prima del cantiere' : 'cartelli prima del cantiere · verso di marcia →') . '</div></div>' : '';
        $o .= '<h2>' . $h($r['codice']) . ' · ' . $h($r['descrizione']) . '</h2>' . ($r['documento'] ? '<p class="nota">' . $h($r['documento']) . '</p>' : '')
            . '<div class="skw"><div class="skb">' . ($src ? '<img src="' . $src . '" alt="">' : '<p class="nota">Immagine dello schema non disponibile: consulta il documento del cliente.</p>') . $lab . '</div>' . $extH . '</div>';
    }
    if (!$s['segnaletica']) $o .= '<p class="nota">Nessuno schema segnaletico indicato nella programmazione.</p>';
    // v233: km di ogni cartello (catena dello schema), stazioni chiuse, misure integrative
    $K = $s['cartelli'] ?? null;
    if ($K && !empty($K['schemi'])) {
        $cat = []; foreach (db()->query('SELECT id, codice, catena FROM str_segn_righe WHERE id IN (' . implode(',', array_map('intval', array_keys($K['schemi']))) . ')') as $r) $cat[(int)$r['id']] = [$r['codice'], json_decode((string)$r['catena'], true) ?: []];
        foreach ($K['schemi'] as $rid => $L) { if (!isset($cat[(int)$rid])) continue; [$cod, $C] = $cat[(int)$rid]; $rows = '';
            foreach ($L as $x) { $e = $C[$x['i']] ?? null; if (!$e || $x['km'] === null || (SG_ELEMENTI[$e['e']][1] ?? '') !== 'cartello' && !in_array($e['e'], ['testata', 'raccordo'], true)) continue;
                $rows .= '<tr><td><b>' . $h(km_testo($x['km'])) . '</b></td><td>' . $h(SG_ELEMENTI[$e['e']][0] . ($x['v'] !== '' ? ' ' . $x['v'] : '')) . '</td><td class="nota">' . $h(SG_LATI[$e['lato'] ?? ''] ?? '') . ($x['nota'] ? ' · ' . $h($x['nota']) : '') . '</td></tr>'; }
            if ($rows) $o .= '<h2>Cartelli ' . $h($cod) . ' (km)</h2><table class="punti">' . $rows . '</table>'; }
    }
    if (!empty($K['stazioni'])) $o .= '<p style="color:#b00020;font-weight:700">Stazioni / uscite chiuse: ' . $h($K['stazioni']) . ' — cartello di preavviso prima dell\'ultima uscita aperta.</p>';
    if (!empty($s['misure']['misure'])) $o .= '<h2>Misure integrative</h2><ul>' . implode('', array_map(fn($m) => '<li>' . $h($m) . '</li>', $s['misure']['misure'])) . '</ul>';
    // punti, barriere, indicazioni
    $pt = strtr(geo_punti_html($g), $png); if ($pt) $o .= '<h2>Posizionamento dei cartelli</h2>' . $pt;
    $P = $s['pos'] ?? []; $bar = geo_barriere_html($P['tratto']['barriere'] ?? []); if ($bar) $o .= $bar;
    $N = array_values(array_filter($P['note'] ?? [], fn($n) => $n['scelta'] && trim($n['testo']) !== ''));
    if ($N) $o .= '<h2>Indicazioni</h2><ul class="ind">' . implode('', array_map(fn($n) => '<li class="' . ($n['critico'] ? 'cr' : '') . '"><span class="tg">' . ($n['tipo'] === 'sicurezza' ? 'sicurezza' : 'posizionamento') . '</span> '
        . ($n['km'] !== '' ? '<b>km ' . $h($n['km']) . '</b> ' : '') . $h($n['testo']) . '</li>', $N)) . '</ul>';
    if ($s['note']) $o .= '<h2>Note della programmazione</h2><p style="white-space:pre-wrap">' . $h($s['note']) . '</p>';
    return '<!DOCTYPE html><html lang="it"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><base target="_blank"><title>Segnaletica squadra ' . $s['numero'] . '</title><style>'
        . 'body{font:15px/1.4 Arial,sans-serif;margin:12px;color:#16232b}h1{font-size:19px;margin:0 0 6px}h2{font-size:16px;margin:16px 0 6px;border-bottom:2px solid #f2c300}.nota{color:#5d6b73;font-size:13px}'
        . '.skw{display:flex;flex-direction:column;gap:6px}.skb{position:relative;flex:1;min-width:0}.skb img{width:100%;display:block}.sk{position:absolute;width:0;height:0}.skp{position:absolute;left:-7px;top:-7px;width:14px;height:14px;border:3px solid #d0006f;border-radius:50%;box-sizing:border-box}'
        . '.skl{position:absolute;left:0;transform:translateX(-50%);background:#d0006f;color:#fff;font-size:11px;line-height:1.2;padding:2px 5px;border-radius:4px;white-space:nowrap;text-align:center}.skx{display:flex;flex-wrap:wrap;gap:14px;align-items:flex-end;font-size:13px;margin-top:22px}.skx .nota{flex-basis:100%}.skxi{text-align:center}'
        . 'table.punti{border-collapse:collapse;width:100%}table.punti td{border-bottom:1px solid #dde;padding:4px 6px;vertical-align:middle}ul.ind{list-style:none;padding:0;margin:0}ul.ind li{padding:6px 0;border-bottom:1px solid #eee}li.cr{color:#b00020;font-weight:700}'
        . '.tg{font-size:11px;border:1px solid #889;border-radius:3px;padding:0 4px;color:#445;font-weight:400}a{color:#0f4c5c}</style></head><body>' . $o . '</body></html>';
}
/** Evento «apertura di un documento» (anche senza rete): registro delle prese in carico. */
function app_apertura(array $d, array $e): void
{
    $s = app_squadra((int)$d['id'], (int)($e['sid'] ?? 0)); $tipo = (string)($e['docTipo'] ?? ''); $id = (int)($e['docId'] ?? 0); $sid = (int)$s['id'];
    if ($tipo === 'allegato') { $a = sq_allegato_squadra($sid, $id); $ogg = $a ? $a['nome'] : false; }
    elseif ($tipo === 'foglio') {   // foglio della segnaletica: vale come apertura di tutti gli schemi della squadra
        $u = $GLOBALS['APP_CTX']['u']['username'];
        foreach (db()->query("SELECT r.id, r.codice, r.descrizione FROM str_prog_segn p JOIN str_segn_righe r ON r.id = p.riga_id WHERE p.squadra_id = $sid") as $r) sg_log((int)$d['azienda_id'], $sid, (int)$d['id'], $u, 'schema', 'Schema ' . $r['codice'] . ' · ' . $r['descrizione'] . ' (foglio segnaletica, app)', (int)$r['id']);
        sg_log((int)$d['azienda_id'], $sid, (int)$d['id'], $u, 'foglio', 'Foglio della segnaletica (app)', $sid); return; }
    elseif ($tipo === 'schema') { $r = db()->query("SELECT r.codice, r.descrizione FROM str_prog_segn p JOIN str_segn_righe r ON r.id = p.riga_id WHERE p.squadra_id = $sid AND r.id = $id")->fetch(); $ogg = $r ? 'Schema ' . $r['codice'] . ' · ' . $r['descrizione'] : false; }
    else $ogg = false;
    if ($ogg === false) errore('Documento non previsto per la squadra.');
    sg_log((int)$d['azienda_id'], $sid, (int)$d['id'], $GLOBALS['APP_CTX']['u']['username'], $tipo, (string)$ogg . ' (app)', $id);
}
/** Evento «lettura» di un documento importante: il dipendente conferma di averlo letto (una volta sola). */
function app_lettura(array $d, array $e, array $disp): void
{
    app_richiedi($d, 'documenti'); $id = (int)($e['allegatoId'] ?? 0); [$q] = app_quando($e['quando'] ?? null);
    if (!app_doc_di($d, $id)) errore('Il documento non è più tra i documenti importanti.');
    db()->prepare('INSERT IGNORE INTO app_letture (allegato_id, dipendente_id, letto, dispositivo_id) VALUES (?, ?, ?, ?)')->execute([$id, $d['id'], $q, $disp['id']]);
}
/** Evento «presa in carico» del preposto: tutti i documenti della squadra devono essere stati aperti. */
function app_presa(array $d, array $e): void
{
    $s = app_squadra((int)$d['id'], (int)($e['sid'] ?? 0)); $sid = (int)$s['id']; $chi = $GLOBALS['APP_CTX']['u']['username'];
    if (!in_array('preposto', explode(',', (string)$s['mruoli']), true)) errore('Solo il preposto della squadra prende in carico la programmazione.');
    if ($s['stato'] === 'presa') return;
    $O = ob_squadre([$sid])[$sid] ?? null; if ($O && $O['voci'] && !$O['okIl']) errore('Prima di prendere in carico conferma di aver compreso le produzioni attese (obiettivo della squadra).');   // v241
    $manca = array_values(array_filter(sg_da_aprire($sid, $chi), fn($x) => !$x['aperto']));
    if ($manca) { sg_log((int)$d['azienda_id'], $sid, (int)$d['id'], $chi, 'rifiuto', 'Da aprire: ' . implode(', ', array_column($manca, 'nome')), null);
        errore('Prima di prendere in carico apri ' . (count($manca) === 1 ? 'il documento' : 'tutti i documenti') . ': ' . implode(', ', array_column($manca, 'nome')) . '.'); }
    prog_scrivi($sid, ['stato' => 'presa', 'presa_il' => gmdate('Y-m-d H:i:s'), 'presa_da' => $d['id']]); prog_versione($sid, 'presa', $chi, (int)$d['id']);
    sg_log((int)$d['azienda_id'], $sid, (int)$d['id'], $chi, 'presa', 'Squadra ' . $s['numero'] . ' del ' . date('d/m/Y', strtotime($s['data'])) . ' (app)', $sid);
}
/** v241: il preposto conferma di aver compreso le produzioni attese (registrato con chi e quando; resta finché la programmazione non cambia). */
function app_obiettivo(array $d, array $e): void
{
    $s = app_squadra((int)$d['id'], (int)($e['sid'] ?? 0)); $sid = (int)$s['id'];
    if (!in_array('preposto', explode(',', (string)$s['mruoli']), true)) errore('Conferma l\'obiettivo il preposto della squadra.');
    [$q] = app_quando($e['quando'] ?? null);
    db()->prepare('UPDATE str_prog_squadre SET obiettivo_ok_il = ?, obiettivo_ok_da = ? WHERE id = ? AND obiettivo_ok_il IS NULL')->execute([$q, (int)$d['id'], $sid]);
    sg_log((int)$d['azienda_id'], $sid, (int)$d['id'], $GLOBALS['APP_CTX']['u']['username'], 'obiettivo', 'Produzioni attese comprese (app)', $sid);
}
/** Furgone della squadra per i materiali: quello del caposquadra, altrimenti un furgone tra i mezzi della squadra. */
function app_furgone(int $az, int $dip, int $sid): ?array
{
    $st = db()->prepare("SELECT id, COALESCE(NULLIF(targa, ''), codice) t FROM mezzi WHERE azienda_id = ? AND furgone = 1 AND (caposquadra_id = ? OR id IN (SELECT ref_id FROM str_prog_risorse WHERE squadra_id = ? AND genere = 'mezzo')) ORDER BY caposquadra_id = ? DESC LIMIT 1");
    $st->execute([$az, $dip, $sid, $dip]); $f = $st->fetch();
    return $f ? ['id' => (int)$f['id'], 'targa' => $f['t']] : null;
}
/** Materiali proposti per la prestazione: quelli caricati sul furgone dal magazzino (giacenza del furgone), altrimenti quelli previsti nella programmazione. */
function app_materiali_proposti(int $az, int $dip, int $sid): array
{
    $f = app_furgone($az, $dip, $sid);
    $G = $f ? array_filter(mag_giacenze($az, 'mezzo', $f['id']), fn($q) => $q > 0.0005) : [];
    if ($G) {
        $A = db()->query('SELECT id, codice, descrizione, um FROM articoli WHERE id IN (' . implode(',', array_map('intval', array_keys($G))) . ')')->fetchAll(PDO::FETCH_UNIQUE);
        // v306: le barriere (articoli con codice punzonato) una riga per codice presente sul furgone
        $TR = bar_attivo() ? array_map('intval', db()->query('SELECT id FROM articoli WHERE tracciato = 1 AND id IN (' . implode(',', array_map('intval', array_keys($G))) . ')')->fetchAll(PDO::FETCH_COLUMN)) : []; $RR = [];
        foreach ($G as $a => $q) { $nome = trim(($A[$a]['codice'] ?? '') . ' · ' . ($A[$a]['descrizione'] ?? ''), ' ·');
            if (in_array((int)$a, $TR, true)) { $resto = $q; foreach (bar_giacenze_luogo($az, 'mezzo', $f['id'], (int)$a) as $l => $ql) { $c = (string)db()->query("SELECT codice FROM mag_lotti WHERE id = $l")->fetchColumn(); if ($c === '') continue;
                $RR[] = ['articoloId' => (int)$a, 'descrizione' => $nome, 'lottoCodice' => $c, 'um' => $A[$a]['um'] ?? '', 'caricati' => round(min($ql, $resto), 3)]; $resto -= $ql; } if ($resto > 0.0005) $RR[] = ['articoloId' => (int)$a, 'descrizione' => $nome, 'um' => $A[$a]['um'] ?? '', 'caricati' => round($resto, 3)]; }
            else $RR[] = ['articoloId' => (int)$a, 'descrizione' => $nome, 'um' => $A[$a]['um'] ?? '', 'caricati' => round($q, 3)]; }
        return ['fonte' => 'furgone', 'furgone' => $f, 'righe' => $RR];
    }
    $R = db()->query("SELECT p.articolo_id, p.descrizione, p.um, p.quantita, a.codice, a.descrizione ad FROM str_prog_materiali p LEFT JOIN articoli a ON a.id = p.articolo_id WHERE p.squadra_id = $sid ORDER BY p.ordine, p.id")->fetchAll();
    return ['fonte' => $R ? 'programmazione' : '', 'furgone' => $f, 'righe' => array_map(fn($r) => ['articoloId' => (int)($r['articolo_id'] ?? 0), 'descrizione' => $r['articolo_id'] ? trim($r['codice'] . ' · ' . $r['ad'], ' ·') : $r['descrizione'], 'um' => $r['um'], 'caricati' => (float)$r['quantita']], $R)];
}
/** Anagrafiche per la prestazione dall'app (anche senza rete): persone in forza, mezzi, attrezzature, articoli di magazzino. Liste compatte [id, testo, dettaglio]. */
function app_anagrafiche(array $d): array
{
    $az = (int)$d['azienda_id'];
    $P = db()->query("SELECT id, CONCAT(cognome, ' ', nome) n, codice_project FROM v_dipendenti_strade WHERE azienda_id = $az AND stato = 'in_forza' ORDER BY cognome, nome")->fetchAll(PDO::FETCH_NUM);
    $M = db()->query("SELECT id, COALESCE(NULLIF(targa, ''), codice) t, TRIM(CONCAT(COALESCE(tipo, ''), ' ', COALESCE(descrizione, ''))) d FROM mezzi WHERE azienda_id = $az AND attivo = 1 AND padre_id IS NULL ORDER BY t")->fetchAll(PDO::FETCH_NUM);
    $T = db()->query("SELECT x.id, x.codice, TRIM(CONCAT(COALESCE(x.tipo, ''), ' ', COALESCE(x.descrizione, ''))) d FROM attrezzature x WHERE x.azienda_id = $az AND x.attivo = 1 AND NOT EXISTS (SELECT 1 FROM sol_accessori s WHERE s.attrezzatura_id = x.id) ORDER BY x.codice")->fetchAll(PDO::FETCH_NUM);
    $A = db()->query("SELECT id, CONCAT(codice, ' · ', descrizione) t, um FROM articoli WHERE azienda_id = $az AND attivo = 1 AND movimenta = 1 ORDER BY descrizione")->fetchAll(PDO::FETCH_NUM);
    $n = fn($L) => array_map(fn($r) => [(int)$r[0], (string)$r[1], (string)($r[2] ?? '')], $L);
    return ['il' => gmdate('c'), 'persone' => $n($P), 'mezzi' => $n($M), 'attrezzature' => $n($T), 'articoli' => $n($A)];
}
/** Evento «prestazione» (definitiva) dal caposquadra o dal preposto: persone, mezzi e attrezzature (con chi li guida), materiali (usati dal furgone o altri), lavori.
 *  Una sola volta per uuid; una prestazione per cantiere, giorno e caposquadra; collegata alla programmazione (md_teste.squadra_id). */
function app_prestazione(array $d, array $e, string $uuid): array
{
    $st = db()->prepare("SELECT ref_id FROM app_invii WHERE uuid = ? AND tipo = 'prestazione'"); $st->execute([$uuid]); if ($x = $st->fetchColumn()) return ['id' => (int)$x, 'doppia' => true];
    $dip = (int)$d['id']; $az = (int)$d['azienda_id']; $s = app_squadra($dip, (int)($e['sid'] ?? 0));
    if (!in_array('preposto', explode(',', (string)$s['mruoli']), true) && !app_puo($d, 'prestazione')) errore('La prestazione la crea il caposquadra o il preposto della squadra.');
    $st = db()->prepare('SELECT anno, numero FROM v_str_prestazioni WHERE azienda_id = ? AND data = ? AND cantiere_id = ? AND caposquadra_id = ? LIMIT 1'); $st->execute([$az, $s['data'], $s['cantiere_id'], $dip]);
    if ($p = $st->fetch()) errore('C\'è già la prestazione ' . $p['anno'] . '/' . $p['numero'] . ' per questo cantiere e giorno: per modificarla usa il gestionale.');
    $furg = app_furgone($az, $dip, (int)$s['id']); $righe = []; $pers = [];
    foreach ((array)($e['righe'] ?? []) as $r) if (($r['tipo'] ?? '') === 'personale' && (float)($r['quantita'] ?? 0) > 0) $pers[(int)($r['dipendenteId'] ?? 0)] = true;
    foreach ((array)($e['righe'] ?? []) as $r) {
        $q = round((float)($r['quantita'] ?? 0), 3); if ($q <= 0) continue; $tp = (string)($r['tipo'] ?? '');
        if ($tp === 'personale') { $righe[] = ['tipo' => 'personale', 'dipendenteId' => (int)($r['dipendenteId'] ?? 0), 'quantita' => min(24, $q)]; continue; }
        if ($tp === 'mezzo' || $tp === 'attrezzatura') {
            $op = (int)($r['operatoreId'] ?? 0); if ($op && !isset($pers[$op])) errore('Chi guida un mezzo deve essere tra le persone della prestazione.');
            $righe[] = ['tipo' => $tp, $tp === 'mezzo' ? 'mezzoId' : 'attrezzaturaId' => (int)($r['refId'] ?? 0), 'operatoreId' => $op, 'oreDaDip' => $op && !empty($r['oreDaDip']) ? 1 : 0, 'quantita' => min(24, $q)]; continue; }
        if ($tp === 'materiale') {
            $art = (int)($r['articoloId'] ?? 0); $dalFurgone = ($r['origine'] ?? '') === 'mezzo' && $furg && $art;
            // dal furgone: scarico al cantiere e, per quanto resta, lista di rientro al magazzino (documenti di magazzino della prestazione); altrimenti solo il consumo
            $righe[] = ['tipo' => 'materiale', 'articoloId' => $art ?: 0, 'descrizione' => mb_substr((string)($r['descrizione'] ?? ''), 0, 255), 'um' => mb_substr((string)($r['um'] ?? ''), 0, 12), 'quantita' => $q,
                'origine' => $dalFurgone ? 'mezzo' : 'magazzino', 'mezzoId' => $dalFurgone ? $furg['id'] : 0, 'lottoCodice' => mb_substr((string)($r['lottoCodice'] ?? ''), 0, 60)];
        }
    }
    if (!array_filter($righe, fn($r) => $r['tipo'] === 'personale')) errore('Indica le ore di almeno una persona.');
    $LAV = ob_lavorazioni_controlla((int)$s['id'], (array)($e['lavorazioni'] ?? []), (int)$s['cantiere_id']);   // v241: lavorazioni eseguite obbligatorie
    $r = str_prestazione_scrivi($GLOBALS['APP_CTX']['u'], ['cantiereId' => (int)$s['cantiere_id'], 'data' => $s['data'], 'descrizione' => mb_substr(trim((string)($e['descrizione'] ?? '')) ?: (string)$s['descrizione'], 0, 250),
        'note' => trim(mb_substr(trim((string)($e['note'] ?? '')), 0, 4000) . "\n(dall'app, programmazione " . ($s['doc_anno'] ?? '') . '/' . ($s['doc_numero'] ?? '') . ')'), 'caposquadraId' => $dip, 'furgoneId' => $furg['id'] ?? 0, 'righe' => $righe]);
    db()->prepare('UPDATE md_teste h JOIN str_prestazioni p ON p.testa_id = h.id SET h.squadra_id = ? WHERE p.id = ?')->execute([$s['id'], $r['id']]);   // prestazione collegata alla programmazione
    ob_lavorazioni_scrivi((int)$r['id'], $LAV);
    db()->prepare("INSERT IGNORE INTO app_invii (uuid, tipo, ref_id, dipendente_id, ricevuto) VALUES (?, 'prestazione', ?, ?, UTC_TIMESTAMP())")->execute([$uuid, $r['id'], $dip]);
    $n = db()->query('SELECT anno, numero FROM v_str_prestazioni WHERE id = ' . (int)$r['id'])->fetch();
    return ['id' => (int)$r['id'], 'numero' => $n['anno'] . '/' . str_pad((string)$n['numero'], 4, '0', STR_PAD_LEFT), 'avvisi' => array_merge($r['avvisi'], $r['avvisiMagazzino'] ?? [])];
}
/** Foto dall'app (anche inviata dopo, senza rete): «pre» sulla programmazione, «post» e «altre» sulla prestazione (indicata dall'uuid del suo invio). Una sola volta per uuid. */
function app_foto(array $d): array
{
    $uuid = strtolower((string)($_POST['uuid'] ?? '')); if (!preg_match('/^[0-9a-f-]{36}$/', $uuid)) errore('Foto non valida.');
    $st = db()->prepare("SELECT ref_id FROM app_invii WHERE uuid = ? AND tipo = 'foto'"); $st->execute([$uuid]); if ($x = $st->fetchColumn()) return ['id' => (int)$x, 'doppia' => true];
    $k = (string)($_POST['contesto'] ?? ''); if (!in_array($k, ['pre', 'post', 'altre'], true)) errore('Tipo di foto non valido.');
    $dip = (int)$d['id']; $az = (int)$d['azienda_id'];
    if ($k === 'pre') { $s = app_squadra($dip, (int)($_POST['sid'] ?? 0)); $tipo = 'str_prog'; $ref = (int)$s['id']; }
    else { $st = db()->prepare("SELECT ref_id FROM app_invii WHERE uuid = ? AND tipo = 'prestazione' AND dipendente_id = ?"); $st->execute([(string)($_POST['prestazione'] ?? ''), $dip]);
        $ref = (int)$st->fetchColumn(); if (!$ref) errore('La prestazione di queste foto non è ancora arrivata.', 409); $tipo = 'str_prest'; }
    $f = $_FILES['file'] ?? null; if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > 15 * 1024 * 1024) errore('Foto non ricevuta o troppo grande.');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']) ?: ''; if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/heic', 'image/heif'], true)) errore('Il file non è una foto.');
    $file = gmdate('Y') . '/' . bin2hex(random_bytes(16)) . '.dat'; @mkdir(cartella_allegati() . '/' . gmdate('Y'), 0775, true);
    if (!move_uploaded_file($f['tmp_name'], allegato_file($file))) errore('Foto non salvata.', 500);
    $nome = FOTO_TIPI[$k] . ' ' . pr_locale(app_quando($_POST['quando'] ?? null)[0], 'd-m-Y H.i') . '.' . ($mime === 'image/png' ? 'png' : 'jpg');
    db()->prepare('INSERT INTO allegati (tipo, ref_id, nome, file, mime, dimensione, caricato_da, ordine, categoria_id, azienda_id, divisione_id) VALUES (?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?)')
        ->execute(array_merge([$tipo, $ref, $nome, $file, $mime, (int)$f['size'], mb_substr('app:' . trim($d['cognome'] . ' ' . $d['nome']), 0, 60), prg_foto_tipo($az, $k)], all_ctx($tipo, $az)));
    $id = (int)db()->lastInsertId();
    db()->prepare("INSERT IGNORE INTO app_invii (uuid, tipo, ref_id, dipendente_id, ricevuto) VALUES (?, 'foto', ?, ?, UTC_TIMESTAMP())")->execute([$uuid, $id, $dip]);
    return ['id' => $id];
}

/** Profilo dell'app: nome del ruolo dell'utente nella divisione (es. Caposquadra, Operaio). */
function app_profilo(array $d): string
{
    $st = db()->prepare('SELECT r.nome FROM utenti_accessi a JOIN ruoli_div r ON r.divisione_id = a.divisione_id AND r.codice = a.ruolo WHERE a.utente_id = ? AND a.divisione_id = ?'); $st->execute([(int)$d['utente_id'], (int)$d['divisione_id']]);
    return (string)($st->fetchColumn() ?: '');
}
/** Istante UTC di un evento: l'ora del telefono se plausibile (non nel futuro, non più vecchia di 72 ore), altrimenti l'ora del server. */
function app_quando($v): array
{
    $now = time(); $ts = is_string($v) && $v !== '' ? strtotime($v) : false;
    if ($ts === false || $ts > $now + 300 || $ts < $now - 72 * 3600) return [gmdate('Y-m-d H:i:s', $now), $ts === false ? null : gmdate('Y-m-d H:i:s', $ts), $ts !== false];
    return [gmdate('Y-m-d H:i:s', min($ts, $now)), gmdate('Y-m-d H:i:s', $ts), false];
}
function app_num($v): ?float { return isset($v) && is_numeric($v) ? (float)$v : null; }

function app_api(string $a): void
{
    app_cors();
    $m = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($m === 'OPTIONS') { http_response_code(204); exit; }
    $post = ['app_off_int', 'app_off_pass', 'app_ass_inizia', 'app_ass_frame', 'app_ass_esito', 'app_ass_fine', 'app_segnala', 'app_cod_impara', 'app_mag_evadi', 'app_mag_mancanze', 'app_inv_conta', 'app_ddt', 'app_rda_salva', 'app_art_ia', 'app_art_scelta', 'app_art_indizio', 'app_art_confronta', 'app_ind_ia', 'app_ind_scelta', 'app_vs_salva', 'app_accedi', 'app_attiva', 'app_sync', 'app_anomalia', 'app_esci', 'app_foto', 'app_password', 'app_ferie_salva', 'app_ferie_azione', 'app_notifiche_lette', 'app_fi_consegna', 'app_fi_refresh_salva', 'app_ns_spesa', 'app_ns_azione', 'app_pernotto_salva', 'app_pernotto_decidi', 'app_pec_riscontro', 'app_pec_chiedi', 'app_sol_controllo'];
    if (in_array($a, $post, true) !== ($m === 'POST')) errore('Metodo non consentito.', 405);
    if (man_in_corso()) man_rifiuta();   // v342: durante la manutenzione l'app lavora senza rete (dati in coda sul telefono)
    if ($a === 'app_accedi') app_accedi();
    if ($a === 'app_attiva') errore('Da questa versione si entra con utente e password: aggiorna l\'app e chiedi utente e password all\'ufficio.');
    [$disp, $d] = app_dispositivo(); $dip = (int)$d['id']; $az = (int)$d['azienda_id']; app_contesto($d);
    switch ($a) {
        case 'app_stato': json_out(app_stato($d, $disp));
        case 'app_apk': appagg_apk();   // v312: APK nuovo, scaricato dall'app
        case 'app_ass_inizia': case 'app_ass_frame': case 'app_ass_esito': case 'app_ass_fine': ass_app($a, $d); break;   // v314: assistenza
        case 'app_segnala':   // v313: 🐞 dall'app
            $st = db()->prepare('SELECT username FROM utenti WHERE id = ?'); $st->execute([(int)$d['utente_id']]);
            json_out(col_segnala(['utenteId' => (int)$d['utente_id'] ?: null] + input(), null, 'app', (string)($st->fetchColumn() ?: ($d['cognome'] . ' ' . $d['nome']))));
        case 'app_rda': case 'app_rda_salva': case 'app_art_cerca': case 'app_art_ia': case 'app_art_scelta': case 'app_ia_info': app_rda_api($a, $d); break;
        case 'app_art_indizio': case 'app_art_confronta': case 'app_ind_cerca': case 'app_ind_ia': case 'app_ind_scelta': ind_app_api($a, $d); break;   // v335 (app 1.31.0): segnala un articolo, pezzi da riconoscere, foto di riferimento   // v237: richieste d'acquisto e ricerca degli articoli
        case 'app_fi_test': case 'app_fi_consegna': case 'app_fi_refresh': case 'app_fi_refresh_salva': fi_app_api($a, $d); break;   // v205: formazione interna
        case 'app_password':
            // cambio della password dall'app (obbligatorio al primo accesso con la password provvisoria)
            $in = input(); $st = db()->prepare('SELECT password_hash FROM utenti WHERE id = ?'); $st->execute([$disp['utente_id']]);
            if (!password_verify((string)($in['attuale'] ?? ''), (string)$st->fetchColumn())) errore('La password attuale non è corretta.');
            $nuova = (string)($in['nuova'] ?? ''); controlla_password($nuova);
            if (hash_equals((string)($in['attuale'] ?? ''), $nuova)) errore('La nuova password deve essere diversa da quella provvisoria.');
            db()->prepare('UPDATE utenti SET password_hash = ?, cambio_password = 0 WHERE id = ?')->execute([password_hash($nuova, PASSWORD_DEFAULT), $disp['utente_id']]);
            registra('app_password', "utente {$disp['utente_id']}"); json_out(['ok' => true]);
        case 'app_cantieri':
            $q = trim((string)($_GET['q'] ?? '')); if (mb_strlen($q) < 2) json_out(['cantieri' => []]);
            $prog = sq_cantieri_programmati($dip, pr_oggi());
            if ($prog) json_out(['cantieri' => array_values(array_filter($prog, fn($k) => mb_stripos($k['codice'] . ' ' . $k['descrizione'], $q) !== false))]);
            $st = db()->prepare("SELECT k.id, k.codice, k.descrizione FROM v_cantieri_strade k LEFT JOIN str_odl o ON o.id = k.odl_id WHERE k.azienda_id = ? AND k.attivo = 1 AND (k.codice LIKE ? OR k.descrizione LIKE ? OR k.codice_committente LIKE ? OR o.codice_committente LIKE ?) ORDER BY k.codice LIMIT 25");
            $st->execute([$az, "%$q%", "%$q%", "%$q%", "%$q%"]);
            json_out(['cantieri' => array_map(fn($k) => ['id' => (int)$k['id'], 'codice' => $k['codice'], 'descrizione' => mb_substr($k['descrizione'], 0, 80)], $st->fetchAll())]);
        case 'app_sync': json_out(app_sync($d, $disp));
        case 'app_cod_leggi': case 'app_cod_impara': case 'app_mag_liste': case 'app_mag_lista': case 'app_mag_evadi': case 'app_mag_mancanze': mapp_app_api($a, $d, $disp); break;   // 1.27.0
        case 'app_inv_cerca':   // 1.26.0: inventario dal telefono
            app_richiedi($d, 'inventario'); json_out(['articoli' => inv_cerca($az, (string)($_GET['q'] ?? ''))]);
        case 'app_inv_conta':
            app_richiedi($d, 'inventario'); $in = input(); $uuid = (string)($in['uuid'] ?? ''); if (!preg_match('/^[0-9a-f-]{36}$/', $uuid)) errore('Conteggio non valido.');
            $i = db()->query('SELECT * FROM mag_inventari WHERE id = ' . (int)($in['inventarioId'] ?? 0) . " AND azienda_id = $az")->fetch(); if (!$i) errore('Inventario non trovato.');
            $chi = (string)db()->query('SELECT username FROM utenti WHERE id = ' . (int)$disp['utente_id'])->fetchColumn();
            $q = numero_dec_o_null($in['quantita'] ?? null, 'Quantità', 9999999, 3); if ($q === null) errore('Indica la quantità.');
            $rid = inv_conta($i, (int)($in['articoloId'] ?? 0), (float)$q, (string)($in['lotto'] ?? ''), numero_dec_o_null($in['costo'] ?? null, 'Costo unitario', 99999999, 5), (string)($in['nota'] ?? ''), $chi, 'app', $uuid);
            json_out(['ok' => true, 'id' => $rid]);
        case 'app_ddt':   // 1.25.0: DDT ricevuto (foto del DDT, magazzino o cantiere, controlli di chi riceve): va al magazziniere
            if (!function_exists('ric_attivo') || !ric_attivo()) errore('Funzione non ancora attiva.');
            $uuid = (string)($_POST['uuid'] ?? ''); if (!preg_match('/^[0-9a-f-]{36}$/', $uuid)) errore('DDT non valido.');
            $in = json_decode((string)($_POST['dati'] ?? ''), true) ?: []; $chi = (string)db()->query('SELECT username FROM utenti WHERE id = ' . (int)$disp['utente_id'])->fetchColumn();
            $foto = $_FILES['foto'] ?? null; if (!$foto || !is_array($foto['name'] ?? null) || !count($foto['name'])) errore('Manca la foto del DDT.');
            $st = db()->prepare('SELECT id FROM mag_arrivi WHERE uuid = ?'); $st->execute([$uuid]); if ($gia = $st->fetchColumn()) json_out(['ok' => true, 'id' => (int)$gia]);
            $pdo = db(); $pdo->beginTransaction(); $id = ric_nuovo($az, $chi, 'app', ['luogoTipo' => $in['luogoTipo'] ?? '', 'magazzinoId' => $in['magazzinoId'] ?? 0, 'cantiereId' => $in['cantiereId'] ?? 0, 'note' => $in['note'] ?? '',
                'controlli' => ['merce_qta' => $in['ctrQta'] ?? '', 'merce_natura' => $in['ctrNat'] ?? '']], $uuid);
            $fi = new finfo(FILEINFO_MIME_TYPE); $n = 0;
            foreach (array_keys($foto['name']) as $i) { if ($n >= 8 || $foto['error'][$i] !== UPLOAD_ERR_OK || $foto['size'][$i] > 15 * 1024 * 1024) continue; $mime = $fi->file($foto['tmp_name'][$i]) ?: '';
                if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'], true)) continue;
                $file = gmdate('Y') . '/' . bin2hex(random_bytes(16)) . '.dat'; @mkdir(cartella_allegati() . '/' . gmdate('Y'), 0775, true);
                if (!move_uploaded_file($foto['tmp_name'][$i], allegato_file($file))) continue;
                $pdo->prepare("INSERT INTO allegati (tipo, ref_id, nome, file, mime, dimensione, caricato_da, ordine, azienda_id, divisione_id) VALUES ('mag_arrivo', ?, ?, ?, ?, ?, ?, ?, ?, ?)")
                    ->execute([$id, 'DDT pagina ' . ($n + 1) . ($mime === 'application/pdf' ? '.pdf' : '.jpg'), $file, $mime, (int)$foto['size'][$i], mb_substr($chi, 0, 60), ++$n, $az, divisione_di($az, 'strade')]); }
            if (!$n) errore('La foto del DDT non è valida.');
            $pdo->commit(); ric_hash($id);
            ric_notifica($az, 'str_magazzino', "DDT ricevuto n. $id caricato dall'app da " . trim($d['cognome'] . ' ' . $d['nome']) . ': da registrare.', "#strricevimento/$id");
            registra('app_ddt', "arrivo $id"); json_out(['ok' => true, 'id' => $id]);
        case 'app_anomalia':
            app_richiedi($d, 'anomalie');
            $uuid = (string)($_POST['uuid'] ?? ''); if (!preg_match('/^[0-9a-f-]{36}$/', $uuid)) errore('Segnalazione non valida.');
            json_out(['ok' => true] + tb_anomalia_salva($d, $_POST, $_FILES['file'] ?? null, 'app:' . trim($d['cognome'] . ' ' . $d['nome']), $uuid));
        case 'app_sol': app_richiedi($d, 'sollevamento'); json_out(sol_app_dati($d));   // v231: accessori di sollevamento
        case 'app_sol_controllo':
            app_richiedi($d, 'sollevamento');
            $uuid = (string)($_POST['uuid'] ?? ''); if (!preg_match('/^[0-9a-f-]{36}$/', $uuid)) errore('Controllo non valido.');
            $in = json_decode((string)($_POST['dati'] ?? ''), true); if (!is_array($in)) errore('Controllo non valido.');
            $in['verificatore'] = trim($d['nome'] . ' ' . $d['cognome']);
            json_out(['ok' => true] + sol_controllo_salva($az, $in, $_FILES['foto'] ?? null, 'app:' . trim($d['cognome'] . ' ' . $d['nome']), 'app', $uuid, $dip));
        case 'app_vs':   // v235: visite di sicurezza in cantiere
            app_richiedi($d, 'visite'); json_out(vs_app_dati($d, data_iso($_GET['data'] ?? '', 'data') ?: pr_oggi()));
        case 'app_vs_salva':
            app_richiedi($d, 'visite');
            $uuid = (string)($_POST['uuid'] ?? ''); if (!preg_match('/^[0-9a-f-]{36}$/', $uuid)) errore('Visita non valida.');
            $in = json_decode((string)($_POST['dati'] ?? ''), true); if (!is_array($in)) errore('Visita non valida.'); unset($in['id']);
            json_out(['ok' => true] + vs_salva($az, $in, $_FILES, 'app:' . trim($d['cognome'] . ' ' . $d['nome']), 'app', $uuid, $d));
        case 'app_storico': app_richiedi($d, 'timbratura'); json_out(app_storico($d));
        case 'app_organigramma':
            // organigramma aziendale e della sicurezza delle aree del dipendente; nomine valide per l'azienda o per le sue aree
            app_richiedi($d, 'organigramma'); $aree = org_aree_dipendente($dip); $O = [];
            $st = db()->prepare("SELECT s.*, a.nome an FROM org_schemi s LEFT JOIN aree a ON a.id = s.area_id WHERE s.azienda_id = ? AND (s.tipo = 'aziendale'" . ($aree ? ' OR s.area_id IN (' . implode(',', $aree) . ')' : '') . ") ORDER BY s.tipo, a.nome");
            $st->execute([$az]);
            foreach ($st as $s) $O[] = org_schema_json($s) + ['area' => $s['an'] ?? ''];
            json_out(['schemi' => $O, 'nomine' => array_map(fn($n) => array_intersect_key($n, array_flip(['id', 'tipo', 'persona', 'esterno', 'qualifica', 'ambito', 'aree', 'scadenza', 'stato'])), nomine_elenco($az, $aree, true)),
                'azienda' => nome_azienda($az)]);
        case 'app_anagrafiche': json_out(app_anagrafiche($d));
        case 'app_foto': json_out(['ok' => true] + app_foto($d));
        case 'app_off_dati':   // v355: officina (ordini della sede, lavorazioni, ricambi del magazzino, colleghi)
            if (!app_puo($d, 'officina') && !app_puo($d, 'off_consegne')) app_richiedi($d, 'officina'); json_out(off_app_dati($d));
        case 'app_off_pass':   // v357: consegna o ritiro dall'app (multipart: uuid, dati, foto[], firma), una volta sola per uuid
            app_richiedi($d, 'off_consegne'); json_out(['ok' => true] + off_app_pass($d, $_FILES));
        case 'app_off_int':
            app_richiedi($d, 'officina'); json_out(['ok' => true] + off_app_int($d, input()));
        case 'app_mezzi':
            app_richiedi($d, 'mezzi'); json_out(['ogg' => ($_GET['ogg'] ?? 'm') === 'a' ? 'a' : 'm', 'elenco' => app_mezzi($d, ($_GET['ogg'] ?? 'm') === 'a' ? 'a' : 'm')]);
        case 'app_mezzo':
            app_richiedi($d, 'mezzi'); json_out(app_mezzo($d, ($_GET['ogg'] ?? 'm') === 'a' ? 'a' : 'm', (int)($_GET['id'] ?? 0)));
        case 'app_prog':
            app_richiedi($d, 'programmazione');
            $data = data_iso($_GET['data'] ?? '', 'data') ?: pr_oggi();
            json_out(['data' => $data, 'squadre' => app_prog($d, $data)]);
        case 'app_portale':   // v253: dati del portale Autostrade sul tratto della squadra (lettura salvata); con POST si legge dal portale
            app_richiedi($d, 'programmazione'); $sid = (int)($_GET['sid'] ?? 0); app_squadra($dip, $sid);
            if ($_SERVER['REQUEST_METHOD'] === 'POST') { try { $r = agei_aggiorna($sid, app_contesto($d)['u']['username'] . ' (app)'); } catch (RuntimeException $e) { errore('Portale Autostrade: ' . $e->getMessage()); } json_out($r); }
            json_out(agei_dati($sid));
        case 'app_allegato':
            // documento di una squadra di cui il dipendente fa parte (allegato o immagine dello schema segnaletico): scaricarlo non vale come apertura
            $id = (int)($_GET['id'] ?? 0); $sid = (int)($_GET['sid'] ?? 0); $tipo = (string)($_GET['tipo'] ?? 'allegato');
            if ($tipo === 'foglio') { app_squadra($dip, $sid); $html = sg_foglio_html($sid); header('Content-Type: text/html; charset=utf-8'); header('Content-Length: ' . strlen($html)); header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, no-store'); echo $html; exit; }
            if ($tipo === 'portale') { app_richiedi($d, 'programmazione'); app_squadra($dip, $sid); agei_doc($sid, (string)($_GET['cat'] ?? ''), (string)($_GET['doc'] ?? '')); }   // v253: documento del tipologico di una barriera dal portale
            if ($tipo === 'schema') { app_squadra($dip, $sid); if (!db()->query("SELECT 1 FROM str_prog_segn WHERE squadra_id = $sid AND riga_id = $id")->fetchColumn()) errore('Schema non previsto.', 404);
                $img = sg_immagini([$id])[$id] ?? 0; $x = $img ? db()->query("SELECT * FROM allegati WHERE id = $img")->fetch() : null; }
            elseif ($tipo === 'mezzo') { app_richiedi($d, 'mezzi'); $x = app_mezzo_file($d, ($_GET['ogg'] ?? 'm') === 'a' ? 'a' : 'm', $sid, $id); }   // manuale o documento del mezzo (sid = id del mezzo)
            elseif ($tipo === 'artFoto') {   // v335: foto di riferimento di un articolo (indizio validato) o foto mandata da sé
                $x = (app_puo($d, 'rda') || app_puo($d, 'articoli') || app_puo($d, 'inventario') || app_puo($d, 'magazzino')) ? db()->query("SELECT a.* FROM allegati a JOIN art_indizi i ON i.id = a.ref_id WHERE a.id = $id AND a.tipo = 'art_indizio' AND i.azienda_id = $az
                    AND (i.stato = 'validato' OR i.uuid IN (SELECT uuid FROM app_invii WHERE tipo = 'indizio' AND dipendente_id = $dip))")->fetch() : null; }
            elseif ($tipo === 'formazione') { $x = (app_puo($d, 'formazione') || app_puo($d, 'formazione_docente')) ? fi_app_materiale($d, $id) : null; }   // materiale di formazione interna
            elseif ($tipo === 'fiFoto') { app_richiedi($d, 'formazione_docente'); $x = db()->query("SELECT a.* FROM allegati a JOIN fi_refresh r ON r.evento_id = a.ref_id AND r.docente_id = $dip WHERE a.id = $id AND a.tipo = 'fi_refresh'")->fetch(); }
            elseif ($tipo === 'importante') {   // documento importante condiviso con l'app
                app_richiedi($d, 'documenti'); $x = app_doc_di($d, $id) ? db()->query("SELECT * FROM allegati WHERE id = $id")->fetch() : null; }
            else { app_squadra($dip, $sid); $x = sq_allegato_squadra($sid, $id); }   // allegato della squadra o del suo cantiere, accordo quadro, attuativo, ODL
            if (!$x) errore('Documento non trovato.', 404);
            $path = allegato_file($x['file']); if (!is_file($path)) errore('File non trovato sul server.', 404);
            header('Content-Type: ' . $x['mime']); header('Content-Length: ' . filesize($path)); header("Content-Disposition: inline; filename*=UTF-8''" . rawurlencode($x['nome']));
            header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, no-store'); readfile($path); exit;
        // ferie e permessi (v119): le proprie richieste e, se il ruolo è nel flusso, quelle da autorizzare
        case 'app_ferie':
            app_richiedi($d, 'ferie'); $div = (int)$d['divisione_id'];
            json_out(ferie_dati($az, $div, (int)$d['utente_id'], false, false, (int)($_GET['anno'] ?? 0) ?: (int)substr(pr_oggi(), 0, 4)));
        case 'app_ferie_doc':
            app_richiedi($d, 'ferie'); $f = ferie_doc((int)($_GET['id'] ?? 0)); if ((int)$f['azienda_id'] !== $az) errore('Richiesta non trovata.', 404);
            json_out(ferie_doc_dati((int)$f['id'], (int)$d['utente_id'], false, false));
        case 'app_ferie_salva':
            app_richiedi($d, 'ferie'); $in = input(); $id = (int)($in['id'] ?? 0);
            if ($id) { $f = ferie_doc($id); if ((int)$f['dipendente_id'] !== $dip) errore('Puoi rettificare solo le tue richieste.', 403); }
            $u = app_contesto($d)['u'];
            $f = ferie_scrivi($id, $dip, $az, (int)$d['divisione_id'], (array)($in['giorni'] ?? []), trim((string)($in['note'] ?? '')), $u['username'], (int)$d['utente_id'], false);
            registra($id ? 'ferie_rettifica' : 'ferie_richiesta', ferie_numero($f) . ' (app)');
            json_out(['ok' => true, 'id' => (int)$f['id'], 'numero' => ferie_numero($f)]);
        case 'app_ferie_azione':
            app_richiedi($d, 'ferie'); $in = input(); $f = ferie_doc((int)($in['id'] ?? 0)); if ((int)$f['azienda_id'] !== $az) errore('Richiesta non trovata.', 404);
            $azione = (string)($in['azione'] ?? ''); if (!in_array($azione, ['approva', 'rifiuta', 'annulla'], true)) errore('Azione non valida.');
            $u = app_contesto($d)['u'];
            $f = ferie_azione((int)$f['id'], $azione, trim((string)($in['note'] ?? '')), $u['username'], (int)$d['utente_id'], false);
            registra('ferie_' . $azione, ferie_numero($f) . ' (app)');
            json_out(['ok' => true, 'stato' => $f['stato']]);
        // v230: PEC assegnate a chi usa l'app (utente collegato): elenco, lettura (registrata), allegati letti dalla casella, riscontro, richiesta di risposta
        case 'app_pec':
            $u = app_pec_utente($d); $E = pec_elenco($az, $u, '', 'mie', trim((string)($_GET['q'] ?? '')), '', 0); json_out($E + ['conteggi' => pec_conteggi($az, $u, '')]);
        case 'app_pec_doc':
            $u = app_pec_utente($d); $id = (int)($_GET['id'] ?? 0); $m = db()->query("SELECT * FROM pec_messaggi WHERE id = $id AND azienda_id = $az")->fetch() ?: errore('PEC non trovata.', 404);
            if (pec_ruolo($u, $m) !== 'destinatario') errore('Questa PEC non ti è stata assegnata.', 403); pec_segna_letta($id, $u); json_out(['pec' => pec_doc_json($m, $u, 'destinatario')]);
        case 'app_pec_allegato':
            $u = app_pec_utente($d); $id = (int)($_GET['id'] ?? 0); $m = db()->query("SELECT * FROM pec_messaggi WHERE id = $id AND azienda_id = $az")->fetch() ?: errore('PEC non trovata.', 404);
            if (pec_ruolo($u, $m) !== 'destinatario') errore('Questa PEC non ti è stata assegnata.', 403);
            $x = pec_allegato_da_raw(pec_raw($m), $m['tipo'], (int)($_GET['i'] ?? 0)) ?? errore('Allegato non trovato.', 404); pec_evento($id, $u['username'], 'allegato', 'dall\'app');
            header('Content-Type: ' . (preg_match('#^[\w.+-]+/[\w.+-]+$#', $x[1]) ? $x[1] : 'application/octet-stream')); header('Content-Length: ' . strlen($x[2])); header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($x[0])); header('X-Content-Type-Options: nosniff'); echo $x[2]; exit;
        case 'app_pec_riscontro':
            $u = app_pec_utente($d); $in = input(); $id = (int)($in['id'] ?? 0); $m = db()->query("SELECT * FROM pec_messaggi WHERE id = $id AND azienda_id = $az")->fetch() ?: errore('PEC non trovata.', 404);
            $st = db()->prepare('UPDATE pec_destinatari SET riscontro_il = UTC_TIMESTAMP(), riscontro_nota = ? WHERE pec_id = ? AND utente_id = ?'); $st->execute([mb_substr(trim((string)($in['nota'] ?? '')), 0, 500), $id, (int)$u['id']]);
            if (!$st->rowCount()) errore('La PEC non è assegnata a te.', 403);
            pec_evento($id, $u['username'], 'riscontro', 'dall\'app'); pec_notifica(pec_smistatori($az), $az, "#pec/$id", $u['nome'] . ' ha dato riscontro alla PEC ' . pec_num_txt($m) . ': «' . mb_substr($m['oggetto'], 0, 80) . '»', (int)$u['id']); json_out(['ok' => true]);
        case 'app_pec_chiedi':
            $u = app_pec_utente($d); $in = input(); $id = (int)($in['id'] ?? 0); $m = db()->query("SELECT * FROM pec_messaggi WHERE id = $id AND azienda_id = $az")->fetch() ?: errore('PEC non trovata.', 404);
            if (pec_ruolo($u, $m) !== 'destinatario') errore('Questa PEC non ti è stata assegnata.', 403);
            $t = trim((string)($in['testo'] ?? '')); if ($t === '') errore('Scrivi la bozza della risposta.');
            db()->prepare('INSERT INTO pec_richieste (pec_id, utente_id, testo) VALUES (?, ?, ?)')->execute([$id, (int)$u['id'], mb_substr($t, 0, 20000)]);
            pec_evento($id, $u['username'], 'richiesta_risposta', 'dall\'app'); pec_notifica(pec_smistatori($az), $az, "#pec/$id", $u['nome'] . ' chiede di rispondere alla PEC ' . pec_num_txt($m) . ': «' . mb_substr($m['oggetto'], 0, 80) . '»', (int)$u['id']); json_out(['ok' => true]);
        // v223: pernotti: le mie richieste e quelle da autorizzare (direzione), nuova richiesta, autorizzazione; ricerca di persone, lavori, corsi e visite
        case 'app_pernotti':
            app_richiedi($d, 'pernotti'); $u = al_utente_app($d); $t = rpn_tipo($az); $F = rpn_flusso($az);
            $st = db()->prepare("SELECT h.* FROM md_teste h WHERE h.tipo_id = ? AND h.azienda_id = ? AND h.stato <> 'annullato' AND (h.stato = 'in_autorizzazione' OR (h.creato_da = ? AND (h.data_fine >= DATE_SUB(CURDATE(), INTERVAL 7 DAY) OR h.stato IN ('bozza', 'rifiutato')))) ORDER BY h.data, h.id");
            $st->execute([$t['id'], $az, $u['username']]); $mie = []; $daAut = [];
            foreach ($st as $h) { $x = rpn_json((int)$h['id'], $u); if ($x['puoDecidere'] && $h['stato'] === 'in_autorizzazione') $daAut[] = $x; if ($h['creato_da'] === $u['username']) $mie[] = $x; }
            json_out(['mie' => $mie, 'daAutorizzare' => $daAut, 'puoProporre' => flusso_doc_puo_proporre($u, $F) ? 1 : 0]);
        case 'app_pernotto_salva':
            app_richiedi($d, 'pernotti'); $u = al_utente_app($d); $pdo = db(); $pdo->beginTransaction(); $r = rpn_salva($az, $u, input()); $pdo->commit(); registra('al_richiesta', $r['id'] . ' (app)'); json_out(['ok' => true] + $r);
        case 'app_pernotto_decidi':
            app_richiedi($d, 'pernotti'); $u = al_utente_app($d); $in = input(); $pdo = db(); $pdo->beginTransaction();
            $st = rpn_decidi($az, $u, (int)($in['id'] ?? 0), (string)($in['azione'] ?? ''), mb_substr(trim((string)($in['nota'] ?? '')), 0, 1000)); $pdo->commit();
            registra('al_richiesta_' . ($in['azione'] ?? ''), ($in['id'] ?? '') . ' (app)'); json_out(['ok' => true, 'stato' => $st]);
        case 'app_al_cerca':
            app_richiedi($d, 'pernotti'); json_out(['risultati' => al_cerca($az, (string)($_GET['cosa'] ?? ''), trim((string)($_GET['q'] ?? '')))]);
        // v221: note spese: categorie e limiti, le mie spese degli ultimi mesi, registrazione con foto e posizione, invio, eliminazione, risposta ai chiarimenti
        case 'app_ns':
            app_richiedi($d, 'note_spese'); $div = (int)$d['divisione_id']; ns_categorie_base($az, $div, 'app'); $t = ns_tipo($az);
            $N = db()->query("SELECT * FROM md_teste WHERE tipo_id = {$t['id']} AND dipendente_id = $dip AND divisione_id = $div AND stato <> 'annullato' AND data >= DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 3 MONTH) ORDER BY data DESC, id DESC")->fetchAll();
            json_out(['categorie' => array_values(array_filter(ns_categorie_json($div), fn($c) => $c['attivo'])), 'metodi' => NS_METODI, 'documenti' => NS_DOCUMENTI, 'limitePer' => NS_LIMITE_PER, 'esiti' => NS_ESITI,
                'cantieri' => function_exists('sq_cantieri_programmati') ? sq_cantieri_programmati($dip, pr_oggi()) : [],
                'note' => array_map(fn($h) => ['id' => (int)$h['id'], 'numero' => 'NS ' . $h['anno'] . '/' . $h['numero'], 'mese' => substr($h['data'], 0, 7), 'meseTxt' => ns_mese_txt($h['data']), 'stato' => $h['stato'],
                    'rimborsataIl' => $h['pagato_il'], 'righe' => ns_righe_json((int)$h['id'])], $N)]);
        case 'app_ns_spesa':
            app_richiedi($d, 'note_spese'); $in = json_decode((string)($_POST['dati'] ?? '{}'), true) ?: []; $in['uuid'] = (string)($_POST['uuid'] ?? '');
            if (!preg_match('/^[0-9a-f-]{36}$/', $in['uuid'])) errore('Spesa non valida.');
            $F = []; foreach (['doc', 'pag'] as $g) { $x = $_FILES[$g] ?? null; if ($x && is_array($x['name'])) foreach ($x['name'] as $i => $_) $F[$g][] = ['name' => $x['name'][$i], 'tmp_name' => $x['tmp_name'][$i], 'error' => $x['error'][$i], 'size' => $x['size'][$i]]; }
            $chi = 'app:' . trim($d['cognome'] . ' ' . $d['nome']); $pdo = db(); $pdo->beginTransaction(); $r = ns_spesa_salva($az, (int)$d['divisione_id'], $dip, $in, $F, $chi, 'app'); $pdo->commit();
            registra('ns_spesa', $r['id'] . ' (app)'); json_out(['ok' => true] + $r);
        case 'app_ns_azione':
            app_richiedi($d, 'note_spese'); $in = input(); $az_ = (string)($in['azione'] ?? ''); $t = ns_tipo($az); $chi = 'app:' . trim($d['cognome'] . ' ' . $d['nome']);
            if ($az_ === 'invia') { $h = db()->query("SELECT * FROM md_teste WHERE id = " . (int)($in['id'] ?? 0) . " AND tipo_id = {$t['id']} AND dipendente_id = $dip")->fetch() ?: errore('Nota spese non trovata.', 404);
                $h['dn'] = trim($d['cognome'] . ' ' . $d['nome']); ns_invia($h, $chi); registra('ns_invia', 'NS ' . $h['anno'] . '/' . $h['numero'] . ' (app)'); json_out(['ok' => true]); }
            $rid = (int)($in['rigaId'] ?? 0); $n = db()->query("SELECT n.*, h.id hid, h.stato, h.azienda_id, h.divisione_id FROM ns_righe n JOIN md_righe m ON m.id = n.md_riga_id JOIN md_teste h ON h.id = m.testa_id WHERE n.md_riga_id = $rid AND h.dipendente_id = $dip AND h.tipo_id = {$t['id']}")->fetch() ?: errore('Spesa non trovata.', 404);
            if ($az_ === 'elimina') { if ($n['stato'] !== 'bozza') errore('La nota spese è già inviata: chiedi all\'amministrazione.'); if ($n['esito'] !== 'da_verificare') errore('La spesa è già verificata dall\'amministrazione.');
                db()->exec("DELETE FROM allegati WHERE tipo = 'ns_spesa' AND ref_id = $rid"); db()->exec("DELETE FROM md_righe WHERE id = $rid"); md_totale((int)$n['hid']);
                if (!(int)db()->query("SELECT COUNT(*) FROM md_righe WHERE testa_id = {$n['hid']}")->fetchColumn()) db()->exec("DELETE FROM md_teste WHERE id = {$n['hid']}"); registra('ns_elimina_spesa', "$rid (app)"); json_out(['ok' => true]); }
            if ($az_ === 'risposta') { if ($n['esito'] !== 'chiarimento') errore('Non c\'è un chiarimento aperto.'); $r = testo($in['risposta'] ?? '', 500, true, 'Risposta');
                db()->prepare("UPDATE ns_righe SET risposta = ?, esito = 'da_verificare' WHERE md_riga_id = ?")->execute([$r, $rid]);
                ns_notifica(ns_amministrazione((int)$n['divisione_id']), (int)$n['azienda_id'], (int)$n['divisione_id'], '#notespese/' . $n['hid'], trim($d['cognome'] . ' ' . $d['nome']) . " ha risposto al chiarimento sulla spesa del " . date('d/m/Y', strtotime($n['data_spesa'])) . ": $r");
                registra('ns_risposta', "$rid (app)"); json_out(['ok' => true]); }
            errore('Azione non valida.');
        case 'app_ns_foto':
            app_richiedi($d, 'note_spese'); $x = db()->query("SELECT a.* FROM allegati a JOIN md_righe m ON m.id = a.ref_id JOIN md_teste h ON h.id = m.testa_id WHERE a.tipo = 'ns_spesa' AND a.id = " . (int)($_GET['id'] ?? 0) . " AND h.dipendente_id = $dip")->fetch() ?: errore('Foto non trovata.', 404);
            $path = allegato_file($x['file']); if (!is_file($path)) errore('File non trovato.', 404);
            header('Content-Type: ' . $x['mime']); header('Content-Length: ' . filesize($path)); header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, no-store'); readfile($path); exit;
        case 'app_notifiche':
            $st = db()->prepare('SELECT id, ts, testo, letta, link FROM notifiche WHERE utente_id = ? ORDER BY id DESC LIMIT 30'); $st->execute([(int)$d['utente_id']]);
            json_out(['notifiche' => array_map(fn($n) => ['id' => (int)$n['id'], 'ts' => $n['ts'], 'testo' => $n['testo'], 'letta' => (int)$n['letta'], 'link' => $n['link']], $st->fetchAll())]);
        case 'app_notifiche_lette':
            $in = input(); $ids = array_map('intval', (array)($in['ids'] ?? []));
            if (!empty($in['tutte'])) db()->prepare('UPDATE notifiche SET letta = 1 WHERE utente_id = ?')->execute([(int)$d['utente_id']]);
            elseif ($ids) db()->prepare('UPDATE notifiche SET letta = 1 WHERE utente_id = ? AND id IN (' . implode(',', $ids) . ')')->execute([(int)$d['utente_id']]);
            json_out(['ok' => true]);
        case 'app_esci':
            db()->prepare("UPDATE app_dispositivi SET revocato = UTC_TIMESTAMP(), revocato_da = 'dal telefono' WHERE id = ?")->execute([$disp['id']]);
            json_out(['ok' => true]);
    }
    errore('Azione non valida.', 404);
}

/** Accesso dal telefono con utente e password: l'utente deve essere collegato a un dipendente in forza della divisione Strade e avere almeno una funzione dell'app.
 *  Crea il dispositivo (gli altri telefoni del dipendente si scollegano) e restituisce il token. Non serve il codice via email: il telefono resta collegato e protetto dal PIN. */
function app_accedi(): void
{
    $ip = ip_client(); $chiave = 'app:' . $ip; $in = input();
    $user = trim((string)($in['username'] ?? '')); $pass = (string)($in['password'] ?? '');
    // tentativi sbagliati contati a parte (ip vuoto): non bloccano l'accesso al gestionale dallo stesso indirizzo
    $st = db()->prepare("SELECT COUNT(*) FROM login_tentativi WHERE ip = '' AND (username = ? OR username = ?) AND ts > (UTC_TIMESTAMP() - INTERVAL 15 MINUTE)"); $st->execute([$chiave, 'app:' . mb_strtolower($user)]);
    if ((int)$st->fetchColumn() >= 10) errore('Troppi tentativi: riprova tra 15 minuti.', 429);
    $come = come_app_biglietto((string)($in['come'] ?? ''));   // v308: in prova, app aperta dall'amministratore «come» il dipendente
    if ($come) { $st = db()->prepare("SELECT * FROM utenti WHERE id = ? AND ruolo <> 'admin'"); $st->execute([(int)$come['uid']]); $u = $st->fetch(); if ($u) { $user = $u['username']; $pass = ''; } }
    else { $st = db()->prepare('SELECT * FROM utenti WHERE username = ?'); $st->execute([$user]); $u = $st->fetch(); }
    if (!$u || (!$come && !password_verify($pass, $u['password_hash'])) || (int)$u['attivo'] !== 1) {
        $ins = db()->prepare("INSERT INTO login_tentativi (ip, username, ts) VALUES ('', ?, UTC_TIMESTAMP())"); $ins->execute([$chiave]); $ins->execute(['app:' . mb_substr(mb_strtolower($user), 0, 50)]);
        usleep(400000); errore('Nome utente o password non corretti.');
    }
    $st = db()->prepare("SELECT * FROM v_dipendenti_strade WHERE utente_id = ? AND stato = 'in_forza' ORDER BY id LIMIT 1"); $st->execute([$u['id']]); $d = $st->fetch();
    if (!$d) errore('Il tuo utente non è collegato a un dipendente in forza: rivolgiti all\'ufficio.');
    if (!app_funzioni($d)) errore('Il tuo ruolo non prevede l\'app: rivolgiti all\'ufficio.');
    if (!$come && password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) db()->prepare('UPDATE utenti SET password_hash = ? WHERE id = ?')->execute([password_hash($pass, PASSWORD_DEFAULT), $u['id']]);
    $tok = bin2hex(random_bytes(32)); $pdo = db(); $pdo->beginTransaction();
    $pdo->prepare("UPDATE app_dispositivi SET revocato = UTC_TIMESTAMP(), revocato_da = 'entrato da un altro telefono' WHERE dipendente_id = ? AND revocato IS NULL")->execute([$d['id']]);
    $pdo->prepare('SET @igsa_utente = ?')->execute([mb_substr((string)$u['username'], 0, 60)]);   // il telefono lo attiva l'utente stesso
    $pdo->prepare('INSERT INTO app_dispositivi (azienda_id, dipendente_id, utente_id, token_hash, nome, piattaforma, versione, creato, creato_ip, ultimo_accesso) VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?, UTC_TIMESTAMP())')
        ->execute([$d['azienda_id'], $d['id'], $u['id'], hash('sha256', $tok), mb_substr(strip_tags((string)($in['nome'] ?? '')), 0, 120), mb_substr(preg_replace('/[^\w]/', '', (string)($in['piattaforma'] ?? '')), 0, 20),
            mb_substr(preg_replace('/[^\w.\-]/', '', (string)($in['versione'] ?? '')), 0, 20), $ip]);
    $did = (int)$pdo->lastInsertId();
    $pdo->prepare('UPDATE utenti SET ultimo_accesso = UTC_TIMESTAMP() WHERE id = ?')->execute([$u['id']]);
    $pdo->prepare("INSERT INTO registro (utente, azione, dettaglio) VALUES (?, 'app_accesso', ?)")->execute([mb_substr(($come ? $come['da'] . '>' : '') . $u['username'], 0, 60), mb_substr("dispositivo $did di " . $d['cognome'] . ' ' . $d['nome'], 0, 255)]);
    $pdo->commit();
    json_out(['ok' => true, 'token' => $tok, 'nome' => trim($d['cognome'] . ' ' . $d['nome']), 'azienda' => nome_azienda((int)$d['azienda_id']), 'lingue' => app_lingue_dip($d), 'cambioPassword' => $come ? 0 : (int)$u['cambio_password']]);
}

/** Tutto quello che serve all'app (anche per lavorare senza rete): profilo, timbratura aperta, oggi, squadre e documenti, cantieri, schede di sicurezza, parametri. */
function app_stato(array $d, array $disp): array
{
    $dip = (int)$d['id']; $az = (int)$d['azienda_id']; $cfg = pr_cfg($az); $oggi = pr_oggi(); $F = app_funzioni($d);
    $st = db()->prepare('SELECT username, cambio_password FROM utenti WHERE id = ?'); $st->execute([(int)$d['utente_id']]); $u = $st->fetch() ?: ['username' => '', 'cambio_password' => 0];
    $prog = sq_cantieri_programmati($dip, $oggi); $rec = tb_recenti($dip);
    $ap = tb_aperta($dip);
    [$da, $al] = pr_giorno_utc($oggi);
    $st = db()->prepare('SELECT t.*, k.codice FROM str_timbrature t LEFT JOIN v_cantieri_strade k ON k.id = t.cantiere_id WHERE t.dipendente_id = ? AND t.annullata = 0 AND t.quando BETWEEN ? AND ? ORDER BY t.quando, t.id');
    $st->execute([$dip, $da, $al]);
    $mesi = ['', 'gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre'];
    $domani = date('Y-m-d', strtotime("$oggi +1 day"));
    return ['ok' => true, 'ora' => gmdate('c'), 'oggi' => $oggi, 'manutenzione' => man_pubblico(),   // v342: avviso di manutenzione programmata 'oggiTesto' => (int)substr($oggi, 8) . ' ' . $mesi[(int)substr($oggi, 5, 2)],
        'dipendente' => ['id' => $dip, 'nome' => trim($d['cognome'] . ' ' . $d['nome']), 'nomeBreve' => $d['nome'], 'caposquadra' => app_puo($d, 'prestazione') ? 1 : 0, 'fisso' => (int)$d['timbra_fisso'], 'luogo' => $d['timbra_luogo'],
            'azienda' => nome_azienda($az)],
        'profilo' => app_profilo($d), 'funzioni' => $F, 'lingue' => app_lingue_dip($d), 'utente' => $u['username'], 'cambioPassword' => (int)$u['cambio_password'],
        'ambiente' => amb_prova() ? 'prova' : '', 'provaApp' => ($pu = prova_aperta_url()) !== '' ? $pu . 'app/' : '', 'produzioneApp' => amb_prova() ? produzione_url() . 'app/' : '',   // v338 (app 1.34.0)
        'importanti' => $IMP = in_array('documenti', $F, true) ? app_doc_importanti($d) : [], 'sezioni' => in_array('documenti', $F, true) ? app_doc_sezioni($d, $IMP) : [],
        'formazione' => (in_array('formazione', $F, true) || in_array('formazione_docente', $F, true)) && tabella_esiste('fi_test') ? fi_app_stato($d) : null,
        'aperta' => $ap ? ['ora' => pr_locale($ap['quando'], 'H:i'), 'giorno' => pr_locale($ap['quando'], 'Y-m-d'), 'quando' => gmdate('c', strtotime($ap['quando'] . ' UTC')), 'cantiereId' => (int)($ap['cantiere_id'] ?? 0), 'cantiere' => $ap['codice'] ?? ''] : null,
        'timbratureOggi' => array_map(fn($t) => ['tipo' => $t['tipo'], 'ora' => pr_locale($t['quando'], 'H:i'), 'cantiere' => $t['codice'] ?? '', 'esito' => $t['esito'], 'distanza' => $t['distanza'] === null ? null : (int)$t['distanza']], $st->fetchAll()),
        'squadre' => tb_squadre($dip), 'squadreDomani' => tb_squadre($dip, $domani),
        'inventari' => in_array('inventario', $F, true) && function_exists('inv_aperti') ? inv_aperti($az) : [],   // 1.26.0
        'ddtMagazzini' => function_exists('ric_attivo') && ric_attivo() ? array_map(fn($m) => [(int)$m['id'], $m['nome']], db()->query("SELECT id, nome FROM str_magazzini WHERE azienda_id = $az AND attivo = 1 ORDER BY centrale DESC, nome")->fetchAll()) : null,   // 1.25.0: DDT ricevuto
        'programmazione' => in_array('programmazione', $F, true) ? [$oggi => app_prog($d, $oggi), $domani => app_prog($d, $domani)] : (object)[],
        'cantieri' => $prog ?: $rec, 'programmati' => $prog ? 1 : 0, 'recenti' => $rec,
        'moduli' => in_array('sicurezza', $F, true) ? sic_moduli() : null,
        'precompila' => ['3minuti' => ['societa' => nome_azienda($az), 'esecutrice' => nome_azienda($az), 'ruolo' => 'Caposquadra / preposto'], 'checklist' => ['impresa' => nome_azienda($az), 'ruolo' => 'Caposquadra / preposto']],
        'gps' => ['periodico' => (int)$cfg['gpsPeriodico'], 'ore' => (float)$cfg['gpsOre']], 'notte' => ['da' => $cfg['notteDa'], 'a' => $cfg['notteA']],
        'ferie' => in_array('ferie', $F, true) ? app_ferie_stato($d) : null,
        'pecDaLeggere' => !empty($d['utente_id']) ? (int)db()->query('SELECT COUNT(*) FROM pec_destinatari x JOIN pec_messaggi m ON m.id = x.pec_id WHERE x.utente_id = ' . (int)$d['utente_id'] . " AND m.stato = 'smistata' AND x.letta_il IS NULL")->fetchColumn() : 0,
        'pecTotale' => !empty($d['utente_id']) ? (int)db()->query('SELECT COUNT(*) FROM pec_destinatari WHERE utente_id = ' . (int)$d['utente_id'])->fetchColumn() : 0,
        'pernottiDa' => in_array('pernotti', $F, true) && !empty($d['utente_id']) ? al_da_autorizzare($d) : 0,
        'notificheNuove' => (int)db()->query('SELECT COUNT(*) FROM notifiche WHERE letta = 0 AND utente_id = ' . (int)$d['utente_id'])->fetchColumn()];
}

/** Ferie nella pagina iniziale dell'app: scadenze, blocco della timbratura, richieste da autorizzare, richieste in corso. */
function app_ferie_stato(array $d): array
{
    $uid = (int)$d['utente_id']; $div = (int)$d['divisione_id']; $passi = ferie_passi_utente($div, $uid); $n = 0;
    if ($passi) foreach (db()->query("SELECT f.*, d.utente_id dip_utente FROM v_pers_ferie f JOIN dipendenti d ON d.id = f.dipendente_id WHERE f.azienda_id = " . (int)$d['azienda_id'] . " AND f.stato = 'richiesta' AND f.passo IN (" . implode(',', $passi) . ')') as $f) if (ferie_puo_autorizzare($f, $uid)) $n++;
    return ['scadenze' => ferie_scadenze($d), 'blocco' => ferie_blocco($d), 'daAutorizzare' => $n, 'autorizza' => $passi ? 1 : 0,
        'inCorso' => (int)db()->query("SELECT COUNT(*) FROM v_pers_ferie WHERE stato = 'richiesta' AND dipendente_id = " . (int)$d['id'])->fetchColumn()];
}
/** Invio degli eventi registrati sul telefono (anche senza rete), in ordine di tempo; ogni evento ha il suo esito; un evento già ricevuto (uuid) non si ripete. */
function app_sync(array $d, array $disp): array
{
    $in = input(); $ev = array_slice((array)($in['eventi'] ?? []), 0, 200); $dip = (int)$d['id']; $cfg = pr_cfg((int)$d['azienda_id']);
    usort($ev, fn($x, $y) => strcmp((string)($x['quando'] ?? ''), (string)($y['quando'] ?? '')));
    $out = []; $GLOBALS['ERRORE_ECCEZIONE'] = true; $chi = 'app:' . $dip;
    foreach ($ev as $e) {
        $uuid = strtolower((string)($e['uuid'] ?? '')); $tipo = (string)($e['tipo'] ?? '');
        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $uuid)) { $out[] = ['uuid' => $uuid, 'ok' => false, 'errore' => 'Evento non valido.']; continue; }
        try {
            if ($tipo === 'posizione') {
                [$q] = app_quando($e['quando'] ?? null); $lat = app_num($e['lat'] ?? null); $lon = app_num($e['lon'] ?? null);
                $ap = tb_aperta($dip, $q);
                // solo mentre la timbratura è aperta e se le posizioni periodiche sono attive: altrimenti la posizione non si conserva
                if (!(int)$cfg['gpsPeriodico'] || !$ap || $lat === null || $lon === null || abs($lat) > 90 || abs($lon) > 180) { $out[] = ['uuid' => $uuid, 'ok' => true, 'scartata' => true]; continue; }
                db()->prepare('INSERT IGNORE INTO app_posizioni (azienda_id, dipendente_id, dispositivo_id, timbratura_id, uuid, quando, lat, lon, precisione, ricevuta) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())')
                    ->execute([$d['azienda_id'], $dip, $disp['id'], $ap['id'], $uuid, $q, round($lat, 6), round($lon, 6), isset($e['prec']) && is_numeric($e['prec']) ? (int)$e['prec'] : null]);
                $out[] = ['uuid' => $uuid, 'ok' => true]; continue;
            }
            if ($tipo === 'lettura') { app_lettura($d, $e, $disp); $out[] = ['uuid' => $uuid, 'ok' => true]; continue; }
            if ($tipo === 'apertura') { app_apertura($d, $e); $out[] = ['uuid' => $uuid, 'ok' => true]; continue; }
            if ($tipo === 'presa') { app_richiedi($d, 'programmazione'); app_presa($d, $e); $out[] = ['uuid' => $uuid, 'ok' => true]; continue; }
            if ($tipo === 'obiettivo') { app_richiedi($d, 'programmazione'); app_obiettivo($d, $e); $out[] = ['uuid' => $uuid, 'ok' => true]; continue; }   // v241: «ho compreso l'obiettivo»
            if ($tipo === 'prestazione') { $out[] = ['uuid' => $uuid, 'ok' => true] + app_prestazione($d, $e, $uuid); continue; }
            if ($tipo !== 'timbratura') { $out[] = ['uuid' => $uuid, 'ok' => false, 'errore' => 'Tipo di evento sconosciuto.']; continue; }
            app_richiedi($d, 'timbratura'); $sic = app_puo($d, 'sicurezza'); $capo = app_puo($d, 'prestazione');
            $st = db()->prepare('SELECT * FROM str_timbrature WHERE uuid = ?'); $st->execute([$uuid]);
            if ($t = $st->fetch()) { $out[] = ['uuid' => $uuid, 'ok' => true, 'doppia' => true, 'id' => (int)$t['id'], 'ora' => pr_locale($t['quando'], 'H:i'), 'esito' => $t['esito']]; continue; }
            [$q, $qd, $corretta] = app_quando($e['quando'] ?? null);
            $tt = ($e['tbTipo'] ?? '') === 'fine' ? 'fine' : 'inizio'; $ap = tb_aperta($dip, $q);
            if ($tt === 'inizio' && $ap) errore('Avevi già timbrato l\'inizio alle ' . pr_locale($ap['quando'], 'H:i') . ': timbra prima la fine.');
            if ($tt === 'fine' && !$ap) errore('Non c\'è un inizio da chiudere.');
            $kid = $tt === 'fine' ? ((int)($ap['cantiere_id'] ?? 0) ?: null) : ((int)($e['cantiereId'] ?? 0) ?: null);
            $prog = sq_cantieri_programmati($dip, pr_locale($q, 'Y-m-d'));
            if ($tt === 'inizio' && $prog && $kid && !in_array($kid, array_column($prog, 'id'), true)) errore('Quel giorno eri programmato su: ' . implode(', ', array_column($prog, 'codice')) . '.');
            if ($tt === 'inizio' && ($blocco = ferie_blocco($d, pr_locale($q, 'Y-m-d')))) errore($blocco);   // ferie non chieste entro la scadenza
            $sch = (array)($e['schede'] ?? []);
            if ($tt === 'inizio' && $sic && (empty($sch['3minuti']) || empty($sch['checklist']))) errore('Il caposquadra deve compilare le schede «3 minuti per la sicurezza» e la checklist prima di iniziare.');
            $lat = app_num($e['lat'] ?? null); $lon = app_num($e['lon'] ?? null);
            $nota = $corretta ? 'ora del telefono non attendibile: usata l\'ora di ricezione' : (strtotime($q . ' UTC') < time() - 600 ? 'inviata dopo, senza rete al momento' : '');
            param_tb_controlla($d, $kid, $lat, $lon, isset($e['prec']) && is_numeric($e['prec']) ? (int)$e['prec'] : null, $q, $corretta || strtotime($q . ' UTC') < time() - 600);   // v298: solo vicino al cantiere
            $pdo = db(); $pdo->beginTransaction();
            $t = tb_registra($d, $kid, $tt, $lat, $lon, isset($e['prec']) && is_numeric($e['prec']) ? (int)$e['prec'] : null, 'app', $chi, $nota, $q, $uuid, (int)$disp['id'], $qd);
            if ($tt === 'inizio' && $sic) foreach (['3minuti', 'checklist'] as $mod) sic_salva($d, $kid, (int)$t['id'], $mod, (array)$sch[$mod], (string)($sch['firma'] ?? ''), $q);
            if ($tt === 'fine' && $sic && !empty($e['fase3']) && empty($e['fase3']['salta'])) sic_salva($d, $kid, (int)$t['id'], 'checklist3', (array)$e['fase3'], trim($d['cognome'] . ' ' . $d['nome']), $q);
            $pdo->commit();
            if ($tt === 'inizio' && $capo && $kid && $lat !== null && function_exists('str_prestazione_meteo'))
                foreach (db()->query('SELECT id FROM v_str_prestazioni WHERE cantiere_id = ' . $kid . " AND data = '" . pr_locale($q, 'Y-m-d') . "' AND caposquadra_id = " . $dip)->fetchAll(PDO::FETCH_COLUMN) as $pid) { try { str_prestazione_meteo((int)$pid, 'timbratura'); } catch (Throwable $x) {} }
            $msg = ['ok' => '', 'fuori' => 'eri a ' . $t['distanza'] . ' m dal luogo previsto (' . $t['rif_luogo'] . '): la timbratura è registrata ma segnalata all\'ufficio.', 'senza_gps' => 'posizione non disponibile: la timbratura è registrata ma segnalata. Attiva la localizzazione del telefono.', 'senza_rif' => ''][$t['esito']] ?? '';
            $out[] = ['uuid' => $uuid, 'ok' => true, 'id' => (int)$t['id'], 'ora' => pr_locale($t['quando'], 'H:i'), 'esito' => $t['esito'], 'messaggio' => $msg];
        } catch (ErroreApp $x) {
            if (db_in_transazione()) db()->rollBack();
            $out[] = ['uuid' => $uuid, 'ok' => false, 'errore' => $x->getMessage()];
        }
        catch (Throwable $x) {   // errore del server: l'evento resta sul telefono e si riprova al prossimo invio
            if (db_in_transazione()) db()->rollBack();
            try { registra('errore', mb_substr("app_sync $tipo: " . $x->getMessage(), 0, 250)); } catch (Throwable $y) {}
            $out[] = ['uuid' => $uuid, 'ok' => false, 'riprova' => true, 'errore' => 'Errore del server: verrà ritentato.'];
        }
    }
    $GLOBALS['ERRORE_ECCEZIONE'] = false;
    // posizioni periodiche: si conservano solo per il periodo stabilito
    if (random_int(1, 50) === 1) db()->prepare('DELETE FROM app_posizioni WHERE azienda_id = ? AND quando < UTC_TIMESTAMP() - INTERVAL ? DAY')->execute([$d['azienda_id'], (int)$cfg['gpsGiorni']]);
    return ['ok' => true, 'esiti' => $out];
}

/** Storico delle timbrature del dipendente: per giorno e cantiere, ore lorde, pausa, diurne e notturne, e le ore confermate dall'ufficio. */
function app_storico(array $d): array
{
    $dip = (int)$d['id']; $cfg = pr_cfg((int)$d['azienda_id']); $g = max(7, min(92, (int)($_GET['giorni'] ?? 45)));
    $dal = date('Y-m-d', strtotime(pr_oggi() . " -$g day")); [$u0] = pr_giorno_utc($dal);
    $st = db()->prepare('SELECT quando FROM str_timbrature WHERE dipendente_id = ? AND annullata = 0 AND quando >= ? ORDER BY quando'); $st->execute([$dip, $u0]);
    $giorni = []; foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $q) $giorni[pr_locale($q, 'Y-m-d')] = 1;
    $sc = db()->prepare('SELECT s.data, s.cantiere_id, s.ore, s.ore_notturne, k.codice FROM str_ore_scelte s LEFT JOIN v_cantieri_strade k ON k.id = s.cantiere_id WHERE s.dipendente_id = ? AND s.data >= ?'); $sc->execute([$dip, $dal]);
    $C = []; foreach ($sc as $x) { $C[$x['data']][] = ['cantiere' => $x['codice'] ?? '', 'ore' => (float)$x['ore'], 'notturne' => (float)$x['ore_notturne']]; $giorni[$x['data']] = 1; }
    krsort($giorni); $K = []; $out = [];
    foreach (array_keys($giorni) as $g1) {
        if ($g1 < $dal) continue;
        $righe = [];
        foreach (tb_giorno($dip, $g1, $cfg) as $k => $x) {
            if ($k && !isset($K[$k])) $K[$k] = (string)db()->query("SELECT codice FROM v_cantieri_strade WHERE id = $k")->fetchColumn();
            $righe[] = ['cantiere' => $k ? $K[$k] : '', 'inizio' => $x['inizio'], 'fine' => $x['fine'], 'fineGiornoDopo' => $x['fineGiornoDopo'], 'aperta' => $x['aperta'], 'lorde' => $x['lorde'], 'pausa' => $x['pausa'],
                'nette' => $x['nette'], 'diurne' => $x['diurne'], 'notturne' => $x['notturne'], 'segnalate' => count(array_filter($x['esiti'], fn($e) => $e !== 'ok'))];
        }
        if ($righe || isset($C[$g1])) $out[] = ['data' => $g1, 'righe' => $righe, 'confermate' => $C[$g1] ?? []];
    }
    return ['giorni' => $out, 'notte' => ['da' => $cfg['notteDa'], 'a' => $cfg['notteA']]];
}

/** v230: utente del gestionale collegato al dipendente dell'app (per le PEC assegnate). */
function app_pec_utente(array $d): array
{
    if (empty($d['utente_id'])) errore('Le PEC si vedono nell\'app solo se il tuo profilo è collegato a un utente del gestionale.', 403);
    $u = db()->query('SELECT id, username, nome FROM utenti WHERE attivo = 1 AND id = ' . (int)$d['utente_id'])->fetch() ?: errore('Utente non trovato.', 403);
    return ['id' => (int)$u['id'], 'username' => $u['username'], 'nome' => $u['nome'] ?: $u['username'], 'ruolo' => 'utente'];
}

/* ---------------- v237: richieste d'acquisto dall'app (stesso flusso del gestionale: rda_salva_dati, rda_azione_esegui) ---------------- */
/** L'utente del programma collegato al dipendente, con ruolo e area nella divisione Strade; serve il permesso «RdA» in modifica. */
function app_utente_rda(array $d): array
{
    app_richiedi($d, 'rda');
    $st = db()->prepare('SELECT id, username, nome, email, ruolo, attivo, cambio_password, area_id FROM utenti WHERE id = ? AND attivo = 1'); $st->execute([(int)($d['utente_id'] ?? 0)]); $u = $st->fetch();
    if (!$u) errore('Il tuo utente non è attivo: chiedi all\'ufficio.', 403);
    $u['ruolo_globale'] = $u['ruolo']; $u['sola_lettura'] = 0; $div = (int)($GLOBALS['APP_CTX']['div']['id'] ?? 0);
    if ($u['ruolo'] !== 'admin') { $u['ruolo'] = ''; $u['area_id'] = null;
        $st = db()->prepare('SELECT ruolo, area_id, sola_lettura FROM utenti_accessi WHERE utente_id = ? AND divisione_id = ?'); $st->execute([$u['id'], $div]);
        if ($x = $st->fetch()) { $u['ruolo'] = $x['ruolo']; $u['area_id'] = $x['area_id']; $u['sola_lettura'] = (int)$x['sola_lettura']; } }
    $GLOBALS['APP_CTX']['u'] = $u; db()->prepare('SET @igsa_utente = ?')->execute([mb_substr($u['username'], 0, 60)]);
    if (!puo($u, 'rda', 'M')) errore('Il tuo ruolo non prevede le richieste d\'acquisto: chiedi all\'ufficio.', 403);
    return $u;
}
function app_rda_api(string $a, array $d): void
{
    $az = (int)$d['azienda_id'];
    if ($a === 'app_ia_info') json_out(['punti' => ia_info()]);
    $u = app_utente_rda($d);
    switch ($a) {
        case 'app_rda':   // le mie richieste e i cantieri
            $st = db()->prepare("SELECT r.*, (SELECT COUNT(*) FROM md_righe x WHERE x.testa_id = r.testa_id) n FROM v_rda r WHERE r.azienda_id = ? AND r.divisione_id = ? AND r.richiedente_id = ? ORDER BY r.anno DESC, r.numero DESC LIMIT 40");
            $st->execute([$az, (int)$GLOBALS['APP_CTX']['div']['id'], $u['id']]); $R = $st->fetchAll(); $cl = rda_cantieri_label($R);
            $L = array_map(fn($r) => ['id' => (int)$r['id'], 'numero' => rda_numero($r), 'oggetto' => $r['oggetto'], 'stato' => $r['stato'], 'parziale' => (int)$r['parziale'], 'aggiornato' => $r['aggiornato'], 'dataPronto' => $r['data_pronto'], 'cantiere' => $cl[(int)$r['cantiere_id']] ?? '', 'righe' => (int)$r['n'],
                'dataEsecuzione' => $r['data_esecuzione'], 'creato' => $r['creato']], $R);
            $det = null; if ($id = (int)($_GET['id'] ?? 0)) { $r = rda_visibile($u, $id); $det = rda_dettaglio($u, $r); $det = ['id' => $det['id'], 'numero' => $det['numero'], 'oggetto' => $det['oggetto'], 'stato' => $det['stato'],
                'cantiereId' => $det['cantiereId'], 'dataEsecuzione' => $det['dataEsecuzione'], 'descrizione' => $det['descrizione'], 'righe' => array_map(fn($x) => ['id' => $x['id'], 'bloccata' => $x['bloccata'], 'articoloId' => $x['articoloId'], 'articolo' => $x['articolo'] ?? '', 'descrizione' => $x['descrizione'], 'um' => $x['um'], 'qta' => $x['qta'], 'note' => $x['note']], $det['righe']),
                'messaggi' => $det['messaggi'] ?? [], 'modifica' => in_array('salva', $det['azioni'], true) ? 1 : 0, 'modificaDopo' => in_array('modifica', $det['azioni'], true) ? 1 : 0,
                'parziale' => $det['parziale'], 'dataPronto' => $det['dataPronto'], 'ritiratoIl' => $det['ritiratoIl'], 'creato' => $det['creato'], 'cantiere' => $det['cantiere'],
                'eventi' => array_map(fn($e) => ['ts' => $e['ts'], 'utente' => $e['utente'], 'azione' => $e['azione'], 'a' => $e['a'], 'nota' => in_array($e['azione'], ['invia_autorizzazione', 'approva'], true) ? '' : $e['nota']], $det['eventi']),   // niente importi a chi non vede i prezzi   // v243: avanzamento
                'disponibili' => array_map(fn($x) => $x['qtaDisp'], $det['righe']), 'documenti' => $det['documenti'],
                'autorizzazione' => $det['autorizzazione'] ? ['passo' => $det['autorizzazione']['passo'], 'passi' => $det['autorizzazione']['passi'], 'daApprovare' => $det['autorizzazione']['daApprovare']] : null,
                'modifiche' => array_map(fn($m) => ['ts' => $m['ts'], 'tipo' => $m['tipo'], 'oggetto' => $m['oggetto'], 'dettaglio' => $m['dettaglio'], 'vista' => $m['vistaIl'] !== '' ? 1 : 0], $det['modifiche'])]; }
            [$w, $p] = solo_area($u, 'k'); $st = db()->prepare("SELECT k.id, k.codice, k.descrizione FROM v_cantieri_strade k WHERE k.azienda_id = ? AND k.attivo = 1 AND $w ORDER BY k.codice"); $st->execute(array_merge([$az], $p));
            $oggi = array_map('intval', array_column(sq_cantieri_programmati((int)$d['id'], pr_oggi()), 'id'));
            json_out(['richieste' => $L, 'rda' => $det, 'stati' => STATI_RDA, 'cantieri' => array_map(fn($k) => ['id' => (int)$k['id'], 'nome' => $k['codice'] . ' · ' . mb_substr((string)$k['descrizione'], 0, 70), 'oggi' => in_array((int)$k['id'], $oggi, true) ? 1 : 0], $st->fetchAll())]);
        case 'app_rda_salva':   // bozza e, se chiesto, invio (stesse regole del gestionale)
            $in = input(); $id = rda_salva_dati($u, $in);
            if (!empty($in['invia'])) rda_azione_esegui($u, 'rda_azione', ['id' => $id, 'azione' => 'inserisci', 'nota' => '']);
            json_out(['ok' => true, 'id' => $id]);
        case 'app_art_cerca':
            json_out(['articoli' => ind_con_foto($az, art_candidati($az, (string)($_GET['q'] ?? ''), 15, [], true))]);
        case 'app_art_ia':
            $in = art_input(); $ris = array_values(array_filter(array_map(fn($x) => [mb_substr((string)($x['domanda'] ?? ''), 0, 200), mb_substr((string)($x['risposta'] ?? ''), 0, 100)], (array)($in['risposte'] ?? [])), fn($x) => $x[1] !== ''));
            json_out(['ok' => true] + art_ia_trova($u, $az, mb_substr((string)($in['testo'] ?? ''), 0, 300), array_slice($ris, 0, 2), art_foto_input()));
        case 'app_art_scelta':
            $in = input(); art_scelta($u, $az, (string)($in['testo'] ?? ''), (int)($in['articoloId'] ?? 0), (int)($in['chiamataId'] ?? 0), (int)($in['indizioId'] ?? 0)); json_out(['ok' => true]);
    }
}

