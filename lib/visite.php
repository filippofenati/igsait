<?php
/**
 * v235 — Visite di sicurezza in cantiere (verbale di sopralluogo degli addetti alla sicurezza).
 * - Visita collegata alla squadra programmata (luogo, lavoro, preposto, persone, mezzi e schemi segnaletici presi dalla programmazione) o libera.
 * - Si registrano solo le voci verificate (C, C/Cs, NC): le altre sono «non verificate».
 * - Checklist parametrizzata (vs_voci): voci del cantiere per gruppo e voci dei mezzi, ripetute per ogni mezzo della squadra.
 *   Esiti NV / C / C/Cs / NC (nomi e sigle modificabili), gravità della non conformità (lieve, media, grave: nomi e giorni per l'azione correttiva modificabili).
 * - Note e foto per ogni voce (allegati «vs_foto» della riga), foto generali (allegati «vs_visita»), firme del preposto e dell'ispettore con il dito (allegati «vs_firma»).
 * - Suggerimenti dal programma per le voci collegate (abilitazioni e formazione delle persone, documenti dei mezzi, schede «3 minuti» e checklist del giorno, schemi, SIV).
 * - Non conformità del cantiere → azione correttiva (tabella unica azioni_correttive, origine «visita»); non conformità di un mezzo → anomalia del mezzo (str_anomalie, fonte «visita»).
 * - Niente dati copiati: nomi di ispettore e preposto, cantiere, area, lavoro e persone vengono da anagrafiche e programmazione (si scrive il nome solo per chi non è in anagrafica);
 *   esito e conteggi si calcolano dalle righe; il testo della voce resta nella voce (una voce già usata, se cambia, diventa una voce nuova e la vecchia si disattiva).
 * - Avvisi al ruolo «sicurezza» (non conformità gravi e lavori sospesi), al preposto (esito della visita), riepilogo settimanale delle azioni scadute.
 */
if (!defined('PREVISTO')) exit;

const VS_ESITI = ['nv', 'c', 'cs', 'nc'];
const VS_GRAVITA = ['lieve', 'media', 'grave'];
const VS_AUTO = ['' => 'nessuno', 'persone' => 'abilitazioni e formazione delle persone', 'presenti' => 'preposto e persone programmate', 'sic3' => 'schede «3 minuti» del giorno',
    'checklist' => 'checklist di inizio lavoro del giorno', 'segnaletica' => 'schemi segnaletici e cartelli programmati', 'siv' => 'autorizzazione (SIV)', 'mezzo' => 'documenti e scadenze del mezzo'];
const VS_CFG_BASE = [
    'esiti' => ['nv' => ['Non verificato', 'NV'], 'c' => ['Conforme', 'C'], 'cs' => ['Conforme con suggerimenti', 'C/Cs'], 'nc' => ['Non conforme', 'NC']],
    'gravita' => ['lieve' => ['Lieve', 30], 'media' => ['Media', 7], 'grave' => ['Grave', 1]],
    'tipiVisita' => ['programmata' => 'Programmata', 'sorpresa' => 'A sorpresa', 'notturna' => 'Notturna', 'segnalazione' => 'Su segnalazione', 'evento' => 'Dopo un infortunio o un quasi incidente'],
    'tipiAzione' => ['immediata' => 'Correzione immediata in cantiere', 'richiamo' => 'Richiamo e formazione', 'riparazione' => 'Riparazione o sostituzione', 'procedura' => 'Modifica della procedura', 'disciplinare' => 'Provvedimento disciplinare', 'altro' => 'Altro'],
    'fotoNc' => 1, 'firmaPreposto' => 1, 'giorniPreposto' => 30, 'avvisoPreposto' => 1,
];
/** Checklist di base: [ambito, gruppo, voce, cosa guardare, gravità, suggerimento del programma]. Le prime sette righe del vecchio verbale sono coperte dai gruppi. */
const VS_VOCI_BASE = [
    ['cantiere', 'Segnaletica', 'Schema segnaletico come quello programmato', 'Tavola, distanze e km dei cartelli come nella programmazione; testata e fine al posto giusto', 'grave', 'segnaletica'],
    ['cantiere', 'Segnaletica', 'Cartelli puliti, integri, ben visibili e zavorrati', 'Niente cartelli coperti, girati o rovesciati; sacchetti di zavorra presenti', 'media', ''],
    ['cantiere', 'Segnaletica', 'Delimitazione continua della zona di lavoro', 'Coni o delineatori alla distanza giusta, senza varchi; franco di sicurezza rispettato', 'grave', ''],
    ['cantiere', 'Segnaletica', 'Dispositivi luminosi e frecce funzionanti', 'Lampeggianti sincronizzati, freccia o pannello acceso e orientato', 'media', ''],
    ['cantiere', 'Autorizzazioni a manovra', 'Autorizzazione presente e rispettata', 'Tratto, orari e corsie come da autorizzazione (SIV od ordinanza)', 'grave', 'siv'],
    ['cantiere', 'Autorizzazioni a manovra', 'Comunicazioni con la sala radio fatte', 'Apertura e chiusura del cantiere comunicate; telefono o radio raggiungibili', 'media', ''],
    ['cantiere', 'Personale e DPI', 'Preposto presente e riconoscibile', 'Il preposto programmato è in cantiere e dirige i lavori', 'grave', 'presenti'],
    ['cantiere', 'Personale e DPI', 'Indumenti ad alta visibilità indossati e integri', 'Classe 3, puliti, chiusi, non scoloriti', 'grave', ''],
    ['cantiere', 'Personale e DPI', 'Altri DPI previsti indossati', 'Scarpe, guanti, casco e otoprotettori dove servono', 'media', ''],
    ['cantiere', 'Personale e DPI', 'Formazione e abilitazioni del personale presente', 'Corso segnaletica (D.I. 22/01/2019), patenti e abilitazioni per i mezzi usati', 'grave', 'persone'],
    ['cantiere', 'Personale e DPI', 'Tesserino di riconoscimento esposto', 'Con foto, dati del lavoratore e dell\'impresa', 'lieve', ''],
    ['cantiere', 'Emergenza', 'Cassetta di pronto soccorso completa', 'Contenuto completo e nei termini di scadenza', 'media', ''],
    ['cantiere', 'Emergenza', 'Estintore presente, carico e revisionato', 'Manometro nel verde, revisione semestrale, raggiungibile', 'media', ''],
    ['cantiere', 'Emergenza', 'Numeri di emergenza e vie di fuga noti', 'Le persone sanno chi chiamare e dove ripararsi', 'lieve', ''],
    ['cantiere', 'Moduli', 'Scheda «3 minuti per la sicurezza» compilata', 'Compilata da tutti a inizio lavoro', 'media', 'sic3'],
    ['cantiere', 'Moduli', 'Checklist di inizio lavoro (3+1) compilata', 'Compilata dal preposto prima di aprire il cantiere', 'media', 'checklist'],
    ['cantiere', 'Moduli', 'Documenti di cantiere disponibili', 'Programmazione, schemi, POS o piano di sicurezza a portata di mano', 'lieve', ''],
    ['cantiere', 'Comportamenti', 'Nessuno a piedi fuori dall\'area protetta', 'Attraversamenti e spostamenti solo nella zona delimitata', 'grave', ''],
    ['cantiere', 'Comportamenti', 'Ordine e pulizia del cantiere', 'Materiali stoccati e ancorati, niente ingombri sulla carreggiata aperta', 'lieve', ''],
    ['mezzo', 'Mezzo', 'Lampeggianti e luci funzionanti', 'Lampeggianti, fari, frecce e luci di stop', 'media', ''],
    ['mezzo', 'Mezzo', 'Cicalino di retromarcia funzionante', '', 'media', ''],
    ['mezzo', 'Mezzo', 'Pannello o freccia luminosa funzionante', 'Acceso, orientato, messaggio giusto', 'grave', ''],
    ['mezzo', 'Mezzo', 'Attenuatore d\'urto integro (se previsto)', 'Senza danni, aperto in lavoro', 'grave', ''],
    ['mezzo', 'Mezzo', 'Revisione, assicurazione e verifiche periodiche in corso', 'Anche le verifiche di gru e piattaforme', 'grave', 'mezzo'],
    ['mezzo', 'Mezzo', 'Pneumatici e carrozzeria in buono stato', '', 'media', ''],
    ['mezzo', 'Mezzo', 'Estintore e cassetta di pronto soccorso a bordo', '', 'media', ''],
    ['mezzo', 'Mezzo', 'Carico e attrezzature ancorati', 'Cartelli, coni e attrezzi fissati', 'media', ''],
];

/** v235: tabelle delle visite, voci di base, azioni correttive e allegati delle visite, menu. */
/** v254: persone presenti alla visita scelte dall'anagrafica, oltre alla squadra programmata (o in una visita senza programmazione). */
function vs_persone_tabella(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS vs_persone (visita_id INT NOT NULL, dipendente_id INT NOT NULL, PRIMARY KEY (visita_id, dipendente_id),
        CONSTRAINT fk_vsp_vis FOREIGN KEY (visita_id) REFERENCES vs_visite(id) ON DELETE CASCADE, CONSTRAINT fk_vsp_dip FOREIGN KEY (dipendente_id) REFERENCES dipendenti(id) ON DELETE CASCADE) $T");
}
function vs_tabelle(PDO $pdo, string $T): void
{
    $chi = "creato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, creato_da VARCHAR(60) NOT NULL DEFAULT '', aggiornato DATETIME NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT ''";
    $pdo->exec("CREATE TABLE IF NOT EXISTS vs_voci (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, ambito VARCHAR(8) NOT NULL DEFAULT 'cantiere', gruppo VARCHAR(60) NOT NULL DEFAULT '',
        testo VARCHAR(200) NOT NULL, guida VARCHAR(400) NOT NULL DEFAULT '', gravita VARCHAR(6) NOT NULL DEFAULT 'media', auto VARCHAR(12) NOT NULL DEFAULT '', ordine SMALLINT NOT NULL DEFAULT 0,
        attivo TINYINT(1) NOT NULL DEFAULT 1, $chi, KEY k_vsv_az (azienda_id, ambito, attivo), CONSTRAINT fk_vsv_az FOREIGN KEY (azienda_id) REFERENCES aziende(id),
        CONSTRAINT ck_vsv_amb CHECK (ambito IN ('cantiere', 'mezzo')), CONSTRAINT ck_vsv_gr CHECK (gravita IN ('lieve', 'media', 'grave')), CONSTRAINT ck_b_vs_voci_attivo CHECK (attivo IN (0, 1))) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS vs_visite (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, anno SMALLINT NOT NULL, numero INT NOT NULL, data DATE NOT NULL, ora TIME NULL,
        tipo VARCHAR(14) NOT NULL DEFAULT 'programmata', squadra_id INT NULL, cantiere_id INT NULL, luogo VARCHAR(200) NOT NULL DEFAULT '',
        ispettore_id INT NULL, ispettore VARCHAR(120) NOT NULL DEFAULT '', preposto_id INT NULL, preposto VARCHAR(120) NOT NULL DEFAULT '', assenti VARCHAR(255) NOT NULL DEFAULT '', altri_presenti VARCHAR(400) NOT NULL DEFAULT '',
        note TEXT NULL, sospensione TINYINT(1) NOT NULL DEFAULT 0, lat DECIMAL(10,7) NULL, lon DECIMAL(10,7) NULL, fonte VARCHAR(10) NOT NULL DEFAULT 'gestionale', uuid CHAR(36) NULL, $chi,
        UNIQUE KEY uk_vs_num (azienda_id, anno, numero), UNIQUE KEY uk_vs_uuid (uuid), KEY k_vs_data (azienda_id, data), KEY k_vs_sq (squadra_id), KEY k_vs_k (cantiere_id), KEY k_vs_pp (preposto_id), KEY k_vs_isp (ispettore_id),
        CONSTRAINT fk_vs_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_vs_sq FOREIGN KEY (squadra_id) REFERENCES str_prog_squadre(id) ON DELETE SET NULL,
        CONSTRAINT fk_vs_k FOREIGN KEY (cantiere_id) REFERENCES cantieri(id) ON DELETE SET NULL,
        CONSTRAINT fk_vs_isp FOREIGN KEY (ispettore_id) REFERENCES dipendenti(id) ON DELETE SET NULL, CONSTRAINT fk_vs_pp FOREIGN KEY (preposto_id) REFERENCES dipendenti(id) ON DELETE SET NULL,
        CONSTRAINT ck_b_vs_visite_sospensione CHECK (sospensione IN (0, 1))) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS vs_righe (id INT AUTO_INCREMENT PRIMARY KEY, visita_id INT NOT NULL, voce_id INT NOT NULL, mezzo_id INT NULL,
        esito VARCHAR(2) NOT NULL, gravita VARCHAR(6) NOT NULL DEFAULT '', nota TEXT NULL, anomalia_id INT NULL,
        UNIQUE KEY uk_vsr (visita_id, voce_id, mezzo_id), KEY k_vsr_voce (voce_id), KEY k_vsr_mz (mezzo_id), KEY k_vsr_an (anomalia_id),
        CONSTRAINT fk_vsr_vs FOREIGN KEY (visita_id) REFERENCES vs_visite(id) ON DELETE CASCADE, CONSTRAINT fk_vsr_voce FOREIGN KEY (voce_id) REFERENCES vs_voci(id),
        CONSTRAINT fk_vsr_mz FOREIGN KEY (mezzo_id) REFERENCES mezzi(id) ON DELETE SET NULL, CONSTRAINT fk_vsr_an FOREIGN KEY (anomalia_id) REFERENCES str_anomalie(id) ON DELETE SET NULL,
        CONSTRAINT ck_vsr_es CHECK (esito IN ('c', 'cs', 'nc')), CONSTRAINT ck_vsr_gr CHECK (gravita IN ('', 'lieve', 'media', 'grave'))) $T");
    // azioni correttive delle visite: legate alla riga (voce verificata) della visita
    if (!colonna_esiste('azioni_correttive', 'vs_riga_id')) $pdo->exec('ALTER TABLE azioni_correttive ADD vs_riga_id INT NULL AFTER controllo_id, ADD KEY k_azc_vsr (vs_riga_id),
        ADD CONSTRAINT fk_azc_vsr FOREIGN KEY (vs_riga_id) REFERENCES vs_righe(id) ON DELETE CASCADE');
    $t = $pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'allegati' AND COLUMN_NAME = 'tipo'")->fetchColumn();
    if ($t && str_starts_with($t, 'enum') && !str_contains($t, "'vs_foto'")) $pdo->exec('ALTER TABLE allegati MODIFY tipo ' . substr($t, 0, -1) . ",'vs_visita','vs_foto','vs_firma') NOT NULL");
    foreach ($pdo->query('SELECT id FROM aziende')->fetchAll(PDO::FETCH_COLUMN) as $az) if (divisione_di((int)$az, 'strade')) vs_semina($pdo, (int)$az);
    vs_menu($pdo);
}
/** v286: bozze delle visite (più bozze, dal programma e dall'app): senza numero finché non diventano definitive. */
function vs_177(PDO $pdo): void
{
    if (!tabella_esiste('vs_visite')) return;
    if (!colonna_esiste('vs_visite', 'bozza')) $pdo->exec('ALTER TABLE vs_visite ADD bozza TINYINT(1) NOT NULL DEFAULT 0 AFTER sospensione, MODIFY numero INT NULL, ADD CONSTRAINT ck_b_vs_visite_bozza CHECK (bozza IN (0, 1))');
}
/** Voci di base dell'azienda (solo se non ne ha). */
function vs_semina(PDO $pdo, int $az): void
{
    if ($pdo->query("SELECT 1 FROM vs_voci WHERE azienda_id = $az LIMIT 1")->fetchColumn()) return;
    $ins = $pdo->prepare("INSERT INTO vs_voci (azienda_id, ambito, gruppo, testo, guida, gravita, auto, ordine, creato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'sistema')"); $o = 0;
    foreach (VS_VOCI_BASE as [$amb, $g, $t, $gu, $gr, $au]) $ins->execute([$az, $amb, $g, $t, $gu, $gr, $au, $o += 10]);
}
/** Menu personalizzati: «Visite in cantiere» nel menu Sicurezza, accanto alle schede «3 minuti». */
function vs_menu(PDO $pdo): void
{
    foreach ($pdo->query('SELECT DISTINCT azienda_id, divisione_id FROM menu_cfg')->fetchAll() as $x) {
        $a = (int)$x['azienda_id']; $dv = (int)$x['divisione_id'];
        $C = $pdo->query("SELECT chiave, padre, ordine FROM menu_cfg WHERE azienda_id = $a AND divisione_id = $dv")->fetchAll(PDO::FETCH_UNIQUE);
        if (isset($C['strvisite']) || !isset($C['strsicurezza'])) continue;
        $pdo->prepare("INSERT INTO menu_cfg (azienda_id, divisione_id, chiave, etichetta, padre, ordine, nascosta, aggiornato, aggiornato_da) VALUES (?, ?, 'strvisite', '', ?, ?, 0, UTC_TIMESTAMP(), 'sistema')")
            ->execute([$a, $dv, $C['strsicurezza']['padre'], (int)$C['strsicurezza']['ordine'] + 2]);
    }
}

/* ---------------- dati ---------------- */
function vs_cfg(int $az): array
{
    $c = json_decode(impostazione("vs_cfg_$az", ''), true); if (!is_array($c)) return VS_CFG_BASE;
    $o = VS_CFG_BASE;
    foreach (['esiti', 'gravita'] as $k) foreach ($o[$k] as $c2 => $v) if (isset($c[$k][$c2]) && is_array($c[$k][$c2])) $o[$k][$c2] = array_replace($v, array_values($c[$k][$c2]));
    foreach (['tipiVisita', 'tipiAzione'] as $k) if (!empty($c[$k]) && is_array($c[$k])) $o[$k] = $c[$k];
    foreach (['fotoNc', 'firmaPreposto', 'giorniPreposto', 'avvisoPreposto'] as $k) if (isset($c[$k])) $o[$k] = (int)$c[$k];
    return $o;
}
function vs_voci(int $az, bool $tutte = true): array
{
    return array_map(fn($v) => ['id' => (int)$v['id'], 'ambito' => $v['ambito'], 'gruppo' => $v['gruppo'], 'testo' => $v['testo'], 'guida' => $v['guida'], 'gravita' => $v['gravita'], 'auto' => $v['auto'],
        'ordine' => (int)$v['ordine'], 'attivo' => (int)$v['attivo'], 'usata' => (int)($v['n'] ?? 0)],
        db()->query("SELECT v.*, (SELECT COUNT(*) FROM vs_righe r WHERE r.voce_id = v.id) n FROM vs_voci v WHERE v.azienda_id = $az" . ($tutte ? '' : ' AND v.attivo = 1') . ' ORDER BY v.ambito, v.ordine, v.id')->fetchAll());
}
function vs_rif(array $v): string { return ($v['numero'] ?? null) === null ? 'Bozza ' . (int)($v['id'] ?? 0) : 'VS ' . $v['anno'] . '/' . $v['numero']; }   // v286: le bozze non hanno numero
/** Esito della visita dai conteggi: sospesa, non conforme (almeno un NC), con suggerimenti (almeno un C/Cs) o conforme. */
function vs_esito(array $n, bool $sosp): string { return $sosp ? 'sospesa' : ($n['nc'] ? 'nc' : ($n['cs'] ? 'cs' : 'c')); }
/** Visita con i dati presi da anagrafiche e programmazione (nomi, cantiere, area, lavoro) e l'esito calcolato dalle righe. */
const VS_SEL = "SELECT v.*, s.numero sqn, s.data sqd, s.descrizione sqdesc, k.id kid, k.codice kc, k.descrizione kd, ar.id arid, ar.nome an,
    COALESCE(CONCAT(di.cognome, ' ', di.nome), v.ispettore) isp_nome, COALESCE(CONCAT(dp.cognome, ' ', dp.nome), v.preposto) pp_nome,
    (SELECT COUNT(*) FROM vs_righe r WHERE r.visita_id = v.id AND r.esito = 'c') n_c, (SELECT COUNT(*) FROM vs_righe r WHERE r.visita_id = v.id AND r.esito = 'cs') n_cs,
    (SELECT COUNT(*) FROM vs_righe r WHERE r.visita_id = v.id AND r.esito = 'nc') n_nc,
    (SELECT COUNT(*) FROM azioni_correttive y JOIN vs_righe r ON r.id = y.vs_riga_id WHERE r.visita_id = v.id AND y.stato = 'aperta') naz,
    (SELECT COUNT(*) FROM allegati g WHERE (g.tipo = 'vs_visita' AND g.ref_id = v.id) OR (g.tipo = 'vs_foto' AND g.ref_id IN (SELECT r.id FROM vs_righe r WHERE r.visita_id = v.id))) nf
    FROM vs_visite v LEFT JOIN v_str_prog_squadre s ON s.id = v.squadra_id LEFT JOIN cantieri k ON k.id = COALESCE(v.cantiere_id, s.cantiere_id) LEFT JOIN aree ar ON ar.id = COALESCE(s.area_id, k.area_id)
    LEFT JOIN dipendenti di ON di.id = v.ispettore_id LEFT JOIN dipendenti dp ON dp.id = v.preposto_id";
function vs_json(array $v): array
{
    $n = ['c' => (int)$v['n_c'], 'cs' => (int)$v['n_cs'], 'nc' => (int)$v['n_nc']]; $t = array_sum($n);
    return ['id' => (int)$v['id'], 'rif' => vs_rif($v), 'data' => $v['data'], 'ora' => $v['ora'] ? substr((string)$v['ora'], 0, 5) : '', 'tipo' => $v['tipo'], 'squadraId' => (int)($v['squadra_id'] ?? 0),
        'squadraNumero' => (int)($v['sqn'] ?? 0), 'squadraData' => $v['sqd'] ?? null, 'cantiereId' => (int)($v['kid'] ?? 0), 'cantiere' => $v['kc'] ?? '', 'areaId' => (int)($v['arid'] ?? 0), 'area' => $v['an'] ?? '',
        'lavoro' => trim(($v['kc'] ? $v['kc'] . ' · ' . $v['kd'] : '') . (($v['sqdesc'] ?? '') !== '' ? ' · ' . $v['sqdesc'] : ''), ' ·'), 'luogo' => $v['luogo'],
        'ispettoreId' => (int)($v['ispettore_id'] ?? 0), 'ispettore' => (string)$v['isp_nome'], 'prepostoId' => (int)($v['preposto_id'] ?? 0), 'preposto' => (string)$v['pp_nome'],
        'assenti' => array_values(array_filter(array_map('intval', explode(',', (string)$v['assenti'])))), 'altriPresenti' => $v['altri_presenti'], 'note' => (string)$v['note'],
        'esito' => vs_esito($n, (bool)$v['sospensione']), 'sospensione' => (int)$v['sospensione'], 'nC' => $n['c'], 'nCs' => $n['cs'], 'nNc' => $n['nc'], 'indice' => $t ? (int)round(($n['c'] + $n['cs']) / $t * 100) : null,
        'lat' => $v['lat'] !== null ? (float)$v['lat'] : null, 'lon' => $v['lon'] !== null ? (float)$v['lon'] : null, 'fonte' => $v['fonte'],
        'bozza' => (int)($v['bozza'] ?? 0), 'azioniAperte' => (int)($v['naz'] ?? 0), 'nFoto' => (int)($v['nf'] ?? 0), 'creato' => $v['creato'], 'creatoDa' => $v['creato_da'], 'aggiornato' => $v['aggiornato'], 'aggiornatoDa' => $v['aggiornato_da']];
}
function vs_elenco(int $az, string $w = '1=1', array $p = [], int $lim = 3000): array
{
    $st = db()->prepare(VS_SEL . " WHERE v.azienda_id = $az AND $w ORDER BY v.data DESC, v.ora DESC, v.id DESC LIMIT $lim"); $st->execute($p);
    return array_map('vs_json', $st->fetchAll());
}
/** Righe di una visita con il testo della voce, il mezzo, le foto e l'anomalia collegata. */
function vs_righe(int $id): array
{
    $F = []; foreach (db()->query("SELECT g.ref_id, g.id FROM allegati g JOIN vs_righe r ON r.id = g.ref_id WHERE g.tipo = 'vs_foto' AND r.visita_id = $id ORDER BY g.ordine, g.id") as $f) $F[(int)$f['ref_id']][] = (int)$f['id'];
    return array_map(fn($r) => ['id' => (int)$r['id'], 'voceId' => (int)$r['voce_id'], 'mezzoId' => (int)($r['mezzo_id'] ?? 0), 'mezzo' => $r['mt'] ?: ($r['mc'] ?? ''), 'mezzoDesc' => $r['md'] ?? '',
        'gruppo' => $r['mezzo_id'] ? 'Mezzo ' . ($r['mt'] ?: $r['mc']) : $r['gruppo'], 'testo' => $r['testo'], 'esito' => $r['esito'], 'gravita' => $r['gravita'], 'nota' => (string)$r['nota'],
        'anomaliaId' => (int)($r['anomalia_id'] ?? 0), 'anomaliaStato' => $r['ast'] ?? '', 'foto' => $F[(int)$r['id']] ?? [], 'nFoto' => count($F[(int)$r['id']] ?? [])],
        db()->query("SELECT r.*, o.gruppo, o.testo, o.ambito, m.targa mt, m.codice mc, m.descrizione md, a.stato ast FROM vs_righe r JOIN vs_voci o ON o.id = r.voce_id LEFT JOIN mezzi m ON m.id = r.mezzo_id
            LEFT JOIN str_anomalie a ON a.id = r.anomalia_id WHERE r.visita_id = $id ORDER BY o.ambito = 'mezzo', r.mezzo_id, o.ordine, o.id")->fetchAll());
}
/** Visita completa: righe, persone della squadra (con gli assenti), azioni correttive, firme. */
function vs_scheda(int $az, int $id): array
{
    $L = vs_elenco($az, 'v.id = ?', [$id]); if (!$L) errore('Visita non trovata.', 404); $v = $L[0];
    $v['righe'] = vs_righe($id);
    $v['luogoProg'] = '';
    if ($v['squadraId'] && ($s = db()->query("SELECT * FROM v_str_prog_squadre WHERE id = {$v['squadraId']}")->fetch()) && $s['autostrada_id']) $v['luogoProg'] = sg_geo_testo(sg_geo_json($s));
    $v['fotoGen'] = array_map('intval', db()->query("SELECT id FROM allegati WHERE tipo = 'vs_visita' AND ref_id = $id ORDER BY ordine, id")->fetchAll(PDO::FETCH_COLUMN));
    $v['persone'] = $v['squadraId'] ? array_map(fn($m) => ['id' => (int)$m['dipendente_id'], 'nome' => $m['nome'], 'presente' => in_array((int)$m['dipendente_id'], $v['assenti'], true) ? 0 : 1],
        db()->query("SELECT m.dipendente_id, CONCAT(d.cognome, ' ', d.nome) nome FROM str_prog_membri m JOIN dipendenti d ON d.id = m.dipendente_id WHERE m.squadra_id = {$v['squadraId']} ORDER BY m.ordine, m.id")->fetchAll()) : [];
    if (tabella_esiste('vs_persone')) foreach (db()->query("SELECT p.dipendente_id, CONCAT(d.cognome, ' ', d.nome) nome FROM vs_persone p JOIN dipendenti d ON d.id = p.dipendente_id WHERE p.visita_id = $id ORDER BY d.cognome, d.nome") as $x)
        $v['persone'][] = ['id' => (int)$x['dipendente_id'], 'nome' => $x['nome'], 'presente' => 1, 'aggiunta' => 1];   // v254: persone aggiunte dall'anagrafica
    $v['azioni'] = vs_azioni($az, "r.visita_id = $id");
    $v['firme'] = db()->query("SELECT id, nome FROM allegati WHERE tipo = 'vs_firma' AND ref_id = $id ORDER BY ordine")->fetchAll();
    return $v;
}
function vs_azioni(int $az, string $w = '1=1'): array
{
    return array_map(fn($a) => ['id' => (int)$a['id'], 'visitaId' => (int)$a['visita_id'], 'rif' => 'VS ' . $a['anno'] . '/' . $a['numero'], 'dataVisita' => $a['vdata'], 'luogo' => $a['luogo'],
        'rigaId' => (int)$a['vs_riga_id'], 'voce' => $a['otesto'] . ($a['mt'] ? ' · ' . $a['mt'] : ''), 'gravita' => $a['rgrav'], 'tipo' => $a['tipo'], 'testo' => (string)$a['descrizione'], 'responsabileId' => (int)($a['dipendente_id'] ?? 0),
        'responsabile' => trim(($a['dc'] ?? '') . ' ' . ($a['dn'] ?? '')), 'scadenza' => $a['scadenza'], 'stato' => $a['stato'], 'esito' => (string)$a['esito'], 'creato' => $a['creato'], 'creatoDa' => $a['creato_da'],
        'chiuso' => $a['chiuso'], 'chiusoDa' => $a['chiuso_da'], 'preposto' => (string)$a['pp']],
        db()->query("SELECT y.*, r.visita_id, v.anno, v.numero, v.data vdata, v.luogo, COALESCE(CONCAT(dp.cognome, ' ', dp.nome), v.preposto) pp, o.testo otesto, r.gravita rgrav, COALESCE(NULLIF(m.targa, ''), m.codice) mt, d.cognome dc, d.nome dn
            FROM azioni_correttive y JOIN vs_righe r ON r.id = y.vs_riga_id JOIN vs_visite v ON v.id = r.visita_id JOIN vs_voci o ON o.id = r.voce_id LEFT JOIN mezzi m ON m.id = r.mezzo_id
            LEFT JOIN dipendenti dp ON dp.id = v.preposto_id LEFT JOIN dipendenti d ON d.id = y.dipendente_id
            WHERE y.azienda_id = $az AND y.origine = 'visita' AND $w ORDER BY y.stato = 'chiusa', COALESCE(y.scadenza, '9999-12-31'), y.id DESC")->fetchAll());
}

/* ---------------- dalla programmazione ---------------- */
/** Squadre del giorno per la visita (validate, provvisorie o prese in carico) con quello che serve a precompilare il verbale e i suggerimenti per le voci collegate. */
function vs_squadre(int $az, string $data, ?int $sid = null): array
{
    $w = "s.stato IN ('validata', 'presa', 'provvisoria')" . ($sid ? ' AND s.id = ' . $sid : ''); $S = sq_squadre_json($az, $data, $w, []);
    if (!$S) return [];
    $ids = implode(',', array_map(fn($s) => (int)$s['id'], $S));
    $dip = array_unique(array_merge(...array_map(fn($s) => array_column($s['membri'], 'dipendenteId'), $S))) ?: [0];
    $SIC = []; foreach (db()->query("SELECT dipendente_id, modulo, MIN(ora) ora, SUM(esito <> 'ok') ko FROM str_sic_schede WHERE azienda_id = $az AND data = '$data' AND dipendente_id IN (" . implode(',', array_map('intval', $dip)) . ') GROUP BY dipendente_id, modulo') as $x)
        $SIC[(int)$x['dipendente_id']][$x['modulo']] = ['ora' => substr((string)$x['ora'], 0, 5), 'ko' => (int)$x['ko']];
    $out = [];
    foreach ($S as $s) {
        $pp = array_values(array_filter($s['membri'], fn($m) => in_array('preposto', $m['ruoli'], true)))[0] ?? null;
        $mezzi = array_values(array_map(fn($r) => ['id' => $r['refId'], 'nome' => trim(($r['targa'] ?: $r['codice']) . ' · ' . ($r['tipo'] ?: $r['descrizione']), ' ·'), 'avvisi' => array_column($r['avvisi'], 'testo')],
            array_filter($s['risorse'], fn($r) => $r['genere'] === 'mezzo')));
        // suggerimenti per le voci collegate
        $H = ['persone' => [], 'presenti' => [], 'sic3' => [], 'checklist' => [], 'segnaletica' => [], 'siv' => []];
        foreach ($s['membri'] as $m) foreach ($m['avvisi'] as $a) if (!str_contains($a['testo'], 'altra squadra')) $H['persone'][] = $m['nome'] . ': ' . $a['testo'];
        $H['presenti'][] = $pp ? 'Preposto programmato: ' . $pp['nome'] : 'Nella programmazione manca il preposto';
        foreach ($s['membri'] as $m) {
            $x = $SIC[$m['dipendenteId']] ?? [];
            $H['sic3'][] = $m['nome'] . ': ' . (isset($x['3minuti']) ? 'compilata alle ' . $x['3minuti']['ora'] . ($x['3minuti']['ko'] ? ' (con risposte da verificare)' : '') : 'non compilata oggi');
        }
        $ck = array_filter($s['membri'], fn($m) => isset($SIC[$m['dipendenteId']]['checklist']) || isset($SIC[$m['dipendenteId']]['checklist3']));
        $H['checklist'][] = $ck ? 'Compilata da ' . implode(', ', array_map(fn($m) => $m['nome'], $ck)) : 'Nessuna checklist di inizio lavoro oggi';
        $H['segnaletica'][] = $s['segnaletica'] ? 'Schemi programmati: ' . implode(', ', array_map(fn($g) => $g['codice'] . ' ' . $g['descrizione'], $s['segnaletica'])) . ($s['cartelli'] ? ' · km dei cartelli nella programmazione' : '') : 'Nessuno schema segnaletico nella programmazione';
        if ($s['geo']['autostradaId'] ?? null) $H['segnaletica'][] = sg_geo_testo($s['geo']);
        $H['siv'][] = $s['siv'] !== '' ? 'SIV ' . $s['siv'] : ($s['stato'] === 'provvisoria' ? 'Validazione provvisoria: SIV da ricevere' : 'SIV non indicato nella programmazione');
        $luogo = ($s['geo']['autostradaId'] ?? null) ? sg_geo_testo($s['geo']) : ($s['cantiere']['descrizione'] ?? '');
        $out[] = ['id' => $s['id'], 'data' => $s['data'], 'numero' => $s['numero'], 'turno' => $s['turno'], 'orario' => $s['orario'], 'stato' => $s['stato'], 'area' => $s['area'], 'areaId' => $s['areaId'],
            'cantiereId' => $s['cantiereId'], 'cantiere' => $s['cantiere'] ? $s['cantiere']['codice'] . ' · ' . $s['cantiere']['descrizione'] : '', 'luogo' => mb_substr($luogo, 0, 200),
            'lavoro' => mb_substr(trim(($s['cantiere'] ? $s['cantiere']['codice'] . ' ' . $s['cantiere']['descrizione'] : '') . ($s['descrizione'] ? ' · ' . $s['descrizione'] : '')), 0, 400),
            'preposto' => $pp ? ['id' => $pp['dipendenteId'], 'nome' => $pp['nome']] : null, 'persone' => array_map(fn($m) => ['id' => $m['dipendenteId'], 'nome' => $m['nome']], $s['membri']),
            'mezzi' => $mezzi, 'suggerimenti' => $H, 'visite' => $s['visite'], 'lat' => $s['geo']['lat'] ?? null, 'lon' => $s['geo']['lon'] ?? null];
    }
    return $out;
}

/* ---------------- salvataggio ---------------- */
/** Nuova visita o modifica (gestionale o app). Righe: [{voceId, mezzoId, e, g, nota}]. Persone: [{id, presente}] della squadra (si salvano solo gli assenti).
 *  Foto: file «foto[]» con le chiavi delle righe in fotoChiavi («v<voce>», «m<mezzo>_<voce>», «gen»); firme: file «firmaP» e «firmaI». */
function vs_salva(int $az, array $in, array $FILES, string $chi, string $fonte, ?string $uuid = null, ?array $dipIsp = null): array
{
    if ($uuid) { $st = db()->prepare('SELECT id, anno, numero FROM vs_visite WHERE uuid = ?'); $st->execute([$uuid]); if ($x = $st->fetch()) return ['id' => (int)$x['id'], 'rif' => vs_rif($x), 'esito' => vs_elenco($az, 'v.id = ?', [(int)$x['id']])[0]['esito'], 'doppia' => 1]; }
    $C = vs_cfg($az); $id = (int)($in['id'] ?? 0); $pdo = db();
    $old = null; if ($id) { $old = $pdo->query("SELECT * FROM vs_visite WHERE id = $id AND azienda_id = $az")->fetch(); if (!$old) errore('Visita non trovata.', 404); }
    // v286: bozza (più bozze, anche dall'app): niente controlli di completezza, niente numero, azioni correttive, anomalie e avvisi finché non diventa definitiva; una visita definitiva non torna bozza
    $bozza = !empty($in['bozza']) && (!$old || (int)$old['bozza']) ? 1 : 0; $daBozza = $old && (int)$old['bozza'];
    $data = data_iso($in['data'] ?? '', 'Data') ?: pr_oggi(); if ($data > date('Y-m-d', strtotime(pr_oggi() . ' +1 day'))) errore('La data della visita non può essere futura.');
    $ora = preg_match('/^\d{2}:\d{2}$/', (string)($in['ora'] ?? '')) ? $in['ora'] . ':00' : null;
    $tipo = isset($C['tipiVisita'][$in['tipo'] ?? '']) ? $in['tipo'] : (string)array_key_first($C['tipiVisita']);
    // squadra programmata (cantiere, area, lavoro e persone dalla programmazione) oppure cantiere scelto a mano
    $sid = (int)($in['squadraId'] ?? 0) ?: null; $k = null; $kS = null; $membri = [];
    if ($sid) { $s = $pdo->query("SELECT cantiere_id FROM v_str_prog_squadre WHERE id = $sid AND azienda_id = $az")->fetch(); if (!$s) errore('Squadra non trovata.'); $kS = $s['cantiere_id'] ? (int)$s['cantiere_id'] : null;
        $membri = array_map('intval', $pdo->query("SELECT dipendente_id FROM str_prog_membri WHERE squadra_id = $sid")->fetchAll(PDO::FETCH_COLUMN)); }
    else { $k = (int)($in['cantiereId'] ?? 0) ?: null; if ($k) della_azienda('cantieri', $k, 'Cantiere'); }
    // persone: in anagrafica solo l'id; il nome scritto solo per chi non c'è
    $persona = function ($idk, $testo, string $cosa) use ($az) {
        $i = (int)($idk ?? 0) ?: null;
        if ($i) { $x = db()->query("SELECT CONCAT(cognome, ' ', nome) FROM dipendenti WHERE id = $i AND azienda_id = $az")->fetchColumn(); if ($x === false) errore("$cosa non trovato."); return [$i, '', (string)$x]; }
        $n = testo($testo ?? '', 120, false, $cosa); return [null, $n, $n];
    };
    [$isp, $ispT, $ispN] = $dipIsp ? [(int)$dipIsp['id'], '', trim($dipIsp['cognome'] . ' ' . $dipIsp['nome'])] : $persona($in['ispettoreId'] ?? null, $in['ispettore'] ?? '', 'Ispettore');
    if ($ispN === '') errore('Indica chi fa la visita (ispettore).');
    [$pp, $ppT, $ppN] = $persona($in['prepostoId'] ?? null, $in['preposto'] ?? '', 'Preposto');
    $assenti = []; $altre = [];   // v254: le persone fuori dalla squadra (o di una visita libera) si scelgono dall'anagrafica
    foreach ((array)($in['persone'] ?? []) as $p) { $i = (int)($p['id'] ?? 0); if (!$i) continue;
        if (in_array($i, $membri, true)) { if (empty($p['presente'])) $assenti[] = $i; }
        elseif (!empty($p['presente']) && !in_array($i, $altre, true)) { if (!db()->query("SELECT 1 FROM dipendenti WHERE id = $i AND azienda_id = $az")->fetchColumn()) errore('Persona non trovata.'); $altre[] = $i; } }
    $sosp = !empty($in['sospensione']) ? 1 : 0;
    // righe: voci dell'azienda (anche disattivate, se la visita le aveva già), mezzi dell'azienda
    $VOCI = []; foreach ($pdo->query("SELECT * FROM vs_voci WHERE azienda_id = $az") as $v) $VOCI[(int)$v['id']] = $v;
    $MZ = []; $R = []; $n = ['c' => 0, 'cs' => 0, 'nc' => 0];
    foreach ((array)($in['righe'] ?? []) as $r) {
        $vid = (int)($r['voceId'] ?? 0); $v = $VOCI[$vid] ?? null; if (!$v) continue;
        $mz = $v['ambito'] === 'mezzo' ? ((int)($r['mezzoId'] ?? 0) ?: null) : null; if ($v['ambito'] === 'mezzo' && !$mz) continue;
        if ($mz && !isset($MZ[$mz])) { $x = $pdo->query("SELECT id, targa, codice, descrizione FROM mezzi WHERE id = $mz AND azienda_id = $az")->fetch(); if (!$x) errore('Mezzo non trovato.'); $MZ[$mz] = $x; }
        $e = in_array($r['e'] ?? '', VS_ESITI, true) ? $r['e'] : 'nv'; $g = in_array($r['g'] ?? '', VS_GRAVITA, true) ? $r['g'] : $v['gravita'];
        $nota = testo($r['nota'] ?? '', 2000, false, 'Nota'); $mn = $mz ? ($MZ[$mz]['targa'] ?: $MZ[$mz]['codice']) : '';
        if ($e === 'nc' && $nota === '' && !$bozza) errore('Per ogni non conformità scrivi cosa hai trovato: «' . $v['testo'] . ($mz ? ' · ' . $mn : '') . '».');
        if ($e === 'nv') continue;   // le voci non verificate non si registrano
        $n[$e]++;
        $R[($mz ? "m{$mz}_" : 'v') . $vid] = ['voce_id' => $vid, 'mezzo_id' => $mz, 'testo' => $v['testo'], 'mezzo' => $mn, 'esito' => $e, 'gravita' => $e === 'nc' ? $g : '', 'nota' => $nota];
    }
    if (!$R && !$bozza) errore('Verifica almeno una voce: sono tutte «' . $C['esiti']['nv'][0] . '».');
    $note = testo($in['note'] ?? '', 4000, false, 'Note');
    if ($sosp && $note === '' && !$bozza) errore('Con i lavori sospesi scrivi nelle note il motivo e cosa serve per riprendere.');
    $foto = $FILES['foto'] ?? null; $fk = array_values((array)($in['fotoChiavi'] ?? []));
    $haFirmaP = !empty($FILES['firmaP']['tmp_name']) && ($FILES['firmaP']['error'] ?? 1) === UPLOAD_ERR_OK; $senza = testo($in['senzaFirma'] ?? '', 300, false, 'Motivo');
    if ($fonte === 'app' && $C['firmaPreposto'] && !$haFirmaP && $senza === '' && !$bozza) errore('Manca la firma del preposto: falla firmare o scrivi perché non ha firmato.');
    $V = ['data' => $data, 'ora' => $ora, 'tipo' => $tipo, 'squadra_id' => $sid, 'cantiere_id' => $k, 'luogo' => testo($in['luogo'] ?? '', 200, false, 'Luogo'),
        'ispettore_id' => $isp, 'ispettore' => $ispT, 'preposto_id' => $pp, 'preposto' => $ppT, 'assenti' => implode(',', $assenti), 'altri_presenti' => testo($in['altriPresenti'] ?? '', 400, false, 'Altri presenti'),
        'note' => trim($note . ($senza !== '' && !$haFirmaP && !$bozza ? "\nIl preposto non ha firmato: $senza" : '')), 'sospensione' => $sosp, 'bozza' => $bozza,
        'lat' => is_numeric($in['lat'] ?? null) ? round((float)$in['lat'], 7) : ($old['lat'] ?? null), 'lon' => is_numeric($in['lon'] ?? null) ? round((float)$in['lon'], 7) : ($old['lon'] ?? null)];
    $pdo->beginTransaction();
    if ($id) {
        $pdo->prepare('UPDATE vs_visite SET ' . implode(', ', array_map(fn($c) => "$c = ?", array_keys($V))) . ', aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute(array_merge(array_values($V), [mb_substr($chi, 0, 60), $id]));
        $anno = (int)$old['anno']; $num = $old['numero'] === null ? null : (int)$old['numero'];
        if ($num === null && !$bozza) {   // la bozza diventa definitiva: prende il numero dell'anno della visita
            $anno = (int)substr($data, 0, 4); $num = (int)$pdo->query("SELECT COALESCE(MAX(numero), 0) + 1 FROM vs_visite WHERE azienda_id = $az AND anno = $anno FOR UPDATE")->fetchColumn();
            $pdo->prepare('UPDATE vs_visite SET anno = ?, numero = ? WHERE id = ?')->execute([$anno, $num, $id]);
        }
    } else {
        $anno = (int)substr($data, 0, 4); $num = $bozza ? null : (int)$pdo->query("SELECT COALESCE(MAX(numero), 0) + 1 FROM vs_visite WHERE azienda_id = $az AND anno = $anno FOR UPDATE")->fetchColumn();
        $V += ['azienda_id' => $az, 'anno' => $anno, 'numero' => $num, 'fonte' => $fonte, 'uuid' => $uuid, 'creato_da' => mb_substr($chi, 0, 60)];
        $pdo->prepare('INSERT INTO vs_visite (' . implode(', ', array_keys($V)) . ') VALUES (' . implode(', ', array_fill(0, count($V), '?')) . ')')->execute(array_values($V));
        $id = (int)$pdo->lastInsertId();
    }
    $rif = vs_rif(['id' => $id, 'anno' => $anno, 'numero' => $num]);
    $pdo->exec("DELETE FROM vs_persone WHERE visita_id = $id"); $ip = $pdo->prepare('INSERT INTO vs_persone (visita_id, dipendente_id) VALUES (?, ?)'); foreach ($altre as $i) $ip->execute([$id, $i]);
    // righe aggiornate sul posto (foto e azioni restano legate); tolte quelle non più presenti
    $E = []; foreach ($pdo->query("SELECT * FROM vs_righe WHERE visita_id = $id") as $x) $E[($x['mezzo_id'] ? "m{$x['mezzo_id']}_" : 'v') . $x['voce_id']] = $x;
    $IDR = [];
    foreach ($R as $key => $r) {
        if (isset($E[$key])) { $pdo->prepare('UPDATE vs_righe SET esito = ?, gravita = ?, nota = ? WHERE id = ?')->execute([$r['esito'], $r['gravita'], $r['nota'], $E[$key]['id']]); $IDR[$key] = (int)$E[$key]['id']; }
        else { $pdo->prepare('INSERT INTO vs_righe (visita_id, voce_id, mezzo_id, esito, gravita, nota) VALUES (?, ?, ?, ?, ?, ?)')->execute([$id, $r['voce_id'], $r['mezzo_id'], $r['esito'], $r['gravita'], $r['nota']]); $IDR[$key] = (int)$pdo->lastInsertId(); }
    }
    foreach ($E as $key => $x) if (!isset($R[$key])) { elimina_allegati('vs_foto', (int)$x['id']); $pdo->exec('DELETE FROM vs_righe WHERE id = ' . (int)$x['id']); }
    // non conformità: azione correttiva (cantiere) o anomalia del mezzo, una volta sola per riga
    $nAz = 0; $nAn = 0; $kk = $k ?? $kS;
    foreach ($R as $key => $r) {
        if ($r['esito'] !== 'nc' || $bozza) continue; $rid = $IDR[$key];
        if ($r['mezzo_id']) {
            if ($pdo->query("SELECT anomalia_id FROM vs_righe WHERE id = $rid")->fetchColumn()) continue;
            $pdo->prepare("INSERT INTO str_anomalie (azienda_id, mezzo_id, targa, descrizione, fermo, cantiere_id, dipendente_id, segnalato_da, creato, stato, fonte, rif, creato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), 'aperta', 'visita', ?, ?)")
                ->execute([$az, $r['mezzo_id'], (string)($MZ[$r['mezzo_id']]['targa'] ?? ''), "Visita di sicurezza $rif del " . date('d/m/Y', strtotime($data)) . ': ' . $r['testo'] . '. ' . $r['nota'], $r['gravita'] === 'grave' ? 1 : 0, $kk, $isp, mb_substr($ispN, 0, 60), $rif, mb_substr($chi, 0, 60)]);
            $pdo->prepare('UPDATE vs_righe SET anomalia_id = ? WHERE id = ?')->execute([(int)$pdo->lastInsertId(), $rid]); $nAn++;
        } else {
            if ($pdo->query("SELECT 1 FROM azioni_correttive WHERE vs_riga_id = $rid")->fetchColumn()) continue;
            $gg = (int)($C['gravita'][$r['gravita']][1] ?? 7);
            $pdo->prepare("INSERT INTO azioni_correttive (azienda_id, origine, dipendente_id, vs_riga_id, tipo, descrizione, scadenza, stato, creato, creato_da) VALUES (?, 'visita', ?, ?, ?, ?, ?, 'aperta', UTC_TIMESTAMP(), ?)")
                ->execute([$az, $pp, $rid, (string)array_key_first($C['tipiAzione']), $r['nota'], date('Y-m-d', strtotime("$data +$gg days")), mb_substr($chi, 0, 60)]); $nAz++;
        }
    }
    // foto e firme
    $nf = 0; $div = divisione_di($az, 'strade');
    $salvaFile = function (string $tmp, int $size, string $tipo, int $ref, string $nomeF, int $ord) use ($pdo, $chi, $az, $div): bool {
        $fi = new finfo(FILEINFO_MIME_TYPE); $mime = $fi->file($tmp) ?: '';
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/heic', 'image/heif', 'image/webp'], true) || $size > 15 * 1024 * 1024) return false;
        $file = gmdate('Y') . '/' . bin2hex(random_bytes(16)) . '.dat'; @mkdir(cartella_allegati() . '/' . gmdate('Y'), 0775, true);
        if (!(is_uploaded_file($tmp) ? move_uploaded_file($tmp, cartella_allegati() . '/' . $file) : rename($tmp, cartella_allegati() . '/' . $file))) return false;
        $pdo->prepare('INSERT INTO allegati (tipo, ref_id, nome, file, mime, dimensione, caricato_da, ordine, azienda_id, divisione_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute([$tipo, $ref, $nomeF, $file, $mime, $size, mb_substr($chi, 0, 60), $ord, $az, $div]);
        return true;
    };
    if ($foto && is_array($foto['name'] ?? null)) foreach (array_keys($foto['name']) as $i) {
        if ($nf >= 60 || $foto['error'][$i] !== UPLOAD_ERR_OK) continue; $key = (string)($fk[$i] ?? 'gen');
        [$tp, $ref] = $key === 'gen' || !isset($IDR[$key]) ? ['vs_visita', $id] : ['vs_foto', $IDR[$key]];
        if ($salvaFile($foto['tmp_name'][$i], (int)$foto['size'][$i], $tp, $ref, 'foto' . ($nf + 1) . '.jpg', $nf + 1)) $nf++;
    }
    foreach (['firmaP' => [1, 'firma_preposto.png'], 'firmaI' => [2, 'firma_ispettore.png']] as $f => [$ord, $nomeF]) {
        if (empty($FILES[$f]['tmp_name']) || ($FILES[$f]['error'] ?? 1) !== UPLOAD_ERR_OK) continue;
        foreach ($pdo->query("SELECT id FROM allegati WHERE tipo = 'vs_firma' AND ref_id = $id AND ordine = $ord")->fetchAll(PDO::FETCH_COLUMN) as $x) elimina_allegato_id((int)$x);
        $salvaFile($FILES[$f]['tmp_name'], (int)$FILES[$f]['size'], 'vs_firma', $id, $nomeF, $ord);
    }
    $pdo->commit();
    $esito = vs_esito($n, (bool)$sosp);
    registra('vs_salva', "$rif " . ($bozza ? 'bozza' : $esito) . " ($fonte)" . ($nAz ? ", $nAz azioni" : '') . ($nAn ? ", $nAn anomalie" : ''));
    // avvisi: sicurezza (non conformità gravi, lavori sospesi) e preposto (esito)
    $grav = array_filter($R, fn($r) => $r['esito'] === 'nc' && $r['gravita'] === 'grave');
    $nuova = !$bozza && (!$old || $daBozza);   // gli avvisi partono quando la visita diventa definitiva
    if ($nuova && ($sosp || $grav)) vs_avvisa($az, "Visita di sicurezza $rif ($ppN" . ($V['luogo'] ? ', ' . $V['luogo'] : '') . '): ' . ($sosp ? 'LAVORI SOSPESI. ' . $note . ' ' : '')
        . ($grav ? count($grav) . ' non conformità gravi: ' . implode('; ', array_map(fn($r) => $r['testo'] . ($r['mezzo'] ? ' (' . $r['mezzo'] . ')' : ''), $grav)) . '.' : ''), "#strvisite/$id");
    if ($nuova && $C['avvisoPreposto'] && $pp) {
        $u = (int)$pdo->query("SELECT utente_id FROM dipendenti WHERE id = $pp")->fetchColumn();
        if ($u) $pdo->prepare('INSERT INTO notifiche (utente_id, ts, azienda_id, divisione_id, link, testo) VALUES (?, UTC_TIMESTAMP(), ?, ?, ?, ?)')->execute([$u, $az, $div, "#strvisite/$id",
            mb_substr("Visita di sicurezza $rif del " . date('d/m/Y', strtotime($data)) . " di $ispN: " . ($sosp ? 'lavori sospesi' : mb_strtolower($C['esiti'][$esito][0])) . ($n['nc'] ? ", {$n['nc']} non conformità da sistemare" : '') . '.', 0, 500)]);
    }
    return ['id' => $id, 'rif' => $rif, 'esito' => $esito, 'bozza' => $bozza, 'azioni' => $nAz, 'anomalie' => $nAn, 'foto' => $nf];
}
/** Toglie un allegato (file e riga). */
function elimina_allegato_id(int $id): void
{
    $f = db()->query("SELECT file FROM allegati WHERE id = $id")->fetchColumn(); if ($f === false) return;
    db()->exec("DELETE FROM allegati WHERE id = $id"); if ($f && !db()->query('SELECT 1 FROM allegati WHERE file = ' . db()->quote($f) . ' LIMIT 1')->fetchColumn()) @unlink(cartella_allegati() . '/' . $f);
}

/* ---------------- avvisi ---------------- */
/** Utenti avvisati: ruolo «sicurezza» della divisione Strade, altrimenti chi modifica le visite. */
function vs_destinatari(int $az): array
{
    $div = divisione_di($az, 'strade'); if (!$div || funzione_spenta($div, 'strade', 'str_visite')) return [];
    $U = []; $alt = []; $P = permessi_div($div);
    foreach (db()->query("SELECT ua.utente_id, ua.ruolo FROM utenti_accessi ua JOIN utenti u ON u.id = ua.utente_id WHERE u.attivo = 1 AND ua.divisione_id = $div") as $x) {
        if ($x['ruolo'] === 'sicurezza') $U[(int)$x['utente_id']] = 1; elseif (($P[$x['ruolo']]['str_visite'] ?? 'N') === 'M') $alt[(int)$x['utente_id']] = 1;
    }
    return array_keys($U ?: $alt);
}
function vs_avvisa(int $az, string $testo, string $link): void
{
    $U = vs_destinatari($az); if (!$U) return; $div = divisione_di($az, 'strade');
    $ins = db()->prepare('INSERT INTO notifiche (utente_id, ts, azienda_id, divisione_id, link, testo) VALUES (?, UTC_TIMESTAMP(), ?, ?, ?, ?)');
    foreach ($U as $i) $ins->execute([$i, $az, $div, $link, mb_substr($testo, 0, 500)]);
}
/** Il lunedì: azioni correttive delle visite scadute e preposti senza visita da troppo tempo. */
function vs_avvisi(): void
{
    if (gmdate('N') !== '1' || impostazione('vs_avvisi_giorno', '') === gmdate('Y-m-d') || !tabella_esiste('vs_visite')) return;
    db()->prepare("INSERT INTO impostazioni (chiave, valore) VALUES ('vs_avvisi_giorno', ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)")->execute([gmdate('Y-m-d')]);
    foreach (db()->query("SELECT DISTINCT azienda_id FROM vs_visite")->fetchAll(PDO::FETCH_COLUMN) as $az) {
        $az = (int)$az; $A = vs_azioni($az, "y.stato = 'aperta' AND y.scadenza < CURDATE()"); if (!$A) continue;
        vs_avvisa($az, 'Visite in cantiere: ' . count($A) . ' azioni correttive scadute e ancora aperte (' . implode(', ', array_map(fn($a) => $a['rif'], array_slice($A, 0, 15))) . (count($A) > 15 ? '…' : '') . ').', '#strvisite');
    }
}

/* ---------------- copertura ---------------- */
/** Preposti in forza con l'ultima visita e le squadre guidate nel periodo (per vedere chi non è mai stato visitato). */
function vs_copertura(int $az, string $dal, string $al): array
{
    $st = db()->prepare("SELECT m.dipendente_id id, CONCAT(d.cognome, ' ', d.nome) nome, COUNT(DISTINCT s.id) squadre,
        (SELECT COUNT(*) FROM vs_visite v WHERE v.azienda_id = ? AND v.bozza = 0 AND v.preposto_id = m.dipendente_id AND v.data BETWEEN ? AND ?) visite,
        (SELECT MAX(v.data) FROM vs_visite v WHERE v.azienda_id = ? AND v.bozza = 0 AND v.preposto_id = m.dipendente_id) ultima,
        (SELECT ROUND(SUM(r.esito IN ('c', 'cs')) / NULLIF(COUNT(r.id), 0) * 100) FROM vs_visite v JOIN vs_righe r ON r.visita_id = v.id WHERE v.azienda_id = ? AND v.bozza = 0 AND v.preposto_id = m.dipendente_id AND v.data BETWEEN ? AND ?) indice
        FROM str_prog_membri m JOIN v_str_prog_squadre s ON s.id = m.squadra_id JOIN dipendenti d ON d.id = m.dipendente_id
        WHERE s.azienda_id = ? AND s.data BETWEEN ? AND ? AND FIND_IN_SET('preposto', m.ruoli) > 0 AND s.stato IN ('validata', 'presa', 'provvisoria')
        GROUP BY m.dipendente_id, d.cognome, d.nome ORDER BY ultima IS NOT NULL, ultima, nome");
    $st->execute([$az, $dal, $al, $az, $az, $dal, $al, $az, $dal, $al]);
    return array_map(fn($r) => ['id' => (int)$r['id'], 'nome' => $r['nome'], 'squadre' => (int)$r['squadre'], 'visite' => (int)$r['visite'], 'ultima' => $r['ultima'], 'indice' => $r['indice'] !== null ? (int)$r['indice'] : null], $st->fetchAll());
}
/** Statistiche del periodo: voci con più non conformità, per gruppo e per mese. */
function vs_statistiche(int $az, string $dal, string $al): array
{
    $p = [$az, $dal, $al];
    $q = function (string $sql) use ($p) { $st = db()->prepare($sql); $st->execute($p); return $st->fetchAll(); };
    return [
        'voci' => array_map(fn($r) => ['testo' => $r['testo'], 'gruppo' => $r['ambito'] === 'mezzo' ? 'Mezzi' : $r['gruppo'], 'verificate' => (int)$r['n'], 'nc' => (int)$r['nc'], 'cs' => (int)$r['cs']],
            $q("SELECT o.testo, o.gruppo, o.ambito, COUNT(r.id) n, SUM(r.esito = 'nc') nc, SUM(r.esito = 'cs') cs FROM vs_visite v JOIN vs_righe r ON r.visita_id = v.id JOIN vs_voci o ON o.id = r.voce_id WHERE v.azienda_id = ? AND v.bozza = 0 AND v.data BETWEEN ? AND ? GROUP BY o.id HAVING nc + cs > 0 ORDER BY nc DESC, cs DESC LIMIT 30")),
        'mesi' => array_map(fn($r) => ['mese' => $r['m'], 'visite' => (int)$r['n'], 'nc' => (int)$r['nc'], 'sospese' => (int)$r['so'], 'indice' => $r['ind'] !== null ? (int)$r['ind'] : null],
            $q("SELECT DATE_FORMAT(v.data, '%Y-%m') m, COUNT(DISTINCT v.id) n, SUM(r.esito = 'nc') nc, COUNT(DISTINCT IF(v.sospensione = 1, v.id, NULL)) so, ROUND(SUM(r.esito IN ('c', 'cs')) / NULLIF(COUNT(r.id), 0) * 100) ind FROM vs_visite v LEFT JOIN vs_righe r ON r.visita_id = v.id WHERE v.azienda_id = ? AND v.bozza = 0 AND v.data BETWEEN ? AND ? GROUP BY m ORDER BY m")),
        'ispettori' => array_map(fn($r) => ['nome' => $r['nome'], 'visite' => (int)$r['n'], 'nc' => (int)$r['nc']],
            $q("SELECT COALESCE(CONCAT(d.cognome, ' ', d.nome), v.ispettore) nome, COUNT(DISTINCT v.id) n, SUM(r.esito = 'nc') nc FROM vs_visite v LEFT JOIN dipendenti d ON d.id = v.ispettore_id LEFT JOIN vs_righe r ON r.visita_id = v.id WHERE v.azienda_id = ? AND v.bozza = 0 AND v.data BETWEEN ? AND ? GROUP BY nome ORDER BY n DESC")),
    ];
}

/* ---------------- stampa ---------------- */
function vs_stampa_html(int $az, int $id): string
{
    $v = vs_scheda($az, $id); $C = vs_cfg($az); $h = fn($x) => htmlspecialchars((string)$x, ENT_QUOTES, 'UTF-8');
    $img = function (int $aid, string $cls = '') { $f = db()->query("SELECT file, mime FROM allegati WHERE id = $aid")->fetch(); if (!$f || !is_file(cartella_allegati() . '/' . $f['file'])) return '';
        $d = file_get_contents(cartella_allegati() . '/' . $f['file']);
        if (!str_contains($f['mime'], 'png') && function_exists('imagecreatefromstring') && strlen($d) > 250000 && ($im = @imagecreatefromstring($d))) { $w = imagesx($im); $hh = imagesy($im); $r = min(1, 900 / max($w, $hh));
            $t = imagecreatetruecolor((int)($w * $r), (int)($hh * $r)); imagecopyresampled($t, $im, 0, 0, 0, 0, (int)($w * $r), (int)($hh * $r), $w, $hh); ob_start(); imagejpeg($t, null, 75); $d = ob_get_clean(); $f['mime'] = 'image/jpeg'; }
        return '<img class="' . $cls . '" src="data:' . $f['mime'] . ';base64,' . base64_encode($d) . '" alt="">'; };
    $fotoDi = fn(string $tipo, int $ref) => db()->query("SELECT id FROM allegati WHERE tipo = '$tipo' AND ref_id = $ref ORDER BY ordine, id")->fetchAll(PDO::FETCH_COLUMN);
    $col = ['nv' => '#8a96a3', 'c' => '#1d6b3f', 'cs' => '#9a6a00', 'nc' => '#b3261e'];
    $es = $v['esito'] === 'sospesa' ? ['Lavori sospesi', '#b3261e'] : [$C['esiti'][$v['esito']][0], $col[$v['esito']]];
    $righe = ''; $grp = null;
    foreach ($v['righe'] as $r) {
        if ($r['gruppo'] !== $grp) { $grp = $r['gruppo']; $righe .= '<tr class="g"><td colspan="4">' . $h($grp) . ($r['mezzoId'] && $r['mezzoDesc'] ? ' <span>' . $h($r['mezzoDesc']) . '</span>' : '') . '</td></tr>'; }
        $ff = $r['foto'];
        $righe .= '<tr><td class="t">' . $h($r['testo']) . ($r['nota'] !== '' ? '<div class="n">' . nl2br($h($r['nota'])) . '</div>' : '') . ($r['esito'] === 'nc' ? '<div class="nc">' . ($r['gravita'] ? 'Gravità ' . $h(mb_strtolower($C['gravita'][$r['gravita']][0] ?? $r['gravita'])) : '') . ($r['anomaliaId'] ? ' · anomalia del mezzo aperta' : '') . '</div>' : '')
            . ($ff ? '<div class="ft">' . implode('', array_map(fn($a) => $img((int)$a), $ff)) . '</div>' : '') . '</td>';
        foreach (['c', 'cs', 'nc'] as $e) $righe .= '<td class="e">' . ($r['esito'] === $e ? '<b style="background:' . $col[$e] . '">' . $h($C['esiti'][$e][1]) . '</b>' : '') . '</td>';
        $righe .= '</tr>';
    }
    $az_ = $v['azioni'] ? '<h2>Azioni correttive</h2><table class="az"><tr><th>Voce</th><th>Azione</th><th>Responsabile</th><th>Entro il</th><th>Stato</th></tr>' . implode('', array_map(fn($a) => '<tr><td>' . $h($a['voce']) . '</td><td>' . $h(($C['tipiAzione'][$a['tipo']] ?? $a['tipo']) . ': ' . $a['testo']) . ($a['esito'] !== '' ? '<div class="n">' . $h($a['esito']) . '</div>' : '') . '</td><td>' . $h($a['responsabile'] ?: $v['preposto']) . '</td><td>' . ($a['scadenza'] ? date('d/m/Y', strtotime($a['scadenza'])) : '') . '</td><td>' . $h($a['stato']) . '</td></tr>', $v['azioni'])) . '</table>' : '';
    $gen = $fotoDi('vs_visita', $id);
    $fir = []; foreach ($v['firme'] as $f) $fir[str_contains($f['nome'], 'preposto') ? 'p' : 'i'] = $img((int)$f['id'], 'fi');
    $pres = $v['persone'] ? implode(', ', array_map(fn($p) => $h($p['nome']) . ($p['presente'] ? '' : ' <i>(assente)</i>'), $v['persone'])) : '';
    $css = 'body{font:11.5px/1.4 Arial,sans-serif;margin:16px;color:#1d2a33}.t0{display:flex;justify-content:space-between;align-items:flex-end;border-bottom:4px solid #f2c300;padding-bottom:6px}
      .t0 h1{font-size:19px;margin:0;letter-spacing:.3px}.t0 .az{font-weight:700;color:#0f4c5c;font-size:13px}.rif{text-align:right;font-size:12px}.rif b{font-size:15px}
      .es{display:inline-block;color:#fff;padding:5px 12px;border-radius:14px;font-weight:700;font-size:13px;margin-top:4px}.box{display:grid;grid-template-columns:110px 1fr 110px 1fr;gap:3px 10px;margin:10px 0;padding:8px 10px;background:#f4f7f9;border-radius:8px}
      .box b{color:#56636d;font-weight:600}h2{font-size:13px;margin:14px 0 5px;color:#0f4c5c;border-bottom:1px solid #d6dde2;padding-bottom:2px}
      table{width:100%;border-collapse:collapse}table.ck td,table.ck th{border-bottom:1px solid #e3e8ec;padding:4px 5px;vertical-align:top}table.ck th{font-size:10px;color:#56636d;text-align:center;background:#f4f7f9}
      tr.g td{background:#0f4c5c;color:#fff;font-weight:700;padding:4px 6px}tr.g span{font-weight:400;opacity:.85}td.e{width:42px;text-align:center}td.e b{color:#fff;border-radius:10px;padding:2px 6px;font-size:10px}
      .n{color:#3c4a54;font-style:italic;margin-top:2px}.nc{color:#b3261e;font-size:10px;font-weight:700}.ft img,.gen img{height:110px;margin:4px 4px 0 0;border-radius:4px;border:1px solid #ccd}
      table.az td,table.az th{border:1px solid #d6dde2;padding:3px 5px;text-align:left;vertical-align:top}table.az th{background:#f4f7f9;font-size:10px}
      .fr{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-top:16px;page-break-inside:avoid}.fr div{border:1px solid #d6dde2;border-radius:8px;padding:6px 10px;min-height:90px}.fr .fi{max-height:80px;display:block}
      .sosp{border:2px solid #b3261e;background:#fdecea;padding:6px 10px;border-radius:8px;margin:8px 0;font-weight:700;color:#b3261e}tr{page-break-inside:avoid}@media print{body{margin:8mm}}';
    return '<!DOCTYPE html><html lang="it"><head><meta charset="utf-8"><title>' . $h($v['rif']) . ' · Verbale di sopralluogo</title><style>' . $css . '</style></head><body>'
        . '<div class="t0"><div><div class="az">' . $h(nome_azienda($az)) . '</div><h1>Verbale di sopralluogo di sicurezza</h1></div><div class="rif">Rif. <b>' . $h($v['rif']) . '</b><br>' . date('d/m/Y', strtotime($v['data'])) . ($v['ora'] ? ' · ore ' . $h($v['ora']) : '') . '<br><span class="es" style="background:' . $es[1] . '">' . $h($es[0]) . '</span></div></div>'
        . '<div class="box"><b>Luogo</b><span>' . $h(trim($v['luogoProg'] . ($v['luogoProg'] !== '' && $v['luogo'] !== '' ? ' · ' : '') . $v['luogo'])) . '</span><b>Tipo di visita</b><span>' . $h($C['tipiVisita'][$v['tipo']] ?? $v['tipo']) . '</span>'
        . '<b>Lavoro</b><span>' . $h($v['lavoro']) . '</span><b>Squadra</b><span>' . ($v['squadraId'] ? 'n. ' . $v['squadraNumero'] . ' del ' . date('d/m/Y', strtotime($v['squadraData'])) : 'non programmata') . '</span>'
        . '<b>Preposto</b><span>' . $h($v['preposto']) . '</span><b>Ispettore</b><span>' . $h($v['ispettore']) . '</span>'
        . ($pres || $v['altriPresenti'] !== '' ? '<b>Persone</b><span style="grid-column:span 3">' . $pres . ($v['altriPresenti'] !== '' ? ($pres ? ' · ' : '') . 'altri: ' . $h($v['altriPresenti']) : '') . '</span>' : '')
        . ($v['lat'] !== null ? '<b>Posizione</b><span style="grid-column:span 3">' . $v['lat'] . ', ' . $v['lon'] . ' (rilevata dal telefono)</span>' : '')
        . '<b>Esito</b><span style="grid-column:span 3">' . $v['nC'] . ' conformi, ' . $v['nCs'] . ' con suggerimenti, ' . $v['nNc'] . ' non conformi' . ($v['indice'] !== null ? ' · indice di conformità <b>' . $v['indice'] . '%</b>' : '') . '</span></div>'
        . ($v['sospensione'] ? '<div class="sosp">⛔ Lavori sospesi dall\'ispettore fino alla risoluzione delle non conformità gravi.</div>' : '')
        . '<h2>Aspetti verificati</h2><table class="ck"><tr><th style="text-align:left">Voce</th>' . implode('', array_map(fn($e) => '<th>' . $h($C['esiti'][$e][1]) . '</th>', ['c', 'cs', 'nc'])) . '</tr>' . $righe . '</table><p class="n">Le voci della checklist non elencate non sono state verificate (' . $h($C['esiti']['nv'][1]) . ').</p>'
        . $az_ . ($v['note'] !== '' ? '<h2>Note</h2><p>' . nl2br($h($v['note'])) . '</p>' : '')
        . ($gen ? '<h2>Fotografie</h2><div class="gen">' . implode('', array_map(fn($a) => $img((int)$a), $gen)) . '</div>' : '')
        . '<div class="fr"><div><b>Il preposto</b> · ' . $h($v['preposto']) . ($fir['p'] ?? '') . '</div><div><b>L\'ispettore</b> · ' . $h($v['ispettore']) . ($fir['i'] ?? '') . '</div></div>'
        . '<script>window.onload=()=>setTimeout(()=>window.print(),300)</script></body></html>';
}

/* ---------------- API del gestionale ---------------- */
function vs_api(string $a): void
{
    $az = AZ();
    switch ($a) {
        case 'vs_dati':
            $u = str_richiedi('str_visite');
            json_out(['cfg' => vs_cfg($az), 'voci' => vs_voci($az), 'auto' => VS_AUTO, 'modifica' => puo($u, 'str_visite', 'M'), 'io' => (int)(sq_mio_dip($u)['id'] ?? 0),
                'dipendenti' => array_map(fn($d) => ['id' => (int)$d['id'], 'nome' => trim($d['cognome'] . ' ' . $d['nome'])], db()->query("SELECT id, cognome, nome FROM v_dipendenti_strade WHERE azienda_id = $az AND stato = 'in_forza' ORDER BY cognome, nome")->fetchAll()),
                'mezzi' => array_map(fn($m) => ['id' => (int)$m['id'], 'nome' => trim($m['t'] . ' · ' . mb_substr((string)$m['descrizione'], 0, 40), ' ·')], db()->query("SELECT id, COALESCE(NULLIF(targa, ''), codice) t, descrizione FROM mezzi WHERE azienda_id = $az AND COALESCE(stato, '') <> 'non_in_forza' ORDER BY t")->fetchAll()),
                'cantieri' => array_map(fn($k) => ['id' => (int)$k['id'], 'codice' => $k['codice'], 'descrizione' => mb_substr((string)$k['descrizione'], 0, 80)], db()->query("SELECT id, codice, descrizione FROM v_cantieri_strade WHERE azienda_id = $az AND attivo = 1 ORDER BY codice")->fetchAll()),
                'azioniAperte' => (int)db()->query("SELECT COUNT(*) FROM azioni_correttive WHERE azienda_id = $az AND origine = 'visita' AND stato = 'aperta'")->fetchColumn()]);
        case 'vs_elenco':
            str_richiedi('str_visite'); $dal = data_iso($_GET['dal'] ?? '', 'Dal') ?: date('Y-m-01', strtotime('-2 months')); $al = data_iso($_GET['al'] ?? '', 'Al') ?: pr_oggi();
            $w = 'v.data BETWEEN ? AND ?'; $p = [$dal, $al]; if ($sq = (int)($_GET['squadra'] ?? 0)) { $w = 'v.squadra_id = ?'; $p = [$sq]; }
            json_out(['visite' => vs_elenco($az, $w, $p)]);
        case 'vs_scheda':
            str_richiedi('str_visite'); json_out(['visita' => vs_scheda($az, (int)($_GET['id'] ?? 0))]);
        case 'vs_squadre':
            str_richiedi('str_visite'); $d = data_iso($_GET['data'] ?? '', 'Data') ?: pr_oggi(); json_out(['data' => $d, 'squadre' => vs_squadre($az, $d, (int)($_GET['squadra'] ?? 0) ?: null)]);
        case 'vs_salva':
            $u = str_richiedi('str_visite', 'M'); $in = json_decode((string)($_POST['dati'] ?? ''), true); if (!is_array($in)) $in = input();
            json_out(['ok' => true] + vs_salva($az, $in, $_FILES, $u['username'], 'gestionale'));
        case 'vs_elimina':
            $u = str_richiedi('str_visite', 'M'); $id = (int)(input()['id'] ?? 0); $v = db()->query("SELECT * FROM vs_visite WHERE id = $id AND azienda_id = $az")->fetch(); if (!$v) errore('Visita non trovata.', 404);
            if (db()->query("SELECT 1 FROM azioni_correttive y JOIN vs_righe r ON r.id = y.vs_riga_id WHERE r.visita_id = $id AND y.stato = 'chiusa' LIMIT 1")->fetchColumn()) errore('La visita ha azioni correttive già chiuse: non si elimina.');
            $pdo = db(); $pdo->beginTransaction();
            foreach ($pdo->query("SELECT id FROM vs_righe WHERE visita_id = $id")->fetchAll(PDO::FETCH_COLUMN) as $r) elimina_allegati('vs_foto', (int)$r);
            elimina_allegati('vs_visita', $id); elimina_allegati('vs_firma', $id); $pdo->exec("DELETE FROM vs_visite WHERE id = $id"); $pdo->commit();
            registra('vs_elimina', vs_rif($v) . ' (le anomalie dei mezzi aperte restano)'); json_out(['ok' => true]);
        case 'vs_azioni':
            str_richiedi('str_visite'); json_out(['azioni' => vs_azioni($az, ($_GET['stato'] ?? 'aperta') === 'tutte' ? '1=1' : "y.stato = 'aperta'")]);
        case 'vs_azione_salva':
            $u = str_richiedi('str_visite', 'M'); $in = input(); $id = (int)($in['id'] ?? 0); $C = vs_cfg($az);
            $tipo = isset($C['tipiAzione'][$in['tipo'] ?? '']) ? $in['tipo'] : 'altro'; $st = ($in['stato'] ?? '') === 'chiusa' ? 'chiusa' : 'aperta';
            $esito = testo($in['esito'] ?? '', 2000, false, 'Esito'); if ($st === 'chiusa' && $esito === '') errore('Per chiudere l\'azione scrivi cosa è stato fatto e se ha funzionato.');
            $resp = (int)($in['responsabileId'] ?? 0) ?: null; if ($resp) della_azienda('dipendenti', $resp, 'Responsabile');
            $V = [$tipo, testo($in['testo'] ?? '', 4000, true, 'Descrizione'), data_iso($in['scadenza'] ?? '', 'Scadenza'), $esito, $st, $resp];
            if ($id) {
                if (!db()->query("SELECT 1 FROM azioni_correttive WHERE id = $id AND azienda_id = $az AND origine = 'visita'")->fetch()) errore('Azione non trovata.', 404);
                if (!empty($in['elimina'])) { db()->exec("DELETE FROM azioni_correttive WHERE id = $id"); registra('vs_azione_elimina', "$id"); json_out(['ok' => true]); }
                db()->prepare("UPDATE azioni_correttive SET tipo = ?, descrizione = ?, scadenza = ?, esito = ?, stato = ?, dipendente_id = ?, chiuso = IF(? = 'chiusa', COALESCE(chiuso, UTC_TIMESTAMP()), NULL), chiuso_da = IF(? = 'chiusa', ?, '') WHERE id = ?")
                    ->execute(array_merge($V, [$st, $st, $u['username'], $id]));
            } else {
                $rid = (int)($in['rigaId'] ?? 0); if (!db()->query("SELECT 1 FROM vs_righe r JOIN vs_visite v ON v.id = r.visita_id WHERE r.id = $rid AND v.azienda_id = $az")->fetch()) errore('Scegli la voce della visita a cui si riferisce l\'azione.');
                db()->prepare("INSERT INTO azioni_correttive (azienda_id, origine, vs_riga_id, tipo, descrizione, scadenza, esito, stato, dipendente_id, chiuso, chiuso_da, creato, creato_da) VALUES (?, 'visita', ?, ?, ?, ?, ?, ?, ?, IF(? = 'chiusa', UTC_TIMESTAMP(), NULL), IF(? = 'chiusa', ?, ''), UTC_TIMESTAMP(), ?)")
                    ->execute(array_merge([$az, $rid], $V, [$st, $st, $u['username'], $u['username']]));
                $id = (int)db()->lastInsertId();
            }
            registra('vs_azione', "$id $st"); json_out(['ok' => true, 'id' => $id]);
        case 'vs_copertura':
            str_richiedi('str_visite'); $dal = data_iso($_GET['dal'] ?? '', 'Dal') ?: date('Y-m-d', strtotime('-30 days')); $al = data_iso($_GET['al'] ?? '', 'Al') ?: pr_oggi();
            json_out(['preposti' => vs_copertura($az, $dal, $al), 'statistiche' => vs_statistiche($az, $dal, $al)]);
        case 'vs_stampa':
            str_richiedi('str_visite'); $html = vs_stampa_html($az, (int)($_GET['id'] ?? 0));
            header('Content-Type: text/html; charset=utf-8'); header('X-Content-Type-Options: nosniff'); echo $html; exit;
        case 'vs_voce_salva':
            $u = str_richiedi('str_visite', 'M'); $in = input(); $id = (int)($in['id'] ?? 0);
            if ($id && !empty($in['elimina'])) { $v = db()->query("SELECT id FROM vs_voci WHERE id = $id AND azienda_id = $az")->fetch(); if (!$v) errore('Voce non trovata.', 404);
                if (db()->query("SELECT 1 FROM vs_righe WHERE voce_id = $id LIMIT 1")->fetchColumn()) errore('La voce è già usata nelle visite: non si elimina, si disattiva.');
                db()->exec("DELETE FROM vs_voci WHERE id = $id"); registra('vs_voce_elimina', "$id"); json_out(['ok' => true]); }
            $amb = ($in['ambito'] ?? '') === 'mezzo' ? 'mezzo' : 'cantiere';
            $V = [$amb, testo($in['gruppo'] ?? '', 60, $amb === 'cantiere', 'Gruppo') ?: 'Mezzo', testo($in['testo'] ?? '', 200, true, 'Voce'), testo($in['guida'] ?? '', 400, false, 'Cosa guardare'),
                in_array($in['gravita'] ?? '', VS_GRAVITA, true) ? $in['gravita'] : 'media', isset(VS_AUTO[$in['auto'] ?? '']) ? (string)$in['auto'] : '', (int)($in['ordine'] ?? 0), empty($in['attivo']) ? 0 : 1];
            if ($id) { $o = db()->query("SELECT *, (SELECT COUNT(*) FROM vs_righe r WHERE r.voce_id = vs_voci.id) n FROM vs_voci WHERE id = $id AND azienda_id = $az")->fetch(); if (!$o) errore('Voce non trovata.', 404);
                if ((int)$o['n'] && ($o['ambito'] !== $V[0] || $o['gruppo'] !== $V[1] || $o['testo'] !== $V[2])) {   // voce già nei verbali: la vecchia resta (disattivata), la nuova la sostituisce
                    db()->prepare("UPDATE vs_voci SET attivo = 0, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?")->execute([$u['username'], $id]);
                    db()->prepare('INSERT INTO vs_voci (ambito, gruppo, testo, guida, gravita, auto, ordine, attivo, azienda_id, creato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute(array_merge($V, [$az, $u['username']]));
                    $n = (int)db()->lastInsertId(); registra('vs_voce', "$id sostituita da $n"); json_out(['ok' => true, 'id' => $n, 'nuova' => 1]); }
                db()->prepare('UPDATE vs_voci SET ambito = ?, gruppo = ?, testo = ?, guida = ?, gravita = ?, auto = ?, ordine = ?, attivo = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute(array_merge($V, [$u['username'], $id])); }
            else { db()->prepare('INSERT INTO vs_voci (ambito, gruppo, testo, guida, gravita, auto, ordine, attivo, azienda_id, creato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute(array_merge($V, [$az, $u['username']])); $id = (int)db()->lastInsertId(); }
            registra('vs_voce', "$id"); json_out(['ok' => true, 'id' => $id]);
        case 'vs_cfg_salva':
            $u = str_richiedi('str_visite', 'M'); $in = input(); $B = VS_CFG_BASE; $c = [];
            foreach ($B['esiti'] as $k => [$n, $s]) $c['esiti'][$k] = [testo($in['esiti'][$k][0] ?? $n, 40, false, 'Esito') ?: $n, testo($in['esiti'][$k][1] ?? $s, 6, false, 'Sigla') ?: $s];
            foreach ($B['gravita'] as $k => [$n, $g]) $c['gravita'][$k] = [testo($in['gravita'][$k][0] ?? $n, 30, false, 'Gravità') ?: $n, max(0, min(365, (int)($in['gravita'][$k][1] ?? $g)))];
            foreach (['tipiVisita' => 'Tipo di visita', 'tipiAzione' => 'Tipo di azione'] as $k => $nm) {
                $L = []; foreach ((array)($in[$k] ?? []) as $kk => $v) { $v = testo($v, 80, false, $nm); if ($v === '') continue; $kk = preg_replace('/[^a-z0-9_]/', '', strtolower((string)$kk)) ?: 'x' . count($L); $L[mb_substr($kk, 0, 14)] = $v; }
                if (!$L) errore("Serve almeno un valore in «{$nm}»."); if ($k === 'tipiAzione' && !isset($L['altro'])) $L['altro'] = 'Altro'; $c[$k] = $L; }
            $c['fotoNc'] = empty($in['fotoNc']) ? 0 : 1; $c['firmaPreposto'] = empty($in['firmaPreposto']) ? 0 : 1; $c['avvisoPreposto'] = empty($in['avvisoPreposto']) ? 0 : 1; $c['giorniPreposto'] = max(1, min(365, (int)($in['giorniPreposto'] ?? 30)));
            db()->prepare('INSERT INTO impostazioni (chiave, valore) VALUES (?, ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)')->execute(["vs_cfg_$az", json_encode($c, JSON_UNESCAPED_UNICODE)]);
            registra('vs_cfg', 'parametri delle visite'); json_out(['ok' => true]);
    }
}

/* ---------------- app ---------------- */
/** Dati dell'app per l'ispettore (anche senza rete): parametri, voci attive, squadre del giorno con la precompilazione, mezzi. */
function vs_app_dati(array $d, string $data): array
{
    $az = (int)$d['azienda_id'];
    return ['il' => gmdate('c'), 'data' => $data, 'cfg' => vs_cfg($az), 'voci' => array_values(array_map(fn($v) => array_intersect_key($v, array_flip(['id', 'ambito', 'gruppo', 'testo', 'guida', 'gravita', 'auto'])), vs_voci($az, false))),
        'squadre' => vs_squadre($az, $data), 'ispettore' => trim($d['cognome'] . ' ' . $d['nome']),
        'mezzi' => array_map(fn($m) => ['id' => (int)$m['id'], 'nome' => trim($m['t'] . ' · ' . mb_substr((string)$m['descrizione'], 0, 40), ' ·')], db()->query("SELECT id, COALESCE(NULLIF(targa, ''), codice) t, descrizione FROM mezzi WHERE azienda_id = $az AND COALESCE(stato, '') <> 'non_in_forza' ORDER BY t")->fetchAll()),
        'dipendenti' => array_map(fn($x) => ['id' => (int)$x['id'], 'nome' => $x['n']], db()->query("SELECT id, CONCAT(cognome, ' ', nome) n FROM dipendenti WHERE azienda_id = $az AND stato IN ('in_forza','assunzione_programmata') ORDER BY cognome, nome")->fetchAll()),   // v254: persone dall'anagrafica
        'recenti' => array_map(fn($v) => array_intersect_key($v, array_flip(['id', 'rif', 'data', 'ora', 'luogo', 'preposto', 'esito', 'nNc', 'squadraId'])), vs_elenco($az, 'v.ispettore_id = ?', [(int)$d['id']], 15))];
}
