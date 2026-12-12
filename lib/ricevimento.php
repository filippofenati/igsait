<?php
/* ================= ricevimento della merce (v303) — P05-I01 «visto sul DDT» =================
 * 1. Chiunque carica la foto o il PDF del DDT («DDT volante»), dal gestionale o dall'app: nasce un arrivo «da registrare» (magazzino o cantiere).
 * 2. Il magazziniere completa fornitore, numero, data, ordine e righe; può premere «🤖 Leggi il DDT» (punto IA «ddt_leggi»: solo proposte).
 * 3. Controlli di accettazione della P05 (ordine, ordine/DDT, DDT/merce quantità e natura) e documenti richiesti per gli articoli (regole configurabili).
 * 4. Esito: accettata, evasione parziale, con riserva (merce prelevabile con avviso, segnalazione agli acquisti), respinta (nessun carico).
 * 5. Registrazione: DDT del fornitore (carico in magazzino o consegna in cantiere) con movimenti e codici punzonati; evade l'ordine.
 *    Parametro «ddt_registra_bo»: il magazziniere mette il visto e registra il back office.
 * Dopo la registrazione i dati del DDT stanno nel documento (md_teste): l'arrivo tiene solo il collegamento, i controlli e l'esito.
 */
defined('PREVISTO') or exit;

const RIC_CONTROLLI = [
    'ordine' => ['Conferma d\'ordine', 'Il DDT riporta il riferimento della nostra conferma d\'ordine e le informazioni che l\'ordine chiede (CIG, ODL, rapportino…).'],
    'ordine_ddt' => ['Ordine e DDT', 'Articoli e quantità del DDT corrispondono all\'ordine (l\'evasione parziale va indicata).'],
    'merce_qta' => ['DDT e merce: quantità', 'Le quantità consegnate corrispondono a quelle del DDT.'],
    'merce_natura' => ['DDT e merce: natura e qualità', 'La merce è quella del DDT, integra, senza danni, con imballi ed etichette in ordine.'],
];
const RIC_ESITI = ['accettata' => 'Accettata', 'parziale' => 'Accettata, evasione parziale', 'riserva' => 'Accettata con riserva', 'respinta' => 'Respinta'];
const RIC_STATI = ['da_registrare' => 'da registrare', 'vistato' => 'vistato, da registrare', 'registrato' => 'registrato', 'respinto' => 'respinto', 'scartato' => 'scartato'];
const RIC_AMBITI = ['tutti' => 'tutti gli articoli', 'tipologia' => 'articoli della tipologia', 'tracciati' => 'articoli con codice punzonato (barriere)', 'sds' => 'articoli con scheda di sicurezza in anagrafica'];

function ric_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS mag_arrivi (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL,
        stato ENUM('da_registrare','vistato','registrato','respinto','scartato') NOT NULL DEFAULT 'da_registrare',
        luogo_tipo ENUM('magazzino','cantiere') NOT NULL DEFAULT 'magazzino', magazzino_id INT NULL, cantiere_id INT NULL,
        fornitore_id INT NULL, numero VARCHAR(40) NOT NULL DEFAULT '', data DATE NULL, of_id INT NULL, md_id INT NULL,
        righe MEDIUMTEXT NULL, letto MEDIUMTEXT NULL, ia_chiamata_id INT NULL, hash CHAR(40) NOT NULL DEFAULT '', uuid CHAR(36) NULL,
        origine ENUM('gestionale','app') NOT NULL DEFAULT 'gestionale', note VARCHAR(1000) NOT NULL DEFAULT '',
        controlli TEXT NULL, esito ENUM('accettata','parziale','riserva','respinta') NULL, esito_nota VARCHAR(1000) NOT NULL DEFAULT '',
        caricato_il DATETIME NOT NULL, caricato_da VARCHAR(60) NOT NULL DEFAULT '', visto_il DATETIME NULL, visto_da VARCHAR(60) NOT NULL DEFAULT '',
        registrato_il DATETIME NULL, registrato_da VARCHAR(60) NOT NULL DEFAULT '',
        riserva_chiusa_il DATETIME NULL, riserva_chiusa_da VARCHAR(60) NOT NULL DEFAULT '', riserva_nota VARCHAR(1000) NOT NULL DEFAULT '',
        UNIQUE KEY uk_arr_uuid (uuid), KEY k_arr_stato (azienda_id, stato), KEY k_arr_hash (hash), KEY k_arr_forn (fornitore_id, numero),
        CONSTRAINT fk_arr_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_arr_mag FOREIGN KEY (magazzino_id) REFERENCES str_magazzini(id),
        CONSTRAINT fk_arr_k FOREIGN KEY (cantiere_id) REFERENCES cantieri(id), CONSTRAINT fk_arr_f FOREIGN KEY (fornitore_id) REFERENCES fornitori(id),
        CONSTRAINT fk_arr_of FOREIGN KEY (of_id) REFERENCES md_teste(id) ON DELETE SET NULL, CONSTRAINT fk_arr_md FOREIGN KEY (md_id) REFERENCES md_teste(id) ON DELETE SET NULL) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS mag_doc_richiesti (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, documento VARCHAR(160) NOT NULL,
        ambito ENUM('tutti','tipologia','tracciati','sds') NOT NULL, tipo_id INT NULL, attivo TINYINT(1) NOT NULL DEFAULT 1,
        CONSTRAINT fk_mdr_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_mdr_tipo FOREIGN KEY (tipo_id) REFERENCES articoli_tipi(id)) $T");
    $e = (string)$pdo->query("SELECT column_type FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'allegati' AND column_name = 'tipo'")->fetchColumn();
    if ($e && !str_contains($e, "'mag_arrivo'")) $pdo->exec('ALTER TABLE allegati MODIFY tipo ' . substr($e, 0, -1) . ",'mag_arrivo') NOT NULL");
    // proposta iniziale dei documenti richiesti (si cambia nella pagina): una volta per azienda con la divisione Strade
    foreach ($pdo->query("SELECT DISTINCT d.azienda_id FROM divisioni d WHERE d.codice = 'strade'")->fetchAll(PDO::FETCH_COLUMN) as $az) {
        $az = (int)$az; if ((int)$pdo->query("SELECT COUNT(*) FROM mag_doc_richiesti WHERE azienda_id = $az")->fetchColumn()) continue;
        $tp = fn($c) => $pdo->query("SELECT id FROM articoli_tipi WHERE azienda_id = $az AND codice = " . $pdo->quote($c))->fetchColumn() ?: null;
        $ins = $pdo->prepare('INSERT INTO mag_doc_richiesti (azienda_id, documento, ambito, tipo_id) VALUES (?, ?, ?, ?)');
        $ins->execute([$az, 'Documento di tracciabilità (certificato 3.1 o tabella di correlazione con i codici punzonati)', 'tracciati', null]);
        $ins->execute([$az, 'Dichiarazione di prestazione (DoP) e marcatura CE', 'tracciati', null]);
        if ($x = $tp('DPI')) $ins->execute([$az, 'Marcatura CE e nota informativa del fabbricante', 'tipologia', $x]);
        if ($x = $tp('ATT')) $ins->execute([$az, 'Dichiarazione CE di conformità e manuale d\'uso', 'tipologia', $x]);
        $ins->execute([$az, 'Scheda di dati di sicurezza aggiornata', 'sds', null]);
    }
}
function ric_attivo(): bool { static $x = null; return $x ??= tabella_esiste('mag_arrivi'); }

/** Documenti richiesti per gli articoli delle righe: [[documento, [codici articolo]]]. */
function ric_doc_richiesti(int $az, array $art): array
{
    $art = array_values(array_unique(array_filter(array_map('intval', $art)))); if (!$art) return [];
    $A = db()->query('SELECT a.id, a.codice, a.tipo_id, ' . (bar_attivo() ? 'a.tracciato' : '0 tracciato') . ", (SELECT COUNT(*) FROM allegati x WHERE (x.tipo = 'art_sicurezza' AND x.ref_id = a.id) OR (x.tipo = 'artf_sicurezza' AND x.ref_id IN (SELECT f.id FROM articoli_fornitori f WHERE f.articolo_id = a.id))) sds FROM articoli a WHERE a.id IN (" . implode(',', $art) . ')')->fetchAll();
    $o = [];
    foreach (db()->query("SELECT * FROM mag_doc_richiesti WHERE azienda_id = $az AND attivo = 1 ORDER BY id") as $g) {
        $c = array_column(array_filter($A, fn($a) => match ($g['ambito']) { 'tutti' => true, 'tipologia' => (int)$a['tipo_id'] === (int)$g['tipo_id'], 'tracciati' => (int)$a['tracciato'] === 1, 'sds' => (int)$a['sds'] > 0, default => false }), 'codice');
        if ($c) $o[] = ['id' => (int)$g['id'], 'documento' => $g['documento'], 'articoli' => array_values($c)];
    }
    return $o;
}
/** Righe di lavoro dell'arrivo (JSON) ripulite. */
function ric_righe_in(int $az, array $R): array
{
    $o = [];
    foreach (array_values($R) as $i => $r) {
        if (!is_array($r)) continue;
        $a = (int)($r['articoloId'] ?? 0) ?: null; if ($a) della_azienda('articoli', $a, 'Articolo');
        $d = testo($r['descrizione'] ?? '', 255, false, 'Descrizione'); $q = numero_dec_o_null($r['quantita'] ?? null, 'Quantità', 9999999, 3);
        if (!$a && $d === '' && $q === null) continue;
        $o[] = ['articoloId' => $a ?: 0, 'descrizione' => $d, 'quantita' => $q, 'um' => mb_substr(trim((string)($r['um'] ?? '')), 0, 12), 'ordineRigaId' => (int)($r['ordineRigaId'] ?? 0),
            'lottoCodice' => mb_substr(trim((string)($r['lottoCodice'] ?? '')), 0, 60), 'codiceLetto' => mb_substr(trim((string)($r['codiceLetto'] ?? '')), 0, 60), 'letto' => mb_substr(trim((string)($r['letto'] ?? '')), 0, 300), 'note' => testo($r['note'] ?? '', 255, false, 'Note')];
    }
    return $o;
}
function ric_controlli_in(array $C, int $az, array $righe): array
{
    $o = [];
    foreach (RIC_CONTROLLI as $k => $x) { $c = $C[$k] ?? []; $e = (string)($c['esito'] ?? ''); $o[$k] = ['esito' => in_array($e, ['ok', 'no', 'na'], true) ? $e : '', 'nota' => mb_substr(trim((string)($c['nota'] ?? '')), 0, 500)]
        + (isset($c['da']) ? ['da' => mb_substr((string)$c['da'], 0, 80)] : []); }
    foreach (ric_doc_richiesti($az, array_column($righe, 'articoloId')) as $d) { $c = $C['doc_' . $d['id']] ?? []; $e = (string)($c['esito'] ?? '');
        $o['doc_' . $d['id']] = ['esito' => in_array($e, ['ok', 'dopo', 'no', 'na'], true) ? $e : '', 'nota' => mb_substr(trim((string)($c['nota'] ?? '')), 0, 500)]; }
    return $o;
}
/** Arrivo visibile: chi gestisce vede tutti, gli altri solo i propri. */
function ric_arrivo(array $u, int $id): array
{
    $a = db()->query("SELECT * FROM mag_arrivi WHERE id = $id AND azienda_id = " . AZ())->fetch(); if (!$a) errore('DDT non trovato.', 404);
    if (!ric_gestisce($u) && $a['caricato_da'] !== $u['username']) errore('Non hai accesso a questo DDT.', 403);
    return $a;
}
function ric_gestisce(array $u): bool { return puo($u, 'str_magazzino') || puo($u, 'str_documenti'); }
function ric_bo(int $az): bool { return (bool)(int)param_strade($az, 'ddt_registra_bo'); }
/** Chi può mettere il visto (magazziniere) e chi registra (magazziniere, o back office se il parametro è attivo). */
function ric_puo(array $u, string $cosa, int $az): bool
{
    if ($cosa === 'visto') return puo($u, 'str_magazzino', 'M');
    return ric_bo($az) ? puo($u, 'str_documenti', 'M') : puo($u, 'str_magazzino', 'M');
}
/** Notifica nel programma a chi ha la funzione in modifica nella divisione Strade. */
function ric_notifica(int $az, string $funz, string $testo, string $link): int
{
    $div = divisione_di($az, 'strade'); if (!$div) return 0;
    $R = array_keys(array_filter(permessi_div((int)$div), fn($f) => ($f[$funz] ?? 'N') === 'M')); if (!$R) return 0;
    $U = db()->query('SELECT DISTINCT u.id FROM utenti u JOIN utenti_accessi a ON a.utente_id = u.id WHERE u.attivo = 1 AND a.divisione_id = ' . (int)$div . ' AND a.ruolo IN (' . implode(',', array_map(fn($x) => db()->quote($x), $R)) . ')')->fetchAll(PDO::FETCH_COLUMN);
    $ins = db()->prepare('INSERT INTO notifiche (utente_id, ts, azienda_id, divisione_id, link, testo) VALUES (?, UTC_TIMESTAMP(), ?, ?, ?, ?)');
    foreach ($U as $x) $ins->execute([$x, $az, $div, $link, mb_substr($testo, 0, 500)]);
    return count($U);
}
/** Righe dell'ordine al fornitore ancora da ricevere. */
function ric_of_righe(int $of): array
{
    return array_map(fn($r) => ['id' => (int)$r['id'], 'articoloId' => (int)($r['articolo_id'] ?? 0), 'articolo' => $r['ac'] ? $r['ac'] . ' · ' . $r['ad'] : '', 'descrizione' => $r['descrizione'], 'um' => $r['um'],
        'quantita' => (float)$r['quantita'], 'evasa' => (float)$r['qta_evasa'], 'residuo' => round(max(0, (float)$r['quantita'] - (float)$r['qta_evasa']), 3), 'chiusa' => (int)$r['chiusa'], 'tracciato' => (int)($r['tr'] ?? 0)],
        db()->query('SELECT r.*, a.codice ac, a.descrizione ad, ' . (bar_attivo() ? 'a.tracciato tr' : '0 tr') . " FROM md_righe r LEFT JOIN articoli a ON a.id = r.articolo_id WHERE r.testa_id = $of ORDER BY r.ordine, r.id")->fetchAll());
}
/** Ordini al fornitore ancora aperti. */
function ric_of_aperti(int $az, int $forn): array
{
    return array_map(fn($h) => ['id' => (int)$h['id'], 'numero' => 'OF ' . $h['anno'] . '/' . $h['numero'], 'data' => $h['data'], 'stato' => $h['stato'], 'cantiere' => (string)$h['kc']],
        db()->query("SELECT h.id, h.anno, h.numero, h.data, h.stato, k.codice kc FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id LEFT JOIN cantieri k ON k.id = h.cantiere_id
            WHERE h.azienda_id = $az AND t.codice = 'OF' AND h.fornitore_id = $forn AND h.stato IN ('confermato', 'parziale') ORDER BY h.data DESC, h.id DESC LIMIT 60")->fetchAll());
}
/** Doppioni: stesso file già caricato, stesso DDT già registrato o in un altro arrivo. */
function ric_doppioni(array $a): array
{
    $o = []; $id = (int)$a['id']; $az = (int)$a['azienda_id'];
    if ($a['hash'] !== '') foreach (db()->query("SELECT id, stato FROM mag_arrivi WHERE hash = " . db()->quote($a['hash']) . " AND id <> $id AND azienda_id = $az AND stato <> 'scartato'") as $x) $o[] = "Lo stesso file è già nel DDT ricevuto n. {$x['id']} (" . (RIC_STATI[$x['stato']] ?? $x['stato']) . ').';
    if ($a['fornitore_id'] && $a['numero'] !== '') {
        $anno = $a['data'] ? substr($a['data'], 0, 4) : null; $num = db()->quote($a['numero']);
        foreach (db()->query("SELECT h.anno, h.numero FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id WHERE h.azienda_id = $az AND t.codice = 'DF' AND h.fornitore_id = " . (int)$a['fornitore_id'] . " AND h.riferimento = $num AND h.stato <> 'annullato'" . ($anno ? " AND YEAR(COALESCE(h.data_rif, h.data)) = $anno" : '')) as $x)
            $o[] = "Il DDT {$a['numero']} di questo fornitore è già registrato: DF {$x['anno']}/{$x['numero']}.";
        foreach (db()->query("SELECT id FROM mag_arrivi WHERE azienda_id = $az AND id <> $id AND fornitore_id = " . (int)$a['fornitore_id'] . " AND numero = $num AND stato IN ('da_registrare', 'vistato')" . ($anno ? " AND YEAR(data) = $anno" : '')) as $x)
            $o[] = "Lo stesso DDT è anche nel DDT ricevuto n. {$x['id']}, non ancora registrato.";
    }
    return $o;
}
/** Hash del primo file (per i doppioni). */
function ric_hash(int $id): void
{
    $f = db()->query("SELECT file FROM allegati WHERE tipo = 'mag_arrivo' AND ref_id = $id ORDER BY ordine, id LIMIT 1")->fetchColumn();
    $h = $f && is_file(allegato_file($f)) ? sha1_file(allegato_file($f)) : '';
    db()->prepare('UPDATE mag_arrivi SET hash = ? WHERE id = ?')->execute([(string)$h, $id]);
}
/** Arrivo completo per il browser. */
function ric_json(array $u, array $a): array
{
    $id = (int)$a['id']; $az = (int)$a['azienda_id'];
    $md = $a['md_id'] ? db()->query("SELECT h.*, t.codice tc FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id WHERE h.id = " . (int)$a['md_id'])->fetch() : null;
    $forn = $md ? (int)$md['fornitore_id'] : (int)($a['fornitore_id'] ?? 0);
    $righe = $md ? array_map(fn($r) => ['articoloId' => $r['articoloId'], 'descrizione' => $r['descrizione'], 'quantita' => $r['quantita'], 'um' => $r['um'], 'ordineRigaId' => $r['origineRigaId'], 'lottoCodice' => $r['lottoCodice'] ?? '', 'letto' => '', 'note' => $r['note']], md_json((int)$a['md_id'])['righe'])
        : (json_decode((string)$a['righe'], true) ?: []);
    $C = json_decode((string)$a['controlli'], true) ?: [];
    $N = fn($sql) => (string)db()->query($sql)->fetchColumn();
    return ['id' => $id, 'stato' => $a['stato'], 'statoNome' => RIC_STATI[$a['stato']] ?? $a['stato'], 'luogoTipo' => $a['luogo_tipo'], 'magazzinoId' => (int)($a['magazzino_id'] ?? 0), 'cantiereId' => (int)($a['cantiere_id'] ?? 0),
        'cantiere' => $a['cantiere_id'] ? $N("SELECT CONCAT(codice, ' · ', descrizione) FROM cantieri WHERE id = " . (int)$a['cantiere_id']) : '',
        'fornitoreId' => $forn, 'fornitore' => $forn ? $N("SELECT ragione_sociale FROM fornitori WHERE id = $forn") : '',
        'numero' => $md ? (string)$md['riferimento'] : $a['numero'], 'data' => $md ? $md['data_rif'] : $a['data'], 'ofId' => (int)($a['of_id'] ?? 0),
        'of' => $a['of_id'] ? $N("SELECT CONCAT('OF ', anno, '/', numero) FROM md_teste WHERE id = " . (int)$a['of_id']) : '',
        'mdId' => (int)($a['md_id'] ?? 0), 'md' => $md ? $md['tc'] . ' ' . $md['anno'] . '/' . $md['numero'] : '', 'righe' => $righe, 'letto' => json_decode((string)$a['letto'], true) ?: null,
        'controlli' => (object)$C, 'documenti' => ric_doc_richiesti($az, array_column($righe, 'articoloId')), 'esito' => $a['esito'], 'esitoNota' => $a['esito_nota'], 'note' => $a['note'], 'origine' => $a['origine'],
        'caricatoIl' => $a['caricato_il'], 'caricatoDa' => $a['caricato_da'], 'vistoIl' => $a['visto_il'], 'vistoDa' => $a['visto_da'], 'registratoIl' => $a['registrato_il'], 'registratoDa' => $a['registrato_da'],
        'riservaChiusaIl' => $a['riserva_chiusa_il'], 'riservaChiusaDa' => $a['riserva_chiusa_da'], 'riservaNota' => $a['riserva_nota'],
        'doppioni' => in_array($a['stato'], ['da_registrare', 'vistato'], true) ? ric_doppioni($a) : [], 'ofAperti' => $forn && !$md ? ric_of_aperti($az, $forn) : [], 'ofRighe' => $a['of_id'] ? ric_of_righe((int)$a['of_id']) : [],
        'puoModificare' => in_array($a['stato'], ['da_registrare', 'vistato'], true) && (puo($u, 'str_magazzino', 'M') || ($a['stato'] === 'vistato' && ric_puo($u, 'registra', $az))) ? 1 : 0,
        'puoVisto' => $a['stato'] === 'da_registrare' && ric_bo($az) && ric_puo($u, 'visto', $az) ? 1 : 0,
        'puoRegistrare' => (ric_bo($az) ? $a['stato'] === 'vistato' : in_array($a['stato'], ['da_registrare', 'vistato'], true)) && ric_puo($u, 'registra', $az) ? 1 : 0,
        'puoScartare' => in_array($a['stato'], ['da_registrare', 'vistato'], true) && (puo($u, 'str_magazzino', 'M') || ($a['caricato_da'] === $u['username'] && $a['stato'] === 'da_registrare')) ? 1 : 0,
        'nc' => ($nc = function_exists('nc_attivo') && nc_attivo() ? db()->query("SELECT * FROM nc_fornitori WHERE arrivo_id = $id")->fetch() : null) ? ['id' => (int)$nc['id'], 'numero' => nc_numero($nc), 'stato' => $nc['stato']] : null,
        'puoChiudereRiserva' => !$nc && $a['esito'] === 'riserva' && !$a['riserva_chiusa_il'] && $a['stato'] === 'registrato' && puo($u, 'acq_ricevimento', 'M') ? 1 : 0,
        'iaAttiva' => ia_attivo('ddt_leggi') ? 1 : 0];
}
/** Salva i dati di lavoro (prima della registrazione). */
function ric_scrivi(array $u, array $a, array $in): void
{
    $az = (int)$a['azienda_id'];
    $lt = in_array($in['luogoTipo'] ?? '', ['magazzino', 'cantiere'], true) ? $in['luogoTipo'] : $a['luogo_tipo'];
    $mg = (int)($in['magazzinoId'] ?? 0) ?: null; if ($mg) della_azienda('str_magazzini', $mg, 'Magazzino');
    $k = (int)($in['cantiereId'] ?? 0) ?: null; if ($k) della_azienda('cantieri', $k, 'Cantiere');
    $f = (int)($in['fornitoreId'] ?? 0) ?: null; if ($f) della_azienda('fornitori', $f, 'Fornitore');
    $of = (int)($in['ofId'] ?? 0) ?: null;
    if ($of) { $x = db()->query("SELECT h.fornitore_id, t.codice FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id WHERE h.id = $of AND h.azienda_id = $az")->fetch();
        if (!$x || $x['codice'] !== 'OF') errore('Ordine al fornitore non valido.'); if ($f && (int)$x['fornitore_id'] !== $f) errore('L\'ordine scelto è di un altro fornitore.'); }
    $R = ric_righe_in($az, (array)($in['righe'] ?? []));
    if ($of) { $ok = array_map('intval', db()->query("SELECT id FROM md_righe WHERE testa_id = $of")->fetchAll(PDO::FETCH_COLUMN)); foreach ($R as &$r) if ($r['ordineRigaId'] && !in_array($r['ordineRigaId'], $ok, true)) $r['ordineRigaId'] = 0; unset($r); }
    else foreach ($R as &$r) $r['ordineRigaId'] = 0; unset($r);
    $C = ric_controlli_in((array)($in['controlli'] ?? []), $az, $R);
    $es = array_key_exists($in['esito'] ?? '', RIC_ESITI) ? $in['esito'] : null;
    db()->prepare('UPDATE mag_arrivi SET luogo_tipo = ?, magazzino_id = ?, cantiere_id = ?, fornitore_id = ?, numero = ?, data = ?, of_id = ?, righe = ?, controlli = ?, esito = ?, esito_nota = ?, note = ? WHERE id = ?')
        ->execute([$lt, $mg, $k, $f, testo($in['numero'] ?? '', 40, false, 'Numero del DDT'), data_iso($in['data'] ?? '', 'data del DDT'), $of, json_encode($R, JSON_UNESCAPED_UNICODE), json_encode($C, JSON_UNESCAPED_UNICODE),
            $es, testo($in['esitoNota'] ?? '', 1000, false, 'Nota dell\'esito'), testo($in['note'] ?? '', 1000, false, 'Note'), (int)$a['id']]);
}
/** Controlli prima del visto o della registrazione. */
function ric_verifica(array $a, bool $registra): array
{
    $R = json_decode((string)$a['righe'], true) ?: []; $C = json_decode((string)$a['controlli'], true) ?: []; $az = (int)$a['azienda_id'];
    if ($a['luogo_tipo'] === 'magazzino' && !$a['magazzino_id']) errore('Scegli il magazzino che ha ricevuto la merce.');
    if ($a['luogo_tipo'] === 'cantiere' && !$a['cantiere_id']) errore('Scegli il cantiere dove è stata consegnata la merce.');
    if (!$a['fornitore_id']) errore('Scegli il fornitore.'); if ($a['numero'] === '') errore('Scrivi il numero del DDT.'); if (!$a['data']) errore('Scrivi la data del DDT.');
    if (!$a['esito']) errore('Scegli l\'esito del controllo.');
    if ($a['esito'] !== 'respinta' && !array_filter($R, fn($r) => $r['articoloId'] || $r['descrizione'] !== '')) errore('Aggiungi le righe del DDT.');
    foreach ($R as $i => $r) if ($a['esito'] !== 'respinta' && ($r['articoloId'] || $r['descrizione'] !== '') && (!$r['quantita'] || $r['quantita'] <= 0)) errore('Riga ' . ($i + 1) . ': indica la quantità.');
    foreach (RIC_CONTROLLI as $k => $x) if (($C[$k]['esito'] ?? '') === '') errore("Controllo «{$x[0]}»: indica l'esito (sì, no o non serve).");
    foreach (ric_doc_richiesti($az, array_column($R, 'articoloId')) as $d) if (($C['doc_' . $d['id']]['esito'] ?? '') === '') errore("Documento «{$d['documento']}»: indica se è arrivato.");
    $no = array_filter($C, fn($c) => ($c['esito'] ?? '') === 'no');
    if ($no && in_array($a['esito'], ['accettata', 'parziale'], true)) errore('Con un controllo non superato l\'esito è «con riserva» o «respinta».');
    if (in_array($a['esito'], ['riserva', 'respinta'], true) && trim($a['esito_nota']) === '') errore('Scrivi l\'anomalia: va agli acquisti.');
    if ($a['esito'] === 'parziale' && !$a['of_id']) errore('L\'evasione parziale si riferisce a un ordine: scegli l\'ordine.');
    $dop = ric_doppioni($a); if ($registra && $dop) errore(implode(' ', $dop));
    if ($registra && function_exists('ind_codice_altro'))   // v336: codice letto sul DDT che è di un altro articolo: avviso o blocco (parametro)
        foreach ($R as $i => $r) if ($r['articoloId'] && ($r['codiceLetto'] ?? '') !== '' && ($o = ind_codice_altro((int)$a['azienda_id'], (int)$r['articoloId'], $r['codiceLetto'], (int)$a['fornitore_id'] ?: null))) {
            $m = 'Riga ' . ($i + 1) . ": il codice letto {$r['codiceLetto']} è dell'articolo {$o['codice']} · {$o['descrizione']}, non di quello scelto.";
            if (ind_cfg((int)$a['azienda_id'])['codice_diverso'] === 'blocco') errore($m . ' Correggi l\'articolo o il codice.'); $GLOBALS['RIC_AVVISI'][] = $m; }
    return $R;
}
/** Registrazione: DDT del fornitore con movimenti e codici punzonati (non per la merce respinta). */
function ric_registra(array $u, array $a): array
{
    $R = ric_verifica($a, true); $az = (int)$a['azienda_id']; $id = (int)$a['id']; $mdId = null; $avv = [];
    if ($a['esito'] !== 'respinta') {
        $cc = md_causale_cod($az, $a['luogo_tipo'] === 'cantiere' ? 'CONS_CANT' : 'CAR_FORN') ?: errore('Manca la causale di carico nei documenti.');
        $X = [];
        foreach ($R as $r) { if (!$r['articoloId'] && $r['descrizione'] === '') continue;
            $um = $r['um'] !== '' ? $r['um'] : ($r['articoloId'] ? (string)db()->query('SELECT um FROM articoli WHERE id = ' . (int)$r['articoloId'])->fetchColumn() : '');
            $X[] = ['articolo_id' => $r['articoloId'] ?: null, 'descrizione' => $r['articoloId'] ? '' : $r['descrizione'], 'um' => $um, 'quantita' => (float)$r['quantita'], 'origine_riga_id' => $r['ordineRigaId'] ?: null,
                'note' => $r['note'], 'lotto_codice' => $r['lottoCodice'], 'cantiere_id' => $a['luogo_tipo'] === 'cantiere' ? (int)$a['cantiere_id'] : null]; }
        $h = ['data' => pr_locale($a['caricato_il'], 'Y-m-d'), 'causale_id' => (int)$cc['id'], 'fornitore_id' => (int)$a['fornitore_id'], 'riferimento' => $a['numero'], 'data_rif' => $a['data'], 'stato' => 'bozza',
            'note' => "DDT ricevuto n. $id" . ($a['esito'] !== 'accettata' ? ' — ' . RIC_ESITI[$a['esito']] . ': ' . $a['esito_nota'] : '')];
        if ($a['luogo_tipo'] === 'cantiere') $h += ['dest_tipo' => 'cantiere', 'dest_id' => (int)$a['cantiere_id'], 'cantiere_id' => (int)$a['cantiere_id']];
        else $h += ['dest_tipo' => 'magazzino', 'dest_id' => (int)$a['magazzino_id']];
        if ($a['of_id'] && ($k = db()->query('SELECT cantiere_id FROM md_teste WHERE id = ' . (int)$a['of_id'])->fetchColumn()) && $a['luogo_tipo'] === 'magazzino') $h['cantiere_id'] = (int)$k;
        bar_righe_lotti($az, $X, (int)$cc['id'], (int)$a['fornitore_id'], true, $u['username']);
        $mdId = md_crea($az, 'DF', $h, $X, $u['username']); bar_collega_righe($mdId); md_conferma($mdId, $u['username']);
        if (function_exists('ind_codice')) foreach ($R as $r) {   // v336: codice letto → codice del fornitore secondo il parametro «codici»; righe senza articolo → da abbinare
            if ($r['articoloId'] && ($r['codiceLetto'] ?? '') !== '') ind_codice($az, (int)$r['articoloId'], $r['codiceLetto'], '', (int)$a['fornitore_id'], 'ddt', $u['username'], "DDT ricevuto $id");
            elseif (!$r['articoloId'] && ($r['descrizione'] !== '' || ($r['codiceLetto'] ?? '') !== '')) ind_da_testo($az, 'ddt', $r['descrizione'], (string)($r['codiceLetto'] ?? ''), (int)$a['fornitore_id'], "DDT ricevuto $id", $u['username']); }
        elseif (function_exists('cod_impara_ddt')) foreach ($R as $r) if ($r['articoloId'] && ($r['codiceLetto'] ?? '') !== '') cod_impara_ddt((int)$r['articoloId'], (int)$a['fornitore_id'], $r['codiceLetto']);   // v306: il codice letto sul DDT diventa il codice del fornitore
    }
    db()->prepare("UPDATE mag_arrivi SET stato = ?, md_id = ?, registrato_il = UTC_TIMESTAMP(), registrato_da = ?, visto_il = COALESCE(visto_il, UTC_TIMESTAMP()), visto_da = IF(visto_da = '', ?, visto_da),
        fornitore_id = IF(? IS NULL, fornitore_id, NULL), numero = IF(? IS NULL, numero, ''), data = IF(? IS NULL, data, NULL), righe = IF(? IS NULL, righe, NULL) WHERE id = ?")
        ->execute([$a['esito'] === 'respinta' ? 'respinto' : 'registrato', $mdId, $u['username'], $u['username'], $mdId, $mdId, $mdId, $mdId, $id]);   // registrato: i dati del DDT stanno nel documento
    $fn = (string)db()->query('SELECT ragione_sociale FROM fornitori WHERE id = ' . (int)$a['fornitore_id'])->fetchColumn(); $rif = "DDT {$a['numero']} del " . date('d/m/Y', strtotime($a['data'])) . " di $fn";
    $nc = null;
    if (in_array($a['esito'], ['riserva', 'respinta'], true)) {   // v304: la non conformità nasce dal ricevimento
        if (function_exists('nc_attivo') && nc_attivo()) { $nc = nc_crea($az, $u['username'], ['fornitore_id' => (int)$a['fornitore_id'], 'origine' => 'ricevimento', 'arrivo_id' => $id, 'md_id' => null, 'tipo' => 'merce',
            'data' => pr_locale($a['caricato_il'], 'Y-m-d'), 'descrizione' => ($a['esito'] === 'respinta' ? 'Merce respinta al ricevimento. ' : 'Merce accettata con riserva. ') . $a['esito_nota']]); }
        $avv[] = ric_notifica($az, 'acq_ricevimento', ($nc ? nc_numero(nc_get($nc)) . ' — ' : '') . ($a['esito'] === 'riserva' ? 'Merce accettata con riserva: ' : 'Merce respinta: ') . "$rif. Anomalia: {$a['esito_nota']}", $nc ? "#strnc/$nc" : "#strricevimento/$id"); }
    if (!$a['of_id'] && $a['esito'] !== 'respinta') $avv[] = ric_notifica($az, 'acq_ricevimento', "DDT senza ordine: $rif. Verifica l'acquisto (buono d'acquisto o ordine da emettere).", "#strricevimento/$id");
    registra('ric_registra', "arrivo $id " . ($mdId ? "DF $mdId" : 'respinto'));
    return ['mdId' => $mdId, 'ncId' => $nc, 'notifiche' => array_sum($avv), 'avvisiCodici' => $GLOBALS['RIC_AVVISI'] ?? []];
}

/** Lettura del DDT con l'IA (solo su pulsante): proposte per fornitore, numero, data, ordine e righe; niente si salva da solo. */
const RIC_IA_SYSTEM = "Leggi il documento di trasporto (DDT) di un fornitore di un'impresa stradale. Rispondi SOLO con un oggetto JSON:\n"
    . '{"fornitore":{"ragione_sociale":"","partita_iva":""},"numero":"","data":"AAAA-MM-GG","riferimento_ordine":"","cig":"","righe":[{"codice":"","descrizione":"","quantita":0,"um":"","lotto":""}],"note":""}' . "\n"
    . "Regole: il fornitore è chi emette il DDT (mittente, cedente), MAI il destinatario IGSA. «riferimento_ordine» è il riferimento al nostro ordine (es. «OF1760», «Ord. N. 422») come è scritto. "
    . "Copia codici, descrizioni, numeri e lotti esattamente come sono scritti; quantita è un numero (virgola decimale → punto). «lotto»: lotto, colata o codice punzonato della riga se scritto. "
    . "Se un dato non c'è o non si legge lascia la stringa vuota (o 0): non dedurre e non completare. Non aggiungere righe che non ci sono (trasporto e imballo solo se sono righe del DDT).";
function ric_ia(array $u, array $a): array
{
    $F = db()->query("SELECT nome, file, mime, dimensione FROM allegati WHERE tipo = 'mag_arrivo' AND ref_id = " . (int)$a['id'] . ' ORDER BY ordine, id LIMIT 6')->fetchAll();
    if (!$F) errore('Carica prima la foto o il PDF del DDT.');
    $B = []; $tot = 0;
    foreach ($F as $f) { $p = allegato_file($f['file']); if (!is_file($p)) continue; $tot += filesize($p); if ($tot > 18 * 1024 * 1024) break;
        $m = (string)$f['mime']; $d = base64_encode((string)file_get_contents($p));
        if ($m === 'application/pdf') $B[] = ['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => 'application/pdf', 'data' => $d]];
        elseif (in_array($m, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) $B[] = ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $m, 'data' => $d]]; }
    if (!$B) errore('I file del DDT devono essere PDF o foto (JPG, PNG, WEBP).');
    $B[] = ['type' => 'text', 'text' => 'Leggi questo DDT e rispondi con il JSON richiesto.'];
    $r = ia_chiama($u, (int)$a['azienda_id'], 'ddt_leggi', 'arrivo ' . $a['id'], RIC_IA_SYSTEM, $B, false, 4000);
    $j = ia_json($r['testo']); if (!$j) errore('La risposta dell\'IA non si legge: riprova o compila a mano.');
    $P = ric_ia_proposta((int)$a['azienda_id'], $j) + ['uso' => $r['uso']];
    db()->prepare('UPDATE mag_arrivi SET letto = ?, ia_chiamata_id = ? WHERE id = ?')->execute([json_encode($j, JSON_UNESCAPED_UNICODE), (int)$r['uso']['id'], (int)$a['id']]);
    return $P;
}
/** Dalla lettura dell'IA alle proposte: collegamenti solo se certi (partita IVA, numero d'ordine aperto, codice del fornitore o nostro codice). */
function ric_ia_proposta(int $az, array $j): array
{
    $P = ['letto' => $j, 'avvisi' => []];
    // fornitore: solo se la partita IVA letta è in anagrafica (altrimenti resta il testo letto)
    $pi = preg_replace('/\D/', '', (string)($j['fornitore']['partita_iva'] ?? '')); $P['fornitoreId'] = 0;
    if (strlen($pi) === 11) { $st = db()->prepare("SELECT id FROM fornitori WHERE azienda_id = ? AND (partita_iva = ? OR codice_fiscale = ?) AND attivo = 1 ORDER BY id LIMIT 1"); $st->execute([$az, $pi, $pi]); $P['fornitoreId'] = (int)$st->fetchColumn(); }
    if (!$P['fornitoreId']) $P['avvisi'][] = 'Fornitore letto: «' . trim(($j['fornitore']['ragione_sociale'] ?? '') . ' ' . $pi) . '» — non trovato in anagrafica per partita IVA: sceglilo tu.';
    $P['numero'] = mb_substr(trim((string)($j['numero'] ?? '')), 0, 40); $P['data'] = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($j['data'] ?? '')) ? $j['data'] : '';
    // ordine: numero letto nel riferimento, fra gli ordini aperti del fornitore
    $P['ofId'] = 0; $ro = (string)($j['riferimento_ordine'] ?? '');
    if ($P['fornitoreId'] && preg_match_all('/(\d{1,6})/', $ro, $m)) foreach (ric_of_aperti($az, $P['fornitoreId']) as $o) { $n = (int)substr($o['numero'], strrpos($o['numero'], '/') + 1);
        if (in_array((string)$n, $m[1], true)) { $P['ofId'] = $o['id']; break; } }
    if ($ro !== '' && !$P['ofId']) $P['avvisi'][] = "Riferimento all'ordine letto: «{$ro}» — nessun ordine aperto di questo fornitore con quel numero.";
    if ($ro === '') $P['avvisi'][] = 'Sul DDT non si legge il riferimento al nostro ordine (P05: va sempre riportato).';
    // righe: articolo dal codice del fornitore o dal codice articolo; riga d'ordine dello stesso articolo
    $OR = $P['ofId'] ? ric_of_righe($P['ofId']) : []; $P['righe'] = [];
    foreach ((array)($j['righe'] ?? []) as $x) { if (!is_array($x)) continue;
        $cod = trim((string)($x['codice'] ?? '')); $art = 0;
        if ($cod !== '' && $P['fornitoreId']) { $st = db()->prepare('SELECT af.articolo_id FROM articoli_fornitori af JOIN articoli a ON a.id = af.articolo_id WHERE af.fornitore_id = ? AND af.codice = ? AND a.attivo = 1 LIMIT 2'); $st->execute([$P['fornitoreId'], $cod]); $c = $st->fetchAll(PDO::FETCH_COLUMN); if (count($c) === 1) $art = (int)$c[0]; }
        if (!$art && $cod !== '') { $st = db()->prepare('SELECT id FROM articoli WHERE azienda_id = ? AND codice = ? AND attivo = 1'); $st->execute([$az, $cod]); $art = (int)$st->fetchColumn(); }
        $or = 0; if ($art) foreach ($OR as $o) if ($o['articoloId'] === $art && !$o['chiusa']) { $or = $o['id']; break; }
        $q = is_numeric($x['quantita'] ?? null) ? round((float)$x['quantita'], 3) : null;
        $P['righe'][] = ['articoloId' => $art, 'descrizione' => $art ? '' : mb_substr(trim((string)($x['descrizione'] ?? '')), 0, 255), 'quantita' => $q, 'um' => mb_substr(trim((string)($x['um'] ?? '')), 0, 12), 'ordineRigaId' => $or,
            'lottoCodice' => mb_substr(trim((string)($x['lotto'] ?? '')), 0, 60), 'codiceLetto' => mb_substr($cod, 0, 60), 'letto' => mb_substr(trim($cod . ' ' . ($x['descrizione'] ?? '') . ' · ' . ($x['quantita'] ?? '') . ' ' . ($x['um'] ?? '')), 0, 300), 'note' => ''];
    }
    return $P;
}

/** Nuovo arrivo (gestionale o app). */
function ric_nuovo(int $az, string $chi, string $origine, array $in, ?string $uuid = null): int
{
    if ($uuid) { $st = db()->prepare('SELECT id FROM mag_arrivi WHERE uuid = ?'); $st->execute([$uuid]); if ($x = $st->fetchColumn()) return (int)$x; }
    $lt = ($in['luogoTipo'] ?? '') === 'cantiere' ? 'cantiere' : 'magazzino';
    $mg = (int)($in['magazzinoId'] ?? 0) ?: null; if ($mg && !db()->query("SELECT 1 FROM str_magazzini WHERE id = $mg AND azienda_id = $az")->fetchColumn()) $mg = null;
    $k = (int)($in['cantiereId'] ?? 0) ?: null; if ($k && !db()->query("SELECT 1 FROM cantieri WHERE id = $k AND azienda_id = $az")->fetchColumn()) $k = null;
    $C = [];   // controlli fatti da chi ha ricevuto (app): si ritrovano nel visto con il nome
    foreach (['merce_qta', 'merce_natura'] as $c) if (in_array($in['controlli'][$c] ?? '', ['ok', 'no'], true)) $C[$c] = ['esito' => $in['controlli'][$c], 'nota' => '', 'da' => $chi];
    db()->prepare("INSERT INTO mag_arrivi (azienda_id, luogo_tipo, magazzino_id, cantiere_id, uuid, origine, note, controlli, caricato_il, caricato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)")
        ->execute([$az, $lt, $lt === 'magazzino' ? $mg : null, $lt === 'cantiere' ? $k : null, $uuid, $origine, mb_substr(trim((string)($in['note'] ?? '')), 0, 1000), $C ? json_encode($C, JSON_UNESCAPED_UNICODE) : null, mb_substr($chi, 0, 60)]);
    return (int)db()->lastInsertId();
}
/** Avviso sulle righe di prelievo: articoli arrivati con riserva non ancora chiusa. [articolo_id => testo] */
function ric_riserve_aperte(int $az): array
{
    if (!ric_attivo()) return [];
    $o = []; foreach (db()->query("SELECT r.articolo_id, a.id, a.esito_nota FROM mag_arrivi a JOIN md_righe r ON r.testa_id = a.md_id WHERE a.azienda_id = $az AND a.esito = 'riserva' AND a.riserva_chiusa_il IS NULL AND r.articolo_id IS NOT NULL") as $x)
        $o[(int)$x['articolo_id']] = "Arrivato con riserva (DDT ricevuto n. {$x['id']}): " . mb_substr($x['esito_nota'], 0, 120);
    return $o;
}

function ric_api(string $a): void
{
    $az = AZ();
    switch ($a) {
        case 'ric_elenco':
            $u = str_richiedi(); $g = ric_gestisce($u); $f = (string)($_GET['filtro'] ?? 'aperti');
            $W = ["a.azienda_id = $az"]; if (!$g) $W[] = 'a.caricato_da = ' . db()->quote($u['username']);
            $W[] = match ($f) { 'aperti' => "a.stato IN ('da_registrare', 'vistato')", 'riserve' => "a.esito = 'riserva' AND a.riserva_chiusa_il IS NULL AND a.stato = 'registrato'", 'registrati' => "a.stato IN ('registrato', 'respinto')", 'scartati' => "a.stato = 'scartato'", default => '1' };
            $L = db()->query("SELECT a.*, COALESCE(h.fornitore_id, a.fornitore_id) fid, f.ragione_sociale fn, COALESCE(h.riferimento, a.numero) num, COALESCE(h.data_rif, a.data) dd, m.nome mn, k.codice kc,
                CONCAT(t.codice, ' ', h.anno, '/', h.numero) md, (SELECT COUNT(*) FROM allegati x WHERE x.tipo = 'mag_arrivo' AND x.ref_id = a.id) nf
                FROM mag_arrivi a LEFT JOIN md_teste h ON h.id = a.md_id LEFT JOIN md_tipi t ON t.id = h.tipo_id LEFT JOIN fornitori f ON f.id = COALESCE(h.fornitore_id, a.fornitore_id)
                LEFT JOIN str_magazzini m ON m.id = a.magazzino_id LEFT JOIN cantieri k ON k.id = a.cantiere_id WHERE " . implode(' AND ', $W) . ' ORDER BY a.id DESC LIMIT 500')->fetchAll();
            json_out(['arrivi' => array_map(fn($x) => ['id' => (int)$x['id'], 'stato' => $x['stato'], 'statoNome' => RIC_STATI[$x['stato']] ?? $x['stato'], 'luogo' => $x['luogo_tipo'] === 'cantiere' ? 'Cantiere ' . $x['kc'] : 'Magazzino ' . $x['mn'],
                'fornitore' => (string)$x['fn'], 'numero' => (string)$x['num'], 'data' => $x['dd'], 'md' => (string)$x['md'], 'mdId' => (int)($x['md_id'] ?? 0), 'esito' => $x['esito'], 'riservaAperta' => $x['esito'] === 'riserva' && !$x['riserva_chiusa_il'] ? 1 : 0,
                'caricatoIl' => $x['caricato_il'], 'caricatoDa' => $x['caricato_da'], 'origine' => $x['origine'], 'file' => (int)$x['nf']], $L),
                'gestisce' => $g ? 1 : 0, 'bo' => ric_bo($az) ? 1 : 0, 'esiti' => RIC_ESITI, 'controlli' => RIC_CONTROLLI, 'ambiti' => RIC_AMBITI,
                'magazzini' => db()->query("SELECT id, nome FROM str_magazzini WHERE azienda_id = $az AND attivo = 1 ORDER BY centrale DESC, nome")->fetchAll(),
                'regole' => array_map(fn($r) => ['id' => (int)$r['id'], 'documento' => $r['documento'], 'ambito' => $r['ambito'], 'tipoId' => (int)($r['tipo_id'] ?? 0), 'attivo' => (int)$r['attivo']], db()->query("SELECT * FROM mag_doc_richiesti WHERE azienda_id = $az ORDER BY id")->fetchAll()),
                'tipi' => db()->query("SELECT id, nome FROM articoli_tipi WHERE azienda_id = $az ORDER BY nome")->fetchAll(), 'modificaRegole' => puo($u, 'str_magazzino', 'M') ? 1 : 0]);
        case 'ric_nuovo':
            $u = str_richiedi(); $id = ric_nuovo($az, $u['username'], 'gestionale', input()); registra('ric_nuovo', "arrivo $id"); json_out(['id' => $id]);
        case 'ric_dati':
            $u = str_richiedi(); $x = ric_arrivo($u, (int)($_GET['id'] ?? 0)); if (!$x['hash']) { ric_hash((int)$x['id']); $x = ric_arrivo($u, (int)$x['id']); }
            json_out(['arrivo' => ric_json($u, $x)]);
        case 'ric_cantieri':
            str_richiedi(); $q = '%' . trim((string)($_GET['q'] ?? '')) . '%';
            $st = db()->prepare("SELECT id, codice, descrizione FROM v_cantieri_strade WHERE azienda_id = ? AND attivo = 1 AND (codice LIKE ? OR descrizione LIKE ?) ORDER BY codice LIMIT 30"); $st->execute([$az, $q, $q]);
            json_out(['cantieri' => array_map(fn($k) => ['id' => (int)$k['id'], 'codice' => $k['codice'], 'descrizione' => mb_substr((string)$k['descrizione'], 0, 80)], $st->fetchAll())]);
        case 'ric_of':
            str_richiedi(); $of = (int)($_GET['id'] ?? 0); della_azienda('md_teste', $of, 'Ordine'); json_out(['righe' => ric_of_righe($of)]);
        case 'ric_salva': case 'ric_visto': case 'ric_registra':
            $u = str_richiedi(); $in = input(); $x = ric_arrivo($u, (int)($in['id'] ?? 0));
            if (!in_array($x['stato'], ['da_registrare', 'vistato'], true)) errore('Il DDT è già ' . (RIC_STATI[$x['stato']] ?? $x['stato']) . '.');
            $mod = puo($u, 'str_magazzino', 'M') || ($x['stato'] === 'vistato' && ric_puo($u, 'registra', $az)); if (!$mod) errore('Non hai i permessi per completare il DDT.', 403);
            $pdo = db(); $pdo->beginTransaction(); ric_scrivi($u, $x, $in); ric_hash((int)$x['id']); $x = ric_arrivo($u, (int)$x['id']); $r = [];
            if ($a === 'ric_visto') { if (!ric_bo($az)) errore('Il visto separato non è attivo: registra direttamente.'); if (!ric_puo($u, 'visto', $az)) errore('Il visto lo mette il magazziniere.', 403);
                ric_verifica($x, false); $pdo->prepare("UPDATE mag_arrivi SET stato = 'vistato', visto_il = UTC_TIMESTAMP(), visto_da = ? WHERE id = ?")->execute([$u['username'], $x['id']]); registra('ric_visto', "arrivo {$x['id']}"); }
            if ($a === 'ric_registra') { if (!ric_puo($u, 'registra', $az)) errore(ric_bo($az) ? 'Registra il back office (documenti in modifica).' : 'Registra il magazziniere.', 403);
                if (ric_bo($az) && $x['stato'] !== 'vistato') errore('Prima serve il visto del magazziniere.'); $r = ric_registra($u, $x); }
            $pdo->commit(); json_out(['ok' => true, 'arrivo' => ric_json($u, ric_arrivo($u, (int)$x['id']))] + $r);
        case 'ric_ia':
            $u = str_richiedi('str_magazzino', 'M'); $x = ric_arrivo($u, (int)(input()['id'] ?? 0)); if (!in_array($x['stato'], ['da_registrare', 'vistato'], true)) errore('Il DDT è già registrato.');
            json_out(['proposta' => ric_ia($u, $x)]);
        case 'ric_scarta':
            $u = str_richiedi(); $in = input(); $x = ric_arrivo($u, (int)($in['id'] ?? 0));
            if (!in_array($x['stato'], ['da_registrare', 'vistato'], true) || !(puo($u, 'str_magazzino', 'M') || ($x['caricato_da'] === $u['username'] && $x['stato'] === 'da_registrare'))) errore('Non puoi scartare questo DDT.', 403);
            $m = testo($in['motivo'] ?? '', 500, true, 'Motivo'); db()->prepare("UPDATE mag_arrivi SET stato = 'scartato', note = CONCAT(note, IF(note = '', '', '\n'), ?) WHERE id = ?")->execute(['Scartato da ' . $u['username'] . ": $m", $x['id']]);
            registra('ric_scarta', "arrivo {$x['id']}: $m"); json_out(['ok' => true]);
        case 'ric_riserva_chiudi':
            $u = str_richiedi('acq_ricevimento', 'M'); $in = input(); $x = ric_arrivo($u, (int)($in['id'] ?? 0)); if ($x['esito'] !== 'riserva' || $x['riserva_chiusa_il']) errore('Non c\'è una riserva aperta.');
            if (function_exists('nc_attivo') && nc_attivo() && db()->query('SELECT 1 FROM nc_fornitori WHERE arrivo_id = ' . (int)$x['id'])->fetchColumn()) errore('La riserva si chiude con la sua non conformità.');
            db()->prepare('UPDATE mag_arrivi SET riserva_chiusa_il = UTC_TIMESTAMP(), riserva_chiusa_da = ?, riserva_nota = ? WHERE id = ?')->execute([$u['username'], testo($in['nota'] ?? '', 1000, true, 'Come si è chiusa'), $x['id']]);
            registra('ric_riserva_chiudi', "arrivo {$x['id']}"); json_out(['ok' => true, 'arrivo' => ric_json($u, ric_arrivo($u, (int)$x['id']))]);
        case 'ric_regole_salva':
            $u = str_richiedi('str_magazzino', 'M'); $L = (array)(input()['regole'] ?? []); $pdo = db(); $pdo->beginTransaction(); $tieni = [];
            foreach ($L as $r) { $doc = testo($r['documento'] ?? '', 160, false, 'Documento'); if ($doc === '') continue; $amb = array_key_exists($r['ambito'] ?? '', RIC_AMBITI) ? $r['ambito'] : errore('Ambito non valido.');
                $tp = $amb === 'tipologia' ? ((int)($r['tipoId'] ?? 0) ?: errore("«{$doc}»: scegli la tipologia.")) : null; if ($tp) della_azienda('articoli_tipi', $tp, 'Tipologia');
                $id = (int)($r['id'] ?? 0);
                if ($id) { della_azienda('mag_doc_richiesti', $id, 'Regola'); $pdo->prepare('UPDATE mag_doc_richiesti SET documento = ?, ambito = ?, tipo_id = ?, attivo = ? WHERE id = ?')->execute([$doc, $amb, $tp, empty($r['attivo']) ? 0 : 1, $id]); }
                else { $pdo->prepare('INSERT INTO mag_doc_richiesti (azienda_id, documento, ambito, tipo_id, attivo) VALUES (?, ?, ?, ?, ?)')->execute([$az, $doc, $amb, $tp, empty($r['attivo']) ? 0 : 1]); $id = (int)$pdo->lastInsertId(); }
                $tieni[] = $id; }
            $pdo->exec("UPDATE mag_doc_richiesti SET attivo = 0 WHERE azienda_id = $az" . ($tieni ? ' AND id NOT IN (' . implode(',', $tieni) . ')' : ''));   // tolte: spente (restano nei controlli già fatti)
            $pdo->commit(); registra('ric_regole_salva', count($tieni) . ' regole'); json_out(['ok' => true]);
    }
}
