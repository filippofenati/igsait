<?php
/**
 * Lavori stradali: anagrafica completa di mezzi (con le gru montate, collegate sotto il mezzo) e attrezzature con area principale e aree secondarie,
 * programmazione delle squadre (cantiere, persone, mezzi con chi li guida, ruoli di sicurezza) con i controlli sui documenti,
 * presa in carico del preposto da smartphone, segnalazioni di anomalie dei mezzi e schede «3 minuti» in PDF.
 */
declare(strict_types=1);

const SQ_STATI_RISORSA = ['in_forza' => 'In forza', 'non_in_forza' => 'Non in forza', 'da_dismettere' => 'Da demolire / vendere'];
const SQ_STATI_ANOMALIA = ['aperta' => 'Aperta', 'in_carico' => 'In lavorazione', 'risolta' => 'Risolta'];
const SQ_TURNI = ['diurno' => 'Diurno', 'notturno' => 'Notturno', 'diurno_notturno' => 'Diurno e notturno'];
/** Ruoli di sicurezza della squadra (modificabili): documenti richiesti per codice del tipo. */
const SQ_RUOLI_BASE = [
    ['codice' => 'preposto', 'nome' => 'Preposto', 'tipi' => ['preposto'], 'richiesto' => 1, 'unico' => 1],
    ['codice' => 'primo_soccorso', 'nome' => 'Primo soccorso', 'tipi' => ['primo_soccorso'], 'richiesto' => 1, 'unico' => 0],
    ['codice' => 'antincendio', 'nome' => 'Antincendio', 'tipi' => ['antincendio'], 'richiesto' => 1, 'unico' => 0],
    ['codice' => 'preposto_segnaletica', 'nome' => 'Preposto segnaletica', 'tipi' => ['segnaletica_di_preposto'], 'richiesto' => 1, 'unico' => 1],   // v286
];
/** v286: funzione del mezzo nella squadra: [nome, simbolo]. «attenuatore» chiede il gancio di traino in anagrafica. */
const SQ_FUNZIONI_MEZZO = [
    'protezione' => ['Mezzo di protezione', '🛡'], 'attenuatore' => ['Traino dell\'attenuatore d\'urto', '🛡🔗'], 'segnaletica' => ['Integrativo segnaletica', '⚠'],
    'posa' => ['Posa e rimozione della segnaletica', '🚧'], 'operativo' => ['Operativo (lavorazione)', '🛠'], 'trasporto' => ['Trasporto di persone e materiali', '🚐'],
];

/**
 * Campi dell'anagrafica (colonna => [etichetta, tipo, lunghezza o null, gruppo]); tipo: t testo, n numero, i intero, d data, x testo lungo.
 * Valgono per la scheda, il salvataggio e l'importazione.
 */
const SQ_CAMPI_MEZZO = [
    'marca_modello' => ['Marca / modello', 't', 150, 'Dati tecnici'], 'cespite' => ['Cespite', 't', 30, 'Dati tecnici'], 'matricola_int' => ['Matricola interna', 't', 30, 'Dati tecnici'],
    'allegato' => ['Allegato (MQ)', 't', 255, 'Dati tecnici'], 'uso' => ['Uso', 't', 120, 'Dati tecnici'], 'accessori' => ['Descrizione / accessori', 'x', 4000, 'Dati tecnici'],
    'portata' => ['Portata', 't', 60, 'Dati tecnici'], 'gancio_traino' => ['Gancio di traino (campana)', 'b', null, 'Dati tecnici'], 'massa_rimorchiabile' => ['Massa rimorchiabile (kg, dal libretto)', 'n', null, 'Dati tecnici'], 'posti' => ['Posti', 't', 10, 'Dati tecnici'], 'euro' => ['Classe euro', 't', 10, 'Dati tecnici'], 'anno_imm' => ['Anno di immatricolazione', 'i', null, 'Dati tecnici'],
    'telaio' => ['Telaio', 't', 60, 'Dati tecnici'], 'matricola' => ['Matricola / n° di fabbrica', 't', 60, 'Dati tecnici'], 'immatricolazione' => ['Data di immatricolazione', 'd', null, 'Dati tecnici'],
    'classe' => ['Classe emissioni', 't', 80, 'Dati tecnici'], 'potenza' => ['Potenza', 't', 80, 'Dati tecnici'], 'retrocamere' => ['Retrocamere', 't', 60, 'Dati tecnici'], 'pmv' => ['PMV', 't', 60, 'Dati tecnici'],
    'uso_manut' => ['Uso e manutenzione', 't', 20, 'Dati tecnici'], 'ce' => ['CE', 't', 20, 'Dati tecnici'],
    'portata_max' => ['Portata massima gru (kg)', 't', 20, 'Gru'],
    'albo_rifiuti' => ['Albo rifiuti', 't', 200, 'Scadenze'], 'scad_bollo' => ['Scadenza bollo', 'd', null, 'Scadenze'], 'scad_revisione' => ['Scadenza revisione', 'd', null, 'Scadenze'],
    'scad_assicurazione' => ['Scadenza assicurazione', 'd', null, 'Scadenze'], 'scad_tachigrafo' => ['Scadenza tachigrafo', 'd', null, 'Scadenze'], 'scad_leasing' => ['Scadenza leasing', 'd', null, 'Scadenze'],
    'note_scadenze' => ['Note sulle scadenze', 't', 500, 'Scadenze'],
    'revisione_sospesa' => ['Revisione sospesa (non si revisiona)', 'c', null, 'Scadenze'], 'revisione_sospesa_motivo' => ['Motivo della revisione sospesa', 't', 255, 'Scadenze'],   // v351
    'collegamento' => ['Collegamento (cartella libretti)', 't', 500, 'Utili'], 'ren_noleggi' => ['Iscritto al REN noleggi', 'c', null, 'Utili'], 'valore_stimato' => ['Valore stimato €', 'n', null, 'Utili'],
    'data_acquisto' => ['Data di acquisto', 'd', null, 'Utili'], 'valore_acquisto' => ['Valore di acquisto €', 'n', null, 'Utili'],
    'quota_amm' => ['Quota di ammortamento annua €', 'n', null, 'Utili'], 'valore_comodato' => ['Valore comodato / usufrutto / sublocazione annuo €', 'n', null, 'Utili'],
    'codice_project' => ['Codice Project', 't', 20, 'Project'], 'categoria_project' => ['Categoria Project', 't', 10, 'Project'], 'costo_project' => ['Costo Project', 'n', null, 'Project'],
    'fine_utilizzo_project' => ['Fine utilizzo in Project', 'd', null, 'Project'],
];
const SQ_CAMPI_ATTR = [
    'cespite' => ['Cespite', 't', 30, 'Dati tecnici'], 'accessori' => ['Descrizione / accessori', 'x', 4000, 'Dati tecnici'], 'uso_manut' => ['Uso e manutenzione', 't', 20, 'Dati tecnici'],
    'ce' => ['CE', 't', 20, 'Dati tecnici'], 'data_acquisto' => ['Data di acquisto', 'd', null, 'Dati tecnici'],
    'codice_project' => ['Codice Project', 't', 20, 'Project'], 'categoria_project' => ['Categoria Project', 't', 10, 'Project'], 'costo_project' => ['Costo Project', 'n', null, 'Project'],
    'fine_utilizzo_project' => ['Fine utilizzo in Project', 'd', null, 'Project'],
];
/** Scadenze del mezzo controllate nella programmazione. */
const SQ_SCADENZE = ['scad_bollo' => 'bollo', 'scad_revisione' => 'revisione', 'scad_assicurazione' => 'assicurazione', 'scad_tachigrafo' => 'tachigrafo'];

function sq_tabelle_crea(PDO $pdo, string $T): void
{
    if (!colonna_esiste('mezzi', 'codice_project')) $pdo->exec("ALTER TABLE mezzi ADD codice_project VARCHAR(20) NULL, ADD stato VARCHAR(16) NOT NULL DEFAULT 'in_forza', ADD area_id INT NULL,
      ADD ubicazione VARCHAR(255) NOT NULL DEFAULT '', ADD uso VARCHAR(120) NOT NULL DEFAULT '', ADD marca_modello VARCHAR(150) NOT NULL DEFAULT '', ADD cespite VARCHAR(30) NOT NULL DEFAULT '',
      ADD matricola_int VARCHAR(30) NOT NULL DEFAULT '', ADD allegato VARCHAR(255) NOT NULL DEFAULT '', ADD accessori TEXT NULL, ADD portata VARCHAR(60) NOT NULL DEFAULT '', ADD posti VARCHAR(10) NOT NULL DEFAULT '',
      ADD euro VARCHAR(10) NOT NULL DEFAULT '', ADD anno_imm SMALLINT NULL, ADD retrocamere VARCHAR(60) NOT NULL DEFAULT '', ADD pmv VARCHAR(60) NOT NULL DEFAULT '', ADD albo_rifiuti VARCHAR(200) NOT NULL DEFAULT '',
      ADD scad_bollo DATE NULL, ADD scad_revisione DATE NULL, ADD scad_tachigrafo DATE NULL, ADD scad_leasing DATE NULL, ADD scad_assicurazione DATE NULL, ADD note_scadenze VARCHAR(500) NOT NULL DEFAULT '',
      ADD collegamento VARCHAR(500) NOT NULL DEFAULT '', ADD proprieta VARCHAR(200) NOT NULL DEFAULT '', ADD valore_stimato DECIMAL(12,2) NULL, ADD anno_acquisto SMALLINT NULL, ADD valore_acquisto DECIMAL(12,2) NULL,
      ADD quota_amm DECIMAL(12,2) NULL, ADD valore_comodato DECIMAL(12,2) NULL, ADD telaio VARCHAR(60) NOT NULL DEFAULT '', ADD matricola VARCHAR(60) NOT NULL DEFAULT '', ADD immatricolazione VARCHAR(40) NOT NULL DEFAULT '',
      ADD uso_manut VARCHAR(20) NOT NULL DEFAULT '', ADD ce VARCHAR(20) NOT NULL DEFAULT '', ADD data_acquisto DATE NULL, ADD classe VARCHAR(80) NOT NULL DEFAULT '', ADD potenza VARCHAR(80) NOT NULL DEFAULT '',
      ADD padre_id INT NULL, ADD portata_max VARCHAR(20) NOT NULL DEFAULT '', ADD portate TEXT NULL, ADD costo_project DECIMAL(10,4) NULL, ADD categoria_project VARCHAR(10) NOT NULL DEFAULT '', ADD fine_utilizzo_project DATE NULL,
      ADD KEY k_mz_prj (azienda_id, codice_project), ADD KEY k_mz_targa (targa), ADD CONSTRAINT fk_mz_area FOREIGN KEY (area_id) REFERENCES aree(id) ON DELETE SET NULL,
      ADD CONSTRAINT fk_mz_padre FOREIGN KEY (padre_id) REFERENCES mezzi(id) ON DELETE SET NULL");
    if (!colonna_esiste('attrezzature', 'codice_project')) $pdo->exec("ALTER TABLE attrezzature ADD codice_project VARCHAR(20) NULL, ADD stato VARCHAR(16) NOT NULL DEFAULT 'in_forza', ADD area_id INT NULL,
      ADD ubicazione VARCHAR(255) NOT NULL DEFAULT '', ADD cespite VARCHAR(30) NOT NULL DEFAULT '', ADD accessori TEXT NULL, ADD uso_manut VARCHAR(20) NOT NULL DEFAULT '', ADD ce VARCHAR(20) NOT NULL DEFAULT '',
      ADD data_acquisto DATE NULL, ADD costo_project DECIMAL(10,4) NULL, ADD categoria_project VARCHAR(10) NOT NULL DEFAULT '', ADD fine_utilizzo_project DATE NULL,
      ADD KEY k_at_prj (azienda_id, codice_project), ADD CONSTRAINT fk_at_area FOREIGN KEY (area_id) REFERENCES aree(id) ON DELETE SET NULL");
    // v65: materiale previsto per la squadra → richiesta al magazzino (RdA magazzino) → lista di prelievo → BT
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_prog_materiali (id INT AUTO_INCREMENT PRIMARY KEY, squadra_id INT NOT NULL, articolo_id INT NULL, descrizione VARCHAR(255) NOT NULL DEFAULT '', um VARCHAR(12) NOT NULL DEFAULT '',
      quantita DECIMAL(12,3) NOT NULL, note VARCHAR(255) NOT NULL DEFAULT '', ordine SMALLINT NOT NULL DEFAULT 0, KEY k_pmat (squadra_id),
      CONSTRAINT fk_pmat_s FOREIGN KEY (squadra_id) REFERENCES str_prog_squadre(id) ON DELETE CASCADE, CONSTRAINT fk_pmat_art FOREIGN KEY (articolo_id) REFERENCES articoli(id)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_rmag (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, anno SMALLINT NOT NULL, numero INT NOT NULL, data DATE NOT NULL, squadra_id INT NULL, cantiere_id INT NULL,
      magazzino_id INT NULL, mezzo_id INT NULL, caposquadra_id INT NULL, stato VARCHAR(12) NOT NULL DEFAULT 'richiesta', note TEXT NULL, bt_id INT NULL,
      creato DATETIME NOT NULL, creato_da VARCHAR(60) NOT NULL DEFAULT '', aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '', prelievo_il DATETIME NULL, prelievo_da VARCHAR(60) NOT NULL DEFAULT '',
      UNIQUE KEY uk_rmag (azienda_id, anno, numero), KEY k_rmag (azienda_id, stato, data), CONSTRAINT fk_rmag_az FOREIGN KEY (azienda_id) REFERENCES aziende(id),
      CONSTRAINT fk_rmag_s FOREIGN KEY (squadra_id) REFERENCES str_prog_squadre(id) ON DELETE SET NULL, CONSTRAINT fk_rmag_k FOREIGN KEY (cantiere_id) REFERENCES str_cantieri(id) ON DELETE SET NULL,
      CONSTRAINT fk_rmag_mag FOREIGN KEY (magazzino_id) REFERENCES str_magazzini(id), CONSTRAINT fk_rmag_mz FOREIGN KEY (mezzo_id) REFERENCES mezzi(id) ON DELETE SET NULL,
      CONSTRAINT fk_rmag_cs FOREIGN KEY (caposquadra_id) REFERENCES str_dipendenti(id) ON DELETE SET NULL, CONSTRAINT fk_rmag_bt FOREIGN KEY (bt_id) REFERENCES str_bt(id) ON DELETE SET NULL) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_rmag_righe (id INT AUTO_INCREMENT PRIMARY KEY, rmag_id INT NOT NULL, articolo_id INT NULL, descrizione VARCHAR(255) NOT NULL DEFAULT '', um VARCHAR(12) NOT NULL DEFAULT '',
      quantita DECIMAL(12,3) NOT NULL, qta_prelevata DECIMAL(12,3) NULL, note VARCHAR(255) NOT NULL DEFAULT '', ordine SMALLINT NOT NULL DEFAULT 0, KEY k_rmr (rmag_id),
      CONSTRAINT fk_rmr_r FOREIGN KEY (rmag_id) REFERENCES str_rmag(id) ON DELETE CASCADE, CONSTRAINT fk_rmr_art FOREIGN KEY (articolo_id) REFERENCES articoli(id)) $T");
    // v64: mezzo o attrezzatura collegato al dipendente nel documento prestazione: eredita le sue ore
    if (!colonna_esiste('str_prest_righe', 'ore_da_dip')) $pdo->exec('ALTER TABLE str_prest_righe ADD ore_da_dip TINYINT(1) NOT NULL DEFAULT 0');
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_risorsa_aree (genere ENUM('mezzo','attrezzatura') NOT NULL, ref_id INT NOT NULL, area_id INT NOT NULL, PRIMARY KEY (genere, ref_id, area_id),
      KEY k_ra_area (area_id), CONSTRAINT fk_ra_area FOREIGN KEY (area_id) REFERENCES aree(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_anomalie (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, mezzo_id INT NULL, targa VARCHAR(20) NOT NULL DEFAULT '', descrizione TEXT NOT NULL,
      fermo TINYINT(1) NOT NULL DEFAULT 0, cantiere_id INT NULL, dipendente_id INT NULL, segnalato_da VARCHAR(60) NOT NULL DEFAULT '', creato DATETIME NOT NULL, stato VARCHAR(12) NOT NULL DEFAULT 'aperta',
      gestito_da VARCHAR(60) NOT NULL DEFAULT '', gestito_il DATETIME NULL, note_gestione TEXT NULL, KEY k_an (azienda_id, stato, creato), KEY k_an_mz (mezzo_id),
      CONSTRAINT fk_an_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_an_mz FOREIGN KEY (mezzo_id) REFERENCES mezzi(id) ON DELETE SET NULL,
      CONSTRAINT fk_an_k FOREIGN KEY (cantiere_id) REFERENCES str_cantieri(id) ON DELETE SET NULL, CONSTRAINT fk_an_dip FOREIGN KEY (dipendente_id) REFERENCES str_dipendenti(id) ON DELETE SET NULL) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_prog_squadre (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, data DATE NOT NULL, numero SMALLINT NOT NULL DEFAULT 1, cantiere_id INT NULL,
      area_id INT NULL, descrizione TEXT NULL, turno VARCHAR(20) NOT NULL DEFAULT 'diurno', orario VARCHAR(40) NOT NULL DEFAULT '', note TEXT NULL, stato VARCHAR(12) NOT NULL DEFAULT 'bozza',
      creato DATETIME NOT NULL, creato_da VARCHAR(60) NOT NULL DEFAULT '', aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
      validata_il DATETIME NULL, validata_da VARCHAR(60) NOT NULL DEFAULT '', presa_il DATETIME NULL, presa_da INT NULL, KEY k_ps (azienda_id, data),
      CONSTRAINT fk_ps_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_ps_k FOREIGN KEY (cantiere_id) REFERENCES str_cantieri(id) ON DELETE SET NULL,
      CONSTRAINT fk_ps_area FOREIGN KEY (area_id) REFERENCES aree(id) ON DELETE SET NULL, CONSTRAINT fk_ps_presa FOREIGN KEY (presa_da) REFERENCES str_dipendenti(id) ON DELETE SET NULL) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_prog_membri (id INT AUTO_INCREMENT PRIMARY KEY, squadra_id INT NOT NULL, dipendente_id INT NOT NULL, ruoli VARCHAR(200) NOT NULL DEFAULT '', ordine SMALLINT NOT NULL DEFAULT 0,
      UNIQUE KEY uk_pm (squadra_id, dipendente_id), KEY k_pm_dip (dipendente_id), CONSTRAINT fk_pm_s FOREIGN KEY (squadra_id) REFERENCES str_prog_squadre(id) ON DELETE CASCADE,
      CONSTRAINT fk_pm_dip FOREIGN KEY (dipendente_id) REFERENCES str_dipendenti(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_prog_risorse (id INT AUTO_INCREMENT PRIMARY KEY, squadra_id INT NOT NULL, genere ENUM('mezzo','attrezzatura') NOT NULL, ref_id INT NOT NULL, dipendente_id INT NULL,
      ordine SMALLINT NOT NULL DEFAULT 0, UNIQUE KEY uk_pr (squadra_id, genere, ref_id), KEY k_pr_ref (genere, ref_id), CONSTRAINT fk_sqr_s FOREIGN KEY (squadra_id) REFERENCES str_prog_squadre(id) ON DELETE CASCADE,
      CONSTRAINT fk_sqr_dip FOREIGN KEY (dipendente_id) REFERENCES str_dipendenti(id) ON DELETE SET NULL) $T");
}

/** v286: funzione dei mezzi nella squadra, gancio di traino e massa rimorchiabile in anagrafica, ruolo «preposto segnaletica» anche nei ruoli già personalizzati. */
function sq_177(PDO $pdo): void
{
    if (tabella_esiste('str_prog_risorse') && !colonna_esiste('str_prog_risorse', 'funzione')) $pdo->exec("ALTER TABLE str_prog_risorse ADD funzione VARCHAR(12) NOT NULL DEFAULT '' AFTER dipendente_id");
    if (tabella_esiste('mezzi') && !colonna_esiste('mezzi', 'gancio_traino')) $pdo->exec('ALTER TABLE mezzi ADD gancio_traino TINYINT(1) NULL AFTER portata, ADD massa_rimorchiabile DECIMAL(10,0) NULL AFTER gancio_traino,
        ADD CONSTRAINT ck_b_mezzi_gancio_traino CHECK (gancio_traino IN (0, 1))');
    if (tabella_esiste('str_tipi_lavorazione') && !colonna_esiste('str_tipi_lavorazione', 'urgenza')) $pdo->exec('ALTER TABLE str_tipi_lavorazione ADD urgenza TINYINT NOT NULL DEFAULT 3 AFTER ordine,
        ADD CONSTRAINT ck_stl_urgenza CHECK (urgenza BETWEEN 1 AND 4)');
    $nuovo = SQ_RUOLI_BASE[3];
    foreach ($pdo->query("SELECT chiave, valore FROM impostazioni WHERE chiave LIKE 'str\\_prog\\_ruoli\\_%'")->fetchAll() as $x) {
        $R = json_decode((string)$x['valore'], true); if (!is_array($R) || in_array($nuovo['codice'], array_column($R, 'codice'), true)) continue;
        $R[] = $nuovo; $pdo->prepare('UPDATE impostazioni SET valore = ? WHERE chiave = ?')->execute([json_encode($R, JSON_UNESCAPED_UNICODE), $x['chiave']]);
    }
}

/**
 * v291: limitazioni in vigore alla data (dato sanitario: solo il testo, mai il documento).
 * Vale l'ultima visita medica valida alla data; gli ordini di servizio (ODS) con limitazioni contano se non sono precedenti a quella visita.
 * Ritorna [dipendente => ['testo' => ..., 'fonti' => ['visita del …', 'ODS del …']]].
 */
function sq_limitazioni(array $ids, string $data): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids)))); if (!$ids) return [];
    $V = []; $O = [];
    $st = db()->prepare("SELECT d.dipendente_id, t.speciale, d.data, d.scadenza, d.giudizio, d.limitazioni FROM v_str_dip_doc d JOIN str_doc_tipi t ON t.id = d.tipo_id
        WHERE d.dipendente_id IN (" . implode(',', $ids) . ") AND t.speciale IN ('visita', 'ods') AND (d.data IS NULL OR d.data <= ?) AND (d.scadenza IS NULL OR d.scadenza >= ?)
        AND d.stato NOT IN ('ritirata', 'da convertire', 'da fare', 'sospesa') ORDER BY COALESCE(d.data, '1900-01-01') DESC, d.id DESC");
    $st->execute([$data, $data]);
    foreach ($st as $x) { $i = (int)$x['dipendente_id'];
        if ($x['speciale'] === 'visita') { if (!isset($V[$i])) $V[$i] = $x; }
        else $O[$i][] = $x; }
    $R = [];
    foreach ($ids as $i) {
        $T = []; $F = [];
        if (isset($V[$i]) && trim((string)$V[$i]['limitazioni']) !== '') { $T[] = trim((string)$V[$i]['limitazioni']); $F[] = 'visita' . ($V[$i]['data'] ? ' del ' . sq_dmy($V[$i]['data']) : ''); }
        foreach ($O[$i] ?? [] as $o) { if (trim((string)$o['limitazioni']) === '' || (isset($V[$i]) && $V[$i]['data'] && $o['data'] && $o['data'] < $V[$i]['data'])) continue; $T[] = trim((string)$o['limitazioni']); $F[] = 'ODS' . ($o['data'] ? ' del ' . sq_dmy($o['data']) : ''); }
        if ($T) $R[$i] = ['testo' => implode(' · ', array_unique($T)), 'fonti' => $F];
    }
    return $R;
}
/** v291: riepilogo per il preposto dei compagni di squadra: visita (in vigore, scadenza, giudizio e limitazioni), ODS con limitazioni, formazione e abilitazioni in vigore. Nessun file. */
function sq_compagni(array $membri, int $io, string $data): array
{
    $ids = array_values(array_filter(array_map(fn($m) => (int)$m['dipendenteId'], $membri), fn($i) => $i !== $io)); if (!$ids) return [];
    $LIM = sq_limitazioni($ids, $data); $out = [];
    foreach ($membri as $m) { $i = (int)$m['dipendenteId']; if ($i === $io) continue;
        $D = sq_doc_dip($i, $data); $vis = null; $doc = [];
        foreach ($D as $d) {
            if ((string)$d['speciale'] === 'visita') continue;   // la visita: l'ultima per data (sotto), non quella con la scadenza più lontana
            if (!in_array((string)$d['gruppo'], ['Formazione', 'Abilitazioni', 'Guida', 'Permessi a manovre'], true) || (int)$d['sensibile']) continue;
            $doc[] = ['nome' => $d['tnome'], 'scadenza' => $d['scadenza'], 'inVigore' => !$d['scadenza'] || $d['scadenza'] >= $data];
        }
        $v = db()->prepare("SELECT d.data, d.scadenza, d.giudizio FROM v_str_dip_doc d JOIN str_doc_tipi t ON t.id = d.tipo_id WHERE d.dipendente_id = ? AND t.speciale = 'visita' AND (d.data IS NULL OR d.data <= ?)
            AND d.stato NOT IN ('ritirata', 'da convertire', 'da fare', 'sospesa') ORDER BY COALESCE(d.data, '1900-01-01') DESC, d.id DESC LIMIT 1"); $v->execute([$i, $data]);
        if ($x = $v->fetch()) $vis = ['data' => $x['data'], 'scadenza' => $x['scadenza'], 'inVigore' => !$x['scadenza'] || $x['scadenza'] >= $data, 'giudizio' => (string)($x['giudizio'] ?? '')];
        usort($doc, fn($a, $b) => ($a['inVigore'] <=> $b['inVigore']) ?: strcmp($a['nome'], $b['nome']));
        $out[] = ['dipendenteId' => $i, 'nome' => $m['nome'], 'ruoli' => array_values($m['ruoli']), 'visita' => $vis, 'limitazioni' => $LIM[$i]['testo'] ?? '', 'fonti' => $LIM[$i]['fonti'] ?? [], 'documenti' => $doc];
    }
    return $out;
}

/* v286: urgenza dei rapportini in programmazione: livello del tipo di lavorazione (1 alta … 4 bassa) e fine prevista del cantiere */
function pg_urg_giorni(int $az): int { $g = impostazione("pg_urg_giorni_$az", ''); return $g === '' ? 7 : max(0, min(90, (int)$g)); }
function pg_urg_tipi(int $az): array
{
    if (!tabella_esiste('str_tipi_lavorazione')) return [];
    $c = colonna_esiste('str_tipi_lavorazione', 'urgenza') ? 'urgenza' : '3';
    return array_map(fn($t) => ['id' => (int)$t['id'], 'nome' => $t['nome'], 'urgenza' => (int)$t['u']], db()->query("SELECT id, nome, $c u FROM str_tipi_lavorazione WHERE azienda_id = $az ORDER BY ordine, nome")->fetchAll());
}
function pg_cantiere_json(array $k): array
{
    return ['id' => (int)$k['id'], 'codice' => $k['codice'], 'descrizione' => mb_substr((string)$k['descrizione'], 0, 120), 'odl' => $k['odl'] ?? '', 'tipoId' => (int)($k['tl'] ?? 0),
        'prevInizio' => $k['prev_inizio'] ?? null, 'prevFine' => $k['prev_fine'] ?? null, 'iniziato' => !empty($k['eff_inizio']) ? 1 : 0];
}

/* ================= anagrafica di mezzi e attrezzature ================= */
function sq_campi(string $genere): array { return $genere === 'mezzo' ? SQ_CAMPI_MEZZO : SQ_CAMPI_ATTR; }
/** Valore di un campo dall'input (validato secondo il tipo). */
function sq_valore(array $def, $v)
{
    [$lab, $tp, $len] = $def;
    if ($tp === 'd') return data_iso((string)($v ?? ''), $lab) ?: null;
    if ($tp === 'n') return numero_o_null($v, $lab, 999999999);
    if ($tp === 'c') return in_array(mb_strtolower(trim((string)($v ?? ''))), ['1', 'si', 'sì', 's', 'x', 'true'], true) ? 1 : 0;   // v351: sì / no (senza «non indicato»)
    if ($tp === 'b') { $v = trim((string)($v ?? '')); return $v === '' ? null : (in_array(mb_strtolower($v), ['1', 'si', 'sì', 's', 'x', 'true'], true) ? 1 : 0); }   // v286: sì / no / non indicato
    if ($tp === 'i') { $v = trim((string)($v ?? '')); if ($v === '') return null; if (!preg_match('/^\d{1,4}$/', $v)) errore("$lab: numero non valido."); return (int)$v; }
    return mb_substr(trim((string)($v ?? '')), 0, (int)$len);
}
/** Riga dell'anagrafica per il browser. */
function sq_risorsa_json(array $x, string $genere, array $abil, array $aree): array
{
    $o = ['id' => (int)$x['id'], 'codice' => $x['codice'], 'descrizione' => $x['descrizione'], 'tipo' => $x['tipo'], 'note' => $x['note'] ?? '', 'attivo' => (int)$x['attivo'],
        'stato' => $x['stato'] ?? 'in_forza', 'areaId' => (int)($x['area_id'] ?? 0), 'aree' => $aree, 'ubicazione' => $x['ubicazione'] ?? '',
        'costoOrario' => $x['costo_orario'] === null ? null : (float)$x['costo_orario'], 'abilitazioni' => $abil, 'nUsi' => (int)($x['n'] ?? 0)];
    if ($genere === 'mezzo') $o += ['targa' => $x['targa'] ?? '', 'furgone' => (int)($x['furgone'] ?? 0), 'caposquadraId' => (int)($x['caposquadra_id'] ?? 0), 'padreId' => (int)($x['padre_id'] ?? 0),
        'portate' => json_decode((string)($x['portate'] ?? ''), true) ?: []];
    else $o['matricola'] = $x['matricola'] ?? '';
    $c = [];
    foreach (sq_campi($genere) as $k => [$l, $tp]) { $v = $x[$k] ?? null; $c[$k] = $v === null ? '' : ($tp === 'n' ? (float)$v : (string)$v); }
    $o['campi'] = $c;
    return $o;
}
/** Abilitazioni di base suggerite dal tipo di mezzo (usate solo se il mezzo non ne ha). [codice tipo documento, categoria patente] */
function sq_abilitazioni_da_tipo(string $tipo, bool $gru): array
{
    $t = mb_strtolower($tipo);
    if ($gru) return [['gru_autocarro', '']];
    $R = [];
    if (preg_match('/escavat|pala|terna|minipala|rullo/', $t)) return [['mmt', '']];
    if (str_contains($t, 'carrello elevatore')) return [['carrelli', '']];
    if (str_contains($t, 'ple')) $R[] = ['ple', ''];
    if (preg_match('/trattore stradale/', $t)) $R[] = ['patente', 'CE'];
    elseif (preg_match('/assi|60 - 65|spazzatric|operatrici servizio neve|ple/', $t)) $R[] = ['patente', 'C'];
    elseif (preg_match('/trattrici|operatrici c\/braccio|operatrici combinate/', $t)) { $R[] = ['patente', 'B']; $R[] = ['trattori', '']; }
    elseif (preg_match('/35 ql|uso tecnici|uso direzione|uso speciale/', $t)) $R[] = ['patente', 'B'];
    if (str_contains($t, 'neve')) $R[] = ['spazzaneve', ''];
    return $R;
}
/** Area per nome (divisione Strade): esistente o creata. */
function sq_area(int $az, string $nome, array &$nuove): ?int
{
    $nome = trim($nome); if ($nome === '') return null;
    $div = (int)db()->query("SELECT id FROM divisioni WHERE azienda_id = $az AND codice = 'strade'")->fetchColumn(); if (!$div) return null;
    $st = db()->prepare('SELECT id FROM aree WHERE divisione_id = ? AND UPPER(nome) = UPPER(?)'); $st->execute([$div, $nome]); $id = $st->fetchColumn();
    if ($id) return (int)$id;
    db()->prepare('INSERT INTO aree (nome, divisione_id) VALUES (?, ?)')->execute([mb_substr($nome, 0, 100), $div]); $nuove[] = $nome;
    return (int)db()->lastInsertId();
}
/**
 * Importazione dell'elenco mezzi (dati già interpretati): ['mezzi' => [...campi, 'area', 'gru' => [...]], 'attrezzature' => [...]].
 * Un mezzo esistente si riconosce dal codice Project, dalla targa o dal codice; si completano i campi senza cambiare codice e descrizione già presenti.
 */
function sq_risorse_importa(int $az, array $D, string $chi): array
{
    $pdo = db(); personale_inizializza($az);
    $n = ['mezzi_nuovi' => 0, 'mezzi_aggiornati' => 0, 'gru' => 0, 'attrezzature_nuove' => 0, 'attrezzature_aggiornate' => 0, 'abilitazioni' => 0, 'aree_nuove' => []];
    $tipiDoc = []; foreach ($pdo->query("SELECT id, codice FROM str_doc_tipi WHERE azienda_id = $az") as $t) $tipiDoc[$t['codice']] = (int)$t['id'];
    $pdo->beginTransaction();
    $salva = function (string $genere, array $r, ?int $padre) use ($pdo, $az, $chi, &$n, $tipiDoc): int {
        $t = $genere === 'mezzo' ? 'mezzi' : 'attrezzature';
        $id = 0;
        if (!empty($r['codice_project'])) { $st = $pdo->prepare("SELECT id FROM $t WHERE azienda_id = ? AND (codice_project = ? OR codice = ?) LIMIT 1"); $st->execute([$az, $r['codice_project'], $r['codice_project']]); $id = (int)$st->fetchColumn(); }
        if (!$id && $genere === 'mezzo' && !empty($r['targa'])) { $st = $pdo->prepare("SELECT id FROM mezzi WHERE azienda_id = ? AND REPLACE(REPLACE(UPPER(targa), ' ', ''), '-', '') = ? LIMIT 1"); $st->execute([$az, preg_replace('/[^A-Z0-9]/', '', strtoupper($r['targa']))]); $id = (int)$st->fetchColumn(); }
        if (!$id) { $st = $pdo->prepare("SELECT id FROM $t WHERE azienda_id = ? AND codice = ?"); $st->execute([$az, $r['codice']]); $id = (int)$st->fetchColumn(); }
        $area = sq_area($az, (string)($r['area'] ?? ''), $n['aree_nuove']);
        $c = ['tipo' => mb_substr((string)($r['tipo'] ?? ''), 0, 80), 'stato' => isset(SQ_STATI_RISORSA[$r['stato'] ?? '']) ? $r['stato'] : 'in_forza', 'area_id' => $area,
            'ubicazione' => mb_substr((string)($r['ubicazione'] ?? ''), 0, 255)];
        $c['attivo'] = $c['stato'] === 'in_forza' ? 1 : 0;
        if ($genere === 'mezzo') { $c['targa'] = mb_substr(strtoupper((string)($r['targa'] ?? '')), 0, 20); $c['padre_id'] = $padre; $c['portate'] = isset($r['portate']) ? json_encode($r['portate']) : null; }
        else $c['matricola'] = mb_substr((string)($r['matricola'] ?? ''), 0, 60);
        foreach (sq_campi($genere) as $k => $def) if (array_key_exists($k, $r)) { $v = $r[$k]; $c[$k] = $def[1] === 'd' ? ($v ?: null) : ($def[1] === 'b' ? sq_valore($def, $v) : ($def[1] === 'n' || $def[1] === 'i' ? ($v === '' || $v === null ? null : $v) : mb_substr((string)$v, 0, (int)$def[2]))); }
        if ($genere === 'mezzo' && !empty($c['immatricolazione'])) $c['anno_imm'] = (int)substr((string)$c['immatricolazione'], 0, 4);   // v369
        $note = trim((string)($r['note'] ?? ''));
        if ($id) {
            $c = array_filter($c, fn($v) => $v !== null && $v !== '');   // si completa: i valori vuoti del file non cancellano quelli del programma
            if ($note !== '') $c['note'] = $note;
            $sets = implode(', ', array_map(fn($k) => "$k = ?", array_keys($c)));
            $pdo->prepare("UPDATE $t SET $sets, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?")->execute(array_merge(array_values($c), [$chi, $id]));
            $n[$genere === 'mezzo' ? ($padre ? 'gru' : 'mezzi_aggiornati') : 'attrezzature_aggiornate']++;
        } else {
            $c += ['codice' => mb_substr((string)$r['codice'], 0, 40), 'descrizione' => mb_substr((string)($r['descrizione'] ?: $r['codice']), 0, 200), 'note' => $note];
            $pdo->prepare("INSERT INTO $t (" . implode(', ', array_keys($c)) . ', azienda_id, aggiornato, aggiornato_da) VALUES (' . str_repeat('?, ', count($c)) . '?, UTC_TIMESTAMP(), ?)')->execute(array_merge(array_values($c), [$az, $chi]));
            $id = (int)$pdo->lastInsertId(); anag_div($t, $id, 'strade', $az); $n[$genere === 'mezzo' ? ($padre ? 'gru' : 'mezzi_nuovi') : 'attrezzature_nuove']++;
        }
        // abilitazioni richieste a chi guida/usa il mezzo: suggerite dal tipo se non ce ne sono
        if ($genere === 'mezzo' && !(int)$pdo->query("SELECT COUNT(*) FROM str_risorsa_abilitazioni WHERE genere = 'mezzo' AND ref_id = $id")->fetchColumn())
            foreach (sq_abilitazioni_da_tipo((string)($r['tipo'] ?? ''), (bool)$padre) as [$cod, $cat]) if (isset($tipiDoc[$cod])) {
                $pdo->prepare("INSERT IGNORE INTO str_risorsa_abilitazioni (genere, ref_id, tipo_id, categoria) VALUES ('mezzo', ?, ?, ?)")->execute([$id, $tipiDoc[$cod], $cat]); $n['abilitazioni']++; }
        return $id;
    };
    foreach ((array)($D['mezzi'] ?? []) as $m) { $id = $salva('mezzo', $m, null); if (!empty($m['gru'])) $salva('mezzo', $m['gru'] + ['codice' => $m['gru']['codice'] ?? ('GRU-' . $m['codice'])], $id); }
    foreach ((array)($D['attrezzature'] ?? []) as $a) $salva('attrezzatura', $a, null);
    $pdo->commit();
    $n['aree_nuove'] = array_values(array_unique($n['aree_nuove']));
    return $n;
}
/** Condizione sulle risorse visibili: chi ha un'area vede quelle dell'area (principale o secondaria). Alias x. */
function sq_risorse_filtro(array $u, string $genere): array
{
    if ($u['ruolo'] === 'admin' || $u['area_id'] === null) return ['1=1', []];
    // senza area = di tutti
    return ["(x.area_id = ? OR EXISTS (SELECT 1 FROM str_risorsa_aree ra WHERE ra.genere = '$genere' AND ra.ref_id = x.id AND ra.area_id = ?)
        OR (x.area_id IS NULL AND NOT EXISTS (SELECT 1 FROM str_risorsa_aree rb WHERE rb.genere = '$genere' AND rb.ref_id = x.id)))", [(int)$u['area_id'], (int)$u['area_id']]];
}

/* ================= controlli sui documenti ================= */
function sq_dmy(?string $d): string { return $d ? date('d/m/Y', strtotime($d)) : ''; }
/** Ultimo documento di ogni tipo del dipendente alla data: tipo_id => riga (con nome, codice, gruppo, speciale, sensibile). */
function sq_doc_dip(int $dip, string $data): array
{
    $st = db()->prepare("SELECT d.*, t.nome tnome, t.codice tcodice, t.gruppo, t.speciale, t.sensibile FROM v_str_dip_doc d JOIN str_doc_tipi t ON t.id = d.tipo_id
        WHERE d.dipendente_id = ? AND (d.data IS NULL OR d.data <= ?) AND d.stato NOT IN ('ritirata', 'da convertire', 'da fare', 'sospesa') AND t.attivo = 1 ORDER BY COALESCE(d.scadenza, '9999-12-31'), d.id");
    $st->execute([$dip, $data]); $R = [];
    foreach ($st as $d) $R[(int)$d['tipo_id']] = $d;   // vince il documento con la scadenza più lontana
    return $R;
}
/** Contratto del dipendente alla data (assunzione o ultima variazione). */
function sq_contratto(int $dip, string $data): ?array
{
    $st = db()->prepare("SELECT d.* FROM v_str_dip_doc d JOIN str_doc_tipi t ON t.id = d.tipo_id WHERE d.dipendente_id = ? AND t.speciale IN ('assunzione', 'variazione') AND (d.data IS NULL OR d.data <= ?) ORDER BY COALESCE(d.data, '1900-01-01') DESC, d.id DESC LIMIT 1");
    $st->execute([$dip, $data]); return $st->fetch() ?: null;
}
/** Contratto del cliente del cantiere (per i permessi a manovre) e scadenze BAW di attuativo / accordo quadro. */
function sq_cantiere_info(?int $kid): array
{
    if (!$kid) return ['contratto' => '', 'baw' => null, 'bawMezzi' => null, 'avvisi' => []];
    $k = db()->query("SELECT k.*, a.codice_committente ac, a.baw_cantiere_scad abs, a.baw_mezzi_scad abm, a.baw_cantiere ab, q.codice_committente qc, q.baw_cantiere_scad qbs, q.baw_mezzi_scad qbm, q.baw_cantiere qb
        FROM v_cantieri_strade k LEFT JOIN str_attuativi a ON a.id = k.att_id LEFT JOIN str_accordi_quadro q ON q.id = k.aq_id WHERE k.id = $kid")->fetch();
    if (!$k) return ['contratto' => '', 'baw' => null, 'bawMezzi' => null, 'avvisi' => []];
    return ['contratto' => (string)(($k['ac'] ?? '') ?: ($k['qc'] ?? '') ?: ''), 'baw' => ($k['abs'] ?? null) ?: ($k['qbs'] ?? null), 'bawMezzi' => ($k['abm'] ?? null) ?: ($k['qbm'] ?? null),
        'bawCodice' => (string)(($k['ab'] ?? '') ?: ($k['qb'] ?? '')), 'lat' => $k['latitudine'], 'lon' => $k['longitudine']];
}
/** Ruoli configurati (con gli id dei tipi di documento). */
function sq_ruoli(int $az): array
{
    $R = json_decode(impostazione("str_prog_ruoli_$az", ''), true) ?: SQ_RUOLI_BASE;
    $tipi = []; foreach (db()->query("SELECT id, codice, nome FROM str_doc_tipi WHERE azienda_id = $az") as $t) $tipi[$t['codice']] = ['id' => (int)$t['id'], 'nome' => $t['nome']];
    foreach ($R as &$r) { $r['tipiId'] = []; $r['tipiNome'] = []; foreach ((array)$r['tipi'] as $c) if (isset($tipi[$c])) { $r['tipiId'][] = $tipi[$c]['id']; $r['tipiNome'][] = $tipi[$c]['nome']; } } unset($r);
    return $R;
}
/**
 * Avvisi sulla persona per il giorno e il cantiere: contratto, idoneità, documenti scaduti, formazione di base, permesso a manovre per il contratto del cantiere, ruoli.
 * Ritorna [['livello' => 'errore'|'avviso', 'testo' => ...]]. Non dice nulla del contenuto dei documenti sensibili.
 */
function sq_verifica_dip(array $d, string $data, array $kinfo, array $ruoli, array $ruoliCfg): array
{
    $A = []; $dip = (int)$d['id'];
    $c = sq_contratto($dip, $data);
    // assunzione programmata: va bene dal giorno dell'assunzione (contratto in vigore alla data)
    if ($d['stato'] === 'assunzione_programmata') { if (!$c) $A[] = ['errore', 'assunzione programmata: non ancora assunto in questa data']; }
    elseif ($d['stato'] !== 'in_forza') $A[] = ['errore', $d['stato'] === 'cessato' ? 'dipendente cessato' : 'dipendente non in forza'];
    if (!$c) { if ($d['stato'] !== 'assunzione_programmata') $A[] = ['avviso', 'assunzione non registrata']; }
    elseif ($c['tipo_contratto'] === 'cessazione') $A[] = ['errore', 'rapporto cessato il ' . sq_dmy($c['data'])];
    elseif ($c['scadenza'] && $c['scadenza'] < $data) $A[] = ['errore', 'contratto scaduto il ' . sq_dmy($c['scadenza'])];
    foreach (str_verifica_persona($dip, $data) as $x) $A[] = ['errore', $x];
    $D = sq_doc_dip($dip, $data); $perCod = [];
    foreach ($D as $x) {
        $perCod[$x['tcodice']] = $x;
        if ((int)$x['sensibile'] || in_array($x['speciale'], ['assunzione', 'variazione', 'visita', 'ods', 'cv', 'proposta'], true)) continue;
        if ($x['scadenza'] && $x['scadenza'] < $data) $A[] = [in_array($x['gruppo'], ['Guida', 'Permessi a manovre'], true) ? 'errore' : 'avviso', $x['tnome'] . ' scaduto il ' . sq_dmy($x['scadenza'])];
    }
    if (!isset($perCod['generale_specifica'])) $A[] = ['avviso', 'manca la formazione generale e specifica'];
    elseif (($s = $perCod['generale_specifica']['scadenza']) && $s < $data) {}   // già segnalata
    // permesso a manovre / BAW per il contratto del cantiere
    if ($kinfo['contratto'] !== '') {
        $st = db()->prepare("SELECT d.scadenza, d.contratto_cliente FROM v_str_dip_doc d JOIN str_doc_tipi t ON t.id = d.tipo_id WHERE d.dipendente_id = ? AND t.speciale = 'permesso' AND (d.data IS NULL OR d.data <= ?) AND d.stato NOT IN ('ritirata', 'sospesa')");
        $st->execute([$dip, $data]); $ok = false; $scad = null;
        foreach ($st as $p) { if ($p['contratto_cliente'] !== '' && strcasecmp(trim($p['contratto_cliente']), trim($kinfo['contratto'])) !== 0) continue; if ($p['scadenza'] && $p['scadenza'] < $data) { $scad = $p['scadenza']; continue; } $ok = true; }
        if (!$ok) $A[] = ['errore', $scad ? 'permesso a manovre scaduto il ' . sq_dmy($scad) : 'manca il permesso a manovre per il contratto ' . $kinfo['contratto']];
    }
    // ruoli di sicurezza: attestati validi
    foreach ($ruoli as $rc) {
        $cfg = null; foreach ($ruoliCfg as $r) if ($r['codice'] === $rc) $cfg = $r; if (!$cfg || !$cfg['tipiId']) continue;
        $ok = false; foreach ($cfg['tipiId'] as $tid) if (isset($D[$tid]) && (!$D[$tid]['scadenza'] || $D[$tid]['scadenza'] >= $data)) $ok = true;
        if (!$ok) $A[] = ['errore', $cfg['nome'] . ': manca l\'attestato valido (' . implode(' o ', $cfg['tipiNome']) . ')'];
    }
    return array_map(fn($x) => ['livello' => $x[0], 'testo' => $x[1]], $A);
}
/** Avvisi sul mezzo o l'attrezzatura per il giorno (scadenze, stato, anomalie aperte, abilitazioni di chi lo guida, BAW mezzi). */
function sq_verifica_risorsa(string $genere, array $x, ?int $dip, string $data, array $kinfo): array
{
    $A = [];
    if (($x['stato'] ?? 'in_forza') !== 'in_forza' || !(int)$x['attivo']) $A[] = ['errore', SQ_STATI_RISORSA[$x['stato'] ?? ''] ?? 'non attivo'];
    if ($genere === 'mezzo') {
        foreach (SQ_SCADENZE as $k => $l) if (!empty($x[$k]) && $x[$k] < $data) $A[] = ['errore', "$l scaduto il " . sq_dmy($x[$k])];
        if (!empty($kinfo['bawMezzi']) && $kinfo['bawMezzi'] < $data) $A[] = ['avviso', 'BAW mezzi del contratto scaduto il ' . sq_dmy($kinfo['bawMezzi'])];
    }
    // anomalie aperte del mezzo o dell'attrezzatura (v231 anche delle attrezzature)
    foreach (db()->query("SELECT stato, fermo, descrizione FROM str_anomalie WHERE " . ($genere === 'mezzo' ? 'mezzo_id' : 'attrezzatura_id') . " = {$x['id']} AND stato <> 'risolta' ORDER BY id DESC LIMIT 3") as $an)
        $A[] = [(int)$an['fermo'] ? 'errore' : 'avviso', ((int)$an['fermo'] ? ($genere === 'mezzo' ? 'mezzo fermo: ' : 'attrezzatura ferma: ') : 'anomalia aperta: ') . mb_substr($an['descrizione'], 0, 80)];
    if ($dip) foreach (str_verifica_abilitazioni($dip, $genere, (int)$x['id'], $data) as $p) $A[] = ['errore', 'chi lo usa: ' . $p];
    return array_map(fn($x) => ['livello' => $x[0], 'testo' => $x[1]], $A);
}

/* ================= programmazione delle squadre ================= */
/** Squadre visibili all'utente (alias s): chi ha un'area vede quelle della sua area e quelle che ha creato. */
function sq_prog_filtro(array $u): array
{
    if ($u['ruolo'] === 'admin' || $u['area_id'] === null) return ['1=1', []];
    return ['(s.area_id = ? OR s.creato_da = ?)', [(int)$u['area_id'], $u['username']]];
}
function sq_squadra(array $u, int $id): array
{
    [$w, $p] = sq_prog_filtro($u);
    $st = db()->prepare("SELECT s.* FROM v_str_prog_squadre s WHERE s.id = ? AND s.azienda_id = ? AND $w"); $st->execute(array_merge([$id, AZ()], $p));
    $s = $st->fetch(); if (!$s) errore('Squadra non trovata o non visibile.', 404);
    return $s;
}
/** Dopo una modifica la squadra torna in bozza (va validata di nuovo). */
function sq_toccata(int $id, string $chi): void
{
    prog_scrivi($id, ['stato' => 'bozza', 'validata_il' => null, 'validata_da' => '', 'presa_il' => null, 'presa_da' => null, 'aggiornato' => gmdate('Y-m-d H:i:s'), 'aggiornato_da' => $chi]);   // ogni modifica: di nuovo da validare e da prendere in carico
}
/**
 * Squadre di un giorno con persone, mezzi/attrezzature e avvisi.
 * $ids: limita a queste squadre (null = tutte quelle in $where).
 */
/**
 * Impegni dal calendario (eventi del personale e dei mezzi non annullati) dal giorno $dal al giorno $al:
 * [data => ['d<id>' | 'm<id>' => [testo, ...]]]. Per gli eventi con tipo di documento sensibile, senza il permesso, solo «evento riservato».
 */
function sq_impegni(int $az, string $dal, string $al): array
{
    $u = utente_corrente(); $sens = $u && puo($u, 'str_dip_sensibili'); $I = [];
    $txt = function ($e) use ($sens) { $ora = $e['ora_inizio'] ? substr($e['ora_inizio'], 0, 5) . ($e['ora_fine'] ? '-' . substr($e['ora_fine'], 0, 5) : '') : 'tutto il giorno';
        return ((int)$e['sens'] && !$sens ? 'evento riservato' : $e['titolo']) . ' (' . $ora . ($e['luogo'] && (!(int)$e['sens'] || $sens) ? ', ' . $e['luogo'] : '') . ')'; };
    $q = db()->prepare("SELECT e.id, e.data, e.titolo, e.ora_inizio, e.ora_fine, e.luogo, COALESCE(t.sensibile, 0) sens, p.dipendente_id FROM str_eventi e JOIN str_evento_part p ON p.evento_id = e.id LEFT JOIN str_doc_tipi t ON t.id = e.tipo_id
        WHERE e.azienda_id = ? AND e.data BETWEEN ? AND ? AND e.stato <> 'annullato' AND p.esito <> 'assente'"); $q->execute([$az, $dal, $al]);
    foreach ($q as $e) $I[$e['data']]['d' . $e['dipendente_id']][] = $txt($e);
    if (tabella_esiste('str_evento_mezzi')) { $q = db()->prepare("SELECT e.id, e.data, e.titolo, e.ora_inizio, e.ora_fine, e.luogo, 0 sens, p.mezzo_id FROM str_eventi e JOIN str_evento_mezzi p ON p.evento_id = e.id
        WHERE e.azienda_id = ? AND e.data BETWEEN ? AND ? AND e.stato <> 'annullato' AND p.esito <> 'assente' AND p.mezzo_id IS NOT NULL"); $q->execute([$az, $dal, $al]);
        foreach ($q as $e) $I[$e['data']]['m' . $e['mezzo_id']][] = $txt($e);
        if (colonna_esiste('str_evento_mezzi', 'attrezzatura_id')) { $q = db()->prepare("SELECT e.id, e.data, e.titolo, e.ora_inizio, e.ora_fine, e.luogo, 0 sens, p.attrezzatura_id FROM str_eventi e JOIN str_evento_mezzi p ON p.evento_id = e.id
            WHERE e.azienda_id = ? AND e.data BETWEEN ? AND ? AND e.stato <> 'annullato' AND p.esito <> 'assente' AND p.attrezzatura_id IS NOT NULL"); $q->execute([$az, $dal, $al]);
            foreach ($q as $e) $I[$e['data']]['a' . $e['attrezzatura_id']][] = $txt($e); } }
    return $I;
}
/**
 * v209: chi ha un evento del calendario (corso, visita, revisione…) nei giorni della squadra non si mette nella squadra.
 * $k: 'd' + dipendente, 'm' + mezzo, 'a' + attrezzatura. Restituisce il primo impegno (data e testo) o null.
 */
function sq_impegno(array $s, string $k): ?string
{
    $d = $s['data']; $f = $s['fine_data'] ?? null; $f = $f && $f > $d ? min($f, date('Y-m-d', strtotime("$d +14 days"))) : $d;
    $I = sq_impegni((int)$s['azienda_id'], $d, $f);
    for ($x = $d; $x <= $f; $x = date('Y-m-d', strtotime("$x +1 day"))) if (!empty($I[$x][$k])) return ($x !== $d ? 'il ' . sq_dmy($x) . ': ' : '') . $I[$x][$k][0];
    return null;
}
/** Impegni di una persona ('d') o di un mezzo ('m') nei giorni della squadra (dalla data all'eventuale fine dei lavori, al massimo 14 giorni). */
function sq_impegni_squadra(array $I, array $s, string $k): array
{
    $A = []; $d = $s['data']; $f = $s['fine_data'] ?? null; $f = $f && $f > $d ? min($f, date('Y-m-d', strtotime("$d +14 days"))) : $d;
    for ($x = $d; $x <= $f; $x = date('Y-m-d', strtotime("$x +1 day"))) foreach ($I[$x][$k] ?? [] as $t) $A[] = ['livello' => 'errore', 'testo' => '📅 impegnato nel calendario (da togliere)' . ($x !== $d ? ' il ' . sq_dmy($x) : '') . ': ' . $t];
    return $A;
}
function sq_squadre_json(int $az, string $data, string $where, array $par, bool $avvisi = true): array
{
    $st = db()->prepare("SELECT s.*, k.codice kc, k.descrizione kd, k.codice_committente kcc, k.committente_id kcom, k.tipo_lavorazione_id ktl, o.codice_committente odl, a.nome area, CONCAT(pd.cognome, ' ', pd.nome) presa_nome, ce.codice ce_cod
        FROM v_str_prog_squadre s LEFT JOIN v_cantieri_strade k ON k.id = s.cantiere_id LEFT JOIN str_centri ce ON ce.id = k.centro_id LEFT JOIN str_odl o ON o.id = k.odl_id LEFT JOIN aree a ON a.id = s.area_id LEFT JOIN v_dipendenti_strade pd ON pd.id = s.presa_da
        WHERE s.azienda_id = ? AND s.data = ? AND $where ORDER BY s.numero, s.id");
    $st->execute(array_merge([$az, $data], $par)); $S = $st->fetchAll(); if (!$S) return [];
    $ids = implode(',', array_map(fn($s) => (int)$s['id'], $S));
    $ruoliCfg = sq_ruoli($az);
    // occupazione del giorno (tutte le squadre dell'azienda): persone e mezzi in più squadre
    $occP = []; foreach (db()->query("SELECT m.dipendente_id, m.squadra_id FROM str_prog_membri m JOIN v_str_prog_squadre s ON s.id = m.squadra_id WHERE s.azienda_id = $az AND s.data = '$data'") as $r) $occP[(int)$r['dipendente_id']][] = (int)$r['squadra_id'];
    $occR = []; foreach (db()->query("SELECT r.genere, r.ref_id, r.squadra_id FROM str_prog_risorse r JOIN v_str_prog_squadre s ON s.id = r.squadra_id WHERE s.azienda_id = $az AND s.data = '$data'") as $r) $occR[$r['genere'] . $r['ref_id']][] = (int)$r['squadra_id'];
    $M = []; foreach (db()->query("SELECT m.*, d.cognome, d.nome, d.codice_project, d.stato, d.telefono, d.caposquadra FROM str_prog_membri m JOIN v_dipendenti_strade d ON d.id = m.dipendente_id WHERE m.squadra_id IN ($ids) ORDER BY m.ordine, m.id") as $m) $M[(int)$m['squadra_id']][] = $m;
    $R = []; foreach (db()->query("SELECT r.*, COALESCE(mz.codice, at.codice) codice, COALESCE(mz.descrizione, at.descrizione) descrizione, mz.targa, COALESCE(mz.tipo, at.tipo) tipo, mz.padre_id
        FROM str_prog_risorse r LEFT JOIN mezzi mz ON r.genere = 'mezzo' AND mz.id = r.ref_id LEFT JOIN attrezzature at ON r.genere = 'attrezzatura' AND at.id = r.ref_id WHERE r.squadra_id IN ($ids) ORDER BY r.ordine, r.id") as $r) $R[(int)$r['squadra_id']][] = $r;
    $all = []; foreach (db()->query("SELECT tipo, ref_id, COUNT(*) n FROM allegati WHERE tipo = 'str_prog' AND ref_id IN ($ids) GROUP BY tipo, ref_id") as $a) $all[(int)$a['ref_id']] = (int)$a['n'];
    $OB = ob_squadre(array_map('intval', explode(',', $ids)));   // v241: produzioni attese
    $MAT = []; foreach (db()->query("SELECT p.*, a.codice ac, a.descrizione ad FROM str_prog_materiali p LEFT JOIN articoli a ON a.id = p.articolo_id WHERE p.squadra_id IN ($ids) ORDER BY p.ordine, p.id") as $m)
        $MAT[(int)$m['squadra_id']][] = ['articoloId' => (int)($m['articolo_id'] ?? 0), 'articolo' => $m['ac'] ? $m['ac'] . ' · ' . $m['ad'] : '', 'descrizione' => $m['descrizione'], 'um' => $m['um'], 'quantita' => (float)$m['quantita'], 'note' => $m['note']];
    $SGM = sgm_squadre(array_map('intval', explode(',', $ids)));   // v296: segnaletica dagli schemi
    $RM = []; foreach (db()->query("SELECT h.id, h.squadra_id, h.anno, h.numero, h.stato, (SELECT COUNT(*) FROM md_righe r JOIN md_righe f ON f.origine_riga_id = r.id JOIN md_teste x ON x.id = f.testa_id WHERE r.testa_id = h.id AND x.stato <> 'annullato') nf
        FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id WHERE t.codice = 'RM' AND h.squadra_id IN ($ids) AND h.stato <> 'annullato' ORDER BY h.id") as $r)
        $RM[(int)$r['squadra_id']] = ['id' => (int)$r['id'], 'numero' => 'RM ' . $r['anno'] . '/' . $r['numero'], 'stato' => $r['stato'] === 'confermato' && (int)$r['nf'] ? 'parziale' : $r['stato'], 'statoNome' => (int)$r['nf'] && $r['stato'] === 'confermato' ? 'in prelievo' : mb_strtolower(MD_STATI[$r['stato']])];
    $SG = []; foreach (db()->query("SELECT p.squadra_id, r.id, r.codice, r.descrizione, r.chiuse, r.intervento, d.titolo FROM str_prog_segn p JOIN str_segn_righe r ON r.id = p.riga_id JOIN str_segn_doc d ON d.id = r.doc_id WHERE p.squadra_id IN ($ids) ORDER BY p.ordine, r.ordine") as $g)
        $SG[(int)$g['squadra_id']][] = ['id' => (int)$g['id'], 'codice' => $g['codice'], 'descrizione' => $g['descrizione'], 'documento' => $g['titolo'], 'chiuse' => array_values(array_filter(explode(',', (string)$g['chiuse']))), 'intervento' => (string)$g['intervento']];
    $IMG = sg_immagini(array_merge([], ...array_map(fn($L) => array_column($L, 'id'), array_values($SG))));
    $AGC = []; if (tabella_esiste('str_prog_age')) foreach (db()->query("SELECT squadra_id, quando FROM str_prog_age WHERE squadra_id IN ($ids)") as $x) $AGC[(int)$x['squadra_id']] = $x['quando'];   // v252: lettura dal portale salvata
    $VS = []; if (tabella_esiste('vs_visite')) foreach (db()->query("SELECT squadra_id, COUNT(*) n FROM vs_visite WHERE squadra_id IN ($ids) AND bozza = 0 GROUP BY squadra_id") as $x) $VS[(int)$x['squadra_id']] = (int)$x['n'];
    $maxF = max(array_map(fn($s) => (string)($s['fine_data'] ?? '') ?: $data, $S)); $IMP = sq_impegni($az, $data, min($maxF > $data ? $maxF : $data, date('Y-m-d', strtotime("$data +14 days"))));
    $out = [];
    foreach ($S as $s) {
        $sid = (int)$s['id']; $ki = sq_cantiere_info($s['cantiere_id'] ? (int)$s['cantiere_id'] : null); $avS = [];
        if ($avvisi && $s['cantiere_id'] && !empty($ki['baw']) && $ki['baw'] < $data) $avS[] = ['livello' => 'avviso', 'testo' => 'BAW del cantiere scaduto il ' . sq_dmy($ki['baw'])];
        if (!$s['cantiere_id']) $avS[] = ['livello' => 'avviso', 'testo' => 'cantiere non indicato'];
        $membri = [];
        foreach ($M[$sid] ?? [] as $m) {
            $ruoli = array_values(array_filter(explode(',', $m['ruoli'])));
            $av = $avvisi ? sq_verifica_dip(['id' => $m['dipendente_id'], 'stato' => $m['stato']], $data, $ki, $ruoli, $ruoliCfg) : [];
            if (count($occP[(int)$m['dipendente_id']] ?? []) > 1) $av[] = ['livello' => 'avviso', 'testo' => 'programmato anche in un\'altra squadra'];
            if ($avvisi) $av = array_merge($av, sq_impegni_squadra($IMP, $s, 'd' . $m['dipendente_id']));
            $membri[] = ['dipendenteId' => (int)$m['dipendente_id'], 'nome' => trim($m['cognome'] . ' ' . $m['nome']), 'matricola' => $m['codice_project'] ?? '', 'telefono' => $m['telefono'] ?? '', 'ruoli' => $ruoli, 'avvisi' => $av];
        }
        $ris = [];
        foreach ($R[$sid] ?? [] as $r) {
            $x = $r['genere'] === 'mezzo' ? db()->query('SELECT * FROM mezzi WHERE id = ' . (int)$r['ref_id'])->fetch() : db()->query('SELECT * FROM attrezzature WHERE id = ' . (int)$r['ref_id'])->fetch();
            $av = $avvisi && $x ? sq_verifica_risorsa($r['genere'], $x, $r['dipendente_id'] ? (int)$r['dipendente_id'] : null, $data, $ki) : [];
            if ($r['dipendente_id'] && !in_array((int)$r['dipendente_id'], array_map(fn($m) => (int)$m['dipendente_id'], $M[$sid] ?? []), true)) $av[] = ['livello' => 'avviso', 'testo' => 'chi lo guida non è nella squadra'];
            if (count($occR[$r['genere'] . $r['ref_id']] ?? []) > 1) $av[] = ['livello' => 'avviso', 'testo' => 'programmato anche in un\'altra squadra'];
            if ($avvisi) $av = array_merge($av, sq_impegni_squadra($IMP, $s, ($r['genere'] === 'mezzo' ? 'm' : 'a') . $r['ref_id']));
            if ($avvisi && $r['genere'] === 'mezzo' && !$r['dipendente_id'] && !$r['padre_id']) $av[] = ['livello' => 'avviso', 'testo' => 'manca chi lo guida'];
            $fz = (string)($r['funzione'] ?? '');   // v286: funzione del mezzo nella squadra
            if ($avvisi && $fz === 'attenuatore' && $x && (int)($x['gancio_traino'] ?? 0) !== 1) $av[] = ['livello' => 'avviso', 'testo' => ($x['gancio_traino'] === null ? 'gancio di traino non indicato in anagrafica' : 'senza gancio di traino in anagrafica') . ': può trainare l\'attenuatore?'];
            $gps = $r['genere'] === 'mezzo' ? sq_gps_mezzo($s, (int)$r['ref_id'], $r['dipendente_id'] ? (int)$r['dipendente_id'] : null, $av) : null;
            $ris[] = ['id' => (int)$r['id'], 'genere' => $r['genere'], 'refId' => (int)$r['ref_id'], 'codice' => $r['codice'] ?? '', 'descrizione' => $r['descrizione'] ?? '', 'targa' => $r['targa'] ?? '', 'tipo' => $r['tipo'] ?? '',
                'dipendenteId' => (int)($r['dipendente_id'] ?? 0), 'avvisi' => $av, 'gps' => $gps, 'funzione' => $fz,
                'portata' => $r['genere'] === 'mezzo' && $x ? (string)($x['portata'] ?? '') : '', 'gancio' => $r['genere'] === 'mezzo' && $x && $x['gancio_traino'] !== null ? (int)$x['gancio_traino'] : null,
                'massaRim' => $r['genere'] === 'mezzo' && $x && $x['massa_rimorchiabile'] !== null ? (float)$x['massa_rimorchiabile'] : null];
        }
        // ruoli richiesti mancanti
        foreach ($ruoliCfg as $rc) {
            $n = count(array_filter($membri, fn($m) => in_array($rc['codice'], $m['ruoli'], true)));
            if ($rc['richiesto'] && !$n && $membri) $avS[] = ['livello' => in_array($rc['codice'], ['preposto', 'preposto_segnaletica'], true) ? 'errore' : 'avviso', 'testo' => 'manca: ' . mb_strtolower($rc['nome'])];   // v287: anche il preposto segnaletica blocca la validazione
            if (!empty($rc['unico']) && $n > 1) $avS[] = ['livello' => 'avviso', 'testo' => 'più di un ' . mb_strtolower($rc['nome'])];
        }
        $out[] = ['id' => $sid, 'data' => $s['data'], 'numero' => (int)$s['numero'], 'documento' => isset($s['doc_numero']) ? 'PRG ' . $s['doc_anno'] . '/' . $s['doc_numero'] : '', 'cantiereId' => (int)($s['cantiere_id'] ?? 0), 'cantiere' => $s['cantiere_id'] ? ['codice' => $s['kc'], 'descrizione' => $s['kd'], 'committenteId' => (int)$s['kcom'], 'tipoLavorazioneId' => (int)($s['ktl'] ?? 0), 'odl' => $s['odl'] ?: $s['kcc'], 'lat' => $ki['lat'] ?? null, 'lon' => $ki['lon'] ?? null] : null,
            'areaId' => (int)($s['area_id'] ?? 0), 'area' => $s['area'] ?? '', 'descrizione' => $s['descrizione'] ?? '', 'turno' => $s['turno'], 'orario' => $s['orario'], 'note' => $s['note'] ?? '', 'stato' => $s['stato'],
            'creatoDa' => $s['creato_da'], 'validataIl' => $s['validata_il'], 'validataDa' => $s['validata_da'], 'presaIl' => $s['presa_il'], 'presaDa' => $s['presa_nome'] ?? '',
            'inizioData' => $s['inizio_data'] ?? '', 'inizioOra' => isset($s['inizio_ora']) ? substr((string)$s['inizio_ora'], 0, 5) : '',
            'fineData' => $s['fine_data'] ?? '', 'fineOra' => isset($s['fine_ora']) ? substr((string)$s['fine_ora'], 0, 5) : '',
            'geo' => sg_geo_json($s) + ['lat' => $s['latitudine'] === null ? null : (float)$s['latitudine'], 'lon' => $s['longitudine'] === null ? null : (float)$s['longitudine']],
            'verificaIl' => $s['verifica_il'] ?? null, 'verifica' => $s['verifica'] ? json_decode($s['verifica'], true) : null,
            'pos' => sq_posizionamento_json($s), 'agePortale' => $s['cantiere_id'] && function_exists('comm_age') ? comm_age((int)$s['kcom']) : false, 'ageCopia' => $AGC[$sid] ?? null, 'cartelli' => !empty($s['cartelli']) ? json_decode($s['cartelli'], true) : null,
            'misure' => sg_misure(['data' => $s['data'], 'inizioData' => $s['inizio_data'] ?? null, 'fineData' => $s['fine_data'] ?? null, 'inizioOra' => isset($s['inizio_ora']) ? substr((string)$s['inizio_ora'], 0, 5) : '', 'fineOra' => isset($s['fine_ora']) ? substr((string)$s['fine_ora'], 0, 5) : ''], $SG[$sid] ?? []),
            'siv' => (string)($s['siv'] ?? ''), 'sivRichiestaIl' => $s['siv_richiesta_il'] ?? null, 'sivRichiestaDa' => $s['siv_richiesta_da'] ?? '', 'provIl' => $s['prov_il'] ?? null, 'provDa' => $s['prov_da'] ?? '',
            'centro' => (string)($s['ce_cod'] ?? ''), 'senzaSiv' => (int)($s['senza_siv'] ?? 0),   // v291
            'visite' => $VS[$sid] ?? 0, 'segnaletica' => array_map(fn($g) => $g + ['immagine' => $IMG[$g['id']] ?? 0], $SG[$sid] ?? []),
            'membri' => $membri, 'risorse' => $ris, 'avvisi' => $avS, 'nAllegati' => $all[$sid] ?? 0, 'materiali' => $MAT[$sid] ?? [], 'segnMat' => $SGM[$sid] ?? [], 'obiettivi' => $OB[$sid] ?? ['voci' => [], 'motivo' => '', 'okIl' => null, 'okDa' => ''], 'rmag' => $RM[$sid] ?? null,
            'nErrori' => count(array_filter(array_merge($avS, ...array_map(fn($m) => $m['avvisi'], $membri), ...array_map(fn($r) => $r['avvisi'], $ris)), fn($a) => $a['livello'] === 'errore'))];
    }
    return $out;
}
/** Dipendente collegato all'utente (azienda corrente). */
function sq_mio_dip(array $u): ?array
{
    $st = db()->prepare('SELECT * FROM v_dipendenti_strade WHERE utente_id = ? AND azienda_id = ? LIMIT 1'); $st->execute([(int)$u['id'], AZ()]);
    return $st->fetch() ?: null;
}
/** Cantieri della programmazione validata di oggi per il dipendente (vuoto = nessuna programmazione: scelta libera). */
function sq_cantieri_programmati(int $dip, string $data): array
{
    $st = db()->prepare("SELECT DISTINCT k.id, k.codice, k.descrizione FROM str_prog_membri m JOIN v_str_prog_squadre s ON s.id = m.squadra_id JOIN v_cantieri_strade k ON k.id = s.cantiere_id
        WHERE m.dipendente_id = ? AND s.data = ? AND s.stato IN ('validata', 'presa') ORDER BY k.codice");
    $st->execute([$dip, $data]);
    return array_map(fn($k) => ['id' => (int)$k['id'], 'codice' => $k['codice'], 'descrizione' => mb_substr($k['descrizione'], 0, 80)], $st->fetchAll());
}
/** Il preposto (o un membro) vede i documenti dei colleghi di squadra: verifica che il dipendente sia nella stessa squadra di oggi o di ieri. */
function sq_vede_collega(array $u, int $dip): bool
{
    $io = sq_mio_dip($u); if (!$io) return false;
    $st = db()->prepare("SELECT 1 FROM str_prog_membri a JOIN v_str_prog_squadre s ON s.id = a.squadra_id JOIN str_prog_membri b ON b.squadra_id = s.id
        WHERE a.dipendente_id = ? AND FIND_IN_SET('preposto', a.ruoli) > 0 AND b.dipendente_id = ? AND s.stato IN ('validata', 'presa') AND s.data BETWEEN ? AND ? LIMIT 1");
    $o = pr_oggi(); $st->execute([(int)$io['id'], $dip, date('Y-m-d', strtotime("$o -1 day")), date('Y-m-d', strtotime("$o +1 day"))]);
    return (bool)$st->fetch();
}
function sq_membro_squadra(array $u, int $sid): bool
{
    $io = sq_mio_dip($u); if (!$io) return false;
    return (bool)db()->query('SELECT 1 FROM str_prog_membri WHERE squadra_id = ' . $sid . ' AND dipendente_id = ' . (int)$io['id'])->fetchColumn();
}
/** Documenti dei membri di una squadra visibili al preposto (abilitazioni, formazione, guida, permessi, ordine di servizio), senza dati sensibili. */
function sq_documenti_squadra(int $sid, string $data): array
{
    $out = [];
    foreach (db()->query("SELECT d.id, d.cognome, d.nome FROM str_prog_membri m JOIN v_dipendenti_strade d ON d.id = m.dipendente_id WHERE m.squadra_id = $sid ORDER BY m.ordine, m.id") as $p) {
        $D = [];
        foreach (sq_doc_dip((int)$p['id'], $data) as $x) {
            if ((int)$x['sensibile'] || !(in_array($x['gruppo'], ['Formazione', 'Abilitazioni', 'Guida', 'Permessi a manovre'], true) || $x['speciale'] === 'ods')) continue;
            $all = db()->query("SELECT id, nome FROM allegati WHERE tipo = 'str_dipdoc' AND ref_id = " . (int)$x['id'] . ' ORDER BY id DESC')->fetchAll();
            $D[] = ['tipo' => $x['tnome'], 'gruppo' => $x['speciale'] === 'ods' ? 'Ordine di servizio' : $x['gruppo'], 'data' => $x['data'], 'scadenza' => $x['scadenza'], 'scaduto' => $x['scadenza'] && $x['scadenza'] < $data,
                'categorie' => $x['speciale'] === 'patente' ? implode(', ', array_map(fn($c) => $c['cat'] ?? '', json_decode((string)$x['categorie'], true) ?: [])) : '',
                'limitazioni' => $x['speciale'] === 'ods' ? (string)($x['limitazioni'] ?? '') : '', 'allegati' => array_map(fn($a) => ['id' => (int)$a['id'], 'nome' => $a['nome']], $all)];
        }
        $out[] = ['dipendenteId' => (int)$p['id'], 'nome' => trim($p['cognome'] . ' ' . $p['nome']), 'documenti' => $D];
    }
    return $out;
}

/* ================= schede di sicurezza: ricostruzione grafica in PDF ================= */
function sic_scheda_dati(int $id, int $az): array
{
    $x = db()->query("SELECT s.*, CONCAT(d.cognome, ' ', d.nome) dn, k.codice kc, k.descrizione kd, p.anno pa, p.numero pn FROM str_sic_schede s JOIN v_dipendenti_strade d ON d.id = s.dipendente_id
        LEFT JOIN v_cantieri_strade k ON k.id = s.cantiere_id LEFT JOIN v_str_prestazioni p ON p.id = s.prestazione_id WHERE s.id = $id AND s.azienda_id = $az")->fetch();
    if (!$x) errore('Scheda non trovata.', 404);
    $R = []; foreach (db()->query("SELECT * FROM str_sic_risposte WHERE scheda_id = $id ORDER BY id") as $r) $R[$r['codice']] = $r;
    return [$x, $R];
}
/** PDF di una o più schede (stesso giorno e caposquadra: 3 minuti + checklist + 3ª fase) che riproduce l'impaginazione dei moduli cartacei. */
function sic_pdf(array $ids, int $az): string
{
    require_once __DIR__ . '/pdf.php'; $P = new PdfSemplice(); $P->m = 28; $P->piede = nome_azienda($az) . ' · schede di sicurezza del caposquadra';
    $BLU = [18, 52, 120]; $ARA = [240, 120, 30]; $AZZ = [218, 228, 244]; $GR = [90, 100, 110]; $W = PdfSemplice::W - 56; $x0 = 28;
    $cella = function (float $x, float $y, float $w, float $h, string $et, string $val, ?array $fill = null) use ($P, $GR) {
        $P->rett($x, $y, $w, $h, $fill, [200, 160, 120], 0.6); $P->testo($x + 3, $y + 2, $et, 6.5, true, $GR);
        $ll = $P->aCapo($val, $w - 6, 8.5); foreach (array_slice($ll, 0, max(1, (int)(($h - 10) / 10))) as $i => $l) $P->testo($x + 3, $y + 11 + $i * 10, $l, 8.5, false, [20, 30, 40]);
    };
    $segno = function (float $cx, float $cy, bool $pieno, array $col) use ($P) { $P->cerchio($cx, $cy, 5, $pieno ? $col : [255, 255, 255], [40, 70, 120], 0.8); if ($pieno) $P->cerchio($cx, $cy, 2, [255, 255, 255], null); };
    foreach ($ids as $id) {
        [$x, $R] = sic_scheda_dati((int)$id, $az); $M = sic_moduli()[$x['modulo']] ?? null; if (!$M) continue;
        $I = fn($c) => (string)($R["i_$c"]['testo'] ?? ''); $V = fn($c) => (string)($R[$c]['valore'] ?? ''); $N = fn($c) => (string)($R[$c]['testo'] ?? '');
        $data = date('d/m/Y', strtotime($x['data'])); $ora = substr($x['ora'], 0, 5); $cant = trim(($x['kc'] ?? '') . ' ' . ($x['kd'] ?? ''));
        $P->nuovaPagina();
        if ($x['modulo'] === '3minuti') {
            // testata
            $P->testo($x0, 30, '3', 34, true, $ARA); $P->testo($x0 + 24, 30, 'minuti', 22, true, $ARA); $P->testo($x0 + 24, 54, 'per la sicurezza', 11, true, $ARA);
            $P->testo($x0 + 250, 40, nome_azienda($az), 12, true, $BLU, 'R', $W - 250);
            $y = 78; $P->linea($x0, $y, $x0 + $W, $y, $ARA, 1.2); $y += 4;
            $cella($x0, $y, 120, 30, 'Gruppo / appaltatore', $I('gruppo')); $cella($x0 + 120, $y, 150, 30, 'Nome società', $I('societa')); $cella($x0 + 270, $y, 140, 30, 'Luogo (km o area di cantiere)', $I('luogo') ?: $cant);
            $cella($x0 + 410, $y, 70, 30, 'Data', $data); $cella($x0 + 480, $y, $W - 480, 30, 'Ora', $ora); $y += 30;
            $cella($x0, $y, 170, 30, 'Impresa affidataria', $I('affidataria')); $cella($x0 + 170, $y, 170, 30, 'Impresa esecutrice', $I('esecutrice')); $cella($x0 + 340, $y, $W - 340, 30, 'Lavorazione', $I('lavorazione')); $y += 30;
            $cella($x0, $y, 170, 30, 'Compilato da (ruolo)', $I('ruolo')); $cella($x0 + 170, $y, 200, 30, 'Nome e cognome', $x['dn']); $cella($x0 + 370, $y, $W - 370, 30, 'Firma', $x['firma']); $y += 40;
            $P->testo($x0 + 20, $y, 'ARGOMENTO', 7, true, $GR); $P->testo($x0 + 300, $y, 'FATTO', 7, true, $GR); $P->testo($x0 + 360, $y, 'NOTE', 7, true, $GR); $y += 12;
            $sz = $M['sezioni'][0]; $n = 0;
            foreach ($sz['domande'] as $c => $q) {
                $n++; $ll = $P->aCapo($q, 250, 8); $h = max(34, count($ll) * 10 + 10);
                $P->rett($x0, $y, $W, $h, $AZZ); $P->testo($x0 + 4, $y + 6, (string)$n, 16, true, $ARA);
                foreach ($ll as $i => $l) $P->testo($x0 + 22, $y + 6 + $i * 10, $l, 8, false, $BLU);
                $segno($x0 + 312, $y + $h / 2, $V($c) === 'fatto', $BLU);
                $P->rett($x0 + 335, $y + 3, $W - 338, $h - 6, [255, 255, 255]);
                foreach (array_slice($P->aCapo($N($c), $W - 345, 7.5), 0, 4) as $i => $l) $P->testo($x0 + 339, $y + 6 + $i * 9, $l, 7.5);
                $y += $h + 4;
            }
            $app = (string)($R['t_appunti']['testo'] ?? ''); $ll = $P->aCapo($app, $W - 200, 8); $h = max(40, count($ll) * 10 + 12);
            $P->rett($x0, $y, $W, $h, $AZZ); $P->testo($x0 + 6, $y + 5, '> Spazio per gli appunti della squadra', 8, true, $ARA);
            $P->testo($x0 + 6, $y + 16, 'Punti di attenzione, segnalazioni o proposte', 7, false, $BLU); $P->testo($x0 + 6, $y + 25, 'da condividere con il responsabile', 7, false, $BLU);
            $P->rett($x0 + 190, $y + 3, $W - 193, $h - 6, [255, 255, 255]); foreach ($ll as $i => $l) $P->testo($x0 + 194, $y + 7 + $i * 10, $l, 8);
            $y += $h + 10;
            // controllo gestione rischi su due colonne
            $sz = $M['sezioni'][1]; $D = $sz['domande']; $keys = array_keys($D); $met = (int)ceil(count($keys) / 2); $cw = ($W - 10) / 2;
            foreach ([0, 1] as $col) { $xc = $x0 + $col * ($cw + 10); $P->testo($xc + 4, $y, 'CONTROLLO GESTIONE RISCHI', 6.5, true, $GR); $P->testo($xc + $cw - 78, $y - 4, 'NON', 6, true, $GR); $P->testo($xc + $cw - 82, $y + 3, 'PRESENTE', 6, true, $GR); $P->testo($xc + $cw - 40, $y - 4, 'PRESENTE', 6, true, $GR); $P->testo($xc + $cw - 40, $y + 3, 'E GESTITO', 6, true, $GR); }
            $y += 14; $y0 = $y;
            foreach ([0, 1] as $col) {
                $y = $y0; $xc = $x0 + $col * ($cw + 10);
                foreach (array_slice($keys, $col * $met, $met) as $c) {
                    $ll = $P->aCapo($D[$c] . ($c === 'r16' && $N($c) !== '' ? ': ' . $N($c) : ''), $cw - 105, 7.5); $h = max(26, count($ll) * 9 + 8);
                    $P->rett($xc, $y, $cw, $h, $AZZ); foreach ($ll as $i => $l) $P->testo($xc + 6, $y + 5 + $i * 9, $l, 7.5, false, $BLU);
                    $segno($xc + $cw - 66, $y + $h / 2, $V($c) === 'np', $BLU); $segno($xc + $cw - 26, $y + $h / 2, $V($c) === 'pg', $BLU);
                    $y += $h + 3;
                }
            }
            $y = max($y, $y0) + 6;
            $P->rett($x0 + $W - 250, $y, 250, 34, $BLU); $P->cerchio($x0 + $W - 232, $y + 17, 9, [255, 255, 255], null);
            $P->testo($x0 + $W - 216, $y + 6, 'Ok, fatto tutto!', 11, true, [255, 160, 60]); $P->testo($x0 + $W - 216, $y + 20, 'Ora puoi procedere con le attività.', 8, true, [255, 255, 255]);
            $P->testo($x0, $y + 40, '*attivate tutte le misure di sicurezza', 6.5, false, $GR, 'R', $W);
        } else {
            // checklist (1ª e 2ª fase) o 3ª fase
            $ROS = [228, 30, 30]; $CEL = [0, 160, 220]; $VER = [0, 170, 80]; $GRIG = [215, 218, 222];
            $P->testo($x0, 34, nome_azienda($az), 14, true, $CEL); $P->linea($x0 + 60, 64, $x0 + $W - 40, 64, [40, 40, 40], 0.8); $y = 74;
            if ($x['modulo'] === 'checklist') {
                $row = function (array $c) use ($P, &$y, $x0, $GRIG) { $xx = $x0; foreach ($c as [$t, $w, $grigio]) { $P->rett($xx, $y, $w, 16, $grigio ? $GRIG : null, [40, 40, 40], 0.5); $P->testo($xx + 3, $y + 4, $t, 8, false); $xx += $w; } $y += 16; };
                [$cg, $nm] = array_pad(explode(' ', $x['dn'], 2), 2, '');
                $row([['Nome', 36, false], [$nm, 80, true], ['Cognome', 48, false], [$cg, 84, true], ['Impresa', 42, false], [$I('impresa'), 80, true], ['Ruolo', 32, false], [$I('ruolo'), $W - 402, true]]);
                $row([['Descrizione attività', 150, false], [$I('attivita') ?: $cant, $W - 150, true]]);
                $row([['Durata prevista del cantiere', 150, false], [$I('durata'), 160, true], ['Schema disciplinare', 95, false], [$I('schema'), $W - 405, true]]);
                $y += 10;
            }
            $fase = '';
            foreach ($M['sezioni'] as $sz) {
                $tit = $sz['titolo']; $f = preg_match('/^(\d)ª fase/u', $tit, $mm) ? $mm[1] : ($x['modulo'] === 'checklist3' ? '3' : '');
                $sub = preg_replace('/^\dª fase – (Preparazione all\'attività: |Prima di chiamare la sala radio: )?/u', '', $tit);
                $sub = mb_strtoupper(mb_substr($sub, 0, 1)) . mb_substr($sub, 1);
                if ($f !== $fase) {
                    if ($fase !== '' && $x['modulo'] === 'checklist') { $P->rett($x0, $y, 70, 16, null, [40, 40, 40]); $P->testo($x0 + 3, $y + 4, 'Commenti:', 8); $P->rett($x0 + 70, $y, $W - 70, 16, $GRIG, [40, 40, 40]); $y += 26; }
                    $fase = $f; $P->spazio(40); if ($P->y > $y) $y = $P->y;
                    $tf = ['1' => '1 FASE – PREPARAZIONE ALL\'ATTIVITÀ', '2' => '2 FASE – Prima di chiamare la sala radio', '3' => '3 FASE – Chiudiamo il cerchio – Analizziamo le attività anche quando vanno bene'][$f] ?? $tit;
                    $P->rett($x0, $y, $W, 14, $ROS); $P->testo($x0, $y + 3, $tf, 8.5, true, [255, 255, 255], 'C', $W); $y += 14;
                }
                $ris = array_keys($sz['risposte']); $cw = 22; $wq = $W - $cw * count($ris);
                if ($x['modulo'] !== 'checklist3') { $P->rett($x0, $y, $W, 13, $CEL); $P->testo($x0 + 6, $y + 3, $sub, 8.5, true, [255, 255, 255]); }
                else $P->rett($x0, $y, $W, 4, $CEL);
                foreach ($ris as $i => $rv) { $P->rett($x0 + $wq + $i * $cw, $y, $cw, 13, [255, 255, 255], [40, 40, 40]); $P->testo($x0 + $wq + $i * $cw, $y + 4, strtoupper($rv), 6, true, [40, 40, 40], 'C', $cw); }
                $y += 13;
                foreach ($sz['domande'] as $c => $q) {
                    $ll = $P->aCapo($q, $wq - 8, 8); $h = count($ll) * 10 + 4;
                    if ($y + $h > PdfSemplice::H - 60) { $P->nuovaPagina(); $y = 40; }
                    $P->rett($x0, $y, $wq, $h, null, [40, 40, 40], 0.5); foreach ($ll as $i => $l) $P->testo($x0 + 3, $y + 3 + $i * 10, $l, 8);
                    foreach ($ris as $i => $rv) { $P->rett($x0 + $wq + $i * $cw, $y, $cw, $h, $V($c) === $rv ? ($rv === 'no' ? [255, 210, 210] : [210, 240, 220]) : null, [40, 40, 40], 0.5); if ($V($c) === $rv) $P->testo($x0 + $wq + $i * $cw, $y + $h / 2 - 5, 'X', 10, true, $rv === 'no' ? $ROS : [20, 100, 50], 'C', $cw); }
                    $y += $h;
                }
            }
            foreach ($M['testi'] as $c => $l) {
                $t = (string)($R["t_$c"]['testo'] ?? ''); $ll = $P->aCapo($t, $W - 90, 8); $h = max(18, count($ll) * 10 + 6);
                $P->rett($x0, $y, 85, $h, null, [40, 40, 40]); foreach ($P->aCapo($l, 80, 7.5) as $i => $q) $P->testo($x0 + 3, $y + 3 + $i * 9, $q, 7.5);
                $P->rett($x0 + 85, $y, $W - 85, $h, $GRIG, [40, 40, 40]); foreach ($ll as $i => $q) $P->testo($x0 + 89, $y + 3 + $i * 10, $q, 8); $y += $h;
            }
            $y += 4; $P->rett($x0, $y, $W, 22, $VER); $P->testo($x0, $y + 5, $M['chiusura'], 11, true, [255, 255, 255], 'C', $W); $y += 34;
            $xx = $x0; foreach ([['Data', 60, false], [$data, 120, true], ['Ora', 40, false], [$ora, 110, true], ['Firma', 50, false], [$x['firma'] ?: $x['dn'], $W - 380, true]] as [$t, $w, $g]) { $P->rett($xx, $y, $w, 16, $g ? $GRIG : null, [40, 40, 40]); $P->testo($xx + 3, $y + 4, $t, 8); $xx += $w; }
            $y += 22;
            if ($x['esito'] !== 'ok') $P->testo($x0, $y, 'Attenzione: nella scheda ci sono risposte «NO».', 8, true, $ROS);
        }
        $P->testo($x0, PdfSemplice::H - 44, 'Cantiere: ' . $cant . ($x['pa'] ? ' · documento prestazione ' . $x['pa'] . '/' . $x['pn'] : '') . ' · compilata da ' . $x['dn'] . ' il ' . $data . ' alle ' . $ora . ' (registrazione elettronica n. ' . $x['id'] . ')', 6.5, false, $GR);
    }
    if (!$P->pagine()) errore('Nessuna scheda.');
    return $P->output();
}

/* ================= materiale della squadra → richiesta al magazzino → lista di prelievo → BT ================= */
const RMAG_STATI = ['richiesta' => 'Da preparare', 'prelievo' => 'In prelievo', 'evasa' => 'Evasa (BT)', 'annullata' => 'Annullata'];
/** Furgone della squadra: mezzo «furgone» della squadra, altrimenti il furgone del preposto, altrimenti il mezzo guidato dal preposto. */
function sq_furgone(int $sid, ?int $preposto): ?int
{
    $f = db()->query("SELECT m.id FROM str_prog_risorse r JOIN mezzi m ON m.id = r.ref_id WHERE r.squadra_id = $sid AND r.genere = 'mezzo' AND m.furgone = 1 ORDER BY r.ordine LIMIT 1")->fetchColumn();
    if (!$f && $preposto) $f = db()->query("SELECT id FROM mezzi WHERE caposquadra_id = $preposto AND furgone = 1 AND attivo = 1 ORDER BY id LIMIT 1")->fetchColumn();
    if (!$f && $preposto) $f = db()->query("SELECT r.ref_id FROM str_prog_risorse r JOIN mezzi m ON m.id = r.ref_id WHERE r.squadra_id = $sid AND r.genere = 'mezzo' AND r.dipendente_id = $preposto AND m.padre_id IS NULL LIMIT 1")->fetchColumn();
    return $f ? (int)$f : null;
}
/**
 * Alla validazione: crea o aggiorna la richiesta al magazzino (documento RM) della squadra con il materiale previsto,
 * al magazzino dell'area (principale o secondaria) del cantiere o della squadra, altrimenti al magazzino centrale.
 * Se la richiesta ha già documenti successivi (lista di prelievo, scarico) non si tocca (ritorna un avviso).
 */
function sq_rmag_genera(int $sid, string $chi): string
{
    $s = db()->query("SELECT s.*, k.area_id karea FROM v_str_prog_squadre s LEFT JOIN v_cantieri_strade k ON k.id = s.cantiere_id WHERE s.id = $sid")->fetch(); if (!$s) return '';
    $az = (int)$s['azienda_id'];
    $M = db()->query("SELECT * FROM str_prog_materiali WHERE squadra_id = $sid ORDER BY ordine, id")->fetchAll();
    $old = db()->query("SELECT h.* FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id WHERE h.squadra_id = $sid AND t.codice = 'RM' AND h.stato <> 'annullato' ORDER BY h.id DESC LIMIT 1")->fetch();
    if ($old) {
        $succ = (int)db()->query("SELECT COUNT(*) FROM md_righe r JOIN md_righe f ON f.origine_riga_id = r.id JOIN md_teste h ON h.id = f.testa_id WHERE r.testa_id = {$old['id']} AND h.stato <> 'annullato'")->fetchColumn();
        if ($succ) return "squadra {$s['numero']}: la richiesta al magazzino RM {$old['anno']}/{$old['numero']} è già in lavorazione: il materiale cambiato va comunicato al magazzino";
    }
    $SG = sgm_attivo() ? sgm_righe_rm($sid, $s['cantiere_id'] ? (int)$s['cantiere_id'] : null) : [];   // v296: segnaletica degli schemi
    if (!$M && !$SG) { if ($old) md_annulla((int)$old['id'], $chi); return ''; }
    $pre = db()->query("SELECT dipendente_id FROM str_prog_membri WHERE squadra_id = $sid AND FIND_IN_SET('preposto', ruoli) > 0 LIMIT 1")->fetchColumn(); $pre = $pre ? (int)$pre : null;
    $area = $s['karea'] ? (int)$s['karea'] : ($s['area_id'] ? (int)$s['area_id'] : null);
    $h = ['data' => $s['data'], 'orig_tipo' => 'magazzino', 'orig_id' => md_magazzino_area($az, $area), 'dest_tipo' => 'mezzo', 'dest_id' => sq_furgone($sid, $pre),
        'cantiere_id' => $s['cantiere_id'], 'caposquadra_id' => $pre, 'squadra_id' => $sid, 'area_id' => $area, 'causale_id' => null, 'note' => 'Materiale della squadra ' . $s['numero'] . ' del ' . date('d/m/Y', strtotime($s['data']))];
    $R = array_map(fn($m) => ['articolo_id' => $m['articolo_id'] ? (int)$m['articolo_id'] : null, 'descrizione' => $m['descrizione'], 'um' => $m['um'], 'quantita' => (float)$m['quantita'], 'cantiere_id' => $s['cantiere_id'], 'note' => $m['note']], $M);
    if ($SG && $old) foreach (db()->query("SELECT articolo_id FROM md_righe WHERE testa_id = {$old['id']} AND note = '" . SGM_FURGONE . "'")->fetchAll(PDO::FETCH_COLUMN) as $af) foreach ($SG as &$g) if ($g['articolo_id'] === (int)$af) $g['note'] = SGM_FURGONE; unset($g);
    $R = array_merge($R, $SG);
    if ($old) {
        $id = (int)$old['id'];
        db()->prepare('UPDATE md_teste SET data = ?, orig_id = COALESCE(orig_id, ?), dest_id = COALESCE(dest_id, ?), cantiere_id = ?, caposquadra_id = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')
            ->execute([$h['data'], $h['orig_id'], $h['dest_id'], $h['cantiere_id'], $pre, $chi, $id]);
        md_righe_scrivi($id, $R);
        if ($SG) { db()->exec("UPDATE md_righe SET chiusa = 1 WHERE testa_id = $id AND note = '" . SGM_FURGONE . "'"); md_ricalcola($id); }   // v296: resta «già sul furgone»
    } else md_crea($az, 'RM', $h + ['stato' => 'confermato'], $R, $chi);
    return '';
}
/** Indicazioni di posizionamento e sicurezza della squadra (km del primo cartello e della testata, note). */
function sq_km_testo($k): string { if ($k === null || $k === '') return ''; $k = (float)$k; return sprintf('%d+%03d', (int)floor($k + 1e-9), (int)round(($k - floor($k + 1e-9)) * 1000)); }
function sq_posizionamento_json(array $s): array
{
    if (!tabella_esiste('str_prog_note')) return ['primo' => '', 'testata' => '', 'note' => []];
    $N = db()->query('SELECT * FROM str_prog_note WHERE squadra_id = ' . (int)$s['id'] . ' ORDER BY ordine, id')->fetchAll();
    $v = sg_verso((int)($s['autostrada_id'] ?? 0), (string)($s['carreggiata'] ?? '')) === 'decrescente' ? -1 : 1;   // nel verso di marcia; le indicazioni senza km in fondo
    usort($N, fn($a, $b) => [$a['km'] === null ? 1 : 0, $a['km'] === null ? 0 : $v * (float)$a['km']] <=> [$b['km'] === null ? 1 : 0, $b['km'] === null ? 0 : $v * (float)$b['km']]);
    return ['primo' => sq_km_testo($s['pos_primo'] ?? null), 'testata' => sq_km_testo($s['pos_testata'] ?? null), 'il' => $s['pos_il'] ?? null, 'da' => $s['pos_da'] ?? '',
        'tratto' => !empty($s['pos_tratto']) ? json_decode($s['pos_tratto'], true) : null,
        'note' => array_map(fn($n) => ['km' => sq_km_testo($n['km']), 'kmN' => $n['km'] === null ? null : (float)$n['km'], 'testo' => $n['testo'], 'tipo' => $n['tipo'], 'origine' => $n['origine'], 'critico' => (int)$n['critico'], 'scelta' => (int)($n['scelta'] ?? 1)], $N)];
}
/**
 * GPS di Record per un mezzo della squadra: presenza sul cantiere (arrivo, partenza, minuti), ultima posizione e distanza dal cantiere (giorno di oggi),
 * km e autisti del giorno; aggiunge gli avvisi (autista diverso da chi lo guida, mezzo non arrivato sul cantiere).
 */
function sq_gps_mezzo(array $s, int $mz, ?int $guida, array &$av): ?array
{
    static $ok = null; if ($ok === null) $ok = tabella_esiste('rec_mezzi');
    if (!$ok) return null;
    $rm = db()->query("SELECT * FROM rec_mezzi WHERE mezzo_id = $mz ORDER BY fix_gps DESC LIMIT 1")->fetch(); if (!$rm) return null;
    $sid = (int)$s['id']; $data = (string)$s['data']; $hm = fn($u) => $u ? rec_locale($u)->format('H:i') : '';
    $g = ['collegato' => true];
    if ($p = db()->query("SELECT * FROM rec_presenze WHERE squadra_id = $sid AND mezzo_id = $mz")->fetch())
        $g += ['arrivo' => $hm($p['arrivo']), 'partenza' => $hm($p['partenza']), 'minuti' => (int)$p['minuti'], 'distMin' => (int)$p['dist_min']];
    $st = db()->prepare('SELECT SUM(km) km, MIN(inizio) da, MAX(fine) a, GROUP_CONCAT(DISTINCT NULLIF(autista, \'\') SEPARATOR \', \') aut, GROUP_CONCAT(DISTINCT dipendente_id) dips FROM str_gps WHERE mezzo_id = ? AND data = ?');
    $st->execute([$mz, $data]); $v = $st->fetch();
    if ($v && $v['km'] !== null) $g += ['km' => round((float)$v['km'], 1), 'acceso' => substr((string)$v['da'], 0, 5) . '–' . substr((string)$v['a'], 0, 5), 'autisti' => (string)$v['aut']];
    if ($data === pr_oggi() && $rm['lat'] !== null) {
        $la1 = $s['lat_integrativo'] ?? $s['latitudine'] ?? $s['lat_lavoro'] ?? null; $lo1 = $s['lon_integrativo'] ?? $s['longitudine'] ?? $s['lon_lavoro'] ?? null;
        $g += ['ora' => $hm($rm['fix_gps']), 'indirizzo' => $rm['indirizzo'], 'lat' => (float)$rm['lat'], 'lon' => (float)$rm['lon'], 'motore' => $rm['chiave'] !== '' && $rm['chiave'] !== '0'];
        if ($la1 !== null) $g['distanza'] = (int)round(geo_dist_tratto((float)$rm['lat'], (float)$rm['lon'], (float)$la1, (float)$lo1, isset($s['latitudine_fine']) ? (float)$s['latitudine_fine'] : null, isset($s['longitudine_fine']) ? (float)$s['longitudine_fine'] : null));
    }
    if ($guida && $v && $v['dips'] !== null && $v['dips'] !== '' && !in_array((string)$guida, explode(',', (string)$v['dips']), true))
        $av[] = ['livello' => 'avviso', 'testo' => 'GPS: guidato da ' . ($v['aut'] ?: 'altro autista') . ', non da chi è programmato'];
    if ($data < pr_oggi() && empty($g['arrivo']) && isset($g['km']) && !empty(rec_zone((int)$s['azienda_id'], $data)[$mz]))
        $av[] = ['livello' => 'avviso', 'testo' => 'GPS: il mezzo non risulta arrivato sul cantiere'];
    return $g;
}


/* ---------------- programmazione come documento (v115) ---------------- */
/** Colonne della programmazione che stanno nella testata del documento (md_teste, tipo PRG): si scrivono dalla vista v_str_prog_squadre. */
const PRG_TESTA = ['azienda_id', 'data', 'stato', 'cantiere_id', 'area_id', 'note', 'creato', 'creato_da', 'aggiornato', 'aggiornato_da'];
/** Ambito e nomi dei tipi di allegato delle foto dei lavori (doc_categorie). */
const FOTO_AMBITO = 'lavori';
const FOTO_TIPI = ['pre' => 'Foto prima dei lavori', 'post' => 'Foto dopo i lavori', 'altre' => 'Altre foto dei lavori'];
/** Allegati con il tipo «foto dei lavori» (nessun tipo = documento): nome del tipo base mostrato nella scelta. */
const ALL_TIPI_LAVORI = ['str_prog' => 'Documento per la squadra (da leggere)', 'str_prest' => 'Documento'];
/** Allegati delle anagrafiche con il tipo di documento scelto tra le categorie dei documenti della divisione (come nella gestione documentale). */
const ALL_TIPI_ARCHIVIO = ['str_cantiere', 'str_aq', 'str_att', 'str_odl', 'str_mezzo', 'mz_modello', 'str_fornitore', 'rda'];
/**
 * Tipi proposti per gli allegati di un elemento: foto dei lavori (programmazione, prestazione), tipi dei documenti dei mezzi (mezzo, modello)
 * o categorie dell'archivio (le altre anagrafiche), con il gruppo (categoria › sottocategoria); [] se il tipo non si sceglie.
 */
function all_tipi(string $tipo): array
{
    if (isset(ALL_TIPI_LAVORI[$tipo])) return ['tipi' => all_tipi_lavori(), 'tipoBase' => ALL_TIPI_LAVORI[$tipo]];
    if (!in_array($tipo, ALL_TIPI_ARCHIVIO, true)) return [];
    $amb = in_array($tipo, ['str_mezzo', 'mz_modello'], true) ? 'mezzi' : 'archivio';
    $C = array_filter(doc_categorie_div(), fn($c) => ($c['ambito'] ?? 'archivio') === $amb); $byId = array_column($C, null, 'id');
    $haFigli = []; foreach ($C as $c) if ($c['padre_id'] !== null) $haFigli[(int)$c['padre_id']] = true;
    $percorso = function (int $id) use ($byId) { $n = []; $x = $byId[$id] ?? null; while ($x && $x['padre_id'] !== null) { $x = $byId[(int)$x['padre_id']] ?? null; if ($x) array_unshift($n, $x['nome']); } return implode(' › ', $n); };
    $T = [];
    foreach ($C as $c) if ($c['padre_id'] !== null && (int)$c['attivo'] && ($amb === 'archivio' || !isset($haFigli[(int)$c['id']]))) $T[] = ['id' => (int)$c['id'], 'nome' => $c['nome'], 'gruppo' => $percorso((int)$c['id']), 'k' => ''];
    usort($T, fn($x, $y) => strcmp($x['gruppo'], $y['gruppo']) ?: strcmp($x['nome'], $y['nome']));
    return ['tipi' => $T, 'tipoBase' => 'Tipo non indicato'];
}
/** Tipo di allegato valido per quell'elemento (null = nessun tipo). */
function all_tipo_valido(string $tipo, $v): ?int
{
    $id = (int)$v; if (!$id) return null;
    if (!in_array($id, array_column(all_tipi($tipo)['tipi'] ?? [], 'id'), true)) errore('Tipo di documento non valido.');
    return $id;
}
/** Documenti dell'app: chi può vedere le conferme di lettura (divisione Strade). */
function app_condivisione(array $u): array
{
    return (divisione_corrente()['codice'] ?? '') === 'strade' && tabella_esiste('app_letture') && puo($u, 'app_condividi') ? ['vedeLetture' => 1] : [];
}
/** Tipi di allegato delle foto dei lavori della divisione corrente (per la scelta nel gestionale). */
function all_tipi_lavori(): array
{
    $az = AZ(); prg_foto_tipo($az, 'pre');   // crea i tipi se mancano
    $st = db()->prepare('SELECT id, nome FROM doc_categorie WHERE ambito = ? AND divisione_id = ? AND padre_id IS NOT NULL AND attivo = 1 ORDER BY ordine, nome'); $st->execute([FOTO_AMBITO, divisione_di($az, 'strade')]);
    $k = array_flip(FOTO_TIPI);
    return array_map(fn($r) => ['id' => (int)$r['id'], 'nome' => $r['nome'], 'k' => $k[$r['nome']] ?? ''], $st->fetchAll());
}

/** v115: programmazione nel motore documenti (testata in md_teste), versioni congelate (validazione, presa in carico), tipi di allegato delle foto dei lavori. */
function prg_tabelle(PDO $pdo, string $T): void
{
    riorg_genere($pdo, 'programmazione');   // testata in md_teste, vista v_str_prog_squadre con le colonne di prima (+ doc_anno, doc_numero)
    if (!(int)$pdo->query("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'md_teste' AND INDEX_NAME = 'k_mdh_td'")->fetchColumn())
        $pdo->exec('ALTER TABLE md_teste ADD KEY k_mdh_td (tipo_id, data)');   // documenti di un tipo in un giorno (programmazione del giorno)
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_prog_versioni (id INT AUTO_INCREMENT PRIMARY KEY, squadra_id INT NOT NULL, versione SMALLINT NOT NULL, evento ENUM('validazione','presa') NOT NULL,
        impronta CHAR(64) NOT NULL, dati MEDIUMTEXT NOT NULL, creato DATETIME NOT NULL, creato_da VARCHAR(60) NOT NULL DEFAULT '', dipendente_id INT NULL,
        UNIQUE KEY u_spv (squadra_id, versione), CONSTRAINT fk_spv_sq FOREIGN KEY (squadra_id) REFERENCES str_prog_squadre(id) ON DELETE CASCADE,
        CONSTRAINT fk_spv_dip FOREIGN KEY (dipendente_id) REFERENCES dipendenti(id) ON DELETE SET NULL) $T");
    foreach ($pdo->query("SELECT id FROM divisioni WHERE codice = 'strade'")->fetchAll(PDO::FETCH_COLUMN) as $div) prg_foto_tipi($pdo, (int)$div);
}
/** Tipi di allegato delle foto dei lavori nella divisione (gruppo «Foto dei lavori» con i tre tipi): li crea se mancano, ritorna chiave => id. */
function prg_foto_tipi(PDO $pdo, int $div): array
{
    $q = $pdo->prepare('SELECT id FROM doc_categorie WHERE ambito = ? AND divisione_id = ? AND nome = ? AND padre_id <=> ?');
    $ins = $pdo->prepare('INSERT INTO doc_categorie (nome, padre_id, ordine, attivo, divisione_id, ambito) VALUES (?, ?, ?, 1, ?, ?)');
    $q->execute([FOTO_AMBITO, $div, 'Foto dei lavori', null]); $root = (int)$q->fetchColumn();
    if (!$root) { $ins->execute(['Foto dei lavori', null, 900, $div, FOTO_AMBITO]); $root = (int)$pdo->lastInsertId(); }
    $o = []; $i = 0;
    foreach (FOTO_TIPI as $k => $n) { $q->execute([FOTO_AMBITO, $div, $n, $root]); $id = (int)$q->fetchColumn();
        if (!$id) { $ins->execute([$n, $root, ++$i, $div, FOTO_AMBITO]); $id = (int)$pdo->lastInsertId(); } $o[$k] = $id; }
    return $o;
}
/** Id del tipo di allegato foto ('pre', 'post', 'altre') per l'azienda (divisione Strade). */
function prg_foto_tipo(int $az, string $k): ?int
{
    static $c = []; $div = divisione_di($az, 'strade'); if (!$div) return null;
    $c[$div] = $c[$div] ?? prg_foto_tipi(db(), $div);
    return $c[$div][$k] ?? null;
}
/** Tutti gli id dei tipi di allegato foto (per escluderli dai documenti da leggere). */
function prg_foto_ids(): array
{
    static $ids = null;
    return $ids ??= array_map('intval', db()->query("SELECT id FROM doc_categorie WHERE ambito = '" . FOTO_AMBITO . "' AND padre_id IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN));
}
/** Scrive i campi di una squadra programmata: quelli della testata nella testata del documento (dalla vista), gli altri nella sua tabella. */
function prog_scrivi(int $sid, array $c): void
{
    $T = array_intersect_key($c, array_flip(PRG_TESTA)); $P = array_diff_key($c, $T);
    $set = fn($A) => implode(', ', array_map(fn($k) => "$k = ?", array_keys($A)));
    if ($T) db()->prepare('UPDATE v_str_prog_squadre SET ' . $set($T) . ' WHERE id = ?')->execute(array_merge(array_values($T), [$sid]));
    if ($P) db()->prepare('UPDATE str_prog_squadre SET ' . $set($P) . ' WHERE id = ?')->execute(array_merge(array_values($P), [$sid]));
}
/** Nuova squadra programmata: documento PRG (testata) + riga della squadra. Ritorna l'id della squadra. */
function prog_crea(array $c, string $chi): int { return gen_scrivi('programmazione', 0, $c, $chi); }
/** Elimina una squadra programmata con il suo documento (righe figlie per vincolo a cascata). */
function prog_elimina(int $sid): void
{
    elimina_allegati('str_prog', $sid);
    db()->prepare('DELETE h FROM md_teste h JOIN str_prog_squadre s ON s.testa_id = h.id WHERE s.id = ?')->execute([$sid]);
}
/** Contenuto della programmazione che conta per chi lavora (per le versioni e per capire cosa è cambiato): sezione => dati. */
function prog_contenuto(int $sid): array
{
    $sq = db()->query("SELECT azienda_id, data FROM v_str_prog_squadre WHERE id = $sid")->fetch(); if (!$sq) return [];
    $s = sq_squadre_json((int)$sq['azienda_id'], (string)$sq['data'], 's.id = ?', [$sid], false)[0] ?? null; if (!$s) return [];
    $foto = prg_foto_ids(); $all = db()->query("SELECT id, nome, categoria_id FROM allegati WHERE tipo = 'str_prog' AND ref_id = $sid ORDER BY id")->fetchAll();
    return ['cantiere' => [$s['cantiereId'], $s['cantiere']['codice'] ?? '', $s['cantiere']['descrizione'] ?? ''],
        'orario' => [$s['data'], $s['turno'], $s['orario'], $s['inizioData'], $s['inizioOra'], $s['fineData'], $s['fineOra']],
        'lavori' => [$s['descrizione'], $s['note']],
        'persone' => array_map(fn($m) => [$m['dipendenteId'], $m['nome'], array_values($m['ruoli'])], $s['membri']),
        'mezzi' => array_map(fn($r) => [$r['genere'], $r['refId'], $r['targa'] ?: $r['codice'], $r['dipendenteId']], $s['risorse']),
        'segnaletica' => ['geo' => $s['geo'], 'schemi' => array_column($s['segnaletica'], 'id'), 'indicazioni' => array_values(array_map(fn($n) => [$n['km'], $n['testo'], $n['tipo'], $n['critico']], array_filter($s['pos']['note'] ?? [], fn($n) => $n['scelta']))), 'siv' => $s['siv']],
        'documenti' => array_values(array_map(fn($a) => [(int)$a['id'], $a['nome']], array_filter($all, fn($a) => !in_array((int)$a['categoria_id'], $foto, true)))),
        'materiali' => array_map(fn($m) => [$m['articoloId'] ?? null, $m['descrizione'] ?? '', $m['quantita'] ?? null], $s['materiali'] ?? []),
        'obiettivi' => [array_map(fn($v) => [$v['voceId'], $v['quantita']], $s['obiettivi']['voci'] ?? []), $s['obiettivi']['motivo'] ?? '']];
}
const PRG_SEZIONI = ['cantiere' => 'cantiere', 'orario' => 'giorno e orario', 'lavori' => 'lavori e note', 'persone' => 'persone', 'mezzi' => 'mezzi e attrezzature', 'segnaletica' => 'segnaletica e posizionamento', 'documenti' => 'documenti', 'materiali' => 'materiali', 'obiettivi' => 'produzioni attese'];
/** Congela la programmazione (alla validazione e alla presa in carico): versione numerata con il contenuto e la sua impronta. */
function prog_versione(int $sid, string $evento, string $chi, ?int $dip = null): void
{
    $C = prog_contenuto($sid); if (!$C) return;
    $j = json_encode($C, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    $n = (int)db()->query("SELECT COALESCE(MAX(versione), 0) + 1 FROM str_prog_versioni WHERE squadra_id = $sid")->fetchColumn();
    db()->prepare('INSERT INTO str_prog_versioni (squadra_id, versione, evento, impronta, dati, creato, creato_da, dipendente_id) VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?, ?)')
        ->execute([$sid, $n, $evento, hash('sha256', $j), $j, mb_substr($chi, 0, 60), $dip]);
}
/** Cambiamenti dall'ultima presa in carico (se la programmazione era stata presa in carico e ora non lo è più): [quando, sezioni cambiate] o null. */
function prog_cambiata_dopo_presa(int $sid, string $stato): ?array
{
    if ($stato === 'presa') return null;
    $v = db()->query("SELECT dati, creato FROM str_prog_versioni WHERE squadra_id = $sid AND evento = 'presa' ORDER BY versione DESC LIMIT 1")->fetch(); if (!$v) return null;
    $A = json_decode($v['dati'], true) ?: []; $B = prog_contenuto($sid);
    $cam = array_values(array_map(fn($k) => PRG_SEZIONI[$k] ?? $k, array_filter(array_keys(PRG_SEZIONI), fn($k) => json_encode($A[$k] ?? null) !== json_encode($B[$k] ?? null))));
    return ['presaIl' => pr_locale($v['creato'], 'd/m H:i'), 'sezioni' => $cam];
}
