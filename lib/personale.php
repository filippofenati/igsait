<?php
/* Divisione Strade: personale (anagrafica separata da quella della Facility), documenti, formazione, abilitazioni, permessi a manovre. */

/** Tipi di documento iniziali: [codice, nome, gruppo, speciale, campi, validità in mesi, sensibile, nel riepilogo] */
const STR_DOC_TIPI_BASE = [
    ['patente', 'Patente', 'Guida', 'patente', 'numero,data,scadenza,categorie,stato', null, 0, 1],
    ['safety_car', 'Safety car', 'Guida', '', 'data,scadenza,prevista', null, 0, 1],
    ['assunzione', 'Assunzione', 'Contratto', 'assunzione', 'data,scadenza,tipo_contratto,ccnl', null, 0, 1],
    ['variazione', 'Proroga / trasformazione / cessazione', 'Contratto', 'variazione', 'data,scadenza,tipo_contratto,ccnl', null, 0, 0],
    ['permesso_soggiorno', 'Permesso di soggiorno', 'Documenti personali', '', 'numero,scadenza,stato', null, 0, 1],
    ['categorie_protette', 'Categorie protette', 'Documenti personali', '', 'data,descrizione', null, 1, 1],
    ['visita_medica', 'Visita medica', 'Sorveglianza sanitaria', 'visita', 'data,scadenza,prevista,giudizio,limitazioni', 12, 1, 1],
    ['ordine_servizio', 'Ordine di servizio (limitazioni)', 'Sorveglianza sanitaria', 'ods', 'data,limitazioni', null, 0, 1],
    ['induction', 'Formazione induction', 'Formazione', '', 'data,tronco,scadenza,prevista', null, 0, 1],
    ['aspi_riformiamoci', 'Formazione ASPI Ri-formiamoci', 'Formazione', '', 'data,tronco,scadenza,prevista', null, 0, 1],
    ['generale_specifica', 'Formazione generale e specifica', 'Formazione', '', 'data,scadenza,prevista,ore,rischio', 60, 0, 1],
    ['dirigenti', 'Formazione dirigenti', 'Formazione', '', 'data,scadenza,prevista,ore', 60, 0, 1],
    ['segnaletica_di', 'Segnaletica D.I. del 22/01/2019', 'Formazione', '', 'data,scadenza,prevista,ore', 48, 0, 1],
    ['segnaletica_di_preposto', 'D.I. del 22/01/2019 preposto segnaletica', 'Formazione', '', 'data,scadenza,prevista,ore', 48, 0, 1],
    ['segnaletica_cantieri', 'Formazione segnaletica cantieri', 'Formazione', '', 'data,scadenza,prevista,ore', 24, 0, 1],
    ['primo_soccorso', 'Primo soccorso', 'Formazione', '', 'data,scadenza,prevista,ore,livello', 36, 0, 1],
    ['antincendio', 'Antincendio', 'Formazione', '', 'data,scadenza,prevista,ore,livello', 60, 0, 1],
    ['preposto', 'Preposto alla sicurezza', 'Formazione', '', 'data,scadenza,prevista,ore', 24, 0, 1],
    ['rls', 'RLS', 'Formazione', '', 'data,scadenza,prevista,ore', 12, 0, 1],
    ['ple', 'PLE', 'Abilitazioni', '', 'data,scadenza,prevista,ore', 60, 0, 1],
    ['mmt', 'Macchine movimento terra', 'Abilitazioni', '', 'data,scadenza,prevista,ore', 60, 0, 1],
    ['carrelli', 'Carrelli elevatori', 'Abilitazioni', '', 'data,scadenza,prevista,ore', 60, 0, 1],
    ['gru_autocarro', 'Gru su autocarro', 'Abilitazioni', '', 'data,scadenza,prevista,ore', 60, 0, 1],
    ['trattori', 'Trattori', 'Abilitazioni', '', 'data,scadenza,prevista,ore', 60, 0, 1],
    ['decespugliatori', 'Decespugliatori e motoseghe', 'Abilitazioni', '', 'data,scadenza,prevista,ore', null, 0, 1],
    ['funi_catene', 'Verifica trimestrale funi e catene', 'Abilitazioni', '', 'data,scadenza,prevista', null, 0, 1],
    ['scaffalature', 'Scaffalature', 'Abilitazioni', '', 'data,scadenza,prevista', null, 0, 1],
    ['spazzaneve', 'Conduzione mezzi spazzaneve e spargisale (8h)', 'Abilitazioni', '', 'data,scadenza,prevista,ore', null, 0, 1],
    ['irroratrici', 'Irroratrici', 'Abilitazioni', '', 'data,scadenza,prevista', null, 0, 1],
    ['spargisale', 'Spargisale', 'Abilitazioni', '', 'data,scadenza,prevista', null, 0, 1],
    ['lame', 'Lame', 'Abilitazioni', '', 'data,scadenza,prevista', null, 0, 1],
    ['speed_brine', 'Speed brine', 'Abilitazioni', '', 'data,scadenza,prevista', null, 0, 1],
    ['ponteggi', 'Ponteggi', 'Abilitazioni', '', 'data,scadenza,prevista,ore', 48, 0, 1],
    ['quota_dpi3', 'Lavori in quota DPI III categoria', 'Abilitazioni', '', 'data,scadenza,prevista,ore', 60, 0, 1],
    ['funi', 'Lavori su funi (32h + 8h per preposti)', 'Abilitazioni', '', 'data,scadenza,prevista,ore', 60, 0, 1],
    ['diisocianati', 'Diisocianati', 'Abilitazioni', '', 'data,scadenza,prevista', 60, 0, 1],
    ['spazi_confinati', 'Spazi confinati', 'Abilitazioni', '', 'data,scadenza,prevista,ore', null, 0, 1],
    ['cam', 'CAM (4h)', 'Abilitazioni', '', 'data,scadenza,prevista,ore', null, 0, 1],
    ['amianto', 'Amianto', 'Abilitazioni', '', 'data,scadenza,prevista,ore', null, 0, 1],
    ['saldatura', 'Saldatura', 'Abilitazioni', '', 'data,scadenza,prevista', null, 0, 1],
    ['fitosanitari', 'Fitosanitari', 'Abilitazioni', '', 'data,scadenza,prevista', 60, 0, 1],
    ['permesso_manovre', 'Permesso a manovre', 'Permessi a manovre', 'permesso', 'numero,data,scadenza,contratto', null, 0, 1],
];
const STR_TABELLE_PERS = ['mansione' => 'Mansioni', 'dettaglio_mansione' => 'Dettagli mansione', 'cittadinanza' => 'Cittadinanze', 'luogo_nascita' => 'Comuni e stati esteri di nascita',
    'taglia_scarpe' => 'Taglie scarpe', 'taglia_giubbotto' => 'Taglie giubbotto', 'taglia_maglia' => 'Taglie maglia', 'taglia_pantaloni' => 'Taglie pantaloni'];
const STR_TIPI_CONTRATTO = ['indeterminato' => 'Tempo indeterminato', 'determinato' => 'Tempo determinato', 'otd' => 'Stagionale OTD', 'oti' => 'OTI', 'collaboratore' => 'Collaborazione',
    'proroga' => 'Proroga', 'trasformazione' => 'Trasformazione', 'cessazione' => 'Cessazione'];
const STR_PATENTE_CAT = ['AM', 'A1', 'A2', 'A', 'B', 'BE', 'C1', 'C1E', 'C', 'CE', 'D1', 'D1E', 'D', 'DE', 'CQC merci', 'CQC persone', 'ADR', 'KB'];

/**
 * Rinnovo di base dei tipi di documento: formazione, abilitazioni e guida si aggiornano sullo stesso documento (nuovo allegato e nuove date);
 * gli altri (visita medica, contratto, permessi a manovre, documenti personali…) alla scadenza diventano un nuovo documento.
 */
function str_doctipi_rinnovo_base(PDO $pdo, int $az = 0): void
{
    $pdo->exec("UPDATE str_doc_tipi SET rinnovo = 'aggiorna' WHERE gruppo IN ('Formazione', 'Abilitazioni', 'Guida') AND speciale IN ('', 'patente')" . ($az ? " AND azienda_id = $az" : ''));
}
/** Tipi di documento e tabelle di base per l'azienda (una volta sola). */
function personale_inizializza(int $az): void
{
    $pdo = db();
    if (!(int)$pdo->query("SELECT COUNT(*) FROM str_doc_tipi WHERE azienda_id = $az")->fetchColumn()) {
        $ins = $pdo->prepare('INSERT IGNORE INTO str_doc_tipi (azienda_id, codice, nome, gruppo, speciale, campi, validita_mesi, sensibile, in_riepilogo, ordine) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach (STR_DOC_TIPI_BASE as $i => $t) $ins->execute([$az, $t[0], $t[1], $t[2], $t[3], $t[4], $t[5], $t[6], $t[7], ($i + 1) * 10]);
        str_doctipi_rinnovo_base($pdo, $az);
    }
    if (!(int)$pdo->query("SELECT COUNT(*) FROM str_tabelle WHERE azienda_id = $az AND tipo LIKE 'taglia%'")->fetchColumn()) {
        $ins = $pdo->prepare('INSERT IGNORE INTO str_tabelle (azienda_id, tipo, valore, ordine) VALUES (?, ?, ?, ?)');
        foreach (range(35, 49) as $i => $v) $ins->execute([$az, 'taglia_scarpe', (string)$v, $i]);
        foreach (['taglia_giubbotto', 'taglia_maglia'] as $t) foreach (['XS', 'S', 'M', 'L', 'XL', 'XXL', '3XL', '4XL', '5XL'] as $i => $v) $ins->execute([$az, $t, $v, $i]);
        foreach (array_merge(['XS', 'S', 'M', 'L', 'XL', 'XXL', '3XL', '4XL'], array_map('strval', range(40, 64, 2))) as $i => $v) $ins->execute([$az, 'taglia_pantaloni', $v, $i]);
    }
}

/** Condizione SQL sui dipendenti visibili: chi ha un'area vede solo i dipendenti di quell'area (alias d). */
function str_dip_filtro(array $u): array
{
    if ($u['ruolo'] === 'admin' || $u['area_id'] === null) return ['1=1', []];
    return ['(d.area_id = ? OR EXISTS (SELECT 1 FROM str_dip_aree x WHERE x.dipendente_id = d.id AND x.area_id = ?))', [(int)$u['area_id'], (int)$u['area_id']]];
}
/** Vista dei dipendenti della divisione corrente (stessa anagrafica in Strade e Facility). */
function pers_vista(): string { return (divisione_corrente()['codice'] ?? '') === 'facility' ? 'v_dipendenti_facility' : 'v_dipendenti_strade'; }
function pers_div(): string { return (divisione_corrente()['codice'] ?? '') === 'facility' ? 'facility' : 'strade'; }
function str_dip_visibile(array $u, int $id): array
{
    [$w, $p] = str_dip_filtro($u);
    $st = db()->prepare("SELECT d.* FROM " . pers_vista() . " d WHERE d.id = ? AND d.azienda_id = ? AND $w"); $st->execute(array_merge([$id, AZ()], $p));
    $d = $st->fetch(); if (!$d) errore('Dipendente non trovato o non visibile per la tua area.', 404);
    return $d;
}

/**
 * Verifica che il dipendente sia abilitato a usare il mezzo o l'attrezzatura alla data: per ogni abilitazione richiesta (tipo di documento ed eventuale categoria di patente)
 * serve un documento valido (senza scadenza o con scadenza ≥ data). Restituisce i problemi (vuoto = abilitato).
 */
function str_verifica_abilitazioni(int $dip, string $genere, int $ref, string $data): array
{
    $st = db()->prepare('SELECT a.categoria, t.id tipo_id, t.nome, t.speciale FROM str_risorsa_abilitazioni a JOIN str_doc_tipi t ON t.id = a.tipo_id WHERE a.genere = ? AND a.ref_id = ?'); $st->execute([$genere, $ref]);
    $out = [];
    foreach ($st->fetchAll() as $req) {
        $s2 = db()->prepare("SELECT * FROM v_str_dip_doc WHERE dipendente_id = ? AND tipo_id = ? AND (data IS NULL OR data <= ?) AND stato NOT IN ('ritirata', 'da convertire', 'da fare', 'sospesa') ORDER BY COALESCE(scadenza, '9999-12-31') DESC");
        $s2->execute([$dip, $req['tipo_id'], $data]); $ok = false; $msg = 'manca: ' . $req['nome'];
        foreach ($s2->fetchAll() as $d) {
            if ($req['speciale'] === 'patente' && $req['categoria'] !== '') {
                $cat = json_decode((string)$d['categorie'], true) ?: []; $c = null;
                foreach ($cat as $x) if (strcasecmp($x['cat'] ?? '', $req['categoria']) === 0) $c = $x;
                if (!$c) { $msg = "patente senza categoria {$req['categoria']}"; continue; }
                $sc = ($c['scadenza'] ?? '') ?: $d['scadenza'];
                if ($sc && $sc < $data) { $msg = "patente {$req['categoria']} scaduta il " . date('d/m/Y', strtotime($sc)); continue; }
                $ok = true; break;
            }
            if ($d['scadenza'] && $d['scadenza'] < $data) { $msg = $req['nome'] . ' scaduto il ' . date('d/m/Y', strtotime($d['scadenza'])); continue; }
            $ok = true; break;
        }
        if (!$ok) $out[] = $msg;
    }
    return $out;
}
/** Controlli sulla persona in un giorno (idoneità sanitaria valida, senza dire nulla del contenuto). */
function str_verifica_persona(int $dip, string $data): array
{
    $st = db()->prepare("SELECT d.scadenza FROM v_str_dip_doc d JOIN str_doc_tipi t ON t.id = d.tipo_id WHERE d.dipendente_id = ? AND t.speciale = 'visita' AND (d.data IS NULL OR d.data <= ?) ORDER BY COALESCE(d.scadenza, '9999-12-31') DESC LIMIT 1");
    $st->execute([$dip, $data]); $s = $st->fetchColumn();
    if ($s === false) return [];   // nessuna visita registrata: non si segnala (dati non ancora caricati)
    return $s && $s < $data ? ['idoneità sanitaria scaduta il ' . date('d/m/Y', strtotime($s))] : [];
}

/** Importazione iniziale del personale (dati già interpretati): ['aree' => [...], 'dipendenti' => [[anagrafica..., 'docs' => [[codice tipo, campi...]]]], 'baw' => [...]] */
function str_personale_importa(int $az, array $D, string $chi): array
{
    $pdo = db(); personale_inizializza($az);
    $n = ['dipendenti_nuovi' => 0, 'dipendenti_aggiornati' => 0, 'documenti' => 0, 'aree' => 0, 'alloggi' => 0, 'valori_tabelle' => 0, 'ccnl' => 0, 'baw' => 0];
    $div = (int)$pdo->query("SELECT id FROM divisioni WHERE azienda_id = $az AND codice = 'strade'")->fetchColumn();
    $pdo->beginTransaction();
    $tab = function (string $tipo, string $v, string $cod = '') use ($pdo, $az, &$n) { if ($v === '') return null;
        $st = $pdo->prepare('SELECT id FROM str_tabelle WHERE azienda_id = ? AND tipo = ? AND valore = ?'); $st->execute([$az, $tipo, $v]); $id = $st->fetchColumn();
        if ($id) return (int)$id; $pdo->prepare('INSERT INTO str_tabelle (azienda_id, tipo, valore, codice) VALUES (?, ?, ?, ?)')->execute([$az, $tipo, mb_substr($v, 0, 150), $cod]); $n['valori_tabelle']++; return (int)$pdo->lastInsertId(); };
    $area = function (string $v) use ($pdo, $div, &$n) { if ($v === '' || !$div) return null;
        $st = $pdo->prepare('SELECT id FROM aree WHERE divisione_id = ? AND nome = ?'); $st->execute([$div, $v]); $id = $st->fetchColumn();
        if ($id) return (int)$id; $pdo->prepare('INSERT INTO aree (nome, divisione_id) VALUES (?, ?)')->execute([mb_substr($v, 0, 100), $div]); $n['aree']++; return (int)$pdo->lastInsertId(); };
    $allog = function (string $v) use ($pdo, $az, $chi, &$n) { if ($v === '') return null;
        $st = $pdo->prepare('SELECT id FROM str_alloggi WHERE azienda_id = ? AND nome = ?'); $st->execute([$az, $v]); $id = $st->fetchColumn();
        if ($id) return (int)$id; $pdo->prepare('INSERT INTO str_alloggi (azienda_id, nome, aggiornato, aggiornato_da) VALUES (?, ?, UTC_TIMESTAMP(), ?)')->execute([$az, mb_substr($v, 0, 100), $chi]); $n['alloggi']++; return (int)$pdo->lastInsertId(); };
    $livello = function (array $c) use ($pdo, $az, $chi, &$n) { if (($c['ccnl'] ?? '') === '') return null;
        $st = $pdo->prepare('SELECT id FROM str_ccnl WHERE azienda_id = ? AND nome = ? AND variante = ?'); $st->execute([$az, $c['ccnl'], $c['variante'] ?? '']); $cid = (int)$st->fetchColumn();
        if (!$cid) { $pdo->prepare('INSERT INTO str_ccnl (azienda_id, nome, variante, aggiornato, aggiornato_da) VALUES (?, ?, ?, UTC_TIMESTAMP(), ?)')->execute([$az, $c['ccnl'], $c['variante'] ?? '', $chi]); $cid = (int)$pdo->lastInsertId(); $n['ccnl']++; }
        $lv = $c['livello'] ?? ''; $q = $c['qualifica'] ?? ''; if ($lv === '' && $q === '') return null;
        $st = $pdo->prepare('SELECT id FROM str_ccnl_livelli WHERE ccnl_id = ? AND livello = ? AND qualifica = ?'); $st->execute([$cid, $lv, $q]); $id = $st->fetchColumn();
        if ($id) return (int)$id; $pdo->prepare('INSERT INTO str_ccnl_livelli (ccnl_id, livello, qualifica, descrizione) VALUES (?, ?, ?, ?)')->execute([$cid, $lv, $q, mb_substr($c['originale'] ?? '', 0, 200)]); return (int)$pdo->lastInsertId(); };
    $tipi = []; foreach ($pdo->query("SELECT id, codice FROM str_doc_tipi WHERE azienda_id = $az") as $t) $tipi[$t['codice']] = (int)$t['id'];
    $contr = function (string $cod) use ($pdo, $az) { // "058.000" → accordo quadro 058, "070.001" → attuativo 070.001
        if (!preg_match('/^(\d{3})\.(\d{3})$/', $cod, $m)) return [null, null];
        if ($m[2] === '000') { $id = $pdo->query("SELECT id FROM str_accordi_quadro WHERE azienda_id = $az AND codice = '{$m[1]}000000000' LIMIT 1")->fetchColumn(); return [$id ? (int)$id : null, null]; }
        $x = $pdo->query("SELECT id, aq_id FROM str_attuativi WHERE azienda_id = $az AND codice = '{$m[1]}{$m[2]}000000' LIMIT 1")->fetch(); return $x ? [$x['aq_id'] ? (int)$x['aq_id'] : null, (int)$x['id']] : [null, null]; };
    foreach ((array)($D['baw'] ?? []) as $b) {
        [$aq, $att] = $contr((string)$b['igsa']); if (!$aq && !$att) continue;
        $t = $att ? 'str_attuativi' : 'str_accordi_quadro';
        $pdo->prepare("UPDATE $t SET convalidatore = IF(convalidatore = '', ?, convalidatore), baw_cantiere = IF(baw_cantiere = '', ?, baw_cantiere), baw_cantiere_scad = COALESCE(baw_cantiere_scad, ?),
            codice_committente = IF(codice_committente = '', ?, codice_committente) WHERE id = ?")->execute([mb_substr((string)$b['convalidatore'], 0, 100), (string)$b['baw'], $b['scadenza'] ?: null, mb_substr((string)$b['contratto'], 0, 80), $att ?: $aq]);
        $n['baw']++;
    }
    foreach ((array)($D['dipendenti'] ?? []) as $d) {
        $cp = trim((string)($d['codice_project'] ?? '')) ?: null;
        $cf = strtoupper((string)($d['codice_fiscale'] ?? '')); $w = []; $p = [$az];
        if ($cp !== null) { $w[] = 'codice_project = ?'; $p[] = $cp; } if ($cf !== '') { $w[] = 'codice_fiscale = ?'; $p[] = $cf; }
        $id = 0; if ($w) { $st = $pdo->prepare('SELECT id FROM dipendenti WHERE azienda_id = ? AND (' . implode(' OR ', $w) . ') LIMIT 1'); $st->execute($p); $id = (int)$st->fetchColumn(); }
        $aid = $area((string)($d['area'] ?? ''));
        $campi = ['codice_project' => $cp, 'cognome' => mb_substr($d['cognome'], 0, 80), 'nome' => mb_substr((string)$d['nome'], 0, 80), 'sesso' => (string)($d['sesso'] ?? ''), 'codice_fiscale' => strtoupper((string)($d['codice_fiscale'] ?? '')),
            'data_nascita' => $d['data_nascita'] ?: null, 'luogo_nascita_id' => $tab('luogo_nascita', (string)($d['luogo_nascita'] ?? '')), 'cittadinanza_id' => $tab('cittadinanza', (string)($d['cittadinanza'] ?? '')),
            'email' => mb_substr((string)($d['email'] ?? ''), 0, 160), 'telefono' => mb_substr((string)($d['telefono'] ?? ''), 0, 40), 'mansione_id' => $tab('mansione', (string)($d['mansione'] ?? '')),
            'dettagli_mansione' => implode(',', array_filter(array_map(fn($x) => $tab('dettaglio_mansione', $x), (array)($d['dettagli'] ?? [])))), 'alloggio_id' => $allog((string)($d['alloggio'] ?? '')), 'area_id' => $aid,
            'note' => (string)($d['note'] ?? '')];
        if ($id) { dip_scrivi($id, $campi, 'strade', $az, $chi);
            $pdo->prepare("DELETE FROM documenti WHERE id IN (SELECT documento_id FROM documenti_personale WHERE dipendente_id = ? AND origine = 'importato')")->execute([$id]); $n['dipendenti_aggiornati']++; }
        else { $id = dip_scrivi(0, $campi, 'strade', $az, $chi); $n['dipendenti_nuovi']++; }
        if ($aid) $pdo->prepare('INSERT IGNORE INTO str_dip_aree (dipendente_id, area_id) VALUES (?, ?)')->execute([$id, $aid]);
        $padri = [];
        foreach ((array)($d['docs'] ?? []) as $x) {
            $tid = $tipi[$x['tipo']] ?? null; if (!$tid) continue;
            [$aq, $att] = isset($x['igsa']) ? $contr((string)$x['igsa']) : [null, null];
            $did = dpers_scrivi(0, ['dipendente_id' => $id, 'tipo_id' => $tid, 'padre_id' => isset($x['padre']) ? ($padri[$x['padre']] ?? null) : null, 'data' => $x['data'] ?? null, 'scadenza' => $x['scadenza'] ?? null,
                'prevista' => $x['prevista'] ?? null, 'stato' => (string)($x['stato'] ?? ''), 'numero' => mb_substr((string)($x['numero'] ?? ''), 0, 60), 'ore' => $x['ore'] ?? null, 'livello' => (string)($x['livello'] ?? ''),
                'rischio' => (string)($x['rischio'] ?? ''), 'tronco' => (string)($x['tronco'] ?? ''), 'aq_id' => $aq, 'att_id' => $att, 'contratto_cliente' => mb_substr((string)($x['contratto'] ?? ''), 0, 60),
                'ccnl_livello_id' => isset($x['ccnl']) ? $livello($x['ccnl']) : null, 'tipo_contratto' => (string)($x['tipo_contratto'] ?? ''), 'categorie' => isset($x['categorie']) ? json_encode($x['categorie']) : null,
                'giudizio' => (string)($x['giudizio'] ?? ''), 'limitazioni' => $x['limitazioni'] ?? null, 'descrizione' => $x['descrizione'] ?? null, 'note' => $x['note'] ?? null, 'origine' => 'importato'], $chi);
            if (isset($x['chiave'])) $padri[$x['chiave']] = $did;
            $n['documenti']++;
        }
    }
    str_dip_stati_aggiorna($az, null, $chi . ' (date del contratto)');   // stato dei nuovi dipendenti dalle date del contratto
    $pdo->commit();
    return $n;
}

/** Sottocategorie della gestione documentale (sotto «Personale e mezzi») per i tipi di documento del personale: tipo_id => categoria_id. */
function personale_categorie_doc(int $div, int $az): array
{
    $pdo = db();
    $st = $pdo->prepare("SELECT id FROM doc_categorie WHERE divisione_id = ? AND padre_id IS NULL AND nome = 'Personale e mezzi' LIMIT 1"); $st->execute([$div]); $pid = (int)$st->fetchColumn();
    if (!$pid) { $pdo->prepare("INSERT INTO doc_categorie (nome, padre_id, ordine, divisione_id) VALUES ('Personale e mezzi', NULL, 50, ?)")->execute([$div]); $pid = (int)$pdo->lastInsertId(); }
    $map = [];
    foreach ($pdo->query("SELECT t.id, t.nome, t.ordine, t.categoria_id, c.nome cnome, c.divisione_id cdiv FROM str_doc_tipi t LEFT JOIN doc_categorie c ON c.id = t.categoria_id WHERE t.azienda_id = $az") as $t) {
        $cid = (int)$t['categoria_id'];
        if (!$cid || (int)$t['cdiv'] !== $div) {
            $s2 = $pdo->prepare('SELECT id FROM doc_categorie WHERE divisione_id = ? AND padre_id = ? AND nome = ? LIMIT 1'); $s2->execute([$div, $pid, $t['nome']]); $cid = (int)$s2->fetchColumn();
            if (!$cid) { $pdo->prepare('INSERT INTO doc_categorie (nome, padre_id, ordine, divisione_id) VALUES (?, ?, ?, ?)')->execute([mb_substr($t['nome'], 0, 100), $pid, (int)$t['ordine'], $div]); $cid = (int)$pdo->lastInsertId(); }
            $pdo->prepare('UPDATE str_doc_tipi SET categoria_id = ? WHERE id = ?')->execute([$cid, $t['id']]);
        } elseif ($t['cnome'] !== $t['nome']) $pdo->prepare('UPDATE doc_categorie SET nome = ? WHERE id = ?')->execute([mb_substr($t['nome'], 0, 100), $cid]);
        $map[(int)$t['id']] = $cid;
    }
    return $map;
}

/** Campi dell'anagrafica del personale che si possono rendere sensibili (visibili solo con il permesso «dati sensibili»): chiave => [etichetta, colonne]. */
const STR_DIP_CAMPI = [
    'codice_fiscale' => ['Codice fiscale', ['codice_fiscale']], 'sesso' => ['Sesso', ['sesso']], 'data_nascita' => ['Data di nascita', ['data_nascita']],
    'luogo_nascita' => ['Comune / stato di nascita', ['luogo_nascita_id']], 'cittadinanza' => ['Cittadinanza / nazionalità', ['cittadinanza_id']],
    'email' => ['Email', ['email']], 'telefono' => ['Telefono', ['telefono']], 'residenza' => ['Indirizzo di residenza', ['indirizzo', 'cap', 'comune', 'provincia']],
    'alloggio' => ['Alloggio', ['alloggio_id']], 'mansione' => ['Mansione e dettagli', ['mansione_id', 'dettagli_mansione']],
    'taglie' => ['Taglie', ['taglia_scarpe_id', 'taglia_giubbotto_id', 'taglia_maglia_id', 'taglia_pantaloni_id']], 'note' => ['Note', ['note']],
];
function str_dip_campi_sensibili(int $az): array
{
    $v = json_decode(impostazione('str_campi_sensibili_' . $az, '[]'), true);
    return array_values(array_intersect(array_keys(STR_DIP_CAMPI), is_array($v) ? $v : []));
}
/** Campi nascosti all'utente (sensibili e senza permesso). */
function str_dip_campi_nascosti(array $u): array { return puo($u, 'str_dip_sensibili') ? [] : str_dip_campi_sensibili(AZ()); }

/* ---------- stato del dipendente dalle date del contratto ---------- */
const STR_DIP_STATI = ['in_forza' => 'In forza', 'assunzione_programmata' => 'Assunzione programmata', 'potenziale' => 'Potenziale (candidato)', 'cessato' => 'Cessato'];
/**
 * Stato dalle date dei documenti del contratto (assunzione, proroga / trasformazione / cessazione), alla data $oggi:
 * contratto in vigore = ultimo documento con data ≤ oggi; finisce alla data della cessazione o alla scadenza (tempo determinato).
 * - nessun contratto in vigore e un'assunzione futura → assunzione programmata;
 * - contratto finito (cessazione o scadenza prima di oggi) → cessato, o assunzione programmata se c'è una nuova assunzione futura;
 * - altrimenti → in forza.
 * $D: documenti [data, scadenza, tipo_contratto, speciale] in ordine di data. Senza documenti: null (resta lo stato scritto a mano).
 */
function str_dip_stato_date(array $D, string $oggi): ?string
{
    if (!$D) return null;
    $cur = null; $fut = false;
    foreach ($D as $d) { $dt = $d['data'] ?: '1900-01-01'; if ($dt <= $oggi) $cur = $d; elseif ($d['speciale'] === 'assunzione') $fut = true; }
    if (!$cur) return $fut ? 'assunzione_programmata' : null;
    $fine = $cur['tipo_contratto'] === 'cessazione' ? ($cur['data'] ?: null) : ($cur['scadenza'] ?: null);
    if ($fine !== null && $fine < $oggi) return $fut ? 'assunzione_programmata' : 'cessato';
    return 'in_forza';
}
/**
 * Allinea lo stato dei dipendenti alle date del contratto (tutti quelli dell'azienda, di tutte le divisioni, o uno solo).
 * Non tocca chi non ha documenti di contratto (resta lo stato scritto a mano). Ritorna i cambi [id => [prima, dopo]].
 */
function str_dip_stati_aggiorna(int $az, ?int $dip = null, string $chi = 'automatico (date del contratto)'): array
{
    $oggi = pr_oggi(); $w = $dip ? ' AND d.id = ' . (int)$dip : '';
    $sql = "SELECT d.id, d.stato FROM dipendenti d WHERE d.azienda_id = $az$w";
    $S = db()->query($sql)->fetchAll(PDO::FETCH_KEY_PAIR); if (!$S) return [];
    $DOC = [];
    foreach (db()->query("SELECT p.dipendente_id, d.data_doc data, d.scadenza, p.tipo_contratto, t.speciale FROM documenti d JOIN documenti_personale p ON p.documento_id = d.id JOIN str_doc_tipi t ON t.id = p.tipo_id
        WHERE t.speciale IN ('assunzione', 'variazione') AND p.dipendente_id IN (" . implode(',', array_map('intval', array_keys($S))) . ") ORDER BY COALESCE(d.data_doc, '1900-01-01'), d.id") as $x) $DOC[(int)$x['dipendente_id']][] = $x;
    $up = db()->prepare('UPDATE dipendenti SET stato = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?'); $cambi = [];
    foreach ($S as $id => $st) {
        $n = str_dip_stato_date($DOC[(int)$id] ?? [], $oggi);
        if ($n !== null && $n !== $st) { $up->execute([$n, $chi, $id]); $cambi[(int)$id] = [$st, $n]; }
    }
    return $cambi;
}
/** Una volta al giorno (le date passano): stato dei dipendenti di tutte le aziende e divisioni. */
function str_dip_stati_giro(): array
{
    if (impostazione('str_dip_stati_giorno', '') === pr_oggi()) return [];
    db()->prepare("INSERT INTO impostazioni (chiave, valore) VALUES ('str_dip_stati_giorno', ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)")->execute([pr_oggi()]);
    $n = 0; foreach (db()->query('SELECT id FROM aziende')->fetchAll(PDO::FETCH_COLUMN) as $az) $n += count(str_dip_stati_aggiorna((int)$az));
    return ['cambiati' => $n];
}
/** Il dipendente ha documenti di contratto con data (lo stato lo decidono le date). */
function str_dip_stato_da_date(int $dip): bool
{
    return (bool)db()->query("SELECT 1 FROM documenti d JOIN documenti_personale p ON p.documento_id = d.id JOIN str_doc_tipi t ON t.id = p.tipo_id WHERE p.dipendente_id = $dip AND t.speciale IN ('assunzione', 'variazione') LIMIT 1")->fetchColumn();
}

/** Tipi di documento del contratto dell'azienda (assunzione; proroga / trasformazione / cessazione), creati se mancano. [assunzione, variazione] */
function dip_tipi_contratto(int $az): array
{
    $T = db()->query("SELECT speciale, id FROM str_doc_tipi WHERE azienda_id = $az AND speciale IN ('assunzione', 'variazione') ORDER BY id DESC")->fetchAll(PDO::FETCH_KEY_PAIR);
    if (count($T) < 2) {
        $ins = db()->prepare('INSERT IGNORE INTO str_doc_tipi (azienda_id, codice, nome, gruppo, speciale, campi, validita_mesi, sensibile, in_riepilogo, ordine) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach (STR_DOC_TIPI_BASE as $i => $t) if (in_array($t[3], ['assunzione', 'variazione'], true) && !isset($T[$t[3]])) $ins->execute([$az, $t[0], $t[1], $t[2], $t[3], $t[4], $t[5], $t[6], $t[7], ($i + 1) * 10]);
        $T = db()->query("SELECT speciale, id FROM str_doc_tipi WHERE azienda_id = $az AND speciale IN ('assunzione', 'variazione') ORDER BY id DESC")->fetchAll(PDO::FETCH_KEY_PAIR);
    }
    return [(int)($T['assunzione'] ?? 0), (int)($T['variazione'] ?? 0)];
}
/** Ultima data di assunzione e di cessazione dei dipendenti: [id => ['assunzione' => data, 'cessazione' => data]]. */
function dip_date_contratto(array $ids): array
{
    $ids = array_filter(array_map('intval', $ids)); if (!$ids) return [];
    $R = [];
    foreach (db()->query("SELECT p.dipendente_id, t.speciale, p.tipo_contratto, MAX(d.data_doc) dt FROM documenti d JOIN documenti_personale p ON p.documento_id = d.id JOIN str_doc_tipi t ON t.id = p.tipo_id
        WHERE p.dipendente_id IN (" . implode(',', $ids) . ") AND (t.speciale = 'assunzione' OR (t.speciale = 'variazione' AND p.tipo_contratto = 'cessazione')) GROUP BY p.dipendente_id, t.speciale, p.tipo_contratto") as $x)
        $R[(int)$x['dipendente_id']][$x['speciale'] === 'assunzione' ? 'assunzione' : 'cessazione'] = $x['dt'];
    return $R;
}
/**
 * Date di assunzione e di cessazione scritte nell'anagrafica semplice (Facility): aggiornano l'ultimo documento di assunzione / di cessazione
 * del dipendente o lo creano; data vuota = documento tolto (l'assunzione solo se era stata scritta da qui). Poi lo stato si ricalcola dalle date.
 */
function dip_date_salva(int $az, int $dip, ?string $ass, ?string $cess, string $div, string $chi): void
{
    if ($ass && $cess && $cess < $ass) errore('La data di cessazione è prima di quella di assunzione.');
    [$ta, $tv] = dip_tipi_contratto($az); $dv = divisione_di($az, $div);
    $ult = function (string $w) use ($dip) { return db()->query("SELECT d.id, d.data_doc, p.origine FROM documenti d JOIN documenti_personale p ON p.documento_id = d.id WHERE p.dipendente_id = $dip AND $w ORDER BY COALESCE(d.data_doc, '1900-01-01') DESC, d.id DESC LIMIT 1")->fetch() ?: null; };
    $a = $ult("p.tipo_id = $ta"); $c = $ult("p.tipo_id = $tv AND p.tipo_contratto = 'cessazione'");
    if ($ass) { if ($a) { if ($a['data_doc'] !== $ass) dpers_scrivi((int)$a['id'], ['data' => $ass], $chi); }
        else dpers_scrivi(0, ['dipendente_id' => $dip, 'tipo_id' => $ta, 'data' => $ass, 'divisione_id' => $dv, 'origine' => $div, 'note' => 'Data di assunzione dall\'anagrafica ' . $div], $chi); }
    elseif ($a && $a['origine'] === $div) db()->prepare('DELETE FROM documenti WHERE id = ?')->execute([$a['id']]);
    if ($cess) { if ($c) { if ($c['data_doc'] !== $cess) dpers_scrivi((int)$c['id'], ['data' => $cess], $chi); }
        else dpers_scrivi(0, ['dipendente_id' => $dip, 'tipo_id' => $tv, 'tipo_contratto' => 'cessazione', 'data' => $cess, 'divisione_id' => $dv, 'origine' => $div, 'note' => 'Data di cessazione dall\'anagrafica ' . $div], $chi); }
    elseif ($c) db()->prepare('DELETE FROM documenti WHERE id = ?')->execute([$c['id']]);
    str_dip_stati_aggiorna($az, $dip, $chi . ' (date del contratto)');
}

/* ---------- importazione dei documenti del personale dalla cartella di rete (piano approvato + file caricati dal PC con un codice temporaneo) ---------- */
/**
 * Un blocco del piano: tipi nuovi, documenti (nuovi o esistenti) e file attesi (chiave = sha1 del percorso).
 * Documento: dip (id del programma) o cp (codice Project), tipo, data, scadenza, esistente (id), storico [date precedenti], file [[k, nome, dimensione, data]].
 * Si può ripetere: un file già nel piano non crea di nuovo il documento.
 */
function dip_doc_import_piano(int $az, array $P, string $chi): array
{
    $pdo = db(); $n = ['tipi' => 0, 'documenti' => 0, 'esistenti' => 0, 'file' => 0, 'gia' => 0, 'scartati' => 0, 'storico' => 0];
    $pdo->beginTransaction();
    $ord = (int)$pdo->query("SELECT COALESCE(MAX(ordine), 0) FROM str_doc_tipi WHERE azienda_id = $az")->fetchColumn();
    $insT = $pdo->prepare("INSERT IGNORE INTO str_doc_tipi (azienda_id, codice, nome, gruppo, speciale, campi, validita_mesi, sensibile, in_riepilogo, ordine, rinnovo) VALUES (?, ?, ?, ?, '', 'data,scadenza,descrizione', NULL, ?, 0, ?, ?)");
    foreach ((array)($P['tipi'] ?? []) as $t) { $insT->execute([$az, $t['codice'], mb_substr($t['nome'], 0, 100), mb_substr($t['gruppo'], 0, 60), (int)$t['sensibile'], $ord += 10, $t['rinnovo'] ?? 'nuovo']); $n['tipi'] += $insT->rowCount(); }
    if ($n['tipi']) { $div = (int)$pdo->query("SELECT id FROM divisioni WHERE azienda_id = $az AND codice = 'strade'")->fetchColumn(); if ($div && function_exists('personale_categorie_doc')) personale_categorie_doc($div, $az); }
    $T = []; foreach ($pdo->query("SELECT codice, id FROM str_doc_tipi WHERE azienda_id = $az") as $t) $T[$t['codice']] = (int)$t['id'];
    $gia = $pdo->prepare('SELECT doc_id FROM import_file WHERE k = ?');
    $insF = $pdo->prepare('INSERT INTO import_file (k, azienda_id, doc_id, nome, dimensione, data_doc, percorso, creato) VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE doc_id = VALUES(doc_id)');
    $dipCp = $pdo->prepare('SELECT id FROM dipendenti WHERE azienda_id = ? AND codice_project = ? LIMIT 1');
    foreach ((array)($P['documenti'] ?? []) as $d) {
        $dip = (int)($d['dip'] ?? 0); if (!$dip && !empty($d['cp'])) { $dipCp->execute([$az, $d['cp']]); $dip = (int)$dipCp->fetchColumn(); }
        $tid = $T[$d['tipo']] ?? 0; if (!$dip || !$tid) { $n['scartati'] += count($d['file'] ?? []); continue; }
        $doc = 0; foreach ((array)$d['file'] as $f) { $gia->execute([$f[0]]); if ($x = (int)$gia->fetchColumn()) { $doc = $x; break; } }
        if ($doc) $n['gia']++;
        elseif (!empty($d['esistente']) && (int)$pdo->query('SELECT COUNT(*) FROM documenti_personale WHERE documento_id = ' . (int)$d['esistente'] . " AND dipendente_id = $dip")->fetchColumn()) { $doc = (int)$d['esistente']; $n['esistenti']++; }
        else { $doc = dpers_scrivi(0, ['dipendente_id' => $dip, 'tipo_id' => $tid, 'data' => $d['data'] ?: null, 'scadenza' => $d['scadenza'] ?: null, 'note' => 'Importato dalla cartella del personale', 'origine' => 'cartella'], $chi); $n['documenti']++;
            foreach ((array)($d['storico'] ?? []) as $sd) { $pdo->prepare('INSERT INTO str_dip_doc_rinnovi (doc_id, data, registrato, registrato_da) VALUES (?, ?, UTC_TIMESTAMP(), ?)')->execute([$doc, $sd, $chi]); $n['storico']++; } }
        foreach ((array)$d['file'] as $f) { $insF->execute([$f[0], $az, $doc, mb_substr((string)$f[1], 0, 200), (int)$f[2], $f[3] ?: null, mb_substr((string)($f[4] ?? ''), 0, 400)]); $n['file']++; }
    }
    $pdo->commit();
    return $n;
}
/** Codice temporaneo per caricare i file del piano dal PC (valido $giorni giorni). */
function dip_doc_import_token(int $giorni = 7): string
{
    $t = bin2hex(random_bytes(24));
    db()->prepare("INSERT INTO impostazioni (chiave, valore) VALUES ('import_doc_token', ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)")->execute([json_encode(['h' => hash('sha256', $t), 'scade' => time() + $giorni * 86400])]);
    return $t;
}
function dip_doc_import_token_ok(string $t): bool
{
    $x = json_decode(impostazione('import_doc_token', ''), true) ?: [];
    return $t !== '' && !empty($x['h']) && hash_equals($x['h'], hash('sha256', $t)) && ($x['scade'] ?? 0) > time();
}
