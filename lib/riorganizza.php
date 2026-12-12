<?php
/**
 * Riorganizzazione del database (docs/RIORGANIZZAZIONE_DB.md): anagrafiche uniche per azienda con l'abbinamento alle divisioni.
 * Fase 1A: clienti, fornitori e articoli abbinati alle divisioni con tabelle di collegamento (al posto del testo «facility,strade»);
 * destinazioni come sedi del cliente.
 */
declare(strict_types=1);

/** Anagrafiche abbinate alle divisioni: tabella => [tabella di collegamento, colonna]. */
const ANAG_DIVISIONI = ['clienti' => ['clienti_divisioni', 'cliente_id'], 'fornitori' => ['fornitori_divisioni', 'fornitore_id'], 'articoli' => ['articoli_divisioni', 'articolo_id'],
    'mezzi' => ['mezzi_divisioni', 'mezzo_id'], 'attrezzature' => ['attrezzature_divisioni', 'attrezzatura_id']];
/** Tabelle rinominate dalla riorganizzazione: vecchio nome => nuovo (anche nello storico delle modifiche). */
const RIORG_RINOMINE = ['str_mezzi' => 'mezzi', 'str_attrezzature' => 'attrezzature'];

function riorg_rinomine(PDO $pdo): void
{
    foreach (RIORG_RINOMINE as $da => $a) {
        if (!tabella_esiste($da) || tabella_esiste($a)) continue;
        $pdo->exec("RENAME TABLE $da TO $a");
        if (tabella_esiste('storico_modifiche')) $pdo->prepare('UPDATE storico_modifiche SET tabella = ? WHERE tabella = ?')->execute([$a, $da]);
    }
}
function riorg_1b(PDO $pdo, string $T): void
{
    foreach (['mezzi', 'attrezzature'] as $tab) {
        [$lk, $col] = ANAG_DIVISIONI[$tab]; $nuova = !tabella_esiste($lk);
        $pdo->exec("CREATE TABLE IF NOT EXISTS $lk ($col INT NOT NULL, divisione_id INT NOT NULL, PRIMARY KEY ($col, divisione_id), KEY k_{$lk}_div (divisione_id),
            CONSTRAINT fk_{$lk}_x FOREIGN KEY ($col) REFERENCES $tab(id) ON DELETE CASCADE, CONSTRAINT fk_{$lk}_div FOREIGN KEY (divisione_id) REFERENCES divisioni(id) ON DELETE CASCADE) $T");
        if ($nuova) $pdo->exec("INSERT IGNORE INTO $lk ($col, divisione_id) SELECT x.id, d.id FROM $tab x JOIN divisioni d ON d.azienda_id = x.azienda_id AND d.codice = 'strade'");
    }
}

function riorg_1a(PDO $pdo, string $T): void
{
    foreach (['clienti', 'fornitori', 'articoli'] as $tab) { [$lk, $col] = ANAG_DIVISIONI[$tab];
        $nuova = !tabella_esiste($lk);
        $pdo->exec("CREATE TABLE IF NOT EXISTS $lk ($col INT NOT NULL, divisione_id INT NOT NULL, PRIMARY KEY ($col, divisione_id), KEY k_{$lk}_div (divisione_id),
            CONSTRAINT fk_{$lk}_x FOREIGN KEY ($col) REFERENCES $tab(id) ON DELETE CASCADE, CONSTRAINT fk_{$lk}_div FOREIGN KEY (divisione_id) REFERENCES divisioni(id) ON DELETE CASCADE) $T");
        if (!$nuova) continue;
        if ($tab === 'clienti' && colonna_esiste('clienti', 'divisioni')) {
            // dal testo «facility,strade» alle divisioni dell'azienda del cliente; Facility anche se ha cantieri Facility
            $pdo->exec("INSERT IGNORE INTO clienti_divisioni (cliente_id, divisione_id) SELECT c.id, d.id FROM clienti c JOIN divisioni d ON d.azienda_id = c.azienda_id AND FIND_IN_SET(d.codice, c.divisioni) > 0");
            $pdo->exec("INSERT IGNORE INTO clienti_divisioni (cliente_id, divisione_id) SELECT DISTINCT c.id, d.id FROM clienti c JOIN cantieri k ON k.cliente_id = c.id OR k.cliente_fatt_id = c.id
                JOIN divisioni d ON d.azienda_id = c.azienda_id AND d.codice = 'facility'");
        } elseif ($tab !== 'clienti') {
            // fornitori e articoli finora visibili in tutte le divisioni dell'azienda
            $pdo->exec("INSERT IGNORE INTO $lk ($col, divisione_id) SELECT x.id, d.id FROM $tab x JOIN divisioni d ON d.azienda_id = x.azienda_id");
        }
    }
    if (colonna_esiste('clienti', 'divisioni')) $pdo->exec('ALTER TABLE clienti DROP COLUMN divisioni');
    // destinazioni: sedi del cliente (dal cliente dei cantieri che le usano)
    if (!colonna_esiste('destinazioni', 'cliente_id')) {
        $pdo->exec('ALTER TABLE destinazioni ADD cliente_id INT NULL AFTER id, ADD KEY k_dest_cli (cliente_id), ADD CONSTRAINT fk_dest_cli FOREIGN KEY (cliente_id) REFERENCES clienti(id)');
        $pdo->exec('UPDATE destinazioni d JOIN (SELECT destinazione_id, MIN(cliente_id) c, COUNT(DISTINCT cliente_id) n FROM cantieri WHERE destinazione_id IS NOT NULL GROUP BY destinazione_id) k ON k.destinazione_id = d.id
            SET d.cliente_id = k.c WHERE k.n = 1');
        // sede di nessun cliente: resta senza cliente finché non si sceglie (la colonna diventa obbligatoria quando tutte hanno il cliente)
        if (!(int)$pdo->query('SELECT COUNT(*) FROM destinazioni WHERE cliente_id IS NULL')->fetchColumn()) $pdo->exec('ALTER TABLE destinazioni MODIFY cliente_id INT NOT NULL');
    }
}

/** Condizione SQL: l'elemento ($alias.id della tabella $tab) è abbinato alla divisione corrente (sempre vera senza divisione). */
function in_div(string $tab, string $alias, ?int $div = null): string
{
    $div = $div ?? (int)(divisione_corrente()['id'] ?? 0); if (!$div) return '1=1';
    [$lk, $col] = ANAG_DIVISIONI[$tab];
    return "EXISTS (SELECT 1 FROM $lk xd WHERE xd.$col = $alias.id AND xd.divisione_id = $div)";
}
/** Condizione SQL: il cliente $alias è abbinato alla divisione con questo codice (facility, strade) della sua azienda. */
function cli_div_sql(string $alias, string $codice): string
{
    return "EXISTS (SELECT 1 FROM clienti_divisioni xcd JOIN divisioni xdd ON xdd.id = xcd.divisione_id WHERE xcd.cliente_id = $alias.id AND xdd.codice = " . db()->quote($codice) . ')';
}
/** Abbina (o toglie) un'anagrafica alla divisione di codice $codice dell'azienda $az. */
function anag_div(string $tab, int $id, string $codice, int $az, bool $abbina = true): void
{
    [$lk, $col] = ANAG_DIVISIONI[$tab];
    $st = db()->prepare('SELECT id FROM divisioni WHERE azienda_id = ? AND codice = ?'); $st->execute([$az, $codice]); $d = (int)$st->fetchColumn(); if (!$d) return;
    if ($abbina) db()->prepare("INSERT IGNORE INTO $lk ($col, divisione_id) VALUES (?, ?)")->execute([$id, $d]);
    else db()->prepare("DELETE FROM $lk WHERE $col = ? AND divisione_id = ?")->execute([$id, $d]);
}
/** Codici delle divisioni a cui è abbinato un cliente. */
function cli_div_codici(int $cid): array
{
    return db()->query("SELECT d.codice FROM clienti_divisioni x JOIN divisioni d ON d.id = x.divisione_id WHERE x.cliente_id = $cid ORDER BY d.codice")->fetchAll(PDO::FETCH_COLUMN);
}
/** Divisioni (id) di tutte le anagrafiche di un tipo in una sola lettura: [id anagrafica => [id divisione…]]. */
function anag_div_mappa(string $tab): array
{
    [$lk, $col] = ANAG_DIVISIONI[$tab]; $o = [];
    foreach (db()->query("SELECT $col, divisione_id FROM $lk", PDO::FETCH_NUM) as [$a, $d]) $o[(int)$a][] = (int)$d;
    return $o;
}
function divisioni_azienda(int $az): array
{
    return array_map(fn($d) => ['id' => (int)$d['id'], 'codice' => $d['codice'], 'nome' => $d['nome']], db()->query("SELECT id, codice, nome FROM divisioni WHERE azienda_id = $az AND attivo = 1 ORDER BY id")->fetchAll());
}
/** Salva le divisioni scelte nella scheda (solo divisioni dell'azienda; almeno quella corrente se nessuna). */
function anag_div_salva(string $tab, int $id, $scelte, int $az): void
{
    [$lk, $col] = ANAG_DIVISIONI[$tab];
    $ok = array_column(divisioni_azienda($az), 'id'); $S = array_values(array_intersect($ok, array_map('intval', (array)$scelte)));
    if (!$S) { $c = (int)(divisione_corrente()['id'] ?? 0); if ($c) $S = [$c]; }
    $tolte = array_diff($ok, $S);   // v218: tolte solo le divisioni non più scelte (le altre righe tengono i loro dati, es. la voce di spesa dell'analitica)
    if ($tolte) db()->prepare("DELETE FROM $lk WHERE $col = ? AND divisione_id IN (" . implode(',', array_map('intval', $tolte)) . ')')->execute([$id]);
    $ins = db()->prepare("INSERT IGNORE INTO $lk ($col, divisione_id) VALUES (?, ?)"); foreach ($S as $d) $ins->execute([$id, $d]);
}

/** Passi di aggiornamento dopo la v72 (la catena storica in core.php si esegue solo per le installazioni più vecchie). */
function migra_dopo_72(PDO $pdo, string $T, int $v): void
{
    if ($v < 73) riorg_1c($pdo, $T);   // v73: dipendenti in un'anagrafica unica per azienda, abbinati alle divisioni
    if ($v < 74) riorg_1d($pdo, $T);   // v74: cantieri in una tabella unica (azienda, divisione) con le estensioni Facility e Strade
    if ($v < 75) riorg_1e($pdo);       // v75: via le tabelle della struttura precedente
    if ($v < 76) riorg_2a($pdo);       // v76: allegati con azienda e divisione, categoria unica
    if ($v < 77) riorg_2b($pdo, $T);   // v77: documento unico (documenti) con i dati propri del personale e dei clienti
    if ($v < 78) riorg_2c($pdo);       // v78: collegamenti dei file agli oggetti in allegati_link
    if ($v < 79) riorg_3a($pdo);       // v79: testate dei documenti nel motore documenti; prime: segnalazioni
    if ($v < 80) riorg_3b($pdo);       // v80: richieste extra e rapportini con la testata nel motore documenti
    if ($v < 81) riorg_3c($pdo);       // v81: contratti e preventivi con la testata nel motore documenti
    if ($v < 82) { riorg_genere($pdo, 'rda'); riorg_genere($pdo, 'prestazione'); }   // v82: RdA e documenti prestazione con la testata nel motore documenti
    if ($v < 83) riorg_4a($pdo, $T);   // v83: costi mensili e orari in una sola tabella
    if ($v < 84) riorg_4b($pdo);       // v84: rilevazione Facility con i dipendenti per id (nomi dalle viste)
    if ($v < 85) riorg_4c($pdo, $T);   // v85: registro unico delle ore (rilevazione Facility e documenti prestazione Strade)
    if ($v < 86) geo_tratto($pdo);    // v86: coordinate di inizio e fine del tratto su cantiere, programma e documento prestazione
    if ($v < 87) geo_posizionamento($pdo, $T);   // v87: indicazioni di posizionamento e sicurezza delle squadre
    if ($v < 88) geo_posizionamento_2($pdo);   // v88: dati del tratto dal portale e indicazioni scelte per la stampa
    if ($v < 89) geo_punti($pdo);
    if ($v < 90) strade_committenti($pdo, $T);
    if ($v < 91 && !colonna_esiste('str_committenti_cfg', 'siv_richiesto')) $pdo->exec("ALTER TABLE str_committenti_cfg ADD siv_richiesto TINYINT(1) NOT NULL DEFAULT 0 AFTER portale_age");   // v91: SIV richiesto anche senza email fissa
    if ($v < 92) $pdo->exec('UPDATE str_committenti_cfg SET siv_richiesto = 1 WHERE portale_age = 1');
    if ($v < 93) record_v2($pdo, $T);   // v93: Record (GPS) v2: mezzi, autisti, viaggi, presenze sul cantiere, km nelle prestazioni, anomalie dal GPS   // v92: il SIV è di Autostrade: richiesto per i committenti con il portale   // v90: strade dei committenti, configurazione dei committenti (portale, SIV), validazione provvisoria e SIV, posizioni sugli schemi   // v89: punti del cantiere (lavoro, fine, testata, lavori in corso, favorire il rientro, mezzo integrativo), corsia interessata
    if ($v < 94) contabilita_sal($pdo, $T);   // v94: contabilità del cantiere che «evade» le righe di costo, documento Contabilità (SAL, AQ, attuativo) → SAL → fattura con evasione libera
    if ($v < 95) { $pdo->exec("ALTER TABLE dipendenti MODIFY stato ENUM('in_forza','cessato','potenziale','assunzione_programmata') NOT NULL DEFAULT 'in_forza'");   // v95: stato «assunzione programmata»; stati dei dipendenti Strade dalle date del contratto
        foreach ($pdo->query('SELECT id FROM aziende')->fetchAll(PDO::FETCH_COLUMN) as $az) str_dip_stati_aggiorna((int)$az); }
    if ($v < 96 && !colonna_esiste('str_prog_squadre', 'fine_data')) $pdo->exec('ALTER TABLE str_prog_squadre ADD fine_data DATE NULL AFTER inizio_ora, ADD fine_ora TIME NULL AFTER fine_data');   // v96: data e ora di fine dei lavori della squadra
    if ($v < 97) $pdo->exec("CREATE TABLE IF NOT EXISTS menu_cfg (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, divisione_id INT NOT NULL, chiave VARCHAR(60) NOT NULL, etichetta VARCHAR(120) NOT NULL DEFAULT '',
        padre VARCHAR(60) NULL, ordine INT NULL, nascosta TINYINT(1) NOT NULL DEFAULT 0, aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '', UNIQUE KEY u_menu (divisione_id, chiave),
        CONSTRAINT fk_menu_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_menu_div FOREIGN KEY (divisione_id) REFERENCES divisioni(id) ON DELETE CASCADE) $T");   // v97: menu e nomi delle funzioni per azienda e divisione
    if ($v < 98) $pdo->exec("CREATE TABLE IF NOT EXISTS import_file (k CHAR(40) NOT NULL PRIMARY KEY, azienda_id INT NOT NULL, doc_id INT NOT NULL, nome VARCHAR(200) NOT NULL, dimensione BIGINT NOT NULL DEFAULT 0, data_doc DATE NULL, percorso VARCHAR(400) NOT NULL DEFAULT '',
        creato DATETIME NOT NULL, caricato DATETIME NULL, allegato_id INT NULL, ricevuti BIGINT NOT NULL DEFAULT 0, KEY k_imf_doc (doc_id), KEY k_imf_car (azienda_id, caricato)) $T");   // v98: file dei documenti del personale da caricare dalla cartella di rete
    if ($v < 99) { mz_tabelle($pdo, $T); foreach ($pdo->query('SELECT id FROM aziende')->fetchAll(PDO::FETCH_COLUMN) as $az) mz_inizializza((int)$az); }   // v99: documenti dei mezzi come quelli del personale, modelli e manuali, eventi dei mezzi nel calendario
    if ($v < 100) migra_maiuscole($pdo, $T);   // v100: stile IGSA, niente tutto maiuscolo: nomi dei dipendenti, ragioni sociali, descrizioni di mezzi e attrezzature (valori di prima in conv_maiuscole)
    if ($v < 101) prj_tabelle($pdo, $T);   // v101: collegamento continuo con Project: copia fedele delle tabelle (prj_rec), elenco delle tabelle e giri dell'agente
    if ($v < 102) prj_tabelle_2($pdo);   // v102: indirizzo dell'agente nei giri del collegamento Project
    if ($v < 103) prj_tabelle_3($pdo, $T);   // v103: registro archiviato del collegamento Project: dettaglio per tabella di ogni giro, anomalie, origine e chi ha chiesto il giro
    if ($v < 104) prji_tabelle($pdo, $T);   // v104: importazioni da Project nelle anagrafiche (corse di prova e definitive con il rapporto) e centri di costo
    if ($v < 105) prji_tabelle_2($pdo, $T);   // v105: tabelle di base di Project: voci di spesa, piano dei conti (contabilità generale), pagamenti, aliquote IVA, banche dell'azienda
    if ($v < 106) prji_tabelle_3($pdo, $T);   // v106: dati amministrativi di clienti e fornitori in una tabella collegata (codice Project, nazione, regime fiscale, pagamento, IVA, conto, banca)
    if ($v < 107) prji_tabelle_4($pdo, $T);   // v107: dati amministrativi in due tabelle (clienti_amm, fornitori_amm) al posto di anagrafiche_amm; classi e dati aggiuntivi degli articoli; data del prezzo del fornitore
    if ($v < 108) prji_tabelle_5($pdo, $T);   // v108: dati di Project di mezzi, attrezzature e dipendenti in tabelle proprie (mezzi_amm, attrezzature_amm, dipendenti_amm) e classi dei mezzi
    if ($v < 109) gas_tabelle($pdo, $T);   // v109: registro gasolio (cisterne, movimenti, misure, badge, dati dei mezzi, dichiarazioni)
    if ($v < 110) sg_dir_tabelle($pdo, $T);   // v110: direzione dei km crescenti delle strade (carreggiata Nord/Sud/Est/Ovest)
    if ($v < 111) sqt_tabelle($pdo, $T);   // v111: tipi di lavorazione (anche sul cantiere) e squadre tipo con membri, sostituti e mezzi
    if ($v < 112) app_tabelle($pdo, $T);   // v112: app degli operai (dispositivi, codici di attivazione, posizioni periodiche), timbrature dall'app (uuid), ore notturne
    if ($v < 113) app_tabelle_2($pdo, $T);   // v113: invii dell'app già ricevuti (prestazioni create senza rete: una volta sola)
    if ($v < 114) app_tabelle_3($pdo, $T);   // v114: lingue, lingua di ogni cittadinanza, lingua scelta sul telefono
    if ($v < 115) prg_tabelle($pdo, $T);   // v115: la programmazione della squadra è un documento (testata in md_teste, tipo PRG), versioni congelate, tipi di allegato foto pre/post
    if ($v < 116) app_tabelle_4($pdo, $T);   // v116: accesso all'app con utente e password, ruoli solo app, funzioni dell'app per ruolo, documenti importanti
    if ($v < 117) doc_tipi_unifica($pdo, $T);   // v117: un solo albero dei tipi di documento (personale e mezzi come categorie con le estensioni), categorie «nell'app», modelli dei mezzi
    if ($v < 118) doc_tipi_operai($pdo, $T);
    if ($v < 119) ferie_tabelle($pdo, $T);   // v119: ferie e permessi (documento FER con flusso autorizzativo, giorni, storico), collegamento delle notifiche   // v118: documenti dei mezzi e delle attrezzature nell'app (tipi visibili agli operai), funzione app_mezzi
    if ($v < 120) { art_tipi_tabelle($pdo, $T); sto_tabelle($pdo, $T); }   // v120: tipologie degli articoli e «genera movimenti di magazzino», voci dell'elenco prezzi come articoli di contabilità; storico contabilità del committente
    if ($v < 121) vincoli_applica($pdo, $T);   // v121: vincoli del database allineati con il programma (chiavi esterne, regole di cancellazione, CHECK), nominativo normalizzato calcolato, link di timbratura tolto
    if ($v < 122) funz_tabelle($pdo, $T);   // v122: funzioni accese o spente per divisione (Amministrazione → Funzioni delle divisioni)
    if ($v < 123) creazione_colonne($pdo, $T);   // v123: chi ha creato il record e quando (data dal database, autore dalla sessione)
    if ($v < 124) listini_unifica($pdo, $T);   // v124: listini clienti e fornitori in una sola testata e righe; prezzi dei fornitori fuori dall'articolo
    if ($v < 125) org_tabelle($pdo, $T);   // v125: organigramma aziendale e della sicurezza per area, nomine con scadenza e documento
    if ($v < 126) dbs_tabelle($pdo, $T);   // v126: Amministrazione → Database (query salvate, tabelle personalizzate)
    if ($v < 127) docaz_tabelle($pdo, $T);   // v127: Documentazione aziendale (testi modificabili e revisioni dei documenti)
    if ($v < 128) fi_tabelle($pdo, $T);   // v205: formazione interna (test mensili, azioni correttive, refresh) e lingua dei documenti
    if ($v < 129) fi_domande_tabella($pdo, $T);   // v207: domande della formazione modificabili e aggiungibili dal gestionale
    if ($v < 130) mz_costi_tabelle($pdo, $T);   // v208: tipi di documento dei mezzi nel calendario e con costi; eventi anche delle attrezzature; RP del personale o dei mezzi
    if ($v < 131) ev_costi_partecipanti($pdo, $T);   // v209: costi degli eventi per persona, mezzo o attrezzatura, con l'articolo del listino del fornitore
    if ($v < 133) md_rda_righe($pdo, $T);   // v212: righe della RdA nel motore dei documenti (evasione normale da LP e OF), offerte sulla riga
    if ($v < 134) listini_fornitore_doc($pdo, $T);   // v213: listini dei fornitori come documenti LIF con il flusso autorizzativo «listini»; tolte le colonne dei fornitori dalla tabella listini
    if ($v < 135) ev_rp_documenti($pdo, $T);   // v214: RP di prefatturazione come documenti RP con le righe per evento e partecipante; tolti str_rp, str_evento_costi, str_eventi.rp_id e importo
    if ($v < 136) passivo_tabelle($pdo, $T);   // v215: contratti passivi (CP), rate calcolate, fatture del fornitore da rate e RP, pagamento sulla fattura; tolte le colonne di pagamento degli eventi
    if ($v < 137) fatture_tabelle($pdo, $T);   // v216: fatture FT del Facility da rate ed extra; numeri scritti a mano diventati fatture; tolte le colonne della fattura da rate e rapportini
    if ($v < 138) analitica_tabelle($pdo, $T);   // v218: analitica del gestionale (Strade): piano delle voci di spesa, tipi e centri di costo, voce sull'articolo, VdS e centro di costo sulle righe dei documenti
    if ($v < 139) analitica_registrazioni($pdo, $T);   // v219: registrazioni di analitica (testate, righe, mesi chiusi) scritte dai documenti; id delle righe dei documenti stabili
    if ($v < 140) analitica_ribalti($pdo, $T);   // v220: SAL provvisori (via il livello «maturato»), ribalti dei centri sui cantieri (an_quote, testate per mese e tipo, centro d'origine sulle righe), import del costo del personale
    if ($v < 141) notespese_tabelle($pdo, $T);   // v221: note spese (categorie con limiti, righe con foto, posizione e controlli, documento NS, intestatario dipendente)
    if ($v < 142) alloggi_tabelle($pdo, $T);
    if ($v < 143) sez_migra_tutto($pdo);
    if ($v < 145) ferie_completa_stesso_autorizzatore();
    if ($v < 146) pec_tabelle($pdo, $T);   // v230: registro PEC (casella per azienda in IMAP, schede senza file, collegamenti, destinatari, richieste di risposta, eventi)
    if ($v < 147) sol_tabelle($pdo, $T);   // v231: accessori di sollevamento (tipi con checklist, accessori 1:1 con le attrezzature, controlli), azioni correttive unificate (era fi_azioni), anomalie delle attrezzature, registro M015 e procedure P15
    if ($v < 148) dip_utenti_collega($pdo);   // v232: utenti collegati ai dipendenti (solo i collegamenti certi per nome), un utente per dipendente nell'azienda
    if ($v < 149) sg_catene_tabelle($pdo);   // v233: catena dei cartelli degli schemi (distanze delle tavole ASPI), posizionamento dei cartelli per squadra, limite di velocità della strada
    if ($v < 150) { $n = $pdo->exec("DELETE FROM impostazioni WHERE chiave IN ('fi_ai_chiave', 'fi_ai_modello')"); if ($n) $pdo->exec("INSERT INTO registro (utente, azione, dettaglio) VALUES ('sistema', 'fi_ai', 'tolta la traduzione automatica della formazione')"); }   // v234: niente intelligenza artificiale nel programma
    if ($v < 151) vs_tabelle($pdo, $T);
    if ($v < 152) cd_tabelle($pdo, $T);
    if ($v < 153) art_ia_tabelle($pdo, $T);
    if ($v < 154) al_ia_tabelle($pdo, $T);
    if ($v < 155) ob_tabelle($pdo, $T);   // v241: voci a misura (articoli.a_misura), obiettivi della squadra, conferma del caposquadra, lavorazioni eseguite della prestazione   // v238: punto della zona (latitudine e longitudine) nelle richieste di pernotto   // v237: parole imparate nella ricerca degli articoli (art_sinonimi), scelta dell'utente accanto alle chiamate all'IA   // v236: contestazioni disciplinari (richiesta, chat, lettere, termini del CCNL, paghe, archivio storico) e registro delle chiamate all'intelligenza artificiale   // v235: visite di sicurezza in cantiere (verbale collegato alla programmazione, checklist del cantiere e dei mezzi, azioni correttive e anomalie)
    if ($v < 156) rdm_tabella($pdo, $T);
    if ($v < 157) stg_tabelle($pdo, $T);
    if ($v < 164) fp_tabelle($pdo, $T);   // v256: storico dei prezzi d'acquisto (vista v_forn_prezzi) e listini ricostruiti dei fornitori
    if ($v < 165) fp_165($pdo);   // v257: storico completo degli acquisti di Project (docrig) con documento, quantità e unità di misura
    if ($v < 166) om_tabelle($pdo, $T);   // v258: decisioni della migrazione a Odoo (tabelle di corrispondenza)
    if ($v < 172) flu_tabelle($pdo, $T);   // v269: flusso esecutivo (passi, regole, modelli, eventi, invii) e autorizzazione a fatturare nel contratto
    if ($v < 171) anac_tabelle($pdo, $T);   // v266: copia dei dati aperti di ANAC per i nostri CIG (categorie, CPV, aggiudicatari)
    if ($v < 170) apl_tabelle($pdo, $T);   // v264: categorie SOA, classifiche, vocabolario CPV, SOA/CPV dei contratti, dati del contratto d'appalto
    if ($v < 169) arc_tabelle($pdo, $T);   // v263: indice della cartella 150_Cantieri (cartelle, file per impronta, posizioni, sezioni, scansioni dell'agente 1.6.0)
    if ($v < 173) ris_tabelle($pdo, $T);   // v274: riserve dei contratti (riserve, iscrizioni, categorie)   // dopo flu_eventi e arc_posizioni (chiavi esterne)
    if ($v < 174) qua_tabelle($pdo, $T);   // v276: attestazioni SOA con categorie, righe dei CEL (dopo flu_eventi e soa_categorie)
    if ($v < 175) txt_tabelle($pdo, $T);   // v277: testi letti dall'agente (arc_testi) e proposte estratte (arc_estratti)
    if ($v < 176) ris_scarti_tabella($pdo, $T);   // v278: bozze di riserva scartate (riserve passo 3)
    if ($v < 177) { vs_177($pdo); sq_177($pdo); }
    if ($v < 178) { ce_tabelle($pdo, $T); riorg_viste_cantieri($pdo); riorg_vista_genere($pdo, 'programmazione'); }   // v291: centri di esercizio, «senza SIV» della squadra   // v286: bozze delle visite, funzione dei mezzi in squadra, gancio di traino, urgenza dei tipi di lavorazione, preposto segnaletica
    if ($v < 186) ric_tabelle($pdo, $T);   // v303: ricevimento della merce
    if ($v < 187) nc_tabelle($pdo, $T);
    if ($v < 188) reg_tabelle($pdo, $T);
    if ($v < 189) mapp_tabelle($pdo, $T);
    if ($v < 190) dafare_tabelle($pdo, $T);   // v307: «Da fare» generale   // v306: codici a barre imparati   // v305: registro di magazzino e inventario (dopo le NC)   // v304: non conformità dei fornitori (dopo mag_arrivi: le righe qui sopra vanno dalla più nuova, questa dipende dalla v186)
    if ($v < 191) col_tabelle($pdo, $T);   // v313: segnalazioni e piano di collaudo (dopo utenti)
    if ($v < 192) ass_tabelle($pdo, $T);   // v314: assistenza da remoto nell'app
    if ($v < 193) col_193($pdo);   // v315: prove guidate nel collaudo
    if ($v < 194) col_194($pdo);   // v317: voci e prove guidate degli altri moduli
    if ($v < 195) ol_tabelle($pdo, $T);   // v318: collegamento operativo con Odoo
    if ($v < 196) cv_tabelle($pdo, $T);   // v325: tabelle di conversione verso Project e Odoo, registro delle verifiche
    if ($v < 197) { md_197($pdo); fp_vista($pdo); cv_197($pdo, $T); }   // v326: tipi delle fatture di Project (VI, VF, … FA, FP, …), conversione dei tipi
    if ($v < 198) olm_tabelle($pdo, $T);
    if ($v < 199) md_199($pdo);
    if ($v < 200) pn_tabelle($pdo, $T);   // v330: prima nota delle note spese verso Odoo, conversioni dei dipendenti   // v329: evasione libera per tipo, note di credito legate alla fattura stornata   // v328: coda «da attribuire» (righe da Odoo, attribuzioni, voce per conto generale)
    if ($v < 201) ap_201($pdo);   // v331: analitica e ore di Project nella copia (registrazioni dal 2025)
    if ($v < 202) ap_202($pdo, $T);   // v332: frontiera voci e centri Project → analitica, movimenti di Project, testate «project»
    if ($v < 203) ap_203($pdo, $T);   // v334: legame righe di prestazione ↔ ore di Project
    if ($v < 204) ind_tabelle($pdo, $T);   // v335: indizi per riconoscere gli articoli (foto, descrizioni, codici) e pezzi da riconoscere dell'inventario
    if ($v < 205) ind_205($pdo);   // v336: parametri e fonti degli indizi, codici imparati verificabili
    if ($v < 206) ap_201($pdo);   // v337: anche l'analitica della prima nota di Project (canpn)
    if ($v < 207) om_207($pdo);   // v341: decisioni della migrazione senza numeri interni di Odoo
    if ($v < 208) man_tabelle($pdo, $T);   // v342: manutenzione del programma, utenti coinvolti, sessioni del gestionale
    if ($v < 209) totp_tabelle($pdo, $T);   // v349: secondo fattore con app di autenticazione, codici di emergenza
    if ($v < 210) off_tabelle($pdo, $T);
    if ($v < 211) off_351($pdo, $T);
    if ($v < 212) pr_352($pdo, $T);
    if ($v < 213) off_353($pdo, $T);
    if ($v < 214) off_354($pdo, $T);
    if ($v < 215) off_355($pdo, $T);   // v355: officina nell'app (funzione app_officina ai ruoli capo officina e meccanico)   // v354: ricambi negli interventi (documento RO, causale USO_OFF), budget delle ore per lavorazione, motivi degli scostamenti   // v353: officina, ordini di lavoro e interventi (cause, lavorazioni, storico del ritiro, eventi, anomalie collegate, letture nei documenti, cantieri e centri di costo delle officine)   // v352: prestazione comune a stradale e officina (genere), dati propri dello stradale in str_prest_strade   // v351: titolo di possesso solo da Project (tolti mezzi.proprieta e mezzi_gasolio.titolo_possesso, copiati in conv_*), REN noleggi, revisione sospesa, manutenzioni sul titolo, garanzia dal documento   // v350: officina, fase 1 (officine interne ed esterne, proprietario sul titolo di possesso, garanzie, letture di km e ore)
    if ($v < 216) off_356($pdo, $T);
    if ($v < 217) off_357($pdo, $T);
    if ($v < 218) off_358($pdo, $T);
    if ($v < 219) por_359($pdo, $T);
    if ($v < 220) por_361($pdo, $T);
    if ($v < 221) aw_362($pdo, $T);
    if ($v < 222) aw_364($pdo, $T);   // v364: classe degli articoli per la ricerca, proposte dalla rete, schede sul codice del fornitore   // v362: ricerca in rete degli articoli (art_web)   // v361: indirizzo della foto letto dal portale (forn_portale_prezzi.foto_url)   // v359: portali dei fornitori (forn_portali, forn_catalogo, forn_portale_prezzi, forn_prezzi_portale, forn_portali_chiamate), Maurelli   // v358: mezzi in manutenzione (posizione, ritiro) e solleciti a livelli (off_solleciti, off_sollecito_ruoli, off_solleciti_invii)   // v357: consegna, ritiro e collaudo dell'officina esterna (documento CRM, foto guidate, dotazioni, firma, posizione), app per l'autista   // v356: officina esterna (RdA collegata all'ordine di lavoro, righe di lavorazione, ore offerte, flusso «Officina esterna»)
    if ($v < 223) aw_366($pdo);
    if ($v < 224) as_367($pdo, $T);
    if ($v < 225) rev_368($pdo);
    if ($v < 226) rev_369($pdo);
    if ($v < 227) rev_370($pdo, $T);   // v370: tipi dei fornitori in tabella di collegamento   // v369: campi obsoleti tolti, immatricolazione come data   // v368: indici doppi tolti (revisione)   // v367: articoli simili, sostituzioni con storico e ritorno indietro   // v366: note degli articoli da Project, poi nuova classificazione
    if ($v < 185) bar_tabelle($pdo, $T);   // v301: barriere e codici punzonati
    if ($v < 184) viste_tabelle($pdo, $T);   // v300: viste personalizzate
    if ($v < 183) sgv_tabelle($pdo, $T);   // v299: voci di sicurezza degli schemi per listino
    if ($v < 182) param_tabelle($pdo, $T);   // v298: cache delle letture OpenStreetMap delle soste
    if ($v < 181) sgm_tabelle($pdo, $T);   // v296: articoli di segnaletica, distinta degli schemi, correzioni della squadra
    if ($v < 180) pgg_tabelle($pdo);   // v295: tipologia lavori/servizi dell'attuativo
    if ($v < 179) pr_tabelle($pdo, $T);   // v294: storico degli spostamenti di costi tra prestazioni
    if ($v < 168) om_168($pdo, $T);   // v260: id di Odoo delle cose create dalla migrazione, per database
    if ($v < 167) om_167($pdo);   // v259: clienti e fornitori nella migrazione; prima nota 2026 e scadenze di Project (agente 1.5.1)
    if ($v < 163 && tabella_esiste('vs_visite')) vs_persone_tabella($pdo, $T);   // v254: persone della visita in cantiere scelte dall'anagrafica
    if ($v < 162) agei_tabelle($pdo, $T);   // v252: dati del portale Autostrade per tipo di lavorazione e copia per squadra
    if ($v < 161) coll_tabella($pdo, $T);   // v251: avvisi dei collegamenti esterni (notifica + email agli amministratori)
    if ($v < 160 && tabella_esiste('gas_titano')) gas_tit_160($pdo);   // v249: righe di Titano unite per operazione (Titano corregge mezzo e km nei file dei giorni dopo)
    if ($v < 159) gas_tit_tabella($pdo, $T);   // v248: righe ricevute da Titano «Prelievo carburanti» (tabella provvisoria prima del registro gasolio)
    if ($v < 158) cont_menu($pdo);   // v247: voce di menu «Produzioni: obiettivo ed eseguito»   // v245: giornate storiche provvisorie (voci per giorno, persone, mezzi, materiali) dalle contabilità del server   // v242: modifiche del richiedente alla RdA inserita, con la presa visione dell'ufficio
    if ($v < 144) {   // v225: la vecchia voce di menu «Alloggi» (tabella del personale, tolta in v223) diventa «Alloggi e pernotti» nella stessa posizione del menu personalizzato
        $pdo->exec("UPDATE menu_cfg m SET m.chiave = 'stralloggi', m.etichetta = IF(m.etichetta IN ('', 'Alloggi'), '', m.etichetta) WHERE m.chiave = 'strpersconf#alloggi'
            AND NOT EXISTS (SELECT 1 FROM (SELECT azienda_id, divisione_id FROM menu_cfg WHERE chiave = 'stralloggi') x WHERE x.azienda_id = m.azienda_id AND x.divisione_id = m.divisione_id)");
        $pdo->exec("DELETE FROM menu_cfg WHERE chiave = 'strpersconf#alloggi'");
    }   // v224: tabelle delle sezioni di preventivi e contratti: canone con quantità, U.M. e totale; tariffe extra con importo numerico, U.M. e note   // v223: alloggi aziendali e assegnazioni con periodo (via dipendenti.alloggio_id), richieste di pernotto (RPN) e prenotazioni (PRN)
}

/* ---------------- fase 3: testate dei documenti nel motore documenti ---------------- */
/** Generi di documento con testata in md_teste e dati propri nella loro tabella (colonna testa_id):
 *  tabella, codice e nome del tipo, divisione, colonne della testata (nome usato dal programma => colonna di md_teste). */
const DOC_GENERI = [
    'segnalazione' => ['tab' => 'segnalazioni', 'codice' => 'SEG', 'nome' => 'Segnalazione', 'div' => 'facility', 'data' => 'data', 'ora' => true, 'predef' => ['stato' => 'aperta'],
        'base' => ['azienda_id' => 'azienda_id', 'anno' => 'anno', 'numero' => 'numero', 'stato' => 'stato', 'cliente_id' => 'cliente_id', 'cantiere_id' => 'cantiere_id', 'oggetto' => 'oggetto', 'note' => 'note',
                   'creato' => 'creato', 'creato_da' => 'creato_da', 'aggiornato' => 'aggiornato', 'aggiornato_da' => 'aggiornato_da']],
    'richiesta' => ['tab' => 'richieste_extra', 'codice' => 'RIC', 'nome' => 'Richiesta extra', 'div' => 'facility', 'data' => 'data_richiesta', 'ora' => false, 'predef' => ['stato' => 'aperta'],
        'base' => ['azienda_id' => 'azienda_id', 'anno' => 'anno', 'numero' => 'numero', 'stato' => 'stato', 'cliente_id' => 'cliente_id', 'cantiere_id' => 'cantiere_id', 'oggetto' => 'oggetto',
                   'aggiornato' => 'aggiornato', 'aggiornato_da' => 'aggiornato_da']],
    'contratto' => ['tab' => 'contratti', 'codice' => 'CTR', 'nome' => 'Contratto', 'div' => 'facility', 'data' => 'data', 'ora' => false, 'predef' => ['stato' => 'bozza'],
        'base' => ['azienda_id' => 'azienda_id', 'anno' => 'anno', 'numero' => 'numero', 'stato' => 'stato', 'cliente_id' => 'cliente_id', 'oggetto' => 'oggetto', 'note' => 'note',
                   'creato' => 'creato', 'creato_da' => 'creato_da', 'aggiornato' => 'aggiornato', 'aggiornato_da' => 'aggiornato_da']],
    'preventivo' => ['tab' => 'preventivi', 'codice' => 'PRV', 'nome' => 'Preventivo', 'div' => 'facility', 'data' => 'data', 'ora' => false, 'predef' => ['stato' => 'richiesto'],
        'base' => ['azienda_id' => 'azienda_id', 'anno' => 'anno', 'numero' => 'numero', 'revisione' => 'revisione', 'stato' => 'stato', 'cliente_id' => 'cliente_id', 'oggetto' => 'oggetto', 'note' => 'note',
                   'creato' => 'creato', 'creato_da' => 'creato_da', 'aggiornato' => 'aggiornato', 'aggiornato_da' => 'aggiornato_da']],
    // RdA: la divisione è quella della richiesta (Facility o Strade); data e numero della testata dalla creazione/anno della RdA
    'rda' => ['tab' => 'rda', 'codice' => 'RDA', 'nome' => "Richiesta d'acquisto", 'div' => null, 'data' => null, 'ora' => false, 'predef' => ['stato' => 'bozza'],
        'base' => ['azienda_id' => 'azienda_id', 'divisione_id' => 'divisione_id', 'anno' => 'anno', 'numero' => 'numero', 'stato' => 'stato', 'oggetto' => 'oggetto', 'cantiere_id' => 'cantiere_id',
                   'area_id' => 'area_id', 'creato' => 'creato', 'aggiornato' => 'aggiornato']],
    'prestazione' => ['tab' => 'str_prestazioni', 'codice' => 'PRE', 'nome' => 'Documento prestazione', 'div' => 'strade', 'data' => 'data', 'ora' => false, 'predef' => ['stato' => 'registrata'],
        'est' => ['str_prest_strade', 'prestazione_id'],   // v352: dati propri dello stradale (meteo, autostrada e progressive, SIV, furgone) in una tabella collegata
        'base' => ['azienda_id' => 'azienda_id', 'anno' => 'anno', 'numero' => 'numero', 'cantiere_id' => 'cantiere_id', 'caposquadra_id' => 'caposquadra_id', 'note' => 'note',
                   'creato' => 'creato', 'creato_da' => 'creato_da', 'aggiornato' => 'aggiornato', 'aggiornato_da' => 'aggiornato_da']],
    // v353: officina. Ordine di lavoro (testata: data di accettazione, area = sede, oggetto = lavoro richiesto, stato) con i dati in off_odl;
    // intervento = prestazione di genere «officina» (stesse righe e stessa rilevazione ore della prestazione stradale), sul cantiere dell'officina
    'odl_officina' => ['tab' => 'off_odl', 'codice' => 'ODO', 'nome' => "Ordine di lavoro d'officina", 'div' => 'strade', 'data' => 'data', 'ora' => false, 'predef' => ['stato' => 'aperto'],
        'base' => ['azienda_id' => 'azienda_id', 'anno' => 'anno', 'numero' => 'numero', 'stato' => 'stato', 'area_id' => 'area_id', 'oggetto' => 'oggetto', 'note' => 'note',
                   'creato' => 'creato', 'creato_da' => 'creato_da', 'aggiornato' => 'aggiornato', 'aggiornato_da' => 'aggiornato_da']],
    // v357: consegna, ritiro e collaudo dell'officina esterna (data e ora della firma; stato registrato | annullato)
    'passaggio_off' => ['tab' => 'off_passaggi', 'codice' => 'CRM', 'nome' => 'Consegna e ritiro del mezzo (officina esterna)', 'div' => 'strade', 'data' => 'data', 'ora' => true, 'predef' => ['stato' => 'registrato'],
        'base' => ['azienda_id' => 'azienda_id', 'anno' => 'anno', 'numero' => 'numero', 'stato' => 'stato', 'area_id' => 'area_id', 'note' => 'note',
                   'creato' => 'creato', 'creato_da' => 'creato_da', 'aggiornato' => 'aggiornato', 'aggiornato_da' => 'aggiornato_da']],
    'intervento' => ['tab' => 'str_prestazioni', 'codice' => 'INT', 'nome' => "Intervento d'officina", 'div' => 'strade', 'data' => 'data', 'ora' => false, 'predef' => ['stato' => 'registrato'],
        'base' => ['azienda_id' => 'azienda_id', 'anno' => 'anno', 'numero' => 'numero', 'cantiere_id' => 'cantiere_id', 'area_id' => 'area_id', 'note' => 'note',
                   'creato' => 'creato', 'creato_da' => 'creato_da', 'aggiornato' => 'aggiornato', 'aggiornato_da' => 'aggiornato_da']],
    // programmazione della squadra (v115): il numero della squadra nel giorno resta nella sua tabella; anno e numero del documento si leggono come doc_anno e doc_numero
    'programmazione' => ['tab' => 'str_prog_squadre', 'codice' => 'PRG', 'nome' => 'Programmazione della squadra', 'div' => 'strade', 'data' => 'data', 'ora' => false, 'predef' => ['stato' => 'bozza'],
        'alias' => ['anno' => 'doc_anno', 'numero' => 'doc_numero'],
        'base' => ['azienda_id' => 'azienda_id', 'stato' => 'stato', 'cantiere_id' => 'cantiere_id', 'area_id' => 'area_id', 'note' => 'note',
                   'creato' => 'creato', 'creato_da' => 'creato_da', 'aggiornato' => 'aggiornato', 'aggiornato_da' => 'aggiornato_da']],
    // richiesta di ferie e permessi (v119): una per dipendente e periodo; la revisione conta le rettifiche
    'ferie' => ['tab' => 'pers_ferie', 'codice' => 'FER', 'nome' => 'Richiesta di ferie e permessi', 'div' => null, 'data' => 'data', 'ora' => false, 'predef' => ['stato' => 'richiesta'],
        'base' => ['azienda_id' => 'azienda_id', 'divisione_id' => 'divisione_id', 'stato' => 'stato', 'note' => 'note', 'revisione' => 'revisione',
                   'creato' => 'creato', 'creato_da' => 'creato_da', 'aggiornato' => 'aggiornato', 'aggiornato_da' => 'aggiornato_da']],
    // il rapportino non aveva numero né azienda: azienda dal cantiere, data e numero dalla creazione (nuovi nella testata)
    'rapportino' => ['tab' => 'rapportini', 'codice' => 'RAP', 'nome' => 'Rapportino', 'div' => 'facility', 'data' => null, 'ora' => false, 'az' => 'cantiere_id', 'predef' => ['stato' => 'in_corso'],
        'base' => ['stato' => 'stato', 'cantiere_id' => 'cantiere_id', 'note' => 'note', 'creato' => 'creato', 'creato_da' => 'creato_da']],
];
/** Tipo (md_tipi) del genere di documento nell'azienda: lo crea se manca. */
function gen_tipo(int $az, string $genere): int
{
    static $c = [];
    if (isset($c["$az|$genere"])) return $c["$az|$genere"];
    $G = DOC_GENERI[$genere];
    $st = db()->prepare('SELECT id FROM md_tipi WHERE azienda_id = ? AND codice = ?'); $st->execute([$az, $G['codice']]); $id = (int)$st->fetchColumn();
    if (!$id) { db()->prepare("INSERT INTO md_tipi (azienda_id, codice, nome, ciclo, genere, attivo, ordine) VALUES (?, ?, ?, 'interno', ?, 1, 900)")->execute([$az, $G['codice'], $G['nome'], $genere]); $id = (int)db()->lastInsertId(); }
    return $c["$az|$genere"] = $id;
}
/** Prossimo numero dell'anno per il genere di documento nell'azienda (da chiamare dentro una transazione). */
function gen_numero(int $az, string $genere, int $anno): int
{
    return (int)db()->query('SELECT COALESCE(MAX(numero), 0) + 1 FROM md_teste WHERE azienda_id = ' . $az . ' AND tipo_id = ' . gen_tipo($az, $genere) . " AND anno = $anno FOR UPDATE")->fetchColumn();
}
/** Scrive un documento del genere indicato con i nomi delle colonne usati finora: testata in md_teste, dati propri nella sua tabella. $id = id della tabella del genere.
 *  La colonna data del genere (anche con l'ora per le segnalazioni) va nella testata (data) e, se c'è, nell'estensione (ora). Restituisce l'id della tabella del genere. */
function gen_scrivi(string $genere, int $id, array $campi, string $chi): int
{
    $G = DOC_GENERI[$genere]; $tab = $G['tab'];
    $B = []; $E = [];
    foreach ($campi as $k => $v) {
        if ($G['data'] !== null && $k === $G['data']) { $B['data'] = $v === null ? null : substr((string)$v, 0, 10); if ($G['ora']) $E['ora'] = $v !== null && strlen((string)$v) > 10 ? substr((string)$v, 11, 8) : null; }
        elseif (isset($G['base'][$k])) $B[$G['base'][$k]] = $v;
        else $E[$k] = $v;
    }
    foreach (['aggiornato', 'creato'] as $k) if (array_key_exists($k, $B) && $B[$k] === null) unset($B[$k]);
    if (isset($G['base']['aggiornato_da'])) $B['aggiornato_da'] = $B['aggiornato_da'] ?? $chi;
    $X = []; if (isset($G['est']) && tabella_esiste($G['est'][0])) { $cx = gen_colonne_est($G['est'][0]); foreach ($E as $k => $v) if (isset($cx[$k])) { $X[$k] = $v; unset($E[$k]); } }   // v352
    if ($id) {
        $tid = (int)db()->query("SELECT testa_id FROM $tab WHERE id = $id")->fetchColumn(); if (!$tid) throw new RuntimeException("Documento $genere $id senza testata.");
        $B += ['aggiornato_da' => $chi];
        db()->prepare('UPDATE md_teste SET ' . implode('', array_map(fn($k) => "$k = ?, ", array_keys($B))) . (isset($B['aggiornato']) ? '' : 'aggiornato = UTC_TIMESTAMP(), ') . 'id = id WHERE id = ?')->execute(array_merge(array_values($B), [$tid]));
        if ($E) db()->prepare("UPDATE $tab SET " . implode(', ', array_map(fn($k) => "$k = ?", array_keys($E))) . ' WHERE id = ?')->execute(array_merge(array_values($E), [$id]));
        if ($X) gen_est_scrivi($G['est'], $id, $X);
        return $id;
    }
    if (isset($G['az'])) { $k = (int)($B[$G['base'][$G['az']] ?? $G['az']] ?? $E[$G['az']] ?? 0); $az = (int)db()->query('SELECT azienda_id FROM cantieri WHERE id = ' . $k)->fetchColumn(); unset($E['azienda_id']); }
    else $az = (int)($B['azienda_id'] ?? AZ());
    if (!$az) throw new RuntimeException("Azienda del documento $genere non trovata.");
    $B['azienda_id'] = $az; $B['tipo_id'] = gen_tipo($az, $genere);
    $B['divisione_id'] = $B['divisione_id'] ?? ($G['div'] ? divisione_di($az, $G['div']) : (((int)(divisione_corrente()['id'] ?? 0)) ?: null));
    $B += $G['predef'] ?? [];
    $B['data'] = $B['data'] ?? gmdate('Y-m-d'); $B['anno'] = $B['anno'] ?? (int)substr($B['data'], 0, 4); $B['numero'] = $B['numero'] ?? gen_numero($az, $genere, (int)$B['anno']);
    $B['creato_da'] = $B['creato_da'] ?? $chi; $B['aggiornato_da'] = $B['aggiornato_da'] ?? $chi;
    $agg = ['creato' => 'UTC_TIMESTAMP()', 'aggiornato' => 'UTC_TIMESTAMP()'];
    foreach (array_keys($agg) as $k) if (isset($B[$k])) unset($agg[$k]);
    db()->prepare('INSERT INTO md_teste (' . implode(', ', array_merge(array_keys($B), array_keys($agg))) . ') VALUES (' . implode(', ', array_merge(array_fill(0, count($B), '?'), array_values($agg))) . ')')->execute(array_values($B));
    $tid = (int)db()->lastInsertId(); $E['testa_id'] = $tid;
    db()->prepare("INSERT INTO $tab (" . implode(', ', array_keys($E)) . ') VALUES (' . implode(', ', array_fill(0, count($E), '?')) . ')')->execute(array_values($E));
    $nid = (int)db()->lastInsertId();
    if (isset($G['est']) && tabella_esiste($G['est'][0])) gen_est_scrivi($G['est'], $nid, $X);   // l'estensione nasce con il documento
    return $nid;
}
/** Colonne della tabella collegata di un genere (senza la chiave). */
function gen_colonne_est(string $t): array
{
    static $c = [];
    return $c[$t] ??= array_flip(array_diff(db()->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = " . db()->quote($t))->fetchAll(PDO::FETCH_COLUMN), ['prestazione_id']));
}
/** Scrive (o crea) la riga della tabella collegata. */
function gen_est_scrivi(array $est, int $id, array $X): void
{
    [$t, $k] = $est;
    $cols = array_keys($X);
    db()->prepare("INSERT INTO $t ($k" . ($cols ? ', ' . implode(', ', $cols) : '') . ') VALUES (?' . str_repeat(', ?', count($cols)) . ')'
        . ($cols ? ' ON DUPLICATE KEY UPDATE ' . implode(', ', array_map(fn($c) => "$c = VALUES($c)", $cols)) : " ON DUPLICATE KEY UPDATE $k = $k"))->execute(array_merge([$id], array_values($X)));
}
/** Porta le colonne della testata di una tabella di genere in md_teste (stessi valori), lasciando nella tabella i dati propri e testa_id. */
function riorg_genere(PDO $pdo, string $genere): void
{
    $G = DOC_GENERI[$genere]; $tab = $G['tab'];
    if (colonna_esiste($tab, 'testa_id')) { riorg_vista_genere($pdo, $genere); return; }
    $pdo->exec("ALTER TABLE $tab ADD testa_id INT NULL AFTER id" . ($G['ora'] ? ', ADD ora TIME NULL AFTER testa_id' : ''));
    $prog = [];
    foreach ($pdo->query("SELECT * FROM $tab ORDER BY id")->fetchAll() as $r) {
        $az = isset($G['az']) ? (int)$pdo->query('SELECT azienda_id FROM cantieri WHERE id = ' . (int)$r[$G['az']])->fetchColumn() : (int)$r['azienda_id'];
        if (!$az) $az = (int)$pdo->query('SELECT MIN(id) FROM aziende')->fetchColumn();
        $B = [];
        foreach ($G['base'] as $k => $c) $B[$c] = $r[$k];
        if (array_key_exists('oggetto', $B)) $B['oggetto'] = (string)$B['oggetto'];
        $d = $G['data'] !== null ? (string)$r[$G['data']] : (string)($r['creato'] ?? $r['aggiornato'] ?? gmdate('Y-m-d'));
        $B['data'] = substr($d, 0, 10); $B['azienda_id'] = $az; $B['tipo_id'] = gen_tipo($az, $genere); $B['divisione_id'] = $B['divisione_id'] ?? ($G['div'] ? divisione_di($az, $G['div']) : null);
        $B += $G['predef'] ?? [];
        if (!isset($B['anno'])) { $B['anno'] = (int)substr($B['data'], 0, 4); $prog["$az|{$B['anno']}"] = ($prog["$az|{$B['anno']}"] ?? 0) + 1; $B['numero'] = $prog["$az|{$B['anno']}"]; }
        $B['creato'] = $B['creato'] ?? ($r['aggiornato'] ?? gmdate('Y-m-d H:i:s')); $B['aggiornato'] = $B['aggiornato'] ?? $B['creato'];
        $B['creato_da'] = $B['creato_da'] ?? ($r['aggiornato_da'] ?? ''); $B['aggiornato_da'] = $B['aggiornato_da'] ?? $B['creato_da'];
        $pdo->prepare('INSERT INTO md_teste (' . implode(', ', array_keys($B)) . ') VALUES (' . implode(', ', array_fill(0, count($B), '?')) . ')')->execute(array_values($B));
        $set = 'testa_id = ' . (int)$pdo->lastInsertId();
        if ($G['ora']) $set .= ', ora = ' . (strlen($d) > 10 ? $pdo->quote(substr($d, 11, 8)) : 'NULL');
        $pdo->exec("UPDATE $tab SET $set WHERE id = " . (int)$r['id']);
    }
    // via dalla tabella le colonne passate alla testata (con indici e vincoli che le usano)
    $via = array_keys($G['base']); if ($G['data'] !== null) $via[] = $G['data'];
    if (!isset($G['base']['azienda_id']) && colonna_esiste($tab, 'azienda_id')) $via[] = 'azienda_id';
    $q = $pdo->quote($tab); $in = implode(',', array_map(fn($c) => $pdo->quote($c), $via));
    foreach ($pdo->query("SELECT DISTINCT k.CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_NAME = k.CONSTRAINT_NAME AND r.CONSTRAINT_SCHEMA = k.TABLE_SCHEMA
        WHERE k.TABLE_SCHEMA = DATABASE() AND k.TABLE_NAME = $q AND k.COLUMN_NAME IN ($in)")->fetchAll(PDO::FETCH_COLUMN) as $f) $pdo->exec("ALTER TABLE $tab DROP FOREIGN KEY `$f`");
    foreach ($pdo->query("SELECT DISTINCT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = $q AND COLUMN_NAME IN ($in) AND INDEX_NAME <> 'PRIMARY'")->fetchAll(PDO::FETCH_COLUMN) as $k)
        $pdo->exec("ALTER TABLE $tab DROP INDEX `$k`");
    $pdo->exec("ALTER TABLE $tab DROP COLUMN " . implode(', DROP COLUMN ', $via) . ", MODIFY testa_id INT NOT NULL, ADD UNIQUE KEY uk_{$tab}_testa (testa_id), ADD CONSTRAINT fk_{$tab}_testa FOREIGN KEY (testa_id) REFERENCES md_teste(id) ON DELETE CASCADE");
    riorg_vista_genere($pdo, $genere);   // gli id della tabella non cambiano: collegamenti, allegati e storico restano validi
}
/** Vista con le colonne di prima: dati propri + colonne della testata con i loro nomi (+ azienda e divisione). */
function riorg_vista_genere(PDO $pdo, string $genere): void
{
    $G = DOC_GENERI[$genere]; $tab = $G['tab'];
    $own = array_values(array_filter($pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = " . $pdo->quote($tab) . " ORDER BY ORDINAL_POSITION")->fetchAll(PDO::FETCH_COLUMN), fn($c) => $c !== 'ora'));
    $sel = array_map(fn($c) => "x.$c", $own);
    foreach ($G['base'] as $k => $c) $sel[] = "h.$c AS $k";
    if ($G['data'] !== null) $sel[] = ($G['ora'] ? 'IF(x.ora IS NULL, CAST(h.data AS DATETIME), TIMESTAMP(h.data, x.ora))' : 'h.data') . ' AS ' . $G['data'];
    if (!isset($G['base']['azienda_id'])) $sel[] = 'h.azienda_id AS azienda_id';
    foreach (['anno', 'numero'] as $c) if (!isset($G['base'][$c])) $sel[] = "h.$c AS " . ($G['alias'][$c] ?? $c);
    if (!isset($G['base']['divisione_id'])) $sel[] = 'h.divisione_id AS divisione_id';
    $join = '';
    if (isset($G['est']) && tabella_esiste($G['est'][0])) {   // v352: colonne della tabella collegata (stesse colonne di prima per chi legge la vista)
        [$et, $ek] = $G['est'];
        foreach ($pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = " . $pdo->quote($et) . " ORDER BY ORDINAL_POSITION")->fetchAll(PDO::FETCH_COLUMN) as $c) if ($c !== $ek) $sel[] = "e.$c";
        $join = " LEFT JOIN $et e ON e.$ek = x.id";
    }
    $pdo->exec("CREATE OR REPLACE VIEW v_$tab AS SELECT " . implode(', ', $sel) . " FROM $tab x JOIN md_teste h ON h.id = x.testa_id$join");
}
function riorg_3a(PDO $pdo): void
{
    if (!colonna_esiste('md_tipi', 'genere')) $pdo->exec("ALTER TABLE md_tipi ADD genere VARCHAR(20) NOT NULL DEFAULT 'motore' AFTER codice");
    if (!colonna_esiste('md_teste', 'divisione_id')) {
        $pdo->exec("ALTER TABLE md_teste ADD divisione_id INT NULL AFTER azienda_id, ADD oggetto VARCHAR(255) NOT NULL DEFAULT '' AFTER riferimento, MODIFY stato VARCHAR(30) NOT NULL DEFAULT 'bozza'");
        $pdo->exec("UPDATE md_teste h JOIN divisioni d ON d.azienda_id = h.azienda_id AND d.codice = 'strade' SET h.divisione_id = d.id");
        $pdo->exec('ALTER TABLE md_teste ADD CONSTRAINT fk_mdh_div FOREIGN KEY (divisione_id) REFERENCES divisioni(id) ON DELETE SET NULL');
    }
    riorg_genere($pdo, 'segnalazione');
}
function riorg_3b(PDO $pdo): void
{
    riorg_genere($pdo, 'richiesta');
    riorg_genere($pdo, 'rapportino');
}
/** Fase 2C: i collegamenti di un file (allegato) a uno o più oggetti si chiamano allegati_link (prima documenti_link, nome che si confondeva con la tabella dei documenti); vincolo verso il file. */
function riorg_2c(PDO $pdo): void
{
    if (!tabella_esiste('documenti_link')) return;
    $pdo->exec('DELETE FROM documenti_link WHERE allegato_id NOT IN (SELECT id FROM allegati)');
    $pdo->exec('RENAME TABLE documenti_link TO allegati_link');
    $fk = $pdo->query("SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'allegati_link'")->fetchColumn();
    if (!(int)$fk) $pdo->exec('ALTER TABLE allegati_link ADD CONSTRAINT fk_al_all FOREIGN KEY (allegato_id) REFERENCES allegati(id) ON DELETE CASCADE');
    $pdo->exec("ALTER TABLE allegati_link MODIFY oggetto VARCHAR(20) NOT NULL");
}

/* ---------------- fase 2B: documento unico + dati propri ---------------- */
/** Colonne della tabella unica dei documenti (le altre dei documenti del personale sono nell'estensione). */
const DOC_BASE = ['azienda_id', 'divisione_id', 'genere', 'categoria_id', 'descrizione', 'data_doc', 'scadenza', 'stato', 'numero', 'note'];
const DOC_PERS = ['dipendente_id', 'tipo_id', 'padre_id', 'prevista', 'ore', 'livello', 'rischio', 'tronco', 'aq_id', 'att_id', 'contratto_cliente', 'ccnl_livello_id', 'tipo_contratto', 'categorie', 'giudizio', 'limitazioni', 'origine', 'tag'];
const DOC_CLI = ['cliente_id', 'data_inizio', 'data_fine', 'data_rinnovo', 'istat'];
function riorg_2b(PDO $pdo, string $T): void
{
    if (tabella_esiste('str_dip_doc')) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS documenti_personale (documento_id INT NOT NULL PRIMARY KEY, dipendente_id INT NOT NULL, tipo_id INT NOT NULL, padre_id INT NULL, prevista DATE NULL,
            ore DECIMAL(6,1) NULL, livello VARCHAR(40) NOT NULL DEFAULT '', rischio VARCHAR(20) NOT NULL DEFAULT '', tronco VARCHAR(20) NOT NULL DEFAULT '', aq_id INT NULL, att_id INT NULL,
            contratto_cliente VARCHAR(60) NOT NULL DEFAULT '', ccnl_livello_id INT NULL, tipo_contratto VARCHAR(30) NOT NULL DEFAULT '', categorie TEXT NULL, giudizio VARCHAR(60) NOT NULL DEFAULT '',
            limitazioni TEXT NULL, origine VARCHAR(12) NOT NULL DEFAULT '', tag VARCHAR(500) NOT NULL DEFAULT '', KEY k_dp_dip (dipendente_id, tipo_id), KEY k_dp_tipo (tipo_id), KEY k_dp_padre (padre_id)) $T");
        $c = implode(', ', DOC_PERS);
        $pdo->exec("INSERT IGNORE INTO documenti_personale (documento_id, $c) SELECT id, $c FROM str_dip_doc");
        // la tabella dei documenti del personale diventa la tabella unica dei documenti (stessi id: i vincoli di rinnovi, lettere ed eventi la seguono)
        foreach ($pdo->query("SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'str_dip_doc' AND CONSTRAINT_TYPE = 'FOREIGN KEY'")->fetchAll(PDO::FETCH_COLUMN) as $f)
            $pdo->exec("ALTER TABLE str_dip_doc DROP FOREIGN KEY `$f`");
        $pdo->exec("ALTER TABLE str_dip_doc ADD azienda_id INT NULL AFTER id, ADD divisione_id INT NULL AFTER azienda_id, ADD genere VARCHAR(20) NOT NULL DEFAULT 'archivio' AFTER divisione_id,
            ADD categoria_id INT NULL AFTER genere, CHANGE data data_doc DATE NULL, MODIFY descrizione TEXT NULL AFTER categoria_id, ADD creato_da VARCHAR(60) NOT NULL DEFAULT '' AFTER creato");
        $pdo->exec("UPDATE str_dip_doc x JOIN dipendenti d ON d.id = x.dipendente_id LEFT JOIN divisioni v ON v.azienda_id = d.azienda_id AND v.codice = 'strade' LEFT JOIN str_doc_tipi t ON t.id = x.tipo_id
            SET x.azienda_id = d.azienda_id, x.divisione_id = v.id, x.genere = 'personale', x.categoria_id = t.categoria_id, x.creato_da = x.aggiornato_da");
        foreach ($pdo->query("SELECT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'str_dip_doc' AND INDEX_NAME <> 'PRIMARY' GROUP BY INDEX_NAME")->fetchAll(PDO::FETCH_COLUMN) as $k)
            $pdo->exec("ALTER TABLE str_dip_doc DROP INDEX `$k`");
        $pdo->exec('ALTER TABLE str_dip_doc DROP COLUMN ' . implode(', DROP COLUMN ', DOC_PERS));
        $pdo->exec('RENAME TABLE str_dip_doc TO documenti');
        $pdo->exec("UPDATE storico_modifiche SET tabella = 'documenti' WHERE tabella = 'str_dip_doc'");
    } elseif (!tabella_esiste('documenti')) {
        $pdo->exec("CREATE TABLE documenti (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NULL, divisione_id INT NULL, genere VARCHAR(20) NOT NULL DEFAULT 'archivio', categoria_id INT NULL, descrizione TEXT NULL,
            data_doc DATE NULL, scadenza DATE NULL, stato VARCHAR(30) NOT NULL DEFAULT '', numero VARCHAR(60) NOT NULL DEFAULT '', note TEXT NULL, creato DATETIME NOT NULL, creato_da VARCHAR(60) NOT NULL DEFAULT '',
            aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '') $T");
    }
    // documenti dei clienti: testata nella tabella unica, dati propri in documenti_clienti
    $pdo->exec("CREATE TABLE IF NOT EXISTS documenti_clienti (documento_id INT NOT NULL PRIMARY KEY, cliente_id INT NOT NULL, data_inizio DATE NULL, data_fine DATE NULL, data_rinnovo DATE NULL,
        istat TINYINT(1) NOT NULL DEFAULT 0, KEY k_dc_cli (cliente_id)) $T");
    if (tabella_esiste('documenti_cliente')) {
        $ins = $pdo->prepare("INSERT INTO documenti (azienda_id, divisione_id, genere, categoria_id, descrizione, data_doc, scadenza, note, creato, creato_da, aggiornato, aggiornato_da) VALUES (?, ?, 'cliente', ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $ext = $pdo->prepare('INSERT INTO documenti_clienti (documento_id, cliente_id, data_inizio, data_fine, data_rinnovo, istat) VALUES (?, ?, ?, ?, ?, ?)');
        $mappa = [];
        foreach ($pdo->query("SELECT d.*, c.azienda_id az, v.id div_id FROM documenti_cliente d JOIN clienti c ON c.id = d.cliente_id LEFT JOIN divisioni v ON v.azienda_id = c.azienda_id AND v.codice = 'facility' ORDER BY d.id")->fetchAll() as $r) {
            $ins->execute([$r['az'], $r['div_id'], $r['tipo_allegato_id'], $r['descrizione'], $r['data_inizio'], $r['data_fine'], $r['note'], $r['aggiornato'], $r['aggiornato_da'], $r['aggiornato'], $r['aggiornato_da']]);
            $nid = (int)$pdo->lastInsertId(); $mappa[(int)$r['id']] = $nid;
            $ext->execute([$nid, $r['cliente_id'], $r['data_inizio'], $r['data_fine'], $r['data_rinnovo'], $r['istat']]);
        }
        // i file puntano al nuovo id (prima in negativo per non confondere vecchi e nuovi numeri)
        foreach ($mappa as $o => $n) $pdo->prepare("UPDATE allegati SET ref_id = ? WHERE tipo = 'cliente' AND ref_id = ?")->execute([-$n, $o]);
        $pdo->exec("UPDATE allegati SET ref_id = -ref_id WHERE tipo = 'cliente' AND ref_id < 0");
        $pdo->exec("DELETE FROM allegati WHERE tipo = 'cliente' AND ref_id NOT IN (SELECT documento_id FROM documenti_clienti)");
        $pdo->exec('DROP TABLE documenti_cliente');
    }
    // vincoli
    $pdo->exec("UPDATE documenti SET categoria_id = NULL WHERE categoria_id IS NOT NULL AND categoria_id NOT IN (SELECT id FROM doc_categorie)");
    $pdo->exec("ALTER TABLE documenti MODIFY azienda_id INT NOT NULL, ADD KEY k_doc_az (azienda_id, divisione_id, genere), ADD KEY k_doc_scad (scadenza),
        ADD CONSTRAINT fk_doc_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), ADD CONSTRAINT fk_doc_div FOREIGN KEY (divisione_id) REFERENCES divisioni(id) ON DELETE SET NULL,
        ADD CONSTRAINT fk_doc_cat FOREIGN KEY (categoria_id) REFERENCES doc_categorie(id) ON DELETE SET NULL");
    $pdo->exec("ALTER TABLE documenti_personale ADD CONSTRAINT fk_dp_doc FOREIGN KEY (documento_id) REFERENCES documenti(id) ON DELETE CASCADE,
        ADD CONSTRAINT fk_dp_dip FOREIGN KEY (dipendente_id) REFERENCES dipendenti(id) ON DELETE CASCADE, ADD CONSTRAINT fk_dp_tipo FOREIGN KEY (tipo_id) REFERENCES str_doc_tipi(id),
        ADD CONSTRAINT fk_dp_padre FOREIGN KEY (padre_id) REFERENCES documenti(id) ON DELETE CASCADE, ADD CONSTRAINT fk_dp_aq FOREIGN KEY (aq_id) REFERENCES str_accordi_quadro(id),
        ADD CONSTRAINT fk_dp_att FOREIGN KEY (att_id) REFERENCES str_attuativi(id), ADD CONSTRAINT fk_dp_ccl FOREIGN KEY (ccnl_livello_id) REFERENCES str_ccnl_livelli(id)");
    $pdo->exec("ALTER TABLE documenti_clienti ADD CONSTRAINT fk_dc_doc FOREIGN KEY (documento_id) REFERENCES documenti(id) ON DELETE CASCADE,
        ADD CONSTRAINT fk_dc_cli FOREIGN KEY (cliente_id) REFERENCES clienti(id) ON DELETE CASCADE");
    riorg_viste_documenti($pdo);
}
/** Viste con i nomi usati finora dal programma: documenti del personale (come str_dip_doc) e dei clienti (come documenti_cliente). */
function riorg_viste_documenti(PDO $pdo): void
{
    $pdo->exec('CREATE OR REPLACE VIEW v_str_dip_doc AS SELECT d.id, p.dipendente_id, p.tipo_id, p.padre_id, d.data_doc AS data, d.scadenza, p.prevista, d.stato, d.numero, p.ore, p.livello, p.rischio, p.tronco,
        p.aq_id, p.att_id, p.contratto_cliente, p.ccnl_livello_id, p.tipo_contratto, p.categorie, p.giudizio, p.limitazioni, d.descrizione, d.note, p.origine, d.creato, d.aggiornato, d.aggiornato_da, p.tag,
        d.azienda_id, d.divisione_id, d.categoria_id FROM documenti d JOIN documenti_personale p ON p.documento_id = d.id');
    $pdo->exec('CREATE OR REPLACE VIEW v_documenti_cliente AS SELECT d.id, c.cliente_id, d.categoria_id AS tipo_allegato_id, d.descrizione, c.data_inizio, c.data_fine, c.data_rinnovo, c.istat, d.note,
        d.aggiornato, d.aggiornato_da, d.azienda_id FROM documenti d JOIN documenti_clienti c ON c.documento_id = d.id');
}
/** Scrive un documento del personale (nomi come la vecchia str_dip_doc: data, dipendente_id, tipo_id…): testata in documenti, dati propri in documenti_personale. */
function dpers_scrivi(int $id, array $campi, string $chi): int
{
    if (array_key_exists('data', $campi)) { $campi['data_doc'] = $campi['data']; unset($campi['data']); }
    unset($campi['creato'], $campi['aggiornato'], $campi['aggiornato_da']);
    $B = array_intersect_key($campi, array_flip(DOC_BASE)); $E = array_intersect_key($campi, array_flip(DOC_PERS));
    if ($x = array_diff_key($campi, $B, $E)) throw new RuntimeException('Campi del documento non previsti: ' . implode(', ', array_keys($x)));
    if (isset($E['tipo_id'])) $B['categoria_id'] = db()->query('SELECT categoria_id FROM str_doc_tipi WHERE id = ' . (int)$E['tipo_id'])->fetchColumn() ?: null;
    if ($id) {
        db()->prepare('UPDATE documenti SET ' . implode('', array_map(fn($k) => "$k = ?, ", array_keys($B))) . 'aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute(array_merge(array_values($B), [$chi, $id]));
        if ($E) db()->prepare('UPDATE documenti_personale SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($E))) . ' WHERE documento_id = ?')->execute(array_merge(array_values($E), [$id]));
        return $id;
    }
    $az = (int)db()->query('SELECT azienda_id FROM dipendenti WHERE id = ' . (int)($E['dipendente_id'] ?? 0))->fetchColumn(); if (!$az) throw new RuntimeException('Dipendente del documento non trovato.');
    $B += ['azienda_id' => $az, 'divisione_id' => divisione_di($az, 'strade'), 'genere' => 'personale'];
    db()->prepare('INSERT INTO documenti (' . implode(', ', array_keys($B)) . ', creato, creato_da, aggiornato, aggiornato_da) VALUES (' . str_repeat('?, ', count($B)) . 'UTC_TIMESTAMP(), ?, UTC_TIMESTAMP(), ?)')
        ->execute(array_merge(array_values($B), [$chi, $chi]));
    $id = (int)db()->lastInsertId();
    db()->prepare('INSERT INTO documenti_personale (documento_id, ' . implode(', ', array_keys($E)) . ') VALUES (?' . str_repeat(', ?', count($E)) . ')')->execute(array_merge([$id], array_values($E)));
    return $id;
}
/** Scrive un documento del cliente (nomi come la vecchia documenti_cliente). */
function dcli_scrivi(int $id, array $campi, string $chi): int
{
    $B = []; $E = array_intersect_key($campi, array_flip(DOC_CLI));
    foreach (['tipo_allegato_id' => 'categoria_id', 'descrizione' => 'descrizione', 'note' => 'note'] as $k => $c) if (array_key_exists($k, $campi)) $B[$c] = $campi[$k];
    if (array_key_exists('data_inizio', $E)) $B['data_doc'] = $E['data_inizio'];
    if (array_key_exists('data_fine', $E)) $B['scadenza'] = $E['data_fine'];
    if ($id) {
        db()->prepare('UPDATE documenti SET ' . implode('', array_map(fn($k) => "$k = ?, ", array_keys($B))) . 'aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute(array_merge(array_values($B), [$chi, $id]));
        if ($E) db()->prepare('UPDATE documenti_clienti SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($E))) . ' WHERE documento_id = ?')->execute(array_merge(array_values($E), [$id]));
        return $id;
    }
    $az = (int)db()->query('SELECT azienda_id FROM clienti WHERE id = ' . (int)($E['cliente_id'] ?? 0))->fetchColumn(); if (!$az) throw new RuntimeException('Cliente del documento non trovato.');
    $B += ['azienda_id' => $az, 'divisione_id' => divisione_di($az, 'facility'), 'genere' => 'cliente'];
    db()->prepare('INSERT INTO documenti (' . implode(', ', array_keys($B)) . ', creato, creato_da, aggiornato, aggiornato_da) VALUES (' . str_repeat('?, ', count($B)) . 'UTC_TIMESTAMP(), ?, UTC_TIMESTAMP(), ?)')
        ->execute(array_merge(array_values($B), [$chi, $chi]));
    $id = (int)db()->lastInsertId();
    db()->prepare('INSERT INTO documenti_clienti (documento_id, ' . implode(', ', array_keys($E)) . ') VALUES (?' . str_repeat(', ?', count($E)) . ')')->execute(array_merge([$id], array_values($E)));
    return $id;
}

/* ---------------- fase 2A: archivio unico dei file (allegati) ---------------- */
/** Proprietario di ogni tipo di allegato: [SQL che dà l'azienda dell'oggetto ref_id (alias x = allegati), divisione: codice, 'col' (dall'oggetto) o null = comune a tutte]. */
const ALL_PROPRIETARI = [
    'richiesta' => ['SELECT o.azienda_id FROM richieste_extra o WHERE o.id = x.ref_id', 'facility'],
    'rapportino' => ['SELECT k.azienda_id FROM rapportini o JOIN cantieri k ON k.id = o.cantiere_id WHERE o.id = x.ref_id', 'facility'],
    'cliente' => ['SELECT c.azienda_id FROM documenti_cliente o JOIN clienti c ON c.id = o.cliente_id WHERE o.id = x.ref_id', 'facility'],
    'prev_stampa' => ['SELECT o.azienda_id FROM preventivi o WHERE o.id = x.ref_id', 'facility'], 'prev_corredo' => ['SELECT o.azienda_id FROM preventivi o WHERE o.id = x.ref_id', 'facility'],
    'prev_pdf' => ['SELECT o.azienda_id FROM preventivi o WHERE o.id = x.ref_id', 'facility'], 'segnalazione' => ['SELECT o.azienda_id FROM segnalazioni o WHERE o.id = x.ref_id', 'facility'],
    'contr_stampa' => ['SELECT o.azienda_id FROM contratti o WHERE o.id = x.ref_id', 'facility'], 'contr_corredo' => ['SELECT o.azienda_id FROM contratti o WHERE o.id = x.ref_id', 'facility'],
    'contr_pdf' => ['SELECT o.azienda_id FROM contratti o WHERE o.id = x.ref_id', 'facility'],
    'str_aq' => ['SELECT o.azienda_id FROM str_accordi_quadro o WHERE o.id = x.ref_id', 'strade'], 'str_att' => ['SELECT o.azienda_id FROM str_attuativi o WHERE o.id = x.ref_id', 'strade'],
    'str_odl' => ['SELECT o.azienda_id FROM str_odl o WHERE o.id = x.ref_id', 'strade'], 'str_prest' => ['SELECT o.azienda_id FROM str_prestazioni o WHERE o.id = x.ref_id', 'strade'],
    'str_dipdoc' => ['SELECT d.azienda_id FROM str_dip_doc o JOIN dipendenti d ON d.id = o.dipendente_id WHERE o.id = x.ref_id', 'strade'],
    'str_ccnl' => ['SELECT o.azienda_id FROM str_ccnl o WHERE o.id = x.ref_id', 'strade'],
    'str_cantiere' => ['SELECT o.azienda_id FROM cantieri o WHERE o.id = x.ref_id', 'col', 'SELECT o.divisione_id FROM cantieri o WHERE o.id = x.ref_id'],
    'str_fornitore' => ['SELECT o.azienda_id FROM fornitori o WHERE o.id = x.ref_id', null], 'art_tecnica' => ['SELECT o.azienda_id FROM articoli o WHERE o.id = x.ref_id', null],
    'art_sicurezza' => ['SELECT o.azienda_id FROM articoli o WHERE o.id = x.ref_id', null],
    'aw_doc' => ['SELECT w.azienda_id FROM art_web_proposte p JOIN art_web w ON w.id = p.web_id WHERE p.id = x.ref_id', null],
    'artf_tecnica' => ['SELECT o.azienda_id FROM articoli_fornitori f JOIN articoli o ON o.id = f.articolo_id WHERE f.id = x.ref_id', null], 'artf_sicurezza' => ['SELECT o.azienda_id FROM articoli_fornitori f JOIN articoli o ON o.id = f.articolo_id WHERE f.id = x.ref_id', null],
    'rda' => ['SELECT o.azienda_id FROM rda o WHERE o.id = x.ref_id', 'col', 'SELECT o.divisione_id FROM rda o WHERE o.id = x.ref_id'],
    'str_hr_rich' => ['SELECT o.azienda_id FROM str_hr_richieste o WHERE o.id = x.ref_id', 'strade'], 'str_hr_modello' => ['SELECT o.azienda_id FROM str_hr_modelli o WHERE o.id = x.ref_id', 'strade'],
    'str_hr_lettera' => ['SELECT o.azienda_id FROM str_hr_lettere o WHERE o.id = x.ref_id', 'strade'],
    'str_hr_firma' => ['SELECT MIN(o.azienda_id) FROM utenti_aziende o WHERE o.utente_id = x.ref_id', 'strade'],
    'str_prog' => ['SELECT o.azienda_id FROM str_prog_squadre o WHERE o.id = x.ref_id', 'strade'], 'str_anomalia' => ['SELECT o.azienda_id FROM str_anomalie o WHERE o.id = x.ref_id', 'strade'],
    'art_indizio' => ['SELECT o.azienda_id FROM art_indizi o WHERE o.id = x.ref_id', null],   // v335: foto degli indizi sugli articoli
    'str_mezzo' => ['SELECT o.azienda_id FROM mezzi o WHERE o.id = x.ref_id', null], 'mz_modello' => ['SELECT o.azienda_id FROM mezzi_modelli o WHERE o.id = x.ref_id', 'strade'], 'str_segn' => ['SELECT o.azienda_id FROM str_segn_doc o WHERE o.id = x.ref_id', 'strade'], 'mag_lotto' => ['SELECT o.azienda_id FROM mag_lotti o WHERE o.id = x.ref_id', 'strade'], 'mag_arrivo' => ['SELECT o.azienda_id FROM mag_arrivi o WHERE o.id = x.ref_id', 'strade'],
    'ns_spesa' => ['SELECT h.azienda_id FROM md_righe o JOIN md_teste h ON h.id = o.testa_id WHERE o.id = x.ref_id', 'col', 'SELECT h.divisione_id FROM md_righe o JOIN md_teste h ON h.id = o.testa_id WHERE o.id = x.ref_id'],
    'str_segn_img' => ['SELECT d.azienda_id FROM str_segn_righe o JOIN str_segn_doc d ON d.id = o.doc_id WHERE o.id = x.ref_id', 'strade'],
    'sol_controllo' => ['SELECT o.azienda_id FROM sol_controlli o WHERE o.id = x.ref_id', 'strade'], 'sol_doc' => ['SELECT o.azienda_id FROM attrezzature o WHERE o.id = x.ref_id', 'strade'],
];
/** Id della divisione con questo codice nell'azienda (null se non c'è). */
function divisione_di(int $az, string $codice): ?int
{
    static $c = [];
    if (!array_key_exists("$az|$codice", $c)) { $st = db()->prepare('SELECT id FROM divisioni WHERE azienda_id = ? AND codice = ?'); $st->execute([$az, $codice]); $c["$az|$codice"] = ($x = (int)$st->fetchColumn()) ?: null; }
    return $c["$az|$codice"];
}
/** Azienda e divisione di un nuovo allegato del tipo indicato (azienda corrente o quella data; divisione corrente o di quel tipo; null per gli allegati comuni a tutte le divisioni). */
function all_ctx(string $tipo, ?int $az = null): array
{
    $az = $az ?? AZ(); $p = ALL_PROPRIETARI[$tipo] ?? [null, 'corrente'];
    if ($p[1] === null) return [$az, null];
    if ($p[1] === 'facility' || $p[1] === 'strade') return [$az, divisione_di($az, $p[1])];
    return [$az, ((int)(divisione_corrente()['id'] ?? 0)) ?: null];
}
function riorg_2a(PDO $pdo): void
{
    if (!colonna_esiste('allegati', 'tipo_allegato_id')) return;   // già fatto
    // categoria unica: il tipo dell'allegato (richieste, rapportini) era una sottocategoria dei documenti
    $pdo->exec('UPDATE allegati SET categoria_id = tipo_allegato_id WHERE categoria_id IS NULL AND tipo_allegato_id IS NOT NULL');
    foreach ($pdo->query("SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'allegati' AND CONSTRAINT_TYPE = 'FOREIGN KEY'")->fetchAll(PDO::FETCH_COLUMN) as $f)
        $pdo->exec("ALTER TABLE allegati DROP FOREIGN KEY `$f`");
    $pdo->exec('ALTER TABLE allegati DROP COLUMN tipo_allegato_id');
    // azienda e divisione dall'oggetto proprietario
    foreach (ALL_PROPRIETARI as $t => $p) {
        $pdo->exec("UPDATE allegati x SET x.azienda_id = ($p[0]) WHERE x.tipo = '$t' AND x.azienda_id IS NULL");
        if ($p[1] === 'facility' || $p[1] === 'strade') $pdo->exec("UPDATE allegati x JOIN divisioni d ON d.azienda_id = x.azienda_id AND d.codice = '$p[1]' SET x.divisione_id = d.id WHERE x.tipo = '$t' AND x.divisione_id IS NULL");
        elseif ($p[1] === 'col') $pdo->exec("UPDATE allegati x SET x.divisione_id = ($p[2]) WHERE x.tipo = '$t' AND x.divisione_id IS NULL");
    }
    // allegati rimasti senza oggetto (oggetto eliminato): all'azienda più bassa, segnati nella descrizione
    $orf = (int)$pdo->query('SELECT COUNT(*) FROM allegati WHERE azienda_id IS NULL')->fetchColumn();
    if ($orf) { $pdo->exec("UPDATE allegati SET descrizione = LEFT(CONCAT('[senza oggetto] ', descrizione), 255), azienda_id = (SELECT MIN(id) FROM aziende) WHERE azienda_id IS NULL"); error_log("riorg_2a: $orf allegati senza oggetto"); }
    $pdo->exec('UPDATE allegati SET categoria_id = NULL WHERE categoria_id IS NOT NULL AND categoria_id NOT IN (SELECT id FROM doc_categorie)');
    $pdo->exec('ALTER TABLE allegati MODIFY azienda_id INT NOT NULL, ADD KEY k_all_az (azienda_id, divisione_id),
        ADD CONSTRAINT fk_all_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), ADD CONSTRAINT fk_all_div FOREIGN KEY (divisione_id) REFERENCES divisioni(id) ON DELETE SET NULL,
        ADD CONSTRAINT fk_all_cat FOREIGN KEY (categoria_id) REFERENCES doc_categorie(id) ON DELETE SET NULL');
}

/* ---------------- fase 1E: tabelle della struttura precedente ---------------- */
/** Tabelle sostituite: ruoli e permessi (ora per divisione), accessi ai programmi (ora divisioni), tipi di allegato (ora sottocategorie dei documenti),
 *  attività extra (ora richieste extra), BT e richieste al magazzino (ora nel motore documenti). Si eliminano solo se vuote o già trasferite. */
const RIORG_VECCHIE = ['utenti_programmi' => 1, 'permessi' => 1, 'ruoli' => 1, 'tipi_allegato' => 1, 'attivita_extra' => 0, 'str_rmag_righe' => 0, 'str_rmag' => 0, 'str_bt_righe' => 0, 'str_bt' => 0];
function riorg_1e(PDO $pdo): void
{
    $md = (int)$pdo->query("SELECT COUNT(*) FROM impostazioni WHERE chiave LIKE 'md_migrato_%'")->fetchColumn();
    foreach (RIORG_VECCHIE as $t => $giaTrasferita) {
        if (!tabella_esiste($t)) continue;
        $n = (int)$pdo->query("SELECT COUNT(*) FROM $t")->fetchColumn();
        // i dati di BT e richieste al magazzino sono stati copiati nel motore documenti (md_migra) se l'azienda lo ha inizializzato
        $ok = $giaTrasferita || $n === 0 || (str_starts_with($t, 'str_') && $md);
        if (!$ok) { error_log("riorg_1e: $t non eliminata ($n righe)"); continue; }
        foreach ($pdo->query("SELECT TABLE_NAME, CONSTRAINT_NAME FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = " . $pdo->quote($t))->fetchAll() as $f)
            $pdo->exec("ALTER TABLE `{$f['TABLE_NAME']}` DROP FOREIGN KEY `{$f['CONSTRAINT_NAME']}`");
        $pdo->exec("DROP TABLE $t");
    }
}

/* ---------------- fase 1C: dipendenti (persona unica per azienda) ---------------- */
/** Colonne che dipendono dalla coppia persona-divisione (in dipendenti_divisioni). */
const DIP_COLONNE_DIV = ['area_id'];

/** Divide «ROSSI MARIO» in cognome e nome: con il codice fiscale si sceglie il punto in cui le lettere del cognome corrispondono; altrimenti l'ultima parola è il nome. */
function riorg_dividi_nome(string $nominativo, ?string $cf): array
{
    $p = preg_split('/\s+/', trim($nominativo)); if (count($p) < 2) return [trim($nominativo), ''];
    $cod = function (string $s, bool $nome): string { $s = strtoupper(preg_replace('/[^A-Za-z]/', '', iconv('UTF-8', 'ASCII//TRANSLIT', $s) ?: $s));
        $c = preg_replace('/[AEIOU]/', '', $s); $v = preg_replace('/[^AEIOU]/', '', $s);
        if ($nome && strlen($c) >= 4) $c = $c[0] . $c[2] . $c[3];
        return substr(str_pad(substr($c . $v, 0, 3), 3, 'X'), 0, 3); };
    $cf = strtoupper(trim((string)$cf));
    if (strlen($cf) === 16) for ($i = 1; $i < count($p); $i++) {
        $cg = implode(' ', array_slice($p, 0, $i)); $nm = implode(' ', array_slice($p, $i));
        if ($cod($cg, false) === substr($cf, 0, 3) && $cod($nm, true) === substr($cf, 3, 3)) return [$cg, $nm];
    }
    // senza codice fiscale: il cognome è la prima parola (con le particelle De, Di, Da, Del, Della, La, Lo, Van, Von…), il resto è il nome
    $n = 1; while ($n < count($p) - 1 && in_array(mb_strtoupper(rtrim($p[$n - 1], "'")), ['DE', 'DI', 'DA', 'DEL', 'DELLA', 'DELLE', 'DEI', 'DEGLI', 'DAL', 'DALLA', 'LA', 'LO', 'LE', 'LI', 'VAN', 'VON', 'D', 'MC', 'MAC', 'EL', 'AL', 'BEN', 'ABU'], true)) $n++;
    return [implode(' ', array_slice($p, 0, $n)), implode(' ', array_slice($p, $n))];
}

function riorg_1c(PDO $pdo, string $T): void
{
    if (!tabella_esiste('str_dipendenti')) return;   // già fatto
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    $base = (int)$pdo->query('SELECT COALESCE(MAX(id), 0) FROM str_dipendenti')->fetchColumn();
    // vincoli verso i dipendenti Facility: si tolgono, si rinumerano i riferimenti, si ricreano verso l'anagrafica unica
    $fk = $pdo->query("SELECT k.table_name t, k.column_name c, k.constraint_name n, r.delete_rule d FROM information_schema.key_column_usage k JOIN information_schema.referential_constraints r
        ON r.constraint_schema = k.constraint_schema AND r.constraint_name = k.constraint_name WHERE k.table_schema = DATABASE() AND k.referenced_table_name = 'dipendenti'")->fetchAll();
    foreach ($fk as $f) $pdo->exec("ALTER TABLE `{$f['t']}` DROP FOREIGN KEY `{$f['n']}`");
    foreach (array_unique(array_map(fn($f) => $f['t'] . '|' . $f['c'], $fk)) as $tc) { [$t, $c] = explode('|', $tc); $pdo->exec("UPDATE `$t` SET `$c` = `$c` + $base WHERE `$c` IS NOT NULL"); }
    foreach ($pdo->query('SELECT * FROM paghe_mese')->fetchAll() as $pm) {   // ore paghe preparate: chiavi «dipendente|cantiere»
        $d = json_decode($pm['dati'], true) ?: []; $n = [];
        foreach ($d as $k => $v) { [$dip, $c] = array_pad(explode('|', (string)$k, 2), 2, ''); $n[((int)$dip + $base) . "|$c"] = $v; }
        $pdo->prepare('UPDATE paghe_mese SET dati = ? WHERE anno = ? AND mese = ? AND azienda_id = ?')->execute([json_encode($n), $pm['anno'], $pm['mese'], $pm['azienda_id']]);
    }
    if (tabella_esiste('storico_modifiche')) { $pdo->exec("UPDATE storico_modifiche SET record_id = record_id + $base WHERE tabella = 'dipendenti'"); $pdo->exec("UPDATE storico_modifiche SET tabella = 'dipendenti' WHERE tabella = 'str_dipendenti'"); }
    if (tabella_esiste('documenti_link')) $pdo->exec("UPDATE documenti_link SET ref_id = ref_id + $base WHERE oggetto = 'dipendente'");
    // persone Facility nell'anagrafica unica (con cognome e nome separati)
    if (!colonna_esiste('str_dipendenti', 'nominativo_norm')) $pdo->exec("ALTER TABLE str_dipendenti ADD nominativo VARCHAR(161) AS (TRIM(CONCAT(cognome, ' ', nome))) VIRTUAL AFTER nome,
        ADD nominativo_norm VARCHAR(160) NOT NULL DEFAULT '' AFTER nominativo, ADD KEY k_dip_norm (azienda_id, nominativo_norm)");
    $pdo->exec("UPDATE str_dipendenti SET nominativo_norm = UPPER(TRIM(REGEXP_REPLACE(CONCAT(cognome, ' ', nome), '\\\\s+', ' ')))");
    $ins = $pdo->prepare("INSERT INTO str_dipendenti (id, azienda_id, codice_project, cognome, nome, codice_fiscale, nominativo_norm, stato, note, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $FM = $pdo->query('SELECT * FROM dipendenti ORDER BY id')->fetchAll();
    foreach ($FM as $d) { [$cg, $nm] = riorg_dividi_nome((string)$d['nominativo'], $d['codice_fiscale']);
        $ins->execute([(int)$d['id'] + $base, $d['azienda_id'], $d['codice_project'], mb_substr($cg, 0, 80), mb_substr($nm, 0, 80), (string)($d['codice_fiscale'] ?? ''), $d['nominativo_norm'],
            (int)$d['attivo'] ? 'in_forza' : 'cessato', $d['note'], $d['aggiornato'], $d['aggiornato_da']]); }
    // abbinamento alle divisioni con i dati propri della coppia persona-divisione (area, caposquadra)
    $pdo->exec("CREATE TABLE IF NOT EXISTS dipendenti_divisioni (dipendente_id INT NOT NULL, divisione_id INT NOT NULL, area_id INT NULL, caposquadra TINYINT(1) NOT NULL DEFAULT 0,
        PRIMARY KEY (dipendente_id, divisione_id), KEY k_dd_div (divisione_id), KEY k_dd_area (area_id),
        CONSTRAINT fk_dd_dip FOREIGN KEY (dipendente_id) REFERENCES str_dipendenti(id) ON DELETE CASCADE, CONSTRAINT fk_dd_div FOREIGN KEY (divisione_id) REFERENCES divisioni(id) ON DELETE CASCADE,
        CONSTRAINT fk_dd_area FOREIGN KEY (area_id) REFERENCES aree(id) ON DELETE SET NULL) $T");
    $pdo->exec("INSERT IGNORE INTO dipendenti_divisioni (dipendente_id, divisione_id, area_id, caposquadra) SELECT s.id, d.id, s.area_id, s.caposquadra FROM str_dipendenti s
        JOIN divisioni d ON d.azienda_id = s.azienda_id AND d.codice = 'strade' WHERE s.id <= $base");
    $pdo->exec("INSERT IGNORE INTO dipendenti_divisioni (dipendente_id, divisione_id) SELECT s.id, d.id FROM str_dipendenti s JOIN divisioni d ON d.azienda_id = s.azienda_id AND d.codice = 'facility' WHERE s.id > $base");
    $pdo->exec('ALTER TABLE str_dipendenti DROP FOREIGN KEY fk_sdip_area'); $pdo->exec('ALTER TABLE str_dipendenti DROP COLUMN area_id, DROP COLUMN caposquadra');
    $pdo->exec('DROP TABLE dipendenti');
    $pdo->exec('RENAME TABLE str_dipendenti TO dipendenti');
    foreach ($fk as $f) $pdo->exec("ALTER TABLE `{$f['t']}` ADD CONSTRAINT `{$f['n']}` FOREIGN KEY (`{$f['c']}`) REFERENCES dipendenti(id) ON DELETE {$f['d']}");
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    riorg_viste_dipendenti($pdo);
}
/** Viste per divisione: le persone abbinate alla divisione con i dati della coppia persona-divisione (si leggono come una tabella). */
function riorg_viste_dipendenti(PDO $pdo): void
{
    // caposquadra (v116): non è più un campo della persona, viene dal ruolo dell'utente collegato (funzione dell'app «app_prestazione» nei permessi del ruolo)
    $pdo->exec("CREATE OR REPLACE VIEW v_dipendenti_strade AS SELECT d.*, dd.area_id, (SELECT COUNT(*) > 0 FROM utenti u JOIN utenti_accessi ua ON ua.utente_id = u.id JOIN permessi_div p ON p.divisione_id = ua.divisione_id AND p.ruolo = ua.ruolo
        WHERE u.id = d.utente_id AND u.attivo = 1 AND ua.divisione_id = dd.divisione_id AND p.funzione = 'app_prestazione' AND p.livello = 'M') AS caposquadra, dd.divisione_id FROM dipendenti d JOIN dipendenti_divisioni dd ON dd.dipendente_id = d.id
        JOIN divisioni dv ON dv.id = dd.divisione_id AND dv.codice = 'strade'");
    $pdo->exec("CREATE OR REPLACE VIEW v_dipendenti_facility AS SELECT d.*, (d.stato = 'in_forza') attivo, dd.area_id, dd.divisione_id FROM dipendenti d JOIN dipendenti_divisioni dd ON dd.dipendente_id = d.id
        JOIN divisioni dv ON dv.id = dd.divisione_id AND dv.codice = 'facility'");
}
/**
 * Scrive una persona dell'anagrafica unica e i suoi dati nella divisione (area, caposquadra) e la abbina alla divisione.
 * $id = 0: nuova. Restituisce l'id.
 */
function dip_scrivi(int $id, array $campi, string $divCodice, int $az, string $chi): int
{
    $div = array_intersect_key($campi, array_flip(DIP_COLONNE_DIV)); $per = array_diff_key($campi, $div);
    if (isset($per['cognome']) || isset($per['nome']) || isset($per['nominativo'])) {
        if (isset($per['nominativo'])) { [$per['cognome'], $per['nome']] = riorg_dividi_nome((string)$per['nominativo'], $per['codice_fiscale'] ?? null); unset($per['nominativo']); }
        // nominativo_norm lo calcola il database (colonna generata, v121)
    }
    if ($id) { if ($per) db()->prepare('UPDATE dipendenti SET ' . implode(', ', array_map(fn($c) => "$c = ?", array_keys($per))) . ', aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute(array_merge(array_values($per), [$chi, $id])); }
    else { db()->prepare('INSERT INTO dipendenti (' . implode(', ', array_keys($per)) . ', azienda_id, aggiornato, aggiornato_da) VALUES (' . str_repeat('?, ', count($per)) . '?, UTC_TIMESTAMP(), ?)')->execute(array_merge(array_values($per), [$az, $chi])); $id = (int)db()->lastInsertId(); }
    dip_div_scrivi($id, $divCodice, $az, $div);
    return $id;
}
/** Abbina la persona alla divisione (codice) e scrive area e caposquadra se indicati. */
function dip_div_scrivi(int $id, string $divCodice, int $az, array $div = []): void
{
    $st = db()->prepare('SELECT id FROM divisioni WHERE azienda_id = ? AND codice = ?'); $st->execute([$az, $divCodice]); $d = (int)$st->fetchColumn(); if (!$d) return;
    db()->prepare('INSERT IGNORE INTO dipendenti_divisioni (dipendente_id, divisione_id) VALUES (?, ?)')->execute([$id, $d]);
    if ($div) db()->prepare('UPDATE dipendenti_divisioni SET ' . implode(', ', array_map(fn($c) => "$c = ?", array_keys($div))) . ' WHERE dipendente_id = ? AND divisione_id = ?')->execute(array_merge(array_values($div), [$id, $d]));
}

/* ---------------- fase 1D: cantieri (tabella unica con estensioni per divisione) ---------------- */
/** Colonne comuni del cantiere e colonne proprie di ogni divisione (tabelle cantieri_facility, cantieri_strade). */
const CANT_BASE = ['codice', 'codice_project', 'codice_committente', 'descrizione', 'descrizione_lunga', 'cliente_id', 'cliente_fatt_id', 'destinazione_id', 'area_id', 'latitudine', 'longitudine', 'latitudine_fine', 'longitudine_fine',
    'autostrada_id', 'carreggiata', 'corsia', 'pkm_lavoro', 'lat_lavoro', 'lon_lavoro', 'pkm_lavori', 'lat_lavori', 'lon_lavori', 'pkm_rientro', 'lat_rientro', 'lon_rientro',
    'pkm_integrativo', 'lat_integrativo', 'lon_integrativo', 'pkm_da', 'pkm_a', 'prev_inizio', 'prev_fine', 'prog_inizio', 'prog_fine', 'eff_inizio', 'eff_fine', 'note', 'attivo', 'azienda_id'];
const CANT_EXT = ['facility' => ['id_riga', 'tipologia', 'servizio_id', 'gestione_festivi', 'ore', 'canone_mensile', 'frequenza_id', 'fatturazione', 'conto_ricavo_id', 'cdc_project'],
    'strade' => ['aq_id', 'att_id', 'odl_id', 'importo_stimato', 'tipo_lavorazione_id', 'centro_id']];   // v291: centro di esercizio
/** Nomi usati finora dal programma => colonna della tabella unica. */
const CANT_ALIAS = ['nome' => 'descrizione', 'inizio' => 'eff_inizio', 'fine' => 'eff_fine', 'committente_id' => 'cliente_id'];

function riorg_1d(PDO $pdo, string $T): void
{
    if (!tabella_esiste('str_cantieri')) return;   // già fatto
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    $base = (int)$pdo->query('SELECT COALESCE(MAX(id), 0) FROM str_cantieri')->fetchColumn();
    $fk = $pdo->query("SELECT k.table_name t, k.column_name c, k.constraint_name n, r.delete_rule d FROM information_schema.key_column_usage k JOIN information_schema.referential_constraints r
        ON r.constraint_schema = k.constraint_schema AND r.constraint_name = k.constraint_name WHERE k.table_schema = DATABASE() AND k.referenced_table_name = 'cantieri'")->fetchAll();
    foreach ($fk as $f) $pdo->exec("ALTER TABLE `{$f['t']}` DROP FOREIGN KEY `{$f['n']}`");
    // riferimenti ai cantieri Facility: con vincolo e senza (collegamenti delle ore ai rapportini, RdA Facility, archivio documenti, storico, chiavi delle paghe)
    $col = array_unique(array_map(fn($f) => $f['t'] . '|' . $f['c'], $fk));
    if (tabella_esiste('collegamenti_extra')) $col[] = 'collegamenti_extra|cantiere_id';
    foreach (array_unique($col) as $tc) { [$t, $c] = explode('|', $tc); $pdo->exec("UPDATE `$t` SET `$c` = `$c` + $base WHERE `$c` IS NOT NULL"); }
    if (colonna_esiste('rda', 'cantiere_id')) $pdo->exec("UPDATE rda r JOIN divisioni d ON d.id = r.divisione_id SET r.cantiere_id = r.cantiere_id + $base WHERE r.cantiere_id IS NOT NULL AND d.codice = 'facility'");
    foreach ($pdo->query('SELECT * FROM paghe_mese')->fetchAll() as $pm) {
        $d = json_decode($pm['dati'], true) ?: []; $n = [];
        foreach ($d as $k => $v) { [$dip, $c] = array_pad(explode('|', (string)$k, 2), 2, ''); $n["$dip|" . ($c !== '' && ctype_digit($c) ? (int)$c + $base : $c)] = $v; }
        $pdo->prepare('UPDATE paghe_mese SET dati = ? WHERE anno = ? AND mese = ? AND azienda_id = ?')->execute([json_encode($n), $pm['anno'], $pm['mese'], $pm['azienda_id']]);
    }
    if (tabella_esiste('storico_modifiche')) { $pdo->exec("UPDATE storico_modifiche SET record_id = record_id + $base WHERE tabella = 'cantieri'"); $pdo->exec("UPDATE storico_modifiche SET tabella = 'cantieri' WHERE tabella = 'str_cantieri'"); }
    if (tabella_esiste('documenti_link')) $pdo->exec("UPDATE documenti_link SET ref_id = ref_id + $base WHERE oggetto = 'cantiere'");
    // estensioni
    $pdo->exec("CREATE TABLE IF NOT EXISTS cantieri_strade (cantiere_id INT NOT NULL PRIMARY KEY, aq_id INT NULL, att_id INT NULL, odl_id INT NULL, importo_stimato DECIMAL(14,2) NULL,
        KEY k_cs_aq (aq_id), KEY k_cs_att (att_id), KEY k_cs_odl (odl_id),
        CONSTRAINT fk_cs_k FOREIGN KEY (cantiere_id) REFERENCES str_cantieri(id) ON DELETE CASCADE, CONSTRAINT fk_cs_aq FOREIGN KEY (aq_id) REFERENCES str_accordi_quadro(id),
        CONSTRAINT fk_cs_att FOREIGN KEY (att_id) REFERENCES str_attuativi(id), CONSTRAINT fk_cs_odl FOREIGN KEY (odl_id) REFERENCES str_odl(id)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS cantieri_facility (cantiere_id INT NOT NULL PRIMARY KEY, id_riga INT NOT NULL, tipologia ENUM('ordinario','extra','periodico','generale') NOT NULL DEFAULT 'ordinario',
        servizio_id INT NULL, gestione_festivi VARCHAR(40) NOT NULL DEFAULT 'Previsto', ore TEXT NOT NULL, canone_mensile DECIMAL(12,2) NULL, frequenza_id INT NULL,
        fatturazione ENUM('anticipata','posticipata') NOT NULL DEFAULT 'posticipata', conto_ricavo_id INT NULL, cdc_project VARCHAR(255) NULL,
        UNIQUE KEY uk_cf_riga (id_riga), KEY k_cf_cdc (cdc_project),
        CONSTRAINT fk_cf_k FOREIGN KEY (cantiere_id) REFERENCES str_cantieri(id) ON DELETE CASCADE, CONSTRAINT fk_cf_serv FOREIGN KEY (servizio_id) REFERENCES servizi(id) ON DELETE SET NULL,
        CONSTRAINT fk_cf_freq FOREIGN KEY (frequenza_id) REFERENCES frequenze_fatturazione(id) ON DELETE SET NULL, CONSTRAINT fk_cf_conto FOREIGN KEY (conto_ricavo_id) REFERENCES piano_conti(id) ON DELETE SET NULL) $T");
    $pdo->exec('INSERT IGNORE INTO cantieri_strade (cantiere_id, aq_id, att_id, odl_id, importo_stimato) SELECT id, aq_id, att_id, odl_id, importo_stimato FROM str_cantieri');
    // tabella unica: colonne comuni (divisione, cliente di fatturazione, destinazione, versione) e i cantieri Facility con i nuovi id
    $pdo->exec("ALTER TABLE str_cantieri DROP FOREIGN KEY fk_scant_aq, DROP FOREIGN KEY fk_scant_att, DROP FOREIGN KEY fk_scant_odl, DROP FOREIGN KEY fk_scant_cli,
        DROP COLUMN aq_id, DROP COLUMN att_id, DROP COLUMN odl_id, DROP COLUMN importo_stimato, CHANGE committente_id cliente_id INT NOT NULL,
        ADD divisione_id INT NULL AFTER azienda_id, ADD cliente_fatt_id INT NULL AFTER cliente_id, ADD destinazione_id INT NULL AFTER cliente_fatt_id, ADD versione INT NOT NULL DEFAULT 1 AFTER attivo,
        DROP INDEX uk_scant_cod, DROP INDEX uk_scant_prj");
    $pdo->exec("UPDATE str_cantieri k JOIN divisioni d ON d.azienda_id = k.azienda_id AND d.codice = 'strade' SET k.divisione_id = d.id");
    $FM = $pdo->query('SELECT k.*, d.id div_id FROM cantieri k LEFT JOIN divisioni d ON d.azienda_id = k.azienda_id AND d.codice = \'facility\' ORDER BY k.id')->fetchAll();
    $insB = $pdo->prepare('INSERT INTO str_cantieri (id, azienda_id, divisione_id, codice, codice_project, codice_committente, descrizione, cliente_id, cliente_fatt_id, destinazione_id, area_id, eff_inizio, eff_fine, note, attivo, versione, aggiornato, aggiornato_da)
        VALUES (?, ?, ?, ?, ?, \'\', ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?)');
    $insF = $pdo->prepare('INSERT INTO cantieri_facility (cantiere_id, id_riga, tipologia, servizio_id, gestione_festivi, ore, canone_mensile, frequenza_id, fatturazione, conto_ricavo_id, cdc_project) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    foreach ($FM as $k) { $nid = (int)$k['id'] + $base;
        $insB->execute([$nid, $k['azienda_id'], $k['div_id'], $k['codice_project'] ?: 'FM-' . $k['id_riga'], $k['codice_project'], mb_substr((string)$k['nome'], 0, 255), $k['cliente_id'], $k['cliente_fatt_id'], $k['destinazione_id'], $k['area_id'],
            $k['inizio'], $k['fine'], $k['note'], $k['versione'], $k['aggiornato'], $k['aggiornato_da']]);
        $insF->execute([$nid, $k['id_riga'], $k['tipologia'], $k['servizio_id'], $k['gestione_festivi'], $k['ore'], $k['canone_mensile'], $k['frequenza_id'], $k['fatturazione'], $k['conto_ricavo_id'], $k['cdc_project']]); }
    $pdo->exec('DROP TABLE cantieri');   // (i nomi dei suoi vincoli si riusano qui sotto)
    $pdo->exec("ALTER TABLE str_cantieri MODIFY divisione_id INT NOT NULL, ADD UNIQUE KEY uk_cant_cod (azienda_id, divisione_id, codice), ADD UNIQUE KEY uk_cant_prj (azienda_id, codice_project), ADD KEY k_cant_div (divisione_id),
        ADD CONSTRAINT fk_cant_div FOREIGN KEY (divisione_id) REFERENCES divisioni(id), ADD CONSTRAINT fk_cant_cli FOREIGN KEY (cliente_id) REFERENCES clienti(id),
        ADD CONSTRAINT fk_cant_clifatt FOREIGN KEY (cliente_fatt_id) REFERENCES clienti(id) ON DELETE SET NULL, ADD CONSTRAINT fk_cant_dest FOREIGN KEY (destinazione_id) REFERENCES destinazioni(id) ON DELETE SET NULL");
    $pdo->exec('RENAME TABLE str_cantieri TO cantieri');
    foreach ($fk as $f) $pdo->exec("ALTER TABLE `{$f['t']}` ADD CONSTRAINT `{$f['n']}` FOREIGN KEY (`{$f['c']}`) REFERENCES cantieri(id) ON DELETE {$f['d']}");
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    riorg_viste_cantieri($pdo);
}
function riorg_viste_cantieri(PDO $pdo): void
{
    // unica definizione della vista (il tipo di lavorazione c'è dalla v111, squadre tipo)
    $pdo->exec("CREATE OR REPLACE VIEW v_cantieri_strade AS SELECT k.*, k.cliente_id AS committente_id, s.aq_id, s.att_id, s.odl_id, s.importo_stimato" . (colonna_esiste('cantieri_strade', 'tipo_lavorazione_id') ? ', s.tipo_lavorazione_id' : '') . (colonna_esiste('cantieri_strade', 'centro_id') ? ', s.centro_id' : '') . " FROM cantieri k JOIN cantieri_strade s ON s.cantiere_id = k.id");
    $pdo->exec("CREATE OR REPLACE VIEW v_cantieri_facility AS SELECT k.*, k.descrizione AS nome, k.eff_inizio AS inizio, k.eff_fine AS fine, f.id_riga, f.tipologia, f.servizio_id, f.gestione_festivi, f.ore, f.canone_mensile,
        f.frequenza_id, f.fatturazione, f.conto_ricavo_id, f.cdc_project FROM cantieri k JOIN cantieri_facility f ON f.cantiere_id = k.id");
}
/**
 * Scrive un cantiere (tabella unica + estensione della divisione). Accetta anche i nomi usati finora (nome, inizio, fine, committente_id).
 * $id = 0: nuovo (azienda e divisione dalla divisione indicata; codice Facility se manca: codice Project o «FM-riga»). Restituisce l'id.
 */
function cant_scrivi(int $id, array $campi, string $div, int $az, string $chi): int
{
    $c = []; foreach ($campi as $k => $v) $c[CANT_ALIAS[$k] ?? $k] = $v;
    $B = array_intersect_key($c, array_flip(CANT_BASE)); $E = array_intersect_key($c, array_flip(CANT_EXT[$div]));
    if ($x = array_diff_key($c, $B, $E)) throw new RuntimeException('Campi del cantiere non previsti: ' . implode(', ', array_keys($x)));
    if ($id) {
        if ($B) db()->prepare('UPDATE cantieri SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($B))) . ', aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute(array_merge(array_values($B), [$chi, $id]));
        else db()->prepare('UPDATE cantieri SET aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute([$chi, $id]);
        if ($E) db()->prepare('UPDATE cantieri_' . $div . ' SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($E))) . ' WHERE cantiere_id = ?')->execute(array_merge(array_values($E), [$id]));
        return $id;
    }
    $st = db()->prepare('SELECT id FROM divisioni WHERE azienda_id = ? AND codice = ?'); $st->execute([$B['azienda_id'] ?? $az, $div]); $d = (int)$st->fetchColumn(); if (!$d) throw new RuntimeException("Azienda senza divisione $div.");
    if ($div === 'facility') { $E['id_riga'] = $E['id_riga'] ?? prossimo_id_riga(); $E['ore'] = $E['ore'] ?? json_encode(array_fill(0, 28, 0.0)); if (empty($B['codice'])) $B['codice'] = ($B['codice_project'] ?? '') ?: 'FM-' . $E['id_riga']; }
    $B['azienda_id'] = $B['azienda_id'] ?? $az; $B['divisione_id'] = $d;
    db()->prepare('INSERT INTO cantieri (' . implode(', ', array_keys($B)) . ', aggiornato, aggiornato_da) VALUES (' . str_repeat('?, ', count($B)) . 'UTC_TIMESTAMP(), ?)')->execute(array_merge(array_values($B), [$chi]));
    $id = (int)db()->lastInsertId();
    db()->prepare('INSERT INTO cantieri_' . $div . ' (cantiere_id' . ($E ? ', ' . implode(', ', array_keys($E)) : '') . ') VALUES (?' . str_repeat(', ?', count($E)) . ')')->execute(array_merge([$id], array_values($E)));
    return $id;
}
function riorg_3c(PDO $pdo): void
{
    if (!colonna_esiste('md_teste', 'revisione')) {   // le revisioni dei preventivi hanno lo stesso numero
        $pdo->exec("ALTER TABLE md_teste ADD revisione SMALLINT NOT NULL DEFAULT 0 AFTER numero, MODIFY oggetto VARCHAR(2000) NOT NULL DEFAULT ''");
        $pdo->exec('ALTER TABLE md_teste DROP INDEX uk_mdh, ADD UNIQUE KEY uk_mdh (azienda_id, tipo_id, anno, numero, revisione)');
    }
    riorg_genere($pdo, 'contratto');
    riorg_genere($pdo, 'preventivo');
}

/* ---------------- fase 4A: costi in una sola tabella ---------------- */
/** costi: costo mensile o orario di un dipendente, mezzo o attrezzatura per mese (prima: costi_mensili e costi_orari Facility, str_costi_orari Strade). */
function riorg_4a(PDO $pdo, string $T): void
{
    if (tabella_esiste('costi')) { riorg_viste_costi($pdo); return; }
    $pdo->exec("CREATE TABLE costi (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, genere ENUM('dipendente','mezzo','attrezzatura') NOT NULL, ref_id INT NOT NULL,
        tipo ENUM('mensile','orario') NOT NULL, anno SMALLINT NOT NULL, mese TINYINT NOT NULL, costo DECIMAL(12,2) NOT NULL, aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
        UNIQUE KEY uk_costi (azienda_id, genere, ref_id, tipo, anno, mese), KEY k_costi_ref (genere, ref_id), CONSTRAINT fk_costi_az FOREIGN KEY (azienda_id) REFERENCES aziende(id)) $T");
    if (tabella_esiste('costi_mensili')) $pdo->exec("INSERT IGNORE INTO costi (azienda_id, genere, ref_id, tipo, anno, mese, costo, aggiornato, aggiornato_da)
        SELECT d.azienda_id, 'dipendente', c.dipendente_id, 'mensile', c.anno, c.mese, c.costo, c.aggiornato, c.aggiornato_da FROM costi_mensili c JOIN dipendenti d ON d.id = c.dipendente_id");
    if (tabella_esiste('str_costi_orari')) $pdo->exec("INSERT IGNORE INTO costi (azienda_id, genere, ref_id, tipo, anno, mese, costo, aggiornato, aggiornato_da)
        SELECT azienda_id, genere, ref_id, 'orario', anno, mese, costo, aggiornato, aggiornato_da FROM str_costi_orari");
    if (tabella_esiste('costi_orari')) $pdo->exec("INSERT IGNORE INTO costi (azienda_id, genere, ref_id, tipo, anno, mese, costo, aggiornato, aggiornato_da)
        SELECT d.azienda_id, 'dipendente', c.dipendente_id, 'orario', c.anno, c.mese, c.costo, c.aggiornato, c.aggiornato_da FROM costi_orari c JOIN dipendenti d ON d.id = c.dipendente_id");
    foreach (['costi_mensili', 'str_costi_orari', 'costi_orari'] as $t) if (tabella_esiste($t)) $pdo->exec("DROP TABLE $t");
    riorg_viste_costi($pdo);
}
/** Viste con i nomi di prima (solo lettura): costi mensili dei dipendenti e costi orari. */
function riorg_viste_costi(PDO $pdo): void
{
    $pdo->exec("CREATE OR REPLACE VIEW v_costi_mensili AS SELECT ref_id AS dipendente_id, anno, mese, costo, aggiornato, aggiornato_da, azienda_id FROM costi WHERE genere = 'dipendente' AND tipo = 'mensile'");
    $pdo->exec("CREATE OR REPLACE VIEW v_costi_orari AS SELECT id, azienda_id, genere, ref_id, anno, mese, costo, aggiornato, aggiornato_da FROM costi WHERE tipo = 'orario'");
}

/* ---------------- fase 4B: rilevazione Facility con i dipendenti per id ---------------- */
/** Il nome del dipendente non si ripete più nelle tabelle della rilevazione: si ricava dall'anagrafica (viste con la colonna «dipendente» di prima). */
function riorg_4b(PDO $pdo): void
{
    if (colonna_esiste('assenze_giornata', 'dipendente')) {
        if (!colonna_esiste('assenze_giornata', 'dipendente_id')) $pdo->exec('ALTER TABLE assenze_giornata ADD dipendente_id INT NULL AFTER id');
        $pdo->exec('UPDATE assenze_giornata g SET g.dipendente_id = (SELECT MIN(d.id) FROM dipendenti d WHERE d.azienda_id = g.azienda_id AND d.nominativo_norm = g.dipendente) WHERE g.dipendente_id IS NULL');
        $n = (int)$pdo->query('SELECT COUNT(*) FROM assenze_giornata WHERE dipendente_id IS NULL')->fetchColumn();
        if ($n) { error_log("riorg_4b: $n giustificativi senza dipendente eliminati"); $pdo->exec('DELETE FROM assenze_giornata WHERE dipendente_id IS NULL'); }
        $pdo->exec('ALTER TABLE assenze_giornata DROP INDEX uk_ass, DROP COLUMN dipendente, MODIFY dipendente_id INT NOT NULL, ADD UNIQUE KEY uk_ass (azienda_id, dipendente_id, data),
            ADD CONSTRAINT fk_assg_dip FOREIGN KEY (dipendente_id) REFERENCES dipendenti(id) ON DELETE CASCADE');
    }
    if (colonna_esiste('celle_manuali', 'dipendente')) {
        foreach ($pdo->query("SELECT DISTINCT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'celle_manuali' AND COLUMN_NAME = 'dipendente'")->fetchAll(PDO::FETCH_COLUMN) as $k)
            $pdo->exec("ALTER TABLE celle_manuali DROP INDEX `$k`");
        $pdo->exec('ALTER TABLE celle_manuali DROP COLUMN dipendente');
    }
    foreach (['assunzioni', 'righe_mese'] as $t) if (colonna_esiste($t, 'dipendente')) $pdo->exec("ALTER TABLE $t DROP COLUMN dipendente");
    riorg_viste_rilevazione($pdo);
}
function riorg_viste_rilevazione(PDO $pdo): void
{
    $pdo->exec('CREATE OR REPLACE VIEW v_assunzioni AS SELECT a.*, COALESCE(d.nominativo, \'\') AS dipendente FROM assunzioni a LEFT JOIN dipendenti d ON d.id = a.dipendente_id');
    $pdo->exec('CREATE OR REPLACE VIEW v_righe_mese AS SELECT r.*, COALESCE(d.nominativo, \'\') AS dipendente FROM righe_mese r LEFT JOIN dipendenti d ON d.id = r.dipendente_id');
    $pdo->exec('CREATE OR REPLACE VIEW v_assenze_giornata AS SELECT g.*, d.nominativo_norm AS dipendente FROM assenze_giornata g JOIN dipendenti d ON d.id = g.dipendente_id');
    $pdo->exec("CREATE OR REPLACE VIEW v_celle_manuali AS SELECT c.*, COALESCE(da.nominativo_norm, dr.nominativo_norm, '') AS dipendente,
        COALESCE(a.dipendente_id, r.dipendente_id) AS dipendente_id FROM celle_manuali c
        LEFT JOIN assunzioni a ON c.riga = CONCAT('a', a.id) LEFT JOIN dipendenti da ON da.id = a.dipendente_id
        LEFT JOIN righe_mese r ON c.riga = CONCAT('x', r.id) LEFT JOIN dipendenti dr ON dr.id = r.dipendente_id");
}
/** Dipendente della riga della rilevazione (a<id> = assunzione, x<id> = riga aggiunta nel mese). */
function riga_dipendente_id(string $riga): ?int
{
    if (preg_match('/^a(\d+)$/', $riga, $m)) $x = db()->query('SELECT dipendente_id FROM assunzioni WHERE id = ' . (int)$m[1])->fetchColumn();
    elseif (preg_match('/^x(\d+)$/', $riga, $m)) $x = db()->query('SELECT dipendente_id FROM righe_mese WHERE id = ' . (int)$m[1])->fetchColumn();
    else return null;
    return $x ? (int)$x : null;
}

/* ---------------- fase 4C: registro unico delle ore ---------------- */
/** ore_registro: ore lavorate e giustificativi per dipendente, cantiere e giorno, di tutte le divisioni.
 *  origine «rilevazione» (Facility: una riga per cella della griglia, con il valore scritto com'è) o «prestazione» (Strade: ore delle righe «personale» dei documenti prestazione). */
function riorg_4c(PDO $pdo, string $T): void
{
    if (!tabella_esiste('ore_registro')) {
        $pdo->exec("CREATE TABLE ore_registro (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, divisione_id INT NULL, dipendente_id INT NULL, cantiere_id INT NOT NULL, data DATE NOT NULL,
            ore DECIMAL(6,2) NULL, codice VARCHAR(10) NOT NULL DEFAULT '', valore VARCHAR(16) NOT NULL DEFAULT '', origine ENUM('rilevazione','prestazione') NOT NULL, riga VARCHAR(12) NULL, prest_riga_id INT NULL,
            aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
            UNIQUE KEY uk_or_cella (cantiere_id, riga, data), UNIQUE KEY uk_or_prest (prest_riga_id), KEY k_or_dip (dipendente_id, data), KEY k_or_az (azienda_id, divisione_id, data),
            CONSTRAINT fk_or_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_or_div FOREIGN KEY (divisione_id) REFERENCES divisioni(id) ON DELETE SET NULL,
            CONSTRAINT fk_or_dip FOREIGN KEY (dipendente_id) REFERENCES dipendenti(id) ON DELETE CASCADE, CONSTRAINT fk_or_k FOREIGN KEY (cantiere_id) REFERENCES cantieri(id) ON DELETE CASCADE,
            CONSTRAINT fk_or_pr FOREIGN KEY (prest_riga_id) REFERENCES str_prest_righe(id) ON DELETE CASCADE) $T");
    }
    if (tabella_esiste('celle_manuali')) {
        $ins = $pdo->prepare("INSERT INTO ore_registro (azienda_id, divisione_id, dipendente_id, cantiere_id, data, ore, codice, valore, origine, riga, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'rilevazione', ?, ?, ?)");
        foreach ($pdo->query('SELECT c.*, k.azienda_id, k.divisione_id FROM celle_manuali c JOIN cantieri k ON k.id = c.cantiere_id ORDER BY c.id')->fetchAll() as $c) {
            [$ore, $cod] = ore_da_valore((string)$c['valore']);
            $ins->execute([$c['azienda_id'], $c['divisione_id'], riga_dipendente_id((string)$c['riga']), $c['cantiere_id'], sprintf('%04d-%02d-%02d', $c['anno'], $c['mese'], $c['giorno']), $ore, $cod, $c['valore'], $c['riga'], $c['aggiornato'], $c['aggiornato_da']]);
        }
        $pdo->exec('DROP VIEW IF EXISTS v_celle_manuali');
        $pdo->exec('DROP TABLE celle_manuali');
    }
    if (colonna_esiste('str_prest_righe', 'quantita') && !(int)$pdo->query("SELECT COUNT(*) FROM ore_registro WHERE origine = 'prestazione'")->fetchColumn()) {
        $pdo->exec("INSERT INTO ore_registro (azienda_id, divisione_id, dipendente_id, cantiere_id, data, ore, origine, prest_riga_id, aggiornato, aggiornato_da)
            SELECT h.azienda_id, h.divisione_id, r.dipendente_id, h.cantiere_id, h.data, r.quantita, 'prestazione', r.id, h.aggiornato, h.aggiornato_da
            FROM str_prest_righe r JOIN str_prestazioni p ON p.id = r.prestazione_id JOIN md_teste h ON h.id = p.testa_id WHERE r.tipo = 'personale' AND h.cantiere_id IS NOT NULL");
        $pdo->exec("ALTER TABLE str_prest_righe MODIFY quantita DECIMAL(12,3) NULL");
        $pdo->exec("UPDATE str_prest_righe r JOIN ore_registro o ON o.prest_riga_id = r.id SET r.quantita = NULL");   // le ore del personale stanno nel registro
    }
    riorg_viste_ore($pdo);
}
function riorg_viste_ore(PDO $pdo): void
{
    // celle della rilevazione Facility con le colonne di prima
    $pdo->exec("CREATE OR REPLACE VIEW v_celle_manuali AS SELECT o.id, o.cantiere_id, YEAR(o.data) AS anno, MONTH(o.data) AS mese, o.riga, DAY(o.data) AS giorno, o.valore, o.aggiornato, o.aggiornato_da,
        COALESCE(d.nominativo_norm, '') AS dipendente, o.dipendente_id FROM ore_registro o LEFT JOIN dipendenti d ON d.id = o.dipendente_id WHERE o.origine = 'rilevazione'");
    // righe dei documenti prestazione: per il personale la quantità (ore) viene dal registro
    $pdo->exec("CREATE OR REPLACE VIEW v_str_prest_righe AS SELECT r.id, r.prestazione_id, r.tipo, r.dipendente_id, r.mezzo_id, r.attrezzatura_id, r.operatore_id, r.articolo_id, r.fornitore_id, r.origine, r.descrizione,
        COALESCE(o.ore, r.quantita, 0) AS quantita, r.um, r.costo_unitario, r.documento, r.note, r.ordine, r.avvisi, r.ore_da_dip" . (colonna_esiste('str_prest_righe', 'km') ? ', r.km, r.km_gps' : '') . " FROM str_prest_righe r LEFT JOIN ore_registro o ON o.prest_riga_id = r.id");
}
/** Ore e codice di un valore della griglia: «8» → 8 ore; «RO1.5» → RO, 1,5 ore; «ML» → ML. */
function ore_da_valore(string $v): array
{
    $v = strtoupper(str_replace(',', '.', trim($v)));
    if (preg_match('/^([A-Z]*)(\d+(?:\.\d+)?)?$/', $v, $m)) return [isset($m[2]) && $m[2] !== '' ? (float)$m[2] : null, mb_substr($m[1], 0, 10)];
    return [null, mb_substr($v, 0, 10)];
}
/** Scrive (o toglie, se $valore è null) una cella della rilevazione Facility nel registro delle ore. */
function ore_cella_scrivi(int $cantiere, string $riga, string $data, ?string $valore, string $chi): void
{
    if ($valore === null) { db()->prepare("DELETE FROM ore_registro WHERE origine = 'rilevazione' AND cantiere_id = ? AND riga = ? AND data = ?")->execute([$cantiere, $riga, $data]); return; }
    $k = db()->query('SELECT azienda_id, divisione_id FROM cantieri WHERE id = ' . $cantiere)->fetch();
    [$ore, $cod] = ore_da_valore($valore);
    db()->prepare("INSERT INTO ore_registro (azienda_id, divisione_id, dipendente_id, cantiere_id, data, ore, codice, valore, origine, riga, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'rilevazione', ?, UTC_TIMESTAMP(), ?)
        ON DUPLICATE KEY UPDATE dipendente_id = VALUES(dipendente_id), ore = VALUES(ore), codice = VALUES(codice), valore = VALUES(valore), aggiornato = UTC_TIMESTAMP(), aggiornato_da = VALUES(aggiornato_da)")
        ->execute([$k['azienda_id'], $k['divisione_id'], riga_dipendente_id($riga), $cantiere, $data, $ore, $cod, $valore, $riga, $chi]);
}
/** Allinea il dipendente delle celle del cantiere alle sue righe (assunzioni e righe del mese), dopo che sono cambiate. */
function ore_allinea_righe(int $cantiere): void
{
    db()->prepare("UPDATE ore_registro o JOIN assunzioni a ON o.riga = CONCAT('a', a.id) SET o.dipendente_id = a.dipendente_id WHERE o.origine = 'rilevazione' AND o.cantiere_id = ?")->execute([$cantiere]);
    db()->prepare("UPDATE ore_registro o JOIN righe_mese r ON o.riga = CONCAT('x', r.id) SET o.dipendente_id = r.dipendente_id WHERE o.origine = 'rilevazione' AND o.cantiere_id = ?")->execute([$cantiere]);
}
/** Ore delle righe «personale» di un documento prestazione nel registro (dopo che le righe sono state scritte). */
function ore_prestazione_scrivi(int $prest, string $chi): void
{
    db()->prepare("INSERT INTO ore_registro (azienda_id, divisione_id, dipendente_id, cantiere_id, data, ore, origine, prest_riga_id, aggiornato, aggiornato_da)
        SELECT h.azienda_id, h.divisione_id, r.dipendente_id, h.cantiere_id, h.data, r.quantita, 'prestazione', r.id, UTC_TIMESTAMP(), ?
        FROM str_prest_righe r JOIN str_prestazioni p ON p.id = r.prestazione_id JOIN md_teste h ON h.id = p.testa_id WHERE r.prestazione_id = ? AND r.tipo = 'personale' AND r.quantita IS NOT NULL")->execute([$chi, $prest]);
    db()->prepare("UPDATE str_prest_righe r JOIN ore_registro o ON o.prest_riga_id = r.id SET r.quantita = NULL WHERE r.prestazione_id = ?")->execute([$prest]);
}

/* ---------------- unione di due clienti della stessa azienda ---------------- */
/** Unisce il cliente $via in $tiene: i dati di $tiene restano, quelli vuoti si completano con $via; tutti i collegamenti (vincoli, file, contatti,
 *  storico, divisioni, suggerimenti della posta) passano a $tiene; poi $via si elimina. Restituisce quante righe sono state spostate per tabella. */
function clienti_unisci(PDO $pdo, int $tiene, int $via, string $chi): array
{
    $A = $pdo->query("SELECT * FROM clienti WHERE id = $tiene")->fetch(); $B = $pdo->query("SELECT * FROM clienti WHERE id = $via")->fetch();
    if (!$A || !$B || $tiene === $via) throw new RuntimeException('Clienti non validi.');
    if ((int)$A['azienda_id'] !== (int)$B['azienda_id']) throw new RuntimeException('I clienti sono di aziende diverse.');
    $n = [];
    $pdo->beginTransaction();
    try {
        // dati: quelli del cliente che resta; i campi vuoti si completano
        $set = []; $par = [];
        foreach ($A as $c => $v) {
            if (in_array($c, ['id', 'azienda_id', 'aggiornato', 'aggiornato_da', 'versione'], true)) continue;
            if (($v === null || $v === '') && $B[$c] !== null && $B[$c] !== '') { $set[] = "`$c` = ?"; $par[] = $B[$c]; }
        }
        if (trim((string)$B['note']) !== '' && trim((string)$A['note']) !== '' && strpos((string)$A['note'], trim((string)$B['note'])) === false) { $set[] = '`note` = ?'; $par[] = rtrim((string)$A['note']) . "\n" . trim((string)$B['note']); }
        if ($set) { $pdo->prepare('UPDATE clienti SET ' . implode(', ', $set) . ' WHERE id = ?')->execute(array_merge($par, [$tiene])); $n['dati completati'] = count($set); }
        // tabelle con vincolo verso clienti
        foreach ($pdo->query("SELECT TABLE_NAME t, COLUMN_NAME c FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = 'clienti' AND REFERENCED_COLUMN_NAME = 'id'")->fetchAll() as $f) {
            $st = $pdo->prepare("UPDATE IGNORE `{$f['t']}` SET `{$f['c']}` = ? WHERE `{$f['c']}` = ?"); $st->execute([$tiene, $via]);
            if ($st->rowCount()) $n[$f['t'] . '.' . $f['c']] = $st->rowCount();
            $pdo->prepare("DELETE FROM `{$f['t']}` WHERE `{$f['c']}` = ?")->execute([$via]);   // righe doppie rimaste (es. abbinamento alla stessa divisione)
        }
        // collegamenti senza vincolo
        foreach ([["UPDATE IGNORE allegati_link SET ref_id = ? WHERE oggetto IN ('cliente','str_committente') AND ref_id = ?", 'collegamenti file'],
                  ["UPDATE contatti SET ref_id = ? WHERE tipo = 'cliente' AND ref_id = ?", 'contatti'],
                  ["UPDATE storico_modifiche SET record_id = ? WHERE tabella = 'clienti' AND record_id = ?", 'storico']] as [$q, $et]) {
            if (!tabella_esiste(explode(' ', str_replace('IGNORE ', '', $q))[1])) continue;
            $st = $pdo->prepare($q); $st->execute([$tiene, $via]); if ($st->rowCount()) $n[$et] = $st->rowCount();
        }
        $pdo->prepare("DELETE FROM allegati_link WHERE oggetto IN ('cliente','str_committente') AND ref_id = ?")->execute([$via]);
        $n += clienti_rimappa_senza_vincolo($pdo, $tiene, $via);
        $st = $pdo->prepare("UPDATE impostazioni SET valore = ? WHERE chiave LIKE 'cliente\\_%' AND valore = ?"); $st->execute([(string)$tiene, (string)$via]);
        if (tabella_esiste('posta_arrivo')) { $st = $pdo->prepare("UPDATE posta_arrivo SET suggerimento = REPLACE(suggerimento, ?, ?) WHERE suggerimento LIKE ?"); $st->execute(['"clienteId":' . $via . ',', '"clienteId":' . $tiene . ',', '%"clienteId":' . $via . ',%']); if ($st->rowCount()) $n['posta in arrivo'] = $st->rowCount(); }
        $pdo->prepare('DELETE FROM clienti WHERE id = ?')->execute([$via]);
        $pdo->prepare('INSERT INTO storico_modifiche (quando, utente, azienda_id, tabella, record_id, azione, descrizione, modifiche) VALUES (UTC_TIMESTAMP(), ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$chi, $A['azienda_id'], 'clienti', $tiene, 'modifica', mb_substr("Unito il cliente #$via «{$B['ragione_sociale']}»", 0, 255), json_encode(['unito' => $B, 'spostati' => $n], JSON_UNESCAPED_UNICODE)]);
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    return $n;
}
/** Colonne che puntano ai clienti senza vincolo nel database (dati propri dei documenti, analitica): da $via a $tiene. */
const CLIENTI_SENZA_VINCOLO = [['contratti', 'cliente_fatt_id'], ['movimenti_analitici', 'cliente_id']];
function clienti_rimappa_senza_vincolo(PDO $pdo, int $tiene, int $via): array
{
    $n = [];
    foreach (CLIENTI_SENZA_VINCOLO as [$t, $c]) { if (!colonna_esiste($t, $c)) continue; $st = $pdo->prepare("UPDATE `$t` SET `$c` = ? WHERE `$c` = ?"); $st->execute([$tiene, $via]); if ($st->rowCount()) $n["$t.$c"] = $st->rowCount(); }
    return $n;
}

/* ---------------- coordinate di inizio e fine del tratto (v86) ---------------- */
function geo_tratto(PDO $pdo): void
{
    if (!colonna_esiste('cantieri', 'latitudine_fine')) $pdo->exec('ALTER TABLE cantieri ADD latitudine_fine DECIMAL(10,7) NULL AFTER longitudine, ADD longitudine_fine DECIMAL(10,7) NULL AFTER latitudine_fine');
    if (!colonna_esiste('str_prog_squadre', 'latitudine_fine')) $pdo->exec('ALTER TABLE str_prog_squadre ADD latitudine_fine DECIMAL(10,7) NULL AFTER longitudine, ADD longitudine_fine DECIMAL(10,7) NULL AFTER latitudine_fine');
    if (!colonna_esiste('str_prestazioni', 'latitudine')) $pdo->exec('ALTER TABLE str_prestazioni ADD latitudine DECIMAL(10,7) NULL AFTER pkm_a, ADD longitudine DECIMAL(10,7) NULL AFTER latitudine, ADD latitudine_fine DECIMAL(10,7) NULL AFTER longitudine, ADD longitudine_fine DECIMAL(10,7) NULL AFTER latitudine_fine');
    riorg_viste_cantieri($pdo);
    riorg_vista_genere($pdo, 'prestazione');
}
function geo_posizionamento(PDO $pdo, string $T): void
{
    if (!colonna_esiste('str_prog_squadre', 'pos_primo')) $pdo->exec('ALTER TABLE str_prog_squadre ADD pos_primo DECIMAL(8,3) NULL, ADD pos_testata DECIMAL(8,3) NULL, ADD pos_il DATETIME NULL, ADD pos_da VARCHAR(60) NOT NULL DEFAULT \'\'');
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_prog_note (id INT AUTO_INCREMENT PRIMARY KEY, squadra_id INT NOT NULL, km DECIMAL(8,3) NULL, testo VARCHAR(500) NOT NULL,
        tipo ENUM('posizionamento','sicurezza') NOT NULL DEFAULT 'posizionamento', origine ENUM('auto','manuale') NOT NULL DEFAULT 'manuale', critico TINYINT(1) NOT NULL DEFAULT 0, ordine INT NOT NULL DEFAULT 0,
        KEY k_pn_sq (squadra_id, ordine), CONSTRAINT fk_pn_sq FOREIGN KEY (squadra_id) REFERENCES str_prog_squadre(id) ON DELETE CASCADE) $T");
}
function geo_posizionamento_2(PDO $pdo): void
{
    if (!colonna_esiste('str_prog_squadre', 'pos_tratto')) $pdo->exec('ALTER TABLE str_prog_squadre ADD pos_tratto VARCHAR(2000) NULL');
    if (!colonna_esiste('str_prog_note', 'scelta')) $pdo->exec('ALTER TABLE str_prog_note ADD scelta TINYINT(1) NOT NULL DEFAULT 1');
}
/** v89: punti del cantiere sul cantiere, sulla squadra del programma e sul documento prestazione; distanza del «lavori in corso» sullo schema. */
function geo_punti(PDO $pdo): void
{
    foreach (['cantieri', 'str_prog_squadre', 'str_prestazioni'] as $t) {
        if (!colonna_esiste($t, 'corsia')) $pdo->exec("ALTER TABLE $t ADD corsia VARCHAR(30) NOT NULL DEFAULT '' AFTER carreggiata");
        foreach (['lavoro', 'lavori', 'rientro', 'integrativo'] as $p) if (!colonna_esiste($t, "pkm_$p"))
            $pdo->exec("ALTER TABLE $t ADD pkm_$p DECIMAL(8,3) NULL, ADD lat_$p DECIMAL(10,7) NULL, ADD lon_$p DECIMAL(10,7) NULL");
    }
    if (!colonna_esiste('str_segn_righe', 'dist_lavori')) {
        $pdo->exec('ALTER TABLE str_segn_righe ADD dist_lavori SMALLINT NULL');
        // distanze lette sugli schemi ASPI (dal cartello «lavori in corso» all'ultima freccia della testata più vicina ai lavori)
        $st = $pdo->prepare("UPDATE str_segn_righe r JOIN str_segn_doc d ON d.id = r.doc_id SET r.dist_lavori = ? WHERE d.codice LIKE 'ASPI%' AND r.codice = ?");
        foreach (['F.2' => 804, 'F.3' => 804, 'F.14' => 804, 'F.18' => 804, 'F.15' => 1164, 'F.35' => 1164, 'F.49' => 1164, 'F.16' => 1320, 'F.19' => 1320] as $c => $d) $st->execute([$d, $c]);
    }
    riorg_viste_cantieri($pdo);
    riorg_vista_genere($pdo, 'prestazione');
}
/** v90: strade e autostrade collegate ai committenti; configurazione del committente (portale Autostrade, email per la richiesta SIV); SIV e validazione provvisoria; posizioni dei punti sugli schemi. */
function strade_committenti(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_strade_committenti (strada_id INT NOT NULL, cliente_id INT NOT NULL, PRIMARY KEY (strada_id, cliente_id), KEY k_ssc_cli (cliente_id),
        CONSTRAINT fk_ssc_str FOREIGN KEY (strada_id) REFERENCES str_autostrade(id) ON DELETE CASCADE, CONSTRAINT fk_ssc_cli FOREIGN KEY (cliente_id) REFERENCES clienti(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_committenti_cfg (cliente_id INT NOT NULL PRIMARY KEY, portale_age TINYINT(1) NOT NULL DEFAULT 0, siv_email VARCHAR(300) NOT NULL DEFAULT '',
        aggiornato DATETIME NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '', CONSTRAINT fk_scc_cli FOREIGN KEY (cliente_id) REFERENCES clienti(id) ON DELETE CASCADE) $T");
    if (!colonna_esiste('str_prog_squadre', 'siv')) $pdo->exec("ALTER TABLE str_prog_squadre ADD siv VARCHAR(200) NOT NULL DEFAULT '', ADD siv_richiesta_il DATETIME NULL, ADD siv_richiesta_da VARCHAR(60) NOT NULL DEFAULT '',
        ADD prov_il DATETIME NULL, ADD prov_da VARCHAR(60) NOT NULL DEFAULT ''");
    if (!colonna_esiste('str_prestazioni', 'siv')) $pdo->exec("ALTER TABLE str_prestazioni ADD siv VARCHAR(200) NOT NULL DEFAULT ''");
    $pdo->exec('ALTER TABLE str_prog_squadre MODIFY pos_tratto MEDIUMTEXT NULL');
    if (!colonna_esiste('str_segn_righe', 'posizioni')) {
        $pdo->exec('ALTER TABLE str_segn_righe ADD posizioni VARCHAR(600) NULL');
        // posizioni (frazione della larghezza e dell'altezza dell'immagine) del cartello «lavori in corso» e dell'ultima freccia della testata, lette sugli schemi ASPI
        $st = $pdo->prepare("UPDATE str_segn_righe r JOIN str_segn_doc d ON d.id = r.doc_id SET r.posizioni = ? WHERE d.codice LIKE 'ASPI%' AND r.codice = ?");
        foreach (['F.1' => [[0.9224, 0.5332], [0.6214, 0.6625]], 'F.2' => [[0.9714, 0.5705], [0.4308, 0.7009]], 'F.3' => [[0.9539, 0.5832], [0.4104, 0.7248]], 'F.13' => [[0.905, 0.5037], [0.6038, 0.633]],
            'F.14' => [[0.9657, 0.4829], [0.4118, 0.613]], 'F.16' => [[0.9622, 0.5081], [0.2692, 0.6457]], 'F.18' => [[0.9648, 0.4797], [0.4119, 0.6587]], 'F.19' => [[0.962, 0.5177], [0.2728, 0.6395]],
            'F.48' => [[0.92, 0.5647], [0.6106, 0.5834]]] as $c => [$l, $t]) $st->execute([json_encode(['verso' => 'sx', 'lavori' => $l, 'testata' => $t]), $c]);
    }
    // Autostrade per l'Italia: portale AGE e strade del portale (o con gestore ASPI)
    $aspi = $pdo->query("SELECT id FROM clienti WHERE UPPER(ragione_sociale) LIKE 'AUTOSTRADE PER L%ITALIA%'")->fetchAll(PDO::FETCH_COLUMN);
    if ($aspi) {
        $ins = $pdo->prepare('INSERT IGNORE INTO str_committenti_cfg (cliente_id, portale_age, aggiornato, aggiornato_da) VALUES (?, 1, UTC_TIMESTAMP(), \'migrazione\')');
        foreach ($aspi as $c) $ins->execute([$c]);
        $rami = []; $j = json_decode((string)$pdo->query("SELECT valore FROM impostazioni WHERE chiave = 'age_rami'")->fetchColumn(), true);
        foreach ((array)($j['rami'] ?? []) as $r) $rami[$r['ram']] = 1;
        $lk = $pdo->prepare('INSERT IGNORE INTO str_strade_committenti (strada_id, cliente_id) VALUES (?, ?)');
        foreach ($pdo->query('SELECT id, codice, gestore FROM str_autostrade') as $a) {
            $c = preg_match('/^([A-Z])(\d)$/', strtoupper($a['codice']), $m) ? $m[1] . '0' . $m[2] : strtoupper($a['codice']);
            if (isset($rami[$c]) || stripos((string)$a['gestore'], 'autostrade per l') !== false) foreach ($aspi as $cl) $lk->execute([$a['id'], $cl]);
        }
    }
    riorg_vista_genere($pdo, 'prestazione');
}
/** v93: tabelle del collegamento a Record (GPS): mezzi del localizzatore abbinati ai mezzi, autisti abbinati ai dipendenti, presenze dei mezzi sul cantiere; km nelle righe mezzo delle prestazioni; fonte delle anomalie. */
function record_v2(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS rec_mezzi (servizio_id INT NOT NULL PRIMARY KEY, azienda_id INT NOT NULL, flotta_id INT NULL, mezzo_id INT NULL, abbinato_manuale TINYINT(1) NOT NULL DEFAULT 0,
        targa VARCHAR(30) NOT NULL DEFAULT '', nickname VARCHAR(120) NOT NULL DEFAULT '', tipologia VARCHAR(60) NOT NULL DEFAULT '', marca VARCHAR(60) NOT NULL DEFAULT '', modello VARCHAR(80) NOT NULL DEFAULT '',
        telaio VARCHAR(40) NOT NULL DEFAULT '', imei VARCHAR(30) NOT NULL DEFAULT '', km_totali DECIMAL(12,2) NULL, ore_totali INT NULL, lat DECIMAL(10,7) NULL, lon DECIMAL(10,7) NULL, velocita SMALLINT NULL,
        chiave VARCHAR(5) NOT NULL DEFAULT '', indirizzo VARCHAR(255) NOT NULL DEFAULT '', fix_gps DATETIME NULL, messaggio VARCHAR(80) NOT NULL DEFAULT '', guasto TINYINT(1) NOT NULL DEFAULT 0, lista_guasti VARCHAR(255) NOT NULL DEFAULT '',
        tensione DECIMAL(6,2) NULL, batteria SMALLINT NULL, autista_id INT NULL, autista_nome VARCHAR(120) NOT NULL DEFAULT '', aggiornato DATETIME NULL, elaborato_fino DATETIME NULL, trip TEXT NULL,
        KEY k_rm_az (azienda_id), KEY k_rm_mz (mezzo_id), CONSTRAINT fk_rm_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_rm_mz FOREIGN KEY (mezzo_id) REFERENCES mezzi(id) ON DELETE SET NULL) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS rec_autisti (id INT NOT NULL PRIMARY KEY, azienda_id INT NOT NULL, nome VARCHAR(120) NOT NULL DEFAULT '', unitcode VARCHAR(40) NOT NULL DEFAULT '', tipo VARCHAR(20) NOT NULL DEFAULT '',
        dipendente_id INT NULL, manuale TINYINT(1) NOT NULL DEFAULT 0, visto DATETIME NULL, KEY k_ra_az (azienda_id), KEY k_ra_dip (dipendente_id),
        CONSTRAINT fk_ra_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_ra_dip FOREIGN KEY (dipendente_id) REFERENCES dipendenti(id) ON DELETE SET NULL) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS rec_presenze (squadra_id INT NOT NULL, mezzo_id INT NOT NULL, data DATE NOT NULL, arrivo DATETIME NULL, partenza DATETIME NULL, minuti INT NOT NULL DEFAULT 0, dist_min INT NOT NULL DEFAULT 999999,
        aggiornato DATETIME NULL, PRIMARY KEY (squadra_id, mezzo_id), KEY k_rp_mz (mezzo_id, data),
        CONSTRAINT fk_rp_sq FOREIGN KEY (squadra_id) REFERENCES str_prog_squadre(id) ON DELETE CASCADE, CONSTRAINT fk_rp_mz FOREIGN KEY (mezzo_id) REFERENCES mezzi(id) ON DELETE CASCADE) $T");
    if (!colonna_esiste('str_gps', 'rec_servizio_id')) $pdo->exec("ALTER TABLE str_gps ADD rec_servizio_id INT NULL, ADD inizio_ts DATETIME NULL, ADD fine_ts DATETIME NULL, ADD km_inizio DECIMAL(12,2) NULL, ADD km_fine DECIMAL(12,2) NULL,
        ADD lat_inizio DECIMAL(10,7) NULL, ADD lon_inizio DECIMAL(10,7) NULL, ADD lat_fine DECIMAL(10,7) NULL, ADD lon_fine DECIMAL(10,7) NULL, ADD rec_autista_id INT NULL, ADD fonte VARCHAR(10) NOT NULL DEFAULT 'file',
        ADD UNIQUE KEY u_gps_rec (rec_servizio_id, inizio_ts), ADD KEY k_gps_mz (mezzo_id, data)");
    if (!colonna_esiste('str_prest_righe', 'km')) $pdo->exec("ALTER TABLE str_prest_righe ADD km DECIMAL(9,1) NULL, ADD km_gps TINYINT(1) NOT NULL DEFAULT 0");
    if (!colonna_esiste('str_anomalie', 'fonte')) $pdo->exec("ALTER TABLE str_anomalie ADD fonte VARCHAR(10) NOT NULL DEFAULT 'manuale', ADD rif VARCHAR(80) NOT NULL DEFAULT ''");
    $pdo->exec("CREATE OR REPLACE VIEW v_str_prest_righe AS SELECT r.id, r.prestazione_id, r.tipo, r.dipendente_id, r.mezzo_id, r.attrezzatura_id, r.operatore_id, r.articolo_id, r.fornitore_id, r.origine, r.descrizione,
        COALESCE(o.ore, r.quantita, 0) AS quantita, r.um, r.costo_unitario, r.documento, r.note, r.ordine, r.avvisi, r.ore_da_dip, r.km, r.km_gps FROM str_prest_righe r LEFT JOIN ore_registro o ON o.prest_riga_id = r.id");
    // chiave di Record già salvata: collegamento v2 attivo
    foreach ($pdo->query("SELECT chiave, valore FROM impostazioni WHERE chiave REGEXP '^str_record_[0-9]+$'")->fetchAll() as $r) {
        $c = json_decode($r['valore'], true) ?: []; if (($c['chiave'] ?? '') === '') continue;
        $c['v2'] = 1; $c['raggio'] = $c['raggio'] ?? 300;
        $pdo->prepare('UPDATE impostazioni SET valore = ? WHERE chiave = ?')->execute([json_encode($c, JSON_UNESCAPED_UNICODE), $r['chiave']]);
    }
}

/** v94: costi «contabilizzati» dalla contabilità del cantiere, contabilità validate, documenti Contabilità e SAL (numero SAL, accordo quadro, attuativo), evasione libera SAL → fattura. */
function contabilita_sal(PDO $pdo, string $T): void
{
    if (!colonna_esiste('md_teste', 'sal_numero')) $pdo->exec('ALTER TABLE md_teste ADD sal_numero INT NULL, ADD aq_id INT NULL, ADD att_id INT NULL, ADD KEY k_mdh_sal (azienda_id, aq_id, att_id, sal_numero),
        ADD CONSTRAINT fk_mdh_aq FOREIGN KEY (aq_id) REFERENCES str_accordi_quadro(id) ON DELETE SET NULL, ADD CONSTRAINT fk_mdh_att FOREIGN KEY (att_id) REFERENCES str_attuativi(id) ON DELETE SET NULL');
    if (!colonna_esiste('str_contabilita', 'md_riga_id')) $pdo->exec('ALTER TABLE str_contabilita ADD md_riga_id INT NULL, ADD KEY k_cont_mdr (md_riga_id), ADD CONSTRAINT fk_cont_mdr FOREIGN KEY (md_riga_id) REFERENCES md_righe(id) ON DELETE SET NULL');
    // contabilità del cantiere in un giorno validata: numero SAL, accordo quadro e attuativo dichiarati
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_cont_giorni (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, cantiere_id INT NOT NULL, data DATE NOT NULL, sal_numero INT NOT NULL, aq_id INT NULL, att_id INT NULL,
        validata_il DATETIME NOT NULL, validata_da VARCHAR(60) NOT NULL DEFAULT '', UNIQUE KEY u_contg (cantiere_id, data),
        CONSTRAINT fk_contg_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_contg_k FOREIGN KEY (cantiere_id) REFERENCES cantieri(id) ON DELETE CASCADE) $T");
    // righe di costo considerate (in tutto o in parte) nella contabilità di un giorno: chiave della riga di costo e quantità
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_cont_costi (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, cantiere_id INT NOT NULL, cont_data DATE NOT NULL, costo_data DATE NOT NULL,
        chiave VARCHAR(80) NOT NULL, descrizione VARCHAR(255) NOT NULL DEFAULT '', quantita DECIMAL(14,3) NOT NULL, aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
        UNIQUE KEY u_contc (cantiere_id, cont_data, chiave), KEY k_contc_c (cantiere_id, costo_data, chiave),
        CONSTRAINT fk_contc_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_contc_k FOREIGN KEY (cantiere_id) REFERENCES cantieri(id) ON DELETE CASCADE) $T");
    // evasione libera (es. SAL → fattura): collegamenti riga creata ↔ riga di origine con la quota di quantità e di importo
    $pdo->exec("CREATE TABLE IF NOT EXISTS md_evasioni (id INT AUTO_INCREMENT PRIMARY KEY, riga_id INT NOT NULL, origine_riga_id INT NOT NULL, gruppo SMALLINT NOT NULL DEFAULT 1,
        quantita DECIMAL(12,3) NOT NULL DEFAULT 0, importo DECIMAL(14,2) NOT NULL DEFAULT 0, KEY k_mde_r (riga_id), KEY k_mde_o (origine_riga_id),
        CONSTRAINT fk_mde_r FOREIGN KEY (riga_id) REFERENCES md_righe(id) ON DELETE CASCADE, CONSTRAINT fk_mde_o FOREIGN KEY (origine_riga_id) REFERENCES md_righe(id) ON DELETE CASCADE) $T");
    // tipi Contabilità e SAL nel ciclo attivo; la fattura si genera anche dal SAL
    $ins = $pdo->prepare("INSERT IGNORE INTO md_tipi (azienda_id, codice, nome, ciclo, intestatario, causali, valorizzato, evadibile_da, ordine, destinazione) VALUES (?, ?, ?, 'attivo', 'cliente', '', 1, ?, ?, '')");
    foreach ($pdo->query('SELECT DISTINCT azienda_id FROM md_tipi')->fetchAll(PDO::FETCH_COLUMN) as $az) {
        $ins->execute([$az, 'CON', 'Contabilità', '', 24]); $ins->execute([$az, 'SAL', 'Stato avanzamento lavori (SAL)', 'CON', 26]);
        $pdo->exec("UPDATE md_tipi SET evadibile_da = TRIM(BOTH ',' FROM CONCAT(evadibile_da, ',SAL')) WHERE azienda_id = " . (int)$az . " AND codice = 'FT' AND FIND_IN_SET('SAL', evadibile_da) = 0");
    }
}


/* ---------------- v224: righe di canone e tariffe extra nelle sezioni di preventivi, contratti e modelli ---------------- */
/** Tariffe extra: l'importo scritto a testo («€ 21 (iva esclusa)», «€ 21/ora», «Maggiorazione del 30%») diventa numero + U.M. + note; le tabelle «canone» diventano sezioni di canone (quantità, U.M., totale). */
function sez_migra_v143(array $S): array
{
    foreach ($S as &$s) {
        if (!is_array($s) || !in_array($s['tipo'] ?? '', ['offerta', 'tariffe'], true)) continue;
        $canone = ($s['tipo'] === 'tariffe') && preg_match('/canone/iu', (string)($s['titolo'] ?? ''));
        foreach ($s['righe'] as &$r) {
            if ($s['tipo'] === 'offerta') { $r += ['quantita' => null, 'um' => '']; continue; }
            $imp = $r['importo'] ?? null; $num = null; $um = ''; $nota = trim((string)($r['nota'] ?? ''));
            if (is_numeric($imp)) $num = (float)$imp;
            elseif (is_string($imp)) {
                $t = trim($imp);
                if (preg_match('/^€?\s*(\d{1,3}(?:\.\d{3})*(?:,\d+)?|\d+(?:[.,]\d+)?)\s*(?:€)?\s*(.*)$/u', $t, $m)) {
                    $n = $m[1]; $n = preg_match('/^\d{1,3}(\.\d{3})+(,\d+)?$/', $n) ? str_replace(['.', ','], ['', '.'], $n) : str_replace(',', '.', $n); $num = round((float)$n, 2); $t = trim($m[2]);
                    if (preg_match('/^\/\s*([\p{L}.]+)\s*(.*)$/u', $t, $m2)) { $um = mb_substr($m2[1], 0, 20); $t = trim($m2[2]); }
                } else $t = trim(preg_replace('/^€\s*(…|\.\.\.)?\s*/u', '', $t));
                $nota = trim($nota . ($nota !== '' && $t !== '' ? ' ' : '') . $t);
            }
            $r = $canone ? ['soluzione' => (string)($r['voce'] ?? ''), 'quantita' => null, 'um' => $um, 'importo' => $num, 'nota' => mb_substr($nota, 0, 150)]
                : ['voce' => (string)($r['voce'] ?? ''), 'importo' => $num, 'um' => $um, 'nota' => mb_substr($nota, 0, 150)];
        }
        unset($r);
        if ($canone) { $s['tipo'] = 'offerta'; $s['intest'] = [(string)(($s['intest'] ?? [])[0] ?? 'Voce')]; }
    }
    unset($s);
    return $S;
}
/** Modello (preventivo o contratto): sezioni e sezioni degli allegati scritti. */
function sez_migra_modello(array $M): array
{
    if (isset($M['sezioni']) && is_array($M['sezioni'])) $M['sezioni'] = sez_migra_v143($M['sezioni']);
    foreach (['allegati', 'allegatiDoc'] as $k) if (isset($M[$k]) && is_array($M[$k])) foreach ($M[$k] as &$a) if (is_array($a) && isset($a['sezioni'])) $a['sezioni'] = sez_migra_v143($a['sezioni']);
    return $M;
}
function sez_migra_tutto(PDO $pdo): void
{
    $J = fn($x) => json_encode($x, JSON_UNESCAPED_UNICODE);
    $up = $pdo->prepare('UPDATE preventivi SET sezioni = ? WHERE id = ?');
    foreach ($pdo->query('SELECT id, sezioni FROM preventivi') as $r) { $S = json_decode($r['sezioni'] ?? '', true); if (is_array($S)) $up->execute([$J(sez_migra_v143($S)), $r['id']]); }
    $up = $pdo->prepare('UPDATE contratti SET sezioni = ?, allegati_doc = ? WHERE id = ?');
    foreach ($pdo->query('SELECT id, sezioni, allegati_doc FROM contratti') as $r) {
        $S = json_decode($r['sezioni'] ?? '', true); $A = json_decode($r['allegati_doc'] ?? '', true);
        if (is_array($A)) foreach ($A as &$a) if (is_array($a) && isset($a['sezioni'])) $a['sezioni'] = sez_migra_v143($a['sezioni']);
        unset($a);
        $up->execute([is_array($S) ? $J(sez_migra_v143($S)) : $r['sezioni'], is_array($A) ? $J($A) : $r['allegati_doc'], $r['id']]);
    }
    foreach (['preventivi_modelli', 'contratti_modelli'] as $t) {
        $up = $pdo->prepare("UPDATE $t SET modello = ? WHERE id = ?");
        foreach ($pdo->query("SELECT id, modello FROM $t") as $r) { $M = json_decode($r['modello'] ?? '', true); if (is_array($M)) $up->execute([$J(sez_migra_modello($M)), $r['id']]); }
    }
}

/**
 * v368 (revisione): indici doppi. Ognuno è il primo pezzo di un altro indice della stessa tabella, che serve anche alla chiave esterna:
 * tenerli rallenta solo le scritture. Si tolgono solo se l'indice che li copre c'è davvero.
 */
function rev_368(PDO $pdo): void
{
    foreach ([['aree', 'k_aree_div', 'uk_area_div'], ['articoli', 'k_articoli_az', 'uk_art'], ['assenze_giornata', 'k_assenze_giornata_az', 'uk_ass'], ['destinazioni', 'k_destinazioni_az', 'uk_dest'],
              ['listini', 'k_listini_az', 'uk_lis_cod'], ['md_righe', 'k_mdr_o', 'k_mdr_per'], ['piano_conti', 'k_piano_conti_az', 'uk_conto'], ['rate_fatturazione', 'k_rata_can', 'uk_rata_can']] as [$t, $ix, $copre]) {
        $c = $pdo->prepare('SELECT COUNT(DISTINCT index_name) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name IN (?, ?)'); $c->execute([$t, $ix, $copre]);
        if ((int)$c->fetchColumn() !== 2) continue;
        try { $pdo->exec("ALTER TABLE `$t` DROP INDEX `$ix`"); } catch (Throwable $e) { error_log("rev_368 $t.$ix: " . $e->getMessage()); }
    }
}

/**
 * v369 (revisione): campi obsoleti tolti e data di immatricolazione dei mezzi.
 * - Si toglie una colonna solo se è vuota (se in produzione avesse dati resta, e lo dice il registro degli errori); tipo_vecchio_id serviva solo al passaggio dei vecchi tipi di allegato.
 * - mezzi.immatricolazione da testo a data: si leggono gg/mm/aaaa, gg-mm-aaaa, gg.mm.aaaa e aaaa-mm-gg. Un testo che non è una data intera va nelle note del mezzo (non si perde e non si inventa il giorno).
 *   L'anno (anno_imm) resta per i mezzi di cui si sa solo l'anno; con la data si ricava da lei, e un CHECK impedisce che siano diversi.
 */
function rev_369(PDO $pdo): void
{
    foreach ([['gas_movimenti', 'ore_motore', false], ['str_accordi_quadro', 'baw_mezzi', false], ['str_attuativi', 'baw_mezzi', false], ['mezzi', 'anno_acquisto', false], ['doc_categorie', 'tipo_vecchio_id', true]] as [$t, $c, $anche]) {
        if (!colonna_esiste($t, $c)) continue;
        $n = (int)$pdo->query("SELECT COUNT(*) FROM `$t` WHERE `$c` IS NOT NULL AND CAST(`$c` AS CHAR) NOT IN ('', '0')")->fetchColumn();
        if ($n && !$anche) { error_log("rev_369: $t.$c ha $n valori, non tolta"); continue; }
        $pdo->exec("ALTER TABLE `$t` DROP COLUMN `$c`");
    }
    $tipo = (string)$pdo->query("SELECT data_type FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'mezzi' AND column_name = 'immatricolazione'")->fetchColumn();
    if ($tipo && $tipo !== 'date') {
        if (!colonna_esiste('mezzi', 'immatricolazione_d')) $pdo->exec('ALTER TABLE mezzi ADD immatricolazione_d DATE NULL AFTER immatricolazione');
        $up = $pdo->prepare('UPDATE mezzi SET immatricolazione_d = ?, anno_imm = ?, note = ? WHERE id = ?');
        foreach ($pdo->query("SELECT id, immatricolazione t, anno_imm, note FROM mezzi WHERE TRIM(immatricolazione) <> ''")->fetchAll() as $m) {
            $t = trim($m['t']); $d = null;
            if (preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$#', $t, $x) && checkdate((int)$x[2], (int)$x[1], (int)$x[3])) $d = sprintf('%04d-%02d-%02d', $x[3], $x[2], $x[1]);
            elseif (preg_match('#^(\d{4})-(\d{1,2})-(\d{1,2})$#', $t, $x) && checkdate((int)$x[2], (int)$x[3], (int)$x[1])) $d = sprintf('%04d-%02d-%02d', $x[1], $x[2], $x[3]);
            $note = (string)$m['note']; $anno = $m['anno_imm'] === null ? null : (int)$m['anno_imm'];
            if ($d === null) $note = trim($note . "\nImmatricolazione (testo di prima, non è una data intera): $t");
            else { $y = (int)substr($d, 0, 4); if ($anno !== null && $anno !== $y) $note = trim($note . "\nAnno di immatricolazione di prima: $anno (la data dice $y)"); $anno = $y; }
            $up->execute([$d, $anno, $note, (int)$m['id']]);
        }
        $pdo->exec('ALTER TABLE mezzi DROP COLUMN immatricolazione');
        $pdo->exec('ALTER TABLE mezzi CHANGE immatricolazione_d immatricolazione DATE NULL');
    }
    try { $pdo->exec('ALTER TABLE mezzi ADD CONSTRAINT ck_mezzi_imm CHECK (immatricolazione IS NULL OR anno_imm IS NULL OR anno_imm = YEAR(immatricolazione))'); } catch (Throwable $e) {}
}

/** v370 (revisione): i tipi del fornitore passano dalla lista nel campo fornitori.tipi alla tabella di collegamento fornitori_tipi (chiavi esterne vere). Un codice che non è un tipo esistente si segnala e non si copia. */
function rev_370(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS fornitori_tipi (fornitore_id INT NOT NULL, tipo_id INT NOT NULL, PRIMARY KEY (fornitore_id, tipo_id), KEY k_fort_tipo (tipo_id),
        CONSTRAINT fk_fort_f FOREIGN KEY (fornitore_id) REFERENCES fornitori(id) ON DELETE CASCADE, CONSTRAINT fk_fort_t FOREIGN KEY (tipo_id) REFERENCES tipi_fornitore(id)) $T");
    if (!colonna_esiste('fornitori', 'tipi')) return;
    $TF = array_flip(array_map('intval', $pdo->query('SELECT id FROM tipi_fornitore')->fetchAll(PDO::FETCH_COLUMN)));
    $ins = $pdo->prepare('INSERT IGNORE INTO fornitori_tipi (fornitore_id, tipo_id) VALUES (?, ?)'); $scarti = [];
    foreach ($pdo->query("SELECT id, tipi FROM fornitori WHERE tipi <> ''")->fetchAll() as $f)
        foreach (array_filter(array_map('trim', explode(',', $f['tipi'])), 'strlen') as $t) { if (isset($TF[(int)$t]) && ctype_digit($t)) $ins->execute([(int)$f['id'], (int)$t]); else $scarti[] = "fornitore {$f['id']}: «{$t}»"; }
    if ($scarti) error_log('rev_370 tipi non validi: ' . implode('; ', $scarti));   // con valori non validi la colonna resta, per non perdere nulla
    else $pdo->exec('ALTER TABLE fornitori DROP COLUMN tipi');
    rev_370_archivio($pdo);
}
/**
 * v370: cartelle dell'archivio. La cartella principale aveva padre_id = 0 (una cartella che non esiste), quindi niente chiave esterna. Ora il padre è vuoto, la chiave esterna
 * impedisce cartelle appese a un padre inesistente e la cancellazione di una cartella che ne contiene altre; l'unicità del nome tra le cartelle principali resta (colonna padre_k).
 */
function rev_370_archivio(PDO $pdo): void
{
    if (!tabella_esiste('arc_cartelle') || colonna_esiste('arc_cartelle', 'padre_k')) return;
    $orf = (int)$pdo->query('SELECT COUNT(*) FROM arc_cartelle c WHERE c.padre_id <> 0 AND NOT EXISTS (SELECT 1 FROM arc_cartelle p WHERE p.id = c.padre_id)')->fetchColumn();
    if ($orf) { error_log("rev_370_archivio: $orf cartelle con un padre che non esiste, archivio lasciato com'era"); return; }
    $pdo->exec('ALTER TABLE arc_cartelle MODIFY padre_id INT NULL DEFAULT NULL');
    $pdo->exec('UPDATE arc_cartelle SET padre_id = NULL WHERE padre_id = 0');
    $pdo->exec('ALTER TABLE arc_cartelle ADD padre_k INT AS (COALESCE(padre_id, 0)) PERSISTENT AFTER padre_id, DROP INDEX u_arcc, ADD UNIQUE KEY u_arcc (padre_k, nome), ADD KEY k_arcc_padre (padre_id),
        ADD CONSTRAINT fk_arcc_padre FOREIGN KEY (padre_id) REFERENCES arc_cartelle(id)');
}
