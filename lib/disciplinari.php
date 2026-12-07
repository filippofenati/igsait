<?php
/**
 * v236 — Contestazioni disciplinari: dalla richiesta al provvedimento e alla verifica in busta paga (art. 7 L. 300/1970).
 * - Richiesta (capo cantiere, chi ha il permesso o il responsabile nell'organigramma aziendale): fatto, data e ora, luogo/cantiere, una o più persone (una pratica per persona).
 * - Chat della richiesta (ufficio personale, richiedente, direzione); allegati della richiesta (prove) e della pratica (ricevute, giustificazioni, documenti storici).
 * - Pratica: CCNL del rapporto alla data del fatto (proposto dal contratto), infrazioni e sanzioni del codice disciplinare del CCNL in tabella, precedenti (recidiva solo 2 anni).
 * - Lettere (contestazione, provvedimento, chiusura senza provvedimento): modello aziendale, bozza con l'IA solo su pulsante (lib/ia.php), approvazione e firma del legale
 *   rappresentante, stampa/Word, invio (consegna a mano, raccomandata, PEC, WhatsApp come anticipo con link personale), ricezione certa con prova: da lì partono i termini.
 * - Termini dal CCNL (giustificazioni, termine per il provvedimento) con avvisi; multa e sospensione restano «da verificare in busta» finché le paghe confermano il mese.
 * - Archivio storico: registro Excel e cartelle dei dipendenti (lib/modelli/cd_storico.json), file caricati dopo con il codice di importazione.
 */
if (!defined('PREVISTO')) exit;

const CD_FASI = ['richiesta' => 'Richiesta', 'in_carico' => 'Presa in carico', 'giustificazioni' => 'Attesa giustificazioni', 'provvedimento' => 'Provvedimento in corso',
    'paghe' => 'Da verificare in busta paga', 'chiusa' => 'Chiusa con provvedimento', 'archiviata' => 'Chiusa senza provvedimento', 'ritirata' => 'Ritirata'];
const CD_SANZIONI = ['rimprovero_verbale' => 'Rimprovero verbale', 'rimprovero_scritto' => 'Rimprovero scritto', 'multa' => 'Multa', 'sospensione' => 'Sospensione dal lavoro e dalla retribuzione',
    'licenziamento_preavviso' => 'Licenziamento con preavviso', 'licenziamento_gc' => 'Licenziamento per giusta causa'];
const CD_LETTERE = ['contestazione' => 'Contestazione di addebito', 'provvedimento' => 'Provvedimento disciplinare', 'chiusura' => 'Chiusura senza provvedimento'];
const CD_STATI_LETTERA = ['bozza' => 'Bozza', 'approvazione' => 'In approvazione', 'approvata' => 'Approvata', 'inviata' => 'Inviata', 'annullata' => 'Annullata'];
const CD_MODI = ['mano' => 'consegna a mano con firma per ricevuta', 'raccomandata' => 'raccomandata A/R', 'pec' => 'PEC', 'email' => 'email con conferma di lettura',
    'whatsapp' => 'WhatsApp (solo anticipo)', 'rifiuto' => 'rifiuto di ricevere (verbale con testimoni)'];
const CD_GIUST = ['nessuna' => 'Nessuna giustificazione nel termine', 'scritte' => 'Giustificazioni scritte', 'orali' => 'Audizione a voce', 'entrambe' => 'Scritte e audizione'];
const CD_CFG_BASE = ['legale' => 'Gian Marco Amadei', 'qualifica' => 'Legale rappresentante', 'luogo' => 'Ravenna', 'sede' => 'la sede di Ravenna',
    'contatti' => 'consegnandole all\'ufficio del personale, per email o PEC all\'ufficio del personale o con raccomandata', 'giorniAvviso' => 2, 'giorniPaghe' => 40];
/** Modelli delle lettere (testo modificabile nelle impostazioni). Segnaposto tra doppie graffe; {{corpo}} è il testo scritto per la pratica (a mano o con l'IA). */
const CD_MODELLI_BASE = [
    'contestazione' => "Con la presente {{azienda}}, in persona del legale rappresentante pro tempore {{legale}}, ai sensi e per gli effetti dell'art. 7 della Legge 20 maggio 1970, n. 300 e delle norme disciplinari del {{ccnl}} applicato al Suo rapporto di lavoro, Le contesta formalmente quanto segue.\n\n{{corpo}}\n\nI comportamenti descritti, ove confermati, integrano la violazione {{norme}} e costituiscono inadempimento degli obblighi di diligenza e di osservanza delle disposizioni impartite dal datore di lavoro di cui agli artt. 2104 e 2105 del Codice civile.{{recidiva}}{{cautelativa}}\n\nAi sensi del citato art. 7, Lei ha facoltà di presentare le Sue giustificazioni entro {{giorni}} giorni dal ricevimento della presente, per iscritto ({{contatti}}), oppure di chiedere, entro lo stesso termine, di essere sentito/a a voce, anche con l'assistenza di un rappresentante dell'associazione sindacale cui aderisce o conferisce mandato.\n\nDecorso tale termine, l'Azienda valuterà le giustificazioni eventualmente fornite e adotterà le determinazioni conseguenti, compresa l'eventuale applicazione di un provvedimento disciplinare.\n\nDistinti saluti.",
    'cautelativa' => "\n\nIn considerazione della gravità dei fatti e al solo fine di consentirne il compiuto accertamento, Lei è sospeso/a in via cautelativa dal servizio con effetto immediato e fino alla conclusione del procedimento disciplinare. La sospensione cautelativa non ha natura disciplinare e per il relativo periodo Le sarà corrisposta la normale retribuzione, salvo quanto previsto dal CCNL applicato.",
    'recidiva' => "\n\nSi richiamano altresì, anche ai fini della recidiva, i provvedimenti disciplinari adottati nei Suoi confronti negli ultimi due anni: {{elenco}}.",
    'provvedimento' => "Con riferimento alla contestazione di addebito disciplinare prot. {{protocollo}} del {{data_contestazione}}, da Lei ricevuta il {{data_ricezione}} ({{modo_ricezione}}), i cui contenuti si intendono qui integralmente richiamati, {{giustificazioni}}\n\n{{corpo}}\n\nTutto ciò premesso, valutati la natura e la gravità dei fatti e le circostanze in cui si sono verificati{{recidiva_p}}, l'Azienda Le commina il provvedimento disciplinare {{sanzione}}, ai sensi dell'art. 7 della Legge n. 300/1970 {{norme}}.\n\nLe ricordiamo che, ai sensi dell'art. 7, commi 6 e 7, della Legge n. 300/1970, entro venti giorni dal ricevimento della presente può promuovere, anche per mezzo dell'associazione sindacale alla quale aderisce o conferisce mandato, la costituzione di un collegio di conciliazione e arbitrato tramite l'Ispettorato territoriale del lavoro; in tal caso la sanzione resta sospesa fino alla pronuncia del collegio. Resta salva la facoltà di adire l'autorità giudiziaria.\n\nDistinti saluti.",
    'licenziamento' => "Con riferimento alla contestazione di addebito disciplinare prot. {{protocollo}} del {{data_contestazione}}, da Lei ricevuta il {{data_ricezione}} ({{modo_ricezione}}), i cui contenuti si intendono qui integralmente richiamati, {{giustificazioni}}\n\n{{corpo}}\n\nI fatti accertati, per la loro gravità, ledono irrimediabilmente il vincolo fiduciario e non consentono la prosecuzione, neppure provvisoria, del rapporto di lavoro. Pertanto l'Azienda Le comunica il licenziamento {{sanzione}}, ai sensi {{norme}}, con effetto dal ricevimento della presente.\n\nLe competenze di fine rapporto Le saranno corrisposte con le modalità e nei termini di legge e di contratto. La invitiamo a restituire entro tre giorni i beni aziendali in Suo possesso (mezzi, attrezzature, DPI, tesserini, chiavi).\n\nDistinti saluti.",
    'chiusura' => "Con riferimento alla contestazione di addebito disciplinare prot. {{protocollo}} del {{data_contestazione}}, da Lei ricevuta il {{data_ricezione}} ({{modo_ricezione}}), {{giustificazioni}}\n\nL'Azienda Le comunica che il procedimento disciplinare è chiuso senza l'adozione di alcun provvedimento.\n\n{{corpo}}\n\nDistinti saluti.",
];
const CD_OGGETTI = ['contestazione' => 'Contestazione di addebito disciplinare ai sensi dell\'art. 7 della Legge n. 300/1970', 'provvedimento' => 'Provvedimento disciplinare: {{sanzione_breve}}',
    'licenziamento' => 'Licenziamento {{sanzione_breve}}', 'chiusura' => 'Chiusura del procedimento disciplinare avviato con la contestazione del {{data_contestazione}}'];

/* ---------------- tabelle ---------------- */
function cd_tabelle(PDO $pdo, string $T): void
{
    $chi = "creato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, creato_da VARCHAR(60) NOT NULL DEFAULT '', aggiornato DATETIME NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT ''";
    ia_tabelle($pdo, $T);
    $pdo->exec("CREATE TABLE IF NOT EXISTS cd_ccnl (ccnl_id INT NOT NULL PRIMARY KEY, giorni_giust TINYINT NOT NULL DEFAULT 5, giorni_provv SMALLINT NULL, decorrenza VARCHAR(10) NOT NULL DEFAULT 'scadenza',
        multa_ore_max DECIMAL(4,1) NULL, sosp_giorni_max TINYINT NULL, articoli VARCHAR(255) NOT NULL DEFAULT '', note TEXT NULL, aggiornato DATETIME NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
        CONSTRAINT fk_cdc_ccnl FOREIGN KEY (ccnl_id) REFERENCES str_ccnl(id) ON DELETE CASCADE, CONSTRAINT ck_cdc_gg CHECK (giorni_giust >= 5), CONSTRAINT ck_cdc_dec CHECK (decorrenza IN ('scadenza', 'giust'))) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS cd_infrazioni (id INT AUTO_INCREMENT PRIMARY KEY, ccnl_id INT NOT NULL, articolo VARCHAR(60) NOT NULL DEFAULT '', testo VARCHAR(600) NOT NULL, sanzione VARCHAR(24) NOT NULL DEFAULT '',
        ordine SMALLINT NOT NULL DEFAULT 0, KEY k_cdi_ccnl (ccnl_id, ordine), CONSTRAINT fk_cdi_ccnl FOREIGN KEY (ccnl_id) REFERENCES str_ccnl(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS cd_richieste (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, anno SMALLINT NOT NULL, numero INT NOT NULL, richiedente VARCHAR(60) NOT NULL DEFAULT '',
        data_evento DATE NULL, ora_evento TIME NULL, luogo VARCHAR(200) NOT NULL DEFAULT '', cantiere_id INT NULL, fatto TEXT NULL, testimoni VARCHAR(400) NOT NULL DEFAULT '', prova_dati TINYINT(1) NOT NULL DEFAULT 0, $chi,
        UNIQUE KEY uk_cdr_num (azienda_id, anno, numero), KEY k_cdr_rich (richiedente), KEY k_cdr_k (cantiere_id),
        CONSTRAINT fk_cdr_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_cdr_k FOREIGN KEY (cantiere_id) REFERENCES cantieri(id) ON DELETE SET NULL,
        CONSTRAINT ck_b_cd_richieste_prova_dati CHECK (prova_dati IN (0, 1))) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS cd_pratiche (id INT AUTO_INCREMENT PRIMARY KEY, richiesta_id INT NOT NULL, dipendente_id INT NULL, nominativo VARCHAR(120) NOT NULL DEFAULT '', ccnl_id INT NULL,
        fase VARCHAR(16) NOT NULL DEFAULT 'richiesta', sosp_cautelativa TINYINT(1) NOT NULL DEFAULT 0, giust_tipo VARCHAR(10) NOT NULL DEFAULT '', giust_data DATE NULL, giust_testo TEXT NULL, audizione DATETIME NULL,
        sanzione VARCHAR(24) NOT NULL DEFAULT '', multa_ore DECIMAL(4,1) NULL, sosp_giorni TINYINT NULL, sosp_dal DATE NULL, sosp_al DATE NULL, paghe_mese CHAR(7) NULL, paghe_il DATETIME NULL, paghe_da VARCHAR(60) NOT NULL DEFAULT '',
        impugnata_il DATE NULL, note TEXT NULL, storico TINYINT(1) NOT NULL DEFAULT 0, $chi,
        KEY k_cdp_r (richiesta_id), KEY k_cdp_dip (dipendente_id), KEY k_cdp_fase (fase), KEY k_cdp_ccnl (ccnl_id),
        CONSTRAINT fk_cdp_r FOREIGN KEY (richiesta_id) REFERENCES cd_richieste(id) ON DELETE CASCADE, CONSTRAINT fk_cdp_dip FOREIGN KEY (dipendente_id) REFERENCES dipendenti(id),
        CONSTRAINT fk_cdp_ccnl FOREIGN KEY (ccnl_id) REFERENCES str_ccnl(id) ON DELETE SET NULL,
        CONSTRAINT ck_cdp_fase CHECK (fase IN ('richiesta', 'in_carico', 'giustificazioni', 'provvedimento', 'paghe', 'chiusa', 'archiviata', 'ritirata')),
        CONSTRAINT ck_cdp_san CHECK (sanzione IN ('', 'rimprovero_verbale', 'rimprovero_scritto', 'multa', 'sospensione', 'licenziamento_preavviso', 'licenziamento_gc')),
        CONSTRAINT ck_cdp_chi CHECK (dipendente_id IS NOT NULL OR nominativo <> ''), CONSTRAINT ck_b_cd_pratiche_storico CHECK (storico IN (0, 1)),
        CONSTRAINT ck_b_cd_pratiche_sosp_cautelativa CHECK (sosp_cautelativa IN (0, 1))) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS cd_lettere (id INT AUTO_INCREMENT PRIMARY KEY, pratica_id INT NOT NULL, tipo VARCHAR(14) NOT NULL, stato VARCHAR(12) NOT NULL DEFAULT 'bozza', oggetto VARCHAR(255) NOT NULL DEFAULT '',
        testo MEDIUMTEXT NULL, parere MEDIUMTEXT NULL, fonti TEXT NULL, data_lettera DATE NULL, approvata_da VARCHAR(60) NOT NULL DEFAULT '', approvata_il DATETIME NULL, inviata_il DATETIME NULL,
        canali VARCHAR(60) NOT NULL DEFAULT '', ricevuta_il DATE NULL, ricevuta_modo VARCHAR(12) NOT NULL DEFAULT '', token CHAR(40) NULL, letta_il DATETIME NULL, $chi,
        UNIQUE KEY uk_cdl_tok (token), KEY k_cdl_p (pratica_id, tipo), CONSTRAINT fk_cdl_p FOREIGN KEY (pratica_id) REFERENCES cd_pratiche(id) ON DELETE CASCADE,
        CONSTRAINT ck_cdl_tipo CHECK (tipo IN ('contestazione', 'provvedimento', 'chiusura')), CONSTRAINT ck_cdl_stato CHECK (stato IN ('bozza', 'approvazione', 'approvata', 'inviata', 'annullata'))) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS cd_messaggi (id INT AUTO_INCREMENT PRIMARY KEY, richiesta_id INT NOT NULL, utente VARCHAR(60) NOT NULL, testo TEXT NOT NULL, creato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY k_cdm_r (richiesta_id, id), CONSTRAINT fk_cdm_r FOREIGN KEY (richiesta_id) REFERENCES cd_richieste(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS cd_eventi (id INT AUTO_INCREMENT PRIMARY KEY, richiesta_id INT NOT NULL, pratica_id INT NULL, utente VARCHAR(60) NOT NULL DEFAULT '', evento VARCHAR(40) NOT NULL,
        dettaglio VARCHAR(500) NOT NULL DEFAULT '', creato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY k_cde_r (richiesta_id, id), KEY k_cde_p (pratica_id),
        CONSTRAINT fk_cde_r FOREIGN KEY (richiesta_id) REFERENCES cd_richieste(id) ON DELETE CASCADE, CONSTRAINT fk_cde_p FOREIGN KEY (pratica_id) REFERENCES cd_pratiche(id) ON DELETE CASCADE) $T");
    $t = $pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'allegati' AND COLUMN_NAME = 'tipo'")->fetchColumn();
    if ($t && str_starts_with($t, 'enum') && !str_contains($t, "'cd_pratica'")) $pdo->exec('ALTER TABLE allegati MODIFY tipo ' . substr($t, 0, -1) . ",'cd_richiesta','cd_pratica') NOT NULL");
    foreach ($pdo->query("SELECT DISTINCT azienda_id, divisione_id FROM menu_cfg")->fetchAll() as $x) {
        $a = (int)$x['azienda_id']; $dv = (int)$x['divisione_id'];
        $C = $pdo->query("SELECT chiave, padre, ordine FROM menu_cfg WHERE azienda_id = $a AND divisione_id = $dv")->fetchAll(PDO::FETCH_UNIQUE);
        if (isset($C['strdisc']) || !isset($C['strferie'])) continue;
        $pdo->prepare("INSERT INTO menu_cfg (azienda_id, divisione_id, chiave, etichetta, padre, ordine, nascosta, aggiornato, aggiornato_da) VALUES (?, ?, 'strdisc', '', ?, ?, 0, UTC_TIMESTAMP(), 'sistema')")
            ->execute([$a, $dv, $C['strferie']['padre'], (int)$C['strferie']['ordine'] + 3]);
    }
    cd_importa_storico($pdo);
}

/* ---------------- configurazione e permessi ---------------- */
function cd_cfg(int $az): array
{
    $c = json_decode(impostazione("cd_cfg_$az", ''), true); $c = is_array($c) ? $c : [];
    $o = array_replace(CD_CFG_BASE, array_intersect_key($c, CD_CFG_BASE));
    $o['modelli'] = array_replace(CD_MODELLI_BASE, array_intersect_key((array)($c['modelli'] ?? []), CD_MODELLI_BASE));
    $o['oggetti'] = array_replace(CD_OGGETTI, array_intersect_key((array)($c['oggetti'] ?? []), CD_OGGETTI));
    return $o;
}
/** Responsabile nell'organigramma aziendale (casella con «responsabile» spuntato) collegato all'utente. */
function cd_responsabile(array $u): bool
{
    static $c = []; $k = (int)$u['id'] . '|' . AZ(); if (isset($c[$k])) return $c[$k];
    $st = db()->prepare("SELECT 1 FROM org_nodi_persone p JOIN org_nodi n ON n.id = p.nodo_id JOIN org_schemi s ON s.id = n.schema_id JOIN dipendenti d ON d.id = p.dipendente_id
        WHERE p.responsabile = 1 AND s.tipo = 'aziendale' AND s.azienda_id = ? AND d.utente_id = ? AND d.stato <> 'cessato' LIMIT 1");
    $st->execute([AZ(), (int)$u['id']]); return $c[$k] = (bool)$st->fetchColumn();
}
function cd_ruolo(array $u): array
{
    $g = puo($u, 'str_disciplinari', 'M');
    return ['gestisce' => $g, 'legge' => $g || puo($u, 'str_disciplinari'), 'approva' => puo($u, 'str_disciplinari_approva', 'M'), 'paghe' => puo($u, 'str_disciplinari_paghe', 'M'),
        'richiede' => $g || puo($u, 'str_disciplinari_richiesta', 'M') || cd_responsabile($u)];
}
function cd_richiedi(array $u, string $cosa): array
{
    $R = cd_ruolo($u); if (empty($R[$cosa])) errore('Non hai il permesso per questa operazione sulle contestazioni disciplinari.', 403); return $R;
}
/** Utenti da avvisare: chi gestisce (personale), chi approva, chi fa le paghe. */
function cd_utenti(string $funz, ?int $az = null): array
{
    $div = divisione_di($az ?? AZ(), 'strade'); if (!$div) return []; $P = permessi_div($div); $U = [];
    foreach (db()->query("SELECT ua.utente_id, ua.ruolo FROM utenti_accessi ua JOIN utenti u ON u.id = ua.utente_id WHERE u.attivo = 1 AND ua.divisione_id = $div") as $x)
        if (($P[$x['ruolo']][$funz] ?? 'N') === 'M') $U[(int)$x['utente_id']] = 1;
    return array_keys($U);
}
function cd_notifica(array $utenti, string $testo, string $link, ?int $az = null): void
{
    $az ??= AZ(); $div = divisione_di($az, 'strade'); $ins = db()->prepare('INSERT INTO notifiche (utente_id, ts, azienda_id, divisione_id, link, testo) VALUES (?, UTC_TIMESTAMP(), ?, ?, ?, ?)');
    foreach (array_unique($utenti) as $i) if ($i) $ins->execute([$i, $az, $div, $link, mb_substr($testo, 0, 500)]);
}
function cd_utente_id(string $username): int { $st = db()->prepare('SELECT id FROM utenti WHERE username = ?'); $st->execute([$username]); return (int)$st->fetchColumn(); }
function cd_evento(int $rid, ?int $pid, string $chi, string $ev, string $det = ''): void
{
    db()->prepare('INSERT INTO cd_eventi (richiesta_id, pratica_id, utente, evento, dettaglio) VALUES (?, ?, ?, ?, ?)')->execute([$rid, $pid, mb_substr($chi, 0, 60), $ev, mb_substr($det, 0, 500)]);
}

/* ---------------- dati ---------------- */
function cd_protocollo(array $p): string { return 'CD ' . $p['anno'] . '/' . $p['numero'] . ($p['suff'] ?? ''); }
/** Termini della pratica (date ISO): scadenza delle giustificazioni, primo giorno utile e termine ultimo del provvedimento, impugnazione. */
function cd_termini(array $p, ?array $C, ?array $P, ?array $cc): array
{
    $o = ['scadGiust' => null, 'primoProvv' => null, 'termineProvv' => null, 'impugnazione' => null, 'giorniGiust' => (int)($cc['giorni_giust'] ?? 5), 'giorniProvv' => isset($cc['giorni_provv']) ? (int)$cc['giorni_provv'] : null];
    $d = fn(?string $x, int $n) => $x ? date('Y-m-d', strtotime("$x +$n days")) : null;
    if ($C && $C['ricevuta_il']) {
        $o['scadGiust'] = $d($C['ricevuta_il'], $o['giorniGiust']); $o['primoProvv'] = $d($o['scadGiust'], 1);
        if ($o['giorniProvv'] !== null) $o['termineProvv'] = $d(($cc['decorrenza'] ?? 'scadenza') === 'giust' && $p['giust_data'] ? max($p['giust_data'], $C['ricevuta_il']) : $o['scadGiust'], $o['giorniProvv']);
    }
    if ($P && $P['ricevuta_il'] && !str_starts_with((string)$p['sanzione'], 'licenziamento')) $o['impugnazione'] = $d($P['ricevuta_il'], 20);
    return $o;
}
/** CCNL proposto: dal contratto (assunzione con livello) in corso alla data. */
function cd_ccnl_proposto(int $dip, string $data): ?int
{
    $st = db()->prepare("SELECT l.ccnl_id FROM v_str_dip_doc d JOIN str_doc_tipi t ON t.id = d.tipo_id JOIN str_ccnl_livelli l ON l.id = d.ccnl_livello_id
        WHERE d.dipendente_id = ? AND t.speciale IN ('assunzione', 'variazione') AND (d.data IS NULL OR d.data <= ?) ORDER BY COALESCE(d.data, '1900-01-01') DESC, d.id DESC LIMIT 1");
    $st->execute([$dip, $data]); $x = $st->fetchColumn(); return $x ? (int)$x : null;
}
function cd_ccnl_nome(array $r): string { return trim(($r['cn'] ?? '') . (($r['cv'] ?? '') !== '' ? ' ' . $r['cv'] : '')); }
const CD_SEL = "SELECT p.*, r.anno, r.numero, r.richiedente, r.data_evento, r.ora_evento, r.luogo, r.cantiere_id, r.fatto, r.testimoni, r.prova_dati, r.azienda_id, r.creato rcreato,
    COALESCE(CONCAT(d.cognome, ' ', d.nome), p.nominativo) nome, d.stato dstato, c.nome cn, c.variante cv, k.codice kc,
    (SELECT COUNT(*) FROM cd_pratiche x WHERE x.richiesta_id = p.richiesta_id) nprat, (SELECT COUNT(*) FROM cd_pratiche x WHERE x.richiesta_id = p.richiesta_id AND x.id < p.id) prima
    FROM cd_pratiche p JOIN cd_richieste r ON r.id = p.richiesta_id LEFT JOIN dipendenti d ON d.id = p.dipendente_id LEFT JOIN str_ccnl c ON c.id = p.ccnl_id LEFT JOIN cantieri k ON k.id = r.cantiere_id";
function cd_json(array $p, array $L, ?array $cc): array
{
    $p['suff'] = (int)$p['nprat'] > 1 ? '-' . chr(65 + (int)$p['prima']) : '';
    $C = null; $P = null; $X = null; foreach ($L as $l) { if ($l['stato'] === 'annullata') continue; if ($l['tipo'] === 'contestazione') $C = $l; elseif ($l['tipo'] === 'provvedimento') $P = $l; else $X = $l; }
    return ['id' => (int)$p['id'], 'richiestaId' => (int)$p['richiesta_id'], 'aziendaId' => (int)$p['azienda_id'], 'protocollo' => cd_protocollo($p), 'dipendenteId' => (int)($p['dipendente_id'] ?? 0), 'nome' => (string)$p['nome'],
        'cessato' => ($p['dstato'] ?? '') === 'cessato' ? 1 : 0, 'ccnlId' => (int)($p['ccnl_id'] ?? 0), 'ccnl' => cd_ccnl_nome($p), 'fase' => $p['fase'], 'storico' => (int)$p['storico'],
        'dataEvento' => $p['data_evento'], 'oraEvento' => $p['ora_evento'] ? substr((string)$p['ora_evento'], 0, 5) : '', 'luogo' => $p['luogo'], 'cantiere' => $p['kc'] ?? '', 'cantiereId' => (int)($p['cantiere_id'] ?? 0),
        'fatto' => (string)$p['fatto'], 'testimoni' => $p['testimoni'], 'provaDati' => (int)$p['prova_dati'], 'richiedente' => $p['richiedente'], 'creato' => $p['rcreato'],
        'sospCautelativa' => (int)$p['sosp_cautelativa'], 'giustTipo' => $p['giust_tipo'], 'giustData' => $p['giust_data'], 'giustTesto' => (string)$p['giust_testo'], 'audizione' => $p['audizione'],
        'sanzione' => $p['sanzione'], 'multaOre' => $p['multa_ore'] !== null ? (float)$p['multa_ore'] : null, 'sospGiorni' => $p['sosp_giorni'] !== null ? (int)$p['sosp_giorni'] : null, 'sospDal' => $p['sosp_dal'], 'sospAl' => $p['sosp_al'],
        'pagheMese' => $p['paghe_mese'], 'pagheIl' => $p['paghe_il'], 'pagheDa' => $p['paghe_da'], 'impugnataIl' => $p['impugnata_il'], 'note' => (string)$p['note'],
        'contestazione' => $C ? cd_lettera_json($C) : null, 'provvedimento' => $P ? cd_lettera_json($P) : null, 'chiusura' => $X ? cd_lettera_json($X) : null,
        'termini' => cd_termini($p, $C, $P, $cc)];
}
function cd_lettera_json(array $l, bool $testo = false): array
{
    $o = ['id' => (int)$l['id'], 'tipo' => $l['tipo'], 'stato' => $l['stato'], 'oggetto' => $l['oggetto'], 'dataLettera' => $l['data_lettera'], 'approvataDa' => $l['approvata_da'], 'approvataIl' => $l['approvata_il'],
        'inviataIl' => $l['inviata_il'], 'canali' => array_values(array_filter(explode(',', (string)$l['canali']))), 'ricevutaIl' => $l['ricevuta_il'], 'ricevutaModo' => $l['ricevuta_modo'], 'lettaIl' => $l['letta_il'], 'conLink' => $l['token'] ? 1 : 0];
    if ($testo) $o += ['testo' => (string)$l['testo'], 'parere' => (string)$l['parere'], 'fonti' => json_decode((string)$l['fonti'], true) ?: []];
    return $o;
}
/** Pratiche visibili: tutte a chi legge le contestazioni; a chi fa le paghe quelle in verifica e chiuse con multa o sospensione; al richiedente le sue (senza bozze). */
function cd_elenco(array $u, string $w = '1=1', array $par = []): array
{
    $R = cd_ruolo($u); $az = AZ(); $x = "r.azienda_id = $az AND ($w)";
    if (!$R['legge']) { $c = ['r.richiedente = ?']; $par[] = $u['username']; if ($R['paghe']) $c[] = "(p.sanzione IN ('multa', 'sospensione') AND p.fase IN ('paghe', 'chiusa'))"; $x .= ' AND (' . implode(' OR ', $c) . ')'; }
    $st = db()->prepare(CD_SEL . " WHERE $x ORDER BY r.anno DESC, r.numero DESC, p.id"); $st->execute($par); $P = $st->fetchAll(); if (!$P) return [];
    $ids = implode(',', array_map(fn($p) => (int)$p['id'], $P)); $L = []; foreach (db()->query("SELECT id, pratica_id, tipo, stato, oggetto, data_lettera, approvata_da, approvata_il, inviata_il, canali, ricevuta_il, ricevuta_modo, token, letta_il FROM cd_lettere WHERE pratica_id IN ($ids) ORDER BY id") as $l) $L[(int)$l['pratica_id']][] = $l;
    $CC = []; foreach (db()->query('SELECT * FROM cd_ccnl') as $c) $CC[(int)$c['ccnl_id']] = $c;
    return array_map(function ($p) use ($L, $CC, $R) { $j = cd_json($p, $L[(int)$p['id']] ?? [], $CC[(int)($p['ccnl_id'] ?? 0)] ?? null);
        if (!$R['legge']) foreach (['contestazione', 'provvedimento', 'chiusura'] as $k) if ($j[$k] && $j[$k]['stato'] !== 'inviata') $j[$k] = ['stato' => 'in preparazione'];
        return $j; }, $P);
}
function cd_pratica_riga(int $pid): array
{
    $st = db()->prepare(CD_SEL . ' WHERE p.id = ? AND r.azienda_id = ?'); $st->execute([$pid, AZ()]); $p = $st->fetch(); if (!$p) errore('Pratica non trovata.', 404); return $p;
}
/** Pratica visibile all'utente (stesse regole dell'elenco). */
function cd_vedi(array $u, int $pid): array
{
    $L = cd_elenco($u, 'p.id = ?', [$pid]); if (!$L) errore('Pratica non trovata o non visibile.', 404); return $L[0];
}
/** Precedenti disciplinari del dipendente (escluse la pratica corrente), con il segno dei due anni per la recidiva. */
function cd_precedenti(int $dip, int $escl, string $rif): array
{
    if (!$dip) return [];
    $st = db()->prepare(CD_SEL . " WHERE p.dipendente_id = ? AND p.id <> ? ORDER BY r.data_evento DESC, p.id DESC"); $st->execute([$dip, $escl]); $O = [];
    foreach ($st as $p) { $l = db()->query("SELECT ricevuta_il, data_lettera FROM cd_lettere WHERE pratica_id = {$p['id']} AND tipo = 'provvedimento' AND stato <> 'annullata' ORDER BY id DESC LIMIT 1")->fetch();
        $dp = $l['ricevuta_il'] ?? $l['data_lettera'] ?? null;
        $O[] = ['id' => (int)$p['id'], 'protocollo' => cd_protocollo($p + ['suff' => '']), 'data' => $p['data_evento'], 'fatto' => mb_substr((string)$p['fatto'], 0, 400), 'fase' => $p['fase'], 'sanzione' => $p['sanzione'],
            'multaOre' => $p['multa_ore'] !== null ? (float)$p['multa_ore'] : null, 'sospGiorni' => $p['sosp_giorni'] !== null ? (int)$p['sosp_giorni'] : null, 'dataProvvedimento' => $dp,
            'recidiva' => $p['sanzione'] !== '' && $dp && $dp >= date('Y-m-d', strtotime("$rif -2 years")) ? 1 : 0, 'storico' => (int)$p['storico']]; }
    return $O;
}
function cd_codice(?int $ccnl): array
{
    if (!$ccnl) return ['cfg' => null, 'infrazioni' => []];
    $c = db()->query("SELECT * FROM cd_ccnl WHERE ccnl_id = $ccnl")->fetch() ?: null;
    return ['cfg' => $c ? ['giorniGiust' => (int)$c['giorni_giust'], 'giorniProvv' => $c['giorni_provv'] !== null ? (int)$c['giorni_provv'] : null, 'decorrenza' => $c['decorrenza'], 'multaOreMax' => $c['multa_ore_max'] !== null ? (float)$c['multa_ore_max'] : null,
        'sospGiorniMax' => $c['sosp_giorni_max'] !== null ? (int)$c['sosp_giorni_max'] : null, 'articoli' => $c['articoli'], 'note' => (string)$c['note']] : null,
        'infrazioni' => array_map(fn($i) => ['id' => (int)$i['id'], 'articolo' => $i['articolo'], 'testo' => $i['testo'], 'sanzione' => $i['sanzione']], db()->query("SELECT * FROM cd_infrazioni WHERE ccnl_id = $ccnl ORDER BY ordine, id")->fetchAll())];
}
/** Pratica completa: lettere con il testo, chat, eventi, precedenti, codice disciplinare, dati del dipendente. */
function cd_scheda(array $u, int $pid): array
{
    $j = cd_vedi($u, $pid); $R = cd_ruolo($u);
    $L = db()->query("SELECT * FROM cd_lettere WHERE pratica_id = $pid ORDER BY id")->fetchAll();
    $j['lettere'] = array_values(array_map(fn($l) => cd_lettera_json($l, true), array_filter($L, fn($l) => $R['legge'] || $l['stato'] === 'inviata')));
    $j['chat'] = array_map(fn($m) => ['id' => (int)$m['id'], 'utente' => $m['utente'], 'nome' => $m['un'] ?? $m['utente'], 'testo' => $m['testo'], 'creato' => $m['creato']],
        db()->query("SELECT m.*, u.nome un FROM cd_messaggi m LEFT JOIN utenti u ON u.username = m.utente WHERE m.richiesta_id = {$j['richiestaId']} ORDER BY m.id")->fetchAll());
    $j['eventi'] = $R['legge'] ? db()->query("SELECT e.utente, e.evento, e.dettaglio, e.creato, u.nome FROM cd_eventi e LEFT JOIN utenti u ON u.username = e.utente WHERE e.richiesta_id = {$j['richiestaId']} AND (e.pratica_id IS NULL OR e.pratica_id = $pid) ORDER BY e.id")->fetchAll() : [];
    $j['altre'] = array_map(fn($x) => ['id' => $x['id'], 'protocollo' => $x['protocollo'], 'nome' => $x['nome'], 'fase' => $x['fase']], cd_elenco($u, 'p.richiesta_id = ? AND p.id <> ?', [$j['richiestaId'], $pid]));
    if ($R['legge']) {
        $j['precedenti'] = cd_precedenti($j['dipendenteId'], $pid, $j['dataEvento'] ?: gmdate('Y-m-d'));
        $j['codice'] = cd_codice($j['ccnlId'] ?: null);
        // documenti disciplinari già nella scheda del dipendente (archivio del personale, tipo «Contestazioni…»): si mostrano qui, non si copiano
        $j['docScheda'] = $j['dipendenteId'] ? array_map(fn($d) => ['id' => (int)$d['id'], 'data' => $d['data'], 'descrizione' => (string)$d['descrizione'], 'allegati' => array_map(fn($a) => ['id' => (int)$a[0], 'nome' => $a[1]], array_map(fn($x) => explode('|', $x, 2), array_filter(explode('§', (string)$d['al']))))],
            db()->query("SELECT d.id, d.data, d.descrizione, GROUP_CONCAT(CONCAT(a.id, '|', a.nome) ORDER BY a.id SEPARATOR '§') al FROM v_str_dip_doc d JOIN str_doc_tipi t ON t.id = d.tipo_id LEFT JOIN allegati a ON a.tipo = 'str_dipdoc' AND a.ref_id = d.id
                WHERE d.dipendente_id = {$j['dipendenteId']} AND t.nome LIKE 'Contestazion%' GROUP BY d.id ORDER BY d.data DESC")->fetchAll()) : [];
        $j['ccnlProposto'] = $j['dipendenteId'] ? cd_ccnl_proposto($j['dipendenteId'], $j['dataEvento'] ?: gmdate('Y-m-d')) : null;
        if ($j['dipendenteId']) { $d = db()->query("SELECT d.*, m.valore mansione FROM dipendenti d LEFT JOIN str_tabelle m ON m.id = d.mansione_id WHERE d.id = {$j['dipendenteId']}")->fetch() ?: [];
            $j['dipendente'] = ['indirizzo' => trim(($d['indirizzo'] ?? '') . "\n" . trim(($d['cap'] ?? '') . ' ' . ($d['comune'] ?? '') . (($d['provincia'] ?? '') !== '' ? ' (' . $d['provincia'] . ')' : ''))), 'telefono' => (string)($d['telefono'] ?? ''),
                'email' => (string)($d['email'] ?? ''), 'mansione' => trim(($d['mansione'] ?? '') . (($d['dettagli_mansione'] ?? '') !== '' ? ' · ' . $d['dettagli_mansione'] : '')), 'sesso' => (string)($d['sesso'] ?? '')]; }
    }
    return $j;
}

/* ---------------- testi delle lettere ---------------- */
function cd_data_it(?string $d): string { return $d ? date('d/m/Y', strtotime($d)) : '____'; }
/** Testo della sanzione per la lettera. */
function cd_sanzione_testo(array $p, bool $breve = false): string
{
    $s = $p['sanzione'] ?? '';
    return match ($s) {
        'rimprovero_verbale' => $breve ? 'rimprovero verbale' : 'del rimprovero verbale',
        'rimprovero_scritto' => $breve ? 'rimprovero scritto' : 'del rimprovero scritto',
        'multa' => ($o = str_replace('.', ',', (string)(float)$p['multa_ore']) . ((float)$p['multa_ore'] == 1 ? ' ora' : ' ore')) && $breve ? 'multa di ' . $o : 'della multa pari a ' . $o . ' della retribuzione base, che sarà trattenuta dalla retribuzione del primo mese utile',
        'sospensione' => $breve ? 'sospensione di ' . (int)$p['sosp_giorni'] . ' giorni' : 'della sospensione dal lavoro e dalla retribuzione per ' . (int)$p['sosp_giorni'] . ' giorn' . ((int)$p['sosp_giorni'] === 1 ? 'o' : 'i') . ($p['sosp_dal'] ? ', dal ' . cd_data_it($p['sosp_dal']) . ($p['sosp_al'] && $p['sosp_al'] !== $p['sosp_dal'] ? ' al ' . cd_data_it($p['sosp_al']) : '') : ''),
        'licenziamento_gc' => 'per giusta causa',
        'licenziamento_preavviso' => $breve ? 'con preavviso' : 'con preavviso, per giustificato motivo soggettivo; il periodo di preavviso sarà quello previsto dal CCNL applicato',
        default => '',
    };
}
/** Segnaposto della pratica per i modelli. */
function cd_segnaposto(array $j, array $cfg, array $extra = []): array
{
    $C = $j['contestazione']; $gg = (int)($j['termini']['giorniGiust'] ?? 5);
    $giust = match ($j['giustTipo']) {
        'scritte' => 'esaminate le giustificazioni scritte da Lei presentate il ' . cd_data_it($j['giustData']) . ',',
        'orali' => 'sentito/a a voce il ' . cd_data_it($j['audizione'] ? substr($j['audizione'], 0, 10) : $j['giustData']) . ',',
        'entrambe' => 'esaminate le giustificazioni scritte presentate il ' . cd_data_it($j['giustData']) . ' e sentito/a a voce il ' . cd_data_it($j['audizione'] ? substr($j['audizione'], 0, 10) : null) . ',',
        default => 'decorso il termine di ' . $gg . ' giorni senza che siano pervenute Sue giustificazioni né richieste di audizione,',
    };
    return ['{{azienda}}' => nome_azienda($j['aziendaId']), '{{legale}}' => $cfg['legale'], '{{lavoratore}}' => $j['nome'], '{{ccnl}}' => $j['ccnl'] !== '' ? 'CCNL ' . $j['ccnl'] : 'CCNL', '{{giorni}}' => (string)$gg,
        '{{contatti}}' => $cfg['contatti'], '{{sede}}' => $cfg['sede'], '{{protocollo}}' => $j['protocollo'], '{{data_contestazione}}' => cd_data_it($C['dataLettera'] ?? null),
        '{{data_ricezione}}' => cd_data_it($C['ricevutaIl'] ?? null), '{{modo_ricezione}}' => CD_MODI[$C['ricevutaModo'] ?? ''] ?? '____', '{{giustificazioni}}' => $giust,
        '{{sanzione}}' => cd_sanzione_testo(['sanzione' => $j['sanzione'], 'multa_ore' => $j['multaOre'], 'sosp_giorni' => $j['sospGiorni'], 'sosp_dal' => $j['sospDal'], 'sosp_al' => $j['sospAl']]),
        '{{sanzione_breve}}' => cd_sanzione_testo(['sanzione' => $j['sanzione'], 'multa_ore' => $j['multaOre'], 'sosp_giorni' => $j['sospGiorni'], 'sosp_dal' => $j['sospDal'], 'sosp_al' => $j['sospAl']], true)] + $extra;
}
/** Testo completo della lettera dal modello: corpo (fatti o motivazione), norme, recidiva, sospensione cautelativa. */
function cd_componi(string $tipo, array $j, array $cfg, string $corpo, string $norme, array $recidiva): array
{
    $M = $cfg['modelli']; $mod = $tipo === 'provvedimento' && str_starts_with((string)$j['sanzione'], 'licenziamento') ? 'licenziamento' : $tipo;
    $el = implode('; ', array_map(fn($p) => cd_sanzione_testo(['sanzione' => $p['sanzione'], 'multa_ore' => $p['multaOre'], 'sosp_giorni' => $p['sospGiorni'], 'sosp_dal' => null, 'sosp_al' => null], true) . ' (' . $p['protocollo'] . ($p['dataProvvedimento'] ? ' del ' . cd_data_it($p['dataProvvedimento']) : '') . ')', $recidiva));
    $sp = cd_segnaposto($j, $cfg, ['{{corpo}}' => trim($corpo), '{{norme}}' => trim($norme) !== '' ? trim($norme) : ($tipo === 'contestazione' ? 'delle disposizioni contrattuali e aziendali sopra richiamate' : 'delle norme disciplinari del CCNL applicato'),
        '{{elenco}}' => $el, '{{recidiva}}' => $recidiva && $tipo === 'contestazione' ? strtr($M['recidiva'], ['{{elenco}}' => $el]) : '', '{{recidiva_p}}' => $recidiva ? ', nonché la recidiva rispetto ai provvedimenti già richiamati in sede di contestazione' : '',
        '{{cautelativa}}' => $tipo === 'contestazione' && $j['sospCautelativa'] ? $M['cautelativa'] : '']);
    if ($tipo === 'provvedimento' && $norme !== '') $sp['{{norme}}'] = 'e ' . $norme;
    $ogg = strtr($cfg['oggetti'][$mod] ?? '', $sp) . ($tipo === 'contestazione' && $j['sospCautelativa'] ? ' con contestuale sospensione cautelativa dal servizio' : '');
    return ['oggetto' => $ogg, 'testo' => preg_replace("/\n{3,}/", "\n\n", strtr($M[$mod], $sp))];
}
/** Intestazione e firme della lettera (luogo e data, destinatario, consegna, protocollo, oggetto; firma del legale rappresentante; ricevuta). */
function cd_lettera_parti(array $j, array $l, array $cfg): array
{
    $d = db()->query('SELECT * FROM dipendenti WHERE id = ' . (int)$j['dipendenteId'])->fetch() ?: [];
    $dest = [($d['sesso'] ?? '') === 'F' ? 'Gent.ma Sig.ra' : 'Egr. Sig.', mb_strtoupper($j['nome'])];
    if (!empty($d['indirizzo'])) $dest[] = $d['indirizzo']; $loc = trim(($d['cap'] ?? '') . ' ' . mb_strtoupper((string)($d['comune'] ?? '')) . (($d['provincia'] ?? '') !== '' ? ' (' . $d['provincia'] . ')' : '')); if ($loc !== '') $dest[] = $loc;
    $can = array_values(array_filter(explode(',', (string)$l['canali'])));
    $cons = $can ? mb_strtoupper(implode(' – ', array_map(fn($c) => ['mano' => 'Raccomandata a mano', 'raccomandata' => 'Raccomandata A/R', 'pec' => 'A mezzo PEC', 'email' => 'Via email', 'whatsapp' => 'Anticipata via WhatsApp', 'rifiuto' => 'Raccomandata a mano'][$c] ?? $c, $can))) : 'RACCOMANDATA A MANO';
    $firma = null;
    // firma stampata solo se ha approvato il legale rappresentante indicato nei modelli (altrimenti si firma a mano)
    $st = db()->prepare('SELECT nome FROM utenti WHERE username = ?'); $st->execute([$l['approvata_da']]); $chiNome = (string)$st->fetchColumn();
    if ($l['approvata_da'] !== '' && mb_strtolower(trim($chiNome)) === mb_strtolower(trim($cfg['legale']))) { $uid = cd_utente_id($l['approvata_da']); $a = $uid ? db()->query("SELECT file, mime FROM allegati WHERE tipo = 'str_hr_firma' AND ref_id = $uid ORDER BY id DESC LIMIT 1")->fetch() : null;
        if ($a && is_file(cartella_allegati() . '/' . $a['file'])) $firma = ['path' => cartella_allegati() . '/' . $a['file'], 'mime' => $a['mime']]; }
    return ['luogoData' => $cfg['luogo'] . ', ' . cd_data_it($l['data_lettera'] ?: gmdate('Y-m-d')), 'dest' => $dest, 'consegna' => $cons, 'prot' => 'Prot. ' . $j['protocollo'],
        'oggetto' => 'OGGETTO: ' . mb_strtoupper((string)$l['oggetto']), 'azienda' => nome_azienda($j['aziendaId']), 'qualifica' => $cfg['qualifica'], 'legale' => $cfg['legale'], 'firma' => $firma,
        'approvata' => in_array($l['stato'], ['approvata', 'inviata'], true)];
}
function cd_html(array $j, array $l, array $cfg, bool $pubblico = false): string
{
    $X = cd_lettera_parti($j, $l, $cfg); $h = fn($x) => htmlspecialchars((string)$x, ENT_QUOTES, 'UTF-8');
    $corpo = implode('', array_map(fn($r) => trim($r) === '' ? '' : '<p>' . $h($r) . '</p>', preg_split('/\n/', (string)$l['testo'])));
    $img = $X['firma'] && $X['approvata'] ? '<img src="data:' . $X['firma']['mime'] . ';base64,' . base64_encode((string)file_get_contents($X['firma']['path'])) . '" style="max-height:70px;max-width:220px;display:block;margin:2px 0 2px auto">' : '<br><br>';
    return '<!DOCTYPE html><html lang="it"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . $h($j['protocollo'] . ' ' . $j['nome']) . '</title><style>
      body{font:12.5pt/1.5 "Times New Roman",serif;max-width:800px;margin:20px auto;padding:0 22px;color:#000}p{margin:0 0 8px;text-align:justify}.dx{text-align:right}.dest{margin:18px 0 18px 55%}.dest p{margin:0;text-align:left}
      .ogg{font-weight:bold;margin:16px 0}.fir{text-align:right;margin-top:22px}.ric{margin-top:36px;border-top:1px dashed #999;padding-top:8px;font-size:11pt}.bozza{position:fixed;top:40%;left:0;right:0;text-align:center;font-size:90px;color:rgba(200,0,0,.12);transform:rotate(-25deg);pointer-events:none}
      .bar{position:sticky;top:0;background:#f3f5f6;padding:6px;border-bottom:1px solid #ccc;font:13px Arial,sans-serif;margin-bottom:10px}@media print{.bar{display:none}}</style></head><body>'
        . '<div class="bar"><button onclick="print()">Stampa / salva PDF</button></div>' . (!$X['approvata'] ? '<div class="bozza">BOZZA</div>' : '')
        . '<p class="dx">' . $h($X['luogoData']) . '</p><div class="dest">' . implode('', array_map(fn($r) => '<p>' . $h($r) . '</p>', $X['dest'])) . '</div>'
        . '<p><b>' . $h($X['consegna']) . '</b><br>' . $h($X['prot']) . '</p><p class="ogg">' . $h($X['oggetto']) . '</p>' . $corpo
        . '<div class="fir">' . $h($X['azienda']) . '<br>' . $h($X['qualifica']) . $img . $h($X['legale']) . '</div>'
        . (!$pubblico ? '<div class="ric">Per ricevuta: data ____________________ &nbsp; firma del lavoratore ________________________________</div>' : '') . '</body></html>';
}
/** Word con l'intestazione aziendale (modello delle lettere del personale). */
function cd_docx(array $j, array $l, array $cfg): string
{
    $X = cd_lettera_parti($j, $l, $cfg);
    $B = [['t' => 'testo', 'x' => ':: ' . $X['luogoData']]];
    $x = hr_docx_p($X['luogoData'], ['jc' => 'right']);
    foreach ($X['dest'] as $r) $x .= hr_docx_p($r, ['jc' => 'left', 'ind' => false, 'prima' => 0]);
    $x .= hr_docx_p($X['consegna'], ['b' => true, 'jc' => 'left', 'prima' => 240]) . hr_docx_p($X['prot'], ['jc' => 'left']) . hr_docx_p($X['oggetto'], ['b' => true, 'jc' => 'left', 'prima' => 200, 'dopo' => 200]);
    foreach (preg_split('/\n/', (string)$l['testo']) as $r) if (trim($r) !== '') $x .= hr_docx_p($r);
    $x .= hr_docx_p($X['azienda'], ['jc' => 'right', 'prima' => 300]) . hr_docx_p($X['qualifica'], ['jc' => 'right']);
    $img = $X['firma'] && $X['approvata'] ? $X['firma'] : null;
    if ($img) { $dim = @getimagesize($img['path']) ?: [400, 150]; $cx = 1700000; $cy = (int)round($cx * $dim[1] / max(1, $dim[0])); if ($cy > 800000) { $cx = (int)round($cx * 800000 / $cy); $cy = 800000; }
        $x .= str_replace('<w:p>', '<w:p><w:pPr><w:jc w:val="right"/></w:pPr>', hr_docx_img('rIdFirmaCD', $cx, $cy)); }
    else $x .= hr_docx_p('', ['dopo' => 300]);
    $x .= hr_docx_p($X['legale'], ['jc' => 'right']) . hr_docx_p('Per ricevuta: data ____________________   firma del lavoratore ________________________________', ['prima' => 600, 'jc' => 'left', 'sz' => 20]);
    $mod = __DIR__ . '/modelli/lettera_hr.docx'; if (!is_file($mod)) errore('Manca il modello Word lettera_hr.docx sul server.', 500);
    $tmp = tempnam(sys_get_temp_dir(), 'cd'); copy($mod, $tmp); $z = new ZipArchive(); if ($z->open($tmp) !== true) errore('Modello Word non leggibile.', 500);
    $z->addFromString('word/document.xml', str_replace('{{CORPO}}', $x, (string)$z->getFromName('word/document.xml')));
    $hx = fn(string $v) => htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    if (($hc = $z->getFromName('word/header1.xml')) !== false) $z->addFromString('word/header1.xml', strtr($hc, ['{{H1}}' => $hx(mb_strtoupper(CD_LETTERE[$l['tipo']])), '{{H2}}' => $hx($X['azienda'] . ' - ' . $j['nome']), '{{H3}}' => $hx($X['prot'])]));
    if ($img) { $ext = str_contains($img['mime'], 'png') ? 'png' : 'jpeg'; $z->addFromString("word/media/firma_cd.$ext", (string)file_get_contents($img['path']));
        $z->addFromString('word/_rels/document.xml.rels', str_replace('</Relationships>', '<Relationship Id="rIdFirmaCD" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/firma_cd.' . $ext . '"/></Relationships>', (string)$z->getFromName('word/_rels/document.xml.rels')));
        $ct = (string)$z->getFromName('[Content_Types].xml'); if (!str_contains($ct, 'Extension="' . $ext . '"')) $z->addFromString('[Content_Types].xml', str_replace('<Default Extension="xml"', '<Default Extension="' . $ext . '" ContentType="image/' . $ext . '"/><Default Extension="xml"', $ct)); }
    $z->close(); return $tmp;
}

/* ---------------- intelligenza artificiale (solo su pulsante) ---------------- */
/** Dati personali sostituiti: lavoratore, richiedente, altre persone della richiesta, dipendenti dell'azienda citati per nome. */
function cd_pseudo(array $j): array
{
    $M = []; $add = function (string $nome, string $seg) use (&$M) { $nome = trim($nome); if (mb_strlen($nome) < 4) return; $p = preg_split('/\s+/', $nome);
        $M[$nome] = $seg; if (count($p) >= 2) { $M[implode(' ', array_reverse($p))] = $seg; $M[$p[count($p) - 1] . ' ' . implode(' ', array_slice($p, 0, -1))] = $seg; } };
    $add($j['nome'], '[LAVORATORE]'); $i = 0;
    foreach (db()->query('SELECT COALESCE(CONCAT(d.cognome, \' \', d.nome), p.nominativo) n FROM cd_pratiche p LEFT JOIN dipendenti d ON d.id = p.dipendente_id WHERE p.richiesta_id = ' . (int)$j['richiestaId'] . ' AND p.id <> ' . (int)$j['id'])->fetchAll(PDO::FETCH_COLUMN) as $n) $add((string)$n, '[COLLEGA ' . ++$i . ']');
    $st = db()->prepare('SELECT nome FROM utenti WHERE username = ?'); $st->execute([$j['richiedente']]); $add((string)$st->fetchColumn(), '[RICHIEDENTE]');
    foreach (db()->query('SELECT cognome, nome FROM dipendenti WHERE azienda_id = ' . AZ()) as $d) { $n = trim($d['cognome'] . ' ' . $d['nome']); if (!isset($M[$n])) $add($n, '[PERSONA ' . ++$i . ']'); }
    uksort($M, fn($a, $b) => mb_strlen($b) <=> mb_strlen($a));
    return $M;
}
function cd_anonimizza(string $t, array $M): string { foreach ($M as $n => $s) $t = preg_replace('/\b' . preg_quote($n, '/') . '\b/iu', $s, $t); return $t; }
function cd_ripristina(string $t, array $M): string { $R = []; foreach ($M as $n => $s) if (!isset($R[$s])) $R[$s] = $n; return strtr($t, $R); }
/** Solo il corpo di una lettera (senza intestazione, destinatario, indirizzo e firme): per gli esempi di stile inviati all'IA. */
function cd_solo_corpo(string $t): string
{
    if (preg_match('/OGGETTO:[^\n]*\n(.*)$/su', $t, $m)) $t = $m[1];
    $t = preg_split('/\n\s*Distinti saluti/u', $t)[0];
    return trim(preg_replace(['/^[\s_\-]{5,}$/mu', "/\n{3,}/"], ['', "\n\n"], $t));
}
/** Bozza della contestazione o del provvedimento con l'IA (pulsante dell'utente). */
function cd_ia_bozza(array $u, int $pid, string $tipo, array $in): array
{
    $j = cd_scheda($u, $pid); $cfg = cd_cfg(AZ()); $M = cd_pseudo($j); $A = fn(string $t) => cd_anonimizza($t, $M);
    $cod = $j['codice']; $inf = array_map(fn($i) => ($i['articolo'] ? 'art. ' . $i['articolo'] . ': ' : '') . $i['testo'] . ($i['sanzione'] ? ' → ' . (CD_SANZIONI[$i['sanzione']] ?? $i['sanzione']) : ''), $cod['infrazioni']);
    $prec = array_map(fn($p) => cd_data_it($p['data']) . ': ' . $A($p['fatto']) . ' → ' . ($p['sanzione'] ? CD_SANZIONI[$p['sanzione']] . ($p['multaOre'] ? ' ' . $p['multaOre'] . ' ore' : '') . ($p['sospGiorni'] ? ' ' . $p['sospGiorni'] . ' giorni' : '') : 'nessun provvedimento') . ($p['recidiva'] ? ' [entro 2 anni]' : ' [oltre 2 anni: non vale per la recidiva]'), $j['precedenti']);
    $esempi = db()->query("SELECT l.testo FROM cd_lettere l JOIN cd_pratiche p ON p.id = l.pratica_id JOIN cd_richieste r ON r.id = p.richiesta_id WHERE r.azienda_id = " . AZ() . " AND l.tipo = " . db()->quote($tipo) . " AND l.stato IN ('approvata', 'inviata') AND l.pratica_id <> $pid ORDER BY l.id DESC LIMIT 2")->fetchAll(PDO::FETCH_COLUMN);
    $chat = implode("\n", array_map(fn($m) => '- ' . $A($m['testo']), $j['chat']));
    $dati = "AZIENDA: " . nome_azienda(AZ()) . " (lavori di manutenzione e segnaletica su strade e autostrade, cantieri mobili, anche notturni)\nCCNL applicato: " . ($j['ccnl'] ?: 'non indicato') . "\nMansione: " . ($j['dipendente']['mansione'] ?? '') .
        "\nDATA E ORA DEL FATTO: " . cd_data_it($j['dataEvento']) . ' ' . $j['oraEvento'] . "\nLUOGO: " . $A($j['luogo']) . ($j['cantiere'] ? ' (cantiere ' . $j['cantiere'] . ')' : '') .
        "\nFATTO RIFERITO DAL RICHIEDENTE:\n" . $A($j['fatto']) . "\nTESTIMONI: " . ($j['testimoni'] !== '' ? count(array_filter(preg_split('/[,;\n]| e /u', $j['testimoni']), fn($x) => trim($x) !== '')) . ' indicati dal richiedente (nomi non inviati)' : 'nessuno indicato') . ($j['provaDati'] ? "\nPROVA: dati GPS/telematici o di videosorveglianza (verificare informativa ai lavoratori e accordo/autorizzazione ex art. 4 L. 300/1970)" : '') .
        ($chat ? "\nCHIARIMENTI NELLA CHAT DELLA PRATICA:\n$chat" : '') . "\nCODICE DISCIPLINARE DEL CCNL (infrazioni previste):\n" . ($inf ? implode("\n", $inf) : 'non caricato nel programma: indicalo nelle avvertenze') .
        ($cod['cfg'] ? "\nTermine per le giustificazioni: {$cod['cfg']['giorniGiust']} giorni; termine per il provvedimento: " . ($cod['cfg']['giorniProvv'] ?? 'non indicato') . " giorni" : '') .
        "\nPRECEDENTI DISCIPLINARI:\n" . ($prec ? implode("\n", $prec) : 'nessuno') . "\nINDICAZIONI DELL'UFFICIO PERSONALE: " . $A((string)($in['indicazioni'] ?? ''));
    if ($tipo === 'provvedimento') {
        $dati .= "\nTESTO DELLA CONTESTAZIONE INVIATA:\n" . $A((string)(array_values(array_filter($j['lettere'], fn($l) => $l['tipo'] === 'contestazione' && $l['stato'] === 'inviata'))[0]['testo'] ?? '')) .
            "\nRICEZIONE: " . cd_data_it($j['contestazione']['ricevutaIl'] ?? null) . "\nGIUSTIFICAZIONI: " . (CD_GIUST[$j['giustTipo']] ?? 'non registrate') . ($j['giustData'] ? ' del ' . cd_data_it($j['giustData']) : '') . "\n" . $A($j['giustTesto']) .
            "\nSANZIONE CHE L'UFFICIO STA VALUTANDO: " . ($j['sanzione'] ? CD_SANZIONI[$j['sanzione']] . ($j['multaOre'] ? ' ' . $j['multaOre'] . ' ore' : '') . ($j['sospGiorni'] ? ' ' . $j['sospGiorni'] . ' giorni' : '') : 'da proporre');
    }
    if ($esempi) $dati .= "\nESEMPI DI STILE (lettere aziendali precedenti, solo per tono e lessico):\n" . implode("\n---\n", array_map(fn($e) => $A(mb_substr(cd_solo_corpo((string)$e), 0, 3000)), $esempi));
    $cosa = $tipo === 'contestazione'
        ? "Scrivi il CORPO della lettera di contestazione: la descrizione specifica, completa e cronologica dei fatti (data, ora, luogo, circostanze, chi li ha constatati, prove disponibili), senza valutazioni definitive di colpevolezza. In «norme» scrivi la frase che segue «integrano la violazione», ad esempio «dell'art. X del CCNL ... (descrizione) e della circolare aziendale n. ...». Non scrivere intestazione, premessa sull'art. 7, richiesta di giustificazioni, recidiva né saluti: li aggiunge il modello aziendale."
        : "Scrivi il CORPO della motivazione del provvedimento: sintesi dei fatti contestati, esame puntuale di ciascuna giustificazione (perché è accolta o non accolta), circostanze attenuanti o aggravanti, proporzionalità della sanzione proposta (o la sanzione che proponi, tra i codici ammessi). In «norme» scrivi l'articolo del CCNL che prevede la sanzione. Non scrivere premessa sulla contestazione, testo della sanzione, avviso di impugnazione né saluti: li aggiunge il modello aziendale.";
    $system = "Sei un avvocato giuslavorista italiano esperto di procedimenti disciplinari (art. 7 L. 300/1970, artt. 2104, 2105, 2106, 2119 c.c., L. 604/1966, CCNL di settore) e prepari bozze per l'ufficio del personale, che le controlla e le firma. Regole: scrivi in italiano formale e chiaro, frasi non troppo lunghe; usa solo i fatti forniti, non inventarne; se mancano elementi essenziali (data, ora, luogo, testimoni, prova, CCNL) segnalali nelle avvertenze; considera la recidiva solo per provvedimenti degli ultimi due anni; rispetta proporzionalità, specificità e immediatezza; se la prova deriva da GPS, telecamere o strumenti di controllo ricorda nelle avvertenze le condizioni dell'art. 4 L. 300/1970. Usa la ricerca web per verificare norme e giurisprudenza recenti; cita SOLO sentenze e fonti che hai effettivamente trovato con la ricerca, con il link; se non trovi giurisprudenza pertinente dillo. Le persone sono indicate come [LAVORATORE], [COLLEGA n], [PERSONA n], [RICHIEDENTE]: usa gli stessi segnaposto, non cercare dati personali. Rispondi SOLO con un oggetto JSON con queste chiavi: \"testo\" (stringa, il corpo richiesto, paragrafi separati da una riga vuota), \"norme\" (stringa), \"sanzione\" (uno tra: " . implode(', ', array_keys(CD_SANZIONI)) . "), \"parere\" (stringa, parere sintetico di massimo 250 parole: inquadramento, rischi, punti da verificare), \"fonti\" (array di oggetti {\"titolo\",\"url\",\"tipo\"} con tipo tra norma, ccnl, giurisprudenza, prassi), \"avvertenze\" (array di stringhe).";
    $r = ia_chiama($u, AZ(), $tipo === 'contestazione' ? 'cd_contestazione' : 'cd_provvedimento', $j['protocollo'], $system, [['type' => 'text', 'text' => $cosa . "\n\nDATI DELLA PRATICA:\n" . $dati]], true, 7000);
    $o = ia_json($r['testo']); if (!$o || !isset($o['testo'])) errore('L\'intelligenza artificiale non ha restituito una bozza leggibile: riprova.');
    $trovate = array_column($r['fonti'], 'url'); $F = [];
    foreach ((array)($o['fonti'] ?? []) as $f) { $url = (string)($f['url'] ?? ''); $F[] = ['titolo' => (string)($f['titolo'] ?? $url), 'url' => $url, 'tipo' => (string)($f['tipo'] ?? ''), 'verificata' => $url !== '' && in_array($url, $trovate, true) ? 1 : 0]; }
    $R = fn($t) => cd_ripristina((string)$t, $M);
    return ['corpo' => $R($o['testo']), 'norme' => $R($o['norme'] ?? ''), 'sanzione' => isset(CD_SANZIONI[$o['sanzione'] ?? '']) ? $o['sanzione'] : '', 'parere' => $R($o['parere'] ?? ''),
        'avvertenze' => array_map($R, (array)($o['avvertenze'] ?? [])), 'fonti' => $F, 'ricerche' => $r['fonti'], 'uso' => $r['uso']];
}
/** Codice disciplinare proposto dal PDF del CCNL (pulsante dell'utente). */
function cd_ia_ccnl(array $u, int $ccnl): array
{
    $c = db()->query("SELECT * FROM str_ccnl WHERE id = $ccnl AND azienda_id = " . AZ())->fetch(); if (!$c) errore('CCNL non trovato.', 404);
    $a = db()->query("SELECT * FROM allegati WHERE tipo = 'str_ccnl' AND ref_id = $ccnl AND mime = 'application/pdf' ORDER BY id DESC LIMIT 1")->fetch();
    if (!$a || !is_file(cartella_allegati() . '/' . $a['file'])) errore('Per questo CCNL non c\'è il PDF: caricalo in Personale → Tabelle → CCNL.');
    if ((int)$a['dimensione'] > 30 * 1024 * 1024) errore('Il PDF del CCNL è troppo grande per l\'invio (oltre 30 MB).');
    $system = "Sei un consulente del lavoro italiano. Dal testo del contratto collettivo allegato estrai le regole disciplinari. Rispondi SOLO con un oggetto JSON: {\"giorniGiust\": numero di giorni per le giustificazioni (minimo 5), \"giorniProvv\": giorni entro cui va adottato il provvedimento o null se il CCNL non lo dice, \"decorrenza\": \"scadenza\" se i giorni del provvedimento decorrono dalla scadenza del termine per le giustificazioni oppure \"giust\" se dalla presentazione delle giustificazioni, \"multaOreMax\": ore massime di multa, \"sospGiorniMax\": giorni massimi di sospensione, \"articoli\": articoli del CCNL sui provvedimenti disciplinari, \"note\": regole particolari (destinazione delle multe, sospensione cautelativa, recidiva, licenziamento) in poche righe, \"infrazioni\": [{\"articolo\",\"testo\" (descrizione sintetica dell'infrazione),\"sanzione\" (uno tra: " . implode(', ', array_keys(CD_SANZIONI)) . ")}]}. Se un'informazione non c'è nel testo, usa null e non inventarla.";
    $r = ia_chiama($u, AZ(), 'cd_ccnl', 'CCNL ' . $ccnl, $system, [['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => 'application/pdf', 'data' => base64_encode((string)file_get_contents(cartella_allegati() . '/' . $a['file']))]],
        ['type' => 'text', 'text' => 'CCNL: ' . $c['nome'] . ' ' . $c['variante'] . '. Estrai le regole disciplinari come richiesto.']], false, 8000);
    $o = ia_json($r['testo']); if (!$o) errore('L\'intelligenza artificiale non ha restituito dati leggibili: riprova.');
    return ['proposta' => $o, 'uso' => $r['uso']];
}

/* ---------------- avvisi ---------------- */
/** Una volta al giorno: giustificazioni scadute (si può decidere), termine del provvedimento vicino o superato, busta paga da verificare. */
function cd_avvisi(): void
{
    if (impostazione('cd_avvisi_giorno', '') === gmdate('Y-m-d') || !tabella_esiste('cd_pratiche')) return;
    db()->prepare("INSERT INTO impostazioni (chiave, valore) VALUES ('cd_avvisi_giorno', ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)")->execute([gmdate('Y-m-d')]);
    $oggi = gmdate('Y-m-d');
    foreach (db()->query("SELECT DISTINCT r.azienda_id FROM cd_pratiche p JOIN cd_richieste r ON r.id = p.richiesta_id WHERE p.fase IN ('giustificazioni', 'provvedimento', 'paghe')")->fetchAll(PDO::FETCH_COLUMN) as $az) {
        $az = (int)$az; $cfg = cd_cfg($az);
        $L = cd_elenco_sistema((int)$az); $m = []; $mp = [];
        foreach ($L as $p) { $T = $p['termini'];
            if ($p['fase'] === 'giustificazioni' && $T['scadGiust'] && $T['scadGiust'] < $oggi && $T['scadGiust'] >= date('Y-m-d', strtotime("$oggi -1 day"))) $m[] = "{$p['protocollo']} {$p['nome']}: scaduto il termine per le giustificazioni, si può decidere il provvedimento";
            if (in_array($p['fase'], ['giustificazioni', 'provvedimento'], true) && $T['termineProvv'] && $T['termineProvv'] >= $oggi && $T['termineProvv'] <= date('Y-m-d', strtotime("$oggi +{$cfg['giorniAvviso']} days"))) $m[] = "{$p['protocollo']} {$p['nome']}: il provvedimento va adottato entro il " . cd_data_it($T['termineProvv']);
            if ($p['fase'] === 'paghe' && ($p['provvedimento']['ricevutaIl'] ?? '') && $p['provvedimento']['ricevutaIl'] <= date('Y-m-d', strtotime("$oggi -{$cfg['giorniPaghe']} days"))) $mp[] = "{$p['protocollo']} {$p['nome']}";
        }
        if ($m) cd_notifica(cd_utenti('str_disciplinari', $az), 'Contestazioni disciplinari. ' . implode('. ', $m) . '.', '#strdisc', $az);
        if ($mp) cd_notifica(array_merge(cd_utenti('str_disciplinari_paghe', $az), cd_utenti('str_disciplinari', $az)), 'Contestazioni disciplinari: da verificare in busta paga da più di ' . $cfg['giorniPaghe'] . ' giorni: ' . implode(', ', $mp) . '.', '#strdisc', $az);
    }
}
function cd_elenco_sistema(int $az): array
{
    $st = db()->prepare(CD_SEL . " WHERE r.azienda_id = ? AND p.fase IN ('giustificazioni', 'provvedimento', 'paghe')"); $st->execute([$az]); $P = $st->fetchAll(); $O = [];
    $CC = []; foreach (db()->query('SELECT * FROM cd_ccnl') as $c) $CC[(int)$c['ccnl_id']] = $c;
    foreach ($P as $p) $O[] = cd_json($p, db()->query('SELECT * FROM cd_lettere WHERE pratica_id = ' . (int)$p['id'] . ' ORDER BY id')->fetchAll(), $CC[(int)($p['ccnl_id'] ?? 0)] ?? null);
    return $O;
}

/* ---------------- archivio storico ---------------- */
/** Una volta: pratiche dal registro Excel e dalle cartelle dei dipendenti (lib/modelli/cd_storico.json); i file si caricano dopo con il codice di importazione (import_file). */
function cd_importa_storico(PDO $pdo): void
{
    $f = __DIR__ . '/modelli/cd_storico.json'; if (!is_file($f) || impostazione('cd_import_storico', '') !== '') return;
    $J = json_decode((string)file_get_contents($f), true); if (!is_array($J)) return;
    $norm = fn(string $s) => preg_replace('/[^A-Z]/', '', strtoupper(iconv('UTF-8', 'ASCII//TRANSLIT', $s) ?: $s));
    // azienda: quella con più dipendenti riconosciuti
    $cnt = []; $D = [];
    foreach ($pdo->query('SELECT id, azienda_id, cognome, nome FROM dipendenti') as $d) { $D[] = $d + ['k1' => $norm($d['cognome'] . $d['nome']), 'k2' => $norm($d['nome'] . $d['cognome']), 't' => array_map($norm, preg_split('/[\s\-]+/', trim($d['cognome'] . ' ' . $d['nome'])))]; }
    $trova = function (array $nomi, ?int $az) use ($D, $norm): array {
        foreach ($nomi as $n) { $k = $norm($n); if ($k === '') continue; $c = array_values(array_filter($D, fn($d) => ($az === null || (int)$d['azienda_id'] === $az) && ($d['k1'] === $k || $d['k2'] === $k))); if (count($c) === 1) return [(int)$c[0]['id'], (int)$c[0]['azienda_id'], 'nome'];
            $t = array_values(array_filter(array_map($norm, preg_split('/[\s\-]+/', $n)))); if (count($t) < 2) continue;
            $c = array_values(array_filter($D, fn($d) => ($az === null || (int)$d['azienda_id'] === $az) && !array_diff($t, $d['t']))); if (count($c) === 1) return [(int)$c[0]['id'], (int)$c[0]['azienda_id'], 'parte del nome'];
            $c = array_values(array_filter($D, fn($d) => ($az === null || (int)$d['azienda_id'] === $az) && min(levenshtein($d['k1'], $k), levenshtein($d['k2'], $k)) <= 2));
            if (count($c) === 1) return [(int)$c[0]['id'], (int)$c[0]['azienda_id'], 'nome quasi uguale (' . $c[0]['cognome'] . ' ' . $c[0]['nome'] . ')']; }
        return [null, null, ''];
    };
    foreach ($J['pratiche'] as $p) { [, $a] = $trova($p['nomi'], null); if ($a) $cnt[$a] = ($cnt[$a] ?? 0) + 1; }
    if (!$cnt) return; arsort($cnt); $az = (int)array_key_first($cnt);
    $CC = []; foreach ($pdo->query("SELECT id, nome, variante FROM str_ccnl WHERE azienda_id = $az") as $c) $CC[$norm($c['nome'] . $c['variante'])] = (int)$c['id'];
    $ccnl = function (string $s) use ($CC, $norm) { $s = $norm(str_replace(['Metelmeccanica', 'Edile', 'Agricolo'], ['Metalmeccanica', 'Edilizia', 'Agricoltura'], $s)); return $CC[$s] ?? null; };
    $chi = 'importazione archivio storico'; $n = 0; $nf = 0; $nonAbb = []; $numeri = [];
    $insR = $pdo->prepare('INSERT INTO cd_richieste (azienda_id, anno, numero, richiedente, data_evento, luogo, fatto, creato, creato_da) VALUES (?, ?, ?, \'\', ?, \'\', ?, ?, ?)');
    $insP = $pdo->prepare('INSERT INTO cd_pratiche (richiesta_id, dipendente_id, nominativo, ccnl_id, fase, sosp_cautelativa, giust_tipo, giust_data, sanzione, multa_ore, sosp_giorni, note, storico, creato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)');
    $insL = $pdo->prepare('INSERT INTO cd_lettere (pratica_id, tipo, stato, oggetto, testo, data_lettera, approvata_da, inviata_il, canali, ricevuta_il, ricevuta_modo, creato_da) VALUES (?, ?, \'inviata\', ?, ?, ?, \'\', ?, \'\', ?, ?, ?)');
    $insF = $pdo->prepare('INSERT INTO import_file (k, azienda_id, doc_id, nome, dimensione, data_doc, percorso, creato, all_tipo, all_ref, creato_da) VALUES (?, ?, NULL, ?, ?, ?, ?, UTC_TIMESTAMP(), \'cd_pratica\', ?, ?) ON DUPLICATE KEY UPDATE all_ref = VALUES(all_ref)');
    $gia = $pdo->prepare("SELECT 1 FROM allegati WHERE tipo = 'str_dipdoc' AND nome = ? AND dimensione = ? LIMIT 1"); $nGia = 0;
    usort($J['pratiche'], fn($a, $b) => strcmp((string)$a['data'], (string)$b['data']));
    $tx = !$pdo->inTransaction(); if ($tx) $pdo->beginTransaction();
    foreach ($J['pratiche'] as $p) {
        [$dip, , $come] = $trova($p['nomi'], $az); if (!$dip) $nonAbb[] = $p['persona'];
        $anno = (int)substr((string)($p['data'] ?: '2026'), 0, 4); $numeri[$anno] = ($numeri[$anno] ?? 0) + 1;
        $insR->execute([$az, $anno, $numeri[$anno], $p['data'] ?: null, $p['fatto'] ?: ($p['registro']['descr'] ?? ''), ($p['data'] ?: gmdate('Y-m-d')) . ' 00:00:00', $chi]); $rid = (int)$pdo->lastInsertId();
        $note = trim('Pratica storica importata dall\'archivio (cartella «' . $p['persona'] . '»' . (!empty($p['registro']['prot']) ? ', n. ' . $p['registro']['prot'] . ' del registro Excel' : '') . ($come && $come !== 'nome' ? ', dipendente riconosciuto per ' . $come : '') . ').' . ($p['nota'] ? ' ' . $p['nota'] : ''));
        $insP->execute([$rid, $dip, $dip ? '' : $p['persona'], $ccnl((string)($p['registro']['ccnl'] ?? '')) ?? ($dip ? cd_ccnl_proposto($dip, $p['data'] ?: gmdate('Y-m-d')) : null), $p['fase'], (int)$p['sospCautelativa'], (string)($p['giust'] ?? ''), $p['giustData'] ?? null,
            (string)($p['sanzione']['tipo'] ?? ''), $p['sanzione']['ore'] ?? null, $p['sanzione']['giorni'] ?? null, $note, $chi]); $pid = (int)$pdo->lastInsertId();
        if (!empty($p['contestazione'])) $insL->execute([$pid, 'contestazione', mb_substr($p['contestazione']['oggetto'] ?: CD_OGGETTI['contestazione'], 0, 255), $p['contestazione']['testo'], $p['contestazione']['data'], $p['contestazione']['data'] ? $p['contestazione']['data'] . ' 00:00:00' : null, $p['ricezione'], $p['ricezioneModo'] ?? '', $chi]);
        foreach (['provvedimento', 'chiusura'] as $t) if (!empty($p[$t])) $insL->execute([$pid, $t, mb_substr((string)$p[$t]['oggetto'], 0, 255), $p[$t]['testo'], $p[$t]['data'], $p[$t]['data'] ? $p[$t]['data'] . ' 00:00:00' : null, $p[$t]['ricezione'] ?? null, '', $chi]);
        cd_evento($rid, $pid, $chi, 'storico', 'Importata dall\'archivio delle contestazioni (' . count($p['file']) . ' file)');
        foreach ($p['file'] as $x) { $gia->execute([$x['nome'], (int)$x['size']]); if ($gia->fetchColumn()) { $nGia++; continue; }   // già nella scheda del dipendente (archivio del personale): non si duplica
            $insF->execute([$x['k'], $az, mb_substr($x['nome'], 0, 200), (int)$x['size'], $x['data'], mb_substr('Contestazioni disciplinari/' . $x['percorso'], 0, 400), $pid, $chi]); $nf++; }
        $n++;
    }
    if ($tx) $pdo->commit();
    $pdo->prepare("INSERT INTO impostazioni (chiave, valore) VALUES ('cd_import_storico', ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)")->execute([gmdate('Y-m-d H:i') . " azienda $az: $n pratiche, $nf file ($nGia già nelle schede del personale)"]);
    $pdo->prepare("INSERT INTO registro (utente, azione, dettaglio) VALUES ('sistema', 'cd_import_storico', ?)")->execute([mb_substr("$n pratiche e $nf file dall'archivio storico; non in anagrafica: " . implode(', ', array_unique($nonAbb)), 0, 255)]);
}

/* ---------------- API ---------------- */
/** Testo pulito: spazi ai bordi, lunghezza massima, obbligatorio se richiesto. */
function cd_testo($v, int $max, bool $obbl, string $campo): string
{
    $s = trim(str_replace("\r", '', (string)($v ?? ''))); $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $s) ?? '';
    if ($obbl && $s === '') errore("Compila il campo $campo."); if (mb_strlen($s) > $max) errore("$campo: massimo $max caratteri.");
    return $s;
}
function cd_input_data(array $in, string $k, string $nome): ?string { return data_iso($in[$k] ?? '', $nome); }
function cd_api(string $a): void
{
    $u = str_richiedi(); $az = AZ();
    switch ($a) {
        case 'cd_dati':
            $R = cd_ruolo($u); if (!$R['legge'] && !$R['richiede'] && !$R['paghe']) errore('Non hai accesso alle contestazioni disciplinari.', 403);
            $cfg = cd_cfg($az);
            json_out(['ruolo' => $R, 'pratiche' => cd_elenco($u), 'fasi' => CD_FASI, 'sanzioni' => CD_SANZIONI, 'lettere' => CD_LETTERE, 'statiLettera' => CD_STATI_LETTERA, 'modi' => CD_MODI, 'giust' => CD_GIUST,
                'cfg' => $R['gestisce'] ? $cfg : ['legale' => $cfg['legale']], 'iaAttiva' => ['cd_contestazione' => ia_attivo('cd_contestazione'), 'cd_provvedimento' => ia_attivo('cd_provvedimento'), 'cd_ccnl' => ia_attivo('cd_ccnl')],
                'ccnl' => $R['legge'] ? db()->query("SELECT c.id, c.nome, c.variante, (SELECT COUNT(*) FROM allegati a WHERE a.tipo = 'str_ccnl' AND a.ref_id = c.id AND a.mime = 'application/pdf') pdf, (SELECT COUNT(*) FROM cd_infrazioni i WHERE i.ccnl_id = c.id) ninf, cc.giorni_giust, cc.giorni_provv
                    FROM str_ccnl c LEFT JOIN cd_ccnl cc ON cc.ccnl_id = c.id WHERE c.azienda_id = $az AND c.attivo = 1 ORDER BY c.nome, c.variante")->fetchAll() : [],
                'dipendenti' => array_map(fn($d) => ['id' => (int)$d['id'], 'nome' => trim($d['cognome'] . ' ' . $d['nome']), 'cessato' => $d['stato'] === 'cessato' ? 1 : 0], db()->query("SELECT id, cognome, nome, stato FROM v_dipendenti_strade WHERE azienda_id = $az ORDER BY stato = 'cessato', cognome, nome")->fetchAll()),
                'cantieri' => db()->query("SELECT id, codice, LEFT(descrizione, 80) descrizione FROM v_cantieri_strade WHERE azienda_id = $az AND attivo = 1 ORDER BY codice")->fetchAll()]);
        case 'cd_scheda':
            json_out(['pratica' => cd_scheda($u, (int)($_GET['id'] ?? 0))]);
        case 'cd_richiesta':
            // nuova richiesta di contestazione: una pratica per persona
            cd_richiedi($u, 'richiede'); $in = input();
            $dips = array_values(array_unique(array_filter(array_map('intval', (array)($in['dipendenti'] ?? [])))));
            if (!$dips) errore('Indica la persona (o le persone) a cui contestare il fatto.');
            foreach ($dips as $d) della_azienda('dipendenti', $d, 'Dipendente');
            $data = data_iso($in['dataEvento'] ?? '', 'Data del fatto') ?: errore('Indica la data del fatto.'); if ($data > gmdate('Y-m-d')) errore('La data del fatto non può essere futura.');
            $ora = preg_match('/^\d{2}:\d{2}$/', (string)($in['oraEvento'] ?? '')) ? $in['oraEvento'] . ':00' : null;
            $fatto = cd_testo($in['fatto'] ?? '', 8000, true, 'Esposizione del fatto'); if (mb_strlen($fatto) < 40) errore('Descrivi il fatto in modo preciso: cosa è successo, chi c\'era, come lo sai.');
            $k = (int)($in['cantiereId'] ?? 0) ?: null; if ($k) della_azienda('cantieri', $k, 'Cantiere');
            $pdo = db(); $pdo->beginTransaction(); $anno = (int)gmdate('Y');
            $num = (int)$pdo->query("SELECT COALESCE(MAX(numero), 0) + 1 FROM cd_richieste WHERE azienda_id = $az AND anno = $anno FOR UPDATE")->fetchColumn();
            $pdo->prepare('INSERT INTO cd_richieste (azienda_id, anno, numero, richiedente, data_evento, ora_evento, luogo, cantiere_id, fatto, testimoni, prova_dati, creato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$az, $anno, $num, $u['username'], $data, $ora, cd_testo($in['luogo'] ?? '', 200, false, 'Luogo'), $k, $fatto, cd_testo($in['testimoni'] ?? '', 400, false, 'Testimoni'), empty($in['provaDati']) ? 0 : 1, $u['username']]);
            $rid = (int)$pdo->lastInsertId(); $P = [];
            foreach ($dips as $d) { $pdo->prepare("INSERT INTO cd_pratiche (richiesta_id, dipendente_id, ccnl_id, fase, creato_da) VALUES (?, ?, ?, 'richiesta', ?)")->execute([$rid, $d, cd_ccnl_proposto($d, $data), $u['username']]); $P[] = (int)$pdo->lastInsertId(); }
            cd_evento($rid, null, $u['username'], 'richiesta', count($dips) . ' persone'); $pdo->commit();
            cd_notifica(cd_utenti('str_disciplinari'), "Nuova richiesta di contestazione disciplinare CD $anno/$num di {$u['nome']} (fatto del " . cd_data_it($data) . ').', '#strdisc/' . $P[0]);
            registra('cd_richiesta', "CD $anno/$num"); json_out(['ok' => true, 'id' => $P[0], 'richiestaId' => $rid]);
        case 'cd_messaggio':
            $in = input(); $j = cd_vedi($u, (int)($in['praticaId'] ?? 0)); $t = cd_testo($in['testo'] ?? '', 4000, true, 'Messaggio');
            db()->prepare('INSERT INTO cd_messaggi (richiesta_id, utente, testo) VALUES (?, ?, ?)')->execute([$j['richiestaId'], $u['username'], $t]);
            // avvisa gli altri partecipanti: richiedente, ufficio personale, chi approva (se la pratica è in approvazione o ha già scritto)
            $dest = array_merge([cd_utente_id($j['richiedente'])], cd_utenti('str_disciplinari'));
            if (($j['contestazione']['stato'] ?? '') === 'approvazione' || ($j['provvedimento']['stato'] ?? '') === 'approvazione') $dest = array_merge($dest, cd_utenti('str_disciplinari_approva'));
            foreach (db()->query("SELECT DISTINCT utente FROM cd_messaggi WHERE richiesta_id = {$j['richiestaId']}")->fetchAll(PDO::FETCH_COLUMN) as $x) $dest[] = cd_utente_id($x);
            cd_notifica(array_diff($dest, [(int)$u['id']]), "Contestazione {$j['protocollo']} ({$j['nome']}): nuovo messaggio di {$u['nome']}: " . mb_substr($t, 0, 200), '#strdisc/' . $j['id']);
            json_out(['ok' => true]);
        case 'cd_salva':
            // dati della pratica gestiti dall'ufficio personale (fase, CCNL, giustificazioni, sanzione, paghe, note)
            $R = cd_richiedi($u, 'gestisce'); $in = input(); $pid = (int)($in['id'] ?? 0); $p = cd_pratica_riga($pid); $rid = (int)$p['richiesta_id']; $S = []; $ev = [];
            if (array_key_exists('ccnlId', $in)) { $c = (int)$in['ccnlId'] ?: null; if ($c) della_azienda('str_ccnl', $c, 'CCNL'); $S['ccnl_id'] = $c; }
            foreach (['sospCautelativa' => 'sosp_cautelativa'] as $k => $col) if (array_key_exists($k, $in)) $S[$col] = empty($in[$k]) ? 0 : 1;
            if (array_key_exists('giustTipo', $in)) { $g = (string)$in['giustTipo']; if ($g !== '' && !isset(CD_GIUST[$g])) errore('Tipo di giustificazioni non valido.'); $S['giust_tipo'] = $g;
                $S['giust_data'] = cd_input_data($in, 'giustData', 'Data delle giustificazioni'); $S['giust_testo'] = cd_testo($in['giustTesto'] ?? '', 20000, false, 'Giustificazioni');
                $S['audizione'] = preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', (string)($in['audizione'] ?? '')) ? str_replace('T', ' ', $in['audizione']) . ':00' : null; }
            if (array_key_exists('sanzione', $in)) { $s = (string)$in['sanzione']; if ($s !== '' && !isset(CD_SANZIONI[$s])) errore('Sanzione non valida.'); $S['sanzione'] = $s;
                $cc = $p['ccnl_id'] ? db()->query('SELECT * FROM cd_ccnl WHERE ccnl_id = ' . (int)$p['ccnl_id'])->fetch() : null;
                $S['multa_ore'] = $s === 'multa' ? (float)str_replace(',', '.', (string)($in['multaOre'] ?? 0)) : null; $S['sosp_giorni'] = $s === 'sospensione' ? (int)($in['sospGiorni'] ?? 0) : null;
                if ($s === 'multa' && ($S['multa_ore'] <= 0 || $S['multa_ore'] > 4)) errore('La multa va da mezz\'ora a 4 ore di retribuzione base (art. 7 L. 300/1970).');
                if ($s === 'multa' && $cc && $cc['multa_ore_max'] !== null && $S['multa_ore'] > (float)$cc['multa_ore_max']) errore('Il CCNL prevede al massimo ' . (float)$cc['multa_ore_max'] . ' ore di multa.');
                if ($s === 'sospensione' && ($S['sosp_giorni'] < 1 || $S['sosp_giorni'] > 10)) errore('La sospensione va da 1 a 10 giorni (art. 7 L. 300/1970).');
                if ($s === 'sospensione' && $cc && $cc['sosp_giorni_max'] !== null && $S['sosp_giorni'] > (int)$cc['sosp_giorni_max']) errore('Il CCNL prevede al massimo ' . (int)$cc['sosp_giorni_max'] . ' giorni di sospensione.');
                $S['sosp_dal'] = $s === 'sospensione' ? cd_input_data($in, 'sospDal', 'Sospensione dal') : null; $S['sosp_al'] = $s === 'sospensione' ? cd_input_data($in, 'sospAl', 'Sospensione al') : null; }
            if (array_key_exists('note', $in)) $S['note'] = cd_testo($in['note'] ?? '', 8000, false, 'Note');
            if (array_key_exists('impugnataIl', $in)) $S['impugnata_il'] = cd_input_data($in, 'impugnataIl', 'Impugnazione');
            if (!empty($in['fase'])) { $f = (string)$in['fase']; if (!isset(CD_FASI[$f])) errore('Fase non valida.');
                $amm = ['richiesta' => ['in_carico', 'ritirata'], 'in_carico' => ['ritirata', 'richiesta'], 'giustificazioni' => ['provvedimento', 'archiviata'], 'provvedimento' => ['giustificazioni', 'archiviata'], 'paghe' => [], 'chiusa' => [], 'archiviata' => [], 'ritirata' => ['in_carico']];
                if ($f !== $p['fase'] && !in_array($f, $amm[$p['fase']] ?? [], true)) errore('Passaggio di fase non previsto: ' . CD_FASI[$p['fase']] . ' → ' . CD_FASI[$f] . '.');
                if ($f === 'provvedimento' && !db()->query("SELECT 1 FROM cd_lettere WHERE pratica_id = $pid AND tipo = 'contestazione' AND stato = 'inviata' AND ricevuta_il IS NOT NULL")->fetchColumn()) errore('Prima registra la ricezione della contestazione.');
                $S['fase'] = $f; $ev[] = 'fase: ' . CD_FASI[$f];
                if ($f === 'in_carico' && $p['fase'] === 'richiesta') cd_notifica([cd_utente_id($p['richiedente'])], 'La tua richiesta di contestazione ' . cd_protocollo($p + ['suff' => '']) . " ({$p['nome']}) è stata presa in carico dall'ufficio del personale.", '#strdisc/' . $pid);
                if ($f === 'ritirata') { if (trim((string)($in['motivo'] ?? '')) === '') errore('Scrivi perché la richiesta non procede.'); $ev[] = cd_testo($in['motivo'], 400, false, 'Motivo');
                    cd_notifica([cd_utente_id($p['richiedente'])], 'La richiesta di contestazione ' . cd_protocollo($p + ['suff' => '']) . " ({$p['nome']}) non procede: " . $in['motivo'], '#strdisc/' . $pid); } }
            if (!empty($in['pagheMese'])) { cd_richiedi($u, 'gestisce');
                if (!preg_match('/^\d{4}-\d{2}$/', (string)$in['pagheMese'])) errore('Indica il mese della busta paga.'); }
            if ($S) db()->prepare('UPDATE cd_pratiche SET ' . implode(', ', array_map(fn($c) => "$c = ?", array_keys($S))) . ', aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute(array_merge(array_values($S), [$u['username'], $pid]));
            if ($ev || $S) cd_evento($rid, $pid, $u['username'], 'pratica', implode('; ', $ev) ?: 'dati aggiornati');
            json_out(['ok' => true]);
        case 'cd_paghe':
            // l'ufficio paghe conferma il mese della busta in cui la multa o la sospensione è stata applicata
            cd_richiedi($u, 'paghe'); $in = input(); $pid = (int)($in['id'] ?? 0); $p = cd_pratica_riga($pid);
            if ($p['fase'] !== 'paghe') errore('La pratica non è da verificare in busta paga.');
            if (!preg_match('/^\d{4}-\d{2}$/', (string)($in['mese'] ?? ''))) errore('Indica il mese della busta paga.');
            db()->prepare("UPDATE cd_pratiche SET paghe_mese = ?, paghe_il = UTC_TIMESTAMP(), paghe_da = ?, fase = 'chiusa', aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?")->execute([$in['mese'], $u['username'], $u['username'], $pid]);
            cd_evento((int)$p['richiesta_id'], $pid, $u['username'], 'paghe', 'applicata nella busta di ' . $in['mese']); cd_notifica(cd_utenti('str_disciplinari'), cd_protocollo($p + ['suff' => '']) . " {$p['nome']}: provvedimento applicato nella busta di {$in['mese']}.", '#strdisc/' . $pid);
            json_out(['ok' => true]);
        case 'cd_lettera_salva':
            // nuova lettera dal modello o modifica del testo (solo bozza); con «approvazione» va al legale rappresentante
            cd_richiedi($u, 'gestisce'); $in = input(); $pid = (int)($in['praticaId'] ?? 0); $j = cd_scheda($u, $pid); $cfg = cd_cfg($az); $id = (int)($in['id'] ?? 0);
            $tipo = (string)($in['tipo'] ?? ''); if (!isset(CD_LETTERE[$tipo])) errore('Tipo di lettera non valido.');
            if ($tipo !== 'contestazione' && !(($j['contestazione']['ricevutaIl'] ?? null))) errore('Prima registra la ricezione della contestazione.');
            if ($tipo === 'provvedimento' && $j['sanzione'] === '') errore('Scegli prima la sanzione.');
            if ($tipo === 'contestazione' && !$j['dipendenteId']) errore('La pratica non ha un dipendente in anagrafica.');
            if ($id) { $l = db()->query("SELECT * FROM cd_lettere WHERE id = $id AND pratica_id = $pid")->fetch(); if (!$l) errore('Lettera non trovata.', 404); if ($l['stato'] !== 'bozza') errore('La lettera non è più in bozza: per cambiarla rimettila in bozza.'); }
            elseif (db()->query("SELECT 1 FROM cd_lettere WHERE pratica_id = $pid AND tipo = " . db()->quote($tipo) . " AND stato <> 'annullata'")->fetchColumn()) errore('La pratica ha già questa lettera: annulla quella vecchia per rifarla.');
            if (!empty($in['componi'])) { $rec = array_values(array_filter($j['precedenti'] ?? [], fn($p) => $p['recidiva'] && in_array($p['id'], array_map('intval', (array)($in['recidiva'] ?? [])), true)));
                $X = cd_componi($tipo, $j, $cfg, (string)($in['corpo'] ?? ''), (string)($in['norme'] ?? ''), $rec); $ogg = $X['oggetto']; $txt = $X['testo']; }
            else { $ogg = cd_testo($in['oggetto'] ?? '', 255, true, 'Oggetto'); $txt = cd_testo($in['testo'] ?? '', 60000, true, 'Testo'); }
            if (preg_match('/\{\{|\[(LAVORATORE|COLLEGA|PERSONA|RICHIEDENTE)/', $txt)) errore('Nel testo ci sono ancora segnaposto da completare ({{…}} o [LAVORATORE]…).');
            $V = ['oggetto' => mb_substr($ogg, 0, 255), 'testo' => $txt];
            if (array_key_exists('parere', $in)) { $V['parere'] = cd_testo($in['parere'] ?? '', 20000, false, 'Parere'); $V['fonti'] = json_encode(array_values((array)($in['fonti'] ?? [])), JSON_UNESCAPED_UNICODE); }
            if ($id) db()->prepare('UPDATE cd_lettere SET ' . implode(', ', array_map(fn($c) => "$c = ?", array_keys($V))) . ', aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute(array_merge(array_values($V), [$u['username'], $id]));
            else { db()->prepare('INSERT INTO cd_lettere (pratica_id, tipo, ' . implode(', ', array_keys($V)) . ', creato_da) VALUES (?, ?' . str_repeat(', ?', count($V)) . ', ?)')->execute(array_merge([$pid, $tipo], array_values($V), [$u['username']])); $id = (int)db()->lastInsertId();
                if ($j['fase'] === 'richiesta') db()->exec("UPDATE cd_pratiche SET fase = 'in_carico' WHERE id = $pid"); }
            cd_evento($j['richiestaId'], $pid, $u['username'], 'lettera', CD_LETTERE[$tipo] . ': testo salvato'); json_out(['ok' => true, 'id' => $id]);
        case 'cd_lettera_stato':
            // bozza → approvazione (personale) → approvata (legale rappresentante) o di nuovo bozza con la nota; annullata
            $in = input(); $id = (int)($in['id'] ?? 0); $l = db()->query("SELECT l.*, p.richiesta_id FROM cd_lettere l JOIN cd_pratiche p ON p.id = l.pratica_id JOIN cd_richieste r ON r.id = p.richiesta_id WHERE l.id = $id AND r.azienda_id = $az")->fetch();
            if (!$l) errore('Lettera non trovata.', 404); $pid = (int)$l['pratica_id']; $j = cd_vedi($u, $pid); $nuovo = (string)($in['stato'] ?? ''); $R = cd_ruolo($u);
            $ok = ['bozza>approvazione' => 'gestisce', 'approvazione>approvata' => 'approva', 'approvazione>bozza' => 'gestisce', 'approvata>bozza' => 'gestisce', 'bozza>annullata' => 'gestisce', 'approvazione>annullata' => 'gestisce', 'approvata>annullata' => 'gestisce'];
            $chiave = $l['stato'] . '>' . $nuovo; if (!isset($ok[$chiave])) errore('Passaggio non previsto: ' . (CD_STATI_LETTERA[$l['stato']] ?? $l['stato']) . ' → ' . (CD_STATI_LETTERA[$nuovo] ?? $nuovo) . '.');
            if ($chiave === 'approvazione>bozza' && $R['approva']) $ok[$chiave] = 'approva';
            if (empty($R[$ok[$chiave]])) errore($ok[$chiave] === 'approva' ? 'L\'approvazione spetta al legale rappresentante.' : 'Non hai il permesso.', 403);
            $nota = cd_testo($in['nota'] ?? '', 2000, false, 'Nota');
            if ($nuovo === 'approvata') db()->prepare("UPDATE cd_lettere SET stato = 'approvata', approvata_da = ?, approvata_il = UTC_TIMESTAMP(), data_lettera = COALESCE(data_lettera, CURDATE()) WHERE id = ?")->execute([$u['username'], $id]);
            else db()->prepare("UPDATE cd_lettere SET stato = ?, approvata_da = IF(? = 'bozza', '', approvata_da), approvata_il = IF(? = 'bozza', NULL, approvata_il) WHERE id = ?")->execute([$nuovo, $nuovo, $nuovo, $id]);
            if ($nota !== '') db()->prepare('INSERT INTO cd_messaggi (richiesta_id, utente, testo) VALUES (?, ?, ?)')->execute([(int)$l['richiesta_id'], $u['username'], CD_LETTERE[$l['tipo']] . ': ' . $nota]);
            cd_evento((int)$l['richiesta_id'], $pid, $u['username'], 'lettera', CD_LETTERE[$l['tipo']] . ': ' . CD_STATI_LETTERA[$nuovo] . ($nota !== '' ? " ($nota)" : ''));
            if ($nuovo === 'approvazione') cd_notifica(cd_utenti('str_disciplinari_approva'), CD_LETTERE[$l['tipo']] . " {$j['protocollo']} ({$j['nome']}) da approvare.", '#strdisc/' . $pid);
            if ($nuovo === 'approvata' || ($chiave === 'approvazione>bozza' && $R['approva'])) cd_notifica(cd_utenti('str_disciplinari'), CD_LETTERE[$l['tipo']] . " {$j['protocollo']} ({$j['nome']}): " . ($nuovo === 'approvata' ? 'approvata, si può inviare.' : 'rimandata in bozza. ' . $nota), '#strdisc/' . $pid);
            json_out(['ok' => true]);
        case 'cd_invio':
            // invio della lettera approvata: canali scelti; per WhatsApp il link personale al documento (letto/non letto)
            cd_richiedi($u, 'gestisce'); $in = input(); $id = (int)($in['id'] ?? 0); $l = db()->query("SELECT l.* FROM cd_lettere l JOIN cd_pratiche p ON p.id = l.pratica_id JOIN cd_richieste r ON r.id = p.richiesta_id WHERE l.id = $id AND r.azienda_id = $az")->fetch();
            if (!$l) errore('Lettera non trovata.', 404); if (!in_array($l['stato'], ['approvata', 'inviata'], true)) errore('La lettera va prima approvata dal legale rappresentante.');
            $can = array_values(array_intersect((array)($in['canali'] ?? []), array_keys(CD_MODI))); if (!$can) errore('Scegli come la invii.');
            if ($can === ['whatsapp']) errore('WhatsApp vale solo come anticipo: scegli anche la consegna a mano, la raccomandata o la PEC.');
            $tok = $l['token'] ?: bin2hex(random_bytes(20)); ev_url_salva();
            db()->prepare("UPDATE cd_lettere SET stato = 'inviata', inviata_il = COALESCE(inviata_il, UTC_TIMESTAMP()), canali = ?, token = ? WHERE id = ?")->execute([implode(',', $can), $tok, $id]);
            $j = cd_vedi($u, (int)$l['pratica_id']);
            if ($l['tipo'] === 'contestazione' && in_array($j['fase'], ['richiesta', 'in_carico'], true)) db()->exec("UPDATE cd_pratiche SET fase = 'giustificazioni' WHERE id = " . (int)$l['pratica_id']);
            cd_evento($j['richiestaId'], $j['id'], $u['username'], 'invio', CD_LETTERE[$l['tipo']] . ': ' . implode(', ', array_map(fn($c) => CD_MODI[$c], $can)));
            $d = db()->query('SELECT telefono FROM dipendenti WHERE id = ' . (int)$j['dipendenteId'])->fetch();
            json_out(['ok' => true, 'link' => ev_url() . 'api.php?a=cd_doc&t=' . $tok, 'telefono' => $d ? ev_telefono((string)$d['telefono']) : '',
                'messaggio' => "Buongiorno {$j['nome']},\nLe anticipiamo la comunicazione di " . nome_azienda($az) . ' «' . $l['oggetto'] . "» (prot. {$j['protocollo']}), che può leggere e stampare qui:\n" . ev_url() . 'api.php?a=cd_doc&t=' . $tok . "\nL'originale Le viene consegnato a mano o inviato con raccomandata.\nUfficio del personale"]);
        case 'cd_ricevuta':
            // ricezione certa da parte del lavoratore: da qui partono i termini
            cd_richiedi($u, 'gestisce'); $in = input(); $id = (int)($in['id'] ?? 0); $l = db()->query("SELECT l.*, p.richiesta_id, p.sanzione, p.fase FROM cd_lettere l JOIN cd_pratiche p ON p.id = l.pratica_id JOIN cd_richieste r ON r.id = p.richiesta_id WHERE l.id = $id AND r.azienda_id = $az")->fetch();
            if (!$l) errore('Lettera non trovata.', 404); if ($l['stato'] !== 'inviata') errore('La lettera non è ancora inviata.');
            $data = data_iso($in['data'] ?? '', 'Data di ricezione') ?: errore('Indica la data di ricezione.'); if ($data > gmdate('Y-m-d')) errore('La data di ricezione non può essere futura.');
            $modo = (string)($in['modo'] ?? ''); if (!isset(CD_MODI[$modo])) errore('Indica come l\'ha ricevuta.'); if ($modo === 'whatsapp') errore('La ricezione certa non si prova con WhatsApp: indica la consegna a mano, la raccomandata, la PEC o il rifiuto.');
            db()->prepare('UPDATE cd_lettere SET ricevuta_il = ?, ricevuta_modo = ? WHERE id = ?')->execute([$data, $modo, $id]);
            $pid = (int)$l['pratica_id']; $nf = '';
            if ($l['tipo'] === 'provvedimento') { $nf = in_array($l['sanzione'], ['multa', 'sospensione'], true) ? 'paghe' : 'chiusa';
                db()->prepare('UPDATE cd_pratiche SET fase = ? WHERE id = ?')->execute([$nf, $pid]);
                if ($nf === 'paghe') cd_notifica(cd_utenti('str_disciplinari_paghe'), 'Provvedimento disciplinare da applicare in busta paga: ' . cd_protocollo(cd_pratica_riga($pid) + ['suff' => '']) . '.', '#strdisc/' . $pid); }
            if ($l['tipo'] === 'chiusura') db()->exec("UPDATE cd_pratiche SET fase = 'archiviata' WHERE id = $pid");
            cd_evento((int)$l['richiesta_id'], $pid, $u['username'], 'ricevuta', CD_LETTERE[$l['tipo']] . ' ricevuta il ' . cd_data_it($data) . ' (' . CD_MODI[$modo] . ')');
            json_out(['ok' => true, 'fase' => $nf]);
        case 'cd_stampa': case 'cd_word':
            $id = (int)($_GET['id'] ?? 0); $l = db()->query("SELECT l.* FROM cd_lettere l JOIN cd_pratiche p ON p.id = l.pratica_id JOIN cd_richieste r ON r.id = p.richiesta_id WHERE l.id = $id AND r.azienda_id = $az")->fetch();
            if (!$l) errore('Lettera non trovata.', 404); $j = cd_vedi($u, (int)$l['pratica_id']); $R = cd_ruolo($u); if (!$R['legge'] && $l['stato'] !== 'inviata') errore('Lettera non visibile.', 403);
            if ($a === 'cd_word') { $f = cd_docx($j, $l, cd_cfg($az)); $nome = preg_replace('/[^A-Za-z0-9]+/', '_', CD_LETTERE[$l['tipo']] . ' ' . $j['nome'] . ' ' . $j['protocollo']) . '.docx';
                header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document'); header('Content-Disposition: attachment; filename="' . $nome . '"'); header('Content-Length: ' . filesize($f)); readfile($f); @unlink($f); exit; }
            header('Content-Type: text/html; charset=utf-8'); header('X-Content-Type-Options: nosniff'); echo cd_html($j, $l, cd_cfg($az)); exit;
        case 'cd_ia':
            // bozza con l'intelligenza artificiale: SOLO su pulsante dell'ufficio personale (POST con il token di sessione), registrata in ia_chiamate
            cd_richiedi($u, 'gestisce'); $in = input(); $tipo = ($in['tipo'] ?? '') === 'provvedimento' ? 'provvedimento' : 'contestazione'; $pid = (int)($in['praticaId'] ?? 0);
            $r = cd_ia_bozza($u, $pid, $tipo, $in); $j = cd_vedi($u, $pid); cd_evento($j['richiestaId'], $pid, $u['username'], 'ia', "bozza della $tipo con l'IA (" . $r['uso']['modello'] . ', ' . number_format($r['uso']['costo'], 2, ',', '.') . ' USD)');
            registra('cd_ia', "{$j['protocollo']} $tipo"); json_out(['ok' => true] + $r);
        case 'cd_ccnl_salva':
            cd_richiedi($u, 'gestisce'); $in = input(); $c = (int)($in['ccnlId'] ?? 0); della_azienda('str_ccnl', $c, 'CCNL');
            $gg = max(5, min(30, (int)($in['giorniGiust'] ?? 5))); $gp = ($in['giorniProvv'] ?? '') === '' || $in['giorniProvv'] === null ? null : max(1, min(365, (int)$in['giorniProvv']));
            $V = [$c, $gg, $gp, ($in['decorrenza'] ?? '') === 'giust' ? 'giust' : 'scadenza', ($in['multaOreMax'] ?? '') === '' || $in['multaOreMax'] === null ? null : min(4, max(0, (float)$in['multaOreMax'])),
                ($in['sospGiorniMax'] ?? '') === '' || $in['sospGiorniMax'] === null ? null : min(10, max(0, (int)$in['sospGiorniMax'])), cd_testo($in['articoli'] ?? '', 255, false, 'Articoli'), cd_testo($in['note'] ?? '', 8000, false, 'Note'), $u['username']];
            $pdo = db(); $pdo->beginTransaction();
            $pdo->prepare('INSERT INTO cd_ccnl (ccnl_id, giorni_giust, giorni_provv, decorrenza, multa_ore_max, sosp_giorni_max, articoli, note, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)
                ON DUPLICATE KEY UPDATE giorni_giust = VALUES(giorni_giust), giorni_provv = VALUES(giorni_provv), decorrenza = VALUES(decorrenza), multa_ore_max = VALUES(multa_ore_max), sosp_giorni_max = VALUES(sosp_giorni_max), articoli = VALUES(articoli), note = VALUES(note), aggiornato = VALUES(aggiornato), aggiornato_da = VALUES(aggiornato_da)')->execute($V);
            $pdo->exec("DELETE FROM cd_infrazioni WHERE ccnl_id = $c"); $o = 0;
            foreach ((array)($in['infrazioni'] ?? []) as $i) { $t = cd_testo($i['testo'] ?? '', 600, false, 'Infrazione'); if ($t === '') continue; $s = isset(CD_SANZIONI[$i['sanzione'] ?? '']) ? $i['sanzione'] : '';
                $pdo->prepare('INSERT INTO cd_infrazioni (ccnl_id, articolo, testo, sanzione, ordine) VALUES (?, ?, ?, ?, ?)')->execute([$c, cd_testo($i['articolo'] ?? '', 60, false, 'Articolo'), $t, $s, $o += 10]); }
            $pdo->commit(); registra('cd_ccnl', "CCNL $c"); json_out(['ok' => true]);
        case 'cd_ccnl_dati':
            cd_richiedi($u, 'legge'); $c = (int)($_GET['id'] ?? 0); della_azienda('str_ccnl', $c, 'CCNL'); json_out(cd_codice($c));
        case 'cd_ccnl_ia':
            cd_richiedi($u, 'gestisce'); $c = (int)(input()['ccnlId'] ?? 0); json_out(['ok' => true] + cd_ia_ccnl($u, $c));
        case 'cd_cfg_salva':
            cd_richiedi($u, 'gestisce'); $in = input(); $c = [];
            foreach (CD_CFG_BASE as $k => $v) $c[$k] = is_int($v) ? max(0, min(365, (int)($in[$k] ?? $v))) : cd_testo($in[$k] ?? $v, 500, false, $k);
            foreach (CD_MODELLI_BASE as $k => $v) { $t = trim((string)($in['modelli'][$k] ?? '')); $c['modelli'][$k] = $t === '' ? $v : cd_testo($t, 20000, false, 'Modello'); }
            foreach (CD_OGGETTI as $k => $v) { $t = trim((string)($in['oggetti'][$k] ?? '')); $c['oggetti'][$k] = $t === '' ? $v : cd_testo($t, 255, false, 'Oggetto'); }
            db()->prepare('INSERT INTO impostazioni (chiave, valore) VALUES (?, ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)')->execute(["cd_cfg_$az", json_encode($c, JSON_UNESCAPED_UNICODE)]);
            registra('cd_cfg', 'modelli e parametri delle contestazioni'); json_out(['ok' => true]);
        case 'cd_registro':
            cd_richiedi($u, 'legge'); json_out(['pratiche' => cd_elenco($u)]);
    }
}
/** Pagina pubblica della lettera inviata (link personale per WhatsApp): registra la prima apertura. */
function cd_doc_pubblico(): void
{
    $t = (string)($_GET['t'] ?? ''); if (!preg_match('/^[a-f0-9]{40}$/', $t)) { http_response_code(404); exit('Link non valido.'); }
    $st = db()->prepare("SELECT l.*, r.azienda_id FROM cd_lettere l JOIN cd_pratiche p ON p.id = l.pratica_id JOIN cd_richieste r ON r.id = p.richiesta_id WHERE l.token = ? AND l.stato = 'inviata'"); $st->execute([$t]); $l = $st->fetch();
    if (!$l || ($l['inviata_il'] && strtotime($l['inviata_il'] . ' UTC') < time() - 120 * 86400)) { http_response_code(404); header('Content-Type: text/plain; charset=utf-8'); exit('Link scaduto o non valido: contatti l\'ufficio del personale.'); }
    if (!$l['letta_il']) { db()->prepare('UPDATE cd_lettere SET letta_il = UTC_TIMESTAMP() WHERE id = ? AND letta_il IS NULL')->execute([$l['id']]);
        $p = db()->query('SELECT richiesta_id FROM cd_pratiche WHERE id = ' . (int)$l['pratica_id'])->fetch(); cd_evento((int)$p['richiesta_id'], (int)$l['pratica_id'], 'lavoratore', 'letta', CD_LETTERE[$l['tipo']] . ' aperta dal link il ' . gmdate('d/m/Y H:i') . ' UTC'); }
    $st = db()->prepare(CD_SEL . ' WHERE p.id = ?'); $st->execute([(int)$l['pratica_id']]); $p = $st->fetch();
    $j = cd_json($p, db()->query('SELECT * FROM cd_lettere WHERE pratica_id = ' . (int)$l['pratica_id'])->fetchAll(), null);
    header('Content-Type: text/html; charset=utf-8'); header('X-Content-Type-Options: nosniff'); header('X-Robots-Tag: noindex'); echo cd_html($j, $l, cd_cfg((int)$l['azienda_id']), true); exit;
}
