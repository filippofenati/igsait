<?php
/**
 * v269: flusso esecutivo di accordi quadro e attuativi (fase 3 di gare, contratti, SAL e riserve).
 * - Eventi del contratto (flu_eventi): consegna, SAL adottato, certificato di pagamento, autorizzazione a fatturare, incasso, ultimazione, conto finale,
 *   collaudo o CRE, CEL, sospensioni e riprese… con data, numero, importo e il documento (allegato, file della cartella 150 o documento del gestionale).
 *   La stipula è già nel contratto e non si ricopia.
 * - Passi (flu_passi): da quale evento parte il termine, quanti giorni (di legge o del contratto), quale evento lo chiude. Le scadenze si calcolano, non si salvano.
 * - Regole dei solleciti (flu_regole): per passo e livello (1 promemoria interno, 2 sollecito formale, 3 messa in mora) i giorni rispetto alla scadenza e i destinatari.
 * - Modelli di lettera (flu_modelli) con segnaposto, modificabili; un modello si usa solo dopo l'approvazione (amministratore delegato).
 * - Registro (flu_invii): promemoria interni mandati da soli e solleciti preparati; il sollecito esterno lo invia sempre una persona dal modulo PEC.
 */
if (!defined('PREVISTO')) exit;

/** Eventi: codice => [nome, ha numero, ha importo, sezione della cartella 150 dove di solito sta il documento]. */
const FLU_EVENTI = ['consegna' => ['Verbale di consegna dei lavori', 0, 0, 'L'], 'sospensione' => ['Verbale di sospensione', 0, 0, 'L'], 'ripresa' => ['Verbale di ripresa', 0, 0, 'L'],
    'sal' => ['SAL adottato dal direttore dei lavori', 1, 1, 'F'], 'certificato' => ['Certificato di pagamento', 1, 1, 'F'], 'autorizzazione' => ['Autorizzazione a fatturare', 1, 1, 'F'],
    'fattura' => ['Fattura emessa', 1, 1, 'F'], 'incasso' => ['Incasso', 0, 1, 'F'], 'ultimazione' => ['Certificato di ultimazione dei lavori', 0, 0, 'L'], 'conto_finale' => ['Conto finale', 0, 1, 'F'],
    'collaudo' => ['Collaudo o certificato di regolare esecuzione', 0, 0, 'L'], 'saldo_certificato' => ['Certificato di pagamento della rata di saldo', 0, 1, 'F'],
    'saldo_incasso' => ['Incasso della rata di saldo', 0, 1, 'F'], 'svincolo' => ['Svincolo delle garanzie', 0, 0, ''], 'cel' => ['Certificato di esecuzione lavori (CEL)', 0, 1, 'L']];
/** Passi: codice => [nome, ordine, evento di partenza (o «stipula»), evento che lo chiude, giorni di base, campo del contratto con i giorni, riferimento, uno per ogni SAL, solo se il contratto chiede l'autorizzazione a fatturare].
 *  Giorni e riferimenti sono quelli della proposta discussa (D.Lgs. 36/2023 e allegato II.14), da verificare sul testo vigente prima di usarli nelle lettere; si cambiano dalla pagina. */
const FLU_PASSI = [
    'consegna' => ['Consegna dei lavori', 10, 'stipula', 'consegna', 45, 'consegna_giorni', 'allegato II.14, art. 3', 0, 0],
    'certificato' => ['Certificato di pagamento', 20, 'sal', 'certificato', 7, '', 'art. 125 c. 5', 1, 0],
    'autorizzazione' => ['Autorizzazione a fatturare', 25, 'sal', 'autorizzazione', 7, '', 'richiesta del committente', 1, 1],
    'pagamento' => ['Pagamento dell\'acconto', 30, 'sal', 'incasso', 30, 'pagamento_giorni', 'art. 125 c. 2; interessi: art. 125 c. 9 e D.Lgs. 231/2002', 1, 0],
    'conto_finale' => ['Conto finale', 40, 'ultimazione', 'conto_finale', 30, '', 'allegato II.14, art. 7 e 12', 0, 0],
    'collaudo' => ['Collaudo o CRE', 50, 'ultimazione', 'collaudo', 180, '', 'art. 116', 0, 0],
    'saldo_certificato' => ['Certificato della rata di saldo', 60, 'collaudo', 'saldo_certificato', 7, '', 'art. 125 c. 7', 0, 0],
    'saldo_pagamento' => ['Pagamento della rata di saldo', 70, 'saldo_certificato', 'saldo_incasso', 30, 'pagamento_giorni', 'art. 125 c. 7', 0, 0],
    'svincolo' => ['Svincolo delle garanzie', 80, 'collaudo', 'svincolo', 30, '', 'art. 117 (da verificare)', 0, 0],
    'cel' => ['Certificato di esecuzione lavori (CEL)', 90, 'collaudo', 'cel', 30, '', 'allegato II.12', 0, 0]];
/** Regole di base: passo => [[livello, giorni rispetto alla scadenza, destinatari]]. Destinatari interni: capo, contratti, amministrazione; esterni: rup, dl, sa. */
const FLU_REGOLE = [
    'consegna' => [[1, -15, 'capo,contratti'], [2, 0, 'rup,sa'], [3, 30, 'rup,sa']],
    'certificato' => [[1, 0, 'contratti'], [2, 1, 'rup']],
    'autorizzazione' => [[1, 0, 'contratti,amministrazione'], [2, 7, 'rup,dl']],
    'pagamento' => [[1, 0, 'amministrazione'], [2, 1, 'rup,sa'], [3, 30, 'rup,sa']],
    'conto_finale' => [[1, -25, 'contratti']],
    'collaudo' => [[1, -30, 'contratti'], [2, 0, 'rup,sa']],
    'saldo_certificato' => [[1, 0, 'contratti'], [2, 1, 'rup']],
    'saldo_pagamento' => [[1, 0, 'amministrazione'], [2, 1, 'rup,sa'], [3, 30, 'rup,sa']],
    'svincolo' => [[1, 0, 'amministrazione']],
    'cel' => [[1, 0, 'contratti'], [2, 0, 'rup,sa'], [2, 30, 'rup,sa'], [2, 60, 'rup,sa']]];
const FLU_LIVELLI = [1 => 'Promemoria interno', 2 => 'Sollecito formale', 3 => 'Messa in mora'];
const FLU_DEST = ['capo' => 'Capo cantiere', 'contratti' => 'Ufficio contratti', 'amministrazione' => 'Amministrazione', 'rup' => 'RUP', 'dl' => 'Direttore dei lavori', 'sa' => 'Stazione appaltante (PEC)'];
/** Segnaposto dei modelli di lettera. */
const FLU_SEGNAPOSTO = ['azienda' => 'nostra azienda', 'stazione' => 'stazione appaltante (committente)', 'pec_sa' => 'PEC della stazione appaltante', 'rup' => 'nome del RUP', 'dl' => 'nome del direttore dei lavori',
    'contratto' => 'codice e descrizione del contratto', 'codice_committente' => 'codice del committente', 'cig' => 'CIG', 'cup' => 'CUP', 'stipula' => 'data di stipula', 'repertorio' => 'repertorio',
    'evento' => 'evento da cui parte il termine', 'data_evento' => 'data di quell\'evento', 'numero' => 'numero (es. del SAL)', 'importo' => 'importo dell\'evento', 'scadenza' => 'data di scadenza',
    'giorni_ritardo' => 'giorni di ritardo', 'riferimento' => 'riferimento di legge del passo', 'oggi' => 'data di oggi'];

function flu_tabelle(PDO $pdo, string $T): void
{
    if (!colonna_esiste('str_appalto', 'autorizzazione_fatturare')) $pdo->exec("ALTER TABLE str_appalto ADD autorizzazione_fatturare TINYINT(1) NULL AFTER split_payment");   // per esempio Autostrade per l'Italia
    $pdo->exec("CREATE TABLE IF NOT EXISTS flu_passi (codice VARCHAR(20) NOT NULL PRIMARY KEY, nome VARCHAR(120) NOT NULL, ordine SMALLINT NOT NULL, parte_da VARCHAR(20) NOT NULL, chiuso_da VARCHAR(20) NOT NULL,
        giorni SMALLINT NOT NULL, campo_giorni VARCHAR(40) NOT NULL DEFAULT '', riferimento VARCHAR(200) NOT NULL DEFAULT '', per_sal TINYINT(1) NOT NULL DEFAULT 0, solo_autorizzazione TINYINT(1) NOT NULL DEFAULT 0,
        attivo TINYINT(1) NOT NULL DEFAULT 1) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS flu_modelli (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, passo VARCHAR(20) NOT NULL, livello TINYINT NOT NULL, nome VARCHAR(160) NOT NULL, oggetto VARCHAR(300) NOT NULL,
        testo TEXT NOT NULL, approvato_da VARCHAR(60) NOT NULL DEFAULT '', approvato_il DATETIME NULL, aggiornato DATETIME NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '', KEY k_flm (azienda_id, passo, livello),
        CONSTRAINT fk_flm_az FOREIGN KEY (azienda_id) REFERENCES aziende(id) ON DELETE CASCADE, CONSTRAINT fk_flm_p FOREIGN KEY (passo) REFERENCES flu_passi(codice)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS flu_regole (id INT AUTO_INCREMENT PRIMARY KEY, passo VARCHAR(20) NOT NULL, livello TINYINT NOT NULL, giorni SMALLINT NOT NULL, destinatari VARCHAR(120) NOT NULL,
        attiva TINYINT(1) NOT NULL DEFAULT 1, KEY k_flr (passo), CONSTRAINT fk_flr_p FOREIGN KEY (passo) REFERENCES flu_passi(codice) ON DELETE CASCADE, CONSTRAINT ck_flr_l CHECK (livello BETWEEN 1 AND 3)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS flu_eventi (id INT AUTO_INCREMENT PRIMARY KEY, aq_id INT NULL, att_id INT NULL, evento VARCHAR(20) NOT NULL, data DATE NOT NULL, numero VARCHAR(30) NOT NULL DEFAULT '',
        importo DECIMAL(14,2) NULL, sal_id INT NULL, allegato_id INT NULL, arc_posizione_id INT NULL, md_testa_id INT NULL, nota VARCHAR(500) NOT NULL DEFAULT '', creato DATETIME NOT NULL, creato_da VARCHAR(60) NOT NULL DEFAULT '',
        KEY k_fle_aq (aq_id, evento), KEY k_fle_att (att_id, evento), KEY k_fle_sal (sal_id),
        CONSTRAINT fk_fle_aq FOREIGN KEY (aq_id) REFERENCES str_accordi_quadro(id) ON DELETE CASCADE, CONSTRAINT fk_fle_att FOREIGN KEY (att_id) REFERENCES str_attuativi(id) ON DELETE CASCADE,
        CONSTRAINT fk_fle_sal FOREIGN KEY (sal_id) REFERENCES flu_eventi(id) ON DELETE SET NULL, CONSTRAINT fk_fle_all FOREIGN KEY (allegato_id) REFERENCES allegati(id) ON DELETE SET NULL,
        CONSTRAINT fk_fle_arc FOREIGN KEY (arc_posizione_id) REFERENCES arc_posizioni(id) ON DELETE SET NULL, CONSTRAINT fk_fle_md FOREIGN KEY (md_testa_id) REFERENCES md_teste(id) ON DELETE SET NULL,
        CONSTRAINT ck_fle_contr CHECK ((aq_id IS NULL) <> (att_id IS NULL))) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS flu_invii (id INT AUTO_INCREMENT PRIMARY KEY, chiave VARCHAR(120) NOT NULL, aq_id INT NULL, att_id INT NULL, passo VARCHAR(20) NOT NULL, livello TINYINT NOT NULL, regola_id INT NULL, evento_id INT NULL,
        scadenza DATE NOT NULL, stato VARCHAR(12) NOT NULL, destinatari VARCHAR(500) NOT NULL DEFAULT '', modello_id INT NULL, pec_id INT NULL, quando DATETIME NOT NULL, chi VARCHAR(60) NOT NULL DEFAULT '',
        UNIQUE KEY u_fli (chiave), KEY k_fli_q (quando), KEY k_fli_aq (aq_id), KEY k_fli_att (att_id),
        CONSTRAINT fk_fli_aq FOREIGN KEY (aq_id) REFERENCES str_accordi_quadro(id) ON DELETE CASCADE, CONSTRAINT fk_fli_att FOREIGN KEY (att_id) REFERENCES str_attuativi(id) ON DELETE CASCADE,
        CONSTRAINT fk_fli_ev FOREIGN KEY (evento_id) REFERENCES flu_eventi(id) ON DELETE CASCADE, CONSTRAINT fk_fli_r FOREIGN KEY (regola_id) REFERENCES flu_regole(id) ON DELETE SET NULL,
        CONSTRAINT fk_fli_m FOREIGN KEY (modello_id) REFERENCES flu_modelli(id) ON DELETE SET NULL, CONSTRAINT fk_fli_pec FOREIGN KEY (pec_id) REFERENCES pec_messaggi(id) ON DELETE SET NULL) $T");
    $st = $pdo->prepare('INSERT IGNORE INTO flu_passi (codice, nome, ordine, parte_da, chiuso_da, giorni, campo_giorni, riferimento, per_sal, solo_autorizzazione) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    foreach (FLU_PASSI as $c => $p) $st->execute(array_merge([$c], $p));
    if (!(int)$pdo->query('SELECT COUNT(*) FROM flu_regole')->fetchColumn()) { $st = $pdo->prepare('INSERT INTO flu_regole (passo, livello, giorni, destinatari) VALUES (?, ?, ?, ?)');
        foreach (FLU_REGOLE as $p => $L) foreach ($L as [$l, $g, $d]) $st->execute([$p, $l, $g, $d]); }
    if (!(int)$pdo->query('SELECT COUNT(*) FROM flu_modelli')->fetchColumn()) { $st = $pdo->prepare('INSERT INTO flu_modelli (azienda_id, passo, livello, nome, oggetto, testo) VALUES (?, ?, ?, ?, ?, ?)');
        foreach ($pdo->query('SELECT id FROM aziende')->fetchAll(PDO::FETCH_COLUMN) as $az) foreach (flu_modelli_base() as $m) $st->execute(array_merge([(int)$az], $m)); }
    if (tabella_esiste('menu_cfg')) $pdo->exec("INSERT IGNORE INTO menu_cfg (azienda_id, divisione_id, chiave, etichetta, padre, ordine, nascosta, aggiornato, aggiornato_da) SELECT azienda_id, divisione_id, 'strscadctr', '', padre, COALESCE(ordine, 0) + 1, 0, UTC_TIMESTAMP(), 'aggiornamento' FROM menu_cfg WHERE chiave = 'strcontratti'");
}
/** Bozze dei modelli: da far approvare all'amministratore delegato prima dell'uso. Il testo cita solo il riferimento del passo (da verificare) e i dati del contratto. */
function flu_modelli_base(): array
{
    $intest = "Spett.le {{stazione}}\nPEC {{pec_sa}}\nAlla c.a. del RUP {{rup}}\n\nOggetto: {{contratto}} – CIG {{cig}}";
    $firma = "\n\nDistinti saluti\n\n{{azienda}}";
    return [
        ['consegna', 2, 'Sollecito della consegna dei lavori', 'Sollecito consegna dei lavori – {{contratto}} – CIG {{cig}}', "$intest\n\nIl contratto in oggetto è stato stipulato il {{stipula}}. Alla data odierna non risulta ancora effettuata la consegna dei lavori, il cui termine è scaduto il {{scadenza}} ({{riferimento}}).\nVi chiediamo di comunicarci la data della consegna.$firma"],
        ['consegna', 3, 'Diffida per la mancata consegna dei lavori', 'Diffida – mancata consegna dei lavori – {{contratto}} – CIG {{cig}}', "$intest\n\nFacendo seguito al nostro sollecito, rileviamo che la consegna dei lavori non è ancora avvenuta, a {{giorni_ritardo}} giorni dalla scadenza del {{scadenza}} ({{riferimento}}).\nVi invitiamo a procedere alla consegna e ci riserviamo ogni diritto previsto dal contratto e dalla legge.$firma"],
        ['certificato', 2, 'Sollecito del certificato di pagamento', 'Sollecito certificato di pagamento SAL n. {{numero}} – {{contratto}} – CIG {{cig}}', "$intest\n\nIl SAL n. {{numero}} è stato adottato il {{data_evento}} per {{importo}}. Il certificato di pagamento non ci risulta ancora emesso; il termine è scaduto il {{scadenza}} ({{riferimento}}).\nVi chiediamo di provvedere.$firma"],
        ['autorizzazione', 2, 'Sollecito dell\'autorizzazione a fatturare', 'Sollecito autorizzazione a fatturare SAL n. {{numero}} – {{contratto}}', "$intest\n\nPer il SAL n. {{numero}} del {{data_evento}} ({{importo}}) non abbiamo ancora ricevuto l'autorizzazione a fatturare.\nVi chiediamo di trasmettercela per poter emettere la fattura.$firma"],
        ['pagamento', 2, 'Sollecito di pagamento dell\'acconto', 'Sollecito di pagamento SAL n. {{numero}} – {{contratto}} – CIG {{cig}}', "$intest\n\nIl pagamento relativo al SAL n. {{numero}} del {{data_evento}} ({{importo}}) era dovuto entro il {{scadenza}} ({{riferimento}}) e non risulta ancora eseguito.\nVi chiediamo di provvedere al pagamento.$firma"],
        ['pagamento', 3, 'Messa in mora per il pagamento dell\'acconto', 'Messa in mora – pagamento SAL n. {{numero}} – {{contratto}} – CIG {{cig}}', "$intest\n\nNonostante il nostro sollecito, il pagamento relativo al SAL n. {{numero}} del {{data_evento}} ({{importo}}), scaduto il {{scadenza}}, non è stato eseguito: sono trascorsi {{giorni_ritardo}} giorni.\nCon la presente Vi costituiamo in mora e Vi chiediamo il pagamento, oltre agli interessi per il ritardo ({{riferimento}}).$firma"],
        ['collaudo', 2, 'Sollecito del collaudo o del certificato di regolare esecuzione', 'Sollecito collaudo – {{contratto}} – CIG {{cig}}', "$intest\n\nI lavori sono stati ultimati il {{data_evento}}. Il collaudo (o il certificato di regolare esecuzione) non ci risulta ancora emesso; il termine è scaduto il {{scadenza}} ({{riferimento}}).\nVi chiediamo di comunicarci i tempi previsti.$firma"],
        ['saldo_certificato', 2, 'Sollecito del certificato della rata di saldo', 'Sollecito certificato rata di saldo – {{contratto}} – CIG {{cig}}', "$intest\n\nIl collaudo (o il certificato di regolare esecuzione) è del {{data_evento}}. Il certificato di pagamento della rata di saldo non ci risulta ancora emesso; il termine è scaduto il {{scadenza}} ({{riferimento}}).\nVi chiediamo di provvedere.$firma"],
        ['saldo_pagamento', 2, 'Sollecito di pagamento della rata di saldo', 'Sollecito pagamento rata di saldo – {{contratto}} – CIG {{cig}}', "$intest\n\nIl pagamento della rata di saldo ({{importo}}) era dovuto entro il {{scadenza}} ({{riferimento}}) e non risulta ancora eseguito.\nVi chiediamo di provvedere al pagamento.$firma"],
        ['saldo_pagamento', 3, 'Messa in mora per la rata di saldo', 'Messa in mora – rata di saldo – {{contratto}} – CIG {{cig}}', "$intest\n\nNonostante il nostro sollecito, il pagamento della rata di saldo ({{importo}}), scaduto il {{scadenza}}, non è stato eseguito: sono trascorsi {{giorni_ritardo}} giorni.\nCon la presente Vi costituiamo in mora e Vi chiediamo il pagamento, oltre agli interessi per il ritardo ({{riferimento}}).$firma"],
        ['cel', 2, 'Richiesta del certificato di esecuzione lavori', 'Richiesta CEL – {{contratto}} – CIG {{cig}}', "$intest\n\nI lavori in oggetto sono stati collaudati (o è stato emesso il certificato di regolare esecuzione) il {{data_evento}}.\nVi chiediamo di emettere il certificato di esecuzione lavori (CEL), necessario per la nostra qualificazione SOA ({{riferimento}}).$firma"],
    ];
}
function flu_attivo(): bool { return tabella_esiste('flu_eventi'); }

/* ---------------- calcolo delle scadenze ---------------- */

/** Parametri del contratto (dati dell'appalto con l'eredità dall'accordo quadro) e figure (contatti propri o dell'accordo quadro). */
function flu_parametri(string $t, int $id): array
{
    $V = apl_valori($t, $id)['valori']; $C = apl_contatti($t, $id);
    if ($t === 'att' && ($aq = (int)db()->query("SELECT COALESCE(aq_id, 0) FROM str_attuativi WHERE id = $id")->fetchColumn())) {
        $A = apl_valori('aq', $aq)['valori']; foreach ($V as $k => $v) if ($v === null) $V[$k] = $A[$k] ?? null; if (!$C) $C = apl_contatti('aq', $aq); }
    return ['valori' => $V, 'contatti' => $C];
}
/** Chiave di un invio: contratto, passo, regola, evento di partenza e scadenza (un invio per regola e scadenza). */
function flu_chiave(string $t, int $id, string $passo, int $regola, int $evento, string $scad): string { return "$t:$id|$passo|r$regola|e$evento|$scad"; }
function flu_g(string $data, int $g): string { return (new DateTimeImmutable($data))->modify(($g >= 0 ? '+' : '') . $g . ' days')->format('Y-m-d'); }
/** Scadenze dei contratti non conclusi dell'azienda (o di un solo contratto): per ogni passo aperto la scadenza, i giorni mancanti, i livelli già dovuti e gli invii fatti. */
function flu_scadenze(int $az, ?string $solo = null): array
{
    $pdo = db(); $oggi = (new DateTimeImmutable('now', new DateTimeZone('Europe/Rome')))->format('Y-m-d');
    $P = $pdo->query('SELECT * FROM flu_passi WHERE attivo = 1 ORDER BY ordine')->fetchAll(PDO::FETCH_UNIQUE);
    $R = []; foreach ($pdo->query('SELECT * FROM flu_regole WHERE attiva = 1 ORDER BY livello, giorni') as $r) $R[$r['passo']][] = $r;
    $K = $pdo->query("SELECT 'aq' t, a.id, a.codice, a.descrizione, a.cig, a.data_stipula, a.stato, c.ragione_sociale comm FROM str_accordi_quadro a LEFT JOIN clienti c ON c.id = a.committente_id WHERE a.azienda_id = $az AND a.stato <> 'concluso'
        UNION ALL SELECT 'att', a.id, a.codice, a.descrizione, a.cig, a.data_stipula, a.stato, c.ragione_sociale FROM str_attuativi a LEFT JOIN clienti c ON c.id = a.committente_id WHERE a.azienda_id = $az AND a.stato <> 'concluso'")->fetchAll();
    $E = []; foreach ($pdo->query('SELECT * FROM flu_eventi ORDER BY data, id') as $e) $E[$e['aq_id'] ? 'aq:' . $e['aq_id'] : 'att:' . $e['att_id']][] = $e;
    $I = []; foreach ($pdo->query('SELECT * FROM flu_invii') as $i) $I[($i['aq_id'] ? 'aq:' . $i['aq_id'] : 'att:' . $i['att_id']) . '|' . $i['passo'] . '|' . (int)$i['evento_id']][] = $i;
    $conAtt = array_flip($pdo->query('SELECT DISTINCT aq_id FROM str_attuativi WHERE aq_id IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN));   // l'accordo quadro con attuativi: la consegna è dei suoi attuativi
    $out = [];
    foreach ($K as $k) {
        $key = $k['t'] . ':' . $k['id']; if ($solo !== null && $solo !== $key) continue;
        $ev = $E[$key] ?? []; $par = null;
        $per = function (string $cod) use ($ev) { return array_values(array_filter($ev, fn($e) => $e['evento'] === $cod)); };
        foreach ($P as $pc => $p) {
            if ($pc === 'consegna' && $k['t'] === 'aq' && isset($conAtt[$k['id']])) continue;
            if ($p['solo_autorizzazione'] && !($par ??= flu_parametri($k['t'], (int)$k['id']))['valori']['autorizzazione_fatturare']) continue;
            $starts = $p['parte_da'] === 'stipula' ? ($k['data_stipula'] ? [['id' => 0, 'data' => $k['data_stipula'], 'numero' => '', 'importo' => null, 'evento' => 'stipula']] : []) : $per($p['parte_da']);
            if (!$p['per_sal'] && $starts) $starts = [end($starts)];   // l'ultimo evento di partenza (per esempio l'ultima ultimazione registrata)
            foreach ($starts as $s) {
                $chiusi = $per($p['chiuso_da']);
                $chiuso = $p['per_sal'] ? (bool)array_filter($chiusi, fn($c) => (int)$c['sal_id'] === (int)$s['id']) : (bool)array_filter($chiusi, fn($c) => $c['data'] >= $s['data']);
                if ($chiuso) continue;
                $g = (int)$p['giorni']; if ($p['campo_giorni'] !== '') { $par ??= flu_parametri($k['t'], (int)$k['id']); $x = $par['valori'][$p['campo_giorni']] ?? null; if ($x) $g = (int)$x; }
                $scad = flu_g($s['data'], $g); $manca = (int)(new DateTimeImmutable($oggi))->diff(new DateTimeImmutable($scad))->format('%r%a');
                $inv = $I[$key . '|' . $pc . '|' . (int)$s['id']] ?? [];
                $liv = []; foreach ($R[$pc] ?? [] as $r) { $quando = flu_g($scad, (int)$r['giorni']); $fatto = array_values(array_filter($inv, fn($i) => (int)$i['regola_id'] === (int)$r['id'] && $i['stato'] !== 'annullato'));
                    $liv[] = ['regola' => (int)$r['id'], 'livello' => (int)$r['livello'], 'quando' => $quando, 'dovuto' => $quando <= $oggi, 'destinatari' => $r['destinatari'],
                        'fatto' => $fatto ? ['stato' => $fatto[0]['stato'], 'quando' => $fatto[0]['quando'], 'chi' => $fatto[0]['chi'], 'pecId' => $fatto[0]['pec_id'] ? (int)$fatto[0]['pec_id'] : null] : null]; }
                $out[] = ['chiave' => $key, 'tipo' => $k['t'], 'id' => (int)$k['id'], 'codice' => $k['codice'], 'descrizione' => $k['descrizione'], 'committente' => $k['comm'] ?? '', 'cig' => $k['cig'],
                    'passo' => $pc, 'passoNome' => $p['nome'], 'riferimento' => $p['riferimento'], 'eventoId' => (int)$s['id'], 'evento' => $s['evento'], 'dataEvento' => $s['data'], 'numero' => $s['numero'],
                    'importo' => $s['importo'] === null ? null : (float)$s['importo'], 'giorni' => $g, 'scadenza' => $scad, 'mancano' => $manca, 'livelli' => $liv];
            }
        }
    }
    usort($out, fn($a, $b) => strcmp($a['scadenza'], $b['scadenza']));
    return $out;
}
/** Utenti destinatari interni: capo cantiere (dal contratto, se ha un utente), ufficio contratti e amministrazione (dalle impostazioni). */
function flu_utenti_interni(string $t, int $id, string $dest): array
{
    $cfg = json_decode(impostazione('flu_destinatari', '{}'), true) ?: []; $U = [];
    foreach (explode(',', $dest) as $d) {
        if ($d === 'capo') { $cap = flu_parametri($t, $id)['valori']['capo_cantiere_id'] ?? null; if ($cap) { $u = (int)db()->query("SELECT COALESCE(utente_id, 0) FROM dipendenti WHERE id = " . (int)$cap)->fetchColumn(); if ($u) $U[] = $u; } }
        elseif (in_array($d, ['contratti', 'amministrazione'], true)) foreach ((array)($cfg[$d] ?? []) as $u) $U[] = (int)$u;
    }
    return array_values(array_unique(array_filter($U)));
}
/** Promemoria interni (livello 1) dovuti e non ancora mandati: notifica ai destinatari interni. Una volta al giorno (cron o richieste al programma). */
function flu_promemoria(bool $forza = false): array
{
    if (!flu_attivo()) return []; $oggi = gmdate('Y-m-d');
    if (!$forza && impostazione('flu_promemoria_giorno', '') === $oggi) return ['saltato' => 1];
    db()->prepare("INSERT INTO impostazioni (chiave, valore) VALUES ('flu_promemoria_giorno', ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)")->execute([$oggi]);
    $n = 0; $ins = db()->prepare("INSERT IGNORE INTO flu_invii (chiave, aq_id, att_id, passo, livello, regola_id, evento_id, scadenza, stato, destinatari, quando, chi) VALUES (?, ?, ?, ?, 1, ?, ?, ?, 'inviato', ?, UTC_TIMESTAMP(), 'promemoria automatico')");
    foreach (db()->query('SELECT id FROM aziende')->fetchAll(PDO::FETCH_COLUMN) as $az) foreach (flu_scadenze((int)$az) as $s) foreach ($s['livelli'] as $l) {
        if ($l['livello'] !== 1 || !$l['dovuto'] || $l['fatto']) continue;
        $U = flu_utenti_interni($s['tipo'], $s['id'], $l['destinatari']);
        $ins->execute([flu_chiave($s['tipo'], $s['id'], $s['passo'], $l['regola'], $s['eventoId'], $s['scadenza']), $s['tipo'] === 'aq' ? $s['id'] : null, $s['tipo'] === 'att' ? $s['id'] : null, $s['passo'], $l['regola'], $s['eventoId'] ?: null, $s['scadenza'], implode(',', $U)]);
        if (!$ins->rowCount()) continue;
        $testo = ($s['tipo'] === 'aq' ? 'AQ ' : 'Att. ') . $s['codice'] . ': ' . $s['passoNome'] . ($s['numero'] ? ' (n. ' . $s['numero'] . ')' : '') . ($s['mancano'] < 0 ? ' scaduto il ' : ' scade il ') . date('d/m/Y', strtotime($s['scadenza']));
        if ($U) pec_notifica($U, (int)$az, '#strscadctr', $testo); $n++;
    }
    $r = 0; if (function_exists('ris_promemoria')) foreach (db()->query('SELECT id FROM aziende')->fetchAll(PDO::FETCH_COLUMN) as $az) { $r += ris_promemoria((int)$az, $ins); if (function_exists('qua_promemoria')) $r += qua_promemoria((int)$az, $ins); }   // v274: termini delle riserve; v276: scadenze dell'attestazione SOA
    return ['promemoria' => $n, 'riserve' => $r];
}

/* ---------------- lettere ---------------- */

function flu_eur(?float $v): string { return $v === null ? '' : number_format($v, 2, ',', '.') . ' €'; }
/** Compila il modello per una scadenza: testo e oggetto con i segnaposto sostituiti; destinatari esterni proposti dai contatti. */
function flu_lettera(int $az, string $chiave, string $passo, int $eventoId, int $modelloId): array
{
    $m = db()->query("SELECT * FROM flu_modelli WHERE id = $modelloId AND azienda_id = $az")->fetch() ?: errore('Modello non trovato.');
    if (!$m['approvato_il']) errore('Il modello «' . $m['nome'] . '» non è ancora approvato: va approvato prima dell\'uso.');
    $S = array_values(array_filter(flu_scadenze($az, $chiave), fn($s) => $s['passo'] === $passo && $s['eventoId'] === $eventoId)); if (!$S) errore('Scadenza non trovata (forse già chiusa).'); $s = $S[0];
    [$t, $id] = explode(':', $chiave); $id = (int)$id; $par = flu_parametri($t, $id); $V = $par['valori'];
    $k = db()->query('SELECT a.*, c.ragione_sociale comm, c.pec cpec FROM ' . ($t === 'aq' ? 'str_accordi_quadro' : 'str_attuativi') . " a LEFT JOIN clienti c ON c.id = a.committente_id WHERE a.id = $id")->fetch();
    $fig = fn(string $r) => (array_values(array_filter($par['contatti'], fn($c) => stripos($c['ruolo'], $r) === 0))[0] ?? null);
    $rup = $fig('RUP'); $dl = $fig('Direttore');
    $az_nome = (string)db()->query("SELECT nome FROM aziende WHERE id = $az")->fetchColumn();
    $mappa = ['azienda' => $az_nome, 'stazione' => $k['comm'] ?? '', 'pec_sa' => $V['pec_sa'] ?: ($k['cpec'] ?? ''), 'rup' => $rup['nome'] ?? '', 'dl' => $dl['nome'] ?? '',
        'contratto' => $k['codice'] . ' – ' . $k['descrizione'], 'codice_committente' => $k['codice_committente'] ?? '', 'cig' => $k['cig'] ?? '', 'cup' => $k['cup'] ?? '',
        'stipula' => $k['data_stipula'] ? date('d/m/Y', strtotime($k['data_stipula'])) : '', 'repertorio' => $V['repertorio'] ?? '', 'evento' => FLU_EVENTI[$s['evento']][0] ?? $s['evento'],
        'data_evento' => date('d/m/Y', strtotime($s['dataEvento'])), 'numero' => $s['numero'], 'importo' => flu_eur($s['importo']), 'scadenza' => date('d/m/Y', strtotime($s['scadenza'])),
        'giorni_ritardo' => (string)max(0, -$s['mancano']), 'riferimento' => $s['riferimento'], 'oggi' => date('d/m/Y')];
    $f = fn(string $x) => preg_replace_callback('/\{\{(\w+)\}\}/', fn($q) => array_key_exists($q[1], $mappa) ? (string)$mappa[$q[1]] : $q[0], $x);
    $mancano = array_keys(array_filter($mappa, fn($v, $kk) => $v === '' && str_contains($m['testo'] . $m['oggetto'], '{{' . $kk . '}}'), ARRAY_FILTER_USE_BOTH));
    $a = array_values(array_unique(array_filter([$mappa['pec_sa'], $rup['email'] ?? '', $dl['email'] ?? ''])));
    return ['oggetto' => $f($m['oggetto']), 'testo' => $f($m['testo']), 'a' => implode(', ', $a), 'mancano' => array_map(fn($x) => FLU_SEGNAPOSTO[$x] ?? $x, $mancano), 'collegamenti' => [['tipo' => $t, 'id' => $id]]];
}
/** Registra il sollecito preparato (prima dell'invio); il modulo PEC lo segna inviato quando parte. */
function flu_prepara(string $chiave, string $passo, int $eventoId, int $regolaId, int $modelloId, string $scadenza, string $chi): int
{
    [$t, $id] = explode(':', $chiave); $id = (int)$id; $liv = (int)db()->query("SELECT livello FROM flu_regole WHERE id = $regolaId")->fetchColumn() ?: errore('Regola non trovata.');
    db()->prepare("INSERT INTO flu_invii (chiave, aq_id, att_id, passo, livello, regola_id, evento_id, scadenza, stato, modello_id, quando, chi) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'preparato', ?, UTC_TIMESTAMP(), ?)
        ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id), stato = IF(stato = 'inviato', stato, 'preparato'), modello_id = VALUES(modello_id), quando = VALUES(quando), chi = VALUES(chi)")
        ->execute([flu_chiave($t, $id, $passo, $regolaId, $eventoId, $scadenza), $t === 'aq' ? $id : null, $t === 'att' ? $id : null, $passo, $liv, $regolaId, $eventoId ?: null, $scadenza, $modelloId, $chi]);
    return (int)db()->lastInsertId();
}

/* ---------------- eventi ---------------- */

function flu_eventi_contratto(string $t, int $id): array
{
    $st = db()->prepare('SELECT e.*, p.nome pnome, p.cartella_id FROM flu_eventi e LEFT JOIN arc_posizioni p ON p.id = e.arc_posizione_id WHERE e.' . ($t === 'aq' ? 'aq_id' : 'att_id') . ' = ? ORDER BY e.data, e.id'); $st->execute([$id]);
    return array_map(fn($e) => ['id' => (int)$e['id'], 'evento' => $e['evento'], 'data' => $e['data'], 'numero' => $e['numero'], 'importo' => $e['importo'] === null ? null : (float)$e['importo'], 'salId' => $e['sal_id'] ? (int)$e['sal_id'] : null,
        'file' => $e['arc_posizione_id'] ? ltrim(arc_percorso((int)$e['cartella_id']) . '\\' . $e['pnome'], '\\') : '', 'arcId' => $e['arc_posizione_id'] ? (int)$e['arc_posizione_id'] : null, 'nota' => $e['nota'], 'creatoDa' => $e['creato_da']], $st->fetchAll());
}
function flu_evento_salva(string $t, int $id, array $in, string $chi): int
{
    $ev = (string)($in['evento'] ?? ''); if (!isset(FLU_EVENTI[$ev])) errore('Evento non valido.');
    $d = (string)($in['data'] ?? ''); if (!preg_match('/^\d{4}-\d\d-\d\d$/', $d)) errore('Data non valida.');
    $imp = apl_num($in['importo'] ?? null, 'Importo', -999999999999, 999999999999); $col = $t === 'aq' ? 'aq_id' : 'att_id';
    $sal = (int)($in['salId'] ?? 0) ?: null; if ($sal && !db()->query("SELECT 1 FROM flu_eventi WHERE id = $sal AND evento = 'sal' AND $col = $id")->fetchColumn()) errore('SAL di riferimento non valido.');
    if (in_array($ev, ['certificato', 'autorizzazione', 'fattura', 'incasso'], true) && !$sal) errore('Indica a quale SAL si riferisce.');
    $arc = (int)($in['arcId'] ?? 0) ?: null; if ($arc && !db()->query("SELECT 1 FROM arc_posizioni WHERE id = $arc")->fetchColumn()) errore('File della cartella 150 non trovato.');
    $eid = (int)($in['id'] ?? 0);
    $v = [$ev, $d, mb_substr(trim((string)($in['numero'] ?? '')), 0, 30), $imp, $sal, $arc, mb_substr(trim((string)($in['nota'] ?? '')), 0, 500)];
    if ($eid) { $st = db()->prepare("UPDATE flu_eventi SET evento = ?, data = ?, numero = ?, importo = ?, sal_id = ?, arc_posizione_id = ? , nota = ? WHERE id = ? AND $col = ?"); $st->execute(array_merge($v, [$eid, $id])); if (!$st->rowCount() && !db()->query("SELECT 1 FROM flu_eventi WHERE id = $eid AND $col = $id")->fetchColumn()) errore('Evento non trovato.', 404); }
    else { db()->prepare("INSERT INTO flu_eventi ($col, evento, data, numero, importo, sal_id, arc_posizione_id, nota, creato, creato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)")->execute(array_merge([$id], $v, [$chi])); $eid = (int)db()->lastInsertId(); }
    registra('flu_evento', "$t $id: $ev $d");
    return $eid;
}
/** File della cartella 150 del contratto (per collegarli agli eventi), i più recenti prima; con una parola filtra per nome. */
function flu_file_contratto(string $t, int $id, string $q): array
{
    $ids = []; foreach (arc_albero() as $cid => [, , $aq, $att]) if (($t === 'aq' ? $aq : $att) === $id) $ids[] = $cid; if (!$ids) return [];
    $C = arc_sotto($ids); $W = 'p.cartella_id IN (' . implode(',', $C) . ')'; $P = [];
    if (trim($q) !== '') { $W .= ' AND p.nome COLLATE utf8mb4_unicode_ci LIKE ?'; $P[] = '%' . addcslashes(trim($q), '%_\\') . '%'; }
    $st = db()->prepare("SELECT p.id, p.cartella_id, p.nome, p.modificato FROM arc_posizioni p WHERE $W ORDER BY p.modificato DESC LIMIT 200"); $st->execute($P);
    return array_map(fn($r) => ['id' => (int)$r['id'], 'nome' => $r['nome'], 'cartella' => arc_percorso((int)$r['cartella_id']), 'sezione' => arc_sez((int)$r['cartella_id']), 'modificato' => $r['modificato']], $st->fetchAll());
}

/** v272: note operative dei contratti Strade: cosa resta da fare, con i numeri di oggi (archivio, dati ANAC, dati del contratto, scadenze). */
function ctr_note(int $az): array
{
    $pdo = db(); $n = fn(string $q) => (int)$pdo->query($q)->fetchColumn(); $N = [];
    if (arc_attivo()) { $g = $pdo->query('SELECT * FROM arc_giri ORDER BY id DESC LIMIT 1')->fetch() ?: [];
        $N['archivio'] = ['file' => $n('SELECT COUNT(*) FROM arc_posizioni'), 'daLeggere' => (int)($g['da_leggere'] ?? 0), 'inCorso' => ($g && $g['fine'] === null), 'agente' => impostazione('arc_agente', ''),
            'daCollegare' => count(arc_da_collegare($az)['cartelle'])]; }
    if (tabella_esiste('anac_cig')) { $c = ['soa' => 0, 'cpv' => 0, 'verifica' => 0, 'nonValido' => 0, 'nonTrovati' => 0];
        foreach (anac_dati($az)['contratti'] as $x) { if ($x['esito'] === 'cig_non_valido') { $c['nonValido']++; continue; } if ($x['esito'] === 'nessun_dato') { $c['nonTrovati']++; continue; }
            if (in_array($x['statoSoa'], ['da_applicare', 'diverso_aq'], true)) $c['soa']++; if (in_array($x['statoCpv'], ['da_applicare', 'diverso_aq'], true)) $c['cpv']++;
            if ($x['statoSoa'] === 'diverso' || $x['statoCpv'] === 'diverso' || $x['igsaAggiudicataria'] === false || ($x['cigAq'] && $x['cigAqNostro'] && $x['cigAq'] !== $x['cigAqNostro'])) $c['verifica']++; }
        $c['aggiudicatari'] = $n('SELECT COUNT(*) FROM anac_aggiudicatari'); $N['anac'] = $c; }
    $N['contratti'] = ['aqAspiSenzaAut' => $n("SELECT COUNT(*) FROM str_accordi_quadro a JOIN clienti c ON c.id = a.committente_id LEFT JOIN str_appalto p ON p.aq_id = a.id WHERE a.azienda_id = $az AND a.stato <> 'concluso' AND c.ragione_sociale LIKE '%autostrade per l%' AND p.autorizzazione_fatturare IS NULL"),
        'senzaDati' => $n("SELECT COUNT(*) FROM str_accordi_quadro a WHERE a.azienda_id = $az AND a.stato <> 'concluso' AND NOT EXISTS (SELECT 1 FROM str_appalto p WHERE p.aq_id = a.id)"),
        'senzaFigure' => $n("SELECT COUNT(*) FROM str_accordi_quadro a WHERE a.azienda_id = $az AND a.stato <> 'concluso' AND NOT EXISTS (SELECT 1 FROM contatti x WHERE x.tipo = 'str_aq' AND x.ref_id = a.id)")];
    if (flu_attivo()) { $cfg = json_decode(impostazione('flu_destinatari', '{}'), true) ?: []; $S = flu_scadenze($az);
        $N['scadenze'] = ['modelli' => $n("SELECT COUNT(*) FROM flu_modelli WHERE azienda_id = $az AND approvato_il IS NULL"), 'destinatari' => !empty($cfg['contratti']) && !empty($cfg['amministrazione']),
            'senzaEventi' => $n("SELECT (SELECT COUNT(*) FROM str_accordi_quadro a WHERE a.azienda_id = $az AND a.stato <> 'concluso' AND NOT EXISTS (SELECT 1 FROM flu_eventi e WHERE e.aq_id = a.id)) + (SELECT COUNT(*) FROM str_attuativi a WHERE a.azienda_id = $az AND a.stato <> 'concluso' AND NOT EXISTS (SELECT 1 FROM flu_eventi e WHERE e.att_id = a.id))"),
            'scaduti' => count(array_filter($S, fn($s) => $s['mancano'] < 0)), 'daPreparare' => count(array_filter($S, fn($s) => (bool)array_filter($s['livelli'], fn($l) => $l['livello'] > 1 && $l['dovuto'] && !$l['fatto'])))]; }
    if (function_exists('txt_attivo') && txt_attivo()) $N['testi'] = ['proposte' => $n("SELECT COUNT(*) FROM arc_estratti e LEFT JOIN str_accordi_quadro a ON a.id = e.aq_id LEFT JOIN str_attuativi t ON t.id = e.att_id WHERE e.stato = 'proposta' AND COALESCE(a.azienda_id, t.azienda_id) = $az"),
        'letti' => $n('SELECT COUNT(*) FROM arc_testi'), 'daLeggere' => txt_da_leggere(), 'versione' => (string)$pdo->query("SELECT versione FROM arc_giri ORDER BY id DESC LIMIT 1")->fetchColumn()];
    if (function_exists('qua_attivo') && qua_attivo()) { $Cq = qua_cel($az); $N['soa'] = ['attestazione' => (bool)qua_attestazioni($az), 'scadenze' => count(array_filter(qua_scadenze($az), fn($x) => $x['dovuto'])),
        'celSenzaRighe' => count(array_filter($Cq['cel'], fn($c) => !$c['righe'])), 'conclusiSenzaCel' => count($Cq['senzaCel'])]; }
    if (function_exists('ris_attivo') && ris_attivo()) { $S = ris_scadenze($az); $E = ris_elenco($az);
        $N['riserve'] = ['aperte' => count(array_filter($E['riserve'], fn($r) => $r['aperta'])), 'bozze' => count(array_filter($E['riserve'], fn($r) => $r['stato'] === 'bozza')),
            'termini' => count(array_filter($S, fn($x) => $x['mancano'] <= 7)), 'bonario' => count(array_filter($E['contratti'], fn($c) => $c['bonario']['raggiunta'])),
            'proposte' => tabella_esiste('ris_scarti') ? count(ris_proposte($az)) : 0, 'tasso' => ris_calcolo_par()['tasso_mora'] !== null]; }
    return $N;
}

/** v274 (fase 3b, passo 1): eventi proposti dai nomi dei file della cartella del contratto, senza leggere il contenuto. Solo proposte: si registrano a mano con il file collegato. */
const FLU_DA_NOME = [
    ['consegna', '/verbale\W*(di\W*)?consegna|consegna\W*(dei\W*)?lavori/i'], ['sospensione', '/verbale\W*(di\W*)?sospensione|sospensione\W*(dei\W*)?lavori/i'], ['ripresa', '/verbale\W*(di\W*)?ripresa|ripresa\W*(dei\W*)?lavori/i'],
    ['ultimazione', '/ultimazione/i'], ['conto_finale', '/conto\W*finale/i'], ['cel', '/\bC\.?E\.?L\b|certificat\w*\W*(di\W*)?esecuzione\W*(dei\W*)?lavori/i'],
    ['collaudo', '/\bcollaudo\b|\bC\.?R\.?E\b|regolare\W*esecuzione/i'], ['certificato', '/certificat\w*\W*(di\W*)?pagamento|\bC\.?D\.?P\b/i'], ['sal', '/(?:^|[\s_\-.(])S\.?A\.?L\.?\s*(?:n\.?|nr\.?|n°|num\.?)?\s*_?(\d{1,3})(?!\d)/i']];
function flu_proposte_file(string $t, int $id): array
{
    $ids = []; foreach (arc_albero() as $cid => [, , $aq, $att]) if (($t === 'aq' ? $aq : $att) === $id) $ids[] = $cid; if (!$ids) return [];
    $C = arc_sotto($ids); $col = $t === 'aq' ? 'aq_id' : 'att_id'; $pdo = db();
    $usati = array_flip($pdo->query("SELECT arc_posizione_id FROM flu_eventi WHERE arc_posizione_id IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN));
    $ev = $pdo->query("SELECT evento, data, numero FROM flu_eventi WHERE $col = $id")->fetchAll(); $yy = (int)gmdate('y') + 1; $out = []; $visti = [];
    foreach ($pdo->query('SELECT id, cartella_id, nome, modificato FROM arc_posizioni WHERE cartella_id IN (' . implode(',', $C) . ') ORDER BY nome') as $p) {
        if (isset($usati[$p['id']]) || !preg_match('/\.(pdf|p7m|docx?|xlsx?|tiff?)$/i', $p['nome'])) continue;
        $n = $p['nome']; $perc = arc_percorso((int)$p['cartella_id']); $sez = arc_sez((int)$p['cartella_id']);
        if (in_array($sez, ['A', 'B', 'H', 'N'], true) || preg_match('/subappalt|liberatoria|manleva|dichiarazion|richiest|bozza|fac\W?simile|modello|registro|ricevut|trasmission|comunicazion|riserv|libretto|fattur|\bFT\b|nota\W*(di\W*)?credito/i', $n . ' ' . (arc_albero()[(int)$p['cartella_id']][1] ?? ''))) continue;
        $tipo = null; $num = ''; foreach (FLU_DA_NOME as [$e, $re]) if (preg_match($re, $n, $m)) { $tipo = $e; $num = $e === 'sal' ? (string)(int)$m[1] : ''; break; }
        if (!$tipo) continue;
        if ($tipo === 'certificato' && preg_match('/(?:n\.?|nr\.?|n°|SAL)\s*_?(\d{1,3})(?!\d)/i', $n, $m)) $num = (string)(int)$m[1];
        $data = null; $b = preg_replace('/(\.(pdf|p7m|docx?|xlsx?|tiff?))+$/i', '', $n); $D = [];   // l'ultima data del nome (per un SAL «dal … al …» è la fine del periodo)
        preg_match_all('/(?<!\d)(20\d\d)([._\-])(\d{1,2})\2(\d{1,2})(?!\d)/', $b, $M, PREG_SET_ORDER | PREG_OFFSET_CAPTURE); foreach ($M as $m) $D[$m[0][1]] = [$m[1][0], $m[3][0], $m[4][0]];
        preg_match_all('/(?<!\d)(\d{1,2})([._\-])(\d{1,2})\2(20\d\d)(?!\d)/', $b, $M, PREG_SET_ORDER | PREG_OFFSET_CAPTURE); foreach ($M as $m) $D[$m[0][1]] = [$m[4][0], $m[3][0], $m[1][0]];
        if (!$D && preg_match_all('/(?<!\d)(\d\d)([._\-])(\d\d)\2(\d\d)(?!\d)/', $b, $M, PREG_SET_ORDER)) { $m = end($M);   // anno a due cifre: con i punti giorno.mese.anno, altrimenti anno-mese-giorno (es. 26-02-04) se plausibile
            $data = $m[2] === '.' ? ((int)$m[4] >= 15 && (int)$m[4] <= $yy ? ['20' . $m[4], $m[3], $m[1]] : null) : ((int)$m[1] >= 15 && (int)$m[1] <= $yy ? ['20' . $m[1], $m[3], $m[4]] : ((int)$m[4] >= 15 && (int)$m[4] <= $yy ? ['20' . $m[4], $m[3], $m[1]] : null)); }
        if ($D) { ksort($D); $data = end($D); }
        $data = $data && checkdate((int)$data[1], (int)$data[2], (int)$data[0]) ? sprintf('%04d-%02d-%02d', ...array_map('intval', $data)) : null;
        $gia = array_filter($ev, fn($e) => $e['evento'] === $tipo && ($num !== '' ? $e['numero'] === $num : ($data === null || $e['data'] === $data)));
        if ($gia) continue; $k = $tipo . '|' . $num . '|' . $data; if (isset($visti[$k])) continue; $visti[$k] = 1;
        $out[] = ['evento' => $tipo, 'numero' => $num, 'data' => $data, 'arcId' => (int)$p['id'], 'file' => ltrim($perc . '\\' . $n, '\\'), 'nome' => $n, 'modificato' => $p['modificato']];
        if (count($out) >= 100) break;
    }
    usort($out, fn($a, $b) => strcmp($a['data'] ?? '9', $b['data'] ?? '9')); return $out;
}
