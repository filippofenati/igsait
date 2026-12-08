<?php
/**
 * v241 — Produzioni attese (obiettivi) nella programmazione, analisi costi-ricavi, lavorazioni eseguite nella prestazione.
 * - Voci del listino «a misura» o «in economia»: dall'unità di misura (h, ore, gg = economia), correggibile voce per voce (articoli.a_misura).
 * - Programmazione: il capo cantiere indica per la squadra le voci a misura del listino del cantiere con le quantità obiettivo (anche voci in economia);
 *   senza voci a misura serve il motivo. Prima analisi: ricavi obiettivo (listino con ribasso) e costi di persone, mezzi e attrezzature (costi orari
 *   del mese precedente) per le ore della squadra: solo totali, mai il costo della singola persona.
 * - «🤖 Proponi le voci» (punto IA prog_voci): solo quali voci del listino, mai le quantità.
 * - App: il caposquadra conferma «ho compreso l'obiettivo» (prima della presa in carico); nella prestazione riporta le lavorazioni eseguite
 *   (obbligatorie: quantità per ogni voce obiettivo, motivo se sotto l'obiettivo), altrimenti non la chiude.
 */
if (!defined('PREVISTO')) exit;

const OB_MOTIVI = ['meteo' => 'Meteo', 'chiusura' => 'Chiusura negata o ritardata', 'guasto' => 'Guasto di un mezzo', 'materiale' => 'Materiale mancante', 'dl' => 'Ordine della direzione lavori', 'altro' => 'Altro'];
const OB_ECONOMIA_UM = ['h', 'hh', 'ora', 'ore', 'gg', 'g', 'giorno', 'giorni', 'giornata', 'giornate'];
/** Soglie del semaforo (margine sui ricavi). */
const OB_SOGLIE = ['verde' => 15, 'giallo' => 0];

function ob_tabelle(PDO $pdo, string $T): void
{
    if (!colonna_esiste('articoli', 'a_misura')) $pdo->exec("ALTER TABLE articoli ADD a_misura TINYINT(1) NULL AFTER movimenta, ADD CONSTRAINT ck_art_amisura CHECK (a_misura IS NULL OR a_misura IN (0, 1))");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_prog_obiettivi (id INT AUTO_INCREMENT PRIMARY KEY, squadra_id INT NOT NULL, voce_id INT NOT NULL, quantita DECIMAL(12,3) NOT NULL, ordine SMALLINT NOT NULL DEFAULT 0,
        UNIQUE KEY uk_spo (squadra_id, voce_id), KEY k_spo_voce (voce_id), CONSTRAINT fk_spo_sq FOREIGN KEY (squadra_id) REFERENCES str_prog_squadre(id) ON DELETE CASCADE,
        CONSTRAINT fk_spo_voce FOREIGN KEY (voce_id) REFERENCES articoli(id), CONSTRAINT ck_spo_q CHECK (quantita > 0)) $T");
    if (!colonna_esiste('str_prog_squadre', 'obiettivo_motivo')) $pdo->exec("ALTER TABLE str_prog_squadre ADD obiettivo_motivo VARCHAR(255) NOT NULL DEFAULT '', ADD obiettivo_ok_il DATETIME NULL, ADD obiettivo_ok_da INT NULL,
        ADD CONSTRAINT fk_sps_obok FOREIGN KEY (obiettivo_ok_da) REFERENCES dipendenti(id) ON DELETE SET NULL");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_prest_lavorazioni (id INT AUTO_INCREMENT PRIMARY KEY, prestazione_id INT NOT NULL, voce_id INT NOT NULL, quantita DECIMAL(12,3) NOT NULL DEFAULT 0, motivo VARCHAR(12) NOT NULL DEFAULT '',
        nota VARCHAR(255) NOT NULL DEFAULT '', ordine SMALLINT NOT NULL DEFAULT 0, UNIQUE KEY uk_spl (prestazione_id, voce_id), KEY k_spl_voce (voce_id),
        CONSTRAINT fk_spl_p FOREIGN KEY (prestazione_id) REFERENCES str_prestazioni(id) ON DELETE CASCADE, CONSTRAINT fk_spl_voce FOREIGN KEY (voce_id) REFERENCES articoli(id),
        CONSTRAINT ck_spl_q CHECK (quantita >= 0), CONSTRAINT ck_spl_mot CHECK (motivo IN ('', 'meteo', 'chiusura', 'guasto', 'materiale', 'dl', 'altro'))) $T");
}
/** La voce è a misura? (scelta sulla voce, altrimenti dall'unità di misura) */
function ob_misura(?int $override, string $um): bool { return $override !== null ? (bool)$override : !in_array(mb_strtolower(trim($um, ". ")), OB_ECONOMIA_UM, true); }

/** Voci del listino del cantiere con prezzo, unità e classificazione. */
function ob_listino(int $kid): array
{
    $k = db()->query("SELECT * FROM v_cantieri_strade WHERE id = $kid")->fetch(); if (!$k) return ['listino' => null, 'voci' => []];
    $l = str_listino_cantiere($k); if (!$l) return ['listino' => null, 'voci' => []];
    $V = [];
    foreach (db()->query('SELECT a.id, a.codice, a.descrizione, a.descrizione_estesa, a.a_misura, COALESCE(NULLIF(r.um, \'\'), a.um) um, r.prezzo FROM listino_righe r JOIN articoli a ON a.id = r.articolo_id WHERE r.listino_id = ' . (int)$l['id'] . ' ORDER BY a.codice') as $v)
        $V[(int)$v['id']] = ['id' => (int)$v['id'], 'codice' => $v['codice'], 'descrizione' => $v['descrizione'], 'estesa' => (string)$v['descrizione_estesa'], 'um' => (string)$v['um'], 'prezzo' => (float)$v['prezzo'],
            'misura' => ob_misura($v['a_misura'] === null ? null : (int)$v['a_misura'], (string)$v['um']) ? 1 : 0, 'scelta' => $v['a_misura'] === null ? 0 : 1];
    return ['listino' => ['id' => (int)$l['id'], 'codice' => $l['codice'], 'nome' => $l['nome'], 'ribasso' => (float)$l['ribasso']], 'voci' => $V, 'cantiere' => $k];
}
/** Ore della squadra dall'orario programmato (nette), altrimenti 8. */
function ob_ore(array $s): array
{
    $cfg = pr_cfg((int)$s['azienda_id']);
    $txt = (string)$s['orario'] . ' ' . substr((string)($s['inizio_ora'] ?? ''), 0, 5) . '-' . substr((string)($s['fine_ora'] ?? ''), 0, 5);
    if (preg_match('/(\d{1,2})[:.](\d{2})\D+(\d{1,2})[:.](\d{2})/', $txt, $m)) { $l = (((int)$m[3] * 60 + (int)$m[4]) - ((int)$m[1] * 60 + (int)$m[2]) + 1440) % 1440 / 60; if ($l > 0) return [round(pr_netto($l, $cfg)[1], 2), 'orario della squadra']; }
    return [8.0, 'orario non indicato: 8 ore'];
}
/** Analisi costi-ricavi della squadra: totali (mai il costo della singola persona). */
function ob_analisi(int $sid): array
{
    $s = db()->query("SELECT * FROM v_str_prog_squadre WHERE id = $sid")->fetch(); if (!$s) return [];
    [$ore, $fonteOre] = ob_ore($s); $az = (int)$s['azienda_id']; $rif = (int)date('Y', strtotime($s['data'] . ' -1 month')) * 12 + (int)date('n', strtotime($s['data'] . ' -1 month'));
    $mese = date('m/Y', strtotime($s['data'] . ' -1 month'));
    $cp = 0; $np = 0; $mp = 0;
    foreach (db()->query("SELECT m.dipendente_id, (SELECT c.costo FROM v_costi_orari c WHERE c.azienda_id = $az AND c.genere = 'dipendente' AND c.ref_id = m.dipendente_id AND c.anno * 12 + c.mese <= $rif ORDER BY c.anno DESC, c.mese DESC LIMIT 1) co
        FROM str_prog_membri m WHERE m.squadra_id = $sid") as $m) { $np++; if ($m['co'] === null) $mp++; else $cp += (float)$m['co'] * $ore; }
    $cr = ['mezzo' => 0, 'attrezzatura' => 0]; $nr = ['mezzo' => 0, 'attrezzatura' => 0]; $mr = 0;
    foreach (db()->query("SELECT r.genere, COALESCE(mz.costo_orario, at.costo_orario, (SELECT c.costo FROM v_costi_orari c WHERE c.azienda_id = $az AND c.genere = r.genere AND c.ref_id = r.ref_id AND c.anno * 12 + c.mese <= $rif ORDER BY c.anno DESC, c.mese DESC LIMIT 1)) co
        FROM str_prog_risorse r LEFT JOIN mezzi mz ON r.genere = 'mezzo' AND mz.id = r.ref_id LEFT JOIN attrezzature at ON r.genere = 'attrezzatura' AND at.id = r.ref_id WHERE r.squadra_id = $sid") as $r) {
        $g = $r['genere'] === 'mezzo' ? 'mezzo' : 'attrezzatura'; $nr[$g]++; if ($r['co'] === null) $mr++; else $cr[$g] += (float)$r['co'] * $ore; }
    $L = ob_listino((int)$s['cantiere_id']); $rib = $L['listino']['ribasso'] ?? 0; $ric = 0; $righe = [];
    foreach (db()->query("SELECT voce_id, quantita FROM str_prog_obiettivi WHERE squadra_id = $sid ORDER BY ordine, id") as $o) {
        $v = $L['voci'][(int)$o['voce_id']] ?? null; $imp = $v ? round((float)$o['quantita'] * $v['prezzo'] * (1 - $rib / 100), 2) : 0; $ric += $imp;
        $righe[] = ['voceId' => (int)$o['voce_id'], 'quantita' => (float)$o['quantita'], 'importo' => $imp, 'nelListino' => $v ? 1 : 0]; }
    $costi = round($cp + $cr['mezzo'] + $cr['attrezzatura'], 2); $marg = round($ric - $costi, 2); $perc = $ric > 0 ? round(100 * $marg / $ric, 1) : null;
    return ['ore' => $ore, 'fonteOre' => $fonteOre, 'mese' => $mese, 'persone' => $np, 'costoPersone' => round($cp, 2), 'mezzi' => $nr['mezzo'], 'costoMezzi' => round($cr['mezzo'], 2),
        'attrezzature' => $nr['attrezzatura'], 'costoAttrezzature' => round($cr['attrezzatura'], 2), 'senzaCosto' => $mp + $mr, 'costi' => $costi, 'ricavi' => round($ric, 2), 'ribasso' => $rib,
        'margine' => $marg, 'percentuale' => $perc, 'semaforo' => $ric <= 0 || ($mp + $mr) > 0 ? 'grigio' : ($perc >= OB_SOGLIE['verde'] ? 'verde' : ($perc >= OB_SOGLIE['giallo'] ? 'giallo' : 'rosso')), 'righe' => $righe];
}
/** Obiettivi di più squadre (per la programmazione e l'app). */
function ob_squadre(array $ids): array
{
    if (!$ids) return []; $in = implode(',', array_map('intval', $ids)); $O = [];
    foreach (db()->query("SELECT id, obiettivo_motivo, obiettivo_ok_il, obiettivo_ok_da, (SELECT CONCAT(d.cognome, ' ', d.nome) FROM dipendenti d WHERE d.id = obiettivo_ok_da) okn FROM str_prog_squadre WHERE id IN ($in)") as $s)
        $O[(int)$s['id']] = ['voci' => [], 'motivo' => $s['obiettivo_motivo'], 'okIl' => $s['obiettivo_ok_il'], 'okDa' => (string)$s['okn']];
    foreach (db()->query("SELECT o.squadra_id, o.voce_id, o.quantita, a.codice, a.descrizione, a.a_misura, a.um FROM str_prog_obiettivi o JOIN articoli a ON a.id = o.voce_id WHERE o.squadra_id IN ($in) ORDER BY o.ordine, o.id") as $o)
        $O[(int)$o['squadra_id']]['voci'][] = ['voceId' => (int)$o['voce_id'], 'codice' => $o['codice'], 'descrizione' => $o['descrizione'], 'um' => (string)$o['um'], 'quantita' => (float)$o['quantita'],
            'misura' => ob_misura($o['a_misura'] === null ? null : (int)$o['a_misura'], (string)$o['um']) ? 1 : 0];
    return $O;
}
/** Prima della validazione: almeno una voce a misura o il motivo. */
function ob_controlla_validazione(int $sid, int $numero): void
{
    $O = ob_squadre([$sid])[$sid] ?? ['voci' => [], 'motivo' => ''];
    if (!array_filter($O['voci'], fn($v) => $v['misura']) && trim($O['motivo']) === '') errore("Squadra $numero: indica le produzioni attese (voci a misura del listino con le quantità obiettivo) o il motivo per cui non ci sono, prima di validare.");
}
function ob_salva(array $u, int $sid, array $in): array
{
    $s = sq_squadra($u, $sid); $L = ob_listino((int)$s['cantiere_id']); if (!$L['listino'] && !empty($in['voci'])) errore('Il cantiere non ha un listino collegato (accordo quadro, attuativo o ODL): collegalo in Elenco prezzi e listini.');
    $R = []; $visti = [];
    foreach (array_values((array)($in['voci'] ?? [])) as $i => $v) {
        $id = (int)($v['voceId'] ?? 0); if (!$id) continue; if (!isset($L['voci'][$id])) errore('Una voce non è nel listino del cantiere.'); if (isset($visti[$id])) errore('La stessa voce è indicata due volte.'); $visti[$id] = 1;
        $q = numero_o_null($v['quantita'] ?? null, 'Quantità obiettivo', 9999999); if (!$q || $q <= 0) errore('Indica la quantità obiettivo di «' . $L['voci'][$id]['descrizione'] . '».');
        $R[] = [$id, round($q, 3), $i + 1]; }
    $mot = testo($in['motivo'] ?? '', 255, false, 'Motivo');
    if (!array_filter($R, fn($r) => $L['voci'][$r[0]]['misura']) && $mot === '' && !empty($in['richiediMotivo'])) errore('Senza voci a misura scrivi il motivo (pronto intervento, lavoro in economia, ordine all\'ultimo minuto…).');
    $pdo = db(); $tx = !$pdo->inTransaction(); if ($tx) $pdo->beginTransaction();
    $pdo->prepare('DELETE FROM str_prog_obiettivi WHERE squadra_id = ?')->execute([$sid]);
    $ins = $pdo->prepare('INSERT INTO str_prog_obiettivi (squadra_id, voce_id, quantita, ordine) VALUES (?, ?, ?, ?)'); foreach ($R as $r) $ins->execute(array_merge([$sid], $r));
    $pdo->prepare('UPDATE str_prog_squadre SET obiettivo_motivo = ?, obiettivo_ok_il = NULL, obiettivo_ok_da = NULL WHERE id = ?')->execute([$R && array_filter($R, fn($r) => $L['voci'][$r[0]]['misura']) ? '' : $mot, $sid]);
    if ($tx) $pdo->commit();
    sq_toccata($sid, $u['username']);
    return ['ok' => true, 'n' => count($R), 'analisi' => ob_analisi($sid)];
}
/** IA: quali voci del listino usare (mai le quantità). */
function ob_ia_voci(array $u, int $sid): array
{
    $s = sq_squadra($u, $sid); $L = ob_listino((int)$s['cantiere_id']); if (!$L['listino']) errore('Il cantiere non ha un listino collegato: collegalo prima.');
    $k = $L['cantiere']; $tipo = (string)(db()->query('SELECT nome FROM str_tipi_lavorazione WHERE id = ' . (int)($k['tipo_lavorazione_id'] ?? 0))->fetchColumn() ?: '');
    $sto = function_exists('sto_proposta') ? sto_proposta($k) : ['articoli' => []]; $freq = []; foreach ($sto['articoli'] ?? [] as $a) $freq[(int)$a['articoloId']] = $a['percentuale'];
    $usate = []; foreach (db()->query('SELECT voce_id, COUNT(*) n FROM str_contabilita WHERE cantiere_id = ' . (int)$k['id'] . ' GROUP BY voce_id') as $x) $usate[(int)$x['voce_id']] = (int)$x['n'];
    $V = $L['voci']; uasort($V, fn($a, $b) => [-(int)$a['misura'], -($freq[$b['id']] ?? 0)] <=> [-(int)$b['misura'], -($freq[$a['id']] ?? 0)]);
    $el = implode("\n", array_map(fn($v) => "{$v['id']} | {$v['codice']} | " . mb_substr($v['estesa'] ?: $v['descrizione'], 0, 220) . " | {$v['um']} | " . ($v['misura'] ? 'a misura' : 'in economia')
        . (isset($freq[$v['id']]) ? " | nello storico in {$freq[$v['id']]}% delle contabilità di questo tipo" : '') . (isset($usate[$v['id']]) ? " | già contabilizzata {$usate[$v['id']]} volte su questo cantiere" : ''), array_slice($V, 0, 250, true)));
    // v245: giornate storiche simili (stessi tipi di mezzo, numero di persone, lavori) e le voci contabilizzate quel giorno
    $gs = ''; $sim = [];
    if (function_exists('stg_attive') && stg_attive()) {
        $Pp = stg_profilo_squadra($s, $k); $sp = stg_proposta($k, $Pp, 8); $G = stg_giornate((int)$k['azienda_id']); $cod = [];
        foreach ($sp['simili'] as $x) $sim[] = $x['codice'];
        foreach (array_slice(array_keys(array_filter($G, fn($g) => in_array($g['codice'], $sim, true))), 0, 8) as $gid) {
            $g = $G[$gid]; $vv = [];
            foreach ($g['voci'] as [$a, $q]) { $cod[$a] ??= (string)db()->query('SELECT codice FROM articoli WHERE id = ' . (int)$a)->fetchColumn(); $vv[] = $cod[$a] . ' ' . rtrim(rtrim(number_format($q, 3, '.', ''), '0'), '.'); }
            $gs .= "- {$g['codice']}" . ($g['data'] ? ' del ' . date('d/m/Y', strtotime($g['data'])) : '') . ": {$g['np']} persone, mezzi: " . (implode(', ', array_slice(array_keys($g['segni']), 0, 8)) ?: 'nessuno') . ' → voci: ' . implode('; ', $vv) . "\n";
        }
        $gs = $gs ? "\nGIORNATE STORICHE SIMILI (rapportino, persone, tipi di mezzo, voci contabilizzate quel giorno):\n$gs" : '';
        $gs = "\nSQUADRA PROGRAMMATA: {$Pp['np']} persone; mezzi e attrezzature: " . (implode(', ', array_map(fn($m) => $m['nome'], $Pp['mezzi'])) ?: 'nessuno') . $gs;
    }
    $dati = "CANTIERE: {$k['codice']} – " . ($k['descrizione_lunga'] ?: $k['descrizione']) . "\nTIPO DI LAVORAZIONE: " . ($tipo ?: 'non indicato') . "\nLAVORI PROGRAMMATI PER LA SQUADRA: " . ($s['descrizione'] ?: 'non indicati') .
        "\nTURNO: {$s['turno']}$gs\n\nVOCI DEL LISTINO {$L['listino']['codice']} (id | codice | descrizione | unità | tipo | storico):\n$el";
    $sys = "Sei un tecnico di contabilità dei lavori stradali e autostradali. Il capo cantiere sta programmando una squadra e deve indicare le voci a misura del listino che la squadra produrrà. Scegli SOLO tra le voci elencate (usa l'id), soprattutto quelle a misura, che corrispondono ai lavori descritti; usa lo storico e le giornate storiche simili come indizio (se una voce viene da una giornata simile, cita il rapportino e la data). NON indicare quantità: le decide il capo cantiere. Rispondi SOLO con JSON: {\"voci\": [{\"id\": numero, \"motivo\": \"perché, in poche parole, citando la descrizione del cantiere, lo storico o la giornata simile\"}] (al massimo 8, in ordine di importanza), \"nota\": \"se le informazioni non bastano, cosa manca\"}.";
    $r = ia_chiama($u, AZ(), 'prog_voci', 'squadra ' . $s['numero'] . ' ' . $s['data'], $sys, [['type' => 'text', 'text' => $dati]], false, 1500);
    $o = ia_json($r['testo']); if (!$o) errore('L\'intelligenza artificiale non ha risposto in modo leggibile: riprova o scegli dal listino.');
    $P = []; $tolte = 0;
    foreach (array_slice((array)($o['voci'] ?? []), 0, 8) as $x) { $id = (int)($x['id'] ?? 0); if (!isset($L['voci'][$id]) || isset($P[$id])) { $tolte++; continue; }   // solo voci vere del listino
        $mot = mb_substr((string)($x['motivo'] ?? ''), 0, 300); if (ia_non_nei_dati($mot, $dati, [])) $mot = 'Motivo non mostrato: citava dati che non sono nel cantiere né nello storico.';
        $P[$id] = $L['voci'][$id] + ['motivo' => $mot, 'storico' => $freq[$id] ?? null]; }
    return ['voci' => array_values($P), 'tolte' => $tolte, 'nota' => mb_substr((string)($o['nota'] ?? ''), 0, 400), 'chiamataId' => (int)$r['uso']['id'], 'costo' => $r['uso']['costo']];
}
/** Lavorazioni eseguite: controlla e salva (dall'app alla creazione della prestazione, o dal gestionale). */
function ob_lavorazioni_controlla(int $sid, array $L, ?int $kid = null): array
{
    $O = $sid ? (ob_squadre([$sid])[$sid] ?? ['voci' => [], 'motivo' => '']) : ['voci' => [], 'motivo' => '']; $kid ??= (int)db()->query("SELECT cantiere_id FROM v_str_prog_squadre WHERE id = $sid")->fetchColumn();
    $LI = ob_listino($kid)['voci']; $R = []; $visti = [];
    foreach ($L as $i => $x) { $id = (int)($x['voceId'] ?? 0); if (!$id) continue; if (!isset($LI[$id]) && !in_array($id, array_column($O['voci'], 'voceId'), true)) errore('Lavorazione non nel listino del cantiere.');
        if (isset($visti[$id])) continue; $visti[$id] = 1;
        $q = $x['quantita'] ?? null; if ($q === null || $q === '' || !is_numeric($q) || (float)$q < 0) errore('Lavorazioni eseguite: indica la quantità di «' . ($LI[$id]['descrizione'] ?? 'una voce') . '» (0 se non l\'hai fatta).');
        $mot = (string)($x['motivo'] ?? ''); if ($mot !== '' && !isset(OB_MOTIVI[$mot])) errore('Motivo non valido.');
        $R[$id] = ['voce_id' => $id, 'quantita' => round((float)$q, 3), 'motivo' => $mot, 'nota' => mb_substr(trim((string)($x['nota'] ?? '')), 0, 255), 'ordine' => $i + 1]; }
    foreach ($O['voci'] as $v) {   // ogni voce obiettivo va rendicontata; sotto l'obiettivo serve il motivo
        $r = $R[$v['voceId']] ?? null; if (!$r) errore('Lavorazioni eseguite: manca «' . $v['descrizione'] . '» (obiettivo ' . (float)$v['quantita'] . ' ' . $v['um'] . '). Scrivi quanto hai fatto, anche 0.');
        if ($r['quantita'] < $v['quantita'] && $r['motivo'] === '') errore('Lavorazioni eseguite: «' . $v['descrizione'] . '» è sotto l\'obiettivo: scegli il motivo.');
        if ($r['motivo'] === 'altro' && $r['nota'] === '') errore('Lavorazioni eseguite: per «' . $v['descrizione'] . '» scrivi cosa è successo.'); }
    return array_values($R);
}
function ob_lavorazioni_scrivi(int $pid, array $R): void
{
    db()->prepare('DELETE FROM str_prest_lavorazioni WHERE prestazione_id = ?')->execute([$pid]);
    $ins = db()->prepare('INSERT INTO str_prest_lavorazioni (prestazione_id, voce_id, quantita, motivo, nota, ordine) VALUES (?, ?, ?, ?, ?, ?)');
    foreach ($R as $r) $ins->execute([$pid, $r['voce_id'], $r['quantita'], $r['motivo'], $r['nota'], $r['ordine']]);
}
/** Lavorazioni eseguite di una prestazione, con l'obiettivo della squadra collegata. */
function ob_lavorazioni(int $pid): array
{
    $p = db()->query("SELECT p.id, h.squadra_id, h.cantiere_id FROM str_prestazioni p JOIN md_teste h ON h.id = p.testa_id WHERE p.id = $pid")->fetch(); if (!$p) return [];
    $sid = (int)($p['squadra_id'] ?? 0); $O = $sid ? (ob_squadre([$sid])[$sid] ?? ['voci' => []]) : ['voci' => [], 'motivo' => '']; $ob = array_column($O['voci'], 'quantita', 'voceId');
    $E = db()->query("SELECT l.*, a.codice, a.descrizione, a.um FROM str_prest_lavorazioni l JOIN articoli a ON a.id = l.voce_id WHERE l.prestazione_id = $pid ORDER BY l.ordine, l.id")->fetchAll();
    $out = array_map(fn($x) => ['voceId' => (int)$x['voce_id'], 'codice' => $x['codice'], 'descrizione' => $x['descrizione'], 'um' => $x['um'], 'quantita' => (float)$x['quantita'], 'obiettivo' => $ob[(int)$x['voce_id']] ?? null,
        'motivo' => $x['motivo'], 'nota' => $x['nota']], $E);
    foreach ($O['voci'] as $v) if (!in_array($v['voceId'], array_column($out, 'voceId'), true)) $out[] = ['voceId' => $v['voceId'], 'codice' => $v['codice'], 'descrizione' => $v['descrizione'], 'um' => $v['um'], 'quantita' => null, 'obiettivo' => $v['quantita'], 'motivo' => '', 'nota' => ''];
    return ['squadraId' => $sid, 'motivoNessuna' => $O['motivo'] ?? '', 'righe' => $out, 'voci' => array_values(array_map(fn($v) => ['id' => $v['id'], 'codice' => $v['codice'], 'descrizione' => $v['descrizione'], 'um' => $v['um'], 'misura' => $v['misura']], ob_listino((int)$p['cantiere_id'])['voci'])),
        'motivi' => OB_MOTIVI, 'mancanti' => count(array_filter($out, fn($r) => $r['quantita'] === null))];
}

/* ---------------- API del gestionale ---------------- */
function ob_api(string $a): void
{
    switch ($a) {
        case 'prog_obiettivi':   // voci del listino, obiettivi e analisi della squadra
            $u = str_richiedi('str_programma'); $sid = (int)($_GET['id'] ?? 0); $s = sq_squadra($u, $sid); $L = ob_listino((int)$s['cantiere_id']);
            json_out(['listino' => $L['listino'], 'voci' => array_values($L['voci']), 'obiettivi' => ob_squadre([$sid])[$sid] ?? null, 'analisi' => puo($u, 'str_programma', 'M') ? ob_analisi($sid) : null, 'soglie' => OB_SOGLIE]);
        case 'prog_obiettivi_salva':
            $u = str_richiedi('str_programma', 'M'); $in = input(); json_out(ob_salva($u, (int)($in['squadraId'] ?? 0), $in + ['richiediMotivo' => 1]));
        case 'prog_obiettivi_ia':
            $u = str_richiedi('str_programma', 'M'); json_out(['ok' => true] + ob_ia_voci($u, (int)(input()['squadraId'] ?? 0)));
        case 'art_misura_salva':   // classificazione della voce (a misura / in economia / dall'unità di misura)
            $u = richiedi_acq('M'); $in = input(); $id = (int)($in['id'] ?? 0); della_azienda('articoli', $id, 'Voce');
            $v = ($in['misura'] ?? '') === '' || $in['misura'] === null ? null : (empty($in['misura']) ? 0 : 1);
            db()->prepare('UPDATE articoli SET a_misura = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute([$v, $u['username'], $id]); registra('art_misura', "voce $id: " . var_export($v, true)); json_out(['ok' => true]);
        case 'prest_lavorazioni':
            $u = str_richiedi('str_prestazioni'); $p = str_prestazione_visibile($u, (int)($_GET['id'] ?? 0)); json_out(ob_lavorazioni((int)$p['id']));
        case 'prest_lavorazioni_salva':
            $u = str_richiedi('str_prestazioni', 'M'); $in = input(); $p = str_prestazione_visibile($u, (int)($in['id'] ?? 0));
            $h = db()->query('SELECT h.squadra_id, h.cantiere_id FROM str_prestazioni p JOIN md_teste h ON h.id = p.testa_id WHERE p.id = ' . (int)$p['id'])->fetch();
            $R = ob_lavorazioni_controlla((int)($h['squadra_id'] ?? 0), (array)($in['righe'] ?? []), (int)$h['cantiere_id']);
            ob_lavorazioni_scrivi((int)$p['id'], $R); registra('prest_lavorazioni', 'prestazione ' . $p['id']); json_out(['ok' => true] + ob_lavorazioni((int)$p['id']));
    }
}
